<?php
/** Read-only request-wide identity reconciliation over one exact accommodation stay. */
if(!defined('ABSPATH'))return;
require_once __DIR__.'/140-member-night-ledger.php';
function abk_request_allocation_roster(array $row,array $roster):array|WP_Error {
 $n=$row['declared_adults']??null;$req=$row['request_id']??null;
 if(!is_int($n)||$n<1||$n>50||!is_int($req)||$req<1||($row['choice_integrity_verified']??null)!==true||
    ($roster['details_complete']??null)!==true||!is_array($roster['travelers']??null)||!array_is_list($roster['travelers'])||count($roster['travelers'])!==$n)
  return new WP_Error('request_allocation_source_review_required');
 $members=[];
 foreach($roster['travelers'] as $i=>$t){
  if(($t['request_id']??null)!==$req||($t['ordinal']??null)!==$i+1||($t['persistent_request_member']??null)!==true||
     ($t['roster_integrity_verified']??null)!==true||($t['declared_adult_age_status']??null)!=='declared_adult')
   return new WP_Error('request_allocation_source_review_required');
  $m=['member_id'=>$t['member_id']??null,'request_id'=>$req];
  foreach(['tour_id','tour_rate_id','form_id','submission_id'] as $k)$m[$k]=$row[$k]??null;
  $members[]=$m;
 }
 return ABK_Member_Night_Ledger::normalize([$req=>$n],$members);
}
/** All aggregate and identity rows must agree on every night. Partial coverage
 * is explicit; never count missing identities as new stock or available rooms. */
function abk_request_allocation_reconcile(array $members,array $days,array $aggregate,array $individual,array $groups):array|WP_Error {
 if(!$members||!$days||count($days)>60||count($aggregate)>3000||count($individual)>3000)return new WP_Error('request_allocation_input_invalid');
 $expected=[];foreach($members as $m)$expected[$m['member_id']]=$m;
 $a=[];$i=[];$owners=[];$req=$members[0]['request_id'];
 foreach($aggregate as $r){
  $token=$r['group_token'];$day=$r['slot_date'];$qty=(int)$r['adults'];
  if(!isset($groups[$token])||!in_array($day,$days,true)||isset($a[$token][$day])||$qty<1||$qty>count($members))
   return new WP_Error('request_allocation_aggregate_invalid');
  $a[$token][$day]=$qty;
 }
 foreach($individual as $r){
  $token=$r['group_token'];$day=$r['slot_date'];$id=$r['member_id'];$m=$expected[$id]??null;
  if(!$m||!isset($a[$token][$day])||isset($i[$id][$day]))return new WP_Error('request_allocation_identity_conflict');
  foreach(['request_id','tour_id','tour_rate_id','form_id','submission_id'] as $k)
   if((int)$r[$k]!==$m[$k])return new WP_Error('request_allocation_identity_conflict');
  if(isset($owners[$id])&&$owners[$id]!==$token)return new WP_Error('request_allocation_member_stay_incomplete');
  $owners[$id]=$token;$i[$id][$day]=true;
 }
 $out=[];$total=0;
 foreach($a as $token=>$counts){
  $g=$groups[$token];$qty=reset($counts);
  if(count($counts)!==count($days)||count(array_unique($counts))!==1||
     ($g['state']??null)!=='recorded_active_hold'||($g['matches_selected_capacity']??null)!==true||
     ($g['members'][$req]??null)!==$qty||!is_int($g['revision']??null))
   return new WP_Error('request_allocation_group_review_required');
  $ids=array_keys(array_filter($owners,static fn($owner)=>$owner===$token));
  if(count($ids)!==$qty)return new WP_Error('request_allocation_matrix_incomplete');
  foreach($ids as $id)if(count($i[$id])!==count($days))return new WP_Error('request_allocation_matrix_incomplete');
  sort($ids,SORT_STRING);$total+=$qty;
  $out[]=['reference'=>$g['reference'],'revision'=>$g['revision'],'member_ids'=>$ids,'places'=>$qty,
    'number'=>($g['physical_assignment']['state']??null)==='recorded_assignment'?$g['physical_assignment']['number']:null];
 }
 if($total!==count($owners)||$total>count($members))return new WP_Error('request_allocation_capacity_conflict');
 $missing=array_values(array_diff(array_keys($expected),array_keys($owners)));sort($missing,SORT_STRING);
 return ['state'=>$total===count($members)?'complete_recorded_distribution':($total?'partial_recorded_distribution':'no_recorded_distribution'),
   'declared_places'=>count($members),'allocated_places'=>$total,'unallocated_places'=>count($missing),'unallocated_member_ids'=>$missing,
   'groups'=>$out,'snapshot_only'=>true,'consent_verified'=>false,'transfer_authorized'=>false];
}
function abk_request_allocation_read(array $row,array $scope,array $roster):array|WP_Error {
 if(!current_user_can('manage_options'))return new WP_Error('request_allocation_access_denied');
 foreach(['tour_id','tour_rate_id'] as $k)if(!current_user_can('edit_post',$row[$k]))return new WP_Error('request_allocation_access_denied');
 $members=abk_request_allocation_roster($row,$roster);if(is_wp_error($members))return $members;
 $catalog=abk_physical_unit_catalog_read($scope['property_id'],$scope['unit_id']);if(is_wp_error($catalog))return $catalog;
 $start=DateTimeImmutable::createFromFormat('!Y-m-d',$scope['checkin']);$end=DateTimeImmutable::createFromFormat('!Y-m-d',$scope['checkout']);
 if(!$start||!$end||$start->format('Y-m-d')!==$scope['checkin']||$end->format('Y-m-d')!==$scope['checkout']||$end<=$start||$start->diff($end)->days>60)
  return new WP_Error('request_allocation_dates_invalid');
 $days=[];foreach(new DatePeriod($start,new DateInterval('P1D'),$end) as $day)$days[]=$day->format('Y-m-d');
 if(ABK_Member_Night_Ledger::schema()!==true)return new WP_Error('request_allocation_schema_unavailable');
 global $wpdb;$map=abk_entity_map();if(is_wp_error($map))return $map;
 $rel=$wpdb->prefix.$map['relation_table_suffix'];$a=$wpdb->prefix.'abk_shared_member_nights';$m=ABK_Member_Night_Ledger::table();
 foreach([$rel,$a,$m] as $t)if(!preg_match('/^[A-Za-z0-9_]+$/D',$t))return new WP_Error('request_allocation_schema_unavailable');
 $parents=$wpdb->get_col($wpdb->prepare("SELECT parent_object_id FROM $rel WHERE rel_id=%d AND child_object_id=%d LIMIT 2",(int)$map['relation_id'],$scope['unit_id']));
 if(!is_array($parents)||!empty($wpdb->last_error)||count($parents)!==1||(int)$parents[0]!==$scope['property_id'])return new WP_Error('request_allocation_property_ambiguous');
 if($wpdb->get_var($wpdb->prepare('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s',$a))!=='InnoDB'||!empty($wpdb->last_error))
  return new WP_Error('request_allocation_schema_unavailable');
 $ids=array_column($members,'member_id');$ph=implode(',',array_fill(0,count($ids),'%s'));
 $aq=$wpdb->prepare("SELECT group_token,slot_date,adults FROM $a WHERE request_id=%d AND slot_date>=%s AND slot_date<%s ORDER BY group_token,slot_date LIMIT 3001",$row['request_id'],$scope['checkin'],$scope['checkout']);
 $mq=$wpdb->prepare("SELECT * FROM $m WHERE slot_date>=%s AND slot_date<%s AND (request_id=%d OR member_id IN ($ph)) ORDER BY member_id,slot_date LIMIT 3001",$scope['checkin'],$scope['checkout'],$row['request_id'],...$ids);
 $aggregate=$wpdb->get_results($aq,ARRAY_A);if(!is_array($aggregate)||!empty($wpdb->last_error)||count($aggregate)>3000)return new WP_Error('request_allocation_read_failed');
 $individual=$wpdb->get_results($mq,ARRAY_A);if(!is_array($individual)||!empty($wpdb->last_error)||count($individual)>3000)return new WP_Error('request_allocation_read_failed');
 $tokens=array_values(array_unique(array_column($aggregate,'group_token')));
 if(count($tokens)>count($members))return new WP_Error('request_allocation_group_review_required');
 $groups=[];
 foreach($tokens as $token){
  $g=abk_sharing_groups_read($scope,1,$token);
  if(is_wp_error($g)||count($g['groups'])!==1)return new WP_Error('request_allocation_group_review_required');
  $groups[$token]=$g['groups'][0];
 }
 $result=abk_request_allocation_reconcile($members,$days,$aggregate,$individual,$groups);if(is_wp_error($result))return $result;
 foreach($groups as $token=>$g){
  $fresh=abk_sharing_groups_read($scope,1,$token);
  if(is_wp_error($fresh)||($fresh['groups'][0]??null)!==$g)return new WP_Error('request_allocation_changed_refresh');
 }
 if($wpdb->get_results($aq,ARRAY_A)!==$aggregate||!empty($wpdb->last_error)||$wpdb->get_results($mq,ARRAY_A)!==$individual||!empty($wpdb->last_error)||
    abk_physical_unit_catalog_read($scope['property_id'],$scope['unit_id'])!==$catalog)return new WP_Error('request_allocation_changed_refresh');
 return $result;
}
function abk_request_allocation_render($r):void {
 echo '<h4>Request-wide traveler distribution</h4>';
 if(is_wp_error($r)){echo '<p role="status">Review required: '.esc_html($r->get_error_code()).'</p>';return;}
 echo '<p>'.esc_html($r['state'].' · '.$r['allocated_places'].' / '.$r['declared_places'].' recorded travelers · '.$r['unallocated_places'].' without recorded allocation').'</p>';
 foreach($r['groups'] as $g)echo '<p>'.esc_html('Group '.$g['reference'].' · '.($g['number']??'No verified room number').' · '.$g['places'].' places · revision '.$g['revision']).'</p>';
 echo '<p class="description">Read-only evidence for this exact stay, not confirmed occupancy, consent or transfer authority.</p>';
}
