<?php
error_reporting(E_ALL);
define('ABSPATH','/');
$GLOBALS['opts']=[];
function current_user_can($cap){return $GLOBALS['admin']??true;}
function get_option($key,$default=[]){return $GLOBALS['opts'][$key]??$default;}
function update_option($key,$value,$autoload=false){$GLOBALS['opts'][$key]=$value;return true;}
class WP_Error {public $code;function __construct($code){$this->code=$code;}}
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
echo "PASS Firecrawl WordPress enrollment identity/proof/signing\n";
