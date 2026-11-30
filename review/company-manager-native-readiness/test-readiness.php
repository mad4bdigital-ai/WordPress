<?php
define('ABSPATH','/fixture/');
$GLOBALS['admin']=true; $GLOBALS['staging']=true;
class WP_Error {public $code; function __construct($c,$m='',$d=[]){$this->code=$c;}}
function wp_is_uuid($s){return $s==='e5e64bca-ed62-48d2-b2b3-dff693cd702a';}
function home_url($p='/'){return 'https://central.example/';}
function untrailingslashit($s){return rtrim($s,'/');}
function add_action(...$args){}
function current_user_can($cap){return $GLOBALS['admin'];}
function wp_register_ability($n,$v){$GLOBALS['ability']=[$n,$v];}
function wp_has_ability($n){return false;}
function register_rest_route($n,$r,$v){$GLOBALS['route']=[$n,$r,$v];}
class MAD4B_Company_Portfolio_Manager_V1 {
 static function staging(){return $GLOBALS['staging'];}
 static function admin_permission(){return $GLOBALS['admin']&&$GLOBALS['staging']?true:new WP_Error('admin_required');}
}
class MAD4B_Company_Environment_Registry_V2 {
 static function target($c,$e){return $c==='sample-company'?['company_id'=>$c,'environment'=>$e,'site_uuid'=>'e5e64bca-ed62-48d2-b2b3-dff693cd702a','canonical_origin'=>'https://remote.example']:null;}
}
class MAD4B_Host_V3_Owner_Console {
 static function view_permission(){return true;}
 static function status_data(){return ['current'=>['state'=>'FIXTURE_VERIFIED','signature_verified'=>true,'readback_verified'=>true,'write_authorized'=>true]];}
 static function plan_data(){return ['existing_request'=>['created_epoch'=>time()-1800,'state'=>'RECORDED','request_id'=>'do-not-expose'],'expires_review_request_after_seconds'=>900,'can_request_review'=>true,'can_issue_signed_approval'=>false,'can_enable_persistent_write'=>false,'plan_sha256'=>'private-plan','required_before_issuance'=>['OWNER_STEPUP_REGISTERED_FIRST_PARTY_SIGNER']];}
 static function history_data(){return ['current_original313_v3_predecessor'=>'NOT_ESTABLISHED','snapshot_is_live'=>false];}

}
require $argv[1];
$c='MAD4B_Company_Original_Lifecycle_Router_V1';
$input=['company'=>'sample-company','environment'=>'production','operation'=>'plugin.install'];
function check($ok,$label){if(!$ok)throw new RuntimeException($label);echo 'PASS '.$label.PHP_EOL;}
$r=$c::readiness($input);
check(is_array($r)&&$r['central_v3_readback']['signature_verified']===true,'central readback shown');
check($r['target_v3_readback']['state']==='TARGET_V3_READBACK_UNAVAILABLE'&&!$r['delegation_verified']&&!$r['authorizes_execution']&&!$r['adds_grants'],'no authority inferred for remote target');
check($c::readiness(array_merge($input,['job'=>'x'])) instanceof WP_Error,'unknown input rejected');
check($c::readiness(array_merge($input,['company'=>'other-company'])) instanceof WP_Error,'unknown target rejected');
$GLOBALS['admin']=false;
check($c::readiness($input) instanceof WP_Error,'nonadmin denied');
$GLOBALS['admin']=true;$GLOBALS['staging']=false;
check($c::readiness($input) instanceof WP_Error,'noncentral staging denied');
$c::readiness_ability();
check(!isset($GLOBALS['ability']),'nonstaging ability not registered');
$GLOBALS['staging']=true;
$c::readiness_routes();$c::readiness_ability();
check($GLOBALS['route'][2]['methods']==='GET','GET route only');
check($GLOBALS['ability'][1]['meta']['mcp']['public']===false&&$GLOBALS['ability'][1]['meta']['annotations']['readonly']===true,'private readonly ability');
check($GLOBALS['ability'][1]['permission_callback']===[$c,'readiness_permission'],'existing admin gate retained');

check($r['owner_review_readback']['current_plan_request_expired']===true,'expired review classified');
check($r['owner_review_readback']['review_is_authorization']===false&&!$r['owner_review_readback']['can_issue_signed_approval'],'review never grants authority');
check($r['owner_review_readback']['predecessor_status']==='NOT_ESTABLISHED'&&!$r['owner_review_readback']['history_snapshot_is_live'],'historical evidence labeled');
check(!str_contains(json_encode($r),'do-not-expose')&&!str_contains(json_encode($r),'private-plan'),'review identifiers not projected');
