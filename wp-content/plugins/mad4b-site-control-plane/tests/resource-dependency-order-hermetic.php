<?php
/** Pure resource dependency ordering/group projection. No DB, providers or execution. */
define('ABSPATH',__DIR__.'/');
function dependency_check($ok,$label){if(!$ok)throw new RuntimeException('FAIL: '.$label);echo 'PASS '.$label.PHP_EOL;}
require_once dirname(__DIR__).'/includes/class-mad4b-scp-resource-dependencies.php';
$c='MAD4B_SCP_Resource_Dependencies';
$nodes=array('A','B','C','D','E');
$edges=array(array('from'=>'A','to'=>'B'),array('from'=>'B','to'=>'C'),array('from'=>'D','to'=>'C'));
$o=$c::order($nodes,$edges);
dependency_check($o['layers']===array(array('C','E'),array('B','D'),array('A')),'acyclic dependencies are dependency-first and stably ordered');
dependency_check($o['ordered_count']===5&&$o['cycles']===array()&&$o['execution_ready']===false,'acyclic order is complete but never execution-ready');

$cycle_edges=array(array('from'=>'A','to'=>'B'),array('from'=>'B','to'=>'A'),array('from'=>'C','to'=>'B'),array('from'=>'D','to'=>'C'),array('from'=>'E','to'=>'D'));
$cyclic=$c::order($nodes,$cycle_edges);
dependency_check($cyclic['cycles']===array(array('A','B')),'strongly connected cycle identified exactly');
dependency_check($cyclic['blocked_by_cycle']===array('C','D','E')&&$cyclic['ordered_count']===0,'downstream blocked consumers distinguished from cycle nodes');

$self=$c::order(array('self'),array(array('from'=>'self','to'=>'self')));
dependency_check($self['cycles']===array(array('self')),'self-cycle identified');
$bad=$c::order(array('A','B'),array(array('from'=>'A','to'=>'foreign'),array('from'=>'unknown','to'=>'B')));
dependency_check($bad['layers']===array(array('A','B')),'edges outside local inventory do not invent nodes');

$group=$c::group_plan($nodes,$cycle_edges);
dependency_check($group['contract']==='mad4b.resource-group-plan.v1'&&$group['all_edges_preserved']===true,'group plan preserves original graph edges');
dependency_check($group['group_count']===4&&count($group['cyclic_groups'])===1&&$group['groups_requiring_review']>=1,'group plan condenses one SCC and flags unresolved consumers');
dependency_check($group['complete_graph']===false&&$group['execution_ready']===false&&$group['authorizing']===false,'group plan never claims complete inventory or execution authority');

$deferred_edges=array(
 array('from'=>'A','to'=>'A','evidence'=>'field_option_source'),
 array('from'=>'A','to'=>'B','evidence'=>'dynamic_expression_reference_candidate'),
);
$deferred=$c::group_plan(array('A','B'),$deferred_edges);
$ga=array_values(array_filter($deferred['groups'],static function($g){return in_array('A',$g['members'],true);}))[0];
dependency_check($ga['internal_references'][0]['phase_candidate']==='deferred_binding_review'&&$ga['internal_references'][0]['defer_qualified']===false,'internal deferred binding remains a review candidate, never auto-qualified');
dependency_check(in_array('expression_runtime_review',$ga['review_reasons'],true)&&$deferred['execution_ready']===false,'dynamic expression reference blocks group execution');

// Reject malformed input gracefully by ignoring untrusted edge endpoints; preserve determinism.
$permuted=$c::order(array('E','D','C','B','A'),array_reverse($edges));
dependency_check($permuted['layers']===$o['layers'],'resource dependency ordering is input-order independent');

// Stored native widget references are typed, not arbitrary numeric matches.
$widget=static fn($type,$settings)=>['widgetType'=>$type,'settings'=>$settings];
$tree=[
 $widget('template',['template_id'=>'45']),
 ['elType'=>'container','elements'=>[
  $widget('shortcode',['shortcode'=>'[elementor-template id="78"]']),
  $widget('jet-listing-grid',['lisitng_id'=>'45','custom_query'=>true,'custom_query_id'=>45]),
  $widget('jet-smart-filters-select',['filter_id'=>[45,46],'content_provider'=>'jet-engine']),
 ]],
 $widget('template',['template_id'=>123,'__dynamic__'=>['template_id'=>'dynamic']]),
 $widget('template',['template_id'=>'045']),
 $widget('template',['template_id'=>'9999999999999999999999999']),
 $widget('shortcode',['shortcode'=>'[elementor-template id=79]']),
 $widget('shortcode',['shortcode'=>"[elementor-template id='80']"]),
 $widget('shortcode',['shortcode'=>'[elementor-template id="81"]','__dynamic__'=>['shortcode'=>'dynamic']]),
 $widget('shortcode',['shortcode'=>'[other id="82"]']),
];
$literal_edges=[];$signals=['dynamic_bindings'=>0,'provider_references'=>[]];
$contracts=['jet-smart-filters-select'=>['filter_id'=>true,'content_provider'=>true]];
$parser=new ReflectionMethod($c,'widgets');
$parser->invokeArgs(null,[&$literal_edges,'elementor_template:101',$tree,$contracts,&$signals]);
$keys=array_map(static fn($e)=>$e['target_family'].':'.$e['reference'],$literal_edges);sort($keys);
$expected=['elementor_template:45','elementor_template:78','elementor_template:79','elementor_template:80','listing:45','query:45','smart_filter:45','smart_filter:46'];sort($expected);
dependency_check($keys===$expected,'literal template controls and shortcodes preserve typed identities and reject invalid or dynamic IDs');
dependency_check($signals['dynamic_bindings']===2,'dynamic widget references remain observations');
$nested=array_values(array_filter($literal_edges,static fn($e)=>$e['reference']==='78'))[0];
dependency_check($nested['path']==='elements.1.elements.0.shortcode','nested shortcode retains exact source path');

// Exact typed roots with shared numeric IDs and cycles.
$impact_nodes=[];
foreach(['query:45','listing:45','smart_filter:45','elementor_template:45','elementor_template:78','elementor_template:99','elementor_template:120'] as $key)
 $impact_nodes[$key]=['family'=>explode(':',$key)[0]];
$edge=static fn($from,$to,$state='local_identity_resolved')=>['from'=>$from,'to'=>$to,'state'=>$state,'evidence'=>'fixture_literal','path'=>'elements.0'];
$impact_edges=[
 $edge('listing:45','query:45'),$edge('smart_filter:45','query:45'),
 $edge('elementor_template:78','listing:45'),$edge('elementor_template:78','smart_filter:45'),
 $edge('elementor_template:99','elementor_template:78'),
 $edge('elementor_template:78','elementor_template:99'),
 $edge('elementor_template:120','elementor_template:45'),
 $edge('elementor_template:120','query:45','ambiguous'),
];
$impact=$c::observed_reverse_impact('query:45',$impact_nodes,$impact_edges);
$consumers=array_column($impact['consumers'],null,'node');
dependency_check(array_keys($consumers)===['listing:45','smart_filter:45','elementor_template:78','elementor_template:99'],'typed reverse impact traverses direct and transitive consumers without merging numeric IDs');
dependency_check($consumers['elementor_template:99']['distance']===3&&$consumers['elementor_template:78']['via']==='listing:45','shortest observed predecessor chain is stable');
dependency_check($impact['family_counts']===['elementor_template'=>2,'listing'=>1,'smart_filter'=>1]&&!$impact['complete_graph']&&!$impact['authorizing'],'reverse diagnostics preserve family counts and nonauthorizing status');
dependency_check($impact===$c::observed_reverse_impact('query:45',array_reverse($impact_nodes,true),array_reverse($impact_edges)),'reverse diagnostics invariant to input enumeration order');
foreach(['listing:45','smart_filter:45'] as $key){
 $other=$c::observed_reverse_impact($key,$impact_nodes,$impact_edges);
 dependency_check(array_column($other['consumers'],'node')===['elementor_template:78','elementor_template:99'],'reverse impact accepts exact '.$key.' root');
}
dependency_check($c::observed_reverse_impact('elementor_template:45',$impact_nodes,$impact_edges)['family_counts']===['elementor_template'=>1],'template with same numeric ID has independent impact');
dependency_check($c::observed_reverse_impact('query:404',$impact_nodes,$impact_edges)['consumers']===[],'missing diagnostic root never invents consumers');

$refs=$c::authored_document_references($tree);
$actual=array_map(static fn($r)=>$r['target_family'].':'.$r['reference'],$refs);sort($actual);
dependency_check($actual===['elementor_template:45','elementor_template:78','elementor_template:79','elementor_template:80','listing:45'],'public document graph uses only typed native template and listing controls');
dependency_check($c::authored_document_references([])===[],'empty definition has no invented references');
echo "RESOURCE_DEPENDENCY_ORDER_HERMETIC: PASS".PHP_EOL;

$conditionalTree=[
 $widget('jet-listing-grid',['lisitng_id'=>'45','custom_query'=>true,'custom_query_id'=>47,'__dynamic__'=>['custom_query'=>'native-tag']]),
 $widget('jet-listing-grid',['lisitng_id'=>'45','custom_query'=>false,'custom_query_id'=>48]),
 $widget('jet-listing-grid',['lisitng_id'=>'45','custom_query'=>true,'custom_query_id'=>49]),
 $widget('jet-smart-filters-select',['filter_id'=>50,'content_provider'=>'jet-engine','__dynamic__'=>['content_provider'=>'native-tag']]),
];
$conditionalEdges=[];$conditionalSignals=['dynamic_bindings'=>0,'provider_references'=>[]];
$parser->invokeArgs(null,[&$conditionalEdges,'elementor_template:101',$conditionalTree,$contracts,&$conditionalSignals]);
$queries=array_values(array_filter($conditionalEdges,static fn($e)=>$e['target_family']==='query'));
dependency_check(array_column($queries,'reference')===['49'],'dynamic or disabled query activation does not certify stored query ID');
dependency_check($conditionalSignals['provider_references']===[]&&$conditionalSignals['dynamic_bindings']===2,'dynamic filter provider not counted as a literal provider');
dependency_check(count(array_filter($conditionalEdges,static fn($e)=>$e['target_family']==='smart_filter'))===1,'independent literal filter reference retained');

// The observed Elementor Pro shortcode owner exposes id and optional css.
class Fixture_Template_Shortcode_Owner {
 public function shortcode($attrs=[]){throw new RuntimeException('shortcode must not execute');}
}
class_alias('Fixture_Template_Shortcode_Owner','ElementorPro\\Modules\\Library\\Classes\\Shortcode');
$GLOBALS['shortcode_tags']['elementor-template']=[new Fixture_Template_Shortcode_Owner,'shortcode'];
$shortcodeTree=[
 $widget('shortcode',['shortcode'=>'[elementor-template id="91" css="true"] [elementor-template css="false" id=92]']),
 $widget('text-editor',['editor'=>'<p>[elementor-template id="93"]</p>']),
 $widget('text-editor',['editor'=>'[[elementor-template id="94"]] [elementor-template id=95 id=96] [elementor-template id=97 other=1]']),
 $widget('text-editor',['editor'=>'[elementor-template id="98"]','__dynamic__'=>['editor'=>'dynamic']]),
 $widget('text-editor',['editor'=>'[elementor-template id=099] [elementor-template id=999999999999999999999999]']),
];
$found=$c::authored_document_references($shortcodeTree);
dependency_check(array_column($found,'reference')===['91','92','93'],'registered native shortcode supports composite literal references and css attribute');
dependency_check($found[0]['path']!==$found[1]['path'],'composite shortcode occurrence paths distinct');
$GLOBALS['shortcode_tags']['elementor-template']=static function(){throw new RuntimeException('foreign callback must not execute');};
dependency_check($c::authored_document_references($shortcodeTree)===[],'replaced callback does not qualify extended shortcode contract');
unset($GLOBALS['shortcode_tags']['elementor-template']);
dependency_check($c::authored_document_references($shortcodeTree)===[],'absent callback does not qualify extended shortcode contract');

$GLOBALS['shortcode_tags']['elementor-template']=[new Fixture_Template_Shortcode_Owner,'shortcode'];
$nestedTree=[
 $widget('accordion',['items'=>[
  ['content'=>'[elementor-template id=201]'],
  ['content'=>'[elementor-template id=202]','__dynamic__'=>['content'=>'dynamic']],
  ['nested'=>['editor'=>'[elementor-template id=203]']],
  ['css_class'=>'[elementor-template id=204]'],
 ],'hidden_items'=>[['content'=>'[elementor-template id=205]']],'__dynamic__'=>['hidden_items'=>'dynamic']]),
 $widget('text-editor',['editor'=>'[elementor-template id=206]']),
 $widget('shortcode',['shortcode'=>'[elementor-template id=207]']),
 $widget('html',['html'=>'<p>[elementor-template id=208]</p>']),
];
$found=$c::authored_document_references($nestedTree);
dependency_check(array_column($found,'reference')===['201','203','206','207','208'],'nested content and repeater references discovered without dynamic or unrelated values');
dependency_check(count(array_unique(array_column($found,'path')))===5,'nested references have unique paths without duplicate direct controls');
dependency_check(str_contains($found[0]['path'],'items.0.content'),'repeater reference retains authored path');
unset($GLOBALS['shortcode_tags']['elementor-template']);
dependency_check(array_column($c::authored_document_references($nestedTree),'reference')===['207'],'unavailable native contract preserves only prior exact shortcode behavior');
