<?php
namespace Jet_Engine\Query_Builder {
  class Manager {
    public $editor;
    public $data;
    private static $instance;
    public static function instance() {return self::$instance ?: self::$instance=new self();}
    public function __construct() {$this->editor=new \NativeEditorStub();$this->data=new \NativeRawDataStub();}
    public function component_path($path){return __DIR__.'/nonexistent-'.$path;}
  }
}
namespace {
  define('ABSPATH',__DIR__.'/');
  class WP_Error {
    private $code;
    public function __construct($code,$message=''){$this->code=$code;}
    public function get_error_code(){return $this->code;}
  }
  function is_wp_error($x){return $x instanceof WP_Error;}
  function current_user_can($cap){return $GLOBALS['admin']??true;}
  function is_serialized($value){return is_string($value)&&preg_match('/^a:[0-9]+:\\{/',$value);}
  function has_action($hook,$callback){return ($GLOBALS['has_native_hook']??true)&&$hook==='jet-engine/query-builder/editor/types' && is_array($callback)&&$callback[1]==='register_query_types'?10:false;}
  function do_action($hook){if($hook!=='jet-engine/query-builder/editor/types')throw new \RuntimeException('Unexpected hook '.$hook);++$GLOBALS['hook_calls'];if($GLOBALS['register_works']??true) \Jet_Engine\Query_Builder\Manager::instance()->editor->register_query_types();}
  class NativePostsEditorStub {
    public function get_name(){return 'Posts Query';}
    public function editor_component_template(){return '<input v-model="query.tax_query[ index ].terms"/><input v-model="query.post_status" />';}
  }
  class NativeEditorStub {
    private $types=[];
    public function get_types(){return $this->types;}
    public function register_query_types(){$this->types=['posts'=>new NativePostsEditorStub()];}
    public function reset(){$this->types=[];}
  }
  class NativeRawDataStub {public function get_raw(){return [$GLOBALS['row']];}}
  $GLOBALS['admin']=true;
  $GLOBALS['has_native_hook']=true;
  $GLOBALS['hook_calls']=0;
  $GLOBALS['row']=['id'=>186,'status'=>'query','labels'=>'Combined Tours','args'=>serialize([
    'query_type'=>'posts', 'posts'=>[
      'post_type'=>['tours-and-activities'], 'post_status'=>['publish'],
      'tax_query'=>[['_id'=>514002,'taxonomy'=>'tour-types','field'=>'term_id','operator'=>'IN','terms'=>'0']],
      'meta_query'=>[['_id'=>77,'key'=>'is_fetured','compare'=>'IN','value'=>['1','true']]]
    ],'__dynamic_posts'=>['tax_query'=>[]], 'query_id'=>'mad4b-home-featured-combined-tours','cache_query'=>false
  ])];
  require dirname(__DIR__).'/includes/adapters/class-mad4b-scp-query-intelligence.php';
  $count=0;
  function check($ok,$name){global $count;if(!$ok)throw new \RuntimeException('ASSERTION_FAILED:'.$name);++$count;echo 'PASS '.$name.PHP_EOL;}
  $manager=\Jet_Engine\Query_Builder\Manager::instance();
  $before=$GLOBALS['row']['args'];
  check(!$manager->editor->get_types(),'No pre-registered editor');
  $schema=MAD4B_SCP_Query_Intelligence::discover();
  check(!is_wp_error($schema),'Native fallback discovers editor type');
  check(isset($schema['types']['posts']),'Observed posts query type');
  check(in_array('tax_query[].terms',$schema['types']['posts']['bindings']['query'],true),'Native exact list-member control observed');
  check($GLOBALS['hook_calls']===1,'Native registration called exactly once');
  check($schema['write_qualified']===false,'Discovery never authorizes writes');
  $read=MAD4B_SCP_Query_Intelligence::read(['query_id'=>'186']);
  check(!is_wp_error($read),'Exact native definition read');
  $base=['query_id'=>'186','expected_sha256'=>$read['definition_sha256'],'schema_sha256'=>$schema['schema_sha256'],'path'=>['query','tax_query',0,'terms'],'value'=>'2893'];
  $plan=MAD4B_SCP_Query_Intelligence::plan($base);
  check(!is_wp_error($plan),'Single-field native preview admitted');
  check($plan['changed']===true,'Single-field candidate changes');
  check($plan['write_qualified']===false&&$plan['native_execution_performed']===false,'Preview inert and no write authority');
  $prepared=MAD4B_SCP_Query_Intelligence::plan($base,true);
  check(!is_wp_error($prepared)&&$prepared['candidate']['posts']['tax_query'][0]['terms']==='2893','Internal candidate uses local term');
  $pre=unserialize($before);$after=$prepared['candidate'];$after['posts']['tax_query'][0]['terms']='0';
  check($after===$pre,'All unrelated native query settings preserved');
  check($GLOBALS['row']['args']===$before,'No persistent or fixture write');
  check($GLOBALS['hook_calls']===1,'Registered type reused without a repeated hook');
  $invalid=$base;$invalid['path']=['posts','tax_query',0,'terms'];
  check(is_wp_error(MAD4B_SCP_Query_Intelligence::plan($invalid)),'Unscoped raw path denied');
  $stale=$base;$stale['expected_sha256']=str_repeat('0',64);
  check(is_wp_error(MAD4B_SCP_Query_Intelligence::plan($stale)),'Stale preimage denied');
  $unknown=$base;$unknown['path']=['query','unknown_control'];
  check(is_wp_error(MAD4B_SCP_Query_Intelligence::plan($unknown)),'Non-native control denied');
  $array=$base;$array['value']=['2893'];
  check(is_wp_error(MAD4B_SCP_Query_Intelligence::plan($array)),'Complex replacement denied');
  $manager->editor->reset();$GLOBALS['has_native_hook']=false;
  $nohook=MAD4B_SCP_Query_Intelligence::discover();
  check(is_wp_error($nohook)&&$nohook->get_error_code()==='query_native_editor_types_unregistered','Missing native registration fails closed');
  $GLOBALS['has_native_hook']=true;$GLOBALS['register_works']=false;
  $noresult=MAD4B_SCP_Query_Intelligence::discover();
  check(is_wp_error($noresult)&&$noresult->get_error_code()==='query_native_editor_types_unregistered','Empty native registration fails closed');
  $GLOBALS['register_works']=true;$GLOBALS['admin']=false;
  $denied=MAD4B_SCP_Query_Intelligence::discover();
  check(is_wp_error($denied)&&$denied->get_error_code()==='query_access_denied','Non-admin denied');
  check($GLOBALS['row']['args']===$before,'All failure paths preserve source record');
  echo 'TOTAL='.$count.' ALL_PASS HERMETIC_NO_WORDPRESS_WRITE'.PHP_EOL;
}
