<?php

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Profile-bound provider Skill discovery.
 *
 * Installed/active provider discovery is read-only. This class only manages
 * Skill files that MAD4B itself provisioned and whose bytes still match their
 * recorded digest. Administrator/external edits are treated as user-owned and
 * never overwritten or toggled automatically. Enrollment and feature policy remain fail-closed.
 */
final class MAD4B_SCP_Skill_Provider_Discovery {
	const CONTRACT = 'mad4b.skill-provider-discovery.v1';
	const CATALOG_CONTRACT = 'mad4b.skill-provider-catalog.v1';
	const INSPECTION_CONTRACT = 'mad4b.skill-provider-reconciliation-inspection.v1';
	const OPTION = 'mad4b_scp_skill_provider_discovery_v1';
	const DISCOVERY_VERSION = 3;
	const MAX_PACKS = 100;
	const MAX_DEFINITIONS_PER_FAMILY = 20;

	private static $ran = false;
	private static $catalog = null;
	private static $runtime_status = null;

	public static function reconcile() {
		self::$ran = false;
		self::$runtime_status = null;
		return self::bootstrap();
	}

	public static function bootstrap() {
		if ( self::$ran ) return self::status();
		self::$ran = true;

		if ( ! class_exists( 'MAD4B_SCP_Site_Profile' ) || true !== MAD4B_SCP_Site_Profile::origin_enrolled() ) return self::set_status( 'site_profile_not_enrolled' );
		// Provider-owned Skill reconciliation is independent of arbitrary
		// editor flags: it only mutates digest-verified MAD4B-managed files.
		// User-authored Skills and plugin authority remain protected.
		if ( true !== MAD4B_SCP_Skill_Registry::catalog_enabled() ) return self::set_status( 'company_skill_catalog_not_enrolled' );
		if ( ! class_exists( 'MAD4B_SCP_Plugin_Discovery' ) ) return self::set_status( 'plugin_discovery_unavailable' );

		// Provider reconciliation is a second-stage lifecycle. Never create/toggle
		// provider packs when the canonical baseline seed transaction did not reach
		// its current ready version in this request.
		$seed_status = class_exists( 'MAD4B_SCP_Skill_Seeder' ) ? MAD4B_SCP_Skill_Seeder::status() : array();
		if ( empty( $seed_status['current_request_observed'] ) || empty( $seed_status['state'] ) || 'ready' !== $seed_status['state'] ) return self::set_status( 'seed_pack_not_ready' );

		$audit_status = class_exists( 'MAD4B_SCP_Audit' ) ? MAD4B_SCP_Audit::storage_status() : array( 'ready' => false );
		if ( empty( $audit_status['ready'] ) ) return self::set_status( 'audit_unavailable' );

		$catalog = self::catalog();
		$packs = isset( $catalog['packs'] ) && is_array( $catalog['packs'] ) ? $catalog['packs'] : array();
		if ( empty( $packs ) ) return self::set_status( 'catalog_empty' );
		$limits = self::catalog_limits( $packs );
		if ( ! empty( $limits['exceeded'] ) ) return self::set_status( 'catalog_limits_exceeded' );

		$coverage = MAD4B_SCP_Plugin_Discovery::coverage();
		$providers = self::provider_state_map( isset( $coverage['plugins'] ) && is_array( $coverage['plugins'] ) ? $coverage['plugins'] : array() );
		$created = array();
		$refreshed = array();
		$activated = array();
		$deactivated = array();
		$skipped_user_owned = array();
		$skipped_conflict = array();
		$families = array();
		$processed = 0;

		foreach ( $packs as $family => $definitions ) {
			if ( $processed >= self::MAX_PACKS ) break;
			$family = sanitize_key( (string) $family );
			if ( '' === $family || ! is_array( $definitions ) ) continue;
			++$processed;

			$provider = isset( $providers[ $family ] ) ? $providers[ $family ] : null;
			$active = is_array( $provider ) && ! empty( $provider['active'] );
			$adapter_ready = $active && ! empty( $provider['adapter_registered'] ) && ! empty( $provider['adapter_runtime_available'] );
			$desired_enabled = $active && $adapter_ready;
			$reason = ! $active ? 'provider_inactive' : ( $adapter_ready ? 'provider_active_adapter_ready' : 'provider_adapter_unavailable' );

			$families[ $family ] = array(
				'active' => $active,
				'adapter_ready' => $adapter_ready,
				'coverage_state' => is_array( $provider ) && isset( $provider['coverage_state'] ) ? sanitize_key( (string) $provider['coverage_state'] ) : 'not_installed',
				'desired_enabled' => $desired_enabled,
			);

			foreach ( array_slice( $definitions, 0, self::MAX_DEFINITIONS_PER_FAMILY ) as $definition ) {
				if ( ! is_array( $definition ) ) continue;
				$result = self::reconcile_definition( $family, $definition, $desired_enabled, $reason );
				if ( is_wp_error( $result ) ) {
					$skipped_conflict[] = $family . ':' . $result->get_error_code();
					continue;
				}
				if ( ! empty( $result['created'] ) ) $created[] = $result['logical_id'];
				if ( ! empty( $result['refreshed'] ) ) $refreshed[] = $result['logical_id'];
				if ( ! empty( $result['activated'] ) ) $activated[] = $result['logical_id'];
				if ( ! empty( $result['deactivated'] ) ) $deactivated[] = $result['logical_id'];
				if ( ! empty( $result['user_owned'] ) ) $skipped_user_owned[] = $result['logical_id'];
				if ( ! empty( $result['conflict'] ) ) $skipped_conflict[] = $result['logical_id'];
			}
		}

		$record = self::build_status(
			'ready',
			$families,
			array_values( array_unique( $created ) ),
			array_values( array_unique( $activated ) ),
			array_values( array_unique( $deactivated ) ),
			array_values( array_unique( $skipped_user_owned ) ),
			array_values( array_unique( $skipped_conflict ) )
		);
		$record['refreshed_managed'] = array_values( array_unique( $refreshed ) );
		$record['catalog_limits'] = $limits;
		$record['updated_at'] = gmdate( 'c' );
		// Reconcile real files on every requested pass, but avoid writing an
		// identical status merely because its observation timestamp advanced.
		$stored = get_option( self::OPTION, array() );
		$previous = is_array( $stored ) ? $stored : array();
		$current = $record;
		unset( $previous['updated_at'], $current['updated_at'] );
		if ( $previous !== $current || empty( $stored['updated_at'] )
			|| $record['created'] || $record['activated'] || $record['deactivated'] || $record['refreshed_managed']
			|| $record['skipped_conflict'] ) {
			update_option( self::OPTION, $record, false );
		}
		self::$runtime_status = $record;
		return $record;
	}

	/**
	 * Do not surface a historical ready option as current-runtime truth before
	 * this request has actually reconciled providers.
	 */
	public static function status() {
		if ( is_array( self::$runtime_status ) ) return self::$runtime_status;
		$stored = get_option( self::OPTION, array() );
		$previous_ready = is_array( $stored )
			&& isset( $stored['discovery_version'], $stored['state'] )
			&& self::DISCOVERY_VERSION === (int) $stored['discovery_version']
			&& 'ready' === $stored['state'];
		$status = self::build_status( 'pending' );
		$status['previous_persisted_ready'] = $previous_ready;
		$status['current_request_observed'] = false;
		return $status;
	}

	/**
	 * Read-only provider reconciliation projection. It reports the exact current
	 * mapping and the changes bootstrap() would require without mutating state.
	 */
	public static function inspect() {
		$catalog = self::catalog();
		$packs = isset( $catalog['packs'] ) && is_array( $catalog['packs'] ) ? $catalog['packs'] : array();
		$coverage = class_exists( 'MAD4B_SCP_Plugin_Discovery' ) ? MAD4B_SCP_Plugin_Discovery::coverage() : array();
		$providers = self::provider_state_map( isset( $coverage['plugins'] ) && is_array( $coverage['plugins'] ) ? $coverage['plugins'] : array() );
		$root = class_exists( 'MAD4B_SCP_Skill_Registry' ) ? MAD4B_SCP_Skill_Registry::storage_root() : '';
		$limits = self::catalog_limits( $packs );
		$families = array();
		$mappings = array();
		$missing = array();
		$extra = array();
		$would_create = array();
		$would_refresh = array();
		$content_drift = array();
		$would_enable = array();
		$would_disable = array();
		$user_owned = array();
		$conflicts = array();
		$processed = 0;
		foreach ( $packs as $family => $definitions ) {
			if ( $processed >= self::MAX_PACKS ) break;
			$family = sanitize_key( (string) $family );
			if ( '' === $family || ! is_array( $definitions ) ) continue;
			++$processed;
			$provider = isset( $providers[ $family ] ) ? $providers[ $family ] : null;
			$active = is_array( $provider ) && ! empty( $provider['active'] );
			$adapter_ready = $active && ! empty( $provider['adapter_registered'] ) && ! empty( $provider['adapter_runtime_available'] );
			$desired_enabled = $active && $adapter_ready;
			$family_current = array();
			foreach ( array_slice( $definitions, 0, self::MAX_DEFINITIONS_PER_FAMILY ) as $definition ) {
				if ( ! is_array( $definition ) ) continue;
				$level = isset( $definition['level'] ) ? sanitize_key( (string) $definition['level'] ) : '';
				$target = isset( $definition['target'] ) ? sanitize_key( (string) $definition['target'] ) : '';
				$name = isset( $definition['name'] ) ? sanitize_key( (string) $definition['name'] ) : '';
				if ( ! in_array( $level, MAD4B_SCP_Skill_Registry::levels(), true ) || '' === $target || '' === $name ) {
					$conflicts[] = $family . ':invalid_definition';
					continue;
				}
				$logical_id = $level . ':' . $target . ':' . $name;
				$document = self::canonical_document( $definition );
				$expected_sha = is_wp_error( $document ) ? '' : hash( 'sha256', $document );
				$dir = '' !== $root ? wp_normalize_path( $root . '/' . $level . '/' . $target . '/' . $name ) : '';
				$file = '' !== $dir ? $dir . '/SKILL.md' : '';
				$meta_file = '' !== $dir ? $dir . '/' . MAD4B_SCP_Skill_Registry::META_FILE : '';
				$path_exists = '' !== $file && ( file_exists( $file ) || is_link( $file ) );
				$present = $path_exists && is_file( $file ) && ! is_link( $file );
				$current_raw = $present && is_readable( $file ) ? file_get_contents( $file ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
				$current_sha = is_string( $current_raw ) ? hash( 'sha256', $current_raw ) : '';
				$meta_raw = '' !== $meta_file && is_file( $meta_file ) && ! is_link( $meta_file ) && is_readable( $meta_file ) ? file_get_contents( $meta_file ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
				$meta = is_string( $meta_raw ) ? json_decode( $meta_raw, true ) : null;
				$owner = is_array( $meta ) && isset( $meta['provisioned_by'] ) ? (string) $meta['provisioned_by'] : '';
				$managed = in_array( $owner, array( self::CONTRACT, 'mad4b.skill-seeder.v1' ), true );
				$provider_managed = self::CONTRACT === $owner;
				$recorded_sha = is_array( $meta ) && isset( $meta['sha256'] ) ? strtolower( trim( (string) $meta['sha256'] ) ) : '';
				$digest_clean = $present && 1 === preg_match( '/^[a-f0-9]{64}$/', $recorded_sha ) && '' !== $current_sha && hash_equals( $recorded_sha, $current_sha );
				$item_user_owned = $present && ( ! $managed || ! $digest_clean );
				$current_enabled = $present && ( ! is_array( $meta ) || ! array_key_exists( 'enabled', $meta ) || ! empty( $meta['enabled'] ) );
				$content_current = $present && '' !== $expected_sha && '' !== $current_sha && hash_equals( $expected_sha, $current_sha );
				$mapping_ready = $desired_enabled ? ( $present && $current_enabled ) : ( ! $present || ! $current_enabled );
				$item_would_create = $desired_enabled && ! $path_exists;
				$item_would_refresh = $desired_enabled && $present && $provider_managed && $digest_clean && ! $content_current;
				$item_would_enable = $desired_enabled && $present && ! $current_enabled && ! $item_user_owned;
				$item_would_disable = ! $desired_enabled && $present && $current_enabled && ! $item_user_owned;
				if ( $item_would_refresh ) $mapping_ready = false;
				$conflict = is_wp_error( $document ) || ( $path_exists && ! $present ) || ( ! $mapping_ready && $item_user_owned );
				if ( $desired_enabled && ! $present ) $missing[] = $logical_id;
				if ( ! $desired_enabled && $present && $current_enabled ) $extra[] = $logical_id;
				if ( $item_would_create ) $would_create[] = $logical_id;
				if ( $item_would_refresh ) { $would_refresh[] = $logical_id; $content_drift[] = $logical_id; }
				if ( $item_would_enable ) $would_enable[] = $logical_id;
				if ( $item_would_disable ) $would_disable[] = $logical_id;
				if ( $item_user_owned ) $user_owned[] = $logical_id;
				if ( $conflict ) $conflicts[] = $logical_id;
				$mappings[] = array(
					'provider_family' => $family,
					'logical_id' => $logical_id,
					'desired_enabled' => $desired_enabled,
					'current_enabled' => $current_enabled,
					'present' => $present,
					'adapter_ready' => $adapter_ready,
					'provider_managed' => $provider_managed,
					'expected_sha256' => $expected_sha,
					'current_sha256' => $current_sha,
					'content_current' => $content_current,
					'missing' => $desired_enabled && ! $present,
					'extra' => ! $desired_enabled && $present && $current_enabled,
					'would_create' => $item_would_create,
					'would_refresh' => $item_would_refresh,
					'refresh_policy' => 'digest_clean_provider_managed_only',
					'would_enable' => $item_would_enable,
					'would_disable' => $item_would_disable,
					'user_owned' => $item_user_owned,
					'conflict' => $conflict,
					'mapping_ready' => $mapping_ready,
				);
				$family_current[] = array( 'logical_id' => $logical_id, 'present' => $present, 'enabled' => $current_enabled );
			}
			$families[ $family ] = array(
				'active' => $active,
				'adapter_ready' => $adapter_ready,
				'desired_enabled' => $desired_enabled,
				'coverage_state' => is_array( $provider ) && isset( $provider['coverage_state'] ) ? sanitize_key( (string) $provider['coverage_state'] ) : 'not_installed',
				'current_mapping' => $family_current,
			);
		}
		$missing = array_values( array_unique( $missing ) );
		$extra = array_values( array_unique( $extra ) );
		$would_create = array_values( array_unique( $would_create ) );
		$would_refresh = array_values( array_unique( $would_refresh ) );
		$content_drift = array_values( array_unique( $content_drift ) );
		$would_enable = array_values( array_unique( $would_enable ) );
		$would_disable = array_values( array_unique( $would_disable ) );
		$user_owned = array_values( array_unique( $user_owned ) );
		$conflicts = array_values( array_unique( $conflicts ) );
		$ready = empty( $limits['exceeded'] ) && empty( $missing ) && empty( $extra ) && empty( $would_create ) && empty( $would_refresh ) && empty( $would_enable ) && empty( $would_disable ) && empty( $conflicts );
		return array(
			'contract' => self::INSPECTION_CONTRACT,
			'ready' => $ready,
			'state' => $ready ? 'ready' : 'drifted',
			'families' => $families,
			'mappings' => $mappings,
			'missing' => $missing,
			'extra' => $extra,
			'would_create' => $would_create,
			'would_refresh' => $would_refresh,
			'content_drift' => $content_drift,
			'catalog_family_count' => isset( $limits['family_count'] ) ? (int) $limits['family_count'] : 0,
			'processed_family_count' => min( isset( $limits['family_count'] ) ? (int) $limits['family_count'] : 0, self::MAX_PACKS ),
			'catalog_truncated' => ! empty( $limits['family_limit_exceeded'] ),
			'definition_limit_exceeded' => ! empty( $limits['definition_limit_exceeded'] ),
			'catalog_limits' => $limits,
			'would_enable' => $would_enable,
			'would_disable' => $would_disable,
			'user_owned' => $user_owned,
			'conflicts' => $conflicts,
			'read_only' => true,
			'mutation_performed' => false,
			'provider_plugin_mutation' => false,
			'deletes_skills' => false,
			'option_write_performed' => false,
			'audit_write_performed' => false,
		);
	}

	private static function catalog_limits( array $packs ) {
		$family_count = count( $packs );
		$definition_limit_exceeded = array();
		foreach ( $packs as $family => $definitions ) {
			if ( ! is_array( $definitions ) ) continue;
			if ( count( $definitions ) > self::MAX_DEFINITIONS_PER_FAMILY ) $definition_limit_exceeded[] = sanitize_key( (string) $family );
		}
		$definition_limit_exceeded = array_values( array_unique( array_filter( $definition_limit_exceeded ) ) );
		$family_limit_exceeded = $family_count > self::MAX_PACKS;
		return array(
			'family_count' => $family_count,
			'max_families' => self::MAX_PACKS,
			'max_definitions_per_family' => self::MAX_DEFINITIONS_PER_FAMILY,
			'family_limit_exceeded' => $family_limit_exceeded,
			'definition_limit_exceeded' => $definition_limit_exceeded,
			'exceeded' => $family_limit_exceeded || ! empty( $definition_limit_exceeded ),
		);
	}

	private static function canonical_document( array $definition ) {
		$name = isset( $definition['name'] ) ? sanitize_key( (string) $definition['name'] ) : '';
		if ( '' === $name || ! preg_match( '/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $name ) ) {
			return new WP_Error( 'invalid_document', 'Provider Skill document is invalid.' );
		}

		if ( ! empty( $definition['canonical_seed'] ) ) {
			return self::canonical_seed_document(
				isset( $definition['level'] ) ? sanitize_key( (string) $definition['level'] ) : '',
				isset( $definition['target'] ) ? sanitize_key( (string) $definition['target'] ) : '',
				$name
			);
		}

		$description = isset( $definition['description'] ) ? trim( (string) $definition['description'] ) : '';
		$body = isset( $definition['body'] ) ? trim( (string) $definition['body'] ) : '';
		if ( '' === $description || strlen( $description ) > 2000 || '' === $body ) {
			return new WP_Error( 'invalid_document', 'Provider Skill document is invalid.' );
		}
		$document = "---\nname: " . $name . "\ndescription: " . self::yaml_scalar( $description ) . "\n---\n\n" . $body . "\n";
		if ( strlen( $document ) > MAD4B_SCP_Skill_Registry::MAX_SKILL_BYTES || false !== strpos( $document, "\0" ) ) return new WP_Error( 'document_too_large', 'Provider Skill document is invalid.' );
		return $document;
	}

	private static function canonical_seed_document( $level, $target, $name ) {
		$manifest_path = defined( 'MAD4B_SCP_DIR' ) ? MAD4B_SCP_DIR . 'config/skill-seed-manifest.json' : '';
		if ( '' === $manifest_path || ! is_readable( $manifest_path ) || is_link( $manifest_path ) ) {
			return new WP_Error( 'canonical_seed_manifest_unavailable', 'Canonical Skill seed manifest is unavailable.' );
		}
		$raw = file_get_contents( $manifest_path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$manifest = false === $raw ? null : json_decode( $raw, true );
		$rows = is_array( $manifest ) && isset( $manifest['skills'] ) && is_array( $manifest['skills'] ) ? $manifest['skills'] : array();
		$matched = false;
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) continue;
			if (
				sanitize_key( (string) ( isset( $row['level'] ) ? $row['level'] : '' ) ) === $level
				&& sanitize_key( (string) ( isset( $row['target'] ) ? $row['target'] : '' ) ) === $target
				&& sanitize_key( (string) ( isset( $row['name'] ) ? $row['name'] : '' ) ) === $name
			) {
				$matched = true;
				break;
			}
		}
		if ( ! $matched ) return new WP_Error( 'canonical_seed_manifest_mismatch', 'Provider Skill canonical seed is not declared by the exact seed manifest.' );

		$file = defined( 'MAD4B_SCP_DIR' ) ? MAD4B_SCP_DIR . 'skill-seeds/' . $name . '/SKILL.md' : '';
		if ( '' === $file || ! is_file( $file ) || is_link( $file ) || ! is_readable( $file ) ) {
			return new WP_Error( 'canonical_seed_unavailable', 'Provider Skill canonical seed file is unavailable.' );
		}
		$document = file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( ! is_string( $document ) || '' === trim( $document ) || strlen( $document ) > MAD4B_SCP_Skill_Registry::MAX_SKILL_BYTES || false !== strpos( $document, "\0" ) ) {
			return new WP_Error( 'canonical_seed_invalid', 'Provider Skill canonical seed file is invalid.' );
		}
		return $document;
	}

	private static function set_status( $state ) {
		self::$runtime_status = self::build_status( $state );
		self::$runtime_status['current_request_observed'] = true;
		return self::$runtime_status;
	}

	private static function build_status( $state, array $families = array(), array $created = array(), array $activated = array(), array $deactivated = array(), array $user_owned = array(), array $conflicts = array() ) {
		return array(
			'contract' => self::CONTRACT,
			'discovery_version' => self::DISCOVERY_VERSION,
			'state' => sanitize_key( (string) $state ),
			'families' => $families,
			'created' => $created,
			'activated' => $activated,
			'deactivated' => $deactivated,
			'skipped_user_owned' => $user_owned,
			'skipped_conflict' => $conflicts,
			'current_request_observed' => true,
			'previous_persisted_ready' => false,
			'requires_seed_pack_ready' => true,
			'digest_clean_managed_only' => true,
			'production_auto_provision' => false,
			'provider_plugin_mutation' => false,
			'deletes_skills' => false,
			'catalog_limits' => self::catalog_limits( isset( self::catalog()['packs'] ) && is_array( self::catalog()['packs'] ) ? self::catalog()['packs'] : array() ),
		);
	}

	public static function catalog() {
		if ( null !== self::$catalog ) return self::$catalog;
		$path = MAD4B_SCP_DIR . 'config/skill-provider-catalog.json';
		$data = array();
		if ( is_readable( $path ) ) {
			$raw = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			$decoded = false === $raw ? null : json_decode( $raw, true );
			if ( is_array( $decoded ) && isset( $decoded['contract'] ) && self::CATALOG_CONTRACT === $decoded['contract'] ) $data = $decoded;
		}
		$data = apply_filters( 'mad4b_scp_skill_provider_catalog', $data );
		self::$catalog = is_array( $data ) ? $data : array();
		return self::$catalog;
	}

	private static function provider_state_map( array $plugins ) {
		$out = array();
		foreach ( $plugins as $plugin ) {
			if ( ! is_array( $plugin ) || empty( $plugin['family'] ) ) continue;
			$family = sanitize_key( (string) $plugin['family'] );
			if ( '' === $family || 'unknown' === $family ) continue;
			if ( ! isset( $out[ $family ] ) ) {
				$out[ $family ] = array(
					'active' => false,
					'adapter_registered' => false,
					'adapter_runtime_available' => false,
					'coverage_state' => isset( $plugin['coverage_state'] ) ? sanitize_key( (string) $plugin['coverage_state'] ) : '',
				);
			}
			$out[ $family ]['active'] = $out[ $family ]['active'] || ! empty( $plugin['active'] );
			$out[ $family ]['adapter_registered'] = $out[ $family ]['adapter_registered'] || ! empty( $plugin['adapter_registered'] );
			$out[ $family ]['adapter_runtime_available'] = $out[ $family ]['adapter_runtime_available'] || ! empty( $plugin['adapter_runtime_available'] );
			if ( ! empty( $plugin['active'] ) && isset( $plugin['coverage_state'] ) ) $out[ $family ]['coverage_state'] = sanitize_key( (string) $plugin['coverage_state'] );
		}
		return $out;
	}

	private static function reconcile_definition( $family, array $definition, $desired_enabled, $reason ) {
		$level = isset( $definition['level'] ) ? sanitize_key( (string) $definition['level'] ) : '';
		$target = isset( $definition['target'] ) ? sanitize_key( (string) $definition['target'] ) : '';
		$name = isset( $definition['name'] ) ? sanitize_key( (string) $definition['name'] ) : '';
		$description = isset( $definition['description'] ) ? trim( (string) $definition['description'] ) : '';
		$body = isset( $definition['body'] ) ? trim( (string) $definition['body'] ) : '';
		$canonical_seed = ! empty( $definition['canonical_seed'] );
		if ( ! in_array( $level, MAD4B_SCP_Skill_Registry::levels(), true ) ) return new WP_Error( 'invalid_level', 'Provider Skill level is invalid.' );
		if ( '' === $target || $target !== sanitize_key( $target ) ) return new WP_Error( 'invalid_target', 'Provider Skill target is invalid.' );
		if ( '' === $name || ! preg_match( '/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $name ) ) return new WP_Error( 'invalid_name', 'Provider Skill name is invalid.' );
		if ( ! $canonical_seed && ( '' === $description || strlen( $description ) > 2000 || '' === $body ) ) return new WP_Error( 'invalid_document', 'Provider Skill document is invalid.' );
		$document = self::canonical_document( $definition );
		if ( is_wp_error( $document ) ) return $document;

		$root = MAD4B_SCP_Skill_Registry::storage_root();
		if ( '' === $root || ( ! is_dir( $root ) && ! wp_mkdir_p( $root ) ) ) return new WP_Error( 'storage_unavailable', 'Skill storage is unavailable.' );
		$dir = wp_normalize_path( $root . '/' . $level . '/' . $target . '/' . $name );
		$file = $dir . '/SKILL.md';
		$meta_file = $dir . '/' . MAD4B_SCP_Skill_Registry::META_FILE;
		$logical_id = $level . ':' . $target . ':' . $name;

		if ( is_file( $file ) ) return self::reconcile_existing( $family, $logical_id, $file, $meta_file, $desired_enabled, $reason, $document );
		if ( ! $desired_enabled ) return array( 'logical_id' => $logical_id, 'created' => false, 'refreshed' => false, 'activated' => false, 'deactivated' => false, 'user_owned' => false, 'conflict' => false );

		foreach ( MAD4B_SCP_Skill_Registry::list_skills() as $existing ) {
			if ( isset( $existing['name'] ) && $name === $existing['name'] ) return array( 'logical_id' => $logical_id, 'conflict' => true );
		}

		if ( ! wp_mkdir_p( $dir ) ) return new WP_Error( 'directory_failed', 'Unable to create provider Skill directory.' );
		if ( ! self::within_root( $root, $dir ) ) return new WP_Error( 'path_escape_denied', 'Provider Skill path escaped managed storage.' );

		$sha = hash( 'sha256', $document );
		$meta = array(
			'contract' => MAD4B_SCP_Skill_Registry::CONTRACT,
			'level' => $level,
			'target' => $target,
			'name' => $name,
			'enabled' => true,
			'sha256' => $sha,
			'previous_sha256' => '',
			'updated_at' => gmdate( 'c' ),
			'updated_by' => 0,
			'provisioned_by' => self::CONTRACT,
			'provider_family' => $family,
			'provider_activation_reason' => $reason,
		);

		$written = self::atomic_write( $file, $document );
		if ( is_wp_error( $written ) ) return $written;
		$written_meta = self::atomic_write( $meta_file, wp_json_encode( $meta, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) . "\n" );
		if ( is_wp_error( $written_meta ) ) {
			$removed = self::remove_file_verified( $file );
			return is_wp_error( $removed ) ? $removed : $written_meta;
		}
		$audit = MAD4B_SCP_Audit::record( 'mad4b/skill-provider-autoprovision', array( 'logical_id' => $logical_id, 'provider_family' => $family, 'enabled' => true, 'after_sha256' => $sha ), 'ok' );
		if ( is_wp_error( $audit ) ) {
			$remove_file = self::remove_file_verified( $file );
			$remove_meta = self::remove_file_verified( $meta_file );
			if ( is_wp_error( $remove_file ) || is_wp_error( $remove_meta ) ) return new WP_Error( 'provider_provision_rollback_failed', 'Provider Skill audit failed and newly provisioned files could not be fully removed.' );
			return new WP_Error( 'audit_failed', 'Provider Skill provisioning rolled back and verified because audit commit failed.' );
		}
		return array( 'logical_id' => $logical_id, 'created' => true, 'refreshed' => false, 'activated' => true, 'deactivated' => false, 'user_owned' => false, 'conflict' => false );
	}

	private static function reconcile_existing( $family, $logical_id, $file, $meta_file, $desired_enabled, $reason, $canonical_document = '' ) {
		if ( ! is_file( $file ) || is_link( $file ) || ! is_file( $meta_file ) || is_link( $meta_file ) ) return array( 'logical_id' => $logical_id, 'user_owned' => true );
		$skill_raw = file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$raw = file_get_contents( $meta_file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$meta = false === $raw ? null : json_decode( $raw, true );
		if ( ! is_string( $skill_raw ) || ! is_array( $meta ) ) return array( 'logical_id' => $logical_id, 'user_owned' => true );
		$owner = isset( $meta['provisioned_by'] ) ? (string) $meta['provisioned_by'] : '';
		if ( ! in_array( $owner, array( self::CONTRACT, 'mad4b.skill-seeder.v1' ), true ) ) return array( 'logical_id' => $logical_id, 'user_owned' => true );

		$current_sha = hash( 'sha256', $skill_raw );
		$recorded_sha = isset( $meta['sha256'] ) ? strtolower( trim( (string) $meta['sha256'] ) ) : '';
		if ( ! preg_match( '/^[a-f0-9]{64}$/', $recorded_sha ) || ! hash_equals( $recorded_sha, $current_sha ) ) {
			return array( 'logical_id' => $logical_id, 'user_owned' => true, 'drifted_managed' => true );
		}

		$current = ! empty( $meta['enabled'] );
		$provider_managed = self::CONTRACT === $owner;
		$canonical_sha = is_string( $canonical_document ) && '' !== $canonical_document ? hash( 'sha256', $canonical_document ) : '';
		$refresh = $provider_managed && (bool) $desired_enabled && '' !== $canonical_sha && ! hash_equals( $canonical_sha, $current_sha );
		$toggle = $current !== (bool) $desired_enabled;
		if ( ! $refresh && ! $toggle ) return array( 'logical_id' => $logical_id, 'created' => false, 'refreshed' => false, 'activated' => false, 'deactivated' => false, 'user_owned' => false, 'conflict' => false );

		$before_skill = $skill_raw;
		$before_meta = $raw;
		if ( $refresh ) {
			$written_skill = self::atomic_write( $file, $canonical_document );
			if ( is_wp_error( $written_skill ) ) return $written_skill;
			$meta['previous_sha256'] = $current_sha;
			$meta['sha256'] = $canonical_sha;
			$meta['provider_content_refreshed'] = true;
		}
		$meta['enabled'] = (bool) $desired_enabled;
		$meta['updated_at'] = gmdate( 'c' );
		$meta['updated_by'] = 0;
		$meta['provider_family'] = $family;
		$meta['provider_activation_reason'] = $reason;
		$meta['provider_managed_by'] = self::CONTRACT;
		$written = self::atomic_write( $meta_file, wp_json_encode( $meta, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) . "\n" );
		if ( is_wp_error( $written ) ) {
			if ( ! $refresh ) return $written;
			$restore_skill = self::atomic_write( $file, $before_skill );
			$after_skill = is_file( $file ) && ! is_link( $file ) ? file_get_contents( $file ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			if ( is_wp_error( $restore_skill ) || ! is_string( $after_skill ) || $before_skill !== $after_skill ) {
				return new WP_Error( 'provider_refresh_metadata_rollback_failed', 'Provider Skill metadata write failed and refreshed bytes could not be verified after rollback.' );
			}
			return $written;
		}
		$event = $refresh ? 'mad4b/skill-provider-refresh' : 'mad4b/skill-provider-activation';
		$audit = MAD4B_SCP_Audit::record( $event, array(
			'logical_id' => $logical_id,
			'provider_family' => $family,
			'before_sha256' => $current_sha,
			'after_sha256' => $refresh ? $canonical_sha : $current_sha,
			'before_enabled' => $current,
			'after_enabled' => (bool) $desired_enabled,
			'reason' => $reason,
		), 'ok' );
		if ( is_wp_error( $audit ) ) {
			$restore_skill = $refresh ? self::atomic_write( $file, $before_skill ) : true;
			$restore_meta = self::atomic_write( $meta_file, $before_meta );
			$after_skill = is_file( $file ) && ! is_link( $file ) ? file_get_contents( $file ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			$after_meta = is_file( $meta_file ) && ! is_link( $meta_file ) ? file_get_contents( $meta_file ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			if ( is_wp_error( $restore_skill ) || is_wp_error( $restore_meta ) || ! is_string( $after_skill ) || ! is_string( $after_meta ) || $before_skill !== $after_skill || $before_meta !== $after_meta ) {
				return new WP_Error( 'provider_refresh_rollback_failed', 'Provider Skill audit failed and previous managed bytes could not be verified after rollback.' );
			}
			return new WP_Error( 'audit_failed', 'Provider Skill managed change rolled back and verified because audit commit failed.' );
		}
		return array(
			'logical_id' => $logical_id,
			'created' => false,
			'refreshed' => $refresh,
			'activated' => $toggle && (bool) $desired_enabled,
			'deactivated' => $toggle && ! $desired_enabled,
			'user_owned' => false,
			'conflict' => false,
		);
	}

	private static function within_root( $root, $dir ) {
		$root_real = realpath( $root );
		$dir_real = realpath( $dir );
		if ( false === $root_real || false === $dir_real ) return false;
		$root_real = trailingslashit( wp_normalize_path( $root_real ) );
		$dir_real = trailingslashit( wp_normalize_path( $dir_real ) );
		return 0 === strpos( $dir_real, $root_real );
	}

	private static function atomic_write( $file, $content ) {
		$dir = dirname( $file );
		if ( ! is_dir( $dir ) ) return new WP_Error( 'directory_missing', 'Provider Skill target directory does not exist.' );
		if ( is_link( $file ) ) return new WP_Error( 'symlink_denied', 'Provider Skill state cannot be written through a symbolic link.' );
		$tmp = $file . '.tmp-' . wp_generate_uuid4();
		$bytes = file_put_contents( $tmp, $content, LOCK_EX ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		if ( false === $bytes || $bytes !== strlen( (string) $content ) ) { @unlink( $tmp ); return new WP_Error( 'write_failed', 'Unable to write the complete provider Skill state.' ); }
		if ( ! @rename( $tmp, $file ) ) { @unlink( $tmp ); return new WP_Error( 'replace_failed', 'Unable to atomically publish provider Skill state.' ); }
		return true;
	}

	private static function remove_file_verified( $file ) {
		if ( is_link( $file ) ) return new WP_Error( 'rollback_symlink_denied', 'Rollback target became a symbolic link.' );
		if ( is_file( $file ) && ! @unlink( $file ) ) return new WP_Error( 'rollback_remove_failed', 'Rollback could not remove a newly created provider Skill file.' );
		return file_exists( $file ) ? new WP_Error( 'rollback_remove_mismatch', 'Provider Skill file still exists after rollback.' ) : true;
	}

	private static function yaml_scalar( $value ) {
		$value = str_replace( array( "\r", "\n" ), ' ', trim( (string) $value ) );
		return '"' . str_replace( array( '\\', '"' ), array( '\\\\', '\\"' ), $value ) . '"';
	}
}
