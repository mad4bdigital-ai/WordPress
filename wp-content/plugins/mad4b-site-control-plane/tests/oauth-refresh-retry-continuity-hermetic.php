<?php
/** Offline regression: synthetic clients, in-memory ledger, no real WordPress or signing key. */
define( 'ABSPATH', __DIR__ . '/' );
define( 'MAD4B_MCP_LOCAL_OAUTH_PRIVATE_KEY_PATH', 'deliberately-invalid-relative-fixture-path' );
define( 'MAD4B_MCP_LOCAL_OAUTH_CLIENTS', array(
    'fixture-client' => array( 'redirect_uris' => array( 'https://client.example.invalid/callback' ) ),
    'foreign-client' => array( 'redirect_uris' => array( 'https://foreign.example.invalid/callback' ) ),
) );
define( 'MAD4B_MCP_OAUTH_ALLOWED_SUBJECTS', array( 'user:7' ) );
class WP_Error {
    private $message;
    function __construct( $code, $message ) { $this->message = $message; }
    function get_error_message() { return $this->message; }
}
function is_wp_error( $x ) { return $x instanceof WP_Error; }
function sanitize_key( $x ) { return strtolower( preg_replace( '/[^a-zA-Z0-9_-]/', '', $x ) ); }
function sanitize_text_field( $x ) { return (string) $x; }
function wp_parse_url( $x ) { return parse_url( $x ); }
function untrailingslashit( $x ) { return rtrim( $x, '/\\' ); }
function rest_url( $x ) { return 'https://site.example.invalid/wp-json/' . $x; }
function get_userdata( $id ) { return 7 === $id ? (object) array( 'ID' => $id ) : false; }
function user_can( $user, $capability ) { return $GLOBALS['subject_allowed']; }
function nocache_headers() {}
class FixtureHttpStatus extends RuntimeException {}
function status_header( $status ) { throw new FixtureHttpStatus( '', $status ); }
final class MAD4B_SCP_Site_Profile {
    static function origin_enrolled() { return true; }
    static function site_uuid() { return '12345678-1234-4234-8234-123456789abc'; }
}
final class MAD4B_SCP_Local_OAuth_Store {
    public static $row;
    public static $events = array();
    static function get_refresh_token( $hash ) { return self::$row; }
    static function revoke_family( $id, $at ) { self::$events[] = 'revoke'; return 1; }
    static function rotate_refresh_token( $id, $at, $hash ) { self::$events[] = 'rotate'; return true; }
    static function insert_refresh_token( $row ) { self::$events[] = 'insert'; return true; }
}
require_once dirname( __DIR__ ) . '/includes/class-mad4b-scp-local-oauth-server.php';
$exchange = new ReflectionMethod( 'MAD4B_SCP_Local_OAuth_Server', 'exchange_refresh_token' );
$exchange->setAccessible( true );
$resource = MAD4B_SCP_Local_OAuth_Server::resource_identifier();
$row = array( 'id' => 1, 'family_id' => 'fixture-family', 'client_id' => 'fixture-client',
    'site_uuid' => MAD4B_SCP_Site_Profile::site_uuid(), 'wp_user_id' => 7,
    'resource' => $resource, 'scope' => 'mad4b:read offline_access',
    'used_at' => null, 'revoked_at' => null, 'expires_at' => gmdate( 'Y-m-d H:i:s', time() + 600 ) );
$params = array( 'refresh_token' => 'synthetic-fixture-token', 'client_id' => 'fixture-client', 'resource' => $resource );
$run = static function ( $label, $changes, $request, $allowed, $status, $events ) use ( $exchange, $row, $params ) {
    MAD4B_SCP_Local_OAuth_Store::$row = array_replace( $row, $changes );
    MAD4B_SCP_Local_OAuth_Store::$events = array();
    $GLOBALS['subject_allowed'] = $allowed;
    try {
        $exchange->invoke( null, array_replace( $params, $request ) );
        throw new RuntimeException( 'No terminal HTTP status' );
    } catch ( FixtureHttpStatus $error ) {
        if ( $status !== $error->getCode() || $events !== MAD4B_SCP_Local_OAuth_Store::$events ) {
            throw new RuntimeException( $label . ': unexpected status or ledger mutation' );
        }
    }
};
$run( 'temporary signing failure preserves grant', array(), array(), true, 500, array() );
$run( 'same grant remains retryable after signing failure', array(), array(), true, 500, array() );
$run( 'foreign client cannot revoke on replay', array( 'used_at' => 'used' ), array( 'client_id' => 'foreign-client' ), true, 400, array() );
$run( 'wrong resource cannot revoke on replay', array( 'used_at' => 'used' ), array( 'resource' => 'https://foreign.example.invalid/resource' ), true, 400, array() );
$run( 'bound replay still revokes', array( 'used_at' => 'used' ), array(), true, 400, array( 'revoke' ) );
$run( 'revoked token cannot rotate', array( 'revoked_at' => 'revoked' ), array(), true, 400, array() );
$run( 'expired token cannot rotate', array( 'expires_at' => '2000-01-01 00:00:00' ), array(), true, 400, array() );
$run( 'lost user permission cannot rotate', array(), array(), false, 403, array() );
$run( 'invalid scope cannot rotate', array( 'scope' => 'unsupported' ), array(), true, 500, array() );
$run( 'old site identity still revokes', array( 'site_uuid' => 'foreign' ), array(), true, 400, array( 'revoke' ) );
echo "OAuth refresh retry continuity: 10 cases PASS\n";
