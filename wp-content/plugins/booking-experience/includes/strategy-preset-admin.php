<?php
namespace BookingExperience;
if(!defined("ABSPATH"))return;

add_action('admin_menu',static function(){
 if(class_exists('WooCommerce'))add_submenu_page('woocommerce',
  'Optional Pricing Presets','Pricing Presets','manage_woocommerce',
  'booking-experience-pricing-presets',__NAMESPACE__.'\pricing_preset_admin_page');
},96);
add_action('woocommerce_settings_tabs_booking_experience',static function(){
 if(!current_user_can('manage_woocommerce'))return;
 $state=pricing_preset_settings();
 echo '<hr><h2>Extend · Optional Pricing Presets</h2>';
 echo '<p>Layer: <strong>'.($state['enabled']?'Enabled':'Disabled by default').'</strong>. ';
 echo 'Independent of existing direct, Rate, seasonal and market pricing. ';
 echo '<a href="'.esc_url(admin_url('admin.php?page=booking-experience-pricing-presets')).'">Customize, clone, reset and assign Presets</a>.</p>';
},27);
function pricing_preset_admin_guard(){
 if(!current_user_can('manage_woocommerce'))wp_die('Forbidden','',['response'=>403]);
 $nonce=$_POST['_pricing_preset_nonce']??'';
 if(!is_string($nonce)||!wp_verify_nonce(sanitize_text_field(wp_unslash($nonce)),'pricing_preset_admin'))
  wp_die('Invalid nonce','',['response'=>403]);
}
function pricing_preset_back($saved='',$error=''){
 $query=['page'=>'booking-experience-pricing-presets'];
 if($saved!=='')$query['saved']=$saved;
 if($error!=='')$query['error']=$error;
 wp_safe_redirect(add_query_arg($query,admin_url('admin.php')));exit;
}
add_action('admin_post_booking_experience_preset_settings',static function(){
 pricing_preset_admin_guard();
 update_option('booking_experience_pricing_preset_settings_v1',[
  'enabled'=>($_POST['presets_enabled']??'')==='1',
  'composition'=>($_POST['presets_composition']??'')==='stack'?'stack':'single'
 ],false);
 pricing_preset_back('settings');
});
add_action('admin_post_booking_experience_preset_template',static function(){
 pricing_preset_admin_guard();
 $id=sanitize_key((string)wp_unslash($_POST['template_id']??''));
 $mode=sanitize_key((string)wp_unslash($_POST['template_mode']??''));
 $revision=filter_var($_POST['template_revision']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
 if(!$revision)pricing_preset_back('','invalid_revision');
 $fields=[];
 foreach(['label','strategy','value','currency'] as $name){
  if(!isset($_POST[$name])||!is_string($_POST[$name]))pricing_preset_back('','invalid_field');
  $fields[$name]=sanitize_text_field(wp_unslash($_POST[$name]));
 }
 if($mode==='clone')$fields['id']=sanitize_key((string)wp_unslash($_POST['clone_id']??''));
 $saved=pricing_preset_template_save($id,$fields,$mode,(int)$revision);
 if(is_wp_error($saved))pricing_preset_back('',$saved->get_error_code());
 pricing_preset_back($mode);
});
add_action('admin_post_booking_experience_preset_assignment',static function(){
 pricing_preset_admin_guard();
 $templates=pricing_preset_templates();
 $template_id=sanitize_key((string)wp_unslash($_POST['template_id']??''));
 if(!isset($templates[$template_id]))pricing_preset_back('','unknown_template');
 $template=$templates[$template_id];
 $raw=[];
 foreach(['id','scope','target','dimension','selector','value','currency','note'] as $name){
  if(!isset($_POST[$name])||!is_string($_POST[$name]))pricing_preset_back('','assignment_field_missing');
  $raw[$name]=sanitize_text_field(wp_unslash($_POST[$name]));
 }
 $raw['template_id']=$template_id;
 $raw['template_revision']=(int)$template['revision'];
 $raw['strategy']=$template['strategy'];
 if($raw['value']==='')$raw['value']=$template['value'];
 if($raw['currency']==='')$raw['currency']=$template['currency'];
 $raw['enabled']=($_POST['enabled']??'')==='1';
 $raw['approved']=($_POST['approved']??'')==='1';
 $raw['additive_approved']=($_POST['additive_approved']??'')==='1';
 $raw['selector_revision']=pricing_preset_selector_fingerprint($raw['dimension'],$raw['selector']);
 $row=pricing_preset_validate_row($raw);
 if(is_wp_error($row))pricing_preset_back('',$row->get_error_code());
 $rows=pricing_preset_rows();$updated=false;
 foreach($rows as $i=>$saved)if(($saved['id']??'')===$row['id']){
  $rows[$i]=$row;$updated=true;break;
 }
 if(!$updated)$rows[]=$row;
 $validated=pricing_preset_validate_rows($rows);
 if(is_wp_error($validated))pricing_preset_back('',$validated->get_error_code());
 update_option('booking_experience_pricing_preset_rows_v1',$validated,false);
 pricing_preset_back('assignment');
});
add_action('admin_post_booking_experience_preset_remove',static function(){
 pricing_preset_admin_guard();
 $id=sanitize_key((string)wp_unslash($_POST['rule_id']??''));
 $rows=array_values(array_filter(pricing_preset_rows(),
  static fn($row)=>is_array($row)&&($row['id']??'')!==$id));
 update_option('booking_experience_pricing_preset_rows_v1',$rows,false);
 pricing_preset_back('removed');
});
function pricing_preset_select($name,$options,$current=''){
 echo '<select name="'.esc_attr($name).'">';
 foreach($options as $id=>$label)echo '<option value="'.esc_attr($id).'" '.
  selected((string)$current,(string)$id,false).'>'.esc_html($label).'</option>';
 echo '</select>';
}
function pricing_preset_admin_page(){
 if(!current_user_can('manage_woocommerce'))wp_die('Forbidden','',['response'=>403]);
 $settings=pricing_preset_settings();$templates=pricing_preset_templates();$rules=pricing_preset_rows();
 $target=admin_url('admin-post.php');
 echo '<div class="wrap"><h1>Extend · Optional Pricing Presets</h1>';
 echo '<p>Presets augment existing strategies only after explicit activation and rule-level approval. Saving a recipe, Save as New and Reset do not enable it or replace original pricing.</p>';
 if(isset($_GET['saved']))echo '<div class="notice notice-success"><p>Saved: '.esc_html(sanitize_key(wp_unslash((string)$_GET['saved']))).'</p></div>';
 if(isset($_GET['error']))echo '<div class="notice notice-error"><p>Not saved: '.esc_html(sanitize_key(wp_unslash((string)$_GET['error']))).'</p></div>';
 echo '<h2>1. Optional layer settings</h2><form method="post" action="'.esc_url($target).'">';
 echo '<input type="hidden" name="action" value="booking_experience_preset_settings">';
 wp_nonce_field('pricing_preset_admin','_pricing_preset_nonce');
 echo '<p><label><input type="checkbox" name="presets_enabled" value="1" '.checked($settings['enabled'],true,false).'> Enable optional Preset layer</label></p>';
 echo '<p>Composition: ';pricing_preset_select('presets_composition',[
  'single'=>'One most-specific rule (safe default)',
  'stack'=>'Combine matching rules (each needs explicit stacking approval)'
 ],$settings['composition']);echo '</p>';
 submit_button('Save layer settings','secondary');echo '</form>';
 echo '<hr><h2>2. Preset library — edit, clone, reset</h2>';
 echo '<p>Built-in default percentages are neutral. Fixed/floor/cap require your approved value. Template revisions invalidate previous assignment approvals until reassigned.</p>';

 pricing_preset_render_library($templates,$target);
 pricing_preset_render_financial_recipes();
 pricing_preset_render_assignments($rules,$templates,$target);
 echo '</div>';
}

function pricing_preset_render_library($templates,$endpoint){
 foreach($templates as $template){
  $id=$template['id'];$rev=(int)$template['revision'];
  echo '<form method="post" action="'.esc_url($endpoint).'" style="border:1px solid #ccd0d4;padding:12px;margin:12px 0;max-width:950px">';
  echo '<h3>'.esc_html($template['label']).' <code>'.esc_html($id).'</code> <small>Revision '.$rev.' · '.esc_html($template['kind']).'</small></h3>';
  echo '<input type="hidden" name="action" value="booking_experience_preset_template">';
  echo '<input type="hidden" name="template_id" value="'.esc_attr($id).'">';
  echo '<input type="hidden" name="template_revision" value="'.$rev.'">';
  wp_nonce_field('pricing_preset_admin','_pricing_preset_nonce');
  echo '<p><label>Name <input name="label" value="'.esc_attr($template['label']).'" class="regular-text" required></label> ';
  echo '<label>Strategy ';pricing_preset_select('strategy',pricing_preset_catalog(),$template['strategy']);
  echo '</label></p><p><label>Default value <input type="number" step="0.0001" name="value" value="'.esc_attr((string)$template['value']).'"></label> ';
  echo '<label>Currency (for fixed amounts only) <input name="currency" maxlength="3" size="5" value="'.esc_attr($template['currency']).'"></label></p>';
  echo '<p><label>New copy ID <input name="clone_id" placeholder="custom-my-preset"></label></p>';
  echo '<button type="submit" class="button button-primary" name="template_mode" value="update">Save changes</button> ';
  echo '<button type="submit" class="button" name="template_mode" value="clone">Save as New</button> ';
  echo '<button type="submit" class="button" name="template_mode" value="reset">Reset to Default</button>';
  echo '<p class="description">Reset restores the built-in recipe or the snapshot taken when a custom copy was created. Any template revision change suspends older assignments pending reapproval.</p>';
  echo '</form>';
 }
}
function pricing_preset_render_assignments($rules,$templates,$endpoint){
 $edit=sanitize_key((string)($_GET['edit_preset_rule']??''));
 $editing=null;
 foreach($rules as $r)if(($r['id']??'')===$edit)$editing=$r;
 echo '<hr><h2>3. Assign a Preset (all optional)</h2>';
 echo '<p>Priority: a specific Tour Rate or product wins over its parent product, then product type, then global. Within one scope, a matched factor beats a general rule. Equal-priority overlaps are rejected. Templates do not replace existing pricing engines.</p>';
 echo '<form method="post" action="'.esc_url($endpoint).'">';
 echo '<input type="hidden" name="action" value="booking_experience_preset_assignment">';
 wp_nonce_field('pricing_preset_admin','_pricing_preset_nonce');
 $default=['id'=>'','scope'=>'global','target'=>'','dimension'=>'general',
  'selector'=>'','template_id'=>'base-unchanged','value'=>'','currency'=>'','note'=>'',
  'enabled'=>false,'approved'=>false,'additive_approved'=>false];
 $r=array_merge($default,is_array($editing)?$editing:[]);
 echo '<table class="form-table"><tbody>';
 echo '<tr><th>Assignment ID</th><td><input name="id" required pattern="[a-zA-Z0-9_-]{4,80}" value="'.esc_attr($r['id']).'" placeholder="rule-eg-winter-tour"></td></tr>';
 echo '<tr><th>Scope</th><td>';pricing_preset_select('scope',[
  'global'=>'General default for all eligible products',
  'post_type'=>'One Woo or integrated CPT product type',
  'product'=>'One Product / Tour / Tour Rate ID'
 ],$r['scope']);
 echo ' <input name="target" placeholder="Product type or ID; blank for global" value="'.esc_attr($r['target']).'"></td></tr>';
 echo '<tr><th>Dimension</th><td>';pricing_preset_select('dimension',pricing_preset_dimensions(),$r['dimension']);
 echo ' <input name="selector" list="preset-canonical-selectors" value="'.esc_attr($r['selector']).'" placeholder="Existing term / ISO2 / Market ID">';
 echo '<p class="description">Blank for General; a specific dimension requires one real canonical selector.</p></td></tr>';
 echo '<tr><th>Preset</th><td><select name="template_id">';
 foreach($templates as $t)echo '<option value="'.esc_attr($t['id']).'" '.
  selected($t['id'],$r['template_id'],false).'>'.esc_html($t['label'].' — rev '.$t['revision']).'</option>';
 echo '</select></td></tr>';
 echo '<tr><th>Optional value override</th><td><input name="value" type="number" step=".0001" value="'.esc_attr((string)$r['value']).'" placeholder="Leave blank to inherit Preset">';
 echo ' <input name="currency" maxlength="3" size="5" value="'.esc_attr($r['currency']).'" placeholder="Currency, if required"></td></tr>';
 echo '<tr><th>Business justification</th><td><input name="note" class="regular-text" value="'.esc_attr($r['note']).'" placeholder="Policy / approval reference"></td></tr>';
 echo '<tr><th>Activation</th><td><label><input type="checkbox" name="enabled" value="1" '.checked($r['enabled'],true,false).'> Enable this assignment</label> ';
 echo '<label><input type="checkbox" name="approved" value="1" '.checked($r['approved'],true,false).'> I approve this specific pricing policy</label></td></tr>';
 echo '<tr><th>Explicit composition</th><td><label><input type="checkbox" name="additive_approved" value="1" '.checked($r['additive_approved'],true,false).'> Approve combining with other active rules and legacy factor where relevant</label></td></tr>';
 echo '</tbody></table>';
 submit_button($editing?'Update assignment and reapprove':'Save optional assignment');
 echo '</form>';
 echo '<datalist id="preset-canonical-selectors">';
 if(class_exists('MAD4B_SCP_Market_Profiles'))foreach(\MAD4B_SCP_Market_Profiles::approved_list() as $m)
  echo '<option value="'.esc_attr($m['profile_id']).'">'.esc_html($m['country'].' / '.$m['language']).'</option>';
 foreach(['season','package_levels','group-size-tiers','guide-languages','property-types','vehicle_classes','transport-service-type','transportation-types'] as $tax){
  $terms=get_terms(['taxonomy'=>$tax,'hide_empty'=>false]);
  if(is_array($terms))foreach($terms as $term)
   echo '<option value="'.esc_attr((string)$term->term_id).'">'.esc_html($tax.': '.$term->name).'</option>';
 }
 foreach(get_terms(['taxonomy'=>'guide-languages','hide_empty'=>false])?:[] as $term){
  if(!$term instanceof \WP_Term)continue;
  $tier=pricing_preset_language_tier($term->term_id);
  if($tier!=='')echo '<option value="'.esc_attr($tier).'">Guide tier: '.esc_html($tier).'</option>';
 }
 foreach(['EG','US','GB','DE','ES','IT','group','private','general','egyptians','single','double','triple','tour','activity','cruise_tour','extra_trip'] as $v)
  echo '<option value="'.esc_attr($v).'"></option>';
 echo '</datalist>';
 echo '<h3>Saved assignments</h3><table class="widefat striped"><thead><tr><th>ID / Scope</th><th>Dimension</th><th>Template revision</th><th>Price impact</th><th>Manage</th></tr></thead><tbody>';
 foreach($rules as $item){
  $current=pricing_preset_rule_matches_template($item);
  $enabled=!empty($item['enabled'])&&!empty($item['approved']);
  echo '<tr><td><code>'.esc_html($item['id']??'').'</code> · '.esc_html(($item['scope']??'').'/'.($item['target']??'')).'</td>';
  echo '<td>'.esc_html(($item['dimension']??'').':'.($item['selector']??'')).'</td>';
  echo '<td>'.esc_html(($item['template_id']??'').' #'.($item['template_revision']??'')).'</td>';
  echo '<td>'.($enabled&&$current?'Eligible when layer is on':($current?'Inactive / not approved':'Revision changed — reapprove')).'</td>';
  echo '<td><a href="'.esc_url(add_query_arg(['page'=>'booking-experience-pricing-presets','edit_preset_rule'=>$item['id']],admin_url('admin.php'))).'">Edit / Reapprove</a> ';
  echo '<form method="post" action="'.esc_url($endpoint).'" style="display:inline">';
  wp_nonce_field('pricing_preset_admin','_pricing_preset_nonce');
  echo '<input type="hidden" name="action" value="booking_experience_preset_remove">';
  echo '<input type="hidden" name="rule_id" value="'.esc_attr($item['id']).'">';
  echo '<button type="submit" class="button-link">Remove</button></form></td></tr>';
 }
 if(!$rules)echo '<tr><td colspan="5">No assignments: existing product pricing remains unchanged.</td></tr>';
 echo '</tbody></table>';
}

/** Reuse the existing Pricing Presets UI for inactive financial recipes. */
function pricing_preset_render_financial_recipes(){
 echo '<hr><h2>Financial policies — draft Presets</h2>';
 echo '<p>Examples only. No tax, fee, discount or refund policy is enabled by these recipes. Approve the corresponding fields in JetEngine before commercial use.</p>';
 echo '<table class="widefat striped"><thead><tr><th>Preset</th><th>Existing financial fields</th><th>Status</th></tr></thead><tbody>';
 foreach(pricing_financial_review_recipes() as $id=>$recipe){
  $policy=$recipe['choices'];
  $verified=shared_product_financial_override($policy);
  $ok=!is_wp_error($verified) && count($verified)===count(shared_product_financial_field_choices());
  echo '<tr><td>'.esc_html($recipe['label']).'<p><code>'.esc_html($id).'</code></p></td>';
  echo '<td><pre>'.esc_html(wp_json_encode($policy,JSON_PRETTY_PRINT)).'</pre></td>';
  echo '<td>'.($ok?'Validated draft':'Validation required').' / Inactive</td></tr>';
 }
 echo '</tbody></table>';
 echo '<p>Use the existing JetEngine financial options and the Market Pricing rule editor for approved policies. Nationality-based percentages require an approved Market Profile and an explicit product rule.</p>';
}
