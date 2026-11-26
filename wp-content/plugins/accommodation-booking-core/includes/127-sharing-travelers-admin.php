<?php
/** Read only declared details from the original source, not purchaser identity. */
if(!defined('ABSPATH'))return;
function abk_sharing_traveler_projection(array $row,array $ctx,array $normalized):array|WP_Error {
 if(($ctx['source_id']??null)!==$row['tour_id']||($ctx['rate_id']??null)!==$row['tour_rate_id']||
    ($normalized['source_form_id']??null)!==$row['form_id']||
    ($normalized['counts']??null)!==['adults'=>$row['declared_adults'],'children'=>0,'infants'=>0]||
    ($normalized['dates']['start']??null)!==$row['departure_date']||
    ($normalized['dates']['flexible']??null)!==false)
  return new WP_Error('sharing_traveler_source_mismatch');
 $n=$row['declared_adults'];
 if(!is_int($n)||$n<1||$n>50)return new WP_Error('sharing_traveler_count_invalid');
 $details=$normalized['traveler_details']??null;
 if(!is_array($details)||!array_is_list($details)||count($details)>$n)return new WP_Error('sharing_traveler_details_invalid');
 $complete=($normalized['traveler_details_opt_in']??false)===true&&count($details)===$n;
 // Partial unnamed rows cannot safely be mapped to a specific traveler slot.
 $receipt=$ctx['intent']['sharing_roster_receipt']??null;$sealed=false;$ids=[];
 if(is_array($receipt)&&class_exists('Commerce\Composition\RequestSharingProjection')){
  if(is_callable(['Commerce\Composition\RequestSharingProjection','verifyRosterReceipt'])){
   $current=\Commerce\Composition\RequestSharingProjection::verifyRosterReceipt($row['form_id'],$row['tour_id'],$row['tour_rate_id'],$normalized,$receipt);
   if($current===null)return new WP_Error('sharing_traveler_roster_changed');
   $ids=$current['member_ids'];
  }elseif(is_callable(['Commerce\Composition\RequestSharingProjection','rosterReceipt'])){
   $current=\Commerce\Composition\RequestSharingProjection::rosterReceipt($row['form_id'],$row['tour_id'],$row['tour_rate_id'],$normalized);
   if($current!==$receipt)return new WP_Error('sharing_traveler_roster_changed');
  }else return new WP_Error('sharing_traveler_roster_provider_missing');
  $sealed=true;
 }
 $out=[];
 for($i=0;$i<$n;$i++){
  $d=$complete?$details[$i]:[];
  if(!is_array($d))return new WP_Error('sharing_traveler_details_invalid');
  $age=$d['age']??null;
  if($age!==null&&(!is_int($age)||$age<0||$age>120))return new WP_Error('sharing_traveler_details_invalid');
  $out[]=['request_id'=>$row['request_id'],'ordinal'=>$i+1,
   'reference'=>isset($ids[$i])?'request-'.$row['request_id'].'-member-'.$ids[$i]:'request-'.$row['request_id'].'-place-'.($i+1),
   'member_id'=>$ids[$i]??null,'persistent_request_member'=>isset($ids[$i]),
   'details_state'=>$complete?'declared_details':'details_unavailable',
   'declared_adult_age_status'=>$age===null?'unknown':($age>=18?'declared_adult':'declared_under_18_review'),
   'name'=>$sealed?$d['name']:null,'roster_integrity_verified'=>$sealed,'identity_verified'=>false,'consent_verified'=>false,'allocation_verified'=>false];
 }
 return ['travelers'=>$out,'details_complete'=>$complete,'identity_verified'=>false,'snapshot_only'=>true];
}
function abk_sharing_travelers_read(array $row):array|WP_Error {
 if(!current_user_can('manage_options')||!current_user_can('edit_post',$row['tour_id'])||!current_user_can('edit_post',$row['tour_rate_id']))
  return new WP_Error('sharing_traveler_access_denied');
 if(!class_exists('Commerce\Composition\RequestSharingProjection')||!class_exists('Commerce\Composition\RequestAdvancePayments')||
    !function_exists('shared_product_form_booking_intent'))return new WP_Error('sharing_traveler_provider_unavailable');
 $fresh=\Commerce\Composition\RequestSharingProjection::read($row['request_id']);
 if(is_wp_error($fresh))return $fresh;
 foreach(['tour_id','tour_rate_id','departure_date','stage_key'] as $key)
  if(($fresh[$key]??null)!==$row[$key])return new WP_Error('sharing_traveler_source_mismatch');
 if(($fresh['source_form_id']??null)!==$row['form_id']||($fresh['source_submission_id']??null)!==$row['submission_id']||
    ($fresh['preview']['booking_adults']??null)!==$row['declared_adults'])
  return new WP_Error('sharing_traveler_source_mismatch');
 $ctx=\Commerce\Composition\RequestAdvancePayments::submissionContext($row['form_id'],$row['submission_id']);
 if(is_wp_error($ctx))return $ctx;
 $normalized=shared_product_form_booking_intent($row['form_id'],$ctx['data'],['product_id'=>$row['tour_id'],'rate_id'=>$row['tour_rate_id']]);
 if(is_wp_error($normalized))return $normalized;
 return abk_sharing_traveler_projection($row,$ctx,$normalized);
}
function abk_sharing_traveler_cards(array $row,$data=null):void {
 $data=$data??abk_sharing_travelers_read($row);
 if(is_wp_error($data)){
  echo '<p class="description">'.esc_html__('Individual details unavailable; declared request count only.','accommodation-booking-core').'</p>';
  for($i=1;$i<=$row['declared_adults'];$i++)echo '<div class="abk-sim-place"><strong>Declared traveler '.$i.'</strong><span>Identity unverified</span></div>';
  return;
 }
 foreach($data['travelers'] as $t){
  echo '<div class="abk-sim-place"><span class="dashicons dashicons-admin-users" aria-hidden="true"></span><strong>'.esc_html($t['name']??('Traveler '.$t['ordinal'])).'</strong><span>'.esc_html($t['reference']).'</span>';
  if($t['roster_integrity_verified'])echo '<span>Saved name declaration</span>';
  if($t['persistent_request_member'])echo '<span>Persistent request member</span>';
  echo '<span>'.esc_html($t['details_state']).'</span><span>'.esc_html($t['declared_adult_age_status']).'</span><span>Identity unverified</span></div>';
 }
}
