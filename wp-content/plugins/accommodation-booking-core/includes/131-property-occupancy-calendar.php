<?php
/** Read-only calendar of recorded shared physical claims; never an availability oracle. */
if(!defined('ABSPATH'))return;
require_once __DIR__.'/132-occupancy-calendar-details.php';
require_once __DIR__.'/133-occupancy-native-bookings.php';
require_once __DIR__.'/135-private-calendar-details.php';
require_once __DIR__.'/137-reassignment-candidates.php';
require_once __DIR__.'/138-reassignment-apply-admin.php';
function abk_occupancy_calendar_days(string $from,string $to):array|WP_Error {
 $a=DateTimeImmutable::createFromFormat('!Y-m-d',$from);$b=DateTimeImmutable::createFromFormat('!Y-m-d',$to);
 if(!$a||!$b||$a->format('Y-m-d')!==$from||$b->format('Y-m-d')!==$to||$b<=$a||$a->diff($b)->days>31)
  return new WP_Error('occupancy_calendar_window_invalid');
 $days=[];foreach(new DatePeriod($a,new DateInterval('P1D'),$b) as $d)$days[]=$d->format('Y-m-d');
 return $days;
}
function abk_occupancy_calendar_project(array $units,array $days,array $claims,int $property,array $private=[]):array|WP_Error {
 $rows=[];$now=gmdate('Y-m-d H:i:s');
 foreach($units as $u){
  $id=$u['physical_id'];$cells=[];
  foreach($days as $day)$cells[$day]=['state'=>$u['state']==='in_service'?'no_recorded_claim':'out_of_service','group'=>null];
  $rows[$id]=['number'=>$u['number'],'unit_id'=>$u['unit_id'],'service'=>$u['state'],'cells'=>$cells];
 }
 $seen=[];
 foreach($claims as $c){
  $id=$c['physical_id']??'';$day=$c['slot_date']??'';
  if(!isset($rows[$id]['cells'][$day])||isset($seen[$id][$day])||(int)($c['property_id']??0)!==$property)
   return new WP_Error('occupancy_calendar_claim_scope_invalid');
  $seen[$id][$day]=true;
  $token=$c['group_token']??'';
  if(isset($private[$token])){
   $p=$private[$token];$b=$p['booking']??null;
   $ok=is_array($b)&&in_array($b['native_state'],['held','confirmed'],true)&&$rows[$id]['service']==='in_service'&&$p['property_id']===$property&&$p['unit_id']===$rows[$id]['unit_id']&&
    ($p['numbers'][$id]??null)===$rows[$id]['number']&&$day>=$b['checkin']&&$day<$b['checkout']&&
    $c['native_resource']==='unit:'.$rows[$id]['unit_id']&&(int)$c['hold_qty']===$b['quantity']&&$c['hold_resource']===$c['native_resource']&&$c['hold_day']===$day&&$c['hold_state']===$b['native_state']&&
    $c['native_start']===$b['checkin']&&$c['native_end']===$b['checkout']&&(int)$c['group_qty']===$b['quantity'];
   $rows[$id]['cells'][$day]=['state'=>$ok?($b['native_state']==='confirmed'?'recorded_private_confirmed':'recorded_private_hold'):'review_required',
    'group'=>$ok?$b['reference']:null];continue;
  }
  $ok=empty($c['private_binding_id'])&&is_string($token)&&preg_match('/^[A-Za-z0-9_-]{12,60}$/D',$token)&&
   (int)$c['unit_id']===$rows[$id]['unit_id']&&$rows[$id]['service']==='in_service'&&
   $c['resource_key']==='unit:'.$rows[$id]['unit_id']&&$c['native_resource']===$c['resource_key']&&
   $c['native_start']===$c['checkin']&&$c['native_end']===$c['checkout']&&
   $day>=$c['checkin']&&$day<$c['checkout']&&(int)$c['group_qty']===1&&
   ($c['group_expiry']??'')>$now&&$c['hold_state']==='held'&&
   ($c['hold_expiry']??'')>$now&&(int)$c['hold_qty']===1&&
   $c['hold_resource']===$c['resource_key']&&$c['hold_day']===$day&&
   isset($c['slot_held'],$c['slot_sold'],$c['slot_capacity'])&&(int)$c['slot_held']>=1&&(int)$c['slot_sold']>=0&&
   (int)$c['slot_held']+(int)$c['slot_sold']<=(int)$c['slot_capacity'];
  $rows[$id]['cells'][$day]=['state'=>$ok?'recorded_shared_hold':'review_required',
   'group'=>$ok?substr(hash('sha256',$token),0,12):null];
 }
 return array_values($rows);
}
function abk_occupancy_calendar_read(int $property,int $unit,string $from,string $to,int $page=1):array|WP_Error {
 $days=abk_occupancy_calendar_days($from,$to);if(is_wp_error($days))return $days;
 if($property<1||$unit<0||!current_user_can('manage_options')||!current_user_can('edit_post',$property))
  return new WP_Error('occupancy_calendar_access_denied');
 $map=abk_entity_map();if(is_wp_error($map))return $map;
 if(get_post_type($property)!==$map['property_post_type']||get_post_status($property)!=='publish')return new WP_Error('occupancy_calendar_property_invalid');
 $meta=get_post_meta($property,'_abk_physical_unit_catalog_v1',false);
 if(!is_array($meta)||count($meta)!==1)return new WP_Error('occupancy_calendar_catalog_unavailable');
 $all=abk_physical_unit_catalog_normalize($meta[0]);if(is_wp_error($all))return $all;
 $all=array_values(array_filter($all,static fn($r)=>($unit===0||$r['unit_id']===$unit)&&current_user_can('edit_post',$r['unit_id'])));
 $total=count($all);$page=max(1,min(80,$page));$units=array_slice($all,($page-1)*25,25);
 // Reuse native property/type validation for every displayed type.
 foreach(array_unique(array_column($units,'unit_id')) as $type){
  $c=abk_physical_unit_catalog_read($property,$type);if(is_wp_error($c))return $c;
  $expected=array_values(array_filter($units,static fn($r)=>$r['unit_id']===$type));
  foreach($expected as $r)if(!in_array($r,$c['units'],true))return new WP_Error('occupancy_calendar_catalog_changed');
 }
 global $wpdb;$t=ABK_Physical_Unit_Claims::table();$a=$wpdb->prefix.'abk_shared_allocations';
 $g=$wpdb->prefix.'abk_inventory_groups';$h=$wpdb->prefix.'abk_inventory_holds';$s=$wpdb->prefix.'abk_inventory_slots';
 foreach([$t,$a,$g,$h,$s] as $table)
  if(!preg_match('/^[A-Za-z0-9_]+$/D',$table)||$wpdb->get_var($wpdb->prepare('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s',$table))!=='InnoDB'||!empty($wpdb->last_error))
   return new WP_Error('occupancy_calendar_schema_unavailable');
 $bindings=$wpdb->prefix.'abk_booking_order_bindings';
 if(!preg_match('/^[A-Za-z0-9_]+$/D',$bindings))return new WP_Error('occupancy_calendar_schema_unavailable');
 $bindingEngine=$wpdb->get_var($wpdb->prepare('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s',$bindings));
 if(!empty($wpdb->last_error)||($bindingEngine!==null&&$bindingEngine!=='InnoDB'))return new WP_Error('occupancy_calendar_schema_unavailable');
 $bindingField=$bindingEngine==='InnoDB'?'b.order_id':'NULL';
 $bindingJoin=$bindingEngine==='InnoDB'?"LEFT JOIN $bindings b ON b.group_token=p.group_token":'';
 $claims=[];
 if($units){
  $ids=array_column($units,'physical_id');$ph=implode(',',array_fill(0,count($ids),'%s'));
  $claims=$wpdb->get_results($wpdb->prepare("SELECT p.*,$bindingField private_binding_id,a.resource_key,a.checkin,a.checkout,a.capacity,g.resource_key native_resource,g.checkin native_start,g.checkout native_end,g.quantity group_qty,g.expires_at group_expiry,h.state hold_state,h.expires_at hold_expiry,h.quantity hold_qty,h.resource_key hold_resource,h.slot_date hold_day,s.held slot_held,s.sold slot_sold,s.capacity slot_capacity FROM $t p LEFT JOIN $a a ON a.group_token=p.group_token LEFT JOIN $g g ON g.group_token=p.group_token $bindingJoin LEFT JOIN $h h ON h.hold_token=CONCAT(p.group_token,'_',REPLACE(p.slot_date,'-','')) LEFT JOIN $s s ON s.resource_key=h.resource_key AND s.slot_date=h.slot_date WHERE p.property_id=%d AND p.slot_date>=%s AND p.slot_date<%s AND p.physical_id IN ($ph) ORDER BY p.physical_id,p.slot_date LIMIT 776",$property,$from,$to,...$ids),ARRAY_A);
  if(!is_array($claims)||!empty($wpdb->last_error)||count($claims)>775)return new WP_Error('occupancy_calendar_read_failed');
 }
 // Bound complete-stay private validation; unresolved claims stay Review.
 $private=[];$attempted=[];$budget=50;
 foreach($claims as $c){
  $token=$c['group_token'];
  if($c['resource_key']!==null||empty($c['private_binding_id'])||isset($attempted[$token]))continue;
  $attempted[$token]=true;
  if($budget--<=0)continue;
  $p=abk_private_calendar_details($token,$property,(int)$c['unit_id']);
  if(!is_wp_error($p))$private[$token]=$p;
 }
 $rows=abk_occupancy_calendar_project($units,$days,$claims,$property,$private);if(is_wp_error($rows))return $rows;
 $details=abk_occupancy_calendar_details_index($rows,$claims,$property,$private);
 if(is_wp_error($details))return $details;
 if(get_post_meta($property,'_abk_physical_unit_catalog_v1',false)!==$meta)return new WP_Error('occupancy_calendar_catalog_changed');
 // Only the selected type: count held shared nights with no numbered claim.
 $unassigned=null;
 if($unit>0){
  $c=abk_physical_unit_catalog_read($property,$unit);if(is_wp_error($c))return $c;
  $rel=$wpdb->prefix.$map['relation_table_suffix'];
  if(!preg_match('/^[A-Za-z0-9_]+$/D',$rel))return new WP_Error('occupancy_calendar_property_invalid');
  $parents=$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $rel WHERE rel_id=%d AND child_object_id=%d",(int)$map['relation_id'],$unit));
  if($parents===null||!empty($wpdb->last_error))return new WP_Error('occupancy_calendar_relation_read_failed');
  if((int)$parents!==1)return ['rows'=>$rows,'details'=>$details,'days'=>$days,'total'=>$total,'page'=>$page,'has_more'=>$page*25<$total,'unassigned_shared_unit_nights'=>null,'availability_verified'=>false];
  $n=$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $a a JOIN $g g ON g.group_token=a.group_token AND g.resource_key=a.resource_key AND g.checkin=a.checkin AND g.checkout=a.checkout JOIN $h h ON h.hold_token=CONCAT(g.group_token,'_',REPLACE(h.slot_date,'-','')) AND h.resource_key=g.resource_key LEFT JOIN $t p ON p.group_token=g.group_token AND p.slot_date=h.slot_date WHERE a.resource_key=%s AND h.slot_date>=%s AND h.slot_date<%s AND h.slot_date>=g.checkin AND h.slot_date<g.checkout AND h.state='held' AND h.expires_at>%s AND g.expires_at>%s AND p.group_token IS NULL",'unit:'.$unit,$from,$to,gmdate('Y-m-d H:i:s'),gmdate('Y-m-d H:i:s')));
  if($n===null||!empty($wpdb->last_error))return new WP_Error('occupancy_calendar_unassigned_read_failed');
  $unassigned=(int)$n;
 }
 return ['rows'=>$rows,'details'=>$details,'days'=>$days,'total'=>$total,'page'=>$page,'has_more'=>$page*25<$total,'unassigned_shared_unit_nights'=>$unassigned,'availability_verified'=>false];
}
function abk_occupancy_calendar_render(array $data,?callable $detailLink=null):void {
 $labels=['no_recorded_claim'=>'No claim','out_of_service'=>'Out of service','recorded_shared_hold'=>'Shared hold','recorded_private_hold'=>'Private hold','recorded_private_confirmed'=>'Private confirmed stock','review_required'=>'Review'];
 echo '<div class="abk-calendar-scroll" tabindex="0" role="region" aria-label="Recorded physical occupancy calendar"><table class="widefat abk-calendar"><thead><tr><th scope="col">Room / cabin</th>';
 foreach($data['days'] as $day)echo '<th scope="col">'.esc_html(substr($day,5)).'</th>';
 echo '</tr></thead><tbody>';
 foreach($data['rows'] as $r){
  echo '<tr data-calendar-row><th scope="row">'.esc_html($r['number']).'<br><span class="description">'.esc_html(get_the_title($r['unit_id'])).'</span></th>';
  foreach($r['cells'] as $c){
   echo '<td class="abk-calendar-'.esc_attr($c['state']).'" data-calendar-state="'.esc_attr($c['state']).'">'.esc_html($labels[$c['state']]);
   if($c['group']){
    $label='Group '.$c['group'];
    echo '<br><small>'.($detailLink?'<a href="'.esc_url($detailLink($c['group'])).'">'.esc_html($label).'</a>':esc_html($label)).'</small>';
   }
   echo '</td>';
  }
  echo '</tr>';
 }
 echo '</tbody></table></div>';
}
function abk_occupancy_calendar_panel(array $scope):void {
 echo '<section class="abk-sim-source"><h2>Property occupancy calendar</h2><p class="description">Recorded shared and private physical claims. No claim does not mean available: unnumbered holds and supplier availability are not covered. Private confirmed stock is not supplier or payment confirmation.</p>';
 $all=isset($_GET['abk_calendar_all'])&&$_GET['abk_calendar_all']==='1';
 $page=isset($_GET['abk_calendar_page'])&&is_string($_GET['abk_calendar_page'])?max(1,absint($_GET['abk_calendar_page'])):1;
 $offset=isset($_GET['abk_calendar_period'])&&is_string($_GET['abk_calendar_period'])?absint($_GET['abk_calendar_period']):0;
 $window=abk_occupancy_calendar_window($scope['checkin'],$scope['checkout'],$offset);
 if(is_wp_error($window)){echo '<p role="status">'.esc_html($window->get_error_code()).'</p></section>';return;}
 $start=new DateTimeImmutable($window['start']);$end=new DateTimeImmutable($window['end']);
 abk_native_occupancy_panel($scope,$window);
 $data=abk_occupancy_calendar_read($scope['property_id'],$all?0:$scope['unit_id'],$start->format('Y-m-d'),$end->format('Y-m-d'),$page);
 $base=['page'=>'abk-sharing-simulator','abk_rate'=>$scope['rate_id'],'abk_start'=>$scope['checkin'],'abk_end'=>$scope['checkout']];
  $link=static fn($n,$all,$period=null,$ref=null)=>add_query_arg($base+['abk_calendar_page'=>$n,'abk_calendar_all'=>$all?'1':'0','abk_calendar_period'=>$period??$window['period']]+($ref===null?[]:['abk_calendar_group'=>$ref]),admin_url('tools.php'));
 if($window['period']>0)echo '<a class="button" href="'.esc_url($link($page,$all,$window['period']-1)).'">Previous dates</a> ';
 if($window['has_next'])echo '<a class="button" href="'.esc_url($link($page,$all,$window['period']+1)).'">Next dates</a> ';
 echo '<p><a class="button" href="'.esc_url($link(1,!$all)).'">'.esc_html($all?'Selected unit type':'All accessible unit types').'</a></p>';
 if(is_wp_error($data)){echo '<p role="status">'.esc_html($data->get_error_code()).'</p></section>';return;}
 echo '<p class="description">'.esc_html($start->format('Y-m-d').' – '.$end->format('Y-m-d').' (checkout excluded) · '.$data['total'].' catalog units').'</p>';
 if($data['unassigned_shared_unit_nights']!==null)echo '<p>'.esc_html('Selected type: '.$data['unassigned_shared_unit_nights'].' held shared unit-nights without a numbered claim in this window.').'</p>';
 if(!$data['rows'])echo '<p>No catalog rows on this page.</p>';else abk_occupancy_calendar_render($data,static fn($ref)=>$link($page,$all,null,$ref));
 $ref=$_GET['abk_calendar_group']??null;
 if(is_string($ref)&&preg_match('/^[a-f0-9]{12}$/D',$ref)){
  $detail=abk_occupancy_calendar_group_details($data,$ref);
  abk_occupancy_calendar_details_render($detail,$data,$ref);
  if(!is_wp_error($detail))abk_reassignment_candidates_render(abk_reassignment_candidates($data,$ref),$base+['abk_calendar_page'=>$page,'abk_calendar_all'=>$all?'1':'0','abk_calendar_period'=>$window['period'],'abk_calendar_group'=>$ref]);
 }
 if($data['page']>1)echo '<a class="button" href="'.esc_url($link($data['page']-1,$all)).'">Previous rooms</a> ';
 if($data['has_more'])echo '<a class="button" href="'.esc_url($link($data['page']+1,$all)).'">Next rooms</a>';
 echo '</section>';
}
