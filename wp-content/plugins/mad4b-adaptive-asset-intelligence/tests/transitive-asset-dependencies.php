<?php
define('ABSPATH','/mock/');
require dirname(__DIR__).'/includes/class-mad4b-scp-adaptive-presentation-discovery.php';
$c='MAD4B_SCP_Adaptive_Presentation_Discovery';
$reg=(object)['registered'=>['a'=>(object)['deps'=>['b','missing'],'src'=>'a.js'],'b'=>(object)['deps'=>['a'],'src'=>false]]];
$r=$c::registered_asset_graph($reg,null);
if(!$r['js']['available']||$r['css']['available']||!$r['js']['nodes']['b']['alias'])throw new RuntimeException('registry');
function doc($type,$refs,$js,$css=[],$unknown=[]){return ['post_type'=>$type,'references'=>$refs,'direct_js'=>$js,'direct_css'=>$css,'unresolved_widgets'=>$unknown];}
$d=['source_scan_partial'=>false,'documents'=>[1=>doc('page',['template:2','listing:4'],['a']),2=>doc('elementor_library',['template:3'],[]),3=>doc('elementor_library',['template:2'],[],['not-registered'],['context-widget']),4=>doc('page',[],['wrong'])]];
$x=$c::transitive_asset_inventory($d,$r);
$a=$x['documents'][1];
if($a['document_ids']!==['1','2','3']||$a['document_cycle_nodes']!==['2']||$a['js']['nodes']!==['a','b']||$a['js']['missing']!==['missing']||$a['js']['cycle_nodes']!==['a']||$a['css']['missing']!==['not-registered']||$a['unresolved_references']!==['listing:4']||$a['unresolved_widgets']!==['context-widget']||$x['automatic_asset_removal'])throw new RuntimeException(json_encode($x));
$diamond=$c::dependency_closure(['a'],['a'=>['b','c'],'b'=>['d'],'c'=>['d'],'d'=>[]]);
if($diamond['cycle_nodes']||count($diamond['nodes'])!==4)throw new RuntimeException('diamond not cycle');
echo "PASS native registry evidence, aliases, transitive typed documents, cyclic assets, missing handles, shared diamond, no removal\n";
