<?php
/** Read-only native allocation group projection. No creation or reconciliation. */
if(!defined('ABSPATH'))return;
require_once __DIR__.'/128-sharing-transfer-preview-admin.php';
require_once __DIR__.'/129-physical-unit-catalog-admin.php';
require_once __DIR__.'/130-physical-unit-claims.php';
require_once __DIR__.'/131-property-occupancy-calendar.php';
function abk_sharing_group_snapshot(array $scope,array $a,array $members,array $holds):array|WP_Error {
 $token=$a['group_token']??null;$capacity=(int)($a['capacity']??0);
 if(!is_string($token)||!preg_match('/^[A-Za-z0-9_-]{12,60}$/D',$token)||
    ($a['resource_key']??null)!=='unit:'.$scope['unit_id']||
    ($a['checkin']??null)!==$scope['checkin']||($a['checkout']??null)!==$scope['checkout']||
    $capacity<2||$capacity>50||(int)($a['revision']??0)<1)
  return new WP_Error('sharing_group_snapshot_invalid');
 $start=DateTimeImmutable::createFromFormat('!Y-m-d',$scope['checkin']);
 $end=DateTimeImmutable::createFromFormat('!Y-m-d',$scope['checkout']);
 if(!$start||!$end||$start->format('Y-m-d')!==$scope['checkin']||$end->format('Y-m-d')!==$scope['checkout']||
    $end<=$start||$start->diff($end)->days>60)return new WP_Error('sharing_group_dates_invalid');
 $days=[];foreach(new DatePeriod($start,new DateInterval('P1D'),$end) as $d)$days[]=$d->format('Y-m-d');
 $seen=[];$states=[];$issues=[];$now=gmdate('Y-m-d H:i:s');
 if((int)($a['quantity']??0)!==1)$issues[]='native_group_identity_unverified';
 foreach($holds as $h){
  $day=$h['slot_date']??'';
  if(!in_array($day,$days,true)||isset($seen[$day])||
     ($h['hold_token']??null)!==$token.'_'.str_replace('-','',$day)||
     ($h['resource_key']??null)!==$a['resource_key']||(int)($h['quantity']??0)!==1){
    $issues[]='native_night_identity_unverified';continue;
  }
  $seen[$day]=true;$states[$h['state']??'unknown']=true;
  if(($h['state']??null)==='held'&&(empty($h['expires_at'])||$h['expires_at']<=$now||
     (int)($h['slot_held']??0)<1||!isset($h['slot_capacity'],$h['slot_sold'])||
     (int)$h['slot_held']+(int)$h['slot_sold']>(int)$h['slot_capacity']))$issues[]='hold_expired_or_stock_unverified';
 }
 if(count($seen)!==count($days)||count($states)!==1)$issues[]='native_nights_inconsistent';
 $counts=[];$memberDays=[];
 foreach($members as $m){
  $id=(int)($m['request_id']??0);$n=(int)($m['adults']??0);$day=$m['slot_date']??'';
  if($id<1||$n<1||$n>$capacity||!in_array($day,$days,true)||isset($memberDays[$id][$day])||
     (isset($counts[$id])&&$counts[$id]!==$n)){$issues[]='member_nights_inconsistent';continue;}
  $counts[$id]=$n;$memberDays[$id][$day]=true;
 }
 foreach($memberDays as $dates)if(count($dates)!==count($days))$issues[]='member_nights_incomplete';
 ksort($counts,SORT_NUMERIC);$occupied=array_sum($counts);
 if($occupied>$capacity)$issues[]='group_capacity_exceeded';
 $state=count($states)===1?array_key_first($states):'unverified';
 $terminal=in_array($state,['released','expired'],true);
 $digest=hash('sha256',wp_json_encode($terminal?['closed',$state,$capacity]:[$capacity,$counts]));
 if(!hash_equals((string)($a['members_digest']??''),$digest))$issues[]='membership_digest_mismatch';
 if($terminal&&$counts)$issues[]='terminal_members_remain';
 if(!$terminal&&!$counts)$issues[]='active_members_missing';
 if($state==='held'&&(empty($a['expires_at'])||$a['expires_at']<=$now))$issues[]='group_expired';
 if(!in_array($state,['held','released','expired'],true))$issues[]='unsupported_native_state';
 $issues=array_values(array_unique($issues));
 return ['reference'=>substr(hash('sha256',$token),0,12),'revision'=>(int)$a['revision'],'capacity'=>$capacity,
  'native_state'=>$state,'state'=>$issues?'review_required':($terminal?'terminal_record':'recorded_active_hold'),
  'members'=>$counts,'occupied_places'=>$issues||$terminal?null:$occupied,
  'remaining_places'=>$issues||$terminal?null:$capacity-$occupied,'issues'=>$issues,
  'matches_selected_capacity'=>$capacity===$scope['capacity'],'rate_binding_verified'=>false,
  'traveler_identity_verified'=>false,'confirmed_booking'=>false];
}
function abk_sharing_groups_read(array $scope,int $page=1,?string $onlyToken=null):array|WP_Error {
 global $wpdb;
 if(!current_user_can('manage_options')||!current_user_can('edit_post',$scope['unit_id'])||!current_user_can('edit_post',$scope['property_id']))return new WP_Error('sharing_groups_access_denied');
 $a=$wpdb->prefix.'abk_shared_allocations';$m=$wpdb->prefix.'abk_shared_member_nights';$g=$wpdb->prefix.'abk_inventory_groups';
 $h=$wpdb->prefix.'abk_inventory_holds';$s=$wpdb->prefix.'abk_inventory_slots';
 foreach([$a,$m,$g,$h,$s] as $t)
  if($wpdb->get_var($wpdb->prepare('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s',$t))!=='InnoDB'||!empty($wpdb->last_error))
   return new WP_Error('sharing_groups_schema_unavailable');
 $page=max(1,min(10000,$page));$resource='unit:'.$scope['unit_id'];
 if($onlyToken!==null&&!preg_match('/^[A-Za-z0-9_-]{12,60}$/D',$onlyToken))return new WP_Error('sharing_groups_token_invalid');
 $filter=$onlyToken===null?'':'AND a.group_token=%s';
 $params=$onlyToken===null?[($page-1)*10]:[$onlyToken,0];
 $rows=$wpdb->get_results($wpdb->prepare("SELECT a.*,g.quantity,g.expires_at FROM $a a LEFT JOIN $g g ON g.group_token=a.group_token AND g.resource_key=a.resource_key AND g.checkin=a.checkin AND g.checkout=a.checkout WHERE a.resource_key=%s AND a.checkin=%s AND a.checkout=%s $filter ORDER BY a.group_token LIMIT 11 OFFSET %d",$resource,$scope['checkin'],$scope['checkout'],...$params),ARRAY_A);
 if(!is_array($rows)||!empty($wpdb->last_error))return new WP_Error('sharing_groups_read_failed');
 $out=[];$more=count($rows)>10;
 foreach(array_slice($rows,0,10) as $row){
  $token=$row['group_token'];
  $members=$wpdb->get_results($wpdb->prepare("SELECT request_id,slot_date,adults FROM $m WHERE group_token=%s ORDER BY request_id,slot_date LIMIT 3001",$token),ARRAY_A);
  if(!is_array($members)||!empty($wpdb->last_error)||count($members)>3000)return new WP_Error('sharing_groups_members_unavailable');
  // Exact native nightly keys; LIKE would misinterpret underscores in group token.
  $dates=[];$start=new DateTimeImmutable($scope['checkin']);$end=new DateTimeImmutable($scope['checkout']);
  if($end<=$start||$start->diff($end)->days>60)return new WP_Error('sharing_group_dates_invalid');
  foreach(new DatePeriod($start,new DateInterval('P1D'),$end) as $d)$dates[]=$token.'_'.$d->format('Ymd');
  $holders=implode(',',array_fill(0,count($dates),'%s'));
  $holds=$wpdb->get_results($wpdb->prepare("SELECT h.*,s.held slot_held,s.sold slot_sold,s.capacity slot_capacity FROM $h h LEFT JOIN $s s ON s.resource_key=h.resource_key AND s.slot_date=h.slot_date WHERE h.hold_token IN ($holders) ORDER BY h.slot_date",...$dates),ARRAY_A);
  if(!is_array($holds)||!empty($wpdb->last_error))return new WP_Error('sharing_groups_holds_unavailable');
  $physical=ABK_Physical_Unit_Claims::read($token,$scope);
  $again=$wpdb->get_row($wpdb->prepare("SELECT a.*,g.quantity,g.expires_at FROM $a a LEFT JOIN $g g ON g.group_token=a.group_token AND g.resource_key=a.resource_key AND g.checkin=a.checkin AND g.checkout=a.checkout WHERE a.group_token=%s",$token),ARRAY_A);
  if(!is_array($again)||!empty($wpdb->last_error)||$again!==$row)return new WP_Error('sharing_groups_changed_refresh');
  $snap=abk_sharing_group_snapshot($scope,$row,$members,$holds);
  if(is_wp_error($snap))return $snap;
  $snap['physical_assignment']=is_wp_error($physical)?['state'=>'review_required','number'=>null]:
    ($snap['state']==='recorded_active_hold'?$physical:['state'=>'inactive_or_review','number'=>null]);
  $out[]=$snap;
 }
 return ['groups'=>$out,'page'=>$page,'has_more'=>$more,'snapshot_only'=>true];
}
/** Display the currently resolved property/unit relation, not an historical Rate binding. */
function abk_sharing_group_source_labels(array $scope):array|WP_Error {
 $out=[];
 foreach(['property_id','unit_id'] as $key){
  $id=$scope[$key]??null;
  if(!is_int($id)||$id<1||!current_user_can('edit_post',$id))return new WP_Error('sharing_groups_access_denied');
  $title=get_the_title($id);
  if(!is_string($title)||$title==='')return new WP_Error('sharing_groups_source_unavailable');
  $out[$key]=['id'=>$id,'title'=>$title,'url'=>get_edit_post_link($id,'raw')];
 }
 return $out;
}
function abk_sharing_groups_panel(array $scope,callable $url):void {
 abk_physical_unit_catalog_panel($scope);
 abk_occupancy_calendar_panel($scope);
 echo '<section class="abk-sim-source"><h2>Recorded allocation groups</h2><p class="description">Native unit and exact stay scope, independent of Request Inbox. The ledger does not yet bind an accommodation Rate or verified passenger identity to a group. Numbers are a read-only snapshot, not live stock availability.</p>';
 $page=isset($_GET['abk_groups_page'])&&is_string($_GET['abk_groups_page'])?absint($_GET['abk_groups_page']):1;
 $result=abk_sharing_groups_read($scope,$page);
 if(is_wp_error($result)){echo '<p role="status">'.esc_html($result->get_error_code()).'</p></section>';return;}
 $labels=abk_sharing_group_source_labels($scope);
 $rosters=[];
 foreach($result['groups'] as $g){
  echo '<article class="abk-workspace-record"><h3>Group '.esc_html($g['reference']).'</h3><p>'.esc_html($g['state']).' · revision '.(int)$g['revision'].'</p>';
  if(!is_wp_error($labels)){
   echo '<p class="description">Current property / unit: ';
   foreach(['property_id','unit_id'] as $i=>$key){
    if($i)echo ' · ';
    $label=$labels[$key];
    if($label['url'])echo '<a href="'.esc_url($label['url']).'">'.esc_html($label['title']).' #'.(int)$label['id'].'</a>';
    else echo esc_html($label['title']).' #'.(int)$label['id'];
   }
   echo '</p>';
  }
  $assignment=$g['physical_assignment']??['state'=>'unverified','number'=>null];
  echo '<p class="description">Physical room / cabin: '.esc_html($assignment['number']??'—').' · '.esc_html($assignment['state']).'</p>';
  if(!$g['matches_selected_capacity'])echo '<p class="description">Recorded capacity differs from selected Rate.</p>';
  echo '<dl class="abk-sim-metrics"><div><dt>Recorded capacity</dt><dd>'.(int)$g['capacity'].'</dd></div><div><dt>Recorded occupied places</dt><dd>'.esc_html($g['occupied_places']??'Unverified').'</dd></div><div><dt>Remaining places in group</dt><dd>'.esc_html($g['remaining_places']??'Unverified').'</dd></div></dl>';
  foreach($g['members'] as $id=>$count){
   echo '<p><strong>Request #'.(int)$id.'</strong> · '.(int)$count.' declared travelers</p>';
   if(!class_exists('Commerce\Composition\RequestSharingProjection'))continue;
   $q=\Commerce\Composition\RequestSharingProjection::read($id);
   if(is_wp_error($q)){echo '<p class="description">Original request details unavailable for review.</p>';continue;}
   $member=abk_sharing_workspace_member($q,$scope);
   if(is_wp_error($member)||$member['declared_adults']!==$count){echo '<p class="description">Original request scope or count requires review.</p>';continue;}
   echo '<p><a href="'.esc_url(get_edit_post_link($member['tour_id'],'raw')).'">'.esc_html(get_the_title($member['tour_id'])).'</a> · <a href="'.esc_url(get_edit_post_link($member['tour_rate_id'],'raw')).'">'.esc_html(get_the_title($member['tour_rate_id'])).'</a></p>';
   $travelerData=abk_sharing_travelers_read($member);
   if(!is_wp_error($travelerData))$rosters[$id]=$travelerData;
   echo '<div class="abk-sim-places">';abk_sharing_traveler_cards($member);echo '</div>';
   $orders=abk_sharing_workspace_orders($member);
   foreach($orders['tour_order_ids'] as $order)echo '<p>Tour Order <a href="'.esc_url(get_edit_post_link($order,'raw')).'">#'.(int)$order.'</a></p>';
   foreach($orders['woo_orders'] as $o)echo '<p>Original advance <a href="'.esc_url($o['url']).'">#'.(int)$o['id'].'</a> · '.esc_html($o['status']).'</p>';
  }
  if($g['issues'])echo '<p class="description">'.esc_html(implode(' · ',$g['issues'])).'</p>';
  echo '</article>';
 }
 abk_sharing_transfer_preview_panel($result['groups'],$rosters);
 if(!$result['groups'])echo '<p>No recorded groups on this page for the selected unit and stay. This does not establish availability.</p>';
 $link=static fn($p)=>$url(['abk_rate'=>$scope['rate_id'],'abk_groups_page'=>$p]);
 if($result['page']>1)echo '<a class="button" href="'.esc_url($link($result['page']-1)).'">Previous groups</a> ';
 if($result['has_more'])echo '<a class="button" href="'.esc_url($link($result['page']+1)).'">Next groups</a>';
 echo '</section>';
}
