<?php
define('ABSPATH',__DIR__);
require dirname(__DIR__).'/modules/field-edit/module.php';
class WP_Error { public function __construct(public $code,...$rest){} }
function is_wp_error($r){return $r instanceof WP_Error;}
function get_post($id){return (object)['post_type'=>'fixture','ID'=>$id];}
function current_user_can(...$args){return true;}
function get_taxonomy($key){return (object)['show_in_rest'=>true,'cap'=>(object)['assign_terms'=>'assign']];}
function is_object_in_taxonomy(...$args){return true;}
function term_exists($id,$key){return in_array($id,[1,2,3],true);}
function home_url(){return 'fixture';}
function wp_get_object_terms(...$args){return $GLOBALS['ids'];}
function wp_add_object_terms($id,$values,$key){return $GLOBALS['ids']=array_values(array_unique(array_merge($GLOBALS['ids'],$values)));}
function wp_remove_object_terms($id,$values,$key){$GLOBALS['ids']=array_values(array_diff($GLOBALS['ids'],$values));return true;}
function check($b){if(!$b)throw new RuntimeException('field change regression');}
$ids=[1,2];
$a=['post_id'=>5,'field'=>'topics','mode'=>'add','value'=>[2,3]];
$call=[MAD4B_Field_Edit::class,'run'];
$p=$call($a);
check($p['changed'] && !$p['applied'] && $ids===[1,2]);
$apply=$a+['revision'=>$p['revision']];
check($call($apply)['applied'] && $ids===[1,2,3]);
check($call($apply)->code==='field_changed');
check(!$call($a)['changed']);
$a['mode']='remove';
$a['value']=[2];
check($call($a+['revision'=>$call($a)['revision']])['applied'] && $ids===[1,3]);
$a['value']=[1,99];
check(is_wp_error($call($a)) && $ids===[1,3]);
echo "PASS preview, additive, stale, duplicate, remove, invalid term\n";

function get_registered_meta_keys($type,$subtype=''){
 return $subtype==='' ? ['gallery'=>['show_in_rest'=>['name'=>'photos'],'single'=>true]] :
 ['repeater'=>['show_in_rest'=>true,'single'=>true], 'multi'=>['show_in_rest'=>true,'single'=>false],
  '_protected'=>['show_in_rest'=>true,'single'=>true], 'readonly'=>['show_in_rest'=>true,'single'=>true]];
}
function is_protected_meta($key,$type){return $key==='_protected';}
function get_post_type_object($type){return (object)['show_in_rest'=>true,'rest_namespace'=>'wp/v2','rest_base'=>'fixture'];}
class WP_REST_Post_Meta_Fields {
 function __construct($type){}
 function get_field_schema(){return ['properties'=>[
  'photos'=>['type'=>'array','items'=>['type'=>'integer']],
  'repeater'=>['type'=>'array','items'=>['type'=>'object','properties'=>['title'=>['type'=>'string']]]],
  'multi'=>['type'=>'array','items'=>['type'=>'string']],
  'readonly'=>['type'=>'string','readonly'=>true],
 ]];}
 function get_value($id,$request){return $GLOBALS['meta_values'];}
}
class WP_REST_Request {
 public $body;
 function __construct($method,$route){}
 function set_body_params($body){$this->body=$body;}
}
function rest_validate_value_from_schema($value,$schema,$name){
 if($schema['type']==='array'&&!is_array($value))return new WP_Error('invalid_schema');
 foreach((array)$value as $v){
  if(($schema['items']['type']??'')==='integer'&&!is_int($v))return new WP_Error('invalid_schema');
 }
 return true;
}
function rest_sanitize_value_from_schema($value,$schema,$name){return $value;}
function rest_do_request($request){
 $GLOBALS['meta_values']=array_replace($GLOBALS['meta_values'],$request->body['meta']);
 return new class {function is_error(){return false;}};
}
$meta_values=['photos'=>[1,2],'repeater'=>[['title'=>'old']],'multi'=>['a']];
foreach(['gallery'=>[2,3],'repeater'=>[['title'=>'new']],'multi'=>['a','b']] as $field=>$value){
 $input=['post_id'=>5,'field'=>$field,'mode'=>'set','value'=>$value];
 $before=$meta_values;
 $preview=$call($input);
 check($preview['changed']&&!$preview['applied']&&$meta_values===$before);
 check($call($input+['revision'=>$preview['revision']])['applied']);
 check($meta_values[$field==='gallery'?'photos':$field]===$value);
 check($call($input+['revision'=>$preview['revision']])->code==='field_changed');
 check(!$call($input)['changed']);
}
foreach(['gallery'=>['invalid'],'repeater'=>'invalid','_protected'=>'x','readonly'=>'x','unknown'=>'x'] as $field=>$value){
 $before=$meta_values;
 check(is_wp_error($call(['post_id'=>5,'field'=>$field,'mode'=>'set','value'=>$value])));
 check($meta_values===$before);
}
echo "PASS native REST alias, array/object repeater, multi-value meta, invalid schema, protected and read-only fields\n";
