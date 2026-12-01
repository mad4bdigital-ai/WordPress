<?php
/** Runtime regression for self-test transport isolation semantics. */
if ( ! defined( 'ABSPATH' ) ) throw new RuntimeException( 'WordPress is not loaded.' );
$check = static function ( $condition, $message ) { if ( ! $condition ) throw new RuntimeException( $message ); };

$check( current_user_can( 'manage_options' ), 'Provider-isolation smoke requires an administrator.' );
$check( wp_has_ability( 'mad4b/runtime-self-test' ), 'Runtime self-test ability is unavailable.' );
$check( wp_has_ability( 'etg-dfsb/evidence-provider' ), 'Native ETG evidence-provider is unavailable.' );
$check( wp_has_ability( 'etg-dfsb/evidence-query' ), 'Native ETG evidence-query is unavailable.' );

$result = wp_get_ability( 'mad4b/runtime-self-test' )->execute();
$check( ! is_wp_error( $result ), 'Runtime self-test execution failed.' );
$check( 'mad4b.runtime-self-test.v2' === (string) $result['contract'], 'Runtime self-test contract drifted.' );
$check( empty( $result['adapter_ability_contract_drift'] ), 'Adapter ability metadata drift remains: ' . wp_json_encode( $result['adapter_ability_contract_drift'] ?? array() ) );
$check( ! empty( $result['custom_server_isolation'] ), 'Custom-server isolation was not proven.' );
$check( ! empty( $result['default_server_suppressed'] ), 'Default MCP server suppression was not reflected in self-test.' );
$check( ! empty( $result['mcp_peer_governance_ok'] ), 'MCP peer governance is not healthy.' );
$check( isset( $result['provider_capability_health'] ) && is_array( $result['provider_capability_health'] ), 'Capability-impact provider health evidence is missing.' );
$check( array_key_exists( 'provider_active_drift_is_blocking_when_reads_compatible_and_writes_fail_closed', $result ), 'Active drift health semantic marker is missing.' );
$check( false === $result['provider_active_drift_is_blocking_when_reads_compatible_and_writes_fail_closed'], 'Read-compatible/write-fail-closed drift must be advisory rather than platform-degrading.' );

$isolation = isset( $result['provider_mcp_isolation'] ) && is_array( $result['provider_mcp_isolation'] ) ? $result['provider_mcp_isolation'] : array();
$check( ! empty( $isolation['effective'] ), 'Provider MCP isolation is not effective in the disposable runtime.' );
$check( ! empty( $isolation['default_server_suppressed'] ), 'Provider isolation did not suppress the default MCP server.' );
$check( ! empty( $isolation['unknown_routes_fail_closed'] ), 'Unknown provider routes are not fail-closed.' );

$candidates = isset( $result['default_server_public_candidates'] ) && is_array( $result['default_server_public_candidates'] ) ? $result['default_server_public_candidates'] : array();
$leaks = isset( $result['default_server_exposure_leaks'] ) && is_array( $result['default_server_exposure_leaks'] ) ? $result['default_server_exposure_leaks'] : array();
foreach ( array( 'etg-dfsb/evidence-provider', 'etg-dfsb/evidence-query' ) as $name ) {
	$check( in_array( $name, $candidates, true ), 'Native ETG public metadata candidate was not reported: ' . $name );
	$check( ! in_array( $name, $leaks, true ), 'Native ETG evidence ability was falsely reported as a default-server exposure leak: ' . $name );
}
$check( empty( $leaks ), 'Effective default-server suppression still reports exposure leaks: ' . wp_json_encode( $leaks ) );

// The disposable ETG fixture intentionally does not install/certify every required
// provider, so the aggregate self-test may remain degraded for unrelated provider
// certification blockers. Prove that any such degradation is not attributed to
// custom-server isolation or MCP peer governance.
if ( 'passed' !== (string) $result['status'] ) {
	$has_non_isolation_blocker = ! empty( $result['unexpected_missing_abilities'] )
		|| ! empty( $result['registered_but_not_exposed'] )
		|| empty( $result['mcp_adapter'] )
		|| empty( $result['provider_certification_ok'] )
		|| empty( $result['custom_server_registration_ok'] );
	$check( $has_non_isolation_blocker, 'Runtime self-test is degraded without a recognized non-isolation blocker: ' . wp_json_encode( array(
		'status' => $result['status'] ?? null,
		'result_keys' => array_keys( $result ),
		'nonempty_diagnostics' => array_filter( $result, static function ( $value, $key ) {
			return preg_match( '/(?:error|warning|block|drift|missing|degrad|reason|failure|issue)/i', (string) $key ) && ( is_scalar( $value ) || is_array( $value ) );
		}, ARRAY_FILTER_USE_BOTH ),
		'health_summary' => array_filter( $result, static function ( $value, $key ) {
			return preg_match( '/(?:_ok|_healthy|_status|_drift|_errors|_failures|_mismatch|_leaks|_blockers)$/', (string) $key ) && ( is_scalar( $value ) || null === $value );
		}, ARRAY_FILTER_USE_BOTH ),
		'failed_checks' => array_keys( array_filter( $result, static function ( $value, $key ) {
			return ( false === $value || 'failed' === $value || 'degraded' === $value ) && preg_match( '/(?:_ok|_healthy|_status|_drift)$/', (string) $key );
		}, ARRAY_FILTER_USE_BOTH ) ),
		'provider_certification_ok' => $result['provider_certification_ok'] ?? null,
		'mcp_adapter' => $result['mcp_adapter'] ?? null,
		'custom_server_registration_ok' => $result['custom_server_registration_ok'] ?? null,
	) ) );
}

echo "mad4b.site-control-plane.runtime-self-test-provider-isolation.v1: PASS\n";
