<?php
/** Exact private numbered assignment projection, no commercial or payment authority. */
if(!defined('ABSPATH'))return;
function abk_private_calendar_details(string $token,int $property,int $unit,bool $includeHistory=false):array|WP_Error {
 if(!preg_match('/^[A-Za-z0-9_-]{12,60}$/D',$token)||$property<1||$unit<1||!current_user_can('manage_options')||
    !current_user_can('edit_post',$property)||!current_user_can('edit_post',$unit))
  return new WP_Error('private_calendar_access_denied');
 if(ABK_Physical_Unit_Claims::multiSchema()!==true)return new WP_Error('private_calendar_schema_unavailable');
 $catalog=abk_physical_unit_catalog_read($property,$unit);if(is_wp_error($catalog))return $catalog;
 global $wpdb;$map=abk_entity_map();if(is_wp_error($map))return $map;
 $rel=$wpdb->prefix.$map['relation_table_suffix'];
 if(!preg_match('/^[A-Za-z0-9_]+$/D',$rel))return new WP_Error('private_calendar_relation_invalid');
 $parents=$wpdb->get_col($wpdb->prepare("SELECT parent_object_id FROM $rel WHERE rel_id=%d AND child_object_id=%d LIMIT 2",(int)$map['relation_id'],$unit));
 if(!is_array($parents)||!empty($wpdb->last_error)||count($parents)!==1||(int)$parents[0]!==$property)return new WP_Error('private_calendar_relation_invalid');
 $t=ABK_Physical_Unit_Claims::table();$g=$wpdb->prefix.'abk_inventory_groups';$a=$wpdb->prefix.'abk_shared_allocations';
 $b=$wpdb->prefix.'abk_booking_order_bindings';$h=$wpdb->prefix.'abk_inventory_holds';$s=$wpdb->prefix.'abk_inventory_slots';
 foreach([$t,$g,$a,$b,$h,$s] as $table)
  if(!preg_match('/^[A-Za-z0-9_]+$/D',$table)||$wpdb->get_var($wpdb->prepare('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s',$table))!=='InnoDB'||!empty($wpdb->last_error))
   return new WP_Error('private_calendar_schema_unavailable');
 $query=$wpdb->prepare("SELECT g.*,a.group_token shared_token,b.order_id,b.resource_key binding_resource FROM $g g LEFT JOIN $a a ON a.group_token=g.group_token LEFT JOIN $b b ON b.group_token=g.group_token WHERE g.group_token=%s",$token);
 $native=$wpdb->get_row($query,ARRAY_A);
 if(!$native||!empty($wpdb->last_error)||$native['resource_key']!=='unit:'.$unit||isset($native['shared_token'])||!isset($native['order_id']))
  return new WP_Error('private_calendar_binding_invalid');
 $start=DateTimeImmutable::createFromFormat('!Y-m-d',$native['checkin']);$end=DateTimeImmutable::createFromFormat('!Y-m-d',$native['checkout']);
 if(!$start||!$end||$start->format('Y-m-d')!==$native['checkin']||$end->format('Y-m-d')!==$native['checkout']||$end<=$start||$start->diff($end)->days>60)
  return new WP_Error('private_calendar_dates_invalid');
 $dates=[];$keys=[];
 foreach(new DatePeriod($start,new DateInterval('P1D'),$end) as $d){$dates[]=$d->format('Y-m-d');$keys[]=$token.'_'.$d->format('Ymd');}
 $ph=implode(',',array_fill(0,count($keys),'%s'));
 $nightQuery=$wpdb->prepare("SELECT h.*,s.held slot_held,s.sold slot_sold,s.capacity slot_capacity FROM $h h LEFT JOIN $s s ON s.resource_key=h.resource_key AND s.slot_date=h.slot_date WHERE h.hold_token IN ($ph) ORDER BY h.slot_date",...$keys);
 $nights=$wpdb->get_results($nightQuery,ARRAY_A);
 if(!is_array($nights)||!empty($wpdb->last_error))return new WP_Error('private_calendar_nights_unavailable');
 $booking=abk_native_occupancy_booking($native,$nights);
 if(is_wp_error($booking)||$booking['kind']!=='private_order_bound'||!in_array($booking['native_state'],['held','confirmed'],true))return new WP_Error('private_calendar_native_state_invalid');
 $sequence=ABK_Physical_Reassignment::sequence($token);
 $claimQuery=$wpdb->prepare("SELECT * FROM $t WHERE group_token=%s ORDER BY physical_id,slot_date LIMIT 5941",$token);
 $claims=$wpdb->get_results($claimQuery,ARRAY_A);
 if(!is_array($claims)||!empty($wpdb->last_error)||count($claims)!==$booking['quantity']*count($dates))
  return new WP_Error('private_calendar_claims_incomplete');
 $eligible=[];foreach($catalog['units'] as $r)if($r['state']==='in_service')$eligible[$r['physical_id']]=$r['number'];
 $assigned=[];
 foreach($claims as $c){
  $id=$c['physical_id'];$day=$c['slot_date'];
  if((int)$c['property_id']!==$property||(int)$c['unit_id']!==$unit||!isset($eligible[$id])||
     !in_array($day,$dates,true)||isset($assigned[$id][$day]))return new WP_Error('private_calendar_claim_scope_invalid');
  $assigned[$id][$day]=true;
 }
 if(count($assigned)!==$booking['quantity'])return new WP_Error('private_calendar_claims_incomplete');
 foreach($assigned as $days)if(count($days)!==count($dates))return new WP_Error('private_calendar_claims_incomplete');
 // Repeat the evidence reads; this is a read-only observation, not a locking snapshot.
 $again=$wpdb->get_row($query,ARRAY_A);if($again!==$native||!empty($wpdb->last_error))return new WP_Error('private_calendar_changed_refresh');
 $again=$wpdb->get_results($nightQuery,ARRAY_A);if($again!==$nights||!empty($wpdb->last_error))return new WP_Error('private_calendar_changed_refresh');
 $again=$wpdb->get_results($claimQuery,ARRAY_A);if($again!==$claims||!empty($wpdb->last_error)||abk_physical_unit_catalog_read($property,$unit)!==$catalog)return new WP_Error('private_calendar_changed_refresh');
 $numbers=[];foreach($assigned as $id=>$_)$numbers[$id]=$eligible[$id];
 $sequenceAfter=ABK_Physical_Reassignment::sequence($token);
 if(is_int($sequence)&&$sequenceAfter!==$sequence)return new WP_Error('private_calendar_changed_refresh');
 $booking['assignment_sequence']=is_int($sequence)&&$sequenceAfter===$sequence?$sequence:null;
 $booking['physical_assignment_verified']=true;
 return ['booking'=>$booking,'numbers'=>$numbers,'property_id'=>$property,'unit_id'=>$unit,'snapshot_only'=>true,'history'=>($includeHistory&&$booking['order']?ABK_Physical_Reassignment::history($token,['property_id'=>$property,'unit_id'=>$unit,'checkin'=>$booking['checkin'],'checkout'=>$booking['checkout']],$booking['order']['id']):null)];
}
function abk_private_calendar_render(array $detail):void {
 $b=$detail['booking'];echo '<section class="abk-workspace-record"><h3>Selected private booking</h3>';
 echo '<p>'.esc_html(get_the_title($detail['property_id']).' · '.get_the_title($detail['unit_id'])).'</p>';
 echo '<p>'.esc_html(implode(' · ',array_values($detail['numbers']))).'</p>';
 echo '<p>'.esc_html($b['checkin'].' — '.$b['checkout'].' · '.$b['quantity'].' units · Native '.$b['native_state']).'</p>';
 if($b['order']){$o=$b['order'];echo '<p>Original Woo order <a href="'.esc_url($o['url']).'">#'.(int)$o['id'].'</a> · '.esc_html($o['status']).' · '.esc_html($o['paid']?'Marked paid':'Not marked paid').'</p>';}
 else echo '<p>Order details unavailable or not permitted.</p>';
 abk_physical_history_render($detail['history']??null,$detail['property_id'],$detail['unit_id']);
 echo '<p class="description">Recorded native stock and physical assignment only; no supplier confirmation or individual passenger allocation inferred.</p></section>';
}
