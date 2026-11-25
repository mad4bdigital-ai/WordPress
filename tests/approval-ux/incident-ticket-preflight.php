<?php
// No WordPress DB, signing keys, live approval or actual ticket mutation.
define('ABSPATH',__DIR__);define('LOGGED_IN_COOKIE','fixture_cookie');
class WP_Error {function __construct(public $code,public $message='',public $data=[]){}}
class WP_REST_Server {const READABLE='GET';const CREATABLE='POST';}
class WP_Ability {function __construct(private $n,private $d){} function get_name(){return $this->n;}function get_category(){return $this->d['category'];}function get_meta(){return $this->d['meta'];}}
function is_wp_error($v){return $v instanceof WP_Error;}
function wp_json_encode($v,$f=0){return json_encode($v,$f);}
function get_current_user_id(){return 7;}
function current_user_can($c){return $GLOBALS['admin']??true;}
function wp_validate_auth_cookie($c,$type){return $c==='valid'?7:false;}
function wp_get_session_token(){return 'fixture-session';}
function wp_verify_nonce($n,$a){return $n==='valid'&&$a==='wp_rest';}
function get_option($k,$d=false){return $GLOBALS['obs']??$d;}
function wp_has_ability($n){return isset($GLOBALS['abilities'][$n]);}
function wp_get_ability($n){return $GLOBALS['abilities'][$n]??null;}
function wp_register_ability($n,$d){return $GLOBALS['abilities'][$n]=new WP_Ability($n,$d);}
function register_rest_route($ns,$path,$d){$GLOBALS['routes'][$path]=$d;}
class MAD4B_SCP_Site_Profile {static function user_is_enrolled($id){return $GLOBALS['enrolled']??true;}}
class MAD4B_SCP_Policy {static function can_plan_mutations(){return $GLOBALS['plan_allowed']??true;}static function can_approve_mutations(){return $GLOBALS['approve_allowed']??true;}}
class MAD4B_SCP_Approval_Impact_Binding {}
class MAD4B_SCP_Agent_Registry {static function get_agent_by_public_id($id){return ['status'=>'enabled','id'=>1];} static function get_agent_by_id($id){return ['status'=>'enabled','public_id'=>'fixture'];}}
class MAD4B_SCP_Approval_Decision_Admin {static $state=[];static function current_candidate(){return self::$state;}}
class MAD4B_SCP_Approval_Tickets {
 static $calls=0,$binds=0,$decisions=0,$row=[];
 static function create_pending(...$a){self::$calls++;self::$row=['ticket_id'=>'fixture-id','status'=>'pending','ability_name'=>$a[2],'provider'=>$a[3],'server_id'=>$a[1],'target_fingerprint'=>$a[4],'ticket_class'=>$a[6],'agent_id'=>1,'payload_sha256'=>str_repeat('e',64)];return self::$row;}
 static function bind_ticket_to_current_candidate($id){self::$binds++;return $GLOBALS['binding_fail']??false?new WP_Error('fixture_binding_recheck'):true;}
 static function get($id){return self::$row;}
 static function canonical_payload_hash(...$a){return str_repeat('e',64);}
 static function decide_pending($id,$decision,$hash,$context){self::$decisions++;self::$row['status']=$decision==='approve'?'approved':'revoked';return self::$row;}
}
class Request implements ArrayAccess {
 function __construct(public $data){}function get_json_params(){return $this->data;}
 function offsetExists(mixed $o):bool{return $o==='ticket_id';}
 function offsetGet(mixed $o):mixed{return 'fixture-id';}
 function offsetSet(mixed $o,mixed $v):void{}function offsetUnset(mixed $o):void{}
}
require dirname(__DIR__,2).'/wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-original305-incident-review.php';
$c=MAD4B_SCP_Original305_Incident_Review::class;
function ck($v,$m){if(!$v)throw new RuntimeException($m);echo "PASS $m\n";}
$p=['action'=>'review_legacy_ambiguous_signed_write','approval_ability'=>$c::REVIEW_ABILITY,'contract'=>$c::CONTRACT,'host_release_authorized'=>false,'legacy_hold_sha256'=>str_repeat('a',64),'operation_id'=>'host.source.release','registry_sha256'=>str_repeat('b',64),'service_unit_sha256'=>str_repeat('c',64),'state'=>'REQUIRES_FIRSTPARTY_SIGNED_MASTER_REVIEW','supervisor_sha256'=>str_repeat('d',64)];
ksort($p,SORT_STRING);$p['request_sha256']=hash('sha256',json_encode($p,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE));
$req=new Request(['incident_request'=>$p,'agent_public_id'=>'fixture']);$preview=new Request(['incident_request'=>$p]);
$c::register_ability();$c::register_routes();
ck(count($GLOBALS['routes'])===5,'native routes registered');
ck($c::read_ability_names()===[$c::ABILITY],'internal review never discovered as read tool');
ck($GLOBALS['abilities'][$c::REVIEW_ABILITY]->get_meta()['mcp']['surface']==='internal','review is internal');
ck($c::deny_direct_execution() instanceof WP_Error,'direct execution denied');
ck($c::create_pending($req)->code==='mad4b_original305_browser_session_required','direct callback requires browser');
$_COOKIE[LOGGED_IN_COOKIE]='valid';$_SERVER['HTTP_X_WP_NONCE']='valid';
$GLOBALS['plan_allowed']=false;ck($c::create_pending($req)->code==='mad4b_original305_planner_required','planner permission required');$GLOBALS['plan_allowed']=true;
$GLOBALS['enrolled']=false;ck($c::create_pending($req) instanceof WP_Error,'unenrolled admin denied');$GLOBALS['enrolled']=true;
foreach([[],['ready'=>false,'profile_ready'=>true],['ready'=>true,'profile_ready'=>false]] as $state){
 MAD4B_SCP_Approval_Decision_Admin::$state=$state;
 ck($c::create_pending($req)->code==='mad4b_original305_candidate_unavailable','candidate preflight blocks insert');
}
ck(MAD4B_SCP_Approval_Tickets::$calls===0,'no premature ticket');
MAD4B_SCP_Approval_Decision_Admin::$state=['ready'=>true,'profile_ready'=>true];
ck(!$c::review_preflight($preview)['review_prerequisites_observed'],'missing observation blocked');
ck($c::create_pending($req)->code==='mad4b_original305_observation_not_ready','stale observation blocks creation');
$GLOBALS['obs']=['contract'=>'mad4b.original305-diagnostic-snapshot.v1','observation_epoch'=>time()-5,'expires_epoch'=>time()+100,'legacy_hold_present'=>true,'timer_enabled'=>true,'original_v8_registry_exact'=>false,'signed_readiness_admitted'=>false,'wordpress_readback_available'=>true,'wordpress_readback_state'=>'SIGNED_LEASE_ABSENT','hold_evidence_consistency_verified'=>true,'state'=>'ORIGINAL_REGISTRY_CHANGED_HOLD'];
ck(in_array('ORIGINAL_REGISTRY_RECONCILIATION_REQUIRED',$c::review_preflight($preview)['blockers'],true),'registry drift blocked');
ck($c::create_pending($req)->code==='mad4b_original305_observation_not_ready','no ticket under registry drift');
$GLOBALS['obs']['original_v8_registry_exact']=true;$GLOBALS['obs']['state']='LEGACY_AMBIGUOUS_WRITE_HOLD_NEEDS_GOVERNED_RECONCILIATION';
$bad=$p;$bad['legacy_hold_sha256']=str_repeat('f',64);
ck($c::review_preflight(new Request(['incident_request'=>$bad]))->code==='mad4b_original305_review_hash_changed','tamper rejected');
$pre=$c::review_preflight($preview);
ck($pre['review_prerequisites_observed']&&!$pre['authorizing']&&!$pre['ticket_created']&&!$pre['host_source_request_independently_verified_here'],'preview nonauthorizing');
$GLOBALS['binding_fail']=true;ck($c::create_pending($req)->code==='fixture_binding_recheck'&&MAD4B_SCP_Approval_Tickets::$binds===1,'native post-create binding rechecked');
$GLOBALS['binding_fail']=false;$result=$c::create_pending($req);
ck($result['ticket']['status']==='pending'&&!$result['master_approval_issued']&&!$result['host_release_authorized'],'pending review no authority');
$decision=new Request(['incident_request'=>$p,'expected_payload_sha256'=>str_repeat('e',64),'decision'=>'approve']);
$GLOBALS['approve_allowed']=false;ck($c::decide($decision)->code==='mad4b_original305_native_approver_required','approver permission required');$GLOBALS['approve_allowed']=true;
$GLOBALS['obs']['expires_epoch']=time()-1;ck($c::decide($decision)->code==='mad4b_original305_observation_not_ready','stale approval denied');
$GLOBALS['obs']['expires_epoch']=time()+100;
ck($c::decide(new Request(['incident_request'=>$p,'expected_payload_sha256'=>str_repeat('f',64),'decision'=>'approve']))->code==='mad4b_original305_ticket_digest_changed','decision digest exact');
$result=$c::decide($decision);
ck($result['ticket']['status']==='approved'&&!$result['signed_master_envelope_issued']&&!$result['incident_closed']&&!$result['host_release_authorized'],'decision remains administrative only');
ck(MAD4B_SCP_Approval_Tickets::$decisions===1,'only one native decision');
ck($c::decide($decision)->code==='mad4b_original305_ticket_binding_changed','replay rejected');
$GLOBALS['abilities'][$c::REVIEW_ABILITY]=new WP_Ability($c::REVIEW_ABILITY,[]);
ck(!$c::status()['ticket_engine_ready'],'foreign internal registration denied');
