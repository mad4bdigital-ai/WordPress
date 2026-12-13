<?php

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Canonical read-only WP-CLI frontend for MAD4B Control Plane services.
 *
 * This class is presentation/dispatch only. It does not create an independent
 * authority system and intentionally exposes no write, force, eval or shell path.
 */
final class MAD4B_SCP_CLI {
	const CONTRACT = 'mad4b.wp-cli.v1';

	private static $booted = false;

	public static function boot() {
		if ( self::$booted ) return;
		self::$booted = true;
		if ( ! defined( 'WP_CLI' ) || ! WP_CLI || ! class_exists( 'WP_CLI' ) ) return;

		WP_CLI::add_command( 'mad4b status', array( __CLASS__, 'status' ) );
		WP_CLI::add_command( 'mad4b diagnostics schema', array( __CLASS__, 'diagnostics_schema' ) );
		WP_CLI::add_command( 'mad4b diagnostics runtime', array( __CLASS__, 'diagnostics_runtime' ) );
		WP_CLI::add_command( 'mad4b diagnostics write', array( __CLASS__, 'diagnostics_write' ) );
		WP_CLI::add_command( 'mad4b package verify', array( __CLASS__, 'package_verify' ) );
		WP_CLI::add_command( 'mad4b provider reconcile-plan', array( __CLASS__, 'provider_reconcile_plan' ) );
		WP_CLI::add_command( 'mad4b operations', array( __CLASS__, 'operations' ) );
	}

	private static function emit( array $payload ) {
		$payload['cli_contract'] = self::CONTRACT;
		$payload['mutation_performed'] = false;
		$payload['authorizing'] = false;
		$json = wp_json_encode( $payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		if ( ! is_string( $json ) ) {
			WP_CLI::error( 'MAD4B CLI response could not be encoded.' );
			return;
		}
		WP_CLI::line( $json );
	}

	public static function status( $args = array(), $assoc_args = array() ) {
		unset( $args, $assoc_args );
		$site = class_exists( 'MAD4B_SCP_Site_Profile' ) ? MAD4B_SCP_Site_Profile::status() : array( 'configured' => false );
		$schema = class_exists( 'MAD4B_SCP_Schema' ) ? MAD4B_SCP_Schema::status( true ) : array( 'ready' => false );
		$runtime = self::runtime_provenance();
		self::emit( array(
			'contract' => 'mad4b.cli-status.v1',
			'operation_id' => 'runtime.status.read',
			'semantic_result' => self::runtime_status_semantic_result(),
			'site_profile' => $site,
			'schema' => $schema,
			'runtime' => $runtime,
			'production_authorized' => false,
		) );
	}

	public static function diagnostics_schema( $args = array(), $assoc_args = array() ) {
		unset( $args, $assoc_args );
		$binding = self::schema_diagnostic_binding();
		$status = class_exists( 'MAD4B_SCP_Schema' )
			? MAD4B_SCP_Schema::status( true )
			: array( 'ready' => false, 'reason' => 'schema_service_unavailable' );
		$after = self::schema_diagnostic_binding();
		$verified = ! is_wp_error( $binding ) && ! is_wp_error( $after ) && $binding === $after;
		self::emit( array(
			'contract' => 'mad4b.cli-schema-diagnostic.v1',
			'diagnostic' => $status,
			'execution_resource_evidence' => array(
				'contract' => 'mad4b.cli-schema-execution-evidence.v1',
				'state' => $verified ? 'MATCHED_NATIVE_READ_CONTEXT' : 'CONTEXT_UNVERIFIED_OR_CHANGED',
				'resource_set_sha256' => $verified ? $binding['resource_set_sha256'] : '',
				'table_count' => $verified ? $binding['table_count'] : 0,
				'authorizing' => false, 'mutation_performed' => false,
			),
		) );
	}

	/** Observe actual native schema diagnostic context, not user supplied SQL. */
	private static function schema_diagnostic_binding() {
		if ( ! class_exists( 'MAD4B_SCP_Schema' ) ||
			 ! class_exists( 'MAD4B_SCP_Database_Topology' ) ||
			 ! class_exists( 'MAD4B_SCP_Resource_Constraint_Set' ) )
			return new WP_Error( 'mad4b_schema_diagnostic_binding_unavailable', 'Native diagnostic dependencies unavailable.' );
		$writer = MAD4B_SCP_Database_Topology::status( true );
		if ( ! is_array( $writer ) || true !== ( $writer['ready'] ?? false ) ||
			 true !== ( $writer['read_your_writes'] ?? false ) )
			return new WP_Error( 'mad4b_schema_diagnostic_writer_unverified', 'Native diagnostic writer is not verified.' );
		$tables = array_values( MAD4B_SCP_Schema::tables() );
		$source = hash_file( 'sha256', __FILE__ );
		$schema_source = ( new ReflectionClass( 'MAD4B_SCP_Schema' ) )->getFileName();
		$schema_sha = is_string( $schema_source ) ? hash_file( 'sha256', $schema_source ) : false;
		if ( ! is_string( $source ) || ! is_string( $schema_sha ) || ! $tables )
			return new WP_Error( 'mad4b_schema_diagnostic_source_unverified', 'Diagnostic code or table identity unavailable.' );
		foreach ( array( 'server_fingerprint', 'connection_fingerprint' ) as $field )
			if ( ! is_string( $writer[$field] ?? null ) || ! preg_match( '/^[a-f0-9]{64}$/D', $writer[$field] ) )
				return new WP_Error( 'mad4b_schema_diagnostic_writer_unverified', 'Native diagnostic writer is not verified.' );
		$sets = array();
		foreach ( $tables as $table ) {
			if ( ! is_string( $table ) || ! preg_match( '/^[A-Za-z_][A-Za-z0-9_]{0,63}$/D', $table ) || isset( $sets[$table] ) )
				return new WP_Error( 'mad4b_schema_diagnostic_table_invalid', 'Owned diagnostic table identity invalid.' );
			$set = MAD4B_SCP_Resource_Constraint_Set::compile( 'mad4b/schema-diagnostics-read', 'core', array(
				'database_table' => $table,
				'execution_resource' => array( 'kind' => 'sql',
					'target_id' => 'database:' . $writer['server_fingerprint'],
					'payload_sha256' => hash( 'sha256', $source . $schema_sha . 'schema.status.deep.v1' ),
					'context_sha256' => $writer['connection_fingerprint'] ),
			) );
			if ( is_wp_error( $set ) ) return $set;
			$sets[$table] = $set['resource_set_sha256'];
		}
		ksort( $sets, SORT_STRING );
		return array( 'resource_set_sha256' => hash( 'sha256', wp_json_encode( $sets ) ),
			'table_count' => count( $sets ) );
	}

	public static function diagnostics_runtime( $args = array(), $assoc_args = array() ) {
		unset( $args, $assoc_args );
		self::emit( array(
			'contract' => 'mad4b.cli-runtime-diagnostic.v1',
			'runtime' => self::runtime_provenance(),
			'wordpress_version' => isset( $GLOBALS['wp_version'] ) ? (string) $GLOBALS['wp_version'] : '',
			'php_version' => PHP_VERSION,
			'environment' => function_exists( 'wp_get_environment_type' ) ? wp_get_environment_type() : '',
		) );
	}

	/**
	 * Expose fresh, non-authorizing runtime truth. The stored authority checkpoint
	 * can be ready while a provider is offline and five old allow grants remain.
	 * Only bounded ability names/counts are returned; grant identities and tokens
	 * never leave this diagnostic.
	 */
	public static function diagnostics_write( $args = array(), $assoc_args = array() ) {
		unset( $args, $assoc_args );
		$runtime = class_exists( 'MAD4B_SCP_Staging_Write_Authority' );
		try {
			$checkpoint = $runtime ? MAD4B_SCP_Staging_Write_Authority::persisted_status() : array();
			$current = $runtime ? MAD4B_SCP_Staging_Write_Authority::current_execution_readiness() : array();
			$plan = $runtime ? MAD4B_SCP_Staging_Write_Authority::reconciliation_plan() : array();
		} catch ( \Throwable $error ) {
			$checkpoint = $current = $plan = array();
		}
		if ( ! is_array( $checkpoint ) ) $checkpoint = array();
		if ( ! is_array( $current ) ) $current = array();
		if ( ! is_array( $plan ) ) $plan = array();
		$stale = array();
		foreach ( is_array( $plan['stale_allow_grants'] ?? null ) ? $plan['stale_allow_grants'] : array() as $row ) {
			if ( is_array( $row ) && isset( $row['ability'] ) && is_string( $row['ability'] ) ) {
				$stale[] = $row['ability'];
			}
		}
		$stale = array_values( array_unique( $stale ) );
		sort( $stale, SORT_STRING );
		self::emit( array(
			'contract' => 'mad4b.cli-write-diagnostic.v1',
			'environment' => function_exists( 'wp_get_environment_type' ) ? wp_get_environment_type() : '',
			'checkpoint_ready' => ( $checkpoint['ready'] ?? null ) === true,
			'current_execution_ready' => ( $current['ready'] ?? null ) === true,
			'current_readiness_blockers' => array_values( (array) ( $current['blockers'] ?? array( 'write_authority_unavailable' ) ) ),
			'write_inventory_count' => ( is_int( $plan['write_tool_count'] ?? null ) && $plan['write_tool_count'] >= 0 ? $plan['write_tool_count'] : 0 ),
			'exact_grants_missing_count' => ( is_int( $plan['exact_grants_missing_count'] ?? null ) && $plan['exact_grants_missing_count'] >= 0 ? $plan['exact_grants_missing_count'] : 0 ),
			'stale_allow_grants_count' => ( is_int( $plan['stale_allow_grants_count'] ?? null ) && $plan['stale_allow_grants_count'] >= 0 ? $plan['stale_allow_grants_count'] : 0 ),
			'stale_ability_names' => $stale,
			'candidate_binding_match' => ( $current['candidate_binding_match'] ?? null ) === true,
			'next_reconciliation' => is_string( $current['next_reconciliation'] ?? null ) ? $current['next_reconciliation'] : 'review_current_authority',
			'read_only' => true,
			'production_authorized' => false,
		) );
	}

	public static function package_verify( $args = array(), $assoc_args = array() ) {
		unset( $args, $assoc_args );
		$runtime = self::runtime_provenance();
		$verified = ( $runtime['manifest_present'] ?? null ) === true
			&& ( $runtime['manifest_valid'] ?? null ) === true
			&& ( $runtime['runtime_manifest_match'] ?? null ) === true
			&& ( $runtime['stale'] ?? null ) === false
			&& ( $runtime['provenance_mismatch'] ?? null ) === array();
		self::emit( array(
			'contract' => 'mad4b.cli-package-verify.v1',
			'verified' => (bool) $verified,
			'runtime' => $runtime,
			'verification_scope' => 'runtime_readback_only',
			'external_release_root_required_for_release_authorization' => true,
		) );
	}

    /** Read-only frontend to the original provider plan; existing receipts stay owned by its engine. */
    public static function provider_reconcile_plan( $args = array(), $assoc_args = array() ) {
        $input = array();
        $blocked = '';
        if ( $args || ! is_array( $assoc_args ) || array_diff( array_keys( $assoc_args ), array( 'provider', 'capability', 'ability' ) ) ) $blocked = 'invalid_selector';
        foreach ( array( 'provider'=>'provider_id', 'capability'=>'capability_id', 'ability'=>'ability' ) as $key=>$field ) {
            if ( ! isset( $assoc_args[$key] ) ) continue;
            $v = $assoc_args[$key];
            if ( ! is_string( $v ) || ! preg_match( '/^[A-Za-z0-9._\/-]{1,160}$/D', $v ) ) { $blocked = 'invalid_selector'; break; }
            $input[$field] = $v;
        }
        if ( ! $blocked && ( ! class_exists( 'MAD4B_SCP_Policy' ) || true !== MAD4B_SCP_Policy::can_read() ) ) $blocked = 'read_permission_required';
        if ( ! $blocked && empty( $input['provider_id'] ) ) $blocked = 'provider_id_required';
        if ( ! $blocked && ( ! class_exists( 'MAD4B_SCP_Provider_Compatibility_Certification' ) || ! is_callable( array( 'MAD4B_SCP_Provider_Compatibility_Certification', 'recertification_plan' ) ) ) ) $blocked = 'provider_plan_unavailable';
        $plan = null;
        if ( ! $blocked ) {
            try { $plan = MAD4B_SCP_Provider_Compatibility_Certification::recertification_plan( $input ); }
            catch ( Throwable $e ) { $blocked = 'provider_plan_unavailable'; }
            if ( ! $blocked && ( ! is_array( $plan ) || ( $plan['read_only'] ?? null ) !== true || ( $plan['authorizing'] ?? null ) !== false ) ) $blocked = 'provider_plan_unverified';
        }
        self::emit( array( 'contract'=>'mad4b.cli-provider-reconciliation-plan.v1',
            'state'=>$blocked ? 'blocked' : 'plan_observed', 'blocker'=>$blocked,
            'plan'=>$blocked ? null : $plan, 'read_only'=>true ) );
    }

	public static function operations( $args = array(), $assoc_args = array() ) {
		unset( $args, $assoc_args );
		self::emit( array(
			'contract' => 'mad4b.cli-operation-catalog.v1',
			'commands' => array(
				array( 'command' => 'mad4b status', 'operation' => 'runtime.status.read', 'readonly' => true ),
				array( 'command' => 'mad4b context inspect', 'operation' => 'runtime.context.inspect', 'readonly' => true ),
				array( 'command' => 'mad4b context check', 'operation' => 'runtime.context.verify', 'readonly' => true ),
				array( 'command' => 'mad4b diagnostics schema', 'operation' => 'schema.diagnostics.read', 'readonly' => true ),
				array( 'command' => 'mad4b diagnostics runtime', 'operation' => 'runtime.provenance.verify', 'readonly' => true ),
				array( 'command' => 'mad4b diagnostics write', 'operation' => 'authority.current-write-readiness.read', 'readonly' => true ),
				array( 'command' => 'mad4b package verify', 'operation' => 'package.integrity.verify', 'readonly' => true ),
				array( 'command' => 'mad4b provider reconcile-plan --provider=ID', 'operation' => 'mad4b/provider-recertification-plan', 'readonly' => true ),
				array( 'command' => 'mad4b readiness plan', 'operation' => 'content_readiness.scheduled_scan.plan', 'readonly' => true ),
				array( 'command' => 'mad4b readiness run --expected-plan=SHA256 --confirm=CONFIRMATION', 'operation' => 'content_readiness.scheduled_scan', 'readonly' => false, 'scope' => 'site-bound_approved_local_schedule_only', 'host_vps_only' => true ),
			),
			'write_commands_available' => true,
			'write_scope' => 'site-bound_content_readiness_scheduled_scan_only',
			'mcp_governed_write_enabled_by_cli' => false,
			'generic_shell_available' => false,
			'raw_sql_available' => false,
		) );
	}

	private static function runtime_status_semantic_result() {
		$root = defined( 'ABSPATH' ) ? (string) ABSPATH : '';
		$real_root = '' !== $root ? realpath( $root ) : false;
		if ( false !== $real_root ) $root = rtrim( (string) $real_root, '/\\' );
		$config = '' !== $root ? $root . DIRECTORY_SEPARATOR . 'wp-config.php' : '';
		$plugin_root = defined( 'WP_PLUGIN_DIR' )
			? rtrim( (string) WP_PLUGIN_DIR, '/\\' ) . DIRECTORY_SEPARATOR . 'mad4b-site-control-plane'
			: ( '' !== $root ? $root . DIRECTORY_SEPARATOR . 'wp-content' . DIRECTORY_SEPARATOR . 'plugins' . DIRECTORY_SEPARATOR . 'mad4b-site-control-plane' : '' );
		$config_present = '' !== $config && is_file( $config );
		return array(
			'contract' => 'mad4b.runtime-status-read.v1',
			'operation_id' => 'runtime.status.read',
			'wordpress_root' => $root,
			'wp_config_present' => $config_present,
			'wp_config_sha256' => $config_present ? (string) hash_file( 'sha256', $config ) : '',
			'plugin_present' => '' !== $plugin_root && is_dir( $plugin_root ),
			'environment' => function_exists( 'wp_get_environment_type' ) ? wp_get_environment_type() : '',
			'readonly' => true,
			'authorizing' => false,
			'authority_class' => 'read_only_non_authorizing',
			'production_authorized' => false,
			'mutation_performed' => false,
		);
	}

	private static function runtime_provenance() {
		if ( ! class_exists( 'MAD4B_SCP_Live_Acceptance_Observer' )
			|| ! method_exists( 'MAD4B_SCP_Live_Acceptance_Observer', 'build_provenance_status' ) ) {
			return array(
				'available' => false,
				'reason' => 'runtime_provenance_service_unavailable',
			);
		}
		try {
			$value = MAD4B_SCP_Live_Acceptance_Observer::build_provenance_status();
		} catch ( \Throwable $error ) {
			$value = null;
		}
		return is_array( $value ) ? $value : array(
			'available' => false,
			'reason' => 'runtime_provenance_invalid',
		);
	}
}

MAD4B_SCP_CLI::boot();
