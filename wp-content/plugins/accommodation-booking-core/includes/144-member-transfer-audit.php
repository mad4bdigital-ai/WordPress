<?php
/** Internal transfer audit. An administrative actor is not passenger consent.
 * Explicit offline installation, no public route or automatic schema change. */
if(!defined('ABSPATH'))return;
final class ABK_Member_Transfer_Audit {
 public static function table():string {global $wpdb;return $wpdb->prefix.'abk_member_transfer_events';}
 public static function schema():true|WP_Error {
  global $wpdb;$t=self::table();
  if(!preg_match('/^[A-Za-z0-9_]+$/D',$t)||
     $wpdb->get_var($wpdb->prepare('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s',$t))!=='InnoDB'||!empty($wpdb->last_error))
   return new WP_Error('member_transfer_audit_unavailable');
  $rows=$wpdb->get_results($wpdb->prepare('SELECT INDEX_NAME,NON_UNIQUE,SEQ_IN_INDEX,COLUMN_NAME,SUB_PART FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s ORDER BY INDEX_NAME,SEQ_IN_INDEX',$t),ARRAY_A);
  if(!is_array($rows)||!empty($wpdb->last_error))return new WP_Error('member_transfer_audit_unavailable');
  $keys=[];foreach($rows as $r){if($r['SUB_PART']!==null)return new WP_Error('member_transfer_audit_unavailable');$keys[$r['INDEX_NAME']][]=[(int)$r['NON_UNIQUE'],$r['COLUMN_NAME']];}
  if(count($keys)!==3||($keys['PRIMARY']??null)!==[[0,'id']]||
     ($keys['source_revision']??null)!==[[0,'from_token'],[0,'from_revision']]||
     ($keys['member_history']??null)!==[[1,'member_id'],[1,'id']])
   return new WP_Error('member_transfer_audit_unavailable');
  return true;
 }
 public static function install():true|WP_Error {
  global $wpdb;$t=self::table();$collate=$wpdb->get_charset_collate();
  if(!preg_match('/^[A-Za-z0-9_]+$/D',$t))return new WP_Error('member_transfer_audit_unavailable');
  if($wpdb->query("CREATE TABLE IF NOT EXISTS `$t` (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, member_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL, request_id BIGINT UNSIGNED NOT NULL, tour_id BIGINT UNSIGNED NOT NULL, tour_rate_id BIGINT UNSIGNED NOT NULL, form_id BIGINT UNSIGNED NOT NULL, submission_id BIGINT UNSIGNED NOT NULL, actor_id BIGINT UNSIGNED NOT NULL, resource_key VARCHAR(96) NOT NULL, checkin DATE NOT NULL, checkout DATE NOT NULL, from_token VARCHAR(60) NOT NULL, to_token VARCHAR(60) NOT NULL, from_revision BIGINT UNSIGNED NOT NULL, to_revision BIGINT UNSIGNED NOT NULL, from_occupied_before INT UNSIGNED NOT NULL, to_occupied_before INT UNSIGNED NOT NULL, from_occupied_after INT UNSIGNED NOT NULL, to_occupied_after INT UNSIGNED NOT NULL, source_released TINYINT UNSIGNED NOT NULL, created_at DATETIME NOT NULL, UNIQUE KEY source_revision(from_token,from_revision), KEY member_history(member_id,id)) ENGINE=InnoDB $collate")===false)
   return new WP_Error('member_transfer_audit_unavailable');
  return self::schema();
 }
 public static function actor(array $identities,int $unit):int|WP_Error {
  $id=function_exists('get_current_user_id')?(int)get_current_user_id():0;
  if($id<1||!current_user_can('manage_options')||!current_user_can('edit_post',$unit))
   return new WP_Error('member_transfer_actor_denied');
  foreach($identities as $rows)foreach($rows as $r)
   foreach(['tour_id','tour_rate_id'] as $key)
    if(!current_user_can('edit_post',$r[$key]))return new WP_Error('member_transfer_actor_denied');
  return $id;
 }
 /** Called only under native membership transaction after both revision CAS writes. */
 public static function recordLocked(array $member,int $actor,array $native,string $from,string $to,int $fromRev,int $toRev,int $fromBefore,int $toBefore,int $fromAfter,int $toAfter,bool $released):true|WP_Error {
  if(self::schema()!==true)return new WP_Error('member_transfer_audit_unavailable');
  global $wpdb;
  if($actor<1||$fromBefore!==$fromAfter+1||$toAfter!==$toBefore+1||$released!==($fromAfter===0))
   return new WP_Error('member_transfer_audit_invalid');
  $row=$member+['actor_id'=>$actor,'resource_key'=>$native['resource_key'],'checkin'=>$native['checkin'],'checkout'=>$native['checkout'],
   'from_token'=>$from,'to_token'=>$to,'from_revision'=>$fromRev,'to_revision'=>$toRev,
   'from_occupied_before'=>$fromBefore,'to_occupied_before'=>$toBefore,'from_occupied_after'=>$fromAfter,'to_occupied_after'=>$toAfter,
   'source_released'=>$released?1:0,'created_at'=>gmdate('Y-m-d H:i:s')];
  if($wpdb->insert(self::table(),$row)!==1)return new WP_Error('member_transfer_audit_write_failed');
  return true;
 }
}
