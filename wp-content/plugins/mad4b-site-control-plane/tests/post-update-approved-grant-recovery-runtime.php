<?php
define( 'ABSPATH', __DIR__ );
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function sanitize_key( $value ) { return strtolower( preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $value ) ) ); }
class WP_Error { private $code; public function __construct( $code ) { $this->code = $code; } public function get_error_code() { return $this->code; } }
class MAD4B_SCP_Environment_Convergence_Policy {
    public static $environment = 'production';
    public static function current() { return array( 'auto_convergence_eligible' => self::$environment === 'staging', 'environment' => self::$environment ); }
}
class MAD4B_SCP_Post_Update_Continuation {
    public static $baseline = array();
    public static function approved_grant_baseline() { return self::$baseline; }
}
class MAD4B_SCP_Staging_Write_Grant_Reconciliation {
    public static $calls = 0;
    public static $authorized = false;
    public static $result = null;
    public static function can_execute() { return self::$authorized ? true : new WP_Error( 'oauth_required' ); }
    public static function reconcile( $input ) {
        if ( ! self::$authorized ) throw new RuntimeException( 'Unauthorized call' );
        self::$calls++;
        return self::$result; // Synthetic receipt only; no WordPress or grant storage.
    }
}
class MAD4B_SCP_Staging_Write_Authority {
    public static $live = array();
    public static function current_execution_readiness() { return self::$live; }
}
class MAD4B_SCP_Staging_Write_Grant_Reconciliation_Plan {
    public static $override = array();
    public static $read_authorized = false;
    public static function can_plan() { return self::$read_authorized ? true : new WP_Error( 'read_denied' ); }
    public static function plan() {
        if ( ! self::$read_authorized && ! MAD4B_SCP_Staging_Write_Grant_Reconciliation::$authorized ) throw new RuntimeException( 'No plan without OAuth' );
        return array_replace( array( 'eligible' => true, 'blockers' => array(), 'write_binding' => array( 'expected_stale_grant_ids' => array() ) ), self::$override );
    }
}
require_once dirname( __DIR__ ) . '/includes/class-mad4b-scp-post-update-approved-grant-recovery.php';
$r = MAD4B_SCP_Post_Update_Approved_Grant_Recovery::attempt();
if ( 'BLOCKED' !== $r['state'] || 'trusted_staging_profile_required' !== $r['reason'] ) throw new RuntimeException( 'Production must be blocked' );
MAD4B_SCP_Environment_Convergence_Policy::$environment = 'staging';
$r = MAD4B_SCP_Post_Update_Approved_Grant_Recovery::attempt();
if ( 'DEFER' !== $r['state'] || 'sealed_previous_baseline_or_permit_required' !== $r['reason'] ) throw new RuntimeException( 'Missing baseline must defer' );
MAD4B_SCP_Post_Update_Continuation::$baseline = array( 'seal_verified' => true );
$r = MAD4B_SCP_Post_Update_Approved_Grant_Recovery::attempt();
if ( 'DEFER' !== $r['state'] || 'verified_oauth_step_up_required' !== $r['reason'] || MAD4B_SCP_Staging_Write_Grant_Reconciliation::$calls !== 0 ) throw new RuntimeException( 'Cron without OAuth must never mutate' );
echo "POST_UPDATE_APPROVED_GRANT_RECOVERY_RUNTIME: PASS (production, baseline, cron)\n";

MAD4B_SCP_Staging_Write_Grant_Reconciliation::$authorized = true;
$good = array( 'state'=>'candidate_rebound', 'runtime_reconciled'=>true, 'authority_ready'=>true,
    'effective'=>true, 'candidate_binding_match'=>true, 'transport_grant_ready'=>true,
    'candidate_binding_audit_recorded'=>true, 'mutation_performed'=>true, 'production_mutation'=>false,
    'breakglass_included'=>false, 'candidate_rebound_without_grant_changes'=>true );
MAD4B_SCP_Staging_Write_Grant_Reconciliation::$result = $good;
$r = MAD4B_SCP_Post_Update_Approved_Grant_Recovery::attempt();
if ( 'COMPLETED' !== $r['state'] || true !== $r['mutation_performed'] || ! $r['result']['candidate_rebound'] )
    throw new RuntimeException( 'Verified receipt must report committed recovery' );
foreach ( array( 'runtime_reconciled', 'authority_ready', 'effective', 'candidate_binding_match',
    'transport_grant_ready', 'candidate_binding_audit_recorded', 'mutation_performed',
    'production_mutation', 'breakglass_included', 'state' ) as $field ) {
    $bad = $good; unset( $bad[$field] );
    MAD4B_SCP_Staging_Write_Grant_Reconciliation::$result = $bad;
    $r = MAD4B_SCP_Post_Update_Approved_Grant_Recovery::attempt();
    if ( 'BLOCKED' !== $r['state'] || 'reconciliation_result_not_verified' !== $r['reason']
        || null !== $r['mutation_performed'] ) throw new RuntimeException( 'Missing receipt field: ' . $field );
}
foreach ( array( null, false, array_replace( $good, array( 'production_mutation'=>true ) ),
    array_replace( $good, array( 'breakglass_included'=>true ) ), array_replace( $good, array( 'state'=>'pending' ) ) ) as $bad ) {
    MAD4B_SCP_Staging_Write_Grant_Reconciliation::$result = $bad;
    $r = MAD4B_SCP_Post_Update_Approved_Grant_Recovery::attempt();
    if ( 'BLOCKED' !== $r['state'] || null !== $r['mutation_performed'] ) throw new RuntimeException( 'Invalid receipt must not complete' );
}
echo "POST_UPDATE_RECOVERY_RECEIPT: PASS (16 cases)\n";

$noop = array_replace( $good, array( 'state'=>'already_bound', 'mutation_performed'=>false, 'candidate_rebound_without_grant_changes'=>false ) );
MAD4B_SCP_Staging_Write_Grant_Reconciliation::$result = $noop;
$r = MAD4B_SCP_Post_Update_Approved_Grant_Recovery::attempt();
if ( 'NO_OP' !== $r['state'] || false !== $r['mutation_performed'] || $r['result']['candidate_rebound'] )
    throw new RuntimeException( 'Verified existing binding must report no-op' );
foreach ( array( array_replace( $noop, array( 'mutation_performed'=>true ) ),
    array_replace( $good, array( 'mutation_performed'=>false ) ) ) as $bad ) {
    MAD4B_SCP_Staging_Write_Grant_Reconciliation::$result = $bad;
    $r = MAD4B_SCP_Post_Update_Approved_Grant_Recovery::attempt();
    if ( 'BLOCKED' !== $r['state'] ) throw new RuntimeException( 'Contradictory mutation receipt' );
}
echo "POST_UPDATE_RECOVERY_NO_OP: PASS (3 cases)\n";

$healthy = array( 'environment'=>'staging', 'candidate_binding_match'=>true, 'breakglass_included'=>false,
    'production_mutation'=>false, 'expected_missing_abilities'=>array(),
    'expected_missing_transport_abilities'=>array(), 'expected_stale_grant_ids'=>array() );
$live = array( 'ready'=>true, 'candidate_binding_match'=>true, 'current_grant_snapshot_ready'=>true, 'blockers'=>array() );
MAD4B_SCP_Staging_Write_Grant_Reconciliation_Plan::$override = $healthy;
MAD4B_SCP_Staging_Write_Authority::$live = $live;
$calls = MAD4B_SCP_Staging_Write_Grant_Reconciliation::$calls;
$r = MAD4B_SCP_Post_Update_Approved_Grant_Recovery::attempt();
if ( 'NO_OP' !== $r['state'] || 'existing_authority_verified_without_reconciliation' !== $r['reason']
    || false !== $r['mutation_performed'] || $calls !== MAD4B_SCP_Staging_Write_Grant_Reconciliation::$calls )
    throw new RuntimeException( 'Healthy live authority must not call the write executor' );
MAD4B_SCP_Staging_Write_Grant_Reconciliation::$result = $good;
foreach ( array( 'candidate_binding_match'=>false, 'expected_missing_abilities'=>array('mad4b/example'),
    'expected_missing_transport_abilities'=>array('mad4b/dispatch'), 'expected_stale_grant_ids'=>array(42),
    'breakglass_included'=>true, 'production_mutation'=>true, 'environment'=>'production' ) as $field=>$value ) {
    MAD4B_SCP_Staging_Write_Grant_Reconciliation_Plan::$override = array_replace( $healthy, array( $field=>$value ) );
    $r = MAD4B_SCP_Post_Update_Approved_Grant_Recovery::attempt();
    if ( 'existing_authority_verified_without_reconciliation' === $r['reason'] ) throw new RuntimeException( 'Unsafe early no-op: ' . $field );
}
MAD4B_SCP_Staging_Write_Grant_Reconciliation_Plan::$override = $healthy;
foreach ( array( 'ready'=>false, 'candidate_binding_match'=>false, 'current_grant_snapshot_ready'=>false,
    'blockers'=>array('drift') ) as $field=>$value ) {
    MAD4B_SCP_Staging_Write_Authority::$live = array_replace( $live, array( $field=>$value ) );
    $r = MAD4B_SCP_Post_Update_Approved_Grant_Recovery::attempt();
    if ( 'existing_authority_verified_without_reconciliation' === $r['reason'] ) throw new RuntimeException( 'Unverified live state: ' . $field );
}
echo "POST_UPDATE_RECOVERY_EARLY_NO_OP: PASS (12 cases)\n";

// Missing historical recovery evidence must not make a healthy current
// authority look broken. No write call is permitted even on a drifted plan.
MAD4B_SCP_Post_Update_Continuation::$baseline = array();
MAD4B_SCP_Staging_Write_Grant_Reconciliation::$authorized = false;
MAD4B_SCP_Staging_Write_Grant_Reconciliation_Plan::$read_authorized = true;
MAD4B_SCP_Staging_Write_Grant_Reconciliation_Plan::$override = $healthy;
MAD4B_SCP_Staging_Write_Authority::$live = $live;
$calls = MAD4B_SCP_Staging_Write_Grant_Reconciliation::$calls;
$r = MAD4B_SCP_Post_Update_Approved_Grant_Recovery::attempt();
if ( 'NO_OP' !== $r['state'] || 'existing_authority_verified_without_reconciliation' !== $r['reason']
    || false !== $r['mutation_performed'] || $calls !== MAD4B_SCP_Staging_Write_Grant_Reconciliation::$calls )
    throw new RuntimeException( 'Healthy read-only observation requires no recovery permit or write step-up' );
foreach ( array( 'candidate_binding_match'=>false, 'expected_missing_abilities'=>array('mad4b/example'),
    'expected_missing_transport_abilities'=>array('mad4b/dispatch'), 'expected_stale_grant_ids'=>array(42),
    'breakglass_included'=>true, 'production_mutation'=>true, 'environment'=>'production', 'eligible'=>false ) as $field=>$value ) {
    MAD4B_SCP_Staging_Write_Grant_Reconciliation_Plan::$override = array_replace( $healthy, array( $field=>$value ) );
    $r = MAD4B_SCP_Post_Update_Approved_Grant_Recovery::attempt();
    if ( 'DEFER' !== $r['state'] || $calls !== MAD4B_SCP_Staging_Write_Grant_Reconciliation::$calls )
        throw new RuntimeException( 'Drift without recovery permit: ' . $field );
}
MAD4B_SCP_Staging_Write_Grant_Reconciliation_Plan::$override = $healthy;
MAD4B_SCP_Staging_Write_Authority::$live = array_replace( $live, array( 'ready'=>false ) );
$r = MAD4B_SCP_Post_Update_Approved_Grant_Recovery::attempt();
if ( 'DEFER' !== $r['state'] || $calls !== MAD4B_SCP_Staging_Write_Grant_Reconciliation::$calls ) throw new RuntimeException( 'Live drift without permit' );
MAD4B_SCP_Staging_Write_Authority::$live = $live;
MAD4B_SCP_Staging_Write_Grant_Reconciliation_Plan::$read_authorized = false;
$r = MAD4B_SCP_Post_Update_Approved_Grant_Recovery::attempt();
if ( 'DEFER' !== $r['state'] || $calls !== MAD4B_SCP_Staging_Write_Grant_Reconciliation::$calls ) throw new RuntimeException( 'Read permission denied' );
echo "POST_UPDATE_RECOVERY_NO_PERMIT_OBSERVATION: PASS (11 cases)\n";

// A retained historical permit must not force write step-up for a healthy
// read-only observation. Drift must still require the real write path.
MAD4B_SCP_Post_Update_Continuation::$baseline = array( 'seal_verified'=>true );
MAD4B_SCP_Staging_Write_Grant_Reconciliation_Plan::$read_authorized = true;
MAD4B_SCP_Staging_Write_Grant_Reconciliation_Plan::$override = $healthy;
MAD4B_SCP_Staging_Write_Authority::$live = $live;
$r = MAD4B_SCP_Post_Update_Approved_Grant_Recovery::attempt();
if ( 'NO_OP' !== $r['state'] || 'existing_authority_verified_without_reconciliation' !== $r['reason']
    || false !== $r['mutation_performed'] || $calls !== MAD4B_SCP_Staging_Write_Grant_Reconciliation::$calls )
    throw new RuntimeException( 'Retained permit must not require write step-up for healthy read' );
foreach ( array( 'candidate_binding_match'=>false, 'expected_missing_abilities'=>array('mad4b/new'),
    'expected_missing_transport_abilities'=>array('mad4b/dispatch'), 'expected_stale_grant_ids'=>array(42),
    'breakglass_included'=>true, 'production_mutation'=>true, 'environment'=>'production', 'eligible'=>false ) as $field=>$value ) {
    MAD4B_SCP_Staging_Write_Grant_Reconciliation_Plan::$override = array_replace( $healthy, array( $field=>$value ) );
    $r = MAD4B_SCP_Post_Update_Approved_Grant_Recovery::attempt();
    if ( 'DEFER' !== $r['state'] || 'verified_oauth_step_up_required' !== $r['reason']
        || $calls !== MAD4B_SCP_Staging_Write_Grant_Reconciliation::$calls )
        throw new RuntimeException( 'Retained permit must not authorize drift: ' . $field );
}
MAD4B_SCP_Staging_Write_Grant_Reconciliation_Plan::$override = $healthy;
foreach ( array( 'ready'=>false, 'candidate_binding_match'=>false, 'current_grant_snapshot_ready'=>false,
    'blockers'=>array('revoked') ) as $field=>$value ) {
    MAD4B_SCP_Staging_Write_Authority::$live = array_replace( $live, array( $field=>$value ) );
    $r = MAD4B_SCP_Post_Update_Approved_Grant_Recovery::attempt();
    if ( 'DEFER' !== $r['state'] || $calls !== MAD4B_SCP_Staging_Write_Grant_Reconciliation::$calls )
        throw new RuntimeException( 'Retained permit must not mask live authority drift: ' . $field );
}
MAD4B_SCP_Staging_Write_Authority::$live = $live;
MAD4B_SCP_Staging_Write_Grant_Reconciliation_Plan::$read_authorized = false;
$r = MAD4B_SCP_Post_Update_Approved_Grant_Recovery::attempt();
if ( 'DEFER' !== $r['state'] || $calls !== MAD4B_SCP_Staging_Write_Grant_Reconciliation::$calls )
    throw new RuntimeException( 'Retained permit must not bypass read admission' );
echo "POST_UPDATE_RECOVERY_RETAINED_PERMIT: PASS (14 cases)\n";


// Mixed inventory drift must survive the recovery coordinator as diagnostic
// work, without turning a blocked plan into an executable sub-plan.
MAD4B_SCP_Post_Update_Continuation::$baseline = array( 'seal_verified' => true );
MAD4B_SCP_Staging_Write_Grant_Reconciliation::$authorized = true;
$partition = array( 'contract'=>'mad4b.write-authority-continuity-review.v1',
    'read_only'=>true, 'authorizing'=>false, 'mutation_performed'=>false,
    'partial_apply_authorized'=>false, 'candidate_binding_match'=>false,
    'reviewed_missing_pairs'=>array(array('ability'=>'mad4b/known','provider'=>'core')),
    'unreviewed_missing_pairs'=>array(array('ability'=>'mad4b/new','provider'=>'core')),
    'provider_conflicts'=>array(), 'reviewed_retirement_candidates'=>array(array('id'=>7)),
    'other_blockers'=>array(), 'next_action'=>'review_unapproved_capabilities_separately' );
MAD4B_SCP_Staging_Write_Grant_Reconciliation_Plan::$override = array(
    'eligible'=>false, 'blockers'=>array('missing_outside_allowlist:mad4b/new'),
    'continuity_review'=>$partition );
$calls = MAD4B_SCP_Staging_Write_Grant_Reconciliation::$calls;
$r = MAD4B_SCP_Post_Update_Approved_Grant_Recovery::attempt();
if ( 'BLOCKED' !== $r['state'] || 'exact_plan_not_eligible' !== $r['reason']
    || 1 !== ($r['continuity_summary']['reviewed_missing_count'] ?? null)
    || 1 !== ($r['continuity_summary']['unreviewed_missing_count'] ?? null)
    || 1 !== ($r['continuity_summary']['retirement_review_count'] ?? null)
    || true !== ($r['continuity_summary']['read_only'] ?? null)
    || false !== ($r['continuity_summary']['authorizing'] ?? null)
    || $calls !== MAD4B_SCP_Staging_Write_Grant_Reconciliation::$calls )
    throw new RuntimeException( 'Mixed blocked plan needs non-authorizing work summary' );
foreach ( array( 'authorizing'=>true, 'partial_apply_authorized'=>true, 'mutation_performed'=>true,
    'read_only'=>false, 'reviewed_missing_pairs'=>null, 'contract'=>'other' ) as $field=>$value ) {
    MAD4B_SCP_Staging_Write_Grant_Reconciliation_Plan::$override['continuity_review'] = array_replace($partition,array($field=>$value));
    $r = MAD4B_SCP_Post_Update_Approved_Grant_Recovery::attempt();
    if ( isset($r['continuity_summary']) || 'BLOCKED' !== $r['state']
        || $calls !== MAD4B_SCP_Staging_Write_Grant_Reconciliation::$calls )
        throw new RuntimeException( 'Malformed continuity projection must not be accepted: '.$field );
}
MAD4B_SCP_Staging_Write_Grant_Reconciliation_Plan::$override['continuity_review'] = $partition;
MAD4B_SCP_Staging_Write_Grant_Reconciliation::$authorized = false;
$r = MAD4B_SCP_Post_Update_Approved_Grant_Recovery::attempt();
if ( isset($r['continuity_summary']) || 'DEFER' !== $r['state']
    || $calls !== MAD4B_SCP_Staging_Write_Grant_Reconciliation::$calls )
    throw new RuntimeException( 'No authenticated plan, no projection' );
echo "POST_UPDATE_RECOVERY_MIXED_DRIFT: PASS (8 cases)\n";

// Read-admitted review work remains available when write authorization is absent.
MAD4B_SCP_Staging_Write_Grant_Reconciliation_Plan::$read_authorized = true;
MAD4B_SCP_Staging_Write_Grant_Reconciliation_Plan::$override = array(
    'environment'=>'staging', 'eligible'=>false,
    'blockers'=>array('missing_outside_allowlist:mad4b/new'),
    'continuity_review'=>$partition );
foreach ( array( false, true ) as $has_baseline ) {
    MAD4B_SCP_Post_Update_Continuation::$baseline = $has_baseline ? array('seal_verified'=>true) : array();
    $r = MAD4B_SCP_Post_Update_Approved_Grant_Recovery::attempt();
    if ( 'DEFER' !== $r['state'] || 1 !== ($r['continuity_summary']['unreviewed_missing_count'] ?? null)
        || false !== $r['continuity_summary']['partial_apply_authorized']
        || $calls !== MAD4B_SCP_Staging_Write_Grant_Reconciliation::$calls )
        throw new RuntimeException('Deferred review must retain only read-admitted evidence');
}
MAD4B_SCP_Staging_Write_Grant_Reconciliation_Plan::$override['environment'] = 'production';
$r = MAD4B_SCP_Post_Update_Approved_Grant_Recovery::attempt();
if ( isset($r['continuity_summary']) || 'DEFER' !== $r['state'] || $calls !== MAD4B_SCP_Staging_Write_Grant_Reconciliation::$calls )
    throw new RuntimeException('Wrong environment cannot project deferred worklist');
MAD4B_SCP_Staging_Write_Grant_Reconciliation_Plan::$override['environment'] = 'staging';
MAD4B_SCP_Staging_Write_Grant_Reconciliation::$authorized = true;
MAD4B_SCP_Staging_Write_Grant_Reconciliation_Plan::$override['eligible'] = true;
MAD4B_SCP_Staging_Write_Grant_Reconciliation_Plan::$override['blockers'] = array();
MAD4B_SCP_Staging_Write_Grant_Reconciliation_Plan::$override['write_binding'] = array('expected_stale_grant_ids'=>array(7));
$r = MAD4B_SCP_Post_Update_Approved_Grant_Recovery::attempt();
if ( 'BLOCKED' !== $r['state'] || 'stale_grants_require_review' !== $r['reason']
    || 1 !== ($r['continuity_summary']['retirement_review_count'] ?? null)
    || $calls !== MAD4B_SCP_Staging_Write_Grant_Reconciliation::$calls )
    throw new RuntimeException('Retirement review must not be lost or executed');
echo "POST_UPDATE_DEFERRED_CONTINUITY: PASS (4 cases)\n";
