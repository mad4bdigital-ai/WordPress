<?php
error_reporting(E_ALL);
define('ABSPATH','/');
$GLOBALS['opts']=[];
function current_user_can($cap){return $GLOBALS['admin']??true;}
function get_option($key,$default=[]){return $GLOBALS['opts'][$key]??$default;}
function update_option($key,$value,$autoload=false){$GLOBALS['opts'][$key]=$value;return true;}
class WP_Error {public $code;function __construct($code){$this->code=$code;}}
function is_wp_error($value){return $value instanceof WP_Error;}
function wp_parse_url($url){return parse_url($url);}
function wp_json_encode($value){return json_encode($value);}
function wp_salt($scheme){return 'fixture-wordpress-auth-salt-not-production';}
function wp_http_validate_url($url){return str_starts_with($url,'https://') && !str_contains($url,'localhost');}
function wp_safe_remote_post($url,$args){
 $GLOBALS['posts'][]=['url'=>$url,'args'=>$args];
 $body=json_decode($args['body'],true);
 if (str_ends_with($url,'/v1/scrape')) return ['status'=>200,'body'=>json_encode(['success'=>true,'data'=>['markdown'=>'fixture']])];
 if (str_ends_with($url,'/credential-challenge')) return ['status'=>202,'body'=>json_encode(['challenge'=>'claimChallenge_123456789'])];
 if (str_ends_with($url,'/credential-claim')) return ['status'=>200,'body'=>json_encode(['access_token'=>str_repeat('a',43),'token_type'=>'Bearer','expires_in'=>86400])];
 if (str_ends_with($url,'/prove')) return ['status'=>202,'body'=>json_encode(['state'=>'VERIFIED_PENDING_APPROVAL'])];
 return ['status'=>202,'body'=>json_encode(['id'=>'installation_test_12345','challenge'=>'validChallenge_123456789'])];
}
function wp_remote_retrieve_response_code($response){return $response['status'];}
function wp_remote_retrieve_body($response){return $response['body'];}

require_once __DIR__.'/../includes/class-mad4b-scp-firecrawl-enrollment-client.php';
function check($condition,$message){if(!$condition){fwrite(STDERR,"FAIL: $message\n");exit(1);}}
$c='MAD4B_SCP_Firecrawl_Enrollment_Client';
$pub=$c::provision();check(is_string($pub) && strlen(base64_decode($pub))===32,'public key');
check($pub===$c::provision(),'stable identity');
$identity=get_option($c::OPTION);
check(!isset($identity['secret_key']) && !empty($identity['secret_cipher']),'signing secret encrypted at rest');
check(!str_contains(json_encode($identity),'secret_key'),'no plaintext signing key');

$id='installation_test_12345';
check($c::set_pending_proof($id)===true,'pending proof');
$expected='mad4b-site-control-v1:'.$id.':'.hash('sha256',base64_decode($pub));
check($c::proof_value($id)===$expected,'exact proof');
check($c::proof_value('other_installation_123')===null,'no unrelated proof');
$challenge='validChallenge_123456789';
$sig=$c::sign_challenge('claim',$id,$challenge);
check(sodium_crypto_sign_verify_detached(base64_decode($sig),'mad4b-credential-claim-v1:'.$id.':'.$challenge,base64_decode($pub)),'claim signature');
$legacy=$GLOBALS['opts'][$c::OPTION];
$legacySecret=openssl_decrypt(substr(base64_decode($legacy['secret_cipher']),28),'aes-256-gcm',hash('sha256',wp_salt('auth').'|mad4b-firecrawl-installation-signing-v1',true),OPENSSL_RAW_DATA,substr(base64_decode($legacy['secret_cipher']),0,12),substr(base64_decode($legacy['secret_cipher']),12,16));
$legacy['secret_key']=base64_encode($legacySecret);
unset($legacy['secret_cipher']);
$GLOBALS['opts'][$c::OPTION]=$legacy;
$legacySig=$c::sign_challenge('claim',$id,$challenge);
check($legacySig===$sig,'legacy key still signs');
check(!isset($GLOBALS['opts'][$c::OPTION]['secret_key']) && !empty($GLOBALS['opts'][$c::OPTION]['secret_cipher']),'legacy key migrated');

check($c::set_pending_proof('../wrong') instanceof WP_Error,'invalid id');
$GLOBALS['admin']=false;
check($c::provision() instanceof WP_Error,'admin provision');
check($c::sign_challenge('claim',$id,$challenge) instanceof WP_Error,'admin signature');
$GLOBALS['admin']=true;
check(!$c::valid_provider_origin('http://provider.example.org'),'reject http');
check(!$c::valid_provider_origin('https://127.0.0.1'),'reject IP');
check(!$c::valid_provider_origin('https://provider.example.org:8443'),'reject port');
check($c::valid_provider_origin('https://provider.example.org'),'accept https origin');
$result=$c::enroll('https://provider.example.org');
check(($result['state']??'')==='VERIFIED_PENDING_APPROVAL','enrollment flow');
check(count($GLOBALS['posts'])===2,'two HTTPS calls');
check($GLOBALS['posts'][0]['args']['sslverify']===true && $GLOBALS['posts'][0]['args']['redirection']===0,'safe transport');
check($c::proof_value('installation_test_12345')===$expected,'proof available after enrollment');
$claim=$c::claim_approved_credential();
check(($claim['state']??'')==='CREDENTIAL_STORED','claim stored');
$stored=get_option($c::TOKEN_OPTION);
check(!str_contains(json_encode($stored),str_repeat('a',43)),'token not stored plaintext');
check(!isset($GLOBALS['opts'][$c::OPTION]['access_token']),'no plaintext identity token');
check(count($GLOBALS['posts'])===4,'claim request pair');
$renewed=$c::refresh_credential();
check(($renewed['state']??'')==='CREDENTIAL_STORED','explicit credential renewal');
$scraped=$c::scrape('https://public.example.org/article');
check(($scraped['success']??false)===true,'bearer scrape');
$last=end($GLOBALS['posts']);
check(str_starts_with($last['args']['headers']['Authorization'],'Bearer '),'bearer header');
check($last['args']['redirection']===0 && $last['args']['sslverify']===true,'safe scrape');
check($c::scrape('http://public.example.org/article') instanceof WP_Error,'reject http target');
$GLOBALS['opts'][$c::TOKEN_OPTION]['expires_at']=time()-1;
check($c::scrape('https://public.example.org/article') instanceof WP_Error,'reject expired token');
$GLOBALS['admin']=false;
check($c::claim_approved_credential() instanceof WP_Error,'admin-only claim');
check($c::refresh_credential() instanceof WP_Error,'admin-only renewal');
check($c::scrape('https://public.example.org/article') instanceof WP_Error,'admin-only scrape');
echo "PASS Firecrawl WordPress enrollment identity/proof/signing/HTTPS claim and encryption\n";
