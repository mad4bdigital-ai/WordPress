<?php
define('ABSPATH', __DIR__);
define('MINUTE_IN_SECONDS',60);
define('HOUR_IN_SECONDS',3600);
class WP_Error { private $code; function __construct($c,$m=''){$this->code=$c;} function get_error_code(){return $this->code;} }
function is_wp_error($v){return $v instanceof WP_Error;}
function sanitize_key($v){return strtolower(preg_replace('/[^a-z0-9_-]/i','',(string)$v));}
function absint($v){return abs((int)$v);}
function get_option($k,$d=false){return $GLOBALS['options'][$k]??$d;}
function update_option($k,$v,$a=false){$GLOBALS['options'][$k]=$v;return true;}
function wp_clear_scheduled_hook($h){$GLOBALS['events'][]=['clear',$h];}
function wp_schedule_single_event($t,$h){$GLOBALS['events'][]=['schedule',$h,$t];return true;}
function wp_next_scheduled($h){return false;}
function is_admin(){return true;}
function current_user_can($c){return $c==='manage_options';}
class MAD4B_SCP_Schema {
 const VERSION=42; const MIGRATION_ID='fixture';
 static function is_ready(){return true;}
 static function critical_ready(){return $GLOBALS['phase']!=='physical_blocked';}
 static function migration_contract_sha256(){return str_repeat('a',64);}
 static function install_or_upgrade(){++$GLOBALS['install'];return $GLOBALS['phase']==='blocked'?new WP_Error('schema_failure'):true;}
}
class MAD4B_SCP_Audit { static function ensure_head_initialized(){return $GLOBALS['phase']==='audit_blocked'?new WP_Error('audit_failure'):true;} }
class MAD4B_SCP_Crypto_Profile {
 static function default_profile($p){return 'profile';}
 static function provision_for_lifecycle($p){return $GLOBALS['phase']==='crypto_blocked'?new WP_Error('crypto_failure'):true;}
}
class MAD4B_SCP_Runtime_Maintenance_Lease {
 static function acquire($owner){++$GLOBALS['acquire'];return $GLOBALS['busy']?new WP_Error('busy'):'lease';}
 static function refresh($token,$owner){++$GLOBALS['refresh'];return true;}
 static function release($token,$owner){++$GLOBALS['release'];}
}
class MAD4B_SCP_Runtime_Convergence {
 static function restart_grace_status(){return ['active'=>false];}
 static function mark_activation_pending(){++$GLOBALS['pending'];}
}
require dirname(__DIR__).'/includes/class-mad4b-scp-schema-lifecycle.php';
function check($ok,$message){if(!$ok)throw new RuntimeException($message);}
$c=MAD4B_SCP_Schema_Lifecycle::class;
$_SERVER['REQUEST_METHOD']='POST';
foreach(['scheduled','admin','explicit'] as $lane){
 foreach(['ready','blocked','audit_blocked','crypto_blocked','busy','physical_blocked'] as $phase){
  $GLOBALS['phase']=$phase;
  $GLOBALS['busy']=$phase==='busy';
  $GLOBALS['options']=[$c::STATE_OPTION=>['attempts'=>2]];
  $GLOBALS['events']=[];
  foreach(['acquire','release','refresh','install','pending'] as $key)$GLOBALS[$key]=0;
  $before=time();
  if($lane==='scheduled')$c::reconcile_scheduled();
  elseif($lane==='admin')$c::maybe_reconcile_admin_lifecycle();
  else $result=$c::reconcile('explicit');
  check($GLOBALS['acquire']===1,'One lease: '.$lane.'/'.$phase);
  if($phase==='busy'){
   check($GLOBALS['install']===0&&$GLOBALS['release']===0&&$GLOBALS['events']===[],'Busy unchanged');continue;
  }
  check($GLOBALS['release']===1&&$GLOBALS['install']===1,'One worker and release');
  $state=$GLOBALS['options'][$c::STATE_OPTION];
  check($state['state']===($phase==='physical_blocked'?'blocked':$phase),'Actual phase recorded');
  if($phase==='physical_blocked')check($state['error_code']==='mad4b_schema_lifecycle_physical_readback_failed','Successful install return is not physical proof');
  if($phase==='ready'){
   check($state['attempts']===0&&$GLOBALS['pending']===1&&count($GLOBALS['events'])===1,'Successful completion');
  }else{
   $delay=$phase==='crypto_blocked'?60:240;
   check($state['attempts']===3&&$state['next_attempt_at']>=$before+$delay&&$state['next_attempt_at']<=time()+$delay,'Original backoff');
   check($GLOBALS['pending']===0&&count($GLOBALS['events'])===2&&$GLOBALS['events'][1][2]===$state['next_attempt_at'],'Single retry and no false completion');
  }
 }
}
echo "Single schema lifecycle owner: PASS (18 cases)\n";
// Runtime completion must not clear an audit or crypto failure merely
// because the migration receipt and physical tables are ready.
foreach ( ['audit_blocked','crypto_blocked'] as $phase ) {
 $GLOBALS['phase']=$phase;
 $GLOBALS['options']=[$c::STATE_OPTION=>['attempts'=>2,'state'=>$phase,'applied_package_identity'=>$c::package_identity()]];
 $GLOBALS['events']=[];
 check(!$c::mark_current_package_applied('runtime_convergence'),'Incomplete supporting storage cannot finalize: '.$phase);
 $state=$GLOBALS['options'][$c::STATE_OPTION];
 check($state['state']===$phase&&$state['attempts']===3&&$c::needs_reconciliation(),'Failure and retry retained');
 check(count($GLOBALS['events'])===2&&$GLOBALS['events'][1][0]==='schedule','Retry remains scheduled');
 $GLOBALS['phase']='ready';
 check($c::mark_current_package_applied('runtime_convergence'),'Verified recovery can finalize');
 check($GLOBALS['options'][$c::STATE_OPTION]['state']==='ready'&&!$c::needs_reconciliation(),'Recovery readback');
 $completed=$GLOBALS['options'][$c::STATE_OPTION];
 $GLOBALS['phase']=$phase;
 check($c::mark_current_package_applied('runtime_convergence')&&$GLOBALS['options'][$c::STATE_OPTION]===$completed,'Already completed marker stays no-op');
}
echo "Unified lifecycle completion storage: PASS (12 checks)\n";
$GLOBALS['phase']='ready';
$GLOBALS['busy']=false;
$GLOBALS['events']=[];
$state=$GLOBALS['options'][$c::STATE_OPTION];
check($c::reconcile('explicit')===true,'Explicit repair succeeds on existing marker');
check($GLOBALS['options'][$c::STATE_OPTION]===$state,'Explicit healthy repair preserves completion marker');
$GLOBALS['phase']='audit_blocked';
check(is_wp_error($c::reconcile('explicit')),'Explicit repair checks storage even with complete marker');
check($GLOBALS['options'][$c::STATE_OPTION]['state']==='audit_blocked','Explicit repair cannot mask failed audit');
echo "Explicit completion continuity: PASS (4 checks)\n";
