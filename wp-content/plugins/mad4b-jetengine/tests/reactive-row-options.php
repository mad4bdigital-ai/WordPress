<?php
define('ABSPATH',__DIR__);
class WP_Error {public function __construct(public $code){}}
function check($ok,$name){if(!$ok)throw new RuntimeException($name);echo "PASS $name\n";}
$allow=true;$post=(object)['ID'=>10];$saved=[['type'=>'31'],['type'=>'92']];$screen=(object)['base'=>'post'];
function get_post_type($id){return $id===10?'fixture':false;}
function current_user_can($cap,$id){return $GLOBALS['allow']&&$id===10&&$cap==='edit_post';}
function apply_filters($hook,$rows,$type){return $GLOBALS['contracts'];}
function get_post_meta($id,$key,$single){return $GLOBALS['saved'];}
function is_admin(){return true;}
function get_current_screen(){return $GLOBALS['screen'];}
require dirname(__DIR__).'/core/class-reactive-row-options.php';
$c=MAD4B_JetEngine_Reactive_Row_Options_V1::class;
$contract=['owner_type'=>'fixture','group'=>'rows','field'=>'type','selector'=>'name','resolver'=>static fn($owner,$row)=>['state'=>'RESOLVED','options'=>[['key'=>$row['name'],'value'=>'Fixture']]]];
$contracts=[$contract];
$field=['type'=>'repeater','name'=>'rows','repeater-fields'=>[['name'=>'type','type'=>'select','is_multiple'=>'false'],['name'=>'name','type'=>'posts','is_multiple'=>false]]];
$args=['fields'=>['type'=>['options'=>['999'=>'old'],'options_callback'=>'old_callback','class'=>'native'],'name'=>['type'=>'posts']]];
$r=$c::prepare($args,$field,null);
check(array_keys($r['fields']['type']['options'])===['',31,92],'saved values seeded exactly, no default assignment');
check(!isset($r['fields']['type']['options_callback'])&&str_contains($r['fields']['type']['class'],'mad4b-reactive-row-target'),'native control marked');
check($r['fields']['name']===$args['fields']['name'],'sibling unchanged');
check($c::prepare($args,array_replace($field,['name'=>'other']),null)===$args,'unrelated group untouched');
check($c::prepare($args,array_replace($field,['repeater_save_separate'=>true]),null)===$args,'unsupported storage untouched');
check($c::resolve(10,'rows/type','31')['options'][0]['key']==='31','registered resolver invoked');
check($c::resolve(10,'rows/type','-1')->code==='row_context_selection_invalid','invalid ID rejected');
check($c::resolve(10,'other/type','31')->code==='row_context_contract_unavailable','unknown contract denied');
$contracts=[$contract,$contract];check($c::contracts(10)===[],'duplicate contract rejected');
$contracts=[$contract];$allow=false;check($c::resolve(10,'rows/type','31')->code==='row_context_contract_unavailable','owner capability required');
$allow=true;$saved=[['type'=>['31']]];check($c::prepare($args,$field,null)===$args,'unsupported stored shape preserved');
$screen->base='edit';check($c::prepare($args,$field,null)===$args,'not active on list screen');
