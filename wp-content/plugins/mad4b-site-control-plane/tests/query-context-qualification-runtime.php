<?php
if(!defined('ABSPATH')||!class_exists('WP_CLI')||!current_user_can('manage_options'))throw new RuntimeException('CLI administrator required');
require_once dirname(__DIR__).'/includes/class-mad4b-scp-query-context-qualification.php';
function cq_check($ok,$label){if(!$ok)throw new RuntimeException($label);echo 'PASS '.$label.PHP_EOL;}
$c='MAD4B_SCP_Query_Context_Qualification';
$m=\Jet_Engine\Query_Builder\Manager::instance();
$raw=$m->data->get_raw();$hash=hash('sha256',serialize($raw));
$registry=array_keys(jet_engine()->listings->macros->get_all());
$by=array();
foreach($raw as $r)$by[(int)$r['id']]=$r;
$full=$c::inventory(array('limit'=>200));
cq_check(!is_wp_error($full)&&$full['native_queries']===count($raw),'all native queries enumerated');
cq_check(count($full['items'])===$full['total']&&$full['positive_count']+$full['negative_count']===$full['total'],'complete selector inventory');
$seen=array();
foreach($full['items'] as $r){
    $k=$r['query_id'].':'.$r['argument'];
    if(isset($seen[$k])||$r['activation_qualified']||$r['write_qualified']||$r['consumer_intent_verified'])throw new RuntimeException('invalid qualification');
    if($r['definition_sha256']!==hash('sha256',serialize($by[(int)$r['query_id']])))throw new RuntimeException('definition fingerprint mismatch');
    if($r['strategy_candidate']!==null&&($r['cache_enabled']||$r['polarity']!=='positive'||!$r['macro_registered']))throw new RuntimeException('unqualified strategy');
    $seen[$k]=$r;
}
cq_check(true,'exact native hashes and nonauthorizing candidates');
cq_check(($seen['350:include']['strategy_candidate']??null)==='positive_include_empty_guard','package include discovered without ID selection');
cq_check(($seen['323:object_ids']['strategy_candidate']??null)==='object_terms_include','weekday relationship discovered without ID selection');
cq_check(($seen['351:object_ids']['strategy_candidate']??null)===null&&in_array('existing_include_intersection_review',$seen['351:object_ids']['blockers'],true),'combined selectors not overwritten');
$q=clone $m->get_query_by_id(350);$q->query['unexpected']=true;
$x=$c::project($by[350],$q,$registry);
cq_check($x[0]['strategy_candidate']===null&&in_array('runtime_definition_drift',$x[0]['blockers'],true),'runtime drift rejected');
$q=clone $m->get_query_by_id(350);$row=$by[350];$a=maybe_unserialize($row['args']);$a['cache_query']=true;$row['args']=serialize($a);$q->cache_query=true;
$x=$c::project($row,$q,$registry);
cq_check($x[0]['strategy_candidate']===null&&in_array('cache_context_review',$x[0]['blockers'],true),'cache requires separate qualification');
$row=$by[350];$a=maybe_unserialize($row['args']);$a['__dynamic_terms']['include']='%unregistered_macro%';$row['args']=serialize($a);$q=clone $m->get_query_by_id(350);$q->dynamic_query=$a['__dynamic_terms'];
$x=$c::project($row,$q,$registry);
cq_check($x[0]['strategy_candidate']===null&&!$x[0]['macro_registered'],'unknown macro cannot qualify');
$p=$c::inventory(array('offset'=>20,'limit'=>10,'snapshot_sha256'=>$full['snapshot_sha256']));
cq_check(!is_wp_error($p)&&$p['items']===array_slice($full['items'],20,10),'stable pagination');
cq_check(is_wp_error($c::inventory(array('offset'=>1))),'continuation needs snapshot');
cq_check(is_wp_error($c::inventory(array('snapshot_sha256'=>str_repeat('0',64)))),'stale snapshot rejected');
cq_check(hash('sha256',serialize($m->data->get_raw()))===$hash,'native definitions unchanged');
$uid=get_current_user_id();wp_set_current_user(0);try{cq_check(is_wp_error($c::inventory()),'anonymous denied');}finally{wp_set_current_user($uid);}
unset($full['items']);echo 'CENSUS='.wp_json_encode($full).PHP_EOL;
