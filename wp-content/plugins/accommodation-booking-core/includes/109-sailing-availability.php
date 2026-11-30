<?php
/** Sailing-specific shadow gate; hotel inventory still evaluated separately. */
if (!defined('ABSPATH')) return;
function abk_sailing_shadow_check($rate_id,$checkin,$checkout,$unit_id=0,$requested_cabins=1,$check_inventory=true){
 $map=abk_entity_map();if(is_wp_error($map))return $map;
 $nested=abk_nested_map();if(is_wp_error($nested))return $nested;
 $property=absint(abk_meta($rate_id,'related_property'));
 $mode=(string)abk_meta($property,'property_schedule_mode');
 if($mode!=='sailing')return ['mode'=>'overnight','sailing_required'=>false];
 $sailings=abk_meta($rate_id,'sailing_departures');
 if(!is_array($sailings)||!$sailings)return new WP_Error('stay_sailing_schedule_missing');
 $matches=[];
 foreach($sailings as $row){
  if(!is_array($row))return new WP_Error('stay_sailing_schedule_invalid');
  $start=(string)($row[$nested['sailing_departure']]??'');$end=(string)($row[$nested['sailing_return']]??'');
  $a=DateTimeImmutable::createFromFormat('!Y-m-d',$start);$b=DateTimeImmutable::createFromFormat('!Y-m-d',$end);
  if(!$a||!$b||$a->format('Y-m-d')!==$start||$b->format('Y-m-d')!==$end||$b<=$a)return new WP_Error('stay_sailing_schedule_invalid');
  if($start===$checkin&&$end===$checkout)$matches[]=$row;
 }
 if(count($matches)!==1)return new WP_Error('stay_sailing_departure_unavailable_or_ambiguous');
 $s=$matches[0];if(!empty($s[$nested['sailing_stop']]))return new WP_Error('stay_sailing_stop_sale');
 if(!is_int($requested_cabins)&&!is_string($requested_cabins))return new WP_Error('stay_sailing_unit_or_cabins_invalid');
 $requested_cabins=filter_var($requested_cabins,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>99]]);
 if($requested_cabins===false||get_post_type($unit_id)!==$map['unit_post_type'])return new WP_Error('stay_sailing_unit_or_cabins_invalid');
 if($check_inventory!==true)return ['mode'=>'sailing','departure'=>$checkin,'return'=>$checkout,
  'sailing_required'=>true,'requested_cabins'=>$requested_cabins,
  'status'=>'sailing_schedule_validated_inventory_not_checked','checkout_ready'=>false];
 $allocations=abk_meta($unit_id,'sailing_allotments');
 if(!is_array($allocations)||!$allocations)return new WP_Error('stay_sailing_cabin_inventory_missing');
 $found=[];
 foreach($allocations as $entry){
  if(!is_array($entry))return new WP_Error('stay_sailing_cabin_inventory_invalid');
  if((int)($entry[$nested['cabin_rate']]??0)===(int)$rate_id && ($entry[$nested['cabin_departure']]??'')===$checkin)$found[]=$entry;
 }
 if(count($found)!==1)return new WP_Error('stay_sailing_cabin_allotment_missing_or_ambiguous');
 $a=$found[0];
 foreach([$nested['cabin_allotment'],$nested['cabin_sold'],$nested['cabin_held']] as $field){if(!isset($a[$field])||(!is_int($a[$field])&&!is_string($a[$field]))||filter_var($a[$field],FILTER_VALIDATE_INT,['options'=>['min_range'=>0]])===false)return new WP_Error('stay_sailing_cabin_inventory_invalid');}
 $available=(int)$a[$nested['cabin_allotment']]-(int)$a[$nested['cabin_sold']]-(int)$a[$nested['cabin_held']];
 if($available<$requested_cabins||!empty($a[$nested['cabin_stop']]))return new WP_Error('stay_sailing_cabins_unavailable');
 return ['mode'=>'sailing','departure'=>$checkin,'return'=>$checkout,'sailing_required'=>true,'requested_cabins'=>$requested_cabins,'available_cabins'=>$available,'status'=>'sailing_cabin_inventory_shadow_only','checkout_ready'=>false];
}
