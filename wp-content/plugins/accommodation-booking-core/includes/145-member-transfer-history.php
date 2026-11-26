<?php
/** Read-only history for the original sealed request and one exact stay.
 * Historical group references are not current or historical room numbers. */
if(!defined('ABSPATH'))return;
require_once __DIR__.'/144-member-transfer-audit.php';
require_once __DIR__.'/142-request-allocation-reconciliation.php';
function abk_member_transfer_history(array $row,array $scope,array $roster):array|WP_Error {
 if(!current_user_can('manage_options'))return new WP_Error('member_transfer_history_denied');
 foreach(['tour_id','tour_rate_id'] as $k)if(!is_int($row[$k]??null)||!current_user_can('edit_post',$row[$k]))return new WP_Error('member_transfer_history_denied');
 $members=abk_request_allocation_roster($row,$roster);if(is_wp_error($members))return $members;
 $property=$scope['property_id'];$unit=$scope['unit_id'];
 $catalog=abk_physical_unit_catalog_read($property,$unit);if(is_wp_error($catalog))return $catalog;
 $a=DateTimeImmutable::createFromFormat('!Y-m-d',$scope['checkin']);$b=DateTimeImmutable::createFromFormat('!Y-m-d',$scope['checkout']);
 if(!$a||!$b||$a->format('Y-m-d')!==$scope['checkin']||$b->format('Y-m-d')!==$scope['checkout']||$b<=$a||$a->diff($b)->days>60)return new WP_Error('member_transfer_history_scope_invalid');
 $schema=ABK_Member_Transfer_Audit::schema();if(is_wp_error($schema))return $schema;
 global $wpdb;$map=abk_entity_map();if(is_wp_error($map))return $map;
 $rel=$wpdb->prefix.$map['relation_table_suffix'];$t=ABK_Member_Transfer_Audit::table();
 if(!preg_match('/^[A-Za-z0-9_]+$/D',$rel))return new WP_Error('member_transfer_history_scope_invalid');
 $parents=$wpdb->get_col($wpdb->prepare("SELECT parent_object_id FROM $rel WHERE rel_id=%d AND child_object_id=%d LIMIT 2",(int)$map['relation_id'],$unit));
 if(!is_array($parents)||!empty($wpdb->last_error)||count($parents)!==1||(int)$parents[0]!==$property)return new WP_Error('member_transfer_history_scope_invalid');
 $ids=array_column($members,'member_id');$expected=array_column($members,null,'member_id');$ph=implode(',',array_fill(0,count($ids),'%s'));
 $sql=$wpdb->prepare("SELECT * FROM $t WHERE member_id IN ($ph) AND resource_key=%s AND checkin=%s AND checkout=%s ORDER BY id DESC LIMIT 21",...array_merge($ids,['unit:'.$unit,$scope['checkin'],$scope['checkout']]));
 $rows=$wpdb->get_results($sql,ARRAY_A);
 if(!is_array($rows)||!empty($wpdb->last_error))return new WP_Error('member_transfer_history_unavailable');
 $events=[];$refs=[];
 foreach($rows as $r){
  $m=$expected[$r['member_id']]??null;if(!$m)return new WP_Error('member_transfer_history_invalid');
  foreach(['request_id','tour_id','tour_rate_id','form_id','submission_id'] as $key)if((int)$r[$key]!==$m[$key])return new WP_Error('member_transfer_history_invalid');
  if((int)$r['id']<1||(int)$r['actor_id']<1||(int)$r['from_revision']<1||(int)$r['to_revision']<1||
    (int)$r['from_occupied_before']!==(int)$r['from_occupied_after']+1||(int)$r['to_occupied_after']!==(int)$r['to_occupied_before']+1||
    !in_array((string)$r['source_released'],['0','1'],true)||((bool)$r['source_released'])!==((int)$r['from_occupied_after']===0)||
    $r['from_token']===$r['to_token']||$r['resource_key']!=='unit:'.$unit||$r['checkin']!==$scope['checkin']||$r['checkout']!==$scope['checkout'])
   return new WP_Error('member_transfer_history_invalid');
  foreach(['from_token','to_token'] as $k){
   if(!preg_match('/^[A-Za-z0-9_-]{12,60}$/D',$r[$k]))return new WP_Error('member_transfer_history_invalid');
   $ref=substr(hash('sha256',$r[$k]),0,12);
   if(isset($refs[$ref])&&$refs[$ref]!==$r[$k])return new WP_Error('member_transfer_history_invalid');$refs[$ref]=$r[$k];
  }
  $events[]=['id'=>(int)$r['id'],'member_id'=>$r['member_id'],'actor_id'=>(int)$r['actor_id'],'utc'=>$r['created_at'],
   'from'=>substr(hash('sha256',$r['from_token']),0,12),'to'=>substr(hash('sha256',$r['to_token']),0,12),
   'from_revision'=>(int)$r['from_revision'],'to_revision'=>(int)$r['to_revision'],
   'from_before'=>(int)$r['from_occupied_before'],'from_after'=>(int)$r['from_occupied_after'],
   'to_before'=>(int)$r['to_occupied_before'],'to_after'=>(int)$r['to_occupied_after'],'released'=>(bool)$r['source_released']];
 }
 if($wpdb->get_results($sql,ARRAY_A)!==$rows||!empty($wpdb->last_error))return new WP_Error('member_transfer_history_changed');
 return ['events'=>array_slice($events,0,20),'has_more'=>count($events)>20,'snapshot_only'=>true,'historical_room_numbers_verified'=>false,'consent_verified'=>false];
}
function abk_member_transfer_history_render($history):void {
 echo '<h4>Individual transfer history</h4>';
 if(is_wp_error($history)){echo '<p role="status">'.esc_html($history->get_error_code()).'</p>';return;}
 if(!$history['events']){echo '<p>No recorded individual transfers for this stay.</p>';return;}
 echo '<p class="description">Recorded group references and occupancy changes; historical room numbers and passenger consent are not established by this audit.</p><table class="widefat"><thead><tr><th>UTC / Actor</th><th>Member reference</th><th>Source group</th><th>Destination group</th></tr></thead><tbody>';
 foreach($history['events'] as $e){
  echo '<tr><td>'.esc_html($e['utc'].' · #'.$e['actor_id']).'</td><td>'.esc_html($e['member_id']).'</td><td>'.esc_html($e['from'].' · '.$e['from_before'].' → '.$e['from_after'].($e['released']?' · released':'')).'</td><td>'.esc_html($e['to'].' · '.$e['to_before'].' → '.$e['to_after']).'</td></tr>';
 }
 echo '</tbody></table>';
 if($history['has_more'])echo '<p>Latest 20 events shown; older records retained.</p>';
}
