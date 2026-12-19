<?php
namespace BookingExperience;
if(!defined('ABSPATH'))return;
/** Reads existing Property→Unit JetEngine relation; no new taxonomy or inventory. */
function tour_stay_property_units($property_id){
 $map=function_exists('abk_entity_map')?\abk_entity_map():new \WP_Error('stay_provider_missing');
 if(is_wp_error($map))return $map;
 $id=absint($property_id);
 if(function_exists('service_channel_allowed')&&!service_channel_allowed('properties','tour_component'))
  return new \WP_Error('stay_component_service_disabled');
 if(get_post_type($id)!==$map['property_post_type']||get_post_status($id)!=='publish')
  return new \WP_Error('stay_property_not_published');
 global $wpdb;$table=$wpdb->prefix.$map['relation_table_suffix'];
 $rows=$wpdb->get_col($wpdb->prepare(
  "SELECT child_object_id FROM `$table` WHERE rel_id=%d AND parent_object_id=%d LIMIT 1000",
  (int)$map['relation_id'],$id));
 if(count($rows)>100)return new \WP_Error('stay_unit_relation_limit');
 $units=[];
 foreach($rows as $raw){
  $unit=absint($raw);
  if(get_post_type($unit)!==$map['unit_post_type']||get_post_status($unit)!=='publish')continue;
  $rates=function_exists('abk_unit_rate_listing')?\abk_unit_rate_listing($unit,$id):[];
  if(is_wp_error($rates))$rates=[];
  $services=function_exists('abk_accommodation_services_catalog')?
   \abk_accommodation_services_catalog($unit):[];
  if(is_wp_error($services))$services=[];
  $rated=[];
  foreach($rates as $item){
   $rate=absint($item['rate_id']);$meal_terms=[];
   $included=absint(\abk_meta($rate,'rate_board'));
   if($included)$meal_terms[]=['term_id'=>$included,'kind'=>'included','additional_cost'=>false];
   $plans=\abk_meta($rate,'rate_meals');$nested=\abk_nested_map();
   if(is_array($plans)&&!is_wp_error($nested))foreach($plans as $plan){
    $term=absint($plan[$nested['meal_term']]??0);
    if($term && get_term($term,'board-type') instanceof \WP_Term)
     $meal_terms[]=['term_id'=>$term,'kind'=>'optional_rate_meal',
      'additional_cost'=>true];
   }
   $rated[]=['rate_id'=>$rate,'title'=>get_the_title($rate),
    'price_unit'=>(string)\abk_meta($rate,'price_unit'),
    'included_board_id'=>$included,'meal_options'=>$meal_terms,
    'readiness'=>'read_only_quote_needs_dates_guests'];
  }
  $units[]=['unit_id'=>$unit,'name'=>get_the_title($unit),
   'rates'=>$rated,'services'=>is_array($services)?$services['optional_services']??[]:[],
   'amenities'=>is_array($services)?$services['descriptive']??[]:[],
   'availability_status'=>'not_checked','checkout_ready'=>false];
 }
 return $units;
}
function tour_stay_transport_policy($rate_id,$id){
 $rows=get_post_meta(absint($rate_id),'_booking_experience_internal_transport_policies_v1',true);
 if(!is_array($rows))return 'inquiry';
 $value=$rows[(string)absint($id)]??'inquiry';
 return in_array($value,['inquiry','included','additional'],true)?$value:'inquiry';
}
function tour_stay_options($rate_id){
 $plan=tour_stay_rate_plan($rate_id);if(is_wp_error($plan))return $plan;
 $ids=$plan['mode']==='simple_or'?$plan['properties']:[];
 foreach($plan['stages'] as $stage)foreach($stage['properties'] as $id)$ids[]=$id;
 $ids=array_values(array_unique(array_map('absint',$ids)));
 // A fully disabled service is not offered inside Tours; the plan and original
 // JetEngine links remain untouched for future reactivation.
 if(function_exists('service_channel_allowed')&&!service_channel_allowed('properties','tour_component'))$ids=[];
 if(count($ids)>80)return new \WP_Error('tour_stay_options_limit');
 $properties=[];
 foreach($ids as $id){
  if(get_post_type($id)!=='properties'||get_post_status($id)!=='publish')
   return new \WP_Error('tour_stay_property_changed');
  $units=tour_stay_property_units($id);if(is_wp_error($units))return $units;
  $included=($plan['mode']==='simple_or'&&
   ($plan['price_policy']??'inquiry')==='included');
  if(($plan['mode']??'')==='multi_stage'){
   $found=false;$all=true;
   foreach($plan['stages'] as $stage)if(in_array($id,$stage['properties'],true)){
    $found=true;
    if(($stage['price_policy']??'inquiry')!=='included')$all=false;
   }
   $included=$found&&$all;
  }
  $properties[(string)$id]=['id'=>$id,'name'=>get_the_title($id),
   'units'=>$units,'pricing_status'=>$included
     ?'included_in_tour_rate_no_unit_price_required':'only_verified_property_rate_can_be_quoted'];
 }
 $related=\shared_product_rate_related_options($rate_id);if(is_wp_error($related))return $related;
 $transports=[];
 $stage_transport_map=[];
 if($plan['mode']==='multi_stage')foreach($plan['stages'] as $s){
  foreach($s['transport_ids']??[] as $tid)$stage_transport_map[(string)$tid][]=$s['key'];
 }

 $component_transport_active=!function_exists('service_channel_allowed')||
  service_channel_allowed('transportations','tour_component');
 foreach($component_transport_active?($related['transportation']??[]):[] as $mode=>$options){
  foreach($options as $item){
   $unit=function_exists('shared_product_resolve_price_unit')
     ?\shared_product_resolve_price_unit((int)$item['id']):new \WP_Error('transport_unit_unmapped');
   $field=['per_person'=>'persons','per_vehicle'=>'vehicles','per_trip'=>'trips',
     'per_day'=>'days','per_cabin'=>'cabins'];
   $code=is_array($unit)?$unit['unit']:'';
   $rates=[];
   if(function_exists(__NAMESPACE__.'\\transport_rate_candidates'))
    foreach(transport_rate_candidates((int)$item['id']) as $transport_rate){
     $snap=transport_rate_source($transport_rate->ID);
     if(is_wp_error($snap))continue;
     $r=$snap['data'];$units=['per_person'=>'persons','per_vehicle'=>'vehicles','per_trip'=>'trips',
       'per_day'=>'days','per_cabin'=>'cabins','per_room'=>'rooms','table'=>'tables'];
     $rates[]=['rate_id'=>$transport_rate->ID,'name'=>get_the_title($transport_rate->ID),
      'unit'=>$r['unit'],'quantity_field'=>$units[$r['unit']]??null,
      'currency'=>$r['currency'],'valid_from'=>$r['valid_from'],'valid_to'=>$r['valid_to'],
      'approved'=>transport_rate_approval_verified($transport_rate->ID)];
    }
   $route=null;
   if(function_exists(__NAMESPACE__.'\\transport_itinerary_data')){
    $itinerary=transport_itinerary_data((int)$item['id']);
    if(!is_wp_error($itinerary))$route=['mode'=>$itinerary['mode'],
     'from'=>$itinerary['from']['name']??'', 'to'=>$itinerary['to']['name']??'',
     'stops_count'=>count($itinerary['stops']),
     'direction_consistent'=>$itinerary['direction_consistent'],
     'schedule_verified'=>false];
   }
   $transports[]=['stage_keys'=>$stage_transport_map[(string)$item['id']]??[],
    'route'=>$route,'rates'=>$rates,'quantity_field'=>$field[$code]??null,
    'price_policy'=>tour_stay_transport_policy($rate_id,(int)$item['id']),
    'mode'=>$mode,'id'=>(int)$item['id'],
   'name'=>$item['name'],'source'=>'existing_tour_transport_links',
   'availability_status'=>'not_checked'];}
 }
 return ['schema'=>1,'tour_id'=>$plan['tour_id'],'rate_id'=>$plan['rate_id'],
  'plan'=>$plan,'properties'=>$properties,'internal_transportations'=>$transports,
  'board_terms_source'=>'board-type','room_services_source'=>'unit_optional_services',
  'inventory_required_for_price'=>false,'checkout_ready'=>false];
}
