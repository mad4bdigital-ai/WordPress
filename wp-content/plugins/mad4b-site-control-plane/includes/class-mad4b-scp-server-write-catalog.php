<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Request-local write catalog composition, using the facade's guarded caches. */
trait MAD4B_SCP_Server_Write_Catalog {
	// Keep runtime projection and hermetic provider regression on the same logic.
	/**
	 * Current live provider resolution in a single runtime snapshot.
	 *
	 * A deep governance projection must not call provider_for_ability()
	 * separately for every Write tool: its uncached dynamic resolution
	 * reconstructs and re-certifies the entire provider catalog per tool.
	 * Use the SAME eligibility list (write_tools) and provider precedence
	 * (core first, then certified registered adapter) as the single-tool
	 * resolver; never cache this map across requests or changes.
	 */
	public static function live_write_provider_snapshot() {
		$mounted = self::write_tools();
		$core = array_fill_keys( self::core_write_candidates(), true );
		$adapters = self::registered_adapter_write_candidates();
		$result = array();
		foreach ( $mounted as $ability ) {
			$ability = (string) $ability;
			if ( isset( $core[ $ability ] ) ) $result[ $ability ] = 'core';
			elseif ( isset( $adapters[ $ability ] ) && '' !== $adapters[ $ability ] )
				$result[ $ability ] = $adapters[ $ability ];
		}
		return $result;
	}

	/** Discover already-reviewed central first-party operations from their original registry.
	 * Do not absorb vendor adapters or change their certification requirements.
	 * Catalog membership never creates an actor grant or bypasses execution checks.
	 */
	private static function native_central_write_candidates() {
		if ( ! is_callable( array( 'MAD4B_Content_Hub', 'central_identity_ready' ) )
			|| ! MAD4B_Content_Hub::central_identity_ready()
			|| ! is_callable( array( 'MAD4B_SCP_Delegation_Mode', 'native_write_abilities' ) )
			|| ! is_callable( array( 'MAD4B_SCP_Authorization', 'execution_boundary_verified' ) )
			|| ! function_exists( 'wp_get_ability' ) ) return array();
		$result = array();
		foreach ( MAD4B_SCP_Delegation_Mode::native_write_abilities() as $name ) {
			if ( ! is_string( $name ) || 0 !== strpos( $name, 'mad4b/' )
				|| ! self::registered_mutation_ability( $name ) ) continue;
			$ability = wp_get_ability( $name );
			if ( ! is_object( $ability ) || ! MAD4B_SCP_Authorization::execution_boundary_verified( $ability ) ) continue;
			$result[] = $name;
		}
		return array_values( array_unique( $result ) );
	}

	private static function core_write_candidates() {
		$candidates = array_merge(
			array(
				'mad4b/content-get-post', 'mad4b/content-update-post',
				'mad4b/content-job-create', 'mad4b/content-job-transition', 'mad4b/content-job-cancel',
                // Original Feature 007 Artifact Registry mutations were registered
                // but not mounted on mad4b-write, making exact grants impossible.
                // Mounting is not execution authority: transport, actor, grant,
                // scoped policy and immutable registry validation still apply.
                'mad4b/artifact-append',
                // Staging-only, admin-scoped source sync request. Actual SCP Write authorization still applies.
                'mad4b/hub-source-sync-request',
				'mad4b/intent-registry-reconcile', 'mad4b/draft-apply', 'mad4b/data-processing-record-decision', 'mad4b/rights-record-apply', 'mad4b/data-processing-profile-apply', 'mad4b/data-processing-bound-decision-record', 'mad4b/rights-takedown-apply', 'mad4b/scheduler-backlog-enqueue', 'mad4b/scheduler-backlog-claim-next', 'mad4b/scheduler-backlog-heartbeat', 'mad4b/scheduler-backlog-complete', 'mad4b/scheduler-backlog-reconcile', 'mad4b/decommission-quiesce-apply', 'mad4b/decommission-resume-apply', 'mad4b/decommission-finalize-apply', 'mad4b/portability-import-quarantine-apply',
			),
			array(
                // Existing Host Bridge is native signed-job and exact-approval
                // fenced; cataloguing this does not grant Host authority.
                'mad4b/host-operation-apply', 'mad4b/optional-governance-apply',
                // Existing ChatGPT write-execute still enforces the governed
                // Write authority, exact OAuth/actor grants and approval ticket.
                // The transfer Ability itself additionally enforces scoped
                // Staging-only media permission and the global write kill switch.
                // Never surface this as an unreviewed direct ChatGPT step-up.
                'mad4b/attachment-transfer',
                // Provider connection refresh already has a reviewed Staging-only
                // grant, but must also be mounted in the SAME governed Write
                // inventory for ticket planning, central authorization and
                // candidate binding to agree. This does NOT grant execution:
                // approved one-time ticket + verified owner OAuth still required.
                'mad4b/provider-connection-refresh',
                'mad4b/native-recovery-start', 'mad4b/native-recovery-cleanup',
                'mad4b/deployment-binding-setup-apply', 'mad4b/deployment-binding-native-apply',
                // Exact Staging-native bootstrap was previously visible only
                // as Admin and not mounted on the governed Write authority,
                // so approval planning failed with target_not_write. The
                // site opt-in, adapter-projected build-only start and reviewed install each
                // retain separate owner tickets and all original protections.
                'mad4b/wordpress-native-candidate-opt-in-apply',
                'mad4b/wp-native-self-approve-install',
				'mad4b/plugin-activate', 'mad4b/plugin-deactivate', 'mad4b/plugin-package-apply', 'mad4b/plugin-remote-update-apply', 'mad4b/control-plane-upload-apply', 'mad4b/control-plane-native-apply', 'mad4b/control-plane-selected-head-apply', 'mad4b/runtime-release-set-apply', 'mad4b/filesystem-write', 'mad4b/filesystem-patch', 'mad4b/database-update', 'mad4b/audit-tail',
				'mad4b/mutation-get', 'mad4b/mutation-undo', 'mad4b/agent-list', 'mad4b/agent-effective-access', 'mad4b/approval-plan',
			)
		);
		// Exact Site Profile-bound Company media-review settings mutation.
		// Discovery/registration is not a grant, and company OAuth write
		// still requires all existing Site Profile and runtime gates.
		if(class_exists('MAD4B_Company_Media_MCP_V1',false)
		   &&MAD4B_Company_Media_MCP_V1::company_site()
		   &&function_exists('wp_has_ability')
		   &&wp_has_ability(MAD4B_Company_Media_MCP_V1::APPLY_ABILITY))
			$candidates[]=MAD4B_Company_Media_MCP_V1::APPLY_ABILITY;
		if ( class_exists( 'MAD4B_SCP_Adaptive_Search_Intelligence' ) ) $candidates = array_merge( $candidates, MAD4B_SCP_Adaptive_Search_Intelligence::ability_names( 'write' ) );
		if ( class_exists( 'MAD4B_SCP_Context_Authority' )
			&& function_exists( 'wp_has_ability' )
			&& wp_has_ability( MAD4B_SCP_Context_Authority::AI_REVIEW_ABILITY ) ) {
			$candidates[] = MAD4B_SCP_Context_Authority::AI_REVIEW_ABILITY;
		}
		if ( class_exists( 'MAD4B_SCP_AI_Approval' )
			&& function_exists( 'wp_has_ability' )
			&& wp_has_ability( MAD4B_SCP_AI_Approval::ABILITY ) ) {
			$candidates[] = MAD4B_SCP_AI_Approval::ABILITY;
		}
		// MAD4B Fleet Adaptive Intake: exact enrolled original Write abilities.
		// This list is *catalogue only*: MAD4B Native Write Execute still
		// independently verifies actor, grant, site scope, schema pin, approval
		// and the target Ability's permission callback. Do not add arbitrary
		// agent-proposed Ability names or secrets to this allowlist.
		if ( class_exists( 'MAD4B_Fleet_Adaptive_Intake_V2', false )
			&& class_exists( 'MAD4B_SCP_Site_Profile', false )
			&& function_exists( 'wp_has_ability' )
			&& MAD4B_SCP_Site_Profile::configured()
			&& MAD4B_SCP_Site_Profile::origin_enrolled()
			&& MAD4B_SCP_Site_Profile::site_urls_match_enrollment()
			&& 'staging' === MAD4B_SCP_Site_Profile::current_environment() ) {
			$origin = untrailingslashit( home_url( '/' ) );
			$site_uuid = MAD4B_SCP_Site_Profile::site_uuid();
			$binding = get_option( 'mad4b_fleet_adaptive_intake_site_v2', array() );
			// Central identity is the exact enrolled local company source role;
			// never rely on an embedded environment hostname or copied URL.
			$central = class_exists( 'MAD4B_Company_Environment_Registry_V2', false )
				&& 'tours-central' === (string) get_option( 'mad4b_source_profile_company_code_v1', '' )
				&& hash_equals( (string) MAD4B_SCP_Site_Profile::site_origin(), (string) $origin );
			$company = is_array( $binding )
				&& ( $binding['origin'] ?? '' ) === $origin
				&& ( $binding['environment'] ?? '' ) === 'staging'
				&& is_string( $site_uuid ) && '' !== $site_uuid
				&& ( $binding['site_uuid'] ?? '' ) === $site_uuid;
			if ( $central || $company ) {
				foreach ( array(
					'mad4b/fleet-intake-auto',
					'mad4b/fleet-intake-plan',
					'mad4b/fleet-intake-save',
				) as $intake_ability ) {
					if ( wp_has_ability( $intake_ability ) ) $candidates[] = $intake_ability;
				}
			}
		}
		// Canonical classification only: the existing Universal VPS queue
		// Ability retains its own permission callback, registered-contract
		// validation, executor selection and receipt checks. This does NOT
		// create an Agent Grant or authorize arbitrary shell operations.
		if ( class_exists( 'MAD4B_Hub_Universal_VPS_V1' )
			&& function_exists( 'wp_has_ability' )
			&& MAD4B_Hub_Universal_VPS_V1::scoped()
			&& wp_has_ability( 'mad4b/hub-universal-vps-enqueue' ) ) {
			$candidates[] = 'mad4b/hub-universal-vps-enqueue';
		}
		// This one-purpose Ability is available only on the exact enrolled central
		// Staging host. General mad4b/hub-bulk-enqueue stays unmounted.
		if ( class_exists( 'MAD4B_Hub_Queue_Site_Health_Enqueue' )
			&& function_exists( 'wp_has_ability' )
			&& wp_has_ability( MAD4B_Hub_Queue_Site_Health_Enqueue::ABILITY )
			&& MAD4B_Hub_Queue_Site_Health_Enqueue::site_enrolled() ) {
			$candidates[] = MAD4B_Hub_Queue_Site_Health_Enqueue::ABILITY;
		}
		return array_values( array_unique( array_merge( $candidates, self::native_central_write_candidates() ) ) );
	}

	private static function registered_adapter_write_candidates() {
		$cacheable = self::catalog_cacheable();
		if ( $cacheable && is_array( self::$registered_adapter_write_candidates_cache ) ) return self::$registered_adapter_write_candidates_cache;
		$result = array();
		if ( ! class_exists( 'MAD4B_SCP_Adapter_Registry' ) ) return $result;
		$registry = MAD4B_SCP_Adapter_Registry::instance();
		$registry->register_defaults();
		$surface_candidates = array_values( array_unique( array_merge(
			$registry->ability_names( 'content' ),
			$registry->ability_names( 'admin' ),
			$registry->ability_names( 'write' )
		) ) );
		foreach ( $registry->all() as $adapter ) {
			if ( ! is_object( $adapter ) || ! method_exists( $adapter, 'ability_names' ) ) continue;
			$map = $adapter->ability_names();
			$provider = method_exists( $adapter, 'provider_key' ) ? sanitize_key( (string) $adapter->provider_key() ) : sanitize_key( (string) $adapter->id() );
			foreach ( array( 'content', 'admin', 'write' ) as $surface ) {
				$abilities = isset( $map[ $surface ] ) && is_array( $map[ $surface ] ) ? $map[ $surface ] : array();
				foreach ( $abilities as $ability_name ) {
					$ability_name = (string) $ability_name;
					if ( in_array( $ability_name, $surface_candidates, true ) && self::registered_mutation_ability( $ability_name ) ) $result[ $ability_name ] = $provider;
				}
			}
		}
		ksort( $result, SORT_STRING );
		if ( $cacheable ) self::$registered_adapter_write_candidates_cache = $result;
		return $result;
	}

	public static function catalog_external_write_tools() {
		$cacheable = self::catalog_cacheable();
		if ( $cacheable && is_array( self::$external_write_tools_cache ) ) return self::$external_write_tools_cache;
		$candidates = self::core_write_candidates();
		$candidates = array_merge( $candidates, array_keys( self::registered_adapter_write_candidates() ) );
		$write = array();
		foreach ( array_values( array_unique( $candidates ) ) as $ability_name ) {
			if ( self::registered_mutation_ability( $ability_name ) ) $write[] = (string) $ability_name;
		}
		sort( $write, SORT_STRING );
		$result = array_values( array_unique( array_diff( $write, array( 'mad4b/database-raw-query' ) ) ) );
		if ( $cacheable ) self::$external_write_tools_cache = $result;
		return $result;
	}

	public static function catalog_blocked_write_tools() {
		// Provider/runtime-certification diagnostics only. Core governance gates,
		// such as Context AI standing-delegation eligibility, are enforced by
		// write_tools()/authority status and must not be mislabeled as provider
		// certification failures.
		$projection = self::adapter_write_projection();
		$blocked = array_values( $projection['blocked'] );

		usort( $blocked, static function ( $a, $b ) {
			return strcmp( isset( $a['ability'] ) ? $a['ability'] : '', isset( $b['ability'] ) ? $b['ability'] : '' );
		} );
		return $blocked;
	}

	private static function adapter_write_projection() {
		$result = array( 'eligible' => array(), 'blocked' => array() );
		if ( ! class_exists( 'MAD4B_SCP_Adapter_Registry' ) ) return $result;
		// Runtime provider eligibility is intentionally more conservative than
		// the immutable transport/catalog caches above. Isolation/certification can
		// settle during rest_api_init, so never freeze this projection while REST
		// registration is still in progress.
		$cacheable = function_exists( 'did_action' )
			&& did_action( 'wp_abilities_api_init' ) > 0
			&& did_action( 'rest_api_init' ) > 0
			&& ( ! function_exists( 'doing_action' ) || ( ! doing_action( 'wp_abilities_api_init' ) && ! doing_action( 'rest_api_init' ) ) );
		if ( $cacheable && is_array( self::$adapter_write_projection_cache ) ) return self::$adapter_write_projection_cache;

		$registry = MAD4B_SCP_Adapter_Registry::instance();
		$registry->register_defaults();
		foreach ( $registry->all() as $adapter ) {
			if ( ! is_object( $adapter ) || ! method_exists( $adapter, 'ability_names' ) ) continue;
			$map = $adapter->ability_names();
			$mutation_candidates = array();
			// `write` is a dedicated adapter surface for mutations that must exist on
			// mad4b-write but must not leak onto mad4b-content or mad4b-admin.
			foreach ( array( 'content', 'admin', 'write' ) as $surface ) {
				$abilities = isset( $map[ $surface ] ) && is_array( $map[ $surface ] ) ? $map[ $surface ] : array();
				foreach ( $abilities as $ability_name ) {
					$ability_name = (string) $ability_name;
					if ( self::registered_mutation_ability( $ability_name ) ) $mutation_candidates[] = $ability_name;
				}
			}
			$mutation_candidates = array_values( array_unique( $mutation_candidates ) );
			if ( empty( $mutation_candidates ) ) continue;

			// An adapter may provide a single, non-authorizing catalog observation.
			// Execution permissions always use the ordinary fresh runtime gate.
			$observation = method_exists( $adapter, 'catalog_write_observation' ) ? $adapter->catalog_write_observation() : array();
			$status = isset( $observation['status'] ) && is_array( $observation['status'] )
				? $observation['status'] : ( method_exists( $adapter, 'status' ) ? $adapter->status() : array() );
			$requires_certification = ! empty( $status['mutation_requires_certification'] );
			$certification = isset( $status['provider_certification'] ) && is_array( $status['provider_certification'] ) ? $status['provider_certification'] : array();
			$provider = method_exists( $adapter, 'provider_key' ) ? sanitize_key( (string) $adapter->provider_key() ) : sanitize_key( (string) $adapter->id() );
			$capability_cataloged = $requires_certification
				&& class_exists( 'MAD4B_SCP_Provider_Compatibility_Certification' )
				&& MAD4B_SCP_Provider_Compatibility_Certification::supports_provider( $provider );
			$capability_projection = $capability_cataloged
				? MAD4B_SCP_Provider_Compatibility_Certification::adapter_mount_projection( $provider, $adapter )
				: array();
			$capability_eligible = array();
			$capability_blocked = array();
			if ( $capability_cataloged ) {
				foreach ( (array) ( $capability_projection['eligible'] ?? array() ) as $entry ) if ( ! empty( $entry['ability'] ) ) $capability_eligible[ (string) $entry['ability'] ] = $entry;
				foreach ( (array) ( $capability_projection['blocked'] ?? array() ) as $entry ) if ( ! empty( $entry['ability'] ) ) $capability_blocked[ (string) $entry['ability'] ] = $entry;
			}
			$legacy_runtime_contract_ok = ! $requires_certification || ! empty( $certification['legacy_runtime_contract_ok'] ) || ! empty( $certification['runtime_contract_ok'] );

			foreach ( $mutation_candidates as $ability_name ) {
				if ( method_exists( $adapter, 'mutation_ability_runtime_eligibility' ) ) {
					$runtime_eligibility = isset( $observation['runtime_eligibility'] ) && is_array( $observation['runtime_eligibility'] )
						&& array_key_exists( $ability_name, $observation['runtime_eligibility'] )
						? $observation['runtime_eligibility'][ $ability_name ]
						: $adapter->mutation_ability_runtime_eligibility( $ability_name );
					if ( true !== $runtime_eligibility ) {
						$code = is_wp_error( $runtime_eligibility ) ? (string) $runtime_eligibility->get_error_code() : 'adapter_runtime_eligibility_unverified';
						$result['blocked'][ $ability_name ] = array(
							'ability' => $ability_name,
							'provider' => $provider,
							'reason' => 'adapter_runtime_capability_not_eligible',
							'runtime_eligibility_code' => $code,
							'violations' => array( $code ),
						);
						continue;
					}
				}
				if ( ! $requires_certification ) {
					$result['eligible'][] = $ability_name;
					continue;
				}
				if ( $capability_cataloged ) {
					if ( isset( $capability_eligible[ $ability_name ] ) ) {
						$result['eligible'][] = $ability_name;
						continue;
					}
					$entry = isset( $capability_blocked[ $ability_name ] ) ? $capability_blocked[ $ability_name ] : array();
					$result['blocked'][ $ability_name ] = array(
						'ability' => $ability_name,
						'provider' => $provider,
						'reason' => 'provider_capability_not_write_eligible',
						'capability_id' => isset( $entry['capability_id'] ) ? (string) $entry['capability_id'] : '',
						'certification_level' => isset( $entry['certification_level'] ) ? (string) $entry['certification_level'] : 'UNKNOWN',
						'runtime_status' => isset( $certification['status'] ) ? (string) $certification['status'] : 'unknown',
						'installed_version' => isset( $certification['installed_version'] ) ? (string) $certification['installed_version'] : '',
						'certified_version' => isset( $certification['certified_version'] ) ? (string) $certification['certified_version'] : '',
						'violations' => array( 'capability_write_certification_required' ),
					);
					continue;
				}
				if ( $legacy_runtime_contract_ok ) {
					$result['eligible'][] = $ability_name;
					continue;
				}
				$violations = class_exists( 'MAD4B_SCP_Provider_Contracts' )
					? MAD4B_SCP_Provider_Contracts::violations_for_status( $certification )
					: array( 'certification_authority_unavailable' );
				$result['blocked'][ $ability_name ] = array(
					'ability' => $ability_name,
					'provider' => $provider,
					'reason' => 'provider_runtime_contract_not_certified',
					'runtime_status' => isset( $certification['status'] ) ? (string) $certification['status'] : 'unknown',
					'installed_version' => isset( $certification['installed_version'] ) ? (string) $certification['installed_version'] : '',
					'certified_version' => isset( $certification['certified_version'] ) ? (string) $certification['certified_version'] : '',
					'violations' => array_values( array_unique( array_map( 'strval', $violations ) ) ),
				);
			}
		}
		$result['eligible'] = array_values( array_unique( $result['eligible'] ) );
		if ( $cacheable ) self::$adapter_write_projection_cache = $result;
		return $result;
	}

	// Resolve structural provider identity; runtime mount/certification remains a separate live authorization gate.
	public static function provider_for_capability_descriptor( $server_id, $ability_name ) {
		$server_id = sanitize_key( (string) $server_id );
		$ability_name = (string) $ability_name;
        // Optional first-party READ descriptors are structural. Resolving one
        // while declared_core_tools is composing the catalog must not invoke
        // provider_for_ability (which builds the catalog again).
        if ( in_array( $server_id, array( 'mad4b-read', 'mad4b-chatgpt' ), true )
            && in_array( $ability_name, self::registered_optional_core_read_names( $server_id ), true ) ) {
            $ability = function_exists( 'wp_get_ability' ) ? wp_get_ability( $ability_name ) : null;
            $meta = is_object( $ability ) && method_exists( $ability, 'get_meta' ) ? $ability->get_meta() : array();
            return true === ( $meta['annotations']['readonly'] ?? null ) ? 'core' : null;
        }
		if ( 'mad4b-write' === $server_id ) {
			if ( in_array( $ability_name, self::core_write_candidates(), true ) && self::registered_mutation_ability( $ability_name ) ) return 'core';
			$candidates = self::registered_adapter_write_candidates();
			if ( isset( $candidates[ $ability_name ] ) && self::registered_mutation_ability( $ability_name ) ) return (string) $candidates[ $ability_name ];
		}
		if ( in_array( $server_id, array( 'mad4b-content', 'mad4b-admin' ), true ) ) {
			// Canonical descriptor identity must not enumerate runtime Write eligibility
			// for every Content/Admin ability. Those live gates still run in
			// provider_for_ability(), original materialization and authorization.
			if ( in_array( $ability_name, self::declared_core_tools( $server_id ), true ) ) return 'core';
			if ( ! class_exists( 'MAD4B_SCP_Adapter_Registry' ) ) return null;
			$registry = MAD4B_SCP_Adapter_Registry::instance();
			$registry->register_defaults();
			$surface = self::surface_for_server( $server_id );
			foreach ( $registry->all() as $adapter ) {
				$map = $adapter->ability_names();
				if ( isset( $map[ $surface ] ) && is_array( $map[ $surface ] ) && in_array( $ability_name, $map[ $surface ], true ) ) {
					return method_exists( $adapter, 'provider_key' ) ? $adapter->provider_key() : sanitize_key( (string) $adapter->id() );
				}
			}
			return null;
		}
		return self::provider_for_ability( $server_id, $ability_name );
	}

}
