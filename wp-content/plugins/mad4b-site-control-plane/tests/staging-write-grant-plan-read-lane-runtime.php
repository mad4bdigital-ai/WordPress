<?php
/* Original-authority-lane fixture. Never creates or approves grants. */
if ( ! defined( 'ABSPATH' ) ) define( 'ABSPATH', __DIR__ . '/' );
$GLOBALS['captured_abilities'] = array();
function wp_has_ability( $name ) { return isset( $GLOBALS['captured_abilities'][ $name ] ); }
function wp_register_ability( $name, $args ) {
    $GLOBALS['captured_abilities'][ $name ] = $args;
    return true;
}
function check_lane( $ok, $message ) {
    if ( ! $ok ) { fwrite( STDERR, 'FAIL: ' . $message . "\n" ); exit( 1 ); }
}
require dirname( __DIR__ ) . '/includes/class-mad4b-scp-staging-write-grant-reconciliation-plan.php';
$c = 'MAD4B_SCP_Staging_Write_Grant_Reconciliation_Plan';
$c::register_ability();
$c::register_ability();
check_lane( count( $GLOBALS['captured_abilities'] ) === 1,
    'Exact grant plan registration is idempotent.' );
$plan = $GLOBALS['captured_abilities'][ $c::ABILITY ];
$meta = $plan['meta'] ?? array();
$mcp = $meta['mcp'] ?? array();
$annotations = $meta['annotations'] ?? array();
check_lane( ( $mcp['surface'] ?? '' ) === 'read'
    && ( $mcp['readonly_authority_plan'] ?? false ) === true
    && ( $mcp['authorizes_mutation'] ?? true ) === false,
    'Read-only grant plan must have a read original lane and cannot authorize mutation.' );
check_lane( ( $annotations['readonly'] ?? false ) === true
    && ( $annotations['destructive'] ?? true ) === false
    && ( $annotations['idempotent'] ?? false ) === true,
    'Strict read annotations match the original read lane.' );
check_lane( $plan['execute_callback'] === array( $c, 'plan' )
    && $plan['permission_callback'] === array( $c, 'can_plan' ),
    'Original governed plan permission and handler remain unchanged.' );
echo "PASS: grant reconciliation planning stays on original read lane; no grant mutation\n";

// Synthetic mixed-drift fixture: the same shape as Central's live observation.
// This verifies planning only; a reviewed source pair is not a persisted grant.
$missing = array( 'mad4b/artifact-append' => 'core',
    'mad4b/hub-executor-configure' => 'core', 'mad4b/taxonomy-set-term-meta' => 'foreign' );
$allowed = array( 'mad4b/artifact-append' => 'core', 'mad4b/taxonomy-set-term-meta' => 'core' );
$stale = array( array( 'id' => 7, 'ability' => 'mad4b/tours-and-activities-r1-create-apply',
    'provider' => 'core', 'environment' => 'staging' ) );
$blockers = array( 'missing_outside_allowlist:mad4b/hub-executor-configure',
    'provider_mismatch:mad4b/taxonomy-set-term-meta', 'wildcard_grants_detected' );
$review = $c::continuity_review( $missing, $allowed, $stale, $blockers, false );
check_lane( $review['read_only'] && !$review['authorizing'] && !$review['mutation_performed'],
    'Partition is advisory only.' );
check_lane( array_column( $review['reviewed_missing_pairs'], 'ability' ) === array( 'mad4b/artifact-append' ),
    'Known source pair is isolated for separate owner review.' );
check_lane( array_column( $review['unreviewed_missing_pairs'], 'ability' ) === array( 'mad4b/hub-executor-configure' ),
    'Unreviewed operation remains outside the reviewed scope.' );
check_lane( array_column( $review['provider_conflicts'], 'ability' ) === array( 'mad4b/taxonomy-set-term-meta' ),
    'Provider mismatch cannot enter the reviewed group.' );
check_lane( $review['reviewed_retirement_candidates'] === $stale,
    'Reviewed retirement remains separate from missing abilities.' );
check_lane( $review['other_blockers'] === array( 'wildcard_grants_detected' ),
    'Hard blocker remains visible.' );
check_lane( !$review['candidate_binding_match'] && !$review['partial_apply_authorized'],
    'Candidate drift does not confer execution rights.' );
check_lane( $review === $c::continuity_review( array_reverse( $missing, true ), $allowed,
    $stale, array_reverse( $blockers ), false ), 'Ordering does not change diagnostic evidence.' );
$empty = $c::continuity_review( array(), $allowed, array(), array(), true );
check_lane( $empty['candidate_binding_match'] && !$empty['partial_apply_authorized']
    && !$empty['reviewed_missing_pairs'] && !$empty['unreviewed_missing_pairs'],
    'Healthy inventory never creates a grant.' );
echo "PASS: 9 continuity partition assertions; no new write authorization\n";
