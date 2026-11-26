<?php
namespace BookingExperience;
if(!defined('ABSPATH'))return;
/** Server-side selection parser: no client prices, inventory or country guesses. */
function tour_stay_overlay_quote($input){
 if(!is_array($input)||array_diff(array_keys($input),['tour_rate_id','travel_date','stays','transportations']))
  return new \WP_Error('tour_overlay_payload_invalid');
 $positive=static fn($v)=>(is_int($v)||is_string($v))?filter_var($v,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]):false;
 $rate=$positive($input['tour_rate_id']??null);if(!$rate)return new \WP_Error('tour_overlay_rate_invalid');
 $public=tour_stay_public_rate($rate);if(is_wp_error($public))return $public;
 if(!function_exists('abk_entity_map')||!function_exists('abk_meta'))return new \WP_Error('tour_overlay_stay_provider_missing');
 $map=\abk_entity_map();if(is_wp_error($map))return $map;
 $catalog=tour_stay_options($rate);if(is_wp_error($catalog))return $catalog;
 $stays=$input['stays']??[];$transports=$input['transportations']??[];
 if(!is_array($stays)||count($stays)>20||!is_array($transports)||count($transports)>10)
  return new \WP_Error('tour_overlay_selection_invalid');
 if(!is_string($input['travel_date']??null))return new \WP_Error('tour_overlay_travel_date_invalid');
 $date=(string)($input['travel_date']??'');
 $departure=\DateTimeImmutable::createFromFormat('!Y-m-d',$date,new \DateTimeZone('UTC'));
 if(!$departure||$departure->format('Y-m-d')!==$date)return new \WP_Error('tour_overlay_travel_date_invalid');
 $is_multi=$catalog['plan']['mode']==='multi_stage';
 $allowed=[];
 if($is_multi)foreach($catalog['plan']['stages'] as $s)$allowed[$s['key']]=$s;
 else $allowed['simple']=['key'=>'simple','label'=>'Accommodation choice','properties'=>$catalog['plan']['properties'],
  'traveler_group'=>'all','price_policy'=>$catalog['plan']['price_policy']??'inquiry'];
 $out=[];$totals=[];$inclusions=[];$inquiry_refs=[];$transport_references=[];$missing=[];
 foreach($stays as $key=>$choice){
  if(!is_string($key)||!isset($allowed[$key])||!is_array($choice)||
   array_diff(array_keys($choice),['property_id','unit_id','unit_rate_id','rooms','adults','children','child_ages','board_type','extras','checkin','checkout','room_occupancy']))
   return new \WP_Error('tour_overlay_stage_choice_invalid');
  $stage=$allowed[$key];$property=$positive($choice['property_id']??null);
  if(!$property||!in_array($property,$stage['properties'],true))
   return new \WP_Error('tour_overlay_property_not_in_stage');
  if(function_exists('service_channel_allowed')&&!service_channel_allowed('properties','tour_component'))
   return new \WP_Error('tour_stay_property_service_disabled');
  if(!isset($catalog['properties'][(string)$property]))
   return new \WP_Error('tour_stay_property_not_offered');
  $rate_id=isset($choice['unit_rate_id'])?$positive($choice['unit_rate_id']):0;
  if(isset($choice['unit_rate_id'])&&!$rate_id)return new \WP_Error('tour_overlay_unit_rate_invalid');
  $start=$is_multi?$departure->modify('+'.$stage['day_offset'].' days')->format('Y-m-d'):($choice['checkin']??'');
  $end=$is_multi?$departure->modify('+'.($stage['day_offset']+$stage['nights']).' days')->format('Y-m-d'):($choice['checkout']??'');
  foreach(['checkin'=>$start,'checkout'=>$end] as $d){
   if(!is_string($d))return new \WP_Error('tour_overlay_stay_dates_invalid');
   $parsed=\DateTimeImmutable::createFromFormat('!Y-m-d',$d,new \DateTimeZone('UTC'));
   if(!$parsed||$parsed->format('Y-m-d')!==$d)return new \WP_Error('tour_overlay_stay_dates_invalid');
  }
  if($is_multi&&((isset($choice['checkin'])&&$choice['checkin']!==$start)||(isset($choice['checkout'])&&$choice['checkout']!==$end)))return new \WP_Error('tour_overlay_stage_date_mismatch');
  if($end<=$start)return new \WP_Error('tour_overlay_stay_dates_invalid');
  if($rate_id && (get_post_type($rate_id)!==$map['rate_post_type']||get_post_status($rate_id)!=='publish'||
       (int)\abk_meta($rate_id,'related_property')!==$property))
   return new \WP_Error('tour_overlay_unit_rate_property_mismatch');
  $unit_id=isset($choice['unit_id'])?$positive($choice['unit_id']):0;
  if(isset($choice['unit_id'])&&!$unit_id)return new \WP_Error('tour_overlay_unit_invalid');
  if(!$unit_id&&$rate_id)$unit_id=absint(\abk_meta($rate_id,'related_unit'));
  $units=$catalog['properties'][(string)$property]['units']??[];
  $matching_unit=null;
  foreach($units as $unit)if((int)$unit['unit_id']===$unit_id)$matching_unit=$unit;
  if($unit_id&&!$matching_unit)return new \WP_Error('tour_overlay_unit_not_in_property');
  $board=isset($choice['board_type'])?$positive($choice['board_type']):0;
  if(isset($choice['board_type'])&&!$board&&!in_array($choice['board_type'],[0,'0'],true))return new \WP_Error('tour_overlay_board_invalid');
  if($board&&!get_term($board,'board-type') instanceof \WP_Term)
   return new \WP_Error('tour_overlay_meal_not_in_taxonomy');
  $extras=$choice['extras']??[];
  if(!is_array($extras)||count($extras)>20)return new \WP_Error('tour_overlay_extra_selection_invalid');
  foreach($extras as $code)if(!is_string($code)||!preg_match('/^[a-z0-9_-]{2,60}$/D',$code))
   return new \WP_Error('tour_overlay_extra_selection_invalid');
  $known=$matching_unit?array_column($matching_unit['services'],'code'):[];
  if(count($extras)!==count(array_unique($extras))||array_diff($extras,$known))
   return new \WP_Error('tour_overlay_extra_not_offered_by_unit');
  $row=['stage'=>$key,'traveler_group'=>$stage['traveler_group'],'property_id'=>$property,
   'checkin'=>$start,'checkout'=>$end,'price_policy'=>$stage['price_policy'],
   'availability_status'=>'not_checked','checkout_ready'=>false];
  if($stage['price_policy']==='included'){
   // A Tour Rate includes the stay's RETAIL value. No independent
   // Property Rate or supplier cost is required to state the entitlement.
   // Extras/meal upgrades must never silently become free benefits.
   if($board||$extras)return new \WP_Error('tour_overlay_included_addons_unpriced');
   if($rate_id){
    $verified=false;
    foreach($units as $unit)foreach($unit['rates'] as $r)
     if((int)$r['rate_id']===$rate_id)$verified=true;
    if(!$verified||($unit_id&&(int)\abk_meta($rate_id,'related_unit')!==$unit_id))
      return new \WP_Error('tour_overlay_included_rate_mismatch');
   }
   $row['unit_id']=$unit_id?:null;
   $row['unit_rate_id']=$rate_id?:null;
   $row['component_sell_amount']=null;
   $row['additional_charge']=0;
   $row['price_source']='parent_tour_rate';
   $row['pricing_status']='included_in_tour_rate_unpriced';
   $out[]=$row;continue;
  }
  if(!$rate_id){
   $row['unit_id']=$unit_id?:null;
   $row['requested_board_type']=$board?:null;
   $row['requested_room_services']=$extras;
   $row['pricing_status']='inquiry_only_unit_rate_required';
   $missing[]=$key;$out[]=$row;continue;
  }
  if(get_post_type($rate_id)!==$map['rate_post_type']||get_post_status($rate_id)!=='publish'||
    (int)\abk_meta($rate_id,'related_property')!==$property)
   return new \WP_Error('tour_overlay_unit_rate_property_mismatch');
  $valid=false;
  foreach($units as $unit)foreach($unit['rates'] as $verified)
   if((int)$verified['rate_id']===$rate_id)$valid=true;
  if(!$valid)return new \WP_Error('tour_overlay_unit_rate_not_available_in_property');
  if($unit_id && (int)\abk_meta($rate_id,'related_unit')!==$unit_id)
   return new \WP_Error('tour_overlay_unit_rate_selection_mismatch');
  // Never manufacture a one-person/one-room quote for a missing allocation.
  if(!isset($choice['rooms'],$choice['adults'],$choice['children'])){
   $row['unit_id']=$unit_id?:null;$row['unit_rate_id']=$rate_id;$row['pricing_status']='inquiry_only_occupancy_required';$missing[]=$key;$out[]=$row;continue;
  }
  $requested=['rate_id'=>$rate_id,'checkin'=>$start,'checkout'=>$end,
   'rooms'=>$choice['rooms'],'adults'=>$choice['adults'],'children'=>$choice['children']];
  if(array_key_exists('child_ages',$choice))$requested['child_ages']=$choice['child_ages'];
  if(isset($choice['room_occupancy']))$requested['room_occupancy']=$choice['room_occupancy'];
  if(isset($choice['board_type'])||isset($choice['extras']))$requested['addons']=[
   'board_type'=>$choice['board_type']??0,'extras'=>$choice['extras']??[]];
  $quoted=unified_accommodation_preview($requested,'tour_component');
  if(is_wp_error($quoted))return $quoted;
  $row['unit_rate_id']=$rate_id;$row['unit_id']=$quoted['unit_id'];
  $row['price']=$quoted['preview_total'];$row['currency']=$quoted['currency'];
  $row['financial_ledger']=$quoted['financial_ledger'];$row['pricing_status']='price_only_verified_not_inventory';
  $out[]=$row;
  // Inclusion is descriptive: never charge it on top of the Tour Rate.
  $c=$quoted['currency'];$n=$quoted['preview_total'];
  if($stage['price_policy']==='additional')$totals[$c]=round(($totals[$c]??0)+$n,2);
  elseif($stage['price_policy']==='included')$inclusions[$c]=round(($inclusions[$c]??0)+$n,2);
  else{$inquiry_refs[$c]=round(($inquiry_refs[$c]??0)+$n,2);$missing[]=$key;}
 }
 // A missing configured stage is unresolved, not a zero-priced stay.
 foreach(array_keys($allowed) as $key)if(!array_key_exists($key,$stays)&&($is_multi||!empty($allowed[$key]['properties'])))$missing[]=$key;
 $transport_ids=array_column($catalog['internal_transportations'],'id');$tr=[];$seen=[];
 foreach($transports as $item){
  if(!is_array($item)||array_diff(array_keys($item),['id','quantities','stage_key','rate_id']))
   return new \WP_Error('tour_overlay_transport_selection_invalid');
  $id=$positive($item['id']??null);
  if(!$id||!in_array($id,$transport_ids,true)||isset($seen[$id]))
   return new \WP_Error('tour_overlay_transport_not_linked');
  $stage_key=$item['stage_key']??'';if(!is_string($stage_key))return new \WP_Error('tour_overlay_transport_stage_mismatch');
  $stage_map=[];
  if($is_multi)foreach($catalog['plan']['stages'] as $configured){
   if(in_array($id,$configured['transport_ids']??[],true))$stage_map[]=$configured['key'];
  }
  if($stage_map && ($stage_key===''||!in_array($stage_key,$stage_map,true)))
   return new \WP_Error('tour_overlay_transport_stage_mismatch');
  if($stage_key!==''&&!isset($allowed[$stage_key]))
   return new \WP_Error('tour_overlay_transport_unknown_stage');
  $seen[$id]=true;
  $policy=tour_stay_transport_policy($rate,$id);
  if($policy==='included'){
   // Inclusion does not depend on a separately priced Transport Rate.
   $tr[]=['id'=>$id,'stage_key'=>$stage_key,'price_policy'=>'included',
    'price_source'=>'parent_tour_rate','component_sell_amount'=>null,
    'additional_charge'=>0,'status'=>'included_in_tour_rate_unpriced',
    'availability_status'=>'not_checked','checkout_ready'=>false];
   continue;
  }
  $transport_rate=isset($item['rate_id'])?$positive($item['rate_id']):0;if(isset($item['rate_id'])&&!$transport_rate)return new \WP_Error('tour_overlay_transport_rate_invalid');
  $service_date=$is_multi&&$stage_key!==''?$departure->modify('+'.(int)$allowed[$stage_key]['day_offset'].' days')->format('Y-m-d'):$date;
  $quote=unified_transport_preview($id,$item['quantities']??[],$transport_rate,$service_date,'tour_component');
  if(is_wp_error($quote)){
   if(!in_array($quote->get_error_code(),['transport_price_approval_missing_or_stale','transport_certified_price_source_missing','transport_rate_cpt_not_configured'],true))return $quote;
   $tr[]=['id'=>$id,'status'=>'inquiry_only_transport_price_unverified','checkout_ready'=>false];
   $missing[]='transport:'.$id;continue;
  }
  $policy=tour_stay_transport_policy($rate,$id);
  $tr[]=['id'=>$id,'status'=>'quoted_transport_reference_only',
   'price_policy'=>$policy,'price'=>$quote['preview_price'],'currency'=>$quote['currency'],
   'stage_key'=>$stage_key,'travel_date'=>$service_date,'rate_id'=>$quote['rate_id']??null,
   'checkout_ready'=>false];
  $currency=$quote['currency'];
  if($policy==='additional')$totals[$currency]=round(($totals[$currency]??0)+$quote['preview_price'],2);
  else {$transport_references[$currency]=round(($transport_references[$currency]??0)+$quote['preview_price'],2);$missing[]='transport:'.$id;}
 }
 return ['schema'=>1,'source'=>'server_verified_tour_stay_overlay','tour_rate_id'=>$rate,
  'tour_id'=>$catalog['tour_id'],'travel_date'=>$date,'mode'=>$catalog['plan']['mode'],
  'stays'=>$out,'internal_transportations'=>$tr,'additional_by_currency'=>$totals,
  'included_reference_by_currency'=>$inclusions,'inquiry_reference_by_currency'=>$inquiry_refs,'transport_reference_by_currency'=>$transport_references,'unpriced_requests'=>array_values(array_unique($missing)),
  'currency_conversion'=>'none','tour_rate_base_not_included'=>true,
  'inventory_required_for_price'=>false,'availability_status'=>'not_checked',
  'checkout_ready'=>false,'status'=>$missing?'partial_inquiry_preview':'overlay_price_preview_only'];
}
