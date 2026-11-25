<?php
/** Optional travel-stay provider, isolated from the generic context engine. */
namespace BookingContext;
if (!defined('ABSPATH'))return;
/** Tour/stay is one adapter, not the platform's product taxonomy. */
function resolve_tour_stay($selection) {
 $allowed=['tour_rate_id','property_id','unit_id','stage_key'];
 if (array_diff(array_keys($selection),$allowed)) return new \WP_Error('context_selection_unknown');
 foreach (['tour_rate_id','property_id','unit_id'] as $key) {
  if (!isset($selection[$key]) || !is_scalar($selection[$key]) ||
      !ctype_digit((string)$selection[$key]) || (int)$selection[$key]<1) return new \WP_Error('context_selection_missing');
 }
 $stage=$selection['stage_key']??'';
 if (!is_string($stage)) return new \WP_Error('context_selection_stage_invalid');
 if (!function_exists('abk_tour_unit_context_resolve'))return new \WP_Error('context_provider_unavailable');
 $result=\abk_tour_unit_context_resolve(
  (int)$selection['tour_rate_id'],(int)$selection['property_id'],(int)$selection['unit_id'],$stage
 );
 if(is_wp_error($result))return $result;
 return [
  'selection'=>[
   'tour_rate_id'=>(int)$result['tour_rate_id'],
   'property_id'=>(int)$result['property_id'],
   'unit_id'=>(int)$result['unit_id'],
   'stage_key'=>(string)$result['stage_key'],
  ],
  'resource_type'=>'rate',
  'resource_ids'=>array_values(array_map('intval',$result['verified_rate_ids'])),
  'details'=>$result
 ];
}


function render_tour_stay_rates($context, $raw) {
 $selection=$context['selection']??[];
 if(!isset($selection['unit_id'],$selection['property_id']) ||
    !function_exists('abk_verified_jsf_unit_response')) return new \WP_Error('context_renderer_unavailable');
 return \abk_verified_jsf_unit_response((int)$selection['unit_id'],$raw,(int)$selection['property_id']);
}


add_filter('booking_context_providers',static function($providers){
 if(!is_array($providers))$providers=[];
 $providers['tour_stay']=__NAMESPACE__.'\\resolve_tour_stay';
 return $providers;
},10);
add_filter('booking_context_filter_contracts',static function($contracts){
 if(!is_array($contracts))$contracts=[];
 $contracts[]=[
  'provider'=>'jet-engine/abk_unit_rate_grid',
  'query_id'=>'abk_unit_rate_grid',
  'candidate_query'=>'abk_unit_rate_candidates_unverified',
  'listing_id'=>absint(get_option('abk_unit_rate_preview_listing_id',0)),
  'context_provider'=>'tour_stay',
  'denial_code'=>'abk_unit_rate_ajax_context_not_certified',
  'renderer'=>__NAMESPACE__.'\\render_tour_stay_rates'
 ];
 return $contracts;
},10);
