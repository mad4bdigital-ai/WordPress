<?php
namespace BookingExperience;
if(!defined('ABSPATH'))return;
/** Explicit stage plan stored on Tour Rate; legacy OR remains authoritative if absent. */
function tour_stay_stage_validate($rate_id,$rows,$package_override=null){
 $rate_id=absint($rate_id);
 if(get_post_type($rate_id)!=='tour-rates'||!in_array(get_post_status($rate_id),['publish','draft','pending','private'],true))
  return new \WP_Error('tour_stage_rate_unpublished');
 if(!is_array($rows)||count($rows)>20)return new \WP_Error('tour_stage_list_invalid');
 $seen=[];$output=[];
 foreach($rows as $r){
  if(!is_array($r)||array_diff(array_keys($r),[
   'key','label','day_offset','nights','traveler_group','destination_term_id',
   'properties','price_policy','transport_ids']))return new \WP_Error('tour_stage_fields_invalid');
  $key=$r['key']??'';$group=$r['traveler_group']??'all';
  if(!is_string($key)||!preg_match('/^[a-z0-9_-]{2,45}$/D',$key)||isset($seen[$key]))
   return new \WP_Error('tour_stage_key_duplicate_or_invalid');
  if(!is_string($group)||!preg_match('/^[a-z0-9_-]{1,35}$/D',$group))
   return new \WP_Error('tour_stage_group_invalid');
  $offset=filter_var($r['day_offset']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>365]]);
  $nights=filter_var($r['nights']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>90]]);
  if($offset===false||$offset===null||$nights===false||$nights===null||$offset+$nights>366)
   return new \WP_Error('tour_stage_calendar_invalid');
  $choices=$r['properties']??null;
  if(!is_array($choices)||!$choices||count($choices)>30)return new \WP_Error('tour_stage_property_choices_invalid');
  $ids=[];
  foreach($choices as $id){
   if(!is_numeric($id)||!ctype_digit((string)$id)||!($id=absint($id))||
      get_post_type($id)!=='properties'||get_post_status($id)!=='publish'||in_array($id,$ids,true))
    return new \WP_Error('tour_stage_property_unverified');
   if(!tour_stay_property_package_allowed($rate_id,$id,$package_override))return new \WP_Error('tour_stage_property_package_not_allowed');
   $ids[]=$id;
  }
  $destination=absint($r['destination_term_id']??0);
  if($destination && !get_term($destination,'destinations') instanceof \WP_Term)
   return new \WP_Error('tour_stage_destination_invalid');
  $transport=$r['transport_ids']??[];
  if(!is_array($transport)||count($transport)>15)return new \WP_Error('tour_stage_transports_invalid');
  $transport_allowed=[];
  // Authoring validates linked published transports without requiring a published rate.
  // Public plan resolution below retains its published-rate and service-channel gates.
  $tour_id=absint(get_post_meta($rate_id,'related_tour_id',true));
  if($transport && get_post_type($tour_id)!=='tours-and-activities')
   return new \WP_Error('tour_stage_tour_invalid');
  foreach([
   ['tour_vehicles_transport_status','vehicles_transport_services'],
   ['tour_train_transport_status','train_transport_services'],
   ['tour_air_transport_status','air_transport_services'],
  ] as $keys){
   if((string)get_post_meta($tour_id,$keys[0],true)!=='1')continue;
   $linked=get_post_meta($tour_id,$keys[1],true);
   if(is_scalar($linked)&&$linked!=='')$linked=[$linked];
   foreach(is_array($linked)?$linked:[] as $id)
    if(is_scalar($id)&&ctype_digit((string)$id)&&get_post_type((int)$id)==='transportations'&&get_post_status((int)$id)==='publish')
     $transport_allowed[]=(int)$id;
  }
  $transports=[];
  foreach($transport as $transport_id){
   if(!ctype_digit((string)$transport_id)||!in_array((int)$transport_id,$transport_allowed,true)||
      in_array((int)$transport_id,$transports,true))
    return new \WP_Error('tour_stage_transport_not_linked');
   $transports[]=(int)$transport_id;
  }
  $policy=$r['price_policy']??'inquiry';
  if(!in_array($policy,['inquiry','included','additional'],true))
   return new \WP_Error('tour_stage_price_policy_invalid');
  $label=$r['label']??$key;
  if(!is_string($label)||trim($label)===''||mb_strlen($label)>110)
   return new \WP_Error('tour_stage_label_invalid');
  $seen[$key]=true;
  $output[]=['key'=>$key,'label'=>sanitize_text_field($label),
   'day_offset'=>$offset,'nights'=>$nights,'traveler_group'=>$group,
   'destination_term_id'=>$destination,'properties'=>$ids,'transport_ids'=>$transports,'price_policy'=>$policy];
 }
 // Parallel legs may overlap if travel groups differ. Same group's two hotel
 // stays on the same night would double bill/allocate rooms: reject.
 foreach($output as $a=>$left)foreach($output as $b=>$right){
  if($b<=$a||($left['traveler_group']!==$right['traveler_group']&&$left['traveler_group']!=='all'&&$right['traveler_group']!=='all'))continue;
  if($left['day_offset']<$right['day_offset']+$right['nights']&&
    $right['day_offset']<$left['day_offset']+$left['nights'])
   return new \WP_Error('tour_stage_same_group_night_overlap');
 }
 return $output;
}
/** A legacy reader cannot safely interpret a typed itinerary as hotel-only choices. */
function tour_stay_has_typed_rows($rows):bool {
 if(!is_array($rows))return false;
 foreach($rows as $row)if(is_array($row)&&array_intersect(array_keys($row),['stage_kind','unit_ids','cruise_program_id','sailing_run_key','sailing_date','route_line_id','boarding_station_id','arrival_station_id','cabin_class','service_date']))return true;
 return false;
}
function tour_stay_legacy_editor_compatible($rate_id):bool {
 return !tour_stay_has_typed_rows(get_post_meta($rate_id,'_booking_experience_stay_stages_v1',true));
}
function tour_stay_rate_plan($rate_id){
 $rate_id=absint($rate_id);
 if(!tour_stay_legacy_editor_compatible($rate_id))return new \WP_Error('tour_stay_typed_consumer_not_qualified');
 if((string)get_post_meta($rate_id,'has_properties',true)==='0')return new \WP_Error('tour_accommodation_disabled');
 if(!function_exists('shared_product_rate_related_options'))return new \WP_Error('tour_stage_provider_missing');
 $base=\shared_product_rate_related_options($rate_id);if(is_wp_error($base))return $base;
 $saved=get_post_meta($rate_id,'_booking_experience_stay_stages_v1',true);
 $multiple=tour_stay_has_multiple($rate_id);
 if($multiple){
  if(!is_array($saved)||!$saved)return new \WP_Error('tour_stage_list_required');
  $parsed=tour_stay_stage_validate($rate_id,$saved);
  if(is_wp_error($parsed))return $parsed;
  return ['schema'=>1,'rate_id'=>$rate_id,'tour_id'=>(int)get_post_meta($rate_id,'related_tour_id',true),
   'mode'=>'multi_stage','stages'=>$parsed,'legacy_or_preserved'=>true,'checkout_ready'=>false];
 }
 // When no stages exist, one OR choice is the unaltered default, with no
 // invented nights or room allocation.
 return ['schema'=>1,'rate_id'=>$rate_id,'tour_id'=>(int)get_post_meta($rate_id,'related_tour_id',true),
  'mode'=>'simple_or','relationship'=>'OR','max_selected'=>1,
  'price_policy'=>(string)get_post_meta($rate_id,'_booking_experience_simple_stay_price_policy_v1',true)==='included'?'included':'inquiry',
  'properties'=>array_values(array_filter(array_column($base['properties'],'id'),static function($id)use($rate_id){return tour_stay_property_package_allowed($rate_id,$id);})),
  'stages'=>[],'checkout_ready'=>false];
}
