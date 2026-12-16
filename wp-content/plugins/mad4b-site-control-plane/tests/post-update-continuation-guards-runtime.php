<?php
define( 'ABSPATH', __DIR__ . '/' );
class WP_Error { private $code; public function __construct( $code, $message = '', $data = null ) { $this->code = $code; } public function get_error_code() { return $this->code; } }
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function wp_json_encode( $value, $flags = 0 ) { return json_encode( $value, $flags ); }
function wp_salt( $purpose ) { return 'fixture-signing-key'; }
function sanitize_key( $value ) { return preg_replace( '/[^a-z0-9_-]/', '', strtolower( $value ) ); }
function absint( $value ) { return abs( (int) $value ); }
function untrailingslashit( $value ) { return rtrim( $value, '/' ); }
function wp_generate_uuid4() { return '11111111-2222-4333-8444-' . str_pad( (string) ++$GLOBALS['uuid'], 12, '0', STR_PAD_LEFT ); }
function maybe_serialize( $value ) { return serialize( $value ); }
function maybe_unserialize( $value ) { return unserialize( $value ); }
function wp_cache_delete( $key, $group ) {}
function add_option( $key, $value, $unused = '', $autoload = false ) { if ( isset( $GLOBALS['wpdb']->value ) ) return false; $GLOBALS['wpdb']->value = serialize( $value ); return true; }
function get_option( $key, $default = null ) { if ( 'mad4b_scp_staging_authority_baseline_v1' === $key ) return $GLOBALS['baseline_option'] ?? $default; return isset( $GLOBALS['wpdb']->value ) ? unserialize( $GLOBALS['wpdb']->value ) : $default; }
function update_option( $key, $value, $autoload = null ) { if ( 'mad4b_scp_staging_authority_baseline_v1' !== $key ) throw new RuntimeException( 'Unexpected observed-authority option write' ); $GLOBALS['baseline_option'] = $value; return true; }
function get_userdata( $id ) { return $id === 1 ? (object) array( 'ID' => 1 ) : false; }
function get_current_user_id() { return empty( $GLOBALS['self_owner'] ) ? 0 : 1; }
function current_user_can( $cap ) { return ! empty( $GLOBALS['self_owner'] ); }
function user_can( $user, $capability ) { return ! $GLOBALS['actor_revoked']; }
$GLOBALS['uuid'] = 0; $GLOBALS['actor_revoked'] = false;
class FixtureDB {
	public $options = 'wp_options'; public $value; public $reject_cas = false; public $in_transaction = false;
	public function prepare( $sql, ...$args ) { return array( $sql, $args ); }
	public function get_var( $prepared ) { return $this->value; }
	public function query( $prepared ) { if ( $this->reject_cas ) return 0; $args = $prepared[1]; if ( $this->value !== $args[2] ) return 0; $this->value = $args[0]; return 1; }
}
$GLOBALS['wpdb'] = new FixtureDB();
final class MAD4B_SCP_Connection_Identity_Resolver { public static $build_fingerprint = 'old'; public static function kernel() { return array( 'kernel_fingerprint' => 'stable-kernel', 'oauth' => array( 'issuer' => 'https://staging.example.com/oauth/mcp' ), 'resource' => array( 'url' => 'https://staging.example.com/wp-json/mcp/mad4b-chatgpt' ) ); } public static function fingerprint() { return self::$build_fingerprint; } }
final class MAD4B_SCP_Site_Profile {
	public static $environment = 'staging'; public static $revision = 2; public static $uuid = 'site';
	public static $environment_authoritative = true; public static $environment_mismatch = false;
	public static $origin_ok = true; public static $deployment_bound = true; public static $skills_enabled = true;
	public static function current_environment() { return self::$environment; }
	public static function environment_resolution() { return array( 'wordpress_environment' => self::$environment_mismatch ? 'production' : self::$environment, 'effective_environment' => self::$environment, 'profile_environment_authoritative' => self::$environment_authoritative, 'wordpress_profile_mismatch' => self::$environment_mismatch ); }
	public static function origin_enrolled() { return self::$origin_ok; }
	public static function site_urls_match_enrollment() { return true; }
	public static function write_enabled() { return true; }
	public static function skills_enabled() { return self::$skills_enabled; }
	public static function revision() { return self::$revision; }
	public static function profile_digest() { return str_repeat( 'a', 64 ); }
	public static function site_uuid() { return self::$uuid; }
	public static function current_origin() { return 'https://staging.example.com'; }
	public static function user_is_enrolled( $id ) { return $id === 1; }
	public static function status() { return array( 'site_uuid' => self::$uuid, 'profile_digest' => self::profile_digest(), 'canonical_origin' => self::current_origin(), 'authority_ready' => self::$environment_authoritative, 'deployment_binding_match' => self::$deployment_bound, 'skills_enabled' => self::$skills_enabled ); }
}
// The fixture returns existing exact grants from the authenticated Agent Registry.
final class MAD4B_SCP_Agent_Registry {
    public static function get_agent_by_public_id( $id ) { return 'agent' === $id ? array( 'id' => 7 ) : new WP_Error( 'missing_agent' ); }
    public static function grants_for_agent( $id ) {
        if ( 7 !== $id ) return array();
        return array(
            array( 'server_id' => 'mad4b-write', 'effect' => 'allow', 'environment' => 'staging', 'ability_name' => 'mad4b/test-write', 'provider' => 'core', 'resource_schema_version' => 'v1', 'resource_constraints' => ! empty( $GLOBALS['fixture_constrained'] ) ? '{"post_ids":[1]}' : '[]' ),
            array( 'server_id' => 'mad4b-write', 'effect' => 'allow', 'environment' => 'staging', 'ability_name' => 'mad4b/test-second-write', 'provider' => 'core', 'resource_schema_version' => 'v1', 'resource_constraints' => '[]' ),
        );
    }
}
final class MAD4B_SCP_WP_Native_Self_Approval { const APPLY = 'mad4b/wp-native-self-approve-install'; }
final class MAD4B_SCP_Authorization {
    public static function execution_callback_started( $ability ) {
        return $ability === MAD4B_SCP_WP_Native_Self_Approval::APPLY && ! empty( $GLOBALS['self_claim'] );
    }
}
final class MAD4B_SCP_OAuth_Resource_Bridge {
    const AUTHORITY_STEP_UP_SCOPE = 'mad4b:authority:step-up';
    public static function verified_bearer_active() { return ! empty( $GLOBALS['self_oauth'] ); }
    public static function verified_bearer_has_scope( $scope ) {
        return $scope === self::AUTHORITY_STEP_UP_SCOPE && ! empty( $GLOBALS['self_scope'] );
    }
    public static function verified_bearer_client_is( $client ) {
        return $client === MAD4B_SCP_Local_OAuth_Server::CHATGPT_CIMD_CLIENT_ID && ! empty( $GLOBALS['self_client'] );
    }
}
final class MAD4B_SCP_Local_OAuth_Server { const CHATGPT_CIMD_CLIENT_ID = 'mad4b-chatgpt'; }
final class MAD4B_SCP_Runtime_Maintenance_Lease { public static $lost = false; public static function refresh( $token, $owner ) { return self::$lost || $token !== 'lease' ? new WP_Error( 'lease_lost' ) : true; } }
final class MAD4B_SCP_Servers { public static function expected_server_ids() { return array( 'mad4b-chatgpt', 'mad4b-write' ); } }
final class MAD4B_SCP_MCP_Peer_Governance { public static $tools = 'stable'; public static function status() { return array( 'inventory_ready' => true, 'blockers' => array(), 'transport_inventory_fingerprint' => hash( 'sha256', self::$tools ), 'foreign_transport_inventory' => array() ); } }
final class MAD4B_SCP_Identity_Context { public static $cron = false; public static function current() { return self::$cron ? array() : array( 'authenticated' => true, 'auth_method' => 'oauth2_bearer', 'wp_user_id' => 1, 'subject_fingerprint' => str_repeat( 'a', 64 ), 'issuer_fingerprint' => str_repeat( 'b', 64 ), 'client_fingerprint' => str_repeat( 'c', 64 ), 'session_fingerprint' => str_repeat( 'd', 64 ) ); } }
final class MAD4B_SCP_Live_Acceptance_Observer { public static $identity; public static function build_provenance_status() { return array_merge( self::$identity, array( 'runtime_manifest_match' => empty( $GLOBALS['integrity_failed'] ) ) ); } public static function build_provenance_identity_status() { return array_merge( self::$identity, array( 'identity_ready' => true ) ); } }
final class MAD4B_SCP_Skill_Runtime_Certification { public static $current = true; public static function persisted_status() { return array_merge( MAD4B_SCP_Live_Acceptance_Observer::$identity, array( 'ready' => true, 'build_identity_current' => self::$current ) ); } }
final class MAD4B_SCP_Audit { public static $fail_consumption = false; public static function record( $ability, $row, $status, $join = false ) { if ( strpos( $ability, '-consumed' ) !== false ) { if ( ! $join || ! $GLOBALS['wpdb']->in_transaction ) throw new RuntimeException( 'Consumption audit must join candidate transaction' ); if ( self::$fail_consumption ) return new WP_Error( 'audit_failed' ); } return true; } }
final class MAD4B_SCP_Staging_Write_Candidate_Binding { public static function audit_binding_snapshot( array $binding ) { $out = array(); foreach ( array( 'source_commit_sha', 'build_fingerprint', 'package_manifest_digest', 'artifact_identity' ) as $key ) $out[ $key ] = $binding['stored_' . $key]; return $out; } }
final class MAD4B_SCP_Staging_Write_Authority {
	public static $plan; public static $binding; public static $calls = 0; public static $injected_drift = '';
	public static function reconciliation_plan() { return self::$plan; }
	public static function write_tools() { if ( ! empty( $GLOBALS['catalog_throws'] ) ) throw new RuntimeException( 'Private catalog path' ); if ( ! empty( $GLOBALS['catalog_duplicate'] ) ) return array( 'mad4b/test-write', 'mad4b/test-write' ); if ( ! empty( $GLOBALS['catalog_invalid'] ) ) return null; return $GLOBALS['fixture_catalog'] ?? array( 'mad4b/test-write', 'mad4b/test-second-write' ); }
	public static function candidate_binding_status() { return self::$binding; }
	public static function effective() { return self::$binding['match']; }
	public static function bind_candidate_identity( $sha, $build, $context ) {
		self::$calls++;
		if ( self::$injected_drift === 'profile' ) MAD4B_SCP_Site_Profile::$revision++;
		$valid = MAD4B_SCP_Post_Update_Continuation::validate_binding_context( $context, MAD4B_SCP_Live_Acceptance_Observer::$identity ); if ( is_wp_error( $valid ) ) return $valid;
		$old_binding = self::$binding; $old_permit = $GLOBALS['wpdb']->value; $GLOBALS['wpdb']->in_transaction = true;
		try {
			foreach ( $context['target_binding'] as $key => $value ) self::$binding['stored_' . $key] = $value;
			self::$binding['match'] = true;
			$consumed = MAD4B_SCP_Post_Update_Continuation::consume_binding_context( $context );
			if ( is_wp_error( $consumed ) ) { self::$binding = $old_binding; $GLOBALS['wpdb']->value = $old_permit; return $consumed; }
			return array( 'idempotent' => false, 'binding_mutation_performed' => true );
		} finally { $GLOBALS['wpdb']->in_transaction = false; }
	}
}
require dirname( __DIR__ ) . '/includes/class-mad4b-scp-post-update-continuation.php';
function check( $condition, $message ) { if ( ! $condition ) throw new RuntimeException( $message ); }
function setup_fixture() {
	unset( $GLOBALS['fixture_catalog'], $GLOBALS['fixture_constrained'] );
	$GLOBALS['wpdb']->value = null; unset( $GLOBALS['baseline_option'] ); $GLOBALS['schema_changed'] = false; $GLOBALS['integrity_failed'] = false; $GLOBALS['wpdb']->reject_cas = false; $GLOBALS['actor_revoked'] = false;
	MAD4B_SCP_Identity_Context::$cron = false; $GLOBALS['risk_changed'] = false; $GLOBALS['descriptor_throws'] = false; $GLOBALS['presentation_changed'] = false;
	$GLOBALS['self_claim'] = false; $GLOBALS['self_owner'] = true; $GLOBALS['self_oauth'] = true; $GLOBALS['self_scope'] = true; $GLOBALS['self_client'] = true;
	MAD4B_SCP_Runtime_Maintenance_Lease::$lost = false; MAD4B_SCP_MCP_Peer_Governance::$tools = 'stable'; MAD4B_SCP_Site_Profile::$environment = 'staging'; MAD4B_SCP_Site_Profile::$revision = 2; MAD4B_SCP_Site_Profile::$uuid = 'site'; MAD4B_SCP_Site_Profile::$environment_authoritative = true; MAD4B_SCP_Site_Profile::$environment_mismatch = false; MAD4B_SCP_Site_Profile::$origin_ok = true; MAD4B_SCP_Site_Profile::$deployment_bound = true; MAD4B_SCP_Site_Profile::$skills_enabled = true; MAD4B_SCP_Audit::$fail_consumption = false; MAD4B_SCP_Skill_Runtime_Certification::$current = true; MAD4B_SCP_Staging_Write_Authority::$injected_drift = '';
	$plan = array( 'eligible' => true, 'current_ready' => true, 'agent_present' => true, 'read_only' => true, 'agent_public_id' => 'agent', 'write_tool_count' => 2, 'exact_grants_existing' => 2, 'write_inventory_fingerprint' => str_repeat( 'e', 64 ), 'grant_rows_fingerprint' => str_repeat( 'f', 64 ), 'persisted_grant_records_fingerprint' => str_repeat( 'b', 64 ) );
	foreach ( array( 'exact_grants_missing_count', 'stale_allow_grants_count', 'unreviewed_stale_allow_grants_count', 'broad_environment_grants_count', 'duplicate_exact_allow_grants_count', 'current_agent_wildcard_grants', 'global_registry_wildcard_grants' ) as $key ) $plan[ $key ] = 0;
	foreach ( array( 'duplicate_exact_allow_grants', 'broad_environment_grants', 'stale_allow_grants', 'unreviewed_stale_allow_grants' ) as $key ) $plan[$key] = array();
	MAD4B_SCP_Staging_Write_Authority::$plan = $plan;
	$old = array( 'source_commit_sha' => str_repeat( '1', 40 ), 'build_fingerprint' => str_repeat( '2', 64 ), 'package_manifest_digest' => str_repeat( '3', 64 ), 'artifact_identity' => 'old-artifact' );
	MAD4B_SCP_Live_Acceptance_Observer::$identity = $old;
	$binding = array( 'required' => true, 'stored_bound' => true, 'identity_completeness' => 'complete', 'match' => true ); foreach ( $old as $key => $value ) { $binding['stored_' . $key] = $value; $binding['current_' . $key] = $value; } MAD4B_SCP_Staging_Write_Authority::$binding = $binding;
	return array( 'version' => '0.4.0-rc.88', 'source_commit_sha' => str_repeat( '4', 40 ), 'build_fingerprint' => str_repeat( '5', 64 ), 'package_manifest_digest' => str_repeat( '6', 64 ), 'artifact_identity' => 'new-artifact', 'archive_sha256' => str_repeat( '7', 64 ), 'release_verdict_success' => true, 'release_root_trust_verified' => true, 'published_from_master' => true, 'release_verdict_run_id' => 1 );
}
function prepare_fixture( array $target ) { return MAD4B_SCP_Post_Update_Continuation::prepare( $target, 'governed_native_release_pull', str_repeat( '8', 64 ), 'lease' ); }
function restart_fixture( array $target ) {
	check( ! is_wp_error( MAD4B_SCP_Post_Update_Continuation::mark_readback_verified( $target ) ), 'readback checkpoint' );
	foreach ( array( 'source_commit_sha', 'build_fingerprint', 'package_manifest_digest', 'artifact_identity' ) as $key ) { MAD4B_SCP_Live_Acceptance_Observer::$identity[$key] = $target[$key]; MAD4B_SCP_Staging_Write_Authority::$binding['current_' . $key] = $target[$key]; }
	MAD4B_SCP_Staging_Write_Authority::$binding['match'] = false;
	MAD4B_SCP_Connection_Identity_Resolver::$build_fingerprint = 'new-build';
}
$target = setup_fixture(); $permit = prepare_fixture( $target ); check( is_array( $permit ), 'prepare before replacement' ); restart_fixture( $target );
$result = MAD4B_SCP_Post_Update_Continuation::evaluate_and_rebind( 'lease' ); check( ! is_wp_error( $result ) && $result['state'] === 'completed', 'build-only update must auto-rebind' );
check( unserialize( $GLOBALS['wpdb']->value )['state'] === 'consumed', 'atomic consumed marker' );
$calls = MAD4B_SCP_Staging_Write_Authority::$calls; check( is_wp_error( MAD4B_SCP_Post_Update_Continuation::evaluate_and_rebind( 'lease' ) ), 'permit replay rejected' ); check( $calls === MAD4B_SCP_Staging_Write_Authority::$calls, 'replay never reaches primitive' );
foreach ( array( 'grant', 'missing', 'wildcard', 'profile', 'transport', 'package', 'production', 'previous', 'site_uuid', 'actor', 'skills', 'cas', 'tamper', 'audit', 'toctou' ) as $case ) {
	$target = setup_fixture(); $permit = prepare_fixture( $target ); check( is_array( $permit ), 'prepare ' . $case ); restart_fixture( $target );
	if ( 'grant' === $case ) MAD4B_SCP_Staging_Write_Authority::$plan['persisted_grant_records_fingerprint'] = 'changed';
	if ( 'missing' === $case ) { MAD4B_SCP_Staging_Write_Authority::$plan['exact_grants_missing_count'] = 1; MAD4B_SCP_Staging_Write_Authority::$plan['grant_rows_fingerprint'] = 'changed-desired-catalog'; }
	if ( 'wildcard' === $case ) MAD4B_SCP_Staging_Write_Authority::$plan['global_registry_wildcard_grants'] = 1;
	if ( 'profile' === $case ) MAD4B_SCP_Site_Profile::$revision++;
	if ( 'transport' === $case ) MAD4B_SCP_MCP_Peer_Governance::$tools = 'renamed-tool-at-same-count';
	if ( 'package' === $case ) MAD4B_SCP_Live_Acceptance_Observer::$identity['source_commit_sha'] = str_repeat( '9', 40 );
	if ( 'production' === $case ) MAD4B_SCP_Site_Profile::$environment = 'production';
	if ( 'previous' === $case ) MAD4B_SCP_Staging_Write_Authority::$binding['stored_artifact_identity'] = 'foreign-binding';
	if ( 'site_uuid' === $case ) MAD4B_SCP_Site_Profile::$uuid = 'foreign-site';
	if ( 'actor' === $case ) $GLOBALS['actor_revoked'] = true;
	if ( 'skills' === $case ) MAD4B_SCP_Skill_Runtime_Certification::$current = false;
	if ( 'cas' === $case ) $GLOBALS['wpdb']->reject_cas = true;
	if ( 'tamper' === $case ) { $p = unserialize( $GLOBALS['wpdb']->value ); $p['expires_at']++; $GLOBALS['wpdb']->value = serialize( $p ); }
	if ( 'audit' === $case ) MAD4B_SCP_Audit::$fail_consumption = true;
	if ( 'toctou' === $case ) MAD4B_SCP_Staging_Write_Authority::$injected_drift = 'profile';
	$calls = MAD4B_SCP_Staging_Write_Authority::$calls; $result = MAD4B_SCP_Post_Update_Continuation::evaluate_and_rebind( 'lease' );
	check( ! MAD4B_SCP_Staging_Write_Authority::$binding['match'], $case . ' must leave Write quarantined' );
	if ( ! in_array( $case, array( 'audit', 'toctou' ), true ) ) check( $calls === MAD4B_SCP_Staging_Write_Authority::$calls, $case . ' must not reach primitive' );
	if ( in_array( $case, array( 'missing', 'profile', 'transport' ), true ) ) check( $result['state'] === 'owner_gate', $case . ' owner gate' );
}
$target = setup_fixture(); $permit = prepare_fixture( $target ); MAD4B_SCP_Post_Update_Continuation::cancel( 'rollback', $target ); check( is_wp_error( MAD4B_SCP_Post_Update_Continuation::mark_readback_verified( $target ) ), 'rollback invalidates permit' );
$target = setup_fixture(); MAD4B_SCP_Runtime_Maintenance_Lease::$lost = true; check( is_wp_error( prepare_fixture( $target ) ), 'concurrent update loses maintenance fence' );
check( is_wp_error( MAD4B_SCP_Post_Update_Continuation::validate_binding_context( array(), array() ) ), 'forged Cron context rejected' );
// Optional Skills must not prevent a verified zero-delta package continuation.
// Enabled or unknown feature evidence, revoked authority and changed grants
// still require the existing certification and authorization fences.
foreach ( array( 'disabled', 'enabled', 'unknown', 'reenabled', 'revoked', 'grant_drift' ) as $case ) {
    $target = setup_fixture();
    MAD4B_SCP_Site_Profile::$skills_enabled = 'enabled' === $case ? true : ( 'unknown' === $case ? null : false );
    $permit = prepare_fixture( $target );
    check( is_array( $permit ), 'Optional Skills fixture prepare: ' . $case );
    restart_fixture( $target );
    MAD4B_SCP_Skill_Runtime_Certification::$current = false;
    if ( 'reenabled' === $case ) MAD4B_SCP_Site_Profile::$skills_enabled = true;
    if ( 'revoked' === $case ) $GLOBALS['actor_revoked'] = true;
    if ( 'grant_drift' === $case ) MAD4B_SCP_Staging_Write_Authority::$plan['persisted_grant_records_fingerprint'] = 'changed';
    $calls = MAD4B_SCP_Staging_Write_Authority::$calls;
    $result = MAD4B_SCP_Post_Update_Continuation::evaluate_and_rebind( 'lease' );
    if ( 'disabled' === $case ) {
        check( is_array( $result ) && 'completed' === $result['state'] && 0 === $result['grant_changes'], 'Disabled Skills must not block zero-delta continuation' );
    } else {
        check( ! MAD4B_SCP_Staging_Write_Authority::$binding['match'] && $calls === MAD4B_SCP_Staging_Write_Authority::$calls, 'Nonqualifying optional Skills case: ' . $case );
    }
}
echo "Optional Skills continuation dependency: PASS (6 cases)\n";
echo "post-update continuation guards runtime: PASS\n";

// Manual package replacement converges from a previous exact healthy observation.
class FixtureWriteAbility {
 function get_meta() { if ( ! empty( $GLOBALS['descriptor_throws'] ) ) throw new RuntimeException( 'Private adapter path' ); return array( 'annotations' => array( 'readonly' => false ), 'mcp' => array( 'surface' => 'write', 'label' => ! empty( $GLOBALS['presentation_changed'] ) ? 'New label' : 'Old label', 'description' => ! empty( $GLOBALS['presentation_changed'] ) ? 'New description' : 'Old description', 'mad4b_operation_risk' => ! empty( $GLOBALS['risk_changed'] ) ? 'high_risk_write' : 'bounded_write' ) ); }
 function get_input_schema() { return array( 'type' => 'object', 'additionalProperties' => ! empty( $GLOBALS['schema_changed'] ) ); }
 function get_output_schema() { return array( 'type' => 'object' ); }
}
function wp_get_ability( $name ) { if ( ! empty( $GLOBALS['lookup_throws'] ) ) throw new RuntimeException( 'Private registry path' ); return new FixtureWriteAbility(); }
foreach ( array( 'healthy', 'schema', 'risk', 'descriptor', 'expired', 'tampered', 'missing', 'integrity', 'production', 'grant', 'actor' ) as $case ) {
 $target = setup_fixture();
 $baseline = MAD4B_SCP_Post_Update_Continuation::capture_ready_baseline( 'lease' );
 check( is_array( $baseline ) && 'OBSERVED' === $baseline['state'], 'Ready authority observation failed: ' . $case );
 MAD4B_SCP_Live_Acceptance_Observer::$identity = $target; MAD4B_SCP_Staging_Write_Authority::$binding['match'] = false; MAD4B_SCP_Connection_Identity_Resolver::$build_fingerprint = 'new';
 if ( 'schema' === $case ) $GLOBALS['schema_changed'] = true;
 if ( 'risk' === $case ) $GLOBALS['risk_changed'] = true;
 if ( 'descriptor' === $case ) $GLOBALS['descriptor_throws'] = true;
 if ( 'expired' === $case ) $GLOBALS['baseline_option']['expires_at'] = time() - 1;
 if ( 'tampered' === $case ) $GLOBALS['baseline_option']['actor']['wp_user_id'] = 2;
 if ( 'missing' === $case ) unset( $GLOBALS['baseline_option'] );
 if ( 'integrity' === $case ) $GLOBALS['integrity_failed'] = true;
 if ( 'production' === $case ) MAD4B_SCP_Site_Profile::$environment = 'production';
 if ( 'grant' === $case ) MAD4B_SCP_Staging_Write_Authority::$plan['persisted_grant_records_fingerprint'] = 'changed';
 if ( 'actor' === $case ) $GLOBALS['actor_revoked'] = true;
 $calls = MAD4B_SCP_Staging_Write_Authority::$calls;
 $prepared = MAD4B_SCP_Post_Update_Continuation::prepare_observed_update( $target, 'lease' );
 if ( 'healthy' !== $case ) {
  check( is_wp_error( $prepared ), 'Unsafe observed update accepted: ' . $case );
  check( $calls === MAD4B_SCP_Staging_Write_Authority::$calls, 'Observed update bypassed binding guard: ' . $case ); continue;
 }
 check( is_array( $prepared ) && ! empty( $prepared['active'] ), 'Healthy observed update did not prepare a one-time continuation' );
 $result = MAD4B_SCP_Post_Update_Continuation::evaluate_and_rebind( 'lease' );
 check( is_array( $result ) && MAD4B_SCP_Staging_Write_Authority::$binding['match'], 'Zero-delta manual update did not converge' );
 check( is_wp_error( MAD4B_SCP_Post_Update_Continuation::evaluate_and_rebind( 'lease' ) ), 'Observed update permit replayed' );
}
echo "Observed manual update convergence guards: PASS\n";

// Presentation-only edits must preserve the exact existing contract digest;
// unavailable or changed security evidence must still require review.
$target = setup_fixture();
$baseline = MAD4B_SCP_Post_Update_Continuation::capture_ready_baseline( 'lease' );
check( is_array( $baseline ), 'Presentation baseline captured' );
MAD4B_SCP_Live_Acceptance_Observer::$identity = $target;
MAD4B_SCP_Staging_Write_Authority::$binding['match'] = false;
$GLOBALS['presentation_changed'] = true;
$before = $GLOBALS['baseline_option'];
$preview = MAD4B_SCP_Post_Update_Continuation::observed_reconciliation_preflight( $target );
check( 'AUTO_REBIND' === $preview['disposition'], 'Labels/descriptions alone do not change delegated contract' );
check( $before === $GLOBALS['baseline_option'] && ! $preview['mutation_performed'], 'Presentation preflight stays read-only' );
$GLOBALS['descriptor_throws'] = true;
$preview = MAD4B_SCP_Post_Update_Continuation::observed_reconciliation_preflight( $target );
check( 'REVIEW_REQUIRED' === $preview['disposition'] && in_array( 'write_contract_evidence_unavailable', $preview['reasons'], true ), 'Unavailable descriptor is distinct from known contract change' );
$GLOBALS['descriptor_throws'] = false;
$GLOBALS['risk_changed'] = true;
$preview = MAD4B_SCP_Post_Update_Continuation::observed_reconciliation_preflight( $target );
check( 'REVIEW_REQUIRED' === $preview['disposition'] && in_array( 'write_contract_changed', $preview['reasons'], true ), 'Changed security classification requires review' );


// Registry and catalog exceptions must not escape the continuation classifier.
foreach ( array( 'lookup_throws', 'catalog_throws', 'catalog_duplicate', 'catalog_invalid' ) as $failure ) {
 $target = setup_fixture();
 check( is_array( MAD4B_SCP_Post_Update_Continuation::capture_ready_baseline( 'lease' ) ), 'Registry exception baseline' );
 MAD4B_SCP_Live_Acceptance_Observer::$identity = $target;
 MAD4B_SCP_Staging_Write_Authority::$binding['match'] = false;
 $before = $GLOBALS['baseline_option'];
 $calls = MAD4B_SCP_Staging_Write_Authority::$calls;
 $GLOBALS[$failure] = true;
 try {
  $preview = MAD4B_SCP_Post_Update_Continuation::observed_reconciliation_preflight( $target );
  check( 'REVIEW_REQUIRED' === $preview['disposition'] && in_array( 'write_contract_evidence_unavailable', $preview['reasons'], true ), 'Registry failure should report unavailable evidence: ' . $failure );
  check( $before === $GLOBALS['baseline_option'] && $calls === MAD4B_SCP_Staging_Write_Authority::$calls && ! $preview['mutation_performed'], 'Registry failure must not mutate authority' );
 } finally { $GLOBALS[$failure] = false; }
}
echo "Authority discovery failure isolation: PASS\n";

// Sealed per-ability evidence distinguishes addition, removal and changed contracts.
foreach ( array( 'added', 'removed', 'changed', 'reordered', 'legacy', 'unavailable' ) as $case ) {
 $target = setup_fixture();
 check( is_array( MAD4B_SCP_Post_Update_Continuation::capture_ready_baseline( 'lease' ) ), 'Member baseline: ' . $case );
 $baseline = $GLOBALS['baseline_option'];
 check( count( $baseline['write_contract_members'] ) === 2, 'Member evidence missing' );
 if ( 'legacy' === $case ) {
  unset( $baseline['write_contract_members'], $baseline['seal'] );
  $sign = new ReflectionMethod( MAD4B_SCP_Post_Update_Continuation::class, 'baseline_seal' );
  if ( PHP_VERSION_ID < 80100 ) $sign->setAccessible( true );
  $baseline['seal'] = $sign->invoke( null, $baseline );
  $GLOBALS['baseline_option'] = $baseline;
 }
 MAD4B_SCP_Live_Acceptance_Observer::$identity = $target;
 MAD4B_SCP_Staging_Write_Authority::$binding['match'] = false;
 if ( 'added' === $case ) $GLOBALS['fixture_catalog'] = array( 'mad4b/test-write', 'mad4b/test-second-write', 'mad4b/new-write' );
 if ( 'removed' === $case ) $GLOBALS['fixture_catalog'] = array( 'mad4b/test-write' );
 if ( 'changed' === $case ) $GLOBALS['schema_changed'] = true;
 if ( 'reordered' === $case ) $GLOBALS['fixture_catalog'] = array( 'mad4b/test-second-write', 'mad4b/test-write' );
 if ( 'unavailable' === $case ) $GLOBALS['lookup_throws'] = true;
 try {
  $calls = MAD4B_SCP_Staging_Write_Authority::$calls;
  $preview = MAD4B_SCP_Post_Update_Continuation::observed_reconciliation_preflight( $target );
  $delta = $preview['write_contract_delta'];
  check( false === $delta['authorizing'] && ! $preview['mutation_performed'] && $calls === MAD4B_SCP_Staging_Write_Authority::$calls, 'Member evidence must not authorize' );
  check( $baseline === $GLOBALS['baseline_option'], 'Member preview must preserve baseline' );
  if ( 'added' === $case ) check( array( 'mad4b/new-write' ) === $delta['added'] && 2 === $delta['unchanged_count'], 'Added contract' );
  if ( 'removed' === $case ) check( array( 'mad4b/test-second-write' ) === $delta['removed'] && 1 === $delta['unchanged_count'], 'Removed contract' );
  if ( 'changed' === $case ) check( 2 === count( $delta['changed'] ), 'Changed contracts' );
  if ( 'reordered' === $case ) check( 2 === $delta['unchanged_count'] && empty( $delta['changed'] ), 'Reordered catalog is unchanged' );
  if ( in_array( $case, array( 'legacy', 'unavailable' ), true ) ) check( 'not_observed' === $delta['state'], 'Unknown member evidence must not imply zero delta' );
  $expected = in_array( $case, array( 'reordered', 'legacy' ), true ) ? 'AUTO_REBIND' : 'REVIEW_REQUIRED';
  check( $expected === $preview['disposition'], 'Existing aggregate admission contract changed: ' . $case );
 } finally { $GLOBALS['lookup_throws'] = false; }
}
echo "Dynamic write contract member evidence: PASS\n";

// Worklist is complete-inventory only, and cannot restore or create authority.
foreach ( array( 'retain', 'added', 'removed', 'changed', 'missing', 'deny', 'provider', 'unmounted', 'conflict', 'unknown_conflicts', 'invalid_row', 'incomplete', 'revoked_actor', 'record_drift', 'record_unknown', 'agent_drift' ) as $case ) {
 $target = setup_fixture();
 check( is_array( MAD4B_SCP_Post_Update_Continuation::capture_ready_baseline( 'lease' ) ), 'Selective baseline: ' . $case );
 MAD4B_SCP_Live_Acceptance_Observer::$identity = $target;
 MAD4B_SCP_Staging_Write_Authority::$binding['match'] = false;
 $names = array( 'mad4b/test-write', 'mad4b/test-second-write' );
 if ( 'added' === $case ) $names[] = 'mad4b/new-write';
 if ( 'removed' === $case ) array_pop( $names );
 $GLOBALS['fixture_catalog'] = $names;
 if ( 'changed' === $case ) $GLOBALS['schema_changed'] = true;
 if ( 'revoked_actor' === $case ) $GLOBALS['actor_revoked'] = true;
 if ( 'record_drift' === $case ) MAD4B_SCP_Staging_Write_Authority::$plan['persisted_grant_records_fingerprint'] = str_repeat( 'c', 64 );
 if ( 'record_unknown' === $case ) unset( MAD4B_SCP_Staging_Write_Authority::$plan['persisted_grant_records_fingerprint'] );
 if ( 'agent_drift' === $case ) MAD4B_SCP_Staging_Write_Authority::$plan['agent_public_id'] = 'other-agent';
 $rows = array();
 foreach ( $names as $name ) $rows[] = array( 'ability' => $name, 'provider' => 'core', 'mounted' => true, 'grant_state' => 'exact_current_environment', 'exact_grant_present' => true );
 if ( 'added' === $case ) { $rows[2]['grant_state'] = 'missing_exact_grant'; $rows[2]['exact_grant_present'] = false; }
 if ( 'missing' === $case ) { $rows[0]['grant_state'] = 'missing_exact_grant'; $rows[0]['exact_grant_present'] = false; }
 if ( 'deny' === $case ) { $rows[0]['grant_state'] = 'explicit_deny'; $rows[0]['exact_grant_present'] = false; }
 if ( 'provider' === $case ) $rows[0]['provider'] = 'other';
 if ( 'unmounted' === $case ) { $rows[0]['provider'] = ''; $rows[0]['mounted'] = false; $rows[0]['grant_state'] = 'unmounted'; $rows[0]['exact_grant_present'] = false; }
 if ( 'conflict' === $case ) MAD4B_SCP_Staging_Write_Authority::$plan['duplicate_exact_allow_grants'][] = array( 'ability' => $names[0] );
 if ( 'unknown_conflicts' === $case ) unset( MAD4B_SCP_Staging_Write_Authority::$plan['duplicate_exact_allow_grants'] );
 if ( 'invalid_row' === $case ) $rows[0]['exact_grant_present'] = false;
 if ( 'incomplete' === $case ) array_pop( $rows );
 MAD4B_SCP_Staging_Write_Authority::$plan['rows'] = $rows;
 MAD4B_SCP_Staging_Write_Authority::$plan['write_tool_count'] = count( $names );
 $before = $GLOBALS['baseline_option']; $calls = MAD4B_SCP_Staging_Write_Authority::$calls;
 $preview = MAD4B_SCP_Post_Update_Continuation::observed_reconciliation_preflight( $target );
 $work = $preview['selective_reconciliation_plan'];
 check( false === $work['authorizing'] && false === $work['automatic_execution_allowed'] && false === $work['mutation_performed'], 'Selective plan never authorizes' );
 check( $before === $GLOBALS['baseline_option'] && $calls === MAD4B_SCP_Staging_Write_Authority::$calls, 'Selective plan never mutates' );
 if ( in_array( $case, array( 'incomplete', 'unknown_conflicts', 'invalid_row' ), true ) ) { check( 'not_observed' === $work['state'] && empty( $work['rows'] ), 'Incomplete or contradictory discovery must not infer retention or removal' ); continue; }
 check( 'observed' === $work['state'], 'Selective evidence unavailable: ' . $case );
 $expected = array( 'retain' => 'retain_existing_grant', 'added' => 'evaluate_new_capability', 'removed' => 'review_retirement', 'changed' => 'review_changed_contract', 'missing' => 'review_missing_prior_grant', 'deny' => 'preserve_deny', 'provider' => 'review_changed_contract', 'unmounted' => 'review_provider_unavailable', 'conflict' => 'review_grant_conflict', 'revoked_actor' => 'hold_existing_grant_shared_blocker', 'record_drift' => 'hold_existing_grant_shared_blocker', 'record_unknown' => 'hold_existing_grant_shared_blocker', 'agent_drift' => 'hold_existing_grant_shared_blocker' );
 check( ! empty( $work['counts'][$expected[$case]] ), 'Selective action: ' . $case );
 $lifecycle = array( 'retain' => 'unchanged_contract', 'added' => 'new_capability', 'removed' => 'retirement_candidate', 'changed' => 'changed_contract', 'provider' => 'provider_transition_candidate', 'unmounted' => 'provider_unavailable' );
 if ( isset( $lifecycle[$case] ) ) check( ! empty( $work['lifecycle_counts'][$lifecycle[$case]] ), 'Lifecycle: ' . $case );
 foreach ( $work['rows'] as $row ) {
  check( false === $row['execution_authorized'] && false === $row['provider_transfer_authorized']
   && false === $row['retirement_authorized'] && false === $row['semantic_equivalence_verified'], 'Lifecycle observation never authorizes' );
  if ( 'provider_transition_candidate' === $row['lifecycle'] ) check( $row['previous_provider'] !== $row['current_provider'], 'Provider ownership evidence' );
  if ( 'retirement_candidate' === $row['lifecycle'] ) check( null === $row['current_provider'] && null === $row['contract_match'], 'Retirement is not contract equivalence' );
 }
 if ( 'unmounted' === $case || 'conflict' === $case ) check( 1 === $work['counts']['retain_existing_grant'], 'Unrelated clean grant evidence retained' );
 if ( 'revoked_actor' === $case ) check( 'HARD_BLOCK' === $preview['disposition'] && empty( $work['counts']['retain_existing_grant'] ), 'Shared actor revocation remains blocking' );
 if ( 'retain' === $case ) check( 'same_snapshot' === $work['grant_record_continuity'] && 2 === $work['continuity_evidence_counts']['existing_record_and_contract_match'], 'Exact record continuity observed' );
 if ( in_array( $case, array( 'record_drift', 'record_unknown', 'agent_drift', 'revoked_actor' ), true ) ) {
  check( 'HARD_BLOCK' === $preview['disposition'] && empty( $work['continuity_evidence_counts']['existing_record_and_contract_match'] ), 'Shared drift cannot imply continuity: ' . $case );
  check( 2 === $work['continuity_evidence_counts']['shared_blocker'], 'All otherwise matching pairs held: ' . $case );
 }
 if ( 'record_drift' === $case || 'agent_drift' === $case ) check( 'changed_snapshot' === $work['grant_record_continuity'], 'Record or agent drift identified' );
 if ( 'record_unknown' === $case ) check( 'not_observed' === $work['grant_record_continuity'], 'Unknown persisted record is not equal' );
}
echo "Selective grant reconciliation worklist: PASS\n";

// Executor-facing approval evidence must be live, unconsumed, contract-exact
// and no broader than the constraints the native grant creator can preserve.
foreach ( array( 'healthy', 'constrained', 'changed', 'revoked_actor', 'cancelled', 'consumed', 'transport', 'grant_removed', 'grant_changed', 'grant_unknown', 'agent_changed' ) as $case ) {
 $target = setup_fixture();
 if ( 'constrained' === $case ) $GLOBALS['fixture_constrained'] = true;
 check( is_array( MAD4B_SCP_Post_Update_Continuation::capture_ready_baseline( 'lease' ) ), 'Reuse baseline: ' . $case );
 check( is_array( prepare_fixture( $target ) ), 'Reuse permit: ' . $case );
 restart_fixture( $target );
 if ( 'changed' === $case ) $GLOBALS['schema_changed'] = true;
 if ( 'revoked_actor' === $case ) $GLOBALS['actor_revoked'] = true;
 if ( 'cancelled' === $case ) MAD4B_SCP_Post_Update_Continuation::cancel( 'rollback', $target );
 if ( 'consumed' === $case ) check( is_array( MAD4B_SCP_Post_Update_Continuation::evaluate_and_rebind( 'lease' ) ), 'Consume reuse permit' );
 if ( 'transport' === $case ) MAD4B_SCP_MCP_Peer_Governance::$tools = 'changed';
 if ( 'grant_removed' === $case ) {
  MAD4B_SCP_Staging_Write_Authority::$plan['exact_grants_missing_count'] = 1;
  MAD4B_SCP_Staging_Write_Authority::$plan['persisted_grant_records_fingerprint'] = str_repeat( 'd', 64 );
 }
 if ( 'grant_changed' === $case ) MAD4B_SCP_Staging_Write_Authority::$plan['persisted_grant_records_fingerprint'] = str_repeat( 'c', 64 );
 if ( 'grant_unknown' === $case ) unset( MAD4B_SCP_Staging_Write_Authority::$plan['persisted_grant_records_fingerprint'] );
 if ( 'agent_changed' === $case ) MAD4B_SCP_Staging_Write_Authority::$plan['agent_public_id'] = 'other';
 $evidence = MAD4B_SCP_Post_Update_Continuation::approved_grant_baseline();
 if ( 'healthy' === $case ) check( 2 === count( $evidence['approved_grants'] ?? array() ), 'Unchanged exact reusable evidence' );
 elseif ( 'constrained' === $case ) check( 1 === count( $evidence['approved_grants'] ?? array() ) && 'mad4b/test-second-write' === $evidence['approved_grants'][0]['ability'], 'Constrained grant cannot be widened' );
 else check( empty( $evidence['approved_grants'] ), 'Unsafe reuse evidence: ' . $case );
}
echo "Native grant reuse evidence guards: PASS\n";



// Read-only auto-reconciliation preflight is centrally classified and cannot
// create authority.  Scenario discovery may grow independently, but only an
// exact ZERO_DELTA observation is eligible for AUTO_REBIND.
foreach ( array( 'healthy', 'baseline_missing', 'baseline_expired', 'production', 'site_authority_missing', 'origin_unenrolled', 'deployment_unbound', 'environment_mismatch', 'skills_pending', 'skills_disabled', 'active_permit', 'schema_changed', 'grant_drift', 'profile_drift', 'transport_drift', 'integrity_failed', 'package_identity_mismatch', 'untrusted_release' ) as $case ) {
	$target = setup_fixture();
	if ( 'skills_disabled' === $case ) MAD4B_SCP_Site_Profile::$skills_enabled = false;
	$baseline = MAD4B_SCP_Post_Update_Continuation::capture_ready_baseline( 'lease' );
	check( is_array( $baseline ) && 'OBSERVED' === $baseline['state'], 'Preflight baseline setup failed: ' . $case );
	MAD4B_SCP_Live_Acceptance_Observer::$identity = $target;
	MAD4B_SCP_Staging_Write_Authority::$binding['match'] = false;
	MAD4B_SCP_Connection_Identity_Resolver::$build_fingerprint = 'new';

	if ( 'baseline_missing' === $case ) unset( $GLOBALS['baseline_option'] );
	if ( 'baseline_expired' === $case ) $GLOBALS['baseline_option']['expires_at'] = time() - 1;
	if ( 'production' === $case ) MAD4B_SCP_Site_Profile::$environment = 'production';
	if ( 'site_authority_missing' === $case ) MAD4B_SCP_Site_Profile::$environment_authoritative = false;
	if ( 'origin_unenrolled' === $case ) MAD4B_SCP_Site_Profile::$origin_ok = false;
	if ( 'deployment_unbound' === $case ) MAD4B_SCP_Site_Profile::$deployment_bound = false;
	if ( 'environment_mismatch' === $case ) MAD4B_SCP_Site_Profile::$environment_mismatch = true;
	if ( in_array( $case, array( 'skills_pending', 'skills_disabled' ), true ) ) MAD4B_SCP_Skill_Runtime_Certification::$current = false;
	if ( 'schema_changed' === $case ) $GLOBALS['schema_changed'] = true;
	if ( 'grant_drift' === $case ) MAD4B_SCP_Staging_Write_Authority::$plan['persisted_grant_records_fingerprint'] = 'changed';
	if ( 'profile_drift' === $case ) MAD4B_SCP_Site_Profile::$revision++;
	if ( 'transport_drift' === $case ) MAD4B_SCP_MCP_Peer_Governance::$tools = 'changed';
	if ( 'integrity_failed' === $case ) $GLOBALS['integrity_failed'] = true;
	if ( 'package_identity_mismatch' === $case ) MAD4B_SCP_Live_Acceptance_Observer::$identity['source_commit_sha'] = str_repeat( '9', 40 );
	if ( 'untrusted_release' === $case ) $target['release_root_trust_verified'] = false;
	if ( 'active_permit' === $case ) {
		$prepared = MAD4B_SCP_Post_Update_Continuation::prepare_observed_update( $target, 'lease' );
		check( is_array( $prepared ) && ! empty( $prepared['active'] ), 'Active-permit preflight fixture did not prepare continuation.' );
	}

	$calls = MAD4B_SCP_Staging_Write_Authority::$calls;
	$preflight = MAD4B_SCP_Post_Update_Continuation::observed_reconciliation_preflight( $target );
	check( is_array( $preflight ) && empty( $preflight['mutation_performed'] ), 'Observed preflight must remain read-only: ' . $case );
	check( $calls === MAD4B_SCP_Staging_Write_Authority::$calls, 'Observed preflight reached candidate-binding primitive: ' . $case );
	check( 'candidate_binding_only' === ( $preflight['mutation_class'] ?? '' ), 'Observed preflight widened mutation class: ' . $case );
	check( 'zero_required' === ( $preflight['authority_delta'] ?? '' ), 'Observed preflight weakened zero-delta policy: ' . $case );
	check( empty( $preflight['production_allowed'] ) && empty( $preflight['breakglass_allowed'] ), 'Observed preflight widened environment authority: ' . $case );
	check( empty( $preflight['grant_mutation_allowed'] ) && empty( $preflight['subject_mutation_allowed'] ) && empty( $preflight['agent_mutation_allowed'] ), 'Observed preflight widened authority mutation scope: ' . $case );

	$expected = array(
		'healthy' => 'AUTO_REBIND',
		'baseline_missing' => 'REVIEW_REQUIRED',
		'baseline_expired' => 'REVIEW_REQUIRED',
		'production' => 'HARD_BLOCK',
		'site_authority_missing' => 'HARD_BLOCK',
		'origin_unenrolled' => 'HARD_BLOCK',
		'deployment_unbound' => 'HARD_BLOCK',
		'environment_mismatch' => 'HARD_BLOCK',
		'skills_pending' => 'DEFER',
		'skills_disabled' => 'AUTO_REBIND',
		'active_permit' => 'DEFER',
		'schema_changed' => 'REVIEW_REQUIRED',
		'grant_drift' => 'HARD_BLOCK',
		'profile_drift' => 'REVIEW_REQUIRED',
		'transport_drift' => 'REVIEW_REQUIRED',
		'integrity_failed' => 'HARD_BLOCK',
		'package_identity_mismatch' => 'HARD_BLOCK',
		'untrusted_release' => 'HARD_BLOCK',
	);
	check( $expected[ $case ] === ( $preflight['disposition'] ?? '' ), 'Unexpected observed reconciliation disposition: ' . $case . ' => ' . ( $preflight['disposition'] ?? 'missing' ) );
	if ( in_array( $case, array( 'site_authority_missing', 'origin_unenrolled', 'deployment_unbound', 'environment_mismatch' ), true ) ) {
		check( in_array( 'exact_nonproduction_environment_authority_required', $preflight['reasons'], true ), 'Unverified environment authority did not fail closed: ' . $case );
	}
	if ( 'skills_pending' === $case ) check( ! empty( $preflight['retryable'] ) && (int) $preflight['retry_after_seconds'] >= 5, 'Skill dependency defer must be bounded-retryable.' );
	else check( empty( $preflight['retryable'] ), 'Non-transient preflight disposition unexpectedly became retryable: ' . $case );
}
echo "Observed reconciliation preflight matrix: PASS\n";


// A subsequent background observation inherits only the consumed exact actor proof.
foreach ( array( 'healthy', 'no_permit', 'tampered', 'actor', 'grant', 'transport', 'profile' ) as $case ) {
 $target = setup_fixture(); check( is_array( prepare_fixture( $target ) ), 'Prepare previous governed lifecycle' ); restart_fixture( $target );
 check( is_array( MAD4B_SCP_Post_Update_Continuation::evaluate_and_rebind( 'lease' ) ), 'Consume previous lifecycle' );
 MAD4B_SCP_Identity_Context::$cron = true;
 if ( 'no_permit' === $case ) $GLOBALS['wpdb']->value = null;
 if ( 'tampered' === $case ) { $permit = unserialize( $GLOBALS['wpdb']->value ); $permit['actor']['wp_user_id'] = 2; $GLOBALS['wpdb']->value = serialize( $permit ); }
 if ( 'actor' === $case ) $GLOBALS['actor_revoked'] = true;
 if ( 'grant' === $case ) MAD4B_SCP_Staging_Write_Authority::$plan['persisted_grant_records_fingerprint'] = 'changed';
 if ( 'transport' === $case ) MAD4B_SCP_MCP_Peer_Governance::$tools = 'changed';
 if ( 'profile' === $case ) MAD4B_SCP_Site_Profile::$revision++;
 $baseline = MAD4B_SCP_Post_Update_Continuation::capture_ready_baseline( 'lease' );
 check( 'healthy' === $case ? is_array( $baseline ) && 'OBSERVED' === $baseline['state'] : is_wp_error( $baseline ), 'Cron actor fallback bypass or refusal: ' . $case );
 if ( 'healthy' === $case ) check( 1 === $GLOBALS['baseline_option']['actor']['wp_user_id'], 'Cron fabricated a new actor' );
}
echo "Consumed lifecycle baseline guards: PASS\n";

// Periodic observation preserves previously verified attribution while checking
// live authority again. It cannot revive stale evidence or bless a changed contract.
foreach ( array( 'healthy', 'missing', 'expired', 'tampered', 'actor', 'grant', 'transport', 'profile', 'site_uuid', 'binding', 'schema', 'risk', 'descriptor', 'lease' ) as $case ) {
 setup_fixture();
 check( is_array( MAD4B_SCP_Post_Update_Continuation::capture_ready_baseline( 'lease' ) ), 'Initial sealed observation failed' );
 $previous = $GLOBALS['baseline_option'];
 MAD4B_SCP_Identity_Context::$cron = true;
 if ( 'missing' === $case ) unset( $GLOBALS['baseline_option'] );
 if ( 'expired' === $case ) $GLOBALS['baseline_option']['expires_at'] = time() - 1;
 if ( 'tampered' === $case ) $GLOBALS['baseline_option']['actor']['wp_user_id'] = 2;
 if ( 'actor' === $case ) $GLOBALS['actor_revoked'] = true;
 if ( 'grant' === $case ) MAD4B_SCP_Staging_Write_Authority::$plan['persisted_grant_records_fingerprint'] = 'changed';
 if ( 'transport' === $case ) MAD4B_SCP_MCP_Peer_Governance::$tools = 'changed';
 if ( 'profile' === $case ) MAD4B_SCP_Site_Profile::$revision++;
 if ( 'site_uuid' === $case ) MAD4B_SCP_Site_Profile::$uuid = 'foreign';
 if ( 'binding' === $case ) MAD4B_SCP_Staging_Write_Authority::$binding['stored_artifact_identity'] = 'foreign';
 if ( 'schema' === $case ) $GLOBALS['schema_changed'] = true;
 if ( 'risk' === $case ) $GLOBALS['risk_changed'] = true;
 if ( 'descriptor' === $case ) $GLOBALS['descriptor_throws'] = true;
 if ( 'lease' === $case ) MAD4B_SCP_Runtime_Maintenance_Lease::$lost = true;
 $before = $GLOBALS['baseline_option'] ?? null;
 $calls = MAD4B_SCP_Staging_Write_Authority::$calls;
 $result = MAD4B_SCP_Post_Update_Continuation::capture_ready_baseline( 'lease', 'adaptive_runtime_observation' );
 if ( 'healthy' === $case ) {
  check( is_array( $result ) && 'OBSERVED' === $result['state'], 'Periodic observation lost existing attribution' );
  check( $previous['actor'] === $GLOBALS['baseline_option']['actor'], 'Periodic observation invented an actor' );
 } else {
  check( is_wp_error( $result ), 'Unsafe periodic observation was accepted: ' . $case );
  check( $before === ( $GLOBALS['baseline_option'] ?? null ), 'Rejected observation changed stored evidence: ' . $case );
 }
 check( $calls === MAD4B_SCP_Staging_Write_Authority::$calls && null === $GLOBALS['wpdb']->value, 'Observation granted authority or created an update intent' );
}
echo "Periodic authority observation guards: PASS\n";

// Exact owner-approved local candidate continuation: never a release verdict.
foreach ( array( 'success', 'no_claim', 'no_oauth', 'no_scope', 'wrong_client',
    'owner_revoked', 'foreign_channel', 'unsigned_regular_release', 'production',
    'site_drift', 'permit_tampering' ) as $case ) {
    $candidate = setup_fixture();
    foreach ( array( 'release_verdict_success', 'release_root_trust_verified',
        'published_from_master', 'release_verdict_run_id' ) as $field ) unset( $candidate[$field] );
    $GLOBALS['self_claim'] = true;
    if ( 'no_claim' === $case ) $GLOBALS['self_claim'] = false;
    if ( 'no_oauth' === $case ) $GLOBALS['self_oauth'] = false;
    if ( 'no_scope' === $case ) $GLOBALS['self_scope'] = false;
    if ( 'wrong_client' === $case ) $GLOBALS['self_client'] = false;
    if ( 'owner_revoked' === $case ) $GLOBALS['self_owner'] = false;
    if ( 'production' === $case ) MAD4B_SCP_Site_Profile::$environment = 'production';
    $lane = in_array( $case, array( 'foreign_channel', 'unsigned_regular_release' ), true )
        ? 'governed_file_upload' : 'governed_staging_candidate_upload';
    $p = MAD4B_SCP_Post_Update_Continuation::prepare( $candidate, $lane, str_repeat( '8', 64 ), 'lease' );
    if ( in_array( $case, array( 'success', 'site_drift', 'permit_tampering' ), true ) ) {
        check( is_array( $p ) && $p['release']['evidence_mode'] === 'site_self_certified_staging'
            && empty( $p['release']['release_certified'] )
            && empty( $p['release']['production_allowed'] )
            && $p['release']['source_commit_sha'] === $candidate['source_commit_sha'],
            'Owner-approved Staging package evidence must be immutable and never certified: ' . $case );
        restart_fixture( $candidate );
        if ( 'site_drift' === $case ) MAD4B_SCP_Site_Profile::$revision++;
        if ( 'permit_tampering' === $case ) {
            $tampered = unserialize( $GLOBALS['wpdb']->value );
            $tampered['release']['source_commit_sha'] = str_repeat( '9', 40 );
            $GLOBALS['wpdb']->value = serialize( $tampered );
        }
        $result = MAD4B_SCP_Post_Update_Continuation::evaluate_and_rebind( 'lease' );
        if ( 'success' === $case ) {
            check( ! is_wp_error( $result ) && $result['state'] === 'completed',
                'Verified Staging self-certified candidate may carry forward zero-delta authority' );
        } else {
            check( MAD4B_SCP_Staging_Write_Authority::$binding['match'] === false,
                'Tampering or drift must quarantine authority: ' . $case );
        }
    } else {
        check( is_wp_error( $p ) && in_array( $p->get_error_code(),
            array( 'mad4b_post_update_continuation_release_untrusted',
                'mad4b_post_update_continuation_staging_only' ), true ),
            'Untrusted release must fail closed: ' . $case );
    }
}
echo "post-update owner Staging self-cert continuation: PASS\n";

 // A trusted, exact installed package with no binding work is an observation
 // across all environments, not authorization of a candidate rebind.
foreach ( array( 'staging', 'production', 'development', 'local' ) as $environment ) {
 foreach ( array( 'current', 'not_required', 'unknown', 'untrusted', 'bad_manifest', 'foreign_site' ) as $case ) {
  $target = setup_fixture();
  MAD4B_SCP_Site_Profile::$environment = $environment;
  MAD4B_SCP_Live_Acceptance_Observer::$identity = $target;
  if ('not_required' === $case) MAD4B_SCP_Staging_Write_Authority::$binding = array('required'=>false,'match'=>false);
  elseif ('unknown' === $case) MAD4B_SCP_Staging_Write_Authority::$binding = array();
  else {
   foreach (array('source_commit_sha','build_fingerprint','package_manifest_digest','artifact_identity') as $key) {
    MAD4B_SCP_Staging_Write_Authority::$binding['stored_'.$key]=$target[$key];
    MAD4B_SCP_Staging_Write_Authority::$binding['current_'.$key]=$target[$key];
   }
  }
  if ('untrusted' === $case) $target['release_root_trust_verified']=false;
  if ('bad_manifest' === $case) $GLOBALS['integrity_failed']=true;
  if ('foreign_site' === $case) MAD4B_SCP_Site_Profile::$origin_ok=false;
  $calls=MAD4B_SCP_Staging_Write_Authority::$calls;
  $result=MAD4B_SCP_Post_Update_Continuation::observed_reconciliation_preflight($target);
  $expected=in_array($case,array('current','not_required'),true)?'NO_OP':'HARD_BLOCK';
  check($expected===$result['disposition'] && !$result['mutation_performed'] && !$result['production_allowed'] && $calls===MAD4B_SCP_Staging_Write_Authority::$calls,'Environment-neutral no-op: '.$environment.'/'.$case);
  if ('staging'!==$environment) check(empty($result['eligible']),'No non-Staging rebind authority');
 }
}
echo "Environment-neutral verified no-op preflight: PASS (24 cases)\n";

// Binding NO_OP is not a certification of grants or authority.
foreach ( array( 'staging', 'production', 'development', 'local' ) as $env ) {
 foreach ( array( 'verified', 'reconciliation_required', 'unverified' ) as $observation ) {
  $target = setup_fixture();
  MAD4B_SCP_Site_Profile::$environment = $env;
  MAD4B_SCP_Live_Acceptance_Observer::$identity = $target;
  foreach ( array( 'source_commit_sha', 'build_fingerprint', 'package_manifest_digest', 'artifact_identity' ) as $key ) {
   MAD4B_SCP_Staging_Write_Authority::$binding['stored_'.$key] = $target[$key];
   MAD4B_SCP_Staging_Write_Authority::$binding['current_'.$key] = $target[$key];
  }
  if ( 'reconciliation_required' === $observation ) {
   MAD4B_SCP_Staging_Write_Authority::$plan['current_ready'] = false;
   MAD4B_SCP_Staging_Write_Authority::$plan['exact_grants_missing_count'] = 1;
  } elseif ( 'unverified' === $observation ) {
   MAD4B_SCP_Staging_Write_Authority::$plan = null;
  }
  $calls = MAD4B_SCP_Staging_Write_Authority::$calls;
  $r = MAD4B_SCP_Post_Update_Continuation::observed_reconciliation_preflight( $target );
  check( 'NO_OP' === $r['disposition'] && false === $r['binding_work_required']
      && $observation === $r['write_authority_observation']
      && 'mad4b/write-authority-reconciliation-plan' === $r['write_authority_reconciliation_ability']
      && false === $r['mutation_performed'] && false === $r['grant_mutation_allowed']
      && $calls === MAD4B_SCP_Staging_Write_Authority::$calls, 'Separate binding and grant observation: '.$env.'/'.$observation );
 }
}
echo "Independent binding and grant observation: PASS (12 cases)\n";

// Preview and actual permit consume the same prior authority evidence.
$target = setup_fixture();
$baseline_result = MAD4B_SCP_Post_Update_Continuation::capture_ready_baseline( 'lease' );
check( 'OBSERVED' === $baseline_result['state'], 'Common evidence baseline' );
$baseline = $GLOBALS['baseline_option'];
$project = new ReflectionMethod( MAD4B_SCP_Post_Update_Continuation::class, 'observed_authority_evidence' );
if ( PHP_VERSION_ID < 80100 ) $project->setAccessible( true );
MAD4B_SCP_Live_Acceptance_Observer::$identity = $target;
MAD4B_SCP_Staging_Write_Authority::$binding['match'] = false;
$prepared = MAD4B_SCP_Post_Update_Continuation::prepare_observed_update( $target, 'lease' );
check( is_array( $prepared ) && ! empty( $prepared['active'] ), 'Common evidence actual permit' );
$expected = $project->invoke( null, $baseline, $prepared['target_identity'], $prepared['release'] );
foreach ( $expected as $field => $value ) check( array_key_exists( $field, $prepared ) && $prepared[$field] === $value, 'Common evidence field: ' . $field );
check( count( $expected ) === 11, 'Complete authority evidence projection' );
$legacy = $baseline;
unset( $legacy['skills_enabled_before'], $legacy['approved_grants'], $legacy['write_contract_members'] );
$legacy_projection = $project->invoke( null, $legacy, $prepared['target_identity'], $prepared['release'] );
foreach ( array( 'skills_enabled_before', 'approved_grants', 'write_contract_members' ) as $field ) check( array_key_exists( $field, $legacy_projection ) && null === $legacy_projection[$field], 'Unknown legacy evidence preserved: ' . $field );
echo "Common observed authority evidence: PASS\n";

// Historical evidence is never treated as live permission; test actual seals.
foreach ( array('absent','fresh','renewal_due','expired','tampered','future','overlong') as $case ) {
 $target=setup_fixture();
 if ('absent'!==$case) {
  check(is_array(MAD4B_SCP_Post_Update_Continuation::capture_ready_baseline('lease')),'capture for diagnostic');
  $b=$GLOBALS['baseline_option'];
  if ('renewal_due'===$case) {$b['captured_at']=time()-6*86400;$b['expires_at']=time()+86400;}
  if ('expired'===$case) {$b['captured_at']=time()-8*86400;$b['expires_at']=time()-86400;}
  if ('future'===$case) {$b['captured_at']=time()+3600;$b['expires_at']=time()+7200;}
  if ('overlong'===$case) {$b['expires_at']=time()+8*86400;}
  $m=new ReflectionMethod(MAD4B_SCP_Post_Update_Continuation::class,'baseline_seal'); if(PHP_VERSION_ID<80100)$m->setAccessible(true);
  $b['seal']=$m->invoke(null,$b); if('tampered'===$case)$b['actor']['wp_user_id']=2;
  $GLOBALS['baseline_option']=$b;
 }
 $before=$GLOBALS['baseline_option']??null; $permit_before=$GLOBALS['wpdb']->value;
 $d=MAD4B_SCP_Post_Update_Continuation::continuity_evidence_status();
 $expected=array('absent'=>'absent','fresh'=>'fresh_sealed','renewal_due'=>'fresh_sealed','expired'=>'expired_sealed','tampered'=>'invalid','future'=>'invalid','overlong'=>'invalid');
 check($d['baseline_state']===$expected[$case] && $d['baseline_renewal_due']===('renewal_due'===$case),'baseline health '.$case);
 check($d['authorizing']===false && $d['scope_and_actor_revalidation_required']===true && $before===($GLOBALS['baseline_option']??null) && $permit_before===$GLOBALS['wpdb']->value,'diagnostics must not authorize or persist');
}
foreach(array('active','expired','tampered','consumed') as $case){
 $target=setup_fixture();check(is_array(prepare_fixture($target)),'permit prepare');
 $p=unserialize($GLOBALS['wpdb']->value);
 if('expired'===$case)$p['expires_at']=time()-1;
 if('consumed'===$case){$p['consumed']=true;$p['state']='consumed';}
 foreach(array('permit_digest','permit_seal') as $field){$m=new ReflectionMethod(MAD4B_SCP_Post_Update_Continuation::class,$field);if(PHP_VERSION_ID<80100)$m->setAccessible(true);$p[$field]=$m->invoke(null,$p);}
 if('tampered'===$case)$p['state']='forged';
 $GLOBALS['wpdb']->value=serialize($p);$before=$GLOBALS['wpdb']->value;
 $d=MAD4B_SCP_Post_Update_Continuation::continuity_evidence_status();
 $expected=array('active'=>'active_sealed','expired'=>'expired_sealed','tampered'=>'invalid','consumed'=>'consumed');
 check($d['permit_state']===$expected[$case] && !$d['authorizing'] && $GLOBALS['wpdb']->value===$before,'permit health '.$case);
}
echo "Persistent authority evidence diagnostics: PASS (11 cases)\n";

// Breakglass is process-global and is tested last so the fixture remains resettable.
// Automatic reconciliation must hard-block before candidate-binding mutation.
$target = setup_fixture();
$baseline = MAD4B_SCP_Post_Update_Continuation::capture_ready_baseline( 'lease' );
check( is_array( $baseline ) && 'OBSERVED' === $baseline['state'], 'Breakglass preflight baseline setup failed.' );
MAD4B_SCP_Live_Acceptance_Observer::$identity = $target;
MAD4B_SCP_Staging_Write_Authority::$binding['match'] = false;
check( ! defined( 'MAD4B_MCP_BREAKGLASS_ENABLED' ), 'Breakglass fixture constant unexpectedly pre-defined.' );
define( 'MAD4B_MCP_BREAKGLASS_ENABLED', true );
$calls = MAD4B_SCP_Staging_Write_Authority::$calls;
$preflight = MAD4B_SCP_Post_Update_Continuation::observed_reconciliation_preflight( $target );
check( 'HARD_BLOCK' === ( $preflight['disposition'] ?? '' ), 'Breakglass must hard-block automatic reconciliation.' );
check( in_array( 'breakglass_excluded', $preflight['reasons'] ?? array(), true ), 'Breakglass hard-block reason missing.' );
check( $calls === MAD4B_SCP_Staging_Write_Authority::$calls && empty( $preflight['mutation_performed'] ), 'Breakglass preflight reached mutation.' );
echo "Breakglass auto-reconciliation exclusion: PASS\n";
