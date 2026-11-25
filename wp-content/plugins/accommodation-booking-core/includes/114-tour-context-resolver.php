<?php
/** Read-only, server-owned Tour → Property → Unit context. No booking or inventory promise. */
if (!defined('ABSPATH')) return;

function abk_tour_unit_context_resolve($tour_rate_id, $property_id, $unit_id, $stage_key='') {
 $tour_rate_id=absint($tour_rate_id); $property_id=absint($property_id); $unit_id=absint($unit_id);
 if (!$tour_rate_id || !$property_id || !$unit_id || !is_string($stage_key))
  return new WP_Error('tour_unit_context_invalid_input');
 if (!function_exists('service_channel_allowed') ||
     !service_channel_allowed('properties','tour_component'))
  return new WP_Error('tour_unit_component_disabled');
 if (!function_exists('BookingExperience\tour_stay_public_rate') ||
     !function_exists('BookingExperience\tour_stay_options') ||
     !function_exists('abk_unit_rate_listing'))
  return new WP_Error('tour_unit_provider_unavailable');
 $rate=\BookingExperience\tour_stay_public_rate($tour_rate_id);
 if(is_wp_error($rate))return new WP_Error('tour_unit_rate_unavailable');
 $options=\BookingExperience\tour_stay_options($tour_rate_id);
 if(is_wp_error($options)||!is_array($options))return new WP_Error('tour_unit_plan_unavailable');
 $tour_id=absint($options['tour_id']??0);
 $tour=get_post($tour_id);
 $types=apply_filters('booking_context_tour_post_types',['tours-and-activities','st_tours','st_activity'],$tour_rate_id);
 if(!is_array($types))return new WP_Error('tour_context_types_invalid');
 if(!$tour || $tour->post_status!=='publish' ||
    !in_array($tour->post_type,$types,true) ||
    (int)get_post_meta($tour_rate_id,'related_tour_id',true)!==$tour_id)
  return new WP_Error('tour_unit_tour_unavailable');
 if (!current_user_can('manage_woocommerce')) {
  foreach ([$tour_id,$tour_rate_id,$property_id,$unit_id] as $id)
   if(get_post_meta($id,'_booking_experience_qa_pricing_fixture',true)!=='')
    return new WP_Error('tour_unit_qa_hidden');
 }
 $plan=$options['plan']??null;
 if(!is_array($plan))return new WP_Error('tour_unit_plan_invalid');
 if(($plan['mode']??'')==='simple_or') {
  if($stage_key!=='' || !in_array($property_id,array_map('absint',$plan['properties']??[]),true))
   return new WP_Error('tour_unit_property_not_in_plan');
 } elseif(($plan['mode']??'')==='multi_stage') {
  if($stage_key==='' || !preg_match('/^[a-z0-9_-]{2,45}$/D',$stage_key))
   return new WP_Error('tour_unit_stage_required');
  $matching=0;
  foreach($plan['stages']??[] as $stage)
   if(($stage['key']??'')===$stage_key &&
      in_array($property_id,array_map('absint',$stage['properties']??[]),true))$matching++;
  if($matching!==1)return new WP_Error('tour_unit_stage_property_invalid');
 } else return new WP_Error('tour_unit_plan_mode_invalid');
 $p=$options['properties'][(string)$property_id]??null;
 if(!is_array($p)||absint($p['id']??0)!==$property_id)
  return new WP_Error('tour_unit_property_unavailable');
 $matched=0;
 foreach($p['units']??[] as $candidate)
  if(absint($candidate['unit_id']??0)===$unit_id)$matched++;
 if($matched!==1)return new WP_Error('tour_unit_not_related');
 $items=abk_unit_rate_listing($unit_id,$property_id);
 if(is_wp_error($items)||!is_array($items)||!$items)return new WP_Error('tour_unit_no_verified_rates');
 $ids=array_values(array_unique(array_map(static fn($i)=>absint($i['rate_id']??0),$items)));
 if(in_array(0,$ids,true))return new WP_Error('tour_unit_rate_identity_invalid');
 return [
  'version'=>1,'tour_id'=>$tour_id,'tour_rate_id'=>$tour_rate_id,
  'property_id'=>$property_id,'unit_id'=>$unit_id,'stage_key'=>$stage_key,
  'plan_mode'=>$plan['mode'],'verified_rate_ids'=>$ids,
  'availability_status'=>'not_checked','checkout_ready'=>false
 ];
}

/** Issue only after a fresh server-side resolution. Token grants read-only filtering. */
function abk_tour_unit_context_issue($tour_rate_id,$property_id,$unit_id,$stage_key=''){
 $resolved=abk_tour_unit_context_resolve($tour_rate_id,$property_id,$unit_id,$stage_key);
 if(is_wp_error($resolved))return $resolved;
 $now=time();
 $claims=[
  'v'=>1,'purpose'=>'unit-rate-filter-read-only','iat'=>$now,'exp'=>$now+600,
  'tour_rate_id'=>$resolved['tour_rate_id'],'tour_id'=>$resolved['tour_id'],
  'property_id'=>$resolved['property_id'],'unit_id'=>$resolved['unit_id'],
  'stage_key'=>$resolved['stage_key'],
  'locale'=>(string)apply_filters('wpml_current_language',get_locale())
 ];
 $encoded=rtrim(strtr(base64_encode(wp_json_encode($claims)),'+/','-_'),'=');
 $signature=hash_hmac('sha256',$encoded,wp_salt('auth'));
 return $encoded.'.'.$signature;
}
/** Revalidate source relations and public policy on every use, not merely HMAC. */
function abk_tour_unit_context_verify($token){
 if(!is_string($token)||strlen($token)>2048||
    !preg_match('/^([A-Za-z0-9_-]{10,1800})\.([a-f0-9]{64})$/D',$token,$m))
  return new WP_Error('tour_unit_token_invalid');
 if(!hash_equals(hash_hmac('sha256',$m[1],wp_salt('auth')),$m[2]))
  return new WP_Error('tour_unit_token_signature_invalid');
 $payload=json_decode(base64_decode(strtr($m[1],'-_','+/'),true),true);
 if(!is_array($payload)||($payload['v']??null)!==1||
    ($payload['purpose']??'')!=='unit-rate-filter-read-only'||
    !is_int($payload['iat']??null)||!is_int($payload['exp']??null)||
    $payload['iat']>time()+30||$payload['exp']<time()||$payload['exp']>$payload['iat']+600 ||
    ($payload['locale']??'')!==(string)apply_filters('wpml_current_language',get_locale()))
  return new WP_Error('tour_unit_token_expired_or_invalid');
 foreach(['tour_rate_id','tour_id','property_id','unit_id'] as $key)
  if(!is_int($payload[$key]??null)||$payload[$key]<1)return new WP_Error('tour_unit_token_claims_invalid');
 $stage=$payload['stage_key']??null;
 if(!is_string($stage))return new WP_Error('tour_unit_token_stage_invalid');
 $context=abk_tour_unit_context_resolve(
  $payload['tour_rate_id'],$payload['property_id'],$payload['unit_id'],$stage);
 if(is_wp_error($context))return $context;
 if($context['tour_id']!==$payload['tour_id'])
  return new WP_Error('tour_unit_token_tour_mismatch');
 return $context;
}
