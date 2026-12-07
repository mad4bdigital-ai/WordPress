<?php
/** Hermetic behavior tests for supplier signing-key challenge, enrollment and revocation. */
define('ABSPATH',__DIR__);
class MAD4B_Cost_Source_Qualification_V1 {}
class WP_Error { public function __construct(public string $code){} public function get_error_code(){return $this->code;} }
function is_wp_error($v){return $v instanceof WP_Error;}
function add_action(...$a){}
function add_filter(...$a){}
function apply_filters($hook,$value,...$args){return $hook==='mad4b/cost-source-evidence/verify-assigned-supplier'?true:$value;}
function current_user_can(...$a){return $GLOBALS['actor']??true;}
function get_current_user_id(){return 7;}
function get_current_blog_id(){return 1;}
function home_url($path=''){return 'https://supplier-fixture.invalid'.$path;}
function wp_json_encode($v,$flags=0){return json_encode($v,$flags);}
function sanitize_text_field($value){return trim(strip_tags((string)$value));}
function set_transient($k,$v,$ttl){$GLOBALS['transients'][$k]=$v;return true;}
function get_transient($k){return $GLOBALS['transients'][$k]??false;}
function delete_transient($k){unset($GLOBALS['transients'][$k]);return true;}
function get_option($k,$default=false){return $GLOBALS['options'][$k]??$default;}
function update_option($k,$v,$autoload=null){$GLOBALS['options'][$k]=$v;return true;}
class SupplierFixtureDB {
 public function prepare($sql,...$args){return $sql.' '.implode(' ',$args);}
 public function get_var($sql){return strpos($sql,'GET_LOCK')!==false?($GLOBALS['lock_ok']??true?1:0):1;}
}
$GLOBALS['wpdb']=new SupplierFixtureDB();
require dirname(__DIR__).'/wp-content/plugins/mad4b-platform/includes/class-mad4b-supplier-document-trust-registry-v1.php';
function expect($condition,$label){if(!$condition)throw new RuntimeException($label);echo "PASS ".$label.PHP_EOL;}
function code_is($value,$code){return is_wp_error($value)&&$value->get_error_code()===$code;}
$key=openssl_pkey_new(['private_key_type'=>OPENSSL_KEYTYPE_RSA,'private_key_bits'=>2048]);
if(!$key)throw new RuntimeException('RSA fixture key generation failed');
openssl_pkey_export($key,$privatePem);
$details=openssl_pkey_get_details($key);
$publicPem=$details['key'];
$input=['supplier_ref'=>'supplier-fixture','key_id'=>'fixture-key-1','issuer_ref'=>'issuer-fixture',
 'credential_ref'=>'credential-fixture','algorithm'=>'rsa-sha256','public_key_pem'=>$publicPem,
 'valid_from'=>'2026-01-01','valid_to'=>'2027-12-31'];
$c='MAD4B_Supplier_Document_Trust_Registry_V1';
$GLOBALS['actor']=false;
expect(code_is($c::issueChallenge($input,7),'supplier_key_enrollment_forbidden'),'challenge requires authorized actor');
$GLOBALS['actor']=true;
$challenge=$c::issueChallenge($input,7);
expect(is_array($challenge)&&$challenge['proof_of_possession_required']===true&&!$challenge['stored'],'challenge is non-persistent until proof');
$bad=$c::completeEnrollment($challenge['nonce'],base64_encode(random_bytes(64)),$c::CONFIRMATION,7);
expect(code_is($bad,'supplier_key_proof_of_possession_failed'),'invalid proof cannot enroll key');
openssl_sign($challenge['message'],$signature,$key,OPENSSL_ALGO_SHA256);
$completed=$c::completeEnrollment($challenge['nonce'],base64_encode($signature),$c::CONFIRMATION,7);
expect(is_array($completed)&&$completed['saved']===true&&$completed['commercially_authorized']===false,'valid proof enrolls without commercial authority');
$registry=get_option($c::OPTION,[]);
expect(count($registry)===1&&!isset(reset($registry)['private_key_pem']),'only public key is persisted');
$duplicateChallenge=$c::issueChallenge($input,7);
openssl_sign($duplicateChallenge['message'],$signature2,$key,OPENSSL_ALGO_SHA256);
expect(code_is($c::completeEnrollment($duplicateChallenge['nonce'],base64_encode($signature2),$c::CONFIRMATION,7),'supplier_key_id_already_registered'),'duplicate key identity rejected');
$identity=['owner_id'=>11,'owner_type'=>'tour'];
$evidence=['supplier_ref'=>'supplier-fixture','document_key_id'=>'fixture-key-1'];
expect(is_array($c::resolve(null,'supplier-fixture','fixture-key-1',11,'tour',[],$identity,$evidence)),'active key resolves only for matching supplier identity');
expect(code_is($c::revoke('supplier-fixture','fixture-key-1','short',7),'supplier_key_revocation_input_invalid'),'short revocation reason rejected');
$revoked=$c::revoke('supplier-fixture','fixture-key-1','credential compromised',7);
expect(is_array($revoked)&&$revoked['revoked']===true,'revocation persists under registry lock');
expect($c::resolve(null,'supplier-fixture','fixture-key-1',11,'tour',[],$identity,$evidence)===null,'revoked key cannot resolve');
$status=$c::status();
expect($status['revoked_keys']===1&&$status['active_keys']===0,'registry status reflects revocation');
$GLOBALS['lock_ok']=false;
expect(code_is($c::revoke('supplier-fixture','fixture-key-1','another valid reason',7),'supplier_key_registry_busy'),'registry lock failure blocks mutation');
echo "SUPPLIER_DOCUMENT_TRUST_REGISTRY_RUNTIME: PASS".PHP_EOL;
