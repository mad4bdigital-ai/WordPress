<?php
define('ABSPATH',__DIR__.'/');
require dirname(__DIR__).'/wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-resource-dependencies.php';
function add_filter(...$a){}
require dirname(__DIR__).'/wp-content/plugins/mad4b-experience/src/presentation/modules/378-mad4b-native-nested-tabs.php';
function ck($v,$m){if(!$v)throw new RuntimeException($m);}
$c='MAD4B_Native_Nested_Tabs_Presentation';$r=['MAD4B_SCP_Resource_Dependencies','authored_document_references'];
$template=static fn($id)=>['widgetType'=>'template','settings'=>['template_id'=>(string)$id]];
$grid=['widgetType'=>'jet-listing-grid','settings'=>['lisitng_id'=>'30','custom_query'=>'yes','custom_query_id'=>'404']];
$root=[$template(10),$template(10),['widgetType'=>'shortcode','settings'=>['shortcode'=>'[elementor-template id="20"]']]];
$docs=['elementor_template:10'=>[$grid,$template(20)],'elementor_template:20'=>[$template(10)],'listing:30'=>[['widgetType'=>'jet-listing-grid','settings'=>['custom_query'=>'yes','custom_query_id'=>'405']]]];
$load=static fn($f,$id)=>$docs[$f.':'.$id]??null;
$p=$c::transitive_document_dependencies($root,[],$r,$load);
ck($p['visited_references']===3,'cycle and shared references');
ck(in_array('query_id:404',$p['dependencies'],true)&&in_array('query_id:405',$p['dependencies'],true),'nested listing queries');
ck($p['unresolved_references']===[]&&!$p['coverage_complete'],'no negative certification');
$p=$c::transitive_document_dependencies([$template(99)],[],$r,$load);
ck($p['unresolved_references']===['template:99'],'missing typed child');
$p=$c::transitive_document_dependencies($root,[],$r,$load,fn()=>false);ck($p['budget_deferred']===true,'budget');
$d=$template(10);$d['settings']['__dynamic__']['template_id']='tag';
ck($r([$d])===[],'dynamic ref not literal');
echo "TRANSITIVE_DOCUMENT_DEPENDENCIES: PASS 6 cases\n";
