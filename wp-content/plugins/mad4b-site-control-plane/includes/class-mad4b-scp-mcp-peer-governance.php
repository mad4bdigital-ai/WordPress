<?php

if ( ! defined( 'ABSPATH' ) ) { exit; }

require_once __DIR__ . '/class-mad4b-scp-mcp-adapter-compatibility.php';

final class MAD4B_SCP_MCP_Peer_Governance {
	const CONTRACT = 'mad4b.mcp-peer-governance.v2';
	const MAX_SERVERS = 100;
	const MAX_TOOLS_PER_SERVER = 500;
	const MAX_EXPECTED_TOOLS_PER_SERVER = 1024;
	const MAX_RISK_DETAILS = 100;
	const MAX_FOREIGN_ROUTES = 100;
	const MAX_FOREIGN_PLUGINS = 100;
	const GENERIC_EXECUTE_ABILITY = 'mcp-adapter/execute-ability';
	const HOSTINGER_BANNER_CONTROL_ROUTE = '/hostinger-easy-onboarding/v1/update-mcp-connector-banner-status';

	// Derive capacity from the independent WordPress registry, never from a peer's reported count.
	private static function inventory_limit( $server ) {
		if ( ! class_exists( 'MAD4B_SCP_Servers' ) || ! function_exists( 'wp_get_abilities' )
			|| ! in_array( $server->get_server_id(), MAD4B_SCP_Servers::expected_server_ids(), true ) ) {
			return self::MAX_TOOLS_PER_SERVER;
		}
		$registered = wp_get_abilities();
		return is_array( $registered )
			? min( self::MAX_EXPECTED_TOOLS_PER_SERVER, max( self::MAX_TOOLS_PER_SERVER, count( $registered ) ) )
			: self::MAX_TOOLS_PER_SERVER;
	}

	public static function mutation_guard() {
		$status = self::status();
		if ( empty( $status['inventory_ready'] ) ) return new WP_Error( 'mcp_peer_inventory_unavailable', 'MCP peer inventory is unavailable; governed mutation fails closed.' );
		if ( ! empty( $status['write_side_channel_detected'] ) || ! empty( $status['foreign_transport_unreviewed'] ) ) {
			$code = ! empty( $status['write_side_channel_detected'] ) ? 'mcp_write_side_channel_detected' : 'mcp_foreign_transport_unreviewed';
			return new WP_Error(
				$code,
				! empty( $status['write_side_channel_detected'] ) ? 'An MCP write-capable peer exists outside the MAD4B governed servers.' : 'An unreviewed MCP transport exists outside the MAD4B governed catalog.',
				array(
					'external_peer_count' => isset( $status['external_peer_count'] ) ? (int) $status['external_peer_count'] : 0,
					'risk_count' => isset( $status['risk_count'] ) ? (int) $status['risk_count'] : 0,
					'blockers' => isset( $status['blockers'] ) && is_array( $status['blockers'] ) ? array_values( $status['blockers'] ) : array(),
				)
			);
		}
		return true;
	}

	public static function status() {
		if ( ! class_exists( '\\WP\\MCP\\Core\\McpAdapter' ) ) return self::unavailable( 'mcp_adapter_unavailable' );
		if ( ! class_exists( '\\WP\\MCP\\Abilities\\McpAbilityExposure' ) ) return self::unavailable( 'mcp_exposure_resolver_unavailable' );

		// On non-REST requests (notably wp-admin/admin-post.php self-update),
		// the official Adapter may exist before its rest_api_init lifecycle has
		// materialized MAD4B servers. If we snapshot get_servers() first and only
		// later call rest_get_server() while checking foreign transports, the
		// routes registered by that very call are falsely classified as foreign.
		// After wp_loaded it is safe to initialize WordPress' canonical lazy REST
		// server once; this executes the normal rest_api_init callbacks, performs
		// no persistent mutation, and gives both inventories one lifecycle epoch.
		$rest_sync = self::synchronize_rest_inventory_lifecycle();
		if ( is_wp_error( $rest_sync ) ) return self::unavailable( $rest_sync->get_error_code() );

		try {
			$adapter = \WP\MCP\Core\McpAdapter::instance();
			if ( ! is_object( $adapter ) || ! method_exists( $adapter, 'get_servers' ) ) return self::unavailable( 'mcp_server_registry_unavailable' );
			$servers = $adapter->get_servers();
		} catch ( Throwable $e ) {
			return self::unavailable( 'mcp_server_registry_exception' );
		}
		if ( ! is_array( $servers ) ) return self::unavailable( 'mcp_server_registry_invalid' );
		// Apply bounds before constructing or hashing the transport inventory.
		if ( count( $servers ) > self::MAX_SERVERS ) return self::unavailable( 'mcp_server_inventory_overflow' );

		// Bind tool identities, not only counts. Renaming a tool at the same count
		// must still cross the continuation Owner Gate.
		$transport_inventory = array();
		try { foreach ( $servers as $server ) {
			if ( ! is_object( $server ) || ! method_exists( $server, 'get_server_id' ) || ! method_exists( $server, 'get_tools' ) || ! method_exists( $server, 'get_mcp_tool' ) ) return self::unavailable( 'mcp_transport_identity_unavailable' );
			$tools = MAD4B_SCP_MCP_Adapter_Compatibility::bounded_server_tools( $server, self::inventory_limit( $server ) );
			if ( is_wp_error( $tools ) ) {
				$reason = 'mad4b_mcp_tool_inventory_overflow' === $tools->get_error_code()
					? 'mcp_tool_inventory_overflow'
					: 'mcp_tool_identity_unavailable';
				return self::unavailable( $reason );
			}
			if ( ! is_array( $tools ) ) return self::unavailable( 'mcp_tool_identity_unavailable' );
			$entries = array();
			foreach ( array_keys( $tools ) as $name ) {
				$tool = $server->get_mcp_tool( $name );
				if ( ! is_object( $tool ) || ! method_exists( $tool, 'get_adapter_meta' ) ) return self::unavailable( 'mcp_tool_identity_unavailable' );
				$entries[ (string) $name ] = $tool->get_adapter_meta();
			}
			ksort( $entries, SORT_STRING );
			$transport_inventory[ (string) $server->get_server_id() ] = $entries;
		}
		} catch ( Throwable $error ) { return self::unavailable( 'mcp_transport_identity_exception' ); }
		ksort( $transport_inventory, SORT_STRING );
		$status = self::analyze_servers( $servers );
		$status['transport_inventory_fingerprint'] = class_exists( 'MAD4B_SCP_Connection_Resolver' ) ? MAD4B_SCP_Connection_Resolver::digest( $transport_inventory ) : hash( 'sha256', wp_json_encode( $transport_inventory ) );
		$foreign = self::foreign_transport_inventory( $servers );
		$status['foreign_transport_inventory'] = $foreign;
		$status['foreign_transport_inventory_ready'] = ! empty( $foreign['inventory_ready'] );
		$status['foreign_mcp_detected'] = ! empty( $foreign['foreign_mcp_detected'] );
		$status['foreign_transport_unreviewed'] = ! empty( $foreign['foreign_mcp_detected'] );
		$status['foreign_route_count'] = isset( $foreign['foreign_route_count'] ) ? (int) $foreign['foreign_route_count'] : 0;
		$status['foreign_plugin_count'] = isset( $foreign['foreign_plugin_count'] ) ? (int) $foreign['foreign_plugin_count'] : 0;
		if ( empty( $foreign['inventory_ready'] ) ) {
			$status['inventory_ready'] = false;
			$status['blockers'][] = 'mcp_foreign_transport_inventory_unavailable';
		}
		if ( ! empty( $foreign['foreign_mcp_detected'] ) ) {
			$status['risk_count'] += isset( $foreign['risk_count'] ) ? (int) $foreign['risk_count'] : 1;
			$status['blockers'][] = 'mcp_foreign_transport_unreviewed';
		}
		if ( ! empty( $status['write_side_channel_detected'] ) ) $status['blockers'][] = 'mcp_write_side_channel_detected';
		$status['blockers'] = array_values( array_unique( $status['blockers'] ) );
		$status['inventory_lifecycle_state'] = is_array( $rest_sync ) && isset( $rest_sync['state'] )
			? sanitize_key( (string) $rest_sync['state'] )
			: 'unknown';
		$status['inventory_lifecycle_read_only'] = true;
		$status['inventory_lifecycle_mutation_performed'] = false;
		return $status;
	}

	private static function synchronize_rest_inventory_lifecycle() {
		global $wp_rest_server;

		// WordPress native General Settings saves must not lazily initialize REST
		// as a side effect of passive MCP/provider discovery. REST bootstrap
		// invokes register_initial_settings(), re-authorizing absent siteurl and
		// admin_email through option_update_filter() during options.php saves.
		// Defer the inventory and keep MCP mutation certification fail-closed.
		if ( function_exists( 'is_admin' ) && is_admin()
			&& 'POST' === strtoupper( (string) ( $_SERVER['REQUEST_METHOD'] ?? '' ) )
			&& 'options.php' === basename( (string) ( $_SERVER['SCRIPT_NAME'] ?? '' ) )
			&& 'general' === (string) ( $_POST['option_page'] ?? '' )
			&& ! ( defined( 'REST_REQUEST' ) && REST_REQUEST )
		) {
			return new WP_Error(
				'mcp_inventory_deferred_native_general_settings',
				'MCP peer inventory is deferred during a native General Settings save.'
			);
		}

		if ( is_object( $wp_rest_server ) && method_exists( $wp_rest_server, 'get_routes' ) ) {
			return array(
				'state' => 'already_initialized',
				'read_only' => true,
				'mutation_performed' => false,
			);
		}

		// Isolated contract fixtures intentionally omit the WordPress REST lifecycle.
		// Preserve pure server-bound tests without inventing a fake bootstrap.
		if ( ! function_exists( 'did_action' ) || ! function_exists( 'rest_get_server' ) ) {
			return array(
				'state' => 'lifecycle_api_unavailable',
				'read_only' => true,
				'mutation_performed' => false,
			);
		}

		if ( did_action( 'wp_loaded' ) < 1 || ( function_exists( 'doing_action' ) && doing_action( 'wp_loaded' ) ) ) {
			return new WP_Error(
				'rest_bootstrap_incomplete',
				'MCP peer inventory is deferred until WordPress bootstrap is complete.'
			);
		}

		$server = self::rest_server_for_foreign_inventory();
		if ( is_wp_error( $server ) ) return $server;

		return array(
			'state' => 'canonical_rest_initialized',
			'read_only' => true,
			'mutation_performed' => false,
		);
	}

	public static function analyze_servers( array $servers ) {
		if ( count( $servers ) > self::MAX_SERVERS ) return self::unavailable( 'mcp_server_inventory_overflow' );
		$expected = class_exists( 'MAD4B_SCP_Servers' ) ? MAD4B_SCP_Servers::expected_server_ids() : array();
		$public_write_abilities = self::public_write_abilities();
		if ( is_wp_error( $public_write_abilities ) ) return self::unavailable( $public_write_abilities->get_error_code() );
		$peers = array();
		$external_peer_count = 0;
		$risk_count = 0;
		foreach ( $servers as $server ) {
			$peer = self::inspect_server( $server, $expected, $public_write_abilities );
			$peers[] = $peer;
			if ( empty( $peer['governed'] ) ) ++$external_peer_count;
			$risk_count += isset( $peer['risk_count'] ) ? (int) $peer['risk_count'] : 0;
		}
		$detected = $risk_count > 0;
		return array(
			'contract' => self::CONTRACT,
			'inventory_ready' => true,
			'adapter_version' => defined( 'WP_MCP_VERSION' ) ? (string) WP_MCP_VERSION : (string) \WP\MCP\Core\McpAdapter::VERSION,
			'server_count' => count( $peers ),
			'external_peer_count' => $external_peer_count,
			'public_write_ability_count' => count( $public_write_abilities ),
			'write_side_channel_detected' => $detected,
			'risk_count' => $risk_count,
			'blockers' => $detected ? array( 'mcp_write_side_channel_detected' ) : array(),
			'peers' => $peers,
		);
	}

	public static function foreign_transport_inventory( array $adapter_servers = array() ) {
		$known_routes = array();
		$known_namespaces = array();
		foreach ( $adapter_servers as $server ) {
			if ( ! is_object( $server ) || ! method_exists( $server, 'get_server_route_namespace' ) || ! method_exists( $server, 'get_server_route' ) ) continue;
			try {
				$namespace = trim( (string) $server->get_server_route_namespace(), '/' );
				$route = '/' . ltrim( (string) $server->get_server_route(), '/' );
				if ( '' !== $namespace ) {
					$known_namespaces[] = $namespace;
					$known_routes[] = '/' . $namespace . $route;
				}
			} catch ( Throwable $e ) {
				return self::foreign_unavailable( 'mcp_registered_route_inventory_exception' );
			}
		}
		$known_routes = array_values( array_unique( $known_routes ) );
		$known_namespaces = array_values( array_unique( $known_namespaces ) );

		$rest_server = self::rest_server_for_foreign_inventory();
		if ( is_wp_error( $rest_server ) ) return self::foreign_unavailable( $rest_server->get_error_code() );
		try {
			$routes = $rest_server->get_routes();
		} catch ( Throwable $e ) {
			return self::foreign_unavailable( 'rest_route_inventory_exception' );
		}
		if ( ! is_array( $routes ) ) return self::foreign_unavailable( 'rest_route_inventory_invalid' );

		$foreign_routes = array();
		$reviewed_non_transport_routes = array();
		foreach ( $routes as $route => $route_definition ) {
			$route = (string) $route;
			if ( in_array( $route, $known_routes, true ) ) continue;
			if ( self::is_known_namespace_index( $route, $route_definition, $known_namespaces, $rest_server ) ) continue;
			if ( self::is_reviewed_non_transport_route( $route, $route_definition ) ) {
				$reviewed_non_transport_routes[] = substr( $route, 0, 255 );
				continue;
			}
			if ( ! self::looks_like_mcp_route( $route ) ) continue;
			$foreign_routes[] = substr( $route, 0, 255 );
			if ( count( $foreign_routes ) >= self::MAX_FOREIGN_ROUTES ) break;
		}
		$foreign_plugins = self::foreign_mcp_plugins();
		if ( is_wp_error( $foreign_plugins ) ) return self::foreign_unavailable( $foreign_plugins->get_error_code() );
		$foreign_routes = array_values( array_unique( $foreign_routes ) );
		$reviewed_non_transport_routes = array_values( array_unique( $reviewed_non_transport_routes ) );
		$foreign_plugins = array_values( array_unique( $foreign_plugins ) );
		$risk_count = count( $foreign_routes ) + count( $foreign_plugins );
		return array(
			'contract' => 'mad4b.foreign-mcp-transport-inventory.v1',
			'inventory_ready' => true,
			'foreign_mcp_detected' => $risk_count > 0,
			'risk_count' => $risk_count,
			'known_adapter_namespaces' => $known_namespaces,
			'known_adapter_routes' => $known_routes,
			'reviewed_non_transport_route_count' => count( $reviewed_non_transport_routes ),
			'reviewed_non_transport_routes' => $reviewed_non_transport_routes,
			'foreign_route_count' => count( $foreign_routes ),
			'foreign_routes' => $foreign_routes,
			'foreign_plugin_count' => count( $foreign_plugins ),
			'foreign_plugins' => $foreign_plugins,
		);
	}

	private static function rest_server_for_foreign_inventory() {
		global $wp_rest_server;

		// Never make peer discovery the component that starts REST while WordPress
		// is still booting. If another component has already created the server,
		// observing it is side-effect free. Otherwise, fail closed until wp_loaded
		// has fully completed; only then may canonical lazy REST creation occur.
		if ( is_object( $wp_rest_server ) && method_exists( $wp_rest_server, 'get_routes' ) ) return $wp_rest_server;
		if ( did_action( 'wp_loaded' ) < 1 || ( function_exists( 'doing_action' ) && doing_action( 'wp_loaded' ) ) ) {
			return new WP_Error( 'rest_bootstrap_incomplete', 'Foreign MCP route inventory is deferred until WordPress bootstrap is complete.' );
		}
		if ( ! function_exists( 'rest_get_server' ) ) return new WP_Error( 'rest_server_unavailable', 'WordPress REST server API is unavailable.' );

		try {
			$rest_server = rest_get_server();
		} catch ( Throwable $e ) {
			return new WP_Error( 'rest_route_inventory_exception', 'WordPress REST route inventory could not be initialized safely.' );
		}
		if ( ! is_object( $rest_server ) || ! method_exists( $rest_server, 'get_routes' ) ) {
			return new WP_Error( 'rest_route_inventory_unavailable', 'WordPress REST route inventory is unavailable.' );
		}
		return $rest_server;
	}

    private static function reviewed_mad4b_rest_control($route,$definition) {
        // Only the admin snapshot receiver, never a wildcard MCP namespace.
        if ('/mad4b-scp/v1/shell-mcp-health' === $route && is_array($definition)) {
            $owner = 'MAD4B_SCP_Proactive_Ops_Loop';
            if (!class_exists($owner, false)) return false;
            $source = realpath(__DIR__ . '/class-mad4b-scp-proactive-ops-loop.php');
            if (!$source || (new ReflectionClass($owner))->getFileName() !== $source) return false;
            $routes = array_filter($definition, 'is_int', ARRAY_FILTER_USE_KEY);
            if (count($routes) !== 1) return false;
            $endpoint = reset($routes);
            return is_array($endpoint)
                && ($endpoint['methods'] ?? null) === ['POST' => true]
                && ($endpoint['callback'] ?? null) === [$owner, 'rest_ingest_shell_health']
                && ($endpoint['permission_callback'] ?? null) === [$owner, 'can_ingest_shell_health'];
        }
        // Narrow recognition of six first-party REST *operations*, not MCP
        // JSON-RPC transports. Requires the exact source registration owner
        // and its original staging-only permission callback on every endpoint.
        $allowed=array(
            '/mad4b-central/v1/bulk-mcp/readiness'=>array('MAD4B_Bulk_MCP_Dispatcher_V1','admin'),
            '/mad4b-central/v1/bulk-mcp/plan-gaps'=>array('MAD4B_Bulk_MCP_Dispatcher_V1','admin'),
            '/mad4b-central/v1/bulk-mcp/enqueue-gaps'=>array('MAD4B_Bulk_MCP_Dispatcher_V1','admin'),
            '/mad4b-central/v1/bulk-mcp/plan-vps'=>array('MAD4B_Bulk_MCP_Dispatcher_V1','admin'),
            '/mad4b-central/v1/bulk-mcp/enqueue-vps'=>array('MAD4B_Bulk_MCP_Dispatcher_V1','admin'),
            '/mad4b-hub/v1/control-workflow/delegation/mcp-to-vps'=>array('MAD4B_Hub_MCP_Delegation_V1','allowed')
        );
        if(!isset($allowed[$route])||!is_array($definition))return false;
        $expected=$allowed[$route];$found=false;
        if(!class_exists($expected[0],false))return false;
        foreach($definition as $key=>$endpoint){
            if(!is_int($key))continue;
            if(!is_array($endpoint)||!isset($endpoint['callback'],$endpoint['permission_callback']))
                return false;
            if(!($endpoint['callback'] instanceof \Closure))return false;
            $permission=$endpoint['permission_callback'];
            if(!is_array($permission)||count($permission)!==2
                ||$permission[0]!==$expected[0]||$permission[1]!==$expected[1])
                return false;
            $found=true;
        }
        return $found;
    }
	/**
	 * Match only exact reviewed UAEL Settings_Api source snapshots.
	 */
	private static function is_reviewed_uael_source_digest( $digest ) {
		return is_string( $digest ) && in_array( $digest, array(
			'86af80b22c20ceaea9823d2890811fe5a650b8b1f50ee4affe58a988c02abbe1',
			// UAEL Settings_Api with manage_options and REST nonce checks in the permission callback.
			'965ccce3d68ca6df11c488b2a272ec96a186119dadc0cb542ab1ddd8eb79f2f8',
		), true );
	}

	/**
	 * UAEL 1.45.4 administration routes, not a JSON-RPC transport. Require
	 * exact reviewed source, method registration and disabled AI surfaces.
	 * Any provider upgrade, changed callback or enabled surface remains foreign.
	 */
	private static function reviewed_uael_rest_control( $route, $definition ) {
		$routes = array(
			'/uael/v1/mcp-settings' => array( 'GET' => 'get_mcp_settings', 'POST' => 'update_mcp_settings' ),
			'/uael/v1/mcp-abilities' => array( 'GET' => 'get_mcp_abilities' ),
		);
		if ( ! isset( $routes[ $route ] ) || ! is_array( $definition ) || ! defined( 'WP_PLUGIN_DIR' ) ) return false;
		$settings = get_option( 'uae_mcp_settings', array() );
		if ( ! is_array( $settings ) || ! empty( $settings['enable_abilities'] ) || ! empty( $settings['dedicated_server'] ) || ! empty( $settings['angie_enabled'] ) ) return false;
		$source = realpath( WP_PLUGIN_DIR . '/ultimate-elementor/includes/admin/settings-api.php' );
		if ( false === $source || ! is_readable( $source ) || ! class_exists( 'Settings_Api', false ) ) return false;
		$digest = hash_file( 'sha256', $source );
		if ( ! self::is_reviewed_uael_source_digest( $digest ) ) return false;
		$remaining = $routes[ $route ];
		foreach ( $definition as $key => $endpoint ) {
			if ( ! is_int( $key ) ) continue;
			if ( ! is_array( $endpoint ) || ! is_array( $endpoint['methods'] ?? null ) || 1 !== count( $endpoint['methods'] ) ) return false;
			$method = key( $endpoint['methods'] );
			if ( ! isset( $remaining[ $method ] ) || true !== $endpoint['methods'][ $method ] ) return false;
			$callback = $endpoint['callback'] ?? null;
			$permission = $endpoint['permission_callback'] ?? null;
			if ( ! is_array( $callback ) || 2 !== count( $callback ) || ! is_object( $callback[0] ) || 'Settings_Api' !== get_class( $callback[0] ) || $remaining[ $method ] !== $callback[1] ) return false;
			if ( ! is_array( $permission ) || 2 !== count( $permission ) || $permission[0] !== $callback[0] || 'get_items_permissions_check' !== $permission[1] ) return false;
			try {
				foreach ( array( $callback[1], $permission[1] ) as $name ) {
					$ref = new ReflectionMethod( $callback[0], $name );
					if ( 'Settings_Api' !== $ref->getDeclaringClass()->getName() || $source !== realpath( $ref->getFileName() ) || ! $ref->isPublic() ) return false;
				}
			} catch ( Throwable $error ) { return false; }
			unset( $remaining[ $method ] );
		}
		return empty( $remaining );
	}

	private static function is_reviewed_non_transport_route( $route, $definition = array() ) {
		if ( self::reviewed_uael_rest_control( $route, $definition ) ) return true;
		if ( self::reviewed_mad4b_rest_control( (string) $route, $definition ) ) return true;
		// Recognize only exact third-party MCP administration/configuration REST routes.
		// Their framework callbacks must match the currently reviewed registration;
		// unfamiliar MCP endpoints remain foreign, regardless of namespace.
		$reviewed = array(
			'/fluent-boards/v2/admin/mcp/status' => 'FluentBoards',
			'/fluent-boards/v2/admin/mcp/toggle' => 'FluentBoards',
			'/fluent-boards/v2/admin/mcp/member-access' => 'FluentBoards',
			'/fluent-boards/v2/admin/mcp/install-adapter' => 'FluentBoards',
			'/fluent-boards/v2/member/(?P<id>[^' . chr(92) . 's(?!/)]+)/mcp-connections' => 'FluentBoards',
			'/fluent-boards/v2/member/(?P<id>[^' . chr(92) . 's(?!/)]+)/mcp-connections/(?P<uuid>[^' . chr(92) . 's(?!/)]+)' => 'FluentBoards',
			'/fluent-crm/v2/mcp/status' => 'FluentCrm',
			'/fluent-crm/v2/mcp/toggle' => 'FluentCrm',
			'/fluent-crm/v2/mcp/install-adapter' => 'FluentCrm',
			'/fluent-crm/v2/mcp/config-snippet' => 'FluentCrm',
			'/fluent-support/v2/settings/mcp' => 'FluentSupport',
			'/fluent-support/v2/settings/mcp/toggle' => 'FluentSupport',
			'/fluent-support/v2/settings/mcp/install-adapter' => 'FluentSupport',
			'/fluent-support/v2/settings/mcp/config-snippets' => 'FluentSupport',
		);
		if ( isset( $reviewed[ $route ] ) ) {
			if ( ! is_array( $definition ) ) return false;
			$expected = $reviewed[ $route ] . chr(92) . 'Framework' . chr(92) . 'Http' . chr(92) . 'Route';
			$found = false;
			foreach ( $definition as $key => $endpoint ) {
				if ( ! is_int( $key ) ) continue;
				if ( ! is_array( $endpoint ) || ! isset( $endpoint['callback'], $endpoint['permission_callback'] ) ) return false;
				foreach ( array( 'callback' => 'callback', 'permission_callback' => 'permissionCallback' ) as $field => $method ) {
					$cb = $endpoint[ $field ];
					if ( ! is_array( $cb ) || 2 !== count( $cb ) || ! is_object( $cb[0] ) || get_class( $cb[0] ) !== $expected || $cb[1] !== $method ) return false;
				}
				$found = true;
			}
			return $found;
		}

		// Exact live Hostinger Easy Onboarding UI/control endpoint. It updates the
		// connector-banner state; it is not an MCP transport, tool discovery route,
		// execution endpoint, credential endpoint, or Adapter server. The exception
		// is deliberately exact so any future Hostinger MCP-looking route remains
		// visible and fail-closed until separately reviewed.
		return is_string( $route ) && hash_equals( self::HOSTINGER_BANNER_CONTROL_ROUTE, rtrim( $route, '/' ) );
	}

	private static function is_known_namespace_index( $route, $route_definition, array $known_namespaces, $rest_server ) {
		$namespace = ltrim( (string) $route, '/' );
		if ( '' === $namespace || ! in_array( $namespace, $known_namespaces, true ) ) return false;
		if ( ! is_array( $route_definition ) || ! is_object( $rest_server ) ) return false;
		$found = false;
		foreach ( $route_definition as $key => $endpoint ) {
			if ( ! is_int( $key ) ) continue;
			if ( ! is_array( $endpoint ) || ! isset( $endpoint['callback'] ) ) return false;
			$callback = $endpoint['callback'];
			if ( ! is_array( $callback ) || 2 !== count( $callback ) ) return false;
			if ( ! is_object( $callback[0] ) || $callback[0] !== $rest_server || 'get_namespace_index' !== (string) $callback[1] ) return false;
			$found = true;
		}
		return $found;
	}

	private static function looks_like_mcp_route( $route ) {
		$segments = array_values( array_filter( explode( '/', strtolower( trim( (string) $route, '/' ) ) ), 'strlen' ) );
		foreach ( $segments as $segment ) {
			if ( 'mcp' === $segment ) return true;
			if ( 0 === strpos( $segment, 'mcp-' ) || 0 === strpos( $segment, 'mcp_' ) ) return true;
			if ( strlen( $segment ) <= 64 && preg_match( '/(?:^|[-_])mcp(?:$|[-_])/', $segment ) ) return true;
			if ( strlen( $segment ) <= 64 && preg_match( '/^[a-z0-9_-]*mcp[a-z0-9_-]*$/', $segment ) && false !== strpos( $segment, 'mcp' ) ) return true;
		}
		return false;
	}

	private static function foreign_mcp_plugins() {
		$active = get_option( 'active_plugins', array() );
		if ( ! is_array( $active ) ) return new WP_Error( 'mcp_active_plugin_inventory_invalid', 'Active plugin inventory is invalid.' );
		if ( is_multisite() ) {
			$network = get_site_option( 'active_sitewide_plugins', array() );
			if ( ! is_array( $network ) ) return new WP_Error( 'mcp_network_plugin_inventory_invalid', 'Network plugin inventory is invalid.' );
			$active = array_merge( $active, array_keys( $network ) );
		}
		$allowed = array( 'mcp-adapter/mcp-adapter.php', 'mad4b-site-control-plane/mad4b-site-control-plane.php' );
		$foreign = array();
		foreach ( array_values( array_unique( $active ) ) as $basename ) {
			$basename = strtolower( (string) $basename );
			if ( in_array( $basename, $allowed, true ) ) continue;
			if ( false === strpos( $basename, 'mcp' ) && false === strpos( $basename, 'model-context' ) ) continue;
			$foreign[] = substr( sanitize_text_field( $basename ), 0, 255 );
			if ( count( $foreign ) >= self::MAX_FOREIGN_PLUGINS ) break;
		}
		return $foreign;
	}

	private static function inspect_server( $server, array $expected, array $public_write_abilities ) {
		if ( ! is_object( $server ) || ! method_exists( $server, 'get_server_id' ) || ! method_exists( $server, 'get_tools' ) || ! method_exists( $server, 'get_mcp_tool' ) ) return array( 'server_id' => 'uninspectable', 'governed' => false, 'tool_count' => 0, 'risk_count' => 1, 'risks' => array( array( 'reason' => 'uninspectable_mcp_server' ) ) );
		try {
			$server_id = (string) $server->get_server_id();
			$tools = MAD4B_SCP_MCP_Adapter_Compatibility::bounded_server_tools( $server, self::inventory_limit( $server ) );
		} catch ( Throwable $e ) {
			return array( 'server_id' => 'uninspectable', 'governed' => false, 'tool_count' => 0, 'risk_count' => 1, 'risks' => array( array( 'reason' => 'mcp_server_inspection_exception' ) ) );
		}
		$governed = in_array( $server_id, $expected, true );
		if ( is_wp_error( $tools ) ) {
			$overflow = 'mad4b_mcp_tool_inventory_overflow' === $tools->get_error_code();
			return array(
				'server_id' => $server_id,
				'governed' => $governed,
				'tool_count' => 0,
				'risk_count' => $governed ? 0 : 1,
				'risks' => $governed ? array() : array( array( 'reason' => $overflow ? 'mcp_tool_inventory_overflow' : 'invalid_tool_inventory' ) ),
			);
		}
		if ( ! is_array( $tools ) ) return array( 'server_id' => $server_id, 'governed' => $governed, 'tool_count' => 0, 'risk_count' => $governed ? 0 : 1, 'risks' => $governed ? array() : array( array( 'reason' => 'invalid_tool_inventory' ) ) );
		$tool_count = count( $tools );
		if ( $governed ) return array( 'server_id' => $server_id, 'governed' => true, 'tool_count' => $tool_count, 'risk_count' => 0, 'risks' => array() );
		$risks = array();
		foreach ( array_keys( $tools ) as $tool_name ) {
			$risk = self::inspect_external_tool( $server, (string) $tool_name, $public_write_abilities );
			if ( $risk && count( $risks ) < self::MAX_RISK_DETAILS ) $risks[] = $risk;
		}
		return array( 'server_id' => $server_id, 'governed' => false, 'tool_count' => $tool_count, 'risk_count' => count( $risks ), 'risks' => $risks );
	}

	private static function inspect_external_tool( $server, $tool_name, array $public_write_abilities ) {
		try { $mcp_tool = $server->get_mcp_tool( $tool_name ); } catch ( Throwable $e ) { return array( 'tool' => $tool_name, 'reason' => 'mcp_tool_inspection_exception' ); }
		if ( ! is_object( $mcp_tool ) || ! method_exists( $mcp_tool, 'get_adapter_meta' ) ) return array( 'tool' => $tool_name, 'reason' => 'unresolved_tool_semantics' );
		$adapter_meta = $mcp_tool->get_adapter_meta();
		$ability_name = is_array( $adapter_meta ) && isset( $adapter_meta['ability'] ) ? (string) $adapter_meta['ability'] : '';
		if ( '' === $ability_name ) return array( 'tool' => $tool_name, 'reason' => 'direct_callable_tool_unreviewed' );
		if ( self::GENERIC_EXECUTE_ABILITY === $ability_name ) {
			if ( empty( $public_write_abilities ) ) return null;
			return array( 'tool' => $tool_name, 'ability' => $ability_name, 'reason' => 'generic_execute_reaches_public_write', 'reachable_public_writes' => array_slice( array_values( $public_write_abilities ), 0, self::MAX_RISK_DETAILS ) );
		}
		// External MCP metadata can name an ability that is not present locally.
		// Feature-detect before retrieval so inspection remains warning-free while
		// still classifying missing semantics as unreviewed/fail-closed.
		if ( ! function_exists( 'wp_has_ability' ) || ! function_exists( 'wp_get_ability' ) || ! wp_has_ability( $ability_name ) ) {
			return array( 'tool' => $tool_name, 'ability' => $ability_name, 'reason' => 'ability_semantics_unavailable' );
		}
		$ability = wp_get_ability( $ability_name );
		if ( ! $ability || ! method_exists( $ability, 'get_meta' ) ) return array( 'tool' => $tool_name, 'ability' => $ability_name, 'reason' => 'ability_semantics_unavailable' );
		$meta = $ability->get_meta();
		$annotations = isset( $meta['annotations'] ) && is_array( $meta['annotations'] ) ? $meta['annotations'] : array();
		if ( isset( $annotations['readonly'] ) && true === $annotations['readonly'] ) return null;
		return array( 'tool' => $tool_name, 'ability' => $ability_name, 'reason' => isset( $annotations['readonly'] ) ? 'non_readonly_external_tool' : 'readonly_annotation_missing' );
	}

	private static function public_write_abilities() {
		if ( ! function_exists( 'wp_get_abilities' ) || ! class_exists( '\\WP\\MCP\\Abilities\\McpAbilityExposure' ) ) return new WP_Error( 'mcp_public_ability_inventory_unavailable', 'Public MCP ability inventory is unavailable.' );
		$write = array();
		foreach ( wp_get_abilities() as $ability ) {
			if ( ! is_object( $ability ) || ! method_exists( $ability, 'get_name' ) || ! method_exists( $ability, 'get_meta' ) ) continue;
			$name = (string) $ability->get_name();
			if ( self::GENERIC_EXECUTE_ABILITY === $name ) continue;
			if ( ! \WP\MCP\Abilities\McpAbilityExposure::is_public( $ability ) ) continue;
			$meta = $ability->get_meta();
			$annotations = isset( $meta['annotations'] ) && is_array( $meta['annotations'] ) ? $meta['annotations'] : array();
			if ( isset( $annotations['readonly'] ) && true === $annotations['readonly'] ) continue;
			$write[] = $name;
			if ( count( $write ) >= self::MAX_RISK_DETAILS ) break;
		}
		return array_values( array_unique( $write ) );
	}

	private static function foreign_unavailable( $reason ) {
		return array( 'contract' => 'mad4b.foreign-mcp-transport-inventory.v1', 'inventory_ready' => false, 'foreign_mcp_detected' => false, 'risk_count' => 0, 'reviewed_non_transport_route_count' => 0, 'reviewed_non_transport_routes' => array(), 'foreign_route_count' => 0, 'foreign_routes' => array(), 'foreign_plugin_count' => 0, 'foreign_plugins' => array(), 'reason' => sanitize_key( (string) $reason ) );
	}

	private static function unavailable( $reason ) {
		return array(
			'contract' => self::CONTRACT,
			'inventory_ready' => false,
			'adapter_version' => defined( 'WP_MCP_VERSION' ) ? (string) WP_MCP_VERSION : '',
			'server_count' => 0,
			'external_peer_count' => 0,
			'public_write_ability_count' => 0,
			'write_side_channel_detected' => false,
			'risk_count' => 0,
			'blockers' => array( 'mcp_peer_inventory_unavailable' ),
			'reason' => sanitize_key( (string) $reason ),
			'peers' => array(),
			'foreign_transport_inventory_ready' => false,
			'foreign_mcp_detected' => false,
			'foreign_route_count' => 0,
			'foreign_plugin_count' => 0,
			'foreign_transport_inventory' => self::foreign_unavailable( $reason ),
		);
	}
}
