<?php
/** A no-op grant finalizer must not mask an existing binding in this request. */
define('ABSPATH', __DIR__);
function get_option($key,$default=false){return $GLOBALS['stored']??$default;}
function update_option($key,$value,$autoload=false){++$GLOBALS['writes'];if(!empty($GLOBALS['fail_write']))return false;$GLOBALS['stored']=$value;return true;}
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
 foreach(['same','new_build','missing_build','partial_binding','changed_inventory','changed_site','grant_created','grant_revoked','subject_disabled','broad_revoked','duplicate_revoked','unbound','changed_grant_missing_build','invalidated_marker','write_failed'] as $case){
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
  if($case==='invalidated_marker'){$stored=$base+['candidate_binding_contract'=>$c::CANDIDATE_BINDING_CONTRACT];$current=['available'=>false];}
  if($case==='write_failed')$granted=1;
  $GLOBALS['fail_write']=$case==='write_failed';
  $GLOBALS['stored']=$stored;$GLOBALS['writes']=0;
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
   check($GLOBALS['writes']===1&&!isset($status['candidate_bound_at'])&&!isset($status['source_commit_sha']),'Changed scope or grants must not inherit binding: '.$case);
   if($case==='write_failed'){
    check($status['ready']===false&&$status['persistence']==='readback_failed','Failed persistence must not report completion');
   }else{
    check(!isset($GLOBALS['stored']['candidate_bound_at'])&&!isset($GLOBALS['stored']['source_commit_sha']),'Invalidation must persist');
    check($status['persistence']==='recorded','Successful storage readback');
   }
  }
  check($c::effective()===($case==='same'),'No new candidate authority: '.$env.'/'.$case);
  check($binding['match']===($case==='same'),'Exact match semantics');
  if($case!=='write_failed'){
   $runtime->setValue(null,[]);
   $reloaded=$c::candidate_binding_status();
   check($reloaded['match']===$binding['match']&&$reloaded['required']===$binding['required'],'Durable and request-local binding agree');
   if(in_array($case,['changed_grant_missing_build','invalidated_marker'],true))check($reloaded['required']&&!$c::effective(),'Previously required binding cannot become legacy absence');
  }
 }
}
echo "No-op candidate binding continuity: PASS (60 cases)\n";
