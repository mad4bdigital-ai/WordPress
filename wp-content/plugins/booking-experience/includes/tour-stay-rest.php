<?php
namespace BookingExperience;
if(!defined('ABSPATH'))return;
function tour_stay_public_rate($id){
 $id=absint($id);$p=get_post($id);
 if(!$p||$p->post_type!=='tour-rates'||$p->post_status!=='publish')
  return new \WP_Error('tour_stay_rate_not_public','Not found',['status'=>404]);
 // A published rate is not independently public if its owning Tour is unavailable.
 $tour_id=absint(get_post_meta($id,'related_tour_id',true));
 $tour=$tour_id?get_post($tour_id):null;
 $staff=current_user_can('manage_woocommerce');
 if(!$tour||$tour->post_type!=='tours-and-activities'||
    (!$staff&&($tour->post_status!=='publish'||$tour->post_password!==''))||
    (!$staff&&function_exists('service_channel_allowed')&&
      !\service_channel_allowed('tours','standalone')))
  return new \WP_Error('tour_stay_tour_not_public','Not found',['status'=>404]);

 if($p->post_password!==''&&!current_user_can('manage_woocommerce'))
  return new \WP_Error('tour_stay_rate_protected','Not found',['status'=>404]);
 if(!current_user_can('manage_woocommerce')){
  if(get_post_meta($id,'_booking_experience_qa_pricing_fixture',true)!=='')
   return new \WP_Error('tour_stay_qa_hidden','Not found',['status'=>404]);
  $tour=absint(get_post_meta($id,'related_tour_id',true));
  if(get_post_meta($tour,'_booking_experience_qa_pricing_fixture',true)!=='')
   return new \WP_Error('tour_stay_qa_hidden','Not found',['status'=>404]);
 }
 return $p;
}
add_action('rest_api_init',static function(){
 register_rest_route('booking-experience/v1','/tour-stay-stage-inspection',[
  'methods'=>'GET','permission_callback'=>static function(\WP_REST_Request $r){$id=absint($r->get_param('rate_id'));return get_post_type($id)==='tour-rates'&&current_user_can('edit_post',$id);},
  'callback'=>static function(\WP_REST_Request $r){$result=tour_stay_stage_inspection(absint($r->get_param('rate_id')));return is_wp_error($result)?$result:rest_ensure_response($result);}
 ]);
 register_rest_route('booking-experience/v1','/tour-stay-options',[
  'methods'=>'GET','permission_callback'=>'__return_true',
  'callback'=>static function(\WP_REST_Request $r){
   $id=absint($r->get_param('rate_id'));
   $auth=tour_stay_public_rate($id);if(is_wp_error($auth))return $auth;
   $result=tour_stay_options($id);
   if(is_wp_error($result))return new \WP_Error($result->get_error_code(),'Options unavailable',['status'=>422]);
   if(!current_user_can('manage_woocommerce'))foreach($result['properties'] as $item){
    if(get_post_meta((int)$item['id'],'_booking_experience_qa_pricing_fixture',true)!=='')
     return new \WP_Error('tour_stay_qa_hidden','Not found',['status'=>404]);
   }
   if(!current_user_can('manage_woocommerce'))foreach($result['internal_transportations'] as $item){
    if(get_post_meta((int)$item['id'],'_booking_experience_qa_pricing_fixture',true)!=='')
     return new \WP_Error('tour_stay_qa_hidden','Not found',['status'=>404]);
   }
   return rest_ensure_response($result);
  }
 ]);
 register_rest_route('booking-experience/v1','/tour-stay-quote',[
  'methods'=>'POST','permission_callback'=>'__return_true',
  'callback'=>static function(\WP_REST_Request $r){
   $input=$r->get_json_params();
   if(!is_array($input))return new \WP_Error('tour_overlay_json_required','JSON required',['status'=>422]);
   $id=absint($input['tour_rate_id']??0);
   $auth=tour_stay_public_rate($id);if(is_wp_error($auth))return $auth;
   $catalog=tour_stay_options($id);
   if(is_wp_error($catalog))return new \WP_Error($catalog->get_error_code(),'Not available',['status'=>422]);
   if(!current_user_can('manage_woocommerce'))foreach($catalog['properties'] as $item){
    if(get_post_meta((int)$item['id'],'_booking_experience_qa_pricing_fixture',true)!=='')
     return new \WP_Error('tour_stay_qa_hidden','Not found',['status'=>404]);
   }
   if(!current_user_can('manage_woocommerce'))foreach($catalog['internal_transportations'] as $item){
    if(get_post_meta((int)$item['id'],'_booking_experience_qa_pricing_fixture',true)!=='')
     return new \WP_Error('tour_stay_qa_hidden','Not found',['status'=>404]);
   }
   $quote=tour_stay_overlay_quote($input);
   if(is_wp_error($quote))return new \WP_Error($quote->get_error_code(),'Invalid selection',['status'=>422]);
   return rest_ensure_response($quote);
  }
 ]);
});
