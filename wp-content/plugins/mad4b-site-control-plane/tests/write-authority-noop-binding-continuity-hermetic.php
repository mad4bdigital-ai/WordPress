<?php
/** A no-op grant finalizer must not mask an existing binding in this request. */
define('ABSPATH', __DIR__);
function get_option($key,$default=false){return $GLOBALS['stored']??$default;}
function update_option($key,$value,$autoload=false){
 ++$GLOBALS['writes'];
 if($GLOBALS['fail_write']==='all'||($GLOBALS['fail_write']==='first'&&$GLOBALS['writes']===1))return false;
 $GLOBALS['stored']=$value;return true;
}
function delete_option($key){++$GLOBALS['deletes'];if($GLOBALS['fail_delete'])return false;unset($GLOBALS['stored']);return true;}
function sanitize_key($v){return strtolower(preg_replace('/[^a-z0-9_-]/i','',(string)$v));}
function is_wp_error($v){return $v instanceof WP_Error;}
class WP_Error{private $code;function __construct($code,$message=''){$this->code=$code;}function get_error_code(){return $this->code;}}
require dirname(__DIR__).'/includes/class-mad4b-scp-staging-write-authority.php';
function check($ok,$why){if(!$ok)throw new RuntimeException($why);}
$c=MAD4B_SCP_Staging_Write_Authority::class;
$persist=new ReflectionMethod($c,'persist_ready_status');
$runtime=new ReflectionProperty($c,'status');
$identity=new ReflectionProperty($c,'candidate_identity');
if(PHP_VERSION_ID<80100){$persist->setAccessible(true);$runtime->setAccessible(true);$identity->setAccessible(true);}
$sha=str_repeat('a',40);
$build=['source_commit_sha'=>$sha,'build_fingerprint'=>str_repeat('b',64),'package_manifest_digest'=>str_repeat('c',64),'artifact_identity'=>'mad4b-site-control-plane-fixture-'.$sha];
$base=['contract'=>$c::CONTRACT,'state'=>'ready','ready'=>true,'blocker'=>'','agent_public_id'=>'agent','write_tool_count'=>1,'write_inventory_fingerprint'=>str_repeat('d',64),'site_uuid'=>'site','site_profile_revision'=>1,'site_profile_digest'=>str_repeat('e',64),'origin'=>'https://fixture.test','environment'=>'staging','breakglass_included'=>false];
foreach(['production','staging','development','local'] as $env){
 foreach(['same','new_build','missing_build','partial_binding','changed_inventory','changed_site','grant_created','grant_revoked','subject_disabled','broad_revoked','duplicate_revoked','unbound','changed_grant_missing_build','invalidated_marker','write_failed','delete_fallback','recovery_failed'] as $case){
  $base['environment']=$env;
  $stored=$base+$build+['candidate_binding_contract'=>$c::CANDIDATE_BINDING_CONTRACT,'candidate_bound_at'=>'2026-01-01T00:00:00Z'];
  $current=['available'=>true]+$build;
  $status=$base;
  $granted=$revoked=$disabled=0;
  if($case==='new_build')$current['build_fingerprint']=str_repeat('f',64);
  if($case==='missing_build')$current=['available'=>false];
  if($case==='partial_binding')unset($stored['package_manifest_digest']);
  if($case==='changed_inventory')$status['write_inventory_fingerprint']=str_repeat('f',64);
  if($case==='changed_site')$status['site_uuid']='different-site';
  if($case==='grant_created')$granted=1;
  if($case==='grant_revoked')$revoked=1;
  if($case==='subject_disabled')$disabled=1;
  if($case==='broad_revoked')$status['broad_environment_grants_revoked']=1;
  if($case==='duplicate_revoked')$status['duplicate_exact_allow_grants_revoked']=1;
  if($case==='unbound')$stored=$base;
  if($case==='changed_grant_missing_build'){$granted=1;$current=['available'=>false];}
  if($case==='invalidated_marker'){$stored=$base+['candidate_binding_invalidated'=>true];$current=['available'=>false];}
  $failed=in_array($case,['write_failed','delete_fallback','recovery_failed'],true);
  if($failed)$granted=1;
  $GLOBALS['fail_write']=$case==='write_failed'?'first':($failed?'all':'none');
  $GLOBALS['fail_delete']=$case==='recovery_failed';
  $GLOBALS['stored']=$stored;$GLOBALS['writes']=0;$GLOBALS['deletes']=0;
  $runtime->setValue(null,[]);
  $identity->setValue(null,$current);
  $persist->invokeArgs(null,[&$status,$granted,1,$revoked,$disabled]);
  $runtime->setValue(null,$status);
  $binding=$c::candidate_binding_status();
  $unchanged=in_array($case,['same','new_build','missing_build','partial_binding','unbound','invalidated_marker'],true);
  if($unchanged){
   check($GLOBALS['writes']===0&&$GLOBALS['stored']===$stored,'No-op must not write storage');
   foreach($build as $key=>$value)check(($status[$key]??null)===($stored[$key]??null),'Original evidence only: '.$key);
  }else {
   check($GLOBALS['writes']===($failed?2:1)&&!isset($status['candidate_bound_at'])&&!isset($status['source_commit_sha']),'Changed scope or grants must not inherit binding: '.$case);
   if($failed){
    check($status['ready']===false&&$status['persistence']==='readback_failed','Failed persistence must not report completion');
    check($status['checkpoint_fail_closed_verified']===($case!=='recovery_failed'),'Only verified recovery can be reported');
    if($case==='write_failed'){
     check($GLOBALS['stored']['ready']===false&&$GLOBALS['stored']['candidate_binding_invalidated']===true&&$GLOBALS['deletes']===0,'Blocked checkpoint preserved');
    }elseif($case==='delete_fallback'){
     check(!isset($GLOBALS['stored'])&&$GLOBALS['deletes']===1,'Failed blocked write falls back to verified deletion');
    }else{
     check($GLOBALS['stored']===$stored&&$GLOBALS['deletes']===1&&$status['recovery_required']===true&&$status['recovery_error']==='mad4b_write_authority_fail_closed_persist_failed','Total storage failure must remain explicit');
    }
   }else{
    check(!isset($GLOBALS['stored']['candidate_bound_at'])&&!isset($GLOBALS['stored']['source_commit_sha']),'Invalidation must persist');
    check($status['persistence']==='recorded','Successful storage readback');
   }
  }
  check($c::effective()===($case==='same'),'No new candidate authority: '.$env.'/'.$case);
  check($binding['match']===($case==='same'),'Exact match semantics');
  if($case==='write_failed'||$case==='delete_fallback'){
   $runtime->setValue(null,[]);
   check(!$c::effective(),'Verified recovery denies stale readiness after reload');
  }elseif(!$failed){
   $runtime->setValue(null,[]);
   $reloaded=$c::candidate_binding_status();
   check($reloaded['match']===$binding['match']&&$reloaded['required']===$binding['required'],'Durable and request-local binding agree');
   if(in_array($case,['changed_grant_missing_build','invalidated_marker'],true))check($reloaded['required']&&!$c::effective(),'Previously required binding cannot become legacy absence');
  }
 }
}
echo "No-op candidate binding continuity: PASS (68 cases)\n";

$prepare=new ReflectionMethod($c,'prepare_registry_change');
if(PHP_VERSION_ID<80100)$prepare->setAccessible(true);
foreach(['production','staging','development','local'] as $env){
 foreach(['bound','unbound','already_blocked','absent','storage_failure'] as $case){
  $base['environment']=$env;
  $old=$base+$build+['candidate_bound_at'=>'2026-01-01T00:00:00Z'];
  if($case==='unbound')$old=$base;
  if($case==='already_blocked'){$old['ready']=false;$old['state']='blocked';$old['candidate_binding_invalidated']=true;}
  $GLOBALS['stored']=$old;
  if($case==='absent')unset($GLOBALS['stored']);
  $GLOBALS['writes']=$GLOBALS['deletes']=0;$GLOBALS['fail_write']=$case==='storage_failure'?'all':'none';$GLOBALS['fail_delete']=false;
  $runtime->setValue(null,$old);$identity->setValue(null,['available'=>true]+$build);
  $pending=$base;$pending['ready']=false;$pending['state']='pending';
  $result=$prepare->invoke(null,$pending);
  check(($case==='storage_failure'?is_wp_error($result):$result===true),'Preparation result: '.$case);
  check(!$c::effective(),'Request-local readiness is retired before change');
  check($GLOBALS['writes']===(in_array($case,['already_blocked','absent'],true)?0:1)&&$GLOBALS['deletes']===0,'No unnecessary writes or history deletion');
  if($case==='storage_failure'){check($GLOBALS['stored']===$old,'Failed preparation preserves previous record; caller must stop before mutation');continue;}
  $runtime->setValue(null,[]);
  check(!$c::effective(),'Interrupted reconciliation cannot restore stale readiness');
  if($case==='bound')check($GLOBALS['stored']['candidate_binding_invalidated']===true,'Binding history survives preparation');
  if($case==='unbound')check(empty($GLOBALS['stored']['candidate_binding_invalidated']),'No new binding requirement for legacy state');
 }
}
echo "Registry change preparation: PASS (20 cases)\n";
