<?php
/**
 * Internal transactional repository candidate. Deliberately not loaded by
 * the plugin bootstrap, no REST/action/cron registration or live migration.
 * The future orchestrator must authenticate original requests, verify consent,
 * allocation authority and current group plan before using this repository.
 * Existing unit hold is required; this repository never creates stock.
 */
if (!defined('ABSPATH')) return;
require_once __DIR__.'/130-physical-unit-claims.php';
require_once __DIR__.'/140-member-night-ledger.php';
require_once __DIR__.'/141-member-split-schema.php';
require_once __DIR__.'/144-member-transfer-audit.php';

final class ABK_Sharing_Allocation_Ledger {
 public static function tables():array {
  global $wpdb;
  return [$wpdb->prefix.'abk_shared_allocations',$wpdb->prefix.'abk_shared_member_nights'];
 }
 /** Explicit isolated migration only. */
 public static function install():true|WP_Error {
  global $wpdb;[$a,$m]=self::tables();$collate=$wpdb->get_charset_collate();
  if($wpdb->query("CREATE TABLE IF NOT EXISTS `$a` (group_token VARCHAR(60) NOT NULL PRIMARY KEY, resource_key VARCHAR(150) NOT NULL, checkin DATE NOT NULL, checkout DATE NOT NULL, capacity INT UNSIGNED NOT NULL, revision INT UNSIGNED NOT NULL, members_digest CHAR(64) NOT NULL) ENGINE=InnoDB $collate")===false||
     $wpdb->query("CREATE TABLE IF NOT EXISTS `$m` (request_id BIGINT UNSIGNED NOT NULL, slot_date DATE NOT NULL, group_token VARCHAR(60) NOT NULL, adults INT UNSIGNED NOT NULL, PRIMARY KEY (request_id,slot_date), KEY group_night (group_token,slot_date)) ENGINE=InnoDB $collate")===false)
   return new WP_Error('sharing_allocation_schema_failed');
  return true;
 }
 /** Internal repository input is a verified plan from a future source owner,
  * never a client request. Membership is per original request/night.
  */
 public static function normalize(string $token,int $capacity,array $members):array|WP_Error {
  if(!preg_match('/^[A-Za-z0-9_-]{12,60}$/D',$token)||$capacity<2||$capacity>50||
     !array_is_list($members)||!$members||count($members)>$capacity)
   return new WP_Error('sharing_allocation_input_invalid');
  $out=[];$sum=0;
  foreach($members as $m){
   if(!is_array($m)||count($m)!==2||!is_int($m['request_id']??null)||$m['request_id']<1||
      !is_int($m['adults']??null)||$m['adults']<1||$m['adults']>$capacity||isset($out[$m['request_id']]))
    return new WP_Error('sharing_allocation_member_invalid');
   $out[$m['request_id']]=$m['adults'];$sum+=$m['adults'];
  }
  if($sum>$capacity)return new WP_Error('sharing_allocation_capacity_exceeded');
  ksort($out,SORT_NUMERIC);
  return ['members'=>$out,'adults'=>$sum,'remaining'=>$capacity-$sum,
    'digest'=>hash('sha256',wp_json_encode([$capacity,$out]))];
 }
 /** Internal storage transaction for existing active overnight hold.
  * No public entry point; future source authorization is not implemented.
  * Empty allocation requires coordinated native release, not this method.
  */
 public static function reconcile(string $token,int $capacity,array $members,int $expected_revision,?array $individualMembers=null):array|WP_Error {
  $v=self::normalize($token,$capacity,$members);if(is_wp_error($v))return $v;
  $roster=$individualMembers===null?null:ABK_Member_Night_Ledger::normalize($v['members'],$individualMembers);
  if(is_wp_error($roster))return $roster;
  if($expected_revision<0||$expected_revision>=2147483647)return new WP_Error('sharing_allocation_revision_invalid');
  global $wpdb;[$a,$m]=self::tables();[$slots,$holds]=abk_inventory_tables();$groups=$wpdb->prefix.'abk_inventory_groups';
  foreach([$a,$m,$slots,$holds,$groups] as $t)
   if(!preg_match('/^[a-zA-Z0-9_]+$/D',$t)||$wpdb->get_var($wpdb->prepare(
    'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s',$t))!=='InnoDB')
    return new WP_Error('sharing_allocation_schema_unavailable');
  if($wpdb->query('START TRANSACTION')===false)return new WP_Error('sharing_allocation_transaction_unavailable');
  $committed=false;
  try{
   $mode=ABK_Member_Split_Schema::lock();if(is_wp_error($mode))return $mode;
   $g=$wpdb->get_row($wpdb->prepare("SELECT * FROM `$groups` WHERE group_token=%s FOR UPDATE",$token),ARRAY_A);
   if(!$g||!preg_match('/^unit:[1-9][0-9]*$/D',$g['resource_key']??'')||(int)$g['quantity']!==1||
      empty($g['expires_at'])||$g['expires_at']<=gmdate('Y-m-d H:i:s'))
    return new WP_Error('sharing_allocation_native_hold_invalid');
   $bindings=$wpdb->prefix.'abk_booking_order_bindings';
   $engine=$wpdb->get_var($wpdb->prepare('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s',$bindings));
   if(!empty($wpdb->last_error)||($engine!==null&&$engine!=='InnoDB'))return new WP_Error('sharing_allocation_binding_schema_unavailable');
   if($engine==='InnoDB'){
    $bound=$wpdb->get_row($wpdb->prepare("SELECT * FROM `$bindings` WHERE group_token=%s FOR UPDATE",$token),ARRAY_A);
    if(!empty($wpdb->last_error)||$bound)return new WP_Error('sharing_allocation_private_binding_conflict');
   }
   $start=DateTimeImmutable::createFromFormat('!Y-m-d',$g['checkin']);$end=DateTimeImmutable::createFromFormat('!Y-m-d',$g['checkout']);
   if(!$start||!$end||$start->format('Y-m-d')!==$g['checkin']||$end->format('Y-m-d')!==$g['checkout']||
      $end<=$start||$start->diff($end)->days>60)return new WP_Error('sharing_allocation_native_dates_invalid');
   $days=[];foreach(new DatePeriod($start,new DateInterval('P1D'),$end) as $d)$days[]=$d->format('Y-m-d');
   foreach($days as $day){
    $night=$token.'_'.str_replace('-','',$day);
    $h=$wpdb->get_row($wpdb->prepare("SELECT * FROM `$holds` WHERE hold_token=%s FOR UPDATE",$night),ARRAY_A);
    if(!$h||$h['resource_key']!==$g['resource_key']||$h['slot_date']!==$day||(int)$h['quantity']!==1||
       $h['state']!=='held'||empty($h['expires_at'])||$h['expires_at']<=gmdate('Y-m-d H:i:s'))
     return new WP_Error('sharing_allocation_native_night_invalid');
   }
   foreach($days as $day){
    $slot=$wpdb->get_row($wpdb->prepare("SELECT * FROM `$slots` WHERE resource_key=%s AND slot_date=%s FOR UPDATE",$g['resource_key'],$day),ARRAY_A);
    if(!$slot||(int)$slot['held']<1||(int)$slot['sold']<0||
       (int)$slot['capacity']<(int)$slot['held']+(int)$slot['sold'])
     return new WP_Error('sharing_allocation_native_slot_inconsistent');
   }
   $prior=$wpdb->get_row($wpdb->prepare("SELECT * FROM `$a` WHERE group_token=%s FOR UPDATE",$token),ARRAY_A);
   $revision=$prior?(int)$prior['revision']:0;
   if($revision!==$expected_revision)return new WP_Error('sharing_allocation_revision_conflict');
   if($prior&&($prior['resource_key']!==$g['resource_key']||$prior['checkin']!==$g['checkin']||
       $prior['checkout']!==$g['checkout']||(int)$prior['capacity']!==$capacity))
    return new WP_Error('sharing_allocation_identity_conflict');
   if($roster!==null){
    if(!$prior||!hash_equals($prior['members_digest'],$v['digest']))return new WP_Error('member_night_existing_aggregate_required');
    $existing=$wpdb->get_results($wpdb->prepare("SELECT request_id,slot_date,adults FROM `$m` WHERE group_token=%s ORDER BY request_id,slot_date LIMIT 3001 FOR UPDATE",$token),ARRAY_A);
    if(!is_array($existing)||!empty($wpdb->last_error)||count($existing)!==count($v['members'])*count($days))
     return new WP_Error('member_night_aggregate_incomplete');
    $i=0;foreach($v['members'] as $id=>$count)foreach($days as $day){
     $r=$existing[$i++];
     if((int)$r['request_id']!==$id||$r['slot_date']!==$day||(int)$r['adults']!==$count)return new WP_Error('member_night_aggregate_incomplete');
    }
    $bound=ABK_Member_Night_Ledger::bindLocked($token,$days,$roster);if(is_wp_error($bound))return $bound;
    if($wpdb->update($a,['revision'=>$revision+1],['group_token'=>$token,'revision'=>$revision])!==1)return new WP_Error('sharing_allocation_write_failed');
    if($wpdb->query('COMMIT')===false)return new WP_Error('sharing_allocation_commit_failed');
    $committed=true;
    return ['contract'=>'abk.member-night.bind.internal.v1','revision'=>$revision+1,'members'=>count($roster),'nights'=>count($days),'native_hold_changed'=>false,'checkout_ready'=>false];
   }
   $guard=ABK_Member_Night_Ledger::guardLegacyLocked($token);if(is_wp_error($guard))return $guard;
   if($mode==='split')foreach($v['members'] as $id=>$qty){
    $guard=ABK_Member_Split_Schema::guardRequestLocked($token,$id,$days);if(is_wp_error($guard))return $guard;
   }
   // Unique request/night key prevents a request from being allocated into
   // two overlapping groups, even for different properties or Rates.
   if($wpdb->query($wpdb->prepare("DELETE FROM `$m` WHERE group_token=%s",$token))===false)
    return new WP_Error('sharing_allocation_member_cleanup_failed');
   foreach($v['members'] as $id=>$qty)foreach($days as $day)
    if($wpdb->insert($m,['request_id'=>$id,'slot_date'=>$day,'group_token'=>$token,'adults'=>$qty])!==1)
     return new WP_Error('sharing_allocation_member_conflict_or_write_failed');
   $row=['resource_key'=>$g['resource_key'],'checkin'=>$g['checkin'],'checkout'=>$g['checkout'],
    'capacity'=>$capacity,'revision'=>$revision+1,'members_digest'=>$v['digest']];
   $changed=$prior?$wpdb->update($a,$row,['group_token'=>$token,'revision'=>$revision]):
    $wpdb->insert($a,['group_token'=>$token]+$row);
   if($changed!==1)return new WP_Error('sharing_allocation_write_failed');
   if($wpdb->query('COMMIT')===false)return new WP_Error('sharing_allocation_commit_failed');
   $committed=true;
   return ['contract'=>'abk.shared-allocation.internal.v1','revision'=>$revision+1,
     'member_count'=>count($v['members']),'occupied_places'=>$v['adults'],'remaining_places'=>$v['remaining'],
     'physical_units'=>1,'nights'=>count($days),'native_hold_changed'=>false,'checkout_ready'=>false];
  }finally{
   if(!$committed)$wpdb->query('ROLLBACK');
  }
 }

 /**
  * Internal whole-request transfer between two existing active unit holds.
  * Caller must separately verify source, consent, commercial and matching
  * authority, including release authority for the explicit empty-source mode.
  * No public route or individual split.
  * Lock both native groups in canonical order before any subordinate rows.
  */
 public static function transfer(string $from,string $to,int $request,int $fromRev,int $toRev,bool $releaseEmptySource=false,?string $memberId=null):array|WP_Error {
  if($memberId!==null&&!preg_match('/^[a-f0-9]{32}$/D',$memberId))return new WP_Error('member_split_input_invalid');
  if($from===$to||$request<1||$fromRev<1||$toRev<1||max($fromRev,$toRev)>=2147483647||
     !preg_match('/^[A-Za-z0-9_-]{12,60}$/D',$from)||!preg_match('/^[A-Za-z0-9_-]{12,60}$/D',$to))
   return new WP_Error('sharing_transfer_input_invalid');
  global $wpdb;[$a,$m]=self::tables();[$slots,$holds]=abk_inventory_tables();$groups=$wpdb->prefix.'abk_inventory_groups';
  foreach([$a,$m,$slots,$holds,$groups] as $t)
   if(!preg_match('/^[A-Za-z0-9_]+$/D',$t)||$wpdb->get_var($wpdb->prepare(
    'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s',$t))!=='InnoDB'||!empty($wpdb->last_error))
    return new WP_Error('sharing_allocation_schema_unavailable');
  if($wpdb->query('START TRANSACTION')===false)return new WP_Error('sharing_allocation_transaction_unavailable');
  $committed=false;
  try{
   $mode=ABK_Member_Split_Schema::lock();if(is_wp_error($mode))return $mode;
   if($memberId!==null&&$mode!=='split')return new WP_Error('member_split_schema_unavailable');
   $tokens=[$from,$to];sort($tokens,SORT_STRING);$native=[];$now=gmdate('Y-m-d H:i:s');
   foreach($tokens as $token){
    $g=$wpdb->get_row($wpdb->prepare("SELECT * FROM `$groups` WHERE group_token=%s FOR UPDATE",$token),ARRAY_A);
    if(!$g||!empty($wpdb->last_error)||!preg_match('/^unit:[1-9][0-9]*$/D',$g['resource_key']??'')||
       (int)$g['quantity']!==1||empty($g['expires_at'])||$g['expires_at']<=$now)
     return new WP_Error('sharing_transfer_native_group_invalid');
    $native[$token]=$g;
   }
   $g=$native[$from];$target=$native[$to];
   foreach(['resource_key','checkin','checkout'] as $key)
    if($g[$key]!==$target[$key])return new WP_Error('sharing_transfer_scope_conflict');
   $start=DateTimeImmutable::createFromFormat('!Y-m-d',$g['checkin']);$end=DateTimeImmutable::createFromFormat('!Y-m-d',$g['checkout']);
   if(!$start||!$end||$start->format('Y-m-d')!==$g['checkin']||$end->format('Y-m-d')!==$g['checkout']||
      $end<=$start||$start->diff($end)->days>60)return new WP_Error('sharing_allocation_native_dates_invalid');
   $days=[];foreach(new DatePeriod($start,new DateInterval('P1D'),$end) as $d)$days[]=$d->format('Y-m-d');
   $bindings=$wpdb->prefix.'abk_booking_order_bindings';
   $engine=$wpdb->get_var($wpdb->prepare('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s',$bindings));
   if(!empty($wpdb->last_error)||($engine!==null&&$engine!=='InnoDB'))return new WP_Error('sharing_allocation_binding_schema_unavailable');
   $sourceNights=[];$lockedSlots=[];
   foreach($tokens as $token){
    if($engine==='InnoDB'){
     $bound=$wpdb->get_row($wpdb->prepare("SELECT * FROM `$bindings` WHERE group_token=%s FOR UPDATE",$token),ARRAY_A);
     if(!empty($wpdb->last_error)||$bound)return new WP_Error('sharing_allocation_private_binding_conflict');
    }
    foreach($days as $day){
     $h=$wpdb->get_row($wpdb->prepare("SELECT * FROM `$holds` WHERE hold_token=%s FOR UPDATE",$token.'_'.str_replace('-','',$day)),ARRAY_A);
     if(!$h||!empty($wpdb->last_error)||$h['resource_key']!==$g['resource_key']||$h['slot_date']!==$day||
        (int)$h['quantity']!==1||$h['state']!=='held'||empty($h['expires_at'])||$h['expires_at']<=$now)
      return new WP_Error('sharing_transfer_native_night_invalid');
     if($token===$from)$sourceNights[$day]=$h;
    }
   }
   foreach($days as $day){
    $slot=$wpdb->get_row($wpdb->prepare("SELECT * FROM `$slots` WHERE resource_key=%s AND slot_date=%s FOR UPDATE",$g['resource_key'],$day),ARRAY_A);
    if(!$slot||!empty($wpdb->last_error)||(int)$slot['held']<2||(int)$slot['sold']<0||
       (int)$slot['capacity']<(int)$slot['held']+(int)$slot['sold'])
     return new WP_Error('sharing_allocation_native_slot_inconsistent');
    $lockedSlots[$day]=$slot;
   }
   $expected=[$from=>$fromRev,$to=>$toRev];$alloc=[];$counts=[];$identities=[];
   foreach($tokens as $token){
    $row=$wpdb->get_row($wpdb->prepare("SELECT * FROM `$a` WHERE group_token=%s FOR UPDATE",$token),ARRAY_A);
    if(!$row||!empty($wpdb->last_error)||(int)$row['revision']!==$expected[$token])
     return new WP_Error('sharing_allocation_revision_conflict');
    foreach(['resource_key','checkin','checkout'] as $key)
     if($row[$key]!==$g[$key])return new WP_Error('sharing_allocation_identity_conflict');
    $cap=(int)$row['capacity'];
    if($cap<2||$cap>50)return new WP_Error('sharing_transfer_capacity_invalid');
    if($memberId===null){$guard=ABK_Member_Night_Ledger::guardLegacyLocked($token);if(is_wp_error($guard))return $guard;}
    $alloc[$token]=$row;
    $members=$wpdb->get_results($wpdb->prepare("SELECT request_id,slot_date,adults FROM `$m` WHERE group_token=%s ORDER BY request_id,slot_date LIMIT 3001 FOR UPDATE",$token),ARRAY_A);
    if(!is_array($members)||!empty($wpdb->last_error)||!$members||count($members)>3000)return new WP_Error('sharing_transfer_membership_invalid');
    $people=[];$seen=[];
    foreach($members as $member){
     $id=(int)$member['request_id'];$n=(int)$member['adults'];$day=$member['slot_date'];
     if($id<1||$n<1||$n>$cap||!in_array($day,$days,true)||isset($seen[$id][$day])||
        (isset($people[$id])&&$people[$id]!==$n))return new WP_Error('sharing_transfer_membership_invalid');
     $seen[$id][$day]=true;$people[$id]=$n;
    }
    foreach($seen as $nights)if(count($nights)!==count($days))return new WP_Error('sharing_transfer_membership_invalid');
    ksort($people,SORT_NUMERIC);
    if(array_sum($people)>$cap||!hash_equals($row['members_digest'],hash('sha256',wp_json_encode([$cap,$people]))))
     return new WP_Error('sharing_transfer_membership_invalid');
    $counts[$token]=$people;
    if($memberId!==null){
     $bound=ABK_Member_Night_Ledger::read($token,$days,$people,true);
     if(is_wp_error($bound)||$bound['state']!=='recorded_whole_request')return new WP_Error('member_split_bound_groups_required');
     $identities[$token]=$bound['members'];
    }
   }
   if((int)$alloc[$from]['capacity']!==(int)$alloc[$to]['capacity'])return new WP_Error('sharing_transfer_capacity_conflict');
   if(!isset($counts[$from][$request]))return new WP_Error('sharing_transfer_membership_conflict');
   $cap=(int)$alloc[$to]['capacity'];
   $fromBefore=array_sum($counts[$from]);$toBefore=array_sum($counts[$to]);
   if($memberId!==null){
    $actor=ABK_Member_Transfer_Audit::actor($identities,(int)substr($g['resource_key'],5));if(is_wp_error($actor))return $actor;
    $audit=ABK_Member_Transfer_Audit::schema();if(is_wp_error($audit))return $audit;
   }
   if($memberId===null){
    if(array_intersect_key($counts[$from],$counts[$to]))return new WP_Error('sharing_transfer_membership_conflict');
    $n=$counts[$from][$request];unset($counts[$from][$request]);$counts[$to][$request]=$n;
   }else{
    $match=array_values(array_filter($identities[$from],static fn($m)=>$m['member_id']===$memberId&&$m['request_id']===$request));
    if(count($match)!==1)return new WP_Error('member_split_identity_missing');
    $source=$match[0];
    foreach($identities[$to] as $identity)if($identity['request_id']===$request)
     foreach(['tour_id','tour_rate_id','form_id','submission_id'] as $key)if($source[$key]!==$identity[$key])return new WP_Error('member_split_source_conflict');
    $n=1;$counts[$from][$request]--;
    if($counts[$from][$request]===0)unset($counts[$from][$request]);
    $counts[$to][$request]=($counts[$to][$request]??0)+1;
   }
   $emptySource=!$counts[$from];
   if($emptySource&&!$releaseEmptySource)return new WP_Error('sharing_transfer_last_request_requires_close');
   if(array_sum($counts[$to])>$cap)return new WP_Error('sharing_allocation_capacity_exceeded');
   if($memberId===null){
    if($wpdb->query($wpdb->prepare("UPDATE `$m` SET group_token=%s WHERE group_token=%s AND request_id=%d",$to,$from,$request))!==count($days))
     return new WP_Error('sharing_transfer_member_write_failed');
   }else{
    $individual=ABK_Member_Night_Ledger::table();
    if($wpdb->query($wpdb->prepare("UPDATE `$individual` SET group_token=%s WHERE group_token=%s AND request_id=%d AND member_id=%s",$to,$from,$request,$memberId))!==count($days))
     return new WP_Error('member_split_identity_write_failed');
    // Only the transferred request's aggregate rows are rewritten.
    foreach([$from,$to] as $token){
     if($wpdb->query($wpdb->prepare("DELETE FROM `$m` WHERE group_token=%s AND request_id=%d",$token,$request))===false)
      return new WP_Error('member_split_aggregate_write_failed');
     if(isset($counts[$token][$request]))foreach($days as $day)
      if($wpdb->insert($m,['request_id'=>$request,'slot_date'=>$day,'group_token'=>$token,'adults'=>$counts[$token][$request]])!==1)
       return new WP_Error('member_split_aggregate_write_failed');
    }
   }
   if($emptySource){$released=ABK_Physical_Unit_Claims::releaseLocked($from);if(is_wp_error($released))return $released;}
   if($emptySource)foreach($days as $day){
    $slot=$lockedSlots[$day];$hold=$sourceNights[$day];
    if($wpdb->update($slots,['held'=>(int)$slot['held']-1],['id'=>$slot['id']])!==1||
       $wpdb->update($holds,['state'=>'released'],['id'=>$hold['id'],'state'=>'held'])!==1)
     return new WP_Error('sharing_transfer_native_release_failed');
   }
   foreach($tokens as $token){
    ksort($counts[$token],SORT_NUMERIC);
    if($wpdb->update($a,['revision'=>$expected[$token]+1,'members_digest'=>hash('sha256',wp_json_encode($emptySource&&$token===$from?['closed','released',$cap]:[$cap,$counts[$token]]))],
      ['group_token'=>$token,'revision'=>$expected[$token]])!==1)return new WP_Error('sharing_transfer_revision_write_failed');
   }
   if($memberId!==null){
    $audit=ABK_Member_Transfer_Audit::recordLocked($source,$actor,$g,$from,$to,$fromRev,$toRev,$fromBefore,$toBefore,array_sum($counts[$from]),array_sum($counts[$to]),$emptySource);
    if(is_wp_error($audit))return $audit;
   }
   if($wpdb->query('COMMIT')===false)return new WP_Error('sharing_allocation_commit_failed');
   $committed=true;
   return ['contract'=>'abk.shared-allocation.transfer.internal.v1','request_id'=>$request,'adults'=>$n,'member_id'=>$memberId,'audit_recorded'=>$memberId!==null,'nights'=>count($days),
    'source_revision'=>$fromRev+1,'target_revision'=>$toRev+1,'source_occupied'=>array_sum($counts[$from]),
    'target_occupied'=>array_sum($counts[$to]),'native_hold_changed'=>$emptySource,'source_released'=>$emptySource,'released_units'=>$emptySource?1:0,'checkout_ready'=>false];
  }finally{if(!$committed)$wpdb->query('ROLLBACK');}
 }

 /** Close an existing shared allocation and its native held nights together.
  * Internal only: caller must verify last-member cancellation or expiry authority.
  * Terminal native rows are retained; a closed allocation retains a tombstone
  * revision/digest. Never release confirmed inventory or change sold counters.
  */
 public static function close(string $token,int $expected_revision,string $target,?array $expected_identity=null):array|WP_Error {
  if(!preg_match('/^[A-Za-z0-9_-]{12,60}$/D',$token)||$expected_revision<1||
     $expected_revision>=2147483647||!in_array($target,['released','expired'],true))
   return new WP_Error('sharing_close_input_invalid');
  global $wpdb;[$a,$m]=self::tables();[$slots,$holds]=abk_inventory_tables();$groups=$wpdb->prefix.'abk_inventory_groups';
  foreach([$a,$m,$slots,$holds,$groups] as $t)
   if(!preg_match('/^[a-zA-Z0-9_]+$/D',$t)||$wpdb->get_var($wpdb->prepare(
    'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s',$t))!=='InnoDB')
    return new WP_Error('sharing_allocation_schema_unavailable');
  if($wpdb->query('START TRANSACTION')===false)return new WP_Error('sharing_allocation_transaction_unavailable');
  $committed=false;
  try{
   $mode=ABK_Member_Split_Schema::lock();if(is_wp_error($mode))return $mode;
   $g=$wpdb->get_row($wpdb->prepare("SELECT * FROM `$groups` WHERE group_token=%s FOR UPDATE",$token),ARRAY_A);
   if(!$g||!preg_match('/^unit:[1-9][0-9]*$/D',$g['resource_key']??'')||(int)$g['quantity']!==1)
    return new WP_Error('sharing_close_native_group_invalid');
   if($expected_identity!==null&&$expected_identity!==['resource_key'=>$g['resource_key'],'checkin'=>$g['checkin'],'checkout'=>$g['checkout']])
    return new WP_Error('sharing_allocation_identity_conflict');
   $start=DateTimeImmutable::createFromFormat('!Y-m-d',$g['checkin']);$end=DateTimeImmutable::createFromFormat('!Y-m-d',$g['checkout']);
   if(!$start||!$end||$start->format('Y-m-d')!==$g['checkin']||$end->format('Y-m-d')!==$g['checkout']||
      $end<=$start||$start->diff($end)->days>60)return new WP_Error('sharing_allocation_native_dates_invalid');
   $nights=[];$states=[];$now=gmdate('Y-m-d H:i:s');
   foreach(new DatePeriod($start,new DateInterval('P1D'),$end) as $d){
    $day=$d->format('Y-m-d');$night=$token.'_'.str_replace('-','',$day);
    $h=$wpdb->get_row($wpdb->prepare("SELECT * FROM `$holds` WHERE hold_token=%s FOR UPDATE",$night),ARRAY_A);
    if(!$h||$h['resource_key']!==$g['resource_key']||$h['slot_date']!==$day||(int)$h['quantity']!==1||
       !in_array($h['state'],['held',$target],true))
     return new WP_Error('sharing_close_native_night_invalid');
    if($target==='expired'&&$h['state']==='held'&&(empty($h['expires_at'])||$h['expires_at']>$now))
     return new WP_Error('sharing_close_not_expired');
    $states[$h['state']]=true;$nights[$day]=$h;
   }
   if(count($states)!==1)return new WP_Error('sharing_close_mixed_native_state');
   $held=isset($states['held']);
   if($held&&$target==='expired'&&(empty($g['expires_at'])||$g['expires_at']>$now))
    return new WP_Error('sharing_close_not_expired');
   $locked=[];
   if($held)foreach($nights as $day=>$h){
    $slot=$wpdb->get_row($wpdb->prepare("SELECT * FROM `$slots` WHERE resource_key=%s AND slot_date=%s FOR UPDATE",$g['resource_key'],$day),ARRAY_A);
    if(!$slot||(int)$slot['held']<1||(int)$slot['sold']<0||
      (int)$slot['capacity']<(int)$slot['held']+(int)$slot['sold'])
     return new WP_Error('sharing_allocation_native_slot_inconsistent');
    $locked[$day]=$slot;
   }
   $prior=$wpdb->get_row($wpdb->prepare("SELECT * FROM `$a` WHERE group_token=%s FOR UPDATE",$token),ARRAY_A);
   if(!$prior||$prior['resource_key']!==$g['resource_key']||$prior['checkin']!==$g['checkin']||
     $prior['checkout']!==$g['checkout'])return new WP_Error('sharing_close_allocation_missing_or_changed');
   $rev=(int)$prior['revision'];
   $digest=hash('sha256',wp_json_encode(['closed',$target,(int)$prior['capacity']]));
   // A repeated close using either the original or returned revision is safe.
   // Physical claims are removed in the same transaction, including historical terminal cleanup.
   $released=ABK_Physical_Unit_Claims::releaseLocked($token);if(is_wp_error($released))return $released;
   $released=ABK_Member_Night_Ledger::releaseLocked($token);if(is_wp_error($released))return $released;
   if(!$held&&$prior['members_digest']===$digest){
    if(!in_array($expected_revision,[$rev,$rev-1],true))return new WP_Error('sharing_allocation_revision_conflict');
    $remaining=$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM `$m` WHERE group_token=%s",$token));
    if($remaining===null||!empty($wpdb->last_error)||(int)$remaining!==0)
     return new WP_Error('sharing_close_terminal_members_inconsistent');
    if($wpdb->query('COMMIT')===false)return new WP_Error('sharing_allocation_commit_failed');
    $committed=true;
    return ['state'=>$target,'revision'=>$rev,'idempotent'=>true,'native_hold_changed'=>false,'checkout_ready'=>false];
   }
   if($rev!==$expected_revision)return new WP_Error('sharing_allocation_revision_conflict');
   if($held)foreach($nights as $day=>$h){
    $slot=$locked[$day];
    if($wpdb->update($slots,['held'=>(int)$slot['held']-1],['id'=>$slot['id']])!==1||
       $wpdb->update($holds,['state'=>$target],['id'=>$h['id'],'state'=>'held'])!==1)
     return new WP_Error('sharing_close_native_write_failed');
   }
   if($wpdb->query($wpdb->prepare("DELETE FROM `$m` WHERE group_token=%s",$token))===false)
    return new WP_Error('sharing_allocation_member_cleanup_failed');
   if($wpdb->update($a,['revision'=>$rev+1,'members_digest'=>$digest],['group_token'=>$token,'revision'=>$rev])!==1)
    return new WP_Error('sharing_allocation_write_failed');
   if($wpdb->query('COMMIT')===false)return new WP_Error('sharing_allocation_commit_failed');
   $committed=true;
   return ['state'=>$target,'revision'=>$rev+1,'idempotent'=>false,'native_hold_changed'=>$held,'checkout_ready'=>false];
  }finally{if(!$committed)$wpdb->query('ROLLBACK');}
 }
}
