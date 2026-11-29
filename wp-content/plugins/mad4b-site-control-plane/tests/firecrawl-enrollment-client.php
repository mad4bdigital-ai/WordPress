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
function wp_safe_remote_post($url,$args){
 $GLOBALS['posts'][]=['url'=>$url,'args'=>$args];
 $body=json_decode($args['body'],true);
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
$id='installation_test_12345';
check($c::set_pending_proof($id)===true,'pending proof');
$expected='mad4b-site-control-v1:'.$id.':'.hash('sha256',base64_decode($pub));
check($c::proof_value($id)===$expected,'exact proof');
check($c::proof_value('other_installation_123')===null,'no unrelated proof');
$challenge='validChallenge_123456789';
$sig=$c::sign_challenge('claim',$id,$challenge);
check(sodium_crypto_sign_verify_detached(base64_decode($sig),'mad4b-credential-claim-v1:'.$id.':'.$challenge,base64_decode($pub)),'claim signature');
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
echo "PASS Firecrawl WordPress enrollment identity/proof/signing/HTTPS flow\n";
