<?php
/** Read-only operational workspace. Source owners retain their own permissions. */
if(!defined('ABSPATH'))return;
require_once __DIR__.'/126-sharing-groups-admin.php';
require_once __DIR__.'/127-sharing-travelers-admin.php';
require_once __DIR__.'/142-request-allocation-reconciliation.php';
require_once __DIR__.'/145-member-transfer-history.php';
function abk_sharing_workspace_member(array $request,array $scope):array|WP_Error {
 $q=$request['preview']??null;
 if(!is_array($q)||($q['rate_id']??null)!==$scope['rate_id']||
    ($q['unit_id']??null)!==$scope['unit_id']||($q['property_id']??null)!==$scope['property_id']||
    ($q['checkin']??null)!==$scope['checkin']||($q['checkout']??null)!==$scope['checkout'])
  return new WP_Error('sharing_workspace_outside_scope');
 foreach(['request_id','tour_id','tour_rate_id','source_form_id','source_submission_id'] as $key)
  if(!is_int($request[$key]??null)||$request[$key]<1)return new WP_Error('sharing_workspace_source_invalid');
 if(($request['source_registry_read']??null)!==true||
    !is_int($q['booking_adults']??null)||$q['booking_adults']<1||$q['booking_adults']>=$scope['capacity']||
    ($q['intended_unit_occupancy']??null)!==$scope['capacity'])
  return new WP_Error('sharing_workspace_source_invalid');
 foreach([$request['tour_id'],$request['tour_rate_id']] as $id)
  if(!current_user_can('edit_post',$id))return new WP_Error('sharing_workspace_source_denied');
 return ['request_id'=>$request['request_id'],'tour_id'=>$request['tour_id'],'tour_rate_id'=>$request['tour_rate_id'],
  'form_id'=>$request['source_form_id'],'submission_id'=>$request['source_submission_id'],
  'stage_key'=>$request['stage_key']??'','departure_date'=>$request['departure_date']??'',
  'declared_adults'=>$q['booking_adults'],'declared_price'=>$q['shared_price_reference']??null,
  'currency'=>$q['currency']??null,'choice_integrity_verified'=>($request['captured_choice_integrity_verified']??false)===true,
  'traveler_identity_verified'=>false,'matching_verified'=>false];
}
function abk_sharing_workspace_orders(array $row):array {
 global $wpdb;
 $out=['tour_order_ids'=>[],'woo_orders'=>[],'state'=>'source_lookup_unverified'];
 if(!current_user_can('manage_options'))return $out;
 // Exact Fluent post-feed source, not a title, email or customer-name match.
 $table=$wpdb->prefix.'fluentform_submission_meta';
 $ids=$wpdb->get_col($wpdb->prepare("SELECT DISTINCT value FROM $table WHERE response_id=%d AND form_id=%d AND meta_key='__postFeeds_created_id' LIMIT 26",$row['submission_id'],$row['form_id']));
 if(!is_array($ids)||!empty($wpdb->last_error)||count($ids)>25)return $out;
 foreach($ids as $id){
  if(!ctype_digit((string)$id)||!($id=(int)$id))continue;
  if(get_post_type($id)==='tour_orders'&&!in_array(get_post_status($id),['trash','auto-draft',false],true)&&current_user_can('edit_post',$id))$out['tour_order_ids'][]=$id;
 }
 if(!class_exists('Commerce\Composition\RequestAdvancePayments')||!function_exists('wc_get_orders'))return $out;
 $orders=\Commerce\Composition\RequestAdvancePayments::findBySource($row['form_id'],$row['submission_id'],25);
 if(count($orders)>=25)return $out;
 foreach($orders as $o){
  $id=(int)$o->get_id();
  if($id<1||!current_user_can('edit_shop_order',$id)||
     (int)$o->get_meta('_request_source_id')!==$row['tour_id']||
     (int)$o->get_meta('_request_rate_id')!==$row['tour_rate_id'])continue;
  $out['woo_orders'][]=['id'=>$id,'status'=>$o->get_status(),'paid'=>$o->is_paid(),
   'url'=>method_exists($o,'get_edit_order_url')?$o->get_edit_order_url():'',
   'relationship'=>'original_request_advance_not_shared_member_binding'];
 }
 $out['state']='bounded_original_source_lookup';
 return $out;
}
/** Read existing memberships; missing schema must not imply empty inventory. */
function abk_sharing_workspace_claims(array $row,array $scope):array {
 global $wpdb;$out=['state'=>'membership_unverified','groups'=>[]];
 $a=$wpdb->prefix.'abk_shared_allocations';$m=$wpdb->prefix.'abk_shared_member_nights';$g=$wpdb->prefix.'abk_inventory_groups';
 foreach([$a,$m,$g] as $t)
  if($wpdb->get_var($wpdb->prepare('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s',$t))!=='InnoDB'||!empty($wpdb->last_error))return $out;
 $rows=$wpdb->get_results($wpdb->prepare("SELECT m.group_token,m.slot_date,m.adults,a.resource_key,a.checkin,a.checkout,a.capacity,a.revision,g.quantity,g.expires_at FROM $m m LEFT JOIN $a a ON a.group_token=m.group_token LEFT JOIN $g g ON g.group_token=m.group_token AND g.resource_key=a.resource_key AND g.checkin=a.checkin AND g.checkout=a.checkout WHERE m.request_id=%d AND m.slot_date>=%s AND m.slot_date<%s ORDER BY m.slot_date LIMIT 366",$row['request_id'],$scope['checkin'],$scope['checkout']),ARRAY_A);
 if(!is_array($rows)||!empty($wpdb->last_error)||count($rows)>365)return $out;
 if(!$rows)return ['state'=>'no_recorded_membership','groups'=>[]];
 $out['state']='recorded_membership_review';
 foreach($rows as $r){
  $key=$r['group_token'];
  if(!is_string($key)||!preg_match('/^[A-Za-z0-9_-]{12,60}$/D',$key))return ['state'=>'membership_unverified','groups'=>[]];
  $out['groups'][$key]??=['nights'=>0,'matches_scope'=>true,'expires_at'=>$r['expires_at'],'revision'=>(int)$r['revision']];
  $out['groups'][$key]['nights']++;
  if($r['resource_key']!=='unit:'.$scope['unit_id']||$r['checkin']!==$scope['checkin']||
     $r['checkout']!==$scope['checkout']||(int)$r['capacity']!==$scope['capacity']||
     (int)$r['adults']!==$row['declared_adults']||(int)$r['quantity']!==1||
     empty($r['expires_at'])||$r['expires_at']<=gmdate('Y-m-d H:i:s'))
   $out['groups'][$key]['matches_scope']=false;
 }
 $expected=(new DateTimeImmutable($scope['checkin']))->diff(new DateTimeImmutable($scope['checkout']))->days;
 foreach($out['groups'] as &$group)if($group['nights']!==$expected||count($out['groups'])!==1)$group['matches_scope']=false;
 unset($group);
 return $out;
}
function abk_sharing_workspace_panel(array $source,string $start,string $end,callable $url):void {
 if(!current_user_can('manage_options'))return;
 abk_sharing_groups_panel($source+['checkin'=>$start,'checkout'=>$end],$url);
 echo '<section class="abk-sim-source abk-sharing-workspace"><h2>'.esc_html__('Linked trips, orders & travelers','accommodation-booking-core').'</h2>';
 echo '<p class="description">'.esc_html__('Original request records for this accommodation Rate and exact stay dates. Declared traveler counts are not verified passenger identities or confirmed allocations.','accommodation-booking-core').'</p>';
 if(!class_exists('Commerce\Composition\RequestReview')||!class_exists('Commerce\Composition\RequestSharingProjection')){
  echo '<p role="status">'.esc_html__('Request source provider unavailable. No linked records can be verified.','accommodation-booking-core').'</p></section>';return;
 }
 $page=isset($_GET['abk_requests_page'])&&is_string($_GET['abk_requests_page'])?max(1,min(10000,absint($_GET['abk_requests_page']))):1;
 $inbox=\Commerce\Composition\RequestReview::listing($page,20);
 if(is_wp_error($inbox)){echo '<p role="status">'.esc_html($inbox->get_error_code()).'</p></section>';return;}
 $scope=$source+['checkin'=>$start,'checkout'=>$end];$shown=0;$unresolved=0;
 foreach($inbox['items'] as $entry){
  $projection=\Commerce\Composition\RequestSharingProjection::read((int)$entry['request_id']);
  if(is_wp_error($projection)){$unresolved++;continue;}
  $row=abk_sharing_workspace_member($projection,$scope);
  if(is_wp_error($row)){if($row->get_error_code()!=='sharing_workspace_outside_scope')$unresolved++;continue;}
  $shown++;$orders=abk_sharing_workspace_orders($row);$claims=abk_sharing_workspace_claims($row,$scope);
  $postLink=static fn($id)=>'<a href="'.esc_url(get_edit_post_link($id,'raw')).'">'.esc_html(get_the_title($id)).' #'.(int)$id.'</a>';
  echo '<article class="abk-workspace-record"><h3>'.esc_html__('Request','accommodation-booking-core').' #'.$row['request_id'].'</h3>';
  echo '<dl class="abk-sim-metrics"><div><dt>Tour</dt><dd>'.$postLink($row['tour_id']).'</dd></div><div><dt>Tour Rate</dt><dd>'.$postLink($row['tour_rate_id']).'</dd></div>';
  echo '<div><dt>Program stage / departure</dt><dd>'.esc_html($row['stage_key'].' / '.$row['departure_date']).'</dd></div>';
  echo '<div><dt>Original submission</dt><dd>Form #'.$row['form_id'].' / Entry #'.$row['submission_id'].'</dd></div>';
  echo '<div><dt>Tour Orders</dt><dd>'.($orders['tour_order_ids']?implode(' · ',array_map($postLink,$orders['tour_order_ids'])):'—').'</dd></div>';
  echo '<div><dt>WooCommerce advances</dt><dd>';
  foreach($orders['woo_orders'] as $o)echo '<a href="'.esc_url($o['url']).'">#'.$o['id'].'</a> · '.esc_html($o['status']).' · '.esc_html($o['paid']?'Paid':'Not marked paid').'<br>';
  if(!$orders['woo_orders'])echo '—';
  echo '</dd></div><div><dt>Order lookup</dt><dd>'.esc_html($orders['state']).'</dd></div><div><dt>Allocation evidence</dt><dd>'.esc_html($claims['state']).'</dd></div></dl>';
  echo '<p class="description">'.esc_html__('Current selling reference for declared party:','accommodation-booking-core').' '.esc_html((string)$row['declared_price'].' '.$row['currency']).'</p><div class="abk-sim-places">';
  $roster=abk_sharing_travelers_read($row);abk_sharing_traveler_cards($row,$roster);
  echo '</div><p class="description">'.esc_html__('Order references are linked to the original request, not proof of shared payment or passenger assignment.','accommodation-booking-core').'</p>';
  if(!is_wp_error($roster)){abk_request_allocation_render(abk_request_allocation_read($row,$scope,$roster));abk_member_transfer_history_render(abk_member_transfer_history($row,$scope,$roster));}
  else echo '<p>Request-wide distribution requires original roster review.</p>';
  foreach($claims['groups'] as $token=>$group)echo '<p class="description">'.esc_html('Recorded group '.substr(hash('sha256',$token),0,12).': '.$group['nights'].' nights · revision '.$group['revision'].' · '.($group['matches_scope']?'scope matches':'scope review required')).'</p>';
  echo '</article>';
 }
 if(!$shown)echo '<p role="status">'.esc_html__('No verified matching requests on this inbox page. This is not a global availability result.','accommodation-booking-core').'</p>';
 echo '<p class="description">'.esc_html(sprintf('Inbox page %d · %d matched · %d unresolved source records. Scans only this page of the original unpriced review inbox.',$page,$shown,$unresolved)).'</p>';
 $link=static fn($p)=>$url(['abk_rate'=>$source['rate_id'],'abk_requests_page'=>$p]);
 if($page>1)echo '<a class="button" href="'.esc_url($link($page-1)).'">Previous requests</a> ';
 if($page*$inbox['pagination']['page_size']<$inbox['pagination']['total'])echo '<a class="button" href="'.esc_url($link($page+1)).'">Next requests</a>';
 echo '</section>';
}
