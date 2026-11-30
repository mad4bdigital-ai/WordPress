<?php
/** Read-only accommodation add-on composer, never payment authority. */
if (!defined('ABSPATH')) return;
function abk_stay_addons($quote,$selections){
 $nested=abk_nested_map();if(is_wp_error($nested))return $nested;
 if(!is_array($quote)||!is_array($selections))return new WP_Error('stay_addons_invalid_input');
 $unit=absint($quote['unit_id']??0);$rate=absint($quote['rate_id']??0);
 $catalog=abk_accommodation_services_catalog($unit);if(is_wp_error($catalog))return $catalog;
 $currency=$quote['currency'];$nights=(int)$quote['nights'];$guests=(int)$quote['adults']+(int)$quote['children'];
 $extraContext=['nights'=>$nights,'units'=>(int)$quote['rooms'],
   'adults'=>(int)$quote['adults'],'children'=>(int)$quote['children'],
   'unit_kind'=>$quote['price_basis']??null];
 $lines=[];$seen=[];$selectedLinkedAmenityTerms=[];
 $included_board=absint(abk_meta($rate,'rate_board'));
 $board=absint($selections['board_type']??0);
 if($board){
  $term=get_term($board,'board-type');if(!$term||is_wp_error($term))return new WP_Error('stay_board_term_unknown');
  if($board===$included_board){$lines[]=['kind'=>'meal','code'=>'board:'.$board,'amount'=>0,'source'=>'included_in_rate'];}
  else{
   $plans=abk_meta($rate,'rate_meals');
   if(!is_array($plans))return new WP_Error('stay_meal_plan_missing');
   $matches=array_values(array_filter($plans,fn($p)=>is_array($p)&&(int)($p[$nested['meal_term']]??0)===$board));
   if(count($matches)!==1)return new WP_Error('stay_meal_plan_missing_or_ambiguous');
   $plan=$matches[0];
   if(!class_exists('Shared_Extra_Unit_V1'))return new WP_Error('stay_shared_extra_provider_missing');
   $meal=Shared_Extra_Unit_V1::quote($plan[$nested['meal_price']]??null,
      $plan[$nested['meal_currency']]??'',$currency,
      $plan[$nested['meal_basis']]??'',$extraContext);
   if(is_wp_error($meal))return $meal;
   $lines[]=['kind'=>'meal','code'=>'board:'.$board,'amount'=>$meal['amount'],
     'source'=>'rate_meal_plan','price_receipt'=>$meal];
  }
 }
 $extras=$selections['extras']??[];if(!is_array($extras)||count($extras)>20)return new WP_Error('stay_extras_invalid');
 foreach($extras as $requested){
  $code=is_array($requested)?($requested['code']??null):$requested;
  $quantity=is_array($requested)?($requested['quantity']??null):1;
  if(!is_string($code)||!is_int($quantity)||$quantity<1||$quantity>100||
     isset($seen[$code]))return new WP_Error('stay_extras_duplicate_or_invalid');
  $seen[$code]=true;
  $match=array_values(array_filter($catalog['optional_services'],fn($r)=>$r['code']===$code));
  if(count($match)!==1)return new WP_Error('stay_extra_unknown_or_ambiguous');
  $extra=$match[0];
  $linkedTerm=absint($extra['canonical_amenity_term_id']??0);
  if($linkedTerm){
   if(isset($selectedLinkedAmenityTerms[$linkedTerm]))
     return new WP_Error('stay_duplicate_linked_amenity_charge');
   $selectedLinkedAmenityTerms[$linkedTerm]=$code;
  }
  if(!class_exists('Shared_Extra_Unit_V1'))return new WP_Error('stay_shared_extra_provider_missing');
  $priced=Shared_Extra_Unit_V1::quote($extra['amount'],$extra['currency'],
     $currency,$extra['basis'],$extraContext,$quantity);
  if(is_wp_error($priced))return $priced;
  $lines[]=['kind'=>'extra','code'=>$code,'amount'=>$priced['amount'],
    'source'=>'unit_optional_services','price_receipt'=>$priced];
 }
 if(array_key_exists('amenities',$selections)){
  if(!class_exists('Shared_Property_Amenity_Offers'))
    return new WP_Error('stay_amenity_provider_missing');
  $property=absint($quote['property_id']??0);
  $amenityCatalog=Shared_Property_Amenity_Offers::catalog($property,$unit);
  if(is_wp_error($amenityCatalog))return $amenityCatalog;
  $amenitySelection=$selections['amenities'];
  if(!is_array($amenitySelection))return new WP_Error('stay_amenity_selection_invalid');
  foreach($amenitySelection as $item){
   if(!is_array($item)||!isset($item['term_id']))
     return new WP_Error('stay_amenity_double_count_or_invalid');
   $canonical=Shared_Property_Amenity_Offers::canonical_term($item['term_id']);
   if(!$canonical||isset($selectedLinkedAmenityTerms[$canonical]))
     return new WP_Error('stay_amenity_double_count_or_invalid');
  }
  $additional=Shared_Property_Amenity_Offers::quote_selection(
    $amenitySelection,$amenityCatalog,$extraContext,$currency);
  if(is_wp_error($additional))return $additional;
  $lines=array_merge($lines,$additional['lines']);
 }
 $taxStatus=function_exists('wc_tax_enabled')&&wc_tax_enabled()?
    'pending_verified_tax_class_and_jurisdiction':'not_configured_for_staging';
 $ageStatus=((int)($quote['children']??0)>0)?
    'child_service_tariffs_unverified':'no_children_in_quote';
 foreach($lines as &$line){
  if(!in_array($line['kind']??'',['extra','amenity','meal'],true))continue;
  $line['tax_status']=$taxStatus;
  if(($line['price_receipt']['basis']??'')==='per_person'||
     ($line['price_receipt']['basis']??'')==='per_person_night')
   $line['child_price_status']=$ageStatus;
 }
 unset($line);
 return ['lines'=>$lines,'addon_total'=>round(array_sum(array_column($lines,'amount')),2),
   'currency'=>$currency,'tax_status'=>$taxStatus,'tax_calculated'=>false,
   'children_priced_per_supplier_policy'=>((int)($quote['children']??0)===0),
   'financially_complete'=>false,
   'status'=>'shadow_addons_only','checkout_ready'=>false];
}
