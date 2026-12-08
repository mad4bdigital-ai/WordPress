<?php

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Exact ChatGPT reconnect hardening layered over Upgrade Continuity.
 *
 * This component never grants write, Production or Breakglass authority. It
 * narrows reconnect readiness to the exact mad4b-chatgpt registration and
 * converts an otherwise ambiguous REST 404 into bounded 503 diagnostics.
 */
final class MAD4B_SCP_Reconnect_Hardening {
	const CONTRACT = 'mad4b.reconnect-hardening.v5';
	const SESSION_SHADOW_TTL = 120;
	const SESSION_DELETE_TOMBSTONE_TTL = 180;
	const SESSION_META_KEY = 'mcp_adapter_sessions';
	const CHATGPT_CLIENT_ID = 'https://chatgpt.com/oauth/client.json';
	const FIRST_EMPTY_RACE_MAX_VISIBLE_SESSIONS = 8;
	const FIRST_EMPTY_RACE_CREATION_SKEW_SECONDS = 30;
	private static $booted = false;
	private static $session_repair_state = 'not_attempted';
	private static $initialize_empty_requests = array();
	private static $delete_cleanup_requests = array();
	private static $shadow_retire_requests = array();
	private static $runtime_integrity_ok = null;
	private static $runtime_integrity_state = 'not_checked';

	public static function boot() {
		if ( self::$booted ) return;
		self::$booted = true;

		// Upgrade Continuity owns the migration and governance checks; replace only
		// the reconnect projection/notice so unrelated MCP servers cannot block ChatGPT.
		remove_action( 'wp_abilities_api_init', array( 'MAD4B_SCP_Upgrade_Continuity', 'register_abilities' ), 34 );
		remove_action( 'admin_notices', array( 'MAD4B_SCP_Upgrade_Continuity', 'connection_admin_notice' ), 1 );
		add_action( 'wp_abilities_api_categories_init', array( __CLASS__, 'register_category' ), 34 );
		add_action( 'wp_abilities_api_init', array( __CLASS__, 'register_abilities' ), 34 );
		add_action( 'admin_notices', array( __CLASS__, 'connection_admin_notice' ), 1 );
		add_filter( 'rest_pre_dispatch', array( __CLASS__, 'reset_session_policy_scope' ), -200, 3 );
		add_filter( 'rest_pre_dispatch', array( __CLASS__, 'guard_mcp_rest_dispatch' ), -100, 3 );
		// Authenticate bearer tokens before classifying Runtime restart grace.
		// A late phase still checks all gates before execution.
		add_filter( 'rest_pre_dispatch', array( __CLASS__, 'guard_mcp_authenticated_rest_dispatch' ), 4, 3 );

		// A verified stateful MCP Adapter uses a user-meta backed session map shared by MCP servers.
		// Do not override its global capacity/timeout knobs from a ChatGPT-only fix;
		// bounded recovery below addresses only the proven first-session race.
		// Run after OAuth subject mapping (priority 2), before the MCP Adapter
		// callback validates the session. Only verified read requests may use the
		// bounded shadow to repair a just-lost transport session.
		add_filter( 'rest_pre_dispatch', array( __CLASS__, 'repair_or_forget_session' ), 3, 3 );
		add_filter( 'rest_post_dispatch', array( __CLASS__, 'add_restart_retry_header' ), 850, 3 );
		add_filter( 'rest_post_dispatch', array( __CLASS__, 'capture_initialized_session' ), 900, 3 );
		add_filter( 'rest_post_dispatch', array( __CLASS__, 'finalize_session_shadow' ), 925, 3 );
		add_filter( 'rest_post_dispatch', array( __CLASS__, 'finalize_deleted_session' ), 950, 3 );
		add_filter( 'rest_post_dispatch', array( __CLASS__, 'clear_session_policy_scope' ), PHP_INT_MAX, 3 );
	}


	private static function governed_nonproduction_transport() {
		if ( ! class_exists( 'MAD4B_SCP_Site_Profile' ) ) return false;
		if ( ! MAD4B_SCP_Site_Profile::origin_enrolled() || ! MAD4B_SCP_Site_Profile::managed_runtime_enabled() ) return false;
		$environment = MAD4B_SCP_Site_Profile::current_environment();
		return in_array( $environment, array( 'local', 'development', 'staging' ), true );
	}


	private static function request_scope_key( $request ) {
		return is_object( $request ) ? spl_object_hash( $request ) : '';
	}

	public static function reset_session_policy_scope( $result, $server, $request ) {
		$key = self::request_scope_key( $request );
		if ( '' !== $key ) {
			unset( self::$initialize_empty_requests[ $key ] );
			unset( self::$delete_cleanup_requests[ $key ] );
			unset( self::$shadow_retire_requests[ $key ] );
		}
		return $result;
	}

	public static function clear_session_policy_scope( $response, $server, $request ) {
		$key = self::request_scope_key( $request );
		if ( '' !== $key ) {
			unset( self::$initialize_empty_requests[ $key ] );
			unset( self::$delete_cleanup_requests[ $key ] );
		}
		return $response;
	}

	public static function session_continuity_policy() {
		return array(
			'contract' => self::CONTRACT,
			'governed_nonproduction' => self::governed_nonproduction_transport(),
			'request_scope_reset_before_reconnect_guard' => true,
			'request_scope_reset_before_oauth_dispatch' => true,
			'request_scope_cleared_after_dispatch' => true,
			'request_scope_reset_clears_pending_delete_state' => true,
			'request_scope_reset_clears_pending_shadow_retirement' => true,
			'delete_cleanup_bound_to_exact_request_object' => true,
			'request_scope_bound_to_exact_request_object' => true,
			'nested_rest_request_cannot_clear_outer_initialize_state' => true,
			'stateful_runtime_structurally_available' => self::session_repair_supported_runtime(),
			'certified_stateful_runtime' => true === self::$runtime_integrity_ok,
			'adapter_session_max_modified' => false,
			'adapter_inactivity_timeout_modified' => false,
			'activity_update_interval_modified' => false,
			'stateful_http_session_compatibility' => true,
			'session_policy_applies_to_sibling_mcp_servers' => false,
			'preauth_guard_delegates_oauth_effectiveness_to_resource_bridge' => true,
			'preauth_guard_calls_full_reconnect_status' => false,
			'preauth_response_exposes_internal_blockers' => false,
			'reinitialize_required_without_valid_repair_shadow' => true,
			'blind_read_replay_after_transport_reinitialize' => false,
			'original_read_request_continues_after_verified_repair' => true,
			'blind_mutation_replay_after_transport_reinitialize' => false,
			'post_update_restart_grace' => true,
			'restart_grace_immediate_retry_allowed' => false,
			'restart_grace_retry_after_header' => true,
			'runtime_maintenance_fail_fast' => true,
			'runtime_maintenance_immediate_retry_allowed' => false,
			'authority_created' => false,
			'production_widened' => false,
		);
	}


	private static function stateful_runtime_version() {
		if ( ! class_exists( '\\WP\\MCP\\Core\\McpAdapter' )
			|| ! class_exists( '\\WP\\MCP\\Transport\\Infrastructure\\SessionManager' )
			|| ! defined( 'WP\\MCP\\Core\\McpAdapter::VERSION' ) ) return '';
		$version = trim( (string) \WP\MCP\Core\McpAdapter::VERSION );
		// The active provider contract, not a hard-coded version, certifies
		// Transport ABI and exact on-disk file hashes below.
		return strlen( $version ) <= 64
			&& preg_match( '/^[0-9]+\.[0-9]+\.[0-9]+(?:[-+][A-Za-z0-9.-]+)?$/D', $version )
			? $version : '';
	}
	private static function session_repair_supported_runtime() {
		return '' !== self::stateful_runtime_version();
	}


	private static function certified_adapter_runtime_integrity_ok() {
		if ( null !== self::$runtime_integrity_ok ) return self::$runtime_integrity_ok;
		self::$runtime_integrity_ok = false;
		self::$runtime_integrity_state = 'unavailable';

		if ( ! self::session_repair_supported_runtime() ) {
			self::$runtime_integrity_state = 'version_or_runtime_mismatch';
			return false;
		}
		if ( ! class_exists( 'MAD4B_SCP_Provider_Contracts' ) || ! method_exists( 'MAD4B_SCP_Provider_Contracts', 'runtime_status' ) ) {
			self::$runtime_integrity_state = 'provider_contract_unavailable';
			return false;
		}

		$status = MAD4B_SCP_Provider_Contracts::runtime_status( 'mcp_adapter', true );
		if ( ! is_array( $status ) ) {
			self::$runtime_integrity_state = 'provider_status_invalid';
			return false;
		}
		$integrity = isset( $status['runtime_integrity'] ) && is_array( $status['runtime_integrity'] ) ? $status['runtime_integrity'] : array();
		$verified = isset( $integrity['verified'] ) && is_array( $integrity['verified'] ) ? array_values( array_map( 'strval', $integrity['verified'] ) ) : array();
		$required_files = array(
			'includes/Transport/Infrastructure/HttpRequestHandler.php',
			'includes/Transport/Infrastructure/HttpSessionValidator.php',
			'includes/Transport/Infrastructure/RequestRouter.php',
			'includes/Transport/Infrastructure/SessionManager.php',
		);
		$all_transport_files_verified = empty( array_diff( $required_files, $verified ) );

		$runtime_version = self::stateful_runtime_version();
		$ok = '' !== $runtime_version
			&& isset( $status['status'] )
			&& 'certified' === $status['status']
			&& ! empty( $status['runtime_contract_ok'] )
			&& isset( $status['certified_version'], $status['installed_version'] )
			&& hash_equals( $runtime_version, (string) $status['certified_version'] )
			&& hash_equals( $runtime_version, (string) $status['installed_version'] )
			&& ! empty( $integrity['required'] )
			&& ! empty( $integrity['manifest_present'] )
			&& empty( $integrity['missing'] )
			&& empty( $integrity['mismatched'] )
			&& $all_transport_files_verified;

		self::$runtime_integrity_ok = $ok;
		self::$runtime_integrity_state = $ok ? 'certified_exact' : 'certification_or_integrity_drift';
		return $ok;
	}

	private static function session_meta_key() {
		if ( ! is_multisite() ) return self::SESSION_META_KEY;
		$blog_id = (int) get_current_blog_id();
		return $blog_id > 0 ? self::SESSION_META_KEY . '_' . $blog_id : self::SESSION_META_KEY;
	}

	private static function shadow_fingerprint( $session_id ) {
		return hash( 'sha256', (string) $session_id );
	}

	private static function shadow_key( $user_id, $session_id ) {
		$blog_id = is_multisite() ? max( 0, (int) get_current_blog_id() ) : 0;
		return 'mad4b_mcp_session_shadow_' . $blog_id . '_' . absint( $user_id ) . '_' . self::shadow_fingerprint( $session_id );
	}

	private static function shadow_tombstone_key( $user_id, $session_id ) {
		$blog_id = is_multisite() ? max( 0, (int) get_current_blog_id() ) : 0;
		return 'mad4b_mcp_session_deleted_' . $blog_id . '_' . absint( $user_id ) . '_' . self::shadow_fingerprint( $session_id );
	}

	private static function store_session_shadow( $user_id, $session_id, array $shadow ) {
		$user_id = absint( $user_id );
		if ( $user_id < 1 || ! self::valid_adapter_session_id( (string) $session_id ) ) return false;
		if ( get_transient( self::shadow_tombstone_key( $user_id, $session_id ) ) ) return false;
		$key = self::shadow_key( $user_id, $session_id );
		if ( ! set_transient( $key, $shadow, self::SESSION_SHADOW_TTL ) ) return false;
		if ( get_transient( self::shadow_tombstone_key( $user_id, $session_id ) ) ) {
			delete_transient( $key );
			return false;
		}
		return true;
	}

	private static function get_session_shadow( $user_id, $session_id ) {
		$user_id = absint( $user_id );
		if ( $user_id < 1 || ! self::valid_adapter_session_id( (string) $session_id ) || get_transient( self::shadow_tombstone_key( $user_id, $session_id ) ) ) return array();
		$shadow = get_transient( self::shadow_key( $user_id, $session_id ) );
		if ( ! is_array( $shadow ) ) return array();
		$captured_at = isset( $shadow['captured_at'] ) ? (int) $shadow['captured_at'] : 0;
		if ( $captured_at < time() - self::SESSION_SHADOW_TTL || $captured_at > time() + 30 ) {
			delete_transient( self::shadow_key( $user_id, $session_id ) );
			return array();
		}
		return $shadow;
	}


	private static function session_present_in_any_row( $user_id, $session_id ) {
		$user_id = absint( $user_id );
		if ( $user_id < 1 || ! self::valid_adapter_session_id( (string) $session_id ) ) return false;
		wp_cache_delete( $user_id, 'user_meta' );
		$rows = get_user_meta( $user_id, self::session_meta_key(), false );
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			if ( is_array( $row ) && isset( $row[ $session_id ] ) ) return true;
		}
		return false;
	}

	private static function forget_session_shadow( $user_id, $session_id ) {
		$user_id = absint( $user_id );
		if ( $user_id < 1 || ! self::valid_adapter_session_id( (string) $session_id ) ) return false;
		$shadow_key = self::shadow_key( $user_id, $session_id );
		$has_shadow = is_array( get_transient( $shadow_key ) );
		if ( ! $has_shadow && ! self::session_present_in_any_row( $user_id, $session_id ) ) return false;
		set_transient( self::shadow_tombstone_key( $user_id, $session_id ), 1, self::SESSION_DELETE_TOMBSTONE_TTL );
		delete_transient( $shadow_key );
		return true;
	}

	private static function request_route( $request ) {
		if ( ! is_object( $request ) || ! method_exists( $request, 'get_route' ) ) return '';
		return '/' . ltrim( rtrim( (string) $request->get_route(), '/' ), '/' );
	}

	private static function request_json( $request ) {
		if ( ! is_object( $request ) ) return array();
		if ( method_exists( $request, 'get_json_params' ) ) {
			$body = $request->get_json_params();
			if ( is_array( $body ) ) return $body;
		}
		if ( ! method_exists( $request, 'get_body' ) ) return array();
		$decoded = json_decode( (string) $request->get_body(), true );
		return is_array( $decoded ) ? $decoded : array();
	}

	private static function response_session_id( $response ) {
		$response = rest_ensure_response( $response );
		if ( ! ( $response instanceof WP_REST_Response ) || ! method_exists( $response, 'get_headers' ) ) return '';
		foreach ( (array) $response->get_headers() as $name => $value ) {
			if ( 'mcp-session-id' !== strtolower( (string) $name ) ) continue;
			$value = trim( is_array( $value ) ? (string) reset( $value ) : (string) $value );
			return strlen( $value ) <= 128 ? $value : '';
		}
		return '';
	}

	private static function minimal_initialize_params( $params ) {
		if ( ! is_array( $params ) ) return array();
		$protocol = isset( $params['protocolVersion'] ) && is_string( $params['protocolVersion'] ) ? trim( $params['protocolVersion'] ) : '';
		if ( '' === $protocol || strlen( $protocol ) > 64 || ! preg_match( '/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/', $protocol ) ) return array();
		// Adapter 0.6.1 session validation does not consume clientInfo or
		// capabilities after initialize. Keep only the negotiated protocol revision.
		return array( 'protocolVersion' => $protocol );
	}

	private static function current_subject_binding() {
		$mapped = class_exists( 'MAD4B_SCP_OAuth_Subject_User_Bridge' ) ? MAD4B_SCP_OAuth_Subject_User_Bridge::mapped_context() : array();
		$identity = class_exists( 'MAD4B_SCP_Identity_Context' ) ? MAD4B_SCP_Identity_Context::current() : array();
		if ( is_wp_error( $identity ) || ! is_array( $identity ) ) $identity = array();
		$user_id = isset( $mapped['wp_user_id'] ) ? absint( $mapped['wp_user_id'] ) : get_current_user_id();
		$subject = isset( $mapped['subject_fingerprint'] ) ? strtolower( (string) $mapped['subject_fingerprint'] ) : '';
		$profile = isset( $mapped['site_profile_digest'] ) ? strtolower( (string) $mapped['site_profile_digest'] ) : '';
		$client = isset( $identity['client_fingerprint'] ) ? strtolower( (string) $identity['client_fingerprint'] ) : '';
		return array(
			'wp_user_id' => $user_id,
			'subject_fingerprint' => $subject,
			'site_profile_digest' => $profile,
			'client_fingerprint' => $client,
		);
	}


	private static function valid_adapter_session_id( $session_id ) {
		return is_string( $session_id )
			&& 1 === preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i', $session_id );
	}

	private static function valid_session_record( $session ) {
		if ( ! is_array( $session ) || ! isset( $session['created_at'], $session['last_activity'], $session['client_params'] ) ) return false;
		if ( ! is_numeric( $session['created_at'] ) || ! is_numeric( $session['last_activity'] ) || ! is_array( $session['client_params'] ) ) return false;
		$created = (int) $session['created_at'];
		$activity = (int) $session['last_activity'];
		return $created > 0 && $activity >= $created && $activity <= time() + 300;
	}


	private static function adapter_visible_session_map( $user_id ) {
		$user_id = absint( $user_id );
		if ( $user_id < 1 ) return array();
		wp_cache_delete( $user_id, 'user_meta' );
		$visible = get_user_meta( $user_id, self::session_meta_key(), true );
		return is_array( $visible ) ? $visible : array();
	}

	private static function session_store_is_empty_for_first_initialize( $user_id ) {
		// Match Adapter 0.6.1 exactly: get_all_user_sessions() reads single=true.
		// Hidden duplicate rows must not make MAD4B disagree with the Adapter about
		// whether this request started from an empty visible session map.
		return empty( self::adapter_visible_session_map( $user_id ) );
	}

	private static function valid_session_map( array $sessions ) {
		foreach ( $sessions as $session_id => $session ) {
			if ( ! self::valid_adapter_session_id( $session_id ) || ! self::valid_session_record( $session ) ) return false;
		}
		return true;
	}

	private static function mutate_visible_session_map( $user_id, $callback ) {
		$user_id = absint( $user_id );
		if ( $user_id < 1 || ! is_callable( $callback ) ) return false;
		$key = self::session_meta_key();
		for ( $attempt = 0; $attempt < 5; $attempt++ ) {
			$previous = self::adapter_visible_session_map( $user_id );
			// Recovery never invents the first canonical map. Upstream initialize owns
			// that transition; MAD4B only repairs a session lost by its documented race.
			if ( empty( $previous ) || ! self::valid_session_map( $previous ) ) return false;
			$updated = call_user_func( $callback, $previous );
			if ( ! is_array( $updated ) || ! self::valid_session_map( $updated ) ) return false;
			if ( $updated === $previous ) return true;
			$stored = update_user_meta( $user_id, $key, $updated, $previous );
			if ( false === $stored ) continue;
			wp_cache_delete( $user_id, 'user_meta' );
			$readback = get_user_meta( $user_id, $key, true );
			if ( is_array( $readback ) && $readback === $updated ) return true;
		}
		return false;
	}

	private static function remove_session_from_all_rows( $user_id, $session_id ) {
		$user_id = absint( $user_id );
		if ( $user_id < 1 || ! self::valid_adapter_session_id( (string) $session_id ) ) return false;
		$key = self::session_meta_key();
		for ( $attempt = 0; $attempt < 5; $attempt++ ) {
			wp_cache_delete( $user_id, 'user_meta' );
			$rows = get_user_meta( $user_id, $key, false );
			if ( ! is_array( $rows ) ) return false;
			$found = false;
			foreach ( $rows as $row ) {
				if ( ! is_array( $row ) || ! isset( $row[ $session_id ] ) ) continue;
				$found = true;
				$updated = $row;
				unset( $updated[ $session_id ] );
				update_user_meta( $user_id, $key, $updated, $row );
			}
			if ( ! $found ) return true;
			wp_cache_delete( $user_id, 'user_meta' );
			$remaining = get_user_meta( $user_id, $key, false );
			$still_present = false;
			foreach ( is_array( $remaining ) ? $remaining : array() as $row ) {
				if ( is_array( $row ) && isset( $row[ $session_id ] ) ) { $still_present = true; break; }
			}
			if ( ! $still_present ) return true;
		}
		return false;
	}

	private static function repair_session_capacity() {
		$effective = (int) apply_filters( 'mcp_adapter_session_max_per_user', 32 );
		return max( 1, min( 32, $effective ) );
	}

	private static function ensure_session_record( $user_id, $session_id, array $client_params ) {
		if ( ! self::valid_adapter_session_id( (string) $session_id ) ) return false;
		if ( get_transient( self::shadow_tombstone_key( $user_id, $session_id ) ) ) return false;
		$now = time();
		$max_sessions = self::repair_session_capacity();
		$capacity_denied = false;
		$stored = self::mutate_visible_session_map( $user_id, static function ( array $sessions ) use ( $session_id, $client_params, $now, $max_sessions, &$capacity_denied ) {
			if ( isset( $sessions[ $session_id ] ) ) return $sessions;
			// Never evict or expire another Adapter session from the recovery layer.
			// The canonical SessionManager owns lifecycle cleanup. Repair is additive
			// only when bounded capacity is visibly available.
			if ( count( $sessions ) >= $max_sessions ) {
				$capacity_denied = true;
				return $sessions;
			}
			$sessions[ $session_id ] = array(
				'created_at' => $now,
				'last_activity' => $now,
				'client_params' => $client_params,
			);
			return $sessions;
		} );
		if ( ! $stored || $capacity_denied ) return false;
		if ( get_transient( self::shadow_tombstone_key( $user_id, $session_id ) ) ) {
			self::remove_session_record( $user_id, $session_id );
			return false;
		}
		return true;
	}

	private static function remove_session_record( $user_id, $session_id ) {
		return self::remove_session_from_all_rows( $user_id, $session_id );
	}

	private static function session_exists( $user_id, $session_id ) {
		$user_id = absint( $user_id );
		if ( $user_id < 1 || ! self::valid_adapter_session_id( (string) $session_id ) ) return false;
		$sessions = self::adapter_visible_session_map( $user_id );
		return isset( $sessions[ (string) $session_id ] ) && self::valid_session_record( $sessions[ (string) $session_id ] );
	}


	private static function first_empty_race_visible_candidate( $user_id, $captured_at ) {
		$captured_at = (int) $captured_at;
		if ( $captured_at < 1 ) return false;
		$sessions = self::adapter_visible_session_map( $user_id );
		$count = count( $sessions );
		if ( $count < 1 || $count > self::FIRST_EMPTY_RACE_MAX_VISIBLE_SESSIONS || ! self::valid_session_map( $sessions ) ) return false;
		// Concurrent empty-map initializers are created in the same short burst.
		// Permit a bounded multi-way race to converge, but refuse later lifecycle
		// recovery: every visible survivor must belong to the same creation burst.
		foreach ( $sessions as $session ) {
			$created_at = is_array( $session ) && isset( $session['created_at'] ) ? (int) $session['created_at'] : 0;
			if ( $created_at < 1 || abs( $created_at - $captured_at ) > self::FIRST_EMPTY_RACE_CREATION_SKEW_SECONDS ) return false;
		}
		return true;
	}

	private static function readonly_transport_request( array $body ) {
		$method = isset( $body['method'] ) && is_string( $body['method'] ) ? $body['method'] : '';
		if ( in_array( $method, array( 'tools/list', 'resources/list', 'resources/templates/list', 'prompts/list', 'ping' ), true ) ) return true;
		if ( 'tools/call' !== $method ) return false;
		$tool_name = isset( $body['params']['name'] ) && is_string( $body['params']['name'] ) ? trim( $body['params']['name'] ) : '';
		if ( '' === $tool_name || ! class_exists( 'MAD4B_SCP_Servers' ) || ! class_exists( '\\WP\\MCP\\Domain\\Utils\\McpNameSanitizer' ) ) return false;
		$candidates = method_exists( 'MAD4B_SCP_Servers', 'chatgpt_direct_read_transport_tools' ) ? MAD4B_SCP_Servers::chatgpt_direct_read_transport_tools() : array();
		foreach ( is_array( $candidates ) ? $candidates : array() as $ability_name ) {
			$ability_name = (string) $ability_name;
			$sanitized = \WP\MCP\Domain\Utils\McpNameSanitizer::sanitize_name( $ability_name );
			if ( is_wp_error( $sanitized ) || ! is_string( $sanitized ) || ! hash_equals( $sanitized, $tool_name ) ) continue;
			if ( ! function_exists( 'wp_has_ability' ) || ! function_exists( 'wp_get_ability' ) || ! wp_has_ability( $ability_name ) ) return false;
			$ability = wp_get_ability( $ability_name );
			if ( ! is_object( $ability ) || ! method_exists( $ability, 'get_meta' ) ) return false;
			$meta = $ability->get_meta();
			$annotations = isset( $meta['annotations'] ) && is_array( $meta['annotations'] ) ? $meta['annotations'] : array();
			return array_key_exists( 'readonly', $annotations ) && true === $annotations['readonly'];
		}
		return false;
	}

    /** Reuse the verified CIMD identity from the original OAuth provider. */
    private static function verified_reconnect_client() {
        if ( ! class_exists( 'MAD4B_SCP_OAuth_Resource_Bridge' )
            || ! MAD4B_SCP_OAuth_Resource_Bridge::verified_bearer_active()
            || ! is_callable( array( 'MAD4B_SCP_OAuth_Resource_Bridge', 'verified_bearer_trusted_chatgpt_client_id' ) ) ) return '';
        $id = MAD4B_SCP_OAuth_Resource_Bridge::verified_bearer_trusted_chatgpt_client_id();
        return is_string( $id ) ? $id : '';
    }

	public static function repair_or_forget_session( $result, $server, $request ) {
		if ( null !== $result || ! self::governed_nonproduction_transport() || ! self::session_repair_supported_runtime() ) return $result;
		if ( '/mcp/mad4b-chatgpt' !== self::request_route( $request ) ) return $result;
		$client = self::verified_reconnect_client();
        if ( '' === $client ) return $result;
		$method = method_exists( $request, 'get_method' ) ? strtoupper( (string) $request->get_method() ) : 'POST';
        // Legacy DELETE cleanup is user/session scoped rather than CIMD-bound.
        // Do not broaden that mutation to additional connector identities.
        if ( 'DELETE' === $method && ! hash_equals( self::CHATGPT_CLIENT_ID, $client ) ) return $result;
		$body = 'POST' === $method ? self::request_json( $request ) : array();
		if ( 'POST' === $method && 'initialize' === ( $body['method'] ?? '' ) ) {
			$key = self::request_scope_key( $request );
			$started_empty = self::session_store_is_empty_for_first_initialize( get_current_user_id() );
			$eligible = '' !== $key && $started_empty && self::certified_adapter_runtime_integrity_ok();
			if ( '' !== $key ) self::$initialize_empty_requests[ $key ] = $eligible;
			if ( $started_empty && ! $eligible ) self::$session_repair_state = 'runtime_integrity_gate_blocked';
			return $result;
		}
		$session_id = method_exists( $request, 'get_header' ) ? trim( (string) $request->get_header( 'mcp-session-id' ) ) : '';
		if ( '' === $session_id || strlen( $session_id ) > 128 ) return $result;
		if ( 'DELETE' === $method ) {
			// No shadow/tombstone edits on a runtime that lacks verified
			// provider artifact and Transport integrity.
			if ( ! self::certified_adapter_runtime_integrity_ok() ) return $result;
			$user_id = get_current_user_id();
			if ( ! self::valid_adapter_session_id( $session_id ) ) return $result;
			$tracked = self::forget_session_shadow( $user_id, $session_id );
			$key = self::request_scope_key( $request );
			if ( $tracked && '' !== $key ) self::$delete_cleanup_requests[ $key ] = array(
				'user_id' => $user_id,
				'session_id' => $session_id,
			);
			self::$session_repair_state = $tracked ? 'delete_tombstoned_pending_adapter' : 'delete_without_recovery_state';
			return $result;
		}
		if ( 'POST' !== $method ) return $result;
		$user_id = get_current_user_id();
		$shadow = self::get_session_shadow( $user_id, $session_id );
		if ( empty( $shadow['client_params'] ) || ! is_array( $shadow['client_params'] ) ) return $result;
		// Mutation requests never enter session repair. The canonical Adapter
		// validates their existing session and the normal governance path decides
		// execution; this layer cannot make a mutation request more executable.
		if ( ! self::readonly_transport_request( $body ) ) return $result;
		$binding = self::current_subject_binding();
		$bound_user_id = isset( $binding['wp_user_id'] ) ? absint( $binding['wp_user_id'] ) : 0;
		if ( $bound_user_id !== $user_id || $user_id < 1 ) return $result;
		if ( (int) ( $shadow['wp_user_id'] ?? 0 ) !== $user_id ) return $result;
		foreach ( array( 'subject_fingerprint', 'site_profile_digest', 'client_fingerprint' ) as $key ) {
			$expected = isset( $shadow[ $key ] ) ? strtolower( (string) $shadow[ $key ] ) : '';
			$current = isset( $binding[ $key ] ) ? strtolower( (string) $binding[ $key ] ) : '';
			if ( '' === $expected || '' === $current || ! hash_equals( $expected, $current ) ) return $result;
		}
		if ( self::session_exists( $user_id, $session_id ) ) {
			self::schedule_shadow_retirement( $request, $user_id, $session_id );
			return $result;
		}
		if ( ! self::first_empty_race_visible_candidate( $user_id, (int) ( $shadow['captured_at'] ?? 0 ) ) ) {
			delete_transient( self::shadow_key( $user_id, $session_id ) );
			self::$session_repair_state = 'not_first_empty_race_shape';
			return $result;
		}
		if ( ! self::certified_adapter_runtime_integrity_ok() ) {
			delete_transient( self::shadow_key( $user_id, $session_id ) );
			self::$session_repair_state = 'runtime_integrity_gate_blocked';
			return $result;
		}
		if ( ! self::ensure_session_record( $user_id, $session_id, $shadow['client_params'] ) ) {
			self::$session_repair_state = 'rehydration_failed';
			return $result;
		}
		self::schedule_shadow_retirement( $request, $user_id, $session_id );
		self::$session_repair_state = 'rehydrated_read_session';
		return $result;
	}


	private static function schedule_shadow_retirement( $request, $user_id, $session_id ) {
		$key = self::request_scope_key( $request );
		if ( '' === $key || absint( $user_id ) < 1 || ! self::valid_adapter_session_id( (string) $session_id ) ) return;
		self::$shadow_retire_requests[ $key ] = array(
			'user_id' => absint( $user_id ),
			'session_id' => (string) $session_id,
		);
	}

	public static function finalize_session_shadow( $response, $server, $request ) {
		$key = self::request_scope_key( $request );
		if ( '' === $key || empty( self::$shadow_retire_requests[ $key ] ) || ! is_array( self::$shadow_retire_requests[ $key ] ) ) return $response;
		$pending = self::$shadow_retire_requests[ $key ];
		unset( self::$shadow_retire_requests[ $key ] );
		$user_id = isset( $pending['user_id'] ) ? absint( $pending['user_id'] ) : 0;
		$session_id = isset( $pending['session_id'] ) ? (string) $pending['session_id'] : '';
		if ( $user_id < 1 || ! self::valid_adapter_session_id( $session_id ) ) return $response;
		$transport_bound = class_exists( 'MAD4B_SCP_Transport_Context' )
			&& method_exists( 'MAD4B_SCP_Transport_Context', 'current_server_id' )
			&& 'mad4b-chatgpt' === MAD4B_SCP_Transport_Context::current_server_id();
		$response_obj = rest_ensure_response( $response );
		$adapter_success = $response_obj instanceof WP_REST_Response && 200 === (int) $response_obj->get_status();
		if ( $transport_bound && $adapter_success ) {
			delete_transient( self::shadow_key( $user_id, $session_id ) );
			self::$session_repair_state = 'first_read_confirmed_shadow_retired';
		}
		return $response;
	}

	public static function finalize_deleted_session( $response, $server, $request ) {
		$key = self::request_scope_key( $request );
		if ( '' === $key || empty( self::$delete_cleanup_requests[ $key ] ) || ! is_array( self::$delete_cleanup_requests[ $key ] ) ) return $response;
		$pending = self::$delete_cleanup_requests[ $key ];
		unset( self::$delete_cleanup_requests[ $key ] );
		$user_id = isset( $pending['user_id'] ) ? absint( $pending['user_id'] ) : 0;
		$session_id = isset( $pending['session_id'] ) ? (string) $pending['session_id'] : '';
		if ( $user_id < 1 || ! self::valid_adapter_session_id( $session_id ) ) return $response;
		$transport_bound = class_exists( 'MAD4B_SCP_Transport_Context' )
			&& method_exists( 'MAD4B_SCP_Transport_Context', 'current_server_id' )
			&& 'mad4b-chatgpt' === MAD4B_SCP_Transport_Context::current_server_id();
		$response_obj = rest_ensure_response( $response );
		$adapter_success = $response_obj instanceof WP_REST_Response && 200 === (int) $response_obj->get_status();
		if ( ! $transport_bound || ! $adapter_success ) {
			self::$session_repair_state = 'delete_cleanup_skipped_without_adapter_success';
			return $response;
		}
		$cleaned = self::remove_session_from_all_rows( $user_id, $session_id );
		self::$session_repair_state = $cleaned ? 'delete_finalized_after_adapter' : 'delete_hidden_cleanup_failed';
		// Preserve the canonical Adapter response verbatim. This callback performs
		// only duplicate-row cleanup after the Adapter has handled termination.
		return $response;
	}

	public static function capture_initialized_session( $response, $server, $request ) {
		if ( ! self::governed_nonproduction_transport() || ! self::session_repair_supported_runtime() || '/mcp/mad4b-chatgpt' !== self::request_route( $request ) ) return $response;
		if ( '' === self::verified_reconnect_client() ) return $response;
		$body = self::request_json( $request );
		if ( 'initialize' !== ( $body['method'] ?? '' ) ) return $response;
		$key = self::request_scope_key( $request );
		$started_empty = '' !== $key && ! empty( self::$initialize_empty_requests[ $key ] );
		if ( ! $started_empty ) {
			self::$session_repair_state = 'initialize_not_first_empty_transition';
			return $response;
		}
		$response_obj = rest_ensure_response( $response );
		if ( ! ( $response_obj instanceof WP_REST_Response ) || 200 !== (int) $response_obj->get_status() ) return $response;
		$session_id = self::response_session_id( $response_obj );
		$params = isset( $body['params'] ) ? self::minimal_initialize_params( $body['params'] ) : array();
		if ( '' === $session_id || empty( $params ) ) return $response;
		$binding = self::current_subject_binding();
		$user_id = isset( $binding['wp_user_id'] ) ? absint( $binding['wp_user_id'] ) : 0;
		if ( $user_id < 1 ) return $response;
		$shadow = array(
			'wp_user_id' => $user_id,
			'subject_fingerprint' => isset( $binding['subject_fingerprint'] ) ? strtolower( (string) $binding['subject_fingerprint'] ) : '',
			'site_profile_digest' => isset( $binding['site_profile_digest'] ) ? strtolower( (string) $binding['site_profile_digest'] ) : '',
			'client_fingerprint' => isset( $binding['client_fingerprint'] ) ? strtolower( (string) $binding['client_fingerprint'] ) : '',
			'client_params' => $params,
			'captured_at' => time(),
			'raw_session_id_stored' => false,
			'oauth_client_bound' => true,
			'authority_created' => false,
		);
		if ( '' === $shadow['subject_fingerprint'] || '' === $shadow['site_profile_digest'] || 1 !== preg_match( '/^[a-f0-9]{64}$/', $shadow['client_fingerprint'] ) ) return $response;
		if ( ! self::store_session_shadow( $user_id, $session_id, $shadow ) ) return $response;
		if ( self::session_exists( $user_id, $session_id ) ) {
			self::$session_repair_state = 'initialized_session_present';
			return $response;
		}
		if ( ! self::first_empty_race_visible_candidate( $user_id, (int) $shadow['captured_at'] ) ) {
			delete_transient( self::shadow_key( $user_id, $session_id ) );
			self::$session_repair_state = 'initialized_session_missing_outside_first_race_shape';
			return $response;
		}
		self::$session_repair_state = self::ensure_session_record( $user_id, $session_id, $params )
			? 'initialized_session_race_repaired'
			: 'initialized_session_race_repair_failed';
		return $response;
	}

	public static function session_repair_status() {
		return array(
			'contract' => self::CONTRACT,
			'state' => self::$session_repair_state,
			'shadow_ttl_seconds' => self::SESSION_SHADOW_TTL,
			'shadow_key_contains_session_fingerprint_only' => true,
			'shadow_storage_per_session' => true,
			'shadow_cross_session_lost_update_possible' => false,
			'shadow_hard_count_bound' => false,
			'shadow_admission_first_empty_transition_only' => true,
			'sequential_reconnect_shadow_growth_possible' => false,
			'shadow_ttl_bounded' => true,
			'shadow_retired_after_first_adapter_success' => true,
			'shadow_retained_after_failed_first_read' => true,
			'shadow_discarded_outside_first_race_shape' => true,
			'delete_tombstone_blocks_shadow_resurrection' => true,
			'delete_tombstone_requires_existing_session_or_shadow' => true,
			'random_delete_tombstone_allocation_enabled' => false,
			'delete_tombstone_ttl_seconds' => self::SESSION_DELETE_TOMBSTONE_TTL,
			'delete_tombstone_outlives_shadow' => self::SESSION_DELETE_TOMBSTONE_TTL > self::SESSION_SHADOW_TTL,
			'post_shadow_write_tombstone_rechecked' => true,
			'delete_tombstone_bound_to_site_user_session' => true,
			'post_cas_delete_tombstone_rechecked' => true,
			'raw_session_id_persisted_in_shadow' => false,
			'canonical_adapter_session_store_used_for_repair' => true,
			'initialize_params_minimized' => true,
			'initialize_capabilities_persisted_in_shadow' => false,
			'initialize_client_info_persisted_in_shadow' => false,
			'initialize_shadow_fields' => array( 'protocolVersion' ),
			'first_session_race_repair_configured' => self::governed_nonproduction_transport() && self::session_repair_supported_runtime(),
			'first_session_race_repair_enabled' => true === self::$runtime_integrity_ok,
			'repair_scope_first_empty_transition_only' => true,
			'bounded_multiway_first_empty_race_repair' => true,
			'general_expiry_or_eviction_rehydration_enabled' => false,
			'first_empty_race_visible_map_shape_required' => true,
			'first_empty_race_visible_map_max_sessions' => self::FIRST_EMPTY_RACE_MAX_VISIBLE_SESSIONS,
			'first_empty_race_creation_skew_seconds' => self::FIRST_EMPTY_RACE_CREATION_SKEW_SECONDS,
			'version_only_repair_authority_allowed' => false,
			'certified_stateful_adapter_version' => self::stateful_runtime_version(),
			'exact_adapter_version_required' => false,
			'runtime_version_must_match_certified_and_installed' => true,
			'certified_runtime_integrity_required' => true,
			'runtime_integrity_checked_only_on_candidate_repair_paths' => true,
			'runtime_integrity_transport_file_count' => 4,
			'runtime_integrity_state' => self::$runtime_integrity_state,
			'rehydration_read_only' => true,
			'rehydration_requires_runtime_readonly_annotation' => true,
			'notifications_do_not_trigger_rehydration' => true,
			'mutation_session_rehydration_enabled' => false,
			'rehydration_respects_session_capacity' => true,
			'repair_never_evicts_existing_adapter_session' => true,
			'repair_capacity_ceiling' => 32,
			'repair_uses_upstream_session_capacity' => true,
			'repair_uses_custom_lock' => false,
			'empty_only_session_meta_repair_allowed' => false,
			'repair_matches_adapter_single_meta_visibility' => true,
			'duplicate_nonempty_rows_union_enabled' => false,
			'delete_removes_target_from_all_duplicate_rows' => true,
			'delete_cleanup_runs_after_adapter_dispatch' => true,
			'delete_cleanup_requires_exact_transport_binding' => true,
			'delete_cleanup_requires_adapter_http_200' => true,
			'delete_response_preserved' => true,
			'delete_pre_dispatch_removes_canonical_session' => false,
			'repair_readback_verified' => true,
			'session_id_shape_pinned_to_adapter_uuid_v4' => true,
			'existing_session_records_shape_validated' => true,
			'session_exists_matches_adapter_visible_meta_row' => true,
			'steady_state_user_meta_read_after_shadow_expiry' => false,
			'delete_forgets_shadow' => true,
			'oauth_client_bound' => true,
			'authority_created' => false,
		);
	}

	public static function register_category() {
		if ( ! function_exists( 'wp_register_ability_category' ) ) return;
		wp_register_ability_category( 'mad4b-governance', array(
			'label' => 'MAD4B Governance',
			'description' => 'Read-only governance, enrollment and reconnect diagnostics.',
		) );
	}

	public static function register_abilities() {
		if ( ! function_exists( 'wp_register_ability' ) || ! function_exists( 'wp_has_ability' ) ) return;
		if ( ! wp_has_ability( 'mad4b/reconnect-readiness' ) ) {
			wp_register_ability( 'mad4b/reconnect-readiness', array(
				'label' => 'MAD4B Reconnect Readiness',
				'description' => 'Inspect exact ChatGPT Site Profile, OAuth and MCP reconnect readiness without changing authority.',
				'category' => 'mad4b-governance',
				'execute_callback' => array( __CLASS__, 'reconnect_status' ),
				'permission_callback' => class_exists( 'MAD4B_SCP_Policy' ) ? array( 'MAD4B_SCP_Policy', 'can_read' ) : '__return_false',
				'input_schema' => array( 'type' => 'object', 'properties' => array(), 'additionalProperties' => false ),
				'output_schema' => array( 'type' => 'object', 'additionalProperties' => true ),
				'meta' => array(
					'public' => false,
					'show_in_rest' => false,
					'mcp' => array( 'public' => false, 'type' => 'tool', 'surface' => 'read' ),
					'annotations' => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ),
				),
			) );
		}
		if ( ! wp_has_ability( 'mad4b/governance-bootstrap-status' ) ) {
			wp_register_ability( 'mad4b/governance-bootstrap-status', array(
				'label' => 'MAD4B Governance Bootstrap Status',
				'description' => 'Distinguish governance schema readiness from append-only audit readiness without mutation.',
				'category' => 'mad4b-governance',
				'execute_callback' => array( 'MAD4B_SCP_Upgrade_Continuity', 'governance_status' ),
				'permission_callback' => class_exists( 'MAD4B_SCP_Policy' ) ? array( 'MAD4B_SCP_Policy', 'can_read' ) : '__return_false',
				'input_schema' => array( 'type' => 'object', 'properties' => array(), 'additionalProperties' => false ),
				'output_schema' => array( 'type' => 'object', 'additionalProperties' => true ),
				'meta' => array(
					'public' => false,
					'show_in_rest' => false,
					'mcp' => array( 'public' => false, 'type' => 'tool', 'surface' => 'read' ),
					'annotations' => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ),
				),
			) );
		}
	}

	private static function restart_grace_status() {
		if ( ! class_exists( 'MAD4B_SCP_Runtime_Convergence' ) || ! method_exists( 'MAD4B_SCP_Runtime_Convergence', 'restart_grace_status' ) ) {
			return array( 'active' => false, 'retry_after_seconds' => 0, 'state' => '' );
		}
		$status = MAD4B_SCP_Runtime_Convergence::restart_grace_status();
		return is_array( $status ) ? $status : array( 'active' => false, 'retry_after_seconds' => 0, 'state' => '' );
	}

	private static function maintenance_lease_status() {
		if ( ! class_exists( 'MAD4B_SCP_Runtime_Convergence' ) || ! method_exists( 'MAD4B_SCP_Runtime_Convergence', 'maintenance_lease_status' ) ) {
			return array( 'active' => false, 'retry_after_seconds' => 0, 'owner' => '' );
		}
		$status = MAD4B_SCP_Runtime_Convergence::maintenance_lease_status();
		return is_array( $status ) ? $status : array( 'active' => false, 'retry_after_seconds' => 0, 'owner' => '' );
	}

	public static function add_restart_retry_header( $response, $server, $request ) {
		unset( $server, $request );
		if ( ! is_object( $response ) || ! method_exists( $response, 'get_data' ) || ! method_exists( $response, 'header' ) ) return $response;
		$data = $response->get_data();
		$code = is_array( $data ) && isset( $data['code'] ) ? sanitize_key( (string) $data['code'] ) : '';
		if ( ! in_array( $code, array( 'mad4b_mcp_runtime_restart_grace', 'mad4b_mcp_runtime_maintenance_busy' ), true ) ) return $response;
		$details = is_array( $data ) && isset( $data['data'] ) && is_array( $data['data'] ) ? $data['data'] : array();
		$retryable = ! array_key_exists( 'retryable', $details ) || ! empty( $details['retryable'] );
		$retry = isset( $details['retry_after_seconds'] ) ? min( 120, absint( $details['retry_after_seconds'] ) ) : 0;
		if ( $retryable && $retry > 0 ) $response->header( 'Retry-After', (string) $retry );
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}

	public static function reconnect_status() {
		$profile = class_exists( 'MAD4B_SCP_Site_Profile' ) ? MAD4B_SCP_Site_Profile::status() : array();
		$portable = class_exists( 'MAD4B_SCP_Portable_Readonly_Connection' ) ? MAD4B_SCP_Portable_Readonly_Connection::status() : array();
		$portable_ready = ! empty( $portable['effective'] );
		$local = class_exists( 'MAD4B_SCP_Local_OAuth_Server' ) && method_exists( 'MAD4B_SCP_Local_OAuth_Server', 'runtime_identity_status' )
			? MAD4B_SCP_Local_OAuth_Server::runtime_identity_status()
			: array();
		$bridge = class_exists( 'MAD4B_SCP_OAuth_Resource_Bridge' ) && method_exists( 'MAD4B_SCP_OAuth_Resource_Bridge', 'runtime_identity_status' )
			? MAD4B_SCP_OAuth_Resource_Bridge::runtime_identity_status()
			: array();
		$chatgpt = class_exists( 'MAD4B_SCP_MCP_Registration_Bridge' )
			&& method_exists( 'MAD4B_SCP_MCP_Registration_Bridge', 'server_registration_identity_status' )
			? MAD4B_SCP_MCP_Registration_Bridge::server_registration_identity_status( 'mad4b-chatgpt' )
			: array(
				'actual_registered' => false,
				'identity_ready' => false,
				'state' => 'not_ready',
				'blocking_registration_error' => 'mcp_chatgpt_not_registered',
				'deep_registration_deferred' => false,
			);
		$bridge_registration = class_exists( 'MAD4B_SCP_MCP_Registration_Bridge' ) ? MAD4B_SCP_MCP_Registration_Bridge::status() : array();
		$blockers = array();
		$restart_grace = self::restart_grace_status();
		// Operator/read-ability projection only: inspect Cron scheduling here, never
		// on the pre-auth MCP request guard or in a background retry loop.
		if ( ! empty( $restart_grace['active'] ) ) {
			$passive_admin = class_exists( 'MAD4B_SCP_MCP_Request_Scope', false )
				&& method_exists( 'MAD4B_SCP_MCP_Request_Scope', 'current_request_is_passive_admin_hotpath' )
				&& MAD4B_SCP_MCP_Request_Scope::current_request_is_passive_admin_hotpath();
			if ( $passive_admin ) {
				$restart_grace['resume_cron_inspection_deferred'] = true;
			} else {
				$next = class_exists( 'MAD4B_SCP_Runtime_Convergence' ) && function_exists( 'wp_next_scheduled' )
					? wp_next_scheduled( MAD4B_SCP_Runtime_Convergence::CRON_HOOK ) : false;
				$restart_grace['resume_cron_inspection_deferred'] = false;
				$restart_grace['resume_cron_scheduled'] = false !== $next;
				$restart_grace['resume_cron_next_at_unix'] = false === $next ? 0 : absint( $next );
				$restart_grace['resume_cron_overdue_seconds'] = false === $next ? null : max( 0, time() - (int) $next );
				$restart_grace['wp_cron_disabled'] = defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON;
			}
			$blockers[] = 'runtime_restart_grace';
		}
		$maintenance_lease = self::maintenance_lease_status();
		if ( ! empty( $maintenance_lease['active'] ) ) $blockers[] = 'runtime_maintenance_busy';

		if ( ! $portable_ready ) {
			if ( empty( $profile['configured'] ) ) $blockers[] = 'site_profile_unconfigured';
			if ( empty( $profile['environment_match'] ) ) $blockers[] = 'site_profile_environment_drift';
			if ( empty( $profile['origin_match'] ) ) $blockers[] = 'site_profile_origin_drift';
			if ( ! class_exists( 'MAD4B_SCP_Site_Profile' ) || ! MAD4B_SCP_Site_Profile::oauth_enabled() ) $blockers[] = 'site_profile_oauth_disabled';
			if ( ! class_exists( 'MAD4B_SCP_Site_Profile' ) || ! MAD4B_SCP_Site_Profile::managed_runtime_enabled() ) $blockers[] = 'site_profile_managed_runtime_disabled';
		}
		if ( empty( $bridge['effective'] ) ) $blockers[] = 'oauth_resource_bridge_not_effective';
		if ( empty( $chatgpt['identity_ready'] ) ) {
			$blockers[] = ! empty( $chatgpt['blocking_registration_error'] )
				? sanitize_key( (string) $chatgpt['blocking_registration_error'] )
				: 'mcp_chatgpt_not_registered';
		}
		$blockers = array_values( array_unique( array_filter( array_map( 'sanitize_key', $blockers ) ) ) );

		return array(
			'contract' => self::CONTRACT,
			'ready' => empty( $blockers ),
			'blockers' => $blockers,
			'resource' => self::resource_identifier(),
			'oauth_authorize_url' => ! empty( $local['effective'] ) ? untrailingslashit( home_url( '/oauth/mcp/authorize' ) ) : '',
			'site_profile' => self::bounded_profile( $profile ),
			'connection_mode' => $portable_ready ? 'portable_readonly' : 'site_profile',
			'portable_readonly_effective' => $portable_ready,
			'local_oauth_effective' => ! empty( $local['effective'] ),
			'oauth_authority_mode' => isset( $bridge['authority_mode'] ) ? sanitize_key( (string) $bridge['authority_mode'] ) : '',
			'oauth_resource_bridge_effective' => ! empty( $bridge['effective'] ),
			'local_oauth_required_for_reconnect' => false,
			'chatgpt_registered' => ! empty( $chatgpt['actual_registered'] ),
			'chatgpt_registration_observed' => ! empty( $chatgpt['actual_registered'] ),
			'chatgpt_registration_identity_ready' => ! empty( $chatgpt['identity_ready'] ),
			'chatgpt_registration_projection' => isset( $chatgpt['state'] ) ? sanitize_key( (string) $chatgpt['state'] ) : '',
			'chatgpt_registration_deep_check_deferred' => ! empty( $chatgpt['deep_registration_deferred'] ),
			'chatgpt_error' => isset( $chatgpt['blocking_registration_error'] ) ? sanitize_key( (string) $chatgpt['blocking_registration_error'] ) : '',
			'missed_rest_recovery_state' => isset( $bridge_registration['missed_rest_recovery_state'] ) ? sanitize_key( (string) $bridge_registration['missed_rest_recovery_state'] ) : '',
			'missed_rest_recovery_blocker' => isset( $bridge_registration['missed_rest_recovery_blocker'] ) ? sanitize_key( (string) $bridge_registration['missed_rest_recovery_blocker'] ) : '',
			'session_continuity' => self::session_continuity_policy(),
			'restart_grace' => $restart_grace,
			'runtime_maintenance' => $maintenance_lease,
			'session_repair' => self::session_repair_status(),
			'upgrade_recovery' => class_exists( 'MAD4B_SCP_Upgrade_Continuity' ) ? MAD4B_SCP_Upgrade_Continuity::recovery_status() : array(),
			'write_auto_enabled' => false,
			'production_authority_auto_enabled' => false,
			'breakglass_auto_enabled' => false,
			'reconnect_status_projection' => 'runtime_identity',
			'deep_oauth_status_deferred' => true,
		);
	}


	private static function preauth_reconnect_blockers() {
		$blockers = array();
		$profile = class_exists( 'MAD4B_SCP_Site_Profile' ) ? MAD4B_SCP_Site_Profile::status() : array();
		$portable_ready = class_exists( 'MAD4B_SCP_Portable_Readonly_Connection' ) && MAD4B_SCP_Portable_Readonly_Connection::effective();
		if ( ! $portable_ready ) {
			if ( empty( $profile['configured'] ) ) $blockers[] = 'site_profile_unconfigured';
			if ( empty( $profile['environment_match'] ) ) $blockers[] = 'site_profile_environment_drift';
			if ( empty( $profile['origin_match'] ) ) $blockers[] = 'site_profile_origin_drift';
			if ( ! class_exists( 'MAD4B_SCP_Site_Profile' ) || ! MAD4B_SCP_Site_Profile::oauth_enabled() ) $blockers[] = 'site_profile_oauth_disabled';
			if ( ! class_exists( 'MAD4B_SCP_Site_Profile' ) || ! MAD4B_SCP_Site_Profile::managed_runtime_enabled() ) $blockers[] = 'site_profile_managed_runtime_disabled';
		}
		$registrations = class_exists( 'MAD4B_SCP_Servers' ) ? MAD4B_SCP_Servers::registration_status() : array();
		$chatgpt = isset( $registrations['mad4b-chatgpt'] ) && is_array( $registrations['mad4b-chatgpt'] ) ? $registrations['mad4b-chatgpt'] : array();
		if ( empty( $chatgpt['registered'] ) ) $blockers[] = ! empty( $chatgpt['error'] ) ? sanitize_key( (string) $chatgpt['error'] ) : 'mcp_chatgpt_not_registered';
		return array_values( array_unique( array_filter( array_map( 'sanitize_key', $blockers ) ) ) );
	}

	public static function guard_mcp_authenticated_rest_dispatch( $result, $server, $request ) {
		if ( null !== $result || ! is_object( $request ) || ! method_exists( $request, 'get_route' ) ) return $result;
		$route = '/' . ltrim( rtrim( (string) $request->get_route(), '/' ), '/' );
		if ( '/mcp/mad4b-chatgpt' !== $route || ! method_exists( $request, 'get_header' ) ) return $result;
		$authorization = trim( (string) $request->get_header( 'authorization' ) );
		if ( '' === $authorization ) return $result;
		// OAuth already rejected the invalid token or mapped its approved subject.
		// The late check still enforces restart, maintenance and reconnect gates.
		return self::guard_mcp_rest_dispatch( $result, $server, $request, true );
	}


	/**
	 * Allow *only* explicitly classified read/diagnostic MCP methods for an
	 * already authenticated ChatGPT subject when the sole stale-checkpoint
	 * obstacle is the independent Staging write-owner gate. Write tools must
	 * still receive restart_grace until the actual authority is reconciled.
	 * This is a transport admission, not a tool ability permission grant.
	 */
	/**
	 * A historical self-update checkpoint may outlive its own build. Pending
	 * Skills or an obsolete native update offer must not prevent authenticated
	 * diagnosis and the exact owner/apply operation from repairing the site.
	 * This never certifies those dependencies as ready and never authorizes
	 * target execution. The current build must have valid disk provenance.
	 */
	private static function historical_exact_package_recovery_lane( $grace, $capability_scoped = false ) {
		if ( ! is_array($grace) || empty($grace['active'])
			|| empty($grace['persisted_checkpoint_pending'])
			|| 'pending_manual_resume' !== ($grace['state']??null)
			|| empty($grace['resume_blocker'])
			|| ! empty($grace['exact_runtime_identity_match'])
			|| ! empty($grace['quiet_period_active'])
			|| ! is_int($grace['checkpoint_age_seconds']??null)
			|| $grace['checkpoint_age_seconds'] < 60
			|| ! class_exists('MAD4B_SCP_Environment',false)
			|| ( ! $capability_scoped && 'staging' !== MAD4B_SCP_Environment::effective() )
			|| ! class_exists('MAD4B_SCP_Site_Profile',false)
			|| ! MAD4B_SCP_Site_Profile::origin_enrolled()
			|| ! class_exists('MAD4B_SCP_OAuth_Resource_Bridge',false)
			|| ! MAD4B_SCP_OAuth_Resource_Bridge::verified_bearer_active()
			|| ! class_exists('MAD4B_SCP_Local_OAuth_Server',false)
			|| ! MAD4B_SCP_OAuth_Resource_Bridge::verified_bearer_client_is(
				MAD4B_SCP_Local_OAuth_Server::CHATGPT_CIMD_CLIENT_ID )
			|| ! class_exists('MAD4B_SCP_Live_Acceptance_Observer',false)
			|| ! method_exists('MAD4B_SCP_Live_Acceptance_Observer','build_provenance_status') ) return false;
		$current = $grace['current_identity']??array();
		$target = $grace['target_identity']??array();
		if ( ! is_array($current) || ! is_array($target) ) return false;
		$source = (string)($current['source_commit_sha']??'');
		$previous = (string)($target['source_commit_sha']??'');
		if ( ! preg_match('/^[a-f0-9]{40}$/D',$source)
			|| ! preg_match('/^[a-f0-9]{40}$/D',$previous)
			|| hash_equals($source,$previous) ) return false;
		$verified = MAD4B_SCP_Live_Acceptance_Observer::build_provenance_status();
		if ( ! is_array($verified) || empty($verified['runtime_manifest_match']) || ! empty($verified['stale']) ) return false;
		foreach( array('source_commit_sha','build_fingerprint','package_manifest_digest') as $key ) {
			if ( empty($current[$key]) || empty($verified[$key])
				|| ! is_string($current[$key]) || ! is_string($verified[$key])
				|| ! hash_equals($current[$key],$verified[$key]) ) return false;
		}
		if ( $capability_scoped ) {
			foreach ( array( 'artifact_identity', 'version' ) as $field ) {
				if ( empty( $current[$field] ) || empty( $verified[$field] )
					|| ! is_string( $current[$field] ) || ! is_string( $verified[$field] )
					|| ! hash_equals( $current[$field], $verified[$field] ) ) return false;
			}
		}
		return true;
	}

	/** Allow authenticated diagnostics when a legacy checkpoint lacks build provenance.
	 * Never admit data exports, mutation, or tool execution on this recovery lane. */
	private static function unproven_runtime_diagnostic_admission( $request, $grace, $post_auth_phase ) {
		if ( ! $post_auth_phase || empty( $grace['active'] )
			|| empty( $grace['missing_build_provenance'] )
			|| 'pending_manual_resume' !== ( $grace['state'] ?? '' )
			|| ! function_exists( 'is_user_logged_in' ) || ! is_user_logged_in()
			|| ! function_exists( 'current_user_can' ) || ! current_user_can( 'read' )
			|| ! is_object( $request ) || ! method_exists( $request, 'get_json_params' ) ) return false;
		$rpc = $request->get_json_params();
		if ( ! is_array( $rpc ) || ! is_string( $rpc['method'] ?? null ) ) return false;
		if ( in_array( $rpc['method'], array( 'initialize', 'notifications/initialized', 'ping', 'tools/list' ), true ) ) return true;
		if ( 'tools/call' !== $rpc['method'] || ! is_array( $rpc['params'] ?? null ) ) return false;
		return in_array( $rpc['params']['name'] ?? null, array(
			'mad4b-site-info', 'mad4b-site-profile-status',
			// A stale self-update checkpoint must not block authenticated, read-only
			// catalog discovery. These tools do not resume updates or grant writes.
			'mad4b-tool-discover', 'mad4b-tool-info', 'mad4b-operation-discover',
			'mad4b-chatgpt-tool-projection-status', 'mad4b-chatgpt-tool-projection-discover',
			'mad4b-session-safe-diagnostics', 'mad4b-runtime-gates-handshake',
		), true );
	}

	/** Independent historical read admission, not an execution permission.
	 * The existing OAuth/registration/maintenance and per-tool guards still run. */
	private static function capability_scoped_verified_read_admission( $request, $grace, $post_auth_phase ) {
		if ( ! $post_auth_phase || empty( $grace['historical_capability_read_safe'] )
			|| ! function_exists( 'is_user_logged_in' ) || ! is_user_logged_in()
			|| ! function_exists( 'current_user_can' ) || ! current_user_can( 'read' )
			|| ! is_object( $request ) || ! method_exists( $request, 'get_json_params' )
			|| ! class_exists( 'MAD4B_SCP_Site_Profile', false )
			|| ! MAD4B_SCP_Site_Profile::site_urls_match_enrollment()
			|| ! MAD4B_SCP_Site_Profile::user_is_enrolled( get_current_user_id() ) ) return false;
		$rpc = $request->get_json_params();
		if ( ! is_array( $rpc ) || ! is_string( $rpc['method'] ?? null ) ) return false;
		$protocol = in_array( $rpc['method'], array( 'initialize', 'notifications/initialized', 'ping', 'tools/list' ), true );
		$read = 'tools/call' === $rpc['method'] && is_array( $rpc['params'] ?? null )
			&& in_array( $rpc['params']['name'] ?? null, array(
				'mad4b-site-info', 'mad4b-site-profile-status', 'mad4b-tool-discover',
				'mad4b-tool-info', 'mad4b-read-execute', 'mad4b-session-safe-diagnostics',
				'mad4b-runtime-gates-handshake',
			), true );
		return ( $protocol || $read ) && self::historical_exact_package_recovery_lane( $grace, true );
	}

	/** Transport admission only: execution retains all write authorization gates. */
	private static function historical_user_write_transport_admission( $request, $grace, $post_auth_phase ) {
		if ( ! $post_auth_phase || empty( $grace['active'] )
			|| 'pending_manual_resume' !== ( $grace['state'] ?? '' )
			|| empty( $grace['missing_build_provenance'] )
			|| ! function_exists( 'is_user_logged_in' ) || ! is_user_logged_in()
			|| ! function_exists( 'current_user_can' ) || ! current_user_can( 'edit_posts' )
			|| ! class_exists( 'MAD4B_SCP_Policy', false ) || ! MAD4B_SCP_Policy::can_mutate()
			|| ! class_exists( 'MAD4B_SCP_Site_Profile', false )
			|| ! MAD4B_SCP_Site_Profile::user_is_enrolled( get_current_user_id() )
			|| ! is_object( $request ) || ! method_exists( $request, 'get_json_params' ) ) return false;
		$rpc = $request->get_json_params();
		return is_array( $rpc ) && 'tools/call' === ( $rpc['method'] ?? null )
			&& is_array( $rpc['params'] ?? null )
			&& 'mad4b-write-execute' === ( $rpc['params']['name'] ?? null );
	}

	private static function historical_authenticated_read_tool_admission( $request, $grace, $post_auth_phase ) {
		if ( ! $post_auth_phase || empty($grace['active'])
			|| ( empty($grace['historical_mcp_read_safe'])
				&& ! self::historical_exact_package_recovery_lane($grace) )
			|| ! function_exists('is_user_logged_in') || ! is_user_logged_in()
			|| ! function_exists('current_user_can') || ! current_user_can('read')
			|| ! is_object($request) || ! method_exists($request,'get_json_params') ) return false;
		$rpc = $request->get_json_params();
		if ( ! is_array($rpc) || ! isset($rpc['method']) || ! is_string($rpc['method']) ) return false;
		if ( in_array($rpc['method'],array('initialize','notifications/initialized','ping','tools/list'),true) ) return true;
		if ( 'tools/call' !== $rpc['method'] || ! is_array($rpc['params']??null) ) return false;
		$name=$rpc['params']['name']??null;
		if ( ! is_string($name) ) return false;
		$read_only=array(
			'mad4b-site-info','mad4b-site-profile-status','mad4b-tool-discover',
			'mad4b-tool-info','mad4b-read-execute','mad4b-write-discover',
			'mad4b-write-info','mad4b-operation-discover',
			'mad4b-provider-closure-matrix','mad4b-session-safe-diagnostics',
			'mad4b-chatgpt-tool-projection-status','mad4b-chatgpt-tool-projection-discover',
			'mad4b-chatgpt-tool-projection-plan','mad4b-staging-write-candidate-binding-audit',
			'mad4b-runtime-gates-handshake','mad4b-full-staging-authority-handshake',
			'mad4b-enrollment-info','mad4b-enrollment-discover',
		);
		if ( in_array( $name, $read_only, true ) ) return true;
		// A historical self-update may block the owner-attestation that
		// exact-head Write convergence requires. Admit only that explicit
		// non-granting owner decision or the reviewed convergence apply.
		// The target callbacks still own approval, identity, receipt, audit
		// and replay checks. This is transport admission, NOT authority.
		if ( ! in_array( $name, array(
			'mad4b-staging-write-authority-convergence-apply',
			'mad4b-enrollment-execute'
		), true ) || ! current_user_can( 'manage_options' )
			|| ! class_exists( 'MAD4B_SCP_Environment', false )
			|| 'staging' !== MAD4B_SCP_Environment::effective()
			|| ! class_exists( 'MAD4B_SCP_Site_Profile', false )
			|| ! MAD4B_SCP_Site_Profile::origin_enrolled() ) return false;
		$dispatch = isset($rpc['params']['arguments']) && is_array($rpc['params']['arguments'])
			? $rpc['params']['arguments'] : array();
		$args = $dispatch;
		if ( 'mad4b-enrollment-execute' === $name ) {
			$operation = $dispatch['operation_id'] ?? '';
			$owner_attest = 'core_step_up_mad4b_staging_write_owner_attest_2cc8769d389d' === $operation;
			$grant_reconcile = 'staging_write_grant_reconciliation' === $operation;
			$skills_reconcile = 'managed_skills_reconciliation' === $operation;
			if ( ! $owner_attest && ! $grant_reconcile && ! $skills_reconcile && 'staging_write_authority_convergence' !== $operation ) return false;
			if ( count($dispatch) !== 5 || ! isset($dispatch['input']) || ! is_array($dispatch['input']) ) return false;
			foreach( array( 'expected_registration_digest', 'expected_dispatch_policy_digest',
				'expected_input_schema_sha256' ) as $field ) {
				if( ! isset($dispatch[$field]) || ! is_string($dispatch[$field])
					|| 1 !== preg_match( '/^[a-f0-9]{64}$/iD', $dispatch[$field] ) ) return false;
			}
			$args = $dispatch['input'];
			// Exact Managed Skills reconciliation uses the existing Enrollment
			// dispatcher and the target's audited batch/receipt contract. An old
			// paused self-update must not deadlock this independent recovery lane.
			// This permits transport ONLY, never execution by itself.
			if ( $skills_reconcile ) {
				if ( count( $args ) !== 4
					|| 'RECONCILE MANAGED SKILLS' !== ( $args['confirmation'] ?? '' )
					|| ! class_exists( 'MAD4B_SCP_OAuth_Resource_Bridge', false )
					|| ! MAD4B_SCP_OAuth_Resource_Bridge::verified_bearer_active()
					|| ! MAD4B_SCP_OAuth_Resource_Bridge::verified_bearer_has_scope(
						MAD4B_SCP_OAuth_Resource_Bridge::AUTHORITY_STEP_UP_SCOPE )
					|| ! class_exists( 'MAD4B_SCP_Local_OAuth_Server', false )
					|| ! MAD4B_SCP_OAuth_Resource_Bridge::verified_bearer_client_is(
						MAD4B_SCP_Local_OAuth_Server::CHATGPT_CIMD_CLIENT_ID )
					|| ! MAD4B_SCP_Site_Profile::user_is_enrolled( get_current_user_id() )
					|| ! class_exists( 'MAD4B_SCP_Remote_Operation_Parity', false ) ) return false;
				$identity = class_exists( 'MAD4B_SCP_Live_Acceptance_Observer', false )
					? MAD4B_SCP_Live_Acceptance_Observer::build_provenance_identity_status() : array();
				if ( empty( $identity['identity_ready'] ) ) return false;
				foreach ( array(
					'expected_source_commit_sha' => 'source_commit_sha',
					'expected_build_fingerprint' => 'build_fingerprint',
					'expected_package_manifest_digest' => 'package_manifest_digest'
				) as $key => $source ) {
					if ( ! isset( $args[$key], $identity[$source] )
						|| ! is_string( $args[$key] )
						|| ! hash_equals( (string) $identity[$source], $args[$key] ) ) return false;
				}
				return true;
			}
			// Restore only TRANSPORT admission for the exact staging grant
			// reconciliation. The target retains OAuth, plan, approval, grant,
			// replay and audit authority. Do not mutate anything in this check.
			if ( $grant_reconcile ) {
				if ( ! class_exists( 'MAD4B_SCP_OAuth_Resource_Bridge', false )
					|| ! MAD4B_SCP_OAuth_Resource_Bridge::verified_bearer_active()
					|| ! MAD4B_SCP_OAuth_Resource_Bridge::verified_bearer_has_scope(
						MAD4B_SCP_OAuth_Resource_Bridge::AUTHORITY_STEP_UP_SCOPE )
					|| ! class_exists( 'MAD4B_SCP_Local_OAuth_Server', false )
					|| ! MAD4B_SCP_OAuth_Resource_Bridge::verified_bearer_client_is(
						MAD4B_SCP_Local_OAuth_Server::CHATGPT_CIMD_CLIENT_ID )
					|| ! MAD4B_SCP_Site_Profile::user_is_enrolled( get_current_user_id() )
					|| ! class_exists( 'MAD4B_SCP_Staging_Write_Grant_Reconciliation', false )
					|| 'RECONCILE EXACT STAGING WRITE AUTHORITY' !== ( $args['confirmation'] ?? null )
					|| ! isset( $args['expected_plan_sha256'] )
					|| ! is_string( $args['expected_plan_sha256'] )
					|| 1 !== preg_match( '/^[a-f0-9]{64}$/iD', $args['expected_plan_sha256'] ) ) return false;
				$identity = class_exists( 'MAD4B_SCP_Live_Acceptance_Observer', false )
					? MAD4B_SCP_Live_Acceptance_Observer::build_provenance_identity_status() : array();
				if ( empty( $identity['identity_ready'] ) ) return false;
				foreach ( array(
					'expected_source_commit_sha' => 'source_commit_sha',
					'expected_build_fingerprint' => 'build_fingerprint',
					'expected_package_manifest_digest' => 'package_manifest_digest',
					'expected_artifact_identity' => 'artifact_identity'
				) as $name => $key ) {
					if ( ! isset( $args[$name], $identity[$key] )
						|| ! is_string( $args[$name] )
						|| ! hash_equals( (string) $identity[$key], $args[$name] ) ) return false;
				}
				return true;
			}
			if ( $owner_attest ) {
				// This owner-only intent cannot grant Write, Developer or
				// Breakglass. Do not admit another operation or altered schema.
				if ( count($args) !== 2
					|| 'AUTHORIZE EXACT STAGING WRITE CONVERGENCE' !== ($args['confirmation']??null)
					|| ! isset($args['review_digest']) || ! is_string($args['review_digest'])
					|| 1 !== preg_match('/^[a-f0-9]{64}$/D', $args['review_digest'])
					|| ! class_exists('MAD4B_SCP_OAuth_Resource_Bridge', false)
					|| ! MAD4B_SCP_OAuth_Resource_Bridge::verified_bearer_active()
					|| ! MAD4B_SCP_OAuth_Resource_Bridge::verified_bearer_has_scope(
						MAD4B_SCP_OAuth_Resource_Bridge::AUTHORITY_STEP_UP_SCOPE )
					|| ! class_exists('MAD4B_SCP_Local_OAuth_Server', false)
					|| ! MAD4B_SCP_OAuth_Resource_Bridge::verified_bearer_client_is(
						MAD4B_SCP_Local_OAuth_Server::CHATGPT_CIMD_CLIENT_ID )
					|| ! class_exists('MAD4B_SCP_Site_Profile', false)
					|| ! MAD4B_SCP_Site_Profile::user_is_enrolled(get_current_user_id())
					|| ! class_exists('MAD4B_SCP_Staging_Write_Owner_Intent', false)
					|| true !== MAD4B_SCP_Staging_Write_Owner_Intent::can_remote_attest() ) return false;
				return true;
			}
		}
		if ( 'ENABLE GOVERNED STAGING WRITE AUTHORITY' !== ( $args['confirmation'] ?? '' )
			|| ! isset( $args['expected_plan_sha256'] )
			|| 1 !== preg_match( '/^[a-f0-9]{64}$/iD', (string)$args['expected_plan_sha256'] ) ) return false;
		// The exact current runtime identity must match the approved candidate;
		// the owning apply callback additionally validates site UUID, revision,
		// profile digest, grants, owner step-up and full plan hash.
		$identity = class_exists( 'MAD4B_SCP_Live_Acceptance_Observer', false )
			? MAD4B_SCP_Live_Acceptance_Observer::build_provenance_identity_status() : array();
		if ( empty($identity['identity_ready']) ) return false;
		foreach( array(
			'expected_source_commit_sha' => 'source_commit_sha',
			'expected_build_fingerprint' => 'build_fingerprint',
			'expected_package_manifest_digest' => 'package_manifest_digest',
			'expected_artifact_identity' => 'artifact_identity'
		) as $input => $key ) {
			if ( ! isset($args[$input], $identity[$key])
				|| ! is_string($args[$input])
				|| ! hash_equals((string)$identity[$key], $args[$input]) ) return false;
		}
		return true;
	}

	public static function guard_mcp_rest_dispatch( $result, $server, $request, $post_auth_phase = false ) {
		if ( null !== $result || ! is_object( $request ) || ! method_exists( $request, 'get_route' ) ) return $result;
		$route = (string) $request->get_route();
		$is_chatgpt_resource = self::is_resource_request_path( $route );
		$is_mad4b_transport = class_exists( 'MAD4B_SCP_MCP_Request_Scope', false )
			&& MAD4B_SCP_MCP_Request_Scope::current_request_is_http_mcp_transport();
		if ( ! $is_chatgpt_resource && ! $is_mad4b_transport ) return $result;

		// ChatGPT discovers OAuth by making an unauthenticated request to the
		// resource. Reconnect/maintenance barriers protect authenticated MCP work,
		// but must not preempt the OAuth Resource Bridge's standards-compliant 401
		// challenge. Let the later OAuth filter emit WWW-Authenticate while keeping
		// logged-in local admin and bearer-bearing execution requests gated.
		$authorization = method_exists( $request, 'get_header' ) ? trim( (string) $request->get_header( 'authorization' ) ) : '';
		$remote_preauth_probe = $is_chatgpt_resource
			&& method_exists( $request, 'get_header' )
			&& '' === $authorization
			&& function_exists( 'is_user_logged_in' )
			&& ! is_user_logged_in();
		if ( $remote_preauth_probe ) return $result;
		// Defer ONLY bearer-bearing ChatGPT REST resources to the OAuth bridge
		// (priority 1); authenticated requests are gated again at priority 4.
		// No authority is granted by this ordering change.
		if ( ! $post_auth_phase
			&& '/mcp/mad4b-chatgpt' === $route
			&& '' !== $authorization
			&& class_exists( 'MAD4B_SCP_OAuth_Resource_Bridge', false ) )
			return $result;

		$restart_grace = self::restart_grace_status();
		// A historical Staging checkpoint can be safe for the dedicated
		// read-only endpoint while the independent write-owner gate remains closed.
		// Never relax ChatGPT, write, content, admin or Developer MCP routes here.
		$historical_read_admission = ( '/mcp/mad4b-read' === $route
			&& ! empty( $restart_grace['historical_mcp_read_safe'] ) )
			|| ( '/mcp/mad4b-chatgpt' === $route
				&& ( self::historical_authenticated_read_tool_admission( $request, $restart_grace, $post_auth_phase )
					|| self::unproven_runtime_diagnostic_admission( $request, $restart_grace, $post_auth_phase )
					|| self::capability_scoped_verified_read_admission( $request, $restart_grace, $post_auth_phase )
					|| self::historical_user_write_transport_admission( $request, $restart_grace, $post_auth_phase ) ) );
		if ( ! empty( $restart_grace['active'] ) && ! $historical_read_admission ) {
			$retryable = ! array_key_exists( 'retryable', $restart_grace ) || ! empty( $restart_grace['retryable'] );
			$retry = isset( $restart_grace['retry_after_seconds'] ) ? min( 120, absint( $restart_grace['retry_after_seconds'] ) ) : 0;
			return new WP_Error( 'mad4b_mcp_runtime_restart_grace', 'MAD4B runtime is completing governed post-update convergence.', array(
				'status' => 503,
				'contract' => self::CONTRACT,
				'resource' => self::resource_identifier(),
				'retryable' => $retryable,
				'automatic_retry_allowed' => false,
				'retry_after_seconds' => $retry,
				'client_action' => isset( $restart_grace['client_action'] ) ? sanitize_key( (string) $restart_grace['client_action'] ) : 'retry_after_runtime_convergence',
				'exact_runtime_identity_match' => ! empty( $restart_grace['exact_runtime_identity_match'] ),
				'convergence_state' => isset( $restart_grace['state'] ) ? sanitize_key( (string) $restart_grace['state'] ) : '',
				'mutation_performed' => false,
			) );
		}
		$maintenance_lease = self::maintenance_lease_status();
		if ( ! empty( $maintenance_lease['active'] ) ) {
			$fence_conflict = ! empty( $maintenance_lease['fence_token_conflict'] );
			$retry = $fence_conflict
				? 0
				: ( isset( $maintenance_lease['retry_after_seconds'] ) ? max( 1, min( 30, absint( $maintenance_lease['retry_after_seconds'] ) ) ) : 2 );
			return new WP_Error( 'mad4b_mcp_runtime_maintenance_busy', 'MAD4B runtime maintenance is active and request-serving MCP work is temporarily deferred.', array(
				'status' => 503,
				'contract' => self::CONTRACT,
				'resource' => self::resource_identifier(),
				'retryable' => ! $fence_conflict,
				'automatic_retry_allowed' => false,
				'retry_after_seconds' => $retry,
				'client_action' => $fence_conflict ? 'inspect_runtime_maintenance_fence_conflict' : 'retry_after_runtime_maintenance',
				'maintenance_owner' => isset( $maintenance_lease['owner'] ) ? sanitize_key( (string) $maintenance_lease['owner'] ) : '',
				'maintenance_fence_source' => isset( $maintenance_lease['fence_source'] ) ? sanitize_text_field( (string) $maintenance_lease['fence_source'] ) : '',
				'maintenance_active_fence_count' => isset( $maintenance_lease['active_fence_count'] ) ? absint( $maintenance_lease['active_fence_count'] ) : 0,
				'maintenance_legacy_only_fence' => ! empty( $maintenance_lease['legacy_only_fence'] ),
				'maintenance_fence_token_conflict' => $fence_conflict,
				'mutation_performed' => false,
			) );
		}
		if ( ! $is_chatgpt_resource ) return $result;
		$blockers = self::preauth_reconnect_blockers();
		if ( empty( $blockers ) ) return $result;
		return new WP_Error( 'mad4b_mcp_reconnect_not_ready', 'MAD4B MCP reconnect is not ready.', array(
			'status' => 503,
			'contract' => self::CONTRACT,
			'resource' => self::resource_identifier(),
			'retryable' => true,
		) );
	}


	private static function passive_admin_notice_status( array $status ) {
		$passive_admin = class_exists( 'MAD4B_SCP_MCP_Request_Scope', false )
			&& method_exists( 'MAD4B_SCP_MCP_Request_Scope', 'current_request_is_passive_admin_hotpath' )
			&& MAD4B_SCP_MCP_Request_Scope::current_request_is_passive_admin_hotpath();
		if ( ! $passive_admin ) return $status;

		$registration = class_exists( 'MAD4B_SCP_MCP_Registration_Bridge' ) && method_exists( 'MAD4B_SCP_MCP_Registration_Bridge', 'server_registration_identity_status' )
			? MAD4B_SCP_MCP_Registration_Bridge::server_registration_identity_status( 'mad4b-chatgpt' )
			: array();
		if ( empty( $registration['identity_ready'] ) ) return $status;

		$blockers = isset( $status['blockers'] ) && is_array( $status['blockers'] ) ? $status['blockers'] : array();
		$blockers = array_values( array_filter( $blockers, static function ( $blocker ) {
			$blocker = sanitize_key( (string) $blocker );
			return ! in_array( $blocker, array( 'not_registered', 'mcp_chatgpt_not_registered' ), true );
		} ) );

		$status['blockers'] = $blockers;
		$status['ready'] = empty( $blockers );
		$status['chatgpt_registered'] = ! empty( $registration['actual_registered'] );
		$status['chatgpt_registration_identity_ready'] = true;
		$status['chatgpt_error'] = isset( $registration['blocking_registration_error'] ) ? sanitize_key( (string) $registration['blocking_registration_error'] ) : '';
		$status['chatgpt_registration_projection'] = isset( $registration['state'] ) ? sanitize_key( (string) $registration['state'] ) : 'deferred_identity_ready';
		$status['chatgpt_registration_deep_check_deferred'] = ! empty( $registration['deep_registration_deferred'] );
		return $status;
	}

	public static function connection_admin_notice() {
		if ( ! is_admin() || ! current_user_can( 'manage_options' ) ) return;
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only page routing.
		if ( 'mad4b-control-plane-chatgpt' !== $page ) return;
		$status = self::passive_admin_notice_status( self::reconnect_status() );
		$recovery = class_exists( 'MAD4B_SCP_Upgrade_Continuity' ) ? MAD4B_SCP_Upgrade_Continuity::recovery_status() : array();
		if ( ! empty( $recovery['recovered'] ) ) echo '<div class="notice notice-success inline"><p>' . esc_html__( 'MAD4B recovered the previously verified read/OAuth connection for this exact non-Production Site Profile. Write authority remains disabled and requires explicit administrator re-enrollment.', 'mad4b-site-control-plane' ) . '</p></div>';
		if ( ! empty( $status['ready'] ) ) return;
		$blockers = ! empty( $status['blockers'] ) ? implode( ', ', array_map( 'sanitize_key', $status['blockers'] ) ) : 'reconnect_not_ready';
		echo '<div class="notice notice-warning inline"><p>' . esc_html( 'ChatGPT reconnect is not ready. Blockers: ' . $blockers . '.' ) . '</p></div>';
		$grace = isset( $status['restart_grace'] ) && is_array( $status['restart_grace'] ) ? $status['restart_grace'] : array();
		if ( in_array( 'runtime_restart_grace', (array) ( $status['blockers'] ?? array() ), true )
			&& ! empty( $grace['operator_action_required'] ) ) {
			$old_version = (string) ( $grace['target_identity']['version'] ?? 'unknown' );
			$reason = (string) ( $grace['resume_blocker'] ?? 'manual_operator_review' );
			echo '<div class="notice notice-info inline"><p>' . esc_html( 'Runtime convergence is paused at an older manual checkpoint, not waiting for a short restart delay. Target: ' . $old_version . '. Reason: ' . $reason . '. Inspect the authorized runtime recovery plan; this screen cannot override its stop policy.' ) . '</p></div>';
		}
	}

	public static function is_resource_request_path( $path ) {
		$path = self::normalize_path( $path );
		$resource = wp_parse_url( self::resource_identifier(), PHP_URL_PATH );
		$resource = is_string( $resource ) ? self::normalize_path( $resource ) : '/wp-json/mcp/mad4b-chatgpt';
		if ( hash_equals( $resource, $path ) ) return true;
		$rest_root = wp_parse_url( rest_url(), PHP_URL_PATH );
		$rest_root = is_string( $rest_root ) ? self::normalize_path( $rest_root ) : '/wp-json';
		if ( '/' !== $rest_root && 0 === strpos( $resource, $rest_root . '/' ) ) return hash_equals( self::normalize_path( substr( $resource, strlen( $rest_root ) ) ), $path );
		return false;
	}

	private static function resource_identifier() {
		return class_exists( 'MAD4B_SCP_OAuth_Resource_Bridge' ) ? MAD4B_SCP_OAuth_Resource_Bridge::resource_identifier() : untrailingslashit( rest_url( 'mcp/mad4b-chatgpt' ) );
	}

	private static function bounded_profile( $status ) {
		if ( ! is_array( $status ) ) $status = array();
		return array(
			'configured' => ! empty( $status['configured'] ),
			'site_uuid' => isset( $status['site_uuid'] ) ? sanitize_text_field( (string) $status['site_uuid'] ) : '',
			'revision' => isset( $status['revision'] ) ? absint( $status['revision'] ) : 0,
			'environment' => isset( $status['environment'] ) ? sanitize_key( (string) $status['environment'] ) : '',
			'environment_match' => ! empty( $status['environment_match'] ),
			'origin_match' => ! empty( $status['origin_match'] ),
			'oauth_enabled' => ! empty( $status['oauth_enabled'] ),
			'write_enabled' => ! empty( $status['write_enabled'] ),
		);
	}

	private static function normalize_path( $path ) {
		$path = '/' . ltrim( (string) $path, '/' );
		return '/' === $path ? '/' : rtrim( $path, '/' );
	}
}
