<?php
namespace Jet_Engine\Query_Builder {
 class Manager {public static $fixture;public static function instance(){return self::$fixture;}}
}
namespace {
 define('ABSPATH',__DIR__);
 class WP_Error {public string $code;public string $message;public function __construct(string $code,string $message=''){$this->code=$code;$this->message=$message;}}
 function current_user_can($cap){return $GLOBALS['admin']&&$cap==='manage_options';}
 function is_wp_error($v){return $v instanceof WP_Error;}
 function jet_engine(){return $GLOBALS['jet'];}
 function check($ok,$label){if(!$ok)throw new RuntimeException($label);echo "PASS ".$label.PHP_EOL;}
 class Provider {public int $reads=0;public $raw=[];function get_raw(){++$this->reads;if($this->raw==='throw')throw new RuntimeException('private provider error');return $this->raw;}}
 require __DIR__.'/../includes/class-mad4b-scp-resource-dependency-identity.php';
 $c='MAD4B_SCP_Resource_Dependency_Identity';
 $providers=[];foreach(['query','glossary','relation','meta_box'] as $name)$providers[$name]=new Provider;
 \Jet_Engine\Query_Builder\Manager::$fixture=(object)['data'=>$providers['query']];
 $GLOBALS['jet']=(object)['glossaries'=>(object)['data'=>$providers['glossary']],'relations'=>(object)['data'=>$providers['relation']],'meta_boxes'=>(object)['data'=>$providers['meta_box']]];
 $GLOBALS['admin']=false;
 check($c::collect_native_projection()->code==='dependency_identity_denied','unauthorized capture rejected');
 check(array_sum(array_column($providers,'reads'))===0,'denied capture does not read provider');
 $GLOBALS['admin']=true;
 check($c::collect_native_projection()===[],'complete observed empty inventories');
 check(array_sum(array_column($providers,'reads'))===4,'one read per native family');
 $GLOBALS['jet']->relations->data=null;
 check($c::collect_native_projection()->code==='dependency_identity_provider_missing','missing provider never empty inventory');
 $GLOBALS['jet']->relations->data=$providers['relation'];
 $providers['relation']->raw=false;
 check($c::collect_native_projection()->code==='dependency_identity_provider_invalid','invalid native response never empty inventory');
 $providers['relation']->raw='throw';
 $e=$c::collect_native_projection();
 check($e->code==='dependency_identity_capture_failed'&&strpos($e->message,'private')===false,'provider exception classified without leaking details');
 $providers['relation']->raw=[];
 $providers['query']->raw=[['id'=>1],['id'=>1]];
 check($c::collect_native_projection()->code==='dependency_identity_duplicate','duplicate local resource identities rejected');
}
