<?php
declare( strict_types=1 );

/**
 * Hermetic native dependency review fixture for PR #1353:
 * - class-mad4b-scp-dynamic-enrichment-gate-policies.php (10 callables)
 * - class-mad4b-scp-dynamic-enrichment-rules.php (6 callables)
 */

define( 'ABSPATH', __DIR__ . '/' );

$GLOBALS['__ndc_options'] = array();
class FakeWpdb {
	public string $prefix = 'wp_';
	public string $options = 'wp_options';
	public function prepare( string $q, ...$a ): string { return $q; }
	public function get_var( string $q ) { return 'https://example.invalid'; }
}
$GLOBALS['wpdb'] = new FakeWpdb();


function get_option( string $key, $default = false ) {
	return array_key_exists( $key, $GLOBALS['__ndc_options'] ) ? $GLOBALS['__ndc_options'][ $key ] : $default;
}
function update_option( string $key, $value, $autoload = null ): bool {
	$GLOBALS['__ndc_options'][ $key ] = $value;
	return true;
}
function delete_option( string $key ): bool {
	unset( $GLOBALS['__ndc_options'][ $key ] );
	return true;
}
function add_action( string $hook, $cb, int $prio = 10, int $args = 1 ): bool { return true; }
function add_filter( string $hook, $cb, int $prio = 10, int $args = 1 ): bool { return true; }
function apply_filters( string $hook, $value, ...$args ) { return $value; }
function do_action( string $hook, ...$args ): void {}
function is_user_logged_in(): bool { return false; }
function current_user_can( string $cap ): bool { return false; }
function sanitize_key( string $s ): string { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $s ) ); }
function sanitize_text_field( string $s ): string { return trim( strip_tags( $s ) ); }
function home_url( string $p = '' ): string { return 'https://example.invalid' . $p; }
function site_url( string $p = '' ): string { return 'https://example.invalid' . $p; }
function wp_parse_url( string $url, int $component = -1 ) { return parse_url( $url, $component ); }
function wp_generate_uuid4(): string { return '11111111-2222-4333-8444-555555555555'; }
function wp_json_encode( $data, int $flags = 0 ) { return json_encode( $data, $flags ); }
function register_rest_route( string $ns, string $route, array $args = array() ): bool { return true; }
function is_wp_error( $thing ): bool { return false; }
function absint( $v ): int { return abs( (int) $v ); }

require_once dirname( __DIR__ ) . '/includes/class-mad4b-scp-dynamic-enrichment-gate-policies.php';
require_once dirname( __DIR__ ) . '/includes/class-mad4b-scp-dynamic-enrichment-rules.php';

function assert_true( bool $cond, string $msg ): void {
	if ( ! $cond ) {
		fwrite( STDERR, "FAIL: {$msg}\n" );
		exit( 1 );
	}
}

// 1. Gate policies default blocked commercial fields invariant.
assert_true( in_array( 'supplier_cost', MAD4B_SCP_Dynamic_Enrichment_Gate_Policies::DEFAULT_BLOCKED, true ), 'supplier_cost must be blocked by default' );
assert_true( in_array( 'markup', MAD4B_SCP_Dynamic_Enrichment_Gate_Policies::DEFAULT_BLOCKED, true ), 'markup must be blocked by default' );
assert_true( in_array( 'fx_rate', MAD4B_SCP_Dynamic_Enrichment_Gate_Policies::DEFAULT_BLOCKED, true ), 'fx_rate must be blocked by default' );

$policies = MAD4B_SCP_Dynamic_Enrichment_Gate_Policies::get_policies();
assert_true( is_array( $policies ), 'get_policies must return array' );

$tracks = MAD4B_SCP_Dynamic_Enrichment_Gate_Policies::get_quality_tracks();
assert_true( is_array( $tracks ), 'get_quality_tracks must return array' );

$aliases = MAD4B_SCP_Dynamic_Enrichment_Gate_Policies::get_field_aliases();
assert_true( is_array( $aliases ), 'get_field_aliases must return array' );

$reset = MAD4B_SCP_Dynamic_Enrichment_Gate_Policies::reset_policies();
assert_true( is_array( $reset ), 'reset_policies must return array' );

// 2. Enrichment rules pure/option surface invariants.
$rules = MAD4B_SCP_Dynamic_Enrichment_Rules::get_rules();
assert_true( is_array( $rules ), 'get_rules must return array' );

$uuid = MAD4B_SCP_Dynamic_Enrichment_Rules::site_uuid();
assert_true( is_string( $uuid ) && strlen( $uuid ) >= 8, 'site_uuid must return non-empty identifier' );
assert_true( MAD4B_SCP_Dynamic_Enrichment_Rules::site_uuid() === $uuid, 'site_uuid must be stable once persisted' );

echo "PASS: pr1353-dynamic-enrichment-policies-rules-ndc-hermetic\n";
