<?php
/** Hermetic registration, catalog and REST parity; no WordPress writes. */
function is_wp_error($v){return $v instanceof WP_Error;}
function is_user_logged_in(){return true;}
class WP_Error {public function __construct(public $code,public $message,public $data=[]){}}
class WP_REST_Response {public $headers=[];public function __construct(public $data){} public function header($k,$v){$this->headers[$k]=$v;}}
function rest_ensure_response($v){return new WP_REST_Response($v);}
class Fixture_Request {public function __construct(public $payload){} public function get_body(){return json_encode($this->payload);} public function get_json_params(){return $this->payload;}}
class MAD4B_Company_Portfolio_Manager_V1 {public static $central=true;public static function staging(){return self::$central;}public static function admin_permission(){return self::$central?true:new WP_Error('denied','denied');}}
class MAD4B_SCP_Policy {public static $allowed=false;public static function can_read(){return self::$allowed;}public static function can_admin(){return self::$allowed;}}
function wp_has_ability($n){return isset($GLOBALS['abilities'][$n]);}
function wp_get_ability($n){return $GLOBALS['abilities'][$n]??null;}
function wp_register_ability($n,$d){return $GLOBALS['abilities'][$n]=(object)$d;}
function register_rest_route($ns,$path,$def){$GLOBALS['routes'][$ns.$path]=$def;}
function add_action($hook,$cb,$priority=10){$GLOBALS['actions'][$hook][]=$cb;}
class MAD4B_SCP_Admin_Remote_Parity {const ABILITY='fixture/parity';}
class MAD4B_SCP_Capability_Descriptor_Registry {public static function binding($n,$c){return ['ability_name'=>$n,'execution_lane'=>'read','authorizing'=>false];}}
require __DIR__.'/company-provider-review-groups-contract.php';
require dirname(__DIR__,2).'/mad4b-site-control-plane/includes/class-mad4b-scp-server-core-catalog.php';
class Fixture_Catalog {use MAD4B_SCP_Server_Core_Catalog;public static function names($id){return self::declared_core_tools($id);}private static function write_tools(){return [];}}
$c=MAD4B_Company_Reconcile_Work_Plan_V1::class;$n=$c::ABILITY;$route='mad4b/v1/company-management/reconcile/managed-solutions';
$c::boot();
ck(in_array([$c,'register_abilities'],$GLOBALS['actions']['wp_abilities_api_init'],true),'ability registration boot hook');
ck(!in_array($n,Fixture_Catalog::names('mad4b-read'),true),'not advertised before actual registration');
$GLOBALS['abilities'][$n]=(object)[];$c::register_abilities();
ck(!$c::registration_matches()&&!in_array($n,Fixture_Catalog::names('mad4b-read'),true),'foreign same-name ability excluded');
unset($GLOBALS['abilities'][$n]);$c::register_abilities();$def=wp_get_ability($n);
ck($c::registration_matches()&&$def->execute_callback===[$c,'solution_review'],'registered source owns callback');
ck(in_array($n,Fixture_Catalog::names('mad4b-read'),true)&&!in_array($n,Fixture_Catalog::names('mad4b-write'),true)&&!in_array($n,Fixture_Catalog::names('mad4b-chatgpt'),true),'governed read catalog only');
ck($def->meta['annotations']['readonly']===true&&$def->meta['mcp']['public']===false,'private readonly descriptor');
$c::routes();$rest=$GLOBALS['routes'][$route];
ck($rest['permission_callback']===[$c,'solution_permission']&&$rest['methods']==='POST','REST registered as bounded read review');
ck(!$c::solution_permission()&&$c::solution_review(['plans'=>[]]) instanceof WP_Error&&$c::solution_rest(new Fixture_Request(['plans'=>[]])) instanceof WP_Error,'unauthorized calls rejected');
MAD4B_SCP_Policy::$allowed=true;
$input=['plans'=>[$a,$b]];
$expect=MAD4B_Company_Reconcile_Work_Plan_V1::managed_solution_groups($input['plans']);
$direct=MAD4B_Company_Reconcile_Work_Plan_V1::solution_review($input);
$res=MAD4B_Company_Reconcile_Work_Plan_V1::solution_rest(new Fixture_Request($input));
ck($direct===$expect&&$res->data===$expect&&$res->headers['Cache-Control']==='private, no-store, max-age=0','same original source across REST and Ability');
ck(MAD4B_Company_Reconcile_Work_Plan_V1::solution_review(['plans'=>[], 'extra'=>true]) instanceof WP_Error&&MAD4B_Company_Reconcile_Work_Plan_V1::solution_review(['plans'=>array_fill(0,201,[])]) instanceof WP_Error,'unknown fields and plan count rejected');
ck(MAD4B_Company_Reconcile_Work_Plan_V1::solution_review(['plans'=>[['value'=>str_repeat('a',1048577)]]]) instanceof WP_Error,'byte limit enforced');
MAD4B_Company_Portfolio_Manager_V1::$central=false;
ck(!MAD4B_Company_Reconcile_Work_Plan_V1::solution_permission(),'central scope retained');

function is_admin(){return true;}
function current_user_can($cap){return true;}
function sanitize_key($s){return preg_replace('/[^a-z0-9_-]/','',strtolower($s));}
function rest_url($s){return 'https://example.test/wp-json/'.$s;}
function wp_create_nonce($s){return 'fixture-nonce';}
function wp_register_script(...$args){}
function wp_enqueue_script(...$args){}
function wp_add_inline_script($handle,$script){$GLOBALS['review_script']=$script;}
$_GET['page']='mad4b-company-reconcile-start';
MAD4B_Company_Reconcile_Work_Plan_V1::assets();
ck(str_contains($GLOBALS['review_script']??'', 'mad4b-solution-review')&&str_contains($GLOBALS['review_script'],'managed-solutions'),'existing admin page uses shared REST review');
echo "MANAGED_SOLUTION_SURFACES 13/13 PASS\n";
if(getenv('MAD4B_EMIT_REVIEW_JS'))echo "\n---BEGIN-JS---\n".$GLOBALS['review_script']."\n---END-JS---\n";
