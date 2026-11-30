<?php
namespace BookingExperience;
if(!defined('ABSPATH'))return;
/** Single settings authority: the existing JetEngine Service Activation option. */
function discovery_settings(){
 $options=get_option('service-activation',[]);
 if(!is_array($options))$options=[];
 $getChoice=static function($key,$allowed,$default)use($options){
  if(!array_key_exists($key,$options)||$options[$key]===null||$options[$key]==='')return $default;
  return is_string($options[$key])&&in_array($options[$key],$allowed,true)?$options[$key]:$allowed[0];
 };
 $getList=static function($key,$allowed)use($options){
  if(!array_key_exists($key,$options))return $allowed;
  $list=$options[$key];
  if(!is_array($list))return [];
  if(count($list)>20)return [];
  // A forged or manually-corrupted selection must never broaden discovery.
  foreach($list as $entry)if(!is_string($entry)||!in_array($entry,$allowed,true))return [];
  return array_values(array_unique($list));
 };
 $getInt=static function($key,$default,$min,$max)use($options){
  if(!array_key_exists($key,$options)||$options[$key]==='')return $default;
  $value=filter_var($options[$key],FILTER_VALIDATE_INT,
   ['options'=>['min_range'=>$min,'max_range'=>$max]]);
  return $value===false?$min:(int)$value;
 };
 $categories=['tours','properties','transportations'];
 $surfaces=['tour','property','transportation','destination'];
 $setting=[
  'enabled'=>$getChoice('discovery_enabled',['disabled','enabled'],'enabled')==='enabled',
  'surfaces'=>$getList('discovery_surfaces',$surfaces),
  'directions'=>[
   'tour'=>$getList('discovery_tour_targets',$categories),
   'property'=>$getList('discovery_property_targets',$categories),
   'transportation'=>$getList('discovery_transportation_targets',$categories),
   'destination'=>$getList('discovery_destination_targets',$categories),
  ],
  'priority'=>$getChoice('discovery_priority',['explicit_first','locality_first','rate_window_first'],'explicit_first'),
  'sort'=>$getChoice('discovery_sort',['id_asc','title_asc','title_desc'],'id_asc'),
  'limit'=>$getInt('discovery_default_limit',6,1,12),
  'location_policy'=>$getChoice('discovery_location_policy',['exact_locality','locality_and_subareas'],'exact_locality'),
  'date_policy'=>$getChoice('discovery_date_policy',['optional','future_required','rate_window_only'],'optional'),
  'date_horizon_days'=>$getInt('discovery_date_horizon_days',365,1,730),
  'inquiry_only'=>true, // Hard boundary until domain Price+Inventory approvals exist.
  'suppliers'=>$getChoice('discovery_suppliers',['disabled','authorized_mapped'],'disabled'),
 ];
 return $setting;
}
function discovery_enabled($surface='destination'){
 $settings=discovery_settings();
 return $settings['enabled']&&in_array($surface,$settings['surfaces'],true);
}
function discovery_surface_for_source($type){
 return match($type){'tour'=>'tour','property'=>'property',
  'transportation'=>'transportation',default=>'destination'};
}
function discovery_target_allowed($source,$target){
 $config=discovery_settings();
 return $config['enabled']&&in_array($target,$config['directions'][$source]??[],true);
}
