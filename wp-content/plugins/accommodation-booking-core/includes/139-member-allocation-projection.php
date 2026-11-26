<?php
/** Derive individual places ONLY from complete sealed whole-request membership.
 * Not independent member-night claims, consent, identity, or confirmed occupancy. */
if(!defined('ABSPATH'))return;
require_once __DIR__.'/140-member-night-ledger.php';
function abk_member_allocation_project(array $group,array $scope,array $physical,array $sources):array|WP_Error {
 if(($group['state']??null)!=='recorded_active_hold'||($group['native_state']??null)!=='held'||
    ($group['matches_selected_capacity']??null)!==true||
    ($group['physical_assignment']['state']??null)!=='recorded_assignment'||
    !is_int($group['revision']??null)||$group['revision']<1||
    !is_int($group['occupied_places']??null)||!is_int($group['capacity']??null)||
    !is_array($group['members']??null)||!$group['members']||
    !preg_match('/^[a-f0-9]{12}$/D',$group['reference']??'')||
    !preg_match('/^[a-f0-9]{32}$/D',$physical['physical_id']??'')||
    ($physical['number']??null)!==$group['physical_assignment']['number']||
    ($physical['unit_id']??null)!==$scope['unit_id']||($physical['state']??null)!=='in_service')
  return new WP_Error('member_allocation_group_invalid');
 if(array_sum($group['members'])!==$group['occupied_places']||$group['occupied_places']<1||
    $group['occupied_places']>$group['capacity']||$group['capacity']>50||
    $group['remaining_places']!==$group['capacity']-$group['occupied_places'])
  return new WP_Error('member_allocation_capacity_invalid');
 $out=[];$seen=[];$unresolved=0;$unresolvedRequests=[];
 foreach($group['members'] as $request=>$count){
  if(!is_int($request)||$request<1||!is_int($count)||$count<1)return new WP_Error('member_allocation_count_invalid');
  $source=$sources[$request]??null;$row=$source['row']??null;$roster=$source['roster']??null;
  $valid=is_array($row)&&is_array($roster)&&($row['request_id']??null)===$request&&($row['declared_adults']??null)===$count&&
    ($row['choice_integrity_verified']??null)===true&&($roster['details_complete']??null)===true&&
    is_array($roster['travelers']??null)&&array_is_list($roster['travelers'])&&count($roster['travelers'])===$count;
  foreach(['tour_id','tour_rate_id','form_id','submission_id'] as $key)
   if(!is_int($row[$key]??null)||$row[$key]<1)$valid=false;
  $members=[];
  if($valid)foreach($roster['travelers'] as $i=>$t){
   $id=$t['member_id']??null;
   if(!is_string($id)||!preg_match('/^[a-f0-9]{32}$/D',$id)||($t['request_id']??null)!==$request||
      ($t['ordinal']??null)!==$i+1||($t['persistent_request_member']??null)!==true||
      ($t['roster_integrity_verified']??null)!==true||($t['declared_adult_age_status']??null)!=='declared_adult'){
    $valid=false;continue;
   }
   if(isset($seen[$id]))return new WP_Error('member_allocation_duplicate_identity');
   $seen[$id]=true;
   $members[]=['member_id'=>$id,'request_id'=>$request,'tour_id'=>$row['tour_id'],'tour_rate_id'=>$row['tour_rate_id'],
     'form_id'=>$row['form_id'],'submission_id'=>$row['submission_id'],'ordinal'=>$i+1,'physical_id'=>$physical['physical_id'],
     'assignment_kind'=>'derived_whole_request','individual_claim_persisted'=>false,'identity_verified'=>false,'consent_verified'=>false];
  }
  if(!$valid){$unresolved+=$count;$unresolvedRequests[]=$request;continue;}
  array_push($out,...$members);
 }
 if(count($out)+$unresolved!==$group['occupied_places'])return new WP_Error('member_allocation_capacity_invalid');
 return ['contract'=>'abk.member-allocation.projection.v1','group_reference'=>$group['reference'],'revision'=>$group['revision'],
   'property_id'=>$scope['property_id'],'unit_id'=>$scope['unit_id'],'checkin'=>$scope['checkin'],'checkout'=>$scope['checkout'],
   'physical_id'=>$physical['physical_id'],'number'=>$physical['number'],'members'=>$out,'unresolved_places'=>$unresolved,
   'unresolved_requests'=>$unresolvedRequests,'occupied_places'=>$group['occupied_places'],'remaining_places'=>$group['remaining_places'],
   'individual_claims_persisted'=>false,'split_supported'=>false,'snapshot_only'=>true];
}
/** Verify the complete original declaration before selecting the persisted
 * subset for this group. Never assign by ordinal or infer a missing member. */
function abk_member_allocation_stored_project(array $group,array $scope,array $physical,array $sources,array $stored):array|WP_Error {
 if(($stored['state']??null)!=='recorded_whole_request'||!is_array($stored['members']??null))
  return new WP_Error('member_night_source_review_required');
 $base=abk_member_allocation_project($group,$scope,$physical,[]);
 if(is_wp_error($base))return $base;
 $matrix=ABK_Member_Night_Ledger::normalize($group['members'],$stored['members']);
 if(is_wp_error($matrix))return $matrix;
 $byRequest=[];
 foreach($matrix as $m)$byRequest[$m['request_id']][]=$m;
 $out=[];$seen=[];$split=false;
 foreach($group['members'] as $request=>$count){
  $source=$sources[$request]??null;$full=$source['row']['declared_adults']??null;
  if(!is_int($full)||$full<$count||$full>=$group['capacity'])
   return new WP_Error('member_night_source_review_required');
  // Reuse the existing complete sealed-roster validator against original party size.
  $original=$group;
  $original['members']=[$request=>$full];$original['occupied_places']=$full;$original['remaining_places']=$group['capacity']-$full;
  $roster=abk_member_allocation_project($original,$scope,$physical,[$request=>$source]);
  if(is_wp_error($roster)||$roster['unresolved_places']!==0||count($roster['members'])!==$full)
   return new WP_Error('member_night_source_review_required');
  $verified=[];
  foreach($roster['members'] as $m){
   if(isset($seen[$m['member_id']]))return new WP_Error('member_allocation_duplicate_identity');
   $seen[$m['member_id']]=true;$verified[$m['member_id']]=$m;
  }
  foreach($byRequest[$request] as $m){
   $v=$verified[$m['member_id']]??null;
   if(!$v||array_intersect_key($v,$m)!==$m)return new WP_Error('member_night_source_review_required');
   $v['individual_claim_persisted']=true;
   $v['assignment_kind']=$full>$count?'recorded_split_request':'recorded_whole_request';
   $out[]=$v;
  }
  $split=$split||$full>$count;
 }
 if(count($out)!==$group['occupied_places'])return new WP_Error('member_night_source_review_required');
 $base['members']=$out;$base['unresolved_places']=0;$base['unresolved_requests']=[];
 $base['individual_claims_persisted']=true;$base['split_recorded']=$split;
 // This is a group-local projection, not a complete request-wide reconciliation.
 $base['request_wide_allocation_verified']=false;
 return $base;
}
function abk_member_allocation_read(array $data,string $ref,array $sources):array|WP_Error {
 $detail=abk_occupancy_calendar_group_details($data,$ref);
 if(is_wp_error($detail))return $detail;
 if(!isset($detail['group']))return new WP_Error('member_allocation_private_source_unavailable');
 $g=$detail['group'];$s=$detail['scope'];$token=$data['details'][$ref]['token'];
 $catalog=abk_physical_unit_catalog_read($s['property_id'],$s['unit_id']);if(is_wp_error($catalog))return $catalog;
 global $wpdb;$map=abk_entity_map();if(is_wp_error($map))return $map;
 $rel=$wpdb->prefix.$map['relation_table_suffix'];
 if(!preg_match('/^[A-Za-z0-9_]+$/D',$rel))return new WP_Error('member_allocation_property_invalid');
 $parents=$wpdb->get_col($wpdb->prepare("SELECT parent_object_id FROM $rel WHERE rel_id=%d AND child_object_id=%d LIMIT 2",(int)$map['relation_id'],$s['unit_id']));
 if(!is_array($parents)||!empty($wpdb->last_error)||count($parents)!==1||(int)$parents[0]!==$s['property_id'])return new WP_Error('member_allocation_property_invalid');
 $table=ABK_Physical_Unit_Claims::table();
 $ids=$wpdb->get_col($wpdb->prepare("SELECT DISTINCT physical_id FROM $table WHERE group_token=%s LIMIT 2",$token));
 if(!is_array($ids)||!empty($wpdb->last_error)||count($ids)!==1)return new WP_Error('member_allocation_physical_unavailable');
 $matches=array_values(array_filter($catalog['units'],static fn($u)=>$u['physical_id']===$ids[0]));
 if(count($matches)!==1)return new WP_Error('member_allocation_physical_unavailable');
 $days=[];foreach(new DatePeriod(new DateTimeImmutable($s['checkin']),new DateInterval('P1D'),new DateTimeImmutable($s['checkout'])) as $day)$days[]=$day->format('Y-m-d');
 $stored=ABK_Member_Night_Ledger::read($token,$days,$g['members']);if(is_wp_error($stored))return $stored;
 $persisted=$stored['state']==='recorded_whole_request';
 // Source projections are server-only, and re-read to reject changed roster or original scope.
 foreach($sources as $id=>$source){
  if(!isset($g['members'][$id]))return new WP_Error('member_allocation_source_outside_group');
  if(!class_exists('Commerce\Composition\RequestSharingProjection'))return new WP_Error('member_allocation_source_unavailable');
  $q=\Commerce\Composition\RequestSharingProjection::read($id);
  if(is_wp_error($q))return new WP_Error('member_allocation_source_changed');
  $row=abk_occupancy_calendar_member_scope($q,$s,$g['members'][$id],$persisted);
  if(is_wp_error($row)||$row!==$source['row'])return new WP_Error('member_allocation_source_changed');
  $roster=abk_sharing_travelers_read($row);
  if(is_wp_error($roster)||$roster!==$source['roster'])return new WP_Error('member_allocation_source_changed');
 }
 $project=$persisted?abk_member_allocation_stored_project($g,$s,$matches[0],$sources,$stored):abk_member_allocation_project($g,$s,$matches[0],$sources);
 if(is_wp_error($project))return $project;
 if(ABK_Member_Night_Ledger::read($token,$days,$g['members'])!==$stored)return new WP_Error('member_allocation_changed_refresh');
 $again=abk_occupancy_calendar_group_details($data,$ref);
 if(is_wp_error($again)||($again['group']??null)!==$g||abk_physical_unit_catalog_read($s['property_id'],$s['unit_id'])!==$catalog)
  return new WP_Error('member_allocation_changed_refresh');
 return $project;
}
function abk_member_allocation_render($p):void {
 echo '<h4>Individual traveler places</h4>';
 if(is_wp_error($p)){echo '<p role="status">'.esc_html($p->get_error_code()).'</p>';return;}
 echo '<p class="description">'.esc_html($p['individual_claims_persisted']?'Recorded member-night identities in this group, verified against complete original declarations.':'Derived from sealed request roster and complete whole-request hold.').' Group-local evidence only; identity and consent unverified. Individual transfers are not enabled in this UI.</p>';
 echo '<p>'.esc_html(count($p['members']).' identified declaration references · '.$p['unresolved_places'].' unresolved places · '.$p['remaining_places'].' vacant places').'</p>';
 if(!empty($p['split_recorded']))echo '<p>Split request: only the travelers allocated to this group are shown.</p>';
 if(!$p['members'])return;
 echo '<table class="widefat"><thead><tr><th>Member reference</th><th>Original request</th><th>Tour / Rate</th><th>Room / cabin</th></tr></thead><tbody>';
 foreach($p['members'] as $m){
  echo '<tr><td>'.esc_html($m['member_id']).'</td><td>#'.(int)$m['request_id'].'</td><td><a href="'.esc_url(get_edit_post_link($m['tour_id'],'raw')).'">#'.(int)$m['tour_id'].'</a> / <a href="'.esc_url(get_edit_post_link($m['tour_rate_id'],'raw')).'">#'.(int)$m['tour_rate_id'].'</a></td><td>'.esc_html($p['number']).'</td></tr>';
 }
 echo '</tbody></table>';
}
