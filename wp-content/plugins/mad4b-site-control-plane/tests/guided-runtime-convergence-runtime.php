<?php
/** Pure PHP7.4+ tests for the bounded guided Runtime Convergence projection. */
define( 'ABSPATH', '/' );
function add_action( $name, $callback, $priority = 10 ) { return true; }
function sanitize_text_field( $value ) { return (string) $value; }
function get_option( $name, $default = false ) { return $GLOBALS['guided_options'][$name] ?? $default; }
function absint( $value ) { return abs( (int) $value ); }
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function wp_next_scheduled( $hook ) { return $GLOBALS['guided_event'] ?? false; }
function wp_schedule_single_event( $when, $hook, $args = array(), $wp_error = false ) {
    $GLOBALS['guided_schedule_calls'][] = $when;
    if ( ! empty( $GLOBALS['guided_schedule_fail'] ) ) return false;
    $GLOBALS['guided_event'] = $when;
    return true;
}
function wp_unschedule_event( $when, $hook, $args = array(), $wp_error = false ) {
    $GLOBALS['guided_unschedule_calls'][] = $when;
    return true;
}
require_once dirname( __DIR__ ) . '/includes/class-mad4b-scp-runtime-convergence.php';
function assert_guided( $condition, $reason ) { if ( ! $condition ) { fwrite( STDERR, "FAIL: " . $reason . PHP_EOL ); exit(1); } }
$schedule = new ReflectionMethod( 'MAD4B_SCP_Runtime_Convergence', 'schedule_resume' );
if ( PHP_VERSION_ID < 80100 ) $schedule->setAccessible( true );
$GLOBALS['guided_options'] = array();
$GLOBALS['guided_schedule_calls'] = array();
$GLOBALS['guided_unschedule_calls'] = array();
$GLOBALS['guided_event'] = time() - 10;
assert_guided( $schedule->invoke( null ) === true, 'already due event stays runnable' );
assert_guided( count( $GLOBALS['guided_schedule_calls'] ) === 0, 'traffic does not postpone due convergence' );
$barrier = time() + 60;
$GLOBALS['guided_options'][MAD4B_SCP_Runtime_Convergence::CHECKPOINT_OPTION] = array( 'resume_not_before' => $barrier );
$early = $GLOBALS['guided_event'];
assert_guided( $schedule->invoke( null ) === true, 'event before absolute restart barrier replaced' );
assert_guided( $GLOBALS['guided_event'] === $barrier, 'replacement respects restart barrier' );
assert_guided( $GLOBALS['guided_unschedule_calls'] === array( $early ), 'only old event removed after replacement' );
assert_guided( $schedule->invoke( null ) === true && count( $GLOBALS['guided_schedule_calls'] ) === 1, 'eligible event preserved on later request' );
$GLOBALS['guided_event'] = $early;
$GLOBALS['guided_schedule_fail'] = true;
assert_guided( $schedule->invoke( null ) === false, 'failed replacement does not attest readiness' );
assert_guided( $GLOBALS['guided_event'] === $early && count( $GLOBALS['guided_unschedule_calls'] ) === 1, 'failed replacement preserves previous event' );
unset( $GLOBALS['guided_options'], $GLOBALS['guided_event'], $GLOBALS['guided_schedule_fail'] );

$old = array( 'state' => 'pending_manual_resume', 'target_identity' => array( 'source_commit_sha' => str_repeat( 'a', 40 ) ) );
$new = array( 'source_commit_sha' => str_repeat( 'b', 40 ) );
$v = MAD4B_SCP_Runtime_Convergence::checkpoint_operator_state( $old, $new, array() );
assert_guided( $v['state'] === 'superseded_audit_only', 'old checkpoint must not be active gate when current build ready' );
assert_guided( ! $v['replay_old_checkpoint_allowed'] && ! $v['checkpoint_modified'], 'history is immutable' );
$v = MAD4B_SCP_Runtime_Convergence::checkpoint_operator_state( $old, $new, array( 'authority_binding:owner_gate' ) );
assert_guided( $v['state'] === 'historical_checkpoint_independent_blockers', 'current blockers cannot be hidden' );
$v = MAD4B_SCP_Runtime_Convergence::checkpoint_operator_state( $old, array( 'source_commit_sha' => str_repeat( 'a', 40 ) ), array() );
assert_guided( $v['state'] === 'current_candidate_core_ready', 'matching candidate ready' );
$v = MAD4B_SCP_Runtime_Convergence::checkpoint_operator_state( $old, array(), array() );
assert_guided( $v['state'] === 'checkpoint_identity_unverified', 'unknown identity is not trusted' );
$phases = array(
  'deployment' => array( 'state' => 'ready', 'required' => true, 'auto_safe' => false ),
  'schema' => array( 'state' => 'pending', 'required' => true, 'auto_safe' => true ),
  'authority_binding' => array( 'state' => 'owner_gate', 'required' => true, 'auto_safe' => false ),
  'provider_closure' => array( 'state' => 'conditional_gate', 'required' => false, 'auto_safe' => false ),
);
$v = MAD4B_SCP_Runtime_Convergence::guided_next_actions( $phases, array_keys( $phases ) );
assert_guided( $v['next_phase'] === 'schema', 'schema first eligible safe step' );
assert_guided( $v['steps'][2]['processing_lane'] === 'exact_owner_gate', 'owner gate retained' );
assert_guided( ! $v['mutation_performed'] && ! $v['owner_approval_bypassed'] && ! $v['production_authorized'], 'never authorizes' );
// A read-only runtime handoff cannot send Production or unclassified
// environments to Staging enrollment. Actual write gates are unchanged.
foreach ( array(
    'staging' => 'mad4b/staging-write-authority-convergence-handshake',
    'production' => 'mad4b/staging-write-grant-reconciliation-plan',
    'local' => 'mad4b/write-authority-reconciliation-plan',
    'development' => 'mad4b/write-authority-reconciliation-plan',
    'unknown' => 'mad4b/write-authority-reconciliation-plan',
    '' => 'mad4b/write-authority-reconciliation-plan',
) as $env => $ability ) {
    $guided = MAD4B_SCP_Runtime_Convergence::guided_next_actions( $phases, array_keys( $phases ), $env );
    assert_guided( $guided['steps'][2]['next_read_or_plan_ability'] === $ability, 'Exact environment repair route: ' . $env );
    assert_guided( $guided['steps'][2]['processing_lane'] === 'exact_owner_gate'
        && ! $guided['owner_approval_bypassed'] && ! $guided['production_authorized']
        && ! $guided['mutation_performed'], 'No authorization from read guidance: ' . $env );
}
$policy = MAD4B_SCP_Runtime_Convergence::diagnostic_retry_policy();
assert_guided( $policy['fallback_read'] === 'mad4b/read-snapshot-header', 'bounded fallback available' );
assert_guided( ! $policy['retry_uncertain_mutation_allowed'] && ! $policy['parallel_deep_probe_allowed'], 'no dangerous retries' );
// Historical MCP diagnostic lane: exact old checkpoint, current verified
// build, owner-only gate, never production, write or general-grace bypass.
$old_identity = array(
	'version' => '0.4.0-rc.102',
	'source_commit_sha' => str_repeat( 'a', 40 ),
	'build_fingerprint' => str_repeat( 'b', 64 ),
	'package_manifest_digest' => str_repeat( 'c', 64 ),
	'artifact_identity' => 'old-rc102'
);
$current_identity = array(
	'version' => '0.4.0-rc.103',
	'source_commit_sha' => str_repeat( 'd', 40 ),
	'build_fingerprint' => str_repeat( 'e', 64 ),
	'package_manifest_digest' => str_repeat( 'f', 64 ),
	'artifact_identity' => 'current-rc103'
);
$checkpoint = array(
	'source' => 'self_update', 'state' => 'pending_manual_resume',
	'resume_blocker' => 'mad4b_automation_automation_kill_switch',
	'target_identity' => $old_identity
);
$phases = array(
	'deployment' => array( 'required' => true, 'state' => 'pending',
		'details' => array( 'cached_release_target_present' => true,
			'manifest_state' => 'ready', 'target_identity' => $old_identity ) ),
	'schema' => array( 'required' => true, 'state' => 'ready' ),
	'local_oauth_store' => array( 'required' => true, 'state' => 'ready' ),
	'managed_skills' => array( 'required' => true, 'state' => 'ready' ),
	'authority_binding' => array( 'required' => true, 'state' => 'owner_gate' ),
	'external_acceptance' => array( 'required' => false, 'state' => 'pending' )
);
$blockers = array( 'deployment:pending', 'authority_binding:owner_gate' );
$graph = array(
	'environment' => 'staging', 'phase_graph_valid' => true,
	'state' => 'convergence_required', 'current_identity' => $current_identity,
	'checkpoint' => $checkpoint, 'phases' => $phases,
	'required_blockers' => $blockers,
	'checkpoint_operator_state' => MAD4B_SCP_Runtime_Convergence::checkpoint_operator_state( $checkpoint, $current_identity, $blockers )
);
// Test the exact private classifier used by the Staging-certified runtime.
// Reflection is test-only and does not expose or alter an MCP Ability.
$historical_classifier = new ReflectionMethod( 'MAD4B_SCP_Runtime_Convergence', 'superseded_checkpoint_mcp_read_safe' );
$historical_classifier->setAccessible( true );
$can = static function ( $cp, $current, $status, $not_before = 0 ) use ( $historical_classifier ) {
	return $historical_classifier->invoke( null, $cp, $current, $not_before, $status );
};
assert_guided( $can( $checkpoint, $current_identity, $graph ), 'staging superseded signed release + owner gate allows diagnostics' );
$changed = $graph;
$changed['environment'] = 'production';
assert_guided( ! $can( $checkpoint, $current_identity, $changed ), 'production never permitted' );
$changed = $graph;
$changed['phases']['schema']['state'] = 'pending';
assert_guided( ! $can( $checkpoint, $current_identity, $changed ), 'schema blocker is not a read exception' );
$changed = $graph;
$changed['phases']['deployment']['details']['manifest_state'] = 'invalid';
assert_guided( ! $can( $checkpoint, $current_identity, $changed ), 'unverified cached release blocked' );
$changed = $graph;
$changed['required_blockers'][] = 'oauth:pending';
assert_guided( ! $can( $checkpoint, $current_identity, $changed ), 'additional blocker denied' );
$changed = $graph;
$changed['phases']['deployment']['details']['target_identity']['build_fingerprint'] = str_repeat('0',64);
assert_guided( ! $can( $checkpoint, $current_identity, $changed ), 'cached release fingerprint mismatch denied' );
$changed = $graph;
$changed['phases']['deployment']['details']['target_identity']['version'] = '0.4.0-rc.104';
assert_guided( ! $can( $checkpoint, $current_identity, $changed ), 'newer cached release denied' );
$changed = $graph;
$changed['current_identity']['source_commit_sha'] = str_repeat('1',40);
assert_guided( ! $can( $checkpoint, $current_identity, $changed ), 'installed source identity mismatch denied' );
$changed = $checkpoint;
$changed['resume_blocker'] = 'other_operator_blocker';
assert_guided( ! $can( $changed, $current_identity, $graph ), 'unrelated checkpoint blocked' );
assert_guided( ! $can( $checkpoint, $current_identity, $graph, time()+30 ), 'minimum quiet period preserved' );
$changed = $graph;
$changed['required_blockers'] = array( 'authority_binding:owner_gate' );
$changed['phases']['deployment']['state'] = 'ready';
$changed['checkpoint_operator_state'] = MAD4B_SCP_Runtime_Convergence::checkpoint_operator_state( $checkpoint, $current_identity, $changed['required_blockers'] );
assert_guided( $can( $checkpoint, $current_identity, $changed ), 'owner-only gate read remains available' );

fwrite( STDOUT, "PASS guided-convergence v1: checkpoint, owner, bounded retry
" );

// The actual convergence decision retains scoped review evidence, not authority.
$review_worklist = new ReflectionMethod( MAD4B_SCP_Runtime_Convergence::class, 'reconciliation_review_worklist' );
if ( PHP_VERSION_ID < 80100 ) $review_worklist->setAccessible( true );
$review = array( 'state' => 'observed', 'authorizing' => false, 'automatic_execution_allowed' => false, 'mutation_performed' => false, 'rows' => array( array( 'ability' => 'fixture/write', 'action' => 'retain_existing_grant', 'execution_authorized' => false ) ), 'counts' => array( 'retain_existing_grant' => 1 ) );
foreach ( array( 'REVIEW_REQUIRED', 'HARD_BLOCK', 'AUTO_REBIND' ) as $disposition ) {
    $result = $review_worklist->invoke( null, array( 'selective_reconciliation_plan' => $review ), $disposition );
    assert_guided( $result['rows'] === $review['rows'] && $result['effective_disposition'] === $disposition && true === $result['read_only'] && false === $result['authorizing'], 'Scoped worklist and final disposition retained' );
}
foreach ( array( 'authorizing', 'automatic_execution_allowed', 'mutation_performed' ) as $field ) {
    $bad = $review; $bad[$field] = true;
    $result = $review_worklist->invoke( null, array( 'selective_reconciliation_plan' => $bad ), 'REVIEW_REQUIRED' );
    assert_guided( 'not_observed' === $result['state'], 'Reject authority-bearing worklist: ' . $field );
}
echo "Capability-local convergence worklist: PASS (6 cases)\n";
$review['rows'][0]['continuity_evidence'] = 'existing_record_and_contract_match';
$review['rows'][] = array( 'ability' => 'fixture/new', 'action' => 'evaluate_new_capability', 'execution_authorized' => false );
$review['counts']['evaluate_new_capability'] = 1;
$result = $review_worklist->invoke( null, array( 'selective_reconciliation_plan' => $review ), 'REVIEW_REQUIRED' );
assert_guided( array( 'fixture/write' ) === $result['review_scope']['retained_evidence_abilities']
    && array( 'fixture/new' ) === $result['review_scope']['review_abilities']
    && false === $result['review_scope']['partial_execution_allowed'], 'Separate existing evidence from delta review' );
$finalize = new ReflectionMethod( MAD4B_SCP_Runtime_Convergence::class, 'finalize_reconciliation_worklist' );
if ( PHP_VERSION_ID < 80100 ) $finalize->setAccessible( true );
$final = $finalize->invoke( null, array( 'disposition' => 'HARD_BLOCK', 'selective_reconciliation_plan' => $result ) );
assert_guided( 'HARD_BLOCK' === $final['selective_reconciliation_plan']['effective_disposition']
    && 0 === $final['selective_reconciliation_plan']['review_scope']['retained_evidence_count']
    && 2 === $final['selective_reconciliation_plan']['review_scope']['review_count'], 'Terminal shared blocker supersedes prior review projection' );
foreach ( array( 'execution_authorized', 'provider_transfer_authorized', 'retirement_authorized', 'semantic_equivalence_verified' ) as $field ) {
    $bad = $review; $bad['rows'][0][$field] = true;
    assert_guided( 'not_observed' === $review_worklist->invoke( null, array( 'selective_reconciliation_plan' => $bad ), 'REVIEW_REQUIRED' )['state'], 'Reject invalid row: ' . $field );
}
$bad = $review; $bad['counts']['retain_existing_grant'] = 2;
assert_guided( 'not_observed' === $review_worklist->invoke( null, array( 'selective_reconciliation_plan' => $bad ), 'REVIEW_REQUIRED' )['state'], 'Reject contradictory counts' );
$bad = $review; $bad['rows'][1]['ability'] = $bad['rows'][0]['ability'];
assert_guided( 'not_observed' === $review_worklist->invoke( null, array( 'selective_reconciliation_plan' => $bad ), 'REVIEW_REQUIRED' )['state'], 'Reject duplicate ability' );
echo "Validated lifecycle review scope and final disposition: PASS (8 cases)\n";


// Actual continuation return, rather than preflight intention, determines
// whether this maintenance slice produced a successful repair.
$outcome = new ReflectionMethod( MAD4B_SCP_Runtime_Convergence::class, 'continuation_slice_outcome' );
if ( PHP_VERSION_ID < 80100 ) $outcome->setAccessible( true );
$done = array( 'state' => 'completed', 'classification' => 'ZERO_DELTA_CONTINUATION', 'grant_changes' => 0, 'production_mutation' => false, 'breakglass' => false, 'candidate_binding' => array( 'match' => true ) );
foreach ( array(
    array( $done, 'COMPLETED' ),
    array( array( 'state' => 'owner_gate' ), 'REVIEW_REQUIRED' ),
    array( array( 'state' => 'blocked' ), 'HARD_BLOCK' ),
    array( array( 'state' => 'pending_convergence' ), 'INVALID' ),
    array( array_replace( $done, array( 'grant_changes' => 1 ) ), 'INVALID' ),
    array( array_replace( $done, array( 'candidate_binding' => array( 'match' => false ) ) ), 'INVALID' ),
    array( array_replace( $done, array( 'production_mutation' => true ) ), 'INVALID' ),
    array( null, 'INVALID' ),
) as $case ) assert_guided( $outcome->invoke( null, $case[0] ) === $case[1], 'Actual continuation outcome ' . $case[1] );
echo "Continuation slice outcome: PASS (8 cases)\n";

// A completed, independently verified zero-delta continuation needs no
// second grant executor call. A malformed or terminal result is not proof.
require_once dirname( __DIR__ ) . '/includes/class-mad4b-scp-post-update-approved-grant-recovery.php';
$receipt_method = new ReflectionMethod( MAD4B_SCP_Runtime_Convergence::class, 'completed_continuation_recovery_receipt' );
if ( PHP_VERSION_ID < 80100 ) $receipt_method->setAccessible( true );
$receipt = $receipt_method->invoke( null, $done );
assert_guided( 'NO_OP' === $receipt['state'] && false === $receipt['mutation_performed']
    && false === $receipt['production_allowed'], 'Verified continuation needs no duplicate grant recovery' );
foreach ( array( null, array(), array( 'state'=>'owner_gate' ), array( 'state'=>'blocked' ),
    array_replace( $done, array( 'grant_changes'=>1 ) ),
    array_replace( $done, array( 'production_mutation'=>true ) ),
    array_replace( $done, array( 'breakglass'=>true ) ),
    array_replace( $done, array( 'candidate_binding'=>array( 'match'=>false ) ) ) ) as $invalid ) {
    assert_guided( null === $receipt_method->invoke( null, $invalid ), 'Unverified continuation cannot suppress recovery' );
}
echo "Duplicate grant recovery no-op: PASS (9 cases)\n";

$skill_current = new ReflectionMethod( MAD4B_SCP_Runtime_Convergence::class, 'skill_certification_current' );
if ( PHP_VERSION_ID < 80100 ) $skill_current->setAccessible( true );
$live = array( 'ready' => true, 'persistence' => 'read_only_live_inspection', 'evidence_digest' => str_repeat( 'a', 64 ) );
$persisted = array( 'ready' => true, 'build_identity_current' => true, 'evidence_digest' => str_repeat( 'a', 64 ) );
assert_guided( $skill_current->invoke( null, $live, $persisted ), 'Current identical Skill evidence must be a no-op' );
foreach ( array(
    array( array( 'ready' => false ), array() ),
    array( array( 'persistence' => 'historical_evidence_only' ), array() ),
    array( array( 'evidence_digest' => '' ), array( 'evidence_digest' => '' ) ),
    array( array(), array( 'ready' => false ) ),
    array( array(), array( 'build_identity_current' => false ) ),
    array( array(), array( 'evidence_digest' => str_repeat( 'b', 64 ) ) ),
    array( array(), array( 'evidence_digest' => null ) ),
) as $case ) {
    assert_guided( ! $skill_current->invoke( null, array_replace( $live, $case[0] ), array_replace( $persisted, $case[1] ) ), 'Missing or changed Skill evidence must renew through the original guarded path' );
}
echo "Current Skill certification no-op: PASS (8 cases)\n";
