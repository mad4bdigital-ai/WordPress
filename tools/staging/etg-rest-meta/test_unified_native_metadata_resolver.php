<?php
// Standalone fixture: no WordPress, database, HTTP, or installed snippet mutation.
define('ABSPATH', __DIR__);
define('ARRAY_A', 'ARRAY_A');
$GLOBALS['hooks'] = [];
$GLOBALS['registered'] = ['post'=>[], 'term'=>[]];
$GLOBALS['primed'] = [];
$GLOBALS['can_edit'] = false;
function check($condition, $message) { if (!$condition) throw new RuntimeException($message); }
function add_action($hook,$cb,$priority=10) { $GLOBALS['hooks'][$hook][$priority][]=$cb; }
function current_user_can($cap,$id=null) {
 return $GLOBALS['can_edit'] && ($cap==='edit_posts' || ($cap==='edit_post' && $id===10));
}
function add_filter($name,$callback,$priority=10,$accepted=1){$GLOBALS['filters'][$name][]=$callback;}
function fixture_filter($name,$value,...$args){foreach($GLOBALS['filters'][$name]??[] as $cb)$value=$cb($value,...$args);return $value;}
class Jet_Engine_Rest_Post_Meta {
 public $field=['type'=>'repeater','name'=>'custom_extra_items'];
 public $object_subtype='tours-and-activities';
 public function prepare_object_value($value,$request,$args){return $value;}
 public function sanitize_repeater_value($value){return $value;}
}
class FixtureRequest {
 public function __construct(public $context){}
 public function get_param($key){return $key==='context'?$this->context:null;}
}
class FixtureResponse {
 public function __construct(public $data){}
 public function get_data(){return $this->data;}
 public function set_data($data){$this->data=$data;}
}
function post_type_exists($type) { return isset($GLOBALS['wp_post_types'][$type]); }
function post_type_supports($type,$support) { return false; }
function add_post_type_support($type,$support) { $GLOBALS['supports'][$type]=$support; }
function register_post_meta($sub,$key,$args) { $GLOBALS['registered']['post'][$sub][$key]=$args; }
function register_term_meta($sub,$key,$args) { $GLOBALS['registered']['term'][$sub][$key]=$args; }
function get_registered_meta_keys($kind,$subtype='') { return $GLOBALS['registered'][$kind][$subtype]??[]; }
function update_meta_cache($kind,$ids) { $GLOBALS['primed'][$kind]=$ids; }
function get_post_meta($id,$key,$single) { return $GLOBALS['values']['post'][$id][$key]??''; }
function get_term_meta($id,$key,$single) { return $GLOBALS['values']['term'][$id][$key]??''; }
final class FixtureDB {
 public $posts='wp_posts', $postmeta='wp_postmeta', $termmeta='wp_termmeta', $term_taxonomy='wp_term_taxonomy';
 public $queries=[];
 public function prepare($sql,$args) { return [$sql,$args]; }
 public function get_results($query,$mode) {
  [$sql,$args]=$query; $this->queries[]=$query;
  check($mode===ARRAY_A && str_contains($sql,'GROUP BY') && str_contains($sql,'MIN('),'Grouped inventory required');
  $kind=str_contains($sql,'p.post_type')?'post':'term';$col=$kind==='post'?'post_type':'taxonomy';
  return array_values(array_filter($GLOBALS['rows'][$kind],fn($r)=>in_array($r[$col],$args,true)));
 }
}
function obj($public) {return (object)['public'=>$public,'show_in_rest'=>false];}
$wp_post_types=['tours-and-activities'=>obj(true),'attachment'=>obj(true),'page'=>obj(true),'hidden'=>obj(false)];
$wp_taxonomies=['destination'=>obj(true),'hidden_tax'=>obj(false)];
$wpdb=new FixtureDB();
$rows=['post'=>[
 ['post_type'=>'tours-and-activities','meta_key'=>'custom_extra_items','sample_id'=>10],
 ['post_type'=>'tours-and-activities','meta_key'=>'custom_price','sample_id'=>11],
 ['post_type'=>'tours-and-activities','meta_key'=>'_wpml_import_language_code','sample_id'=>11],
 ['post_type'=>'tours-and-activities','meta_key'=>'_edit_lock','sample_id'=>99],
 ['post_type'=>'tours-and-activities','meta_key'=>'secret_token','sample_id'=>99],
 ['post_type'=>'attachment','meta_key'=>'custom_media_label','sample_id'=>12],
 ['post_type'=>'hidden','meta_key'=>'custom_secret','sample_id'=>98],
 ],'term'=>[
 ['taxonomy'=>'destination','meta_key'=>'custom_label','sample_id'=>20],
 ['taxonomy'=>'destination','meta_key'=>'jet_related','sample_id'=>20],
 ['taxonomy'=>'destination','meta_key'=>'_private','sample_id'=>97],
 ['taxonomy'=>'hidden_tax','meta_key'=>'custom_hidden','sample_id'=>96],
 ]];
$values=['post'=>[10=>['custom_extra_items'=>['mixed']],11=>['custom_price'=>'12.5','_wpml_import_language_code'=>'en'],12=>['custom_media_label'=>'caption']],
 'term'=>[20=>['custom_label'=>'label','jet_related'=>['a','b']]]];
$source=file_get_contents(__DIR__.'/bulk-rest-meta-exposure-v1.4.0.snippet');
check(hash('sha256',$source)==='1e47bd6438dc6fab5d14343acc960e0824786910c401fc94938364aa845747e2','Exact candidate bytes');
eval($source);
$resolve=fn($type,$field)=>fixture_filter('jet-engine/meta-boxes/rest-api/fields/field-type',$type,$field);
foreach ([true,1,'1','true','yes','on'] as $flag) {
 check($resolve('string',['type'=>'posts','is_multiple'=>$flag])==='array','Native Posts multiple alias');
 check($resolve('string',['type'=>'select','is_multiple'=>$flag,'is_array'=>$flag])==='array','Native Select array alias');
}
foreach ([false,0,'0','false','off','',null] as $flag) {
 check($resolve('string',['type'=>'posts','is_multiple'=>$flag])==='string','Single Posts stays string');
 check($resolve('string',['type'=>'select','is_multiple'=>true,'is_array'=>$flag])==='string','Scalar Select stays string');
}
check($resolve('string',['type'=>'posts','multiple'=>false,'is_multiple'=>true])==='string','Conflict retains provider contract');
check($resolve('integer',['type'=>'posts','is_multiple'=>true])==='integer','Already typed contract unchanged');
check($resolve('array',['type'=>'select','is_multiple'=>false])==='array','Native array retained');
check($resolve('string',['type'=>'posts','jet_engine_field_type'=>'taxonomy','is_multiple'=>true])==='string','Taxonomy contract unchanged');
check($resolve('string',['type'=>'gallery','value_format'=>'url'])==='array','URL gallery preserves list contract');
check($resolve('string',['type'=>'gallery','value_format'=>'both'])==='string','Unqualified gallery format unchanged');
check($resolve('string',['type'=>'gallery'])==='string','Unqualified gallery format unchanged');
check($resolve('object',['type'=>'gallery','value_format'=>'url'])==='object','Explicit object gallery preserved');
check($resolve('string',['type'=>'repeater','is_multiple'=>true])==='string','Repeater handled by existing dedicated path');
$provider=new Jet_Engine_Rest_Post_Meta();
$native=['object_subtype'=>'tours-and-activities','type'=>'object','single'=>true,'show_in_rest'=>['schema'=>['additionalProperties'=>true],'prepare_callback'=>[$provider,'prepare_object_value']],'sanitize_callback'=>[$provider,'sanitize_repeater_value']];
$native=fixture_filter('register_meta_args',$native,[],'post','custom_extra_items');
check($native['type']==='object' && $native['show_in_rest']['schema']['context']===['edit'],'Provider object schema restricted to edit');
check($native['sanitize_callback']===[$provider,'sanitize_repeater_value'],'Native sanitization retained');
check($native['show_in_rest']['prepare_callback']()===null,'Raw meta callback cannot disclose values');
check(!$native['auth_callback'](true,'custom_extra_items',10,1,'edit_post_meta',[]),'Unauthorized write denied');

// Native post and term registrations must survive without any mutation.
$native_array=['type'=>'array','single'=>true,'show_in_rest'=>['schema'=>['type'=>'array','items'=>['type'=>'integer']]],'sanitize_callback'=>static fn($v)=>$v,'auth_callback'=>static fn()=>false];
$native_hidden=['type'=>'string','single'=>true,'show_in_rest'=>false,'auth_callback'=>static fn()=>false];
$GLOBALS['registered']['post']['tours-and-activities']['custom_native_gallery']=$native_array;
$GLOBALS['registered']['post']['']['jet_global_hidden']=$native_hidden;
$GLOBALS['registered']['term']['destination']['custom_native_relation']=$native_array;
$GLOBALS['rows']['post'][]=['post_type'=>'tours-and-activities','meta_key'=>'custom_native_gallery','sample_id'=>11];
$GLOBALS['rows']['post'][]=['post_type'=>'tours-and-activities','meta_key'=>'jet_global_hidden','sample_id'=>11];
$GLOBALS['rows']['term'][]=['taxonomy'=>'destination','meta_key'=>'custom_native_relation','sample_id'=>20];
foreach(['init','rest_api_init'] as $hook) {ksort($hooks[$hook]);foreach($hooks[$hook] as $callbacks)foreach($callbacks as $cb)$cb();}
check(count($wpdb->queries)===2,'Exactly two grouped queries');
check(array_slice($wpdb->queries[0][1],0,3)===['tours-and-activities','attachment','page'],'Public post types discovered dynamically');
check($wpdb->queries[1][1][0]==='destination','Public taxonomies discovered dynamically');
foreach ($wpdb->queries as [$sql,$args]) {
 check(str_contains($sql,'meta_key IN (') && str_contains($sql,'LEFT(') && str_contains($sql,' AND ('),'SQL prefilter applied before grouping');
 check(substr_count($sql,'%s')+substr_count($sql,'%d')===count($args),'Bound placeholder parity');
 check(in_array('custom_',$args,true)&&in_array(7,$args,true),'Literal underscore prefix, length bound');
}
check($wp_post_types['attachment']->show_in_rest && !$wp_post_types['hidden']->show_in_rest,'Public route behavior');
check(!isset($registered['post']['tours-and-activities']['custom_extra_items']),'Bulk scanner does not override provider registration');
$response=fn()=>new FixtureResponse(['meta'=>['custom_extra_items'=>null]]);
$post=(object)['ID'=>10];
$dispatch=fn($resp,$p,$context)=>fixture_filter('rest_prepare_tours-and-activities',$resp,$p,new FixtureRequest($context))->get_data();
check($dispatch($response(),$post,'view')['meta']['custom_extra_items']===null,'Anonymous view cannot expose cost');
check($dispatch($response(),$post,'edit')['meta']['custom_extra_items']===null,'Unauthorized edit cannot read');
$GLOBALS['can_edit']=true;
check($dispatch($response(),(object)['ID'=>11],'edit')['meta']['custom_extra_items']===null,'Per-object deny');
check(is_object($dispatch($response(),$post,'edit')['meta']['custom_extra_items']),'Authorized edit receives object');
check($native['auth_callback'](true,'custom_extra_items',10,1,'edit_post_meta',[]),'Authorized edit allowed');
check(!$native['auth_callback'](true,'custom_extra_items',11,1,'edit_post_meta',[]),'Per-object write denied');
check(!isset($dispatch(new FixtureResponse(['meta'=>[]]),$post,'edit')['meta']['custom_extra_items']),'Respect omitted fields');
$GLOBALS['values']['post'][10]['custom_extra_items']=['item-0'=>['title'=>'Example','cost'=>'123']];
$object=$dispatch($response(),$post,'edit')['meta']['custom_extra_items'];
check(is_object($object) && isset($object->{'item-0'}) && $object->{'item-0'}['cost']==='123','Preserve keyed rows for authorized editor');
check($dispatch($response(),$post,'view')['meta']['custom_extra_items']===null,'Authenticated public view still private');
$GLOBALS['values']['post'][10]['custom_extra_items']='';
check(json_encode($dispatch($response(),$post,'edit')['meta']['custom_extra_items'])==='{}','Empty value canonical object');
$GLOBALS['can_edit']=false;
check($registered['post']['tours-and-activities']['custom_price']['type']==='number','Numeric inference');
check($registered['post']['tours-and-activities']['_wpml_import_language_code']['type']==='string','WPML allowed key');
check($registered['post']['attachment']['custom_media_label']['type']==='string','No blanket attachment exclusion');
check(!isset($registered['post']['hidden'])&&!isset($registered['post']['tours-and-activities']['secret_token'])&&!isset($registered['post']['tours-and-activities']['_edit_lock']),'Excluded/private data stays excluded');
check($registered['post']['page']['_elementor_data']['type']==='string'&&count($registered['post']['page'])===6,'Explicit Elementor fields preserved');
check($registered['term']['destination']['jet_related']['show_in_rest']['schema']['items']['type']==='string','Array schema');
check(!isset($registered['term']['hidden_tax'])&&!isset($registered['term']['destination']['_private']),'Term restrictions');
check($primed['post']===[10,11,12]&&$primed['term']===[20],'Prime only eligible sample IDs');
check($registered['post']['tours-and-activities']['custom_native_gallery']===$native_array,'Native post schema and callbacks unchanged');
check($registered['term']['destination']['custom_native_relation']===$native_array,'Native term schema and callbacks unchanged');
check($registered['post']['']['jet_global_hidden']===$native_hidden&&!isset($registered['post']['tours-and-activities']['jet_global_hidden']),'Global non-REST registration preserved');
foreach($registered as $types)foreach($types as $keys)foreach($keys as $args)if($args!==$native_array&&$args!==$native_hidden)check($args['auth_callback']==='areg_rest_meta_can_edit','Fallback auth callback unchanged');
check(!areg_rest_meta_can_edit(),'Unauthorized editing denied');
$GLOBALS['can_edit']=true;check(areg_rest_meta_can_edit(),'Existing editor capability respected');
$unexpected=fixture_filter('register_meta_args',['object_subtype'=>'tours-and-activities','type'=>'string','show_in_rest'=>true],[],'post','custom_extra_items');
check($unexpected['show_in_rest']===false,'Unexpected provider fails closed');
echo "PASS: exact candidate source, grouped discovery, eligible-only cache priming, schema and auth contract (native object, scoped edit, provider sanitizer and SQL parity)\n";
