<?php

if ( ! defined( 'ABSPATH' ) ) { exit; }

final class MAD4B_SCP_Schema {
	const VERSION = 14;
	const OPTION  = 'mad4b_scp_schema_version';
	const INTEGRITY_OPTION = 'mad4b_scp_schema_integrity_v14';
	const MIGRATION_CONTRACT = 'mad4b.schema-migration.v1';
	const MIGRATION_ID = '20261030-dual-principal-journal-v14';
	const MIGRATION_RECEIPT_OPTION = 'mad4b_scp_schema_migration_receipt_v14';
	const LEGACY_BINDINGS_OPTION = 'mad4b_scp_approval_candidate_bindings_v1';

	private static $critical_ready_cache = null;
	private static $physical_status_cache = null;
	private static $transactional_status_cache = array();

	public static function tables() {
		global $wpdb;
		return array(
			'agents' => $wpdb->prefix . 'mad4b_scp_agents', 'subjects' => $wpdb->prefix . 'mad4b_scp_agent_subjects', 'grants' => $wpdb->prefix . 'mad4b_scp_agent_grants',
			'approvals' => $wpdb->prefix . 'mad4b_scp_approval_tickets', 'mutations' => $wpdb->prefix . 'mad4b_scp_mutations', 'budgets' => $wpdb->prefix . 'mad4b_scp_agent_budgets',
			'budget_windows' => $wpdb->prefix . 'mad4b_scp_agent_budget_windows', 'audit_events' => $wpdb->prefix . 'mad4b_scp_audit_events', 'audit_heads' => $wpdb->prefix . 'mad4b_scp_audit_heads',
			'content_jobs' => $wpdb->prefix . 'mad4b_content_jobs', 'content_job_events' => $wpdb->prefix . 'mad4b_content_job_events',
			'artifacts' => $wpdb->prefix . 'mad4b_artifacts', 'artifact_edges' => $wpdb->prefix . 'mad4b_artifact_edges',
			'intent_relations' => $wpdb->prefix . 'mad4b_intent_relations',
			'work_leases' => $wpdb->prefix . 'mad4b_work_leases', 'idempotency' => $wpdb->prefix . 'mad4b_idempotency',
			'outbox' => $wpdb->prefix . 'mad4b_execution_outbox', 'inbox' => $wpdb->prefix . 'mad4b_execution_inbox',
			'operation_events' => $wpdb->prefix . 'mad4b_dynamic_operation_events', 'operation_heads' => $wpdb->prefix . 'mad4b_dynamic_operation_heads',
			'recovery_cases' => $wpdb->prefix . 'mad4b_dynamic_recovery_cases', 'metric_buckets' => $wpdb->prefix . 'mad4b_dynamic_metric_buckets',
			'catalog_objects' => $wpdb->prefix . 'mad4b_catalog_objects', 'catalog_generations' => $wpdb->prefix . 'mad4b_catalog_generations', 'catalog_heads' => $wpdb->prefix . 'mad4b_catalog_heads',
			'network_operations' => $wpdb->prefix . 'mad4b_network_operations', 'network_operation_targets' => $wpdb->prefix . 'mad4b_network_operation_targets', 'network_operation_events' => $wpdb->prefix . 'mad4b_network_operation_events',
			'provider_breakers' => $wpdb->prefix . 'mad4b_provider_breakers', 'provider_breaker_events' => $wpdb->prefix . 'mad4b_provider_breaker_events',
		);
	}

	public static function reset_request_cache() {
		self::$critical_ready_cache = null;
		self::$physical_status_cache = null;
		self::$transactional_status_cache = array();
	}

	private static function transactional_table_keys() {
		return array(
			'approvals', 'mutations', 'audit_events', 'audit_heads',
			'content_jobs', 'content_job_events', 'work_leases', 'idempotency',
			'outbox', 'inbox', 'operation_events', 'operation_heads', 'recovery_cases',
			'catalog_objects', 'catalog_generations', 'catalog_heads',
			'network_operations', 'network_operation_targets', 'network_operation_events',
			'provider_breakers', 'provider_breaker_events',
		);
	}

	public static function transactional_storage_status( array $required_table_keys = array(), $refresh = false ) {
		global $wpdb;
		$required = empty( $required_table_keys ) ? self::transactional_table_keys() : array_values( array_unique( array_map( 'sanitize_key', $required_table_keys ) ) );
		sort( $required, SORT_STRING );
		$cache_key = hash( 'sha256', implode( '|', $required ) );
		if ( ! $refresh && isset( self::$transactional_status_cache[ $cache_key ] ) ) return self::$transactional_status_cache[ $cache_key ];

		$tables = self::tables();
		$engines = array();
		$collations = array();
		$blockers = array();
		$installed_schema_version = (int) get_option( self::OPTION, 0 );
		if ( self::VERSION !== $installed_schema_version || ! self::is_ready() ) {
			$blockers[] = $installed_schema_version > self::VERSION
				? 'future_schema_downgrade_forbidden'
				: ( $installed_schema_version < self::VERSION ? 'schema_upgrade_required' : 'governance_schema_generation_not_current' );
		}
		$topology = class_exists( 'MAD4B_SCP_Database_Topology' )
			? MAD4B_SCP_Database_Topology::status( (bool) $refresh )
			: array( 'ready' => false, 'blockers' => array( 'database_topology_service_unavailable' ) );
		if ( ! is_array( $topology ) || empty( $topology['ready'] ) || empty( $topology['read_your_writes'] ) ) {
			$blockers = array_merge( $blockers, is_array( $topology ) && isset( $topology['blockers'] ) && is_array( $topology['blockers'] ) ? $topology['blockers'] : array( 'database_topology_not_write_safe' ) );
		}
		foreach ( $required as $key ) {
			if ( ! isset( $tables[ $key ] ) ) {
				$blockers[] = 'unknown_table:' . $key;
				continue;
			}
			$row = $wpdb->get_row( $wpdb->prepare( 'SHOW TABLE STATUS WHERE Name = %s', $tables[ $key ] ), ARRAY_A );
			if ( ! is_array( $row ) || empty( $row['Name'] ) ) {
				$blockers[] = 'table_status_unavailable:' . $key;
				continue;
			}
			$engine = strtolower( trim( isset( $row['Engine'] ) ? (string) $row['Engine'] : '' ) );
			$collation = strtolower( trim( isset( $row['Collation'] ) ? (string) $row['Collation'] : '' ) );
			$engines[ $key ] = $engine;
			$collations[ $key ] = $collation;
			if ( 'innodb' !== $engine ) $blockers[] = 'nontransactional_engine:' . $key . ':' . ( '' === $engine ? 'unknown' : $engine );
		}
		ksort( $engines, SORT_STRING );
		ksort( $collations, SORT_STRING );
		$connection_basis = array(
			'database' => isset( $wpdb->dbname ) ? (string) $wpdb->dbname : '',
			'host' => isset( $wpdb->dbhost ) ? (string) $wpdb->dbhost : '',
			'server_version' => method_exists( $wpdb, 'db_version' ) ? (string) $wpdb->db_version() : '',
		);
		$connection_fingerprint = is_array( $topology ) && ! empty( $topology['connection_fingerprint'] )
			? (string) $topology['connection_fingerprint']
			: hash( 'sha256', self::stable_json( $connection_basis ) );
		$status = array(
			'contract' => 'mad4b.database-transactional-storage.v1',
			'installed_schema_version' => $installed_schema_version,
			'supported_schema_version' => self::VERSION,
			'required_table_keys' => $required,
			'engines' => $engines,
			'collations' => $collations,
			'connection_fingerprint' => $connection_fingerprint,
			'database_topology' => is_array( $topology ) ? $topology : array(),
			'read_your_writes' => is_array( $topology ) && ! empty( $topology['read_your_writes'] ),
			'identity_comparison_policy' => 'canonical_application_identity_plus_binary_sql_for_security_keys',
			'blockers' => array_values( array_unique( $blockers ) ),
			'ready' => empty( $blockers ),
			'read_only' => true,
			'mutation_performed' => false,
		);
		self::$transactional_status_cache[ $cache_key ] = $status;
		return $status;
	}

	/**
	 * Observe only the native WordPress tables required by a typed postmeta
	 * and option-ledger transaction. These are not governance schema tables:
	 * no dbDelta, installation, grants or generic table names are accepted.
	 */
	public static function wordpress_typed_storage_status(): array {
		return self::native_wordpress_storage_status( false );
	}

	/** Fixed native dependency closure, not a generic table or DDL interface. */
	public static function wordpress_resource_storage_status(): array {
		return self::native_wordpress_storage_status( true );
	}

	public static function wordpress_term_resource_storage_status(): array {
		return self::native_wordpress_storage_status( true, true );
	}
	private static function native_wordpress_storage_status( bool $resource, bool $term = false ): array {
		global $wpdb;
		$topology = MAD4B_SCP_Database_Topology::status( true );
		$blockers = array();
		$tables = array();
		if ( empty( $topology['ready'] ) || empty( $topology['read_your_writes'] ) ) $blockers[] = 'writer_topology_unready';
		$contracts = array(
			'postmeta' => array( 'primary' => 'meta_id', 'lookup' => 'post_id', 'unique' => false,
				'columns' => array( 'meta_id' => 'bigint', 'post_id' => 'bigint', 'meta_key' => 'varchar', 'meta_value' => 'longtext' ) ),
			'options' => array( 'primary' => 'option_id', 'lookup' => 'option_name', 'unique' => true,
				'columns' => array( 'option_id' => 'bigint', 'option_name' => 'varchar', 'option_value' => 'longtext' ) ),
		);
		if ( $resource ) $contracts += array(
			'posts' => array( 'primary' => 'ID', 'lookup' => 'ID', 'unique' => true,
				'columns' => array( 'ID'=>'bigint', 'post_type'=>'varchar', 'post_status'=>'varchar',
					'post_name'=>'varchar', 'post_parent'=>'bigint', 'post_title'=>'text',
					'post_content'=>'longtext', 'post_excerpt'=>'text', 'post_modified_gmt'=>'datetime' ) ),
			'terms' => array( 'primary' => 'term_id', 'lookup' => 'term_id', 'unique' => true,
				'columns' => array( 'term_id'=>'bigint' ) ),
			'term_taxonomy' => array( 'primary'=>'term_taxonomy_id', 'lookup'=>'term_taxonomy_id', 'unique'=>true,
				'columns'=>array( 'term_taxonomy_id'=>'bigint','term_id'=>'bigint','taxonomy'=>'varchar' ) ),
			'term_relationships' => array( 'primary'=>array('object_id','term_taxonomy_id'), 'lookup'=>'object_id', 'unique'=>false,
				'columns'=>array( 'object_id'=>'bigint','term_taxonomy_id'=>'bigint' ) ),
		);
		if ( $term ) {
			$contracts['terms']['columns'] += array('name'=>'varchar','slug'=>'varchar');
			$contracts['term_taxonomy']['columns'] += array('description'=>'longtext','parent'=>'bigint');
			$contracts['termmeta'] = array('primary'=>'meta_id','lookup'=>'term_id','unique'=>false,
				'columns'=>array('meta_id'=>'bigint','term_id'=>'bigint','meta_key'=>'varchar','meta_value'=>'longtext'));
		}
		foreach ( $contracts as $key => $spec ) {
			$primary_columns = (array) $spec['primary'];
			$table = $wpdb->$key ?? '';
			if ( ! is_string( $table ) || ! preg_match( '/^[A-Za-z0-9_]+$/D', $table ) || $table !== $wpdb->prefix . $key ) {
				$blockers[] = 'native_table_identity:' . $key; continue;
			}
			$status = $wpdb->get_row( $wpdb->prepare( 'SHOW TABLE STATUS WHERE Name = %s', $table ), ARRAY_A );
			if ( $wpdb->last_error || ! is_array( $status ) || ( $status['Name'] ?? null ) !== $table ) {
				$blockers[] = 'native_table_unavailable:' . $key; continue;
			}
			if ( strtolower( $status['Engine'] ?? '' ) !== 'innodb' ) $blockers[] = 'native_nontransactional:' . $key;
			$cols = $wpdb->get_results( "SHOW FULL COLUMNS FROM `{$table}`", ARRAY_A );
			if ( $wpdb->last_error || ! is_array( $cols ) ) { $blockers[] = 'native_columns_unavailable:' . $key; continue; }
			$observed = array();
			foreach ( $cols as $col ) {
				$name = $col['Field'] ?? '';
				if ( isset( $spec['columns'][$name] ) ) $observed[$name] = array(
					'type' => strtolower( $col['Type'] ?? '' ), 'null' => $col['Null'] ?? '',
					'collation' => $col['Collation'] ?? null, 'extra' => $col['Extra'] ?? '',
				);
			}
			ksort( $observed );
			foreach ( $spec['columns'] as $name => $type ) {
				$c = $observed[$name] ?? array();
				$actual = $c['type'] ?? '';
				if ( ! preg_match( '/^' . $type . '(?:\([0-9]+\))?(?: unsigned)?$/D', $actual )
					|| ( $type === 'bigint' && ! str_ends_with( $actual, ' unsigned' ) )
					|| ( count( $primary_columns ) === 1 && $name === $primary_columns[0] && ( $c['extra'] ?? '' ) !== 'auto_increment' )
					|| ( in_array( $name, array_merge( $primary_columns, array( $spec['lookup'] ) ), true ) && ( $c['null'] ?? '' ) !== 'NO' )
					|| ( $name === 'option_name' && ! preg_match( '/^varchar\((?:19[1-9]|[2-9][0-9]{2}|[1-9][0-9]{3,})\)$/D', $actual ) )
				) $blockers[] = 'native_column_contract:' . $key . ':' . $name;
			}
			$indexes = $wpdb->get_results( "SHOW INDEX FROM `{$table}`", ARRAY_A );
			if ( $wpdb->last_error || ! is_array( $indexes ) ) { $blockers[] = 'native_indexes_unavailable:' . $key; continue; }
			$by_index = array();
			foreach ( $indexes as $idx ) {
				$name = $idx['Key_name'] ?? ''; $seq = (int) ( $idx['Seq_in_index'] ?? 0 );
				if ( $name === '' || $seq < 1 ) continue;
				$by_index[$name][$seq] = array(
					'column' => $idx['Column_name'] ?? '', 'non_unique' => (string) ( $idx['Non_unique'] ?? '' ),
					'sub_part' => $idx['Sub_part'] ?? null, 'type' => strtoupper( $idx['Index_type'] ?? '' ),
					'ignored' => strtoupper( $idx['Ignored'] ?? 'NO' ), 'visible' => strtoupper( $idx['Visible'] ?? 'YES' ),
				);
			}
			ksort( $by_index ); foreach ( $by_index as &$idx ) ksort( $idx ); unset( $idx );
			$usable = static fn( $i, $column ) => is_array( $i ) && ( $i['column'] ?? '' ) === $column
				&& $i['sub_part'] === null && $i['type'] === 'BTREE' && $i['ignored'] === 'NO' && $i['visible'] === 'YES';
			$primary = $by_index['PRIMARY'] ?? array();
			$primary_ok = count( $primary ) === count( $primary_columns );
			foreach ( $primary_columns as $offset => $column ) {
				$i = $primary[$offset + 1] ?? null;
				if ( ! $usable( $i, $column ) || $i['non_unique'] !== '0' ) $primary_ok = false;
			}
			if ( ! $primary_ok ) $blockers[] = 'native_primary_contract:' . $key;
			$lookup = false;
			foreach ( $by_index as $idx ) {
				if ( $usable( $idx[1] ?? null, $spec['lookup'] ) &&
					( ! $spec['unique'] || ( count( $idx ) === 1 && $idx[1]['non_unique'] === '0' ) ) ) $lookup = true;
			}
			if ( ! $lookup ) $blockers[] = 'native_lookup_contract:' . $key;
			$tables[$key] = array( 'table' => $table, 'engine' => strtolower( $status['Engine'] ?? '' ),
				'collation' => $status['Collation'] ?? '', 'columns' => $observed, 'indexes' => $by_index );
		}
		if ( is_wp_error( MAD4B_SCP_Database_Topology::assert_same_writer( $topology ) ) ) $blockers[] = 'writer_changed_during_observation';
		$out = array( 'contract' => $term ? 'mad4b.wordpress-term-resource-storage-observation.v1' : ($resource ? 'mad4b.wordpress-resource-storage-observation.v1' : 'mad4b.wordpress-typed-storage-observation.v1'),
			'connection_fingerprint' => $topology['connection_fingerprint'] ?? '',
			'tables' => $tables, 'blockers' => array_values( array_unique( $blockers ) ),
			'ready' => count( $tables ) === count( $contracts ) && empty( $blockers ),
			'authorizing' => false, 'mutation_performed' => false, 'read_only' => true );
		$out['observation_sha256'] = hash( 'sha256', self::stable_json( $out ) );
		return $out;
	}

	public static function migration_contract() {
		return array(
			'contract' => self::MIGRATION_CONTRACT,
			'migration_id' => self::MIGRATION_ID,
			'target_schema_version' => self::VERSION,
			'prerequisite_schema_versions' => array( 0, 6, 7, 8, 9, 10, 11, 12, 13, 14 ),
			'forward_operation' => 'dbdelta_additive_mad4b_tables_columns_and_indexes',
			'rollback_or_forward_fix' => 'forward_fix_only_preserve_additive_schema_old_code_ignores_new_surfaces',
			'destructive' => false,
			'expected_locks_downtime' => 'bounded_metadata_ddl_no_maintenance_mode_expected',
			'data_volume_assumption' => 'v14_adds_typed_principals_to_existing_mutations_preserving_all_independent_nhi_rows',
			'preflight_checks' => array(
				'supported_prerequisite_schema_version',
				'wordpress_database_handle_available',
				'nonempty_site_table_prefix',
				'no_future_schema_downgrade',
			),
			'post_migration_verification' => array(
				'deep_physical_integrity_ready',
				'approval_binding_columns_present',
				'durable_columns_present',
				'durable_unique_indexes_present',
				'integrity_token_written_after_verification_only',
			),
			'partial_failure_recovery' => 'target_version_and_integrity_token_not_advanced_until_deep_verification_passes_retry_is_idempotent',
			'mixed_version_compatibility' => 'v14 migration preserves NHI actor ids, historical rows default to independent_nhi and nullable agent ids are used only for verified WordPress users',
			'authority_widening' => false,
		);
	}

	public static function migration_contract_sha256() {
		$encoded = self::stable_json( self::migration_contract() );
		return '' === $encoded ? '' : hash( 'sha256', $encoded );
	}

	public static function migration_preflight_status() {
		global $wpdb;
		$installed = (int) get_option( self::OPTION, 0 );
		$prerequisites = self::migration_contract()['prerequisite_schema_versions'];
		$db_ready = isset( $wpdb ) && is_object( $wpdb ) && method_exists( $wpdb, 'get_charset_collate' );
		$prefix = $db_ready && isset( $wpdb->prefix ) ? (string) $wpdb->prefix : '';
		$supported = in_array( $installed, $prerequisites, true );
		$future_schema = $installed > self::VERSION;
		$blockers = array();
		if ( ! $supported ) $blockers[] = 'unsupported_prerequisite_schema_version';
		if ( $future_schema ) $blockers[] = 'future_schema_downgrade_forbidden';
		if ( ! $db_ready ) $blockers[] = 'wordpress_database_handle_unavailable';
		if ( '' === $prefix ) $blockers[] = 'site_table_prefix_missing';
		return array(
			'contract' => 'mad4b.schema-migration-preflight.v1',
			'migration_id' => self::MIGRATION_ID,
			'installed_version' => $installed,
			'target_version' => self::VERSION,
			'fresh_install' => 0 === $installed,
			'repair_run' => self::VERSION === $installed,
			'contract_sha256' => self::migration_contract_sha256(),
			'blockers' => $blockers,
			'ready' => empty( $blockers ),
			'read_only' => true,
			'mutation_performed' => false,
		);
	}

	private static function migration_receipt( $from_version, array $physical, $readiness_finalized = false ) {
		$physical_json = self::stable_json( $physical );
		return array(
			'contract' => 'mad4b.schema-migration-receipt.v1',
			'migration_id' => self::MIGRATION_ID,
			'from_version' => (int) $from_version,
			'to_version' => self::VERSION,
			'run_type' => 0 === (int) $from_version ? 'fresh_install' : ( self::VERSION === (int) $from_version ? 'repair' : 'upgrade' ),
			'contract_sha256' => self::migration_contract_sha256(),
			'target_integrity_token' => self::expected_integrity_token(),
			'physical_integrity_sha256' => '' === $physical_json ? '' : hash( 'sha256', $physical_json ),
			'physical_verified' => ! empty( $physical['ready'] ),
			'readiness_finalized' => (bool) $readiness_finalized,
			'destructive' => false,
			'authority_widened' => false,
			'completed_at' => gmdate( 'c' ),
		);
	}

	private static function migration_receipt_matches_contract( $receipt, $require_finalized = false ) {
		if ( ! is_array( $receipt ) ) return false;
		if ( 'mad4b.schema-migration-receipt.v1' !== ( isset( $receipt['contract'] ) ? (string) $receipt['contract'] : '' ) ) return false;
		if ( self::MIGRATION_ID !== ( isset( $receipt['migration_id'] ) ? (string) $receipt['migration_id'] : '' ) ) return false;
		if ( self::VERSION !== (int) ( isset( $receipt['to_version'] ) ? $receipt['to_version'] : 0 ) ) return false;
		$from_version = (int) ( isset( $receipt['from_version'] ) ? $receipt['from_version'] : -1 );
		if ( ! in_array( $from_version, self::migration_contract()['prerequisite_schema_versions'], true ) ) return false;
		$expected_run_type = 0 === $from_version ? 'fresh_install' : ( self::VERSION === $from_version ? 'repair' : 'upgrade' );
		if ( $expected_run_type !== ( isset( $receipt['run_type'] ) ? (string) $receipt['run_type'] : '' ) ) return false;
		if ( empty( $receipt['physical_verified'] ) || ( $require_finalized && empty( $receipt['readiness_finalized'] ) ) ) return false;
		if ( ! empty( $receipt['destructive'] ) || ! empty( $receipt['authority_widened'] ) ) return false;
		$contract_sha = isset( $receipt['contract_sha256'] ) ? strtolower( trim( (string) $receipt['contract_sha256'] ) ) : '';
		if ( ! preg_match( '/^[a-f0-9]{64}$/', $contract_sha ) || ! hash_equals( self::migration_contract_sha256(), $contract_sha ) ) return false;
		$integrity = isset( $receipt['target_integrity_token'] ) ? strtolower( trim( (string) $receipt['target_integrity_token'] ) ) : '';
		if ( ! preg_match( '/^[a-f0-9]{64}$/', $integrity ) || ! hash_equals( self::expected_integrity_token(), $integrity ) ) return false;
		$physical_sha = isset( $receipt['physical_integrity_sha256'] ) ? strtolower( trim( (string) $receipt['physical_integrity_sha256'] ) ) : '';
		return (bool) preg_match( '/^[a-f0-9]{64}$/', $physical_sha );
	}

	private static function migration_receipt_valid( $receipt = null ) {
		if ( null === $receipt ) $receipt = get_option( self::MIGRATION_RECEIPT_OPTION, array() );
		return self::migration_receipt_matches_contract( $receipt, true );
	}

	private static function migration_origin_version( $installed_version ) {
		$installed_version = (int) $installed_version;
		$receipt = get_option( self::MIGRATION_RECEIPT_OPTION, array() );
		if ( ! self::migration_receipt_matches_contract( $receipt, false ) ) return $installed_version;
		return (int) $receipt['from_version'];
	}

	private static function persist_and_verify_option( $option, $value ) {
		update_option( $option, $value, false );
		$stored = get_option( $option, null );
		if ( is_array( $value ) ) return is_array( $stored ) && self::stable_json( $value ) === self::stable_json( $stored );
		return (string) $stored === (string) $value;
	}

	private static function stable_json( $value ) {
		$encoded = function_exists( 'wp_json_encode' ) ? wp_json_encode( $value, JSON_UNESCAPED_SLASHES ) : json_encode( $value, JSON_UNESCAPED_SLASHES );
		return false === $encoded ? '' : (string) $encoded;
	}

	/** Bind the existing native migration to its actual writer and owned tables.
	 * This is execution safety, not a new grant, DDL endpoint, or migration version.
	 * A fresh install cannot require an already-current schema storage receipt.
	 */
	private static function migration_execution_binding( array $preflight ) {
		if ( ! class_exists( 'MAD4B_SCP_Database_Transaction_Guard' )
			|| ! class_exists( 'MAD4B_SCP_Database_Topology' )
			|| ! class_exists( 'MAD4B_SCP_Resource_Constraint_Set' ) )
			return new WP_Error( 'mad4b_schema_execution_binding_unavailable', 'Native database execution prerequisites are unavailable.' );
		$no_transaction = MAD4B_SCP_Database_Transaction_Guard::assert_no_external_transaction();
		if ( is_wp_error( $no_transaction ) ) return $no_transaction;
		$writer = MAD4B_SCP_Database_Topology::assert_write_ready( true );
		if ( is_wp_error( $writer ) ) return $writer;
		foreach ( array( 'server_fingerprint', 'connection_fingerprint' ) as $field ) {
			if ( ! is_string( $writer[$field] ?? null ) || ! preg_match( '/^[a-f0-9]{64}$/D', $writer[$field] ) )
				return new WP_Error( 'mad4b_schema_execution_writer_invalid', 'Native schema writer identity is unavailable.' );
		}
		$tables = array_values( self::tables() );
		foreach ( $tables as $table ) {
			if ( ! is_string( $table ) || ! preg_match( '/^[A-Za-z_][A-Za-z0-9_]{0,63}$/D', $table ) )
				return new WP_Error( 'mad4b_schema_execution_table_invalid', 'Owned schema table name is invalid.' );
		}
		if ( count( $tables ) !== count( array_unique( $tables ) ) )
			return new WP_Error( 'mad4b_schema_execution_table_collision', 'Owned schema table names collide.' );
		// Bind actual code-owned migration, not a caller-supplied query or digest.
		$source_sha = hash_file( 'sha256', __FILE__ );
		if ( ! is_string( $source_sha ) || ! preg_match( '/^[a-f0-9]{64}$/D', $source_sha ) )
			return new WP_Error( 'mad4b_schema_execution_source_unavailable', 'Migration source identity is unavailable.' );
		$input = array(
			'execution_resource' => array(
				'kind' => 'sql',
				'target_id' => 'database:' . $writer['server_fingerprint'],
				'payload_sha256' => hash( 'sha256', self::stable_json( array( $source_sha, $preflight['contract_sha256'], $preflight['installed_version'], $preflight['target_version'] ) ) ),
				'context_sha256' => $writer['connection_fingerprint'],
			),
			// DDL binds tables, not synthetic row keys.
			'database_table' => $tables[0],
		);
		// The existing compiler's legacy database selector is singular. Use a
		// separate compiled resource per actual table; no row-scope fabrication.
		$sets = array();
		foreach ( $tables as $table ) {
			$input['database_table'] = $table;
			$set = MAD4B_SCP_Resource_Constraint_Set::compile( 'mad4b/schema-migration', 'core', $input );
			if ( is_wp_error( $set ) ) return $set;
			$sets[$table] = $set['resource_set_sha256'];
		}
		ksort( $sets, SORT_STRING );
		return array( 'writer' => $writer, 'resource_set_sha256' => hash( 'sha256', self::stable_json( $sets ) ),
			'table_count' => count( $sets ), 'authorizing' => false );
	}

	public static function install_or_upgrade() {
		global $wpdb;
		$preflight = self::migration_preflight_status();
		if ( empty( $preflight['ready'] ) ) {
			return new WP_Error( 'mad4b_schema_migration_preflight_failed', 'MAD4B schema migration preflight failed closed.', $preflight );
		}
		$installed_version = (int) $preflight['installed_version'];
		$from_version = self::migration_origin_version( $installed_version );
		if ( self::VERSION === $installed_version && self::is_ready() ) {
			self::$physical_status_cache = null;
			$existing_physical = self::physical_integrity_status();
			if ( ! empty( $existing_physical['ready'] ) ) {
				self::$critical_ready_cache = true;
				return true;
			}
		}
		$execution_binding = self::migration_execution_binding( $preflight );
		if ( is_wp_error( $execution_binding ) ) return $execution_binding;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		$t = self::tables();
		$sql = array();

		// Keep every field and key on its own physical line. WordPress dbDelta()
		// discovers upgrade candidates line-by-line; collapsing definitions makes
		// fresh CREATE work while silently hiding later ADD COLUMN/KEY upgrades.
		$sql[] = "CREATE TABLE {$t['agents']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			public_id char(36) NOT NULL,
			slug varchar(191) NOT NULL,
			label varchar(191) NOT NULL,
			status varchar(20) NOT NULL DEFAULT 'disabled',
			wp_user_id bigint(20) unsigned NULL,
			environment varchar(32) NOT NULL DEFAULT 'unknown',
			revision bigint(20) unsigned NOT NULL DEFAULT 1,
			created_by bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY public_id (public_id),
			UNIQUE KEY slug (slug),
			KEY status (status),
			KEY wp_user_id (wp_user_id)
		) $charset;";

		$sql[] = "CREATE TABLE {$t['subjects']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			agent_id bigint(20) unsigned NOT NULL,
			subject_type varchar(64) NOT NULL,
			subject_fingerprint char(64) NOT NULL,
			label varchar(191) NOT NULL DEFAULT '',
			status varchar(20) NOT NULL DEFAULT 'enabled',
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY subject_binding (subject_type,subject_fingerprint),
			KEY agent_status (agent_id,status)
		) $charset;";

		$sql[] = "CREATE TABLE {$t['grants']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			agent_id bigint(20) unsigned NOT NULL,
			effect varchar(10) NOT NULL DEFAULT 'allow',
			server_id varchar(64) NOT NULL,
			ability_name varchar(191) NOT NULL,
			provider varchar(64) NOT NULL DEFAULT 'core',
			resource_schema_version varchar(32) NOT NULL DEFAULT 'v1',
			resource_constraints longtext NULL,
			environment varchar(32) NOT NULL DEFAULT 'all',
			created_by bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY exact_grant (agent_id,effect,server_id,ability_name,provider,environment),
			KEY agent_ability (agent_id,ability_name),
			KEY server_ability (server_id,ability_name)
		) $charset;";

		$sql[] = "CREATE TABLE {$t['approvals']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			ticket_id char(36) NOT NULL,
			ticket_class varchar(32) NOT NULL,
			agent_id bigint(20) unsigned NOT NULL,
			server_id varchar(64) NOT NULL,
			ability_name varchar(191) NOT NULL,
			provider varchar(64) NOT NULL DEFAULT 'core',
			target_fingerprint varchar(191) NOT NULL DEFAULT '',
			payload_sha256 char(64) NOT NULL,
			status varchar(20) NOT NULL DEFAULT 'pending',
			reason text NOT NULL,
			approved_by bigint(20) unsigned NOT NULL DEFAULT 0,
			approved_at datetime NULL,
			expires_at datetime NOT NULL,
			used_at datetime NULL,
			candidate_binding_contract varchar(64) NOT NULL DEFAULT '',
			candidate_sha char(40) NOT NULL DEFAULT '',
			build_fingerprint char(64) NOT NULL DEFAULT '',
			binding_environment varchar(32) NOT NULL DEFAULT '',
			binding_host varchar(191) NOT NULL DEFAULT '',
			site_uuid char(36) NOT NULL DEFAULT '',
			site_profile_revision bigint(20) unsigned NOT NULL DEFAULT 0,
			site_profile_digest char(64) NOT NULL DEFAULT '',
			bound_at datetime NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY ticket_id (ticket_id),
			KEY agent_status_expiry (agent_id,status,expires_at),
			KEY payload_status (payload_sha256,status),
			KEY decision_inbox (status,expires_at,id),
			KEY candidate_inbox (candidate_sha,build_fingerprint,status,expires_at),
			KEY site_profile_inbox (site_uuid,site_profile_revision,status,expires_at)
		) $charset;";

		$sql[] = "CREATE TABLE {$t['mutations']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			mutation_id char(36) NOT NULL,
			request_id varchar(64) NOT NULL,
			parent_mutation_id char(36) NULL,
			principal_type varchar(32) NOT NULL DEFAULT 'independent_nhi',
			agent_id bigint(20) unsigned NULL,
			subject_type varchar(64) NOT NULL DEFAULT '',
			subject_fingerprint char(64) NOT NULL DEFAULT '',
			wp_user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			server_id varchar(64) NOT NULL,
			ability_name varchar(191) NOT NULL,
			provider varchar(64) NOT NULL DEFAULT 'core',
			provider_version varchar(64) NOT NULL DEFAULT '',
			target_type varchar(64) NOT NULL DEFAULT '',
			target_id varchar(191) NOT NULL DEFAULT '',
			approval_ticket_id char(36) NULL,
			impact varchar(20) NOT NULL,
			status varchar(32) NOT NULL,
			reversible tinyint(1) NOT NULL DEFAULT 0,
			before_sha256 char(64) NOT NULL DEFAULT '',
			after_sha256 char(64) NOT NULL DEFAULT '',
			rollback_payload longtext NULL,
			rollback_payload_sha256 char(64) NOT NULL DEFAULT '',
			undo_expires_at datetime NULL,
			verification_code varchar(64) NOT NULL DEFAULT '',
			error_code varchar(64) NOT NULL DEFAULT '',
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY mutation_id (mutation_id),
			KEY agent_created (agent_id,created_at),
			KEY principal_created (principal_type,wp_user_id,created_at),
			KEY ability_created (ability_name,created_at),
			KEY status_created (status,created_at),
			KEY parent_mutation_id (parent_mutation_id),
			KEY request_id (request_id)
		) $charset;";

		$sql[] = "CREATE TABLE {$t['budgets']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			agent_id bigint(20) unsigned NOT NULL,
			budget_type varchar(32) NOT NULL,
			window_seconds int(10) unsigned NOT NULL,
			max_count int(10) unsigned NOT NULL,
			enabled tinyint(1) NOT NULL DEFAULT 1,
			updated_by bigint(20) unsigned NOT NULL DEFAULT 0,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY agent_budget (agent_id,budget_type)
		) $charset;";

		$sql[] = "CREATE TABLE {$t['budget_windows']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			agent_id bigint(20) unsigned NOT NULL,
			budget_type varchar(32) NOT NULL,
			window_start bigint(20) unsigned NOT NULL,
			window_seconds int(10) unsigned NOT NULL,
			used_count bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY agent_budget_window (agent_id,budget_type,window_start),
			KEY window_cleanup (window_start),
			KEY agent_window (agent_id,window_start)
		) $charset;";

		$sql[] = "CREATE TABLE {$t['audit_events']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			chain_name varchar(64) NOT NULL,
			sequence bigint(20) unsigned NOT NULL,
			event_id char(36) NOT NULL,
			occurred_at varchar(32) NOT NULL,
			request_id varchar(100) NOT NULL,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			ability varchar(191) NOT NULL,
			status varchar(32) NOT NULL,
			summary_json longtext NOT NULL,
			previous_hash char(64) NOT NULL,
			entry_hash char(64) NOT NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY chain_sequence (chain_name,sequence),
			UNIQUE KEY event_id (event_id),
			KEY request_id (request_id),
			KEY ability_sequence (ability,sequence),
			KEY entry_hash (entry_hash)
		) $charset;";

		$sql[] = "CREATE TABLE {$t['audit_heads']} (
			chain_name varchar(64) NOT NULL,
			sequence bigint(20) unsigned NOT NULL DEFAULT 0,
			entry_hash char(64) NOT NULL,
			legacy_anchor_sha256 char(64) NOT NULL,
			legacy_chain_valid tinyint(1) NOT NULL DEFAULT 1,
			legacy_entry_count bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (chain_name)
		) $charset;";

		$sql[] = "CREATE TABLE {$t['content_jobs']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			job_id char(36) NOT NULL,
			tenant_id varchar(191) NOT NULL DEFAULT '',
			site_uuid char(36) NOT NULL,
			brand_id varchar(191) NOT NULL,
			subject text NOT NULL,
			primary_keyword varchar(191) NOT NULL DEFAULT '',
			language varchar(32) NOT NULL,
			country varchar(32) NOT NULL,
			content_type varchar(64) NOT NULL,
			writer_profile_id varchar(191) NOT NULL DEFAULT '',
			writer_profile_version varchar(64) NOT NULL DEFAULT '',
			research_depth varchar(32) NOT NULL DEFAULT 'standard',
			automation_level varchar(32) NOT NULL DEFAULT 'autonomous',
			state varchar(32) NOT NULL,
			stage varchar(64) NOT NULL,
			target_post_type varchar(64) NOT NULL DEFAULT '',
			target_post_id bigint(20) unsigned NULL,
			desired_publish_at datetime NULL,
			current_artifact_id varchar(191) NOT NULL DEFAULT '',
			quality_status varchar(32) NOT NULL DEFAULT 'unknown',
			last_error_code varchar(64) NOT NULL DEFAULT '',
			last_error_summary varchar(500) NOT NULL DEFAULT '',
			job_revision bigint(20) unsigned NOT NULL DEFAULT 1,
			created_by_nhi char(36) NOT NULL DEFAULT '',
			created_by_user bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			completed_at datetime NULL,
			cancelled_at datetime NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY job_id (job_id),
			KEY site_lifecycle (site_uuid,state,stage),
			KEY brand_market (brand_id,language,country),
			KEY target_post_id (target_post_id),
			KEY updated_at (updated_at)
		) $charset;";

		$sql[] = "CREATE TABLE {$t['content_job_events']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			event_id char(36) NOT NULL,
			job_id char(36) NOT NULL,
			sequence bigint(20) unsigned NOT NULL,
			event_type varchar(64) NOT NULL,
			previous_state varchar(32) NOT NULL DEFAULT '',
			new_state varchar(32) NOT NULL DEFAULT '',
			previous_stage varchar(64) NOT NULL DEFAULT '',
			new_stage varchar(64) NOT NULL DEFAULT '',
			reason_code varchar(64) NOT NULL DEFAULT '',
			correlation_id varchar(100) NOT NULL DEFAULT '',
			actor_type varchar(64) NOT NULL DEFAULT '',
			actor_id varchar(191) NOT NULL DEFAULT '',
			plan_sha256 char(64) NOT NULL DEFAULT '',
			artifact_id varchar(191) NOT NULL DEFAULT '',
			provider_id varchar(64) NOT NULL DEFAULT '',
			metadata_json longtext NULL,
			previous_entry_sha256 char(64) NOT NULL DEFAULT '',
			entry_sha256 char(64) NOT NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY event_id (event_id),
			UNIQUE KEY job_sequence (job_id,sequence),
			KEY correlation_id (correlation_id),
			KEY created_at (created_at)
		) $charset;";

		$sql[] = "CREATE TABLE {$t['artifacts']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			artifact_id char(36) NOT NULL,
			site_uuid char(36) NOT NULL,
			job_id char(36) NOT NULL,
			artifact_type varchar(64) NOT NULL,
			version bigint(20) unsigned NOT NULL,
			status varchar(32) NOT NULL DEFAULT 'active',
			content_sha256 char(64) NOT NULL,
			payload_json longtext NOT NULL,
			metadata_json longtext NULL,
			producer_stage varchar(64) NOT NULL DEFAULT '',
			producer_ref varchar(191) NOT NULL DEFAULT '',
			supersedes_artifact_id char(36) NOT NULL DEFAULT '',
			created_by_actor varchar(191) NOT NULL DEFAULT '',
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY artifact_id (artifact_id),
			UNIQUE KEY job_type_version (job_id,artifact_type,version),
			KEY job_created (job_id,created_at),
			KEY site_type (site_uuid,artifact_type),
			KEY content_sha256 (content_sha256)
		) $charset;";

		$sql[] = "CREATE TABLE {$t['artifact_edges']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			edge_id char(36) NOT NULL,
			site_uuid char(36) NOT NULL,
			job_id char(36) NOT NULL,
			from_artifact_id char(36) NOT NULL,
			to_artifact_id char(36) NOT NULL,
			relation varchar(64) NOT NULL,
			invalidated tinyint(1) NOT NULL DEFAULT 0,
			reason_code varchar(64) NOT NULL DEFAULT '',
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY edge_id (edge_id),
			UNIQUE KEY artifact_relation (from_artifact_id,to_artifact_id,relation),
			KEY job_relation (job_id,relation),
			KEY to_invalidated (to_artifact_id,invalidated)
		) $charset;";

		$sql[] = "CREATE TABLE {$t['intent_relations']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			relation_id varchar(191) NOT NULL,
			site_uuid char(36) NOT NULL,
			locale varchar(32) NOT NULL,
			market varchar(64) NOT NULL,
			intent_id varchar(191) NOT NULL,
			content_id varchar(191) NOT NULL,
			role varchar(64) NOT NULL,
			confidence decimal(7,6) NOT NULL DEFAULT 0,
			evidence_json longtext NOT NULL,
			analysis_signals_json longtext NOT NULL,
			source varchar(32) NOT NULL,
			revision bigint(20) unsigned NOT NULL,
			valid_from varchar(64) NOT NULL DEFAULT '',
			valid_to varchar(64) NOT NULL DEFAULT '',
			current_relation_key char(64) NULL,
			owner_scope_key char(64) NULL,
			relation_sha256 char(64) NOT NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY relation_revision (relation_id,revision),
			UNIQUE KEY current_relation_key (current_relation_key),
			KEY owner_scope_key (owner_scope_key),
			KEY scope_lookup (site_uuid,locale,market,intent_id,valid_to),
			KEY content_lookup (site_uuid,content_id,valid_to),
			KEY relation_sha256 (relation_sha256)
		) $charset;";

		$sql[] = "CREATE TABLE {$t['work_leases']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			work_id char(36) NOT NULL,
			aggregate_type varchar(64) NOT NULL,
			aggregate_id varchar(191) NOT NULL,
			worker_id varchar(191) NOT NULL DEFAULT '',
			lease_epoch bigint(20) unsigned NOT NULL DEFAULT 0,
			expected_aggregate_revision bigint(20) unsigned NOT NULL DEFAULT 0,
			status varchar(32) NOT NULL DEFAULT 'available',
			acquired_at datetime NULL,
			heartbeat_at datetime NULL,
			expires_at datetime NULL,
			reconciliation_ref varchar(191) NOT NULL DEFAULT '',
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY work_id (work_id),
			KEY aggregate_status (aggregate_type,aggregate_id,status),
			KEY lease_expiry (status,expires_at)
		) $charset;";

		$sql[] = "CREATE TABLE {$t['idempotency']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			scope_key char(64) NOT NULL,
			idempotency_key varchar(191) NOT NULL,
			request_sha256 char(64) NOT NULL,
			claim_epoch bigint(20) unsigned NOT NULL DEFAULT 1,
			status varchar(32) NOT NULL DEFAULT 'pending',
			result_json longtext NULL,
			result_sha256 char(64) NOT NULL DEFAULT '',
			reconciliation_ref varchar(191) NOT NULL DEFAULT '',
			expires_at datetime NOT NULL,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY scope_idempotency (scope_key,idempotency_key),
			KEY expiry_status (expires_at,status)
		) $charset;";

		$sql[] = "CREATE TABLE {$t['outbox']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			outbox_id char(36) NOT NULL,
			job_id char(36) NOT NULL,
			expected_job_revision bigint(20) unsigned NOT NULL,
			provider_id varchar(64) NOT NULL,
			capability_id varchar(191) NOT NULL,
			workflow_plan_sha256 char(64) NOT NULL,
			idempotency_key varchar(191) NOT NULL,
			request_sha256 char(64) NOT NULL,
			payload_json longtext NULL,
			status varchar(32) NOT NULL DEFAULT 'pending',
			attempts int(10) unsigned NOT NULL DEFAULT 0,
			provider_execution_ref varchar(191) NOT NULL DEFAULT '',
			last_error_class varchar(64) NOT NULL DEFAULT '',
			available_at datetime NOT NULL,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY outbox_id (outbox_id),
			UNIQUE KEY provider_idempotency (provider_id,idempotency_key),
			KEY delivery_queue (status,available_at,id)
		) $charset;";

		$sql[] = "CREATE TABLE {$t['inbox']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			provider_id varchar(64) NOT NULL,
			provider_event_id varchar(191) NOT NULL,
			job_id char(36) NOT NULL DEFAULT '',
			payload_sha256 char(64) NOT NULL,
			status varchar(32) NOT NULL DEFAULT 'accepted',
			provider_execution_ref varchar(191) NOT NULL DEFAULT '',
			result_ref varchar(191) NOT NULL DEFAULT '',
			received_at datetime NOT NULL,
			processed_at datetime NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY provider_event (provider_id,provider_event_id),
			KEY job_status (job_id,status),
			KEY received_at (received_at)
		) $charset;";

		$sql[] = "CREATE TABLE {$t['operation_events']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			operation_id char(36) NOT NULL,
			operation_key varchar(191) NOT NULL,
			operation_binding_sha256 char(64) NOT NULL,
			sequence bigint(20) unsigned NOT NULL,
			event_type varchar(64) NOT NULL,
			checkpoint varchar(64) NOT NULL DEFAULT '',
			lifecycle_state varchar(32) NOT NULL,
			terminal_outcome varchar(32) NOT NULL DEFAULT '',
			safe_metadata_json longtext NOT NULL,
			previous_event_sha256 char(64) NOT NULL,
			event_sha256 char(64) NOT NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY operation_sequence (operation_id,sequence),
			UNIQUE KEY event_sha256 (event_sha256),
			KEY operation_created (operation_id,created_at),
			KEY event_created (event_type,created_at)
		) $charset;";

		$sql[] = "CREATE TABLE {$t['operation_heads']} (
			operation_id char(36) NOT NULL,
			operation_key varchar(191) NOT NULL,
			operation_binding_sha256 char(64) NOT NULL,
			latest_sequence bigint(20) unsigned NOT NULL DEFAULT 0,
			latest_event_sha256 char(64) NOT NULL,
			lifecycle_state varchar(32) NOT NULL DEFAULT 'planned',
			terminal_outcome varchar(32) NOT NULL DEFAULT '',
			heartbeat_at datetime NOT NULL,
			lock_expires_at datetime NULL,
			stale_after datetime NOT NULL,
			hard_deadline_at datetime NOT NULL,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (operation_id),
			KEY lifecycle_updated (lifecycle_state,updated_at),
			KEY operation_key (operation_key)
		) $charset;";

		$sql[] = "CREATE TABLE {$t['recovery_cases']} (
			recovery_id char(36) NOT NULL,
			operation_id char(36) NOT NULL,
			operation_binding_sha256 char(64) NOT NULL,
			journal_head_sha256 char(64) NOT NULL,
			current_state_sha256 char(64) NOT NULL,
			provider_state_digest char(64) NOT NULL,
			pipeline_settings_sha256 char(64) NOT NULL,
			policy_sha256 char(64) NOT NULL,
			environment varchar(32) NOT NULL,
			plan_sha256 char(64) NOT NULL,
			status varchar(32) NOT NULL DEFAULT 'planned',
			plan_json longtext NOT NULL,
			generated_at datetime NOT NULL,
			expires_at datetime NOT NULL,
			verified_at datetime NULL,
			closed_at datetime NULL,
			PRIMARY KEY  (recovery_id),
			UNIQUE KEY operation_plan (operation_id,plan_sha256),
			KEY operation_status (operation_id,status),
			KEY expires_at (expires_at)
		) $charset;";

		$sql[] = "CREATE TABLE {$t['metric_buckets']} (
			bucket_key varchar(191) NOT NULL,
			metric_name varchar(96) NOT NULL,
			bucket_start datetime NOT NULL,
			count_value bigint(20) unsigned NOT NULL DEFAULT 0,
			sum_value bigint(20) unsigned NOT NULL DEFAULT 0,
			min_value bigint(20) unsigned NULL,
			max_value bigint(20) unsigned NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (bucket_key),
			KEY metric_bucket (metric_name,bucket_start)
		) $charset;";

		$sql[] = "CREATE TABLE {$t['catalog_objects']} (
			object_sha256 char(64) NOT NULL,
			object_kind varchar(32) NOT NULL,
			wire_generation varchar(64) NOT NULL,
			payload_blob longblob NOT NULL,
			payload_sha256 char(64) NOT NULL,
			payload_bytes bigint(20) unsigned NOT NULL,
			expires_at datetime NOT NULL,
			retain_until datetime NOT NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (object_sha256),
			KEY kind_expiry (object_kind,expires_at),
			KEY expires_at (expires_at),
			KEY retain_until (retain_until)
		) $charset;";

		$sql[] = "CREATE TABLE {$t['catalog_generations']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			generation_id char(64) NOT NULL,
			storage_scope_sha256 char(64) NOT NULL,
			object_key_sha256 char(64) NOT NULL,
			object_sha256 char(64) NOT NULL,
			object_expires_at datetime NOT NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY generation_object_key (generation_id,object_key_sha256),
			KEY scope_generation (storage_scope_sha256,generation_id),
			KEY object_sha256 (object_sha256),
			KEY generation_expiry (generation_id,object_expires_at)
		) $charset;";

		$sql[] = "CREATE TABLE {$t['catalog_heads']} (
			storage_scope_sha256 char(64) NOT NULL,
			generation_id char(64) NOT NULL,
			directory_sha256 char(64) NOT NULL,
			fencing_token bigint(20) unsigned NOT NULL DEFAULT 0,
			previous_generation_id char(64) NOT NULL DEFAULT '',
			published_at datetime NOT NULL,
			expires_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (storage_scope_sha256),
			KEY generation_id (generation_id),
			KEY expires_at (expires_at)
		) $charset;";

		$sql[] = "CREATE TABLE {$t['network_operations']} (
			network_operation_id char(36) NOT NULL,
			origin_site_uuid char(36) NOT NULL,
			origin_blog_id bigint(20) unsigned NOT NULL,
			authority_scope_sha256 char(64) NOT NULL,
			plan_sha256 char(64) NOT NULL,
			preparation_sha256 char(64) NOT NULL,
			idempotency_key char(64) NOT NULL,
			target_set_sha256 char(64) NOT NULL DEFAULT '',
			state varchar(32) NOT NULL DEFAULT 'pending',
			paused tinyint(1) NOT NULL DEFAULT 0,
			revision bigint(20) unsigned NOT NULL DEFAULT 0,
			latest_event_sha256 char(64) NOT NULL,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (network_operation_id),
			UNIQUE KEY origin_idempotency (origin_site_uuid,idempotency_key),
			KEY state_updated (state,updated_at)
		) $charset;";

		$sql[] = "CREATE TABLE {$t['network_operation_targets']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			network_operation_id char(36) NOT NULL,
			target_blog_id bigint(20) unsigned NOT NULL,
			target_site_uuid char(36) NOT NULL,
			origin_sha256 char(64) NOT NULL,
			authority_scope_sha256 char(64) NOT NULL,
			catalog_sha256 char(64) NOT NULL,
			plan_sha256 char(64) NOT NULL,
			preparation_sha256 char(64) NOT NULL,
			approval_ticket_id char(36) NOT NULL DEFAULT '',
			context_sha256 char(64) NOT NULL,
			credential_binding_sha256 char(64) NOT NULL,
			target_binding_sha256 char(64) NOT NULL,
			idempotency_key char(64) NOT NULL,
			state varchar(32) NOT NULL DEFAULT 'pending',
			claim_epoch bigint(20) unsigned NOT NULL DEFAULT 0,
			worker_id varchar(191) NOT NULL DEFAULT '',
			claim_expires_at datetime NULL,
			evidence_ref varchar(191) NOT NULL DEFAULT '',
			receipt_sha256 char(64) NOT NULL DEFAULT '',
			receipt_binding_sha256 char(64) NOT NULL,
			last_error_code varchar(96) NOT NULL DEFAULT '',
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY operation_target (network_operation_id,target_blog_id),
			UNIQUE KEY target_idempotency (target_site_uuid,idempotency_key),
			KEY target_state (network_operation_id,state,updated_at),
			KEY claim_expiry (network_operation_id,state,claim_expires_at),
			KEY binding_sha256 (target_binding_sha256)
		) $charset;";

		$sql[] = "CREATE TABLE {$t['network_operation_events']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			network_operation_id char(36) NOT NULL,
			sequence bigint(20) unsigned NOT NULL,
			target_blog_id bigint(20) unsigned NOT NULL DEFAULT 0,
			event_type varchar(64) NOT NULL,
			state varchar(32) NOT NULL,
			evidence_ref varchar(191) NOT NULL DEFAULT '',
			safe_metadata_json longtext NOT NULL,
			previous_event_sha256 char(64) NOT NULL,
			event_sha256 char(64) NOT NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY operation_sequence (network_operation_id,sequence),
			UNIQUE KEY event_sha256 (event_sha256),
			KEY target_event (network_operation_id,target_blog_id,id)
		) $charset;";

		$sql[] = "CREATE TABLE {$t['provider_breakers']} (
			breaker_key_sha256 char(64) NOT NULL,
			provider_id varchar(64) NOT NULL,
			site_uuid char(36) NOT NULL,
			certification_generation_sha256 char(64) NOT NULL,
			state varchar(16) NOT NULL DEFAULT 'closed',
			failure_count int(10) unsigned NOT NULL DEFAULT 0,
			open_count int(10) unsigned NOT NULL DEFAULT 0,
			open_until datetime NULL,
			probe_token_sha256 char(64) NOT NULL DEFAULT '',
			probe_expires_at datetime NULL,
			revision bigint(20) unsigned NOT NULL DEFAULT 0,
			latest_event_sha256 char(64) NOT NULL,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (breaker_key_sha256),
			UNIQUE KEY provider_site_generation (provider_id,site_uuid,certification_generation_sha256),
			KEY state_open_until (state,open_until),
			KEY provider_updated (provider_id,updated_at)
		) $charset;";

		$sql[] = "CREATE TABLE {$t['provider_breaker_events']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			breaker_key_sha256 char(64) NOT NULL,
			sequence bigint(20) unsigned NOT NULL,
			event_type varchar(64) NOT NULL,
			from_state varchar(16) NOT NULL,
			to_state varchar(16) NOT NULL,
			failure_class varchar(64) NOT NULL DEFAULT '',
			safe_metadata_json longtext NOT NULL,
			previous_event_sha256 char(64) NOT NULL,
			event_sha256 char(64) NOT NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY breaker_sequence (breaker_key_sha256,sequence),
			UNIQUE KEY event_sha256 (event_sha256),
			KEY breaker_created (breaker_key_sha256,created_at)
		) $charset;";

		$dbdelta_diagnostics = array();
		foreach ( $sql as $statement ) {
			$table_name = '';
			if ( preg_match( '/^\\s*CREATE\\s+TABLE\\s+([^\\s(]+)/i', $statement, $match ) ) $table_name = trim( (string) $match[1], '`' );
			// DDL may implicitly commit. Never execute it inside an external
			// transaction or continue on a replaced/reconnected writer.
			$writer_check = MAD4B_SCP_Database_Topology::assert_same_writer( $execution_binding['writer'] );
			if ( is_wp_error( $writer_check ) ) return $writer_check;
			$no_transaction = MAD4B_SCP_Database_Transaction_Guard::assert_no_external_transaction();
			if ( is_wp_error( $no_transaction ) ) return $no_transaction;
			$wpdb->last_error = '';
			$result = dbDelta( $statement );
			$ddl_error = isset( $wpdb->last_error ) ? trim( (string) $wpdb->last_error ) : '';
			$writer_check = MAD4B_SCP_Database_Topology::assert_same_writer( $execution_binding['writer'] );
			if ( is_wp_error( $writer_check ) ) return $writer_check;
			if ( '' !== $ddl_error ) return new WP_Error( 'mad4b_schema_ddl_failed', 'Native schema statement reported a database error; forward reconciliation required.', array( 'resource_set_sha256' => $execution_binding['resource_set_sha256'], 'reconciliation_required' => true, 'blind_retry_allowed' => false ) );
			$last_error = isset( $wpdb->last_error ) ? trim( (string) $wpdb->last_error ) : '';
			$messages = array();
			foreach ( is_array( $result ) ? array_values( $result ) : array() as $message ) {
				$message = trim( (string) $message );
				if ( '' === $message ) continue;
				$messages[] = substr( $message, 0, 500 );
				if ( count( $messages ) >= 20 ) break;
			}
			$dbdelta_diagnostics[] = array(
				'table' => $table_name,
				'messages' => $messages,
				'last_error' => substr( $last_error, 0, 1000 ),
			);
		}
        // dbDelta does not reliably alter column nullability. This is an
        // additive, idempotent migration: historic agent ids are untouched.
        $mutation_table = $t['mutations'];
        $agent_column = $wpdb->get_row( "SHOW COLUMNS FROM `{$mutation_table}` LIKE 'agent_id'", ARRAY_A );
        if ( ! is_array( $agent_column ) )
            return new WP_Error( 'mad4b_principal_agent_column_missing', 'Mutation Journal agent_id column is unavailable.' );
        if ( 'YES' !== (string) $agent_column['Null'] ) {
            $writer_check = MAD4B_SCP_Database_Topology::assert_same_writer( $execution_binding['writer'] );
            if ( is_wp_error( $writer_check ) ) return $writer_check;
            $no_transaction = MAD4B_SCP_Database_Transaction_Guard::assert_no_external_transaction();
            if ( is_wp_error( $no_transaction ) ) return $no_transaction;
            if ( false === $wpdb->query( "ALTER TABLE `{$mutation_table}` MODIFY COLUMN agent_id bigint(20) unsigned NULL" ) )
                return new WP_Error( 'mad4b_principal_agent_nullable_failed', 'Mutation Journal principal migration failed before readiness was finalized.' );
            $agent_column = $wpdb->get_row( "SHOW COLUMNS FROM `{$mutation_table}` LIKE 'agent_id'", ARRAY_A );
            if ( ! is_array( $agent_column ) || 'YES' !== (string) $agent_column['Null'] )
                return new WP_Error( 'mad4b_principal_agent_nullable_unverified', 'Mutation Journal principal migration could not be verified.' );
        }
		$writer_check = MAD4B_SCP_Database_Topology::assert_same_writer( $execution_binding['writer'] );
		if ( is_wp_error( $writer_check ) ) return $writer_check;
		self::migrate_legacy_candidate_bindings();
		$writer_check = MAD4B_SCP_Database_Topology::assert_same_writer( $execution_binding['writer'] );
		if ( is_wp_error( $writer_check ) ) return $writer_check;
		$no_transaction = MAD4B_SCP_Database_Transaction_Guard::assert_no_external_transaction();
		if ( is_wp_error( $no_transaction ) ) return $no_transaction;
		self::normalize_intent_relation_indexes();
		$writer_check = MAD4B_SCP_Database_Topology::assert_same_writer( $execution_binding['writer'] );
		if ( is_wp_error( $writer_check ) ) return $writer_check;
		self::$physical_status_cache = null;
		$physical = self::physical_integrity_status();
		if ( empty( $physical['ready'] ) ) {
			return new WP_Error(
				'mad4b_governance_schema_unavailable',
				'MAD4B governance schema is incomplete after migration.',
				array(
					'migration_id' => self::MIGRATION_ID,
					'from_version' => $from_version,
					'target_version' => self::VERSION,
					'contract_sha256' => self::migration_contract_sha256(),
					'database_server_version' => method_exists( $wpdb, 'db_version' ) ? (string) $wpdb->db_version() : '',
					'charset_collate' => (string) $charset,
					'physical_integrity' => $physical,
					'dbdelta_diagnostics' => $dbdelta_diagnostics,
				)
			);
		}
		$writer_check = MAD4B_SCP_Database_Topology::assert_same_writer( $execution_binding['writer'] );
		if ( is_wp_error( $writer_check ) ) return $writer_check;
		$physical_receipt = self::migration_receipt( $from_version, $physical, false );
		if ( ! self::persist_and_verify_option( self::MIGRATION_RECEIPT_OPTION, $physical_receipt ) ) {
			return new WP_Error( 'mad4b_schema_migration_receipt_persist_failed', 'MAD4B schema migration physical-verification receipt could not be persisted exactly.', array( 'migration_id' => self::MIGRATION_ID ) );
		}

		$integrity_token = self::expected_integrity_token();
		if ( ! self::persist_and_verify_option( self::OPTION, self::VERSION )
			|| ! self::persist_and_verify_option( self::INTEGRITY_OPTION, $integrity_token ) ) {
			return new WP_Error( 'mad4b_schema_migration_readiness_persist_failed', 'MAD4B schema migration readiness markers could not be persisted exactly.', array( 'migration_id' => self::MIGRATION_ID ) );
		}

		$final_receipt = self::migration_receipt( $from_version, $physical, true );
		if ( ! self::persist_and_verify_option( self::MIGRATION_RECEIPT_OPTION, $final_receipt ) || ! self::migration_receipt_valid() ) {
			return new WP_Error( 'mad4b_schema_migration_final_receipt_failed', 'MAD4B schema migration final receipt could not be verified.', array( 'migration_id' => self::MIGRATION_ID ) );
		}
		self::$critical_ready_cache = true;
		return true;
	}

	public static function is_ready() {
		$version = (int) get_option( self::OPTION, 0 );
		$token = (string) get_option( self::INTEGRITY_OPTION, '' );
		return self::VERSION === $version
			&& '' !== $token
			&& hash_equals( self::expected_integrity_token(), $token )
			&& self::migration_receipt_valid();
	}
	public static function critical_ready() { if ( null !== self::$critical_ready_cache ) return (bool) self::$critical_ready_cache; if ( ! self::is_ready() ) { self::$critical_ready_cache = false; return false; } $status = self::physical_integrity_status(); self::$critical_ready_cache = ! empty( $status['ready'] ); return (bool) self::$critical_ready_cache; }
	public static function physical_integrity_status() {
		if ( null !== self::$physical_status_cache ) return self::$physical_status_cache;
		global $wpdb;
		$missing_tables = array();
		foreach ( self::tables() as $key => $table ) {
			$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );
			if ( $found !== $table ) $missing_tables[] = $key;
		}
		$missing_columns = array();
		$missing_durable_columns = array();
		$missing_durable_indexes = array();
		if ( empty( $missing_tables ) ) {
			$t = self::tables();
			$columns = $wpdb->get_col( "SHOW COLUMNS FROM `{$t['approvals']}`", 0 );
			$columns = is_array( $columns ) ? array_map( 'strval', $columns ) : array();
			foreach ( self::required_approval_binding_columns() as $column ) if ( ! in_array( $column, $columns, true ) ) $missing_columns[] = $column;
			foreach ( self::required_durable_columns() as $table_key => $required ) {
				$durable_columns = $wpdb->get_col( "SHOW COLUMNS FROM `{$t[ $table_key ]}`", 0 );
				$durable_columns = is_array( $durable_columns ) ? array_map( 'strval', $durable_columns ) : array();
				foreach ( $required as $column ) if ( ! in_array( $column, $durable_columns, true ) ) $missing_durable_columns[] = $table_key . '.' . $column;
			}
			foreach ( self::required_durable_indexes() as $table_key => $required ) {
				$index_rows = $wpdb->get_results( "SHOW INDEX FROM `{$t[ $table_key ]}`", ARRAY_A );
				$index_rows = is_array( $index_rows ) ? $index_rows : array();
				$index_state = array();
				foreach ( $index_rows as $row ) {
					if ( ! is_array( $row ) || empty( $row['Key_name'] ) ) continue;
					$name = (string) $row['Key_name'];
					if ( ! isset( $index_state[ $name ] ) ) $index_state[ $name ] = array( 'unique' => isset( $row['Non_unique'] ) && 0 === (int) $row['Non_unique'] );
				}
				foreach ( $required as $name => $must_be_unique ) {
					if ( ! isset( $index_state[ $name ] ) || ( $must_be_unique && empty( $index_state[ $name ]['unique'] ) ) ) $missing_durable_indexes[] = $table_key . '.' . $name;
				}
			}
		}
		self::$physical_status_cache = array(
			'contract' => 'mad4b.schema-integrity.v4',
			'expected_version' => self::VERSION,
			'missing_tables' => $missing_tables,
			'missing_approval_columns' => $missing_columns,
			'missing_durable_columns' => $missing_durable_columns,
			'missing_durable_indexes' => $missing_durable_indexes,
			'ready' => empty( $missing_tables ) && empty( $missing_columns ) && empty( $missing_durable_columns ) && empty( $missing_durable_indexes ),
		);
		return self::$physical_status_cache;
	}
	public static function status( $deep = false ) {
		$status = array(
			'expected_version' => self::VERSION,
			'installed_version' => (int) get_option( self::OPTION, 0 ),
			'ready' => self::is_ready(),
			'integrity_token_valid' => self::is_ready(),
			'tables' => self::tables(),
			'migration' => array(
				'contract' => self::migration_contract(),
				'contract_sha256' => self::migration_contract_sha256(),
				'preflight' => self::migration_preflight_status(),
				'receipt' => get_option( self::MIGRATION_RECEIPT_OPTION, array() ),
				'receipt_valid' => self::migration_receipt_valid(),
			),
		);
		if ( $deep ) $status['physical_integrity'] = self::physical_integrity_status();
		return $status;
	}
	private static function expected_integrity_token() {
		$durable = array();
		foreach ( self::required_durable_columns() as $table => $columns ) foreach ( $columns as $column ) $durable[] = $table . '.' . $column;
		$indexes = array();
		foreach ( self::required_durable_indexes() as $table => $required ) foreach ( $required as $name => $unique ) $indexes[] = $table . '.' . $name . ':' . ( $unique ? 'unique' : 'index' );
		return hash( 'sha256', 'mad4b-schema-v14|' . implode( '|', array_keys( self::tables() ) ) . '|' . implode( '|', self::required_approval_binding_columns() ) . '|' . implode( '|', $durable ) . '|' . implode( '|', $indexes ) );
	}
	private static function required_approval_binding_columns() { return array( 'candidate_binding_contract', 'candidate_sha', 'build_fingerprint', 'binding_environment', 'binding_host', 'site_uuid', 'site_profile_revision', 'site_profile_digest', 'bound_at' ); }
	private static function required_durable_columns() {
		return array(
			'mutations' => array( 'mutation_id', 'principal_type', 'agent_id', 'wp_user_id', 'subject_fingerprint', 'created_at' ),
			'content_jobs' => array( 'job_id', 'site_uuid', 'state', 'stage', 'current_artifact_id', 'job_revision', 'updated_at' ),
			'content_job_events' => array( 'event_id', 'job_id', 'sequence', 'event_type', 'plan_sha256', 'artifact_id', 'entry_sha256', 'created_at' ),
			'artifacts' => array( 'artifact_id', 'site_uuid', 'job_id', 'artifact_type', 'version', 'status', 'content_sha256', 'payload_json', 'producer_stage', 'supersedes_artifact_id', 'created_at' ),
			'artifact_edges' => array( 'edge_id', 'site_uuid', 'job_id', 'from_artifact_id', 'to_artifact_id', 'relation', 'invalidated', 'reason_code', 'created_at' ),
			'intent_relations' => array( 'relation_id', 'site_uuid', 'locale', 'market', 'intent_id', 'content_id', 'role', 'confidence', 'evidence_json', 'analysis_signals_json', 'source', 'revision', 'valid_from', 'valid_to', 'current_relation_key', 'owner_scope_key', 'relation_sha256', 'created_at' ),
			'work_leases' => array( 'work_id', 'aggregate_type', 'aggregate_id', 'worker_id', 'lease_epoch', 'expected_aggregate_revision', 'status', 'heartbeat_at', 'expires_at', 'reconciliation_ref' ),
			'idempotency' => array( 'scope_key', 'idempotency_key', 'request_sha256', 'claim_epoch', 'status', 'result_sha256', 'reconciliation_ref', 'expires_at' ),
			'outbox' => array( 'outbox_id', 'job_id', 'expected_job_revision', 'provider_id', 'capability_id', 'workflow_plan_sha256', 'idempotency_key', 'request_sha256', 'status', 'attempts', 'available_at' ),
			'inbox' => array( 'provider_id', 'provider_event_id', 'job_id', 'payload_sha256', 'status', 'provider_execution_ref', 'result_ref', 'received_at' ),
			'operation_events' => array( 'operation_id', 'operation_key', 'operation_binding_sha256', 'sequence', 'event_type', 'checkpoint', 'lifecycle_state', 'terminal_outcome', 'safe_metadata_json', 'previous_event_sha256', 'event_sha256', 'created_at' ),
			'operation_heads' => array( 'operation_id', 'operation_key', 'operation_binding_sha256', 'latest_sequence', 'latest_event_sha256', 'lifecycle_state', 'terminal_outcome', 'heartbeat_at', 'lock_expires_at', 'stale_after', 'hard_deadline_at', 'updated_at' ),
			'recovery_cases' => array( 'recovery_id', 'operation_id', 'operation_binding_sha256', 'journal_head_sha256', 'current_state_sha256', 'provider_state_digest', 'pipeline_settings_sha256', 'policy_sha256', 'environment', 'plan_sha256', 'status', 'plan_json', 'generated_at', 'expires_at' ),
			'metric_buckets' => array( 'bucket_key', 'metric_name', 'bucket_start', 'count_value', 'sum_value', 'updated_at' ),
			'catalog_objects' => array( 'object_sha256', 'object_kind', 'wire_generation', 'payload_blob', 'payload_sha256', 'payload_bytes', 'expires_at', 'retain_until', 'created_at' ),
			'catalog_generations' => array( 'id', 'generation_id', 'storage_scope_sha256', 'object_key_sha256', 'object_sha256', 'object_expires_at', 'created_at' ),
			'catalog_heads' => array( 'storage_scope_sha256', 'generation_id', 'directory_sha256', 'fencing_token', 'previous_generation_id', 'published_at', 'expires_at', 'updated_at' ),
			'network_operations' => array( 'network_operation_id', 'origin_site_uuid', 'origin_blog_id', 'authority_scope_sha256', 'plan_sha256', 'preparation_sha256', 'idempotency_key', 'target_set_sha256', 'state', 'paused', 'revision', 'latest_event_sha256', 'created_at', 'updated_at' ),
			'network_operation_targets' => array( 'id', 'network_operation_id', 'target_blog_id', 'target_site_uuid', 'origin_sha256', 'authority_scope_sha256', 'catalog_sha256', 'plan_sha256', 'preparation_sha256', 'approval_ticket_id', 'context_sha256', 'credential_binding_sha256', 'target_binding_sha256', 'idempotency_key', 'state', 'claim_epoch', 'worker_id', 'claim_expires_at', 'evidence_ref', 'receipt_sha256', 'receipt_binding_sha256', 'last_error_code', 'created_at', 'updated_at' ),
			'network_operation_events' => array( 'id', 'network_operation_id', 'sequence', 'target_blog_id', 'event_type', 'state', 'evidence_ref', 'safe_metadata_json', 'previous_event_sha256', 'event_sha256', 'created_at' ),
			'provider_breakers' => array( 'breaker_key_sha256', 'provider_id', 'site_uuid', 'certification_generation_sha256', 'state', 'failure_count', 'open_count', 'open_until', 'probe_token_sha256', 'probe_expires_at', 'revision', 'latest_event_sha256', 'created_at', 'updated_at' ),
			'provider_breaker_events' => array( 'id', 'breaker_key_sha256', 'sequence', 'event_type', 'from_state', 'to_state', 'failure_class', 'safe_metadata_json', 'previous_event_sha256', 'event_sha256', 'created_at' ),
		);
	}
	private static function required_durable_indexes() {
		return array(
			'mutations' => array( 'mutation_id' => true, 'principal_created' => false ),
			'content_jobs' => array( 'job_id' => true ),
			'content_job_events' => array( 'event_id' => true, 'job_sequence' => true ),
			'artifacts' => array( 'artifact_id' => true, 'job_type_version' => true ),
			'artifact_edges' => array( 'edge_id' => true, 'artifact_relation' => true ),
			'intent_relations' => array( 'relation_revision' => true, 'current_relation_key' => true, 'owner_scope_key' => false ),
			'work_leases' => array( 'work_id' => true ),
			'idempotency' => array( 'scope_idempotency' => true ),
			'outbox' => array( 'outbox_id' => true, 'provider_idempotency' => true ),
			'inbox' => array( 'provider_event' => true ),
			'operation_events' => array( 'operation_sequence' => true, 'event_sha256' => true ),
			'operation_heads' => array(),
			'recovery_cases' => array( 'operation_plan' => true ),
			'metric_buckets' => array(),
			'catalog_objects' => array( 'kind_expiry' => false, 'expires_at' => false, 'retain_until' => false ),
			'catalog_generations' => array( 'generation_object_key' => true, 'scope_generation' => false, 'object_sha256' => false, 'generation_expiry' => false ),
			'catalog_heads' => array( 'generation_id' => false, 'expires_at' => false ),
			'network_operations' => array( 'origin_idempotency' => true, 'state_updated' => false ),
			'network_operation_targets' => array( 'operation_target' => true, 'target_idempotency' => true, 'target_state' => false, 'claim_expiry' => false, 'binding_sha256' => false ),
			'network_operation_events' => array( 'operation_sequence' => true, 'event_sha256' => true, 'target_event' => false ),
			'provider_breakers' => array( 'provider_site_generation' => true, 'state_open_until' => false, 'provider_updated' => false ),
			'provider_breaker_events' => array( 'breaker_sequence' => true, 'event_sha256' => true, 'breaker_created' => false ),
		);
	}

	private static function normalize_intent_relation_indexes() {
		global $wpdb;
		$t = self::tables();
		$table = isset( $t['intent_relations'] ) ? (string) $t['intent_relations'] : '';
		if ( '' === $table ) return;
		$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );
		if ( $found !== $table ) return;
		$rows = $wpdb->get_results( "SHOW INDEX FROM `{$table}`", ARRAY_A );
		$legacy_unique = false;
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			if ( ! is_array( $row ) ) continue;
			if ( 'current_owner_scope' === (string) ( $row['Key_name'] ?? '' ) ) {
				$legacy_unique = true;
				break;
			}
		}
		if ( $legacy_unique ) {
			$result = $wpdb->query( "ALTER TABLE `{$table}` DROP INDEX `current_owner_scope`" );
			if ( false === $result ) {
				throw new RuntimeException( 'intent_relation_legacy_owner_index_drop_failed:' . (string) $wpdb->last_error );
			}
		}
	}

	private static function migrate_legacy_candidate_bindings() {
		global $wpdb; $legacy = get_option( self::LEGACY_BINDINGS_OPTION, array() ); if ( ! is_array( $legacy ) || empty( $legacy ) ) return; $t = self::tables();
		foreach ( array_slice( $legacy, -100, 100, true ) as $ticket_id => $binding ) {
			if ( ! is_array( $binding ) || ! preg_match( '/^[a-f0-9-]{36}$/', (string) $ticket_id ) ) continue;
			$sha = isset( $binding['candidate_sha'] ) ? strtolower( trim( (string) $binding['candidate_sha'] ) ) : ''; $build = isset( $binding['build_fingerprint'] ) ? strtolower( trim( (string) $binding['build_fingerprint'] ) ) : ''; $payload = isset( $binding['payload_sha256'] ) ? strtolower( trim( (string) $binding['payload_sha256'] ) ) : '';
			if ( ! preg_match( '/^[a-f0-9]{40}$/', $sha ) || ! preg_match( '/^[a-f0-9]{64}$/', $build ) || ! preg_match( '/^[a-f0-9]{64}$/', $payload ) ) continue; $bound_at = ! empty( $binding['bound_at'] ) ? strtotime( (string) $binding['bound_at'] ) : false;
			$wpdb->query( $wpdb->prepare( "UPDATE {$t['approvals']} SET candidate_binding_contract=%s,candidate_sha=%s,build_fingerprint=%s,binding_environment=%s,binding_host=%s,bound_at=%s WHERE ticket_id=%s AND payload_sha256=%s AND candidate_binding_contract=''", isset( $binding['contract'] ) ? (string) $binding['contract'] : 'mad4b.approval-candidate-binding.v1', $sha, $build, isset( $binding['environment'] ) ? sanitize_key( (string) $binding['environment'] ) : '', isset( $binding['host'] ) ? strtolower( rtrim( (string) $binding['host'], '.' ) ) : '', false === $bound_at ? gmdate( 'Y-m-d H:i:s' ) : gmdate( 'Y-m-d H:i:s', $bound_at ), (string) $ticket_id, $payload ) );
		}
	}
}
