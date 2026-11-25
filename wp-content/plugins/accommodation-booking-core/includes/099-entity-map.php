<?php
if (!defined('ABSPATH')) return;
/** Per-site content mapping, not a brand- or environment-specific branch. */
function abk_entity_map(){
 $defaults=['property_post_type'=>'properties','unit_post_type'=>'units','rate_post_type'=>'property-rates','relation_id'=>223,'relation_table_suffix'=>'jet_rel_default'];
 $map=apply_filters('abk_entity_map',$defaults);
 if(!is_array($map))return new WP_Error('booking_entity_map_invalid');
 foreach(['property_post_type','unit_post_type','rate_post_type'] as $key)if(!isset($map[$key])||!is_string($map[$key])||!preg_match('/^[a-z0-9_-]{1,40}$/',$map[$key]))return new WP_Error('booking_entity_map_invalid');
 if(!isset($map['relation_id'])||filter_var($map['relation_id'],FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])===false)return new WP_Error('booking_entity_map_invalid');
 if(!isset($map['relation_table_suffix'])||!is_string($map['relation_table_suffix'])||!preg_match('/^[a-z0-9_]{1,48}$/',$map['relation_table_suffix']))return new WP_Error('booking_entity_map_invalid');
 return $map;
}
/** Configurable site metadata keys with strict validation and backwards-compatible defaults. */
function abk_meta_map(){
 $defaults=[
  'related_unit'=>'prop_related_unit_id','related_property'=>'prop_related_property_id',
  'unit_readiness'=>'unit_readiness','property_eligibility'=>'prop_supports_overnight_stay',
  'rate_stop_sale'=>'stop_sale','rate_start'=>'valid_from','rate_end'=>'valid_to',
  'min_nights'=>'prop_min_nights','max_nights'=>'prop_max_nights',
  'max_adults'=>'prop_max_adults','max_children'=>'prop_max_children',
  'max_occupancy'=>'unit_max_occupancy','inventory_policy'=>'prop_inventory_policy',
  'price_unit'=>'prop_price_unit','base_amount'=>'base_amount','currency'=>'currency',
  'property_schedule_mode'=>'prop_accommodation_schedule_mode','sailing_departures'=>'prop_sailing_departures',
  'sailing_allotments'=>'unit_sailing_allotments','unit_calendar'=>'unit_inventory_calendar',
  'unit_services'=>'unit_optional_services','rate_board'=>'prop_board_type','rate_meals'=>'prop_meal_plans'
 ];
 $map=apply_filters('abk_meta_map',$defaults);
 if(!is_array($map)||array_keys($map)!==array_keys($defaults))return new WP_Error('booking_metadata_map_invalid');
 foreach($map as $key=>$value)if(!is_string($value)||!preg_match('/^[a-zA-Z_][a-zA-Z0-9_-]{0,90}$/',$value))return new WP_Error('booking_metadata_map_invalid');
 return $map;
}
function abk_meta($post_id,$semantic_key){
 $map=abk_meta_map();if(is_wp_error($map))return $map;
 if(!array_key_exists($semantic_key,$map))return new WP_Error('booking_metadata_key_unknown');
 return get_post_meta(absint($post_id),$map[$semantic_key],true);
}

/** Nested repeater keys are site-mapped, validated as one coherent contract. */
function abk_nested_map(){
 $defaults=[
 'calendar_date'=>'unit_inventory_date','calendar_allotment'=>'unit_allotment','calendar_sold'=>'unit_sold','calendar_held'=>'unit_held','calendar_stop'=>'unit_stop_sale',
 'service_code'=>'unit_service_code','service_price'=>'unit_price','service_currency'=>'unit_currency','service_basis'=>'unit_charge_basis',
 'meal_term'=>'prop_board_term_id','meal_price'=>'prop_price','meal_currency'=>'prop_currency','meal_basis'=>'prop_charge_basis',
 'sailing_departure'=>'prop_departure_date','sailing_return'=>'prop_return_date','sailing_stop'=>'prop_stop_sale',
 'cabin_rate'=>'unit_related_rate_id','cabin_departure'=>'unit_departure_date','cabin_allotment'=>'unit_allotment','cabin_sold'=>'unit_sold','cabin_held'=>'unit_held','cabin_stop'=>'unit_stop_sale'];
 $map=apply_filters('abk_nested_map',$defaults);
 if(!is_array($map)||array_keys($map)!==array_keys($defaults))return new WP_Error('booking_nested_map_invalid');
 foreach($map as $value)if(!is_string($value)||!preg_match('/^[a-zA-Z_][a-zA-Z0-9_-]{0,90}$/',$value))return new WP_Error('booking_nested_map_invalid');
 return $map;
}
function abk_financial_prefix(){
 $prefix=apply_filters('abk_financial_meta_prefix','prop_shared_financial_');
 return is_string($prefix)&&preg_match('/^[a-zA-Z_][a-zA-Z0-9_-]{0,90}$/',$prefix)?$prefix:new WP_Error('booking_financial_prefix_invalid');
}
