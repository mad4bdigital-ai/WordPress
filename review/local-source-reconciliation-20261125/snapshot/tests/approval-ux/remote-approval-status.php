<?php
define('ABSPATH',__DIR__);
class WP_Error {function __construct(public $code,$message,$data=[]){}}
class WP_REST_Server {const READABLE='GET';const CREATABLE='POST';}
class MAD4B_SCP_Adapter_Base {function schema($p,$r=[]){return $p;}function add_ability(...$a){$GLOBALS['abilities'][$a[0]]=$a;}}
function add_action(...$a){}function register_rest_route(...$a){$GLOBALS['routes'][]=$a;}
function get_current_user_id(){return $GLOBALS['uid'];}function current_user_can($c){return $GLOBALS['admin'];}function rest_url($x){return 'https://fixture.invalid/wp-json/'.$x;}function admin_url($x){return 'https://fixture.invalid/wp-admin/'.$x;}
class MAD4B_SCP_Site_Profile {static function user_is_enrolled($id){return $GLOBALS['enrolled'];}}
class MAD4B_SCP_Approval_Tickets {static $ticket=['ability_name'=>'fixture/write','provider'=>'fixture'];static function get($id){return self::$ticket;}}
class MAD4B_SCP_AI_Approval {const ABILITY='mad4b/approval-ai-decide';static $calls=0;static $allowed=false;static function dashboard_projection(){return ['read_only'=>true];}static function delegation_status($a,$i){self::$calls++;return ['allowed'=>self::$allowed,'blockers'=>self::$allowed?[]:['exact_grant_missing']];}}
class MAD4B_SCP_Approval_Decision_Admin {static $c=['profile_ready'=>true,'ready'=>false,'environment'=>'staging','host'=>'fixture.invalid'];static function current_candidate(){return self::$c;}}
class MAD4B_SCP_Original305_Incident_Review {static $s=['observation'=>['fresh'=>true,'legacy_hold_present'=>true,'signed_readiness_admitted'=>false],'ticket_engine_ready'=>true];static function status(){return self::$s;}}
class MAD4B_SCP_Staging_Write_Authority {static function effective(){return false;}}
require dirname(__DIR__,2).'/wp-content/plugins/mad4b-site-control-plane/includes/adapters/class-mad4b-scp-approval-handoff-adapter.php';
function check($x){if(!$x)throw new Exception('remote status assertion failed');}
$GLOBALS['uid']=0;$GLOBALS['admin']=true;$GLOBALS['enrolled']=true;
foreach ([[0,true,true],[1,false,true],[1,true,false]] as [$uid,$admin,$enrolled]){check(MAD4B_SCP_Approval_Handoff_Adapter::remote_status() instanceof WP_Error);}
$uid=1;$admin=true;$enrolled=true;
$r=MAD4B_SCP_Approval_Handoff_Adapter::remote_status();check($r['next_action']==='ORIGINAL_FIRSTPARTY_HOLD_INCIDENT_REVIEW'&&!$r['execution_authorized']&&!$r['decision_exposed']);check(in_array('EXACT_BUILD_PROVENANCE_NOT_READY',$r['blockers'],true));
MAD4B_SCP_Original305_Incident_Review::$s['observation']['fresh']=false;$r=MAD4B_SCP_Approval_Handoff_Adapter::remote_status();check($r['original305']['hold_present']===null&&$r['next_action']==='RECONCILE_EXACT_BUILD');
MAD4B_SCP_Approval_Decision_Admin::$c['ready']=true;$r=MAD4B_SCP_Approval_Handoff_Adapter::remote_status();check($r['next_action']==='READ_ORIGINAL305_STATUS'&&!$r['authorizing']);
MAD4B_SCP_Approval_Handoff_Adapter::register_remote_routes();$a=new MAD4B_SCP_Approval_Handoff_Adapter();$a->register_abilities();check($GLOBALS['routes'][1][2]['methods']==='GET'&&$GLOBALS['routes'][1][2]['permission_callback']===$GLOBALS['abilities']['mad4b/approval-remote-status'][3]&&$GLOBALS['routes'][1][2]['callback'][1]===$GLOBALS['abilities']['mad4b/approval-remote-status'][2]);check(in_array('mad4b/approval-remote-status',$a->ability_names()['read'],true));
echo "PASS: three admission denials, HOLD and source blockers, stale evidence, shared REST/MCP handler and permission, read-only registration\n";

$input=['ticket_id'=>'12345678-1234-1234-1234-123456789012','decision'=>'approve','expected_payload_sha256'=>str_repeat('a',64),'expected_classification_sha256'=>str_repeat('b',64),'operation_input'=>[]];
$r=MAD4B_SCP_Approval_Handoff_Adapter::ai_preflight($input);check(!$r['eligible_at_observation']&&$r['next_ability']===''&&!$r['decision_recorded']);
MAD4B_SCP_AI_Approval::$allowed=true;$r=MAD4B_SCP_Approval_Handoff_Adapter::ai_preflight($input);check($r['eligible_at_observation']&&$r['next_ability']==='mad4b/approval-ai-decide'&&!$r['execution_authorized']);
MAD4B_SCP_Approval_Tickets::$ticket=['ability_name'=>'mad4b/original305-incident-review','provider'=>'mad4b-original305-incident'];$r=MAD4B_SCP_Approval_Handoff_Adapter::ai_preflight($input);check(!$r['eligible_at_observation']&&$r['independent_incident_review_required']&&MAD4B_SCP_AI_Approval::$calls===2);
$input['identity']=['authenticated'=>true];check(MAD4B_SCP_Approval_Handoff_Adapter::ai_preflight($input) instanceof WP_Error);check($GLOBALS['routes'][0][2]['methods']==='POST'&&$GLOBALS['routes'][0][2]['callback'][1]==='ai_preflight');
echo "PASS: denied and eligible exact AI preflight, incident separated, injected identity rejected, REST registration
";
