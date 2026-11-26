<?php
/** Authenticated administrative apply for an existing numbered allocation.
 * No new reservations, commercial confirmation, charge or migration. */
if(!defined('ABSPATH'))return;
require_once __DIR__.'/134-private-physical-claims.php';
function abk_reassignment_proposal_digest(array $c,array $p,array $base):string {
 return hash('sha256',wp_json_encode(['abk-reassignment-v1',$base,$c['scope'],$c['reference'],$c['kind'],$c['order_id'],$c['native_state'],$p['revision'],$p['before'],$p['after'],$p['numbers']]));
}
function abk_reassignment_apply(array $data,string $ref,array $selection,int $revision,string $digest,array $base):array|WP_Error {
 if(!current_user_can('manage_options')||!preg_match('/^[a-f0-9]{64}$/D',$digest))return new WP_Error('reassignment_apply_denied');
 $c=abk_reassignment_candidates($data,$ref);if(is_wp_error($c))return $c;
 $p=abk_reassignment_preview($c,$selection,$revision);if(is_wp_error($p))return $p;
 if(!hash_equals(abk_reassignment_proposal_digest($c,$p,$base),$digest))return new WP_Error('reassignment_apply_proposal_changed');
 $ctx=abk_reassignment_candidate_context($data,$ref);if(is_wp_error($ctx))return $ctx;
 $s=$ctx['scope'];$stay=['checkin'=>$s['checkin'],'checkout'=>$s['checkout'],'state'=>$ctx['native_state']];
 foreach(['scope','kind','order_id','native_state','revision','current','reference'] as $k)if($ctx[$k]!==$c[$k])return new WP_Error('reassignment_apply_proposal_changed');
 if($ctx['kind']==='private'){
  $v=abk_private_physical_assign($ctx['token'],$ctx['order_id'],$s['property_id'],$s['unit_id'],$p['after'],$p['before'],$revision,$stay);
 }else{
  $v=ABK_Physical_Unit_Claims::assign($ctx['token'],$revision,$s['property_id'],$s['unit_id'],$p['after'][0],$p['before'][0],$stay);
 }
 if(is_wp_error($v))return $v;
 // A successful repository commit is distinct from a subsequent readback.
 return ['committed'=>true,'result'=>$v,'numbers'=>$p['numbers']];
}
function abk_reassignment_apply_form(array $c,array $p,array $base):void {
 if(!current_user_can('manage_options')||!function_exists('wp_nonce_field'))return;
 $digest=abk_reassignment_proposal_digest($c,$p,$base);
 echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="abk_apply_reassignment">';
 foreach($base+['abk_reassignment_revision'=>$p['revision'],'abk_proposal_digest'=>$digest] as $k=>$v)echo '<input type="hidden" name="'.esc_attr($k).'" value="'.esc_attr((string)$v).'">';
 foreach($p['after'] as $id)echo '<input type="hidden" name="abk_reassignment_units[]" value="'.esc_attr($id).'">';
 wp_nonce_field('abk_apply_reassignment_'.$digest,'abk_reassignment_nonce');
 echo '<p class="description">Apply only after checking the proposed rooms and supplier arrangements. The native reservation and payment are unchanged.</p><p><button class="button button-primary" name="abk_confirm_apply" value="1">Apply reassignment</button></p></form>';
}
function abk_reassignment_post_base(array $post):array|WP_Error {
 $base=['page'=>'abk-sharing-simulator'];
 foreach(['abk_rate','abk_start','abk_end','abk_calendar_page','abk_calendar_all','abk_calendar_period','abk_calendar_group'] as $key){
  $v=$post[$key]??null;if(!is_string($v)||strlen($v)>60)return new WP_Error('reassignment_apply_input_invalid');
  if(in_array($key,['abk_rate','abk_calendar_page','abk_calendar_period'],true)){
   if(!ctype_digit($v)||(string)(int)$v!==$v||($key!=='abk_calendar_period'&&(int)$v<1))return new WP_Error('reassignment_apply_input_invalid');
   $v=(int)$v;
  }
  $base[$key]=$v;
 }
 if(!in_array($base['abk_calendar_all'],['0','1'],true)||!preg_match('/^[a-f0-9]{12}$/D',$base['abk_calendar_group'])||
    $base['abk_calendar_page']>80||$base['abk_calendar_period']>11)return new WP_Error('reassignment_apply_input_invalid');
 return $base;
}
function abk_reassignment_admin_post():void {
 if(($_SERVER['REQUEST_METHOD']??'')!=='POST'||!current_user_can('manage_options')||($_POST['abk_confirm_apply']??null)!=='1')wp_die('Access denied.','',403);
 $post=wp_unslash($_POST);$digest=$post['abk_proposal_digest']??null;$nonce=$post['abk_reassignment_nonce']??null;
 if(!is_string($digest)||!preg_match('/^[a-f0-9]{64}$/D',$digest)||!is_string($nonce)||!wp_verify_nonce($nonce,'abk_apply_reassignment_'.$digest))wp_die('Invalid reassignment request.','',403);
 $base=abk_reassignment_post_base($post);
 $rev=$post['abk_reassignment_revision']??null;$ids=$post['abk_reassignment_units']??null;
 if(is_wp_error($base)||!is_string($rev)||!ctype_digit($rev)||(string)(int)$rev!==$rev||!is_array($ids)||ABK_Physical_Reassignment::ids($ids)===null)wp_die('Invalid reassignment input.','',400);
 $source=abk_sharing_simulator_source($base['abk_rate'],$base['abk_start'],$base['abk_end']);
 $window=abk_occupancy_calendar_window($base['abk_start'],$base['abk_end'],$base['abk_calendar_period']);
 if(is_wp_error($source)||is_wp_error($window)||$window['period']!==$base['abk_calendar_period'])wp_die('Source changed. Reload the calendar.','',409);
 $data=abk_occupancy_calendar_read($source['property_id'],$base['abk_calendar_all']==='1'?0:$source['unit_id'],$window['start'],$window['end'],$base['abk_calendar_page']);
 $result=is_wp_error($data)?$data:abk_reassignment_apply($data,$base['abk_calendar_group'],$ids,(int)$rev,$digest,$base);
 // A move can change the visible page. Return to the calendar, not a stale selected group.
 unset($base['abk_calendar_group']);
 $back=add_query_arg($base,admin_url('tools.php'));
 if(is_wp_error($result))wp_die('<p>Reassignment not applied: '.esc_html($result->get_error_code()).'</p><p><a href="'.esc_url($back).'">Reload calendar</a></p>','Reassignment',409);
 wp_die('<p>Reassignment committed. Rooms: '.esc_html(implode(' · ',$result['numbers'])).'.</p><p><a href="'.esc_url($back).'">Reload calendar and verify current allocation</a></p>','Reassignment committed',['response'=>200]);
}
