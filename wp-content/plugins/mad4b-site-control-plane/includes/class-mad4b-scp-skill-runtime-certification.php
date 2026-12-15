<?php

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Automatic local runtime certification for the enrolled Skill lifecycle.
 *
 * This certifies only facts WordPress can prove locally. It deliberately does
 * not claim that a remote ChatGPT client has installed/refreshed a portable
 * Plugin snapshot, because that is outside the WordPress trust boundary.
 */
final class MAD4B_SCP_Skill_Runtime_Certification {
	const CONTRACT = 'mad4b.skill-runtime-certification.v2';
	const OPTION = 'mad4b_scp_skill_runtime_certification_v1';

	private static $observing = false;

	public static function boot() {
		// One automatic observation at the canonical Abilities lifecycle is enough.
		// Older builds also observed mcp_adapter_init and every admin_init, causing
		// redundant registry/provider/snapshot work on ordinary wp-admin requests.
		// Explicit Ability execution can call observe() when fresh evidence is wanted.
		add_action( 'wp_abilities_api_init', array( __CLASS__, 'observe' ), 99 );
	}

	public static function observe( $force_explicit = false ) {
		$mad4b_phase_span = class_exists( 'MAD4B_SCP_Runtime_Phase_Diagnostics', false ) ? MAD4B_SCP_Runtime_Phase_Diagnostics::span_begin( 'skill_certification' ) : null;
		try {
		if ( self::$observing ) return self::persisted_status();
		$force_explicit = true === $force_explicit;
		// MCP initialize/tools-list/call are latency-sensitive execution paths.
		// Certification evaluation performs registry/provider/filesystem snapshot
		// inspection and must never run merely because the Abilities registry was
		// initialized for a transport request. Persisted evidence remains readable.
		// A bounded reconciliation operation may explicitly force one fresh
		// certification after it has just changed managed Skill bytes; that path is
		// intentional work, not incidental protocol initialization.
		if ( ! $force_explicit
			&& class_exists( 'MAD4B_SCP_MCP_Request_Scope', false )
			&& method_exists( 'MAD4B_SCP_MCP_Request_Scope', 'current_request_is_protocol_hotpath' )
			&& MAD4B_SCP_MCP_Request_Scope::current_request_is_protocol_hotpath() ) {
			return self::persisted_status();
		}
		self::$observing = true;
		$result = self::evaluate();
		self::$observing = false;

		if ( ! is_array( $result ) ) return self::persisted_status();
		$previous = get_option( self::OPTION, array() );
		$previous_digest = is_array( $previous ) && isset( $previous['evidence_digest'] ) ? (string) $previous['evidence_digest'] : '';
		$current_digest = isset( $result['evidence_digest'] ) ? (string) $result['evidence_digest'] : '';
		if ( '' !== $current_digest && hash_equals( $previous_digest, $current_digest ) ) return $previous;

		$audit_status = class_exists( 'MAD4B_SCP_Audit' ) ? MAD4B_SCP_Audit::storage_status() : array( 'ready' => false );
		if ( empty( $audit_status['ready'] ) ) {
			$result['ready'] = false;
			$result['blockers'][] = 'audit_unavailable';
			$result['blockers'] = array_values( array_unique( $result['blockers'] ) );
			$result['persistence'] = 'not_recorded';
			return $result;
		}

		$audit = MAD4B_SCP_Audit::record(
			'mad4b/skill-runtime-certification',
			array(
				'ready' => ! empty( $result['ready'] ),
				'evidence_digest' => $current_digest,
				'snapshot_identity_token' => isset( $result['snapshot_identity_token'] ) ? $result['snapshot_identity_token'] : '',
				'blockers' => isset( $result['blockers'] ) ? $result['blockers'] : array(),
				'local_runtime_only' => true,
			),
			! empty( $result['ready'] ) ? 'ok' : 'blocked'
		);
		if ( is_wp_error( $audit ) ) {
			$result['ready'] = false;
			$result['blockers'][] = 'audit_commit_failed';
			$result['blockers'] = array_values( array_unique( $result['blockers'] ) );
			$result['persistence'] = 'rolled_back';
			return $result;
		}

		$result['persistence'] = 'recorded';
		update_option( self::OPTION, $result, false );
		return $result;
		} finally {
			if ( null !== $mad4b_phase_span ) MAD4B_SCP_Runtime_Phase_Diagnostics::span_end( $mad4b_phase_span );
		}
	}

	/**
	 * Current local truth for read-only callers such as Live Acceptance.
	 * This path deliberately performs no audit or option write. Persisted evidence
	 * remains available separately through persisted_status().
	 */
	public static function current_status() {
		if ( self::$observing ) return self::persisted_status();
		$result = self::evaluate();
		if ( ! is_array( $result ) ) return self::persisted_status();
		$result['persistence'] = 'read_only_live_inspection';
		$result['repair_guidance'] = self::repair_guidance( $result, self::persisted_status() );
		return $result;
	}

	/** Separate local file repair from renewal of historical build-bound evidence. */
	public static function repair_guidance( array $live, array $persisted ) {
		$live_ready = true === ( $live['ready'] ?? false )
			&& 'read_only_live_inspection' === ( $live['persistence'] ?? '' )
			&& true === ( $live['checks']['build_provenance_identity_ready'] ?? false );
		// Only a fresh inspection with a matching failed file/provider check
		// can request repair. Build, App, editor and historical certificate
		// problems are not evidence that managed Skill files need rewriting.
		$checks = is_array( $live['checks'] ?? null ) ? $live['checks'] : array();
		$blockers = is_array( $live['blockers'] ?? null ) ? $live['blockers'] : array();
		$files_observed = 'read_only_live_inspection' === ( $live['persistence'] ?? null )
			&& is_bool( $checks['seed_pack_ready'] ?? null )
			&& is_bool( $checks['provider_reconciliation_ready'] ?? null );
		$files_need_repair = $files_observed && false === ( $live['ready'] ?? null ) && (
			( false === $checks['seed_pack_ready'] && in_array( 'seed_pack_not_ready', $blockers, true ) )
			|| ( false === $checks['provider_reconciliation_ready'] && in_array( 'provider_reconciliation_not_ready', $blockers, true ) )
		);
		$files_current = $files_observed && true === $checks['seed_pack_ready']
			&& true === $checks['provider_reconciliation_ready']
			&& ! in_array( 'seed_pack_not_ready', $blockers, true )
			&& ! in_array( 'provider_reconciliation_not_ready', $blockers, true );
		return array(
			'contract' => 'mad4b.skill-runtime-repair-guidance.v1',
			'next_action' => $live_ready ? ( true === ( $persisted['build_identity_current'] ?? false ) ? 'none' : 'record_current_build_certification' ) : ( $files_need_repair ? 'inspect_managed_skill_drift_before_reconcile' : 'inspect_current_runtime_certification' ),
			'local_runtime_ready' => $live_ready,
			'skills_reconcile_required' => $files_need_repair ? true : ( $live_ready || $files_current ? false : null ),
			'historical_certificate_proves_current_runtime_failure' => false,
			'certification_persistence_requires_governed_lifecycle' => true,
			'execution_allowed_by_guidance' => false, 'mutation_performed' => false,
		);
	}

	public static function status() {
		return self::current_status();
	}

	public static function persisted_status() {
		$stored = get_option( self::OPTION, array() );
		if ( is_array( $stored ) && isset( $stored['contract'] ) && self::CONTRACT === $stored['contract'] ) {
			return self::project_persisted_freshness( $stored );
		}
		return array(
			'contract' => self::CONTRACT,
			'ready' => false,
			'state' => 'pending',
			'blockers' => array( 'runtime_certification_not_observed' ),
			'snapshot_identity_token' => '',
			'local_runtime_only' => true,
			'external_client_snapshot_verified' => false,
			'historical_evidence_only' => true,
			'build_identity_current' => false,
			'stale_reasons' => array( 'runtime_certification_not_observed' ),
			'persistence' => 'historical_evidence_only',
			'external_client_action' => 'ChatGPT/Codex must install or refresh the published snapshot outside WordPress, then compare the package MAD4B-SNAPSHOT-ID.txt token with snapshot_identity_token.',
		);
	}

	private static function project_persisted_freshness( array $stored ) {
		$current = class_exists( 'MAD4B_SCP_Live_Acceptance_Observer' )
			&& method_exists( 'MAD4B_SCP_Live_Acceptance_Observer', 'build_provenance_identity_status' )
			? MAD4B_SCP_Live_Acceptance_Observer::build_provenance_identity_status()
			: array();

		$stale_reasons = array();
		// A certificate from a prior ZIP may look live-ready but cannot be
		// admitted as current-build evidence until its persisted seal matches
		// the entrypoint's already-computed provenance-file digest.
		$current_boot_digest = defined( 'MAD4B_SCP_BOOT_PROVENANCE_SHA256' )
			? strtolower( (string) MAD4B_SCP_BOOT_PROVENANCE_SHA256 ) : '';
		if ( 1 === preg_match( '/^[a-f0-9]{64}$/D', $current_boot_digest ) ) {
			$stored_boot_digest = isset( $stored['boot_provenance_sha256'] ) && is_string( $stored['boot_provenance_sha256'] )
				? strtolower( trim( $stored['boot_provenance_sha256'] ) ) : '';
			if ( 1 !== preg_match( '/^[a-f0-9]{64}$/D', $stored_boot_digest )
				|| ! hash_equals( $current_boot_digest, $stored_boot_digest ) ) $stale_reasons[] = 'boot_provenance_sha256_mismatch';
		}
		if ( empty( $current['identity_ready'] ) ) {
			$stale_reasons[] = 'current_build_identity_unavailable';
		} else {
			foreach ( array( 'source_commit_sha', 'build_fingerprint', 'package_manifest_digest', 'artifact_identity' ) as $key ) {
				$persisted = isset( $stored[ $key ] ) ? trim( (string) $stored[ $key ] ) : '';
				$observed = isset( $current[ $key ] ) ? trim( (string) $current[ $key ] ) : '';
				if ( '' === $persisted || '' === $observed || ! hash_equals( $observed, $persisted ) ) {
					$stale_reasons[] = $key . '_mismatch';
				}
			}
		}

		// Preserve the immutable outcome that was actually certified. Freshness is
		// a separate current-build question; downgrading current ready must not erase
		// the historical result that produced the persisted evidence.
		$stored['historical_ready'] = array_key_exists( 'historical_ready', $stored )
			? ! empty( $stored['historical_ready'] )
			: ! empty( $stored['ready'] );
		$stored['historical_evidence_only'] = true;
		$stored['build_identity_current'] = empty( $stale_reasons );
		$stored['stale_reasons'] = array_values( array_unique( $stale_reasons ) );
		$stored['persistence'] = 'historical_evidence_only';

		if ( ! empty( $stale_reasons ) ) {
			$stored['ready'] = false;
			$stored['state'] = 'persisted_build_identity_stale';
			$blockers = isset( $stored['blockers'] ) && is_array( $stored['blockers'] ) ? $stored['blockers'] : array();
			$blockers[] = 'persisted_build_identity_stale';
			$stored['blockers'] = array_values( array_unique( $blockers ) );
		}

		return $stored;
	}

	/**
	 * Independent states without weakening legacy full certification.
	 * Production catalogs can be read while the authoring editor stays off.
	 * No Skill readiness claim authorizes execution or new write grants.
	 */
	public static function capability_readiness( array $checks ) {
		$required = array(
			'site_profile_enrolled', 'skills_feature_enabled', 'storage_initialized',
			'storage_writable', 'seed_pack_ready', 'provider_reconciliation_ready',
			'provider_mutation_absent', 'provider_skill_delete_absent',
			'base_skills_enabled', 'read_abilities_registered',
			'skill_write_abilities_absent', 'snapshot_has_enabled_skills',
			'snapshot_identity_ready', 'snapshot_identity_skill_count_matches',
		);
		$catalog_blockers = array();
		foreach ( $required as $key ) if ( true !== ( $checks[ $key ] ?? null ) ) $catalog_blockers[] = $key;
		$catalog = empty( $catalog_blockers );
		// Build provenance belongs to external release qualification, not
		// the already inspected, company-local read-only catalog.
		$build_ready = true === ( $checks['build_provenance_identity_ready'] ?? null );
		$app = $catalog && $build_ready && true === ( $checks['profile_app_mapping_bound'] ?? null );
		$author = $app && true === ( $checks['editor_enabled'] ?? null ) && true === ( $checks['scripts_disabled'] ?? null );
		return array(
			'contract' => 'mad4b.skill-capability-readiness.v1',
			'catalog_read_ready' => $catalog,
			// Local company tasks require a healthy read catalog, not a
			// ChatGPT App registration or Production skill authoring access.
			'local_operations_ready' => $catalog,
			'external_app_required_for_local_operations' => false,
			'build_provenance_required_for_local_catalog' => false,
			'build_provenance_identity_ready' => $build_ready,
			'external_app_projection_ready' => $app,
			'authoring_ready' => $author,
			'editor_disabled_by_policy' => empty( $checks['editor_enabled'] ),
			'catalog_blockers' => $catalog_blockers,
			'external_app_blockers' => $catalog && ! $app ? array_values( array_filter( array(
				! $build_ready ? 'build_provenance_identity_unavailable' : '',
				true !== ( $checks['profile_app_mapping_bound'] ?? null ) ? 'profile_app_mapping_mismatch' : '',
			) ) ) : array(),
			'authoring_blockers' => $app && ! $author ? array_values( array_filter( array(
				empty( $checks['editor_enabled'] ) ? 'skill_editor_disabled' : '',
				empty( $checks['scripts_disabled'] ) ? 'scripts_editor_enabled' : '',
			) ) ) : array(),
			'execution_authority_granted' => false,
			'mutation_performed' => false,
		);
	}

	private static function evaluate() {
		$environment = class_exists( 'MAD4B_SCP_Environment' ) ? MAD4B_SCP_Environment::effective() : ( function_exists( 'wp_get_environment_type' ) ? sanitize_key( (string) wp_get_environment_type() ) : 'unknown' );
		$blockers = array();
		$checks = array();

		$checks['site_profile_enrolled'] = class_exists( 'MAD4B_SCP_Site_Profile' ) && MAD4B_SCP_Site_Profile::origin_enrolled();
		$checks['skills_feature_enabled'] = $checks['site_profile_enrolled'] && MAD4B_SCP_Site_Profile::skills_enabled();
		if ( ! $checks['site_profile_enrolled'] ) $blockers[] = 'site_profile_not_enrolled';
		if ( $checks['site_profile_enrolled'] && ! $checks['skills_feature_enabled'] ) $blockers[] = 'site_profile_skills_disabled';

		$autoconfig = class_exists( 'MAD4B_SCP_Skill_Autoconfig' ) ? MAD4B_SCP_Skill_Autoconfig::status() : array();
		$checks['editor_enabled'] = class_exists( 'MAD4B_SCP_Skill_Registry' ) && MAD4B_SCP_Skill_Registry::editor_enabled();
		if ( ! $checks['editor_enabled'] ) $blockers[] = 'skill_editor_disabled';
		$checks['scripts_disabled'] = class_exists( 'MAD4B_SCP_Skill_Registry' ) && ! MAD4B_SCP_Skill_Registry::scripts_enabled();
		if ( ! $checks['scripts_disabled'] ) $blockers[] = 'scripts_editor_enabled';

		$registry = class_exists( 'MAD4B_SCP_Skill_Registry' ) ? MAD4B_SCP_Skill_Registry::status() : array();
		$checks['storage_initialized'] = ! empty( $registry['storage_initialized'] );
		$checks['storage_writable'] = ! empty( $registry['storage_writable'] );
		if ( ! $checks['storage_initialized'] ) $blockers[] = 'skill_storage_uninitialized';
		if ( ! $checks['storage_writable'] ) $blockers[] = 'skill_storage_not_writable';

		$expected_app = class_exists( 'MAD4B_SCP_Site_Profile' ) ? MAD4B_SCP_Site_Profile::chatgpt_app_id() : '';
		$current_app = class_exists( 'MAD4B_SCP_Skill_Registry' ) ? MAD4B_SCP_Skill_Registry::openai_app_id() : '';
		$checks['profile_app_mapping_bound'] = '' !== $expected_app && '' !== $current_app && hash_equals( $expected_app, $current_app );
		if ( ! $checks['profile_app_mapping_bound'] ) $blockers[] = 'profile_app_mapping_mismatch';

		$seed = class_exists( 'MAD4B_SCP_Skill_Seeder' ) && method_exists( 'MAD4B_SCP_Skill_Seeder', 'inspect' ) ? MAD4B_SCP_Skill_Seeder::inspect() : array();
		$checks['seed_pack_ready'] = ! empty( $seed['ready'] ) && isset( $seed['state'] ) && 'ready' === $seed['state'];
		if ( ! $checks['seed_pack_ready'] ) $blockers[] = 'seed_pack_not_ready';

		$provider = class_exists( 'MAD4B_SCP_Skill_Provider_Discovery' ) && method_exists( 'MAD4B_SCP_Skill_Provider_Discovery', 'inspect' ) ? MAD4B_SCP_Skill_Provider_Discovery::inspect() : array();
		$checks['provider_reconciliation_ready'] = ! empty( $provider['ready'] ) && isset( $provider['state'] ) && 'ready' === $provider['state'];
		$checks['provider_mutation_absent'] = empty( $provider['provider_plugin_mutation'] );
		$checks['provider_skill_delete_absent'] = empty( $provider['deletes_skills'] );
		if ( ! $checks['provider_reconciliation_ready'] ) $blockers[] = 'provider_reconciliation_not_ready';
		if ( ! $checks['provider_mutation_absent'] ) $blockers[] = 'provider_plugin_mutation_detected';
		if ( ! $checks['provider_skill_delete_absent'] ) $blockers[] = 'provider_skill_delete_detected';

		$base_skills = array(
			array( 'site', '_site', 'wordpress-site-diagnostics' ),
			array( 'connection', 'mad4b-chatgpt', 'wordpress-connection-diagnostics' ),
			array( 'workflow', 'archive-audit', 'wordpress-archive-audit' ),
			array( 'workflow', 'change-safety', 'wordpress-change-safety' ),
		);
		$missing_base = array();
		foreach ( $base_skills as $identity ) {
			$skill = MAD4B_SCP_Skill_Registry::get_skill( $identity[0], $identity[1], $identity[2] );
			if ( is_wp_error( $skill ) || empty( $skill['enabled'] ) ) $missing_base[] = implode( ':', $identity );
		}
		$checks['base_skills_enabled'] = empty( $missing_base );
		if ( ! $checks['base_skills_enabled'] ) $blockers[] = 'base_skills_missing_or_disabled';

		$required_read = array(
			'mad4b/skills-list',
			'mad4b/skill-get',
			'mad4b/skills-export-status',
			'mad4b/skills-runtime-certification',
		);
		$missing_abilities = array();
		if ( ! function_exists( 'wp_has_ability' ) ) {
			$missing_abilities = $required_read;
		} else {
			foreach ( $required_read as $ability ) if ( ! wp_has_ability( $ability ) ) $missing_abilities[] = $ability;
		}
		$checks['read_abilities_registered'] = empty( $missing_abilities );
		if ( ! $checks['read_abilities_registered'] ) $blockers[] = 'skills_read_abilities_incomplete';

		$forbidden = array( 'mad4b/skill-create', 'mad4b/skill-update', 'mad4b/skill-delete', 'mad4b/skill-write' );
		$write_leaks = array();
		if ( function_exists( 'wp_has_ability' ) ) foreach ( $forbidden as $ability ) if ( wp_has_ability( $ability ) ) $write_leaks[] = $ability;
		$checks['skill_write_abilities_absent'] = empty( $write_leaks );
		if ( ! $checks['skill_write_abilities_absent'] ) $blockers[] = 'skill_write_ability_leak';

		$snapshot = class_exists( 'MAD4B_SCP_Skill_Registry' ) ? MAD4B_SCP_Skill_Registry::portable_snapshot() : array();
		$checks['snapshot_has_enabled_skills'] = isset( $snapshot['skill_count'] ) && (int) $snapshot['skill_count'] >= count( $base_skills );
		if ( ! $checks['snapshot_has_enabled_skills'] ) $blockers[] = 'portable_snapshot_empty';

		$snapshot_identity = class_exists( 'MAD4B_SCP_Skill_Snapshot_Identity' ) ? MAD4B_SCP_Skill_Snapshot_Identity::build() : array();
		$checks['snapshot_identity_ready'] = ! empty( $snapshot_identity['ready'] ) && ! empty( $snapshot_identity['snapshot_digest'] ) && ! empty( $snapshot_identity['identity_token'] );
		if ( ! $checks['snapshot_identity_ready'] ) $blockers[] = 'snapshot_identity_unavailable';
		$checks['snapshot_identity_skill_count_matches'] = $checks['snapshot_identity_ready']
			&& isset( $snapshot_identity['skill_count'], $snapshot['skill_count'] )
			&& (int) $snapshot_identity['skill_count'] === (int) $snapshot['skill_count'];
		if ( ! $checks['snapshot_identity_skill_count_matches'] ) $blockers[] = 'snapshot_identity_count_mismatch';

		$identity_token = isset( $snapshot_identity['identity_token'] ) ? (string) $snapshot_identity['identity_token'] : '';
		$build_identity = class_exists( 'MAD4B_SCP_Live_Acceptance_Observer' ) && method_exists( 'MAD4B_SCP_Live_Acceptance_Observer', 'build_provenance_identity_status' )
			? MAD4B_SCP_Live_Acceptance_Observer::build_provenance_identity_status()
			: array();
		$source_commit_sha = isset( $build_identity['source_commit_sha'] ) ? strtolower( (string) $build_identity['source_commit_sha'] ) : '';
		$build_fingerprint = isset( $build_identity['build_fingerprint'] ) ? strtolower( (string) $build_identity['build_fingerprint'] ) : '';
		$package_manifest_digest = isset( $build_identity['package_manifest_digest'] ) ? strtolower( (string) $build_identity['package_manifest_digest'] ) : '';
		$artifact_identity = isset( $build_identity['artifact_identity'] ) ? trim( (string) $build_identity['artifact_identity'] ) : '';
		// Cheap persisted same-build drift marker for Runtime Convergence. The
		// bootstrap already hashed the provenance file once for this request.
		$boot_provenance_sha256 = defined( 'MAD4B_SCP_BOOT_PROVENANCE_SHA256' ) ? strtolower( (string) MAD4B_SCP_BOOT_PROVENANCE_SHA256 ) : '';
		$checks['build_provenance_identity_ready'] = ! empty( $build_identity['identity_ready'] )
			&& 1 === preg_match( '/^[a-f0-9]{40}$/', $source_commit_sha )
			&& 1 === preg_match( '/^[a-f0-9]{64}$/', $build_fingerprint )
			&& 1 === preg_match( '/^[a-f0-9]{64}$/', $package_manifest_digest )
			&& '' !== $artifact_identity;
		if ( ! $checks['build_provenance_identity_ready'] ) $blockers[] = 'build_provenance_identity_unavailable';
		$evidence = array(
			'environment' => $environment,
			'checks' => $checks,
			'missing_base_skills' => $missing_base,
			'missing_read_abilities' => $missing_abilities,
			'write_ability_leaks' => $write_leaks,
			'app_mapping_source' => isset( $autoconfig['app_mapping_source'] ) ? $autoconfig['app_mapping_source'] : '',
			'seed_inspection' => $seed,
			'provider_inspection' => $provider,
			'provider_families' => isset( $provider['families'] ) ? $provider['families'] : array(),
			'snapshot_skill_count' => isset( $snapshot['skill_count'] ) ? (int) $snapshot['skill_count'] : 0,
			'snapshot_identity_token' => $identity_token,
			'source_commit_sha' => $source_commit_sha,
			'build_fingerprint' => $build_fingerprint,
			'package_manifest_digest' => $package_manifest_digest,
			'artifact_identity' => $artifact_identity,
			'boot_provenance_sha256' => $boot_provenance_sha256,
		);
		$digest = hash( 'sha256', wp_json_encode( $evidence, JSON_UNESCAPED_SLASHES ) );

		return array(
			'contract' => self::CONTRACT,
			'ready' => empty( $blockers ),
			'state' => empty( $blockers ) ? 'ready' : 'blocked',
			'blockers' => array_values( array_unique( $blockers ) ),
			'checks' => $checks,
			'capability_readiness' => self::capability_readiness( $checks ),
			'missing_base_skills' => $missing_base,
			'missing_read_abilities' => $missing_abilities,
			'write_ability_leaks' => $write_leaks,
			'seed_inspection' => $seed,
			'provider_inspection' => $provider,
			'provider_families' => isset( $provider['families'] ) ? $provider['families'] : array(),
			'snapshot_skill_count' => isset( $snapshot['skill_count'] ) ? (int) $snapshot['skill_count'] : 0,
			'snapshot_identity_token' => $identity_token,
			'snapshot_digest' => isset( $snapshot_identity['snapshot_digest'] ) ? (string) $snapshot_identity['snapshot_digest'] : '',
			'source_commit_sha' => $source_commit_sha,
			'build_fingerprint' => $build_fingerprint,
			'package_manifest_digest' => $package_manifest_digest,
			'artifact_identity' => $artifact_identity,
			'boot_provenance_sha256' => $boot_provenance_sha256,
			'app_mapping_source' => isset( $autoconfig['app_mapping_source'] ) ? $autoconfig['app_mapping_source'] : '',
			'evidence_digest' => $digest,
			'observed_at' => gmdate( 'c' ),
			'local_runtime_only' => true,
			'external_client_snapshot_verified' => false,
			'external_client_action' => 'ChatGPT/Codex must install or refresh the published snapshot outside WordPress, then compare the package MAD4B-SNAPSHOT-ID.txt token with snapshot_identity_token.',
		);
	}
}