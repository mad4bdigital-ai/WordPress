<?php
/** Hermetic regression for native per-user OAuth readiness; never authenticates or authorizes. */
define( 'ABSPATH', __DIR__ . '/' );
function sanitize_key( $s ) { return strtolower( preg_replace( '/[^a-zA-Z0-9_-]/', '', (string) $s ) ); }
final class MAD4B_SCP_Site_Profile {
    public static $enabled = true;
    public static function origin_enrolled() { return self::$enabled; }
    public static function oauth_enabled() { return self::$enabled; }
}
require_once dirname( __DIR__ ) . '/includes/class-mad4b-scp-connection-status.php';
$method = new ReflectionMethod( 'MAD4B_SCP_Connection_Status', 'oauth_preflight_blockers' );
$method->setAccessible( true );
function expect( $actual, $expected, $label ) {
    if ( $actual !== $expected ) {
        fwrite( STDERR, 'FAIL: ' . $label . ': ' . json_encode( $actual ) . PHP_EOL );
        exit( 1 );
    }
}
foreach ( array( 'local', 'development', 'staging', 'production' ) as $environment ) {
    $ready = array( 'configured' => true, 'issuer_configured' => true, 'wp_user_id' => 0,
        'wp_user_capable' => true, 'dynamic_primary_subject_policy' => true,
        'authority_registry_valid' => true, 'subject_policy_ready' => true,
        'https' => true, 'environment' => $environment, 'production_approved' => true, 'effective' => true );
    $check = static function ( $changes, $expected, $label, $contract = array() ) use ( $method, $ready, $environment ) {
        expect( $method->invoke( null, array_replace( $ready, $changes ), $contract ), $expected, $environment . ': ' . $label );
    };
    $check( array(), array(), 'native dynamic policy has no fixed user mapping' );
    $check( array( 'authority_registry_valid' => false ), array( 'oauth_wp_subject_unconfigured' ), 'invalid issuer registry' );
    $check( array( 'subject_policy_ready' => false ), array( 'oauth_wp_subject_unconfigured' ), 'missing subject policy' );
    $check( array( 'wp_user_capable' => false ), array( 'oauth_wp_subject_invalid' ), 'invalid authority users' );
    $check( array( 'dynamic_primary_subject_policy' => false ), array( 'oauth_wp_subject_unconfigured' ), 'static mapping must exist' );
    $check( array( 'dynamic_primary_subject_policy' => false, 'wp_user_id' => 7, 'wp_user_capable' => false ), array( 'oauth_wp_subject_invalid' ), 'static mapping capability remains required' );
    $check( array( 'dynamic_primary_subject_policy' => false, 'wp_user_id' => 7 ), array(), 'valid static mapping' );
    $check( array( 'dynamic_primary_subject_policy' => 'true' ), array( 'oauth_wp_subject_unconfigured' ), 'untyped dynamic marker rejected' );
    $check( array( 'effective' => false ), array( 'oauth_resource_bridge_not_effective' ), 'ineffective bridge remains blocked' );
    $check( array( 'configured' => false ), array( 'oauth_resource_bridge_not_configured' ), 'disabled bridge remains blocked' );
    $check( array( 'issuer_configured' => false ), array( 'oauth_issuer_unconfigured' ), 'missing issuer remains blocked' );
    $check( array( 'https' => false ), array( 'oauth_https_required' ), 'HTTPS policy unchanged' );
    $check( array(), array( 'connection_projection_drift' ), 'canonical blocker preserved', array( 'root_blocker' => 'connection_projection_drift' ) );
    MAD4B_SCP_Site_Profile::$enabled = false;
    $check( array(), array( 'oauth_environment_not_allowed' ), 'unenrolled environment remains blocked' );
    MAD4B_SCP_Site_Profile::$enabled = true;
    if ( 'production' === $environment ) $check( array( 'production_approved' => false ), array( 'oauth_environment_not_allowed' ), 'production policy unchanged' );
}
echo "OAuth subject readiness continuity: 57 cases PASS\n";
