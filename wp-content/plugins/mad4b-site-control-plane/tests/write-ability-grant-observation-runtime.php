<?php
define( 'ABSPATH', __DIR__ . '/' );
require dirname( __DIR__ ) . '/includes/class-mad4b-scp-truth-projection.php';
function check_observation( $condition, $message ) {
	if ( ! $condition ) { fwrite( STDERR, "FAIL: " . $message . PHP_EOL ); exit(1); }
}
$good = array( 'ability' => 'fixture/edit', 'provider' => 'core', 'mounted' => true, 'exact_grant_present' => true, 'grant_state' => 'exact_current_environment' );
$missing = array( 'ability' => 'fixture/upload', 'provider' => 'core', 'mounted' => true, 'exact_grant_present' => false, 'grant_state' => 'missing_exact_grant' );
$plan = array( 'rows' => array( $good, $missing ), 'current_ready' => false, 'duplicate_exact_allow_grants' => array(), 'broad_environment_grants' => array(), 'stale_allow_grants' => array(), 'unreviewed_stale_allow_grants' => array() );
$observe = static function ( $plan, $ability = 'fixture/edit' ) { return MAD4B_SCP_Truth_Projection::write_ability_grant_observation( $plan, $ability ); };
$r = $observe( $plan );
check_observation( 'exact_grant_observed' === $r['state'] && true === $r['exact_grant_observed'] && false === $r['global_snapshot_ready'], 'distinguish unrelated grant drift' );
check_observation( false === $r['authorizing'] && false === $r['mutation_performed'], 'never authorize or mutate' );
check_observation( 'missing_exact_grant' === $observe( $plan, 'fixture/upload' )['state'], 'missing grant reported' );
check_observation( 'ability_not_in_snapshot' === $observe( $plan, 'fixture/unknown' )['state'], 'unknown ability not treated as granted' );
foreach ( array( 'duplicate_exact_allow_grants', 'broad_environment_grants', 'stale_allow_grants', 'unreviewed_stale_allow_grants' ) as $field ) {
	$conflict = $plan; $conflict[$field][] = array( 'ability' => 'fixture/edit' );
	check_observation( 'ability_grant_conflict' === $observe( $conflict )['state'] && null === $observe( $conflict )['exact_grant_observed'], $field );
}
$denied = $plan; $denied['rows'][0]['grant_state'] = 'explicit_deny';
check_observation( 'explicit_deny' === $observe( $denied )['state'], 'deny remains visible' );
$ambiguous = $plan; $ambiguous['rows'][] = $good;
check_observation( 'ambiguous_ability' === $observe( $ambiguous )['state'], 'ambiguous evidence not accepted' );
$incomplete = $plan; unset( $incomplete['broad_environment_grants'] );
check_observation( null === $observe( $incomplete )['exact_grant_observed'], 'incomplete evidence remains unknown' );
echo "write ability grant observation: PASS\n";

 // Scoped coverage classification is not authorization; all shared blockers remain binding.
$coverage = $plan + array(
 'eligible' => true, 'persisted_ready' => true, 'agent_present' => true, 'subject_preflight_ready' => true,
 'subject_preflight_blockers' => array(), 'breakglass_included' => false,
 'current_readiness_blockers' => array( 'exact_write_grants_missing', 'exact_write_grants_incomplete' ),
 'write_tool_count' => 2, 'exact_grants_existing' => 1, 'exact_grants_missing_count' => 1,
 'exact_grants_missing' => array( array( 'ability' => 'fixture/upload', 'provider' => 'core', 'reason' => 'missing_exact_grant' ) ),
 'stale_allow_grants_count' => 0, 'unreviewed_stale_allow_grants_count' => 0, 'broad_environment_grants_count' => 0,
 'duplicate_exact_allow_grants_count' => 0, 'current_agent_wildcard_grants' => 0, 'global_registry_wildcard_grants' => 0,
);
$scoped = static function ( $fact, $ability = 'fixture/edit', $provider = 'core' ) {
 return MAD4B_SCP_Truth_Projection::unrelated_missing_write_grants_only( $fact, $ability, $provider );
};
check_observation( $scoped( $coverage ), 'unrelated missing grant is separable' );
check_observation( ! $scoped( $coverage, 'fixture/upload' ), 'requested missing grant is not separable' );
check_observation( ! $scoped( $coverage, 'fixture/edit', 'other' ) && ! $scoped( $coverage, 'fixture/edit', '' ), 'exact provider required' );
foreach ( array( 'current_agent_wildcard_grants', 'global_registry_wildcard_grants', 'stale_allow_grants_count', 'unreviewed_stale_allow_grants_count', 'broad_environment_grants_count', 'duplicate_exact_allow_grants_count' ) as $field ) {
 $bad = $coverage; $bad[$field] = 1;
 check_observation( ! $scoped( $bad ), 'shared security blocker: ' . $field );
 unset( $bad[$field] );
 check_observation( ! $scoped( $bad ), 'unknown security evidence: ' . $field );
}
foreach ( array( 'eligible', 'persisted_ready', 'agent_present', 'subject_preflight_ready' ) as $field ) {
 $bad = $coverage; $bad[$field] = false; check_observation( ! $scoped( $bad ), $field );
}
$bad = $coverage; $bad['current_readiness_blockers'][] = 'unknown_blocker'; check_observation( ! $scoped( $bad ), 'unknown blocker cannot be ignored' );
$bad = $coverage; $bad['rows'][1]['grant_state'] = 'explicit_deny'; check_observation( ! $scoped( $bad ), 'explicit deny retains global protection' );
$bad = $coverage; $bad['rows'][0]['grant_state'] = 'explicit_deny'; check_observation( ! $scoped( $bad ), 'requested deny remains blocked' );
$bad = $coverage; $bad['exact_grants_missing'][0]['provider'] = 'other'; check_observation( ! $scoped( $bad ), 'inconsistent missing evidence' );
$bad = $coverage; $bad['subject_preflight_blockers'][] = 'identity_changed'; check_observation( ! $scoped( $bad ), 'subject blocker' );
$bad = $coverage; $bad['breakglass_included'] = true; check_observation( ! $scoped( $bad ), 'breakglass remains isolated' );
$bad = $coverage; $bad['rows'][1]['mounted'] = false; check_observation( ! $scoped( $bad ), 'unmounted provider remains blocked' );
$bad = $coverage; $bad['rows'][] = $good; $bad['write_tool_count'] = 3; $bad['exact_grants_existing'] = 2; check_observation( ! $scoped( $bad ), 'duplicate ability rows remain blocked even when counts agree' );
$bad = $coverage; $bad['exact_grants_existing'] = 99; check_observation( ! $scoped( $bad ), 'inconsistent grant totals' );
$bad = $coverage; $bad['exact_grants_missing'][0]['ability'] = 'fixture/edit'; check_observation( ! $scoped( $bad ), 'requested ability cannot appear in missing inventory' );
echo "unrelated grant coverage classification: PASS\n";
