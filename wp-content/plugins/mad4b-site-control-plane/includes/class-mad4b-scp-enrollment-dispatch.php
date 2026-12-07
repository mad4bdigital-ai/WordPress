<?php

if ( ! defined( 'ABSPATH' ) ) { exit; }
require_once __DIR__ . '/class-mad4b-scp-governed-ability-census.php';

/**
 * Hardened policy/execution helper for bounded, policy-governed enrollment.
 *
 * Registration of mad4b/enrollment-* is owned exclusively by MAD4B_SCP_Abilities.
 *
 * This is deliberately not a generic remote-admin surface. Only operations
 * already admitted by Remote Operation Parity may be selected, and only when
 * the current catalog says they are:
 * - mounted on mad4b-enrollment,
 * - addressed to the operator role OR the single audited owner-only
 *   staging_write_authority_convergence operation,
 * - remote-parity ready and execution eligible,
 * - Legacy Staging-only operations retain their explicit catalog denial,
 * - New first-party operations require registered Site Profile/Governance proof,
 * - not generic human-decision operations. The owner convergence remains
 *   human-reviewed and must validate exact plan + step-up on the target.
 *
 * Execution additionally requires the dedicated OAuth authority step-up scope,
 * the exact ChatGPT CIMD client, an enrolled administrator, exact
 * catalog registration + dispatch-policy digests, and exact input-schema hash.
 */
final class MAD4B_SCP_Enrollment_Dispatch {
	const CONTRACT = 'mad4b.chatgpt-enrollment-dispatch.v1';
	const DISCOVER_ABILITY = 'mad4b/enrollment-discover';
	const INFO_ABILITY = 'mad4b/enrollment-info';
	const EXECUTE_ABILITY = 'mad4b/enrollment-execute';

	/**
	 * Compact ChatGPT transport projection for the generic bounded dispatcher.
	 *
	 * This remains a compatibility path. Semantically named operations that are
	 * explicitly marked chatgpt_direct_step_up are projected separately so MCP
	 * clients do not have to submit an arbitrary operation_id + nested input
	 * envelope for known-safe maintenance operations.
	 */
	public static function chatgpt_tools() {
		return self::governed_profile_exact() ? array( self::EXECUTE_ABILITY ) : array();
	}

	public static function can_execute( $input = null ) {
		if ( ! current_user_can( 'manage_options' ) ) return new WP_Error( 'mad4b_enrollment_dispatch_admin_required', 'Administrator capability is required.' );
        if ( ! self::governed_profile_exact() ) return new WP_Error(
            'mad4b_enrollment_dispatch_managed_profile_required',
            'Exact enrolled managed Write profile is required for governed dispatch.' );
		$user_id = get_current_user_id();
		if ( $user_id < 1 || ! MAD4B_SCP_Site_Profile::user_is_enrolled( $user_id ) ) {
			return new WP_Error( 'mad4b_enrollment_dispatch_subject_not_enrolled', 'The authenticated administrator is not enrolled in this Site Profile.' );
		}
		if ( self::generic_raw_sql_breakglass_enabled() || ( class_exists( 'MAD4B_SCP_Policy' ) && MAD4B_SCP_Policy::can_breakglass() ) ) {
			return new WP_Error( 'mad4b_enrollment_dispatch_breakglass_denied', 'Breakglass must remain disabled during bounded enrollment dispatch.' );
		}
		if ( ! class_exists( 'MAD4B_SCP_OAuth_Resource_Bridge' ) || ! MAD4B_SCP_OAuth_Resource_Bridge::verified_bearer_active() ) {
			return new WP_Error( 'mad4b_enrollment_dispatch_bearer_required', 'Verified OAuth bearer identity is required.' );
		}
		if ( ! MAD4B_SCP_OAuth_Resource_Bridge::verified_bearer_has_scope( MAD4B_SCP_OAuth_Resource_Bridge::AUTHORITY_STEP_UP_SCOPE ) ) {
			return new WP_Error( 'mad4b_enrollment_dispatch_step_up_scope_required', 'Dedicated governed authority step-up scope is required.' );
		}
		if ( ! class_exists( 'MAD4B_SCP_Local_OAuth_Server' )
			|| ! MAD4B_SCP_OAuth_Resource_Bridge::verified_bearer_client_is( MAD4B_SCP_Local_OAuth_Server::CHATGPT_CIMD_CLIENT_ID ) ) {
			return new WP_Error( 'mad4b_enrollment_dispatch_chatgpt_client_required', 'Enrollment dispatch requires OAuth attribution to the exact ChatGPT CIMD client.' );
		}
		if ( ! is_array( $input ) || empty( $input['operation_id'] ) ) {
			return new WP_Error( 'mad4b_enrollment_dispatch_operation_required', 'A governed operation_id is required.' );
		}
		$operation = self::operation( (string) $input['operation_id'] );
		return is_wp_error( $operation ) ? $operation : true;
	}

    private static function governed_profile_exact() {
        // Environment admission derives from first-party Site Profile and
        // current Governance Policy, never
        // a baked-in Staging/Production blacklist.
        if ( ! class_exists( 'MAD4B_SCP_Site_Profile' )
            || ! class_exists( 'MAD4B_SCP_Policy_Resolution' )
            || ! MAD4B_SCP_Site_Profile::configured()
            || ! MAD4B_SCP_Site_Profile::origin_enrolled()
            || ! MAD4B_SCP_Site_Profile::site_urls_match_enrollment()
            || ! MAD4B_SCP_Site_Profile::managed_runtime_enabled()
            || ! MAD4B_SCP_Site_Profile::write_enabled() ) return false;
        $environment = MAD4B_SCP_Site_Profile::current_environment();
        return MAD4B_SCP_Policy_Resolution::environment_allowed( $environment );
    }

	private static function generic_raw_sql_breakglass_enabled() {
		return class_exists( 'MAD4B_SCP_Governed_Runtime_Gates' ) && MAD4B_SCP_Governed_Runtime_Gates::raw_sql_breakglass_enabled();
	}

	private static function target_ability( $ability_name ) {
		$ability_name = trim( (string) $ability_name );
		if ( '' === $ability_name ) return new WP_Error( 'mad4b_enrollment_dispatch_target_missing', 'Enrollment operation has no target ability.' );
		if ( in_array( $ability_name, array( self::DISCOVER_ABILITY, self::INFO_ABILITY, self::EXECUTE_ABILITY ), true ) ) {
			return new WP_Error( 'mad4b_enrollment_dispatch_recursion_denied', 'Nested enrollment dispatch is not allowed.' );
		}
		if ( ! function_exists( 'wp_has_ability' ) || ! function_exists( 'wp_get_ability' ) || ! wp_has_ability( $ability_name ) ) {
			return new WP_Error( 'mad4b_enrollment_dispatch_target_unavailable', 'Enrollment target ability is not registered in the current runtime.' );
		}
		if ( ! class_exists( 'MAD4B_SCP_Servers' ) || ! MAD4B_SCP_Servers::ability_is_mounted( 'mad4b-enrollment', $ability_name ) ) {
			return new WP_Error( 'mad4b_enrollment_dispatch_target_not_mounted', 'Enrollment target is not mounted on the bounded enrollment surface.' );
		}
		$ability = wp_get_ability( $ability_name );
		if ( ! is_object( $ability ) || ! method_exists( $ability, 'get_meta' ) || ! method_exists( $ability, 'execute' ) ) {
			return new WP_Error( 'mad4b_enrollment_dispatch_target_contract_unavailable', 'Enrollment target does not expose the required Ability contract.' );
		}
		$meta = $ability->get_meta();
		$annotations = isset( $meta['annotations'] ) && is_array( $meta['annotations'] ) ? $meta['annotations'] : array();
		$mcp = isset( $meta['mcp'] ) && is_array( $meta['mcp'] ) ? $meta['mcp'] : array();
		if ( ! array_key_exists( 'readonly', $annotations ) || false !== $annotations['readonly'] ) {
			return new WP_Error( 'mad4b_enrollment_dispatch_read_target_denied', 'Only explicitly mutating enrollment abilities may be dispatched.' );
		}
		if ( 'enrollment' !== ( isset( $mcp['surface'] ) ? (string) $mcp['surface'] : '' ) ) {
			return new WP_Error( 'mad4b_enrollment_dispatch_target_surface_mismatch', 'Enrollment target metadata does not bind the ability to the enrollment surface.' );
		}
		if ( ! array_key_exists( 'generic_remote_admin', $mcp ) || false !== $mcp['generic_remote_admin'] ) {
			return new WP_Error( 'mad4b_enrollment_dispatch_generic_admin_denied', 'Generic remote-admin enrollment targets are not dispatchable.' );
		}
        $governed = 'registered_write_policy_v1' === ( $mcp['governed_operation_policy'] ?? '' )
            && 'policy_governed' === ( $mcp['production_mutation_allowed'] ?? null )
            && 'policy_governed' === ( $mcp['production_allowed'] ?? null )
            && 'registered_operation_policy_v1' === ( $mcp['broker_dispatch_policy'] ?? null );
        if ( $governed ) {
            if ( ! class_exists( 'MAD4B_SCP_Registered_Write_Admission' ) ) {
                return new WP_Error( 'mad4b_enrollment_dispatch_registered_policy_unavailable',
                    'Registered first-party governance policy unavailable.' );
            }
            $admission = MAD4B_SCP_Registered_Write_Admission::preflight( $ability_name );
            if ( is_wp_error( $admission ) || ! is_array( $admission )
                || false !== ( $admission['authorization_issued'] ?? null ) ) {
                return is_wp_error( $admission ) ? $admission
                    : new WP_Error( 'mad4b_enrollment_dispatch_registered_policy_denied',
                        'Registered operation governance did not admit this request.' );
            }
        } elseif ( ! array_key_exists( 'production_mutation_allowed', $mcp )
            || false !== $mcp['production_mutation_allowed'] ) {
            return new WP_Error( 'mad4b_enrollment_dispatch_target_production_denied',
                'Target has no reviewed registered-governance or legacy Staging policy.' );
        }
		return $ability;
	}

    /**
     * Non-authorizing classification for the outer WordPress Ability gate.
     * Determined from the exact current broker operation, NOT caller labels.
     * Legacy operations still require their existing Staging parity gate.
     */
    public static function registered_policy_classification( $input ) {
        if ( ! is_array( $input ) || empty( $input['operation_id'] ) ) {
            return new WP_Error( 'mad4b_enrollment_dispatch_operation_required',
                'Current governed operation identity is required.' );
        }
        $current = self::operation( (string) $input['operation_id'] );
        if ( is_wp_error( $current ) ) return $current;
        $row = $current['row'];
        $governed = 'registered_governance' === ( $row['production_policy'] ?? null )
            && 1 === preg_match( '/^[a-f0-9]{64}$/D',
                (string) ( $row['registered_policy_sha256'] ?? '' ) );
        return array(
            'contract' => 'mad4b.enrollment-registry-policy-classification.v1',
            'operation_id' => (string) $row['operation_id'],
            'policy_class' => $governed ? 'registered_governance' : 'legacy_remote_parity',
            'source' => 'first_party_registered_operation',
            'authorizing' => false, 'mutation_performed' => false,
        );
    }

	public static function input_schema_sha256( $ability ) {
		return self::ability_input_schema_sha256( $ability );
	}

	private static function ability_input_schema_sha256( $ability ) {
		$schema = is_object( $ability ) && method_exists( $ability, 'get_input_schema' ) ? $ability->get_input_schema() : null;
		$json = wp_json_encode( $schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		if ( false === $json ) $json = 'null';
		return hash( 'sha256', $json );
	}

	private static function dispatch_policy_digest( $operation_id, array $row, $input_schema_sha256 ) {
		$payload = array(
			'contract' => self::CONTRACT,
			'operation_id' => (string) $operation_id,
			'registration_digest' => isset( $row['registration_digest'] ) ? (string) $row['registration_digest'] : '',
			'remote_ability' => isset( $row['remote_ability'] ) ? (string) $row['remote_ability'] : '',
			'authority_surface' => isset( $row['authority_surface'] ) ? (string) $row['authority_surface'] : '',
			'remote_caller_role' => isset( $row['remote_caller_role'] ) ? (string) $row['remote_caller_role'] : '',
			'remote_mode' => isset( $row['remote_mode'] ) ? (string) $row['remote_mode'] : '',
			'production_policy' => isset( $row['production_policy'] ) ? (string) $row['production_policy'] : '',
            'registered_policy_sha256' => isset( $row['registered_policy_sha256'] ) ? (string) $row['registered_policy_sha256'] : '',
			'human_decision_required' => ! empty( $row['human_decision_required'] ),
			'remote_registered' => ! empty( $row['remote_registered'] ),
			'execution_eligible' => ! empty( $row['execution_eligible'] ),
			'remote_parity_ready' => ! empty( $row['remote_parity_ready'] ),
			'input_schema_sha256' => strtolower( (string) $input_schema_sha256 ),
		);
		ksort( $payload, SORT_STRING );
		$json = wp_json_encode( $payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		return hash( 'sha256', is_string( $json ) ? $json : '' );
	}

	/**
	 * The one reviewed owner-only bootstrap exception. It is not a generic
	 * waiver for human decisions: the caller must still pass can_execute()
	 * (enrolled Staging administrator + verified ChatGPT OAuth step-up), the
	 * target Ability permission_callback and exact plan-bound confirmation.
	 * Never permit Developer, Breakglass, add-ons, other owner operations,
	 * or a catalog row that merely copies the operation name.
	 */
	private static function owner_staging_write_convergence( $operation_id, array $row ) {
		return class_exists( 'MAD4B_SCP_Remote_Operation_Parity' )
			&& MAD4B_SCP_Remote_Operation_Parity::reviewed_owner_staging_convergence( $operation_id, $row );
	}

	/**
	 * Auto-resolve registered, provenance-verified first-party enrollment Abilities.
	 * Registration is read-only metadata; target permission, OAuth step-up and
	 * exact digest admission still happen inside the existing governed dispatcher.
	 * The synthetic ID is deterministic and collision-resistant, not a grant.
	 */
	private static function dynamic_operations() {
		$operations = array();
		foreach ( MAD4B_SCP_Governed_Ability_Census::eligible() as $name => $candidate ) {
			$id = (string) $candidate['operation_id'];
			$identity = array(
				'contract' => MAD4B_SCP_Governed_Ability_Census::CONTRACT,
				'ability' => $name,
				'owner_intent_only' => ! empty( $candidate['owner_intent_only'] ),
                'broker_dispatch_policy' => (string) $candidate['broker_dispatch_policy'],
                'callback_pair_digest' => (string) $candidate['callback_pair_digest'],
				'first_party_callback_source' => (string) $candidate['source'],
			);
            $registered_governance = ! empty( $candidate['policy_governed'] );
            $policy_sha = '';
            if ( $registered_governance ) {
                $admitted = MAD4B_SCP_Operation_Registry::registered_write_policy( $name );
                if ( ! is_array( $admitted ) || is_wp_error( $admitted ) ) continue;
                $policy_sha = (string) $admitted['operation_sha256'];
            }
			$operations[ $id ] = array(
				'operation_id' => $id, 'feature_id' => 'dynamic_core_enrollment',
                'broker_dispatch_policy' => (string) $candidate['broker_dispatch_policy'],
                'callback_pair_digest' => (string) $candidate['callback_pair_digest'],
                'owner_intent_only' => ! empty( $candidate['owner_intent_only'] ),
				'remote_ability' => $name, 'provider' => 'core',
				'authority_surface' => 'mad4b-enrollment',
				'remote_mode' => 'verified_first_party_oauth_step_up',
				'remote_caller_role' => ! empty( $candidate['owner_intent_only'] ) ? 'owner' : 'enrolled_operator',
				'human_decision_required' => true,
				'production_policy' => $registered_governance ? 'registered_governance' : 'deny',
                'registered_policy_sha256' => $policy_sha, 'remote_registered' => true,
				'execution_eligible' => true, 'remote_parity_ready' => true,
				'trust_class' => 'core', 'registrar_id' => 'mad4b-core',
				'source_plugin' => 'mad4b-site-control-plane',
				'registration_digest' => hash( 'sha256', wp_json_encode( $identity, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) ),
				'capability_tags' => $registered_governance
                    ? array( 'dynamic', 'oauth-step-up', 'registry-policy-governed', 'non-authorizing-discovery' )
                    : array( 'dynamic', 'oauth-step-up', 'staging-only', 'non-authorizing-discovery' ),
                'search_terms' => 'exact_runtime_release_set_v1' === $candidate['broker_dispatch_policy'] ? 'runtime update maintenance recovery' : '',
			);
		}
		ksort( $operations, SORT_STRING );
		return $operations;
	}

	private static function operation( $operation_id, $verified_dynamic = null ) {
		$operation_id = sanitize_key( (string) $operation_id );
		if ( '' === $operation_id || ! class_exists( 'MAD4B_SCP_Remote_Operation_Parity' ) ) {
			return new WP_Error( 'mad4b_enrollment_dispatch_operation_unknown', 'Governed enrollment operation is unknown.' );
		}
		$catalog = MAD4B_SCP_Remote_Operation_Parity::catalog();
		$dynamic = is_array( $verified_dynamic ) ? $verified_dynamic : self::dynamic_operations();
		$verified_first_party = isset( $dynamic[ $operation_id ] );
		if ( $verified_first_party && isset( $catalog[ $operation_id ] ) ) {
			return new WP_Error( 'mad4b_enrollment_dispatch_operation_collision', 'Dynamic and catalog operation identity collision.' );
		}
		if ( ! $verified_first_party && ( ! isset( $catalog[ $operation_id ] ) || ! is_array( $catalog[ $operation_id ] ) ) ) {
			return new WP_Error( 'mad4b_enrollment_dispatch_operation_unknown', 'Governed enrollment operation is not present in the current catalog.' );
		}
		$row = $verified_first_party ? $dynamic[ $operation_id ] : $catalog[ $operation_id ];
        // Obtain the live registered Ability's metadata. A forged row or
        // synthetic policy object must never bypass reviewed first-party
        // callback provenance or the registered operation policy.
        $verified_metadata = array();
        if ( $verified_first_party ) {
            $registered_ability = function_exists( 'wp_get_ability' )
                ? wp_get_ability( (string) ( $row['remote_ability'] ?? '' ) ) : null;
            $metadata = is_object( $registered_ability ) && method_exists( $registered_ability, 'get_meta' )
                ? $registered_ability->get_meta() : array();
            $verified_metadata = is_array( $metadata ) && is_array( $metadata['mcp'] ?? null )
                ? $metadata['mcp'] : array();
        }
        if ( $verified_first_party && (
            ! MAD4B_SCP_Governed_Ability_Census::reviewed_broker_policy(
                (string) ( $row['remote_ability'] ?? '' ), $verified_metadata )
            || (string) ( $row['broker_dispatch_policy'] ?? '' )
                !== (string) ( $verified_metadata['broker_dispatch_policy'] ?? '' )
            || empty( $row['callback_pair_digest'] )
            || empty( $row['human_decision_required'] ) ) ) {
            return new WP_Error( 'mad4b_enrollment_dispatch_policy_not_reviewed',
                'Dynamic broker operation has no reviewed owner-attestation policy.' );
        }
		$ability_name = isset( $row['remote_ability'] ) ? (string) $row['remote_ability'] : '';
		$enrollment_abilities = MAD4B_SCP_Remote_Operation_Parity::enrollment_abilities();
		$owner_convergence = self::owner_staging_write_convergence( $operation_id, $row );
		if ( 'mad4b-enrollment' !== ( isset( $row['authority_surface'] ) ? (string) $row['authority_surface'] : '' )
			|| ( ! $verified_first_party && ! $owner_convergence && 'operator' !== ( isset( $row['remote_caller_role'] ) ? (string) $row['remote_caller_role'] : '' ) )
			|| ( ! $verified_first_party && ! in_array( $ability_name, $enrollment_abilities, true ) )
			|| ( ! $verified_first_party && ! $owner_convergence && ! empty( $row['human_decision_required'] ) )
            || ( $verified_first_party && ! empty( $row['registered_policy_sha256'] )
                ? 'registered_governance' !== ( $row['production_policy'] ?? '' )
                : 'deny' !== ( $row['production_policy'] ?? '' ) )
            || ( 'production' === MAD4B_SCP_Site_Profile::current_environment()
                && 'registered_governance' !== ( $row['production_policy'] ?? '' ) )
			|| empty( $row['remote_registered'] )
			|| empty( $row['execution_eligible'] )
			|| empty( $row['remote_parity_ready'] ) ) {
			return new WP_Error( 'mad4b_enrollment_dispatch_operation_not_eligible', 'Operation is not eligible for non-human-decision ChatGPT enrollment dispatch.' );
		}
		$ability = self::target_ability( $ability_name );
		if ( is_wp_error( $ability ) ) return $ability;
		if ( $verified_first_party && ( $ability_name !== (string) $dynamic[ $operation_id ]['remote_ability']
            || ! hash_equals( (string) $dynamic[ $operation_id ]['callback_pair_digest'],
                (string) $row['callback_pair_digest'] ) ) ) {
			return new WP_Error( 'mad4b_enrollment_dispatch_verified_candidate_drift', 'Verified first-party enrollment registration changed.' );
		}
		if ( $owner_convergence ) {
			$meta = $ability->get_meta();
			$mcp = isset( $meta['mcp'] ) && is_array( $meta['mcp'] ) ? $meta['mcp'] : array();
			if ( empty( $mcp['chatgpt_direct_step_up'] )
				|| empty( $mcp['exact_chatgpt_client_required'] )
				|| 'mad4b.staging-write-authority-convergence.v1' !== (string) ( $mcp['mad4b_staging_write_authority_convergence'] ?? '' ) ) {
				return new WP_Error( 'mad4b_enrollment_dispatch_owner_step_up_contract_missing', 'Exact owner step-up target contract is required.' );
			}
		}
		$schema_sha = self::ability_input_schema_sha256( $ability );
		$row['operation_id'] = $operation_id;
		$row['input_schema_sha256'] = $schema_sha;
		$row['dispatch_policy_digest'] = self::dispatch_policy_digest( $operation_id, $row, $schema_sha );
		return array( 'row' => $row, 'ability' => $ability );
	}

	/**
	 * Read-only, bounded preflight. Structural catalog eligibility is NOT
	 * equivalent to permission, current-build or Host/editor readiness.
	 * Does not invoke the target Ability or emit OAuth credentials.
	 */
	public static function managed_skills_preflight_from_signals( $signals ) {
		$signals = is_array( $signals ) ? $signals : array();
		$blockers = array();
		$ready_map = array(
			'staging_profile_ready' => 'site_profile_not_authoritative_staging',
			'skills_enabled' => 'skills_disabled_for_site',
			'editor_enabled' => 'managed_skills_editor_disabled',
			'registry_available' => 'skill_registry_unavailable',
			'remote_services_available' => 'skill_services_unavailable',
			'no_active_lock' => 'managed_skills_operation_in_progress',
			'current_build_identity_ready' => 'exact_build_identity_unverified',
		);
		foreach ( $ready_map as $key => $reason ) {
			if ( true !== ( isset( $signals[ $key ] ) ? $signals[ $key ] : null ) ) $blockers[] = $reason;
		}
		$next = 'confirm_exact_plan_then_verify_target_permission';
		if ( in_array( 'site_profile_not_authoritative_staging', $blockers, true ) ) $next = 'review_exact_staging_site_profile';
		elseif ( in_array( 'managed_skills_editor_disabled', $blockers, true ) ) $next = 'authorize_host_to_enable_staging_skills_editor';
		elseif ( in_array( 'managed_skills_operation_in_progress', $blockers, true ) ) $next = 'read_existing_operation_checkpoint_no_retry';
		elseif ( in_array( 'exact_build_identity_unverified', $blockers, true ) ) $next = 'repair_exact_build_provenance_not_bypass';
		elseif ( ! empty( $blockers ) ) $next = 'resolve_structural_skills_prerequisites';
		return array(
			'contract' => 'mad4b.enrollment-skills-preflight.v1',
			'operation_id' => 'managed_skills_reconciliation',
			'next_safe_action' => $next,
			'state' => empty( $blockers ) ? 'structurally_ready' : 'blocked',
			'structurally_ready' => empty( $blockers ),
			'blockers' => $blockers,
			'authorization_performed' => false,
			'permission_evaluated' => false,
			'execution_performed' => false,
			'mutation_performed' => false,
			'production_mutation_allowed' => false,
			'per_request_oauth_step_up_unverified' => true,
			'operator_instruction' => empty( $blockers )
				? 'Check exact OAuth step-up and target permission in the invoking request, then perform one fenced operation and verify its checkpoint.'
				: 'Resolve the stated site, editor, build or operation-lock prerequisite before obtaining fresh exact-operation receipts. Do not blindly retry.',
		);
	}

	/**
	 * Pure, permission-only projection for one request. A positive result
	 * NEVER grants rights or proves that a future execution will succeed.
	 * Do not leak bearer tokens, client identifiers or transport fingerprints.
	 */
	public static function managed_skills_permission_model( $transport, $evaluated, $allowed, $error_code = '' ) {
		$on_chatgpt = 'mad4b-chatgpt' === (string) $transport;
		$evaluated = true === $evaluated && $on_chatgpt;
		$allowed = true === $allowed && $evaluated;
		$code = '';
		if ( $evaluated && ! $allowed ) {
			$code = preg_replace( '/[^a-z0-9_]/', '', strtolower( (string) $error_code ) );
			// Return known guard codes ONLY. Unknown third-party WP_Error
			// identifiers can contain private data even after sanitization.
			$known = array(
				'mad4b_remote_operation_admin_required',
				'mad4b_remote_operation_bearer_required',
				'mad4b_remote_operation_profile_missing',
				'mad4b_remote_operation_staging_only',
				'mad4b_remote_operation_origin_mismatch',
				'mad4b_remote_operation_subject_not_enrolled',
				'mad4b_remote_operation_step_up_scope_required',
				'mad4b_remote_operation_chatgpt_client_required',
				'request_guard_unavailable',
				'request_guard_failed',
			);
			if ( ! in_array( $code, $known, true ) ) $code = 'request_permission_denied_unclassified';
			$code = substr( $code, 0, 96 );
		}
		$next = 'inspect_current_transport_and_oauth_step_up';
		if ( $allowed ) $next = 'confirm_exact_plan_and_revalidate_before_execution';
		elseif ( 'mad4b_remote_operation_step_up_scope_required' === $code ) $next = 'reauthorize_chatgpt_authority_step_up_scope';
		elseif ( 'mad4b_remote_operation_chatgpt_client_required' === $code ) $next = 'review_exact_chatgpt_cimd_oauth_client_attribution';
		elseif ( 'mad4b_remote_operation_subject_not_enrolled' === $code ) $next = 'review_site_profile_subject_enrollment';
		elseif ( 'mad4b_remote_operation_bearer_required' === $code ) $next = 'reauthorize_oauth_bearer';
		elseif ( 'mad4b_remote_operation_admin_required' === $code ) $next = 'review_enrolled_wordpress_administrator';
		elseif ( 'mad4b_remote_operation_profile_missing' === $code ) $next = 'review_exact_site_enrollment';
		elseif ( 'mad4b_remote_operation_origin_mismatch' === $code ) $next = 'review_site_profile_origin_binding';
		elseif ( 'mad4b_remote_operation_staging_only' === $code ) $next = 'verify_exact_staging_environment_not_production';
		return array(
			'contract' => 'mad4b.enrollment-request-permission-preflight.v1',
			'state' => ! $evaluated ? 'not_evaluated' : ( $allowed ? 'request_permission_observed' : 'request_permission_blocked' ),
			'evaluated_current_request' => $evaluated,
			'permission_observed' => $allowed,
			'blocker_code' => $code,
			'next_safe_action' => $next,
			'same_request_only' => true,
			'execution_authorized' => false,
			'execution_performed' => false,
			'authority_granted' => false,
			'mutation_performed' => false,
			'production_mutation_allowed' => false,
			'blind_retry_allowed' => false,
		);
	}

	/**
	 * Explicit info-only request-local guard. Never call from tools/list,
	 * passive admin routes or the global operation discovery inventory.
	 */
	private static function live_managed_skills_permission_preflight() {
		$server = class_exists( 'MAD4B_SCP_Transport_Context', false )
			&& method_exists( 'MAD4B_SCP_Transport_Context', 'current_server_id' )
			? (string) MAD4B_SCP_Transport_Context::current_server_id() : '';
		if ( 'mad4b-chatgpt' !== $server ) {
			return self::managed_skills_permission_model( $server, false, false );
		}
		if ( ! class_exists( 'MAD4B_SCP_Remote_Operation_Parity', false )
			|| ! method_exists( 'MAD4B_SCP_Remote_Operation_Parity', 'can_execute_chatgpt_direct_step_up' ) ) {
			return self::managed_skills_permission_model( $server, true, false, 'request_guard_unavailable' );
		}
		try {
			$allowed = MAD4B_SCP_Remote_Operation_Parity::can_execute_chatgpt_direct_step_up();
			if ( is_wp_error( $allowed ) ) {
				return self::managed_skills_permission_model( $server, true, false, $allowed->get_error_code() );
			}
			return self::managed_skills_permission_model( $server, true, true === $allowed );
		} catch ( Throwable $error ) {
			return self::managed_skills_permission_model( $server, true, false, 'request_guard_failed' );
		}
	}

	/**
	 * A typed, read-only OAuth preflight for owner step-up operations.
	 *
	 * Enrollment Info previously reported 'ready_for_exact_owner_decision'
	 * while concealing that the actual ChatGPT bearer only had read scope.
	 * A subsequently invoked mutation then failed as an opaque MCP error.
	 * This interrogates only the current authenticated request; it never
	 * mints a credential, sets an approval, or bypasses a target permission.
	 */
	private static function owner_step_up_permission_preflight( $operation_id ) {
		$server = class_exists( 'MAD4B_SCP_Transport_Context', false )
			&& method_exists( 'MAD4B_SCP_Transport_Context', 'current_server_id' )
			? (string) MAD4B_SCP_Transport_Context::current_server_id() : '';
		$result = array(
			'contract' => 'mad4b.enrollment-owner-step-up-preflight.v1',
			'operation_id' => (string) $operation_id,
			'state' => 'not_evaluated',
			'evaluated_current_request' => false,
			'permission_observed' => false,
			'blocker_code' => '',
			'next_safe_action' => 'inspect_current_transport_and_oauth_step_up',
			'step_up_scope_required' => MAD4B_SCP_OAuth_Resource_Bridge::AUTHORITY_STEP_UP_SCOPE,
			// Parent scope and the exact owner target permission are different
			// gates. Neither is an execution ticket or a durable owner decision.
			'target_permission_state' => 'not_evaluated',
			'target_permission_blocker' => '',
			'execution_authorized' => false,
			'owner_decision_recorded' => false,
			'mutation_performed' => false,
			'blind_retry_allowed' => false,
			'same_request_only' => true,
		);
		if ( 'mad4b-chatgpt' !== $server ) return $result;
		$result['evaluated_current_request'] = true;
		try {
			$allowed = self::can_execute( array( 'operation_id' => $operation_id ) );
			if ( true === $allowed ) {
				$result['state'] = 'request_permission_observed';
				$result['permission_observed'] = true;
				$result['next_safe_action'] = 'confirm_fresh_exact_owner_plan_then_step_up_execute_once';
				// Check the exact owner target's read-only permission predicate,
				// but never call its execute callback, audit writer or claim path.
				if ( 'core_step_up_mad4b_staging_write_owner_attest_2cc8769d389d' === $operation_id ) {
					if ( ! class_exists( 'MAD4B_SCP_Staging_Write_Owner_Intent', false )
						|| ! method_exists( 'MAD4B_SCP_Staging_Write_Owner_Intent', 'can_remote_attest' ) ) {
						$result['target_permission_state'] = 'target_guard_unavailable';
						$result['next_safe_action'] = 'inspect_exact_owner_target_registration';
						return $result;
					}
					$target = MAD4B_SCP_Staging_Write_Owner_Intent::can_remote_attest();
					if ( true === $target ) {
						$result['target_permission_state'] = 'target_permission_observed';
					} else {
						// Errors from arbitrary callbacks are not exposed to the MCP
						// read channel; return only the reviewed owner guard codes.
						$code = is_wp_error( $target ) ? (string) $target->get_error_code() : '';
						$known = array(
							'mad4b_staging_owner_not_explicitly_enrolled',
							'mad4b_staging_owner_oauth_step_up_required',
							'mad4b_staging_owner_chatgpt_client_required',
							'mad4b_staging_owner_identity_missing',
							'mad4b_staging_owner_oauth_subject_required',
						);
						$result['target_permission_state'] = 'target_permission_blocked';
						$result['target_permission_blocker'] = in_array( $code, $known, true )
							? $code : 'target_permission_denied_unclassified';
						$result['next_safe_action'] = 'inspect_exact_owner_target_permission';
					}
				}
				if ( 'staging_write_grant_reconciliation' === $operation_id ) {
					// This is a read-only guard. It never executes the grant writer.
					$target = class_exists( 'MAD4B_SCP_Staging_Write_Grant_Reconciliation' )
						? MAD4B_SCP_Staging_Write_Grant_Reconciliation::can_reconcile_staging( null )
						: new WP_Error( 'mad4b_grant_reconcile_alias_unavailable', 'Target unavailable.' );
					$result['target_permission_state'] = true === $target
						? 'target_permission_observed' : 'target_permission_blocked';
					if ( true !== $target ) {
						$code = is_wp_error( $target ) ? sanitize_key( (string) $target->get_error_code() ) : '';
						$known = array(
							'mad4b_grant_reconcile_bearer_required',
							'mad4b_grant_reconcile_step_up_scope_required',
							'mad4b_grant_reconcile_chatgpt_client_required',
							'mad4b_grant_reconcile_subject_not_enrolled',
							'mad4b_grant_reconcile_alias_staging_only',
							'mad4b_grant_reconcile_admin_required',
							'mad4b_grant_reconcile_mutation_gate_disabled',
							'mad4b_grant_reconcile_write_disabled',
							'mad4b_grant_reconcile_profile_not_exact',
							'mad4b_grant_reconcile_https_required',
							'mad4b_grant_reconcile_canonical_agent_required',
							'mad4b_grant_reconcile_breakglass_enabled',
						);
						$result['target_permission_blocker'] = in_array( $code, $known, true ) ? $code : 'target_permission_denied_unclassified';
						$result['next_safe_action'] = 'repair_exact_target_permission_before_write';
					}
					return $result;
				}
				return $result;
			}
			$code = is_wp_error( $allowed ) ? (string) $allowed->get_error_code() : '';
			$next = array(
				'mad4b_enrollment_dispatch_step_up_scope_required' => 'reauthorize_chatgpt_authority_step_up_scope',
				'mad4b_enrollment_dispatch_bearer_required' => 'reauthorize_oauth_bearer',
				'mad4b_enrollment_dispatch_chatgpt_client_required' => 'review_exact_chatgpt_cimd_oauth_client_attribution',
				'mad4b_enrollment_dispatch_subject_not_enrolled' => 'review_site_profile_subject_enrollment',
				'mad4b_enrollment_dispatch_admin_required' => 'review_enrolled_wordpress_administrator',
				'mad4b_enrollment_dispatch_staging_profile_required' => 'review_exact_staging_site_profile',
				'mad4b_enrollment_dispatch_breakglass_denied' => 'keep_breakglass_disabled',
			);
			$result['state'] = 'request_permission_blocked';
			$result['blocker_code'] = isset( $next[ $code ] ) ? $code : 'request_permission_denied_unclassified';
			$result['next_safe_action'] = isset( $next[ $code ] ) ? $next[ $code ] : 'inspect_current_transport_and_oauth_step_up';
		} catch ( Throwable $error ) {
			$result['state'] = 'request_permission_blocked';
			$result['blocker_code'] = 'request_permission_guard_failed';
		}
		return $result;
	}

	private static function live_managed_skills_preflight() {
		// In partially loaded/isolated environments, never infer a
		// Staging grant from the presence of a class without the status API.
		$profile = class_exists( 'MAD4B_SCP_Site_Profile', false )
			&& method_exists( 'MAD4B_SCP_Site_Profile', 'status' )
			? MAD4B_SCP_Site_Profile::status() : array();
		$profile = is_array( $profile ) ? $profile : array();
		$skills_available = class_exists( 'MAD4B_SCP_Skill_Registry', false );
		$runtime = array();
		try {
			$runtime = class_exists( 'MAD4B_SCP_Live_Acceptance_Observer', false )
				? MAD4B_SCP_Live_Acceptance_Observer::build_provenance_identity_status() : array();
		} catch ( Throwable $error ) {
			// A failed read may block a plan; it must not crash discovery.
			$runtime = array();
		}
		$runtime = is_array( $runtime ) ? $runtime : array();
		// Inspect only the bounded persisted lease, never file scanning,
		// recursive provider discovery, or a write on tools/list.
        if ( ! class_exists( 'MAD4B_SCP_Managed_Skills_Lease', false ) ) require_once __DIR__ . '/class-mad4b-scp-managed-skills-lease.php';
        $lease = MAD4B_SCP_Managed_Skills_Lease::status( 'mad4b_scp_remote_skills_reconciliation_lock_v1' );
        // Invalid or unreadable lock evidence must not appear as an idle worker.
        $lock_active = false !== $lease['active'];
		return self::managed_skills_preflight_from_signals( array(
			'staging_profile_ready' => true === ( $profile['authority_ready'] ?? null )
				&& 'staging' === ( $profile['environment'] ?? null ),
			'skills_enabled' => true === ( $profile['skills_enabled'] ?? null ),
			'editor_enabled' => $skills_available && true === MAD4B_SCP_Skill_Registry::editor_enabled(),
			'registry_available' => $skills_available,
			'remote_services_available' => class_exists( 'MAD4B_SCP_Skill_Seeder', false )
				&& class_exists( 'MAD4B_SCP_Skill_Provider_Discovery', false )
				&& class_exists( 'MAD4B_SCP_Skill_Runtime_Certification', false ),
			'no_active_lock' => ! $lock_active,
			'current_build_identity_ready' => true === ( $runtime['identity_ready'] ?? null ),
		) );
	}

	private static function eligible_operations() {
		if ( ! class_exists( 'MAD4B_SCP_Remote_Operation_Parity' ) ) return array();
		$eligible = array();
		$catalog = MAD4B_SCP_Remote_Operation_Parity::catalog();
		$dynamic = self::dynamic_operations();
		foreach ( array_keys( $catalog + $dynamic ) as $operation_id ) {
			$current = self::operation( $operation_id, $dynamic );
			if ( is_wp_error( $current ) ) continue;
			$eligible[ $operation_id ] = $current['row'];
		}
		ksort( $eligible, SORT_STRING );
		return $eligible;
	}

	private static function query_matches( $query, $haystack ) {
		$query = strtolower( trim( (string) $query ) );
		if ( '' === $query ) return true;
		$tokens = preg_split( '/[^a-z0-9]+/', $query, -1, PREG_SPLIT_NO_EMPTY );
		if ( ! is_array( $tokens ) || empty( $tokens ) ) return true;
		foreach ( array_values( array_unique( $tokens ) ) as $token ) {
			if ( false === strpos( (string) $haystack, (string) $token ) ) return false;
		}
		return true;
	}

	public static function discover( $input = array() ) {
		$input = is_array( $input ) ? $input : array();
		$query = isset( $input['query'] ) ? strtolower( trim( sanitize_text_field( (string) $input['query'] ) ) ) : '';
		$limit = isset( $input['limit'] ) ? max( 1, min( 100, absint( $input['limit'] ) ) ) : 50;
		$items = array();
		foreach ( self::eligible_operations() as $operation_id => $row ) {
			$haystack = strtolower( implode( ' ', array(
				$operation_id,
				isset( $row['feature_id'] ) ? (string) $row['feature_id'] : '',
				isset( $row['remote_ability'] ) ? (string) $row['remote_ability'] : '',
				isset( $row['provider'] ) ? (string) $row['provider'] : '',
				isset( $row['executor'] ) ? (string) $row['executor'] : '',
                isset( $row['search_terms'] ) ? (string) $row['search_terms'] : '',
				isset( $row['remote_mode'] ) ? (string) $row['remote_mode'] : '',
			) ) );
			if ( ! self::query_matches( $query, $haystack ) ) continue;
			if ( 'managed_skills_reconciliation' === $operation_id ) {
				$row['execution_preflight'] = self::live_managed_skills_preflight();
			}
			// An exact intent query returns the whole ready-to-present owner journey,
			// without requiring separate discovery and manual digest copying.
			// Broad enumeration remains cheap and never prepares privileged actions.
			if ( 'staging_write_authority_convergence' === $operation_id
				&& in_array( $query, array( 'staging_write_authority_convergence',
					'staging write authority convergence' ), true ) ) {
				$row['guided_handoff'] = self::guided_write_handoff( $row );
			}
			$items[ $operation_id ] = $row;
			if ( count( $items ) >= $limit ) break;
		}
		return array(
			'contract' => self::CONTRACT,
			'query' => $query,
			'count' => count( $items ),
			'operations' => $items,
			'generic_human_decision_operations_excluded' => true,
			'owner_step_up_exception' => 'registered_first_party_step_up_only',
			'dynamic_verified_first_party_count' => count( self::dynamic_operations() ),
			'production_mutation_allowed' => false,
			'breakglass_included' => false,
			'read_only' => true,
			'mutation_performed' => false,
		);
	}

	/** Compact, no-mutation post-transport-error checkpoint observation. */
	private static function managed_skills_checkpoint_handoff() {
		if ( ! class_exists( 'MAD4B_SCP_Remote_Operation_Parity' )
			|| ! method_exists( 'MAD4B_SCP_Remote_Operation_Parity', 'managed_skills_reconciliation_status' ) ) {
			return array( 'state' => 'status_unavailable', 'read_only' => true, 'blind_retry_allowed' => false );
		}
		try {
			$raw = MAD4B_SCP_Remote_Operation_Parity::managed_skills_reconciliation_status();
			if ( ! is_array( $raw ) ) throw new UnexpectedValueException( 'invalid_checkpoint_status' );
			$checkpoint = isset( $raw['checkpoint'] ) && is_array( $raw['checkpoint'] ) ? $raw['checkpoint'] : array();
			return array(
				'contract' => 'mad4b.enrollment-checkpoint-handoff.v1',
				'state' => isset( $raw['state'] ) ? sanitize_key( (string) $raw['state'] ) : 'unverified',
				'current_identity' => true === ( $raw['checkpoint_identity_current'] ?? null ),
				'checkpoint_ready' => true === ( $raw['ready'] ?? null ),
				'operation_id' => isset( $checkpoint['operation_id'] ) ? (string) $checkpoint['operation_id'] : '',
				'stage' => isset( $checkpoint['stage'] ) ? sanitize_key( (string) $checkpoint['stage'] ) : '',
				'seed_cursor' => isset( $checkpoint['seed_cursor'] ) ? (int) $checkpoint['seed_cursor'] : null,
				'lock_active' => is_bool( $raw['lock']['active'] ?? null ) ? $raw['lock']['active'] : null,
				'lock_state' => is_string( $raw['lock']['state'] ?? null ) ? $raw['lock']['state'] : 'UNVERIFIED',
				'resume_eligible_after_fresh_permission' => true === ( $raw['resume_eligible_after_fresh_permission'] ?? null ),
				'normal_batch_pause' => true === ( $raw['normal_batch_pause'] ?? null ),
				'blind_retry_allowed' => false,
				'next_action' => isset( $raw['next_action'] ) ? sanitize_key( (string) $raw['next_action'] ) : 'inspect_exact_checkpoint',
				'read_only' => true, 'mutation_performed' => false,
			);
		} catch ( Throwable $error ) {
			return array( 'state' => 'checkpoint_observation_failed', 'read_only' => true,
				'blind_retry_allowed' => false, 'raw_exception_exposed' => false );
		}
	}


	/**
	 * One bounded, read-only owner journey. The write executor still validates
	 * every digest, OAuth step-up, owner decision, signed receipt and site grant.
	 * The returned envelope is a proposed request, never an authorization.
	 */
	private static function guided_write_handoff_model( array $row, $handshake, $prior, $latest ) {
		$base = array(
			'contract' => 'mad4b.enrollment-guided-write-handoff.v1',
			'operation_id' => 'staging_write_authority_convergence',
			'server' => 'mad4b-enrollment',
			'method' => 'mad4b/enrollment-execute',
			'authority_scope' => 'write_only',
			'production_mutation_allowed' => false,
			'developer_included' => false,
			'breakglass_included' => false,
			'owner_decision_required' => false,
			'step_up_scope_required' => 'mad4b:authority:step-up',
			'automatic_execution' => false,
			'blind_retry_allowed' => false,
			'read_only' => true,
			'mutation_performed' => false,
		);
		if ( ! is_array( $handshake ) ) return $base + array(
			'state' => 'handshake_unavailable', 'next_action' => 'refresh_exact_site_handshake' );
		if ( ! empty( $handshake['already_current'] ) ) {
			// Current grants prove current authority, not the outcome of a
			// previous invocation. Never hide an uncertain journal behind ready.
			$latest_state = is_array( $latest ) ? (string) ( $latest['state'] ?? '' ) : '';
			if ( ! in_array( $latest_state, array( 'NO_CURRENT_OPERATION_POINTER', 'VERIFIED' ), true ) )
				return $base + array(
					'state' => 'prior_operation_requires_reconciliation',
					'authority_current' => true,
					'latest_site_operation_state' => $latest_state,
					'next_action' => 'read_owner_intent_and_exact_operation_journal_no_replay',
				);
			return $base + array( 'state' => 'already_current', 'authority_current' => true,
				'latest_site_operation_state' => $latest_state,
				'next_action' => 'readback_current_write_authority' );
		}
		if ( empty( $handshake['ready_to_apply'] ) || ! empty( $handshake['hard_blockers'] ) )
			return $base + array(
				'state' => 'prerequisites_blocked', 'next_action' => 'inspect_exact_site_blockers',
				'blockers' => isset( $handshake['hard_blockers'] ) && is_array( $handshake['hard_blockers'] )
					? array_slice( array_values( $handshake['hard_blockers'] ), 0, 12 ) : array() );
		$prior_state = is_array( $prior ) && isset( $prior['state'] ) ? (string) $prior['state'] : '';
		$latest_state = is_array( $latest ) && isset( $latest['state'] ) ? (string) $latest['state'] : '';
		if ( 'UNVERIFIED_OR_UNAVAILABLE' !== $prior_state
			|| ! in_array( $latest_state, array( 'NO_CURRENT_OPERATION_POINTER', 'VERIFIED' ), true ) ) {
			return $base + array(
				'state' => 'prior_operation_requires_reconciliation',
				'next_action' => 'read_owner_intent_and_exact_operation_journal_no_replay',
				'prior_operation_state' => $prior_state,
				'latest_site_operation_state' => $latest_state,
			);
		}
		$apply = isset( $handshake['exact_apply'] ) && is_array( $handshake['exact_apply'] )
			? $handshake['exact_apply'] : array();
		$hashes = array( 'expected_plan_sha256', 'expected_build_fingerprint',
			'expected_package_manifest_digest', 'expected_profile_digest', 'owner_review_digest' );
		foreach ( $hashes as $key ) {
			if ( ! isset( $apply[ $key ] ) || ! is_string( $apply[ $key ] )
				|| 1 !== preg_match( '/^[a-f0-9]{64}$/D', $apply[ $key ] ) )
				return $base + array( 'state' => 'invalid_plan_evidence',
					'next_action' => 'refresh_exact_site_handshake' );
		}
		if ( ! isset( $apply['expected_source_commit_sha'] ) || ! is_string( $apply['expected_source_commit_sha'] )
			|| 1 !== preg_match( '/^[a-f0-9]{40}$/D', $apply['expected_source_commit_sha'] )
			|| ! isset( $apply['expected_site_uuid'] ) || ! is_string( $apply['expected_site_uuid'] )
			|| 1 !== preg_match( '/^[a-f0-9-]{36}$/D', $apply['expected_site_uuid'] )
			|| empty( $apply['expected_artifact_identity'] )
			|| ! is_string( $apply['expected_artifact_identity'] )
			|| strlen( $apply['expected_artifact_identity'] ) > 191
			|| ! isset( $apply['expected_profile_revision'] )
			|| ! is_int( $apply['expected_profile_revision'] ) || $apply['expected_profile_revision'] < 1
			|| ! isset( $apply['confirmation'] )
			|| 'ENABLE GOVERNED STAGING WRITE AUTHORITY' !== $apply['confirmation'] )
			return $base + array( 'state' => 'invalid_plan_evidence',
				'next_action' => 'refresh_exact_site_handshake' );
		// Never accept an unreviewed operation row or a stale dispatch digest.
		foreach ( array( 'registration_digest', 'dispatch_policy_digest',
			'input_schema_sha256' ) as $key ) {
			if ( ! isset( $row[ $key ] ) || ! is_string( $row[ $key ] )
				|| 1 !== preg_match( '/^[a-f0-9]{64}$/D', $row[ $key ] ) )
				return $base + array( 'state' => 'invalid_route_evidence',
					'next_action' => 'refresh_enrollment_info' );
		}
		if ( 'mad4b/staging-write-authority-convergence-apply' !== ( $row['remote_ability'] ?? '' )
			|| 'mad4b-enrollment' !== ( $row['authority_surface'] ?? '' )
			|| 'deny' !== ( $row['production_policy'] ?? '' )
			|| 'owner' !== ( $row['remote_caller_role'] ?? '' )
			|| empty( $row['human_decision_required'] )
			|| empty( $row['execution_eligible'] ) || empty( $row['remote_parity_ready'] ) )
			return $base + array( 'state' => 'route_not_authorized',
				'next_action' => 'refresh_enrollment_info' );
		return array_replace( $base, array(
			'state' => 'ready_for_exact_owner_decision',
			'owner_decision_required' => true,
			'next_action' => 'present_exact_site_owner_consent_then_step_up_once',
			'owner_confirmation' => 'AUTHORIZE EXACT STAGING WRITE CONVERGENCE',
			'execution_after_owner_decision' => 'one_governed_enrollment_dispatch',
			'readback_after_execution' => 'new_request_write_runtime_certification_and_candidate_binding',
			'prepared_request' => array(
				'operation_id' => 'staging_write_authority_convergence',
				'expected_registration_digest' => $row['registration_digest'],
				'expected_dispatch_policy_digest' => $row['dispatch_policy_digest'],
				'expected_input_schema_sha256' => $row['input_schema_sha256'],
				'input' => $apply,
			),
		) );
	}

	private static function guided_write_handoff( array $row ) {
		if ( ! class_exists( 'MAD4B_SCP_Staging_Write_Authority_Convergence' )
			|| ! class_exists( 'MAD4B_SCP_Staging_Operation_Journal' ) )
			return self::guided_write_handoff_model( $row, null, null, null );
		try {
			$handshake = MAD4B_SCP_Staging_Write_Authority_Convergence::handshake();
			if ( is_wp_error( $handshake ) || ! is_array( $handshake ) )
				return self::guided_write_handoff_model( $row, null, null, null );
			if ( ! empty( $handshake['already_current'] ) ) {
				// The handshake already contains its exact site identity. Inspect
				// one bounded journal pointer without rebuilding the full plan.
				$site_uuid = (string) ( $handshake['exact_apply']['expected_site_uuid'] ?? '' );
				$latest = MAD4B_SCP_Staging_Operation_Journal::latest( $site_uuid );
				return self::guided_write_handoff_model( $row, $handshake, null, $latest );
			}
			if ( empty( $handshake['ready_to_apply'] ) )
				return self::guided_write_handoff_model( $row, $handshake, null, null );
			$plan = MAD4B_SCP_Staging_Write_Authority_Convergence::plan();
			if ( is_wp_error( $plan ) || ! is_array( $plan ) )
				return self::guided_write_handoff_model( $row, null, null, null );
			$prior = MAD4B_SCP_Staging_Operation_Journal::inspect_plan( $plan );
			$latest = MAD4B_SCP_Staging_Operation_Journal::latest( (string) ( $plan['site_uuid'] ?? '' ) );
			return self::guided_write_handoff_model( $row, $handshake, $prior, $latest );
		} catch ( Throwable $error ) {
			return self::guided_write_handoff_model( $row, null, null, null );
		}
	}

	public static function info( $input ) {
		$operation_id = isset( $input['operation_id'] ) ? (string) $input['operation_id'] : '';
		$current = self::operation( $operation_id );
		if ( is_wp_error( $current ) ) return $current;
		$row = $current['row'];
		$ability = $current['ability'];
		return array(
			'contract' => self::CONTRACT,
			'operation_id' => $row['operation_id'],
			'remote_ability' => $row['remote_ability'],
			'registration_digest' => $row['registration_digest'],
			'dispatch_policy_digest' => $row['dispatch_policy_digest'],
			'input_schema_sha256' => $row['input_schema_sha256'],
			'input_schema' => method_exists( $ability, 'get_input_schema' ) ? $ability->get_input_schema() : null,
			'operation' => $row,
			// Operator can recover from a lost MCP mutation response using the
			// same stable Enrollment Info tool, without a second expensive
			// catalog projection or any replay of the target write.
			'guided_handoff' => 'staging_write_authority_convergence' === $operation_id
				? self::guided_write_handoff( $row ) : null,
			'checkpoint_handoff' => 'managed_skills_reconciliation' === $operation_id
				? self::managed_skills_checkpoint_handoff() : array( 'state' => 'independent_plan_required', 'read_only' => true ),
			'execution_preflight' => 'managed_skills_reconciliation' === $operation_id
				? self::live_managed_skills_preflight() : null,
			'request_permission_preflight' => 'managed_skills_reconciliation' === $operation_id
				? self::live_managed_skills_permission_preflight()
				: ( in_array( $operation_id, array(
					'core_step_up_mad4b_staging_write_owner_attest_2cc8769d389d',
					'staging_write_authority_convergence',
					// Exact Staging-only grant retirement is also step-up gated.
					// Read current authenticated permission without invoking a write.
					'staging_write_grant_reconciliation',
				), true ) ? self::owner_step_up_permission_preflight( $operation_id ) : null ),
			'step_up_scope_required' => MAD4B_SCP_OAuth_Resource_Bridge::AUTHORITY_STEP_UP_SCOPE,
			'human_decision_required' => ! empty( $row['human_decision_required'] ),
			'production_mutation_allowed' => false,
			'breakglass_included' => false,
			'read_only' => true,
			'mutation_performed' => false,
		);
	}

	/**
	 * MCP wire-safe outcome for immutable, pre-child plan drift only.
	 *
	 * Permission callbacks/OAuth remain unchanged; this does not authorize,
	 * execute, or retry any child operation. The internal execute() API keeps
	 * returning WP_Error for existing WordPress callers and tests.
	 */
	public static function execute_for_mcp( $input ) {
		$input = is_array( $input ) ? $input : array();
		$operation_id = isset( $input['operation_id'] ) ? (string) $input['operation_id'] : '';
		$current = self::operation( $operation_id );
		if ( is_wp_error( $current ) ) return $current;
		$row = $current['row'];
		$checks = array(
			'expected_registration_digest' => array( 'registration_digest', 'mad4b_enrollment_dispatch_registration_drift' ),
			'expected_dispatch_policy_digest' => array( 'dispatch_policy_digest', 'mad4b_enrollment_dispatch_policy_drift' ),
			'expected_input_schema_sha256' => array( 'input_schema_sha256', 'mad4b_enrollment_dispatch_schema_drift' ),
		);
		foreach ( $checks as $field => $evidence ) {
			$expected = isset( $input[ $field ] ) && is_string( $input[ $field ] )
				? strtolower( trim( $input[ $field ] ) ) : '';
			$actual = isset( $row[ $evidence[0] ] ) ? strtolower( (string) $row[ $evidence[0] ] ) : '';
			if ( '' === $actual || ! hash_equals( $actual, $expected ) ) {
				return array(
					'contract' => self::CONTRACT,
					'operation_id' => $operation_id,
					'state' => 'pre_dispatch_rejected',
					'ready' => false,
					'target_error_code' => $evidence[1],
					'error_details_redacted' => true,
					'operation_invoked' => false,
					'mutation_performed' => false,
					'authorizing' => false,
					'reconciliation_required' => false,
					'blind_retry_allowed' => false,
					'production_mutation' => false,
					'next_action' => 'refresh_exact_enrollment_info_and_plan',
				);
			}
		}
		// Never duplicate or weaken the existing child fence or target guard.
		return self::execute( $input );
	}

	public static function execute( $input ) {
        // The public Ability's permission callback is not enough: direct
        // invocations and nested broker calls must re-check the same enrolled
        // identity + step-up + registered operation policy at execution time.
        $current_access = self::can_execute( $input );
        if ( is_wp_error( $current_access ) || true !== $current_access ) {
            return is_wp_error( $current_access ) ? $current_access
                : new WP_Error( 'mad4b_enrollment_dispatch_permission_denied',
                    'Exact current governed enrollment request was not admitted.' );
        }
		$operation_id = isset( $input['operation_id'] ) ? (string) $input['operation_id'] : '';
		$current = self::operation( $operation_id );
		if ( is_wp_error( $current ) ) return $current;
		$row = $current['row'];
		$ability = $current['ability'];

		$expected_registration = strtolower( trim( (string) ( isset( $input['expected_registration_digest'] ) ? $input['expected_registration_digest'] : '' ) ) );
		$expected_policy = strtolower( trim( (string) ( isset( $input['expected_dispatch_policy_digest'] ) ? $input['expected_dispatch_policy_digest'] : '' ) ) );
		$expected_schema = strtolower( trim( (string) ( isset( $input['expected_input_schema_sha256'] ) ? $input['expected_input_schema_sha256'] : '' ) ) );

		if ( ! hash_equals( strtolower( (string) $row['registration_digest'] ), $expected_registration ) ) {
			return new WP_Error( 'mad4b_enrollment_dispatch_registration_drift', 'Operation registration changed after planning.', array( 'current_registration_digest' => $row['registration_digest'] ) );
		}
		if ( ! hash_equals( strtolower( (string) $row['dispatch_policy_digest'] ), $expected_policy ) ) {
			return new WP_Error( 'mad4b_enrollment_dispatch_policy_drift', 'Enrollment dispatch policy changed after planning.', array( 'current_dispatch_policy_digest' => $row['dispatch_policy_digest'] ) );
		}
		if ( ! hash_equals( strtolower( (string) $row['input_schema_sha256'] ), $expected_schema ) ) {
			return new WP_Error( 'mad4b_enrollment_dispatch_schema_drift', 'Enrollment target input schema changed after planning.', array( 'current_input_schema_sha256' => $row['input_schema_sha256'] ) );
		}

		$params = array_key_exists( 'input', $input ) ? $input['input'] : null;
		$target_schema = method_exists( $ability, 'get_input_schema' ) ? $ability->get_input_schema() : null;
		if ( ( null === $target_schema || empty( $target_schema ) ) && is_array( $params ) && empty( $params ) ) $params = null;

		// The compact ChatGPT Enrollment dispatcher is already an admitted parent
		// mutation. Enter the exact child through the same one-time fence used by
		// Write and Developer dispatch; a direct nested execute fails closed.
		// The fence binds the selected registered Ability and validated input to
		// the current parent frame, without expanding grants or authority.
		if ( ! class_exists( 'MAD4B_SCP_Execution_Fence', false )
			|| ! method_exists( 'MAD4B_SCP_Execution_Fence', 'with_governed_child' ) ) {
			return new WP_Error( 'mad4b_enrollment_dispatch_child_fence_unavailable', 'Governed child execution is unavailable.' );
		}
		$child_ability = (string) $row['remote_ability'];
		// An internal Throwable after dispatch may follow a durable child
		// checkpoint. Convert it to a typed, fail-closed result rather than
		// terminating the MCP session with an opaque transport exception.
		// Never retry here: the caller must observe the exact operation state.
		try {
			$result = MAD4B_SCP_Execution_Fence::with_governed_child(
				$child_ability,
				$params,
				static function () use ( $ability, $params ) { return $ability->execute( $params ); },
				'enrollment_dispatch'
			);
		} catch ( Throwable $error ) {
			if ( 'managed_skills_reconciliation' !== $operation_id ) {
				return array(
					'contract' => self::CONTRACT,
					'operation_id' => $row['operation_id'],
					'remote_ability' => $row['remote_ability'],
					'state' => 'child_outcome_uncertain_reconciliation_required',
					'ready' => false,
					'target_error_code' => 'mad4b_enrollment_child_internal_exception',
					'raw_exception_exposed' => false,
					'human_decision_required' => ! empty( $row['human_decision_required'] ),
					'reconciliation_required' => true,
					'blind_retry_allowed' => false,
					'authority_granted' => false,
					'operation_invoked' => true,
					'mutation_performed' => null,
					'mutation_evidence_source' => 'unknown_after_child_exception',
					'production_mutation' => false,
					'breakglass_included' => false,
				);
			}
			$result = new WP_Error(
				'mad4b_enrollment_child_internal_exception',
				'The child operation outcome is uncertain; inspect its persisted checkpoint before any retry.',
				array(
					'operation_id' => $operation_id,
					'reconciliation_required' => true,
					'blind_retry_allowed' => false,
					'raw_exception_exposed' => false,
					'production_mutation_allowed' => false,
				)
			);
		}
		if ( is_wp_error( $result ) ) {
			// Owner Intent and Staging Write converge through the same bounded
			// reconciliation channel as managed Skills. Returning their raw
			// WP_Error would let the MCP transport hide the exact failure code
			// behind an opaque post-mutation exception. Never infer failure or
			// success of the target: its durable journal and owner-intent status
			// are the only authoritative recovery evidence.
			$skills_operation = 'managed_skills_reconciliation' === $operation_id;
			$owner_operation = 'staging_write_authority_convergence' === $operation_id
				|| ( ! empty( $row['owner_intent_only'] )
					&& 'owner_attestation_v1' === (string) ( $row['broker_dispatch_policy'] ?? '' ) );
			 $runtime_operation = 'exact_runtime_release_set_v1' === ( $row['broker_dispatch_policy'] ?? '' )
                && 'mad4b/runtime-release-set-bootstrap-apply' === ( $row['remote_ability'] ?? '' );
			// The Staging-only, exact reviewed stale-grant reconciler is also an
			// authority-repair lane. A target WP_Error must retain its safe code,
			// not become an opaque MCP Internal Error. No authority or retry is
			// implied by observing a denied result.
			$grant_reconciliation_operation = 'staging_write_grant_reconciliation' === $operation_id
				&& 'mad4b/staging-write-grant-reconcile-staging' === (string) ( $row['remote_ability'] ?? '' )
				&& 'deny' === (string) ( $row['production_policy'] ?? '' );
			if ( ! $skills_operation && ! $owner_operation && ! $runtime_operation && ! $grant_reconciliation_operation ) return $result;
			$envelope = array(
				'contract' => self::CONTRACT,
				'operation_id' => $row['operation_id'],
				'remote_ability' => $row['remote_ability'],
				'registration_digest' => $row['registration_digest'],
				'dispatch_policy_digest' => $row['dispatch_policy_digest'],
				'input_schema_sha256' => $row['input_schema_sha256'],
				'state' => 'target_error_reconciliation_required',
				'ready' => false,
				'target_error_code' => substr( sanitize_key( (string) $result->get_error_code() ), 0, 96 ),
				'target_error_details_redacted' => true,
				'reconciliation_required' => true,
				'blind_retry_allowed' => false,
				'operation_invoked' => true,
				'production_mutation' => false,
				'breakglass_included' => false,
				'mutation_performed' => null,
				'mutation_evidence_source' => 'unknown_after_target_error',
			);
			if ( $skills_operation ) {
				// Retain the existing managed-Skills consumer contract.
				$envelope['failed'] = true;
				$envelope['operation_succeeded'] = false;
			} elseif ( $runtime_operation ) {
                $envelope['outcome_verified'] = false;
                $envelope['next_action'] = 'read_runtime_release_set_status_and_update_attempt_before_replan';
            } elseif ( $grant_reconciliation_operation ) {
				$envelope['outcome_verified'] = false;
				$envelope['next_action'] = 'read_exact_staging_grant_plan_and_candidate_binding_before_retry';
				$envelope['new_grants_not_assumed'] = true;
				$envelope['stale_grants_not_assumed_retired'] = true;
            } else {
				// Owner decision remains a human gate even after the child errored.
				$envelope['human_decision_required'] = true;
				$envelope['outcome_verified'] = false;
				$envelope['authority_not_proven'] = true;
				$envelope['owner_review_required_for_reexecution'] = true;
				$envelope['next_action'] = 'read_owner_intent_and_exact_operation_journal_no_replay';
			}
			return $envelope;
		}

		$target_reported_mutation = is_array( $result ) && array_key_exists( 'mutation_performed', $result );
		return array(
			'contract' => self::CONTRACT,
			'operation_id' => $row['operation_id'],
			'remote_ability' => $row['remote_ability'],
			'registration_digest' => $row['registration_digest'],
			'dispatch_policy_digest' => $row['dispatch_policy_digest'],
			'input_schema_sha256' => $row['input_schema_sha256'],
			'result' => $result,
			'human_decision_required' => ! empty( $row['human_decision_required'] ),
			'production_mutation' => false,
			'breakglass_included' => false,
			'operation_invoked' => true,
			'mutation_performed' => $target_reported_mutation ? (bool) $result['mutation_performed'] : null,
			'mutation_evidence_source' => $target_reported_mutation ? 'target_result' : 'not_reported',
		);
	}
}

