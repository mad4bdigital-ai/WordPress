<?php
/** Internal assignment to an existing, order-bound native private reservation.
 * Does not establish commercial authority, confirm or charge an order. */
if(!defined('ABSPATH'))return;
require_once __DIR__.'/130-physical-unit-claims.php';
require_once __DIR__.'/136-physical-reassignment.php';
function abk_private_physical_assign(string $token,int $order,int $property,int $unit,array $physical,?array $expected=null,?int $expectedSequence=null,?array $expectedStay=null):array|WP_Error {
 if(!preg_match('/^[A-Za-z0-9_-]{12,60}$/D',$token)||min($order,$property,$unit)<1||
    !array_is_list($physical)||!$physical||count($physical)>99||!current_user_can('edit_shop_order',$order))
  return new WP_Error('private_physical_input_invalid');
 foreach($physical as $id)if(!is_string($id)||!preg_match('/^[a-f0-9]{32}$/D',$id))return new WP_Error('private_physical_input_invalid');
 if(count(array_unique($physical))!==count($physical))return new WP_Error('private_physical_duplicate');
 sort($physical,SORT_STRING);
 if($expected===null&&$expectedSequence!==null)return new WP_Error('physical_reassignment_invalid');
 if($expected!==null){$expected=ABK_Physical_Reassignment::ids($expected);if($expected===null||count($expected)!==count($physical)||$expected===$physical)return new WP_Error('physical_reassignment_invalid');}
 if(ABK_Physical_Unit_Claims::multiSchema()!==true)return new WP_Error('private_physical_schema_unavailable');
 if(!function_exists('wc_get_order')||!function_exists('abk_physical_unit_catalog_read'))return new WP_Error('private_physical_provider_unavailable');
 $o=wc_get_order($order);
 if(!$o||!method_exists($o,'get_id')||(int)$o->get_id()!==$order)return new WP_Error('private_physical_order_missing');
 $catalog=abk_physical_unit_catalog_read($property,$unit);if(is_wp_error($catalog))return $catalog;
 $eligible=array_column(array_filter($catalog['units'],static fn($u)=>$u['state']==='in_service'),'physical_id');
 if(array_diff($physical,$eligible))return new WP_Error('private_physical_unit_not_in_service');
 global $wpdb;$map=abk_entity_map();if(is_wp_error($map))return $map;
 $rel=$wpdb->prefix.$map['relation_table_suffix'];
 if(!preg_match('/^[A-Za-z0-9_]+$/D',$rel))return new WP_Error('private_physical_relation_invalid');
 $parents=$wpdb->get_col($wpdb->prepare("SELECT parent_object_id FROM $rel WHERE rel_id=%d AND child_object_id=%d LIMIT 2",(int)$map['relation_id'],$unit));
 if(!is_array($parents)||!empty($wpdb->last_error)||count($parents)!==1||(int)$parents[0]!==$property)return new WP_Error('private_physical_relation_invalid');
 $t=ABK_Physical_Unit_Claims::table();[$s,$h]=abk_inventory_tables();
 $g=$wpdb->prefix.'abk_inventory_groups';$a=$wpdb->prefix.'abk_shared_allocations';$m=$wpdb->prefix.'abk_shared_member_nights';$b=$wpdb->prefix.'abk_booking_order_bindings';
 foreach([$t,$s,$h,$g,$a,$m,$b] as $table)
  if(!preg_match('/^[A-Za-z0-9_]+$/D',$table)||$wpdb->get_var($wpdb->prepare('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s',$table))!=='InnoDB'||!empty($wpdb->last_error))return new WP_Error('private_physical_schema_unavailable');
 if($wpdb->query('START TRANSACTION')===false)return new WP_Error('private_physical_transaction_unavailable');
 $committed=false;
 try{
  $native=abk_inventory_lock_native_group($token);
  if(is_wp_error($native)||!$native||$native['resource_key']!=='unit:'.$unit||(int)$native['quantity']!==count($physical))return new WP_Error('private_physical_group_mismatch');
  if($expectedStay!==null&&($expectedStay['checkin']!==$native['checkin']||$expectedStay['checkout']!==$native['checkout']))return new WP_Error('reassignment_apply_stay_changed');
  $shared=abk_inventory_shared_record_locked($token);
  if(is_wp_error($shared)||$shared)return new WP_Error('private_physical_shared_conflict');
  $binding=$wpdb->get_row($wpdb->prepare("SELECT * FROM `$b` WHERE group_token=%s FOR UPDATE",$token),ARRAY_A);
  if(!$binding||!empty($wpdb->last_error)||(int)$binding['order_id']!==$order||$binding['resource_key']!==$native['resource_key'])return new WP_Error('private_physical_binding_mismatch');
  $start=DateTimeImmutable::createFromFormat('!Y-m-d',$native['checkin']);$end=DateTimeImmutable::createFromFormat('!Y-m-d',$native['checkout']);
  if(!$start||!$end||$start->format('Y-m-d')!==$native['checkin']||$end->format('Y-m-d')!==$native['checkout']||$end<=$start||$start->diff($end)->days>60)return new WP_Error('private_physical_dates_invalid');
  $days=[];$states=[];$now=gmdate('Y-m-d H:i:s');$qty=count($physical);
  foreach(new DatePeriod($start,new DateInterval('P1D'),$end) as $d)$days[]=$d->format('Y-m-d');
  foreach($days as $day){
   $n=$wpdb->get_row($wpdb->prepare("SELECT * FROM `$h` WHERE hold_token=%s FOR UPDATE",$token.'_'.str_replace('-','',$day)),ARRAY_A);
   if(!$n||!empty($wpdb->last_error)||$n['resource_key']!==$native['resource_key']||$n['slot_date']!==$day||(int)$n['quantity']!==$qty||
      !in_array($n['state'],['held','confirmed'],true)||($n['state']==='held'&&(($n['expires_at']??'')<=$now||($native['expires_at']??'')<=$now)))return new WP_Error('private_physical_night_invalid');
   $states[$n['state']]=true;
  }
  if(count($states)!==1)return new WP_Error('private_physical_mixed_state');
  $state=array_key_first($states);
  if($expectedStay!==null&&$expectedStay['state']!==$state)return new WP_Error('reassignment_apply_state_changed');
  foreach($days as $day){
   $slot=$wpdb->get_row($wpdb->prepare("SELECT * FROM `$s` WHERE resource_key=%s AND slot_date=%s FOR UPDATE",$native['resource_key'],$day),ARRAY_A);
   if(!$slot||!empty($wpdb->last_error)||(int)$slot['held']<0||(int)$slot['sold']<0||(int)$slot['capacity']<(int)$slot['held']+(int)$slot['sold']||
      (int)$slot[$state==='held'?'held':'sold']<$qty)return new WP_Error('private_physical_stock_invalid');
  }
  if($expected!==null){
   $changed=ABK_Physical_Reassignment::replaceLocked($token,$property,$unit,$days,$expected,$physical,$state,$order,$expectedSequence);
   if(is_wp_error($changed))return $changed;
  }else{
  $n=$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM `$t` WHERE group_token=%s",$token));
  if($n===null||!empty($wpdb->last_error)||(int)$n!==0)return new WP_Error('private_physical_already_assigned_or_unreadable');
  foreach($physical as $id)foreach($days as $day)
   if($wpdb->insert($t,['property_id'=>$property,'physical_id'=>$id,'slot_date'=>$day,'group_token'=>$token,'unit_id'=>$unit])!==1)return new WP_Error('physical_claim_overlap_or_write_failed');
  }
  if(abk_physical_unit_catalog_read($property,$unit)!==$catalog)return new WP_Error('physical_claim_catalog_changed');
  if($wpdb->query('COMMIT')===false)return new WP_Error('private_physical_commit_failed');
  $committed=true;
  return ['contract'=>'abk.private-physical.internal.v1','units'=>$qty,'nights'=>count($days),'native_state'=>$state,'native_hold_changed'=>false,'reassigned'=>$expected!==null,'audit_recorded'=>$expected!==null,'assignment_sequence'=>$changed['assignment_sequence']??null,'checkout_ready'=>false];
 }finally{if(!$committed)$wpdb->query('ROLLBACK');}
}
