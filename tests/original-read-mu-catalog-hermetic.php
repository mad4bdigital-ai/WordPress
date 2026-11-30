<?php
// Actual source owners, mocked WP registry and descriptor boundary. No live execution.
define('ABSPATH', __DIR__);
$GLOBALS['hooks']=[];$GLOBALS['registered']=[];$GLOBALS['admin']=false;
function add_action($hook,$callback,$priority=10){$GLOBALS['hooks'][$hook][$priority][]=$callback;}
function wp_has_ability($name){return isset($GLOBALS['registered'][$name]);}
function wp_register_ability($name,$args){$GLOBALS['registered'][$name]=$args;}
function current_user_can($cap,...$args){return $GLOBALS['admin'];}
function absint($v){return abs((int)$v);}
function sanitize_key($v){return preg_replace('/[^a-z0-9_-]/','',strtolower($v));}
function home_url(){return 'https://fixture.invalid';}
class WP_Error{public $code;function __construct($code,$msg=''){$this->code=$code;}}
class MAD4B_SCP_Policy{public static function can_read(){return $GLOBALS['admin'];}}
class MAD4B_SCP_Admin_Remote_Parity{const ABILITY='fixture/parity';}
class MAD4B_SCP_Capability_Descriptor_Registry{public static function binding($name,$consumer){$a=$GLOBALS['registered'][$name]??[];return $a?['ability_name'=>$name,'execution_lane'=>($a['meta']['annotations']['readonly']??false)?'read':'write','authorizing'=>false]:null;}}
$root=dirname(__DIR__).'/wp-content/';
foreach(['529-mad4b-unified-execution-plan.php','530-mad4b-scoped-build-verification.php','mad4b-mcp-entity-labels-v1.php'] as $f) require $root.'mu-plugins/'.$f;
require $root.'plugins/mad4b-site-control-plane/includes/class-mad4b-scp-server-core-catalog.php';
class CatalogFixture{use MAD4B_SCP_Server_Core_Catalog;public static function get($server){return self::declared_core_tools($server);}private static function write_tools(){return [];}}
function ck($ok,$label){if(!$ok)throw new RuntimeException($label);echo 'PASS '.$label."\n";}
$names=[MAD4B_Unified_Execution_Plan::ABILITY,MAD4B_SCP_Scoped_Build_Verification::ABILITY,MAD4B_MCP_Entity_Labels_V1::ABILITY];
foreach($names as $n)ck(!in_array($n,CatalogFixture::get('mad4b-read'),true),'unregistered absent: '.$n);
$hooks=$GLOBALS['hooks']['wp_abilities_api_init'];ksort($hooks);foreach($hooks as $callbacks)foreach($callbacks as $cb)$cb();
foreach($names as $n){$a=$GLOBALS['registered'][$n];ck($a['meta']['annotations']['readonly']===true && $a['meta']['mcp']['public']===false && $a['meta']['show_in_rest']===false,'original read metadata: '.$n);ck(in_array($n,CatalogFixture::get('mad4b-read'),true) && !in_array($n,CatalogFixture::get('mad4b-write'),true) && !in_array($n,CatalogFixture::get('mad4b-chatgpt'),true),'original surface isolation: '.$n);ck(!call_user_func($a['permission_callback'],['references'=>[['id'=>1]]]),'unauthorized caller denied: '.$n);}
ck(MAD4B_Unified_Execution_Plan::plan([]) instanceof WP_Error,'planner refuses unauthorized call');
ck(MAD4B_SCP_Scoped_Build_Verification::plan([]) instanceof WP_Error,'build verifier refuses unauthorized call');
$GLOBALS['admin']=true;
ck(MAD4B_Unified_Execution_Plan::plan(['ability_name'=>'invalid']) instanceof WP_Error,'invalid ability denied');
ck(MAD4B_SCP_Scoped_Build_Verification::plan(['ability_name'=>'fixture/missing']) instanceof WP_Error,'unregistered target denied');
ck(MAD4B_MCP_Entity_Labels_V1::can_read(['references'=>[['id'=>1]]]),'valid batch permission');
ck(!MAD4B_MCP_Entity_Labels_V1::can_read(['references'=>array_fill(0,31,['id'=>1])]),'oversized batch denied');
$r=MAD4B_MCP_Entity_Labels_V1::execute(['references'=>[['id'=>1],['id'=>0],['id'=>2,'entity_type'=>'users','entity_kind'=>'post']]]);
ck($r['items'][0]['resolution_status']==='type_required_for_ambiguous_id' && $r['items'][1]['resolution_status']==='invalid_id' && $r['items'][2]['resolution_status']==='post_type_not_allowlisted','ambiguous and invalid references fail closed');
ck($r['mutation_performed']===false && $r['labels_do_not_replace_ids']===true,'read only entity result');
