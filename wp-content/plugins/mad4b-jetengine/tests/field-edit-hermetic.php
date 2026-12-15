<?php
define('ABSPATH',__DIR__);
require dirname(__DIR__).'/modules/field-edit/module.php';
class WP_Error { public function __construct(public $code,...$rest){} }
function is_wp_error($r){return $r instanceof WP_Error;}
function get_post($id){return (object)['post_type'=>'fixture','ID'=>$id];}
function current_user_can(...$args){return !in_array($args[0],$GLOBALS['denied_caps']??[],true);}
function get_taxonomy($key){return (object)['show_in_rest'=>true,'rest_namespace'=>'wp/v2','rest_base'=>'destinations','cap'=>(object)['assign_terms'=>'assign']];}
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

function get_term($id){return $id===17?(object)['term_id'=>17,'taxonomy'=>'destinations']:null;}
class WP_REST_Term_Meta_Fields extends WP_REST_Post_Meta_Fields {}
function wp_get_ability($name){
 if($name==='jetengine/definition-plan'||$name==='jetengine/query-plan'){
  return new class($name) {
   function __construct(public $name){}
   function execute($input){
    $GLOBALS['calls'][]=[$this->name,$input];
    return empty($input['expected_sha256'])?new WP_Error('stale'):['write_qualified'=>false];
   }
  };
 }
 return null;
}
$term=['term_id'=>17,'field'=>'gallery','mode'=>'set','value'=>[8,9]];
$p=$call($term);
check($p['changed']&&!$p['applied']);
check($call($term+['revision'=>$p['revision']])['applied']);
check($meta_values['photos']===[8,9]);
check(is_wp_error($call($term+['post_id'=>5])));
check(is_wp_error($call(array_replace($term,['mode'=>'add']))));
check(is_wp_error($call(array_replace($term,['term_id'=>99]))));
$calls=[];
foreach(['relation','content_type','options_page','post_type','taxonomy','meta_box'] as $kind){
 $a=['mode'=>'configuration_preview','provider'=>'definition','input'=>['resource_kind'=>$kind,'expected_sha256'=>'fixture']];
 $p=$call($a);
 check($p['preview_only']&&!$p['applied']&&$p['plan']['write_qualified']===false);
}
check(count($calls)===6);
$a=['mode'=>'configuration_preview','provider'=>'query','input'=>['query_id'=>'1','expected_sha256'=>'fixture']];
check($call($a)['provider']==='jetengine/query-plan');
check(is_wp_error($call($a+['revision'=>str_repeat('a',64)])));
check(is_wp_error($call(array_replace($a,['provider'=>'jetengine/update-existing-query']))));
check(is_wp_error($call(array_replace($a,['provider'=>'settings']))));
check($call(array_replace($a,['input'=>[]]))->code==='stale');
echo "PASS term meta, resource planner reuse, provider errors, no unqualified config writes\n";

$before=$meta_values;$calls_before=$calls;$ids_before=$ids;
foreach ([
 ['manage_options',['post_id'=>5,'field'=>'gallery','mode'=>'set','value'=>[10]]],
 ['edit_post',['post_id'=>5,'field'=>'gallery','mode'=>'set','value'=>[10]]],
 ['edit_post_meta',['post_id'=>5,'field'=>'gallery','mode'=>'set','value'=>[10]]],
 ['edit_term',['term_id'=>17,'field'=>'gallery','mode'=>'set','value'=>[10]]],
 ['edit_term_meta',['term_id'=>17,'field'=>'gallery','mode'=>'set','value'=>[10]]],
 ['assign',['post_id'=>5,'field'=>'topics','mode'=>'add','value'=>[2]]],
 ['assign_term',['post_id'=>5,'field'=>'topics','mode'=>'add','value'=>[2]]],
 ['manage_options',['mode'=>'configuration_preview','provider'=>'query','input'=>['expected_sha256'=>'fixture']]],
] as [$cap,$input]){
 $denied_caps=[$cap];check(is_wp_error($call($input)));
 check($meta_values===$before&&$calls===$calls_before&&$ids===$ids_before);
}
$denied_caps=[];
echo "PASS actor and field capability denial without provider dispatch or mutation\n";
function maybe_unserialize($v){return unserialize($v);}
function maybe_serialize($v){return serialize($v);}
$wpdb=new class{
 public $prefix='fixture_';
 public $fields;
 public $race=false;
 function prepare($sql,...$args){return [$sql,$args];}
 function get_results($q){return [(object)['id'=>44,'meta_fields'=>serialize($this->fields)]];}
 function query($q){
  [$next,$id,$previous]=$q[1];
  if($this->race||$id!==44||serialize($this->fields)!==$previous)return 0;
  $this->fields=unserialize($next);return 1;
 }
};
$wpdb->fields=[['name'=>'title','type'=>'text','quick_editable'=>false],['name'=>'gallery','type'=>'gallery','quick_editable'=>false]];
$input=['post_id'=>5,'field'=>'title','mode'=>'quick_editable','value'=>true];
$before=$wpdb->fields;$preview=$call($input);
check($preview['changed']&&!$preview['applied']&&$wpdb->fields===$before);
$wpdb->race=true;check($call($input+['revision'=>$preview['revision']])->code==='field_changed');$wpdb->race=false;
check($wpdb->fields===$before);
check($call($input+['revision'=>$preview['revision']])['applied']);
check($wpdb->fields[0]['quick_editable']===true&&$wpdb->fields[1]===$before[1]);
check(is_wp_error($call(array_replace($input,['field'=>'gallery']))));
check($call($input+['revision'=>$preview['revision']])->code==='field_changed');
echo "PASS Quick Edit exact field, sibling preservation, unsupported type and compare-and-swap conflict\n";

function jet_engine(){return $GLOBALS['engine'];}
function sanitize_text_field($value){return trim(strip_tags($value));}
function get_post_type($id){return 'fixture';}
$page=new class {
 public $page=['capability'=>'manage_options'];
 public $values=['label'=>'first','sibling'=>'keep'];
 function get_prepared_fields(){return ['label'=>['type'=>'text']];}
 function get($key,$default){return $this->values[$key]??$default;}
 function update_options($data,$rewrite,$sanitize){check(!$rewrite && $sanitize);$this->values=array_replace($this->values,$data);}
};
$relations=new class {
 public $links=[3];
 function get_active_relations($id){return $id===9?$this:null;}
 function get_args($key){return $key==='type'?'many_to_many':'posts::fixture';}
 function get_children($parent,$fields){return $this->links;}
 function update($parent,$child){$this->links[]=$child;}
 function delete_rows($parent,$child,$clear){$this->links=array_values(array_diff($this->links,[$child]));}
};
$engine=(object)['options_pages'=>(object)['registered_pages'=>['sample'=>$page]],'relations'=>$relations];
$options=['mode'=>'native','provider'=>'options','input'=>['slug'=>'sample','key'=>'label','value'=>'edited']];
$link=['mode'=>'native','provider'=>'relation','input'=>['id'=>9,'parent'=>2,'child'=>4,'value'=>true]];
foreach([$options,$link] as $input){
 $preview=$call($input);
 check($preview['changed']&&!$preview['applied']);
 check($call($input+['revision'=>$preview['revision']])['applied']);
 check(!$call($input)['changed']);
 check(is_wp_error($call($input+['revision'=>$preview['revision']])));
}
check($page->values===['label'=>'edited','sibling'=>'keep']&&$relations->links===[3,4]);
$link['input']['value']=false;
check($call($link+['revision'=>$call($link)['revision']])['applied']&&$relations->links===[3]);
check(is_wp_error($call(['mode'=>'native','provider'=>'query','input'=>['query_id'=>1]])));
echo "PASS native options and relation changes, sibling preservation, stale and unqualified query rejection\n";
function wp_json_encode($data,$flags=0){return json_encode($data,$flags);}
class FixtureCCT {
 public $row=['_ID'=>7,'cct_status'=>'draft','label'=>'before','sibling'=>'keep'];
 public static function instance(){return (object)['manager'=>$GLOBALS['cct']];}
 function get_content_types($slug){return $slug==='demo'?$this:null;}
 function user_has_access(){return true;}
 function get_formatted_fields(){return ['label'=>['type'=>'text']];}
 function get_db(){return $this;}
 function get_item($id){return $id===7?$this->row:[];}
 function get_item_handler(){return $this;}
 function update_item($row){$this->row=array_replace($this->row,$row);return 7;}
}
class_alias('FixtureCCT','Jet_Engine\Modules\Custom_Content_Types\Module');
$cct=new FixtureCCT();
$a=['mode'=>'native','provider'=>'cct','input'=>['slug'=>'demo','id'=>7,'key'=>'label','value'=>'after']];
$p=$call($a);
check($p['changed']&&!$p['applied']);
check($call($a+['revision'=>$p['revision']])['applied']);
check($cct->row===['_ID'=>7,'cct_status'=>'draft','label'=>'after','sibling'=>'keep']);
$a['input']['id']=8;
check(is_wp_error($call($a)));
echo "PASS CCT preserves status and unrelated values, no create on unknown item\n";
