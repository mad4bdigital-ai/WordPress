<?php
/** Shared accommodation place preview. No matching, reservation or checkout mutation. */
if (!defined('ABSPATH')) return;
function abk_sharing_policy($property,$unit,$rate){
 $policy=['schema'=>1,'mode'=>'private_only','matching_rules'=>[],
  'unmatched_policy'=>'wait_for_match'];
 $source='safe_default';
 $rows=['company'=>get_option('abk_accommodation_sharing_policy_v1',null),
  'property'=>get_post_meta($property,'_abk_accommodation_sharing_policy_v1',true),
  'unit'=>get_post_meta($unit,'_abk_accommodation_sharing_policy_v1',true),
  'rate'=>get_post_meta($rate,'_abk_accommodation_sharing_policy_v1',true)];
 foreach($rows as $scope=>$row){
  if($row===''||$row===null)continue;
  if(!is_array($row)||count($row)!==4||($row['schema']??null)!==1||
    !in_array($row['mode']??null,['private_only','same_booking','shared_opt_in'],true)||
    !in_array($row['unmatched_policy']??null,['wait_for_match','company_absorbs_difference','offer_private_requote'],true)||
    !is_array($row['matching_rules']??null)||!array_is_list($row['matching_rules']))
   return new WP_Error('stay_sharing_policy_invalid');
  foreach($row['matching_rules'] as $rule)if(!is_string($rule)||!in_array($rule,
     ['same_gender_preference','adult_age_compatibility','traveler_preferences'],true))
   return new WP_Error('stay_sharing_policy_invalid');
  if(count(array_unique($row['matching_rules']))!==count($row['matching_rules']))return new WP_Error('stay_sharing_policy_invalid');
  $policy=$row;$source=$scope;
 }
 return ['effective'=>$policy,'source'=>$source,'policy_digest'=>hash('sha256',wp_json_encode($policy))];
}
/** The Rate itself must explicitly sell a shared place, at a declared unit
 * occupancy. Never divide a private room rate or infer a single supplement.
 */
function abk_accommodation_sharing_preview($input){
 if(!is_array($input)||array_diff(array_keys($input),['rate_id','checkin','checkout','adults','children','infants','sharing']))
  return new WP_Error('stay_sharing_input_invalid');
 $s=$input['sharing']??null;
 if(!is_array($s)||array_diff(array_keys($s),['mode','consent','target_occupancy'])||
    ($s['mode']??null)!=='shared'||($s['consent']??null)!==true)
  return new WP_Error('stay_sharing_explicit_consent_required');
 $a=$input['adults']??null;$target=$s['target_occupancy']??null;
 if(!is_int($a)||$a<1||!is_int($target)||$target<2||$a>=$target||
   ($input['children']??null)!==0||($input['infants']??null)!==0)
  return new WP_Error('stay_sharing_party_invalid');
 $raw=$input['rate_id']??null;
 if((!is_int($raw)&&!is_string($raw))||!($rate=filter_var($raw,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])))
  return new WP_Error('stay_rate_invalid');
 // Supplier cost Rates must never be republished as shared selling fares.
 if(get_post_meta($rate,'mad4b_rate_price_kind_v1',true)==='cost')
  return new WP_Error('stay_shared_supplier_cost_not_sellable');
 $offer=get_post_meta($rate,'_abk_shared_rate_offer_v1',true);
 if(!is_array($offer)||count($offer)!==5||($offer['schema']??null)!==1||
    ($offer['target_occupancy']??null)!==$target||
    !in_array($offer['basis']??null,['per_person','per_person_night'],true)||
    !is_string($offer['currency']??null)||!preg_match('/^[A-Z]{3}$/D',$offer['currency'])||
    (!is_int($offer['amount']??null)&&!is_string($offer['amount']??null))||
    !preg_match('/^[0-9]{1,8}(?:\.[0-9]{1,2})?$/D',(string)$offer['amount'])||(float)$offer['amount']<=0)
  return new WP_Error('stay_shared_rate_offer_unverified');
 $base=abk_accommodation_quote_base(['rate_id'=>$rate,'checkin'=>$input['checkin']??null,
   'checkout'=>$input['checkout']??null,'adults'=>$a,'children'=>0,'rooms'=>1,'availability_mode'=>'price_only'],true);
 if(is_wp_error($base))return $base;
 if(get_post_meta($rate,'_abk_shared_rate_offer_v1',true)!==$offer||$base['price_basis']!==$offer['basis']||$base['currency']!==$offer['currency']||
    abs($base['base_amount']-(float)$offer['amount'])>0.000001)
  return new WP_Error('stay_shared_rate_offer_changed');
 // Existing native capacity and entity maps govern the full intended unit.
 $capacity=abk_validate_room_occupancy(1,$target,0,(int)abk_meta($rate,'max_adults'),
    (int)abk_meta($rate,'max_children'),(int)abk_meta($base['unit_id'],'max_occupancy'));
 if(is_wp_error($capacity))return $capacity;
 $policy=abk_sharing_policy($base['property_id'],$base['unit_id'],$rate);
 if(is_wp_error($policy))return $policy;
 if($policy['effective']['mode']!=='shared_opt_in')return new WP_Error('stay_sharing_not_enabled');
 $expected=(float)$offer['amount']*$a*($offer['basis']==='per_person_night'?$base['nights']:1);
 if(!is_finite($expected)||abs($base['total']-round($expected,2))>0.000001)
  return new WP_Error('stay_shared_rate_arithmetic_unverified');
 $result=['contract'=>'abk.accommodation-sharing.preview.v1','rate_id'=>$rate,
   'property_id'=>$base['property_id'],'unit_id'=>$base['unit_id'],
   'checkin'=>$input['checkin'],'checkout'=>$input['checkout'],'nights'=>$base['nights'],
   'booking_adults'=>$a,'intended_unit_occupancy'=>$target,'unfilled_places'=>$target-$a,
   'sharing_mode'=>'shared','consent_declared'=>true,'consent_persisted'=>false,
   'basis'=>$offer['basis'],'currency'=>$offer['currency'],'shared_price_reference'=>round($expected,2),
   'policy'=>$policy,'matching_status'=>'pending_matching','matching_verified'=>false,
   'adult_age_verification_pending'=>true,'single_supplement_applied'=>false,
   'unmatched_policy'=>$policy['effective']['unmatched_policy'],
   'availability_status'=>'shared_place_inventory_unverified','availability_checked'=>false,
   'inventory_hold_authorized'=>false,'commercially_approved'=>false,'checkout_ready'=>false];
 $result['reference_digest']=hash('sha256',wp_json_encode($result));
 return $result;
}
