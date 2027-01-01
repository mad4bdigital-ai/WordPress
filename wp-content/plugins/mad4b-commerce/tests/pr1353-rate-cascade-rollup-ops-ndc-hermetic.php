<?php
declare( strict_types=1 );

/**
 * Hermetic native dependency review fixture for PR #1353:
 * - mad4b-reactive-rate-cascade-v1.php (9 callables)
 * - mad4b-component-rollup-mode-v1.php (7 callables)
 * - mad4b-cruise-rate-generator-ops-v1.php (6 callables)
 */

define( 'ABSPATH', __DIR__ . '/' );

$GLOBALS['__ndc_options'] = array();
class FakeWpdb {
	public string $prefix = 'wp_';
	public string $options = 'wp_options';
	public function prepare( string $q, ...$a ): string { return $q; }
	public function get_var( string $q ) { return null; }
	public function get_results( string $q, $output = 'ARRAY_A' ): array { return array(); }
	public function get_col( string $q ): array { return array(); }
}
$GLOBALS['wpdb'] = new FakeWpdb();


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
function is_user_logged_in(): bool { return false; }
function current_user_can( string $cap ): bool { return false; }
function register_rest_route( string $ns, string $route, array $args = array() ): bool { return true; }
function wp_next_scheduled( string $hook, array $args = array() ): bool { return false; }
function wp_schedule_event( int $ts, string $rec, string $hook, array $args = array() ): bool { return true; }
function wp_doing_cron(): bool { return false; }
function wp_doing_ajax(): bool { return false; }
function is_admin(): bool { return false; }
function is_wp_error( $thing ): bool { return false; }
function absint( $v ): int { return abs( (int) $v ); }
function sanitize_key( string $s ): string { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $s ) ); }
function sanitize_text_field( string $s ): string { return trim( strip_tags( $s ) ); }
function wp_json_encode( $data, int $flags = 0 ) { return json_encode( $data, $flags ); }
function current_time( string $type, int $gmt = 0 ): string { return '2027-01-01 00:00:00'; }
function get_post_meta( int $pid, string $key = '', bool $single = false ) { return $single ? '' : array(); }
function update_post_meta( int $pid, string $key, $val ) { return true; }
if ( ! class_exists( 'WP_CLI', false ) ) {
	class WP_CLI {
		public static function add_command( string $name, $cb, array $args = array() ): void {}
		public static function log( string $msg ): void {}
		public static function success( string $msg ): void {}
		public static function error( string $msg ): void { throw new RuntimeException( $msg ); }
	}
}

require_once dirname( __DIR__ ) . '/modules/commerce/native-package-commercial/mad4b-reactive-rate-cascade-v1.php';
require_once dirname( __DIR__ ) . '/modules/commerce/native-package-commercial/mad4b-component-rollup-mode-v1.php';
require_once dirname( __DIR__ ) . '/modules/commerce/native-package-commercial/mad4b-cruise-rate-generator-ops-v1.php';

function assert_true( bool $cond, string $msg ): void {
	if ( ! $cond ) {
		fwrite( STDERR, "FAIL: {$msg}\n" );
		exit( 1 );
	}
}

// 1. Reactive rate cascade invariants.
assert_true( MAD4B_Reactive_Rate_Cascade_V1::MAX_QUEUE === 500, 'queue bound must remain 500' );
$bf = MAD4B_Reactive_Rate_Cascade_V1::bitflows_bridge_status();
assert_true( is_array( $bf ), 'bitflows_bridge_status must return array' );

// 2. Component rollup mode invariants.
$def = MAD4B_Component_Rollup_Mode_V1::default_config();
assert_true( is_array( $def ) && ! empty( $def ), 'rollup default_config must return non-empty array' );

// 3. Cruise rate generator ops invariants.
assert_true( MAD4B_Cruise_Rate_Generator_Ops_V1::REST_NS === 'mad4b-pricing/v1', 'REST_NS must stay mad4b-pricing/v1' );
$empty_rows = MAD4B_Cruise_Rate_Generator_Ops_V1::build_rows( array(), 'essential' );
assert_true( is_array( $empty_rows ) && $empty_rows === array(), 'empty dimensions must produce zero rows' );

echo "PASS: pr1353-rate-cascade-rollup-ops-ndc-hermetic\n";
