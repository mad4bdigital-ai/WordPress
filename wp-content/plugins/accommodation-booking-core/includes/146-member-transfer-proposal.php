<?php
/** Deterministic non-authorizing review requirements for one individual move.
 * No synthetic consent, approval receipt, external provider or write route. */
if(!defined('ABSPATH'))return;
function abk_member_transfer_proposal(array $source,array $target,string $id,array $offers,bool $release,array $evidence):array|WP_Error {
 $rank=abk_member_matching_rank($source,$id,[$target],$offers);
 if(is_wp_error($rank)||count($rank['candidates'])!==1)return new WP_Error('member_transfer_proposal_ineligible');
 if($release!==($source['occupied_places']===1))return new WP_Error('member_transfer_proposal_release_mismatch');
 $groups=[];$members=[];$terms=[];$proof=[];
 foreach(['source'=>$source,'target'=>$target] as $side=>$g){
  if(!preg_match('/^[a-f0-9]{12}$/D',$g['group_reference'])||!preg_match('/^[a-f0-9]{32}$/D',$g['physical_id'])||
     !is_int($g['revision'])||$g['revision']<1||count($g['members'])!==$g['occupied_places'])
   return new WP_Error('member_transfer_proposal_group_invalid');
  $ids=[];
  foreach($g['members'] as $m){
   $mid=$m['member_id']??null;
   if(!is_string($mid)||!preg_match('/^[a-f0-9]{32}$/D',$mid)||isset($members[$mid]))
    return new WP_Error('member_transfer_proposal_identity_invalid');
   $record=['member_id'=>$mid];
   foreach(['request_id','tour_id','tour_rate_id','form_id','submission_id'] as $k){
    if(!is_int($m[$k]??null)||$m[$k]<1)return new WP_Error('member_transfer_proposal_identity_invalid');
    $record[$k]=$m[$k];
   }
   $rid=$record['request_id'];if(!is_array($offers[$rid]??null))return new WP_Error('member_transfer_proposal_offer_missing');
   $e=$evidence[$rid]??null;
   if(!is_array($e)||!is_int($e['review_revision']??null)||$e['review_revision']<1||!is_string($e['offer_digest']??null)||!preg_match('/^[a-f0-9]{64}$/D',$e['offer_digest'])||
      !is_string($e['roster_digest']??null)||!preg_match('/^[a-f0-9]{64}$/D',$e['roster_digest']))return new WP_Error('member_transfer_proposal_evidence_missing');
   $proof[$rid]=$e;$terms[$rid]=$offers[$rid];$members[$mid]=$record;$ids[]=$mid;
  }
  sort($ids,SORT_STRING);
  $groups[$side]=['reference'=>$g['group_reference'],'physical_id'=>$g['physical_id'],'number'=>$g['number'],'revision'=>$g['revision'],
    'occupied'=>$g['occupied_places'],'remaining'=>$g['remaining_places'],'members'=>$ids];
 }
 ksort($members,SORT_STRING);ksort($terms,SORT_NUMERIC);ksort($proof,SORT_NUMERIC);
 $required=[];
 foreach($members as $mid=>$m)$required[]=['kind'=>'member_consent','member_id'=>$mid,'request_id'=>$m['request_id']];
 $rules=$terms[$rank['request_id']]['rules'];sort($rules,SORT_STRING);
 foreach($groups['target']['members'] as $other){
  foreach([[$id,$other],[$other,$id]] as [$left,$right]){
   $required[]=['kind'=>'bilateral_review','member_id'=>$left,'other_member_id'=>$right,'rule'=>'accept_proposed_sharing'];
   foreach($rules as $rule)$required[]=['kind'=>'bilateral_review','member_id'=>$left,'other_member_id'=>$right,'rule'=>$rule];
  }
 }
 $body=['contract'=>'abk.member-transfer.proposal.v1','scope'=>['property_id'=>$source['property_id'],'unit_id'=>$source['unit_id'],
   'checkin'=>$source['checkin'],'checkout'=>$source['checkout'],'capacity'=>$source['occupied_places']+$source['remaining_places']],
   'moving_member'=>$id,'groups'=>$groups,'members'=>$members,'offer_terms'=>$terms,'source_evidence'=>$proof,'release_empty_source'=>$release,'requirements'=>$required];
 $body['proposal_digest']=hash('sha256',wp_json_encode($body));
 return $body+['state'=>'approval_required','consent_verified'=>false,'matching_verified'=>false,'transfer_authorized'=>false];
}
/** No verified accommodation consent provider currently enrolled. Report exact
 * pending requirements, never accept caller-supplied flags as verification. */
function abk_member_transfer_approval_status(array $proposal):array {
 $count=count($proposal['requirements']);
 return ['proposal_digest'=>$proposal['proposal_digest'],'state'=>'approval_provider_unavailable',
  'required_count'=>$count,'verified_count'=>0,'pending_count'=>$count,'transfer_authorized'=>false];
}
