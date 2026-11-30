<?php
namespace BookingExperience;
if(!defined('ABSPATH'))return;
/** Readiness-only route / supplier QA. Never calculates distance or authorizes stock. */
final class Transport_Route_Readiness_V1 {
 static function evaluate($request){
  if(!is_array($request)||!in_array($request['service_kind']??'',
     ['private_transfer','car_rental','rail','air','bus'],true))
   return new \WP_Error('transport_route_kind_invalid');
  $kind=$request['service_kind'];
  if($kind==='car_rental')
   return ['service_kind'=>$kind,'route_required'=>false,
     'pickup_location_status'=>'rental_pickup_terms_to_validate',
     'route_price_ready'=>false,'checkout_ready'=>false];
  if(in_array($kind,['rail','air','bus'],true)){
   $id=absint($request['transport_id']??0);
   $route=transport_itinerary_data($id);
   if(is_wp_error($route))return $route;
   return ['service_kind'=>$kind,'origin'=>$route['from']??null,
    'destination'=>$route['to']??null,'stops'=>count($route['stops']),
    'direction_consistent'=>$route['direction_consistent'],
    'schedule_verified'=>false,'supplier_availability'=>'not_checked',
    'route_price_ready'=>false,'checkout_ready'=>false];
  }
  $station=absint($request['origin_station_id']??0);
  $property=absint($request['destination_property_id']??0);
  if(get_post_type($station)!=='stations'||get_post_status($station)!=='publish')
   return new \WP_Error('transport_route_origin_station_invalid');
  if(get_post_type($property)!=='properties'||get_post_status($property)!=='publish')
   return new \WP_Error('transport_route_property_invalid');
  $types=wp_get_object_terms($property,'property-types',['fields'=>'slugs']);
  if(is_wp_error($types))return new \WP_Error('transport_route_property_type_missing');
  $cruise=in_array('cruise',(array)$types,true);
  $boarding=absint($request['boarding_station_id']??0);
  if($cruise&&(!$boarding||get_post_type($boarding)!=='stations'||
    get_post_status($boarding)!=='publish'))
   return new \WP_Error('transport_cruise_boarding_station_required');
  $geo=get_post_meta($property,'property_map',true);
  $city=get_post_meta($station,'station_city',true);
  return ['service_kind'=>'private_transfer',
   'origin'=>['station_id'=>$station,'name'=>get_the_title($station)],
   'destination'=>['property_id'=>$property,'name'=>get_the_title($property),
     'property_type'=>$types,'boarding_station_id'=>$boarding?:null],
   'station_city_resolved'=>!empty($city),'exact_property_geocoded'=>is_array($geo)&&
      isset($geo['lat'],$geo['lng'])&&is_numeric($geo['lat'])&&is_numeric($geo['lng']),
   'estimated_distance_km'=>null,'source'=>'native_station_and_property_identity',
   'route_price_ready'=>false,'supplier_review_required'=>true,'checkout_ready'=>false];
 }
 /** Supplier simulation is intentionally unreachable from HTTP. */
 static function simulate_supplier($scenario,$requested){
  if(!defined('WP_CLI')||!WP_CLI||wp_get_environment_type()!=='staging'||
   home_url()!=='https://tours.dev.mad4b.com')
   return new \WP_Error('transport_supplier_simulation_not_authorized');
  if(!is_array($scenario)||!is_array($requested)||
    !in_array($scenario['status']??'', ['simulated_available','simulated_unavailable',
      'simulated_on_request'],true))return new \WP_Error('transport_supplier_qa_invalid');
  $seats=$scenario['seats']??0;$persons=$requested['persons']??null;
  if(!is_int($seats)||$seats<0||!is_int($persons)||$persons<1)
   return new \WP_Error('transport_supplier_qa_capacity_invalid');
  $eligible=$scenario['status']==='simulated_available'&&$persons<=$seats;
  return ['simulation_only'=>true,'supplier_confirmation_id'=>null,
   'availability_status'=>$eligible?'simulated_available_not_confirmed':
     'simulated_unavailable_or_unverified',
   'requested_passengers'=>$persons,'simulated_capacity'=>$seats,
   'supplier_booking_permitted'=>false,'checkout_ready'=>false];
 }
}
