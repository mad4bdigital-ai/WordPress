<?php
namespace BookingExperience;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/** Portable WordPress admin UI; permissions and WooCommerce menu fallback are capability-driven. */
if(!defined('ABSPATH'))return;
add_action('admin_menu',static function(){
 add_submenu_page(class_exists('\\WooCommerce')?'woocommerce':'tools.php','Booking Experience Policies','Extend · Booking Experience','manage_options',
  'booking-experience',__NAMESPACE__.'\\booking_experience_options_screen');
},50);
function booking_experience_admin_fields($raw,$inherited=false){
 $schema=booking_experience_policy_fields();
 $labels=[
  'display_mode'=>'Customer experience',
  'inquiry_form_id'=>'Inquiry Fluent Form ID',
  'booking_form_id'=>'Booking Request Fluent Form ID',
  'payment_plan'=>'Advance-payment policy (preview only)'
 ];
 foreach($schema as $key=>$choices){
  $name=$inherited?'booking_experience_global['.$key.']':'booking_experience_policy['.$key.']';
  $current=$raw[$key]??'';
  echo '<p><label for="'.esc_attr($name).'"><strong>'.esc_html($labels[$key]).'</strong></label><br>';
  echo '<select name="'.esc_attr($name).'" id="'.esc_attr($name).'" style="min-width:250px">';
  if(!$inherited)echo '<option value="">Inherit previous level</option>';
  if($choices==='form'){
   if($inherited)echo '<option value="0" '.selected((string)$current,'0',false).'>Not configured (safe default)</option>';
   foreach(booking_experience_published_forms() as $entry){
    $id=(int)$entry['id'];
    echo '<option value="'.esc_attr($id).'" '.selected((string)$current,(string)$id,false).'>'.esc_html('#'.$id.' · '.$entry['title']).'</option>';
   }
   if($current && !booking_experience_form_available($current))
    echo '<option value="'.esc_attr($current).'" selected>Unavailable form #'.esc_html($current).' (requires correction)</option>';
  }else{
   foreach($choices as $v)
    echo '<option value="'.esc_attr($v).'" '.selected((string)$current,$v,false).'>'.esc_html(str_replace('_',' ',ucwords($v,'_'))).'</option>';
  }
  echo '</select></p>';
 }
}
function booking_experience_published_forms(){
 global $wpdb;
 if(!shortcode_exists('fluentform'))return [];
 $table=$wpdb->prefix.'fluentform_forms';
 $forms=$wpdb->get_results("SELECT id,title FROM $table WHERE status='published' ORDER BY id ASC LIMIT 500",ARRAY_A);
 return is_array($forms)?$forms:[];
}
function booking_experience_form_name($id){
 global $wpdb;$table=$wpdb->prefix.'fluentform_forms';
 $name=$wpdb->get_var($wpdb->prepare("SELECT title FROM $table WHERE id=%d LIMIT 1",absint($id)));
 return is_string($name)?$name:'Unknown';
}
function booking_experience_options_screen(){
 if(!current_user_can('manage_options'))wp_die('Permission denied');
 $raw=get_option('booking_experience_global_policy',null);
 if($raw===null)$raw=get_option('_shared_lab_booking_global_policy',[]);
 $policy=array_replace(booking_experience_global_defaults(),is_array($raw)?$raw:[]);
 echo '<div class="wrap"><h1>Booking Experience · Fluent Forms</h1>';
 echo '<p>Read-only business previews. Real payments and WC Cart/Checkout remain blocked until approved.</p>';
 echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'">';
 echo '<input type="hidden" name="action" value="booking_experience_options">';
 wp_nonce_field('booking_experience_options');
 booking_experience_admin_fields($policy,true);
 booking_experience_render_type_settings();
 submit_button('Save experience defaults');
 echo '</form><p>Company overrides: edit a DMC entry. Product overrides: edit Tour, Property, Unit, or Rate.</p>';
 echo '</div>';
}
add_action('admin_post_booking_experience_options',static function(){
 if(!current_user_can('manage_options'))wp_die('Permission denied',403);
 check_admin_referer('booking_experience_options');
 $raw=$_POST['booking_experience_global']??[];
 if(!is_array($raw))wp_die('Invalid submitted policy',422);
 $safe=[];
 foreach(array_keys(booking_experience_policy_fields()) as $k){
  if(isset($raw[$k])&&is_string($raw[$k]))$safe[$k]=sanitize_text_field(wp_unslash($raw[$k]));
 }
 $p=booking_experience_policy_validate($safe,false);
 if(is_wp_error($p))wp_die(esc_html($p->get_error_code()),422);
 // Never automatically turn on payment gateways or alter Fluent Forms definitions.
 $types=booking_experience_save_type_request();
 if(is_wp_error($types))wp_die(esc_html($types->get_error_code()),422);
 update_option('booking_experience_global_policy',$p,false);
 wp_safe_redirect(add_query_arg(['page'=>'booking-experience','updated'=>'1'],admin_url('admin.php')));
 exit;
});
add_action('add_meta_boxes',static function(){
 foreach(array_values(array_unique(array_merge(['dmcs'],booking_experience_managed_types()))) as $type){
  if($type==='product')continue;
  if(!post_type_exists($type))continue;
  if(booking_experience_cpt_product_panel($type))continue;
  $extended=booking_experience_type_is_managed($type);
  add_meta_box('booking_experience_policy',$extended?'Extend · Booking':'Inquiry / Booking Experience',
   __NAMESPACE__.'\\booking_experience_metabox',$type,$extended?'normal':'side',
   $extended?'high':'default');
 }
});
function booking_experience_metabox($post){
 if(!current_user_can('edit_post',$post->ID))return;
 wp_nonce_field('booking_experience_post_'.$post->ID,'booking_experience_nonce');
 $raw=booking_experience_policy_on($post->ID);
 if(is_wp_error($raw)){echo '<p>Invalid saved policy. Correct manually before publishing.</p>';return;}
 echo '<p>Overrides per field. Blank inherits company/site, or parent product for Rates and Units.</p>';
 booking_experience_admin_fields($raw);
 if(in_array($post->post_type,['properties','tours-and-activities'],true)){
  $company=(int)get_post_meta($post->ID,'_booking_experience_company_id',true);
  if(!$company)$company=(int)get_post_meta($post->ID,'_shared_lab_booking_company_id',true);
  echo '<p><label for="booking_experience_company_input"><strong>Company (published DMC ID)</strong></label><br>';
  echo '<input type="number" min="0" step="1" id="booking_experience_company_input" name="booking_experience_company_input" value="'.esc_attr($company?:'').'" style="max-width:100%" placeholder="Use site default"></p>';
 }
 echo '<p><small>Selected deposit percentage is illustrative only, never a payment trigger.</small></p>';
 if(booking_experience_type_is_managed($post->post_type))market_rule_editor_link($post->ID);
}
add_action('save_post',static function($post_id,$post,$update){
 if(wp_is_post_revision($post_id)||wp_is_post_autosave($post_id))return;
 if($post->post_type!=='dmcs'&&!booking_experience_type_is_managed($post->post_type))return;
 if($post->post_type!=='dmcs'&&booking_experience_cpt_product_panel($post->post_type))return;
 if(empty($_POST['booking_experience_nonce'])||!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['booking_experience_nonce'])),'booking_experience_post_'.$post_id)
   ||!current_user_can('edit_post',$post_id))return;
 $raw=$_POST['booking_experience_policy']??[];
 if(!is_array($raw))return;
 $data=[];
 foreach(array_keys(booking_experience_policy_fields()) as $key){
  if(isset($raw[$key])&&is_string($raw[$key]))$data[$key]=sanitize_text_field(wp_unslash($raw[$key]));
 }
 $safe=booking_experience_policy_validate($data,true);
 if(is_wp_error($safe))return;
 if($safe)update_post_meta($post_id,'_booking_experience_policy',$safe);
 else delete_post_meta($post_id,'_booking_experience_policy');
 if(in_array($post->post_type,['properties','tours-and-activities'],true)&&isset($_POST['booking_experience_company_input'])){
  $id=absint($_POST['booking_experience_company_input']);
  if(!$id)delete_post_meta($post_id,'_booking_experience_company_id');
  elseif(get_post_type($id)==='dmcs'&&get_post_status($id)==='publish')update_post_meta($post_id,'_booking_experience_company_id',$id);
 }
},20,3);

/** Interactive no-save QA without changing any saved company/product policy. */
add_action('admin_menu',static function(){
 add_submenu_page(class_exists('\\WooCommerce')?'woocommerce':'tools.php','Booking Experience QA','Extend · Booking QA','manage_options',
  'booking-experience-preview',__NAMESPACE__.'\\booking_experience_preview_page');
},51);
function booking_experience_preview_page(){
 if(!current_user_can('manage_options'))wp_die('Permission denied');
 $mode=sanitize_key((string)($_GET['mode']??'dual_tabs'));
 $plan=sanitize_key((string)($_GET['plan']??'deposit_25'));
 $modes=['inquiry_only','booking_only','dual_tabs','dual_select'];
 $plans=['request_only','deposit_25','deposit_50','full_100'];
 if(!in_array($mode,$modes,true))$mode='dual_tabs';
 if(!in_array($plan,$plans,true))$plan='deposit_25';
 $product=absint($_GET['post_id']??0);
 if(!booking_experience_type_is_managed(get_post_type($product))){
  $choices=get_posts(['post_type'=>booking_experience_managed_types(),'post_status'=>'publish','posts_per_page'=>1,'fields'=>'ids','suppress_filters'=>true]);
  $product=$choices?(int)$choices[0]:0;
 }
 $stored=get_option('booking_experience_global_policy',null);
 if($stored===null)$stored=get_option('_shared_lab_booking_global_policy',[]);
 $base=array_replace(booking_experience_global_defaults(),is_array($stored)?$stored:[]);
 $demo=array_replace($base,['display_mode'=>$mode,'payment_plan'=>$plan]);
 add_filter('pre_option_booking_experience_global_policy',static fn()=> $demo);
 echo '<div class="wrap"><h1>Experience QA · No checkout authority</h1>';
 echo '<form method="get"><input type="hidden" name="page" value="booking-experience-preview">';
 echo '<p><label>Product ID <input type="number" name="post_id" min="1" value="'.esc_attr($product).'"></label> ';
 echo '<label>Experience <select name="mode">';
 foreach($modes as $v)echo '<option value="'.esc_attr($v).'" '.selected($v,$mode,false).'>'.esc_html($v).'</option>';
 echo '</select></label> <label>Deposit preview <select name="plan">';
 foreach($plans as $v)echo '<option value="'.esc_attr($v).'" '.selected($v,$plan,false).'>'.esc_html($v).'</option>';
 echo '</select></label> <button class="button button-secondary">Update QA preview</button></p></form>';
 echo '<p><strong>This page never saves its demo settings.</strong> Quotes and amount breakdowns are informational only.</p>';
 echo '<div style="max-width:940px">';
 if($product)echo do_shortcode('[booking_experience_panel post_id="'.$product.'"]');
 else echo '<p>No eligible published Tours or Properties. Configure forms to preview this feature.</p>';
 echo '</div></div>';
}
