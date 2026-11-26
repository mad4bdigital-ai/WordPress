<?php
if(!defined('ABSPATH'))exit(1);
require_once dirname(__DIR__).'/includes/class-mad4b-scp-resource-reference-review.php';
function rv_check($v,$n){if(!$v)throw new RuntimeException($n);echo 'PASS '.$n.PHP_EOL;}
$c='MAD4B_SCP_Resource_Reference_Review';
$path=array(0,'settings','jedv_conditions',0,'query_id');
$tree=array(array('settings'=>array('jedv_enabled'=>'yes','jedv_conditions'=>array(array('query_id'=>'42')))));
rv_check($c::visibility_activity($tree,$path)==='visibility_explicitly_enabled','explicit native visibility enable');
$tree[0]['settings']['jedv_enabled']='no';
rv_check($c::visibility_activity($tree,$path)==='visibility_explicitly_disabled','explicit native visibility disable');
$tree[0]['settings']['__dynamic__']=array('jedv_enabled'=>'dynamic');
rv_check($c::visibility_activity($tree,$path)==='not_proven','dynamic enable remains unknown');
unset($tree[0]['settings']['__dynamic__'],$tree[0]['settings']['jedv_enabled']);
rv_check($c::visibility_activity($tree,$path)==='not_proven','missing toggle not assumed inactive');
rv_check($c::visibility_activity($tree,array(0,'settings','field_fallback'))==='not_proven','unrelated field not treated as visibility');
$r=$c::inspect(array('limit'=>200));
if(is_wp_error($r))throw new RuntimeException($r->get_error_code());
rv_check(!$r['authorizing']&&!$r['automatic_repair_qualified'],'review not executable');
rv_check(count($r['items'])===$r['total']&&array_sum($r['target_states'])===$r['total']&&array_sum($r['activity_states'])===$r['total'],'all missing references classified');
foreach($r['items'] as $item)if($item['replacement']!==null||$item['write_qualified']||$item['runtime_activity_verified'])throw new RuntimeException('unsafe diagnosis');
rv_check(true,'no inferred replacement or runtime claim');
$p=$c::inspect(array('offset'=>50,'limit'=>20,'snapshot_sha256'=>$r['graph_snapshot_sha256'],'review_sha256'=>$r['review_sha256']));
rv_check(!is_wp_error($p)&&$p['items']===array_slice($r['items'],50,20),'stable paginated review');
rv_check(is_wp_error($c::inspect(array('review_sha256'=>str_repeat('0',64)))),'stale review rejected');
rv_check(is_wp_error($c::inspect(array('snapshot_sha256'=>str_repeat('0',64)))),'stale graph rejected');
$uid=get_current_user_id();wp_set_current_user(0);try{rv_check(is_wp_error($c::inspect()),'anonymous denied');}finally{wp_set_current_user($uid);}
unset($r['items']);echo 'REVIEW='.wp_json_encode($r).PHP_EOL;
