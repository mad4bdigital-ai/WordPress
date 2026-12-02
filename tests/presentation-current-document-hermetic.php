<?php
define('ABSPATH',__DIR__);
require dirname(__DIR__).'/wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-presentation-integrity.php';
function wp_json_encode($v){return json_encode($v);}
function get_post($id){return (object)['ID'=>$id,'post_type'=>'elementor_library','post_status'=>$GLOBALS['status']??'publish'];}
function get_post_meta($id,$key,$single){return json_encode($GLOBALS['nodes']);}
function current_user_can($cap){return $cap==='manage_options';}
function apply_filters($hook,$value,...$args){return $GLOBALS['adapters'];}
function check($ok,$name){if(!$ok)throw new RuntimeException($name);}
class MAD4B_SCP_Resource_Dependencies {
 public static $reads=0;
 public static function inspect($input){
  self::$reads++;
  return ['contract'=>'mad4b.resource-dependencies.v1','root'=>$input['root'],'snapshot_sha256'=>str_repeat('d',64),
   'required_nodes'=>['query:17'],'dependent_nodes'=>['page:99'],'complete_graph'=>false];
 }
}
$c='MAD4B_SCP_Presentation_Integrity_V1';
$original_nodes=[['id'=>'container','elType'=>'container','settings'=>['hide_mobile'=>'hidden-mobile'],'elements'=>[
 ['id'=>'first','widgetType'=>'heading','settings'=>['title'=>'A']],
 ['id'=>'second','widgetType'=>'heading','settings'=>['title'=>'B']]
]]];
$GLOBALS['nodes']=$original_nodes;
$rows=$c::document_components(42,$original_nodes)['components'];
$edited=$original_nodes;$edited[0]['elements'][0]['settings']['title']='C';
$changes=$c::document_components(42,$edited)['components'];
check($changes[1]['definition_digest']!==$rows[1]['definition_digest'],'own edit invalidates');
check($changes[2]['definition_digest']===$rows[2]['definition_digest'],'sibling remains');
$edited=$original_nodes;$edited[0]['settings']['hide_mobile']='';
$changes=$c::document_components(42,$edited)['components'];
check($changes[1]['definition_digest']!==$rows[1]['definition_digest']&&$changes[2]['definition_digest']!==$rows[2]['definition_digest'],'ancestor edits invalidate descendants');
$edited=$original_nodes;$edited[0]['elements'][0]['widgetType']='text-editor';
check($c::document_components(42,$edited)['components'][1]['definition_digest']!==$rows[1]['definition_digest'],'type changes invalidate');
$entries=[];
foreach([1,2] as $index){
 $row=$rows[$index];$context=['complete'=>true,'context_digest'=>str_repeat((string)$index,64)];
 $entries[]=['component'=>$row+['provider'=>'fixture'],'context'=>$context,
  'actual'=>['component_key'=>$row['component_key'],'context_digest'=>$context['context_digest'],'definition_digest'=>$row['definition_digest'],
   'complete'=>true,'lifecycle'=>'settled','visible'=>true,'rendered'=>true,'data_matches'=>false]];
}
$GLOBALS['adapter_calls']=0;
$GLOBALS['adapters']=['fixture'=>static function($component,$context){
 $GLOBALS['adapter_calls']++;
 return ['component_key'=>$component['component_key'],'context_digest'=>$context['context_digest'],'complete'=>true,'visibility'=>'visible','data_state'=>'AVAILABLE'];
}];
$r=$c::evaluate_current_document(42,$entries);
check($r['complete']&&count($r['results'])===2&&!$r['certifies_document_coverage'],'batch evaluation without false coverage');
check(MAD4B_SCP_Resource_Dependencies::$reads===1,'single graph discovery per batch');
foreach($r['results'] as $row)check($row['reconciliation_plan']['dependencies']['required_nodes']===['query:17']&&$row['reconciliation_plan']['disposition']==='remediation','native graph linked');
$GLOBALS['nodes'][0]['settings']['hide_mobile']='';
$before=$GLOBALS['adapter_calls'];$r=$c::evaluate_current_document(42,$entries);
check(!$r['complete']&&$GLOBALS['adapter_calls']===$before,'stale definitions skip provider execution');
foreach($r['results'] as $row)check($row['result']['classification']==='UNRESOLVED','stale evidence unresolved');
$GLOBALS['nodes']=$original_nodes;
$before=$GLOBALS['adapter_calls'];
$r=$c::evaluate_current_document(42,[]);
check(!$r['complete']&&!$r['results']&&$before===$GLOBALS['adapter_calls'],'empty observations cannot certify document');
$r=$c::evaluate_current_document(42,[$entries[0],$entries[0]]);
check(!$r['complete']&&count($r['results'])===1,'duplicate context rejected');
$GLOBALS['adapters']=['fixture'=>static function($component,$context){
 $GLOBALS['nodes'][0]['settings']['hide_mobile']='';
 return ['component_key'=>$component['component_key'],'context_digest'=>$context['context_digest'],'complete'=>true,'visibility'=>'visible','data_state'=>'AVAILABLE'];
}];
$r=$c::evaluate_current_document(42,[$entries[0]]);
check(!$r['complete']&&!$r['results']&&$r['reason']==='native_document_changed_during_evaluation','changed native document invalidates batch');
echo "PRESENTATION_CURRENT_DOCUMENT: PASS ancestor revision, type revision, native graph reuse, stale evidence, duplicates and mid-batch change\n";
echo "PASS all isolated assertions complete\n";
