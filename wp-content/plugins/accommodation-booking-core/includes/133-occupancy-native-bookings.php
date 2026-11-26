<?php
/** Native type-level reservation list. Never infer numbered room assignments. */
if(!defined('ABSPATH'))return;
function abk_native_occupancy_booking(array $g,array $nights):array|WP_Error {
 $a=DateTimeImmutable::createFromFormat('!Y-m-d',$g['checkin']);$b=DateTimeImmutable::createFromFormat('!Y-m-d',$g['checkout']);
 $token=$g['group_token'];$qty=(int)$g['quantity'];
 if(!$a||!$b||$a->format('Y-m-d')!==$g['checkin']||$b->format('Y-m-d')!==$g['checkout']||$b<=$a||$a->diff($b)->days>60||
  !preg_match('/^[A-Za-z0-9_-]{12,60}$/D',$token)||$qty<1||$qty>99)return new WP_Error('native_occupancy_identity_invalid');
 $days=[];foreach(new DatePeriod($a,new DateInterval('P1D'),$b) as $d)$days[]=$d->format('Y-m-d');
 $state='review_required';$states=[];$valid=count($nights)===count($days);$now=gmdate('Y-m-d H:i:s');
 foreach($nights as $i=>$n){
  $day=$days[$i]??null;$st=$n['state'];
  $states[$st]=true;
  if($day===null||$n['slot_date']!==$day||$n['hold_token']!==$token.'_'.str_replace('-','',$day)||
     $n['resource_key']!==$g['resource_key']||(int)$n['quantity']!==$qty)$valid=false;
  if(in_array($st,['held','confirmed'],true)){
   if(!isset($n['slot_held'],$n['slot_sold'],$n['slot_capacity'])||(int)$n['slot_held']<0||(int)$n['slot_sold']<0||
      (int)$n['slot_held']+(int)$n['slot_sold']>(int)$n['slot_capacity']||
      (int)$n[$st==='held'?'slot_held':'slot_sold']<$qty)$valid=false;
   if($st==='held'&&(($n['expires_at']??'')<=$now||($g['expires_at']??'')<=$now))$valid=false;
  }
 }
 if($valid&&count($states)===1&&in_array(array_key_first($states),['held','confirmed','released','expired'],true))$state=array_key_first($states);
 $shared=isset($g['shared_token']);$bound=isset($g['order_id']);
 $kind=$shared?($bound?'binding_conflict':'shared'):($bound?'private_order_bound':'unclassified');
 if(($bound&&((int)$g['order_id']<1||$g['binding_resource']!==$g['resource_key']))||($shared&&$bound))$state='review_required';
 if($shared&&$state==='confirmed')$state='review_required';
 $out=['reference'=>substr(hash('sha256',$token),0,12),'kind'=>$kind,'native_state'=>$state,
  'checkin'=>$g['checkin'],'checkout'=>$g['checkout'],'quantity'=>$qty,'order'=>null,'physical_assignment_verified'=>false];
 // Payment status is an observation from Woo, not a confirmation decision.
 if($kind==='private_order_bound'&&$state!=='review_required'&&function_exists('wc_get_order')&&current_user_can('edit_shop_order',(int)$g['order_id'])){
  $o=wc_get_order((int)$g['order_id']);
  if($o&&method_exists($o,'get_id')&&(int)$o->get_id()===(int)$g['order_id'])
   $out['order']=['id'=>(int)$o->get_id(),'status'=>$o->get_status(),'paid'=>$o->is_paid(),'url'=>method_exists($o,'get_edit_order_url')?$o->get_edit_order_url():''];
 }
 return $out;
}
function abk_native_occupancy_read(int $property,int $unit,string $from,string $to,int $page=1):array|WP_Error {
 $days=abk_occupancy_calendar_days($from,$to);if(is_wp_error($days))return $days;
 if($property<1||$unit<1||!current_user_can('manage_options')||!current_user_can('edit_post',$property)||!current_user_can('edit_post',$unit))
  return new WP_Error('native_occupancy_access_denied');
 $map=abk_entity_map();if(is_wp_error($map))return $map;
 if(get_post_type($property)!==$map['property_post_type']||get_post_status($property)!=='publish'||get_post_type($unit)!==$map['unit_post_type']||get_post_status($unit)!=='publish')
  return new WP_Error('native_occupancy_entity_invalid');
 global $wpdb;$rel=$wpdb->prefix.$map['relation_table_suffix'];
 if(!preg_match('/^[A-Za-z0-9_]+$/D',$rel))return new WP_Error('native_occupancy_entity_invalid');
 $parents=$wpdb->get_col($wpdb->prepare("SELECT parent_object_id FROM $rel WHERE rel_id=%d AND child_object_id=%d LIMIT 2",(int)$map['relation_id'],$unit));
 if(!is_array($parents)||!empty($wpdb->last_error)||count($parents)!==1||(int)$parents[0]!==$property)
  return new WP_Error('native_occupancy_property_ambiguous');
 $g=$wpdb->prefix.'abk_inventory_groups';$h=$wpdb->prefix.'abk_inventory_holds';$s=$wpdb->prefix.'abk_inventory_slots';
 $a=$wpdb->prefix.'abk_shared_allocations';$b=$wpdb->prefix.'abk_booking_order_bindings';
 foreach([$g,$h,$s,$a,$b] as $t)
  if(!preg_match('/^[A-Za-z0-9_]+$/D',$t)||$wpdb->get_var($wpdb->prepare('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s',$t))!=='InnoDB'||!empty($wpdb->last_error))
   return new WP_Error('native_occupancy_schema_unavailable');
 $page=max(1,min(10000,$page));
 $rows=$wpdb->get_results($wpdb->prepare("SELECT g.*,a.group_token shared_token,b.order_id,b.resource_key binding_resource FROM $g g LEFT JOIN $a a ON a.group_token=g.group_token LEFT JOIN $b b ON b.group_token=g.group_token WHERE g.resource_key=%s AND g.checkin<%s AND g.checkout>%s ORDER BY g.checkin,g.group_token LIMIT 26 OFFSET %d",'unit:'.$unit,$to,$from,($page-1)*25),ARRAY_A);
 if(!is_array($rows)||!empty($wpdb->last_error))return new WP_Error('native_occupancy_read_failed');
 $out=[];
 foreach(array_slice($rows,0,25) as $r){
  $start=DateTimeImmutable::createFromFormat('!Y-m-d',$r['checkin']);$end=DateTimeImmutable::createFromFormat('!Y-m-d',$r['checkout']);
  if(!$start||!$end||$start->format('Y-m-d')!==$r['checkin']||$end->format('Y-m-d')!==$r['checkout']||$end<=$start||$start->diff($end)->days>60)return new WP_Error('native_occupancy_dates_invalid');
  $keys=[];foreach(new DatePeriod($start,new DateInterval('P1D'),$end) as $d)$keys[]=$r['group_token'].'_'.$d->format('Ymd');
  $ph=implode(',',array_fill(0,count($keys),'%s'));
  $n=$wpdb->get_results($wpdb->prepare("SELECT h.*,s.held slot_held,s.sold slot_sold,s.capacity slot_capacity FROM $h h LEFT JOIN $s s ON s.resource_key=h.resource_key AND s.slot_date=h.slot_date WHERE h.hold_token IN ($ph) ORDER BY h.slot_date",...$keys),ARRAY_A);
  if(!is_array($n)||!empty($wpdb->last_error))return new WP_Error('native_occupancy_nights_unavailable');
  $row=abk_native_occupancy_booking($r,$n);if(is_wp_error($row))return $row;$out[]=$row;
 }
 return ['rows'=>$out,'page'=>$page,'has_more'=>count($rows)>25,'availability_verified'=>false];
}
function abk_native_occupancy_panel(array $scope,array $window):void {
 echo '<section class="abk-workspace-record"><h3>Native bookings — selected unit type</h3><p class="description">Private order-bound, shared and unclassified reservation groups. Native confirmed stock is not proof of supplier confirmation or payment. No numbered assignment inferred.</p>';
 $page=isset($_GET['abk_native_page'])&&is_string($_GET['abk_native_page'])?absint($_GET['abk_native_page']):1;
 $data=abk_native_occupancy_read($scope['property_id'],$scope['unit_id'],$window['start'],$window['end'],$page);
 if(is_wp_error($data)){echo '<p role="status">'.esc_html($data->get_error_code()).'</p></section>';return;}
 echo '<div class="abk-calendar-scroll"><table class="widefat"><thead><tr><th>Group</th><th>Booking type</th><th>Native state</th><th>Stay</th><th>Units</th><th>Linked order</th></tr></thead><tbody>';
 foreach($data['rows'] as $r){
  echo '<tr><td>'.esc_html($r['reference']).'</td><td>'.esc_html($r['kind']).'</td><td>'.esc_html($r['native_state']).'</td><td>'.esc_html($r['checkin'].' — '.$r['checkout']).'</td><td>'.(int)$r['quantity'].'</td><td>';
  if($r['order']){ $o=$r['order'];echo '<a href="'.esc_url($o['url']).'">#'.(int)$o['id'].'</a> · '.esc_html($o['status']).' · '.esc_html($o['paid']?'Marked paid':'Not marked paid');}
  else echo '—';
  echo '</td></tr>';
 }
 echo '</tbody></table></div>';
 if(!$data['rows'])echo '<p>No native groups on this page.</p>';
 $base=['page'=>'abk-sharing-simulator','abk_rate'=>$scope['rate_id'],'abk_start'=>$scope['checkin'],'abk_end'=>$scope['checkout'],'abk_calendar_period'=>$window['period']];
 $link=static fn($n)=>add_query_arg($base+['abk_native_page'=>$n],admin_url('tools.php'));
 if($data['page']>1)echo '<a class="button" href="'.esc_url($link($data['page']-1)).'">Previous bookings</a> ';
 if($data['has_more'])echo '<a class="button" href="'.esc_url($link($data['page']+1)).'">Next bookings</a>';
 echo '</section>';
}
