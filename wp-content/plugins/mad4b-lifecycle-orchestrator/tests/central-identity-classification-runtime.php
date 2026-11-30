<?php
/** Isolated controller delegation and error classification; no live WordPress. */
define('ABSPATH',__DIR__);
function add_action(...$args){}
function current_user_can($cap){return $cap==='manage_options'&&!empty($GLOBALS['admin']);}
function home_url($path='/'){return 'https://fixture.invalid/';}
class WP_Error {
    private $code;
    public function __construct($code,$message='',$data=[]){$this->code=$code;}
    public function get_error_code(){return $this->code;}
}
function is_wp_error($v){return $v instanceof WP_Error;}
require dirname(__DIR__).'/mad4b-lifecycle-orchestrator.php';
function ck($v,$name){if(!$v)throw new RuntimeException($name);echo "PASS $name\n";}
$c=MAD4B_Lifecycle_Orchestrator::class;
$policy=MAD4B_Unified_Governed_Lifecycle_Policy::class;
ck(!$c::scoped()&&!$c::can_read()&&!$c::can_write(),'missing identity provider blocks all routes');
if(true){class MAD4B_Content_Hub {public static function central_identity_ready(){return !empty($GLOBALS['identity']);}}}
$GLOBALS['admin']=true;
ck(!$c::can_write()&&!$c::can_read(),'admin alone cannot satisfy controller identity');
$GLOBALS['identity']=true;
ck($c::scoped()&&$c::can_read()&&!$c::can_write(),'identity and admin do not replace provider policy');
if(true){class MAD4B_SCP_Policy {public static function can_mutate(){return !empty($GLOBALS['mutate']);}}}
ck(!$c::can_write(),'native write policy denial preserved');
$GLOBALS['mutate']=true;
ck($c::can_write(),'all three existing gates required');
$GLOBALS['admin']=false;
ck(!$c::can_read()&&!$c::can_write(),'controller identity does not grant admin rights');
$r=$policy::plan(['goal'=>'company','site'=>'https://foreign.invalid/']);
ck(is_wp_error($r)&&$r->get_error_code()==='mad4b_policy_resolution_invalid','foreign resolution rejected');
foreach(['COMPANY_TARGET_IDENTITY_NOT_MATCHED','company_target_identity_not_matched'] as $code){
    $r=$policy::classify_error(new WP_Error($code));
    ck($r['state']==='BLOCKED_AUTHORITY'&&$r['retry_write']===false&&$r['action']==='verify_registered_company_target_identity','company identity failure requires original binding verification');
}
$r=$policy::classify_error('commit_uncertain');
ck($r['state']==='NEEDS_RECONCILIATION'&&$r['retry_write']===false,'uncertain write remains frozen');
