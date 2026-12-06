<?php
/**
 * Neutral Product Service Channel Policy for the Local Commerce Lab.
 * One JetEngine Options Page `service-activation` remains the source of truth.
 * Modes: standalone_and_tour / tour_only / disabled. For existing settings,
 * `active_services` retains its historical public+tour behavior until a mode
 * has explicitly been saved. Unit and Rate CPTs inherit their owner service.
 */
if(!defined('ABSPATH'))return;
// Registration is independent of commercial mode; missing configuration remains disabled.
function service_channel_owner($key){
 $types=[
  'tours'=>'tours','tours-and-activities'=>'tours','tour-rates'=>'tours',
  'properties'=>'properties','units'=>'properties','property-rates'=>'properties',
  'accommodation'=>'properties',
  'transportations'=>'transportations','transport-rates'=>'transportations',
  'transportation'=>'transportations',
  'train_line'=>'transportations','stations'=>'transportations',
  'shared-vehicle-lines'=>'transportations',
  'visas'=>'visas','travel-visa'=>'visas'
 ];
 // Registered navigation services extend the legacy aliases without changing
 // their ownership. Reject malformed and conflicting catalog entries.
 if(!is_string($key)||$key==='')return null;
 if(isset($types[$key]))return $types[$key];
 if(!function_exists('product_navigation_registry'))return null;
 $registry=product_navigation_registry();
 if(!is_array($registry))return null;
 $matched=null;
 foreach($registry as $owner=>$entry){
  if(!is_string($owner)||$owner===''||!is_array($entry))continue;
  $postType=$entry['post_type']??null;
  if(!is_string($postType)||$postType==='')continue;
  if($key!==$owner&&$key!==$postType)continue;
  // A catalog entry cannot override a historical owner or its CPT alias.
  if(isset($types[$owner])&&$types[$owner]!==$owner)continue;
  if(isset($types[$postType])&&$types[$postType]!==$owner)continue;
  if($matched!==null&&$matched!==$owner)return null;
  $matched=$owner;
 }
 return $matched;
}
function service_channel_mode($key){
 $owner=service_channel_owner($key);
 if(!$owner)return 'disabled';
 $settings=get_option('service-activation',[]);
 if(!is_array($settings))$settings=[];
 // Native JetEngine select fields are the management UI; older map is accepted.
 $direct=$settings[$owner.'_channel_mode']??null;
 if($direct!==null&&$direct!==''){
  return is_string($direct)&&in_array($direct,['standalone_and_tour','tour_only','disabled'],true)
    ?$direct:'disabled';
 }
 $modes=$settings['service_channel_modes']??[];
 if(is_array($modes)&&array_key_exists($owner,$modes)&&$modes[$owner]!==''){
  return is_string($modes[$owner])&&in_array($modes[$owner],['standalone_and_tour','tour_only','disabled'],true)
    ?$modes[$owner]:'disabled';
 }
 // Backward-compatible: absent mode never silently activates a disabled service.
 return in_array($owner,(array)($settings['active_services']??[]),true)?'standalone_and_tour':'disabled';
}
/** Read-only service policy contract. No implicit activation or writes. */
function service_policy_read($key){
 $owner=service_channel_owner($key);
 if(!$owner)return ['recognized'=>false,'owner'=>null,'mode'=>'disabled','channels'=>[]];
 $mode=service_channel_mode($owner);
 return ['recognized'=>true,'owner'=>$owner,'mode'=>$mode,'channels'=>[
  'standalone'=>$mode==='standalone_and_tour',
  'tour_component'=>$mode==='standalone_and_tour'||$mode==='tour_only',
  'destination_discovery'=>$mode==='standalone_and_tour'||$mode==='tour_only',
 ]];
}
/** Validate an explicit owner/mode change without persisting it. */
function service_policy_validate($key,$mode){
 $owner=service_channel_owner($key);
 if(!$owner)return ['valid'=>false,'reason'=>'unknown_service','owner'=>null];
 if(!is_string($mode)||!in_array($mode,['standalone_and_tour','tour_only','disabled'],true))
  return ['valid'=>false,'reason'=>'invalid_mode','owner'=>$owner];
 return ['valid'=>true,'reason'=>null,'owner'=>$owner,'mode'=>$mode];
}
/** A read-only plan. Execution authority and persistence belong to the owner. */
function service_policy_plan($key,$mode){
 $validation=service_policy_validate($key,$mode);
 if(!$validation['valid'])return $validation;
 $owner=$validation['owner'];
 $current=service_channel_mode($owner);
 return ['valid'=>true,'owner'=>$owner,'before'=>$current,'after'=>$mode,
  'changed'=>$current!==$mode,'option'=>'service-activation',
  'field'=>$owner.'_channel_mode'];
}
/** Authorized option mutation; rejects stale plans and verifies readback. */
function service_policy_apply($key,$mode,$expectedBefore){
 $validation=service_policy_validate($key,$mode);
 if(!$validation['valid'])return ['applied'=>false,'reason'=>$validation['reason']];
 if(!function_exists('current_user_can')||!current_user_can('manage_options'))
  return ['applied'=>false,'reason'=>'forbidden'];
 if(!is_string($expectedBefore)||!in_array($expectedBefore,['standalone_and_tour','tour_only','disabled'],true))
  return ['applied'=>false,'reason'=>'stale_plan'];
 // Serialize cooperating writers across database connections sharing this MySQL server.
 // JetEngine or other writers bypassing this lock are not covered.
 // Never fall back to an unguarded read/modify/write when locking is unavailable.
 global $wpdb;
 if(!is_object($wpdb)||!method_exists($wpdb,'get_var')||!method_exists($wpdb,'prepare'))
  return ['applied'=>false,'reason'=>'lock_unavailable'];
 $site=function_exists('get_current_blog_id')?(int)get_current_blog_id():1;
 $lock='mad4b:service-policy:'.md5((string)($wpdb->prefix??'wp_').':'.$site);
 if((string)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, %d)',$lock,5))!=='1')
  return ['applied'=>false,'reason'=>'lock_unavailable'];
 try{
  // A competing request may have changed the option while this request
  // waited for the lock. Discard the local option caches before re-reading.
  if(function_exists('wp_cache_delete')){
   wp_cache_delete('service-activation','options');
   wp_cache_delete('alloptions','options');
   wp_cache_delete('notoptions','options');
  }
  $settings=get_option('service-activation',[]);
  if(!is_array($settings))return ['applied'=>false,'reason'=>'invalid_storage'];
  $plan=service_policy_plan($validation['owner'],$mode);
  if($plan['before']!==$expectedBefore)return ['applied'=>false,'reason'=>'stale_plan'];
  if(!$plan['changed'])return ['applied'=>true,'changed'=>false,'verified'=>true,'mode'=>$mode];
  $settings[$plan['field']]=$mode;
  if(!update_option('service-activation',$settings))return ['applied'=>false,'reason'=>'write_failed'];
  // Verify against a fresh option read, not a potentially stale in-request cache.
  if(function_exists('wp_cache_delete')){
   wp_cache_delete('service-activation','options');
   wp_cache_delete('alloptions','options');
   wp_cache_delete('notoptions','options');
  }
  $actual=service_channel_mode($plan['owner']);
  return ['applied'=>$actual===$mode,'changed'=>true,'verified'=>$actual===$mode,
   'mode'=>$actual,'reason'=>$actual===$mode?null:'readback_mismatch'];
 }finally{
  $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$lock));
 }
}
function service_channel_allowed($key,$channel){
 if(!in_array($channel,['standalone','tour_component','destination_discovery'],true))return false;
 $mode=service_channel_mode($key);
 // Discovery is read-only inquiry: it never permits standalone quotes or checkout.
 return $mode==='standalone_and_tour'||($mode==='tour_only'&&in_array($channel,['tour_component','destination_discovery'],true));
}
/** Server-verified rendering context; do not accept a GET param claiming Tour context. */
function service_visible_in_current_page($key){
 // An exact linked transport rendered in the shared, guarded Tour Quick View
 // is a Tour component, not an independently activated standalone service.
 if($key==='transportations'
   &&class_exists('MAD4B_Extra_Quick_Preview_V1',false)
   &&MAD4B_Extra_Quick_Preview_V1::scoped_transport_query_allowed())return true;
 // Authenticated editor Draft Preview: read-only Tour-linked transport display.
 // The transport channel must be enabled for Tour components. Guest discovery,
 // standalone pages, price/checkout and the activation policy are unchanged.
 if($key==='transportations' && !is_admin() && !wp_doing_ajax()
   && (!defined('REST_REQUEST') || !REST_REQUEST)
   && service_channel_allowed('transportations','tour_component')){
   global $wp_the_query;
   if($wp_the_query instanceof WP_Query
     && $wp_the_query->is_preview()
     && $wp_the_query->is_singular('tours-and-activities')){
     $tour=absint($wp_the_query->get_queried_object_id());
     if($tour && get_post_status($tour)==='draft'
       && is_user_logged_in() && current_user_can('edit_post',$tour)
       && (string)get_post_meta($tour,'tour_mode',true)==='cruise_tour'){
       foreach([
         'tour_vehicles_transport_status'=>'vehicles_transport_services',
         'tour_train_transport_status'=>'train_transport_services',
         'tour_air_transport_status'=>'air_transport_services'] as $flag=>$field){
         if((string)get_post_meta($tour,$flag,true)!=='1')continue;
         $ids=get_post_meta($tour,$field,true);
         if(is_string($ids))$ids=maybe_unserialize($ids);
         if(is_string($ids))$ids=explode(',',$ids);
         if(!is_array($ids)||count($ids)>80)continue;
         foreach($ids as $id)if(is_scalar($id)&&ctype_digit(trim((string)$id))
           &&(int)$id>0 &&get_post_type((int)$id)==='transportations')return true;
       }
     }
   }
 }
 // Keep the WordPress and Elementor editing experience intact even when the
 // public service is unavailable. This never relaxes checkout/quote policy.
 $editor=current_user_can('edit_posts')&&is_admin();
 if($editor)return true;
 if(service_channel_allowed($key,'standalone'))return true;
 if(!service_channel_allowed($key,'tour_component'))return false;
 // The signed AJAX render and the published main Tour share one authority.
 return function_exists('shared_product_verified_presentation_tour_id') && shared_product_verified_presentation_tour_id()>0;
}
