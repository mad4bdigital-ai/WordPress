<?php
/** Internal shared-hold physical claims. Explicit migration and caller authority
 * required. No public action or new inventory. */
if(!defined('ABSPATH'))return;
require_once __DIR__.'/136-physical-reassignment.php';
final class ABK_Physical_Unit_Claims {
 public static function table():string {global $wpdb;return $wpdb->prefix.'abk_physical_unit_nights';}
 public static function engine():string|WP_Error|null {
  global $wpdb;$t=self::table();
  if(!preg_match('/^[a-zA-Z0-9_]+$/D',$t))return new WP_Error('physical_claim_schema_invalid');
  $e=$wpdb->get_var($wpdb->prepare('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s',$t));
  if(!empty($wpdb->last_error)||($e!==null&&$e!=='InnoDB'))return new WP_Error('physical_claim_schema_invalid');
  return $e;
 }
 public static function install():true|WP_Error {
  global $wpdb;$t=self::table();$collate=$wpdb->get_charset_collate();
  if($wpdb->query("CREATE TABLE IF NOT EXISTS `$t` (property_id BIGINT UNSIGNED NOT NULL, physical_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL, slot_date DATE NOT NULL, group_token VARCHAR(60) NOT NULL, unit_id BIGINT UNSIGNED NOT NULL, PRIMARY KEY(property_id,physical_id,slot_date), UNIQUE KEY group_night(group_token,slot_date)) ENGINE=InnoDB $collate")===false)
   return new WP_Error('physical_claim_schema_failed');
  return true;
 }
 /** Explicit offline schema upgrade. Keep the original physical/night uniqueness.
  * Never invoke from a request or inside another transaction. */
 public static function multiSchema():bool|WP_Error {
  global $wpdb;$e=self::engine();if(is_wp_error($e))return $e;if($e===null)return false;
  $t=self::table();
  $rows=$wpdb->get_results($wpdb->prepare('SELECT INDEX_NAME,NON_UNIQUE,SEQ_IN_INDEX,COLUMN_NAME,SUB_PART FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s ORDER BY INDEX_NAME,SEQ_IN_INDEX',$t),ARRAY_A);
  if(!is_array($rows)||!empty($wpdb->last_error))return new WP_Error('physical_claim_schema_invalid');
  $keys=[];
  foreach($rows as $r){
   if($r['SUB_PART']!==null)return new WP_Error('physical_claim_schema_invalid');
   $keys[$r['INDEX_NAME']][]=[(int)$r['NON_UNIQUE'],$r['COLUMN_NAME']];
  }
  if(($keys['PRIMARY']??null)!==[[0,'property_id'],[0,'physical_id'],[0,'slot_date']])return new WP_Error('physical_claim_schema_invalid');
  if(count($keys)===2&&($keys['group_night']??null)===[[0,'group_token'],[0,'slot_date']])return false;
  if(count($keys)===2&&($keys['group_physical_night']??null)===[[0,'group_token'],[0,'physical_id'],[0,'slot_date']])return true;
  return new WP_Error('physical_claim_schema_invalid');
 }
 public static function installMulti():true|WP_Error {
  global $wpdb;$installed=self::install();if(is_wp_error($installed))return $installed;
  $v=self::multiSchema();if(is_wp_error($v))return $v;if($v===true)return true;
  $t=self::table();
  if($wpdb->query("ALTER TABLE `$t` DROP INDEX group_night, ADD UNIQUE KEY group_physical_night (group_token,physical_id,slot_date)")===false||self::multiSchema()!==true)
   return new WP_Error('physical_claim_multi_migration_failed');
  return true;
 }
 /** Must be called inside the existing native close/empty-source transaction,
  * after locking the group. Missing table is legacy operation. */
 public static function releaseLocked(string $token):true|WP_Error {
  global $wpdb;$e=self::engine();if(is_wp_error($e))return $e;if($e===null)return true;
  $t=self::table();
  if($wpdb->query($wpdb->prepare("DELETE FROM `$t` WHERE group_token=%s",$token))===false)
   return new WP_Error('physical_claim_release_failed');
  return true;
 }
 /** Read-only exact-stay projection. Not a date availability decision. */
 public static function read(string $token,array $scope):array|WP_Error {
  global $wpdb;$e=self::engine();if(is_wp_error($e))return $e;
  if($e===null)return ['state'=>'schema_unavailable','number'=>null];
  if(!preg_match('/^[A-Za-z0-9_-]{12,60}$/D',$token))return new WP_Error('physical_claim_input_invalid');
  if(!function_exists('abk_physical_unit_catalog_read'))return new WP_Error('physical_claim_catalog_unavailable');
  $catalog=abk_physical_unit_catalog_read($scope['property_id'],$scope['unit_id']);
  if(is_wp_error($catalog))return $catalog;
  $t=self::table();
  $rows=$wpdb->get_results($wpdb->prepare("SELECT * FROM `$t` WHERE group_token=%s ORDER BY slot_date LIMIT 61",$token),ARRAY_A);
  if(!is_array($rows)||!empty($wpdb->last_error))return new WP_Error('physical_claim_read_failed');
  if(!$rows)return ['state'=>'unassigned','number'=>null];
  $start=DateTimeImmutable::createFromFormat('!Y-m-d',$scope['checkin']);$end=DateTimeImmutable::createFromFormat('!Y-m-d',$scope['checkout']);
  if(!$start||!$end||$start->format('Y-m-d')!==$scope['checkin']||$end->format('Y-m-d')!==$scope['checkout']||$end<=$start||$start->diff($end)->days>60)
   return new WP_Error('physical_claim_dates_invalid');
  $days=[];foreach(new DatePeriod($start,new DateInterval('P1D'),$end) as $d)$days[]=$d->format('Y-m-d');
  $physical=$rows[0]['physical_id'];
  if(count($rows)!==count($days))return new WP_Error('physical_claim_incomplete');
  foreach($rows as $i=>$r)
   if((int)$r['property_id']!==$scope['property_id']||(int)$r['unit_id']!==$scope['unit_id']||$r['physical_id']!==$physical||$r['slot_date']!==$days[$i])
    return new WP_Error('physical_claim_scope_conflict');
  foreach($catalog['units'] as $r)if($r['physical_id']===$physical)
   return ['state'=>$r['state']==='in_service'?'recorded_assignment':'assignment_service_review','number'=>$r['number']];
  return new WP_Error('physical_claim_catalog_changed');
 }
 /** Claim one real room for all nights of an existing shared hold.
  * The caller must separately establish commercial and operational authority.
  * Catalog metadata is read twice, not locked against external editors. */
 public static function assign(string $token,int $revision,int $property,int $unit,string $physical,?string $expected=null,?array $expectedStay=null):array|WP_Error {
  if(!preg_match('/^[A-Za-z0-9_-]{12,60}$/D',$token)||$revision<1||$revision>=2147483647||
     $property<1||$unit<1||!preg_match('/^[a-f0-9]{32}$/D',$physical))
   return new WP_Error('physical_claim_input_invalid');
  if($expected!==null&&(!preg_match('/^[a-f0-9]{32}$/D',$expected)||$expected===$physical))return new WP_Error('physical_reassignment_invalid');
  if(!function_exists('abk_physical_unit_catalog_read'))return new WP_Error('physical_claim_catalog_unavailable');
  $catalog=abk_physical_unit_catalog_read($property,$unit);
  if(is_wp_error($catalog))return $catalog;
  $matches=array_values(array_filter($catalog['units'],static fn($r)=>$r['physical_id']===$physical&&$r['state']==='in_service'));
  if(count($matches)!==1)return new WP_Error('physical_claim_unit_not_in_service');
  global $wpdb;$t=self::table();[$a,$m]=ABK_Sharing_Allocation_Ledger::tables();[$s,$h]=abk_inventory_tables();$g=$wpdb->prefix.'abk_inventory_groups';
  foreach([$t,$a,$m,$s,$h,$g] as $table)
   if(!preg_match('/^[a-zA-Z0-9_]+$/D',$table)||$wpdb->get_var($wpdb->prepare('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s',$table))!=='InnoDB'||!empty($wpdb->last_error))
    return new WP_Error('physical_claim_schema_invalid');
  $schema=self::multiSchema();if(is_wp_error($schema))return $schema;
  if($wpdb->query('START TRANSACTION')===false)return new WP_Error('physical_claim_transaction_unavailable');
  $committed=false;
  try{
   $native=$wpdb->get_row($wpdb->prepare("SELECT * FROM `$g` WHERE group_token=%s FOR UPDATE",$token),ARRAY_A);
   $now=gmdate('Y-m-d H:i:s');
   if(!$native||!empty($wpdb->last_error)||$native['resource_key']!=='unit:'.$unit||(int)$native['quantity']!==1||$native['expires_at']<=$now)
    return new WP_Error('physical_claim_native_group_invalid');
   if($expectedStay!==null&&($expectedStay['checkin']!==$native['checkin']||$expectedStay['checkout']!==$native['checkout']))return new WP_Error('reassignment_apply_stay_changed');
   $bindings=$wpdb->prefix.'abk_booking_order_bindings';
   $engine=$wpdb->get_var($wpdb->prepare('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s',$bindings));
   if(!empty($wpdb->last_error)||($engine!==null&&$engine!=='InnoDB'))return new WP_Error('sharing_allocation_binding_schema_unavailable');
   if($engine==='InnoDB'){
    $bound=$wpdb->get_row($wpdb->prepare("SELECT * FROM `$bindings` WHERE group_token=%s FOR UPDATE",$token),ARRAY_A);
    if(!empty($wpdb->last_error)||$bound)return new WP_Error('sharing_allocation_private_binding_conflict');
   }
   $start=DateTimeImmutable::createFromFormat('!Y-m-d',$native['checkin']);$end=DateTimeImmutable::createFromFormat('!Y-m-d',$native['checkout']);
   if(!$start||!$end||$start->format('Y-m-d')!==$native['checkin']||$end->format('Y-m-d')!==$native['checkout']||$end<=$start||$start->diff($end)->days>60)
    return new WP_Error('physical_claim_dates_invalid');
   $days=[];foreach(new DatePeriod($start,new DateInterval('P1D'),$end) as $d)$days[]=$d->format('Y-m-d');
   foreach($days as $day){
    $night=$wpdb->get_row($wpdb->prepare("SELECT * FROM `$h` WHERE hold_token=%s FOR UPDATE",$token.'_'.str_replace('-','',$day)),ARRAY_A);
    if(!$night||!empty($wpdb->last_error)||$night['resource_key']!==$native['resource_key']||$night['slot_date']!==$day||(int)$night['quantity']!==1||$night['state']!=='held'||$night['expires_at']<=$now)
     return new WP_Error('physical_claim_native_night_invalid');
   }
   foreach($days as $day){
    $slot=$wpdb->get_row($wpdb->prepare("SELECT * FROM `$s` WHERE resource_key=%s AND slot_date=%s FOR UPDATE",$native['resource_key'],$day),ARRAY_A);
    if(!$slot||!empty($wpdb->last_error)||(int)$slot['held']<1||(int)$slot['capacity']<(int)$slot['sold']+(int)$slot['held'])
     return new WP_Error('physical_claim_native_slot_invalid');
   }
   $allocation=$wpdb->get_row($wpdb->prepare("SELECT * FROM `$a` WHERE group_token=%s FOR UPDATE",$token),ARRAY_A);
   if(!$allocation||!empty($wpdb->last_error)||(int)$allocation['revision']!==$revision)return new WP_Error('sharing_allocation_revision_conflict');
   foreach(['resource_key','checkin','checkout'] as $key)if($allocation[$key]!==$native[$key])return new WP_Error('physical_claim_allocation_invalid');
   $cap=(int)$allocation['capacity'];if($cap<2||$cap>50)return new WP_Error('physical_claim_allocation_invalid');
   $members=$wpdb->get_results($wpdb->prepare("SELECT request_id,slot_date,adults FROM `$m` WHERE group_token=%s ORDER BY request_id,slot_date LIMIT 3001 FOR UPDATE",$token),ARRAY_A);
   if(!is_array($members)||!empty($wpdb->last_error)||!$members||count($members)>3000)return new WP_Error('physical_claim_members_invalid');
   $counts=[];$seen=[];
   foreach($members as $r){
    $id=(int)$r['request_id'];$n=(int)$r['adults'];$day=$r['slot_date'];
    if($id<1||$n<1||$n>$cap||!in_array($day,$days,true)||isset($seen[$id][$day])||(isset($counts[$id])&&$counts[$id]!==$n))
     return new WP_Error('physical_claim_members_invalid');
    $seen[$id][$day]=true;$counts[$id]=$n;
   }
   foreach($seen as $dates)if(count($dates)!==count($days))return new WP_Error('physical_claim_members_invalid');
   ksort($counts,SORT_NUMERIC);
   if(array_sum($counts)>$cap||!hash_equals($allocation['members_digest'],hash('sha256',wp_json_encode([$cap,$counts]))))
    return new WP_Error('physical_claim_members_invalid');
   if($expected!==null){
    $changed=ABK_Physical_Reassignment::replaceLocked($token,$property,$unit,$days,[$expected],[$physical],'held',null);
    if(is_wp_error($changed))return $changed;
   }else{
   $existing=$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM `$t` WHERE group_token=%s",$token));
   if($existing===null||!empty($wpdb->last_error)||(int)$existing!==0)return new WP_Error('physical_claim_already_assigned_or_unreadable');
   // The unique physical/date key rejects overlaps even for different unit types.
   foreach($days as $day)
    if($wpdb->insert($t,['property_id'=>$property,'physical_id'=>$physical,'slot_date'=>$day,'group_token'=>$token,'unit_id'=>$unit])!==1)
     return new WP_Error('physical_claim_overlap_or_write_failed');
   }
   if(abk_physical_unit_catalog_read($property,$unit)!==$catalog)return new WP_Error('physical_claim_catalog_changed');
   if($wpdb->update($a,['revision'=>$revision+1],['group_token'=>$token,'revision'=>$revision])!==1)
    return new WP_Error('physical_claim_revision_write_failed');
   if($wpdb->query('COMMIT')===false)return new WP_Error('physical_claim_commit_failed');
   $committed=true;
   return ['contract'=>'abk.physical-unit.claim.internal.v1','revision'=>$revision+1,'property_id'=>$property,'unit_id'=>$unit,'physical_id'=>$physical,'nights'=>count($days),'native_hold_changed'=>false,'reassigned'=>$expected!==null,'audit_recorded'=>$expected!==null,'checkout_ready'=>false];
  }finally{if(!$committed)$wpdb->query('ROLLBACK');}
 }
}
