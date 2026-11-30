<?php
// Isolated unit test; no WordPress or live signing keys are loaded.
define('ABSPATH', __DIR__);
class WP_Error { public function __construct($code,$message='') {} }
function is_wp_error($x){return $x instanceof WP_Error;}
function current_user_can($x){return true;}
function wp_get_current_user(){return new class {function exists(){return true;}};}
function user_can($user,$cap){return true;}
class MAD4B_SCP_Site_Profile {
    static function configured(){return true;}
    static function current_environment(){return 'staging';}
    static function origin_enrolled(){return true;}
    static function site_urls_match_enrollment(){return true;}
    static function site_uuid(){return 'e5e64bca-ed62-48d2-b2b3-dff693cd702a';}
}
class MAD4B_SCP_OAuth_Resource_Bridge {
    const AUTHORITY_STEP_UP_SCOPE='mad4b:authority:step-up';
    static $active=true; static $scope=true; static $client=true;
    static function verified_bearer_active(){return self::$active;}
    static function verified_bearer_has_scope($x){return self::$scope;}
    static function verified_bearer_client_is($x){return self::$client;}
}
class MAD4B_SCP_Local_OAuth_Server {const CHATGPT_CIMD_CLIENT_ID='fixture';}
class MAD4B_SCP_Identity_Context {
    static $id=[];
    static function current(){return self::$id;}
}
require $argv[1];
$c='MAD4B_SCP_Staging_Write_Owner_Intent';
$m=new ReflectionMethod($c,'remote_receipt_matches');
$actor=['subject_fingerprint'=>str_repeat('a',64),'issuer_fingerprint'=>str_repeat('b',64),'client_fingerprint'=>str_repeat('c',64)];
MAD4B_SCP_Identity_Context::$id=$actor+['authenticated'=>true,'subject_type'=>'oauth','auth_method'=>'oauth2_bearer','session_fingerprint'=>str_repeat('e',64)];
$r=['review_channel'=>'oauth_mcp','remote_actor'=>$actor,'review_digest'=>str_repeat('d',64),'remote_target'=>['operation'=>'mad4b/staging-write-authority-convergence-apply','environment'=>'staging','site_uuid'=>MAD4B_SCP_Site_Profile::site_uuid(),'review_digest'=>str_repeat('d',64)]];
function ck($label,$ok){if(!$ok)throw new RuntimeException($label);echo "PASS ".$label.PHP_EOL;}
ck('exact authenticated OAuth actor and target',$m->invoke(null,$r)===true);
MAD4B_SCP_Identity_Context::$id['session_fingerprint']=str_repeat('f',64);
ck('renewed token same actor',$m->invoke(null,$r)===true);
MAD4B_SCP_Identity_Context::$id['subject_fingerprint']=str_repeat('f',64);
ck('different OAuth subject denied',$m->invoke(null,$r)===false);
MAD4B_SCP_Identity_Context::$id['subject_fingerprint']=$actor['subject_fingerprint'];
MAD4B_SCP_OAuth_Resource_Bridge::$scope=false;
ck('missing step-up denied',$m->invoke(null,$r)===false);
MAD4B_SCP_OAuth_Resource_Bridge::$scope=true;
MAD4B_SCP_OAuth_Resource_Bridge::$client=false;
ck('wrong client denied',$m->invoke(null,$r)===false);
MAD4B_SCP_OAuth_Resource_Bridge::$client=true;
$x=$r;$x['remote_target']['site_uuid']='22222222-2222-4222-8222-222222222222';
ck('different site denied',$m->invoke(null,$x)===false);
$x=$r;$x['remote_target']['operation']='site.code.atomic.install';
ck('different operation denied',$m->invoke(null,$x)===false);
$x=$r;$x['remote_target']['environment']='production';
ck('production substitution denied',$m->invoke(null,$x)===false);
$x=$r;unset($x['remote_actor']);
ck('legacy OAuth receipt unqualified',$m->invoke(null,$x)===false);
ck('existing local browser path unchanged',$m->invoke(null,['review_channel'=>'wp_admin'])===true);
// Isolated original-receipt readback, using a fixture-only HMAC.
define('WP_CLI',true);
function wp_salt($purpose){return 'fixture-only-not-a-live-secret';}
function wp_json_encode($x,$flags=0){return json_encode($x,$flags);}
function get_option($name,$default=false){return $GLOBALS['receipt_fixture_options'][$name]??$default;}
$sign=new ReflectionMethod($c,'signature');
$mark=new ReflectionMethod($c,'audit_commit_signature');
$record=$r+['owner'=>7,'issued'=>time()-1,'expires'=>time()+100,'nonce'=>str_repeat('1',32)];
$record['receipt_sha256']=$sign->invoke(null,$record);
$h=$record['receipt_sha256'];
$key=$c::AUDIT_COMMIT_PREFIX.substr($h,0,40);
$GLOBALS['receipt_fixture_options']=[$c::OPTION=>$record,$key=>['receipt'=>$h,'signature'=>$mark->invoke(null,$record)]];
$out=$c::remote_intent_readback($h);
ck('original signed and audited receipt readback',$out['state']==='ORIGINAL_INTENT_VERIFIED_UNCLAIMED' && $out['authorization_conferred']===false);
ck('wrong receipt rejected',$c::remote_intent_readback(str_repeat('0',64))['state']==='ORIGINAL_INTENT_NOT_VERIFIED');
$GLOBALS['receipt_fixture_options']['mad4b_scp_owner_claim_'.substr($h,0,40)]=['receipt'=>$h];
ck('claimed receipt not reusable',$c::remote_intent_readback($h)['state']==='ORIGINAL_INTENT_CLAIMED');
unset($GLOBALS['receipt_fixture_options']['mad4b_scp_owner_claim_'.substr($h,0,40)]);
unset($GLOBALS['receipt_fixture_options'][$key]);
ck('missing audit rejected',$c::remote_intent_readback($h)['state']==='ORIGINAL_INTENT_NOT_VERIFIED');
$GLOBALS['receipt_fixture_options'][$key]=['receipt'=>$h,'signature'=>$mark->invoke(null,$record)];
$GLOBALS['receipt_fixture_options'][$c::OPTION]['remote_target']['operation']='site.code.atomic.install';
ck('altered receipt rejected',$c::remote_intent_readback($h)['state']==='ORIGINAL_INTENT_NOT_VERIFIED');
