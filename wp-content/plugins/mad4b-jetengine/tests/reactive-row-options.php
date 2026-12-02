<?php
define('ABSPATH',__DIR__);
class WP_Error {public function __construct(public $code){} public function get_error_code(){return $this->code;}}
function check($ok,$name){if(!$ok)throw new RuntimeException($name);echo "PASS $name\n";}
$allow=true;$post=(object)['ID'=>10];$saved=[['type'=>'31'],['type'=>'92']];$screen=(object)['base'=>'post'];
function get_post_type($id){return $id===10?'fixture':false;}
function current_user_can($cap,$id){return $GLOBALS['allow']&&$id===10&&$cap==='edit_post';}
function apply_filters($hook,$rows,$type){return $GLOBALS['contracts'];}
function get_post_meta($id,$key,$single){return $single?$GLOBALS['saved']:$GLOBALS['stored_meta'];}
function is_wp_error($v){return $v instanceof WP_Error;}
function do_action($hook,...$args){$GLOBALS['events'][]=[$hook,$args];}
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

// Contract topology is derived dynamically from each group's field names.
$screen->base='post';
$base=array_replace($contract,['storage'=>'native_repeater_array','validate_save'=>true]);
$tail=array_replace($base,['field'=>'detail','selector'=>'type']);
$contracts=[$tail,$base];
$g=$c::registry(10);
check(array_keys($g['contracts'])===['rows/type','rows/detail'],'topological order independent of registration order');
$loop=array_replace($base,['field'=>'name','selector'=>'detail']);
$contracts=[$tail,$base,$loop,array_replace($base,['group'=>'other'])];
$g=$c::registry(10);
check(count($g['blocked'])===3&&array_keys($g['contracts'])===['other/type'],'cycle isolated by group');
$contracts=[$base,$base,$tail];
$g=$c::registry(10);
check($g['blocked']['rows/type']==='DUPLICATE_CONTRACT'&&$g['blocked']['rows/detail']==='BLOCKED_DEPENDENCY','duplicate quarantines downstream');
$contracts=[array_replace($base,['selector'=>'type'])];
check($c::registry(10)['blocked']['rows/type']==='CYCLE_OR_CYCLE_DEPENDENT','self cycle detected');
$contracts=[$base];
$old=[['name'=>'10','type'=>'99','note'=>'original'],['name'=>'11','type'=>'11']];
$reordered=[['name'=>'11','type'=>'11'],['name'=>'10','type'=>'99','note'=>'edited']];
check($c::validate_rows(10,'rows',$old,$reordered)===true,'unchanged legacy pairs survive reorder and unrelated edit');
check($c::validate_rows(10,'rows',$old,array_merge($old,[$old[0]]))->code==='row_context_save_choice_invalid','legacy exemption cannot duplicate invalid pair');
check($c::validate_rows(10,'rows',$old,[['name'=>'10','type'=>'10']])===true,'valid replacement accepted');
check($c::validate_rows(10,'rows',$old,[['name'=>'11','type'=>'10']])->code==='row_context_save_choice_invalid','cross-row mismatched choice denied');
check($c::validate_rows(10,'rows',$old,[['name'=>'','type'=>'99']])->code==='row_context_save_denied','missing parent with nonempty dependent denied');
check($c::validate_rows(10,'rows',$old,[['name'=>'','type'=>'']])===true,'explicit clear permitted');
check($c::validate_rows(10,'rows',$old,[['name'=>'10','type'=>['10']]])->code==='row_context_storage_shape_unresolved','unsupported storage cannot silently coerce');
$contracts=[array_replace($base,['resolver'=>static fn()=>new WP_Error('offline')])];
check($c::validate_rows(10,'rows',$old,$reordered)===true,'provider offline does not erase unchanged legacy choices');
check($c::validate_rows(10,'rows',$old,[['name'=>'10','type'=>'10']])->code==='row_context_save_provider_unavailable','provider offline blocks new dependent choice');
$contracts=[array_replace($base,['resolver'=>static fn()=>['state'=>'RESOLVED','options'=>[['key'=>'10'],['key'=>'10']]]])];
check($c::validate_rows(10,'rows',$old,[['name'=>'10','type'=>'10']])->code==='row_context_save_domain_ambiguous','ambiguous option domain denied');
$contracts=[$base];$stored_meta=[$old];$events=[];
check($c::guard_update(null,10,'rows',$reordered,'')===null,'metadata update allowed for valid preserved pairs');
check($c::guard_update(null,10,'rows',[['name'=>'11','type'=>'10']],'')===false,'metadata update rejects invalid new pair');
check($events[0][0]==='mad4b/jetengine/reactive_row_save_rejected','rejection emits diagnostic without values');
check($c::guard_update(null,10,'unrelated','any','')===null,'unrelated metadata remains untouched');
check($c::guard_add(null,10,'rows',$old,false)===false,'duplicate metadata row denied');
$stored_meta=[];check($c::guard_add(null,10,'rows',[['name'=>'10','type'=>'10']],false)===null,'first valid native repeater add accepted');
$stored_meta=[$old,$old];check($c::guard_update(null,10,'rows',$old,'')===false,'ambiguous duplicate storage held');
$contracts=[$base,$base];$stored_meta=[$old];
check($c::guard_update(null,10,'rows',$reordered,'')===false,'blocked graph rejects changed group');
