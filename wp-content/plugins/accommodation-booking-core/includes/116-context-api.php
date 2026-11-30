<?php
/** Read-only token issuance for registered context providers. */
namespace BookingContext;
if (!defined('ABSPATH')) return;

add_action('rest_api_init',static function() {
 register_rest_route('booking-context/v1','/issue',[
  'methods'=>'POST',
  'permission_callback'=>'__return_true',
  'callback'=>static function(\WP_REST_Request $request){
   $input=$request->get_json_params();
   if(!is_array($input)||!is_string($input['provider']??null)||
      !is_array($input['selection']??null))
    return new \WP_Error('context_request_invalid','Invalid context',['status'=>422]);
   $result=issue($input['provider'],$input['selection']);
   if(is_wp_error($result))return new \WP_Error('context_unavailable','Context unavailable',['status'=>403]);
   return rest_ensure_response($result);
  }
 ]);
});
