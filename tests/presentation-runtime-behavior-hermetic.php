<?php
define('ABSPATH',__DIR__.'/');
require dirname(__DIR__).'/wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-presentation-integrity.php';
$c='MAD4B_SCP_Presentation_Runtime_Behavior';
function check($ok,$name){if(!$ok)throw new RuntimeException($name);}
function apply_filters($name,$default,$context){return $GLOBALS['test_adapters']??$default;}
function metadata_exists($type,$id,$key){return $key==='zero';}
function get_metadata($type,$id,$key,$single){return 0;}
foreach([false,0,'0'] as $v)check($c::data_state(true,$v)['state']==='AVAILABLE','zero/false are values');
check($c::data_state(true,'')['state']==='EMPTY'&&$c::data_state(true,[])['state']==='EMPTY','typed emptiness');
check($c::data_state(true,null)['state']==='UNRESOLVED'&&$c::data_state(false,null)['state']==='MISSING','null not missing');
check($c::native_meta_state('post',1,'zero')['state']==='AVAILABLE'&&$c::native_meta_state('post',1,'absent')['state']==='MISSING','native metadata existence');
$e=['component_key'=>'element-instance','context_digest'=>'site-language-viewport-object','complete'=>true,'visibility'=>'visible','data_state'=>'AVAILABLE'];
$a=['component_key'=>$e['component_key'],'context_digest'=>$e['context_digest'],'complete'=>true,'lifecycle'=>'settled','visible'=>true,'rendered'=>true,'data_matches'=>true];
$cases=[
 ['visible',$e,$a,'VERIFIED_VISIBLE'],
 ['not applicable but visible',array_replace($e,['eligibility'=>'not_applicable']),$a,'UNEXPECTED_VISIBLE'],
 ['not applicable absent',array_replace($e,['eligibility'=>'not_applicable']),array_replace($a,['visible'=>false]),'NOT_APPLICABLE'],
 ['hidden',array_replace($e,['visibility'=>'hidden','visibility_reason'=>'parent']),array_replace($a,['visible'=>false]),'EXPECTED_HIDDEN'],
 ['responsive',array_replace($e,['visibility'=>'hidden','visibility_reason'=>'responsive']),array_replace($a,['visible'=>false]),'RESPONSIVE_HIDDEN'],
 ['empty hidden',array_replace($e,['visibility'=>'hidden','visibility_reason'=>'empty','data_state'=>'EMPTY']),array_replace($a,['visible'=>false]),'EXPECTED_EMPTY'],
 ['false empty policy',array_replace($e,['visibility'=>'hidden','visibility_reason'=>'empty']),array_replace($a,['visible'=>false]),'UNRESOLVED'],
 ['fallback not rendered',array_replace($e,['fallback_required'=>true]),array_replace($a,['fallback_verified'=>true,'rendered'=>false]),'FALLBACK_FAILURE'],
 ['unexpected visible',array_replace($e,['visibility'=>'hidden','visibility_reason'=>'parent']),$a,'UNEXPECTED_VISIBLE'],
 ['pending',$e,array_replace($a,['lifecycle'=>'pending']),'PENDING_RENDER'],
 ['render failure',$e,array_replace($a,['visible'=>false]),'RENDER_FAILURE'],
 ['query failure',array_replace($e,['data_state'=>'QUERY_ERROR']),$a,'QUERY_FAILURE'],
 ['missing reference',array_replace($e,['data_state'=>'REFERENCE_BROKEN']),$a,'BROKEN_DEPENDENCY'],
 ['fallback',array_replace($e,['data_state'=>'MISSING','fallback_required'=>true]),array_replace($a,['fallback_verified'=>true]),'FALLBACK_VERIFIED'],
 ['fallback failure',array_replace($e,['fallback_required'=>true]),array_replace($a,['fallback_verified'=>false]),'FALLBACK_FAILURE'],
 ['data mismatch',$e,array_replace($a,['data_matches'=>false]),'DATA_MISMATCH'],
 ['interaction failure',$e,array_replace($a,['interaction_verified'=>false]),'INTERACTION_FAILURE'],
 ['unresolved interaction',array_replace($e,['interaction_required'=>true]),$a,'UNRESOLVED'],
 ['context mismatch',$e,array_replace($a,['context_digest'=>'different']),'UNRESOLVED'],
 ['instance mismatch',$e,array_replace($a,['component_key'=>'different']),'UNRESOLVED'],
 ['incomplete',$e,array_replace($a,['complete'=>false]),'UNRESOLVED'],
 ['invalid native data',array_replace($e,['data_state'=>'INVALID']),$a,'DATA_MISMATCH'],
 ['missing settled evidence',$e,array_replace($a,['lifecycle'=>'unknown']),'UNRESOLVED'],
 ['unknown fallback evidence',array_replace($e,['fallback_required'=>true]),$a,'UNRESOLVED'],
 ['relation missing',array_replace($e,['data_state'=>'RELATION_MISSING']),$a,'BROKEN_DEPENDENCY'],
 ['pending data',array_replace($e,['data_state'=>'PENDING']),$a,'PENDING_RENDER'],
];
foreach($cases as [$name,$expected,$actual,$class]){
 $r=$c::compare($expected,$actual);
 check($r['classification']===$class,$name);
 check($r['blocking']===($r['status']!=='verified'),$name.' blocking');
}
$integrity='MAD4B_SCP_Presentation_Integrity_V1';
check($integrity::evaluate_runtime_behavior(['provider'=>'custom','component_key'=>$e['component_key']],['context_digest'=>$e['context_digest']],$a)['result']['classification']==='UNRESOLVED','missing adapter');
$GLOBALS['test_adapters']=['custom'=>static fn($component,$context)=>$e];
check($integrity::evaluate_runtime_behavior(['provider'=>'custom','component_key'=>$e['component_key']],['context_digest'=>$e['context_digest']],$a)['result']['classification']==='VERIFIED_VISIBLE','registered provider');
check($integrity::evaluate_runtime_behavior(['provider'=>'custom','component_key'=>'different'],['context_digest'=>$e['context_digest']],$a)['result']['classification']==='UNRESOLVED','adapter identity mismatch');
echo 'PRESENTATION_RUNTIME_BEHAVIOR: PASS '.count($cases)." comparator cases, typed data, native metadata, provider registration\n";

$n=['widgetType'=>'nested-tabs','id'=>'tabs','settings'=>['tabs'=>[['_id'=>'ta','tab_title'=>'A'],['_id'=>'tb','tab_title'=>'B']],'tabs_direction'=>'horizontal'],'elements'=>[['id'=>'a','settings'=>['local'=>'A']],['id'=>'b','settings'=>['local'=>'B']]]];
foreach([[true,true,'unchanged',['a','b']],[true,false,'projected',['a']],[false,true,'projected',['b']],[false,false,'empty',[]]] as [$a,$b,$state,$ids]){
 $r=$c::project_nested_tabs($n,['a'=>$a?'allow':'deny','b'=>$b?'allow':'deny']);
 check($r['state']===$state,'state');check(array_column($r['node']['elements']??[],'id')===$ids,'panel order');
 if($ids){check(array_column($r['node']['settings']['tabs'],'_id')===array_map(fn($id)=>'t'.$id,$ids),'title pairing');check($r['node']['settings']['tabs_direction']==='horizontal','style preserved');}
}
foreach([['a'=>'allow'],['a'=>'deny','b'=>'unknown'],['a'=>'deny','b'=>'allow','c'=>'deny']] as $g)check($c::project_nested_tabs($n,$g)===['state'=>'unresolved','node'=>$n],'unknown preserved');
$d=$n;$d['elements'][1]['id']='a';check($c::project_nested_tabs($d,['a'=>'allow','b'=>'deny'])['state']==='unresolved','duplicate');
$d=$n;$d['settings']['__dynamic__']['tabs']='tag';check($c::project_nested_tabs($d,['a'=>'allow','b'=>'deny'])['state']==='unresolved','dynamic title control');
echo "NESTED_TABS_PROJECTION: PASS 9 cases\n";


$tree_tab=['id'=>'tabs','widgetType'=>'nested-tabs','settings'=>['tabs'=>[['_id'=>'ta'],['_id'=>'tb']]],'elements'=>[['id'=>'a'],['id'=>'b']]];
$tree_doc=[['id'=>'root','elements'=>[$tree_tab,['id'=>'sibling','settings'=>['text'=>'local']]]]];
$tree_filtered=$c::project_nested_tabs_tree($tree_doc,fn($node)=>$c::project_nested_tabs($node,['a'=>'deny','b'=>'allow']));
check(array_column($tree_filtered[0]['elements'][0]['elements'],'id')===['b'],'tree exact pair');
check($tree_filtered[0]['elements'][1]===$tree_doc[0]['elements'][1],'tree sibling preserved');
check($tree_doc[0]['elements'][0]===$tree_tab,'tree input immutable');
$tree_empty=$c::project_nested_tabs_tree($tree_doc,fn($node)=>$c::project_nested_tabs($node,['a'=>'deny','b'=>'deny']));
check($tree_empty[0]['id']==='root'&&count($tree_empty[0]['elements'])===1,'tree parent remains');
check($c::project_nested_tabs_tree($tree_doc,fn($node)=>['state'=>'unresolved','node'=>$node])===$tree_doc,'tree unresolved');
check($c::project_nested_tabs_tree($tree_doc,fn($node)=>throw new RuntimeException('provider'))===$tree_doc,'tree provider failure');
echo "NESTED_TABS_TREE: PASS 6 cases\n";
