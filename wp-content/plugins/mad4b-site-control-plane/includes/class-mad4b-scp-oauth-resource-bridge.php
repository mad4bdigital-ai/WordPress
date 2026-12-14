<?php

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * OAuth 2.1 resource-server bridge for the MAD4B ChatGPT-safe MCP gateway.
 *
 * Supports local, external and explicitly enabled hybrid trust without turning
 * client identity into authority. Every bearer is selected by exact `iss`, then
 * verified against that authority's own discovery/JWKS contract. Subject policy
 * is enforced again after signature verification; the pre-cryptographic subject
 * gate remains deny-only defense in depth.
 */
final class MAD4B_SCP_OAuth_Resource_Bridge {
	const CONTRACT = 'mad4b.oauth-resource-bridge.v5';
	const READ_SCOPE = 'mad4b:read';
	const AUTHORITY_STEP_UP_SCOPE = 'mad4b:authority:step-up';
	const AI_AUTO_ALL_SCOPE = 'mad4b:approval:auto:all';
	const BREAKGLASS_SCOPE = 'server:mad4b-breakglass';
	const DEVELOPER_SCOPE = 'server:mad4b-developer';
	const DEVELOPER_BREAKGLASS_SCOPE = 'server:mad4b-developer-breakglass';
	const METADATA_NAMESPACE = 'mad4b/v1';
	const METADATA_ROUTE = '/oauth-protected-resource';
	const CLOCK_SKEW = 60;
	const MAX_TOKEN_BYTES = 16384;
	const MAX_URI_BYTES = 2048;
	const MAX_SUBJECT_BYTES = 512;
	const MAX_DISCOVERY_BYTES = 65536;
	const MAX_JWKS_BYTES = 262144;
	const MAX_JWKS_KEYS = 100;
	const MIN_RSA_BITS = 2048;
	const CACHE_TTL = 300;
	const JWKS_REFRESH_COOLDOWN = 30;

	private static $booted = false;
	private static $verified_context = null;

	public static function boot() {
		if ( self::$booted ) return;
		self::$booted = true;
		add_action( 'rest_api_init', array( __CLASS__, 'register_metadata_route' ), 1 );
		add_filter( 'rest_pre_dispatch', array( __CLASS__, 'authenticate_rest_request' ), 1, 3 );
		add_filter( 'mad4b_scp_authenticated_subject_context', array( __CLASS__, 'filter_identity_context' ), 20 );
	}

	public static function register_metadata_route() {
		register_rest_route(
			self::METADATA_NAMESPACE,
			self::METADATA_ROUTE,
			array(
				'methods' => WP_REST_Server::READABLE,
				'callback' => array( __CLASS__, 'metadata_endpoint' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	public static function metadata_endpoint( $request = null ) {
		$status = self::status();
		if ( empty( $status['effective'] ) ) {
			return new WP_REST_Response(
				array( 'error' => 'mad4b_oauth_resource_bridge_unavailable', 'contract' => self::CONTRACT ),
				503
			);
		}
		$resource = self::resource_identifier();
		if ( is_object( $request ) && method_exists( $request, 'get_param' ) ) {
			$requested = untrailingslashit( trim( (string) $request->get_param( 'resource' ) ) );
			if ( '' !== $requested ) {
				if ( ! self::is_protected_resource( $requested ) ) return new WP_REST_Response( array( 'error' => 'mad4b_oauth_resource_unknown' ), 400 );
				$resource = $requested;
			}
		}
		$response = new WP_REST_Response( self::protected_resource_metadata( $resource ), 200 );
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}

	private static function current_environment() {
		return class_exists( 'MAD4B_SCP_Site_Profile' )
			? sanitize_key( (string) MAD4B_SCP_Site_Profile::current_environment() )
			: ( function_exists( 'wp_get_environment_type' ) ? sanitize_key( (string) wp_get_environment_type() ) : 'unknown' );
	}

	private static function production_approved() {
		$profile_approved = class_exists( 'MAD4B_SCP_Staging_OAuth_Autoconfig' )
			&& method_exists( 'MAD4B_SCP_Staging_OAuth_Autoconfig', 'production_profile_enabled' )
			&& MAD4B_SCP_Staging_OAuth_Autoconfig::production_profile_enabled();
		if ( $profile_approved ) return true;

		// Portable Production OAuth is read-only and creates no mutation
		// authority. Keep it independent from the database-backed high-risk
		// runtime gates so fresh HTTPS installations retain zero-touch reads.
		return class_exists( 'MAD4B_SCP_Portable_Readonly_Connection' )
			&& MAD4B_SCP_Portable_Readonly_Connection::effective();
	}

	public static function runtime_identity_status() {
		$environment = self::current_environment();
		$enabled = self::enabled();
		$production_approved = self::production_approved();
		$mode = self::authority_mode();
		$authorities = self::authority_registry( true );
		$issuers = array_keys( $authorities );
		$registry_valid = self::authority_registry_valid( $mode, $authorities );
		$subject_policy_ready = $registry_valid && self::subject_policy_ready( $issuers );
		$wp_users_ready = $registry_valid && self::authority_users_ready( $issuers );
		$local_ready = true;
		foreach ( $authorities as $authority ) {
			if ( 'local' === $authority['type'] && empty( $authority['runtime_ready'] ) ) $local_ready = false;
		}
		$resource_transport_allowed = self::resources_transport_allowed();
		$profile_ready = class_exists( 'MAD4B_SCP_Site_Profile' ) && MAD4B_SCP_Site_Profile::origin_enrolled() && MAD4B_SCP_Site_Profile::oauth_enabled();
		$portable_ready = class_exists( 'MAD4B_SCP_Portable_Readonly_Connection' ) && MAD4B_SCP_Portable_Readonly_Connection::effective();
		$environment_allowed = ( $profile_ready || $portable_ready )
			&& ( in_array( $environment, array( 'local', 'development', 'staging' ), true ) || ( 'production' === $environment && $production_approved ) );
		return array(
			'contract' => self::CONTRACT,
			'projection' => 'runtime_identity',
			'configured' => $enabled,
			'effective' => $enabled && $registry_valid && $subject_policy_ready && $wp_users_ready && $local_ready && $resource_transport_allowed && $environment_allowed,
			'environment' => $environment,
			'production_approved' => $production_approved,
			'production_approval_source' => $production_approved ? 'database_bound_production_oauth_opt_in' : 'not_approved',
			'authority_mode' => $mode,
			'authority_count' => count( $authorities ),
			'authority_registry_valid' => $registry_valid,
			'subject_policy_ready' => $subject_policy_ready,
			'issuer' => self::primary_issuer(),
			'issuers' => $issuers,
			'issuer_configured' => ! empty( $issuers ),
			'resource' => self::resource_identifier(),
			'resources' => self::resource_identifiers(),
			'metadata_url' => self::metadata_url(),
			'authorization_server_metadata_urls' => self::authorization_server_metadata_urls(),
			'scopes_supported' => array_merge(
				array( self::READ_SCOPE, self::AUTHORITY_STEP_UP_SCOPE, self::BREAKGLASS_SCOPE, self::DEVELOPER_SCOPE, self::DEVELOPER_BREAKGLASS_SCOPE ),
				'staging' === $environment ? array( self::AI_AUTO_ALL_SCOPE ) : array()
			),
			'wp_user_id' => self::configured_user_id( self::primary_issuer() ),
			'wp_user_capable' => $wp_users_ready,
			// A locally signed, per-user subject does not require a fixed administrator mapping.
			'dynamic_primary_subject_policy' => self::dynamic_local_subject_policy( self::primary_issuer() ),
			'https' => self::resources_are_https(),
			'resource_transport_allowed' => $resource_transport_allowed,
			'environment_allowed' => $environment_allowed,
			'accepted_bearer_algorithms' => array( 'RS256' ),
			'jwks_x5c_required' => false,
			'jwks_rsa_ne_supported' => true,
			'stores_bearer_tokens' => false,
			'creates_credentials' => false,
			'write_surfaces_enabled' => false,
			'deep_local_oauth_status_deferred' => true,
			'outbound_discovery_performed' => false,
			'outbound_discovery_on_admin' => false,
			'mutation_performed' => false,
		);
	}

	public static function status() {
		$environment = self::current_environment();
		$enabled = self::enabled();
		$production_approved = self::production_approved();
		$mode = self::authority_mode();
		$authorities = self::authority_registry();
		$issuers = array_keys( $authorities );
		$https = self::resources_are_https();
		$resource_transport_allowed = self::resources_transport_allowed();
		$profile_ready = class_exists( 'MAD4B_SCP_Site_Profile' ) && MAD4B_SCP_Site_Profile::origin_enrolled() && MAD4B_SCP_Site_Profile::oauth_enabled();
		$portable_ready = class_exists( 'MAD4B_SCP_Portable_Readonly_Connection' ) && MAD4B_SCP_Portable_Readonly_Connection::effective();
		$environment_allowed = ( $profile_ready || $portable_ready ) && ( in_array( $environment, array( 'local', 'development', 'staging' ), true ) || ( 'production' === $environment && $production_approved ) );
		$registry_valid = self::authority_registry_valid( $mode, $authorities );
		$subject_policy_ready = $registry_valid && self::subject_policy_ready( $issuers );
		$wp_users_ready = $registry_valid && self::authority_users_ready( $issuers );
		$local_ready = true;
		foreach ( $authorities as $authority ) {
			if ( 'local' === $authority['type'] && empty( $authority['runtime_ready'] ) ) $local_ready = false;
		}
		$effective = $enabled && $registry_valid && $subject_policy_ready && $wp_users_ready && $local_ready && $resource_transport_allowed && $environment_allowed;

		$authority_status = array();
		foreach ( $authorities as $issuer => $authority ) {
			$authority_status[] = array(
				'type' => $authority['type'],
				'issuer' => $issuer,
				'wp_user_id' => self::configured_user_id( $issuer ),
				'allowed_subject_count' => count( self::allowed_subjects_for_issuer( $issuer ) ),
				'runtime_ready' => ! empty( $authority['runtime_ready'] ),
			);
		}

		return array(
			'contract' => self::CONTRACT,
			'configured' => $enabled,
			'effective' => (bool) $effective,
			'environment' => $environment,
			'production_approved' => $production_approved,
			'production_approval_source' => $production_approved ? 'database_bound_production_oauth_opt_in' : 'not_approved',
			'environment_allowed' => (bool) $environment_allowed,
			'authority_mode' => $mode,
			'authority_count' => count( $authorities ),
			'authorities' => $authority_status,
			'authority_registry_valid' => $registry_valid,
			'subject_policy_ready' => $subject_policy_ready,
			'issuer' => self::primary_issuer(),
			'issuers' => $issuers,
			'advertised_issuers' => self::advertised_issuers(),
			'trust_advertisement_separated' => true,
			'issuer_configured' => ! empty( $issuers ),
			'resource' => self::resource_identifier(),
			'resources' => self::resource_identifiers(),
			'metadata_url' => self::metadata_url(),
			'authorization_server_metadata_urls' => self::authorization_server_metadata_urls(),
			'scopes_supported' => array_merge(
				array( self::READ_SCOPE, self::AUTHORITY_STEP_UP_SCOPE, self::BREAKGLASS_SCOPE, self::DEVELOPER_SCOPE, self::DEVELOPER_BREAKGLASS_SCOPE ),
				'staging' === $environment ? array( self::AI_AUTO_ALL_SCOPE ) : array()
			),
			'wp_user_id' => self::configured_user_id( self::primary_issuer() ),
			'wp_user_capable' => $wp_users_ready,
			// A locally signed, per-user subject does not require a fixed administrator mapping.
			'dynamic_primary_subject_policy' => self::dynamic_local_subject_policy( self::primary_issuer() ),
			'https' => $https,
			'resource_transport_allowed' => $resource_transport_allowed,
			'http_loopback_local_only' => ( ! $https && $resource_transport_allowed ),
			'accepted_bearer_algorithms' => array( 'RS256' ),
			'jwks_x5c_required' => false,
			'jwks_rsa_ne_supported' => true,
			'jwks_minimum_rsa_bits' => self::MIN_RSA_BITS,
			'jwks_use_sig_enforced' => true,
			'jwks_key_ops_verify_enforced' => true,
			'jwks_refresh_cooldown_seconds' => self::JWKS_REFRESH_COOLDOWN,
			'jwks_cache_bound_to_issuer' => true,
			'jwt_resource_claim_required' => true,
			'bearer_request_resets_identity_before_verification' => true,
			'stores_bearer_tokens' => false,
			'creates_credentials' => false,
			'outbound_discovery_on_admin' => false,
			'write_surfaces_enabled' => false,
			'authority_step_up_surface_enabled' => self::authority_step_up_scope_available(),
			'authority_step_up_scope' => self::AUTHORITY_STEP_UP_SCOPE,
			'breakglass_scope_surface_enabled' => self::breakglass_scope_available(),
			'breakglass_scope' => self::BREAKGLASS_SCOPE,
			'protected_transport_server' => 'mad4b-chatgpt',
			'protected_transport_servers' => array( 'mad4b-chatgpt', 'mad4b-enrollment', 'mad4b-developer', 'mad4b-developer-breakglass' ),
		);
	}

	public static function protected_resource_metadata( $resource = '' ) {
		$resource = untrailingslashit( trim( (string) $resource ) );
		if ( '' === $resource ) $resource = self::resource_identifier();
		if ( ! self::is_protected_resource( $resource ) ) return array();
		$connection_fingerprint = class_exists( 'MAD4B_SCP_Connection_Identity_Resolver' )
			? MAD4B_SCP_Connection_Identity_Resolver::fingerprint()
			: '';
		return array(
			'resource' => $resource,
			'mad4b_connection_fingerprint' => $connection_fingerprint,
			'authorization_servers' => self::advertised_issuers( $resource ),
			'scopes_supported' => self::scopes_for_resource( $resource ),
			'bearer_methods_supported' => array( 'header' ),
		);
	}

	public static function scopes_for_resource( $resource ) {
		$resource = untrailingslashit( trim( (string) $resource ) );
		if ( hash_equals( self::resource_identifier( 'mad4b-developer' ), $resource ) ) return array( self::READ_SCOPE, self::DEVELOPER_SCOPE );
		if ( hash_equals( self::resource_identifier( 'mad4b-developer-breakglass' ), $resource ) ) return array( self::READ_SCOPE, self::DEVELOPER_BREAKGLASS_SCOPE );
		$portable_only = class_exists( 'MAD4B_SCP_Portable_Readonly_Connection' )
			&& MAD4B_SCP_Portable_Readonly_Connection::effective()
			&& ( ! class_exists( 'MAD4B_SCP_Site_Profile' ) || ! MAD4B_SCP_Site_Profile::origin_enrolled() || ! MAD4B_SCP_Site_Profile::oauth_enabled() );
		if ( ! $portable_only && hash_equals( self::resource_identifier(), $resource ) && self::authority_step_up_scope_available() ) {
			$scopes = array( self::READ_SCOPE, self::AUTHORITY_STEP_UP_SCOPE );
			if ( 'staging' === self::current_environment() ) $scopes[] = self::AI_AUTO_ALL_SCOPE;
			if ( self::breakglass_scope_available() ) $scopes[] = self::BREAKGLASS_SCOPE;
			return $scopes;
		}
		return array( self::READ_SCOPE );
	}

	/**
	 * Raw-SQL Breakglass is an explicit ChatGPT step-up scope, never ambient
	 * authority. Advertise/issue it only for the exact enrolled Staging runtime
	 * after governed write plus the database-backed Breakglass gate are effective.
	 * Exact NHI grant, one-time approval and central authorization remain separate
	 * execution gates.
	 */
	public static function breakglass_scope_available() {
		if ( ! self::authority_step_up_scope_available() ) return false;
		if ( ! class_exists( 'MAD4B_SCP_Site_Profile' )
			|| ! MAD4B_SCP_Site_Profile::configured()
			|| 'staging' !== MAD4B_SCP_Site_Profile::current_environment()
			|| ! MAD4B_SCP_Site_Profile::origin_enrolled()
			|| ! MAD4B_SCP_Site_Profile::site_urls_match_enrollment()
			|| ! MAD4B_SCP_Site_Profile::oauth_enabled()
			|| ! MAD4B_SCP_Site_Profile::governed_write_ready() ) return false;
		return class_exists( 'MAD4B_SCP_Governed_Runtime_Gates' )
			&& MAD4B_SCP_Governed_Runtime_Gates::raw_sql_breakglass_enabled();
	}

	public static function authority_step_up_scope_available() {
		$feature_reenrollment = false;
		if ( class_exists( 'MAD4B_SCP_Site_Profile_Enrollment' ) && method_exists( 'MAD4B_SCP_Site_Profile_Enrollment', 'chatgpt_step_up_tools' ) ) {
			$tools = MAD4B_SCP_Site_Profile_Enrollment::chatgpt_step_up_tools();
			$feature_reenrollment = is_array( $tools ) && in_array( MAD4B_SCP_Site_Profile_Enrollment::ABILITY, $tools, true );
		}
		// Scope advertisement is existential; do not evaluate unrelated
		// costly candidates after an eligible step-up tool is already found.
		if ( $feature_reenrollment ) return true;
		$write_enablement = false;
		if ( class_exists( 'MAD4B_SCP_Site_Profile_Write_Enablement' ) && method_exists( 'MAD4B_SCP_Site_Profile_Write_Enablement', 'chatgpt_step_up_tools' ) ) {
			$tools = MAD4B_SCP_Site_Profile_Write_Enablement::chatgpt_step_up_tools();
			$write_enablement = is_array( $tools ) && in_array( MAD4B_SCP_Site_Profile_Write_Enablement::ABILITY, $tools, true );
		}
		if ( $write_enablement ) return true;
		$write_reconciliation = false;
		if ( class_exists( 'MAD4B_SCP_Staging_Write_Grant_Reconciliation' ) && method_exists( 'MAD4B_SCP_Staging_Write_Grant_Reconciliation', 'chatgpt_step_up_tools' ) ) {
			$tools = MAD4B_SCP_Staging_Write_Grant_Reconciliation::chatgpt_step_up_tools();
			$write_reconciliation = is_array( $tools ) && in_array( MAD4B_SCP_Staging_Write_Grant_Reconciliation::ABILITY, $tools, true );
		}
		if ( $write_reconciliation ) return true;
		$candidate_binding = false;
		if ( class_exists( 'MAD4B_SCP_Staging_Write_Candidate_Binding' ) && method_exists( 'MAD4B_SCP_Staging_Write_Candidate_Binding', 'chatgpt_step_up_tools' ) ) {
			$tools = MAD4B_SCP_Staging_Write_Candidate_Binding::chatgpt_step_up_tools();
			$candidate_binding = is_array( $tools ) && in_array( MAD4B_SCP_Staging_Write_Candidate_Binding::ABILITY, $tools, true );
		}
		if ( $candidate_binding ) return true;
		$full_authority = false;
		if ( class_exists( 'MAD4B_SCP_Full_Staging_Authority' ) && method_exists( 'MAD4B_SCP_Full_Staging_Authority', 'chatgpt_step_up_tools' ) ) {
			$tools = MAD4B_SCP_Full_Staging_Authority::chatgpt_step_up_tools();
			$full_authority = is_array( $tools ) && in_array( MAD4B_SCP_Full_Staging_Authority::APPLY_ABILITY, $tools, true );
		}
		if ( $full_authority ) return true;
		$enrollment_dispatch = false;
		if ( class_exists( 'MAD4B_SCP_Enrollment_Dispatch' ) && method_exists( 'MAD4B_SCP_Enrollment_Dispatch', 'chatgpt_tools' ) ) {
			$tools = MAD4B_SCP_Enrollment_Dispatch::chatgpt_tools();
			$enrollment_dispatch = is_array( $tools ) && in_array( MAD4B_SCP_Enrollment_Dispatch::EXECUTE_ABILITY, $tools, true );
		}
		if ( $enrollment_dispatch ) return true;
		$runtime_gates = false;
		if ( class_exists( 'MAD4B_SCP_Governed_Runtime_Gates' ) && method_exists( 'MAD4B_SCP_Governed_Runtime_Gates', 'chatgpt_step_up_tools' ) ) {
			$tools = MAD4B_SCP_Governed_Runtime_Gates::chatgpt_step_up_tools();
			$runtime_gates = is_array( $tools ) && in_array( MAD4B_SCP_Governed_Runtime_Gates::APPLY_ABILITY, $tools, true );
		}
		return $feature_reenrollment || $write_enablement || $write_reconciliation || $candidate_binding || $full_authority || $enrollment_dispatch || $runtime_gates;
	}

	public static function resource_identifier( $server_id = 'mad4b-chatgpt' ) {
		$server_id = sanitize_key( (string) $server_id );
		if ( 'mad4b-enrollment' === $server_id ) return untrailingslashit( home_url( '/wp-json/mcp/mad4b-enrollment' ) );
		if ( 'mad4b-developer' === $server_id ) return untrailingslashit( home_url( '/wp-json/mcp/mad4b-developer' ) );
		if ( 'mad4b-developer-breakglass' === $server_id ) return untrailingslashit( home_url( '/wp-json/mcp/mad4b-developer-breakglass' ) );
		return untrailingslashit( home_url( '/wp-json/mcp/mad4b-chatgpt' ) );
	}

	public static function resource_identifiers() {
		return array(
			self::resource_identifier( 'mad4b-chatgpt' ),
			self::resource_identifier( 'mad4b-enrollment' ),
			self::resource_identifier( 'mad4b-developer' ),
			self::resource_identifier( 'mad4b-developer-breakglass' ),
		);
	}

	public static function is_protected_resource( $resource ) {
		$resource = untrailingslashit( trim( (string) $resource ) );
		if ( '' === $resource ) return false;
		foreach ( self::resource_identifiers() as $expected ) if ( hash_equals( $expected, $resource ) ) return true;
		return false;
	}

	public static function resource_for_route( $route ) {
		$route = '/' . ltrim( rtrim( (string) $route, '/' ), '/' );
		if ( preg_match( '#^/mad4b/v1/ability-catalog/(?:capabilities|manifest|schemas/[a-f0-9]{64}(?:/chunks/[0-9]+)?)$#', $route ) ) return self::resource_identifier( 'mad4b-chatgpt' );
		if ( '/mad4b/v1/capability-gateway' === $route ) return self::resource_identifier( 'mad4b-chatgpt' );
		foreach ( array( 'mad4b-chatgpt', 'mad4b-enrollment', 'mad4b-developer', 'mad4b-developer-breakglass' ) as $server_id ) {
			if ( '/mcp/' . $server_id === $route ) return self::resource_identifier( $server_id );
		}
		return '';
	}

	public static function metadata_url( $resource = '' ) {
		$url = untrailingslashit( rest_url( self::METADATA_NAMESPACE . self::METADATA_ROUTE ) );
		$resource = untrailingslashit( trim( (string) $resource ) );
		if ( '' !== $resource && self::is_protected_resource( $resource ) && ! hash_equals( self::resource_identifier(), $resource ) ) {
			$url = add_query_arg( 'resource', $resource, $url );
		}
		return $url;
	}

	public static function authority_mode() {
		if ( defined( 'MAD4B_MCP_OAUTH_MODE' ) ) {
			$mode = sanitize_key( (string) constant( 'MAD4B_MCP_OAUTH_MODE' ) );
			if ( in_array( $mode, array( 'local', 'external', 'hybrid' ), true ) ) return $mode;
			return 'invalid';
		}
		$local = self::local_issuer();
		$raw = self::raw_configured_issuer();
		if ( '' !== $local && ( '' === $raw || hash_equals( $local, $raw ) ) ) return 'local';
		return 'external';
	}

	public static function trusted_issuers() { return array_keys( self::authority_registry() ); }

	/**
	 * Advertisement is intentionally independent from trust. Existing installs
	 * retain the legacy advertise-all-trusted behavior until an explicit
	 * MAD4B_MCP_OAUTH_ADVERTISED_ISSUERS policy is supplied.
	 */
	public static function advertised_issuers( $resource = '' ) {
		$trusted = self::trusted_issuers();
		$advertised = $trusted;
		if ( defined( 'MAD4B_MCP_OAUTH_ADVERTISED_ISSUERS' ) ) {
			$raw = constant( 'MAD4B_MCP_OAUTH_ADVERTISED_ISSUERS' );
			$items = is_array( $raw ) ? $raw : preg_split( '/[\\s,]+/', (string) $raw );
			$advertised = array();
			foreach ( is_array( $items ) ? array_slice( $items, 0, 32 ) : array() as $candidate ) {
				if ( ! is_string( $candidate ) ) continue;
				$candidate = rtrim( trim( $candidate ), '/' );
				if ( '' === $candidate || ! self::is_trusted_issuer( $candidate ) ) continue;
				$advertised[] = $candidate;
			}
			$advertised = array_values( array_unique( $advertised ) );
		}
		$resource = untrailingslashit( trim( (string) $resource ) );
		if ( '' !== $resource ) {
			$advertised = array_values( array_filter( $advertised, static function ( $issuer ) use ( $resource ) {
				return self::issuer_allowed_for_resource( $issuer, $resource );
			} ) );
		}
		return $advertised;
	}

	public static function configured_user_id_for_issuer( $issuer ) {
		return self::configured_user_id( (string) $issuer );
	}

	public static function authority_type_for_issuer( $issuer ) {
		$issuer = rtrim( trim( (string) $issuer ), '/' );
		$registry = self::authority_registry();
		return isset( $registry[ $issuer ]['type'] ) ? (string) $registry[ $issuer ]['type'] : '';
	}

	public static function authority_identity_for_issuer( $issuer ) {
		$issuer = rtrim( trim( (string) $issuer ), '/' );
		if ( '' === $issuer || ! self::is_trusted_issuer( $issuer ) ) return array();
		$type = self::authority_type_for_issuer( $issuer );
		$type = in_array( $type, array( 'local', 'external', 'managed', 'custom' ), true ) ? $type : 'custom';
		return array(
			'authority_id' => 'oauth-authority:v1:' . substr( hash( 'sha256', $issuer ), 0, 24 ),
			'authority_type' => $type,
			'issuer' => $issuer,
			'issuer_fingerprint' => self::issuer_fingerprint_for_issuer( $issuer ),
			'authorizing' => false,
			'mutation_performed' => false,
		);
	}

	public static function issuer_fingerprint_for_issuer( $issuer ) {
		$issuer = rtrim( trim( (string) $issuer ), '/' );
		if ( '' === $issuer ) return '';
		return hash( 'sha256', 'oauth-issuer' . "\0" . $issuer );
	}

	public static function resource_policy_for_issuer( $issuer ) {
		$issuer = rtrim( trim( (string) $issuer ), '/' );
		if ( ! self::is_trusted_issuer( $issuer ) ) return array();

		$known = array( 'mad4b-chatgpt', 'mad4b-enrollment', 'mad4b-developer', 'mad4b-developer-breakglass' );
		$allowed = $known;
		if ( defined( 'MAD4B_MCP_OAUTH_RESOURCE_POLICY_BY_ISSUER' ) ) {
			$policies = constant( 'MAD4B_MCP_OAUTH_RESOURCE_POLICY_BY_ISSUER' );
			if ( is_array( $policies ) ) {
				foreach ( $policies as $bound_issuer => $resources ) {
					if ( ! is_string( $bound_issuer ) || ! hash_equals( $issuer, rtrim( trim( $bound_issuer ), '/' ) ) ) continue;
					$items = is_array( $resources ) ? $resources : preg_split( '/[\\s,]+/', (string) $resources );
					$allowed = array();
					foreach ( is_array( $items ) ? array_slice( $items, 0, 16 ) : array() as $server_id ) {
						if ( ! is_string( $server_id ) ) continue;
						$server_id = sanitize_key( $server_id );
						if ( in_array( $server_id, $known, true ) ) $allowed[] = $server_id;
					}
					$allowed = array_values( array_unique( $allowed ) );
					break;
				}
			}
		}
		return $allowed;
	}

	public static function issuer_allowed_for_resource( $issuer, $resource ) {
		$server_id = self::server_id_for_resource( $resource );
		return '' !== $server_id && in_array( $server_id, self::resource_policy_for_issuer( $issuer ), true );
	}

	public static function resource_policy_id_for_issuer( $issuer ) {
		$resources = self::resource_policy_for_issuer( $issuer );
		sort( $resources, SORT_STRING );
		return 'oauth-resource-policy:v1:' . substr( hash( 'sha256', implode( "\n", $resources ) ), 0, 24 );
	}

	private static function server_id_for_resource( $resource ) {
		$resource = untrailingslashit( trim( (string) $resource ) );
		foreach ( array( 'mad4b-chatgpt', 'mad4b-enrollment', 'mad4b-developer', 'mad4b-developer-breakglass' ) as $server_id ) {
			if ( hash_equals( self::resource_identifier( $server_id ), $resource ) ) return $server_id;
		}
		return '';
	}

	public static function is_trusted_issuer( $issuer ) {
		if ( ! is_string( $issuer ) || '' === $issuer || strlen( $issuer ) > self::MAX_URI_BYTES ) return false;
		foreach ( self::trusted_issuers() as $trusted ) if ( hash_equals( $trusted, $issuer ) ) return true;
		return false;
	}

	public static function primary_issuer() {
		$mode = self::authority_mode();
		$registry = self::authority_registry();
		if ( 'external' === $mode || 'hybrid' === $mode ) foreach ( $registry as $issuer => $authority ) if ( 'external' === $authority['type'] ) return $issuer;
		foreach ( $registry as $issuer => $authority ) return $issuer;
		return '';
	}

	public static function allowed_subjects_for_issuer( $issuer ) {
		if ( ! self::is_trusted_issuer( $issuer ) ) return array();
		if ( defined( 'MAD4B_MCP_OAUTH_ALLOWED_SUBJECT_BINDINGS' ) ) {
			$bindings = constant( 'MAD4B_MCP_OAUTH_ALLOWED_SUBJECT_BINDINGS' );
			if ( is_array( $bindings ) ) {
				foreach ( $bindings as $bound_issuer => $subjects ) {
					if ( ! is_string( $bound_issuer ) ) continue;
					$bound_issuer = rtrim( trim( $bound_issuer ), '/' );
					if ( ! hash_equals( $issuer, $bound_issuer ) ) continue;
					return self::normalize_subjects( $subjects );
				}
			}
		}
		if ( 'hybrid' === self::authority_mode() || 1 !== count( self::authority_registry() ) ) return array();
		if ( ! defined( 'MAD4B_MCP_OAUTH_ALLOWED_SUBJECTS' ) ) return array();
		return self::normalize_subjects( constant( 'MAD4B_MCP_OAUTH_ALLOWED_SUBJECTS' ) );
	}

	/** Dynamic only for this site's locally signed delegated subjects. */
	public static function dynamic_local_subject_policy( $issuer ) {
		$local = self::local_issuer();
		return '' !== $local && is_string( $issuer ) && hash_equals( $local, $issuer )
			&& class_exists( 'MAD4B_SCP_Staging_OAuth_Autoconfig', false )
			&& method_exists( 'MAD4B_SCP_Staging_OAuth_Autoconfig', 'dynamic_subject_policy' )
			&& MAD4B_SCP_Staging_OAuth_Autoconfig::dynamic_subject_policy();
	}

	private static function native_subject_user_id( $issuer, $subject ) {
		if ( ! self::dynamic_local_subject_policy( $issuer ) || ! is_string( $subject )
			|| ! preg_match( '/^user:([1-9][0-9]*)$/D', $subject, $match ) ) return 0;
		$id = (int) $match[1];
		if ( (string) $id !== $match[1] || ! class_exists( 'MAD4B_SCP_Policy', false )
			|| true !== MAD4B_SCP_Policy::can_connect_user( $id ) ) return 0;
		return $id;
	}

	public static function subject_allowed( $issuer, $subject ) {
		if ( ! is_string( $subject ) || '' === $subject || strlen( $subject ) > self::MAX_SUBJECT_BYTES || preg_match( '/[\s,]/', $subject ) ) return false;
		if ( self::dynamic_local_subject_policy( $issuer ) ) return self::native_subject_user_id( $issuer, $subject ) > 0;
		foreach ( self::allowed_subjects_for_issuer( $issuer ) as $allowed ) if ( hash_equals( $allowed, $subject ) ) return true;
		return false;
	}

	public static function verified_bearer_active() {
		return is_array( self::$verified_context ) && ! empty( self::$verified_context['authenticated'] ) && 'oauth2_bearer' === (string) self::$verified_context['auth_method'];
	}

	public static function verified_bearer_has_scope( $scope ) {
		$scope = trim( (string) $scope );
		if ( '' === $scope || ! self::verified_bearer_active() ) return false;
		$scopes = isset( self::$verified_context['token_scopes'] ) && is_array( self::$verified_context['token_scopes'] )
			? self::$verified_context['token_scopes']
			: array();
		foreach ( $scopes as $granted ) if ( is_string( $granted ) && hash_equals( $scope, $granted ) ) return true;
		return false;
	}

	public static function verified_bearer_client_is( $client_id ) {
		$client_id = trim( (string) $client_id );
		if ( '' === $client_id || strlen( $client_id ) > self::MAX_URI_BYTES || ! self::verified_bearer_active() ) return false;
		$actual = isset( self::$verified_context['client_fingerprint'] ) ? strtolower( trim( (string) self::$verified_context['client_fingerprint'] ) ) : '';
		if ( 1 !== preg_match( '/^[a-f0-9]{64}$/', $actual ) ) return false;
		foreach ( self::trusted_issuers() as $issuer ) {
			$expected = hash( 'sha256', 'oauth-client' . "\0" . $issuer . "\0" . $client_id );
			if ( hash_equals( $expected, $actual ) ) return true;
		}
		return false;
	}

	/**
	 * Return an exact, trusted ChatGPT client only AFTER the current bearer
	 * was verified (RS256/issuer/audience/user/scope) and its client fingerprint
	 * matches the same signed token's client_id claim. No arbitrary URL lookup.
	 */
	public static function verified_bearer_trusted_chatgpt_client_id() {
		if ( ! self::verified_bearer_active() || ! class_exists( 'MAD4B_SCP_Local_OAuth_Server' ) ) return '';
		$id = isset( self::$verified_context['client_id'] ) ? self::$verified_context['client_id'] : '';
		if ( ! MAD4B_SCP_Local_OAuth_Server::trusted_chatgpt_client_id( $id ) ) return '';
		return self::verified_bearer_client_is( $id ) ? $id : '';
	}

	/** Reset request-local OAuth authority before a bearer is evaluated. */
	public static function reset_verified_bearer_context( $bearer_request = false ) {
		self::$verified_context = null;
		if ( $bearer_request ) wp_set_current_user( 0 );
	}

	public static function authorization_server_metadata_urls( $issuer = '' ) {
		$issuer = '' === $issuer ? self::primary_issuer() : (string) $issuer;
		if ( '' === $issuer || ! self::is_trusted_issuer( $issuer ) ) return array();
		$parts = wp_parse_url( $issuer );
		if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) return array();
		$origin = strtolower( (string) $parts['scheme'] ) . '://' . strtolower( (string) $parts['host'] );
		if ( isset( $parts['port'] ) ) $origin .= ':' . (int) $parts['port'];
		$issuer_path = isset( $parts['path'] ) ? '/' . ltrim( rtrim( (string) $parts['path'], '/' ), '/' ) : '';
		if ( '/' === $issuer_path ) $issuer_path = '';
		return array_values( array_unique( array_map( 'esc_url_raw', array(
			$issuer . '/.well-known/openid-configuration',
			$origin . '/.well-known/oauth-authorization-server' . $issuer_path,
			$issuer . '/.well-known/oauth-authorization-server',
		) ) ) );
	}

	/** Contain unexpected OAuth faults for MCP resources without changing policy. */
	public static function authenticate_rest_request( $result, $server, $request ) {
		try {
			return self::authenticate_rest_request_impl( $result, $server, $request );
		} catch ( Throwable $error ) {
			// Never alter unrelated WP REST routes or expose exception text.
			$route = '';
			try {
				if ( is_object( $request ) && method_exists( $request, 'get_route' ) ) {
					$route = '/' . ltrim( (string) $request->get_route(), '/' );
				}
			} catch ( Throwable $ignored ) {}
			if ( 0 !== strpos( $route, '/mcp/mad4b-' ) ) throw $error; // Preserve unrelated REST behavior.
			try { self::reset_verified_bearer_context( true ); } catch ( Throwable $ignored ) {}
			if ( class_exists( 'MAD4B_SCP_MCP_Transport_Admission', false ) ) {
				try {
					MAD4B_SCP_MCP_Transport_Admission::observe_rejection( 'oauth_exception', 503, 'mad4b_oauth_evaluation_exception' );
				} catch ( Throwable $ignored ) { /* Optional diagnostic must never defeat OAuth fail-closed response. */ }
			}
			$response = new WP_REST_Response(
				array( 'error' => 'mad4b_oauth_evaluation_exception',
					'message' => 'Protected OAuth evaluation failed.' ), 503
			);
			$response->header( 'Cache-Control', 'no-store' );
			return $response;
		}
	}

	private static function authenticate_rest_request_impl( $result, $server, $request ) {
		if ( null !== $result ) return $result;
		if ( ! is_object( $request ) || ! method_exists( $request, 'get_route' ) ) return $result;
		$route = '/' . ltrim( rtrim( (string) $request->get_route(), '/' ), '/' );
		$resource = self::resource_for_route( $route );
		if ( '' === $resource ) return $result;
		if ( method_exists( $request, 'get_method' ) && 'OPTIONS' === strtoupper( (string) $request->get_method() ) ) return $result;

		if ( class_exists( 'MAD4B_SCP_MCP_MU_Bootstrap_Refresh' ) && method_exists( 'MAD4B_SCP_MCP_MU_Bootstrap_Refresh', 'runtime_transaction_gate' ) ) {
			$transaction_gate = MAD4B_SCP_MCP_MU_Bootstrap_Refresh::runtime_transaction_gate();
			if ( empty( $transaction_gate['ready'] ) ) {
				return self::unauthorized_response(
					isset( $transaction_gate['blocker'] ) ? (string) $transaction_gate['blocker'] : 'mu_bootstrap_transaction_pending',
					'MAD4B protected resources are quarantined until the managed MU filesystem transaction is reconciled.',
					503,
					$resource
				);
			}
		}

		$status = self::status();
		if ( empty( $status['effective'] ) ) return self::unauthorized_response( 'mad4b_oauth_resource_bridge_not_effective', 'OAuth resource bridge is not effective for this environment.', 503, $resource );
		// Local-only REST path: WordPress has independently authenticated this
		// application's Basic credential. Agent binding and ability grants are
		// still checked by the downstream MAD4B authorization contract.
		if ( class_exists( 'MAD4B_SCP_Application_Password_Agent_Bridge' )
			&& MAD4B_SCP_Application_Password_Agent_Bridge::verified_for_mcp_request( $request ) ) {
			self::reset_verified_bearer_context( true );
			return $result;
		}
		$authorization = method_exists( $request, 'get_header' ) ? trim( (string) $request->get_header( 'authorization' ) ) : '';
		// WordPress REST authenticates the first-party cookie and X-WP-Nonce
		// before rest_pre_dispatch. Preserve that verified user BEFORE the
		// passwordless fallback clears request-local OAuth identity. An
		// explicitly supplied Authorization header must NEVER fall back to
		// cookie credentials if the bearer/Passwordless claim is invalid.
		$nonce = method_exists( $request, 'get_header' ) ? (string) $request->get_header( 'x-wp-nonce' ) : '';
		if ( '' === $authorization && '' !== $nonce
			&& is_user_logged_in() && current_user_can( 'manage_options' )
			&& wp_verify_nonce( $nonce, 'wp_rest' ) ) {
			self::reset_verified_bearer_context( false );
			return $result;
		}
		if ( class_exists( 'MAD4B_SCP_Passwordless_Connection' ) ) {
			// Clear stale OAuth identity before an independently verified local
			// Passwordless claim; invalid claims cannot restore cookie authority.
			self::reset_verified_bearer_context( true );
			if ( MAD4B_SCP_Passwordless_Connection::verify_mcp( $request ) ) return $result;
		}
		if ( '' === $authorization ) {
			self::reset_verified_bearer_context( false );
			if ( is_user_logged_in() && current_user_can( 'manage_options' ) ) return $result;
			return self::unauthorized_response( 'mad4b_oauth_bearer_required', 'OAuth bearer token is required for this remote MAD4B transport.', 401, $resource );
		}
		self::reset_verified_bearer_context( true );

		$token = self::extract_bearer_token( $authorization );
		if ( is_wp_error( $token ) ) return self::unauthorized_response( $token->get_error_code(), $token->get_error_message(), 401, $resource );
		$verified = self::verify_access_token( $token, $resource );
		unset( $token );
		if ( is_wp_error( $verified ) ) {
			$status_code = 'mad4b_oauth_subject_not_approved' === $verified->get_error_code() ? 403 : 401;
			return self::unauthorized_response( $verified->get_error_code(), $verified->get_error_message(), $status_code, $resource );
		}

		$dynamic_subject = self::dynamic_local_subject_policy( $verified['issuer'] );
		$user_id = $dynamic_subject ? self::native_subject_user_id( $verified['issuer'], $verified['subject'] ) : self::configured_user_id( $verified['issuer'] );
		$user = $user_id > 0 ? get_userdata( $user_id ) : false;
		if ( ! $user || ( $dynamic_subject ? ! user_can( $user, 'read' ) : ! user_can( $user, 'manage_options' ) ) ) return self::unauthorized_response( 'mad4b_oauth_wp_subject_invalid', 'Configured OAuth WordPress subject is missing required capability.', 403 );
		wp_set_current_user( $user_id );
		$developer_resource = hash_equals( self::resource_identifier( 'mad4b-developer' ), $resource )
			|| hash_equals( self::resource_identifier( 'mad4b-developer-breakglass' ), $resource );
		$subject_type = 'oauth';
		$normal_subject_fingerprint = hash( 'sha256', 'oauth' . "\0" . $verified['issuer'] . "\0" . $verified['subject'] );
		$subject_fingerprint = $normal_subject_fingerprint;
		if ( $developer_resource ) {
			$client_fingerprint = isset( $verified['client_fingerprint'] ) ? strtolower( trim( (string) $verified['client_fingerprint'] ) ) : '';
			if ( 1 !== preg_match( '/^[a-f0-9]{64}$/', $client_fingerprint ) ) return self::unauthorized_response( 'mad4b_developer_oauth_client_required', 'Developer MCP requires an attributable OAuth client identity.', 401, $resource );
			$subject_type = 'oauth_developer';
			$subject_fingerprint = hash( 'sha256', 'oauth-developer' . "\0" . $normal_subject_fingerprint . "\0" . $client_fingerprint );
		}
		self::$verified_context = array(
			'authenticated' => true,
			'subject_type' => $subject_type,
			'subject_fingerprint' => $subject_fingerprint,
			'issuer_fingerprint' => isset( $verified['issuer_fingerprint'] ) ? (string) $verified['issuer_fingerprint'] : '',
			'client_fingerprint' => isset( $verified['client_fingerprint'] ) ? (string) $verified['client_fingerprint'] : '',
			'client_id' => isset( $verified['client_id'] ) ? (string) $verified['client_id'] : '',
			'session_fingerprint' => isset( $verified['session_fingerprint'] ) ? (string) $verified['session_fingerprint'] : '',
			'token_scopes' => $verified['scopes'],
			'approval_ticket_id' => '',
			'auth_method' => 'oauth2_bearer',
			'wp_user_id' => $user_id,
			'origin' => $developer_resource ? 'mcp_developer' : 'mcp',
		);
		// Backfill an ALREADY linked account on its first verified MCP call;
		// no reconnect, manually copied App ID or Site Profile write needed.
		if ( ! $developer_resource && class_exists( 'MAD4B_SCP_ChatGPT_Auto_Binding' ) ) {
			MAD4B_SCP_ChatGPT_Auto_Binding::observe_verified_mcp_request( $resource, $user_id );
		}
		return $result;
	}

	public static function filter_identity_context( $context ) {
		if ( ! is_array( $context ) || ! is_array( self::$verified_context ) ) return $context;
		// Keep the exact client ID request-local. Expose only its existing
		// fingerprint through the public identity-context contract.
		$safe_context = self::$verified_context;
		unset( $safe_context['client_id'] );
		return array_merge( $context, $safe_context );
	}

	/**
	 * A 401 Bearer challenge names the scopes REQUIRED to retry the request,
	 * not every optional scope available to that protected resource.
	 * For the ChatGPT MCP read entrypoint, only mad4b:read is mandatory;
	 * existing per-Ability step-up, approval and Breakglass checks are unchanged.
	 */
	public static function challenge_required_scopes( $resource ) {
		$resource = untrailingslashit( trim( (string) $resource ) );
		if ( hash_equals( self::resource_identifier(), $resource ) )
			return array( self::READ_SCOPE );
		return self::scopes_for_resource( $resource );
	}

	public static function challenge_header( $resource = '' ) {
		$resource = untrailingslashit( trim( (string) $resource ) );
		if ( '' === $resource ) $resource = self::resource_identifier();
		$metadata = hash_equals( self::resource_identifier(), $resource ) && class_exists( 'MAD4B_SCP_MCP_Client_Compatibility' )
			? MAD4B_SCP_MCP_Client_Compatibility::authoritative_well_known_url()
			: self::metadata_url( $resource );
		return 'Bearer resource_metadata="' . esc_url_raw( $metadata ) . '", scope="' . implode( ' ', self::challenge_required_scopes( $resource ) ) . '"';
	}

	private static function unauthorized_response( $code, $message, $status = 401, $resource = '' ) {
		if ( class_exists( 'MAD4B_SCP_MCP_Transport_Admission', false ) ) {
			MAD4B_SCP_MCP_Transport_Admission::observe_rejection( 'oauth', (int) $status, (string) $code );
		}
		$response = new WP_REST_Response( array( 'error' => sanitize_key( (string) $code ), 'message' => sanitize_text_field( (string) $message ) ), (int) $status );
		$response->header( 'WWW-Authenticate', self::challenge_header( $resource ) );
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}

	private static function extract_bearer_token( $authorization ) {
		if ( ! is_string( $authorization ) || strlen( $authorization ) > self::MAX_TOKEN_BYTES + 32 ) return new WP_Error( 'mad4b_oauth_authorization_header_invalid', 'Authorization header is invalid.' );
		if ( ! preg_match( '/^Bearer\s+(\S+)$/i', trim( $authorization ), $matches ) ) return new WP_Error( 'mad4b_oauth_bearer_malformed', 'Authorization header must contain a Bearer token.' );
		$token = (string) $matches[1];
		if ( '' === $token || strlen( $token ) > self::MAX_TOKEN_BYTES ) return new WP_Error( 'mad4b_oauth_bearer_size_invalid', 'Bearer token length is invalid.' );
		return $token;
	}

	private static function verify_access_token( $token, $resource ) {
		$parts = explode( '.', (string) $token );
		if ( 3 !== count( $parts ) ) return new WP_Error( 'mad4b_oauth_jwt_malformed', 'Access token must be a compact JWT.' );
		$header = self::decode_json_segment( $parts[0] );
		$claims = self::decode_json_segment( $parts[1] );
		$signature = self::base64url_decode( $parts[2] );
		if ( is_wp_error( $header ) || is_wp_error( $claims ) || false === $signature ) return new WP_Error( 'mad4b_oauth_jwt_decode_failed', 'Unable to decode access token.' );
		if ( ! isset( $header['alg'] ) || 'RS256' !== $header['alg'] ) return new WP_Error( 'mad4b_oauth_jwt_alg_denied', 'Only RS256 access tokens are accepted.' );
		$kid = isset( $header['kid'] ) && is_string( $header['kid'] ) ? trim( $header['kid'] ) : '';
		if ( '' === $kid || strlen( $kid ) > 255 ) return new WP_Error( 'mad4b_oauth_jwt_kid_missing', 'JWT key identifier is required.' );

		$issuer = isset( $claims['iss'] ) && is_string( $claims['iss'] ) ? $claims['iss'] : '';
		if ( '' === $issuer || strlen( $issuer ) > self::MAX_URI_BYTES || ! self::is_trusted_issuer( $issuer ) ) return new WP_Error( 'mad4b_oauth_issuer_untrusted', 'Access token issuer is not a configured trusted authority.' );
		if ( ! self::issuer_allowed_for_resource( $issuer, $resource ) ) return new WP_Error( 'mad4b_oauth_authority_resource_denied', 'OAuth authority is not permitted for this protected resource.' );
		$discovery = self::authorization_server_metadata( $issuer );
		if ( is_wp_error( $discovery ) ) return $discovery;
		$jwks = self::jwks( $discovery['jwks_uri'], $issuer, false );
		if ( is_wp_error( $jwks ) ) return $jwks;
		$key = self::matching_jwk( $jwks, $kid );
		if ( is_wp_error( $key ) && 'mad4b_oauth_jwk_not_found' === $key->get_error_code() && self::claim_jwks_refresh_slot( $issuer, $discovery['jwks_uri'] ) ) {
			$jwks = self::jwks( $discovery['jwks_uri'], $issuer, true );
			if ( is_wp_error( $jwks ) ) return $jwks;
			$key = self::matching_jwk( $jwks, $kid );
		}
		if ( is_wp_error( $key ) ) return $key;
		$public_key = self::public_key_from_jwk( $key );
		if ( is_wp_error( $public_key ) ) return $public_key;
		$verified = openssl_verify( $parts[0] . '.' . $parts[1], $signature, $public_key, OPENSSL_ALGO_SHA256 );
		if ( 1 !== $verified ) return new WP_Error( 'mad4b_oauth_jwt_signature_invalid', 'JWT signature verification failed.' );
		$validated = self::validate_claims( $claims, $issuer, $resource );
		if ( is_wp_error( $validated ) ) return $validated;
		if ( ! self::subject_allowed( $issuer, $validated['subject'] ) ) return new WP_Error( 'mad4b_oauth_subject_not_approved', 'OAuth subject is not approved for this issuer and protected resource.' );
		return $validated;
	}

	private static function validate_claims( array $claims, $issuer, $resource ) {
		if ( ! isset( $claims['iss'] ) || ! is_string( $claims['iss'] ) || ! hash_equals( $issuer, $claims['iss'] ) ) return new WP_Error( 'mad4b_oauth_issuer_mismatch', 'Access token issuer does not match selected authority.' );
		$site_identity = self::validate_local_site_identity_claim( $claims, $issuer );
		if ( is_wp_error( $site_identity ) ) return $site_identity;
		$subject = isset( $claims['sub'] ) && is_string( $claims['sub'] ) ? trim( $claims['sub'] ) : '';
		if ( '' === $subject || strlen( $subject ) > self::MAX_SUBJECT_BYTES ) return new WP_Error( 'mad4b_oauth_subject_missing', 'Access token subject is missing.' );
		$resource = untrailingslashit( trim( (string) $resource ) );
		if ( ! self::is_protected_resource( $resource ) ) return new WP_Error( 'mad4b_oauth_resource_mismatch', 'Access token resource is not a protected MAD4B resource.' );
		if ( ! self::audience_contains( isset( $claims['aud'] ) ? $claims['aud'] : null, $resource ) ) return new WP_Error( 'mad4b_oauth_audience_mismatch', 'Access token audience does not match the MAD4B ChatGPT resource.' );
		if ( ! isset( $claims['resource'] ) || ! is_string( $claims['resource'] ) || ! hash_equals( $resource, untrailingslashit( trim( $claims['resource'] ) ) ) ) return new WP_Error( 'mad4b_oauth_resource_mismatch', 'Access token resource claim must exactly match the MAD4B ChatGPT resource.' );
		$now = time();
		if ( ! isset( $claims['exp'] ) || ! is_numeric( $claims['exp'] ) || (int) $claims['exp'] < $now - self::CLOCK_SKEW ) return new WP_Error( 'mad4b_oauth_token_expired', 'Access token is expired or missing exp.' );
		if ( isset( $claims['nbf'] ) && ( ! is_numeric( $claims['nbf'] ) || (int) $claims['nbf'] > $now + self::CLOCK_SKEW ) ) return new WP_Error( 'mad4b_oauth_token_not_yet_valid', 'Access token is not yet valid.' );
		if ( isset( $claims['iat'] ) && ( ! is_numeric( $claims['iat'] ) || (int) $claims['iat'] > $now + self::CLOCK_SKEW ) ) return new WP_Error( 'mad4b_oauth_token_iat_invalid', 'Access token issued-at time is invalid.' );
		$scopes = self::extract_scopes( $claims );
		if ( is_wp_error( $scopes ) ) return $scopes;
		if ( ! in_array( self::READ_SCOPE, $scopes, true ) ) return new WP_Error( 'mad4b_oauth_scope_missing', 'Access token does not grant mad4b:read.' );
		$client_id = '';
		if ( isset( $claims['client_id'] ) ) {
			if ( ! is_string( $claims['client_id'] ) || '' === trim( $claims['client_id'] ) || strlen( trim( $claims['client_id'] ) ) > self::MAX_URI_BYTES ) return new WP_Error( 'mad4b_oauth_client_claim_invalid', 'Access token client_id claim is invalid.' );
			$client_id = trim( $claims['client_id'] );
		}
		if ( isset( $claims['azp'] ) ) {
			if ( ! is_string( $claims['azp'] ) || '' === trim( $claims['azp'] ) || strlen( trim( $claims['azp'] ) ) > self::MAX_URI_BYTES ) return new WP_Error( 'mad4b_oauth_authorized_party_invalid', 'Access token azp claim is invalid.' );
			$azp = trim( $claims['azp'] );
			if ( '' !== $client_id && ! hash_equals( $client_id, $azp ) ) return new WP_Error( 'mad4b_oauth_client_claim_mismatch', 'Access token client_id and azp claims disagree.' );
			if ( '' === $client_id ) $client_id = $azp;
		}
		$jti = '';
		if ( isset( $claims['jti'] ) ) {
			if ( ! is_string( $claims['jti'] ) || '' === trim( $claims['jti'] ) || strlen( trim( $claims['jti'] ) ) > 512 ) return new WP_Error( 'mad4b_oauth_jti_invalid', 'Access token jti claim is invalid.' );
			$jti = trim( $claims['jti'] );
		}
		return array(
			'issuer' => $issuer,
			'subject' => $subject,
			'scopes' => $scopes,
			'issuer_fingerprint' => self::issuer_fingerprint_for_issuer( $issuer ),
			'client_id' => $client_id,
			'client_fingerprint' => '' !== $client_id ? hash( 'sha256', 'oauth-client' . "\0" . $issuer . "\0" . $client_id ) : '',
			'session_fingerprint' => '' !== $jti ? hash( 'sha256', 'oauth-token-instance' . "\0" . $issuer . "\0" . $jti ) : '',
		);
	}

	/**
	 * Locally issued tokens are bound to the current Site/portable identity.
	 * External issuers keep their own claim contract and are not required to emit
	 * a MAD4B-local claim.
	 */
	private static function validate_local_site_identity_claim( array $claims, $issuer ) {
		if ( ! class_exists( 'MAD4B_SCP_Local_OAuth_Server' ) || ! method_exists( 'MAD4B_SCP_Local_OAuth_Server', 'issuer' ) ) return true;
		$local_issuer = rtrim( trim( (string) MAD4B_SCP_Local_OAuth_Server::issuer() ), '/' );
		$issuer = rtrim( trim( (string) $issuer ), '/' );
		if ( '' === $local_issuer || ! hash_equals( $local_issuer, $issuer ) ) return true;

		$expected = '';
		if ( class_exists( 'MAD4B_SCP_Site_Profile' ) && MAD4B_SCP_Site_Profile::origin_enrolled() ) {
			$expected = strtolower( trim( (string) MAD4B_SCP_Site_Profile::site_uuid() ) );
		} elseif ( class_exists( 'MAD4B_SCP_Portable_Readonly_Connection' ) && MAD4B_SCP_Portable_Readonly_Connection::effective() ) {
			$expected = strtolower( trim( (string) MAD4B_SCP_Portable_Readonly_Connection::connection_uuid() ) );
		}
		$token_uuid = isset( $claims['mad4b_site_uuid'] ) && is_string( $claims['mad4b_site_uuid'] )
			? strtolower( trim( $claims['mad4b_site_uuid'] ) )
			: '';
		if ( 1 !== preg_match( '/^[a-f0-9]{8}-[a-f0-9]{4}-[1-5][a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/i', $expected )
			|| 1 !== preg_match( '/^[a-f0-9]{8}-[a-f0-9]{4}-[1-5][a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/i', $token_uuid )
			|| ! hash_equals( $expected, $token_uuid ) ) {
			return new WP_Error( 'mad4b_oauth_site_identity_mismatch', 'Locally issued access token belongs to a different Site Profile identity.' );
		}
		return true;
	}

	private static function extract_scopes( array $claims ) {
		$raw = array();
		if ( isset( $claims['scope'] ) && is_string( $claims['scope'] ) ) $raw = preg_split( '/\s+/', trim( $claims['scope'] ) );
		elseif ( isset( $claims['scp'] ) && is_array( $claims['scp'] ) ) $raw = $claims['scp'];
		elseif ( isset( $claims['scp'] ) && is_string( $claims['scp'] ) ) $raw = preg_split( '/\s+/', trim( $claims['scp'] ) );
		$scopes = array();
		foreach ( is_array( $raw ) ? $raw : array() as $scope ) {
			if ( ! is_string( $scope ) ) return new WP_Error( 'mad4b_oauth_scope_invalid', 'Access token scopes must be strings.' );
			$scope = trim( $scope );
			if ( '' === $scope ) continue;
			if ( strlen( $scope ) > 255 || false !== strpos( $scope, '*' ) ) return new WP_Error( 'mad4b_oauth_scope_invalid', 'Access token contains an invalid scope.' );
			$scopes[] = $scope;
			if ( class_exists( 'MAD4B_SCP_Identity_Context' ) && count( $scopes ) > MAD4B_SCP_Identity_Context::MAX_SCOPES ) return new WP_Error( 'mad4b_oauth_scope_count_invalid', 'Access token contains too many scopes.' );
			if ( count( $scopes ) > 200 ) return new WP_Error( 'mad4b_oauth_scope_count_invalid', 'Access token contains too many scopes.' );
		}
		return array_values( array_unique( $scopes ) );
	}

	private static function audience_contains( $audience, $expected ) {
		if ( is_string( $audience ) ) return strlen( $audience ) <= self::MAX_URI_BYTES && hash_equals( $expected, $audience );
		if ( ! is_array( $audience ) || count( $audience ) > 20 ) return false;
		foreach ( $audience as $candidate ) if ( is_string( $candidate ) && strlen( $candidate ) <= self::MAX_URI_BYTES && hash_equals( $expected, $candidate ) ) return true;
		return false;
	}

	private static function authorization_server_metadata( $issuer ) {
		if ( ! self::is_trusted_issuer( $issuer ) ) return new WP_Error( 'mad4b_oauth_issuer_unconfigured', 'OAuth issuer is not configured as a trusted authority.' );
		$key = 'mad4b_oauth_discovery_' . substr( hash( 'sha256', $issuer ), 0, 32 );
		$cached = get_transient( $key );
		if ( is_array( $cached ) ) return $cached;

		// Same-process Local OAuth must never depend on an outbound/loopback HTTP
		// request to verify its own tokens. Besides avoiding deadlock/timeouts on
		// constrained hosts, this preserves the exact same issuer/origin/PKCE checks
		// against the authoritative local metadata object.
		$local_issuer = self::local_issuer();
		if ( '' !== $local_issuer && hash_equals( $local_issuer, rtrim( (string) $issuer, '/' ) )
			&& class_exists( 'MAD4B_SCP_Local_OAuth_Server' )
			&& method_exists( 'MAD4B_SCP_Local_OAuth_Server', 'metadata' ) ) {
			$metadata = MAD4B_SCP_Local_OAuth_Server::metadata();
			if ( is_array( $metadata )
				&& isset( $metadata['issuer'] ) && is_string( $metadata['issuer'] ) && hash_equals( $issuer, $metadata['issuer'] )
				&& ! empty( $metadata['jwks_uri'] ) && self::same_origin_https_url( $metadata['jwks_uri'], $issuer )
				&& ! empty( $metadata['authorization_endpoint'] ) && self::same_origin_https_url( $metadata['authorization_endpoint'], $issuer )
				&& ! empty( $metadata['token_endpoint'] ) && self::same_origin_https_url( $metadata['token_endpoint'], $issuer )
				&& ! empty( $metadata['code_challenge_methods_supported'] ) && is_array( $metadata['code_challenge_methods_supported'] )
				&& in_array( 'S256', $metadata['code_challenge_methods_supported'], true ) ) {
				$bounded = array(
					'issuer' => $issuer,
					'jwks_uri' => esc_url_raw( $metadata['jwks_uri'] ),
					'authorization_endpoint' => esc_url_raw( $metadata['authorization_endpoint'] ),
					'token_endpoint' => esc_url_raw( $metadata['token_endpoint'] ),
					'code_challenge_methods_supported' => array( 'S256' ),
				);
				set_transient( $key, $bounded, self::CACHE_TTL );
				return $bounded;
			}
			return new WP_Error( 'mad4b_oauth_local_metadata_invalid', 'Local OAuth metadata is unavailable or not MCP-compatible.' );
		}

		foreach ( self::authorization_server_metadata_urls( $issuer ) as $url ) {
			$args = array( 'timeout' => 5, 'redirection' => 0, 'headers' => array( 'Accept' => 'application/json' ), 'mad4b_oauth_fetch' => 'discovery' );
			if ( class_exists( 'MAD4B_SCP_Egress_Policy' ) ) { $args = MAD4B_SCP_Egress_Policy::mark_request( 'oauth_discovery', $url, $issuer, $args ); if ( is_wp_error( $args ) ) return $args; }
			$response = wp_safe_remote_get( $url, $args );
			if ( is_wp_error( $response ) ) { $response = class_exists( 'MAD4B_SCP_Egress_Policy' ) ? MAD4B_SCP_Egress_Policy::classify_transport_error( $response, 'oauth_discovery' ) : $response; if ( 0 === strpos( (string) $response->get_error_code(), 'mad4b_egress_' ) ) return $response; continue; }
			if ( 200 !== (int) wp_remote_retrieve_response_code( $response ) ) continue;
			$body = (string) wp_remote_retrieve_body( $response );
			if ( '' === $body || strlen( $body ) > self::MAX_DISCOVERY_BYTES ) continue;
			$metadata = json_decode( $body, true );
			if ( ! is_array( $metadata ) || ! isset( $metadata['issuer'] ) || ! is_string( $metadata['issuer'] ) || ! hash_equals( $issuer, $metadata['issuer'] ) ) continue;
			if ( empty( $metadata['jwks_uri'] ) || ! self::same_origin_https_url( $metadata['jwks_uri'], $issuer ) ) continue;
			if ( empty( $metadata['authorization_endpoint'] ) || ! self::same_origin_https_url( $metadata['authorization_endpoint'], $issuer ) ) continue;
			if ( empty( $metadata['token_endpoint'] ) || ! self::same_origin_https_url( $metadata['token_endpoint'], $issuer ) ) continue;
			if ( empty( $metadata['code_challenge_methods_supported'] ) || ! is_array( $metadata['code_challenge_methods_supported'] ) || ! in_array( 'S256', $metadata['code_challenge_methods_supported'], true ) ) continue;
			$bounded = array(
				'issuer' => $issuer,
				'jwks_uri' => esc_url_raw( $metadata['jwks_uri'] ),
				'authorization_endpoint' => esc_url_raw( $metadata['authorization_endpoint'] ),
				'token_endpoint' => esc_url_raw( $metadata['token_endpoint'] ),
				'code_challenge_methods_supported' => array( 'S256' ),
			);
			set_transient( $key, $bounded, self::CACHE_TTL );
			return $bounded;
		}
		return new WP_Error( 'mad4b_oauth_discovery_unavailable', 'OAuth authorization-server metadata is unavailable or not MCP-compatible.' );
	}

	private static function jwks( $jwks_uri, $issuer, $force_refresh = false ) {
		if ( ! self::same_origin_https_url( $jwks_uri, $issuer ) ) return new WP_Error( 'mad4b_oauth_jwks_origin_invalid', 'OAuth JWKS URI must remain on the selected issuer origin.' );
		$key = 'mad4b_oauth_jwks_' . substr( hash( 'sha256', $issuer . "\0" . (string) $jwks_uri ), 0, 32 );
		if ( $force_refresh ) delete_transient( $key );
		$cached = get_transient( $key );
		if ( is_array( $cached ) ) return $cached;

		$local_issuer = self::local_issuer();
		if ( '' !== $local_issuer && hash_equals( $local_issuer, rtrim( (string) $issuer, '/' ) )
			&& class_exists( 'MAD4B_SCP_Local_OAuth_Server' )
			&& method_exists( 'MAD4B_SCP_Local_OAuth_Server', 'jwks_url' )
			&& method_exists( 'MAD4B_SCP_Local_OAuth_Server', 'jwks_document' )
			&& hash_equals( untrailingslashit( (string) MAD4B_SCP_Local_OAuth_Server::jwks_url() ), untrailingslashit( (string) $jwks_uri ) ) ) {
			$jwks = MAD4B_SCP_Local_OAuth_Server::jwks_document();
			if ( is_wp_error( $jwks ) ) return $jwks;
			if ( ! is_array( $jwks ) || empty( $jwks['keys'] ) || ! is_array( $jwks['keys'] ) || count( $jwks['keys'] ) > self::MAX_JWKS_KEYS ) {
				return new WP_Error( 'mad4b_oauth_jwks_invalid', 'Local OAuth JWKS payload is invalid.' );
			}
			$bounded = array( 'keys' => array_slice( $jwks['keys'], 0, self::MAX_JWKS_KEYS ) );
			set_transient( $key, $bounded, self::CACHE_TTL );
			return $bounded;
		}

		$args = array( 'timeout' => 5, 'redirection' => 0, 'headers' => array( 'Accept' => 'application/json' ), 'mad4b_oauth_fetch' => 'jwks' );
		if ( class_exists( 'MAD4B_SCP_Egress_Policy' ) ) { $args = MAD4B_SCP_Egress_Policy::mark_request( 'oauth_jwks', $jwks_uri, $issuer, $args ); if ( is_wp_error( $args ) ) return $args; }
		$response = wp_safe_remote_get( $jwks_uri, $args );
		if ( is_wp_error( $response ) ) { $response = class_exists( 'MAD4B_SCP_Egress_Policy' ) ? MAD4B_SCP_Egress_Policy::classify_transport_error( $response, 'oauth_jwks' ) : $response; if ( 0 === strpos( (string) $response->get_error_code(), 'mad4b_egress_' ) ) return $response; return new WP_Error( 'mad4b_oauth_jwks_unavailable', 'OAuth JWKS endpoint is unavailable.' ); }
		if ( 200 !== (int) wp_remote_retrieve_response_code( $response ) ) return new WP_Error( 'mad4b_oauth_jwks_unavailable', 'OAuth JWKS endpoint is unavailable.' );
		$body = (string) wp_remote_retrieve_body( $response );
		if ( '' === $body || strlen( $body ) > self::MAX_JWKS_BYTES ) return new WP_Error( 'mad4b_oauth_jwks_invalid', 'OAuth JWKS payload is empty or exceeds its size bound.' );
		$jwks = json_decode( $body, true );
		if ( ! is_array( $jwks ) || empty( $jwks['keys'] ) || ! is_array( $jwks['keys'] ) || count( $jwks['keys'] ) > self::MAX_JWKS_KEYS ) return new WP_Error( 'mad4b_oauth_jwks_invalid', 'OAuth JWKS payload is invalid.' );
		$bounded = array( 'keys' => array_slice( $jwks['keys'], 0, self::MAX_JWKS_KEYS ) );
		set_transient( $key, $bounded, self::CACHE_TTL );
		return $bounded;
	}

	private static function claim_jwks_refresh_slot( $issuer, $jwks_uri ) {
		$key = 'mad4b_oauth_jwks_refresh_' . substr( hash( 'sha256', $issuer . "\0" . (string) $jwks_uri ), 0, 32 );
		if ( false !== get_transient( $key ) ) return false;
		set_transient( $key, 1, self::JWKS_REFRESH_COOLDOWN );
		return true;
	}

	private static function matching_jwk( array $jwks, $kid ) {
		$matches = array();
		foreach ( isset( $jwks['keys'] ) && is_array( $jwks['keys'] ) ? $jwks['keys'] : array() as $key ) {
			if ( ! is_array( $key ) || ! isset( $key['kid'] ) || ! is_string( $key['kid'] ) || ! hash_equals( $kid, $key['kid'] ) ) continue;
			$matches[] = $key;
		}
		if ( 0 === count( $matches ) ) return new WP_Error( 'mad4b_oauth_jwk_not_found', 'JWT signing key was not found for kid.' );
		if ( 1 !== count( $matches ) ) return new WP_Error( 'mad4b_oauth_jwk_kid_ambiguous', 'JWKS contains more than one signing key for the requested kid.' );
		$key = $matches[0];
		if ( ! isset( $key['kty'] ) || 'RSA' !== $key['kty'] ) return new WP_Error( 'mad4b_oauth_jwk_type_invalid', 'JWT signing key must be RSA.' );
		if ( isset( $key['alg'] ) && ( ! is_string( $key['alg'] ) || 'RS256' !== $key['alg'] ) ) return new WP_Error( 'mad4b_oauth_jwk_alg_invalid', 'JWT signing key must use RS256.' );
		if ( isset( $key['use'] ) && ( ! is_string( $key['use'] ) || 'sig' !== $key['use'] ) ) return new WP_Error( 'mad4b_oauth_jwk_use_invalid', 'JWT key use must be sig when declared.' );
		if ( isset( $key['key_ops'] ) ) {
			if ( ! is_array( $key['key_ops'] ) ) return new WP_Error( 'mad4b_oauth_jwk_key_ops_invalid', 'JWT key_ops must be an array when declared.' );
			$ops = array();
			foreach ( $key['key_ops'] as $op ) {
				if ( ! is_string( $op ) || strlen( $op ) > 32 ) return new WP_Error( 'mad4b_oauth_jwk_key_ops_invalid', 'JWT key_ops contains an invalid operation.' );
				$ops[] = $op;
			}
			if ( ! in_array( 'verify', $ops, true ) ) return new WP_Error( 'mad4b_oauth_jwk_key_ops_invalid', 'JWT signing key must allow verify when key_ops is declared.' );
		}
		return $key;
	}

	private static function public_key_from_jwk( array $key ) {
		if ( isset( $key['x5c'] ) && is_array( $key['x5c'] ) && ! empty( $key['x5c'][0] ) && is_string( $key['x5c'][0] ) ) {
			$x5c = preg_replace( '/\s+/', '', $key['x5c'][0] );
			if ( ! is_string( $x5c ) || '' === $x5c || strlen( $x5c ) > 32768 || ! preg_match( '/^[A-Za-z0-9+\/=]+$/', $x5c ) ) return new WP_Error( 'mad4b_oauth_jwk_material_invalid', 'RSA x5c certificate material is invalid.' );
			$decoded = base64_decode( $x5c, true );
			if ( false === $decoded || strlen( $decoded ) > 24576 ) return new WP_Error( 'mad4b_oauth_jwk_material_invalid', 'RSA x5c certificate material is invalid.' );
			$pem = "-----BEGIN CERTIFICATE-----\n" . chunk_split( $x5c, 64, "\n" ) . "-----END CERTIFICATE-----\n";
			return self::validated_rsa_public_key( $pem );
		}
		if ( empty( $key['n'] ) || empty( $key['e'] ) || ! is_string( $key['n'] ) || ! is_string( $key['e'] ) ) return new WP_Error( 'mad4b_oauth_jwk_material_missing', 'RSA JWKS signing key must provide x5c or n/e public-key material.' );
		$modulus = self::base64url_decode( $key['n'] );
		$exponent = self::base64url_decode( $key['e'] );
		if ( false === $modulus || false === $exponent || '' === $modulus || '' === $exponent ) return new WP_Error( 'mad4b_oauth_jwk_material_invalid', 'RSA JWK n/e material is invalid.' );
		if ( self::rsa_modulus_bits( $modulus ) < self::MIN_RSA_BITS ) return new WP_Error( 'mad4b_oauth_jwk_rsa_too_small', 'RSA JWKS signing key must be at least 2048 bits.' );
		$exponent_value = self::rsa_exponent_value( $exponent );
		if ( is_wp_error( $exponent_value ) ) return $exponent_value;
		$rsa = self::asn1_sequence( self::asn1_integer( $modulus ) . self::asn1_integer( $exponent ) );
		$rsa_algorithm = hex2bin( '300d06092a864886f70d0101010500' );
		if ( false === $rsa_algorithm ) return new WP_Error( 'mad4b_oauth_jwk_material_invalid', 'RSA algorithm identifier is unavailable.' );
		$subject_public_key = self::asn1_sequence( $rsa_algorithm . "\x03" . self::asn1_length( strlen( $rsa ) + 1 ) . "\x00" . $rsa );
		$pem = "-----BEGIN PUBLIC KEY-----\n" . chunk_split( base64_encode( $subject_public_key ), 64, "\n" ) . "-----END PUBLIC KEY-----\n";
		return self::validated_rsa_public_key( $pem );
	}

	private static function validated_rsa_public_key( $pem ) {
		$public = openssl_pkey_get_public( $pem );
		if ( false === $public ) return new WP_Error( 'mad4b_oauth_jwk_material_invalid', 'Unable to parse RSA public-key material.' );
		$details = openssl_pkey_get_details( $public );
		if ( ! is_array( $details ) || ! isset( $details['type'], $details['bits'], $details['key'] ) || OPENSSL_KEYTYPE_RSA !== $details['type'] ) return new WP_Error( 'mad4b_oauth_jwk_type_invalid', 'JWT signing key must resolve to RSA public-key material.' );
		if ( (int) $details['bits'] < self::MIN_RSA_BITS ) return new WP_Error( 'mad4b_oauth_jwk_rsa_too_small', 'RSA JWKS signing key must be at least 2048 bits.' );
		return (string) $details['key'];
	}

	private static function rsa_modulus_bits( $modulus ) {
		$modulus = ltrim( (string) $modulus, "\x00" );
		if ( '' === $modulus ) return 0;
		$first = ord( $modulus[0] );
		$leading = 0;
		for ( $mask = 0x80; $mask > 0 && 0 === ( $first & $mask ); $mask >>= 1 ) ++$leading;
		return strlen( $modulus ) * 8 - $leading;
	}

	private static function rsa_exponent_value( $exponent ) {
		$exponent = ltrim( (string) $exponent, "\x00" );
		if ( '' === $exponent || strlen( $exponent ) > 4 ) return new WP_Error( 'mad4b_oauth_jwk_exponent_invalid', 'RSA public exponent is invalid.' );
		$value = 0;
		for ( $i = 0, $len = strlen( $exponent ); $i < $len; ++$i ) $value = ( $value << 8 ) | ord( $exponent[ $i ] );
		if ( $value < 3 || 0 === ( $value & 1 ) ) return new WP_Error( 'mad4b_oauth_jwk_exponent_invalid', 'RSA public exponent must be an odd integer of at least 3.' );
		return $value;
	}

	private static function asn1_integer( $bytes ) {
		$bytes = ltrim( (string) $bytes, "\x00" );
		if ( '' === $bytes ) $bytes = "\x00";
		if ( ord( $bytes[0] ) & 0x80 ) $bytes = "\x00" . $bytes;
		return "\x02" . self::asn1_length( strlen( $bytes ) ) . $bytes;
	}
	private static function asn1_sequence( $bytes ) { return "\x30" . self::asn1_length( strlen( $bytes ) ) . $bytes; }
	private static function asn1_length( $length ) {
		$length = (int) $length;
		if ( $length < 128 ) return chr( $length );
		$encoded = '';
		while ( $length > 0 ) { $encoded = chr( $length & 0xff ) . $encoded; $length >>= 8; }
		return chr( 0x80 | strlen( $encoded ) ) . $encoded;
	}

	private static function enabled() { return defined( 'MAD4B_MCP_OAUTH_ENABLED' ) && true === MAD4B_MCP_OAUTH_ENABLED; }

	private static function authority_registry( $identity_only = false ) {
		$mode = self::authority_mode();
		$registry = array();
		$local = self::local_issuer();
		$raw = self::raw_configured_issuer();
		if ( in_array( $mode, array( 'local', 'hybrid' ), true ) && '' !== $local ) {
			$local_ready = true;
			if ( class_exists( 'MAD4B_SCP_Local_OAuth_Server' ) ) {
				$protocol_hotpath = class_exists( 'MAD4B_SCP_MCP_Request_Scope', false )
					&& MAD4B_SCP_MCP_Request_Scope::current_request_is_protocol_hotpath();
				// OAuth protected-resource metadata is a public protocol hot path.
				// It uses the bounded, fail-closed runtime projection, not the
				// deep key/store diagnostic reserved for explicit status requests.
				$request_uri = isset( $_SERVER['REQUEST_URI'] ) && is_string( $_SERVER['REQUEST_URI'] )
					? $_SERVER['REQUEST_URI'] : '';
				$request_path = '' !== $request_uri ? wp_parse_url( $request_uri, PHP_URL_PATH ) : '';
				$protected_resource_discovery = is_string( $request_path )
					&& class_exists( 'MAD4B_SCP_MCP_Client_Compatibility', false )
					&& MAD4B_SCP_MCP_Client_Compatibility::is_well_known_path( $request_path );
				if ( ( $identity_only || $protocol_hotpath || $protected_resource_discovery ) && method_exists( 'MAD4B_SCP_Local_OAuth_Server', 'runtime_identity_status' ) ) {
					$local_status = MAD4B_SCP_Local_OAuth_Server::runtime_identity_status();
				} elseif ( method_exists( 'MAD4B_SCP_Local_OAuth_Server', 'status' ) ) {
					$local_status = MAD4B_SCP_Local_OAuth_Server::status();
				} else {
					$local_status = array();
				}
				$local_ready = is_array( $local_status ) && ! empty( $local_status['effective'] );
			}
			$registry[ $local ] = array( 'type' => 'local', 'runtime_ready' => $local_ready );
		}
		if ( in_array( $mode, array( 'external', 'hybrid' ), true ) && '' !== $raw && ( '' === $local || ! hash_equals( $local, $raw ) ) ) $registry[ $raw ] = array( 'type' => 'external', 'runtime_ready' => true );
		return $registry;
	}

	private static function authority_registry_valid( $mode, array $registry ) {
		if ( ! in_array( $mode, array( 'local', 'external', 'hybrid' ), true ) ) return false;
		$types = array();
		foreach ( $registry as $authority ) if ( isset( $authority['type'] ) ) $types[] = $authority['type'];
		if ( 'local' === $mode ) return 1 === count( $registry ) && in_array( 'local', $types, true );
		if ( 'external' === $mode ) return 1 === count( $registry ) && in_array( 'external', $types, true );
		return 2 === count( $registry ) && in_array( 'local', $types, true ) && in_array( 'external', $types, true );
	}

	private static function subject_policy_ready( array $issuers ) {
		if ( empty( $issuers ) ) return false;
		foreach ( $issuers as $issuer ) if ( ! self::dynamic_local_subject_policy( $issuer ) && empty( self::allowed_subjects_for_issuer( $issuer ) ) ) return false;
		return true;
	}

	private static function authority_users_ready( array $issuers ) {
		if ( empty( $issuers ) ) return false;
		foreach ( $issuers as $issuer ) {
			if ( self::dynamic_local_subject_policy( $issuer ) ) continue;
			$user_id = self::configured_user_id( $issuer );
			$user = $user_id > 0 ? get_userdata( $user_id ) : false;
			if ( ! $user || ! user_can( $user, 'manage_options' ) ) return false;
		}
		return true;
	}

	private static function configured_user_id( $issuer = '' ) {
		if ( '' !== $issuer && defined( 'MAD4B_MCP_OAUTH_WP_USER_BY_ISSUER' ) ) {
			$mapping = constant( 'MAD4B_MCP_OAUTH_WP_USER_BY_ISSUER' );
			if ( is_array( $mapping ) ) foreach ( $mapping as $bound_issuer => $user_id ) if ( is_string( $bound_issuer ) && hash_equals( $issuer, rtrim( trim( $bound_issuer ), '/' ) ) ) return absint( $user_id );
		}
		return defined( 'MAD4B_MCP_OAUTH_WP_USER_ID' ) ? absint( constant( 'MAD4B_MCP_OAUTH_WP_USER_ID' ) ) : 0;
	}

	private static function raw_configured_issuer() {
		if ( ! defined( 'MAD4B_MCP_OAUTH_ISSUER' ) ) return '';
		$issuer = rtrim( trim( (string) constant( 'MAD4B_MCP_OAUTH_ISSUER' ) ), '/' );
		if ( '' === $issuer || strlen( $issuer ) > self::MAX_URI_BYTES || ! self::valid_https_url( $issuer ) ) return '';
		return $issuer;
	}

	private static function local_issuer() {
		if ( ! defined( 'MAD4B_MCP_LOCAL_OAUTH_ENABLED' ) || true !== constant( 'MAD4B_MCP_LOCAL_OAUTH_ENABLED' ) ) return '';
		if ( ! class_exists( 'MAD4B_SCP_Local_OAuth_Server' ) || ! method_exists( 'MAD4B_SCP_Local_OAuth_Server', 'issuer' ) ) return '';
		$issuer = rtrim( (string) MAD4B_SCP_Local_OAuth_Server::issuer(), '/' );
		return self::valid_authority_url( $issuer ) ? $issuer : '';
	}

	private static function normalize_subjects( $value ) {
		$items = is_array( $value ) ? $value : preg_split( '/[\s,]+/', (string) $value );
		$subjects = array();
		foreach ( is_array( $items ) ? array_slice( $items, 0, 500 ) : array() as $item ) {
			if ( ! is_string( $item ) ) continue;
			$item = trim( $item );
			if ( '' === $item || strlen( $item ) > self::MAX_SUBJECT_BYTES || preg_match( '/[\s,]/', $item ) ) continue;
			if ( 0 !== strpos( $item, 'user:' ) && 0 !== strpos( $item, 'tenant:' ) ) continue;
			$subjects[] = $item;
		}
		return array_values( array_unique( $subjects ) );
	}

	private static function resources_are_https() { foreach ( self::resource_identifiers() as $resource ) if ( 'https' !== strtolower( (string) wp_parse_url( $resource, PHP_URL_SCHEME ) ) ) return false; return true; }

	private static function resources_transport_allowed() {
		foreach ( self::resource_identifiers() as $resource ) if ( ! self::valid_authority_url( $resource ) ) return false;
		return true;
	}

	private static function valid_local_http_loopback_url( $url ) {
		if ( ! is_string( $url ) || '' === $url || strlen( $url ) > self::MAX_URI_BYTES ) return false;
		$environment = self::current_environment();
		if ( 'local' !== $environment ) return false;
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) return false;
		$host = strtolower( rtrim( (string) $parts['host'], '.' ) );
		return 'http' === strtolower( (string) $parts['scheme'] )
			&& in_array( $host, array( '127.0.0.1', '::1', 'localhost' ), true )
			&& empty( $parts['user'] ) && empty( $parts['pass'] ) && empty( $parts['query'] ) && empty( $parts['fragment'] );
	}

	private static function valid_https_url( $url ) {
		if ( ! is_string( $url ) || '' === $url || strlen( $url ) > self::MAX_URI_BYTES ) return false;
		$parts = wp_parse_url( $url );
		return is_array( $parts ) && isset( $parts['scheme'], $parts['host'] ) && 'https' === strtolower( (string) $parts['scheme'] ) && '' !== (string) $parts['host'] && empty( $parts['user'] ) && empty( $parts['pass'] ) && empty( $parts['query'] ) && empty( $parts['fragment'] );
	}

	private static function valid_authority_url( $url ) {
		return self::valid_https_url( $url ) || self::valid_local_http_loopback_url( $url );
	}

	private static function same_origin_https_url( $url, $issuer ) {
		if ( ! self::valid_authority_url( $url ) || ! self::valid_authority_url( $issuer ) ) return false;
		$url_parts = wp_parse_url( (string) $url );
		$issuer_parts = wp_parse_url( (string) $issuer );
		$url_scheme = strtolower( (string) $url_parts['scheme'] );
		$issuer_scheme = strtolower( (string) $issuer_parts['scheme'] );
		if ( ! hash_equals( $issuer_scheme, $url_scheme ) ) return false;
		$url_port = isset( $url_parts['port'] ) ? (int) $url_parts['port'] : ( 'https' === $url_scheme ? 443 : 80 );
		$issuer_port = isset( $issuer_parts['port'] ) ? (int) $issuer_parts['port'] : ( 'https' === $issuer_scheme ? 443 : 80 );
		return strtolower( (string) $url_parts['host'] ) === strtolower( (string) $issuer_parts['host'] ) && $url_port === $issuer_port;
	}
	private static function decode_json_segment( $segment ) {
		$decoded = self::base64url_decode( $segment );
		if ( false === $decoded || strlen( $decoded ) > 65536 ) return new WP_Error( 'mad4b_oauth_jwt_segment_invalid', 'JWT segment is invalid.' );
		$value = json_decode( $decoded, true );
		return is_array( $value ) ? $value : new WP_Error( 'mad4b_oauth_jwt_json_invalid', 'JWT segment JSON is invalid.' );
	}
	private static function base64url_decode( $value ) {
		if ( ! is_string( $value ) || '' === $value || ! preg_match( '/^[A-Za-z0-9_-]+$/', $value ) ) return false;
		$padding = strlen( $value ) % 4;
		if ( $padding ) $value .= str_repeat( '=', 4 - $padding );
		return base64_decode( strtr( $value, '-_', '+/' ), true );
	}
}

