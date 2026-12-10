<?php
/** Exercise the original checkpoint retirement owner with memory-only WordPress doubles. */
define('ABSPATH',__DIR__.'/');
define('MAD4B_SCP_VERSION','0.4.146');
function add_action($h,$c,$p=10){}
function get_option($k,$d=false){return $GLOBALS['opts'][$k]??$d;}
function add_option($k,$v,$deprecated='',$autoload=null){
 if(array_key_exists($k,$GLOBALS['opts']))return false;
 $GLOBALS['opts'][$k]=$v;return true;
}
function update_option($k,$v,$autoload=null){
 if($GLOBALS['archive_fail'])return false;
 $GLOBALS['opts'][$k]=$v;
 if($GLOBALS['replace_after_archive'])$GLOBALS['opts'][MAD4B_SCP_Runtime_Convergence::CHECKPOINT_OPTION]['state']='running';
 return true;
}
function delete_option($k){unset($GLOBALS['opts'][$k]);return true;}
function wp_next_scheduled($h){return false;}
function wp_clear_scheduled_hook($h){$GLOBALS['cleared'][]=$h;return 1;}
function wp_cache_delete($k,$g=null){}
function maybe_serialize($v){return serialize($v);}
function absint($v){return abs((int)$v);}
function sanitize_key($v){return preg_replace('/[^a-z0-9_-]/','',strtolower($v));}
function sanitize_text_field($v){return trim(strip_tags($v));}
class MAD4B_SCP_Environment {static function effective(){return $GLOBALS['environment'];}}
class MAD4B_SCP_Runtime_Maintenance_Lease {
 static function status(){return $GLOBALS['lease'];}
}
class MAD4B_SCP_G8_Record {static function inert($v){return is_array($v)&&$GLOBALS['record_valid'];}}
class CheckpointFixtureDb {
 public $options='wp_options';
 function prepare($q,...$args){return [$q,$args];}
 function query($prepared){
  [$sql,$args]=$prepared;
  check_retirement(strpos($sql,'AND BINARY option_value = BINARY %s')!==false,'exact binary compare-and-delete SQL');
  [$key,$value]=$args;
  check_retirement($key===MAD4B_SCP_Runtime_Convergence::CHECKPOINT_OPTION,'delete only the checkpoint option');
  check_retirement(count(get_option('mad4b_scp_runtime_checkpoint_archive_v1',[]))===1,'archive exists before deletion');
  if($GLOBALS['cas_race'])$GLOBALS['opts'][$key]['state']='running';
  if(!isset($GLOBALS['opts'][$key])||serialize($GLOBALS['opts'][$key])!==$value)return 0;
  unset($GLOBALS['opts'][$key]);return 1;
 }
}
function check_retirement($ok,$message){if(!$ok)throw new RuntimeException($message);}
require dirname(__DIR__).'/includes/class-mad4b-scp-runtime-convergence.php';
$c=MAD4B_SCP_Runtime_Convergence::class;
$key=$c::CHECKPOINT_OPTION;
$archive='mad4b_scp_runtime_checkpoint_archive_v1';
$lock='mad4b_scp_checkpoint_retirement_lock_v1';
$checkpoint=['contract'=>'mad4b.runtime-convergence.v1','source'=>'self_update','state'=>'pending_manual_resume',
 'resume_blocker'=>'mad4b_automation_automation_kill_switch',
 'target_identity'=>['version'=>'0.4.145','source_commit_sha'=>str_repeat('a',40),'build_fingerprint'=>str_repeat('b',64),
 'package_manifest_digest'=>str_repeat('c',64),'artifact_identity'=>'fixture-old'],
 'created_at'=>gmdate('c'),'updated_at'=>gmdate('c')];
function reset_retirement($env,$record){
 $GLOBALS['environment']=$env;
 $GLOBALS['opts']=[MAD4B_SCP_Runtime_Convergence::CHECKPOINT_OPTION=>$record,'unrelated_option'=>'preserve'];
 $GLOBALS['wpdb']=new CheckpointFixtureDb();
 $GLOBALS['lease']=['active'=>false,'fence_token_conflict'=>false,'invalid_fence_count'=>0,'active_fence_count'=>0];
 $GLOBALS['cleared']=[];$GLOBALS['record_valid']=true;
 $GLOBALS['archive_fail']=false;$GLOBALS['replace_after_archive']=false;$GLOBALS['cas_race']=false;
}
foreach(['production','staging','development','local'] as $env){
 reset_retirement($env,$checkpoint);
 $r=$c::retire_superseded_manual_checkpoint();
 check_retirement(($r['state']??'')==='retired_to_audit_archive','retirement fails in '.$env);
 check_retirement(!isset($GLOBALS['opts'][$key])&&!isset($GLOBALS['opts'][$lock]),'checkpoint and own lock removed');
 $receipt=get_option($archive)[0];
 check_retirement($receipt['environment']===$env&&$receipt['checkpoint_sha256']===hash('sha256',serialize($checkpoint))
  &&$receipt['installed_version_at_retirement']===MAD4B_SCP_VERSION,'exact archive identity');
 check_retirement($GLOBALS['cleared']===[$c::CRON_HOOK]&&get_option('unrelated_option')==='preserve','only own resume hook cleared');
 check_retirement($r['authority_granted']===false&&$r['replay_performed']===false,'no authority or replay');
 check_retirement($c::retire_superseded_manual_checkpoint()['state']==='not_a_retirable_checkpoint'
  &&count(get_option($archive))===1,'idempotent rerun');
}
foreach(['active','fence_token_conflict','invalid_fence_count','active_fence_count'] as $field){
 reset_retirement('production',$checkpoint);$GLOBALS['lease'][$field]=1;
 check_retirement($c::retire_superseded_manual_checkpoint()['state']==='maintenance_fence_active_or_unverified','lease conflict '.$field);
 check_retirement(get_option($key)===$checkpoint&&!get_option($archive)&&!$GLOBALS['cleared'],'fenced checkpoint unchanged');
}
foreach(['0.4.146','0.4.147',''] as $target){
 $record=$checkpoint;$record['target_identity']['version']=$target;reset_retirement('staging',$record);
 check_retirement($c::retire_superseded_manual_checkpoint()['state']==='version_supersession_unproven','current/newer/unknown version preserved');
 check_retirement(get_option($key)===$record&&!get_option($archive),'version-blocked record unchanged');
}
reset_retirement('local',$checkpoint);$GLOBALS['record_valid']=false;
check_retirement($c::retire_superseded_manual_checkpoint()['state']==='checkpoint_record_invalid'&&get_option($key)===$checkpoint,'invalid record preserved');
reset_retirement('production',$checkpoint);$GLOBALS['archive_fail']=true;
check_retirement($c::retire_superseded_manual_checkpoint()['state']==='archive_persist_failed'&&get_option($key)===$checkpoint&&!$GLOBALS['cleared'],'archive failure preserves active record');
reset_retirement('development',$checkpoint);$GLOBALS['replace_after_archive']=true;
check_retirement($c::retire_superseded_manual_checkpoint()['state']==='checkpoint_changed_after_archive'&&get_option($key)['state']==='running'&&!$GLOBALS['cleared'],'changed record preserved after archive');
reset_retirement('staging',$checkpoint);$GLOBALS['cas_race']=true;
check_retirement($c::retire_superseded_manual_checkpoint()['state']==='checkpoint_retirement_raced'&&get_option($key)['state']==='running'&&!$GLOBALS['cleared'],'CAS prevents deletion of replacement');
reset_retirement('production',$checkpoint);$GLOBALS['opts'][$lock]=['expires_at'=>time()+100];
check_retirement($c::retire_superseded_manual_checkpoint()['state']==='retirement_already_running'&&get_option($key)===$checkpoint,'active retirement lock preserved');
echo "PASS: RUNTIME_CHECKPOINT_RETIREMENT_HERMETIC four environments, version, lease, archive and CAS guards\n";
