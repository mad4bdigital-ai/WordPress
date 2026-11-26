<?php
if(!defined('ABSPATH'))exit(1);
require_once dirname(__DIR__).'/includes/class-mad4b-scp-resource-dependencies.php';
function rd_check($ok,$label){if(!$ok)throw new RuntimeException($label);echo 'PASS '.$label.PHP_EOL;}
$r=MAD4B_SCP_Resource_Dependencies::inspect();
rd_check(!is_wp_error($r)&&!$r['authorizing']&&!$r['complete_graph'],'non-authorizing partial graph');
rd_check(array_sum($r['states'])===$r['edge_count'],'all edge outcomes classified');
rd_check(array_sum($r['edge_families'])===$r['edge_count'],'all edge families classified');
rd_check(isset($r['edge_families']['query->post_type'],$r['edge_families']['smart_filter->taxonomy']),'query and filter references observed');
$inv=MAD4B_SCP_Resource_Registry::inventory(array('family'=>'taxonomy','limit'=>200));
$found=false;
foreach($inv['items'] as $row){
    $p=MAD4B_SCP_Resource_Dependencies::inspect(array('root'=>'taxonomy:'.$row['id'],'snapshot_sha256'=>$r['snapshot_sha256']));
    if(is_wp_error($p))throw new RuntimeException($p->get_error_code());
    if(!$p['dependent_nodes'])continue;
    rd_check(count(array_unique($p['dependent_nodes']))===count($p['dependent_nodes'])&&!in_array($p['root'],$p['dependent_nodes'],true),'reverse impact traversal unique and root excluded');
    rd_check(count($p['direct_references'])>0,'direct references returned');
    $found=true;break;
}
rd_check($found,'native reverse impact sample');
rd_check(is_wp_error(MAD4B_SCP_Resource_Dependencies::inspect(array('snapshot_sha256'=>str_repeat('0',64)))),'stale snapshot rejected');
rd_check(is_wp_error(MAD4B_SCP_Resource_Dependencies::inspect(array('root'=>'query:fixture_missing'))),'unknown root rejected');
$uid=get_current_user_id();wp_set_current_user(0);try{rd_check(is_wp_error(MAD4B_SCP_Resource_Dependencies::inspect()),'anonymous denied');}finally{wp_set_current_user($uid);}
echo 'GRAPH='.wp_json_encode($r).PHP_EOL;

$edge=static fn($a,$b)=>array('from'=>$a,'to'=>$b);
$o=MAD4B_SCP_Resource_Dependencies::order(array('a','b','c','d','e','f','g'),array($edge('a','b'),$edge('b','a'),$edge('c','a'),$edge('d','e'),$edge('d','e'),$edge('f','f'),$edge('g',null)));
rd_check($o['layers']===array(array('e','g'),array('d')),'dependency-first layers and duplicate edge handling');
rd_check($o['cycles']===array(array('a','b'),array('f'))&&$o['cycle_node_count']===3,'strongly connected cycle groups including self cycle');
rd_check($o['blocked_by_cycle']===array('c')&&!$o['execution_ready'],'downstream blockage distinct from cycles');
$o=MAD4B_SCP_Resource_Dependencies::order(array('a','b','c'),array($edge('c','b'),$edge('b','a')));
rd_check($o['layers']===array(array('a'),array('b'),array('c'))&&!$o['cycles'],'acyclic chain ordered prerequisites first');
$d=MAD4B_SCP_Resource_Dependencies::inspect(array('include_diagnostics'=>true,'snapshot_sha256'=>$r['snapshot_sha256']));
rd_check(!is_wp_error($d)&&array_sum($d['layer_sizes'])===$d['order_summary']['ordered_count'],'live ordering diagnostics');
rd_check($d['order_summary']['ordered_count']+$d['order_summary']['cycle_nodes']+$d['order_summary']['blocked_by_cycle']===$d['node_count'],'every node accounted for');
rd_check(count($d['unresolved_references'])===array_sum($d['unresolved_by_family']),'all unresolved references accounted for');
rd_check($d['widget_contract_count']>0,'native filter widget contracts discovered');
rd_check($d['dynamic_binding_observations']>0,'dynamic binding inventory without resolution claims');
echo 'CYCLES='.wp_json_encode($d['cycle_groups']).PHP_EOL;
echo 'LAYERS='.wp_json_encode($d['layer_sizes']).PHP_EOL;
$unresolved=array();foreach($d['unresolved_references'] as $e){$k=$e['target_family'].':'.$e['reference'];$unresolved[$k]=($unresolved[$k]??0)+1;}
echo 'UNRESOLVED='.wp_json_encode($unresolved).PHP_EOL;
