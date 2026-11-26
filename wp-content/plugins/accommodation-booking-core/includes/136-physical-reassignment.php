<?php
/** Internal helpers. Audit and replacement execute under the caller's native group lock. */
if(!defined('ABSPATH'))return;
final class ABK_Physical_Reassignment {
 public static function table():string {global $wpdb;return $wpdb->prefix.'abk_physical_reassignment_events';}
 public static function install():true|WP_Error {
  global $wpdb;$t=self::table();$collate=$wpdb->get_charset_collate();
  if(!preg_match('/^[A-Za-z0-9_]+$/D',$t))return new WP_Error('physical_reassignment_schema_invalid');
  if($wpdb->query("CREATE TABLE IF NOT EXISTS `$t` (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, group_token VARCHAR(60) NOT NULL, property_id BIGINT UNSIGNED NOT NULL, unit_id BIGINT UNSIGNED NOT NULL, actor_id BIGINT UNSIGNED NOT NULL, order_id BIGINT UNSIGNED NULL, native_state VARCHAR(16) NOT NULL, checkin DATE NOT NULL, checkout DATE NOT NULL, before_ids TEXT NOT NULL, after_ids TEXT NOT NULL, created_at DATETIME NOT NULL, KEY group_history(group_token,id)) ENGINE=InnoDB $collate")===false)
   return new WP_Error('physical_reassignment_schema_invalid');
  return true;
 }
 public static function ids(array $ids):?array {
  if(!array_is_list($ids)||!$ids||count($ids)>99)return null;
  foreach($ids as $id)if(!is_string($id)||!preg_match('/^[a-f0-9]{32}$/D',$id))return null;
  if(count(array_unique($ids))!==count($ids))return null;
  sort($ids,SORT_STRING);return $ids;
 }
 /** Last committed audit sequence, scoped to the original group. Zero is the
  * pre-reassignment baseline. Writers serialize on the native group row. */
 public static function sequence(string $token):int|WP_Error {
  global $wpdb;$t=self::table();
  if(!preg_match('/^[A-Za-z0-9_-]{12,60}$/D',$token)||!preg_match('/^[A-Za-z0-9_]+$/D',$t)||
     $wpdb->get_var($wpdb->prepare('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s',$t))!=='InnoDB'||!empty($wpdb->last_error))
   return new WP_Error('physical_reassignment_audit_unavailable');
  $n=$wpdb->get_var($wpdb->prepare("SELECT COALESCE(MAX(id),0) FROM `$t` WHERE group_token=%s",$token));
  if($n===null||!empty($wpdb->last_error)||!ctype_digit((string)$n)||(string)(int)$n!==(string)$n)
   return new WP_Error('physical_reassignment_sequence_unavailable');
  return (int)$n;
 }
 public static function history(string $token,array $scope,?int $order):array|WP_Error {
  if(!current_user_can('manage_options')||!current_user_can('edit_post',$scope['property_id'])||!current_user_can('edit_post',$scope['unit_id'])||
     ($order!==null&&!current_user_can('edit_shop_order',$order)))return new WP_Error('physical_reassignment_history_denied');
  $seq=self::sequence($token);if(is_wp_error($seq))return $seq;
  global $wpdb;$t=self::table();
  $rows=$wpdb->get_results($wpdb->prepare("SELECT * FROM `$t` WHERE group_token=%s ORDER BY id DESC LIMIT 21",$token),ARRAY_A);
  if(!is_array($rows)||!empty($wpdb->last_error)||($rows?(int)$rows[0]['id']:0)!==$seq)
   return new WP_Error('physical_reassignment_history_changed');
  $out=[];
  foreach(array_slice($rows,0,20) as $r){
   if((int)$r['property_id']!==$scope['property_id']||(int)$r['unit_id']!==$scope['unit_id']||
      $r['checkin']!==$scope['checkin']||$r['checkout']!==$scope['checkout']||
      ($r['order_id']===null?null:(int)$r['order_id'])!==$order||(int)$r['actor_id']<1)
    return new WP_Error('physical_reassignment_history_scope_invalid');
   $before=json_decode($r['before_ids'],true);$after=json_decode($r['after_ids'],true);
   if(!is_array($before)||!is_array($after)||self::ids($before)!==$before||self::ids($after)!==$after||count($before)!==count($after))
    return new WP_Error('physical_reassignment_history_invalid');
   $out[]=['sequence'=>(int)$r['id'],'actor_id'=>(int)$r['actor_id'],'before'=>$before,'after'=>$after,'utc'=>$r['created_at']];
  }
  if(self::sequence($token)!==$seq)return new WP_Error('physical_reassignment_history_changed');
  return ['sequence'=>$seq,'events'=>$out,'has_more'=>count($rows)>20];
 }
 /** Compare the full existing room x date matrix before replacing it.
  * Must not be used outside a transaction owned by the booking repository. */
 public static function replaceLocked(string $token,int $property,int $unit,array $days,array $before,array $after,string $state,?int $order,?int $expectedSequence=null):array|WP_Error {
  global $wpdb;$t=ABK_Physical_Unit_Claims::table();$audit=self::table();
  $actor=function_exists('get_current_user_id')?(int)get_current_user_id():0;
  if($actor<1||!current_user_can('manage_options')||!current_user_can('edit_post',$property)||!current_user_can('edit_post',$unit))
   return new WP_Error('physical_reassignment_actor_required');
  if(!preg_match('/^[A-Za-z0-9_]+$/D',$audit)||$wpdb->get_var($wpdb->prepare('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s',$audit))!=='InnoDB'||!empty($wpdb->last_error))
   return new WP_Error('physical_reassignment_audit_unavailable');
  $seq=self::sequence($token);if(is_wp_error($seq))return $seq;
  if($order!==null&&($expectedSequence===null||$expectedSequence!==$seq))return new WP_Error('physical_reassignment_sequence_conflict');
  if(self::ids($before)!==$before||self::ids($after)!==$after||count($before)!==count($after)||!$days||count($days)>60||$before===$after)
   return new WP_Error('physical_reassignment_invalid');
  $rows=$wpdb->get_results($wpdb->prepare("SELECT * FROM `$t` WHERE group_token=%s ORDER BY physical_id,slot_date LIMIT 5941 FOR UPDATE",$token),ARRAY_A);
  if(!is_array($rows)||!empty($wpdb->last_error)||count($rows)!==count($before)*count($days))
   return new WP_Error('physical_reassignment_stale');
  $i=0;foreach($before as $id)foreach($days as $day){
   $r=$rows[$i++];
   if((int)$r['property_id']!==$property||(int)$r['unit_id']!==$unit||$r['physical_id']!==$id||$r['slot_date']!==$day)
    return new WP_Error('physical_reassignment_stale');
  }
  // Keep unchanged claims and delete only outgoing IDs. A failed new claim rolls everything back.
  foreach(array_diff($before,$after) as $id)
   if($wpdb->query($wpdb->prepare("DELETE FROM `$t` WHERE group_token=%s AND property_id=%d AND physical_id=%s",$token,$property,$id))!==count($days))
    return new WP_Error('physical_reassignment_delete_failed');
  foreach(array_diff($after,$before) as $id)foreach($days as $day)
   if($wpdb->insert($t,['property_id'=>$property,'physical_id'=>$id,'slot_date'=>$day,'group_token'=>$token,'unit_id'=>$unit])!==1)
    return new WP_Error('physical_claim_overlap_or_write_failed');
  $end=(new DateTimeImmutable($days[count($days)-1]))->modify('+1 day')->format('Y-m-d');
  if($wpdb->insert($audit,['group_token'=>$token,'property_id'=>$property,'unit_id'=>$unit,'actor_id'=>$actor,'order_id'=>$order,'native_state'=>$state,
    'checkin'=>$days[0],'checkout'=>$end,'before_ids'=>wp_json_encode($before),'after_ids'=>wp_json_encode($after),'created_at'=>gmdate('Y-m-d H:i:s')])!==1)
   return new WP_Error('physical_reassignment_audit_write_failed');
  $next=self::sequence($token);
  if(is_wp_error($next)||$next<=$seq)return new WP_Error('physical_reassignment_sequence_unavailable');
  return ['reassigned'=>true,'audit_recorded'=>true,'assignment_sequence'=>$next];
 }
}
