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
