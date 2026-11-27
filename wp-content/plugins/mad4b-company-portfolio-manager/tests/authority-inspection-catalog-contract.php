<?php
define('ABSPATH',__DIR__.'/');
function ck($ok,$label){if(!$ok)throw new RuntimeException($label);echo "PASS $label
";}
class WP_Error {public function __construct(public $code,public $message,public $data){}}
class MAD4B_Company_Portfolio_Manager_V1 {public static $central=true;public static function staging(){return self::$central;}}
class MAD4B_Company_Environment_Registry_V2 {
 public static function target($c,$e){return $c==='fixture-company'&&$e==='production'?['company_id'=>$c,'environment'=>$e,'site_uuid'=>'11111111-2222-3333-4444-555555555555','canonical_origin'=>'https://example.test','write_authorized'=>false]:[];}
}
class MAD4B_SCP_Policy {public static $allowed=false;public static function can_read(){return self::$allowed;}public static function can_admin(){return self::$allowed;}}
function current_user_can($cap){return true;}
function is_user_logged_in(){return true;}
function wp_has_ability($n){return isset($GLOBALS['abilities'][$n]);}
function wp_get_ability($n){return $GLOBALS['abilities'][$n]??null;}
function wp_register_ability($n,$d){return $GLOBALS['abilities'][$n]=(object)$d;}
function wp_is_uuid($v){return preg_match('/^[a-f0-9-]{36}$/D',$v)===1;}
function untrailingslashit($v){return rtrim($v,'/');}
function wp_parse_url($v,$component){return parse_url($v,$component);}
function get_option($key,$default=[]){return $GLOBALS['store']??$default;}
class MAD4B_SCP_Admin_Remote_Parity {const ABILITY='fixture/parity';}
class MAD4B_SCP_Capability_Descriptor_Registry {public static function binding($n,$c){return ['ability_name'=>$n,'execution_lane'=>'read','authorizing'=>false];}}
require dirname(__DIR__).'/includes/class-mad4b-company-site-operations.php';
require dirname(__DIR__,2).'/mad4b-site-control-plane/includes/class-mad4b-scp-server-core-catalog.php';
class FixtureCatalog {use MAD4B_SCP_Server_Core_Catalog;public static function names($id){return self::declared_core_tools($id);}private static function write_tools(){return [];}}
$c=MAD4B_Company_Site_Operations_V1::class;$n=$c::ABILITY;$id='company_site_authority_inspection';
ck($c::project_authority_operation([])===[],'no source registration no catalog row');
$GLOBALS['abilities'][$n]=(object)[];
$c::abilities();
ck(!$c::registration_matches()&&$c::project_authority_operation([])===[],'foreign registration rejected');
unset($GLOBALS['abilities'][$n]);$c::abilities();
ck($c::registration_matches(),'exact registered ability owned by Addon');
ck(in_array($n,FixtureCatalog::names('mad4b-read'),true),'optional native read mount');
ck(!in_array($n,FixtureCatalog::names('mad4b-write'),true)&&!in_array($n,FixtureCatalog::names('mad4b-chatgpt'),true),'no write or direct ChatGPT mount');
$rows=$c::project_authority_operation(['other'=>['keep'=>true]]);
ck($rows['other']===['keep'=>true]&&$rows[$id]['trust_class']==='informational'&&$rows[$id]['remote_ability']===$n,'catalog discovery preserves original rows and does not confer execution');
ck($c::project_authority_operation([$id=>['foreign'=>true]])===[$id=>['foreign'=>true]],'collision preserved');
$input=['company'=>'fixture-company','environment'=>'production'];
ck($c::authority_inspection($input) instanceof WP_Error,'original admin permission required');
MAD4B_SCP_Policy::$allowed=true;
$r=$c::authority_inspection($input);
ck($r['latest_state']==='NOT_CHECKED'&&$r['summary']===null&&$r['authorization_conferred']===false,'no invented evidence');
$plan=$r['plan'];
$summary=['agent'=>true,'grant'=>true,'gates'=>true,'approval'=>true,'remote_write'=>false,'native_count'=>null];
$row=['operation'=>'site.authority.inspect','company_code'=>'fixture-company','environment'=>'production','site_uuid'=>$plan['site_uuid'],'canonical_origin'=>$plan['canonical_origin'],'plan_sha256'=>$plan['plan_sha256'],'state'=>'COMPLETED','requested_epoch'=>time()-10,'finished_at'=>gmdate('c'),'result_contract'=>'mad4b.company-site.authority-readback.v1','evidence_sha256'=>str_repeat('a',64),'request_id'=>'fixture','diagnostic'=>['route'=>'local_wpcli','finding'=>'AUTHORITY_INSPECTED','site_binding_verified'=>null,'presentation_fresh'=>null,'policy_blockers_count'=>0,'authority_summary'=>$summary]];
$GLOBALS['store']=[$row];
$r=$c::authority_inspection($input);
ck($r['summary']===$summary&&$r['summary_fresh']&&!$r['execution_ready'],'exact source diagnostic is advisory');
$GLOBALS['store']=[array_replace($row,['site_uuid'=>'foreign'])];
ck($c::authority_inspection($input)['summary']===null,'foreign identity ignored');
$GLOBALS['store']=[array_replace($row,['finished_at'=>gmdate('c',time()-8000)])];
ck(!$c::authority_inspection($input)['summary_fresh'],'stale diagnostic not fresh');
$GLOBALS['store']=[$row,array_replace($row,['requested_epoch'=>time(),'state'=>'QUEUED','expires_epoch'=>time()+100])];
ck($c::authority_inspection($input)['summary']===null,'pending request does not masquerade as completed');
ck($c::authority_inspection($input+['callback'=>'grant_ability']) instanceof WP_Error,'arbitrary operation parameters rejected');
$extended=$row;$extended['diagnostic']['authority_summary']['registry_counts']=['enabled_agents'=>2,'enabled_subjects'=>3,'grants'=>20,'wildcard_grants'=>0];
$GLOBALS['store']=[$extended];
ck($c::authority_inspection($input)['summary']['registry_counts']['grants']===20,'original counts preserved');
$extended['diagnostic']['authority_summary']['registry_counts']['wildcard_grants']=21;
$GLOBALS['store']=[$extended];
ck($c::authority_inspection($input)['summary']===null,'invalid counts rejected');
$scoped=$row;$scoped['diagnostic']['authority_summary']['native_count']=5;
$scoped['diagnostic']['authority_summary']['native_scope']=['central'=>[10,0],'site'=>[5,5],'unknown'=>[0,0],'featured_drift'=>true];
$GLOBALS['store']=[$scoped];
ck($c::authority_inspection($input)['summary']['native_scope']['site']===[5,5],'native scope retained');
$scoped['diagnostic']['authority_summary']['native_scope']['site']=[5,4];$GLOBALS['store']=[$scoped];
ck($c::authority_inspection($input)['summary']===null,'contradictory scope rejected');
MAD4B_Company_Portfolio_Manager_V1::$central=false;
ck(!$c::registration_matches()&&$c::project_authority_operation([])===[],'central scope retained');
