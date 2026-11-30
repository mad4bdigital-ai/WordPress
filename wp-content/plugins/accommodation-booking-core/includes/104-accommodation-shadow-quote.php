<?php
/** Accommodation Booking: Accommodation shadow quote. No cart/order writes. */
if (!defined('ABSPATH')) return;
function abk_accommodation_shadow_quote($input){
 // Whole-unit consumers must never interpret a shared-place fare as a private unit.
 if(!is_array($input))return new WP_Error('stay_invalid_input');
 if(array_key_exists('sharing',$input))return new WP_Error('stay_use_explicit_sharing_preview');
 return abk_accommodation_quote_base($input);
}
/** Internal read-only native arithmetic. Shared offers use their own public contract. */
function abk_accommodation_quote_base($input,bool $shared_preview=false){
 if(!is_array($input))return new WP_Error('stay_invalid_input');
 $availability_mode=$input['availability_mode']??'checked';
 if(!in_array($availability_mode,['checked','price_only'],true))return new WP_Error('stay_availability_mode_invalid');
 $map=abk_entity_map();if(is_wp_error($map))return $map;
 $meta_map=abk_meta_map();if(is_wp_error($meta_map))return $meta_map;
 $raw_rate=$input['rate_id']??null;
 if((!is_int($raw_rate)&&!is_string($raw_rate))||!($rate_id=filter_var($raw_rate,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])))return new WP_Error('stay_rate_invalid');
 $rate=get_post($rate_id);
 if(!$rate||$rate->post_type!==$map['rate_post_type']||$rate->post_status!=='publish'||!empty($rate->post_password))return new WP_Error('stay_rate_not_published');
 if(!$shared_preview){
  $offer=get_post_meta($rate_id,'_abk_shared_rate_offer_v1',true);
  if($offer!==''&&$offer!==null)return new WP_Error('stay_shared_rate_requires_sharing_preview');
 }
 $unit_id=absint(abk_meta($rate_id,'related_unit'));$property_id=absint(abk_meta($rate_id,'related_property'));
 if(get_post_type($unit_id)!==$map['unit_post_type']||get_post_status($unit_id)!=='publish')return new WP_Error('stay_unit_invalid');
 if(get_post_type($property_id)!==$map['property_post_type']||get_post_status($property_id)!=='publish')return new WP_Error('stay_property_invalid');
 foreach([$unit_id,$property_id] as $id){$entity=get_post($id);if(!$entity||!empty($entity->post_password))return new WP_Error('stay_source_protected');}
 global $wpdb;
 $linked=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}{$map['relation_table_suffix']} WHERE rel_id=%d AND parent_object_id=%d AND child_object_id=%d",(int)$map['relation_id'],$property_id,$unit_id));
 if($linked!==1)return new WP_Error('stay_relation_223_missing');
 if(abk_meta($unit_id,'unit_readiness')!=='validated')return new WP_Error('stay_unit_not_validated');
 if(abk_meta($property_id,'property_eligibility')!=='supported')return new WP_Error('stay_property_eligibility_not_certified');
 if(abk_meta($rate_id,'rate_stop_sale'))return new WP_Error('stay_stop_sale');
 $start=$input['checkin']??null;$end=$input['checkout']??null;
 if(!is_string($start)||!is_string($end))return new WP_Error('stay_invalid_dates');
 $a=DateTimeImmutable::createFromFormat('!Y-m-d',$start);$b=DateTimeImmutable::createFromFormat('!Y-m-d',$end);
 if(!$a||!$b||$a->format('Y-m-d')!==$start||$b->format('Y-m-d')!==$end||$b<=$a)return new WP_Error('stay_invalid_dates');
 $nights=(int)$a->diff($b)->days;if($nights>365)return new WP_Error('stay_nights_exceeded');
 foreach(['rate_start'=>$start,'rate_end'=>$end] as $key=>$date){$v=(string)abk_meta($rate_id,$key);if(!$v)return new WP_Error('stay_rate_window_unset');if($key==='rate_start'&&$date<$v||$key==='rate_end'&&$date>$v)return new WP_Error('stay_outside_rate_window');}
 $min=(int)abk_meta($rate_id,'min_nights');$max=(int)abk_meta($rate_id,'max_nights');
 if($min<1||$max<$min||$nights<$min||$nights>$max)return new WP_Error('stay_length_not_allowed');
 foreach(['adults','children','rooms'] as $key)if(array_key_exists($key,$input)&&!is_int($input[$key])&&!is_string($input[$key]))return new WP_Error('stay_occupancy_not_allowed');
 $adults=filter_var($input['adults']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>50]]);
 $children=filter_var($input['children']??0,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>50]]);
 if($adults===false||$children===false)return new WP_Error('stay_occupancy_not_allowed');
 $requested_rooms=filter_var($input['rooms']??1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>99]]);
 if($requested_rooms===false)return new WP_Error('stay_rooms_invalid');
 $sailing=function_exists('abk_sailing_shadow_check')?abk_sailing_shadow_check($rate_id,$start,$end,$unit_id,$requested_rooms,false):null;
 if(is_wp_error($sailing))return $sailing;
 if(!class_exists('MAD4B_Age_Aware_Stay')&&(array_key_exists('child_ages',$input)||array_reduce((array)($input['room_occupancy']??[]),static fn($has,$row)=>$has||(is_array($row)&&array_key_exists('child_ages',$row)),false)))return new WP_Error('stay_age_registry_unavailable');
 $age_policy=class_exists('MAD4B_Age_Aware_Stay')?MAD4B_Age_Aware_Stay::preview($input,$property_id,$unit_id,$rate_id,$adults,$children,$requested_rooms):null;
 if(is_wp_error($age_policy))return $age_policy;
 $occupancy=abk_validate_room_occupancy($requested_rooms,$adults,$children,(int)abk_meta($rate_id,'max_adults'),(int)abk_meta($rate_id,'max_children'),(int)abk_meta($unit_id,'max_occupancy'),$input['room_occupancy']??null,is_array($age_policy)?$age_policy['capacity_children']:null);
 if(is_wp_error($occupancy))return $occupancy;
 // Inventory is a separate operational concern; it is never a prerequisite
 // for the financial quote. Quote validity still requires a published rate,
 // linked unit/property, valid dates, occupancy and a trusted amount.
 $inventory=(string)abk_meta($rate_id,'inventory_policy');
 $calendar=null;$inventory_issue=null;
 $inventory_status='not_managed_price_only';
 if($inventory==='on_request')$inventory_status='on_request_unconfirmed';
 elseif($inventory==='allotment' && $availability_mode==='price_only')$inventory_status='not_checked_price_only';
 elseif($inventory==='allotment'){
  if(($sailing['mode']??'overnight')==='sailing'){
   $available=abk_sailing_shadow_check($rate_id,$start,$end,$unit_id,$requested_rooms,true);
  }else{
   $available=function_exists('abk_stay_inventory_check')
      ?abk_stay_inventory_check($unit_id,$start,$end,$requested_rooms)
      :new WP_Error('stay_inventory_engine_missing');
  }
  if(is_wp_error($available)){
   $inventory_issue=$available->get_error_code();
   $inventory_status=in_array($inventory_issue,['stay_inventory_unavailable','stay_sailing_cabins_unavailable'],true)
     ?'unavailable_price_only':'inventory_unverified_price_only';
  }else{
   $calendar=$available;
   $inventory_status=($sailing['mode']??'overnight')==='sailing'
      ?'sailing_cabin_inventory_shadow_only':'calendar_validated_shadow_only';
  }
 }elseif($inventory!=='')$inventory_status='unrecognized_inventory_policy_price_only';

 $rooms=$requested_rooms;
 $basis=(string)abk_meta($rate_id,'price_unit');
 // Occupancy input is per requested booking, while room/cabin pricing is per booked unit.
 // Per-stay pricing for multiple rooms has no certified allocation rule: fail closed.
 if($basis==='per_stay'&&$rooms!==1)return new WP_Error('stay_per_stay_multi_unit_not_certified');
 $multiplier=abk_price_multiplier($basis,$nights,$rooms,$adults,$children);
 if(is_wp_error($multiplier))return $multiplier;
 if(is_array($age_policy))$multiplier=MAD4B_Age_Aware_Stay::multiplier($basis,$nights,$rooms,$adults,$children,$age_policy);
 if(is_wp_error($multiplier))return $multiplier;
 $allowed=abk_price_unit_choices();if(is_wp_error($allowed))return $allowed;
 if(!isset($allowed['values'][$basis]))return new WP_Error('stay_price_unit_not_in_glossary');
 $amount=abk_meta($rate_id,'base_amount');$currency=(string)abk_meta($rate_id,'currency');
 if(!is_numeric($amount)||!is_finite((float)$amount)||(float)$amount<=0||!preg_match('/^[A-Z]{3}$/',$currency))return new WP_Error('stay_rate_amount_currency_invalid');
 $result=['schema_version'=>1,'rate_id'=>$rate_id,'property_id'=>$property_id,'unit_id'=>$unit_id,'nights'=>$nights,'rooms'=>$rooms,'room_occupancy'=>$occupancy,'adults'=>$adults,'children'=>$children,'price_basis'=>$basis,'base_amount'=>(float)$amount,'total'=>round((float)$amount*$multiplier,2),'currency'=>$currency,'inventory_status'=>$inventory_status,'inventory_issue'=>$inventory_issue,'inventory_policy'=>$inventory,'availability_checked'=>$availability_mode==='checked'&&$inventory==='allotment','inventory_receipt'=>$calendar,'sailing_receipt'=>$sailing,'checkout_ready'=>false,'status'=>'shadow_preview_only','source'=>'property-rates'];
 if(is_array($age_policy))$result['age_policy_receipt']=$age_policy;
 if(!empty($input['preview_supplier_margin'])){
  $cost=$input['supplier_unit_cost']??null;
  $margin=abk_margin_preview($basis,$multiplier,$cost,$currency);
  if(is_wp_error($margin))return $margin;
  $result['supplier_margin_receipt']=$margin;
  $result['quoted_base_amount']=$result['total'];
  // Diagnostic only: do not silently substitute cost-derived totals into bookings.
 }
 if(!empty($input['addons']) && !function_exists('abk_stay_addons'))return new WP_Error('stay_addon_provider_unavailable');
 if(!empty($input['addons']) && function_exists('abk_stay_addons')){
  $addons=abk_stay_addons($result,$input['addons']);if(is_wp_error($addons))return $addons;
  $result['base_total']=$result['total'];$result['add_on_receipt']=$addons;
  $result['total']=round($result['base_total']+$addons['addon_total'],2);
 }
 if(function_exists('abk_accommodation_rule_receipts')){
  $receipts=abk_accommodation_rule_receipts($result);if(is_wp_error($receipts))return $receipts;
  $result['rule_receipts']=$receipts;
 }
 return $result;
}

/** Explicit price-unit arithmetic, shared by full quotes and isolated tests. */
function abk_price_multiplier($basis,$nights,$rooms,$adults,$children){
 if(!is_int($nights)||$nights<1||!is_int($rooms)||$rooms<1||!is_int($adults)||$adults<1||!is_int($children)||$children<0)return new WP_Error('stay_quantity_invalid');
 if($basis==='per_stay'&&$rooms!==1)return new WP_Error('stay_per_stay_multi_unit_not_certified');
 return match($basis){'per_room_night','per_cabin_night'=>$nights*$rooms,'per_person'=>$adults+$children,'per_person_night'=>$nights*($adults+$children),'per_stay'=>1,default=>new WP_Error('stay_price_basis_invalid')};
}

/** Verify actual guest placement rather than applying one-room occupancy limits to a whole booking. */
function abk_validate_room_occupancy($rooms,$adults,$children,$max_adults,$max_children,$max_occupancy,$assignments=null,$age_capacity_children=null){
 if(!is_int($rooms)||$rooms<1||!is_int($adults)||$adults<1||!is_int($children)||$children<0||$max_adults<1||$max_children<0||$max_occupancy<1)return new WP_Error('stay_occupancy_not_allowed');
 if($assignments===null){
  if($rooms!==1)return new WP_Error('stay_room_assignment_required');
  $assignments=[['adults'=>$adults,'children'=>$children]];
 }
 if(!is_array($assignments)||!array_is_list($assignments)||count($assignments)!==$rooms)return new WP_Error('stay_room_assignment_invalid');
 if($age_capacity_children!==null&&(!is_array($age_capacity_children)||count($age_capacity_children)!==$rooms))return new WP_Error('stay_age_assignment_invalid');
 $sumAdults=0;$sumChildren=0;$normalized=[];
 foreach($assignments as $room_index=>$row){
  if(!is_array($row)||!isset($row['adults'],$row['children'])||!is_int($row['adults'])||!is_int($row['children']))return new WP_Error('stay_room_assignment_invalid');
  $a=$row['adults'];$c=$row['children'];
  $effective=$age_capacity_children===null?$c:($age_capacity_children[$room_index]??null);
  if(!is_int($effective)||$effective<0||$effective>$c)return new WP_Error('stay_age_capacity_invalid');
  if($a<1||$c<0||$a>$max_adults||$effective>$max_children||$a+$effective>$max_occupancy)return new WP_Error('stay_room_capacity_exceeded');
  $sumAdults+=$a;$sumChildren+=$c;$normalized[]=['adults'=>$a,'children'=>$c];
 }
 if($sumAdults!==$adults||$sumChildren!==$children)return new WP_Error('stay_room_guest_totals_mismatch');
 return $normalized;
}
