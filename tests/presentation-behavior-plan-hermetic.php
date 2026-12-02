<?php
define('ABSPATH',__DIR__);
require dirname(__DIR__).'/wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-presentation-integrity.php';
function check($ok,$name){if(!$ok)throw new RuntimeException($name);}
function apply_filters($hook,$value,...$args){return $GLOBALS['adapters']??$value;}
$c='MAD4B_SCP_Presentation_Behavior_Plan';
$component=['document_id'=>42,'component_key'=>str_repeat('a',64),'definition_digest'=>str_repeat('b',64),'provider'=>'fixture','binding'=>['private'=>'not-exported']];
$context=['context_digest'=>str_repeat('c',64),'complete'=>true];
$expected=['component_key'=>$component['component_key'],'context_digest'=>$context['context_digest'],'complete'=>true,'visibility'=>'visible','data_state'=>'AVAILABLE'];
$actual=['component_key'=>$component['component_key'],'context_digest'=>$context['context_digest'],'definition_digest'=>$component['definition_digest'],'complete'=>true,'lifecycle'=>'settled','visible'=>true,'rendered'=>true,'data_matches'=>true,'private'=>'not-exported'];
$graph=['contract'=>'mad4b.resource-dependencies.v1','root'=>'elementor_template:42','snapshot_sha256'=>str_repeat('d',64),'complete_graph'=>false,'required_nodes'=>['query:7','listing:3','query:7'],'dependent_nodes'=>['page:99']];
$plan=$c::project($component,$context,$expected,$actual,$graph);
check($plan['identity_bound']&&$plan['disposition']==='verified'&&!$plan['steps'],'verified is no action');
check(!$plan['execution_ready']&&!$plan['authorizing']&&!$plan['mutation_granted'],'not an execution grant');
check($plan['dependencies']['required_nodes']===['listing:3','query:7'],'native graph nodes normalized');
check(!str_contains(json_encode($plan),'not-exported'),'no raw source or runtime values');
$cases=[
 ['BROKEN_DEPENDENCY',['data_state'=>'REFERENCE_BROKEN'],[],'resolve_native_reference'],
 ['QUERY_FAILURE',['data_state'=>'QUERY_ERROR'],[],'inspect_native_query_execution'],
 ['DATA_MISMATCH',[],['data_matches'=>false],'compare_native_data_binding'],
 ['UNEXPECTED_VISIBLE',['visibility'=>'hidden','visibility_reason'=>'responsive'],[],'inspect_native_visibility_layers'],
 ['RENDER_FAILURE',[],['visible'=>false],'inspect_native_render_path'],
 ['FALLBACK_FAILURE',['fallback_required'=>true],['fallback_verified'=>false],'inspect_native_fallback_configuration'],
 ['INTERACTION_FAILURE',[],['interaction_verified'=>false],'inspect_native_interaction_binding'],
];
foreach($cases as [$classification,$e,$a,$route]){
 $p=$c::project($component,$context,array_replace($expected,$e),array_replace($actual,$a),$graph);
 check($p['comparison']['classification']===$classification&&$p['disposition']==='remediation','route '.$classification);
 check($p['steps']===['refresh_dependency_impact',$route,match($classification){
 'BROKEN_DEPENDENCY'=>'verify_dependency_identity','QUERY_FAILURE'=>'inspect_query_dependencies','DATA_MISMATCH'=>'verify_result_semantics','UNEXPECTED_VISIBLE'=>'verify_original_display_conditions','RENDER_FAILURE'=>'compare_dom_and_stylesheet','FALLBACK_FAILURE'=>'verify_empty_state_render','INTERACTION_FAILURE'=>'verify_provider_lifecycle'},'recheck_affected_contexts'],'sequence '.$classification);
}
$pending=$c::project($component,$context,$expected,array_replace($actual,['lifecycle'=>'pending']),$graph);
check($pending['disposition']==='recheck'&&$pending['steps']===['observe_settled_lifecycle'],'pending is not remediation');
$stale=$c::project($component,$context,$expected,array_replace($actual,['definition_digest'=>str_repeat('f',64),'data_matches'=>false]),$graph);
check(!$stale['identity_bound']&&$stale['disposition']==='recheck','stale definition must refresh');
$other=$c::project($component,$context,$expected,$actual,array_replace($graph,['root'=>'elementor_template:43']));
check(!$other['dependencies']['available'],'foreign root not bound');
$invalid=$c::project($component,$context,$expected,$actual,array_replace($graph,['required_nodes'=>['query:7','invalid value']]));
check(!$invalid['dependencies']['available'],'invalid dependency identity is not bound');
$incomplete=$c::project($component,array_replace($context,['complete'=>false]),$expected,$actual,$graph);
check(!$incomplete['identity_bound']&&$incomplete['disposition']==='recheck'&&!$incomplete['execution_ready'],'incomplete context cannot verify or authorize');

check($plan['plan_digest']===$c::project($component,$context,$expected,$actual,$graph)['plan_digest'],'deterministic digest');
$GLOBALS['adapters']=['fixture'=>static fn()=>array_replace($expected,['data_state'=>'QUERY_ERROR'])];
$r=MAD4B_SCP_Presentation_Integrity_V1::evaluate_runtime_behavior($component,$context,$actual,$graph);
check($r['reconciliation_plan']['disposition']==='remediation','integrated planner');
echo "PRESENTATION_BEHAVIOR_PLAN: PASS all remediation routes, verified no-op, pending, revision binding and dependency scope\n";
echo "PASS presentation behavior plan complete\n";
