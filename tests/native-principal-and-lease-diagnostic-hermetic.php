<?php
/** Isolated diagnostic regression: synthetic WordPress functions, no real credentials or writes. */
define('ABSPATH',__DIR__.'/');
$GLOBALS['options']=[];$GLOBALS['admin']=true;$GLOBALS['cookie']=7;$GLOBALS['reads']=0;
class WP_Error {function __construct(public $code,public $message=''){}}
function add_action(...$args){}
function add_filter(...$args){}
function get_option($key,$default=false){return $GLOBALS['options'][$key]??$default;}
function current_user_can($cap){return $cap==='manage_options'&&$GLOBALS['admin'];}
function get_current_user_id(){return 7;}
function get_userdata($id){return (object)['ID'=>$id];}
function user_can($user,$cap){return $cap==='read'&&$user->ID===7;}
function wp_validate_auth_cookie($cookie,$scheme){$GLOBALS['reads']++;return $GLOBALS['cookie'];}
function sanitize_key($s){return preg_replace('/[^a-z0-9_-]/','',strtolower($s));}
function check($ok,$why){if(!$ok)throw new RuntimeException($why);}
class MAD4B_SCP_Site_Profile {
 static $bound=false;
 static function origin_enrolled(){return self::$bound;}
 static $profile=['authority_ready'=>true,'environment'=>'staging','skills_enabled'=>true];
 static function status(){return self::$profile;}
}
class MAD4B_SCP_Identity_Context {
 static $row=[];
 static function current(){return self::$row;}
}
class MAD4B_SCP_Live_Acceptance_Observer {
 static $ready=true;
 static function build_provenance_identity_status(){return ['identity_ready'=>self::$ready,'source_commit_sha'=>str_repeat('a',40),'build_fingerprint'=>str_repeat('b',64),'package_manifest_digest'=>str_repeat('c',64)];}
}
class MAD4B_SCP_Skill_Registry {static $enabled=true;static function editor_enabled(){return self::$enabled;}}
class MAD4B_SCP_Skill_Seeder {}
class MAD4B_SCP_Skill_Provider_Discovery {}
class MAD4B_SCP_Skill_Runtime_Certification {}
$root=dirname(__DIR__).'/wp-content/plugins/mad4b-site-control-plane/includes/';
require $root.'class-mad4b-scp-delegation-mode.php';
require $root.'class-mad4b-scp-enrollment-dispatch.php';
require $root.'class-mad4b-scp-remote-operation-parity.php';
$d=MAD4B_SCP_Delegation_Mode::class;
$r=$d::diagnostic_status();
check($r['local_session_observed']&&!$r['site_origin_bound']&&!$r['execution_authorized']&&!$r['delegated_execution_evaluated']&&!$r['mutation_performed'],'local diagnostics remain nonauthorizing without site binding');
check($d::verified_wordpress_user()===null,'unbound site still denies verified delegation');
MAD4B_SCP_Site_Profile::$bound=true;
check($d::verified_wordpress_user()->ID===7,'existing verified native principal');
$GLOBALS['cookie']='7';check(!$d::diagnostic_status()['local_session_observed'],'numeric string cookie rejected');
$GLOBALS['cookie']=7;
MAD4B_SCP_Identity_Context::$row=['subject_type'=>'oauth','authenticated'=>true];
$before=$GLOBALS['reads'];
check(!$d::diagnostic_status()['local_session_observed']&&$GLOBALS['reads']===$before,'remote subject not reinterpreted as local cookie');
MAD4B_SCP_Identity_Context::$row=[];
$GLOBALS['options'][$d::OPTION]=$d::INDEPENDENT;
$independent=$d::diagnostic_status();
check($independent['mode']===$d::INDEPENDENT&&$independent['local_session_observed']&&!$independent['execution_authorized']&&!$independent['delegated_execution_evaluated']&&!$independent['mutation_performed']&&$d::verified_wordpress_user()===null,'independent mode preserves observation without delegated authority');
$GLOBALS['admin']=false;check($d::diagnostic_status() instanceof WP_Error,'administrator permission required');
$GLOBALS['admin']=true;
$p=MAD4B_SCP_Remote_Operation_Parity::class;
$m=new ReflectionMethod(MAD4B_SCP_Enrollment_Dispatch::class,'live_managed_skills_preflight');
if(PHP_VERSION_ID<80100)$m->setAccessible(true);
$id=MAD4B_SCP_Live_Acceptance_Observer::build_provenance_identity_status();
$GLOBALS['options'][$p::SKILLS_STATE_OPTION]=['status'=>'running','stage'=>'preflight','operation_id'=>'11111111-1111-4111-8111-111111111111','expected_identity'=>$id];
$lock=$p::SKILLS_LOCK_OPTION;
foreach(['idle'=>null,'expired'=>['owner'=>'fixture','expires_at_epoch'=>time()-60],'active'=>['owner'=>'fixture','expires_at_epoch'=>time()+60],'invalid'=>['owner'=>'fixture','expires_at_epoch'=>'invalid']] as $kind=>$record){
 if($record===null)unset($GLOBALS['options'][$lock]);else $GLOBALS['options'][$lock]=$record;
 $snapshot=$GLOBALS['options'];$a=$m->invoke(null);$b=$p::managed_skills_reconciliation_status();
 $open=in_array($kind,['idle','expired'],true);
 check($a['structurally_ready']===$open&&!$a['authorization_performed']&&!$a['mutation_performed'],'preflight '.$kind);
 check($b['resume_eligible_after_fresh_permission']===$open&&!$b['blind_retry_allowed']&&!$b['mutation_performed'],'status '.$kind);
 if($kind==='invalid')check($b['state']==='invalid_lease_review_required'&&$b['lock']['active']===null&&$b['next_action']==='review_invalid_lease'&&!$b['ready'],'invalid lease diagnostic');
 check($GLOBALS['options']===$snapshot,'read-only '.$kind);
}
$GLOBALS['options'][$p::SKILLS_STATE_OPTION]['status']='completed';
$GLOBALS['options'][$p::SKILLS_STATE_OPTION]['certification_ready']=true;
check(!$p::managed_skills_reconciliation_status()['ready'],'corrupt lease cannot certify completed checkpoint');
// Admission and status must agree on lease validity without projecting the owner
// or exposing malformed optional diagnostic timestamps.
$GLOBALS['options'][$p::SKILLS_STATE_OPTION]['status']='running';
$GLOBALS['options'][$p::SKILLS_STATE_OPTION]['certification_ready']=false;
foreach([true,false] as $valid_expiry){
 $record=['owner'=>'fixture-private-owner','expires_at_epoch'=>$valid_expiry?time()+300:'invalid',
          'acquired_at'=>['unexpected'],'heartbeat_at'=>(object)['unexpected'=>true]];
 $GLOBALS['options'][$lock]=$record;
 $snapshot=$GLOBALS['options'];
 set_error_handler(static function($severity,$message,$file,$line){throw new ErrorException($message,0,$severity,$file,$line);});
 try{$preflight=$m->invoke(null);$status=$p::managed_skills_reconciliation_status();}
 finally{restore_error_handler();}
 check(!$preflight['structurally_ready']&&!$preflight['authorization_performed']&&!$preflight['mutation_performed'],'malformed diagnostic metadata cannot admit execution');
 check(!$status['resume_eligible_after_fresh_permission']&&!$status['ready']&&!$status['blind_retry_allowed']&&!$status['mutation_performed'],'diagnostic status cannot authorize resume');
 check($status['lock']['acquired_at']===''&&$status['lock']['heartbeat_at']===''&&!array_key_exists('owner',$status['lock']),'typed public diagnostics');
 check($status['lock']['state']===($valid_expiry?'ACTIVE':'INVALID_LEASE_REVIEW_REQUIRED'),'lease state preserved');
 check($status['lock']['active']===($valid_expiry?true:null),'typed lease activity');
 check($valid_expiry?(is_int($status['lock']['lease_remaining_seconds'])&&$status['lock']['lease_remaining_seconds']>0):$status['lock']['lease_remaining_seconds']===null,'typed lease duration');
 check($GLOBALS['options']===$snapshot,'diagnostics remain read-only');
}
unset($GLOBALS['options'][$lock]);
check($m->invoke(null)['structurally_ready']&&$p::managed_skills_reconciliation_status()['resume_eligible_after_fresh_permission'],'idle lease preserves structurally eligible resume');
echo "PASS: typed lease diagnostics and admission remain distinct\n";
echo "PASS: principal diagnostics and native lease preflight/status boundaries\n";

$handoff=new ReflectionMethod(MAD4B_SCP_Enrollment_Dispatch::class,'managed_skills_checkpoint_handoff');
if(PHP_VERSION_ID<80100)$handoff->setAccessible(true);
foreach(['idle'=>null,'active'=>['owner'=>'fixture','expires_at_epoch'=>time()+600],'invalid'=>['owner'=>'fixture','expires_at_epoch'=>'invalid']] as $kind=>$record){
 if($record===null)unset($GLOBALS['options'][$lock]);else $GLOBALS['options'][$lock]=$record;
 $h=$handoff->invoke(null);
 check($h['lock_active']===($kind==='invalid'?null:$kind==='active'),'handoff retains typed lease '.$kind);
 check($h['lock_state']===($kind==='invalid'?'INVALID_LEASE_REVIEW_REQUIRED':($kind==='active'?'ACTIVE':'IDLE')),'handoff retains lease state '.$kind);
 check(!$h['blind_retry_allowed']&&!$h['mutation_performed'],'handoff stays read-only '.$kind);
}
unset($GLOBALS['options'][$lock]);
foreach(['authority_ready','skills_enabled'] as $key){
 MAD4B_SCP_Site_Profile::$profile[$key]='false';
 check(!$m->invoke(null)['structurally_ready'],'nonboolean profile '.$key);
 MAD4B_SCP_Site_Profile::$profile[$key]=true;
}
MAD4B_SCP_Live_Acceptance_Observer::$ready='false';
check(!$m->invoke(null)['structurally_ready'],'nonboolean build ready');
MAD4B_SCP_Live_Acceptance_Observer::$ready=true;
MAD4B_SCP_Skill_Registry::$enabled=1;
check(!$m->invoke(null)['structurally_ready'],'nonboolean editor ready');
MAD4B_SCP_Skill_Registry::$enabled=true;
check($m->invoke(null)['structurally_ready'],'valid preflight preserved');
echo "PASS: exact structural evidence and tri-state checkpoint handoff\n";
