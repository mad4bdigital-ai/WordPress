<?php
declare( strict_types=1 );

/**
 * Hermetic native dependency review fixture for PR #1353:
 * mad4b-web-enrichment-fetcher-v1.php (11 dependency-classified callables).
 */

define( 'ABSPATH', __DIR__ . '/' );

$GLOBALS['__ndc_options'] = array();
$GLOBALS['__ndc_caps']    = array();
$GLOBALS['__ndc_logged']  = false;

function wp_parse_url( string $url, int $component = -1 ) { return parse_url( $url, $component ); }
function get_option( string $key, $default = false ) {
	return array_key_exists( $key, $GLOBALS['__ndc_options'] ) ? $GLOBALS['__ndc_options'][ $key ] : $default;
}
function update_option( string $key, $value, $autoload = null ): bool {
	$GLOBALS['__ndc_options'][ $key ] = $value;
	return true;
}
function add_action( string $hook, $cb, int $prio = 10, int $args = 1 ): bool { return true; }
function add_filter( string $hook, $cb, int $prio = 10, int $args = 1 ): bool { return true; }
function apply_filters( string $hook, $value, ...$args ) { return $value; }
function do_action( string $hook, ...$args ): void {}
function is_user_logged_in(): bool { return (bool) $GLOBALS['__ndc_logged']; }
function current_user_can( string $cap ): bool { return ! empty( $GLOBALS['__ndc_caps'][ $cap ] ); }
function sanitize_text_field( string $s ): string { return trim( strip_tags( $s ) ); }
function esc_url_raw( string $s ): string { return filter_var( $s, FILTER_SANITIZE_URL ) ?: ''; }
function get_post_meta( int $pid, string $key = '', bool $single = false ) { return $single ? '' : array(); }
function update_post_meta( int $pid, string $key, $val ) { return true; }
function delete_post_meta( int $pid, string $key ): bool { return true; }
function get_post( int $pid = 0 ) { return $pid > 0 ? (object) array( 'ID' => $pid, 'post_type' => 'properties', 'post_status' => 'publish' ) : null; }
function get_post_type( int $pid = 0 ): string { return ''; }
function get_the_title( int $pid = 0 ): string { return ''; }
function register_rest_route( string $ns, string $route, array $args = array() ): bool { return true; }
function wp_next_scheduled( string $hook, array $args = array() ): bool { return false; }
function wp_schedule_event( int $ts, string $rec, string $hook, array $args = array() ): bool { return true; }
function wp_doing_cron(): bool { return false; }
function is_wp_error( $thing ): bool { return false; }
function absint( $v ): int { return abs( (int) $v ); }
if ( ! class_exists( 'WP_CLI', false ) ) {
	class WP_CLI {
		public static function add_command( string $name, $cb, array $args = array() ): void {}
		public static function log( string $msg ): void {}
		public static function success( string $msg ): void {}
		public static function error( string $msg ): void { throw new RuntimeException( $msg ); }
	}
}

require_once dirname( __DIR__ ) . '/modules/commerce/native-package-commercial/mad4b-web-enrichment-fetcher-v1.php';

function assert_true( bool $cond, string $msg ): void {
	if ( ! $cond ) {
		fwrite( STDERR, "FAIL: {$msg}\n" );
		exit( 1 );
	}
}

// 1. SSRF URL guard checks.
$is_safe = new ReflectionMethod( MAD4B_Web_Enrichment_Fetcher_V1::class, 'is_safe_url' );
if ( PHP_VERSION_ID < 80100 ) { $is_safe->setAccessible( true ); }

assert_true( $is_safe->invoke( null, 'https://example.com/hotel' ) === true, 'public HTTPS URL must be allowed' );
assert_true( $is_safe->invoke( null, 'http://127.0.0.1/secret' ) === false, 'loopback IPv4 must be blocked' );
assert_true( $is_safe->invoke( null, 'http://169.254.169.254/latest/meta-data/' ) === false, 'metadata link-local IP must be blocked' );
assert_true( $is_safe->invoke( null, 'http://10.0.0.5/internal' ) === false, 'RFC1918 private IP must be blocked' );
assert_true( $is_safe->invoke( null, 'http://localhost/admin' ) === false, 'localhost must be blocked' );
assert_true( $is_safe->invoke( null, 'https://service.local/api' ) === false, '.local host must be blocked' );
assert_true( $is_safe->invoke( null, 'file:///etc/passwd' ) === false, 'file scheme must be blocked' );
assert_true( $is_safe->invoke( null, 'ftp://example.com/file' ) === false, 'ftp scheme must be blocked' );

// 2. Direct price field map contract.
$map = MAD4B_Web_Enrichment_Fetcher_V1::direct_price_field_map();
assert_true( is_array( $map ) && ! empty( $map ), 'direct_price_field_map must return non-empty array' );

// 3. Live field resolvers contract.
$resolvers = MAD4B_Web_Enrichment_Fetcher_V1::live_field_resolvers();
assert_true( is_array( $resolvers ) && isset( $resolvers['amenities'], $resolvers['direct_cost'] ), 'live_field_resolvers must expose core resolvers' );
assert_true( is_callable( $resolvers['amenities'] ), 'amenities resolver must be callable' );

// 4. Fail-closed source override on unsafe URL.
$res = MAD4B_Web_Enrichment_Fetcher_V1::set_direct_price_source_override( 100, 'http://127.0.0.1/evil' );
assert_true( is_array( $res ) && empty( $res['ok'] ), 'unsafe override URL must fail closed' );

echo "PASS: pr1353-web-enrichment-fetcher-ndc-hermetic\n";
