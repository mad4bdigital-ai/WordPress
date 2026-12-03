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
