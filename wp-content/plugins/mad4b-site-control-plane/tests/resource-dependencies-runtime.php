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

$e1=array('from'=>'a','to'=>'b','evidence'=>'field_option_source');
$e2=array('from'=>'b','to'=>'a','evidence'=>'query_post_type_control');
$e3=array('from'=>'c','to'=>'b','evidence'=>'consumer');
$e4=array('from'=>'d','to'=>null,'state'=>'outside_inventory_or_missing');
$e5=array('from'=>'e','to'=>'d');
$e6=array('from'=>'f','to'=>'f','evidence'=>'unknown');
$e7=array('from'=>'g','to'=>null,'state'=>'registered_wordpress_object_outside_inventory');
$nodes=array('a','b','c','d','e','f','g','h');$edges=array($e1,$e2,$e3,$e4,$e5,$e6,$e7);
$g=MAD4B_SCP_Resource_Dependencies::group_plan($nodes,$edges);
rd_check($g['group_count']===7&&$g['ordered_group_count']===7&&$g['ordered_resource_count']===8,'condensed groups cover every resource');
$by=array();foreach($g['groups'] as $group)foreach($group['members'] as $n)$by[$n]=$group;
rd_check($by['a']['members']===array('a','b')&&$by['c']['layer']>$by['a']['layer'],'cycle group precedes consumer');
rd_check(count($by['a']['internal_references'])===2&&$g['all_edges_preserved'],'original internal references retained');
rd_check($by['a']['hypothetical_base_order']['layers']===array(array('a'),array('b'))&&!$by['a']['hypothetical_base_order']['remaining_cycles'],'late binding hypothesis breaks example cycle');
rd_check($by['a']['internal_references'][0]['defer_qualified']===false&&!$by['a']['execution_ready'],'late binding not automatically qualified');
rd_check($by['f']['hypothetical_base_order']['remaining_cycles']===array(array('f')),'unknown self cycle remains blocked');
rd_check(in_array('unresolved_reference',$by['d']['review_reasons'],true)&&in_array('prerequisite_group_review',$by['e']['review_reasons'],true),'unresolved dependency review propagates');
rd_check(in_array('external_provider_review',$by['g']['review_reasons'],true),'external registered object still requires review');
rd_check(!$by['h']['review_reasons']&&!$by['h']['execution_ready'],'no known blocker not equivalent to authorization');
$rev=MAD4B_SCP_Resource_Dependencies::group_plan(array_reverse($nodes),array_reverse($edges));
rd_check($rev['group_layers']===$g['group_layers']&&array_keys($rev['groups'])===array_keys($g['groups']),'stable group identities and layer ordering');
$summary=$d['group_plan_summary'];
rd_check($summary['ordered_resource_count']===$d['node_count']&&$summary['ordered_group_count']===$summary['group_count'],'live condensed order covers full observed graph');
foreach($d['cyclic_group_plans'] as $cycle){
    rd_check(!$cycle['execution_ready']&&$cycle['hypothetical_base_order']['provider_qualification_required'],'live hypothetical split non-authorizing');
    echo 'CYCLE_BASE='.wp_json_encode(array('members'=>$cycle['members'],'base_order'=>$cycle['hypothetical_base_order'],'prerequisites'=>count($cycle['prerequisite_groups']))).PHP_EOL;
}
echo 'GROUP_SUMMARY='.wp_json_encode($summary).PHP_EOL;
$expression=MAD4B_SCP_Dynamic_Expression_Intelligence::census();
rd_check(!is_wp_error($expression)&&array_sum(array_column($expression['families'],'references'))===$d['expression_reference_count'],'expression census agrees with graph');
rd_check(array_sum($d['expression_reference_states'])===$d['expression_reference_count']&&!$d['expression_candidates_runtime_verified'],'expression candidates classified without runtime claim');
rd_check($d['family_node_counts']['elementor_template']===$expression['families']['elementor_template']['resources'],'all readable native templates included');
rd_check(isset($d['edge_families']['elementor_template->smart_filter'],$d['edge_families']['elementor_template->listing']),'template widget dependencies discovered');
$g=MAD4B_SCP_Resource_Dependencies::group_plan(array('a','b','c'),array(array('from'=>'a','to'=>'b','evidence'=>'dynamic_expression_reference_candidate'),array('from'=>'c','to'=>'a')));
$by=array();foreach($g['groups'] as $group)foreach($group['members'] as $n)$by[$n]=$group;
rd_check(in_array('expression_runtime_review',$by['a']['review_reasons'],true)&&in_array('prerequisite_group_review',$by['c']['review_reasons'],true),'expression candidate review propagates');
$aliases=$d['native_document_alias_count'];
rd_check(is_int($aliases)&&$aliases>=0,'native document alias count exposed');

$direct=MAD4B_SCP_Resource_Dependencies::inspect(array('include_direct_invocations'=>true,'include_diagnostics'=>true));
rd_check(!is_wp_error($direct)&&!$direct['authorizing']&&!$direct['complete_graph'],'direct PHP invocation graph remains non-authorizing');
$sourceInventory=$direct['direct_invocation_source_inventory']??array();
rd_check(isset($sourceInventory['state'],$sourceInventory['snapshot_sha256'])&&$sourceInventory['consumer_coverage_complete']===false,'active source scan is identified as partial consumer coverage');
$literalCalls=count($direct['direct_invocation_candidates']??array());
rd_check($literalCalls===($sourceInventory['literal_invocations']??-1),'literal PHP invocations reconcile with graph candidate nodes');
rd_check(($direct['family_node_counts']['php_direct_invocation']??0)===$literalCalls,'all literal PHP invocations have typed source nodes');
rd_check(count($direct['direct_invocation_dynamic_sites']??array())===($sourceInventory['dynamic_invocations']??-1),'dynamic PHP invocation sites remain explicitly unresolved');

$persisted=$direct['persisted_invocation_source_inventory']??array();
rd_check(isset($persisted['state'],$persisted['snapshot_sha256'])&&$persisted['complete']===false
    &&$persisted['authorizing']===false,'persisted database invocation scan remains partial and non-authorizing');
$persistedLiteral=count($direct['persisted_invocation_candidates']??array());
rd_check($persistedLiteral===($persisted['literal_invocations']??-1),'persisted literal invocation candidates reconcile');
rd_check(($direct['family_node_counts']['database_direct_invocation']??0)===$persistedLiteral,
    'persisted literal invocations have typed database source nodes');
rd_check(count($direct['persisted_invocation_dynamic_sites']??array())===($persisted['dynamic_invocations']??-1),
    'persisted dynamic invocation sites remain explicitly unresolved');
rd_check(is_array($persisted['blockers']??null)&&is_array($persisted['unscanned_surfaces']??null),
    'persisted scan exposes bounded coverage gaps');

if($aliases){
    $templates=MAD4B_SCP_Resource_Registry::inventory(array('family'=>'elementor_template','limit'=>200));
    rd_check(!is_wp_error($templates),'native template family available for alias resolution');
    $unresolved=array_filter($d['unresolved_references'],static fn($e)=>$e['target_family']==='listing'&&$e['reference']==='66390');
    $doc=\Elementor\Plugin::$instance->documents->get(66390);
    if(is_a($doc,'Jet_Listing_Item_Document')&&(int)$doc->get_main_id()===66390)
        rd_check(!$unresolved,'native listing document not reported missing merely by storage type');
}
