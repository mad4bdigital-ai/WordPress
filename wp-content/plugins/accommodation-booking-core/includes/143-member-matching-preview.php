<?php
/** Read-only structural screening and occupancy ranking. No inferred consent,
 * personal-attribute scoring, price changes or execution authority. */
if(!defined('ABSPATH'))return;
require_once __DIR__.'/122-sharing-compatibility-preview.php';
require_once __DIR__.'/146-member-transfer-proposal.php';
function abk_member_matching_offer(array $q,array $scope):array|WP_Error {
 $p=$q['preview']??null;
 if(!is_array($p)||!is_int($q['request_id']??null)||$q['request_id']<1||!is_string($q['departure_date']??null)||!is_string($q['stage_key']??null)||($q['captured_choice_integrity_verified']??null)!==true||
    ($q['source_registry_read']??null)!==true)return new WP_Error('member_matching_offer_unverified');
 $c=['booking_ref'=>'request-'.$q['request_id'],'departure_ref'=>$q['departure_date'],'stage_key'=>$q['stage_key'],'preview'=>$p,'rule_reviews'=>[]];
 $v=abk_sharing_candidate_validate($c);if(is_wp_error($v))return $v;
 foreach(['property_id','unit_id','checkin','checkout'] as $k)if($p[$k]!==$scope[$k])return new WP_Error('member_matching_scope_changed');
 if($p['intended_unit_occupancy']!==$scope['capacity'])return new WP_Error('member_matching_scope_changed');
 return ['departure'=>$q['departure_date'],'stage'=>$q['stage_key'],'rate'=>$p['rate_id'],'currency'=>$p['currency'],'basis'=>$p['basis'],
  'policy'=>$p['policy']['policy_digest'],'rules'=>$p['policy']['effective']['matching_rules'],'unmatched'=>$p['unmatched_policy']];
}
/** Each candidate requires a complete persisted member matrix and fresh offers
 * for every original request. Unknown reviews remain pending for every target. */
function abk_member_matching_rank(array $source,string $id,array $targets,array $offers):array|WP_Error {
 if(!preg_match('/^[a-f0-9]{32}$/D',$id)||($source['individual_claims_persisted']??null)!==true||
    ($source['unresolved_places']??null)!==0||count($targets)>50)
  return new WP_Error('member_matching_source_invalid');
 $members=array_values(array_filter($source['members'],static fn($m)=>$m['member_id']===$id));
 if(count($members)!==1)return new WP_Error('member_matching_identity_missing');
 $request=$members[0]['request_id'];$offer=$offers[$request]??null;
 if(!is_array($offer))return new WP_Error('member_matching_offer_unverified');
 $out=[];$excluded=0;$sourceIds=array_column($source['members'],'member_id');
 foreach($targets as $t){
  if(($t['group_reference']??null)===$source['group_reference']||($t['individual_claims_persisted']??null)!==true||
     ($t['unresolved_places']??null)!==0||!is_int($t['remaining_places']??null)||$t['remaining_places']<1||
     !is_int($t['occupied_places']??null)||count($t['members'])!==$t['occupied_places']||
     $t['physical_id']===$source['physical_id']){$excluded++;continue;}
  $ok=true;foreach(['property_id','unit_id','checkin','checkout'] as $k)if($t[$k]!==$source[$k])$ok=false;
  if($t['occupied_places']+$t['remaining_places']!==$source['occupied_places']+$source['remaining_places'])$ok=false;
  foreach($t['members'] as $m){
   if(in_array($m['member_id'],$sourceIds,true)||!isset($offers[$m['request_id']])||$offers[$m['request_id']]!==$offer)$ok=false;
  }
  if(!$ok){$excluded++;continue;}
  $pending=array_values(array_unique(array_merge(['explicit_member_consent','bilateral_match_review'],$offer['rules'])));
  $out[]=['reference'=>$t['group_reference'],'number'=>$t['number'],'revision'=>$t['revision'],
    'remaining_before'=>$t['remaining_places'],'remaining_after'=>$t['remaining_places']-1,
    'fills_group'=>$t['remaining_places']===1,'source_release_possible'=>$source['occupied_places']===1,
    'pending_reviews'=>$pending,'state'=>'review_required','transfer_authorized'=>false];
 }
 usort($out,static fn($a,$b)=>($a['remaining_after']<=>$b['remaining_after'])?:strcmp($a['reference'],$b['reference']));
 return ['member_id'=>$id,'request_id'=>$request,'source_revision'=>$source['revision'],'candidates'=>$out,
   'excluded'=>$excluded,'matching_verified'=>false,'consent_verified'=>false,'transfer_authorized'=>false];
}
function abk_member_matching_group(array $scope,string $token,?int &$budget=null):array|WP_Error {
 $data=abk_sharing_groups_read($scope,1,$token);
 if(is_wp_error($data)||count($data['groups'])!==1)return new WP_Error('member_matching_group_unavailable');
 $g=$data['groups'][0];
 if($g['state']!=='recorded_active_hold'||$g['physical_assignment']['state']!=='recorded_assignment')return new WP_Error('member_matching_group_unavailable');
 if(!class_exists('Commerce\Composition\RequestSharingProjection'))return new WP_Error('member_matching_source_unavailable');
 if($budget!==null){if(count($g['members'])>$budget)return new WP_Error('member_matching_read_budget');$budget-=count($g['members']);}
 $sources=[];$offers=[];$evidence=[];
 foreach($g['members'] as $id=>$count){
  $q=\Commerce\Composition\RequestSharingProjection::read($id);if(is_wp_error($q))return $q;
  $row=abk_occupancy_calendar_member_scope($q,$scope,$count,true);if(is_wp_error($row))return $row;
  $roster=abk_sharing_travelers_read($row);if(is_wp_error($roster))return $roster;
  $wide=abk_request_allocation_read($row,$scope,$roster);
  if(is_wp_error($wide)||$wide['state']!=='complete_recorded_distribution')return new WP_Error('member_matching_request_incomplete');
  $offer=abk_member_matching_offer($q,$scope);if(is_wp_error($offer))return $offer;
  $original=abk_request_allocation_roster($row,$roster);if(is_wp_error($original))return $original;
  $rev=$q['request_review_revision']??null;
  if(!is_int($rev)||$rev<1)return new WP_Error('member_matching_source_revision_unavailable');
  $evidence[$id]=['review_revision'=>$rev,'offer_digest'=>$q['preview']['reference_digest'],'roster_digest'=>hash('sha256',wp_json_encode($original))];
  $sources[$id]=['row'=>$row,'roster'=>$roster];$offers[$id]=$offer;
 }
 $cal=['details'=>[$g['reference']=>['token'=>$token,'scope'=>$scope,'number'=>$g['physical_assignment']['number']]]];
 $p=abk_member_allocation_read($cal,$g['reference'],$sources);
 if(is_wp_error($p)||!$p['individual_claims_persisted']||$p['unresolved_places']!==0)return new WP_Error('member_matching_matrix_unavailable');
 return ['projection'=>$p,'offers'=>$offers,'evidence'=>$evidence];
}
function abk_member_matching_discover(array $data,string $ref,string $id):array|WP_Error {
 $detail=abk_occupancy_calendar_group_details($data,$ref);if(is_wp_error($detail)||!isset($detail['group']))return new WP_Error('member_matching_source_invalid');
 $scope=$detail['scope'];$token=$data['details'][$ref]['token'];
 $source=abk_member_matching_group($scope,$token);if(is_wp_error($source))return $source;
 global $wpdb;$a=$wpdb->prefix.'abk_shared_allocations';
 if(!preg_match('/^[A-Za-z0-9_]+$/D',$a))return new WP_Error('member_matching_schema_invalid');
 $tokens=$wpdb->get_col($wpdb->prepare("SELECT group_token FROM $a WHERE resource_key=%s AND checkin=%s AND checkout=%s AND capacity=%d AND group_token<>%s ORDER BY group_token LIMIT 51",'unit:'.$scope['unit_id'],$scope['checkin'],$scope['checkout'],$scope['capacity'],$token));
 if(!is_array($tokens)||!empty($wpdb->last_error)||count($tokens)>50)return new WP_Error('member_matching_scope_too_large');
 $targets=[];$offers=$source['offers'];$evidence=$source['evidence'];$unresolved=0;$budget=100;
 foreach($tokens as $t){
  $g=abk_member_matching_group($scope,$t,$budget);if(is_wp_error($g)){$unresolved++;continue;}
  $valid=true;foreach($g['offers'] as $rid=>$offer)if(isset($offers[$rid])&&($offers[$rid]!==$offer||$evidence[$rid]!==$g['evidence'][$rid]))$valid=false;
  if(!$valid){$unresolved++;continue;}
  $offers+=$g['offers'];$evidence+=$g['evidence'];$targets[]=$g['projection'];
 }
 $fresh=abk_member_matching_group($scope,$token);
 if(is_wp_error($fresh)||$fresh!==$source)return new WP_Error('member_matching_source_changed');
 $out=abk_member_matching_rank($source['projection'],$id,$targets,$offers);if(is_wp_error($out))return $out;
 $byRef=array_column($targets,null,'group_reference');
 foreach($out['candidates'] as &$candidate){
  $proposal=abk_member_transfer_proposal($source['projection'],$byRef[$candidate['reference']],$id,$offers,$candidate['source_release_possible'],$evidence);
  $candidate['approval']=is_wp_error($proposal)?['state'=>'proposal_unavailable','transfer_authorized'=>false]:abk_member_transfer_approval_status($proposal);
 }unset($candidate);
 $out['unresolved_groups']=$unresolved;$out['snapshot_only']=true;return $out;
}
function abk_member_matching_panel(array $data,string $ref,array $p,array $base):void {
 if(!$p['individual_claims_persisted']||$p['unresolved_places']!==0)return;
 echo '<h4>Individual matching preview</h4><p class="description">Structural candidates ranked by remaining places after a move. Explicit consent and bilateral preference review are still required.</p>';
 echo '<form method="get" action="'.esc_url(admin_url('tools.php')).'">';
 foreach($base as $key=>$value)echo '<input type="hidden" name="'.esc_attr($key).'" value="'.esc_attr((string)$value).'">';
 $selected=$_GET['abk_matching_member']??'';$id=null;$refs=[];
 echo '<label>Traveler <select name="abk_matching_member"><option value="">Select member</option>';
 foreach($p['members'] as $m){
  $short=substr(hash('sha256',$ref.':'.$m['member_id']),0,24);
  if(isset($refs[$short])){echo '</select></label></form><p>Member reference conflict.</p>';return;}
  $refs[$short]=$m['member_id'];
  echo '<option value="'.esc_attr($short).'"'.($selected===$short?' selected':'').'>'.esc_html('Request #'.$m['request_id'].' · traveler '.$m['ordinal']).'</option>';
 }
 echo '</select></label> <button class="button">Find candidate groups</button></form>';
 if(!is_string($selected)||!isset($refs[$selected]))return;
 $id=$refs[$selected];
 $r=abk_member_matching_discover($data,$ref,$id);
 if(is_wp_error($r)){echo '<p role="status">'.esc_html($r->get_error_code()).'</p>';return;}
 echo '<p>'.(int)count($r['candidates']).' structural candidates · '.(int)$r['unresolved_groups'].' unresolved groups · '.(int)$r['excluded'].' excluded</p>';
 foreach($r['candidates'] as $c){
  echo '<p>'.esc_html($c['number'].' · '.$c['remaining_after'].' remaining after proposed move · '.implode(', ',$c['pending_reviews'])).'</p>';
  $approval=$c['approval'];
  echo '<p class="description">'.esc_html($approval['state'].(isset($approval['pending_count'])?' · '.$approval['pending_count'].' pending evidence items · Proposal '.substr($approval['proposal_digest'],0,12):'')).'</p>';
 }
 echo '<p>No allocation changes saved.</p>';
}
