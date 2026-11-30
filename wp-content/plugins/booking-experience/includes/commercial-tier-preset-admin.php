<?php
namespace BookingExperience;
if(!defined('ABSPATH'))return;
add_action('admin_menu',static function(){
 if(class_exists('WooCommerce'))add_submenu_page('woocommerce','Commercial Tier Presets',
  'Tier Presets','manage_woocommerce','booking-commercial-tier-presets',
  __NAMESPACE__.'\\commercial_tier_admin_page');
},98);
function commercial_tier_admin_guard(){
 if(!current_user_can('manage_woocommerce'))wp_die('Forbidden','',['response'=>403]);
 $nonce=$_POST['commercial_tier_nonce']??'';
 if(!is_string($nonce)||!wp_verify_nonce(sanitize_text_field(wp_unslash($nonce)),'commercial_tier_presets'))
  wp_die('Invalid nonce','',['response'=>403]);
}
function commercial_tier_admin_redirect($status){
 wp_safe_redirect(add_query_arg(['page'=>'booking-commercial-tier-presets',
  'preset_result'=>sanitize_key($status)],admin_url('admin.php')));exit;
}
/** All writes are explicit admin actions; no auto activation of price rules. */
add_action('admin_post_booking_commercial_tier_preset',static function(){
 commercial_tier_admin_guard();
 $action=sanitize_key((string)($_POST['operation']??''));
 if($action==='seed'){
  $result=commercial_presets_seed();
  commercial_tier_admin_redirect(is_wp_error($result)?$result->get_error_code():'seeded');
 }
 if($action==='guide'){
  $term=absint($_POST['term_id']??0);
  if(!get_term($term,'guide-languages') instanceof \WP_Term||
    get_term_meta($term,'_booking_experience_qa_pricing_fixture',true)!=='')
   commercial_tier_admin_redirect('invalid_language');
  $code=sanitize_key((string)($_POST['tier']??''));
  if(!isset(commercial_guide_factory()[$code]))commercial_tier_admin_redirect('invalid_level');
  update_term_meta($term,'_booking_experience_pricing_tier',$code);
  commercial_tier_admin_redirect('language_saved');
 }
 $id=absint($_POST['term_id']??0);
 $term=get_term($id,'group-size-tiers');
 if(!$term instanceof \WP_Term||get_term_meta($id,'_booking_experience_qa_pricing_fixture',true)!=='')
  commercial_tier_admin_redirect('invalid_group');
 $owned=(string)get_term_meta($id,'_booking_experience_group_preset_code',true);
 $origin=(string)get_term_meta($id,'_booking_experience_group_preset_origin',true);
 if($owned==='' && $origin==='')commercial_tier_admin_redirect('not_managed');
 if($action==='reset'){
  $snapshot=get_term_meta($id,'_booking_experience_group_factory_snapshot_v1',true);
  if(!is_array($snapshot))$snapshot=get_term_meta($id,'_booking_experience_group_clone_snapshot_v1',true);
  if(!is_array($snapshot))commercial_tier_admin_redirect('no_snapshot');
  $label=$snapshot['label'];$min=(int)$snapshot['min'];$max=(int)$snapshot['max'];
  $enabled=true;
 }else{
  $label=sanitize_text_field(wp_unslash((string)($_POST['label']??'')));
  $min=filter_var($_POST['min']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>999]]);
  $max=filter_var($_POST['max']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>999]]);
  $enabled=($_POST['enabled']??'')==='1';
 }
 if($label===''||mb_strlen($label)>100||$min===false||$max===false||$max<$min)
  commercial_tier_admin_redirect('invalid_bounds');
 if($action==='clone'){
  $slug=sanitize_title((string)($_POST['clone_slug']??''));
  if(!preg_match('/^custom-[a-z0-9-]{5,60}$/D',$slug)||get_term_by('slug',$slug,'group-size-tiers'))
   commercial_tier_admin_redirect('clone_slug_invalid');
  $clone_label=$label===$term->name?$label.' (Copy)':$label;
  $new=wp_insert_term($clone_label,'group-size-tiers',['slug'=>$slug,
   'description'=>'Custom copy of a reusable Group Tier preset; pricing is independently approved']);
  if(is_wp_error($new))commercial_tier_admin_redirect($new->get_error_code());
  $id=(int)$new['term_id'];
  update_term_meta($id,'_booking_experience_group_preset_origin',$owned?:$origin);
  update_term_meta($id,'_booking_experience_group_clone_snapshot_v1',
   ['label'=>$label,'min'=>$min,'max'=>$max]);
 }elseif($action==='update'||$action==='reset'){
  $up=wp_update_term($id,'group-size-tiers',['name'=>$label]);
  if(is_wp_error($up))commercial_tier_admin_redirect($up->get_error_code());
 }else commercial_tier_admin_redirect('invalid_operation');
 update_term_meta($id,'tier_min',$min);
 update_term_meta($id,'tier_max',$max);
 update_term_meta($id,'tier_enabled',$enabled?'1':'0');
 // Price rules remain in existing JetEngine Option Page; no auto write here.
 commercial_tier_admin_redirect($action==='clone'?'cloned':($action==='reset'?'reset':'updated'));
});
function commercial_tier_admin_page(){
 if(!current_user_can('manage_woocommerce'))wp_die('Forbidden','',['response'=>403]);
 $url=admin_url('admin-post.php');
 echo '<div class="wrap"><h1>Editable Commercial Tier Presets</h1>';
 echo '<p>Presets define eligible traveler ranges and guide service classification only. No automatic surcharge, Rate, supplier cost, currency conversion or inventory requirement.</p>';
 if(isset($_GET['preset_result']))echo '<p><strong>'.esc_html(sanitize_key((string)$_GET['preset_result'])).'</strong></p>';
 echo '<form method="post" action="'.esc_url($url).'">';
 echo '<input type="hidden" name="action" value="booking_commercial_tier_preset">';
 wp_nonce_field('commercial_tier_presets','commercial_tier_nonce');
 echo '<button class="button" name="operation" value="seed">Install missing defaults (preserve edits)</button></form>';
 echo '<h2>Group Tier ranges</h2>';
 foreach(get_terms(['taxonomy'=>'group-size-tiers','hide_empty'=>false])?:[] as $t){
  if(!$t instanceof \WP_Term||get_term_meta($t->term_id,'_booking_experience_qa_pricing_fixture',true)!=='')continue;
  if(!get_term_meta($t->term_id,'_booking_experience_group_preset_code',true) &&
     !get_term_meta($t->term_id,'_booking_experience_group_preset_origin',true))continue;
  $min=(int)get_term_meta($t->term_id,'tier_min',true);$max=(int)get_term_meta($t->term_id,'tier_max',true);
  echo '<form method="post" action="'.esc_url($url).'" style="padding:12px;border:1px solid #dcdcde;margin:8px 0">';
  echo '<input type="hidden" name="action" value="booking_commercial_tier_preset">';
  echo '<input type="hidden" name="term_id" value="'.(int)$t->term_id.'">';
  wp_nonce_field('commercial_tier_presets','commercial_tier_nonce');
  echo '<label>Name <input name="label" value="'.esc_attr($t->name).'" required></label> ';
  echo '<label>Min <input type="number" name="min" min="1" max="999" value="'.$min.'" required></label> ';
  echo '<label>Max <input type="number" name="max" min="1" max="999" value="'.$max.'" required></label> ';
  echo '<label><input type="checkbox" name="enabled" value="1" '.checked(get_term_meta($t->term_id,'tier_enabled',true),'1',false).'>Eligible when explicitly attached to Tour</label><p>';
  echo '<button class="button button-primary" name="operation" value="update">Save</button> ';
  echo '<button class="button" name="operation" value="reset">Reset to snapshot</button> ';
  echo '<input name="clone_slug" placeholder="custom-new-group" pattern="custom-[a-z0-9-]+"> ';
  echo '<button class="button" name="operation" value="clone">Save as New</button></p></form>';
 }
 echo '<h2>Guide Language Tiers</h2><p>Classify existing language terms rather than duplicate them. All tiers have zero automatic financial effect.</p>';
 foreach(get_terms(['taxonomy'=>'guide-languages','hide_empty'=>false])?:[] as $term){
  if(!$term instanceof \WP_Term||get_term_meta($term->term_id,'_booking_experience_qa_pricing_fixture',true)!=='')continue;
  echo '<form method="post" action="'.esc_url($url).'" style="margin:8px 0">';
  echo '<input type="hidden" name="action" value="booking_commercial_tier_preset">';
  echo '<input type="hidden" name="term_id" value="'.(int)$term->term_id.'">';
  wp_nonce_field('commercial_tier_presets','commercial_tier_nonce');
  echo '<strong>'.esc_html($term->name).'</strong> <select name="tier">';
  $active=pricing_preset_language_tier($term->term_id);
  foreach(commercial_guide_factory() as $code=>$choice)echo '<option value="'.esc_attr($code).'" '.selected($code,$active,false).'>'.esc_html($choice['label']).'</option>';
  echo '</select> <button class="button" name="operation" value="guide">Save classification</button></form>';
 }
 echo '<h2>Price-source presets (no sale amount)</h2>';
 foreach(commercial_source_factory() as $domain=>$models)echo '<p><strong>'.esc_html(ucfirst($domain)).'</strong>: '.esc_html(implode(', ',$models)).'</p>';
 echo '<h2>Price rule drafts</h2><p>Group and guide presets start from a neutral 100% base-price recipe, disabled and unapproved. They are never attached to a Rate automatically. Accommodation and Transport templates intentionally have no monetary amount.</p>';
 echo '<p><a class="button" href="'.esc_url(admin_url('admin.php?page=booking-experience-pricing-presets')).'">Edit / Save as New / Reset financial strategy templates</a></p>';
 echo '<p>Commercial prices and margin/discount rules must be configured on the actual Rate and approved separately. Inventory remains optional for pricing.</p></div>';
}
