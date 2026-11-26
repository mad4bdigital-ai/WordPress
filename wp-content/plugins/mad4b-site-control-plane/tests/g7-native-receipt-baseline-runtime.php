<?php
/* Exact G7 native receipt ↔ owned-field readback contract (PHP 7.4 / 8.3).
 * Hermetic: no database, network, WordPress writes or signing service. */
define( 'ABSPATH', __DIR__ . '/' );
class WP_Error {
    private $code;
    public function __construct( $code, $message = '', $data = array() ) { $this->code = $code; }
    public function get_error_code() { return $this->code; }
}
function is_wp_error( $v ) { return $v instanceof WP_Error; }
function current_user_can($cap){return $cap==='manage_options';}
function apply_filters($hook,$value,...$args){return $value;}
class MAD4B_SCP_Policy { public static function is_sensitive_database_column($key){return $key==='password';} }
class MAD4B_SCP_Resource_Registry { public static array $sample=[]; public static function observe_native_field_parity($id,$field){return $id===42&&$field==='title'?self::$sample:['state'=>'READBACK_UNAVAILABLE'];} }
function wp_json_encode( $v, $flags = 0 ) { return json_encode( $v, $flags ); }
function sanitize_key( $v ) { return preg_replace( '/[^a-z0-9_-]/', '', strtolower( (string) $v ) ); }
class MAD4B_SCP_Crypto_Profile {
    public static $reject_as_false = false;
    public static $verification_override = '';
    public static $verification_error = '';

    public static function default_profile( $purpose ) { return 'fixture-signing-profile'; }
    public static function sign_digest( $profile_id, $sha ) {
        return array( 'profile_id' => $profile_id, 'kid' => 'fixture-kid',
            'signature' => hash_hmac( 'sha256', 'execution_receipt:' . $sha, 'fixture-private-key' ) );
    }
    public static function verify_digest_for_purpose( $signature, $sha, $purpose ) {
        if ( self::$reject_as_false ) return false;
        if (self::$verification_error!=='') return new WP_Error(self::$verification_error);

        if ( 'execution_receipt' !== $purpose || ! is_array( $signature ) ||
            ! isset( $signature['signature'], $signature['profile_id'], $signature['kid'] ) ||
            ! hash_equals( hash_hmac( 'sha256', $purpose . ':' . $sha, 'fixture-private-key' ),
                (string) $signature['signature'] ) ) {
            return new WP_Error( 'fixture_signature_invalid' );
        }
        $verified = array( 'contract' => 'mad4b.detached-signature-verification.v1',
            'valid' => true, 'signed_sha256' => $sha, 'profile_id' => $signature['profile_id'],
            'kid' => $signature['kid'], 'purpose' => $purpose );
        switch ( self::$verification_override ) {
            case 'bad_valid': $verified['valid'] = false; break;
            case 'bad_digest': $verified['signed_sha256'] = str_repeat( '0', 64 ); break;
            case 'bad_kid': $verified['kid'] = 'foreign-kid'; break;
            case 'bad_profile': $verified['profile_id'] = 'foreign-profile'; break;
            case 'bad_purpose': $verified['purpose'] = 'foreign_purpose'; break;
        }
        return $verified;
    }
}
class MAD4B_SCP_Site_Profile {
    public static function configured() { return true; }
    public static function origin_enrolled() { return true; }
    public static function site_urls_match_enrollment() { return true; }
    public static function site_uuid() { return 'site-receipt-fixture'; }
    public static function current_environment() { return 'staging'; }
    public static function profile_digest() { return str_repeat( 'a', 64 ); }
    public static function current_origin() { return 'https://fixture.invalid'; }
    public static function deployment_binding_proof( $purpose, $digest ) {
        return hash_hmac( 'sha256', $purpose . ':' . $digest, 'fixture-binding-key' );
    }
    public static function verify_deployment_binding_proof( $purpose, $digest, $proof ) {
        return is_string( $proof ) && hash_equals( self::deployment_binding_proof( $purpose, $digest ), $proof );
    }
}
class MAD4B_SCP_Runtime_Generation_Fence {
    public static function capture() { return array( 'generation_sha256' => str_repeat( 'c', 64 ) ); }
}
class MAD4B_SCP_Live_Acceptance_Observer {
    public static function build_provenance_status() {
        return array( 'runtime_manifest_match' => true, 'package_manifest_digest' => str_repeat( 'd', 64 ) );
    }
}
class MAD4B_SCP_Restore_Epoch {
    public static function status( $initialize = false, $refresh = false ) {
        return array( 'ready' => true, 'epoch' => 1, 'external_record_sha256' => str_repeat( 'e', 64 ) );
    }
}
require dirname( __DIR__ ) . '/includes/class-mad4b-scp-ownership-reconciliation.php';
require dirname( __DIR__ ) . '/includes/class-mad4b-scp-execution-receipt.php';
require dirname( __DIR__ ) . '/includes/class-mad4b-scp-authorization-target-fingerprint.php';
function g7_native_check( $condition, $why ) {
    if ( ! $condition ) { fwrite( STDERR, 'FAIL: ' . $why . PHP_EOL ); exit( 1 ); }
}
function g7_native_binding() { return MAD4B_SCP_Adaptive_Operations_Context::current(); }
function g7_native_receipt( array $snapshot, array $binding, array $extra = array(), $receiptTarget=null, $ability=null ) {
    $readback = MAD4B_SCP_Ownership_Reconciliation::baseline_readback_material( $snapshot, $binding );
    g7_native_check( ! is_wp_error( $readback ), 'generate current-owned-field exact readback payload' );
    $result = array_merge( array( 'readback' => $readback ), $extra );
    $claim = array(
        'ability' => $ability ?? 'mad4b/typed-owned-configuration-write',
        'provider' => 'core',
        'context_receipt_sha256' => str_repeat( '1', 64 ),
        'capability_descriptor_sha256' => str_repeat( '2', 64 ),
        'policy_decision_sha256' => str_repeat( '3', 64 ),
        'target_fingerprint' => $receiptTarget ?? $snapshot['target_fingerprint'],
        'resource_set_sha256' => str_repeat( '4', 64 ),
    );
    $terminal = array( 'receipt_id' => 'terminal:fixture',
        'receipt_sha256' => str_repeat( '5', 64 ) );
    return MAD4B_SCP_Execution_Receipt::build( $claim, $result, $terminal );
}
$binding = g7_native_binding();
g7_native_check( ! is_wp_error( $binding ), 'site/runtime/restore binding resolved' );
$snapshot = array( 'resource_id' => 'post:42', 'revision' => 6, 'owner_revision' => 2,
    'fields' => array( 'title' => 'Fixture title', 'languages' => array( 'en', 'ar' ) ),
    'owners' => array( 'title' => 'managed', 'languages' => 'managed' ),
    'target_fingerprint' => str_repeat( 'f', 64 ) );
$receipt = g7_native_receipt( $snapshot, $binding );
g7_native_check( ! is_wp_error( $receipt ), 'native receipt built' );
$verified = MAD4B_SCP_Execution_Receipt::verify( $receipt );
g7_native_check( ! is_wp_error( $verified ) && true === ( $verified['cryptographic_signature_verified'] ?? false ),
    'native cryptographic verifier accepted exact signed envelope' );
MAD4B_SCP_Crypto_Profile::$reject_as_false = true;
$false_signature = MAD4B_SCP_Execution_Receipt::verify( $receipt );
g7_native_check( is_wp_error( $false_signature ) &&
    'mad4b_execution_receipt_signature_verification_invalid' === $false_signature->get_error_code(),
    'false non-WP_Error verifier return is not a verified signature' );
$false_baseline = MAD4B_SCP_Ownership_Reconciliation::managed_baseline( $snapshot, $binding, $receipt );
g7_native_check( is_wp_error( $false_baseline ), 'Last Managed cannot accept false native crypto verification' );
MAD4B_SCP_Crypto_Profile::$reject_as_false = false;
foreach ( array( 'bad_valid', 'bad_digest', 'bad_kid', 'bad_profile', 'bad_purpose' ) as $adversarial ) {
    MAD4B_SCP_Crypto_Profile::$verification_override = $adversarial;
    $invalid_verification = MAD4B_SCP_Execution_Receipt::verify( $receipt );
    g7_native_check( is_wp_error( $invalid_verification ) &&
        'mad4b_execution_receipt_signature_verification_invalid' === $invalid_verification->get_error_code(),
        'native cryptographic verifier proof must be exact: ' . $adversarial );
}
MAD4B_SCP_Crypto_Profile::$verification_override = '';
$material = MAD4B_SCP_Ownership_Reconciliation::baseline_readback_material( $snapshot, $binding );
$expected = hash( 'sha256', wp_json_encode( array( 'readback' => $material ),
    JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
g7_native_check( hash_equals( $expected, $receipt['stages']['readback_reconciliation']['evidence_sha256'] ),
    'native recursive canonicalizer and G7 readback hash agree exactly' );
$baseline = MAD4B_SCP_Ownership_Reconciliation::managed_baseline( $snapshot, $binding, $receipt );
g7_native_check( ! is_wp_error( $baseline ) && isset( $baseline['lineage_proof'] ) &&
    hash_equals( $receipt['receipt_sha256'], $baseline['lineage_sha256'] ),
    'Last Managed derives lineage from verified native signed receipt' );
$foreign = $snapshot; $foreign['fields']['title'] = 'Unverified edit';
$result = MAD4B_SCP_Ownership_Reconciliation::managed_baseline( $foreign, $binding, $receipt );
g7_native_check( is_wp_error( $result ) &&
    false !== strpos( $result->get_error_code(), 'baseline_snapshot_readback_unbound' ),
    'signed receipt cannot cover a changed snapshot' );
$old_binding = $binding; $old_binding['restore_epoch']++;
$old_receipt = g7_native_receipt( $snapshot, $old_binding );
g7_native_check( ! is_wp_error( $old_receipt ), 'build cryptographically valid old-epoch fixture' );
$result = MAD4B_SCP_Ownership_Reconciliation::managed_baseline( $snapshot, $binding, $old_receipt );
g7_native_check( is_wp_error( $result ) &&
    false !== strpos( $result->get_error_code(), 'baseline_snapshot_readback_unbound' ),
    'same snapshot signed under old restore epoch does not seed new baseline' );
$extra_receipt = g7_native_receipt( $snapshot, $binding,
    array( 'reconciliation_ref' => str_repeat( '7', 64 ) ) );
$result = MAD4B_SCP_Ownership_Reconciliation::managed_baseline( $snapshot, $binding, $extra_receipt );
g7_native_check( is_wp_error( $result ) &&
    false !== strpos( $result->get_error_code(), 'baseline_snapshot_readback_unbound' ),
    'ambiguous combined readback/reconciliation evidence cannot seed Last Managed' );
$tampered = $receipt; $tampered['stages']['readback_reconciliation']['evidence_sha256'] = str_repeat( '0', 64 );
g7_native_check( is_wp_error( MAD4B_SCP_Execution_Receipt::verify( $tampered ) ),
    'native receipt catches modified stage before G7 reads it' );

$single=['resource_id'=>'wordpress.post:42','revision'=>6,'owner_revision'=>2,'fields'=>['title'=>'Fixture / عنوان'],'owners'=>['title'=>'managed'],'target_fingerprint'=>str_repeat('b',64)];
$state=hash('sha256',wp_json_encode(['exists'=>true,'value'=>$single['fields']['title']],JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE));
MAD4B_SCP_Resource_Registry::$sample=['state'=>'SCALAR_VALUE_MATCH','native_target_fingerprint'=>$single['target_fingerprint'],'native_state_sha256'=>$state];
$read=static fn($snap)=>MAD4B_SCP_Ownership_Reconciliation::native_scalar_baseline_readback_material($snap,$binding,42,'title');
$readback=$read($single);
g7_native_check(!is_wp_error($readback)&&$readback===MAD4B_SCP_Ownership_Reconciliation::baseline_readback_material($single,$binding),'native qualified readback retains original receipt format');
$singleReceipt=g7_native_receipt($single,$binding,['readback'=>$readback]);
g7_native_check(!is_wp_error($singleReceipt)&&!is_wp_error(MAD4B_SCP_Execution_Receipt::verify($singleReceipt)),'original receipt implementation verifies qualified readback');
$singleBase=MAD4B_SCP_Ownership_Reconciliation::managed_baseline($single,$binding,$singleReceipt);
g7_native_check(!is_wp_error($singleBase)&&$singleBase['lineage_sha256']===$singleReceipt['receipt_sha256'],'native receipt produces exact sealed baseline in fixture');
$review=MAD4B_SCP_Ownership_Reconciliation::review_native_managed_scalar($singleBase,$binding,42,'title');
g7_native_check($review['state']==='NATIVE_MANAGED_BASELINE_COMPARED'&&$review['baseline_matches_current']&&!$review['desired_value_verified'],'qualified readback matches sealed current baseline');
$wrong=$single;$wrong['fields']['title']='Different';
g7_native_check(is_wp_error($read($wrong)),'different value cannot produce qualified readback');
$wrong=$single;$wrong['target_fingerprint']=str_repeat('a',64);
g7_native_check(is_wp_error($read($wrong)),'different target cannot produce qualified readback');
$wrong=$single;$wrong['fields']['other']='extra';$wrong['owners']['other']='managed';
g7_native_check(is_wp_error($read($wrong)),'unobserved second field rejected');
MAD4B_SCP_Resource_Registry::$sample=['state'=>'SCALAR_VALUE_DRIFT'];
g7_native_check(is_wp_error($read($single)),'native drift cannot produce qualified readback');
echo "NATIVE_SCALAR_READBACK_CASES: 8/8 PASS\n";

MAD4B_SCP_Resource_Registry::$sample=['state'=>'SCALAR_VALUE_MATCH','native_target_fingerprint'=>$single['target_fingerprint'],'native_state_sha256'=>$state];
$inspect=static fn($receipt)=>MAD4B_SCP_Ownership_Reconciliation::inspect_native_scalar_receipt($single,$binding,42,'title',$receipt);
$matched=$inspect($singleReceipt);
g7_native_check($matched['state']==='RECEIPT_CONTRACT_MATCH_OBSERVED'&&!$matched['ownership_verified']&&!$matched['baseline_created']&&!$matched['authorizing'],'compatible receipt remains diagnostic only');
$operationInput=['post_id'=>42,'key'=>'title','value'=>'Fixture / عنوان','expected_exists'=>true,'expected_sha256'=>str_repeat('a',64)];
$operationTarget=MAD4B_SCP_Authorization_Target_Fingerprint::fingerprint('mad4b/content-set-meta','core',$operationInput);
$operationInput['value']='Other';
$otherTarget=MAD4B_SCP_Authorization_Target_Fingerprint::fingerprint('mad4b/content-set-meta','core',$operationInput);
g7_native_check(strlen($operationTarget)===64&&$operationTarget!==$otherTarget&&$operationTarget!==$single['target_fingerprint'],'original authorization target is input bound, not stable row identity');
$operationReceipt=g7_native_receipt($single,$binding,['readback'=>$readback],$operationTarget,'mad4b/content-set-meta');
$diagnosis=$inspect($operationReceipt);
g7_native_check($diagnosis['state']==='RECEIPT_TARGET_IDENTITY_MISMATCH'&&$diagnosis['receipt_readback_matches_native']&&!$diagnosis['receipt_target_matches_native'],'valid signed receipt may have incompatible target namespace');
g7_native_check(is_wp_error(MAD4B_SCP_Ownership_Reconciliation::managed_baseline($single,$binding,$operationReceipt)),'original baseline admission still rejects differing target');
$combined=g7_native_receipt($single,$binding,['reconciliation_ref'=>str_repeat('7',64)]);
g7_native_check($inspect($combined)['state']==='RECEIPT_READBACK_MISMATCH','extra evidence changes exact readback contract');
$broken=$singleReceipt;$broken['signature']['signature']='invalid';
g7_native_check($inspect($broken)['state']==='RECEIPT_VERIFICATION_FAILED','invalid receipt signature refused');
MAD4B_SCP_Resource_Registry::$sample=['state'=>'SCALAR_VALUE_DRIFT'];
g7_native_check($inspect($singleReceipt)['state']==='NATIVE_READBACK_UNQUALIFIED','valid receipt does not override native drift');
echo "NATIVE_RECEIPT_TARGET_CASES: 7/7 PASS\n";

MAD4B_SCP_Resource_Registry::$sample=['state'=>'SCALAR_VALUE_MATCH','native_target_fingerprint'=>$single['target_fingerprint'],'native_state_sha256'=>$state];
$expectedOp=['ability'=>'mad4b/content-set-meta','provider_id'=>'core','target_fingerprint'=>$operationTarget];
$pair=static fn($r,$op)=>MAD4B_SCP_Ownership_Reconciliation::inspect_native_scalar_receipt($single,$binding,42,'title',$r,$op);
$joined=$pair($operationReceipt,$expectedOp);
g7_native_check($joined['distinct_signed_identity_pair_observed']&&$joined['signed_operation_target_fingerprint']===$operationTarget&&$joined['signed_native_target_fingerprint']===$single['target_fingerprint']&&$joined['signed_readback_sha256']===$operationReceipt['stages']['readback_reconciliation']['evidence_sha256'],'two distinct identities covered by same original signed receipt');
g7_native_check($joined['state']==='RECEIPT_TARGET_IDENTITY_MISMATCH'&&!$joined['operation_provenance_independently_verified']&&!$joined['ownership_verified']&&!$joined['baseline_created']&&!$joined['authorizing'],'dual identity evidence does not change baseline admission');
$wrongOp=$expectedOp;$wrongOp['target_fingerprint']=$otherTarget;
g7_native_check(!$pair($operationReceipt,$wrongOp)['distinct_signed_identity_pair_observed'],'different operation input fingerprint refused');
$wrongOp=$expectedOp;$wrongOp['ability']='mad4b/content-delete-meta';
g7_native_check(!$pair($operationReceipt,$wrongOp)['expected_operation_matches'],'different ability refused');
$wrongOp=$expectedOp;$wrongOp['provider_id']='jetengine';
g7_native_check(!$pair($operationReceipt,$wrongOp)['expected_operation_matches'],'different provider refused');
$changedReceipt=$operationReceipt;$changedReceipt['target_fingerprint']=$otherTarget;
g7_native_check($pair($changedReceipt,$expectedOp)['state']==='RECEIPT_VERIFICATION_FAILED','modified operation identity invalidates signature envelope');
$ambiguous=g7_native_receipt($single,$binding,['reconciliation_ref'=>str_repeat('7',64)],$operationTarget,'mad4b/content-set-meta');
g7_native_check(!$pair($ambiguous,$expectedOp)['distinct_signed_identity_pair_observed'],'ambiguous readback not qualified as exact signed pair');
echo "SIGNED_DUAL_IDENTITY_CASES: 7/7 PASS\n";

// The real audit lookup is tested in the WordPress fixture; this double tests its consumer.
class MAD4B_SCP_Audit {
    public static array $projection=[];
    public static int $reads=0;
    public static bool $change=false;
    public static function observe_execution_receipt_projection($attempt){++self::$reads;$p=self::$projection;if(self::$change&&self::$reads>1)$p['review_sha256']=str_repeat('f',64);return $p;}
}
$attempt=str_repeat('a',64);
MAD4B_SCP_Audit::$projection=['state'=>'LOCAL_RECEIPT_PROJECTION_OBSERVED','recorded_receipt_sha256'=>$operationReceipt['receipt_sha256'],'recorded_ability'=>'mad4b/content-set-meta','recorded_provider_id'=>'core','recorded_operation_target_fingerprint'=>$operationTarget,'review_sha256'=>str_repeat('c',64)];
$auditMatch=static fn($r)=>MAD4B_SCP_Ownership_Reconciliation::review_native_receipt_audit_match($single,$binding,42,'title',$attempt,$r);
$local=$auditMatch($operationReceipt);
g7_native_check($local['state']==='LOCAL_SIGNED_RECEIPT_AUDIT_MATCH'&&$local['distinct_signed_identity_pair_observed']&&$local['audit_review_sha256']===MAD4B_SCP_Audit::$projection['review_sha256'],'exact signed receipt matches observed audit identity and native readback');
g7_native_check(!$local['authorizing']&&!$local['baseline_created']&&!$local['operation_provenance_independently_verified']&&!$local['external_anchor_verified'],'local match does not establish independent authority');
g7_native_check($auditMatch([])['state']==='CANONICAL_RECEIPT_UNAVAILABLE','missing signed receipt not reconstructed from audit projection');
g7_native_check($auditMatch($singleReceipt)['state']==='RECEIPT_AUDIT_DIGEST_MISMATCH','different signed receipt refused');
$broken=$operationReceipt;$broken['signature']['signature']='invalid';
g7_native_check($auditMatch($broken)['state']==='RECEIPT_AUDIT_OR_NATIVE_MISMATCH','matching audit digest cannot replace signature verification');
$savedProjection=MAD4B_SCP_Audit::$projection;MAD4B_SCP_Audit::$projection['recorded_provider_id']='jetengine';
g7_native_check($auditMatch($operationReceipt)['state']==='RECEIPT_AUDIT_OR_NATIVE_MISMATCH','different projected provider refused');
MAD4B_SCP_Audit::$projection=$savedProjection;MAD4B_SCP_Audit::$reads=0;MAD4B_SCP_Audit::$change=true;
g7_native_check($auditMatch($operationReceipt)['state']==='RECEIPT_AUDIT_MATCH_CHANGED','changing audit review not accepted');
MAD4B_SCP_Audit::$change=false;MAD4B_SCP_Audit::$projection=['state'=>'RECEIPT_PROJECTION_AMBIGUOUS'];
g7_native_check($auditMatch($operationReceipt)['state']==='RECEIPT_PROJECTION_AMBIGUOUS','ambiguous durable projection propagated');
echo "CANONICAL_RECEIPT_AUDIT_CASES: 8/8 PASS\n";

class MAD4B_SCP_Durable_Execution {
    public static array $result=[];
    public static function observe_completed_result($scope,$key,$request,$epoch,$sha){return ['result'=>self::$result];}
}
require dirname(__DIR__).'/includes/class-mad4b-scp-replay-policy.php';
$replayResult=['contract'=>'mad4b.replay-result.v1','state'=>'completed','authorizing'=>false,'dispatch_result'=>['contract'=>'mad4b.chatgpt-write-execute.v1','ability_name'=>'mad4b/content-set-meta','mutation_performed'=>true,'execution_receipt'=>$operationReceipt]];
MAD4B_SCP_Durable_Execution::$result=$replayResult;
$inspectReplay=static fn()=>MAD4B_SCP_Replay_Policy::observe_completed_execution_receipt(str_repeat('1',64),str_repeat('2',64),1,str_repeat('3',64));
$rr=$inspectReplay();
g7_native_check($rr['state']==='SIGNED_RECEIPT_IN_COMPLETED_RESULT_OBSERVED'&&$rr['receipt_sha256']===$operationReceipt['receipt_sha256']&&!$rr['authorizing']&&!$rr['operation_provenance_independently_verified'],'valid signed receipt in typed replay result recognized without granting authority');
MAD4B_SCP_Durable_Execution::$result['dispatch_result']['execution_receipt']['signature']['signature']='invalid';
g7_native_check($inspectReplay()['state']==='REPLAY_RECEIPT_SIGNATURE_UNVERIFIED','stored receipt still requires native signature verification');
MAD4B_SCP_Durable_Execution::$result=$replayResult;unset(MAD4B_SCP_Durable_Execution::$result['dispatch_result']['execution_receipt']);
g7_native_check($inspectReplay()['state']==='REPLAY_CANONICAL_RECEIPT_MISSING','legacy replay result missing receipt reported explicitly');
MAD4B_SCP_Durable_Execution::$result=$replayResult;MAD4B_SCP_Durable_Execution::$result['dispatch_result']['ability_name']='other/operation';
g7_native_check($inspectReplay()['state']==='REPLAY_RECEIPT_UNQUALIFIED','receipt for different operation rejected');
echo "COMPLETED_REPLAY_RECEIPT_CASES: 4/4 PASS\n";

MAD4B_SCP_Durable_Execution::$result=$replayResult;
$failures=['mad4b_crypto_signature_overlap_expired'=>'ROTATION_OVERLAP_EXPIRED','mad4b_crypto_signature_key_retired'=>'KEY_RETIRED','mad4b_crypto_signature_key_revoked'=>'KEY_REVOKED','mad4b_crypto_signature_key_unknown'=>'KEY_UNKNOWN','mad4b_time_observation_stale'=>'OBSERVATION_STALE','mad4b_time_future_skew_exceeded'=>'CLOCK_SKEW','mad4b_crypto_signature_time_invalid'=>'SIGNING_INTERVAL_INVALID','mad4b_execution_receipt_integrity_invalid'=>'RECEIPT_INTEGRITY_INVALID','mad4b_crypto_signature_invalid'=>'SIGNATURE_INVALID','mad4b_crypto_signature_purpose_mismatch'=>'PURPOSE_MISMATCH','mad4b_crypto_signature_profile_mismatch'=>'PROFILE_MISMATCH','fixture_unrecognized'=>'VERIFICATION_UNQUALIFIED'];
foreach($failures as $error=>$classification){
    MAD4B_SCP_Crypto_Profile::$verification_error=$error;
    $review=$inspectReplay();
    g7_native_check($review['state']==='REPLAY_RECEIPT_SIGNATURE_UNVERIFIED'&&$review['verification_failure_class']===$classification&&!$review['active_signature_verified']&&!$review['historical_signature_verified']&&!$review['authorizing']&&!$review['execution_ready']&&!isset($review['receipt_sha256']),'diagnostic failure classification remains non-authorizing: '.$classification);
}
MAD4B_SCP_Crypto_Profile::$verification_error='';
$changed=$replayResult;$changed['dispatch_result']['execution_receipt']['signature']['signature']='invalid';
MAD4B_SCP_Durable_Execution::$result=$changed;
$review=$inspectReplay();
g7_native_check($review['state']==='REPLAY_RECEIPT_SIGNATURE_UNVERIFIED'&&$review['verification_failure_class']==='VERIFICATION_UNQUALIFIED','invalid signature from fixture remains unqualified');
MAD4B_SCP_Durable_Execution::$result=$replayResult;
g7_native_check($inspectReplay()['state']==='SIGNED_RECEIPT_IN_COMPLETED_RESULT_OBSERVED','valid path remains unchanged');
echo "RECEIPT_LIFECYCLE_DIAGNOSTIC_CASES: 14/14 PASS\n";






echo "mad4b.feature007-g7-native-receipt-baseline.v1: PASS\n";
