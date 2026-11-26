<?php
/** Explicit offline migration. A single transactional membership mutex protects
 * legacy request uniqueness after the aggregate primary key is expanded.
 * Never run DDL during an active booking transaction. */
if(!defined('ABSPATH'))return;
final class ABK_Member_Split_Schema {
 public static function mutex():string {global $wpdb;return $wpdb->prefix.'abk_membership_write_lock';}
 public static function mode():string|WP_Error {
  global $wpdb;[, $m]=ABK_Sharing_Allocation_Ledger::tables();
  $pk=$wpdb->get_var($wpdb->prepare("SELECT GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX SEPARATOR ',') FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s AND INDEX_NAME='PRIMARY'",$m));
  if(!empty($wpdb->last_error))return new WP_Error('member_split_schema_invalid');
  if($pk==='request_id,slot_date')return 'legacy';
  if($pk==='request_id,slot_date,group_token')return 'split';
  return new WP_Error('member_split_schema_invalid');
 }
 public static function install():true|WP_Error {
  global $wpdb;[, $m]=ABK_Sharing_Allocation_Ledger::tables();$lock=self::mutex();
  if(!preg_match('/^[A-Za-z0-9_]+$/D',$lock)||!preg_match('/^[A-Za-z0-9_]+$/D',$m)||ABK_Member_Night_Ledger::schema()!==true)
   return new WP_Error('member_split_schema_invalid');
  $mode=self::mode();if(is_wp_error($mode))return $mode;
  if($wpdb->query("CREATE TABLE IF NOT EXISTS `$lock` (id INT UNSIGNED NOT NULL PRIMARY KEY) ENGINE=InnoDB")===false||
     $wpdb->query("INSERT IGNORE INTO `$lock` (id) VALUES (1)")===false||
     $wpdb->get_var($wpdb->prepare('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s',$lock))!=='InnoDB')
   return new WP_Error('member_split_schema_invalid');
  if($mode==='legacy'&&$wpdb->query("ALTER TABLE `$m` DROP PRIMARY KEY, ADD PRIMARY KEY(request_id,slot_date,group_token)")===false)
   return new WP_Error('member_split_migration_failed');
  return self::mode()==='split'?true:new WP_Error('member_split_schema_invalid');
 }
 /** Called first in native membership transactions, before group row locks. */
 public static function lock():string|WP_Error {
  global $wpdb;$mode=self::mode();if(is_wp_error($mode)||$mode==='legacy')return $mode;
  $t=self::mutex();
  if(!preg_match('/^[A-Za-z0-9_]+$/D',$t)||$wpdb->get_var($wpdb->prepare('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s',$t))!=='InnoDB'||
    !empty($wpdb->last_error)||(int)$wpdb->get_var("SELECT id FROM `$t` WHERE id=1 FOR UPDATE")!==1||!empty($wpdb->last_error))
   return new WP_Error('member_split_lock_unavailable');
  return 'split';
 }
 /** In split schema legacy callers still cannot add a request to a second group. */
 public static function guardRequestLocked(string $token,int $request,array $days):true|WP_Error {
  global $wpdb;[, $m]=ABK_Sharing_Allocation_Ledger::tables();
  $row=$wpdb->get_row($wpdb->prepare("SELECT group_token FROM `$m` WHERE request_id=%d AND slot_date>=%s AND slot_date<=%s AND group_token<>%s LIMIT 1 FOR UPDATE",$request,$days[0],$days[count($days)-1],$token),ARRAY_A);
  if(!empty($wpdb->last_error))return new WP_Error('member_split_request_read_failed');
  return $row?new WP_Error('sharing_allocation_member_conflict_or_write_failed'):true;
 }
}
