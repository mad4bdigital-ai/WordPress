<?php
define('ABSPATH','/mock/');
require dirname(__DIR__).'/includes/class-mad4b-scp-adaptive-presentation-discovery.php';
$c='MAD4B_SCP_Adaptive_Presentation_Discovery';
$d=$c::document_asset_inputs([['widgetType'=>'template','settings'=>['template_id'=>'2'],'elements'=>[['widgetType'=>'jet-listing-grid','settings'=>['lisitng_id'=>'3']]]],['widgetType'=>'unknown'],['widgetType'=>'empty']]);
if($d['references']!==['listing:3','template:2'])throw new RuntimeException('reference discovery');
$g=$c::asset_dependency_inventory([1=>$d,2=>['widgets'=>['empty'],'references'=>[]]],['template'=>['css'=>['a'],'js'=>[]],'jet-listing-grid'=>['css'=>['a','b'],'js'=>['c']],'empty'=>['css'=>[],'js'=>[]]],['unknown:runtime_context_required'],false);
$r=$g['documents'][1];
if($r['direct_css']!==['a','b']||$r['direct_js']!==['c']||$r['unresolved_widgets']!==['unknown']||$r['unresolved_references']!==['listing:3']||$g['documents'][2]['unresolved_widgets']!==[]||$g['automatic_asset_removal'])throw new RuntimeException(json_encode($g));
echo "PASS document widget dependencies, shared references, empty declaration, unresolved runtime widget, missing listing and no removal\n";
