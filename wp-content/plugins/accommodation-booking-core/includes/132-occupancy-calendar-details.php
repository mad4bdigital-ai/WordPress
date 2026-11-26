<?php
/** Exact current page, permission-scoped group drilldown. Read only. */
if(!defined('ABSPATH'))return;
require_once __DIR__.'/139-member-allocation-projection.php';
require_once __DIR__.'/143-member-matching-preview.php';
require_once __DIR__.'/145-member-transfer-history.php';
function abk_occupancy_calendar_window(string $from,string $to,int $period):array|WP_Error {
 $a=DateTimeImmutable::createFromFormat('!Y-m-d',$from);$b=DateTimeImmutable::createFromFormat('!Y-m-d',$to);
 if(!$a||!$b||$a->format('Y-m-d')!==$from||$b->format('Y-m-d')!==$to||$b<=$a||$a->diff($b)->days>365||$period<0)
  return new WP_Error('occupancy_calendar_window_invalid');
 $last=intdiv($a->diff($b)->days-1,31);$period=min($period,$last);
 $start=$a->modify('+'.($period*31).' days');$end=min($b,$start->modify('+31 days'));
 return ['start'=>$start->format('Y-m-d'),'end'=>$end->format('Y-m-d'),'period'=>$period,'has_next'=>$period<$last];
}
function abk_occupancy_calendar_details_index(array $rows,array $claims,int $property,array $private=[]):array|WP_Error {
 $visible=[];
 foreach($rows as $row)foreach($row['cells'] as $cell)if($cell['group']){
  $ref=$cell['group'];
  $visible[$ref][$row['number']]=true;
 }
 $out=[];
 foreach($claims as $c){
  $token=$c['group_token']??'';
  if(!is_string($token)||!preg_match('/^[A-Za-z0-9_-]{12,60}$/D',$token))continue;
  $ref=substr(hash('sha256',$token),0,12);
  if(!isset($visible[$ref]))continue;
  $scope=['property_id'=>$property,'unit_id'=>(int)$c['unit_id'],'checkin'=>$c['checkin'],'checkout'=>$c['checkout'],'capacity'=>(int)$c['capacity']];
  if(isset($private[$token])){
   $entry=['token'=>$token,'kind'=>'private','property_id'=>$property,'unit_id'=>(int)$c['unit_id'],'numbers'=>$private[$token]['numbers'],'booking'=>$private[$token]['booking']];
  }else{
   if(count($visible[$ref])!==1)return new WP_Error('occupancy_calendar_group_reference_conflict');
   $entry=['token'=>$token,'scope'=>$scope,'number'=>array_key_first($visible[$ref])];
   $entry['number']=(string)$entry['number'];
  }
  if(isset($out[$ref])&&$out[$ref]!==$entry)return new WP_Error('occupancy_calendar_group_reference_conflict');
  $out[$ref]=$entry;
 }
 return $out;
}
function abk_occupancy_calendar_group_details(array $data,string $ref):array|WP_Error {
 // The index is server-internal, rebuilt by calendar read for this page.
 $entry=$data['details'][$ref]??null;
 if(!is_array($entry)||!preg_match('/^[a-f0-9]{12}$/D',$ref))return new WP_Error('occupancy_calendar_group_not_visible');
 if(($entry['kind']??null)==='private'){
  $fresh=abk_private_calendar_details($entry['token'],$entry['property_id'],$entry['unit_id'],true);
  if(is_wp_error($fresh)||$fresh['numbers']!==$entry['numbers']||$fresh['booking']!==$entry['booking'])return new WP_Error('occupancy_calendar_group_changed_refresh');
  return ['private'=>$fresh];
 }
 $scope=$entry['scope'];$token=$entry['token'];
 $groups=abk_sharing_groups_read($scope,1,$token);
 if(is_wp_error($groups))return $groups;
 $g=$groups['groups'][0]??null;
 if(count($groups['groups'])!==1||$g['reference']!==$ref||$g['state']!=='recorded_active_hold'||
    ($g['physical_assignment']['state']??null)!=='recorded_assignment'||($g['physical_assignment']['number']??null)!==$entry['number'])
  return new WP_Error('occupancy_calendar_group_changed_refresh');
 return ['group'=>$g,'scope'=>$scope,'history'=>ABK_Physical_Reassignment::history($token,$scope,null)];
}
function abk_occupancy_calendar_member_scope(array $q,array $scope,int $count,bool $allowPartial=false):array|WP_Error {
 $rate=$q['preview']['rate_id']??null;
 if(!is_int($rate)||$rate<1||!current_user_can('edit_post',$rate))return new WP_Error('occupancy_calendar_rate_unavailable');
 $row=abk_sharing_workspace_member($q,$scope+['rate_id'=>$rate]);
 if(is_wp_error($row)||$count<1||($allowPartial?$row['declared_adults']<$count:$row['declared_adults']!==$count))return new WP_Error('occupancy_calendar_member_scope_changed');
 return $row;
}
function abk_occupancy_calendar_details_render($detail,?array $calendar=null,?string $ref=null):void {
 if(is_array($detail)&&isset($detail['private'])){abk_private_calendar_render($detail['private']);return;}
 echo '<section class="abk-workspace-record"><h3>Selected calendar group</h3>';
 if(is_wp_error($detail)){echo '<p role="status">'.esc_html($detail->get_error_code()).'</p></section>';return;}
 $g=$detail['group'];$scope=$detail['scope'];
 echo '<p><strong>'.esc_html(get_the_title($scope['property_id'])).' · '.esc_html(get_the_title($scope['unit_id'])).' · '.esc_html($g['physical_assignment']['number']).'</strong></p>';
 echo '<p>'.esc_html($scope['checkin'].' — '.$scope['checkout'].' · Group '.$g['reference'].' · '.$g['occupied_places'].'/'.$g['capacity'].' recorded places').'</p>';
 echo '<p class="description">Original request sources only; names are declarations, advance orders are not individual commercial bindings.</p>';
 $sources=[];
 foreach($g['members'] as $id=>$count){
  echo '<p><strong>Request #'.(int)$id.'</strong> · '.(int)$count.' recorded places in this group</p>';
  if(!class_exists('Commerce\Composition\RequestSharingProjection')){echo '<p>Original source provider unavailable.</p>';continue;}
  $q=\Commerce\Composition\RequestSharingProjection::read($id);
  if(is_wp_error($q)){echo '<p>Original request details unavailable.</p>';continue;}
  $row=abk_occupancy_calendar_member_scope($q,$scope,$count,true);
  if(is_wp_error($row)){echo '<p>Original request requires review.</p>';continue;}
  foreach(['tour_id','tour_rate_id'] as $key){
   echo '<p><a href="'.esc_url(get_edit_post_link($row[$key],'raw')).'">'.esc_html(get_the_title($row[$key])).'</a></p>';
  }
  $roster=abk_sharing_travelers_read($row);
  if(!is_wp_error($roster))$sources[$id]=['row'=>$row,'roster'=>$roster];
  // Never display the original full party as occupants of this particular room.
  if($row['declared_adults']===$count){
   echo '<p class="description">Original request declarations (not individual assignment proof).</p><div class="abk-sim-places">';abk_sharing_traveler_cards($row,$roster);echo '</div>';
  }else echo '<p class="description">'.esc_html('Original request: '.$row['declared_adults'].' travelers. This group records '.$count.' places; see verified member references below.').'</p>';
  if(!is_wp_error($roster))abk_member_transfer_history_render(abk_member_transfer_history($row,$scope,$roster));
  $orders=abk_sharing_workspace_orders($row);
  foreach($orders['tour_order_ids'] as $id)echo '<p>Tour Order <a href="'.esc_url(get_edit_post_link($id,'raw')).'">#'.(int)$id.'</a></p>';
  foreach($orders['woo_orders'] as $o)echo '<p>Original advance <a href="'.esc_url($o['url']).'">#'.(int)$o['id'].'</a> · '.esc_html($o['status']).'</p>';
 }
 if($calendar!==null&&$ref!==null){
  $projection=abk_member_allocation_read($calendar,$ref,$sources);abk_member_allocation_render($projection);
  if(is_array($projection)){
   $base=['page'=>'abk-sharing-simulator'];
   foreach(['abk_rate','abk_start','abk_end','abk_calendar_page','abk_calendar_all','abk_calendar_period'] as $key)
    if(isset($_GET[$key])&&is_string($_GET[$key]))$base[$key]=$_GET[$key];
   $base['abk_calendar_group']=$ref;
   abk_member_matching_panel($calendar,$ref,$projection,$base);
  }
 }
 abk_physical_history_render($detail['history']??null,$scope['property_id'],$scope['unit_id']);
 echo '</section>';
}

/** Historical IDs remain authoritative; current labels are explicitly current. */
function abk_physical_history_render($history,int $property,int $unit):void {
 echo '<h4>Physical reassignment history</h4>';
 if(!is_array($history)){echo '<p>History unavailable or not permitted.</p>';return;}
 if(!$history['events']){echo '<p>No recorded reassignments.</p>';return;}
 $catalog=abk_physical_unit_catalog_read($property,$unit);$labels=[];
 if(!is_wp_error($catalog))foreach($catalog['units'] as $r)$labels[$r['physical_id']]=$r['number'];
 $fmt=static function($ids)use($labels){return implode(' · ',array_map(static fn($id)=>isset($labels[$id])?$labels[$id].' ['.substr($id,0,8).']':$id,$ids));};
 echo '<p class="description">Current catalog labels, where available. Historical physical IDs retained.</p><table class="widefat"><thead><tr><th>UTC</th><th>Actor ID</th><th>Before</th><th>After</th></tr></thead><tbody>';
 foreach($history['events'] as $e)echo '<tr><td>'.esc_html($e['utc']).'</td><td>'.(int)$e['actor_id'].'</td><td>'.esc_html($fmt($e['before'])).'</td><td>'.esc_html($fmt($e['after'])).'</td></tr>';
 echo '</tbody></table>';
 if($history['has_more'])echo '<p>Latest 20 events shown; older history retained.</p>';
}
