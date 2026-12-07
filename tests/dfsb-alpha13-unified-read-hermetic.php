<?php
namespace ETG\DynamicFilterSEOBridge {
 class Bootstrap {
  public static function instance(){return new self;}
  public function readiness(){return ['available'=>true,'runtime_ready'=>false];}
 }
}
namespace ETG\DynamicFilterSEOBridge\Config {
 class Configuration {
  public function enabled(){return true;}
  public function revision(){return 7;}
  public function validationErrors(){return [];}
  public function all(){return ['profile_mode'=>'read_only'];}
 }
 class ProfileRegistry {
  public function __construct($config){}
  public function all(){return ['p1'=>['name'=>'Draft']];}
  public function validationErrors(){return [];}
  public function discovery(){return ['source'=>'native'];}
  public function blueprint($post,$tax,$id){return ['post_type'=>$post,'taxonomies'=>$tax,'id'=>$id];}
 }
}
namespace ETG\DynamicFilterSEOBridge\Diagnostics {
 class RuntimeInventory {
  public function collect(){return ['snapshot_fingerprint'=>str_repeat('b',64),'available'=>true];}
 }
 class BuildIdentity {
  public static function collect(){return ['build_id'=>'native-build'];}
 }
 class InventoryProfilePlanner {
  public static function plan($inventory,$profiles){return [
   'proposals'=>['p1'=>['safe_to_apply'=>$GLOBALS['dfsb_safe']??false,'changes'=>[['field'=>'title']]]]
  ];}
 }
}
namespace ETG\DynamicFilterSEOBridge\Presentation {
 class InventoryContentCatalog {
  public function build($inventory,$profiles){return ['content_slots'=>0,'mutation_performed'=>false];}
 }
 class ContentSlotRegistry {
  public function normalize($input){return array_merge(['id'=>'content1'],$input);}
  public function get($id){return [];}
  public function revision(){return 7;}
 }
}
namespace {
 define('ABSPATH',__DIR__.'/');
 define('ETG_DFSB_VERSION','0.4.0-alpha.13');
 class WP_Error{
  private $code;
  function __construct($code,$message='',$data=[]){$this->code=$code;}
  function get_error_code(){return $this->code;}
 }
 function is_wp_error($v){return $v instanceof WP_Error;}
 function add_action($event,$callback){$GLOBALS['hooks'][]=$event;}
 function wp_has_ability($name){return array_key_exists($name,$GLOBALS['wp_abilities']);}
 function wp_get_ability($name){return $GLOBALS['wp_abilities'][$name]??null;}
 function sanitize_key($name){return preg_replace('/[^a-z0-9_-]/','',strtolower((string)$name));}
 function wp_json_encode($v){return json_encode($v);}
 function dfsb_check($yes,$reason){
  if(!$yes){fwrite(STDERR,"FAIL: ".$reason.PHP_EOL);exit(1);}
  $GLOBALS['checks']=($GLOBALS['checks']??0)+1;
 }
 abstract class MAD4B_SCP_Adapter_Base {
  abstract public function id();
  abstract public function label();
  abstract public function is_available();
  abstract public function ability_names();
  abstract public function register_abilities();
  public function status(){return ['available'=>$this->is_available(),'version'=>'0.4.0-alpha.13'];}
  protected function add_ability($name,$label,$method,$permission,$schema=null){
   $GLOBALS['registered'][$name]=[$method,$permission,$schema];
  }
  protected function schema($schema,$required=[]){return compact('schema','required');}
  protected function unavailable_error(){return new WP_Error('provider_unavailable');}
 }
 class MAD4B_SCP_Object_Cache_Diagnostics {
  public static function status(){return ['read_only'=>true,'memcached'=>'unverified'];}
 }
 class NativeEvidence {
  public $meta=['annotations'=>['readonly'=>true,'destructive'=>false]];
  public function get_meta(){return $this->meta;}
  public function execute($input=[]){return ['opaque'=>'never_invoke'];}
 }
 $GLOBALS['wp_abilities']=[];
 $GLOBALS['registered']=[];
 require dirname(__DIR__).'/wp-content/plugins/mad4b-site-control-plane/includes/adapters/class-mad4b-scp-dfsb-adapter.php';
 $a=new \MAD4B_SCP_DFSB_Adapter();
 dfsb_check($a->is_available(),'exact Alpha13 namespace is supported without neutral classes');
 $names=$a->ability_names();
 dfsb_check(in_array('etg-dfsb/status',$names['read'],true),'legacy alias is exposed');
 dfsb_check(count($names['content'])===0 && count($names['admin'])===0,'legacy mode remains read only');
 $a->register_abilities();
 dfsb_check(isset($GLOBALS['registered']['etg-dfsb/status']),'legacy ability registered');
 dfsb_check($a->configuration()['read_only']===true,'legacy service configuration read works');
 dfsb_check($a->build_identity()['read_only']===true,'legacy build identity works');
 dfsb_check(is_array($a->runtime_inventory()),'legacy inventory works');
 dfsb_check($a->profiles()['read_only']===true,'legacy profiles work');
 dfsb_check(is_array($a->profile_plan()),'legacy profile plan works');
 dfsb_check(is_array($a->content_catalog()),'legacy catalog works');
 echo 'PASS exact Alpha13 unified read-only adapter with legacy-only provider classes'.PHP_EOL;
}
