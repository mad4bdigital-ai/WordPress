<?php
// Isolated fixture: no WordPress bootstrap, no live signing keys, no live options.
define('ABSPATH', '/isolated-test/');
class WP_Error {public function __construct(private $code,$message,$data){} public function get_error_code(){return $this->code;}}
class FixtureResponse {public function __construct(public $body){} public function header($k,$v){}}
class MAD4B_Host_V3_Owner_Console {const SITE='11111111-1111-4111-8111-111111111111'; public static function plan_data(){return ['plan'=>['source_head'=>str_repeat('a',40)],'plan_sha256'=>str_repeat('b',64)];}}
function add_action(...$args){} function is_user_logged_in(){return false;} function rest_ensure_response($r){return new FixtureResponse($r);} function is_wp_error($x){return $x instanceof WP_Error;} function wp_json_encode($x,$flags=0){return json_encode($x,$flags);} function get_option($k,$d=false){return $GLOBALS['options'][$k]??$d;}
$root=sodium_crypto_sign_keypair();$resource=sodium_crypto_sign_keypair();$owner=sodium_crypto_sign_keypair();$issuer=sodium_crypto_sign_keypair();
define('MAD4B_HOST_V3_ORIGINAL313_PUBLIC_B64',base64_encode(sodium_crypto_sign_publickey($root)));
if (!in_array('--no-312',$argv,true)) define('MAD4B_HOST_V3_ORIGINAL312_PUBLIC_B64',base64_encode(sodium_crypto_sign_publickey($resource)));
require $argv[1];
function check($ok,$label){if(!$ok){fwrite(STDERR,"FAIL: $label\n");exit(1);}echo "PASS: $label\n";}
function status(){return MAD4B_Host_V3_Remote_Handoff::remote_status(null)->body;}
function signed_fixture($r,$kp){unset($r['signature']);ksort($r,SORT_STRING);$sig=sodium_crypto_sign_detached(MAD4B_Host_V3_Remote_Handoff::HANDOFF_DOMAIN.json_encode($r,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE),sodium_crypto_sign_secretkey($kp));$r['signature']=base64_encode($sig);return $r;}
$GLOBALS['options']=[];
if(in_array('--no-312',$argv,true)){check(status()['offer_state']==='mad4b_remote_crypto_unavailable','missing 312 pin handled without PHP fatal');exit;}
check(status()['offer_state']==='mad4b_remote_independent_offer_absent','absent offer');
$r=['contract'=>MAD4B_Host_V3_Remote_Handoff::HANDOFF,'company'=>'mad4b-central','environment'=>'staging','site_uuid'=>MAD4B_Host_V3_Owner_Console::SITE,'target_host_id'=>'hostinger-primary','request_id'=>str_repeat('c',32),'plan_sha256'=>str_repeat('b',64),'predecessor_sha256'=>str_repeat('d',64),'enrollment_sha256'=>str_repeat('e',64),'source_commit_sha'=>str_repeat('a',40),'owner_stepup_public_b64'=>base64_encode(sodium_crypto_sign_publickey($owner)),'owner_stepup_enrollment_sha256'=>str_repeat('f',64),'original305_issuer_public_b64'=>base64_encode(sodium_crypto_sign_publickey($issuer)),'original305_issuer_enrollment_sha256'=>str_repeat('1',64),'identity_authority_confirmed'=>true,'monotonic_predecessor_verified'=>true,'issued_epoch'=>time()-1,'expires_epoch'=>time()+30,'state'=>'READY_FOR_OWNER_STEPUP'];
$k=MAD4B_Host_V3_Remote_Handoff::OFFER_OPTION;$GLOBALS['options'][$k]=signed_fixture($r,$root);$s=status();check($s['signed_root_offer_present']===true && $s['original313_current_predecessor']==='SIGNED_ROOT_OFFER_VERIFIED','verified offer changes advisory state');check($s['host_write_authorized']===false && $s['owner_stepup_signed']===false && $s['root_independent_reverification_required']===true,'verified offer confers no authority');
$GLOBALS['options'][$k]['signature']=base64_encode(str_repeat('x',64));check(status()['offer_state']==='mad4b_remote_offer_signature_invalid','forged offer rejected');
$GLOBALS['options'][$k]=signed_fixture(array_replace($r,['plan_sha256'=>str_repeat('9',64)]),$root);check(status()['offer_state']==='mad4b_remote_offer_plan_drift','source plan drift rejected');
$GLOBALS['options'][$k]=signed_fixture(array_replace($r,['expires_epoch'=>time()-1]),$root);check(status()['signed_root_offer_present']===false,'expired offer rejected');
$GLOBALS['options'][$k]=signed_fixture(array_replace($r,['site_uuid'=>'22222222-2222-4222-8222-222222222222']),$root);check(status()['signed_root_offer_present']===false,'other site rejected');
$GLOBALS['options'][$k]=signed_fixture(array_replace($r,['owner_stepup_public_b64'=>$r['original305_issuer_public_b64']]),$root);check(status()['signed_root_offer_present']===false,'overlapping signer roles rejected');
