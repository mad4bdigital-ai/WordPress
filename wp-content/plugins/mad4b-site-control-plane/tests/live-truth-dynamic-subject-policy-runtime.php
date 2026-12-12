<?php
/**
 * Hermetic runtime regression for MAD4B_SCP_Live_Truth::current_authority_status()
 * under delegated dynamic_subject_policy() mode.
 */
define( 'ABSPATH', __DIR__ . '/' );
define( 'ARRAY_A', 'ARRAY_A' );
define( 'MAD4B_MCP_MUTATION_ENABLED', true );

function sanitize_key( $value ) { return strtolower( preg_replace( '/[^a-z0-9_\-]/', '', (string) $value ) ); }
function absint( $value ) { return abs( (int) $value ); }
function untrailingslashit( $value ) { return rtrim( (string) $value, '/\\' ); }
function home_url( $path = '/' ) { return 'https://staging.example.test' . $path; }
function wp_parse_url( $url ) { return parse_url( $url ); }
function wp_json_encode( $data, $options = 0 ) { return json_encode( $data, $options ); }
function is_wp_error( $thing ) { return $thing instanceof WP_Error; }
function get_userdata( $id ) { return ( 1 === (int) $id ) ? (object) array( 'ID' => 1 ) : false; }
function user_can( $user, $cap ) { return is_object( $user ) && 1 === (int) $user->ID && 'manage_options' === $cap; }

class WP_Error {
	private $code;
	public function __construct( $code ) { $this->code = $code; }
	public function get_error_code() { return $this->code; }
}

final class MAD4B_SCP_Environment { public static function effective() { return 'staging'; } }
final class MAD4B_SCP_Site_Profile {
	public static $oauth_users = array( 1 );
	public static function current_environment() { return 'staging'; }
	public static function current_origin() { return 'https://staging.example.test'; }
	public static function configured() { return true; }
	public static function origin_enrolled() { return true; }
	public static function site_urls_match_enrollment() { return true; }
	public static function write_enabled() { return true; }
	public static function site_uuid() { return '11111111-1111-4111-8111-111111111111'; }
	public static function revision() { return 1; }
	public static function profile_digest() { return str_repeat( 'a', 64 ); }
	public static function agent_slug() { return 'chatgpt-governed-write'; }
	public static function oauth_user_ids() { return self::$oauth_users; }
}
final class MAD4B_SCP_Schema {
	public static function is_ready() { return true; }
	public static function tables() { return array( 'agents' => 'wp_mad4b_agents' ); }
}
final class MAD4B_SCP_Audit {
	public static function storage_status() { return array( 'ready' => true ); }
}
final class MAD4B_SCP_Local_OAuth_Server {
	public static function issuer() { return 'https://staging.example.test/wp-json/mad4b-oauth/v1'; }
}
final class MAD4B_SCP_Staging_OAuth_Autoconfig {
	public static $dynamic = true;
	public static $oauth_user_ids = array();
	public static $owner = 0;
	public static function dynamic_subject_policy() { return self::$dynamic; }
	public static function status() {
		return array(
			'configured' => true,
			'oauth_user_ids' => self::$oauth_user_ids,
			'primary_owner_user_id' => self::$owner,
			'wp_user_id' => self::$owner,
		);
	}
}
final class MAD4B_SCP_Agent_Registry {
	public static function resolve_agent( array $ctx ) {
		$expected = hash( 'sha256', 'oauth' . "\0" . MAD4B_SCP_Local_OAuth_Server::issuer() . "\0" . 'user:1' );
		if ( hash_equals( $expected, (string) ( $ctx['subject_fingerprint'] ?? '' ) ) ) {
			return array( 'id' => 7, 'slug' => 'chatgpt-governed-write', 'status' => 'enabled', 'environment' => 'staging', 'wp_user_id' => 1 );
		}
		return new WP_Error( 'oauth_subject_unbound' );
	}
	public static function counts() { return array( 'grants' => 1, 'wildcard_grants' => 0 ); }
}
final class MAD4B_SCP_Staging_Write_Authority {
	const CONTRACT = 'mad4b.governed-write-authority.v2';
	const CANDIDATE_BOOTSTRAP_ABILITY = 'mad4b/acceptance-target-provision';
	public static function eligible() { return true; }
	public static function is_exact_delegated_oauth_agent( $bound, $user_id ) { return false; }
	public static $tools = array( 'mad4b/content-update-post' );
	public static function write_tools() { return self::$tools; }
	public static function reconciliation_plan() {
		return array(
			'current_ready' => true,
			'exact_grants_existing' => 1,
			'current_readiness_blockers' => array(),
			'global_registry_wildcard_grants' => 0,
		);
	}
	public static function status() {
		return array(
			'ready' => true,
			'blocker' => '',
			'state' => 'ready',
			'write_tool_count' => 1,
			'write_inventory_fingerprint' => hash( 'sha256', '["mad4b/content-update-post"]' ),
		);
	}
	public static function candidate_binding_status() { return array( 'required' => false, 'match' => true ); }
	public static function candidate_bootstrap_status( $ability ) { return array( 'policy_available' => false ); }
	public static function approval_policy_projection( $exc = false ) {
		return array(
			'all_remote_writes_require_exact_approval' => true,
			'normal_remote_writes_require_exact_approval' => true,
			'remote_write_approval_policy' => 'exact_approval_required',
			'remote_write_approval_exceptions' => array(),
		);
	}
}
final class MAD4B_SCP_Servers {
	public static $providers = array( 'mad4b/content-update-post' => 'core' );
	public static $scalar = array( 'mad4b/content-update-post' => 'core' );
	public static $bulk_calls = 0;
	public static $scalar_calls = 0;
	public static function live_write_provider_snapshot() { ++self::$bulk_calls; return self::$providers; }
	public static function provider_for_ability( $server, $ability ) { ++self::$scalar_calls; return self::$scalar[ $ability ] ?? null; }
	public static function blocked_write_tools() { return array(); }
}
final class MAD4B_SCP_Write_Catalog {
	public static function write_abilities() { return array( 'mad4b/content-update-post' ); }
}

class FixtureLiveTruthDB {
	public function prepare( $sql, ...$args ) { return $sql; }
	public function get_row( $sql, $mode ) {
		return array(
			'id' => 7,
			'public_id' => '22222222-2222-4222-8222-222222222222',
			'slug' => 'chatgpt-governed-write',
			'status' => 'enabled',
			'environment' => 'staging',
			'wp_user_id' => 1,
		);
	}
}
$wpdb = new FixtureLiveTruthDB();

require dirname( __DIR__ ) . '/includes/class-mad4b-scp-live-truth.php';

function assert_check( $ok, $label ) {
	if ( ! $ok ) {
		fwrite( STDERR, "FAIL: {$label}\n" );
		exit( 1 );
	}
}

// 1. Dynamic subject policy with enrolled Site Profile user resolves cleanly.
$status = MAD4B_SCP_Live_Truth::current_authority_status();
assert_check( ! in_array( 'oauth_subject_unavailable', $status['blockers'], true ), 'dynamic subject policy should not fail oauth_subject_unavailable when Site Profile has enrolled user' );
assert_check( ! in_array( 'oauth_subject_binding_incomplete', $status['blockers'], true ), 'enrolled user subject binding should resolve' );
assert_check( array( 1 ) === $status['oauth_user_ids'], 'enrolled oauth_user_ids should be surfaced from Site Profile fallback' );

// 2. Dynamic subject policy with empty Site Profile users MUST still fail closed.
MAD4B_SCP_Site_Profile::$oauth_users = array();
$empty_profile = MAD4B_SCP_Live_Truth::current_authority_status();
assert_check( in_array( 'oauth_subject_unavailable', $empty_profile['blockers'], true ), 'empty Site Profile users must still fail closed with oauth_subject_unavailable' );

// 3. Non-dynamic static mode with empty OAuth status users MUST NOT silently pull Site Profile users.
MAD4B_SCP_Site_Profile::$oauth_users = array( 1 );
MAD4B_SCP_Staging_OAuth_Autoconfig::$dynamic = false;
$static_empty = MAD4B_SCP_Live_Truth::current_authority_status();
assert_check( in_array( 'oauth_subject_unavailable', $static_empty['blockers'], true ), 'static mode with empty OAuth users must fail closed' );

// The exact fingerprint remains the same as the old scalar resolver.
$identity = new ReflectionMethod( 'MAD4B_SCP_Live_Truth', 'inventory_identity' );
if ( PHP_VERSION_ID < 80100 ) $identity->setAccessible( true );
MAD4B_SCP_Servers::$bulk_calls = MAD4B_SCP_Servers::$scalar_calls = 0;
$first = $identity->invoke( null );
$expected = hash( 'sha256', wp_json_encode( array( array( 'ability' => 'mad4b/content-update-post', 'provider' => 'core' ) ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
assert_check( $expected === $first['write_inventory_fingerprint'], 'bulk observation preserves exact fingerprint' );
assert_check( 1 === MAD4B_SCP_Servers::$bulk_calls && 0 === MAD4B_SCP_Servers::$scalar_calls, 'one bulk lookup and no per-tool lookup' );
MAD4B_SCP_Servers::$providers = array();
MAD4B_SCP_Servers::$scalar = array( 'mad4b/content-update-post' => 'replacement' );
$second = $identity->invoke( null );
$expected = hash( 'sha256', wp_json_encode( array( array( 'ability' => 'mad4b/content-update-post', 'provider' => 'replacement' ) ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
assert_check( $expected === $second['write_inventory_fingerprint'], 'missing snapshot entry falls back to current scalar resolver' );
assert_check( 2 === MAD4B_SCP_Servers::$bulk_calls && 1 === MAD4B_SCP_Servers::$scalar_calls, 'second observation is fresh and resolves missing entry' );
// Scale the same invariant to a larger catalog; verify the complete sorted digest.
$rows = array();
MAD4B_SCP_Staging_Write_Authority::$tools = array();
MAD4B_SCP_Servers::$providers = array();
MAD4B_SCP_Servers::$scalar = array();
for ( $i = 0; $i < 100; ++$i ) {
	$name = sprintf( 'mad4b/fixture-%03d', $i );
	MAD4B_SCP_Staging_Write_Authority::$tools[] = $name;
	MAD4B_SCP_Servers::$providers[ $name ] = 'fixture-provider';
	$rows[] = array( 'ability' => $name, 'provider' => 'fixture-provider' );
}
MAD4B_SCP_Servers::$bulk_calls = MAD4B_SCP_Servers::$scalar_calls = 0;
$scaled = $identity->invoke( null );
assert_check( 100 === $scaled['write_tool_count'], 'complete 100-tool inventory preserved' );
assert_check( hash( 'sha256', wp_json_encode( $rows, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) ) === $scaled['write_inventory_fingerprint'], 'complete sorted inventory fingerprint preserved' );
assert_check( 1 === MAD4B_SCP_Servers::$bulk_calls && 0 === MAD4B_SCP_Servers::$scalar_calls, '100 tools require one bulk lookup, no scalar lookup' );
echo "LIVE_TRUTH_DYNAMIC_SUBJECT_POLICY: PASS (3 cases)\n";
echo "LIVE_TRUTH_BULK_PROVIDER_OBSERVATION: PASS\n";
