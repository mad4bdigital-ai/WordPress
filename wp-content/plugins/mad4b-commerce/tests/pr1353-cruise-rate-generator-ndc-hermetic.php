<?php
declare( strict_types=1 );

/**
 * Hermetic native dependency review fixture for PR #1353:
 * mad4b-cruise-rate-generator-v1.php (23 dependency-classified callables).
 */

define( 'ABSPATH', __DIR__ . '/' );

$GLOBALS['__ndc_options'] = array();
$GLOBALS['__ndc_actions'] = array();
$GLOBALS['__ndc_filters'] = array();

function get_option( string $key, $default = false ) {
	return array_key_exists( $key, $GLOBALS['__ndc_options'] ) ? $GLOBALS['__ndc_options'][ $key ] : $default;
}
function update_option( string $key, $value, $autoload = null ): bool {
	$GLOBALS['__ndc_options'][ $key ] = $value;
	return true;
}
function add_action( string $hook, $cb, int $prio = 10, int $args = 1 ): bool {
	$GLOBALS['__ndc_actions'][] = $hook;
	return true;
}
function add_filter( string $hook, $cb, int $prio = 10, int $args = 1 ): bool {
	$GLOBALS['__ndc_filters'][] = $hook;
	return true;
}
function apply_filters( string $hook, $value, ...$args ) {
	return $value;
}
function do_action( string $hook, ...$args ): void {}
function wp_next_scheduled( string $hook, array $args = array() ): bool { return false; }
function wp_schedule_event( int $ts, string $rec, string $hook, array $args = array() ): bool { return true; }
function wp_doing_cron(): bool { return false; }
function wp_doing_ajax(): bool { return false; }
function is_admin(): bool { return false; }
function is_user_logged_in(): bool { return false; }
function current_user_can( string $cap ): bool { return false; }
function register_rest_route( string $ns, string $route, array $args = array() ): bool { return true; }
function sanitize_text_field( string $s ): string { return trim( strip_tags( $s ) ); }
function sanitize_key( string $s ): string { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $s ) ); }
function sanitize_title( string $s ): string { return trim( preg_replace( '/[^a-z0-9]+/', '-', strtolower( $s ) ), '-' ); }
function wp_strip_all_tags( string $s ): string { return trim( strip_tags( $s ) ); }
function wp_json_encode( $data, int $flags = 0 ) { return json_encode( $data, $flags ); }
function absint( $v ): int { return abs( (int) $v ); }
function trailingslashit( string $s ): string { return rtrim( $s, '/\\' ) . '/'; }
function get_post_type( int $pid = 0 ) { return ''; }
function get_post_status( int $pid = 0 ) { return ''; }
function get_post_meta( int $pid, string $key = '', bool $single = false ) { return $single ? '' : array(); }
function update_post_meta( int $pid, string $key, $val ) { return true; }
function get_term_meta( int $tid, string $key = '', bool $single = false ) { return $single ? '' : array(); }
function update_term_meta( int $tid, string $key, $val ) { return true; }
function get_the_title( int $pid = 0 ): string { return ''; }
function get_terms( $args = array() ): array { return array(); }
function wp_get_post_terms( int $pid, string $tax, array $args = array() ): array { return array(); }
function is_wp_error( $thing ): bool { return false; }
function has_term( $term, string $tax, int $post = 0 ): bool { return false; }
if ( ! class_exists( 'WP_CLI', false ) ) {
	class WP_CLI {
		public static function add_command( string $name, $cb, array $args = array() ): void {}
		public static function log( string $msg ): void {}
		public static function success( string $msg ): void {}
		public static function error( string $msg ): void { throw new RuntimeException( $msg ); }
	}
}

require_once dirname( __DIR__ ) . '/modules/commerce/native-package-commercial/mad4b-cruise-rate-generator-v1.php';

function assert_true( bool $cond, string $msg ): void {
	if ( ! $cond ) {
		fwrite( STDERR, "FAIL: {$msg}\n" );
		exit( 1 );
	}
}

// 1. Default config invariants.
$cfg = MAD4B_Cruise_Rate_Generator_V1::config();
assert_true( is_array( $cfg ) && $cfg['enabled'] === true, 'cruise config enabled default must be true' );
assert_true( $cfg['currency'] === 'USD', 'cruise config currency default must be USD' );
assert_true( $cfg['strict_assigned_dimensions_only'] === true, 'strict_assigned_dimensions_only must fail closed to true' );
assert_true( $cfg['allow_default_season_fallback'] === false, 'allow_default_season_fallback must default to false' );
assert_true( count( $cfg['seasons'] ) === 2, 'default config must define summer/winter seasons' );

// 2. Dynamic markup override via mad4b_dynamic_dimension_markup_v1.
$GLOBALS['__ndc_options']['mad4b_dynamic_dimension_markup_v1'] = array(
	'type_rules' => array(
		array( 'term_id' => 193, 'enabled' => true, 'factor_percent' => 125.0 ),
	),
);
$cfg2 = MAD4B_Cruise_Rate_Generator_V1::config();
assert_true( abs( $cfg2['markup_factor'] - 1.25 ) < 0.0001, 'enabled type rule must override markup_factor' );

// 3. Vessel name normalization.
$norm = MAD4B_Cruise_Parity_Self_Upgrade_V1::normalize_vessel_name( 'M/S Royal Beau Rivage Nile Cruise' );
assert_true( is_string( $norm ) && $norm !== '' && strpos( $norm, 'royal' ) !== false, 'normalize_vessel_name must preserve core name' );

// 4. Guide markup policy pure math.
$applied = MAD4B_Guide_Markup_Policy_V1::apply( 100.0, 'target_margin_percent', 20.0 );
assert_true( is_array( $applied ), 'guide markup apply must return array' );
assert_true( isset( $applied['sell_amount'] ) && abs( (float) $applied['sell_amount'] - 125.0 ) < 0.01, 'positive margin must increase price' );

// 5. Optional extras defaults.
if ( class_exists( 'MAD4B_Cruise_Default_Optional_Extras_V1', false ) ) {
	$ecfg = MAD4B_Cruise_Default_Optional_Extras_V1::get_config();
	assert_true( is_array( $ecfg ), 'optional extras get_config must return array' );
}

// 6. All classes declared cleanly without executing DB writes at load time.
assert_true( class_exists( 'MAD4B_Cruise_Rate_Generator_V1', false ), 'generator class must exist' );
assert_true( class_exists( 'MAD4B_Cruise_Parity_Self_Upgrade_V1', false ), 'parity class must exist' );
assert_true( class_exists( 'MAD4B_Guide_Markup_Policy_V1', false ), 'guide markup class must exist' );
assert_true( class_exists( 'MAD4B_Itinerary_Guide_Integrity_Gate_V1', false ), 'itinerary gate class must exist' );

echo "PASS: pr1353-cruise-rate-generator-ndc-hermetic\n";
