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

echo "RESOURCE_DEPENDENCY_ORDER_HERMETIC: PASS".PHP_EOL;
