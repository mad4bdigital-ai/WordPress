<?php
/** Isolated source-loader acceptance: no WordPress, real options or DB. */
define('ABSPATH',__DIR__.'/');
define('WP_CLI',true);
class WP_CLI {
    public static $commands=[];public static $last=null;
    public static function add_command($n,$cb){self::$commands[$n]=$cb;}
    public static function error($s){throw new RuntimeException($s);}
    public static function line($s){self::$last=json_decode($s,true);}
}
class MAD4B_Central_VPS_Broker_V1 {const PUBKEY='fixture_key';const JOB='fixture_job_';}
class MAD4B_Broker_Exact_SSH_Authority_V1 {}
class MAD4B_Broker_Remote_SSH_Receipt_V1 {}
function wp_json_encode($v,$f=0){return json_encode($v,$f);}
function get_option($key,$default=false){return $GLOBALS['fixture_options'][$key]??$default;}
function add_option(...$args){throw new RuntimeException('UNEXPECTED_WRITE');}
function get_current_user_id(){return $GLOBALS['owner']?1:0;}
function current_user_can($cap){return $GLOBALS['owner']&&$cap==='manage_options';}
function ok($v,$label){if(!$v)throw new RuntimeException($label);echo "PASS $label\n";}
function deny($callback,$reason,$label){
    try{$callback();}catch(RuntimeException $e){ok($e->getMessage()===$reason,$label);return;}
    throw new RuntimeException('EXPECTED_DENIAL_MISSING');
}
$GLOBALS['owner']=true;$GLOBALS['fixture_options']=[];
require dirname(__DIR__,3).'/wp-content/plugins/mad4b-platform/modules/services/313b-mad4b-native-independent-verifier.php';
$c=MAD4B_Original_313_Receipt_Recovery_Finalizer_V1::class;
ok(class_exists($c,false),'recovery class loaded by original service');
ok(isset(WP_CLI::$commands['mad4b native-313-proof'],WP_CLI::$commands['mad4b dynamic-313-proof']),'original commands preserved');
ok(WP_CLI::$commands['mad4b receipt-recovery']===[$c,'cli'],'separate recovery command registered');
$status=$c::status();
ok($status['operational_ready']===false&&$status['independent_readback_ready']===false&&$status['append_only_certificate_ready']===false,'missing trust denies setup');
ok($status['original_313_certified']===false&&$status['original_313_receipt_issued']===false&&$status['production_mutation']===false,'status cannot certify');
$c::cli(['status'],[]);
ok(WP_CLI::$last===$status,'owner CLI status readback');
$GLOBALS['owner']=false;
deny(fn()=>$c::cli(['status'],[]),'CENTRAL_ORIGINAL_OWNER_REQUIRED','anonymous status denied');
$GLOBALS['owner']=true;
foreach(['check','ingest','finalize'] as $mode)
    deny(fn()=>$c::cli([$mode],[]),'RECOVERY_FIRST_PARTY_ENROLLMENT_REQUIRED','unenrolled '.$mode.' denied');
ok($c::check_exact([])['reason']==='RECOVERY_FIRST_PARTY_ENROLLMENT_REQUIRED','direct unsigned check denied');
ok($c::ingest_exact([])['reason']==='RECOVERY_FIRST_PARTY_ENROLLMENT_REQUIRED','direct unsigned ingest denied');
$GLOBALS['fixture_options'][$c::TRUST_OPTION]=['contract'=>'mad4b.original313.receipt-only-first-party-trust.v1','operation_id'=>$c::OPERATION,'first_party_provider_enrolled'=>true];
ok($c::status()['operational_ready']===false,'unsigned trust flag not accepted');
ok($c::finalize_exact(str_repeat('a',32))['reason']==='RECOVERY_SIGNED_PROOF_NOT_STORED','missing proof cannot finalize');
$GLOBALS['fixture_options'][$c::PROOF_PREFIX.str_repeat('a',32)]=['job_id'=>str_repeat('b',32)];
ok($c::finalize_exact(str_repeat('a',32))['reason']==='RECOVERY_SIGNED_PROOF_JOB_MISMATCH','cross job stored proof denied');
ok($c::review_storage_exact([])['reason']==='RECOVERY_FIRST_PARTY_ENROLLMENT_REQUIRED','storage review cannot bypass enrollment');
echo "RESULT=ISOLATED_RECEIPT_RECOVERY_LOADER_VERIFIED\n";
