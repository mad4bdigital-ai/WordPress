<?php

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * One-time post-update continuation authority.
 *
 * This is not a grant reconciler and cannot create authority. It can only carry
 * a previously reviewed, exact Staging write snapshot across a verified package
 * replacement and authorize one candidate-binding-only mutation when authority
 * delta remains exactly zero.
 */
final class MAD4B_SCP_Post_Update_Continuation {
	const BASELINE_OPTION = 'mad4b_scp_staging_authority_baseline_v1';
	const BASELINE_CONTRACT = 'mad4b.staging-authority-baseline.v1';
	const BASELINE_TTL = 604800;
	const CONTRACT = 'mad4b.post-update-continuation.v1';
	const OPTION = 'mad4b_scp_post_update_continuation_v1';
	const TTL = 900;
	const CLASS_ZERO = 'ZERO_DELTA_CONTINUATION';
	const CLASS_REVIEW = 'REVIEW_REQUIRED_DELTA';
	const CLASS_HARD = 'HARD_BLOCK_DELTA';
	private static $executing_context_digest = null;

	private static function clean_fields() {
		return array(
			'exact_grants_missing_count',
			'stale_allow_grants_count',
			'unreviewed_stale_allow_grants_count',
			'broad_environment_grants_count',
			'duplicate_exact_allow_grants_count',
			'current_agent_wildcard_grants',
			'global_registry_wildcard_grants',
		);
	}

	/**
	 * A feature explicitly disabled in an authoritative profile has no Skills
	 * certification dependency. Unknown or legacy evidence stays conservative.
	 * This observation never grants access or alters the profile.
	 */
	private static function observed_skills_enabled() {
		if ( ! class_exists( 'MAD4B_SCP_Site_Profile' )
			|| ! method_exists( 'MAD4B_SCP_Site_Profile', 'skills_enabled' ) ) return null;
		$status = MAD4B_SCP_Site_Profile::status();
		if ( ! is_array( $status ) || true !== ( $status['authority_ready'] ?? null )
			|| ! is_bool( $status['skills_enabled'] ?? null ) ) return null;
		$enabled = MAD4B_SCP_Site_Profile::skills_enabled();
		return $enabled === $status['skills_enabled'] ? $enabled : null;
	}

	private static function continuation_skill_dependency_ready( array $permit ) {
		// Only a sealed prior observation of the same disabled feature can make
		// this dependency inapplicable. Existing package, grant, actor, profile
		// and transport checks still govern the candidate-binding transaction.
		if ( false === ( $permit['skills_enabled_before'] ?? null ) && false === self::observed_skills_enabled() ) return true;
		$skills = class_exists( 'MAD4B_SCP_Skill_Runtime_Certification' )
			? MAD4B_SCP_Skill_Runtime_Certification::persisted_status()
			: array();
		return ! empty( $skills['ready'] ) && ! empty( $skills['build_identity_current'] )
			&& self::identity_matches( $permit['target_identity'], $skills );
	}

	public static function status() {
		$permit = self::read_permit();
		if ( ! is_array( $permit ) || self::CONTRACT !== ( isset( $permit['contract'] ) ? (string) $permit['contract'] : '' ) ) {
			return array(
				'contract' => self::CONTRACT,
				'state' => 'absent',
				'active' => false,
				'consumed' => false,
				'mutation_performed' => false,
			);
		}
		$permit['active'] = self::permit_active( $permit );
		$permit['expired'] = isset( $permit['expires_at'] ) && absint( $permit['expires_at'] ) < time();
		$permit['mutation_performed'] = false;
		return $permit;
	}

    /** Durable evidence health, never a permit or permission decision. Expired
     * observations remain diagnostic history, but cannot revive authority. */
    public static function continuity_evidence_status() {
        $baseline = get_option( self::BASELINE_OPTION, null );
        $permit = self::read_permit();
        $now = time();
        $baseline_state = 'absent'; $baseline_expiry = null;
        if ( null !== $baseline && array() !== $baseline ) {
            $baseline_state = 'invalid';
            if ( is_array( $baseline ) && self::BASELINE_CONTRACT === ( $baseline['contract'] ?? null )
                && is_int( $baseline['captured_at'] ?? null ) && is_int( $baseline['expires_at'] ?? null )
                && $baseline['captured_at'] <= $now && $baseline['expires_at'] > $baseline['captured_at']
                && $baseline['expires_at'] - $baseline['captured_at'] <= self::BASELINE_TTL
                && is_string( $baseline['seal'] ?? null ) && preg_match( '/^[a-f0-9]{64}$/D', $baseline['seal'] )
                && hash_equals( self::baseline_seal( $baseline ), $baseline['seal'] ) ) {
                $baseline_expiry = $baseline['expires_at'];
                $baseline_state = self::baseline_valid( $baseline ) ? 'fresh_sealed' : 'expired_sealed';
            }
        }
        $permit_state = 'absent'; $permit_expiry = null;
        if ( array() !== $permit ) {
            $permit_state = 'invalid';
            if ( is_array( $permit ) && self::CONTRACT === ( $permit['contract'] ?? null )
                && is_int( $permit['expires_at'] ?? null ) && self::integrity_valid( $permit ) ) {
                $permit_expiry = $permit['expires_at'];
                $permit_state = ! empty( $permit['consumed'] ) ? 'consumed'
                    : ( $permit_expiry <= $now ? 'expired_sealed'
                        : ( self::permit_active( $permit, true ) ? 'active_sealed' : 'inactive_sealed' ) );
            }
        }
        return array( 'contract' => 'mad4b.authority-continuity-evidence-status.v1',
            'baseline_state' => $baseline_state, 'baseline_expires_at' => $baseline_expiry,
            'baseline_renewal_due' => 'fresh_sealed' === $baseline_state && $baseline_expiry - $now <= (int) ( self::BASELINE_TTL / 4 ),
            'permit_state' => $permit_state, 'permit_expires_at' => $permit_expiry,
            'scope_and_actor_revalidation_required' => true,
            'read_only' => true, 'authorizing' => false, 'mutation_performed' => false );
    }

	public static function prepare( array $target, $channel, $update_plan_sha256 = '', $lease_token = '' ) {
		$fence = class_exists( 'MAD4B_SCP_Runtime_Maintenance_Lease' ) ? MAD4B_SCP_Runtime_Maintenance_Lease::refresh( $lease_token, 'self_update_replacement' ) : new WP_Error( 'mad4b_post_update_continuation_lease_required', 'Replacement maintenance lease is required.' );
		if ( is_wp_error( $fence ) ) return $fence;
		$environment = class_exists( 'MAD4B_SCP_Site_Profile' ) ? sanitize_key( (string) MAD4B_SCP_Site_Profile::current_environment() ) : '';
		if ( 'staging' !== $environment ) return new WP_Error( 'mad4b_post_update_continuation_staging_only', 'Post-update continuation is Staging-only.' );
		if ( ! class_exists( 'MAD4B_SCP_Site_Profile' ) || ! MAD4B_SCP_Site_Profile::origin_enrolled() || ! MAD4B_SCP_Site_Profile::write_enabled() ) {
			return new WP_Error( 'mad4b_post_update_continuation_profile_ineligible', 'Exact enrolled Staging write profile is required for continuation.' );
		}
		$target_identity = self::target_identity( $target );
		if ( is_wp_error( $target_identity ) ) return $target_identity;
		$release = self::release_identity( $target, $channel, $update_plan_sha256 );
		if ( is_wp_error( $release ) ) return $release;

		$plan = class_exists( 'MAD4B_SCP_Staging_Write_Authority' ) ? MAD4B_SCP_Staging_Write_Authority::reconciliation_plan() : array();
		if ( ! is_array( $plan ) || empty( $plan['write_inventory_fingerprint'] ) || empty( $plan['grant_rows_fingerprint'] ) ) {
			return new WP_Error( 'mad4b_post_update_continuation_write_snapshot_unavailable', 'Current write authority snapshot is unavailable.' );
		}
		$binding = class_exists( 'MAD4B_SCP_Staging_Write_Authority' ) ? MAD4B_SCP_Staging_Write_Authority::candidate_binding_status() : array();
		$previous_binding = class_exists( 'MAD4B_SCP_Staging_Write_Candidate_Binding' ) && method_exists( 'MAD4B_SCP_Staging_Write_Candidate_Binding', 'audit_binding_snapshot' )
			? MAD4B_SCP_Staging_Write_Candidate_Binding::audit_binding_snapshot( is_array( $binding ) ? $binding : array() )
			: self::bounded_binding( is_array( $binding ) ? $binding : array() );

		if ( empty( $plan['eligible'] ) || empty( $plan['current_ready'] ) || empty( $plan['agent_present'] ) || empty( $binding['match'] ) || ! MAD4B_SCP_Staging_Write_Authority::effective() ) return new WP_Error( 'mad4b_post_update_continuation_previous_authority_required', 'Continuation requires an already effective exact previous candidate binding.' );
		$profile_revision = MAD4B_SCP_Site_Profile::revision();
		$profile_digest = strtolower( (string) MAD4B_SCP_Site_Profile::profile_digest() );
		$site_uuid = strtolower( (string) MAD4B_SCP_Site_Profile::site_uuid() );
		$origin = untrailingslashit( (string) MAD4B_SCP_Site_Profile::current_origin() );
		$actor = self::capture_actor();
		$transport = self::transport_snapshot();
		if ( empty( $transport['inventory_ready'] ) ) {
			$code = ! empty( $transport['foreign_transport_unreviewed'] )
				? 'mad4b_post_update_continuation_foreign_transport_unreviewed'
				: ( ! empty( $transport['write_side_channel_detected'] )
					? 'mad4b_post_update_continuation_write_side_channel_detected'
					: 'mad4b_post_update_continuation_transport_unavailable' );
			return new WP_Error(
				$code,
				'Verified live transport inventory is required before update continuation.',
				array(
					'failure_phase' => 'pre_update_continuation_prepare',
					'transport_inventory_observed' => ! empty( $transport['inventory_observed'] ),
					'transport_inventory_reason' => isset( $transport['inventory_reason'] ) ? (string) $transport['inventory_reason'] : '',
					'transport_inventory_lifecycle_state' => isset( $transport['inventory_lifecycle_state'] ) ? (string) $transport['inventory_lifecycle_state'] : '',
					'transport_server_count' => isset( $transport['server_count'] ) ? (int) $transport['server_count'] : 0,
					'transport_blockers' => isset( $transport['transport_blockers'] ) ? array_values( $transport['transport_blockers'] ) : array(),
					'filesystem_replacement_attempted' => false,
					'operator_action_required' => true,
				)
			);
		}
		$write_snapshot = self::write_snapshot( $plan );
		// Carry exact historical grant evidence into the sealed continuation
		// for capability-local diagnostics. Missing evidence never grants access.
		$observed_grants = self::approved_grant_pairs( $write_snapshot );
		$write_contracts = self::write_contract_fingerprint( $contract_members );
		if ( '' === $write_contracts ) return new WP_Error( 'mad4b_post_update_continuation_contract_unavailable', 'Exact write contracts must be observed before preparing update continuation.' );
		$update_plan_sha256 = strtolower( trim( (string) $update_plan_sha256 ) );
		if ( 1 !== preg_match( '/^[a-f0-9]{64}$/', $update_plan_sha256 ) ) {
			$update_plan_sha256 = self::digest( array(
				'contract' => 'mad4b.exact-self-update-intent.v1',
				'channel' => sanitize_key( (string) $channel ),
				'target_identity' => $target_identity,
				'release' => $release,
				'site_uuid' => $site_uuid,
				'profile_revision' => $profile_revision,
				'profile_digest' => $profile_digest,
			) );
		}

		$classification = self::CLASS_ZERO;
		$reasons = array();
		if ( empty( $actor['oauth_attribution_complete'] ) ) {
			$classification = self::CLASS_REVIEW;
			$reasons[] = 'oauth_actor_attribution_unavailable';
		}
		if ( ! self::snapshot_clean( $write_snapshot ) ) {
			$classification = self::contains_hard_authority_drift( $write_snapshot ) ? self::CLASS_HARD : self::CLASS_REVIEW;
			$reasons[] = 'pre_update_authority_not_zero_delta';
		}
		if ( ! empty( $write_snapshot['breakglass_included'] ) || self::breakglass_enabled() ) {
			$classification = self::CLASS_HARD;
			$reasons[] = 'breakglass_excluded';
		}

		$current = self::read_permit();
		$current_generation = is_array( $current ) && isset( $current['generation'] ) ? absint( $current['generation'] ) : 0;
		if ( self::permit_active( $current, true ) || ( is_array( $current ) && 'executing' === ( $current['state'] ?? '' ) ) ) return new WP_Error( 'mad4b_post_update_continuation_active_permit_exists', 'Another unconsumed post-update continuation is already active.' );

		$permit = array(
			'contract' => self::CONTRACT,
			'permit_id' => wp_generate_uuid4(),
			'generation' => $current_generation + 1,
			'state' => 'prepared',
			'classification' => $classification,
			'classification_reasons' => array_values( array_unique( array_map( 'sanitize_key', $reasons ) ) ),
			'channel' => sanitize_key( (string) $channel ),
			'update_plan_sha256' => $update_plan_sha256,
			'target_identity' => $target_identity,
			'release' => $release,
			'site' => array(
				'site_uuid' => $site_uuid,
				'origin' => $origin,
				'environment' => 'staging',
				'profile_revision' => (int) $profile_revision,
				'profile_digest' => $profile_digest,
			),
			'actor' => $actor,
			'write_snapshot' => $write_snapshot,
			'write_contract_fingerprint' => $write_contracts,
			'write_contract_members' => $contract_members,
			'approved_grants' => is_array( $observed_grants ) ? $observed_grants : null,
			'skills_enabled_before' => self::observed_skills_enabled(),
			'transport_snapshot' => $transport,
			'previous_binding' => $previous_binding,
			'authority_delta' => 'zero_required',
			'mutation_class' => 'candidate_binding_only',
			'production_allowed' => false,
			'breakglass_allowed' => false,
			'one_time' => true,
			'consumed' => false,
			'claimed' => false,
			'created_at' => gmdate( 'c' ),
			'expires_at' => time() + self::TTL,
			'ttl_seconds' => self::TTL,
		);
		$permit['permit_digest'] = self::permit_digest( $permit );
		$permit['permit_seal'] = self::permit_seal( $permit );
		$saved = self::replace_permit( $current, $permit );
		if ( is_wp_error( $saved ) ) return $saved;
		$audit = self::audit( 'prepared', $permit, array( 'mutation_performed' => false ) );
		if ( is_wp_error( $audit ) ) { self::cancel( 'prepare_audit_failed' ); return $audit; }
		return $permit;
	}

	public static function mark_readback_verified( array $target_identity ) {
		$permit = self::active_permit_or_error();
		if ( is_wp_error( $permit ) ) return $permit;
		$current_target = self::target_identity( $target_identity );
		if ( is_wp_error( $current_target ) || ! self::identity_matches( $permit['target_identity'], $current_target ) ) {
			return self::transition_terminal( $permit, 'blocked', self::CLASS_HARD, array( 'package_identity_mismatch' ) );
		}
		return self::transition( $permit, array(
			'state' => 'exact_readback_verified',
			'readback_verified_at' => gmdate( 'c' ),
		) );
	}

	/** Observe existing exact authority. This creates no permission or update intent. */
	/**
	 * Persist exact previously approved grants, never inferred from an ability
	 * catalog. This sealed snapshot is prepared BEFORE package replacement.
	 */
	private static function approved_grant_pairs( array $snapshot, &$reusable = null ) {
		$reusable = array();
		if ( ! class_exists( 'MAD4B_SCP_Agent_Registry' ) ) return new WP_Error( 'mad4b_baseline_registry_unavailable', 'Grant registry unavailable.' );
		$agent = MAD4B_SCP_Agent_Registry::get_agent_by_public_id( (string) ( $snapshot['agent_public_id'] ?? '' ) );
		if ( is_wp_error( $agent ) || ! is_array( $agent ) || empty( $agent['id'] ) )
			return new WP_Error( 'mad4b_baseline_agent_unavailable', 'Canonical agent unavailable.' );
		$rows = MAD4B_SCP_Agent_Registry::grants_for_agent( (int) $agent['id'] );
		$pairs = array(); $seen = array();
		foreach ( $rows as $row ) {
			if ( ! in_array( (string) ( $row['server_id'] ?? '' ), array( 'mad4b-write', 'mad4b-chatgpt' ), true ) ) continue;
			if ( 'allow' !== (string) ( $row['effect'] ?? '' )
				|| 'staging' !== (string) ( $row['environment'] ?? '' ) )
				return new WP_Error( 'mad4b_baseline_nonexact_grant', 'Non-exact or denied grant cannot enter the approved baseline.' );
			$pair = array( 'server_id' => (string) $row['server_id'], 'ability' => (string) $row['ability_name'], 'provider' => (string) $row['provider'] );
			$key = implode( "\0", $pair );
			if ( isset( $seen[$key] ) ) return new WP_Error( 'mad4b_baseline_duplicate_grant', 'Duplicate grants cannot enter the approved baseline.' );
			$seen[$key] = true; $pairs[] = $pair;
			// The native grant creator uses v1 with empty resource constraints.
			// Never interpret missing metadata or a constrained grant as equivalent.
			if ( 'v1' === ( $row['resource_schema_version'] ?? null ) && is_string( $row['resource_constraints'] ?? null )
				&& '[]' === trim( $row['resource_constraints'] ) ) $reusable[] = $pair;
		}
		usort( $pairs, static function ( $a, $b ) { return strcmp( implode( "\0", $a ), implode( "\0", $b ) ); } );
		if ( count( array_filter( $pairs, static function ( $p ) { return 'mad4b-write' === $p['server_id']; } ) )
			!== (int) ( $snapshot['exact_grants_existing'] ?? -1 ) )
			return new WP_Error( 'mad4b_baseline_grant_count_mismatch', 'Exact grant evidence differs from the reviewed grant snapshot.' );
		return $pairs;
	}

	public static function approved_grant_baseline() {
		$baseline = get_option( self::BASELINE_OPTION, array() );
		if ( ! self::baseline_valid( $baseline ) || ! isset( $baseline['approved_grants'] ) || ! is_array( $baseline['approved_grants'] ) ) return array();
		$permit = self::read_permit();
		if ( ! self::permit_active( $permit ) || ! self::integrity_valid( $permit )
			|| ! in_array( $permit['state'] ?? '', array( 'exact_readback_verified', 'pending_convergence' ), true )
			|| ! isset( $permit['target_identity'], $permit['previous_binding'] )
			|| ! is_array( $permit['target_identity'] ) || ! is_array( $permit['previous_binding'] )
			|| ! self::identity_matches( $permit['previous_binding'], $baseline['previous_binding'] )
			|| ! self::identity_matches( $permit['target_identity'], self::current_identity() )
			|| ! self::continuation_release_valid( $permit ) ) return array();
		$actor = $baseline['actor'] ?? array();
		$user_id = (int) ( $actor['wp_user_id'] ?? 0 );
		$user = $user_id > 0 ? get_userdata( $user_id ) : false;
		if ( empty( $actor['oauth_attribution_complete'] ) || $actor !== ( $permit['actor'] ?? null )
			|| ! $user || ! user_can( $user, 'manage_options' ) || ! MAD4B_SCP_Site_Profile::user_is_enrolled( $user_id )
			|| self::breakglass_enabled() || ! MAD4B_SCP_Site_Profile::write_enabled() ) return array();
		// A historical allow is not proof that a missing grant was accidentally
		// lost. A changed persisted grant set may be an intentional revocation.
		// Keep the exact stored-record fence until an authenticated repair
		// receipt distinguishes accidental loss from a deliberate change.
		try {
			$live_plan = MAD4B_SCP_Staging_Write_Authority::reconciliation_plan();
		} catch ( Throwable $error ) {
			return array();
		}
		$previous_records = $baseline['write_snapshot']['persisted_grant_records_fingerprint'] ?? null;
		$current_records = is_array( $live_plan ) ? ( $live_plan['persisted_grant_records_fingerprint'] ?? null ) : null;
		if ( ! is_string( $previous_records ) || 1 !== preg_match( '/^[a-f0-9]{64}$/D', $previous_records )
			|| ! is_string( $current_records ) || ! hash_equals( $previous_records, $current_records )
			|| ( $baseline['write_snapshot']['agent_public_id'] ?? null ) !== ( $live_plan['agent_public_id'] ?? null ) ) return array();
		$old_members = $baseline['write_contract_members'] ?? null;
		$reuse = $baseline['unconstrained_grant_members'] ?? null;
		if ( ! is_array( $old_members ) || ! is_array( $reuse ) || '' === self::write_contract_fingerprint( $live_members ) ) return array();
		$transport = self::transport_snapshot();
		if ( empty( $transport['inventory_ready'] ) || empty( $baseline['transport_snapshot']['fingerprint'] )
			|| ! hash_equals( $baseline['transport_snapshot']['fingerprint'], $transport['fingerprint'] ) ) return array();
		$eligible_pairs = array();
		foreach ( $reuse as $pair ) {
			if ( ! is_array( $pair ) || ! in_array( $pair, $baseline['approved_grants'], true ) ) return array();
			$name = $pair['ability'];
			// Transport contracts are not covered by the write-member digest.
			// Until exact transport-member evidence exists, do not recreate them.
			if ( 'mad4b-write' !== $pair['server_id'] || ! isset( $old_members[$name], $live_members[$name] )
				|| ! hash_equals( $old_members[$name], $live_members[$name] ) ) continue;
			$eligible_pairs[] = $pair;
		}
		return array(
			'seal_verified' => true, 'captured_before_update' => true,
			'audit_verified' => true,
			'approved_grants' => $eligible_pairs,
			'site_uuid' => (string) ( $baseline['site']['site_uuid'] ?? '' ),
			'profile_digest' => (string) ( $baseline['site']['profile_digest'] ?? '' ),
			'agent_public_id' => (string) ( $baseline['write_snapshot']['agent_public_id'] ?? '' ),
			'previous_package_sha' => (string) ( $baseline['previous_binding']['source_commit_sha'] ?? '' ),
		);
	}

	public static function capture_ready_baseline( $lease_token = '', $lease_owner = 'runtime_convergence' ) {
		if ( '' !== $lease_token ) {
			$fence = MAD4B_SCP_Runtime_Maintenance_Lease::refresh( $lease_token, $lease_owner );
			if ( is_wp_error( $fence ) ) return $fence;
		} elseif ( ! class_exists( 'MAD4B_SCP_OAuth_Resource_Bridge' ) || ! MAD4B_SCP_OAuth_Resource_Bridge::verified_bearer_active() ) {
			return new WP_Error( 'mad4b_authority_baseline_observation_context_required', 'An existing governed lifecycle lease or verified OAuth request is required.' );
		}
		if ( 'staging' !== MAD4B_SCP_Site_Profile::current_environment() || self::breakglass_enabled()
			|| ! MAD4B_SCP_Site_Profile::write_enabled() || ! MAD4B_SCP_Site_Profile::origin_enrolled() || ! MAD4B_SCP_Site_Profile::site_urls_match_enrollment() ) return new WP_Error( 'mad4b_authority_baseline_profile_ineligible', 'Only exact enrolled Staging authority can be observed.' );
		$plan = MAD4B_SCP_Staging_Write_Authority::reconciliation_plan();
		$binding = MAD4B_SCP_Staging_Write_Authority::candidate_binding_status();
		$snapshot = self::write_snapshot( is_array( $plan ) ? $plan : array() );
		if ( empty( $plan['eligible'] ) || empty( $plan['current_ready'] ) || empty( $binding['match'] ) || ! self::snapshot_clean( $snapshot )
			|| ! MAD4B_SCP_Staging_Write_Authority::effective() ) return new WP_Error( 'mad4b_authority_baseline_current_authority_required', 'A healthy exact candidate and unchanged grant inventory are required.' );
		$actor = self::capture_actor();
		$transport = self::transport_snapshot();
		$contracts = self::write_contract_fingerprint( $contract_members );
		if ( empty( $transport['inventory_ready'] ) || '' === $contracts ) return new WP_Error( 'mad4b_authority_baseline_contract_unavailable', 'Exact transport and write contracts must be available.' );
		if ( empty( $actor['oauth_attribution_complete'] ) ) {
			$completed = self::read_permit();
			// The transaction persists "consumed"; "completed" is the public result.
			if ( is_array( $completed ) && self::integrity_valid( $completed ) && 'consumed' === ( $completed['state'] ?? '' )
				&& ! empty( $completed['consumed'] ) && self::identity_matches( $completed['target_identity'], self::bounded_binding( $binding ) )
				&& ( $completed['site']['profile_digest'] ?? '' ) === MAD4B_SCP_Site_Profile::profile_digest()
				&& ( $completed['site']['profile_revision'] ?? -1 ) === MAD4B_SCP_Site_Profile::revision()
				&& ( $completed['site']['site_uuid'] ?? '' ) === strtolower( MAD4B_SCP_Site_Profile::site_uuid() )
				&& ( $completed['site']['origin'] ?? '' ) === untrailingslashit( MAD4B_SCP_Site_Profile::current_origin() )
				&& ( $completed['transport_snapshot']['fingerprint'] ?? '' ) === ( $transport['fingerprint'] ?? '' )
				&& ( $completed['write_contract_fingerprint'] ?? '' ) === $contracts
				&& self::digest( $completed['write_snapshot'] ?? array() ) === self::digest( $snapshot ) ) $actor = $completed['actor'];
		}
		if ( empty( $actor['oauth_attribution_complete'] ) ) {
			$observed = get_option( self::BASELINE_OPTION, array() );
			// Refresh an unexpired sealed observation only while its complete authority
			// remains identical. Cron cannot create an actor or revive expired evidence.
			if ( self::baseline_valid( $observed )
				&& ( $observed['site']['site_uuid'] ?? '' ) === strtolower( MAD4B_SCP_Site_Profile::site_uuid() )
				&& ( $observed['site']['origin'] ?? '' ) === untrailingslashit( MAD4B_SCP_Site_Profile::current_origin() )
				&& ( $observed['site']['environment'] ?? '' ) === 'staging'
				&& ( $observed['site']['profile_digest'] ?? '' ) === MAD4B_SCP_Site_Profile::profile_digest()
				&& ( $observed['site']['profile_revision'] ?? -1 ) === MAD4B_SCP_Site_Profile::revision()
				&& self::identity_matches( $observed['previous_binding'], self::bounded_binding( $binding ) )
				&& ( $observed['transport_snapshot']['fingerprint'] ?? '' ) === ( $transport['fingerprint'] ?? '' )
				&& ( $observed['write_contract_fingerprint'] ?? '' ) === $contracts
				&& self::digest( $observed['write_snapshot'] ?? array() ) === self::digest( $snapshot ) ) $actor = $observed['actor'];
		}
		if ( empty( $actor['oauth_attribution_complete'] ) ) return new WP_Error( 'mad4b_authority_baseline_actor_missing', 'Previously verified OAuth attribution is required; it cannot be inferred from an admin login.' );
		$actor_user = get_userdata( (int) $actor['wp_user_id'] );
		if ( ! $actor_user || ! user_can( $actor_user, 'manage_options' ) || ! MAD4B_SCP_Site_Profile::user_is_enrolled( (int) $actor['wp_user_id'] ) ) return new WP_Error( 'mad4b_authority_baseline_actor_revoked', 'The observed actor must still have enrolled administrator authority.' );
		$approved_grants = self::approved_grant_pairs( $snapshot, $reusable_grants );
		if ( is_wp_error( $approved_grants ) ) return $approved_grants;
		$baseline = array( 'contract' => self::BASELINE_CONTRACT, 'approved_grants' => $approved_grants, 'unconstrained_grant_members' => $reusable_grants,
			'skills_enabled_before' => self::observed_skills_enabled(),
			'site' => array( 'site_uuid' => strtolower( MAD4B_SCP_Site_Profile::site_uuid() ), 'origin' => untrailingslashit( MAD4B_SCP_Site_Profile::current_origin() ), 'environment' => 'staging', 'profile_revision' => MAD4B_SCP_Site_Profile::revision(), 'profile_digest' => MAD4B_SCP_Site_Profile::profile_digest() ),
			'actor' => $actor, 'previous_binding' => self::bounded_binding( $binding ), 'write_snapshot' => $snapshot, 'transport_snapshot' => $transport,
			'write_contract_fingerprint' => $contracts, 'write_contract_members' => $contract_members, 'captured_at' => time(), 'expires_at' => time() + self::BASELINE_TTL, 'authorizing' => false );
		$baseline['seal'] = self::baseline_seal( $baseline );
		$audit = self::audit( 'baseline-observed', array(), array( 'baseline_digest' => self::digest( $baseline ), 'previous_binding' => $baseline['previous_binding'], 'authorizing' => false ) );
		if ( is_wp_error( $audit ) ) return $audit;
		update_option( self::BASELINE_OPTION, $baseline, false );
		if ( function_exists( 'wp_cache_delete' ) ) { wp_cache_delete( self::BASELINE_OPTION, 'options' ); wp_cache_delete( 'notoptions', 'options' ); }
		$stored = get_option( self::BASELINE_OPTION, array() );
		if ( ! self::baseline_valid( $stored ) || ! hash_equals( $baseline['seal'], $stored['seal'] ) ) return new WP_Error( 'mad4b_authority_baseline_readback_failed', 'Authority observation was not persisted exactly.' );
		return array( 'state' => 'OBSERVED', 'expires_at' => $baseline['expires_at'], 'authorizing' => false );
	}

	/** Recover a manual replacement only from a pre-existing sealed healthy observation. */
	public static function prepare_observed_update( array $trusted_target, $lease_token = '' ) {
		$fence = MAD4B_SCP_Runtime_Maintenance_Lease::refresh( $lease_token, 'runtime_convergence' );
		if ( is_wp_error( $fence ) ) return $fence;
		$target = self::target_identity( $trusted_target ); $release = self::release_identity( $trusted_target );
		if ( is_wp_error( $target ) ) return $target;
		if ( is_wp_error( $release ) ) return $release;
		if ( ! self::identity_matches( $target, self::current_identity() ) ) return new WP_Error( 'mad4b_observed_update_target_mismatch', 'The trusted release must match the actual installed package.' );
		$physical = MAD4B_SCP_Live_Acceptance_Observer::build_provenance_status();
		if ( empty( $physical['runtime_manifest_match'] ) || ! self::identity_matches( $target, $physical ) ) return new WP_Error( 'mad4b_observed_update_package_integrity_required', 'Full actual-package verification is required before carrying previous authority.' );
		$baseline = get_option( self::BASELINE_OPTION, array() );
		if ( ! self::baseline_valid( $baseline ) ) return new WP_Error( 'mad4b_observed_update_baseline_required', 'EXTERNAL_ACTION_REQUIRED: no current sealed previous-authority observation is available.' );
		$current = self::read_permit();
		if ( self::permit_active( $current, true ) || is_array( $current ) && 'executing' === ( $current['state'] ?? '' ) ) return new WP_Error( 'mad4b_post_update_continuation_active_permit_exists', 'Another continuation is already active.' );
		$permit = array( 'contract' => self::CONTRACT, 'permit_id' => wp_generate_uuid4(), 'generation' => (int) ( $current['generation'] ?? 0 ) + 1,
			'state' => 'pending_convergence', 'classification' => self::CLASS_ZERO, 'classification_reasons' => array(), 'channel' => 'observed_manual_replacement',
			'baseline_digest' => self::digest( $baseline ),
			'authority_delta' => 'zero_required', 'mutation_class' => 'candidate_binding_only', 'production_allowed' => false, 'breakglass_allowed' => false,
			'one_time' => true, 'consumed' => false, 'claimed' => false, 'created_at' => gmdate( 'c' ), 'expires_at' => time() + self::TTL, 'ttl_seconds' => self::TTL )
			+ self::observed_authority_evidence( $baseline, $target, $release );
		$permit['update_plan_sha256'] = self::digest( array( 'target' => $target, 'baseline_digest' => $permit['baseline_digest'] ) );
		$delta = self::classify_current_delta( $permit );
		if ( self::CLASS_ZERO !== $delta['classification'] ) return new WP_Error( 'mad4b_observed_update_authority_delta', 'Automatic carry-forward requires identical contracts, grants, actor and Site Profile.', array( 'classification' => $delta['classification'], 'reasons' => $delta['reasons'], 'operation_state' => 'EXTERNAL_ACTION_REQUIRED' ) );
		$permit['permit_digest'] = self::permit_digest( $permit ); $permit['permit_seal'] = self::permit_seal( $permit );
		$audit = self::audit( 'observed-update-authorized', $permit );
		if ( is_wp_error( $audit ) ) return $audit;
		if ( ! self::replace_permit( $current, $permit ) ) return new WP_Error( 'mad4b_observed_update_permit_raced', 'Continuation changed before the observed update could be claimed.' );
		return self::status();
	}


	/**
	 * Read-only preflight for automatic observed-package reconciliation.
	 *
	 * This method never creates a permit and never mutates grants, subjects,
	 * agents or candidate binding.  It reuses the exact continuation delta
	 * classifier so future scenario discovery cannot weaken ZERO_DELTA.
	 */
	public static function observed_reconciliation_preflight( array $trusted_target ) {
		$result = array(
			'contract' => 'mad4b.observed-reconciliation-preflight.v1',
			'disposition' => 'HARD_BLOCK',
			'eligible' => false,
			'reasons' => array(),
			'authority_delta' => 'zero_required',
			'mutation_class' => 'candidate_binding_only',
			'production_allowed' => false,
			'breakglass_allowed' => false,
			'grant_mutation_allowed' => false,
			'subject_mutation_allowed' => false,
			'agent_mutation_allowed' => false,
			'read_only' => true,
			'mutation_performed' => false,
			'retryable' => false,
			'retry_after_seconds' => 0,
		);

		// Resolve the same authority source used by the site and package
		// planner. Never infer safe auto-convergence from a hostname alone.
		require_once __DIR__ . '/class-mad4b-scp-environment-convergence-policy.php';
		$policy = MAD4B_SCP_Environment_Convergence_Policy::current();
		$result['environment_policy'] = $policy['mode'];
		// Verification of the installed package and the absence of a rebind
		// requirement is meaningful in every environment. The actual candidate
		// rebind executor retains its existing exact Staging authority boundary.
		if ( true !== ( $policy['environment_authority_verified'] ?? null ) ) {
			$result['reasons'][] = 'exact_nonproduction_environment_authority_required';
			return $result;
		}
		$rebind_supported = ! empty( $policy['auto_convergence_eligible'] ) && 'staging' === $policy['environment'];
		$result['automatic_rebind_supported'] = $rebind_supported;
		if ( self::breakglass_enabled() ) {
			$result['reasons'][] = 'breakglass_excluded';
			return $result;
		}

		$target = self::target_identity( $trusted_target );
		if ( is_wp_error( $target ) ) {
			$result['reasons'][] = sanitize_key( (string) $target->get_error_code() );
			return $result;
		}
		$release = self::release_identity( $trusted_target );
		if ( is_wp_error( $release ) ) {
			$result['reasons'][] = sanitize_key( (string) $release->get_error_code() );
			return $result;
		}
		if ( ! self::identity_matches( $target, self::current_identity() ) ) {
			$result['reasons'][] = 'package_identity_mismatch';
			return $result;
		}

		$physical = class_exists( 'MAD4B_SCP_Live_Acceptance_Observer' )
			? MAD4B_SCP_Live_Acceptance_Observer::build_provenance_status()
			: array();
		if ( empty( $physical['runtime_manifest_match'] ) || ! self::identity_matches( $target, $physical ) ) {
			$result['reasons'][] = 'package_integrity_unverified';
			return $result;
		}

		$binding = class_exists( 'MAD4B_SCP_Staging_Write_Authority' )
			? MAD4B_SCP_Staging_Write_Authority::candidate_binding_status()
			: array();
		if ( ! is_array( $binding ) || ! is_bool( $binding['required'] ?? null ) || ! is_bool( $binding['match'] ?? null ) ) {
			$result['reasons'][] = 'candidate_binding_observation_unavailable';
			return $result;
		}
		if ( false === $binding['required'] || true === $binding['match'] ) {
			// No binding work does not establish that the live grant set is
			// complete. Keep this observation separate from write admission.
			$live_plan = MAD4B_SCP_Staging_Write_Authority::reconciliation_plan();
			$result['binding_work_required'] = false;
			$result['write_authority_observation'] = 'unverified';
			if ( is_array( $live_plan ) && true === ( $live_plan['current_ready'] ?? null )
				&& self::snapshot_clean( self::write_snapshot( $live_plan ) )
				&& MAD4B_SCP_Staging_Write_Authority::effective() ) {
				$result['write_authority_observation'] = 'verified';
			} elseif ( is_array( $live_plan ) && false === ( $live_plan['current_ready'] ?? null ) ) {
				$result['write_authority_observation'] = 'reconciliation_required';
			}
			$result['write_authority_reconciliation_ability'] = 'mad4b/write-authority-reconciliation-plan';
			$result['disposition'] = 'NO_OP';
			$result['eligible'] = $rebind_supported;
			$result['reasons'][] = false === $binding['required'] ? 'candidate_binding_not_required' : 'candidate_binding_already_current';
			return $result;
		}
		if ( ! $rebind_supported ) {
			$result['reasons'][] = 'candidate_rebind_executor_not_available_for_environment';
			return $result;
		}

		$baseline = get_option( self::BASELINE_OPTION, array() );
		if ( ! self::baseline_valid( $baseline ) ) {
			$result['disposition'] = 'REVIEW_REQUIRED';
			$result['reasons'][] = 'sealed_baseline_missing_or_expired';
			return $result;
		}

		$current = self::read_permit();
		if ( self::permit_active( $current, true ) || ( is_array( $current ) && 'executing' === ( $current['state'] ?? '' ) ) ) {
			$result['disposition'] = 'DEFER';
			$result['reasons'][] = 'continuation_already_active';
			return $result;
		}

		$preview = self::observed_authority_evidence( $baseline, $target, $release );
		$delta = self::classify_current_delta( $preview );
		$result['write_contract_delta'] = $delta['write_contract_delta'];
		$result['selective_reconciliation_plan'] = $delta['selective_reconciliation_plan'];
		$result['classification'] = isset( $delta['classification'] ) ? (string) $delta['classification'] : self::CLASS_HARD;
		$result['reasons'] = isset( $delta['reasons'] ) && is_array( $delta['reasons'] )
			? array_values( array_unique( array_map( 'sanitize_key', $delta['reasons'] ) ) )
			: array( 'delta_classification_unavailable' );

		if ( self::CLASS_HARD === $result['classification'] ) {
			$result['disposition'] = 'HARD_BLOCK';
			return $result;
		}
		if ( self::CLASS_REVIEW === $result['classification'] ) {
			$result['disposition'] = 'REVIEW_REQUIRED';
			return $result;
		}

		if ( ! self::continuation_skill_dependency_ready( $preview ) ) {
			$result['disposition'] = 'DEFER';
			$result['reasons'] = array( 'current_build_skill_certification_pending' );
			$result['retryable'] = true;
			$result['retry_after_seconds'] = 15;
			return $result;
		}

		$result['disposition'] = 'AUTO_REBIND';
		$result['eligible'] = true;
		$result['reasons'] = array();
		return $result;
	}

	/** Shared evidence projection; callers must independently verify the sealed baseline. */
	private static function observed_authority_evidence( array $baseline, array $target, array $release ) {
		return array(
			'target_identity' => $target,
			'release' => $release,
			'site' => $baseline['site'],
			'actor' => $baseline['actor'],
			'previous_binding' => $baseline['previous_binding'],
			'write_snapshot' => $baseline['write_snapshot'],
			'transport_snapshot' => $baseline['transport_snapshot'],
			'write_contract_fingerprint' => $baseline['write_contract_fingerprint'],
			'write_contract_members' => $baseline['write_contract_members'] ?? null,
			'approved_grants' => $baseline['approved_grants'] ?? null,
			'skills_enabled_before' => $baseline['skills_enabled_before'] ?? null,
		);
	}

	private static function baseline_seal( array $baseline ) { unset( $baseline['seal'] ); return hash_hmac( 'sha256', self::digest( $baseline ), wp_salt( 'auth' ) ); }
	private static function baseline_valid( $baseline ) {
		return is_array( $baseline ) && self::BASELINE_CONTRACT === ( $baseline['contract'] ?? '' ) && is_string( $baseline['seal'] ?? null ) && preg_match( '/^[a-f0-9]{64}$/D', $baseline['seal'] )
			&& is_int( $baseline['captured_at'] ?? null ) && is_int( $baseline['expires_at'] ?? null ) && $baseline['captured_at'] <= time() && $baseline['expires_at'] > time()
			&& $baseline['expires_at'] - $baseline['captured_at'] <= self::BASELINE_TTL && hash_equals( self::baseline_seal( $baseline ), (string) $baseline['seal'] );
	}

	private static function write_contract_fingerprint( &$members = null ) {
		$members = null;
		if ( ! function_exists( 'wp_get_ability' ) || ! method_exists( 'MAD4B_SCP_Staging_Write_Authority', 'write_tools' ) ) return '';
		$contracts = array();
		try {
			$names = MAD4B_SCP_Staging_Write_Authority::write_tools();
			if ( ! is_array( $names ) ) return '';
			foreach ( $names as $name ) {
				if ( ! is_string( $name ) || '' === $name || isset( $contracts[ $name ] ) ) return '';
				$ability = wp_get_ability( $name );
				foreach ( array( 'get_meta', 'get_input_schema', 'get_output_schema' ) as $method ) if ( ! is_object( $ability ) || ! is_callable( array( $ability, $method ) ) ) return '';
				$meta = $ability->get_meta();
				if ( ! is_array( $meta ) ) return '';
				$mcp = is_array( $meta['mcp'] ?? null ) ? $meta['mcp'] : array();
				// Custom MAD4B metadata also carries authority and execution contracts.
				unset( $mcp['label'], $mcp['description'] );
				$contracts[ $name ] = array( 'input' => $ability->get_input_schema(), 'output' => $ability->get_output_schema(), 'annotations' => $meta['annotations'] ?? array(), 'governance' => $mcp );
			}
			if ( empty( $contracts ) ) return '';
			$aggregate = self::digest( $contracts );
			if ( '' === $aggregate ) return '';
			$observed = array();
			foreach ( $contracts as $name => $contract ) {
				$hash = self::digest( $contract );
				if ( '' === $hash ) return '';
				$observed[$name] = $hash;
			}
			ksort( $observed, SORT_STRING );
			$members = $observed;
			return $aggregate;
		} catch ( Throwable $error ) { return ''; }
	}

	/** Reuse the existing update-continuation contract observer for status reports. */
	public static function observe_write_contracts() {
		$members = null;
		$fingerprint = self::write_contract_fingerprint( $members );
		return array(
			'state' => '' !== $fingerprint ? 'observed' : 'not_observed',
			'fingerprint' => $fingerprint, 'members' => $members,
			'authorizing' => false, 'mutation_performed' => false,
		);
	}

	/** Per-ability evidence is diagnostic only; legacy aggregate-only records remain valid. */
	private static function write_contract_delta( $before, $after ) {
		$result = array( 'state' => 'not_observed', 'added' => array(), 'removed' => array(), 'changed' => array(), 'unchanged_count' => null, 'authorizing' => false );
		foreach ( array( $before, $after ) as $members ) {
			if ( ! is_array( $members ) || empty( $members ) ) return $result;
			foreach ( $members as $name => $hash ) {
				if ( ! is_string( $name ) || '' === $name || ! is_string( $hash ) || 1 !== preg_match( '/^[a-f0-9]{64}$/D', $hash ) ) return $result;
			}
		}
		$result['state'] = 'observed';
		$result['unchanged_count'] = 0;
		foreach ( $before as $name => $hash ) {
			if ( ! isset( $after[$name] ) ) $result['removed'][] = $name;
			elseif ( ! hash_equals( $hash, $after[$name] ) ) $result['changed'][] = $name;
			else ++$result['unchanged_count'];
		}
		foreach ( $after as $name => $hash ) if ( ! isset( $before[$name] ) ) $result['added'][] = $name;
		foreach ( array( 'added', 'removed', 'changed' ) as $key ) sort( $result[$key], SORT_STRING );
		return $result;
	}

	/** Read-only worklist; historical grants do not authorize restoration. */
	private static function selective_reconciliation_plan( array $delta, $before, $after, $approved, $plan, $classification, $prior_snapshot = null ) {
		$result = array( 'state' => 'not_observed', 'rows' => array(), 'counts' => array(), 'authorizing' => false, 'mutation_performed' => false, 'automatic_execution_allowed' => false, 'shared_classification' => $classification );
		if ( 'observed' !== ( $delta['state'] ?? null ) || ! is_array( $approved ) || ! is_array( $plan )
			|| ! is_array( $plan['rows'] ?? null ) || count( $plan['rows'] ) !== count( $after )
			|| count( $after ) !== ( $plan['write_tool_count'] ?? null ) ) return $result;
		$prior = array();
		foreach ( $approved as $pair ) {
			if ( ! is_array( $pair ) || ! is_string( $pair['server_id'] ?? null ) ) return $result;
			if ( 'mad4b-write' !== $pair['server_id'] ) continue;
			$name = $pair['ability'] ?? null; $provider = $pair['provider'] ?? null;
			if ( ! is_string( $name ) || ! isset( $before[$name] ) || isset( $prior[$name] )
				|| ! is_string( $provider ) || '' === $provider ) return $result;
			$prior[$name] = $provider;
		}
		if ( count( $prior ) !== count( $before ) ) return $result;
		$live = array();
		foreach ( $plan['rows'] as $row ) {
			if ( ! is_array( $row ) || ! is_string( $row['ability'] ?? null ) || ! isset( $after[$row['ability']] )
				|| isset( $live[$row['ability']] ) || ! is_bool( $row['mounted'] ?? null )
				|| ! is_string( $row['provider'] ?? null ) || ! is_bool( $row['exact_grant_present'] ?? null )
				|| ! in_array( $row['grant_state'] ?? null, array( 'unmounted', 'explicit_deny', 'exact_current_environment', 'missing_exact_grant', 'broad_environment_grant' ), true ) ) return $result;
			// A known unmounted provider is a local observation, not removal
			// of the Ability or loss of the entire inventory.
			if ( ! $row['mounted'] ) {
				if ( '' !== $row['provider'] || 'unmounted' !== $row['grant_state'] || $row['exact_grant_present'] ) return $result;
			} elseif ( '' === $row['provider'] || 'unmounted' === $row['grant_state']
				|| ( 'exact_current_environment' === $row['grant_state'] ) !== $row['exact_grant_present'] ) return $result;
			$live[$row['ability']] = $row;
		}
		// Conflicting or incomplete grant evidence cannot establish a clean
		// retain action. The worklist is not authorization and never restores.
		$conflicts = array();
		foreach ( array( 'duplicate_exact_allow_grants', 'broad_environment_grants', 'stale_allow_grants', 'unreviewed_stale_allow_grants' ) as $field ) {
			if ( ! is_array( $plan[$field] ?? null ) ) return $result;
			foreach ( $plan[$field] as $conflict ) {
				if ( ! is_array( $conflict ) || ! is_string( $conflict['ability'] ?? null ) || '' === $conflict['ability'] ) return $result;
				$conflicts[$conflict['ability']] = true;
			}
		}
		// Identify lifecycle changes separately from the grant action. A matching
		// schema or historical grant is not proof of equivalent implementation.
		$result['lifecycle_counts'] = array();
		// Do not infer persistence of the exact grant record from the pair alone.
		// The existing sealed snapshot includes constraints, subject and grant rows.
		$prior_records = $prior_snapshot['persisted_grant_records_fingerprint'] ?? null;
		$live_records = $plan['persisted_grant_records_fingerprint'] ?? null;
		$prior_agent = $prior_snapshot['agent_public_id'] ?? null;
		$records_observed = is_string( $prior_records ) && 1 === preg_match( '/^[a-f0-9]{64}$/D', $prior_records )
			&& is_string( $live_records ) && 1 === preg_match( '/^[a-f0-9]{64}$/D', $live_records )
			&& is_string( $prior_agent ) && '' !== $prior_agent
			&& is_string( $plan['agent_public_id'] ?? null ) && '' !== $plan['agent_public_id'];
		$result['grant_record_continuity'] = ! $records_observed ? 'not_observed'
			: ( hash_equals( $prior_records, $live_records ) && hash_equals( $prior_agent, $plan['agent_public_id'] )
				? 'same_snapshot' : 'changed_snapshot' );
		$result['continuity_evidence_counts'] = array();
		$names = array_unique( array_merge( array_keys( $prior ), array_keys( $live ) ) );
		sort( $names, SORT_STRING );
		foreach ( $names as $name ) {
			$old = $prior[$name] ?? null; $row = $live[$name] ?? null;
			$provider = $row['provider'] ?? null; $grant = $row['grant_state'] ?? null;
			if ( null === $row ) $action = 'review_retirement';
			elseif ( 'explicit_deny' === $grant ) $action = 'preserve_deny';
			elseif ( isset( $conflicts[$name] ) ) $action = 'review_grant_conflict';
			elseif ( 'unmounted' === $grant ) $action = 'review_provider_unavailable';
			elseif ( null === $old ) $action = 'evaluate_new_capability';
			elseif ( $old !== $provider || ! hash_equals( $before[$name], $after[$name] ) ) $action = 'review_changed_contract';
			elseif ( 'exact_current_environment' === $grant && true === ( $row['exact_grant_present'] ?? null ) ) $action = self::CLASS_HARD === $classification ? 'hold_existing_grant_shared_blocker' : 'retain_existing_grant';
			elseif ( 'missing_exact_grant' === $grant && false === ( $row['exact_grant_present'] ?? null ) ) $action = 'review_missing_prior_grant';
			else $action = 'review_grant_conflict';
			$contract_match = null === $old || null === $row ? null : hash_equals( $before[$name], $after[$name] );
			$lifecycle = null === $row ? 'retirement_candidate'
				: ( null === $old ? 'new_capability'
					: ( ! $row['mounted'] ? 'provider_unavailable'
						: ( $old !== $provider ? 'provider_transition_candidate'
							: ( $contract_match ? 'unchanged_contract' : 'changed_contract' ) ) ) );
			$evidence = 'review_required';
			if ( 'hold_existing_grant_shared_blocker' === $action ) $evidence = 'shared_blocker';
			elseif ( 'retain_existing_grant' === $action ) {
				$evidence = 'same_snapshot' === $result['grant_record_continuity']
					? 'existing_record_and_contract_match' : 'record_continuity_unverified';
			}
			$result['continuity_evidence_counts'][$evidence] = ( $result['continuity_evidence_counts'][$evidence] ?? 0 ) + 1;
			$result['rows'][] = array(
				'ability' => $name, 'previous_provider' => $old, 'current_provider' => $provider,
				'grant_state' => $grant, 'action' => $action, 'lifecycle' => $lifecycle,
				'contract_match' => $contract_match, 'continuity_evidence' => $evidence, 'semantic_equivalence_verified' => false,
				'provider_transfer_authorized' => false, 'retirement_authorized' => false,
				'execution_authorized' => false,
			);
			$result['lifecycle_counts'][$lifecycle] = ( $result['lifecycle_counts'][$lifecycle] ?? 0 ) + 1;
			$result['counts'][$action] = ( $result['counts'][$action] ?? 0 ) + 1;
		}
		ksort( $result['counts'], SORT_STRING );
		ksort( $result['lifecycle_counts'], SORT_STRING );
		ksort( $result['continuity_evidence_counts'], SORT_STRING );
		$result['state'] = 'observed';
		return $result;
	}

	public static function evaluate_and_rebind( $lease_token = '' ) {
		$fence = class_exists( 'MAD4B_SCP_Runtime_Maintenance_Lease' ) ? MAD4B_SCP_Runtime_Maintenance_Lease::refresh( $lease_token, 'runtime_convergence' ) : new WP_Error( 'mad4b_post_update_continuation_lease_required', 'Convergence maintenance lease is required.' );
		if ( is_wp_error( $fence ) ) return $fence;
		$permit = self::active_permit_or_error();
		if ( is_wp_error( $permit ) ) return $permit;
		if ( ! in_array( isset( $permit['state'] ) ? (string) $permit['state'] : '', array( 'exact_readback_verified', 'pending_convergence' ), true ) ) {
			return new WP_Error( 'mad4b_post_update_continuation_state_invalid', 'Continuation is not ready for zero-delta evaluation.' );
		}

		$classification = self::classify_current_delta( $permit );
		if ( self::CLASS_ZERO !== $classification['classification'] ) {
			$terminal = self::CLASS_HARD === $classification['classification'] ? 'blocked' : 'owner_gate';
			return self::transition_terminal( $permit, $terminal, $classification['classification'], $classification['reasons'], $classification );
		}

		if ( ! self::continuation_skill_dependency_ready( $permit ) ) return new WP_Error( 'mad4b_post_update_continuation_skills_certification_required', 'Exact current-build Skill certification is required when the feature is enabled or its prior state is unknown.' );

		$claimed = self::transition( $permit, array(
			'state' => 'executing',
			'claimed' => true,
			'claimed_at' => gmdate( 'c' ),
			'classification' => self::CLASS_ZERO,
			'classification_reasons' => array(),
		) );
		if ( is_wp_error( $claimed ) ) return $claimed;
		$permit = $claimed;

		$plan = class_exists( 'MAD4B_SCP_Staging_Write_Authority' ) ? MAD4B_SCP_Staging_Write_Authority::reconciliation_plan() : array();
		if ( ! is_array( $plan ) ) return self::execution_failed( $permit, 'write_reconciliation_plan_unavailable' );
		$binding = MAD4B_SCP_Staging_Write_Authority::candidate_binding_status();
		$context = self::binding_context( $permit, $plan, $binding );
		if ( is_wp_error( $context ) ) return self::execution_failed( $permit, $context->get_error_code() );

		self::$executing_context_digest = self::digest( $context );
		try {
		$result = MAD4B_SCP_Staging_Write_Authority::bind_candidate_identity(
			(string) $permit['target_identity']['source_commit_sha'],
			(string) $permit['target_identity']['build_fingerprint'],
			$context
		);
		} finally { self::$executing_context_digest = null; }
		if ( is_wp_error( $result ) ) return self::execution_failed( $permit, $result->get_error_code() );

		$post = self::classify_current_delta( $permit, true );
		$binding_after = MAD4B_SCP_Staging_Write_Authority::candidate_binding_status();
		if ( self::CLASS_ZERO !== $post['classification'] || empty( $binding_after['match'] ) ) {
			return self::execution_failed( $permit, 'post_update_continuation_postcondition_failed', $post );
		}

		$consumed = self::read_permit();
		if ( ! is_array( $consumed ) || empty( $consumed['consumed'] ) || 'consumed' !== $consumed['state'] || $consumed['permit_id'] !== $permit['permit_id'] ) return self::execution_failed( $permit, 'atomic_consume_readback_failed' );
		return array(
			'contract' => self::CONTRACT,
			'state' => 'completed',
			'classification' => self::CLASS_ZERO,
			'candidate_binding' => $binding_after,
			'permit_id' => (string) $consumed['permit_id'],
			'permit_digest' => (string) $consumed['permit_digest'],
			'grant_changes' => 0,
			'production_mutation' => false,
			'breakglass' => false,
		);
	}

	public static function validate_binding_context( array $context, array $current_identity ) {
		if ( null === self::$executing_context_digest || ! hash_equals( self::$executing_context_digest, self::digest( $context ) ) ) return new WP_Error( 'mad4b_post_update_continuation_request_proof_required', 'Continuation binding can only execute within the claimed lifecycle request.' );
		$permit = self::read_permit();
		if ( ! is_array( $permit ) || self::CONTRACT !== ( isset( $permit['contract'] ) ? (string) $permit['contract'] : '' ) ) {
			return new WP_Error( 'mad4b_post_update_continuation_permit_missing', 'Post-update continuation permit is unavailable.' );
		}
		if ( 'executing' !== ( isset( $permit['state'] ) ? (string) $permit['state'] : '' ) || empty( $permit['claimed'] ) || ! empty( $permit['consumed'] ) ) {
			return new WP_Error( 'mad4b_post_update_continuation_not_claimed', 'Post-update continuation must be atomically claimed before candidate binding.' );
		}
		if ( ! self::permit_active( $permit, true ) ) return new WP_Error( 'mad4b_post_update_continuation_expired', 'Post-update continuation is expired or terminal.' );
		if ( ! self::integrity_valid( $permit ) ) return new WP_Error( 'mad4b_post_update_continuation_integrity_failed', 'Claimed continuation permit integrity failed.' );
		$delta = self::classify_current_delta( $permit );
		if ( self::CLASS_ZERO !== $delta['classification'] ) return new WP_Error( 'mad4b_post_update_continuation_live_delta_changed', 'Continuation authority changed before candidate binding.' );
		if ( ! self::continuation_skill_dependency_ready( $permit ) ) return new WP_Error( 'mad4b_post_update_continuation_skills_certification_required', 'Skill dependency changed before candidate binding.' );
		$ctx = isset( $context['continuation_permit'] ) && is_array( $context['continuation_permit'] ) ? $context['continuation_permit'] : array();
		if ( empty( $ctx['permit_id'] ) || empty( $ctx['permit_digest'] )
			|| ! hash_equals( (string) $permit['permit_id'], (string) $ctx['permit_id'] )
			|| ! hash_equals( (string) $permit['permit_digest'], (string) $ctx['permit_digest'] ) ) {
			return new WP_Error( 'mad4b_post_update_continuation_context_mismatch', 'Candidate binding continuation context does not match the claimed permit.' );
		}
		if ( ! self::identity_matches( $permit['target_identity'], $current_identity ) ) return new WP_Error( 'mad4b_post_update_continuation_target_drift', 'Current package identity no longer matches the continuation target.' );
		$actor = isset( $context['actor'] ) && is_array( $context['actor'] ) ? $context['actor'] : array();
		$stored_actor = isset( $permit['actor'] ) && is_array( $permit['actor'] ) ? $permit['actor'] : array();
		foreach ( array( 'subject_fingerprint', 'issuer_fingerprint', 'client_fingerprint', 'session_fingerprint' ) as $field ) {
			if ( empty( $actor[ $field ] ) || empty( $stored_actor[ $field ] ) || ! hash_equals( (string) $stored_actor[ $field ], (string) $actor[ $field ] ) ) {
				return new WP_Error( 'mad4b_post_update_continuation_actor_mismatch', 'Captured OAuth actor attribution does not match the continuation permit.', array( 'field' => $field ) );
			}
		}
		if ( (int) ( $actor['wp_user_id'] ?? 0 ) !== (int) ( $stored_actor['wp_user_id'] ?? -1 ) ) return new WP_Error( 'mad4b_post_update_continuation_actor_user_mismatch', 'Continuation WordPress actor changed.' );
		return true;
	}

	public static function consume_binding_context( array $context ) {
		if ( null === self::$executing_context_digest || ! hash_equals( self::$executing_context_digest, self::digest( $context ) ) ) return new WP_Error( 'mad4b_post_update_continuation_request_proof_required', 'Atomic consume requires the claimed lifecycle request.' );
		$permit = self::read_permit();
		if ( ! is_array( $permit ) || ! self::integrity_valid( $permit ) || ! self::permit_active( $permit, true ) || 'executing' !== $permit['state'] || (int) $permit['generation'] !== (int) ( $context['continuation_permit']['generation'] ?? -1 ) ) return new WP_Error( 'mad4b_post_update_continuation_consume_fence_lost', 'Continuation claim changed inside candidate transaction.' );
		$delta = self::classify_current_delta( $permit, true );
		if ( self::CLASS_ZERO !== $delta['classification'] ) return new WP_Error( 'mad4b_post_update_continuation_postcondition_drift', 'Continuation postconditions changed inside candidate transaction.' );
		if ( ! self::continuation_skill_dependency_ready( $permit ) ) return new WP_Error( 'mad4b_post_update_continuation_skills_certification_required', 'Skill dependency changed inside candidate binding transaction.' );
		$consumed = self::transition( $permit, array( 'state' => 'consumed', 'consumed' => true, 'consumed_at' => gmdate( 'c' ), 'classification' => self::CLASS_ZERO, 'candidate_binding_match' => true ) );
		if ( is_wp_error( $consumed ) ) return $consumed;
		$audit = self::audit( 'consumed', $consumed, array( 'binding_mutation_performed' => true, 'grant_mutation_performed' => false ), true );
		return is_wp_error( $audit ) ? $audit : $consumed;
	}

	public static function cancel( $reason = 'cancelled', $target_identity = array() ) {
		$permit = self::read_permit();
		if ( ! is_array( $permit ) || self::CONTRACT !== ( isset( $permit['contract'] ) ? (string) $permit['contract'] : '' ) ) return true;
		if ( ! empty( $target_identity ) && isset( $permit['target_identity'] ) && is_array( $permit['target_identity'] ) ) {
			$target = self::target_identity( $target_identity );
			if ( is_wp_error( $target ) || ! self::identity_matches( $permit['target_identity'], $target ) ) return true;
		}
		if ( ! empty( $permit['consumed'] ) ) return true;
		$cancelled = self::transition( $permit, array(
			'state' => 'cancelled',
			'classification' => self::CLASS_HARD,
			'classification_reasons' => array( sanitize_key( (string) $reason ) ),
			'cancelled_at' => gmdate( 'c' ),
			'claimed' => false,
		) );
		if ( ! is_wp_error( $cancelled ) ) self::audit( 'cancelled', $cancelled, array( 'reason' => sanitize_key( (string) $reason ) ) );
		return $cancelled;
	}

	private static function classify_current_delta( array $permit, $post_bind = false ) {
		$reasons = array();
		$hard = array();
		$review = array();
		if ( 'staging' !== ( class_exists( 'MAD4B_SCP_Site_Profile' ) ? sanitize_key( (string) MAD4B_SCP_Site_Profile::current_environment() ) : '' ) ) $hard[] = 'production_or_environment_changed';
		if ( self::breakglass_enabled() ) $hard[] = 'breakglass_excluded';
		// Read the registered contracts once per classification. Distinguish
		// missing evidence from a proven change; neither admits continuation.
		$previous_contracts = $permit['write_contract_fingerprint'] ?? '';
		$current_contracts = self::write_contract_fingerprint( $current_members );
		$contract_delta = self::write_contract_delta( $permit['write_contract_members'] ?? null, $current_members );
		if ( ! is_string( $previous_contracts ) || 1 !== preg_match( '/^[a-f0-9]{64}$/D', $previous_contracts )
			|| ! is_string( $current_contracts ) || 1 !== preg_match( '/^[a-f0-9]{64}$/D', $current_contracts ) ) {
			$review[] = 'write_contract_evidence_unavailable';
		} elseif ( ! hash_equals( $previous_contracts, $current_contracts ) ) {
			$review[] = 'write_contract_changed';
		}

		$current_identity_result = self::current_identity();
		$current_identity = is_wp_error( $current_identity_result ) ? array( 'available' => false ) : $current_identity_result;
		if ( is_wp_error( $current_identity_result ) || ! self::identity_matches( $permit['target_identity'], $current_identity_result ) ) $hard[] = 'package_identity_mismatch';
		if ( ! self::continuation_release_valid( $permit ) ) $hard[] = 'release_trust_invalid';

		$site = isset( $permit['site'] ) && is_array( $permit['site'] ) ? $permit['site'] : array();
		$current_revision = class_exists( 'MAD4B_SCP_Site_Profile' ) ? MAD4B_SCP_Site_Profile::revision() : 0;
		$current_digest = class_exists( 'MAD4B_SCP_Site_Profile' ) ? strtolower( (string) MAD4B_SCP_Site_Profile::profile_digest() ) : '';
		$current_origin = class_exists( 'MAD4B_SCP_Site_Profile' ) ? untrailingslashit( (string) MAD4B_SCP_Site_Profile::current_origin() ) : '';
		if ( (int) ( isset( $site['profile_revision'] ) ? $site['profile_revision'] : -1 ) !== (int) $current_revision
			|| empty( $site['profile_digest'] ) || ! hash_equals( (string) $site['profile_digest'], $current_digest )
			|| empty( $site['origin'] ) || ! hash_equals( (string) $site['origin'], $current_origin ) ) $review[] = 'site_profile_changed';

		if ( empty( $site['site_uuid'] ) || ! hash_equals( (string) $site['site_uuid'], strtolower( (string) MAD4B_SCP_Site_Profile::site_uuid() ) ) ) $hard[] = 'site_uuid_changed';
		$binding = MAD4B_SCP_Staging_Write_Authority::candidate_binding_status();
		$expected_previous = $post_bind ? $permit['target_identity'] : $permit['previous_binding'];
		foreach ( array( 'source_commit_sha', 'build_fingerprint', 'package_manifest_digest', 'artifact_identity' ) as $field ) {
			if ( empty( $expected_previous[ $field ] ) || ! hash_equals( (string) $expected_previous[ $field ], (string) ( $binding[ 'stored_' . $field ] ?? '' ) ) ) $hard[] = 'previous_binding_changed';
		}
		$transport = self::transport_snapshot();
		$pre_transport = isset( $permit['transport_snapshot']['fingerprint'] ) ? (string) $permit['transport_snapshot']['fingerprint'] : '';
		if ( empty( $transport['inventory_ready'] ) || '' === $pre_transport || empty( $transport['fingerprint'] ) || ! hash_equals( $pre_transport, (string) $transport['fingerprint'] ) ) $review[] = 'transport_inventory_changed';

		$plan = class_exists( 'MAD4B_SCP_Staging_Write_Authority' ) ? MAD4B_SCP_Staging_Write_Authority::reconciliation_plan() : array();
		if ( ! is_array( $plan ) ) $hard[] = 'write_reconciliation_plan_unavailable';
		else {
			$post = self::write_snapshot( $plan );
			if ( ! empty( $post['breakglass_included'] ) ) $hard[] = 'breakglass_excluded';
			foreach ( array( 'unreviewed_stale_allow_grants_count', 'broad_environment_grants_count', 'duplicate_exact_allow_grants_count', 'current_agent_wildcard_grants', 'global_registry_wildcard_grants' ) as $field ) {
				if ( ! empty( $post[ $field ] ) ) $hard[] = $field;
			}
			if ( ! empty( $post['stale_allow_grants_count'] ) ) $hard[] = 'stale_allow_grants_present';
			$pre = isset( $permit['write_snapshot'] ) && is_array( $permit['write_snapshot'] ) ? $permit['write_snapshot'] : array();
			if ( (int) ( isset( $post['write_tool_count'] ) ? $post['write_tool_count'] : -1 ) !== (int) ( isset( $pre['write_tool_count'] ) ? $pre['write_tool_count'] : -2 )
				|| empty( $post['write_inventory_fingerprint'] ) || empty( $pre['write_inventory_fingerprint'] )
				|| ! hash_equals( (string) $pre['write_inventory_fingerprint'], (string) $post['write_inventory_fingerprint'] ) ) $review[] = 'write_inventory_changed';
			if ( empty( $pre['persisted_grant_records_fingerprint'] ) || empty( $post['persisted_grant_records_fingerprint'] ) || ! hash_equals( (string) $pre['persisted_grant_records_fingerprint'], (string) $post['persisted_grant_records_fingerprint'] ) ) $hard[] = 'persisted_grant_records_changed';
			if ( empty( $pre['agent_public_id'] ) || $pre['agent_public_id'] !== $post['agent_public_id'] ) $hard[] = 'authority_agent_changed';
			if ( ! empty( $post['exact_grants_missing_count'] ) ) $review[] = 'exact_grants_changed';
			if ( empty( $post['grant_rows_fingerprint'] ) || empty( $pre['grant_rows_fingerprint'] )
				|| ! hash_equals( (string) $pre['grant_rows_fingerprint'], (string) $post['grant_rows_fingerprint'] ) ) {
				// Clean shape + changed row fingerprint means a bounded authority
				// delta and requires owner review. An unexplained same-shape TOCTOU
				// after binding claim is treated as hard.
				if ( $post_bind ) $hard[] = 'grant_rows_fingerprint_changed';
				else $review[] = 'grant_rows_fingerprint_changed';
			}
		}
		if ( empty( $permit['actor']['oauth_attribution_complete'] ) ) $review[] = 'oauth_actor_attribution_unavailable';
		$actor_user_id = (int) ( $permit['actor']['wp_user_id'] ?? 0 );
		$actor_user = $actor_user_id > 0 ? get_userdata( $actor_user_id ) : false;
		if ( ! $actor_user || ! MAD4B_SCP_Site_Profile::user_is_enrolled( $actor_user_id ) || ! user_can( $actor_user, 'manage_options' ) ) $hard[] = 'captured_actor_authority_revoked';

		$hard = array_values( array_unique( array_map( 'sanitize_key', $hard ) ) );
		$review = array_values( array_unique( array_map( 'sanitize_key', $review ) ) );
		if ( ! empty( $hard ) ) {
			$classification = self::CLASS_HARD;
			$reasons = array_merge( $hard, $review );
		} elseif ( ! empty( $review ) ) {
			$classification = self::CLASS_REVIEW;
			$reasons = $review;
		} else {
			$classification = self::CLASS_ZERO;
		}
		return array(
			'classification' => $classification,
			'reasons' => array_values( array_unique( $reasons ) ),
			'current_identity' => $current_identity,
			'write_contract_delta' => $contract_delta,
			'selective_reconciliation_plan' => self::selective_reconciliation_plan( $contract_delta, $permit['write_contract_members'] ?? null, $current_members, $permit['approved_grants'] ?? null, $plan, $classification, $permit['write_snapshot'] ?? null ),
			'transport_snapshot' => $transport,
			'write_snapshot' => isset( $post ) ? $post : array(),
		);
	}

	private static function binding_context( array $permit, array $plan, array $binding ) {
		if ( empty( $permit['actor']['oauth_attribution_complete'] ) ) return new WP_Error( 'mad4b_post_update_continuation_actor_required', 'Exact captured OAuth actor attribution is required for automatic continuation.' );
		$actor = $permit['actor'];
		$actor['identity_method'] = 'self_update_continuation';
		$actor['agent_public_id'] = isset( $plan['agent_public_id'] ) ? (string) $plan['agent_public_id'] : '';
		$actor['transport_server_id'] = 'self-update-continuation';
		return array(
			'contract' => 'mad4b.staging-write-candidate-binding.v2',
			'operation_basis' => array(
				'source' => 'self_update_continuation',
				'contract' => self::CONTRACT,
				'confirmation' => (string) $permit['permit_digest'],
			),
			'operation_id' => wp_generate_uuid4(),
			'correlation_id' => 'post-update:' . (string) $permit['permit_id'],
			'actor' => $actor,
			'site' => isset( $permit['site'] ) ? $permit['site'] : array(),
			'reviewed_previous_binding' => isset( $permit['previous_binding'] ) ? $permit['previous_binding'] : array(),
			'pre_bind_persisted_binding' => class_exists( 'MAD4B_SCP_Staging_Write_Candidate_Binding' )
				? MAD4B_SCP_Staging_Write_Candidate_Binding::audit_binding_snapshot( $binding )
				: self::bounded_binding( $binding ),
			'previous_binding' => isset( $permit['previous_binding'] ) ? $permit['previous_binding'] : array(),
			'target_binding' => $permit['target_identity'],
			'write_snapshot' => self::write_snapshot( $plan ),
			'confirmation' => (string) $permit['permit_digest'],
			'mutation_class' => 'candidate_binding_only',
			'continuation_permit' => array(
				'permit_id' => (string) $permit['permit_id'],
				'permit_digest' => (string) $permit['permit_digest'],
				'generation' => (int) $permit['generation'],
			),
		);
	}

	private static function capture_actor() {
		$identity = class_exists( 'MAD4B_SCP_Identity_Context' ) ? MAD4B_SCP_Identity_Context::current() : array();
		$actor = array(
			'actor_type' => 'oauth',
			'wp_user_id' => 0,
			'subject_fingerprint' => '',
			'issuer_fingerprint' => '',
			'client_fingerprint' => '',
			'session_fingerprint' => '',
			'oauth_attribution_complete' => false,
		);
		if ( is_wp_error( $identity ) || ! is_array( $identity ) || empty( $identity['authenticated'] ) || 'oauth2_bearer' !== ( isset( $identity['auth_method'] ) ? (string) $identity['auth_method'] : '' ) ) return $actor;
		$actor['wp_user_id'] = isset( $identity['wp_user_id'] ) ? absint( $identity['wp_user_id'] ) : 0;
		foreach ( array( 'subject_fingerprint', 'issuer_fingerprint', 'client_fingerprint', 'session_fingerprint' ) as $field ) {
			$actor[ $field ] = isset( $identity[ $field ] ) ? strtolower( trim( (string) $identity[ $field ] ) ) : '';
		}
		$actor['oauth_attribution_complete'] = $actor['wp_user_id'] > 0;
		foreach ( array( 'subject_fingerprint', 'issuer_fingerprint', 'client_fingerprint', 'session_fingerprint' ) as $field ) {
			if ( 1 !== preg_match( '/^[a-f0-9]{64}$/', $actor[ $field ] ) ) $actor['oauth_attribution_complete'] = false;
		}
		return $actor;
	}

	private static function transport_snapshot() {
		$ids = class_exists( 'MAD4B_SCP_Servers' ) && method_exists( 'MAD4B_SCP_Servers', 'expected_server_ids' ) ? MAD4B_SCP_Servers::expected_server_ids() : array();
		$rows = array();
		foreach ( $ids as $id ) {
			$rows[] = array( 'server_id' => sanitize_key( (string) $id ) );
		}
		usort( $rows, static function ( $a, $b ) { return strcmp( $a['server_id'], $b['server_id'] ); } );
		$kernel = class_exists( 'MAD4B_SCP_Connection_Identity_Resolver' ) ? MAD4B_SCP_Connection_Identity_Resolver::kernel() : array();
		$snapshot = array(
			'adapter_version' => defined( 'WP_MCP_VERSION' ) ? (string) WP_MCP_VERSION : '',
			'servers' => $rows,
			'connection_kernel_fingerprint' => isset( $kernel['kernel_fingerprint'] ) ? (string) $kernel['kernel_fingerprint'] : '',
			'issuer' => isset( $kernel['oauth']['issuer'] ) ? (string) $kernel['oauth']['issuer'] : '',
			'resource' => isset( $kernel['resource']['url'] ) ? (string) $kernel['resource']['url'] : '',
		);
		$peer = class_exists( 'MAD4B_SCP_MCP_Peer_Governance' ) ? MAD4B_SCP_MCP_Peer_Governance::status() : array();
		$peer_blockers = isset( $peer['blockers'] ) && is_array( $peer['blockers'] )
			? array_values( array_unique( array_map( 'sanitize_key', $peer['blockers'] ) ) )
			: array();
		sort( $peer_blockers, SORT_STRING );
		$snapshot['inventory_observed'] = ! empty( $peer['inventory_ready'] ) && ! empty( $peer['transport_inventory_fingerprint'] );
		$snapshot['inventory_ready'] = ! empty( $snapshot['inventory_observed'] ) && empty( $peer_blockers );
		$snapshot['inventory_reason'] = isset( $peer['reason'] ) ? sanitize_key( (string) $peer['reason'] ) : '';
		$snapshot['inventory_lifecycle_state'] = isset( $peer['inventory_lifecycle_state'] ) ? sanitize_key( (string) $peer['inventory_lifecycle_state'] ) : '';
		$snapshot['server_count'] = isset( $peer['server_count'] ) ? max( 0, (int) $peer['server_count'] ) : 0;
		$snapshot['transport_blockers'] = $peer_blockers;
		$snapshot['foreign_transport_unreviewed'] = ! empty( $peer['foreign_transport_unreviewed'] );
		$snapshot['write_side_channel_detected'] = ! empty( $peer['write_side_channel_detected'] );
		$snapshot['tool_inventory_fingerprint'] = isset( $peer['transport_inventory_fingerprint'] ) ? (string) $peer['transport_inventory_fingerprint'] : '';
		$snapshot['foreign_transport_inventory'] = isset( $peer['foreign_transport_inventory'] ) ? $peer['foreign_transport_inventory'] : array();
		$snapshot['fingerprint'] = self::digest( $snapshot );
		return $snapshot;
	}

	private static function write_snapshot( array $plan ) {
		$out = array(
			'write_tool_count' => isset( $plan['write_tool_count'] ) ? (int) $plan['write_tool_count'] : 0,
			'exact_grants_existing' => isset( $plan['exact_grants_existing'] ) ? (int) $plan['exact_grants_existing'] : 0,
			'write_inventory_fingerprint' => isset( $plan['write_inventory_fingerprint'] ) ? strtolower( (string) $plan['write_inventory_fingerprint'] ) : '',
			'grant_rows_fingerprint' => isset( $plan['grant_rows_fingerprint'] ) ? strtolower( (string) $plan['grant_rows_fingerprint'] ) : '',
			'persisted_grant_records_fingerprint' => isset( $plan['persisted_grant_records_fingerprint'] ) ? (string) $plan['persisted_grant_records_fingerprint'] : '',
			'agent_public_id' => isset( $plan['agent_public_id'] ) ? (string) $plan['agent_public_id'] : '',
			'breakglass_included' => ! empty( $plan['breakglass_included'] ),
		);
		foreach ( self::clean_fields() as $field ) $out[ $field ] = isset( $plan[ $field ] ) ? (int) $plan[ $field ] : -1;
		return $out;
	}

	private static function snapshot_clean( array $snapshot ) {
		if ( empty( $snapshot['write_tool_count'] ) || empty( $snapshot['write_inventory_fingerprint'] ) || empty( $snapshot['grant_rows_fingerprint'] ) || ! empty( $snapshot['breakglass_included'] ) ) return false;
		if ( (int) $snapshot['exact_grants_existing'] !== (int) $snapshot['write_tool_count'] || empty( $snapshot['persisted_grant_records_fingerprint'] ) || empty( $snapshot['agent_public_id'] ) ) return false;
		foreach ( self::clean_fields() as $field ) if ( ! array_key_exists( $field, $snapshot ) || 0 !== (int) $snapshot[ $field ] ) return false;
		return true;
	}

	private static function contains_hard_authority_drift( array $snapshot ) {
		foreach ( array( 'stale_allow_grants_count', 'unreviewed_stale_allow_grants_count', 'broad_environment_grants_count', 'duplicate_exact_allow_grants_count', 'current_agent_wildcard_grants', 'global_registry_wildcard_grants' ) as $field ) {
			if ( ! empty( $snapshot[ $field ] ) ) return true;
		}
		return ! empty( $snapshot['breakglass_included'] );
	}

	private static function current_identity() {
		if ( class_exists( 'MAD4B_SCP_Live_Acceptance_Observer' ) && method_exists( 'MAD4B_SCP_Live_Acceptance_Observer', 'build_provenance_identity_status' ) ) {
			$status = MAD4B_SCP_Live_Acceptance_Observer::build_provenance_identity_status();
			if ( is_array( $status ) && ! empty( $status['identity_ready'] ) ) return self::target_identity( $status );
		}
		return new WP_Error( 'mad4b_post_update_continuation_current_identity_unavailable', 'Exact current four-part package identity is unavailable.' );
	}

	private static function target_identity( array $target ) {
		$identity = array(
			'source_commit_sha' => isset( $target['source_commit_sha'] ) ? strtolower( trim( (string) $target['source_commit_sha'] ) ) : '',
			'build_fingerprint' => isset( $target['build_fingerprint'] ) ? strtolower( trim( (string) $target['build_fingerprint'] ) ) : '',
			'package_manifest_digest' => isset( $target['package_manifest_digest'] ) ? strtolower( trim( (string) $target['package_manifest_digest'] ) ) : '',
			'artifact_identity' => isset( $target['artifact_identity'] ) ? trim( (string) $target['artifact_identity'] ) : '',
		);
		if ( 1 !== preg_match( '/^[a-f0-9]{40}$/', $identity['source_commit_sha'] )
			|| 1 !== preg_match( '/^[a-f0-9]{64}$/', $identity['build_fingerprint'] )
			|| 1 !== preg_match( '/^[a-f0-9]{64}$/', $identity['package_manifest_digest'] )
			|| '' === $identity['artifact_identity'] ) {
			return new WP_Error( 'mad4b_post_update_continuation_target_identity_invalid', 'Exact four-part target identity is required.' );
		}
		return $identity;
	}

	/**
	 * Release verdicts remain mandatory everywhere except the already claimed
	 * owner-specific local WP-native Staging install. This narrower authority
	 * carries the existing write binding; it never certifies a release.
	 */
	private static function release_identity( array $target, $channel = '', $update_plan_sha256 = '' ) {
		$release = array(
			'archive_sha256' => isset( $target['archive_sha256'] ) ? strtolower( trim( (string) $target['archive_sha256'] ) ) : '',
			'release_verdict_run_id' => isset( $target['release_verdict_run_id'] ) ? absint( $target['release_verdict_run_id'] ) : 0,
			'release_verdict_success' => ! empty( $target['release_verdict_success'] ),
			'release_root_trust_verified' => ! empty( $target['release_root_trust_verified'] ),
			'published_from_master' => ! empty( $target['published_from_master'] ),
		);
		if ( self::release_trusted( $release ) ) return $release;
		if ( ! self::owner_self_certified_execution_active( $channel ) )
			return new WP_Error( 'mad4b_post_update_continuation_release_untrusted',
				'Continuation requires trusted master release evidence or a currently claimed exact owner Staging self-install.' );
		$identity = self::target_identity( $target );
		if ( is_wp_error( $identity ) ) return $identity;
		$site = MAD4B_SCP_Site_Profile::status();
		$plan = strtolower( trim( (string) $update_plan_sha256 ) );
		if ( ! is_array( $site ) || ! preg_match( '/^[a-f0-9]{64}$/D', $plan )
			|| ! preg_match( '/^[a-f0-9]{64}$/D', $release['archive_sha256'] )
			|| ! preg_match( '/^[a-f0-9]{40}$/D', $identity['source_commit_sha'] )
			|| empty( $site['site_uuid'] ) || empty( $site['profile_digest'] )
			|| empty( $site['canonical_origin'] ) )
			return new WP_Error( 'mad4b_post_update_continuation_self_certified_evidence_invalid',
				'Exact verified local package, approved update plan and enrolled Site Profile required.' );
		return array(
			'evidence_mode' => 'site_self_certified_staging',
			'archive_sha256' => $release['archive_sha256'],
			'source_commit_sha' => $identity['source_commit_sha'],
			'build_fingerprint' => $identity['build_fingerprint'],
			'package_manifest_digest' => $identity['package_manifest_digest'],
			'artifact_identity' => $identity['artifact_identity'],
			'update_plan_sha256' => $plan,
			'site_uuid' => strtolower( (string) $site['site_uuid'] ),
			'profile_digest' => strtolower( (string) $site['profile_digest'] ),
			'origin' => untrailingslashit( (string) $site['canonical_origin'] ),
			'release_certified' => false,
			'production_allowed' => false,
			'owner_step_up_verified_at_prepare' => true,
			'governed_execution_claim_verified_at_prepare' => true,
		);
	}

	private static function owner_self_certified_execution_active( $channel ) {
		if ( 'governed_staging_candidate_upload' !== (string) $channel
			|| ! class_exists( 'MAD4B_SCP_WP_Native_Self_Approval' )
			|| ! class_exists( 'MAD4B_SCP_Authorization' )
			|| ! method_exists( 'MAD4B_SCP_Authorization', 'execution_callback_started' )
			|| ! MAD4B_SCP_Authorization::execution_callback_started( MAD4B_SCP_WP_Native_Self_Approval::APPLY )
			|| ! class_exists( 'MAD4B_SCP_OAuth_Resource_Bridge' )
			|| ! MAD4B_SCP_OAuth_Resource_Bridge::verified_bearer_active()
			|| ! MAD4B_SCP_OAuth_Resource_Bridge::verified_bearer_has_scope( MAD4B_SCP_OAuth_Resource_Bridge::AUTHORITY_STEP_UP_SCOPE )
			|| ! class_exists( 'MAD4B_SCP_Local_OAuth_Server' )
			|| ! MAD4B_SCP_OAuth_Resource_Bridge::verified_bearer_client_is( MAD4B_SCP_Local_OAuth_Server::CHATGPT_CIMD_CLIENT_ID )
			|| ! current_user_can( 'manage_options' ) || ! current_user_can( 'update_plugins' )
			|| ! MAD4B_SCP_Site_Profile::user_is_enrolled( get_current_user_id() )
			|| 'staging' !== MAD4B_SCP_Site_Profile::current_environment()
			|| ! MAD4B_SCP_Site_Profile::origin_enrolled()
			|| ! MAD4B_SCP_Site_Profile::site_urls_match_enrollment() )
			return false;
		return true;
	}

	/** Re-check the *sealed*, site/plan/source-bound permit after replacing PHP. */
	private static function continuation_release_valid( array $permit ) {
		$release = isset( $permit['release'] ) && is_array( $permit['release'] ) ? $permit['release'] : array();
		if ( ! isset( $release['evidence_mode'] ) ) return self::release_trusted( $release );
		if ( 'site_self_certified_staging' !== $release['evidence_mode']
			|| 'governed_staging_candidate_upload' !== ( $permit['channel'] ?? '' )
			|| ! empty( $release['release_certified'] ) || ! empty( $release['production_allowed'] )
			|| empty( $release['owner_step_up_verified_at_prepare'] )
			|| empty( $release['governed_execution_claim_verified_at_prepare'] ) )
			return false;
		$identity = isset( $permit['target_identity'] ) && is_array( $permit['target_identity'] ) ? $permit['target_identity'] : array();
		$site = isset( $permit['site'] ) && is_array( $permit['site'] ) ? $permit['site'] : array();
		foreach ( array( 'source_commit_sha', 'build_fingerprint', 'package_manifest_digest', 'artifact_identity' ) as $key ) {
			if ( empty( $identity[$key] ) || empty( $release[$key] ) || ! hash_equals( (string) $identity[$key], (string) $release[$key] ) ) return false;
		}
		foreach ( array( 'site_uuid', 'origin', 'profile_digest' ) as $key ) {
			if ( empty( $site[$key] ) || empty( $release[$key] ) || ! hash_equals( (string) $site[$key], (string) $release[$key] ) ) return false;
		}
		return ! empty( $release['archive_sha256'] )
			&& preg_match( '/^[a-f0-9]{64}$/D', (string) $release['archive_sha256'] )
			&& ! empty( $release['update_plan_sha256'] )
			&& preg_match( '/^[a-f0-9]{64}$/D', (string) $release['update_plan_sha256'] )
			&& hash_equals( (string) ( $permit['update_plan_sha256'] ?? '' ), (string) $release['update_plan_sha256'] )
			&& ! empty( $site['environment'] ) && 'staging' === $site['environment'];
	}

	private static function release_trusted( array $release ) {
		return ! empty( $release['release_verdict_success'] )
			&& ! empty( $release['release_root_trust_verified'] )
			&& ! empty( $release['published_from_master'] )
			&& ! empty( $release['release_verdict_run_id'] )
			&& isset( $release['archive_sha256'] )
			&& 1 === preg_match( '/^[a-f0-9]{64}$/', (string) $release['archive_sha256'] );
	}

	private static function bounded_binding( array $binding ) {
		$out = array();
		foreach ( array( 'source_commit_sha', 'build_fingerprint', 'package_manifest_digest', 'artifact_identity' ) as $field ) {
			$stored = 'stored_' . $field;
			$out[ $field ] = isset( $binding[ $stored ] ) ? (string) $binding[ $stored ] : ( isset( $binding[ $field ] ) ? (string) $binding[ $field ] : '' );
		}
		return $out;
	}

	private static function breakglass_enabled() {
		return ( defined( 'MAD4B_MCP_BREAKGLASS_ENABLED' ) && true === constant( 'MAD4B_MCP_BREAKGLASS_ENABLED' ) )
			|| ( defined( 'MAD4B_SCP_RAW_SQL_BREAKGLASS_ENABLED' ) && true === constant( 'MAD4B_SCP_RAW_SQL_BREAKGLASS_ENABLED' ) );
	}

	private static function identity_matches( array $expected, $actual ) {
		if ( is_wp_error( $actual ) || ! is_array( $actual ) ) return false;
		foreach ( array( 'source_commit_sha', 'build_fingerprint', 'package_manifest_digest', 'artifact_identity' ) as $field ) {
			if ( empty( $expected[ $field ] ) || empty( $actual[ $field ] ) || ! hash_equals( (string) $expected[ $field ], (string) $actual[ $field ] ) ) return false;
		}
		return true;
	}

	private static function permit_active( $permit, $allow_executing = false ) {
		if ( ! is_array( $permit ) || self::CONTRACT !== ( isset( $permit['contract'] ) ? (string) $permit['contract'] : '' ) || ! empty( $permit['consumed'] ) ) return false;
		if ( empty( $permit['expires_at'] ) || absint( $permit['expires_at'] ) < time() ) return false;
		$states = array( 'prepared', 'exact_readback_verified', 'pending_convergence' );
		if ( $allow_executing ) $states[] = 'executing';
		return in_array( isset( $permit['state'] ) ? (string) $permit['state'] : '', $states, true );
	}

	private static function active_permit_or_error() {
		$permit = self::read_permit();
		if ( ! self::permit_active( $permit ) ) {
			$state = is_array( $permit ) && isset( $permit['state'] ) ? sanitize_key( (string) $permit['state'] ) : 'absent';
			$code = ! empty( $permit['consumed'] ) ? 'mad4b_post_update_continuation_replay_denied' : 'mad4b_post_update_continuation_unavailable';
			return new WP_Error( $code, 'No active one-time post-update continuation permit is available.', array( 'state' => $state ) );
		}
		if ( ! self::integrity_valid( $permit ) ) {
			return new WP_Error( 'mad4b_post_update_continuation_integrity_failed', 'Continuation permit integrity check failed.' );
		}
		return $permit;
	}

	private static function transition( array $permit, array $changes ) {
		$current = self::read_permit();
		if ( ! is_array( $current ) || empty( $current['permit_id'] ) || ! hash_equals( (string) $permit['permit_id'], (string) $current['permit_id'] )
			|| (int) $permit['generation'] !== (int) ( isset( $current['generation'] ) ? $current['generation'] : -1 ) ) {
			return new WP_Error( 'mad4b_post_update_continuation_generation_conflict', 'Continuation permit generation changed concurrently.' );
		}
		$next = array_merge( $current, $changes );
		$next['generation'] = (int) $current['generation'] + 1;
		$next['updated_at'] = gmdate( 'c' );
		$next['permit_digest'] = self::permit_digest( $next );
		$next['permit_seal'] = self::permit_seal( $next );
		return self::replace_permit( $current, $next );
	}

	private static function transition_terminal( array $permit, $state, $classification, array $reasons, array $extra = array() ) {
		$next = self::transition( $permit, array_merge( array(
			'state' => sanitize_key( (string) $state ),
			'classification' => (string) $classification,
			'classification_reasons' => array_values( array_unique( array_map( 'sanitize_key', $reasons ) ) ),
			'claimed' => false,
		), $extra ) );
		if ( ! is_wp_error( $next ) ) self::audit( $state, $next, array( 'mutation_performed' => false ) );
		return $next;
	}

	private static function execution_failed( array $permit, $reason, array $extra = array() ) {
		$blocked = self::transition_terminal( $permit, 'blocked', self::CLASS_HARD, array( sanitize_key( (string) $reason ) ), $extra );
		if ( is_wp_error( $blocked ) ) return $blocked;
		return new WP_Error( 'mad4b_post_update_continuation_execution_failed', 'Zero-delta candidate continuation failed closed and will not be retried automatically.', array(
			'reason' => sanitize_key( (string) $reason ),
			'permit_id' => isset( $permit['permit_id'] ) ? (string) $permit['permit_id'] : '',
		) );
	}

	private static function replace_permit( $expected, array $next ) {
		global $wpdb;
		$expected_exists = is_array( $expected ) && ! empty( $expected );
		if ( ! $expected_exists ) {
			$added = add_option( self::OPTION, $next, '', false );
			if ( ! $added ) return new WP_Error( 'mad4b_post_update_continuation_cas_conflict', 'Continuation permit was created concurrently.' );
			$stored = self::read_permit();
			return $stored === $next ? $stored : new WP_Error( 'mad4b_post_update_continuation_persist_readback_failed', 'New continuation permit did not read back exactly.' );
		}
		$old = maybe_serialize( $expected );
		$new = maybe_serialize( $next );
		$updated = $wpdb->query( $wpdb->prepare(
			"UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s",
			$new,
			self::OPTION,
			$old
		) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		if ( 1 !== (int) $updated ) return new WP_Error( 'mad4b_post_update_continuation_cas_conflict', 'Continuation permit changed concurrently.' );
		wp_cache_delete( self::OPTION, 'options' );
		wp_cache_delete( 'alloptions', 'options' );
		$stored = self::read_permit();
		if ( $stored !== $next || ! is_array( $stored ) || empty( $stored['permit_id'] ) || ! hash_equals( (string) $next['permit_id'], (string) $stored['permit_id'] )
			|| (int) $next['generation'] !== (int) ( isset( $stored['generation'] ) ? $stored['generation'] : -1 ) ) {
			return new WP_Error( 'mad4b_post_update_continuation_persist_readback_failed', 'Continuation permit CAS write did not read back exactly.' );
		}
		return $stored;
	}

	private static function read_permit() {
		global $wpdb;
		$raw = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::OPTION ) );
		return is_string( $raw ) ? maybe_unserialize( $raw ) : array();
	}
	private static function permit_seal( array $permit ) { return hash_hmac( 'sha256', self::permit_digest( $permit ), wp_salt( 'auth' ) ); }
	private static function integrity_valid( array $permit ) {
		return ! empty( $permit['permit_digest'] ) && ! empty( $permit['permit_seal'] ) && hash_equals( (string) $permit['permit_digest'], self::permit_digest( $permit ) ) && hash_equals( (string) $permit['permit_seal'], self::permit_seal( $permit ) );
	}

	private static function permit_digest( array $permit ) {
		$copy = $permit;
		unset( $copy['permit_digest'], $copy['permit_seal'], $copy['active'], $copy['expired'], $copy['mutation_performed'] );
		return self::digest( $copy );
	}

	private static function audit( $event, array $permit, array $extra = array(), $join_transaction = false ) {
		if ( ! class_exists( 'MAD4B_SCP_Audit' ) ) return new WP_Error( 'mad4b_post_update_continuation_audit_required', 'Continuation audit is unavailable.' );
		return MAD4B_SCP_Audit::record( 'mad4b/post-update-continuation-' . sanitize_key( (string) $event ), array_merge( array(
			'contract' => self::CONTRACT,
			'permit_id' => isset( $permit['permit_id'] ) ? (string) $permit['permit_id'] : '',
			'permit_digest' => isset( $permit['permit_digest'] ) ? (string) $permit['permit_digest'] : '',
			'generation' => isset( $permit['generation'] ) ? (int) $permit['generation'] : 0,
			'state' => isset( $permit['state'] ) ? sanitize_key( (string) $permit['state'] ) : '',
			'classification' => isset( $permit['classification'] ) ? (string) $permit['classification'] : '',
			'target_identity' => isset( $permit['target_identity'] ) ? $permit['target_identity'] : array(),
			'production_mutation' => false,
			'breakglass' => false,
		), $extra ), 'blocked' === ( isset( $permit['state'] ) ? (string) $permit['state'] : '' ) ? 'error' : 'ok', (bool) $join_transaction );
	}

	private static function digest( $value ) {
		$encoded = wp_json_encode( self::canonicalize( $value ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		return is_string( $encoded ) ? hash( 'sha256', $encoded ) : '';
	}

	private static function canonicalize( $value ) {
		if ( ! is_array( $value ) ) return $value;
		$is_list = empty( $value ) || array_keys( $value ) === range( 0, count( $value ) - 1 );
		if ( ! $is_list ) ksort( $value, SORT_STRING );
		foreach ( $value as $key => $item ) $value[ $key ] = self::canonicalize( $item );
		return $value;
	}
}
