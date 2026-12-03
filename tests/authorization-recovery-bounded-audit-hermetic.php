<?php
/** Isolated recovery evidence fixture. No live audit reads or mutations. */
define('ABSPATH', __DIR__.'/');
class WP_Error {}
function is_wp_error($v){return $v instanceof WP_Error;}
function sanitize_key($v){return strtolower(preg_replace('/[^a-zA-Z0-9_-]/','',$v));}
class MAD4B_SCP_Audit {
 public static $lookup;
 public static function execution_checkpoint_events($attempt,$limit){return self::$lookup;}
}
class MAD4B_SCP_Execution_Evidence_Policy {
 public static $calls=0;
 public static function crash_point($point){++self::$calls;return ['state'=>'COMPLETED','terminal'=>true];}
}
require dirname(__DIR__).'/wp-content/plugins/mad4b-site-control-plane/includes/trait-mad4b-scp-authorization-recovery-state.php';
class FixtureRecovery {use MAD4B_SCP_Authorization_Recovery_State_Trait;}
$attempt=str_repeat('a',64);
$base=['events'=>[['summary'=>['reason_code'=>'unified_execution_receipt_committed']]],'chain_valid'=>true,'head_consistent'=>true];
foreach([true,null,'false',0] as $bounded){
 MAD4B_SCP_Audit::$lookup=$base+['scan_bound_reached'=>$bounded];
 $r=FixtureRecovery::execution_attempt_state($attempt);
 if($r['state']!=='RECONCILING'||$r['terminal']!==false||$r['blind_retry_allowed']!==false||$r['authorizing']!==false)throw new RuntimeException('Bounded evidence certified');
}
MAD4B_SCP_Audit::$lookup=$base;
$r=FixtureRecovery::execution_attempt_state($attempt);
if($r['state']!=='RECONCILING'||MAD4B_SCP_Execution_Evidence_Policy::$calls!==0)throw new RuntimeException('Missing bound certified');
MAD4B_SCP_Audit::$lookup=$base+['scan_bound_reached'=>false];
$r=FixtureRecovery::execution_attempt_state($attempt);
if($r['state']!=='COMPLETED'||MAD4B_SCP_Execution_Evidence_Policy::$calls!==1||$r['authorizing']!==false)throw new RuntimeException('Complete evidence path lost');
echo "PASS bounded recovery evidence; 6 cases\n";
