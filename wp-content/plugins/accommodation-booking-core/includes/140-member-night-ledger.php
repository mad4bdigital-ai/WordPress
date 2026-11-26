<?php
/** Versioned member identities within the original whole-request allocation.
 * Internal repository only. No new stock, independent split or identity/consent proof.
 * All writes must share the original native group transaction. */
if(!defined('ABSPATH'))return;
final class ABK_Member_Night_Ledger {
 public static function table():string {global $wpdb;return $wpdb->prefix.'abk_individual_member_nights';}
 public static function schema():bool|WP_Error {
  global $wpdb;$t=self::table();
  if(!preg_match('/^[A-Za-z0-9_]+$/D',$t))return new WP_Error('member_night_schema_invalid');
  $e=$wpdb->get_var($wpdb->prepare('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s',$t));
  if(!empty($wpdb->last_error)||($e!==null&&$e!=='InnoDB'))return new WP_Error('member_night_schema_invalid');
  if($e===null)return false;
  $rows=$wpdb->get_results($wpdb->prepare('SELECT INDEX_NAME,NON_UNIQUE,SEQ_IN_INDEX,COLUMN_NAME,SUB_PART FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s ORDER BY INDEX_NAME,SEQ_IN_INDEX',$t),ARRAY_A);
  if(!is_array($rows)||!empty($wpdb->last_error))return new WP_Error('member_night_schema_invalid');
  $keys=[];foreach($rows as $r){
   if($r['SUB_PART']!==null)return new WP_Error('member_night_schema_invalid');
   $keys[$r['INDEX_NAME']][]=[(int)$r['NON_UNIQUE'],$r['COLUMN_NAME']];
  }
  if(count($keys)!==3||($keys['PRIMARY']??null)!==[[0,'member_id'],[0,'slot_date']]||
     ($keys['group_night']??null)!==[[1,'group_token'],[1,'slot_date']]||
     ($keys['request_night']??null)!==[[1,'request_id'],[1,'slot_date']])
   return new WP_Error('member_night_schema_invalid');
  return true;
 }
 public static function install():true|WP_Error {
  global $wpdb;$t=self::table();$collate=$wpdb->get_charset_collate();
  if(!preg_match('/^[A-Za-z0-9_]+$/D',$t))return new WP_Error('member_night_schema_invalid');
  if($wpdb->query("CREATE TABLE IF NOT EXISTS `$t` (member_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL, slot_date DATE NOT NULL, group_token VARCHAR(60) NOT NULL, request_id BIGINT UNSIGNED NOT NULL, tour_id BIGINT UNSIGNED NOT NULL, tour_rate_id BIGINT UNSIGNED NOT NULL, form_id BIGINT UNSIGNED NOT NULL, submission_id BIGINT UNSIGNED NOT NULL, PRIMARY KEY(member_id,slot_date), KEY group_night(group_token,slot_date), KEY request_night(request_id,slot_date)) ENGINE=InnoDB $collate")===false||self::schema()!==true)
   return new WP_Error('member_night_schema_invalid');
  return true;
 }
 /** Source owner must verify the signed roster and operation authority before
  * constructing these rows. This validator only checks their exact shape. */
 public static function normalize(array $counts,array $members):array|WP_Error {
  if(!array_is_list($members)||!$members||count($members)>50||count($members)!==array_sum($counts))
   return new WP_Error('member_night_roster_incomplete');
  $out=[];$actual=[];$sources=[];
  foreach($members as $r){
   if(!is_array($r)||count($r)!==6||!is_string($r['member_id']??null)||!preg_match('/^[a-f0-9]{32}$/D',$r['member_id']))
    return new WP_Error('member_night_roster_invalid');
   foreach(['request_id','tour_id','tour_rate_id','form_id','submission_id'] as $key)
    if(!is_int($r[$key]??null)||$r[$key]<1)return new WP_Error('member_night_roster_invalid');
   $id=$r['member_id'];$req=$r['request_id'];
   if(isset($out[$id])||!isset($counts[$req]))return new WP_Error('member_night_roster_conflict');
   $source=[$r['tour_id'],$r['tour_rate_id'],$r['form_id'],$r['submission_id']];
   if(isset($sources[$req])&&$sources[$req]!==$source)return new WP_Error('member_night_roster_conflict');
   $sources[$req]=$source;$actual[$req]=($actual[$req]??0)+1;
   $out[$id]=['member_id'=>$id,'request_id'=>$req,'tour_id'=>$source[0],'tour_rate_id'=>$source[1],'form_id'=>$source[2],'submission_id'=>$source[3]];
  }
  ksort($actual,SORT_NUMERIC);ksort($counts,SORT_NUMERIC);
  if($actual!==$counts)return new WP_Error('member_night_roster_incomplete');
  ksort($out,SORT_STRING);return array_values($out);
 }
 public static function countLocked(string $token):int|WP_Error {
  $schema=self::schema();if(is_wp_error($schema))return $schema;if(!$schema)return 0;
  global $wpdb;$t=self::table();
  $n=$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM `$t` WHERE group_token=%s",$token));
  if($n===null||!empty($wpdb->last_error))return new WP_Error('member_night_read_failed');
  return (int)$n;
 }
 public static function guardLegacyLocked(string $token):true|WP_Error {
  $n=self::countLocked($token);if(is_wp_error($n))return $n;
  return $n===0?true:new WP_Error('member_night_aware_operation_required');
 }
 public static function bindLocked(string $token,array $days,array $members):true|WP_Error {
  if(self::schema()!==true)return new WP_Error('member_night_schema_unavailable');
  $n=self::countLocked($token);if(is_wp_error($n))return $n;
  if($n!==0)return new WP_Error('member_night_already_bound');
  global $wpdb;$t=self::table();
  foreach($members as $m)foreach($days as $day)
   if($wpdb->insert($t,$m+['slot_date'=>$day,'group_token'=>$token])!==1)
    return new WP_Error('member_night_conflict_or_write_failed');
  return true;
 }
 public static function releaseLocked(string $token):true|WP_Error {
  $schema=self::schema();if(is_wp_error($schema))return $schema;if(!$schema)return true;
  global $wpdb;$t=self::table();
  return $wpdb->query($wpdb->prepare("DELETE FROM `$t` WHERE group_token=%s",$token))===false?new WP_Error('member_night_release_failed'):true;
 }
 /** Observe persisted identity matrix without inventing an individual room claim.
  * A numbered room is resolved dynamically via the original group. */
 public static function read(string $token,array $days,array $counts,bool $locked=false):array|WP_Error {
  $schema=self::schema();if(is_wp_error($schema))return $schema;
  if(!$schema)return ['state'=>'legacy','members'=>[]];
  if(!preg_match('/^[A-Za-z0-9_-]{12,60}$/D',$token)||!$days||count($days)>60)return new WP_Error('member_night_read_invalid');
  global $wpdb;$t=self::table();
  $rows=$wpdb->get_results($wpdb->prepare("SELECT * FROM `$t` WHERE group_token=%s ORDER BY member_id,slot_date LIMIT 3001".($locked?" FOR UPDATE":""),$token),ARRAY_A);
  if(!is_array($rows)||!empty($wpdb->last_error)||count($rows)>3000)return new WP_Error('member_night_read_failed');
  if(!$rows)return ['state'=>'unbound','members'=>[]];
  if(count($rows)!==array_sum($counts)*count($days))return new WP_Error('member_night_matrix_incomplete');
  $members=[];$seen=[];
  foreach($rows as $r){
   $id=$r['member_id'];$day=$r['slot_date'];
   if($r['group_token']!==$token||!in_array($day,$days,true)||isset($seen[$id][$day]))
    return new WP_Error('member_night_matrix_invalid');
   $member=['member_id'=>$id];foreach(['request_id','tour_id','tour_rate_id','form_id','submission_id'] as $key)$member[$key]=(int)$r[$key];
   if(isset($members[$id])&&$members[$id]!==$member)return new WP_Error('member_night_matrix_invalid');
   $members[$id]=$member;$seen[$id][$day]=true;
  }
  foreach($seen as $dates)if(count($dates)!==count($days))return new WP_Error('member_night_matrix_incomplete');
  $valid=self::normalize($counts,array_values($members));if(is_wp_error($valid))return $valid;
  return ['state'=>'recorded_whole_request','members'=>$valid];
 }
}
