<?php
/** End-to-end target CAS mock, with EPHEMERAL test signing key only.
 * Never loads a real broker key/private key or touches a WordPress database.
 */
define('ABSPATH','/');
define('WP_CLI',true);
define('ARRAY_A','ARRAY_A');
$GLOBALS['ROW_META']='old-rate-value';
$GLOBALS['COMPANY_DIGEST']=str_repeat('d',64);
$GLOBALS['FORCE_DRIFT']=false;
$GLOBALS['FORCE_UPDATE_FAILURE']=false;
$GLOBALS['OPTIONS']=[];
$GLOBALS['TX_BACKUP']=null;
$GLOBALS['TX_COUNT']=0;
$GLOBALS['WRITES']=0;
$GLOBALS['SITE_DRIFT']=false;
$GLOBALS['ADMIN']=true;
$GLOBALS['TEST_DB']=null;
function add_action(...$args){}
class WP_Error {
 public function __construct(private $code,$message='',$data=[]){}
 public function get_error_code(){return $this->code;}
}
function is_wp_error($v){return $v instanceof WP_Error;}
function sanitize_key($v){return preg_replace('/[^a-z0-9_\-]/','',strtolower($v));}
function wp_using_ext_object_cache(){return $GLOBALS['EXT_CACHE']??false;}
class MAD4B_SCP_Database_Topology {
 public static $fingerprint='';
 public static function assert_write_ready($refresh=true){
  return ['ready'=>true,'read_your_writes'=>true,'server_fingerprint'=>str_repeat('b',64),'connection_fingerprint'=>self::$fingerprint?:str_repeat('c',64)];
 }
 public static function assert_same_writer($expected){
  return ($expected['connection_fingerprint']??null)===self::assert_write_ready()['connection_fingerprint']?self::assert_write_ready():new WP_Error('writer_changed');
 }
}
class MAD4B_SCP_Schema {
 public static function transactional_storage_status($keys=[],$refresh=false){
  return ['ready'=>true,'contract'=>'fixture','connection_fingerprint'=>MAD4B_SCP_Database_Topology::assert_write_ready()['connection_fingerprint']];
 }
 public static function wordpress_resource_storage_status(){
  return ['contract'=>'mad4b.wordpress-resource-storage-observation.v1','tables'=>array_fill(0,6,[]),'ready'=>!($GLOBALS['STORAGE_UNREADY']??false),'connection_fingerprint'=>MAD4B_SCP_Database_Topology::assert_write_ready()['connection_fingerprint'],'observation_sha256'=>str_repeat('d',64)];
 }
}
class MAD4B_SCP_Database_Failure_Semantics {
 public static function error($code,...$args){return new WP_Error($code);}
}
require dirname(__DIR__).'/wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-database-transaction-guard.php';

function wp_is_uuid($id){return is_string($id)&&preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D',$id);}
function current_user_can($cap){return ($GLOBALS['ADMIN']??true) &&$cap==='manage_options';}
function wp_json_encode($x,$flags=0){return json_encode($x,$flags);}
function wp_cache_delete(...$args){return true;}
function home_url($x='/'){return 'https://wayfatours.com/';}
function untrailingslashit($x){return rtrim($x,'/');}
function wp_get_environment_type(){return 'production';}
function get_post_type_object($type){
 return $type==='tour-rates'?(object)['public'=>true]:null;
}
class WP_CLI{public static function add_command(...$args){}}
class MAD4B_SCP_Site_Profile{
 public static function profile(){return [
  'site_uuid'=>'a3a7cc36-db7e-4a14-8456-b41857def05c',
  'canonical_origin'=>'https://wayfatours.com',
  'environment'=>'production'
 ];}
 public static function status(){return [
   'configured'=>true,'origin_match'=>true,'environment_match'=>true,
   'deployment_binding_match'=>!($GLOBALS['SITE_DRIFT']??false),
   'site_uuid'=>'a3a7cc36-db7e-4a14-8456-b41857def05c'
 ];}
}
class MAD4B_Company_Exact_Resource_Evidence_V1{
 public static function inspect_owned_post($id,$lease){
  if(is_wp_error(MAD4B_SCP_Database_Transaction_Guard::observe_owned_transaction($lease)))return ['state'=>'EXACT_RESOURCE_READBACK_HOLD'];
  $GLOBALS['OWNED_READS']=1+($GLOBALS['OWNED_READS']??0);
  $row=self::facts('wordpress.post',$id);
  if($GLOBALS['PHYSICAL_DRIFT']??false)$row['before_sha256']=str_repeat('e',64);
  return $row;
 }
 public static function inspect($type,$id){
  if($GLOBALS['TX_BACKUP']!==null)throw new RuntimeException('NATIVE_READ_INSIDE_TRANSACTION');
  return self::facts($type,$id);
 }
 private static function facts($type,$id){
  if($type!=='wordpress.post'||$id!=='61152')
   return ['state'=>'EXACT_RESOURCE_READBACK_HOLD'];
  $value=$GLOBALS['ROW_META'];
  return [
   'state'=>'EXACT_RESOURCE_READ_ONLY_OBSERVED',
   'resource_key'=>'wordpress.post:61152',
   'site_uuid'=>'a3a7cc36-db7e-4a14-8456-b41857def05c',
   'canonical_origin'=>'https://wayfatours.com',
   'environment'=>'production',
   'before_sha256'=>hash('sha256','post-state:'.$value),
   'resource_manifest_sha256'=>hash('sha256','manifest:'.$value),
   'company_preservation_sha256'=>$GLOBALS['COMPANY_DIGEST']
  ];
 }
}
class MAD4B_Cache_Lifecycle_V1 {
 const OPTION='fixture_cache_ledger';
 public static function preview_rate_title_intents($id){
  if($GLOBALS['TX_BACKUP']!==null)throw new RuntimeException('PREVIEW_IN_TRANSACTION');
  return ($GLOBALS['NO_CACHE_PREVIEW']??false)?[]:['fixture-intent'];
 }
 public static function capture_owned_resource_generation($lease,$id){
  if(is_wp_error(MAD4B_SCP_Database_Transaction_Guard::observe_owned_transaction($lease)))return null;
  return ['head'=>'fixture-before','post_id'=>$id];
 }
 public static function persist_owned_route_intents($lease,$intents,$id,$before=null,?string &$intentEvidence=null){
  $intentEvidence=null;
  if($before!==['head'=>'fixture-before','post_id'=>$id])return false;
  if(is_wp_error(MAD4B_SCP_Database_Transaction_Guard::observe_owned_transaction($lease)))return false;
  if($GLOBALS['FAIL_CACHE_INTENT']??false)return false;
  $GLOBALS['CACHE_INTENTS']=$intents;
  // Deterministic mock participant evidence; real persistence is tested by the isolated Core CAS fixture.
  $intentEvidence=hash('sha256',serialize(['fixture-only-cache-intent',$id,$before,$intents]));
  return true;
 }
}
class FakeDB{
 public $last_error='';
 private $savepoints=[];
 private $errors_suppressed=false;
 public function suppress_errors($suppress=true){
  $previous=$this->errors_suppressed;
  $this->errors_suppressed=(bool)$suppress;
  return $previous;
 }
 public $prefix='wp_';
 public $posts='wp_posts',$postmeta='wp_postmeta',$term_relationships='wp_term_relationships',$term_taxonomy='wp_term_taxonomy',$terms='wp_terms',$options='wp_options';
 public function prepare($sql,...$args){return ['sql'=>$sql,'args'=>$args];}
 public function get_row($query,$mode=null){
  $sql=is_array($query)?$query['sql']:$query;
  if(str_contains($sql,'FROM wp_term_taxonomy'))return ($GLOBALS['MISSING_TAXONOMY']??false)?null:['term_taxonomy_id'=>1,'term_id'=>2];
  if(str_contains($sql,'FROM wp_terms'))return ($GLOBALS['MISSING_TERM']??false)?null:['term_id'=>2];
  return ['ID'=>61152,'post_type'=>'tour-rates'];
 }
 public function get_results($query,$mode=null){
  $this->last_error='';
  $sql=is_array($query)?$query['sql']:$query;
  if(str_contains($sql,'FROM wp_postmeta')&&str_contains($sql,'meta_key=%s'))
   return [['meta_id'=>902,'meta_value'=>$GLOBALS['ROW_META']]];
  if(str_contains($sql,'FROM wp_postmeta'))return [['meta_id'=>902]];
  if(str_contains($sql,'FROM wp_term_relationships'))return [['term_taxonomy_id'=>1]];
  if(str_contains($sql,'FROM wp_options')){
   $name=$query['args'][0]??null;
   if(!is_string($name)||!array_key_exists($name,$GLOBALS['OPTIONS']))return [];
   $value=$GLOBALS['OPTIONS'][$name];
   if(str_contains($sql,'OCTET_LENGTH(option_value)<=4096')&&strlen($value)>4096)$value=null;
   return [['option_name'=>$name,'option_value'=>$value,'autoload'=>'no']];
  }
  return [];
 }
 public function query($q){
  $sql=is_array($q)?$q['sql']:$q;
  $this->last_error='';
  if(str_starts_with($sql,'SAVEPOINT ')){
   if($GLOBALS['TX_BACKUP']!==null)$this->savepoints[substr($sql,10)]=true;
   return 1;
  }
  if(str_starts_with($sql,'RELEASE SAVEPOINT ')){
   $key=substr($sql,18);
   if(isset($this->savepoints[$key])){unset($this->savepoints[$key]);return 1;}
   $this->last_error='SAVEPOINT '.$key.' does not exist';return false;
  }
  if($sql==='START TRANSACTION'){
   $this->savepoints=[];
   $GLOBALS['TX_COUNT']++;
   $GLOBALS['TX_BACKUP']=[
    'value'=>$GLOBALS['ROW_META'],'options'=>$GLOBALS['OPTIONS'],'intents'=>$GLOBALS['CACHE_INTENTS']??[]
   ];return 1;
  }
  if($sql==='ROLLBACK'){
   $b=$GLOBALS['TX_BACKUP'];
   if($b){$GLOBALS['ROW_META']=$b['value'];$GLOBALS['OPTIONS']=$b['options'];$GLOBALS['CACHE_INTENTS']=$b['intents']??[];}
   $GLOBALS['TX_BACKUP']=null;$this->savepoints=[];return 1;
  }
  if($sql==='COMMIT'){if($GLOBALS['FAIL_COMMIT']??false)return false;$GLOBALS['TX_BACKUP']=null;$this->savepoints=[];return 1;}
  if(str_starts_with(trim($sql),'INSERT INTO wp_options')){
   $args=$q['args'];
   if(isset($GLOBALS['OPTIONS'][$args[0]]))return false;
   $GLOBALS['OPTIONS'][$args[0]]=$args[1];return 1;
  }
  // Model only the exact conditional option update in the in-memory fixture.
  if($sql==="UPDATE wp_options SET option_value=%s WHERE option_name=%s AND BINARY option_value=BINARY %s AND autoload='no'"){
   [$value,$name,$expected]=$q['args'];
   if($GLOBALS['TX_BACKUP']===null||!isset($GLOBALS['OPTIONS'][$name])||$GLOBALS['OPTIONS'][$name]!==$expected)return 0;
   $GLOBALS['OPTIONS'][$name]=$value;return 1;
  }
  if(str_starts_with(trim($sql),'UPDATE wp_postmeta')){
   if($GLOBALS['FORCE_UPDATE_FAILURE'])return 0;
   $args=$q['args'];
   if($args[1]!==902 ||$args[2]!==61152
     ||$args[3]!=='rate_title'||$GLOBALS['ROW_META']!==$args[4])
      return 0;
   $GLOBALS['ROW_META']=$args[0];
   $GLOBALS['WRITES']++;
   return 1;
  }
  throw new RuntimeException('UNEXPECTED_SQL');
 }
}
$GLOBALS['wpdb']=new FakeDB();
$keypair=sodium_crypto_sign_keypair();
$testPub=base64_encode(sodium_crypto_sign_publickey($keypair));
$secret=sodium_crypto_sign_secretkey($keypair);
$path=dirname(__DIR__).'/wp-content/plugins/mad4b-site-control-plane/includes/mad4b-company-executor-time-cas-v1.php';
$source=file_get_contents($path);
$pattern="/public const ORIGINAL_305_PUBLIC_B64='[A-Za-z0-9+\\/=]+';/";
$replace="public const ORIGINAL_305_PUBLIC_B64='".$testPub."';";
$transformed=preg_replace($pattern,$replace,$source,1,$count);
if($count!==1)throw new Exception('EPHEMERAL_TEST_KEY_INJECTION_FAILED');
// eval runs from the test file; resolve the source-owned policy under /work
// rather than the mock test directory. Never change policy bytes.
$transformed=str_replace("__DIR__",
 "dirname(__DIR__).'/wp-content/mu-plugins'",$transformed);
// The CI checkout is runner-owned, not root-owned. Mock only the filesystem
// owner predicate in this ephemeral eval fixture; the production source and
// its fail-closed root ownership requirement remain unchanged.
$ownerPredicate='fileowner($path)!==0';
if(substr_count($transformed,$ownerPredicate)!==1)
 throw new RuntimeException('SOURCE_OWNER_GUARD_DRIFT');
$transformed=str_replace($ownerPredicate,'false /* fixture-owned policy */',$transformed);
// This fixture may be mounted read-only with group-write mode; model the
// approved policy-file permission predicate without altering source bytes.
$permissionPredicate='(fileperms($path)&0022)!==0';
if(substr_count($transformed,$permissionPredicate)!==1)
 throw new RuntimeException('SOURCE_PERMISSION_GUARD_DRIFT');
$transformed=str_replace($permissionPredicate,'false /* fixture policy mode */',$transformed);
eval('?>'.$transformed);
$cls='MAD4B_Company_Executor_Time_CAS_V1';
$tests=[];
$test=static function($label,$pass)use(&$tests){$tests[$label]=(bool)$pass;};
$old='old-rate-value';$new='new-rate-value';
$fields=[
 'contract'=>$cls::CONTRACT,
 'original_job_id'=>str_repeat('a',32),'company_code'=>'wayfatours',
 'environment'=>'production',
 'site_uuid'=>'a3a7cc36-db7e-4a14-8456-b41857def05c',
 'canonical_origin'=>'https://wayfatours.com',
 'native_operation'=>'company.resource.cas.apply',
 'source_plan_sha256'=>str_repeat('c',64),
 'resource_type'=>'wordpress.post','resource_id'=>'61152',
 'post_type'=>'tour-rates','meta_key'=>'rate_title','meta_id'=>902,
 'expected_before_sha256'=>hash('sha256','post-state:'.$old),
 'expected_manifest_sha256'=>hash('sha256','manifest:'.$old),
 'expected_company_preservation_sha256'=>str_repeat('d',64),
 'expected_meta_value_sha256'=>hash('sha256',$old),
 'new_meta_value_sha256'=>hash('sha256',$new),
 'expected_after_sha256'=>hash('sha256','post-state:'.$new),
 'issued_epoch'=>time(),'expires_epoch'=>time()+180,
 'nonce'=>str_repeat('f',32)
];
$sign=static function($fields)use($cls,$secret){
 $message=implode("\n",array_map(
  static fn($f)=>(string)$fields[$f],$cls::FIELDS));
 return $fields+['signature'=>base64_encode(
    sodium_crypto_sign_detached($message,$secret))];
};
$proof=$sign($fields);
$review=$cls::inspect_only('61152',$fields['expected_before_sha256'],
    $fields['expected_manifest_sha256'],
    $fields['expected_company_preservation_sha256']);
$test('readonly_exact_before_comparison',
 $review['state']==='PRECONDITION_MATCH_READ_ONLY_UNSIGNED'
 &&$review['before_cas_verified']===false
 &&$review['atomic_mutation_applied']===false);
$bad=$cls::inspect_only('61152',str_repeat('0',64),
    $fields['expected_manifest_sha256'],
    $fields['expected_company_preservation_sha256']);
$test('readonly_wrong_digest_fails',
 $bad['state']==='PRECONDITION_DRIFT_READ_ONLY_HOLD');
$unsigned=$proof;$unsigned['signature']=base64_encode(str_repeat('x',64));
$bad=$cls::apply_signed($unsigned,$new);
$test('unsigned_original_job_witness_rejected',
 $bad['state']==='EXECUTOR_CAS_HOLD'
 &&$bad['reason']==='SIGNED_ORIGINAL_JOB_CAS_WITNESS_INVALID');
$test('unsigned_refusal_never_opens_transaction',$GLOBALS['TX_COUNT']===0);
$wrong=$cls::apply_signed($proof,'different-content');
$test('signed_value_digest_mismatch_rejected',
 $wrong['reason']==='SIGNED_ORIGINAL_JOB_CAS_WITNESS_INVALID');
$priceAttempt=$fields;$priceAttempt['meta_key']='single_price';
$bad=$cls::apply_signed($sign($priceAttempt),$new);
$test('target_enforces_source_owned_price_field_exclusion_even_if_signed',
 $bad['reason']==='FIRST_PARTY_TARGET_PROVIDER_SCOPE_NOT_ADMITTED'
 &&$GLOBALS['TX_COUNT']===0);
$wrongOperation=$fields;$wrongOperation['native_operation']='unregistered.provider.cas';
$bad=$cls::apply_signed($sign($wrongOperation),$new);
$test('target_blocks_unregistered_source_provider_even_if_signed',
 $bad['reason']==='FIRST_PARTY_TARGET_PROVIDER_SCOPE_NOT_ADMITTED'
 &&$GLOBALS['TX_COUNT']===0);
$GLOBALS['EXT_CACHE']=true;
$bad=$cls::apply_signed($proof,$new);
$test('shared_cache_unqualified_refused',$bad['reason']==='CAS_SHARED_CACHE_SNAPSHOT_NOT_QUALIFIED'&&$GLOBALS['TX_COUNT']===0);
$GLOBALS['EXT_CACHE']=false;
$GLOBALS['STORAGE_UNREADY']=true;
$bad=$cls::apply_signed($proof,$new);
$test('unready_storage_refused',$bad['reason']==='CAS_NATIVE_STORAGE_NOT_READY'&&$GLOBALS['TX_COUNT']===0);
$GLOBALS['STORAGE_UNREADY']=false;
$GLOBALS['TX_BACKUP']=['value'=>$old,'options'=>[]];
$bad=$cls::apply_signed($proof,$new);
$test('external_transaction_not_ended',$bad['reason']==='CAS_TRANSACTION_NOT_AVAILABLE'&&$GLOBALS['TX_BACKUP']!==null&&$GLOBALS['TX_COUNT']===0);
$GLOBALS['TX_BACKUP']=null;
$GLOBALS['MISSING_TAXONOMY']=true;
$bad=$cls::apply_signed($proof,$new);
$test('missing_taxonomy_row_denied',$bad['reason']==='CAS_RESOURCE_ROW_LOCK_FAILED'&&$GLOBALS['ROW_META']===$old&&count($GLOBALS['OPTIONS'])===0);
$GLOBALS['MISSING_TAXONOMY']=false;
$GLOBALS['MISSING_TERM']=true;
$bad=$cls::apply_signed($proof,$new);
$test('missing_term_row_denied',$bad['reason']==='CAS_RESOURCE_ROW_LOCK_FAILED'&&$GLOBALS['ROW_META']===$old&&count($GLOBALS['OPTIONS'])===0);
$GLOBALS['MISSING_TERM']=false;
$GLOBALS['PHYSICAL_DRIFT']=true;
$bad=$cls::apply_signed($proof,$new);
$test('native_physical_preimage_drift_denied',$bad['reason']==='CAS_EXECUTOR_TIME_BEFORE_IMAGE_CHANGED'&&$GLOBALS['ROW_META']===$old&&count($GLOBALS['OPTIONS'])===0);
$GLOBALS['PHYSICAL_DRIFT']=false;
$oldProof=$fields;$oldProof['expected_before_sha256']=str_repeat('0',64);
$oldProof=$sign($oldProof);
$bad=$cls::apply_signed($oldProof,$new);
$test('signed_original_changed_post_refused',
 $bad['reason']==='CAS_EXECUTOR_TIME_BEFORE_IMAGE_CHANGED'
 &&$GLOBALS['ROW_META']===$old);
$test('before_drift_never_persists_replay_option',count($GLOBALS['OPTIONS'])===0);
$GLOBALS['COMPANY_DIGEST']=str_repeat('e',64);
$bad=$cls::apply_signed($proof,$new);
$test('company_preservation_changed_holds',
 $bad['reason']==='CAS_EXECUTOR_TIME_BEFORE_IMAGE_CHANGED'
 &&$GLOBALS['ROW_META']===$old);
$GLOBALS['COMPANY_DIGEST']=str_repeat('d',64);
$wrongAfter=$fields;$wrongAfter['expected_after_sha256']=str_repeat('0',64);
$wrongAfter=$sign($wrongAfter);
$bad=$cls::apply_signed($wrongAfter,$new);
$test('postimage_drift_rolls_back_atomically',
 $bad['reason']==='CAS_POSTIMAGE_OR_COMPANY_PRESERVATION_MISMATCH'
 &&$GLOBALS['ROW_META']===$old &&count($GLOBALS['OPTIONS'])===0);
$GLOBALS['FORCE_UPDATE_FAILURE']=true;
$bad=$cls::apply_signed($proof,$new);
$test('conditional_sql_update_failed_rolls_back',
 $bad['reason']==='CAS_ATOMIC_META_COMPARE_FAILED'
 &&$GLOBALS['ROW_META']===$old &&count($GLOBALS['OPTIONS'])===0);
$GLOBALS['FORCE_UPDATE_FAILURE']=false;
$GLOBALS['SITE_DRIFT']=true;
$bad=$cls::apply_signed($proof,$new);
$test('site_identity_drift_blocks_before_sql',
 $bad['reason']==='ORIGINAL_COMPANY_TARGET_IDENTITY_MISMATCH');
$GLOBALS['SITE_DRIFT']=false;
$GLOBALS['ADMIN']=false;
$bad=$cls::apply_signed($proof,$new);
$test('non_admin_cannot_apply',
 $bad['reason']==='ORIGINAL_CLI_ADMIN_REQUIRED');
$GLOBALS['ADMIN']=true;
$wrongSite=$fields;$wrongSite['site_uuid']='a3a7cc36-db7e-4a14-8456-b41857def05f';
$bad=$cls::apply_signed($sign($wrongSite),$new);
$test('signed_wrong_site_rejected',$bad['reason']==='ORIGINAL_COMPANY_TARGET_IDENTITY_MISMATCH');
$future=$fields;$future['expires_epoch']=time()-1;
$bad=$cls::apply_signed($sign($future),$new);
$test('expired_broker_witness_rejected',
 $bad['reason']==='SIGNED_ORIGINAL_JOB_CAS_WITNESS_INVALID');
$GLOBALS['NO_CACHE_PREVIEW']=true;
$bad=$cls::apply_signed($proof,$new);
$test('missing_dependency_preview_denied',$bad['reason']==='CAS_CACHE_DEPENDENCY_PREVIEW_UNAVAILABLE'&&$GLOBALS['ROW_META']===$old);
$GLOBALS['NO_CACHE_PREVIEW']=false;
$GLOBALS['FAIL_CACHE_INTENT']=true;
$bad=$cls::apply_signed($proof,$new);
$test('cache_intent_failure_rolls_back_source_and_reservation',$bad['reason']==='CAS_ATOMIC_CACHE_INTENT_FAILED'&&$GLOBALS['ROW_META']===$old&&count($GLOBALS['OPTIONS'])===0);
$GLOBALS['FAIL_CACHE_INTENT']=false;
$ok=$cls::apply_signed($proof,$new);
$test('genuine_ephemeral_test_signature_atomic_apply_success',
 $ok['state']==='ATOMIC_CAS_APPLIED_PENDING_INDEPENDENT_313'
 &&$ok['before_cas_verified']===true
 &&$ok['atomic_mutation_applied']===true
 &&$GLOBALS['ROW_META']===$new);
$test('owned_reader_used_for_both_images',($GLOBALS['OWNED_READS']??0)>=2);
$test('success_reports_durable_intent_not_delivery',($ok['cache_intent_persisted']??null)===true&&($ok['cache_delivery_verified']??null)===false&&($GLOBALS['CACHE_INTENTS']??null)===['fixture-intent']);
if(!$tests['success_reports_durable_intent_not_delivery']){
 fwrite(STDERR,'CAS_CACHE_INTENT_DIAGNOSTIC: '.json_encode([
  'state'=>$ok['state']??null,
  'reason'=>$ok['reason']??null,
  'result_keys'=>array_keys($ok),
  'persisted'=>$ok['cache_intent_persisted']??null,
  'delivery'=>$ok['cache_delivery_verified']??null,
  'fixture_intents'=>$GLOBALS['CACHE_INTENTS']??null,
  'php_version'=>PHP_VERSION,
 ],JSON_UNESCAPED_SLASHES).PHP_EOL);
}
$test('success_has_no_original313_claim',
 $ok['original_313_signed']===false
 &&$ok['automatic_retry_authorized']===false);
$test('replay_fence_durable_once',
 count($GLOBALS['OPTIONS'])===1 &&$GLOBALS['WRITES']>=1);
$local=$cls::observe_job_evidence($fields['original_job_id']);
$test('mock_local_record_is_nonauthorizing',($local['state']??null)==='LOCAL_JOB_EVIDENCE_OBSERVED'&&($local['authorizing']??null)===false);
$test('mock_local_record_matches_precommit_result',isset($local['record']['local_precommit_evidence_sha256'],$ok['local_precommit_evidence_sha256'])&&$local['record']['local_precommit_evidence_sha256']===$ok['local_precommit_evidence_sha256']);
$replayed=$cls::apply_signed($proof,$new);
$test('same_signed_job_replay_not_permitted',
 $replayed['state']==='EXECUTOR_CAS_HOLD');
$test('replay_never_mutates_again',$GLOBALS['ROW_META']===$new);
$test('new_signed_job_cannot_apply_stale_before',
 $cls::apply_signed($sign(array_replace($fields,[
  'original_job_id'=>str_repeat('b',32)])),$new)['reason']
 ==='CAS_EXECUTOR_TIME_BEFORE_IMAGE_CHANGED');
// Separate fixture state, not a retry of a real uncertain transaction.
$GLOBALS['ROW_META']=$old;$GLOBALS['OPTIONS']=[];$GLOBALS['FAIL_COMMIT']=true;
$uncertain=$cls::apply_signed($proof,$new);
$test('ambiguous_commit_requires_reconciliation',$uncertain['reason']==='CAS_COMMIT_UNCERTAIN_DO_NOT_RETRY'&&$uncertain['persistence_state']==='unknown'&&$uncertain['reconciliation_required']&&!$uncertain['automatic_retry_authorized']);
$test('no_blind_rollback_after_ambiguous_commit',$GLOBALS['TX_BACKUP']!==null);
echo json_encode(['pass'=>!in_array(false,$tests,true),
 'assertions'=>count($tests),
 'failed'=>array_keys(array_filter($tests,fn($v)=>!$v)),
 'test_broker_key_is_ephemeral'=>true,'real_broker_private_key_used'=>false,
 'real_site_modified'=>false,'original_313_signed'=>false],
 JSON_UNESCAPED_SLASHES).PHP_EOL;
if(in_array(false,$tests,true))exit(1);
