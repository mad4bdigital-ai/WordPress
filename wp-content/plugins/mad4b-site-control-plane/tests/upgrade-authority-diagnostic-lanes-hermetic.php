<?php
// Standalone regression: diagnostic repair lanes must not grant authority.
define( 'ABSPATH', __DIR__ );
function sanitize_key( $value ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $value ) ); }
require dirname( __DIR__ ) . '/includes/class-mad4b-scp-read-consistency.php';
function check( $condition, $message ) { if ( ! $condition ) throw new RuntimeException( $message ); }
$summary = new ReflectionMethod( MAD4B_SCP_Read_Consistency::class, 'session_safe_operator_summary' );
if ( PHP_VERSION_ID < 80100 ) $summary->setAccessible( true );
$next = new ReflectionMethod( MAD4B_SCP_Read_Consistency::class, 'session_safe_next_step' );
if ( PHP_VERSION_ID < 80100 ) $next->setAccessible( true );
function section( $identity ) {
    return array(
        'identity' => array( 'checks' => array(
            'site_profile' => array( 'summary' => array( 'exact_profile_bound' => true ) ),
            'build' => array( 'state' => 'ready', 'summary' => $identity ),
            'connection' => array( 'subject_ready' => true ),
            'reconnect' => array( 'subject_ready' => true ),
        ) ),
        'runtime' => array( 'checks' => array(
            'write_authority' => array( 'summary' => array(
                'candidate_binding_required' => true, 'candidate_binding_match' => false,
                'effective_authority_ready' => false, 'current_grant_snapshot_ready' => false,
            ) ),
            'adapter_lifecycle' => array( 'summary' => array( 'ready' => true ) ),
            'database_topology' => array( 'summary' => array( 'ready' => true, 'read_your_writes' => true ) ),
            'mcp_protocol_profile' => array( 'summary' => array( 'ready' => true ) ),
            'skills_runtime' => array( 'summary' => array( 'live_skill_ready' => true ) ),
        ) ),
    );
}
$missing = array( 'source_commit_sha' => '', 'build_fingerprint' => '', 'package_manifest_digest' => '', 'artifact_identity' => '' );
$complete = array( 'source_commit_sha' => str_repeat( 'a', 40 ), 'build_fingerprint' => str_repeat( 'b', 64 ), 'package_manifest_digest' => str_repeat( 'c', 64 ), 'artifact_identity' => 'test-artifact' );
foreach ( array( 'staging', 'production', 'development', 'local' ) as $environment ) {
    foreach ( array( $missing, $complete ) as $identity ) {
        $result = $summary->invoke( null, section( $identity ), false, array(), array( 'environment' => $environment ) );
        $step = $next->invoke( null, false, array(), $result );
        $expected = $identity === $missing ? 'inspect_installed_package_provenance' : ( 'staging' === $environment ? 'request_staging_write_authority_handshake' : 'inspect_existing_write_authority' );
        check( $step['action'] === $expected, $environment . ': wrong repair lane' );
        if ( 'inspect_existing_write_authority' === $expected )
            check( 'mad4b/write-authority-reconciliation-plan' === $step['ability'], 'Grant drift must lead to a concrete read-only inventory' );
        check( true === $result['readiness']['read_ready'], 'Read must remain ready' );
        check( false === $result['readiness']['write_authority_ready'], 'Diagnostic must not grant authority' );
        check( false === $result['authorizing'] && false === $step['automatic_apply_allowed'], 'No automatic authority' );
    }
}
echo "upgrade authority diagnostic lanes: PASS (8 cases)\n";

// Native diagnostics and remote MCP readiness are independent. The explicit
// absence of a profile is not evidence of a foreign-site binding.
foreach ( array( 'staging', 'production', 'development', 'local' ) as $environment ) {
    foreach ( array( 'unconfigured', 'foreign_origin', 'unknown' ) as $binding ) {
        $fixture = section( $complete );
        $fixture['identity']['checks']['site_profile']['summary'] = array(
            'configured' => 'unknown' === $binding ? null : 'unconfigured' !== $binding,
            'binding_state' => $binding,
            'exact_profile_bound' => false,
            'local_wordpress_read_observed' => true,
        );
        $fixture['identity']['checks']['connection']['subject_ready'] = false;
        $fixture['identity']['checks']['reconnect']['subject_ready'] = false;
        $report = $summary->invoke( null, $fixture, false, array(), array( 'environment' => $environment ) );
        check( 'OBSERVED' === $report['readiness_lanes']['local_wordpress_read'], 'Native read independently observed' );
        check( ( 'unconfigured' === $binding ) === $report['readiness']['local_read_profile_optional'], 'Only explicit absence is optional' );
        check( 'BLOCKED' === $report['readiness_lanes']['read'] && 'BLOCKED' === $report['readiness_lanes']['write'], 'No remote readiness promotion' );
        check( false === $report['authorizing'], 'No authority issued' );
    }
}
$fixture = section( $complete );
$fixture['identity']['checks']['site_profile']['summary'] = array( 'configured' => false, 'binding_state' => 'unconfigured', 'local_wordpress_read_observed' => false );
$report = $summary->invoke( null, $fixture, false, array(), array( 'environment' => 'production' ) );
check( 'NOT_OBSERVED' === $report['readiness_lanes']['local_wordpress_read'] && ! $report['readiness']['local_read_profile_optional'], 'Absent authentication is not local readiness' );
echo "Native WordPress diagnostic separation: PASS (13 cases)\n";
