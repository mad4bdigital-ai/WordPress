<?php
/** Inheritable company > property > unit selling models. Descendants only restrict. */
if(!defined('ABSPATH'))return;
function abk_selling_models_selected($raw,$all){
 if(!is_array($raw))return [];
 $selected=[];
 foreach($raw as $key=>$value){
  $v=is_int($key)?$value:$key;
  if(!is_string($v)||!in_array($v,$all,true))continue;
  if(!is_int($key)&&in_array($value,[false,0,'0','off','false'],true))continue;
  $selected[$v]=true;
 }
 return array_keys($selected);
}
function abk_company_price_units(){
 $choices=abk_price_unit_choices();if(is_wp_error($choices))return $choices;
 $all=array_keys($choices['values']);
 $option=get_option('abk-selling-options',null);
 if($option===null)return $all; // backwards-compatible until explicit policy exists
 if(!is_array($option)||!array_key_exists('allowed_price_units',$option))return [];
 return abk_selling_models_selected($option['allowed_price_units'],$all);
}
/** override_mode: inherit | restrict. An explicit empty restriction allows nothing. */
function abk_effective_price_units($property_id=0,$unit_id=0){
 $allowed=abk_company_price_units();if(is_wp_error($allowed))return $allowed;
 $map=abk_entity_map();if(is_wp_error($map))return $map;
 foreach([[$property_id,$map['property_post_type']],[$unit_id,$map['unit_post_type']]] as [$id,$type]){
  $id=absint($id);if(!$id)continue;
  if(get_post_type($id)!==$type)return new WP_Error('selling_policy_entity_invalid');
  $mode=(string)get_post_meta($id,'abk_selling_mode',true);
  if($mode===''||$mode==='inherit')continue;
  if($mode!=='restrict')return new WP_Error('selling_policy_mode_invalid');
  $selected=abk_selling_models_selected(get_post_meta($id,'abk_allowed_price_units',true),$allowed);
  $allowed=array_values(array_intersect($allowed,$selected));
 }
 return $allowed;
}
function abk_price_basis_filter_visible($property_id=0,$unit_id=0){
 $units=abk_effective_price_units($property_id,$unit_id);
 return !is_wp_error($units)&&count($units)>1;
}
add_filter('jet-smart-filters/filters/filter-options',static function($options,$filter_id){
 if((int)$filter_id!==(int)get_option('abk_price_basis_filter_id',0))return $options;
 $context=get_post_type(get_the_ID());
 $map=abk_entity_map();if(is_wp_error($map))return [];
 $property=$context===$map['property_post_type']?get_the_ID():0;
 $unit=$context===$map['unit_post_type']?get_the_ID():0;
 $allowed=abk_effective_price_units($property,$unit);if(is_wp_error($allowed))return [];
 return array_filter((array)$options,static fn($label,$key)=>$key===''||in_array((string)$key,$allowed,true),ARRAY_FILTER_USE_BOTH);
},20,2);

/** Hide the redundant native JSF select when zero or one model is available. */
add_filter('elementor/frontend/widget/should_render',static function($should,$widget){
 if(!is_object($widget)||!method_exists($widget,'get_settings')||!method_exists($widget,'get_name'))return $should;
 if($widget->get_name()!=='jet-smart-filters-select')return $should;
 $settings=$widget->get_settings();
 $id=$settings['filter_id']??null;
 if(is_array($id))$id=reset($id);
 if(absint($id)!==absint(get_option('abk_price_basis_filter_id',0)))return $should;
 $map=abk_entity_map();if(is_wp_error($map))return false;
 $current=get_the_ID();$kind=get_post_type($current);
 $property=$kind===$map['property_post_type']?$current:0;
 $unit=$kind===$map['unit_post_type']?$current:0;
 return $should && abk_price_basis_filter_visible($property,$unit);
},20,2);
