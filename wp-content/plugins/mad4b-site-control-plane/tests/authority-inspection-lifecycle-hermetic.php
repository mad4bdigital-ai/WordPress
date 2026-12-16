<?php
define('ABSPATH',__DIR__);
function add_action(...$args){}
class WP_Error {}
function is_wp_error($v){return $v instanceof WP_Error;}
function wp_json_encode($v,$flags=0){return json_encode($v,$flags);}
function wp_next_scheduled($h){return $GLOBALS['next'];}
function wp_schedule_single_event($when,$hook){$GLOBALS['scheduled'][]=$when;$GLOBALS['next']=$when;return true;}
function wp_schedule_event($when,$interval,$hook){$GLOBALS['periodic'][]=$when;$GLOBALS['next']=$when;return true;}
function get_option($k,$d=false){return $GLOBALS['options'][$k]??$d;}
function update_option($k,$v,$autoload=false){$GLOBALS['options'][$k]=$v;return true;}
function do_action($name,$payload){$GLOBALS['emitted'][]=$payload;}
class MAD4B_SCP_Site_Profile {
 static function current_environment(){return $GLOBALS['env'];}
 static function configured(){return true;}
 static function origin_enrolled(){return true;}
 static function site_urls_match_enrollment(){return true;}
 static function site_uuid(){return $GLOBALS['site'];}
}
class MAD4B_SCP_Live_Acceptance_Observer {
 static function build_provenance_status(){return ['manifest_valid'=>true,'runtime_manifest_match'=>true,'source_commit_sha'=>str_repeat('a',40),'build_fingerprint'=>str_repeat('b',64)];}
}
class MAD4B_SCP_Staging_Write_Authority {
 static function reconciliation_plan(){return $GLOBALS['plan'];}
}
require dirname(__DIR__).'/includes/class-mad4b-scp-authority-auto-reconciliation.php';
function check($v,$m){if(!$v)throw new RuntimeException($m);}
$c=MAD4B_SCP_Authority_Auto_Reconciliation::class;
foreach(['staging','production','development','local'] as $env){
 foreach(['plugin_update','theme_update','core_update','plugin_install','unknown','near_due','overdue','later_due'] as $case){
  $GLOBALS['env']=$env;$GLOBALS['scheduled']=[];$GLOBALS['next']=false;
  $details=['type'=>'plugin','action'=>'update','plugins'=>['provider/plugin.php']];
  if($case==='theme_update')$details['type']='theme';
  if($case==='core_update')$details['type']='core';
  if($case==='plugin_install')$details['action']='install';
  if($case==='unknown')$details=null;
  if($case==='near_due')$GLOBALS['next']=time()+20;
  if($case==='overdue')$GLOBALS['next']=time()-20;
  if($case==='later_due')$GLOBALS['next']=time()+1200;
  $c::schedule_soon(null,$details);
  $expected=$env==='staging'&&in_array($case,['plugin_update','later_due'],true)?1:0;
  check(count($GLOBALS['scheduled'])===$expected,'Unexpected schedule: '.$env.'/'.$case);
  $c::schedule_soon(null,$details);
  check(count($GLOBALS['scheduled'])===$expected,'Duplicate event');
 }
}
$GLOBALS['env']='staging';$GLOBALS['site']='site-one';$GLOBALS['options']=[];$GLOBALS['emitted']=[];
$GLOBALS['plan']=['agent_public_id'=>'agent','persisted_grant_records_fingerprint'=>str_repeat('c',64),'candidate_binding'=>['match'=>false],'effective_ready'=>false];
$c::scheduled_inspect();$c::scheduled_inspect();
check(count($GLOBALS['emitted'])===1,'Identical diagnostic suppressed');
$plan_hash=$GLOBALS['emitted'][0]['plan_sha256'];
$GLOBALS['plan']['candidate_binding']['match']=true;
$c::scheduled_inspect();$c::scheduled_inspect();
check(count($GLOBALS['emitted'])===2&&$GLOBALS['emitted'][1]['plan_sha256']===$plan_hash&&$GLOBALS['emitted'][1]['candidate_binding_match'],'Binding resolution must emit without changing operation hash');
$GLOBALS['plan']['effective_ready']=true;
$c::scheduled_inspect();
check(count($GLOBALS['emitted'])===3&&$GLOBALS['emitted'][2]['plan_sha256']===$plan_hash,'Readiness change emitted');
$GLOBALS['site']='site-two';
$c::scheduled_inspect();
check(count($GLOBALS['emitted'])===4,'Site identity diagnostic must not be suppressed');
$GLOBALS['env']='production';
$c::scheduled_inspect();
check(count($GLOBALS['emitted'])===4,'Production inspector not broadened');
echo "Authority inspection lifecycle: PASS (32 scheduling + 5 diagnostic cases)\n";

// Real source classification helper, not a second grant policy.
require dirname(__DIR__).'/includes/class-mad4b-scp-staging-write-grant-reconciliation-plan.php';
class MAD4B_SCP_Staging_Write_Grant_Reconciliation {
 public static function allowed_ability_providers(){return array('mad4b/reviewed'=>'core','mad4b/conflict'=>'other');}
}
$plan=array('exact_grants_existing'=>113,'write_tool_count'=>116,'candidate_binding'=>array('match'=>false),
'exact_grants_missing'=>array(array('ability'=>'mad4b/reviewed','provider'=>'core'),array('ability'=>'mad4b/new','provider'=>'core'),array('ability'=>'mad4b/conflict','provider'=>'core')),
'current_readiness_blockers'=>array('exact_write_grants_missing','runtime_authority_candidate_not_reconciled','audit_unavailable'));
$d=$c::continuity_diagnostics($plan);
check($d['state']==='observed' && count($d['worklist']['reviewed_missing_pairs'])===1 && count($d['worklist']['unreviewed_missing_pairs'])===1 && count($d['worklist']['provider_conflicts'])===1 && $d['worklist']['other_blockers']===array('audit_unavailable'),'separate review and shared blockers');
check(!$d['authorizing'] && !$d['automatic_execution_allowed'] && !$d['worklist']['reviewed_pair_is_existing_grant_evidence'],'no grant creation or inherited permission');
$plan['exact_grants_missing'][]=$plan['exact_grants_missing'][0];check($c::continuity_diagnostics($plan)['state']==='not_observed','duplicate rows fail diagnostic');
// The scheduler must publish a changed evidence worklist without changing the executable plan hash.
$GLOBALS['env']='staging';$GLOBALS['plan']=$plan;$GLOBALS['plan']['exact_grants_missing']=array_slice($plan['exact_grants_missing'],0,3);$GLOBALS['plan']['effective_ready']=false;$GLOBALS['emitted']=[];$GLOBALS['options']=[];
$c::scheduled_inspect();$c::scheduled_inspect();check(count($GLOBALS['emitted'])===1 && $GLOBALS['emitted'][0]['continuity_diagnostics']['state']==='observed','native scheduler worklist receipt');
echo "Authority continuity worklist: PASS\n";
