<?php
namespace BookingExperience;
if(!defined('ABSPATH'))return;
/** One read-only preview surface. No price, stock or payment supplied by client. */
add_action('rest_api_init',static function(){
 register_rest_route('booking-experience/v1','/quote-preview',[
  'methods'=>'POST','permission_callback'=>'__return_true',
  'callback'=>static function(\WP_REST_Request $r){
   $v=$r->get_json_params();
   if(!is_array($v)||array_diff(array_keys($v),[
     'domain','rate_id','transport_id','checkin','checkout','rooms','adults',
     'children','child_ages','room_occupancy','quantities','addons','travel_date','context','extras','passenger_context']))
     return new \WP_Error('unified_quote_payload_invalid','Invalid quote request',['status'=>422]);
   $domain=$v['domain']??null;
   if(!in_array($domain,['accommodation','transportation'],true))
     return new \WP_Error('unified_quote_domain_invalid','Unknown domain',['status'=>422]);
   $target=absint($domain==='accommodation'?($v['rate_id']??0):($v['transport_id']??0));
   $is_qa=get_post_meta($target,'_booking_experience_qa_pricing_fixture',true)!=='';
   if($domain==='accommodation'&&get_post_type($target)==='property-rates'){
    $parent=absint(get_post_meta($target,'prop_related_property_id',true));
    $is_qa=$is_qa || get_post_meta($parent,'_booking_experience_qa_pricing_fixture',true)!=='';
   }
   $post=get_post($target);
   if($post&&$post->post_password!==''&&!current_user_can('manage_woocommerce'))
     return new \WP_Error('unified_protected_not_public','Not found',['status'=>404]);
   if($is_qa&&!current_user_can('manage_woocommerce'))
     return new \WP_Error('unified_qa_not_public','Not found',['status'=>404]);
   if($domain==='accommodation'){
    if(!$target || array_diff(array_keys($v),[
     'domain','rate_id','checkin','checkout','rooms','adults','children',
     'room_occupancy','addons']))
     return new \WP_Error('unified_quote_fields_invalid','Invalid stay fields',['status'=>422]);
    $input=$v;unset($input['domain']);
    $result=unified_accommodation_preview($input);
   }else{
    if(!$target||array_diff(array_keys($v),[
     'domain','transport_id','rate_id','travel_date','context','quantities','extras','passenger_context']))
     return new \WP_Error('unified_quote_fields_invalid','Invalid transport fields',['status'=>422]);
    $day=$v['travel_date']??null;
    if(!is_string($day)||!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$day)||
      !checkdate((int)substr($day,5,2),(int)substr($day,8,2),(int)substr($day,0,4))||
      $day<wp_date('Y-m-d'))
     return new \WP_Error('transport_quote_date_invalid','Travel date required',['status'=>422]);
    $context=$v['context']??'standalone';
    if(!in_array($context,['standalone','tour_component'],true))
     return new \WP_Error('transport_quote_context_invalid','Invalid context',['status'=>422]);
    // Public tour selection requires a signed, validated tour relationship.
    // Until then, restrict tour-component quote-preview to editorial staff.
    if($context==='tour_component'&&!current_user_can('edit_posts'))
     return new \WP_Error('transport_tour_context_unverified','Not found',['status'=>404]);
    $rid=$v['rate_id']??0;
    if(!is_int($rid)||$rid<0)return new \WP_Error('transport_quote_rate_invalid','Invalid Rate',['status'=>422]);
    $extras=$v['extras']??[];
    if(!is_array($extras)||!array_is_list($extras))
     return new \WP_Error('transport_quote_extras_invalid','Invalid Extras',['status'=>422]);
    $result=unified_transport_preview($target,$v['quantities']??[],$rid,$day,$context,$extras,$v['passenger_context']??null);
   }
   if(is_wp_error($result))return new \WP_Error($result->get_error_code(),'Quote unavailable',['status'=>422]);
   return rest_ensure_response($result);
  }
 ]);
});
