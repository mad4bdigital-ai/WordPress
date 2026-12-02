<?php
/** Lab read-only related choices: JetEngine metadata remains authoritative. */
if (!defined('ABSPATH')) return;
if (!(defined('MAD4B_COMMERCE_RUNTIME_ENABLED') && MAD4B_COMMERCE_RUNTIME_ENABLED===true) && !(defined('MAD4B_PRESENTATION_RUNTIME_ENABLED') && MAD4B_PRESENTATION_RUNTIME_ENABLED===true)) return;
require_once __DIR__.'/tour-rate-related-options-readonly.php';
add_filter('shared_product_tour_rate_search_results',static function($result){
 foreach($result['results'] as &$item){$options=shared_product_rate_related_options($item['rate_id']);$item['related_options']=is_wp_error($options)?['status'=>'unavailable','error'=>$options->get_error_code()]:$options;}
 unset($item);return $result;
},20,1);

/** Faceted visual choices. Every selected option must belong to at least one surviving rate. */
add_filter('shared_product_tour_rate_search_results',static function($result,$tour_id,$choices){
 $selected=['property_id'=>absint($choices['property_id']??0),'transport_id'=>absint($choices['transport_id']??0),'extra_tour_id'=>absint($choices['extra_tour_id']??0)];
 $all=['properties'=>[],'transportations'=>[],'extras'=>[]];$match=[];
 foreach($result['results'] as $item){
  $rel=$item['related_options']??[];
  $hotels=$rel['properties']??[];$extras=$rel['optional_tours']??[];
  $transport=[];foreach(($rel['transportation']??[]) as $rows)foreach($rows as $row)$transport[]=$row;
  $eligible=true;
  foreach([['property_id',$hotels],['transport_id',$transport],['extra_tour_id',$extras]] as [$key,$rows])if($selected[$key]&&!in_array($selected[$key],array_column($rows,'id'),true))$eligible=false;
  if(!$eligible)continue;$match[]=$item;
  foreach([['properties',$hotels],['transportations',$transport],['extras',$extras]] as [$key,$rows])foreach($rows as $row)$all[$key][$row['id']]=$row;
 }
 $result['results']=$match;$result['count']=count($match);
 $result['visual_options']=array_map('array_values',$all);
 $result['selected_options']=$selected;
 return $result;
},30,3);
