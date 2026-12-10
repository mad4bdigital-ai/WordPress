<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Principal-model policy is additive; legacy autonomous NHI remains supported.
require_once __DIR__ . '/class-mad4b-scp-delegation-mode.php';

final class MAD4B_SCP_Policy {

	public static function connection_capability() {
		$capability = defined( 'MAD4B_MCP_LOCAL_OAUTH_REQUIRED_CAPABILITY' )
			? sanitize_key( (string) constant( 'MAD4B_MCP_LOCAL_OAUTH_REQUIRED_CAPABILITY' ) )
			: 'manage_options';
		$capability = apply_filters( 'mad4b_scp_connection_capability', $capability );
		return is_string( $capability ) ? sanitize_key( $capability ) : '';
	}

	public static function can_connect_user( $user_id ) {
		$user_id = absint( $user_id );
		if ( $user_id < 1 ) return false;
		$user = get_userdata( $user_id );
		if ( ! $user ) return false;
		$profile_configured = class_exists( 'MAD4B_SCP_Site_Profile' ) && MAD4B_SCP_Site_Profile::configured();
		$dynamic = $profile_configured && class_exists( 'MAD4B_SCP_Staging_OAuth_Autoconfig', false )
			&& method_exists( 'MAD4B_SCP_Staging_OAuth_Autoconfig', 'dynamic_subject_policy' )
			&& MAD4B_SCP_Staging_OAuth_Autoconfig::dynamic_subject_policy();
		// Site enrollment identifies the destination, not the connected user's authority.
		// WordPress capabilities and explicit connection policy decide user access.
		if ( $profile_configured && ! MAD4B_SCP_Site_Profile::origin_enrolled() ) return false;
		if ( $dynamic && ( ! MAD4B_SCP_Site_Profile::site_urls_match_enrollment()
			|| ! MAD4B_SCP_Site_Profile::oauth_enabled()
			|| ( function_exists( 'is_multisite' ) && is_multisite()
				&& ( ! function_exists( 'is_user_member_of_blog' ) || ! is_user_member_of_blog( $user_id ) ) ) ) ) return false;
		// An explicitly enrolled WordPress user may connect in the default
		// delegation mode even without administrative privileges; actual MCP
		// abilities still check their exact WordPress capabilities and scopes.
		if ( $profile_configured && class_exists( 'MAD4B_SCP_Delegation_Mode' )
			&& MAD4B_SCP_Delegation_Mode::DELEGATED === MAD4B_SCP_Delegation_Mode::selected_mode() ) {
			// Explicit site operator restrictions remain effective. Only the
			// historical implicit manage_options default is relaxed for enrolled
			// readers; a site-defined cap or extension filter is never bypassed.
			$explicit_connection_cap = defined( 'MAD4B_MCP_LOCAL_OAUTH_REQUIRED_CAPABILITY' )
				|| ( function_exists( 'has_filter' )
					&& false !== has_filter( 'mad4b_scp_connection_capability' ) );
			if ( $explicit_connection_cap ) {
				$required = self::connection_capability();
				return user_can( $user, 'read' ) && '' !== $required && user_can( $user, $required );
			}
			return user_can( $user, 'read' );
		}
		$capability = self::connection_capability();
		return '' !== $capability && user_can( $user, $capability );
	}

	public static function can_plan_mutations() {
		$user_id = get_current_user_id();
		if ( ! self::can_connect_user( $user_id ) ) return false;
		return current_user_can( 'manage_options' ) || current_user_can( 'edit_posts' );
	}

	public static function can_approve_mutations() {
		$user_id = get_current_user_id();
		return self::can_connect_user( $user_id ) && current_user_can( 'manage_options' );
	}

	public static function can_read() {
		$capability = apply_filters( 'mad4b_scp_read_capability', 'manage_options' );
		return is_string( $capability ) && '' !== $capability && current_user_can( $capability );
	}

	public static function can_content() {
		return current_user_can( 'edit_posts' );
	}

	public static function can_admin() {
		return current_user_can( 'manage_options' );
	}

	public static function mutation_gate_status() {
		$explicit_gate_defined = defined( 'MAD4B_MCP_MUTATION_ENABLED' );
		$explicit_gate_enabled = $explicit_gate_defined && true === MAD4B_MCP_MUTATION_ENABLED;
		$profile_configured = class_exists( 'MAD4B_SCP_Site_Profile' ) && MAD4B_SCP_Site_Profile::configured();
		$profile_ready = $profile_configured && MAD4B_SCP_Site_Profile::governed_write_ready();
		$environment = $profile_configured
			? sanitize_key( (string) MAD4B_SCP_Site_Profile::current_environment() )
			: ( function_exists( 'wp_get_environment_type' ) ? sanitize_key( (string) wp_get_environment_type() ) : 'unknown' );
		$production_gate_ready = class_exists( 'MAD4B_SCP_Governed_Runtime_Gates' )
			&& MAD4B_SCP_Governed_Runtime_Gates::production_mutation_enabled();
		$production_auto_enable = class_exists( 'MAD4B_SCP_Governed_Runtime_Gates' )
			&& MAD4B_SCP_Governed_Runtime_Gates::production_auto_enable();
		$hard_kill = $explicit_gate_defined && true !== MAD4B_MCP_MUTATION_ENABLED;

		if ( $hard_kill ) {
			$effective = false;
			$source = 'explicit_constant_kill_switch';
		} elseif ( 'production' === $environment ) {
			$effective = $profile_ready && $production_gate_ready;
			$source = $production_gate_ready ? 'governed_runtime_gates' : 'production_runtime_gate_disabled';
		} elseif ( $profile_configured ) {
			$effective = $profile_ready;
			$source = 'exact_site_profile';
		} else {
			$effective = $explicit_gate_enabled;
			$source = $explicit_gate_enabled ? 'legacy_explicit_constant' : 'disabled';
		}

		return array(
			'effective' => (bool) $effective,
			'source' => $source,
			'environment' => $environment,
			'explicit_constant_defined' => (bool) $explicit_gate_defined,
			'explicit_constant_enabled' => (bool) $explicit_gate_enabled,
			'explicit_kill_switch' => (bool) $hard_kill,
			'site_profile_configured' => (bool) $profile_configured,
			'site_profile_governed_write_ready' => (bool) $profile_ready,
			'production_mutation_enabled' => (bool) $production_gate_ready,
			'production_auto_enable' => (bool) $production_auto_enable,
			'database_authoritative_in_production' => true,
		);
	}

	public static function can_mutate() {
		$gate = self::mutation_gate_status();
        // The global Production gate controls remote NHI/MCP and exceptional
        // operations, but may not force an additional OAuth enrollment on an
        // already authenticated native WordPress administrator. This does
        // NOT enable the remote Production mutation gate.
        $native_production_candidate = 'production' === ( $gate['environment'] ?? '' )
            && empty( $gate['effective'] ) && empty( $gate['explicit_kill_switch'] )
            && ! empty( $gate['site_profile_configured'] )
            && ! empty( $gate['site_profile_governed_write_ready'] );
		if ( empty( $gate['effective'] ) && ! $native_production_candidate ) return false;
		if ( ! class_exists( 'MAD4B_SCP_Schema' ) || ! MAD4B_SCP_Schema::is_ready() ) return false;
		if ( ! class_exists( 'MAD4B_SCP_Identity_Context' ) ) return false;
		$identity = MAD4B_SCP_Identity_Context::current();
		if ( is_wp_error( $identity ) ) return false;
        // Native WordPress principal: the authenticated WP user is the actor.
        // No NHI enrollment is needed for an interactive site user or an
        // explicit local WP-CLI --user. Exact per-Ability caps still apply.
        $native_user = MAD4B_SCP_Delegation_Mode::verified_wordpress_user( $identity );
        if ( $native_user ) {
            if ( ! MAD4B_SCP_Site_Profile::governed_write_ready() ) return false;
            // A verified OAuth/App Password -> WP user mapping is still a
            // remote-authenticated transport and must NOT bypass the remote
            // Production runtime gate. This narrow exception is native CLI
            // with explicit --user or a WordPress-validated session only.
            if ( $native_production_candidate && ( ! MAD4B_SCP_Site_Profile::origin_enrolled()
                || ! MAD4B_SCP_Site_Profile::user_is_enrolled( (int) $native_user->ID )
                || ! is_array( $identity ) || ! empty( $identity['authenticated'] )
                || '' !== (string) ( $identity['subject_type'] ?? '' )
                || 'mcp' === (string) ( $identity['origin'] ?? '' ) ) ) return false;
            // This global mutation predicate is used by many admin/write
            // routes. Require administrator capability here; content editors
            // are admitted through their exact, per-post WordPress path.
            if ( ! user_can( $native_user, 'manage_options' ) ) return false;
            return true === apply_filters( 'mad4b_scp_wordpress_mutation_permission', true,
                (int) $native_user->ID, $identity );
        }
        // Independent NHI/MCP callers must still satisfy the original
        // Production mutation gate and their exact agent/grant policies.
        if ( empty( $gate['effective'] ) ) return false;
		// Only the independent Agent path requires its registry. Native users
		// retain their original profile, capability and execution-boundary checks.
		if ( ! class_exists( 'MAD4B_SCP_Agent_Registry' ) ) return false;
		if ( ! MAD4B_SCP_Delegation_Mode::principal_allowed( $identity ) ) return false;
		// Actor enrollment occurs only at the exact prepared write dispatch
		// boundary (or explicitly scoped direct content mutation). This read-like
		// global predicate must never create a principal as a side effect.
		$agent = MAD4B_SCP_Agent_Registry::resolve_agent( $identity );
		if ( is_wp_error( $agent ) ) return false;
		if ( ! MAD4B_SCP_Delegation_Mode::agent_matches_user( $identity, $agent ) ) return false;
		return (bool) apply_filters( 'mad4b_scp_mutation_permission', true, get_current_user_id(), $agent, $identity );
	}


	/**
	 * Trusted local WordPress-operator draft execution.
	 *
	 * WP-CLI is an explicitly privileged server operator channel, not an OAuth
	 * impersonation shortcut: a real --user, current-site enrollment, site write
	 * gate, active schema, exact post-type and per-post WordPress capability are
	 * mandatory. This is limited to Staging draft/pending content and never
	 * authorizes a remote MCP/REST request, public publication, or any other
	 * Control Plane ability. Normal NHI/approval rules remain unchanged elsewhere.
	 */
	public static function can_native_content_draft( $input = array() ) {
		if ( ! defined( 'WP_CLI' ) || true !== WP_CLI
			|| ( defined( 'REST_REQUEST' ) && REST_REQUEST )
			|| ! is_array( $input )
			|| ! class_exists( 'MAD4B_SCP_Delegation_Mode' )
			|| MAD4B_SCP_Delegation_Mode::DELEGATED !== MAD4B_SCP_Delegation_Mode::selected_mode() ) return false;
		$gate = self::mutation_gate_status();
		if ( empty( $gate['effective'] ) || 'staging' !== ( $gate['environment'] ?? '' )
			|| ! class_exists( 'MAD4B_SCP_Schema' )
			|| ! MAD4B_SCP_Schema::is_ready() ) return false;
        $identity = class_exists( 'MAD4B_SCP_Identity_Context' )
            ? MAD4B_SCP_Identity_Context::current() : null;
        $user = class_exists( 'MAD4B_SCP_Delegation_Mode' )
            ? MAD4B_SCP_Delegation_Mode::verified_wordpress_user( $identity ) : null;
        if ( ! $user ) return false;
        $user_id = (int) $user->ID;
		$type = sanitize_key( (string) ( $input['post_type'] ?? '' ) );
		$obj = '' !== $type ? get_post_type_object( $type ) : null;
		if ( ! $obj || ! post_type_exists( $type ) ) return false;
		$post = is_array( $input['post'] ?? null ) ? $input['post'] : array();
		$status = sanitize_key( (string) ( $post['post_status'] ?? 'draft' ) );
		if ( ! in_array( $status, array( 'draft', 'pending' ), true ) ) return false;
		$mode = sanitize_key( (string) ( $input['mode'] ?? 'create' ) );
		if ( 'create' === $mode ) {
			$cap = $obj->cap->create_posts ?? $obj->cap->edit_posts ?? '';
			if ( '' === $cap || ! current_user_can( $cap )
				|| ! empty( $input['post_id'] ) ) return false;
		} elseif ( 'update' === $mode ) {
			$id = absint( $input['post_id'] ?? 0 );
			$target = $id > 0 ? get_post( $id ) : null;
			if ( ! $target || $type !== $target->post_type
				|| ! in_array( $target->post_status, array( 'draft', 'pending' ), true )
				|| ! current_user_can( 'edit_post', $id ) ) return false;
		} else {
			return false;
		}
		if ( isset( $post['post_author'] ) && (int) $post['post_author'] !== $user_id ) {
			$others = $obj->cap->edit_others_posts ?? '';
			if ( '' === $others || ! current_user_can( $others ) ) return false;
		}
		// Last-mile site policy is deny-only. The normal bundle validator will
		// still re-check exact plan hashes, taxonomy/meta capabilities, locks,
		// source policies and operation journaling before writing any content.
		return true === apply_filters( 'mad4b_scp_native_content_draft_allowed', true, $input, $user_id );
	}

	public static function can_developer_read() {
		if ( ! current_user_can( 'manage_options' ) ) return false;
		$environment = class_exists( 'MAD4B_SCP_Environment' ) ? MAD4B_SCP_Environment::effective() : ( function_exists( 'wp_get_environment_type' ) ? sanitize_key( (string) wp_get_environment_type() ) : 'unknown' );
		if ( ! in_array( $environment, array( 'staging', 'development', 'local' ), true ) ) return false;
		if ( ! class_exists( 'MAD4B_SCP_Developer_Runtime' ) || ! MAD4B_SCP_Developer_Runtime::developer_flag_enabled() ) return false;
		if ( ! class_exists( 'MAD4B_SCP_Identity_Context' ) || ! class_exists( 'MAD4B_SCP_Agent_Registry' ) ) return false;
		$configured_agent = MAD4B_SCP_Developer_Runtime::configured_agent_public_id();
		if ( 1 !== preg_match( '/^[a-f0-9-]{36}$/', $configured_agent ) ) return false;
		$identity = MAD4B_SCP_Identity_Context::current();
		if ( is_wp_error( $identity ) ) return false;
		$agent = MAD4B_SCP_Agent_Registry::resolve_agent( $identity );
		if ( is_wp_error( $agent ) || empty( $agent['public_id'] ) ) return false;
		if ( ! hash_equals( $configured_agent, strtolower( (string) $agent['public_id'] ) ) ) return false;
		if ( $environment !== sanitize_key( (string) $agent['environment'] ) ) return false;
		return (bool) apply_filters( 'mad4b_mcp_developer_read_permission', true, get_current_user_id(), $agent, $identity );
	}

	public static function can_developer_runtime_status() {
		if ( ! self::can_developer_read() ) return false;
		$identity = MAD4B_SCP_Identity_Context::current();
		if ( is_wp_error( $identity ) ) return false;
		$agent = MAD4B_SCP_Agent_Registry::resolve_agent( $identity );
		if ( is_wp_error( $agent ) ) return false;
		$grant = MAD4B_SCP_Agent_Registry::exact_grant( $agent['id'], 'mad4b-developer', 'mad4b/developer-runtime-status', 'core' );
		return ! is_wp_error( $grant );
	}

	public static function can_developer() {
		return self::can_developer_read() && self::can_mutate();
	}

	public static function can_developer_breakglass() {
		if ( ! self::can_developer() ) return false;
		if ( ! class_exists( 'MAD4B_SCP_Developer_Runtime' ) || ! MAD4B_SCP_Developer_Runtime::breakglass_flag_enabled() ) return false;
		return (bool) apply_filters( 'mad4b_mcp_developer_breakglass_permission', true, get_current_user_id() );
	}

	public static function can_breakglass() {
		if ( ! class_exists( 'MAD4B_SCP_Governed_Runtime_Gates' ) || ! MAD4B_SCP_Governed_Runtime_Gates::raw_sql_breakglass_enabled() ) return false;
		if ( ! current_user_can( 'manage_options' ) ) return false;
		if ( ! self::can_mutate() ) return false;
		// The database-backed runtime gate is the positive authority source.
		// This filter remains a final deny/constraint hook, not a second hidden
		// code-level enable switch.
		return (bool) apply_filters( 'mad4b_mcp_breakglass_permission', true, get_current_user_id() );
	}

	public static function roots() {
		$uploads = wp_upload_dir( null, false );
		$roots = array(
			'wordpress' => ABSPATH,
			'content'   => WP_CONTENT_DIR,
			'plugins'   => WP_PLUGIN_DIR,
			'themes'    => get_theme_root(),
			'uploads'   => isset( $uploads['basedir'] ) ? $uploads['basedir'] : WP_CONTENT_DIR . '/uploads',
		);
		return apply_filters( 'mad4b_scp_filesystem_roots', $roots );
	}

	public static function resolve_path( $root_key, $relative_path = '', $must_exist = true ) {
		$roots = self::roots();
		if ( ! isset( $roots[ $root_key ] ) ) return new WP_Error( 'mad4b_invalid_root', 'Unknown filesystem root.' );
		$relative_path = str_replace( '\\', '/', (string) $relative_path );
		if ( false !== strpos( $relative_path, "\0" ) ) return new WP_Error( 'mad4b_invalid_path', 'NUL bytes are not allowed in paths.' );
		$relative_path = ltrim( $relative_path, '/' );
		foreach ( explode( '/', $relative_path ) as $segment ) if ( '..' === $segment ) return new WP_Error( 'mad4b_path_escape', 'Parent directory traversal is not allowed.' );
		$root = realpath( $roots[ $root_key ] );
		if ( false === $root ) return new WP_Error( 'mad4b_root_missing', 'Configured filesystem root does not exist.' );
		$candidate = $root . ( '' === $relative_path ? '' : DIRECTORY_SEPARATOR . str_replace( '/', DIRECTORY_SEPARATOR, $relative_path ) );
		if ( $must_exist ) {
			$resolved = realpath( $candidate );
			if ( false === $resolved ) return new WP_Error( 'mad4b_path_missing', 'Requested path does not exist.' );
		} elseif ( file_exists( $candidate ) ) {
			$resolved = realpath( $candidate );
		} else {
			$parent = realpath( dirname( $candidate ) );
			if ( false === $parent ) return new WP_Error( 'mad4b_parent_missing', 'Parent directory does not exist.' );
			$resolved = $parent . DIRECTORY_SEPARATOR . basename( $candidate );
		}
		$normalized_root = rtrim( str_replace( '\\', '/', $root ), '/' );
		$normalized_path = str_replace( '\\', '/', $resolved );
		if ( $normalized_path !== $normalized_root && 0 !== strpos( $normalized_path, $normalized_root . '/' ) ) return new WP_Error( 'mad4b_path_escape', 'Resolved path escapes the allowed root.' );
		if ( self::is_sensitive_path( $normalized_path ) && ! apply_filters( 'mad4b_scp_allow_sensitive_file_access', false, $root_key, $normalized_path, get_current_user_id() ) ) {
			return new WP_Error( 'mad4b_sensitive_path_denied', 'Sensitive credential/configuration files are denied by default.' );
		}
		return $resolved;
	}

	public static function is_sensitive_path( $path ) {
		$normalized = strtolower( str_replace( '\\', '/', (string) $path ) );
		$basename = strtolower( basename( $normalized ) );
		$sensitive = false;
		if ( preg_match( '/^wp-config(?:\.php)?(?:[._~\-].*)?$/i', $basename ) ) $sensitive = true;
		if ( preg_match( '/^\.env(?:[._~\-].*)?$/i', $basename ) ) $sensitive = true;
		if ( false !== strpos( $normalized, '/.ssh/' ) || '/.ssh' === substr( $normalized, -5 ) ) $sensitive = true;
		if ( in_array( $basename, array( '.htpasswd', 'id_rsa', 'id_ed25519', 'credentials.json', 'service-account.json', 'auth.json', 'secrets.json' ), true ) ) $sensitive = true;
		if ( preg_match( '/\.(?:pem|key|p12|pfx|jks|keystore)$/i', $basename ) ) $sensitive = true;
		return (bool) apply_filters( 'mad4b_scp_sensitive_path', $sensitive, $normalized );
	}

	public static function is_code_or_server_config_path( $path ) {
		$normalized = strtolower( str_replace( '\\', '/', (string) $path ) );
		$basename = strtolower( basename( $normalized ) );
		if ( in_array( $basename, array( '.htaccess', '.user.ini', 'php.ini', 'web.config' ), true ) ) return true;
		return 1 === preg_match( '/\.(?:php\d*|phtml|phar|inc|cgi|pl|py|sh|bash|zsh|fish|js|mjs|cjs|html?|xhtml|shtml|svg)$/i', $basename );
	}

	public static function can_mutate_file( $root_key, $resolved_path ) {
		$normalized = str_replace( '\\', '/', (string) $resolved_path );
		if ( self::is_code_or_server_config_path( $normalized ) ) return new WP_Error( 'mad4b_executable_file_mutation_denied', 'Executable code, browser-executable content, and server configuration cannot be mutated through the WordPress MCP control plane.' );
		if ( self::is_sensitive_path( $normalized ) ) return new WP_Error( 'mad4b_sensitive_file_mutation_denied', 'Sensitive credential/configuration files cannot be mutated through the normal WordPress MCP control plane.' );
		$allowed_roots = apply_filters( 'mad4b_scp_mutable_data_roots', array( 'uploads' ) );
		if ( ! is_array( $allowed_roots ) || ! in_array( $root_key, $allowed_roots, true ) ) return new WP_Error( 'mad4b_filesystem_mutation_root_denied', 'Filesystem mutation is limited to explicitly allowlisted non-code data roots. Source-code changes must use the governed repository/deployment path.' );
		$extension = strtolower( pathinfo( $normalized, PATHINFO_EXTENSION ) );
		$allowed_extensions = apply_filters( 'mad4b_scp_mutable_data_extensions', array( 'txt', 'csv', 'json', 'xml', 'md', 'markdown', 'yaml', 'yml', 'po', 'pot' ) );
		if ( '' === $extension || ! is_array( $allowed_extensions ) || ! in_array( $extension, $allowed_extensions, true ) ) return new WP_Error( 'mad4b_filesystem_mutation_type_denied', 'Filesystem mutation is limited to explicitly allowlisted non-executable data file types.' );
		return true;
	}

	public static function plugin_lifecycle_allowed( $plugin, $operation ) {
		if ( ! defined( 'MAD4B_MCP_PLUGIN_LIFECYCLE_ENABLED' ) || true !== MAD4B_MCP_PLUGIN_LIFECYCLE_ENABLED ) return false;
		$allowed = apply_filters( 'mad4b_scp_plugin_lifecycle_allowlist', array(), $operation, get_current_user_id() );
		return is_array( $allowed ) && in_array( $plugin, $allowed, true );
	}

	public static function plugin_lifecycle_protected( $plugin ) {
		$protected = array( plugin_basename( MAD4B_SCP_FILE ), 'mcp-adapter/mcp-adapter.php' );
		$protected = apply_filters( 'mad4b_scp_plugin_lifecycle_protected_plugins', $protected, get_current_user_id() );
		return is_array( $protected ) && in_array( $plugin, $protected, true );
	}

	public static function backup_root() {
		$path = trailingslashit( get_temp_dir() ) . 'mad4b-scp-backups';
		return (string) apply_filters( 'mad4b_scp_backup_root', $path );
	}

	public static function prepare_backup_root() {
		$root = self::backup_root();
		if ( '' === $root ) return new WP_Error( 'mad4b_backup_root_missing', 'Backup root is not configured.' );
		if ( ! file_exists( $root ) && ! wp_mkdir_p( $root ) ) return new WP_Error( 'mad4b_backup_root_create_failed', 'Unable to create the protected backup directory.' );
		$resolved = realpath( $root );
		if ( false === $resolved || ! is_dir( $resolved ) || ! is_writable( $resolved ) ) return new WP_Error( 'mad4b_backup_root_unusable', 'Protected backup directory is not writable.' );
		$web_roots = array( ABSPATH, WP_CONTENT_DIR );
		foreach ( $web_roots as $web_root ) {
			$web = realpath( $web_root );
			if ( false === $web ) continue;
			$web = rtrim( str_replace( '\\', '/', $web ), '/' );
			$check = str_replace( '\\', '/', $resolved );
			if ( $check === $web || 0 === strpos( $check, $web . '/' ) ) return new WP_Error( 'mad4b_backup_root_web_exposed', 'Backup directory must be outside the WordPress web roots.' );
		}
		@chmod( $resolved, 0700 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		return $resolved;
	}

	public static function validate_identifier( $identifier ) { return is_string( $identifier ) && 1 === preg_match( '/^[A-Za-z0-9_$]+$/', $identifier ); }

	public static function table_exists( $table ) {
		global $wpdb;
		if ( ! self::validate_identifier( $table ) ) return false;
		$tables = $wpdb->get_col( 'SHOW TABLES' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		return in_array( $table, $tables, true );
	}

	public static function is_sensitive_database_table( $table ) {
		global $wpdb;
		$sensitive = array_filter( array( isset( $wpdb->users ) ? $wpdb->users : null, isset( $wpdb->usermeta ) ? $wpdb->usermeta : null, isset( $wpdb->options ) ? $wpdb->options : null, isset( $wpdb->sitemeta ) ? $wpdb->sitemeta : null ) );
		$is_sensitive = in_array( (string) $table, $sensitive, true );
		if ( defined( 'MAD4B_SCP_Audit::OPTION' ) && isset( $wpdb->options ) && $table === $wpdb->options ) $is_sensitive = true;
		return (bool) apply_filters( 'mad4b_scp_sensitive_database_table', $is_sensitive, $table );
	}

	public static function is_sensitive_database_column( $column ) {
		$column = strtolower( (string) $column );
		$sensitive = (bool) preg_match( '/(?:pass(?:word)?|secret|token|api[_-]?key|consumer[_-]?key|access[_-]?key|client[_-]?key|license[_-]?key|auth|credential|private[_-]?key|activation[_-]?key|session|oauth|refresh[_-]?token|jwt|cookie|salt|nonce|verification[_-]?code)/i', $column );
		return (bool) apply_filters( 'mad4b_scp_sensitive_database_column', $sensitive, $column );
	}

	public static function can_structured_database_read( $table ) {
		if ( ! self::table_exists( $table ) ) return false;
		if ( self::is_sensitive_database_table( $table ) && ! apply_filters( 'mad4b_scp_allow_sensitive_database_read', false, $table, get_current_user_id() ) ) return false;
		return true;
	}

	public static function can_structured_database_write( $table ) {
		if ( ! self::table_exists( $table ) ) return false;
		if ( self::is_sensitive_database_table( $table ) && ! apply_filters( 'mad4b_scp_allow_sensitive_database_write', false, $table, get_current_user_id() ) ) return false;
		return true;
	}
}
