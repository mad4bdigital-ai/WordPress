<?php
namespace BookingExperience;
if(!defined('ABSPATH'))return;

/** Product-specific Market pricing rule editor. Profiles are never copied here. */
add_action('admin_menu',static function(){
 if(!class_exists('WooCommerce'))return;
 add_submenu_page('woocommerce','Market Pricing Rules','Market Pricing','manage_woocommerce',
  'booking-experience-market-pricing',__NAMESPACE__.'\market_pricing_page');
},95);
add_action('woocommerce_settings_tabs_booking_experience',static function(){
 if(!current_user_can('manage_woocommerce'))return;
 $rows=function_exists('shared_product_market_price_rules')?shared_product_market_price_rules():[];
 echo '<hr><h2>Extend · Market Pricing</h2><p>Country, Nationality and approved Market Profiles are separate authorities. No automatic GeoIP pricing.</p>';
 echo '<p>Configured rules: <strong>'.esc_html((string)count($rows)).'</strong>. ';
 echo '<a href="'.esc_url(admin_url('admin.php?page=booking-experience-market-pricing')).'">Manage market pricing rules</a>.</p>';
},26);

function market_pricing_page(){
 if(!current_user_can('manage_woocommerce'))wp_die('Insufficient permissions');
 $list=class_exists('MAD4B_SCP_Market_Profiles')?\MAD4B_SCP_Market_Profiles::approved_list():[];
 $countries=class_exists('ETG_Traveller_Nationality_Switcher')?\ETG_Traveller_Nationality_Switcher::countries():[];
 $rows=function_exists('shared_product_market_price_rules')?shared_product_market_price_rules():[];
 echo '<div class="wrap"><h1>Extend · Market Pricing Rules</h1>';
 echo '<p>Market country and visible language are authorized exclusively by site-approved Market Profiles. Passport nationality is a separate, self-declared input. GeoIP is never a pricing authority.</p>';
 echo '<p>These rules affect <strong>read-only preview</strong> only; do not enable payment, checkout, tax changes or foreign exchange overrides. An enabled rule must be assigned to a specific existing WooCommerce Product or integrated CPT.</p>';
 if(isset($_GET['status'])&&$_GET['status']==='saved')echo '<div class="notice notice-success"><p>Rule saved.</p></div>';
 if(isset($_GET['status'])&&$_GET['status']==='removed')echo '<div class="notice notice-success"><p>Rule removed.</p></div>';
 if(isset($_GET['error']))echo '<div class="notice notice-error"><p>Market pricing operation not applied: '.esc_html(sanitize_key(wp_unslash((string)$_GET['error']))).'</p></div>';
 $auto=get_option('booking_experience_market_auto_match_v1','yes')==='yes';
 echo '<h2>Initial market matching</h2><p>When no traveller has selected a market, choose an existing approved Market Profile by country hint and visible language. ';
 echo 'If no country hint is available, select automatically only when the language has exactly one approved Profile. ';
 echo 'Do not infer passport nationality or tax residence. An explicit traveller choice takes priority.</p>';
 echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'">';
 echo '<input type="hidden" name="action" value="booking_experience_market_auto_match_save">';
 wp_nonce_field('booking_experience_market_auto_match_save');
 echo '<label><input type="checkbox" name="auto_match" value="yes" '.checked($auto,true,false).'> Enable initial approved Market Profile matching</label> ';
 submit_button('Save initial matching','secondary','submit',false);echo '</form>';
 echo '<h3>Fallback for visitors without a country hint</h3>';
 echo '<p>Optional approved Market Profile per visible language; used only when the country is unavailable and the visitor has not selected a market. Leave blank to avoid assumptions.</p>';
 $defaults=get_option('booking_experience_market_default_profiles_v1',[]);
 if(!is_array($defaults))$defaults=[];
 $languages=class_exists('MAD4B_SCP_Market_Profiles')?
  \MAD4B_SCP_Market_Profiles::enabled_languages():[];
 $profiles=class_exists('MAD4B_SCP_Market_Profiles')?
  \MAD4B_SCP_Market_Profiles::approved_list():[];
 echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'">';
 echo '<input type="hidden" name="action" value="booking_experience_market_default_profiles_save">';
 wp_nonce_field('booking_experience_market_default_profiles_save');
 foreach($languages as $code=>$label){
  echo '<p><label>'.esc_html(strtoupper($code)).' ';
  echo '<select name="fallback['.esc_attr($code).']"><option value="">No fallback (leave unmatched)</option>';
  foreach($profiles as $profile){
   if(($profile['language']??'')!==$code)continue;
   echo '<option value="'.esc_attr($profile['profile_id']).'" '.
    selected($profile['profile_id'],$defaults[$code]??'',false).'>'.
    esc_html($profile['label'].' / '.$profile['country']).'</option>';
  }
  echo '</select></label></p>';
 }
 submit_button('Save approved language defaults','secondary','submit',false);echo '</form>';
 echo '<h2>Existing rules</h2><table class="widefat striped"><thead><tr><th>Product / Rate</th><th>Approved profile</th><th>Passport</th><th>Base price %</th><th>Active</th><th></th></tr></thead><tbody>';
 foreach($rows as $i=>$row){
  if(!is_array($row))continue;
  echo '<tr><td>#'.esc_html((string)($row['target_id']??0)).' — '.esc_html(get_the_title((int)($row['target_id']??0))).'</td>';
  echo '<td><code>'.esc_html($row['profile_id']??'').'</code></td><td>'.esc_html(($row['nationality']??'')?:'Any').'</td>';
  echo '<td>'.esc_html((string)($row['percent']??'')).'%</td><td>'.(!empty($row['enabled'])?'Enabled':'Disabled').'</td><td>';
  echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="booking_experience_market_rule_remove"><input type="hidden" name="rule_index" value="'.(int)$i.'">';
  wp_nonce_field('booking_experience_market_rules','booking_experience_market_nonce');
  submit_button('Remove','delete small','submit',false);echo '</form></td></tr>';
 }
 if(!$rows)echo '<tr><td colspan="6">No market-specific percentages configured. Baseline rates are unchanged.</td></tr>';
 echo '</tbody></table>';
 echo '<h2>Add an explicit rule</h2><form method="post" action="'.esc_url(admin_url('admin-post.php')).'">';
 echo '<input type="hidden" name="action" value="booking_experience_market_rule_add">';
 wp_nonce_field('booking_experience_market_rules','booking_experience_market_nonce');
 echo '<table class="form-table"><tbody>';
 echo '<tr><th><label for="market-rule-target">Product or Rate ID</label></th><td><input id="market-rule-target" name="target_id" type="number" min="1" required> <span>Existing Woo Product, Tour, Tour Rate or supported CPT.</span></td></tr>';
 echo '<tr><th><label for="market-rule-profile">Approved Market Profile</label></th><td><select id="market-rule-profile" name="profile_id" required><option value="">Select approved profile</option>';
 foreach($list as $p)echo '<option value="'.esc_attr($p['profile_id']).'">'.esc_html($p['label'].' — '.$p['country'].' / '.$p['language']).'</option>';
 echo '</select></td></tr>';
 echo '<tr><th><label for="market-rule-nationality">Passport nationality (optional)</label></th><td><select id="market-rule-nationality" name="nationality"><option value="">Any declared nationality</option>';
 foreach($countries as $iso=>$name)echo '<option value="'.esc_attr($iso).'">'.esc_html($name.' ('.$iso.')').'</option>';
 echo '</select><p class="description">Uses the existing Nationality Switcher’s ISO2 values. A saved preference is not proof of passport citizenship.</p></td></tr>';
 echo '<tr><th><label for="market-rule-percent">Price factor (%)</label></th><td><input id="market-rule-percent" name="percent" type="number" min="0.01" max="300" step="0.01" required> <p class="description">100 means no change. Use a percentage only after authorization; no amount or currency is generated.</p></td></tr>';
 echo '<tr><th><label for="market-rule-note">Business justification</label></th><td><input id="market-rule-note" name="note" type="text" maxlength="240" class="regular-text" required></td></tr>';
 echo '<tr><th>Enabled</th><td><label><input type="checkbox" name="enabled" value="1"> Apply in preview (requires commercial certification for checkout)</label></td></tr>';
 echo '</tbody></table>';
 submit_button('Save market pricing rule');
 echo '</form><p><strong>Precedence:</strong> Tour Rate overrides its parent Tour, and an exact passport nationality rule overrides an any-nationality rule for the same target and Market Profile.</p>';
 echo '<hr><h2>Product market-price preview</h2>';
 echo '<p>Read-only for WooCommerce products and CPTs integrated as Woo products. Tours require the full Booking v2 Preview with a selected Tour Rate and travel date.</p>';
 echo '<form method="get" action="'.esc_url(admin_url('admin.php')).'">';
 echo '<input type="hidden" name="page" value="booking-experience-market-pricing">';
 echo '<label for="market-product-preview-id">Product ID </label><input id="market-product-preview-id" type="number" min="1" name="preview_product_id" value="'.esc_attr((string)absint($_GET['preview_product_id']??0)).'"> ';
 submit_button('Preview market price','secondary small','',false);echo '</form>';
 if(isset($_GET['preview_product_id'])&&ctype_digit((string)$_GET['preview_product_id'])){
  $quote=market_product_preview((int)$_GET['preview_product_id']);
  if(is_wp_error($quote))echo '<p><strong>Unavailable:</strong> '.esc_html($quote->get_error_code()).'</p>';
  else echo '<pre>'.esc_html(wp_json_encode($quote,JSON_PRETTY_PRINT)).'</pre>';
 }
 echo '</div>';
}
function market_pricing_admin_request_guard(){
 if(!current_user_can('manage_woocommerce'))wp_die('Forbidden','',['response'=>403]);
 if(!isset($_POST['booking_experience_market_nonce'])||!is_string($_POST['booking_experience_market_nonce'])||
 !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['booking_experience_market_nonce'])),'booking_experience_market_rules'))
  wp_die('Invalid nonce','',['response'=>403]);
}
function market_pricing_go($error='',$status=''){
 $args=['page'=>'booking-experience-market-pricing'];
 if($error!=='')$args['error']=$error;
 if($status!=='')$args['status']=$status;
 wp_safe_redirect(add_query_arg($args,admin_url('admin.php')));exit;
}
add_action('admin_post_booking_experience_market_rule_add',static function(){
 market_pricing_admin_request_guard();
 if(!function_exists('shared_product_market_rules_validate'))market_pricing_go('engine_unavailable');
 $input=[];
 foreach(['target_id','profile_id','nationality','percent','note'] as $name){
  if(!isset($_POST[$name])||!is_string($_POST[$name]))market_pricing_go('invalid_input');
  $input[$name]=sanitize_text_field(wp_unslash($_POST[$name]));
 }
 $input['enabled']=isset($_POST['enabled'])&&$_POST['enabled']==='1';
 $input['currency']='';
 $rows=shared_product_market_price_rules();$rows[]=$input;
 $valid=shared_product_market_rules_validate($rows);
 if(is_wp_error($valid))market_pricing_go($valid->get_error_code());
 update_option('booking_experience_market_price_rules_v1',$valid,false);
 market_pricing_go('','saved');
});
add_action('admin_post_booking_experience_market_rule_remove',static function(){
 market_pricing_admin_request_guard();
 $raw=$_POST['rule_index']??null;
 if(!is_string($raw)||!ctype_digit($raw))market_pricing_go('invalid_rule_index');
 $index=(int)$raw;$rows=shared_product_market_price_rules();
 if(!array_key_exists($index,$rows))market_pricing_go('unknown_rule_index');
 unset($rows[$index]);
 update_option('booking_experience_market_price_rules_v1',array_values($rows),false);
 market_pricing_go('','removed');
});

/** Common editor-to-market-pricing link for native Woo and integrated CPTs. */
function market_rule_editor_link($post_id){
 if(!current_user_can('manage_woocommerce'))return;
 $url=add_query_arg(['page'=>'booking-experience-market-pricing','preview_product_id'=>(int)$post_id],admin_url('admin.php'));
 echo '<p><a href="'.esc_url($url).'">Manage market-specific pricing rules for this product</a> (read-only quote preview)</p>';
 $presets=add_query_arg(['page'=>'booking-experience-pricing-presets'],admin_url('admin.php'));
 echo '<p><a href="'.esc_url($presets).'">Assign an optional Pricing Preset</a> — existing rules remain available.</p>';
}

add_action('admin_post_booking_experience_market_auto_match_save', static function(){
 if(!current_user_can('manage_woocommerce'))wp_die('Forbidden','', ['response'=>403]);
 check_admin_referer('booking_experience_market_auto_match_save');
 $enabled=($_POST['auto_match']??'')==='yes'?'yes':'no';
 update_option('booking_experience_market_auto_match_v1',$enabled,false);
 wp_safe_redirect(add_query_arg(['page'=>'booking-experience-market-pricing',
  'auto_match_saved'=>1],admin_url('admin.php')));exit;
});

add_action('admin_post_booking_experience_market_default_profiles_save',static function(){
 if(!current_user_can('manage_woocommerce'))wp_die('Forbidden','',['response'=>403]);
 check_admin_referer('booking_experience_market_default_profiles_save');
 $raw=isset($_POST['fallback'])&&is_array($_POST['fallback'])?
  wp_unslash($_POST['fallback']):[];
 $languages=\MAD4B_SCP_Market_Profiles::enabled_languages();$profiles=[];
 foreach($raw as $lang=>$id){
  if(!is_string($lang)||!isset($languages[$lang])||!is_string($id))
   wp_die('Invalid fallback',400);
  $id=sanitize_key($id);if($id==='')continue;
  $candidate=\MAD4B_SCP_Market_Profiles::approved($id);
  if(!$candidate||$candidate['language']!==$lang)wp_die('Profile not approved for language',400);
  $profiles[$lang]=$id;
 }
 update_option('booking_experience_market_default_profiles_v1',$profiles,false);
 wp_safe_redirect(add_query_arg(['page'=>'booking-experience-market-pricing',
  'defaults_saved'=>1],admin_url('admin.php')));exit;
});
