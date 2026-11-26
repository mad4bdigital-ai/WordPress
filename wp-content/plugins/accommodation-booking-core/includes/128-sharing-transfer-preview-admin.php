<?php
/** In-memory transfer scenario. No write endpoint or stock/price authority. */
if(!defined('ABSPATH'))return;
function abk_sharing_transfer_inputs(array $groups,array $rosters):array|WP_Error {
 $out=[];$owners=[];$ids=[];
 foreach($groups as $g){
  if(($g['state']??null)!=='recorded_active_hold'||($g['matches_selected_capacity']??false)!==true)continue;
  $ref=$g['reference']??null;$cap=$g['capacity']??null;$members=$g['members']??null;
  if(!is_string($ref)||!preg_match('/^[a-f0-9]{12}$/D',$ref)||isset($out[$ref])||
    !is_int($cap)||$cap<2||$cap>50||!is_array($members)||!$members||
    !is_int($g['revision']??null)||$g['revision']<1)return new WP_Error('sharing_transfer_snapshot_invalid');
  $count=0;$requests=[];
  foreach($members as $id=>$n){
   if(!is_int($id)||$id<1||!is_int($n)||$n<1||isset($owners[$id]))return new WP_Error('sharing_transfer_membership_conflict');
   $owners[$id]=$ref;$count+=$n;
   $t=$rosters[$id]['travelers']??null;$eligible=is_array($t)&&array_is_list($t)&&count($t)===$n;
   $memberIds=[];
   if($eligible)foreach($t as $person){
    $mid=$person['member_id']??null;
    if(($person['request_id']??null)!==$id||($person['persistent_request_member']??false)!==true||
       ($person['roster_integrity_verified']??false)!==true||($person['declared_adult_age_status']??null)!=='declared_adult'||
       !is_string($mid)||!preg_match('/^[a-f0-9]{32}$/D',$mid)||isset($memberIds[$mid])){$eligible=false;break;}
    $memberIds[$mid]=true;
   }
   if($eligible)foreach($memberIds as $mid=>$_){
    if(isset($ids[$mid]))return new WP_Error('sharing_transfer_member_id_conflict');
    $ids[$mid]=true;
   }
   $requests[]=['request_id'=>(string)$id,'count'=>$n,'eligible'=>$eligible];
  }
  if($count>$cap||($g['occupied_places']??null)!==$count||($g['remaining_places']??null)!==$cap-$count)
   return new WP_Error('sharing_transfer_capacity_invalid');
  $out[$ref]=['reference'=>$ref,'capacity'=>$cap,'revision'=>$g['revision'],'occupied'=>$count,'requests'=>$requests];
 }
 return array_values($out);
}
/** Read-only UI; browser works only with server-resolved request counts. */
function abk_sharing_transfer_preview_panel(array $groups,array $rosters):void {
 $data=abk_sharing_transfer_inputs($groups,$rosters);
 echo '<section class="abk-workspace-record"><h3>Interactive allocation transfer preview</h3>';
 echo '<p class="description">Preview moving a complete request between recorded active groups on this page. No actual transfer, matching, consent verification, pricing or stock changes. Refresh to reload original state.</p>';
 if(is_wp_error($data)){echo '<p role="status">'.esc_html($data->get_error_code()).'</p></section>';return;}
 if(count($data)<2){echo '<p>At least two eligible recorded groups are needed.</p></section>';return;}
 echo '<div data-abk-transfer="'.esc_attr(wp_json_encode($data)).'"><div class="abk-transfer-groups" data-transfer-groups></div>';
 echo '<div class="abk-sim-fields"><label>Request<select data-transfer-request></select></label><label>Destination group<select data-transfer-target></select></label>';
 echo '<button type="button" class="button button-primary" data-transfer-move>Preview transfer</button><button type="button" class="button" data-transfer-reset>Reset preview</button></div>';
 echo '<p data-transfer-status role="status" aria-live="polite"></p><noscript>JavaScript is required for transfer preview.</noscript></div></section>';
}
