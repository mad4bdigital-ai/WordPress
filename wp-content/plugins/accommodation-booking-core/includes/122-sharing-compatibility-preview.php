<?php
/** Offline/read-only compatibility assessment; never a matching authority. */
if(!defined('ABSPATH'))return;
/**
 * Evaluate anonymized, already assembled inquiry references. The calling
 * operator must obtain consent and verify the actual traveler records elsewhere.
 * No endpoint, traveler lookup, persistent matching or inventory operation.
 */
function abk_sharing_candidate_validate(array $candidate):true|WP_Error {
 $fields=['booking_ref','departure_ref','stage_key','preview','rule_reviews'];
  if(array_diff(array_keys($candidate),$fields)||count($candidate)!==count($fields))
   return new WP_Error('sharing_candidate_invalid');
  foreach(['booking_ref','departure_ref','stage_key'] as $key)
   if(!is_string($candidate[$key])||!preg_match('/^[A-Za-z0-9_-]{1,96}$/D',$candidate[$key]))
    return new WP_Error('sharing_candidate_identity_invalid');
  $q=$candidate['preview'];
  if(!is_array($q)||($q['contract']??null)!=='abk.accommodation-sharing.preview.v1'||
    ($q['sharing_mode']??null)!=='shared'||($q['consent_declared']??null)!==true||
    ($q['matching_status']??null)!=='pending_matching'||($q['matching_verified']??null)!==false||
    ($q['checkout_ready']??null)!==false||($q['inventory_hold_authorized']??null)!==false||
    ($q['commercially_approved']??null)!==false)
   return new WP_Error('sharing_candidate_preview_invalid');
  foreach(['rate_id','property_id','unit_id','booking_adults','intended_unit_occupancy'] as $key)
   if(!is_int($q[$key]??null)||$q[$key]<1)return new WP_Error('sharing_candidate_preview_invalid');
  if($q['intended_unit_occupancy']>50||$q['booking_adults']>=$q['intended_unit_occupancy']||
    ($q['unfilled_places']??null)!==$q['intended_unit_occupancy']-$q['booking_adults'])
   return new WP_Error('sharing_candidate_capacity_invalid');
  foreach(['checkin','checkout'] as $key){
   $v=$q[$key]??null;
   $d=is_string($v)?DateTimeImmutable::createFromFormat('!Y-m-d',$v):false;
   if(!$d||$d->format('Y-m-d')!==$v)return new WP_Error('sharing_candidate_date_invalid');
  }
  if($q['checkin']>=$q['checkout'])return new WP_Error('sharing_candidate_date_invalid');
  $digest=$q['reference_digest']??null;unset($q['reference_digest']);
  if(!is_string($digest)||!hash_equals(hash('sha256',wp_json_encode($q)),$digest))
   return new WP_Error('sharing_candidate_preview_changed');
  $policy=$q['policy']['effective']??null;
  if(!is_array($policy)||($policy['mode']??null)!=='shared_opt_in'||
    !in_array($policy['unmatched_policy']??null,['wait_for_match','company_absorbs_difference','offer_private_requote'],true)||
    ($q['unmatched_policy']??null)!==$policy['unmatched_policy']||
    !is_array($policy['matching_rules']??null)||!array_is_list($policy['matching_rules'])||
    ($q['policy']['policy_digest']??null)!==hash('sha256',wp_json_encode($policy)))
   return new WP_Error('sharing_candidate_policy_invalid');
  foreach($policy['matching_rules'] as $rule)
   if(!is_string($rule)||!in_array($rule,['same_gender_preference','adult_age_compatibility','traveler_preferences'],true))
    return new WP_Error('sharing_candidate_policy_invalid');
  if(!is_array($candidate['rule_reviews'])||array_diff(array_keys($candidate['rule_reviews']),$policy['matching_rules']))
   return new WP_Error('sharing_candidate_review_invalid');
  foreach($candidate['rule_reviews'] as $review)
   if(!in_array($review,['compatible','incompatible','unreviewed'],true))
    return new WP_Error('sharing_candidate_review_invalid');
 return true;
}
function abk_sharing_compatibility_preview(array $left,array $right):array|WP_Error {
 foreach([$left,$right] as $candidate){
  $valid=abk_sharing_candidate_validate($candidate);
  if(is_wp_error($valid))return $valid;
 }
 $a=$left['preview'];$b=$right['preview'];$issues=[];
 if($left['booking_ref']===$right['booking_ref'])$issues[]='same_booking_not_stranger_match';
 foreach(['departure_ref','stage_key'] as $key)if($left[$key]!==$right[$key])$issues[]='different_'.$key;
 foreach(['property_id','unit_id','rate_id','checkin','checkout','intended_unit_occupancy','currency','basis','unmatched_policy'] as $key)
  if(($a[$key]??null)!==($b[$key]??null))$issues[]='different_'.$key;
 if($a['policy']['policy_digest']!==$b['policy']['policy_digest'])$issues[]='different_policy';
 $count=$a['booking_adults']+$b['booking_adults'];
 if($count>$a['intended_unit_occupancy'])$issues[]='capacity_exceeded';
 $pending=[];
 foreach(array_unique(array_merge($a['policy']['effective']['matching_rules'],$b['policy']['effective']['matching_rules'])) as $rule){
  $l=$left['rule_reviews'][$rule]??'unreviewed';$r=$right['rule_reviews'][$rule]??'unreviewed';
  if($l==='incompatible'||$r==='incompatible')$issues[]='incompatible_rule:'.$rule;
  elseif($l!=='compatible'||$r!=='compatible')$pending[]=$rule;
 }
 return ['contract'=>'abk.sharing-compatibility.preview.v1',
  'state'=>$issues?'incompatible':($pending?'review_required':'candidate_compatible_preview'),
  'blockers'=>$issues,'pending_rules'=>$pending,
  'combined_declared_adults'=>$count,'remaining_places'=>max(0,$a['intended_unit_occupancy']-$count),
  'declared_reviews_only'=>true,'consent_verified'=>false,'adult_identity_verified'=>false,
  'matching_verified'=>false,'allocation_authorized'=>false,'inventory_hold_authorized'=>false,
  'checkout_ready'=>false,'commercially_approved'=>false];
}

/**
 * Recompute a proposed shared-unit plan from currently active anonymous inquiry
 * candidates. Each pair supplies separate bilateral rule reviews. Cancellation
 * and timeout are declared operator observations, not persisted events.
 * A plan is not a booking, stock hold, charge or proof of consent.
 */
function abk_sharing_group_plan(array $members,array $pair_reviews,bool $matching_window_closed=false):array|WP_Error {
 if(!array_is_list($members)||!$members||count($members)>50||!array_is_list($pair_reviews)||count($pair_reviews)>1225)
  return new WP_Error('sharing_group_input_invalid');
 $active=[];$seen=[];$withdrawn=0;$issues=[];$pending=[];$evidence=[];
 foreach($members as $member){
  if(!is_array($member)||count($member)!==2||!in_array($member['state']??null,['active','withdrawn'],true)||!is_array($member['candidate']??null))
   return new WP_Error('sharing_group_member_invalid');
  $c=$member['candidate'];$valid=abk_sharing_candidate_validate($c);
  if(is_wp_error($valid))return $valid;
  $ref=$c['booking_ref'];if(isset($seen[$ref]))return new WP_Error('sharing_group_duplicate_booking');
  $seen[$ref]=true;
  if($member['state']==='withdrawn'){$withdrawn++;continue;}
  $q=$c['preview'];
  // Fresh native rate and current effective sharing policy; stale previews
  // must be replaced, not silently repriced or marked as consented.
  $fresh=abk_accommodation_sharing_preview(['rate_id'=>$q['rate_id'],'checkin'=>$q['checkin'],
    'checkout'=>$q['checkout'],'adults'=>$q['booking_adults'],'children'=>0,'infants'=>0,
    'sharing'=>['mode'=>'shared','consent'=>true,'target_occupancy'=>$q['intended_unit_occupancy']]]);
  if(is_wp_error($fresh)||($fresh['reference_digest']??null)!==$q['reference_digest'])$issues[]='active_offer_changed';
  $active[$ref]=$c;$evidence[$ref]=$q['reference_digest'];
 }
 $reviews=[];
 foreach($pair_reviews as $pair){
  if(!is_array($pair)||count($pair)!==4||!is_string($pair['left_ref']??null)||!is_string($pair['right_ref']??null)||
     !isset($active[$pair['left_ref']],$active[$pair['right_ref']])||$pair['left_ref']===$pair['right_ref']||
     !is_array($pair['left_reviews']??null)||!is_array($pair['right_reviews']??null))
   return new WP_Error('sharing_group_pair_invalid');
  $l=$pair['left_ref'];$r=$pair['right_ref'];
  if(strcmp($l,$r)>0){[$l,$r]=[$r,$l];[$pair['left_reviews'],$pair['right_reviews']]=[$pair['right_reviews'],$pair['left_reviews']];}
  $key=$l.':'.$r;if(isset($reviews[$key]))return new WP_Error('sharing_group_pair_duplicate');
  $reviews[$key]=[$pair['left_reviews'],$pair['right_reviews']];
 }
 ksort($active,SORT_STRING);ksort($evidence,SORT_STRING);ksort($reviews,SORT_STRING);
 $refs=array_keys($active);$count=0;$capacity=null;$policy=null;
 foreach($active as $c){
  $q=$c['preview'];$count+=$q['booking_adults'];
  if($capacity===null){$capacity=$q['intended_unit_occupancy'];$policy=$q['unmatched_policy'];}
 }
 for($i=0;$i<count($refs);$i++)for($j=$i+1;$j<count($refs);$j++){
  $l=$refs[$i];$r=$refs[$j];$key=$l.':'.$r;
  $a=$active[$l];$b=$active[$r];
  $a['rule_reviews']=$reviews[$key][0]??[];$b['rule_reviews']=$reviews[$key][1]??[];
  $assessment=abk_sharing_compatibility_preview($a,$b);
  if(is_wp_error($assessment))return $assessment;
  foreach($assessment['blockers'] as $issue)$issues[]=$issue;
  if(!isset($reviews[$key]))$pending[]='pair_review_missing';
  foreach($assessment['pending_rules'] as $rule)$pending[]=$rule;
 }
 if($capacity!==null&&$count>$capacity)$issues[]='group_capacity_exceeded';
 $remaining=$capacity===null?null:max(0,$capacity-$count);
 $action='none';
 if(!$active)$state='no_active_requests';
 elseif($issues)$state='revalidation_required';
 elseif($pending)$state='review_required';
 elseif($remaining===0)$state='candidate_group_full';
 else{
  $state='waiting_for_match';
  if($matching_window_closed){
   $state='unmatched_policy_review';
   $action=match($policy){
    'company_absorbs_difference'=>'review_company_cost_difference',
    'offer_private_requote'=>'prepare_new_private_quote_for_consent',
    'wait_for_match'=>'review_waiting_window',
    default=>'review_policy_missing'};
  }
 }
 $result=['contract'=>'abk.shared-accommodation.group-plan.preview.v1','state'=>$state,
  'active_request_count'=>count($active),'withdrawn_request_count'=>$withdrawn,
  'declared_adults'=>$count,'intended_unit_occupancy'=>$capacity,'remaining_places'=>$remaining,
  'blockers'=>array_values(array_unique($issues)),'pending_rules'=>array_values(array_unique($pending)),
  'unmatched_action_candidate'=>$action,'matching_window_closed_declared'=>$matching_window_closed,
  'source_preview_set_digest'=>hash('sha256',wp_json_encode([$evidence,$reviews])),
  'consent_verified'=>false,'matching_verified'=>false,'allocation_authorized'=>false,
  'inventory_hold_authorized'=>false,'single_supplement_applied'=>false,'checkout_ready'=>false,
  'commercially_approved'=>false];
 $result['plan_digest']=hash('sha256',wp_json_encode($result));return $result;
}

/** A candidate group consumes one physical accommodation unit, not one
 * unit per booking. Native stock is consulted without creating a hold.
 * This does not prove a particular room is free across all nights.
 */
function abk_sharing_group_stock_preview(array $members,array $pair_reviews,bool $window_closed=false):array|WP_Error {
 $plan=abk_sharing_group_plan($members,$pair_reviews,$window_closed);
 if(is_wp_error($plan))return $plan;
 $out=['contract'=>'abk.shared-accommodation.stock.preview.v1','group_plan'=>$plan,
  'required_physical_units'=>null,'requested_places'=>$plan['declared_adults'],
  'remaining_places_in_candidate_unit'=>$plan['remaining_places'],
  'stock_status'=>'group_not_ready','stock_issue'=>null,'native_stock_receipt'=>null,
  'inventory_hold_authorized'=>false,'allocation_authorized'=>false,
  'matching_verified'=>false,'checkout_ready'=>false,'commercially_approved'=>false];
 if(!in_array($plan['state'],['candidate_group_full','waiting_for_match','unmatched_policy_review'],true))return $out;
 $q=null;foreach($members as $m)if($m['state']==='active'){$q=$m['candidate']['preview'];break;}
 if(!$q)return $out;
 $out['required_physical_units']=1;
 $policy=abk_meta($q['rate_id'],'inventory_policy');
 if($policy!=='allotment'){
  $out['stock_status']=$policy==='on_request'?'on_request_unconfirmed':'inventory_policy_unverified';
  return $out;
 }
 $schedule=abk_sailing_shadow_check($q['rate_id'],$q['checkin'],$q['checkout'],$q['unit_id'],1,false);
 if(is_wp_error($schedule))$stock=$schedule;
 elseif(($schedule['mode']??null)==='sailing')
  $stock=abk_sailing_shadow_check($q['rate_id'],$q['checkin'],$q['checkout'],$q['unit_id'],1,true);
 else $stock=abk_stay_inventory_check($q['unit_id'],$q['checkin'],$q['checkout'],1);
 // Re-read the plan after native stock read; neither a stale plan nor
 // availability is a reservation or a persisted allocation.
 $again=abk_sharing_group_plan($members,$pair_reviews,$window_closed);
 if(is_wp_error($again)||$again!==$plan||abk_meta($q['rate_id'],'inventory_policy')!==$policy){
  $out['stock_status']='group_changed_during_stock_read';return $out;
 }
 if(is_wp_error($stock)){
  $out['stock_issue']=$stock->get_error_code();
  $out['stock_status']=in_array($out['stock_issue'],['stay_inventory_unavailable','stay_sailing_cabins_unavailable'],true)
   ?'unit_stock_unavailable':'unit_stock_unverified';
  return $out;
 }
 $out['stock_status']='one_unit_stock_shadow_available';
 $out['native_stock_receipt']=$stock;
 return $out;
}

/** Member-level selling references, not supplier costs or payable balances.
 * Reuses the group planner and native offer arithmetic. Never divides a
 * whole-unit retail quote, invents an absent companion, or charges a supplement.
 */
function abk_sharing_member_price_preview(array $members,array $pair_reviews,bool $window_closed=false):array|WP_Error {
 $plan=abk_sharing_group_plan($members,$pair_reviews,$window_closed);
 if(is_wp_error($plan))return $plan;
 $out=['contract'=>'abk.shared-accommodation.member-price.preview.v1',
  'group_plan_digest'=>$plan['plan_digest'],'state'=>$plan['state'],
  'currency'=>null,'member_references'=>[],'group_selling_reference_minor'=>null,
  'unfilled_place_reference_minor'=>null,'required_physical_units'=>null,
  'supplier_cost_minor'=>null,'supplier_cost_verified'=>false,
  'profit_minor'=>null,'unmatched_action_candidate'=>$plan['unmatched_action_candidate'],
  'single_supplement_applied'=>false,'member_payment_authorized'=>false,
  'matching_verified'=>false,'rate_generation_ready'=>false,'checkout_ready'=>false,'commercially_approved'=>false];
 if(!in_array($plan['state'],['candidate_group_full','waiting_for_match','unmatched_policy_review'],true))return $out;
 $unitFare=null;$currency=null;$sum=0;$rows=[];$adults=0;
 foreach($members as $member){
  if($member['state']!=='active')continue;
  $c=$member['candidate'];$q=$c['preview'];
  $fresh=abk_accommodation_sharing_preview(['rate_id'=>$q['rate_id'],'checkin'=>$q['checkin'],'checkout'=>$q['checkout'],
    'adults'=>$q['booking_adults'],'children'=>0,'infants'=>0,
    'sharing'=>['mode'=>'shared','consent'=>true,'target_occupancy'=>$q['intended_unit_occupancy']]]);
  if(is_wp_error($fresh)||$fresh!==$q)return new WP_Error('sharing_member_price_source_changed');
  $v=$fresh['shared_price_reference'];
  if((!is_float($v)&&!is_int($v))||!is_finite($v)||$v<=0||$v>10000000)
   return new WP_Error('sharing_member_price_invalid');
  $minor=(int)round($v*100);$n=$fresh['booking_adults'];
  if(abs($v*100-$minor)>0.00001||$minor%$n!==0)return new WP_Error('sharing_member_price_minor_unresolved');
  $perPlace=intdiv($minor,$n);
  if($unitFare===null){$unitFare=$perPlace;$currency=$fresh['currency'];}
  if($unitFare!==$perPlace||$currency!==$fresh['currency']||$sum>1000000000-$minor)
   return new WP_Error('sharing_member_price_dimensions_conflict');
  $sum+=$minor;$adults+=$n;
  $rows[$c['booking_ref']]=['booking_ref'=>$c['booking_ref'],'adults'=>$n,'selling_reference_minor'=>$minor,
    'per_place_reference_minor'=>$perPlace,'source_rate_id'=>$fresh['rate_id'],'source_preview_digest'=>$fresh['reference_digest'],
    'amount_role'=>'selling_reference_not_supplier_cost','payable_amount_minor'=>null];
 }
 if(!$rows||$adults!==$plan['declared_adults'])return new WP_Error('sharing_member_price_coverage_invalid');
 $again=abk_sharing_group_plan($members,$pair_reviews,$window_closed);
 if(is_wp_error($again)||$again!==$plan)return new WP_Error('sharing_member_price_source_changed');
 $vacant=$plan['remaining_places']*$unitFare;
 if($vacant>1000000000-$sum)return new WP_Error('sharing_member_price_dimensions_conflict');
 ksort($rows,SORT_STRING);
 $out['currency']=$currency;$out['member_references']=array_values($rows);$out['group_selling_reference_minor']=$sum;
 // Foregone potential selling reference, NOT a verified loss or cost gap.
 $out['unfilled_place_reference_minor']=$vacant;$out['required_physical_units']=1;
 $out['reference_digest']=hash('sha256',wp_json_encode($out));
 return $out;
}
