<?php
/** Request-local callback evidence lifecycle. No WordPress bootstrap, transport or writes. */
define('ABSPATH', __DIR__ . '/');
class WP_Error { private $code; function __construct($code,$message=''){ $this->code=$code; } function get_error_code(){ return $this->code; } }
function is_wp_error($v){ return $v instanceof WP_Error; }
function wp_json_encode($v,$flags=0){ return json_encode($v,$flags); }
function observation_check($ok,$label){ if(!$ok) throw new RuntimeException('FAIL: '.$label); echo 'PASS '.$label.PHP_EOL; }
class MAD4B_SCP_Transport_Context {
    public static $active = true;
    public static function bounded_write_dispatch_active_for($name){ return self::$active && $name === 'fixture/operation'; }
}
require_once dirname(__DIR__).'/includes/trait-mad4b-scp-authorization-callback-observation.php';
final class AuthorizationObservationFixture {
    use MAD4B_SCP_Authorization_Callback_Observation_Trait;
    private static $operation_claim_in_callback = array();
    public static function capture($name,$result,array $evidence){ self::capture_execution_callback_evidence($name,$result,$evidence); }
}
$f='AuthorizationObservationFixture';
$name='fixture/operation';
$restart=static function()use($f,$name){$f::clear_execution_callback_observation($name);$f::begin_execution_callback_observation($name);$f::mark_execution_callback_started($name);};
$attempt=str_repeat('a',64);
$evidence=array('execution_attempt_sha256'=>$attempt,'execution_receipt'=>array('ability'=>$name,'receipt_id'=>'fixture-receipt','mutation_performed'=>false));

$f::begin_execution_callback_observation($name);
observation_check(!$f::execution_callback_started($name),'begin starts with callback not entered');
observation_check($f::remote_permission_denial_code($name)==='','unclassified permission denial reveals no details');
observation_check($f::request_scope_state()===array('active_execution_observations'=>array(),'observation_count'=>1),'request scope is ability-scoped and non-authorizing');
$f::mark_execution_callback_started($name);
observation_check($f::execution_callback_started($name),'callback entry is recorded locally');
observation_check($f::request_scope_state()['active_execution_observations']===array($name),'active callback appears only in request-local scope');

// A result outside the exact bounded dispatch scope is never retained.
MAD4B_SCP_Transport_Context::$active=false;
$f::capture($name,array('ok'=>true),$evidence);
observation_check($f::take_execution_callback_evidence($name,array('ok'=>true))===null,'evidence ignored outside exact transport dispatch');
MAD4B_SCP_Transport_Context::$active=true;

// A captured result must match exactly and is consumed once.
$result=array('ok'=>true,'changed'=>false);
$f::capture($name,$result,$evidence);
$changed=$result; $changed['changed']=true;
observation_check($f::take_execution_callback_evidence($name,$changed)===null,'changed callback result cannot claim captured receipt');
observation_check($f::take_execution_callback_evidence($name,$result)===null,'mismatched readback consumes the evidence tombstone');
$restart();
$f::capture($name,$result,$evidence);
$got=$f::take_execution_callback_evidence($name,$result);
observation_check($got===$evidence,'matching bounded callback result yields original evidence once');
observation_check($f::take_execution_callback_evidence($name,$result)===null,'captured evidence cannot be replayed');

// Duplicate callback evidence is ambiguous and therefore discarded.
$restart();
$f::capture($name,$result,$evidence);
$f::capture($name,$result,$evidence);
observation_check($f::take_execution_callback_evidence($name,$result)===null,'duplicate captures become ambiguous tombstones');

// Invalid receipts, wrong ability, errors and oversized results stay unobserved.
$wrong=$evidence; $wrong['execution_receipt']['ability']='fixture/other';
$restart();
$f::capture($name,$result,$wrong);
observation_check($f::take_execution_callback_evidence($name,$result)===null,'receipt for another ability is rejected');
$restart();
$f::capture($name,new WP_Error('fixture'),$evidence);
observation_check($f::take_execution_callback_evidence($name,new WP_Error('fixture'))===null,'error result never yields callback evidence');
$restart();
$f::capture($name,str_repeat('x',262145),$evidence);
observation_check($f::take_execution_callback_evidence($name,str_repeat('x',262145))===null,'oversized result is rejected');

// Active callbacks block request reset; explicit clear releases only this ability.
$f::begin_execution_callback_observation($name);
$f::mark_execution_callback_started($name);
observation_check(is_wp_error($f::reset_request_cache()),'active callback blocks request cache reset');
$f::clear_execution_callback_observation($name);
observation_check($f::request_scope_state()===array('active_execution_observations'=>array(),'observation_count'=>0),'clear removes request-local observation and receipt');
observation_check($f::reset_request_cache()===true,'empty request cache can reset cleanly');
observation_check($f::remote_permission_denial_code($name)==='','cleared ability leaves no permission-denial detail');
echo "AUTHORIZATION_CALLBACK_OBSERVATION_HERMETIC: PASS".PHP_EOL;
