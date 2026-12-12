<?php

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Generic post-deploy runtime convergence for governed non-Production sites.
 *
 * The class joins release identity, schema, managed Skills, authority binding,
 * external acceptance and provider closure into one dependency graph. Only
 * idempotent lifecycle work is eligible for automatic convergence. Candidate
 * binding, provider write certification, canaries and Production remain
 * separate governed gates.
 */
final class MAD4B_SCP_Runtime_Convergence {
	const CONTRACT = 'mad4b.runtime-convergence.v1';
	const STATUS_ABILITY = 'mad4b/runtime-convergence-status';
	const PLAN_ABILITY = 'mad4b/runtime-convergence-plan';
	const APPLY_ABILITY = 'mad4b/runtime-convergence-apply';
	const CONFIRMATION = 'CONVERGE STAGING RUNTIME';
	const CHECKPOINT_OPTION = 'mad4b_scp_runtime_convergence_v1';
	const LOCK_OPTION = 'mad4b_scp_runtime_maintenance_lock_v1';
	const CRON_HOOK = 'mad4b_scp_runtime_convergence_resume';
	const LOCK_TTL = 300;
	const MAX_TRANSIENT_RETRIES = 5;
	const POST_UPDATE_QUIET_SECONDS = 20;

	private static $booted = false;
	private static $abilities_registered = false;

	public static function post_update_quiet_seconds() {
		return self::POST_UPDATE_QUIET_SECONDS;
	}

	public static function maintenance_not_before() {
		$checkpoint = get_option( self::CHECKPOINT_OPTION, array() );
		if ( ! is_array( $checkpoint ) ) return 0;
		$explicit = isset( $checkpoint['resume_not_before'] ) ? absint( $checkpoint['resume_not_before'] ) : 0;
		if ( $explicit > 0 ) return $explicit;
		$source = isset( $checkpoint['source'] ) ? sanitize_key( (string) $checkpoint['source'] ) : '';
		$state = isset( $checkpoint['state'] ) ? sanitize_key( (string) $checkpoint['state'] ) : '';
		if ( 'self_update' !== $source || ! in_array( $state, array( 'pending_restart', 'pending_safe_phases', 'pending_manual_resume', 'waiting_for_exact_runtime_restart' ), true ) ) return 0;
		// Backward-compatible barrier: the update request runs the previously loaded
		// plugin code. Older builds therefore cannot persist resume_not_before, so
		// derive the same quiet window from the checkpoint timestamp on first boot.
		$stamp = isset( $checkpoint['updated_at'] ) ? strtotime( (string) $checkpoint['updated_at'] ) : false;
		if ( false === $stamp && isset( $checkpoint['created_at'] ) ) $stamp = strtotime( (string) $checkpoint['created_at'] );
		return false === $stamp ? 0 : max( 0, (int) $stamp + self::POST_UPDATE_QUIET_SECONDS );
	}

	public static function restart_grace_status() {
		$checkpoint = get_option( self::CHECKPOINT_OPTION, array() );
		$now = time();
		$not_before = self::maintenance_not_before();
		$source = is_array( $checkpoint ) && isset( $checkpoint['source'] ) ? sanitize_key( (string) $checkpoint['source'] ) : '';
		$state = is_array( $checkpoint ) && isset( $checkpoint['state'] ) ? sanitize_key( (string) $checkpoint['state'] ) : '';
		$barrier_states = array( 'pending_restart', 'pending_safe_phases', 'waiting_for_exact_runtime_restart', 'pending_manual_resume', 'blocked' );
		$target = is_array( $checkpoint ) && isset( $checkpoint['target_identity'] ) && is_array( $checkpoint['target_identity'] )
			? self::bounded_identity( $checkpoint['target_identity'] )
			: array();
		$current = ! empty( $target ) ? self::current_identity() : array();
		$identity_match = ! empty( $target ) && self::identity_matches( $target, $current );
		$convergence_pending = 'self_update' === $source && in_array( $state, $barrier_states, true );

		// A restored database can carry the paused self-update checkpoint of a
		// previous plugin package. Do not let historical audit state indefinitely
		// quarantine a later independently-ready build. Never replay or delete it.
		// All other pending/blocked states remain fail-closed.
		$historical_read_safe = false;
		$historical_capability_read_safe = false;
		$historical_audit_only = $convergence_pending && 'pending_manual_resume' === $state
			&& ! $identity_match && self::superseded_restart_checkpoint_ready( $checkpoint, $current, $not_before, $historical_read_safe, $historical_capability_read_safe );
		$active = $convergence_pending && ! $historical_audit_only;
		$quiet_period_active = $active && $not_before > $now;
		$missing_build_provenance = $active && ! $identity_match && empty( $current['source_commit_sha'] );
		$operator_action_required = $active && in_array( $state, array( 'pending_manual_resume', 'blocked' ), true );
		$retryable = $active && ! $operator_action_required;
		$retry_after = $retryable ? ( $quiet_period_active ? max( 1, $not_before - $now ) : 5 ) : 0;
		// Passive evidence distinguishes a brief quiet period from a stuck checkpoint.
		// These persisted timestamps never authorize a retry, clear a barrier or write an option.
		$created = isset( $checkpoint['created_at'] ) && is_string( $checkpoint['created_at'] ) ? strtotime( $checkpoint['created_at'] ) : false;
		$updated = isset( $checkpoint['updated_at'] ) && is_string( $checkpoint['updated_at'] ) ? strtotime( $checkpoint['updated_at'] ) : false;
		$classification = $historical_audit_only ? 'superseded_audit_only' : ( ! $active ? 'inactive' : ( $operator_action_required ? 'operator_action_required'
			: ( $quiet_period_active ? 'post_update_quiet_period' : ( ! $identity_match ? 'runtime_identity_unverified' : 'safe_phases_pending' ) ) ) );
		return array(
			'contract' => 'mad4b.runtime-restart-grace.v2',
			'active' => $active,
			'state' => $state,
			'convergence_pending' => $active,
			'persisted_checkpoint_pending' => $convergence_pending,
			'historical_checkpoint_audit_only' => $historical_audit_only,
			'historical_mcp_read_safe' => $historical_read_safe && $active,
			'historical_capability_read_safe' => $historical_capability_read_safe && $active,
			'quiet_period_active' => $quiet_period_active,
			'diagnostic_classification' => $classification,
			'checkpoint_created_at_utc' => false !== $created && $created > 0 ? gmdate( 'c', $created ) : '',
			'checkpoint_updated_at_utc' => false !== $updated && $updated > 0 ? gmdate( 'c', $updated ) : '',
			'checkpoint_age_seconds' => false !== $created && $created > 0 ? max( 0, $now - $created ) : null,
			'checkpoint_update_age_seconds' => false !== $updated && $updated > 0 ? max( 0, $now - $updated ) : null,
			'quiet_period_elapsed_but_pending' => $active && ! $quiet_period_active,
			'operator_action_required' => $operator_action_required,
			'missing_build_provenance' => $missing_build_provenance,
			'remediation_hint' => $missing_build_provenance ? 'install_verified_build_provenance_and_recheck_independent_phase_gates' : '',
			'resume_blocker' => is_array( $checkpoint ) ? sanitize_key( (string) ( $checkpoint['resume_blocker'] ?? '' ) ) : '',
			'last_error_code' => is_array( $checkpoint ) ? sanitize_key( (string) ( $checkpoint['last_error_code'] ?? '' ) ) : '',
			'transient_retry_count' => is_array( $checkpoint ) ? absint( $checkpoint['transient_retry_count'] ?? 0 ) : 0,
			'exact_runtime_identity_match' => $identity_match,
			'current_identity' => self::bounded_identity( $current ),
			'retryable' => $retryable,
			'retry_after_seconds' => $retry_after,
			'client_action' => $historical_audit_only ? 'none_historical_checkpoint_audit_only' : ( 'blocked' === $state
				? 'operator_repair_runtime_convergence'
				: ( $operator_action_required ? 'operator_resume_runtime_convergence' : 'retry_after_runtime_convergence' ) ),
			'resume_not_before' => $not_before,
			'target_identity' => $target,
			'background_maintenance_deferred' => $active,
			'read_only' => true,
			'mutation_performed' => false,
			'production_mutation' => false,
		);
	}

	/**
	 * Read-only, fail-closed check for an old self-update manual-resume barrier.
	 * A SHA mismatch alone is NEVER enough to open the MCP protocol.
	 * Recursion guard prevents diagnostic providers from resolving their own
	 * readiness against the restart barrier they are evaluating.
	 */
	private static function superseded_restart_checkpoint_ready( $checkpoint, $current, $not_before, &$historical_read_safe = false, &$historical_capability_read_safe = false ) {
		// Only inspect the expensive independent graph when the record is
		// provably a different, well-identified build, and outside quiet time.
		if ( ! is_array( $checkpoint ) || 'self_update' !== ( $checkpoint['source'] ?? '' )
			|| 'pending_manual_resume' !== ( $checkpoint['state'] ?? '' )
			|| $not_before > time() || ! is_array( $current ) ) return false;
		$target = isset( $checkpoint['target_identity'] ) && is_array( $checkpoint['target_identity'] )
			? self::bounded_identity( $checkpoint['target_identity'] ) : array();
		$current_sha = strtolower( trim( (string) ( $current['source_commit_sha'] ?? '' ) ) );
		$target_sha = strtolower( trim( (string) ( $target['source_commit_sha'] ?? '' ) ) );
		if ( ! preg_match( '/^[a-f0-9]{40}$/D', $current_sha )
			|| ! preg_match( '/^[a-f0-9]{40}$/D', $target_sha )
			|| hash_equals( $current_sha, $target_sha )
			|| empty( $current['build_fingerprint'] ) || empty( $current['package_manifest_digest'] ) ) return false;

		static $inspecting = false;
		if ( $inspecting ) return false;
		$inspecting = true;
		try {
			$graph = self::status();
			$historical_capability_read_safe = self::historical_capability_read_ready( $checkpoint, $current, $graph );
			$historical_read_safe = self::superseded_checkpoint_mcp_read_safe( $checkpoint, $current, $not_before, $graph );
			return self::superseded_checkpoint_graph_safe( $checkpoint, $current, $not_before, $graph );
		} catch ( Throwable $error ) {
			return false;
		} finally {
			$inspecting = false;
		}
	}

	/**
	 * Pure decision seam for regression fixtures. Checking build SHA without
	 * independent ready graph evidence is never sufficient to release 503.
	 */
	private static function superseded_checkpoint_graph_safe( $checkpoint, $current, $not_before, $graph ) {
		if ( ! is_array( $checkpoint ) || 'self_update' !== ( $checkpoint['source'] ?? '' )
			|| 'pending_manual_resume' !== ( $checkpoint['state'] ?? '' )
			|| $not_before > time() || ! is_array( $current ) ) return false;
		$target = isset( $checkpoint['target_identity'] ) && is_array( $checkpoint['target_identity'] )
			? self::bounded_identity( $checkpoint['target_identity'] ) : array();
		$current_sha = strtolower( trim( (string) ( $current['source_commit_sha'] ?? '' ) ) );
		$target_sha = strtolower( trim( (string) ( $target['source_commit_sha'] ?? '' ) ) );
		if ( ! preg_match( '/^[a-f0-9]{40}$/D', $current_sha )
			|| ! preg_match( '/^[a-f0-9]{40}$/D', $target_sha )
			|| hash_equals( $current_sha, $target_sha )
			|| empty( $current['build_fingerprint'] ) || empty( $current['package_manifest_digest'] ) ) return false;
		if ( ! is_array( $graph )
			|| ! in_array( $graph['environment'] ?? '', array( 'staging', 'development', 'local' ), true )
			|| ! self::identity_matches( $current, $graph['current_identity'] ?? array() ) ) return false;
		$independently_ready = 'ready' === ( $graph['state'] ?? '' )
			&& ! empty( $graph['ready'] ) && empty( $graph['required_blockers'] );
		// A previous self-update's verified cached release target can be the
		// only remaining deployment blocker, even after a newer exact package
		// is installed. Never ignore schema, skills, OAuth or authority gates.
		$stale_release_cache_only = ! $independently_ready
			&& self::superseded_cached_release_only( $checkpoint, $current, $graph );
		// An obsolete self-update checkpoint must not keep an independently
		// validated newer staging package in permanent HTTP 503 solely because
		// OWNER WRITE authority has not been re-attested. This is a READ-ONLY
		// historical interpretation; the owner/write gate is never granted here.
		$owner_gate_audit_only = ! $independently_ready
			&& self::superseded_owner_gate_audit_only( $checkpoint, $current, $graph );
		if ( ! $independently_ready && ! $stale_release_cache_only && ! $owner_gate_audit_only ) return false;
		$observed_checkpoint = $graph['checkpoint'] ?? array();
		if ( ! is_array( $observed_checkpoint ) || 'pending_manual_resume' !== ( $observed_checkpoint['state'] ?? '' )
			|| 'self_update' !== ( $observed_checkpoint['source'] ?? '' )
			|| ! isset( $observed_checkpoint['target_identity'] ) || ! is_array( $observed_checkpoint['target_identity'] )
			|| ! hash_equals( $target_sha, strtolower( trim( (string) ( $observed_checkpoint['target_identity']['source_commit_sha'] ?? '' ) ) ) ) )
			return false;
		if ( ! empty( $graph['checkpoint_operator_state']['replay_old_checkpoint_allowed'] ) ) return false;
		return $independently_ready
			? 'superseded_audit_only' === ( $graph['checkpoint_operator_state']['state'] ?? '' )
			: ( ( $stale_release_cache_only || $owner_gate_audit_only )
				&& 'historical_checkpoint_independent_blockers' === ( $graph['checkpoint_operator_state']['state'] ?? '' ) );
	}

	/**
	 * Narrow old-checkpoint reconciliation for an exact *newer* Staging
	 * release whose only independent blockers are OWNER WRITE admission,
	 * optionally accompanied by an independently verified stale release
	 * cache. Never replace a current candidate, loosen OAuth, revive Cron,
	 * grant a mutation, or edit/delete the historical checkpoint.
	 */
	private static function superseded_owner_gate_audit_only( $checkpoint, $current, $graph ) {
		if ( ! is_array( $checkpoint ) || ! is_array( $current ) || ! is_array( $graph )
			|| 'self_update' !== ( $checkpoint['source'] ?? '' )
			|| 'pending_manual_resume' !== ( $checkpoint['state'] ?? '' )
			|| 'staging' !== ( $graph['environment'] ?? '' )
			|| 'convergence_required' !== ( $graph['state'] ?? '' )
			|| ! empty( $graph['ready'] )
			|| true !== ( $graph['phase_graph_valid'] ?? false )
			|| ! class_exists( 'MAD4B_SCP_Policy', false )
			// An unavailable, WP_Error or ambiguous policy response is NOT
			// verified write denial. Historical read-only release must fail
			// closed unless the original Policy explicitly returns false.
			|| false !== MAD4B_SCP_Policy::can_mutate() ) return false;

		$target = is_array( $checkpoint['target_identity'] ?? null )
			? self::bounded_identity( $checkpoint['target_identity'] ) : array();
		// Revalidate the checkpoint embedded in the current phase snapshot.
		// A stale in-memory target and a newer persisted checkpoint must not
		// independently satisfy the same historical owner-gate exception.
		$observed = is_array( $graph['checkpoint'] ?? null )
			? $graph['checkpoint'] : array();
		$observed_target = is_array( $observed['target_identity'] ?? null )
			? self::bounded_identity( $observed['target_identity'] ) : array();
		if ( 'self_update' !== ( $observed['source'] ?? '' )
			|| 'pending_manual_resume' !== ( $observed['state'] ?? '' )
			|| ! self::automatic_identity_safe( $observed_target )
			|| ! self::identity_matches( $target, $observed_target )
			|| (string) ( $target['version'] ?? '' ) !== (string) $observed_target['version'] )
			return false;
		if ( ! self::automatic_identity_safe( $target )
			|| ! self::automatic_identity_safe( self::bounded_identity( $current ) )
			|| ! version_compare( (string) $current['version'], (string) $target['version'], '>' )
			|| hash_equals( (string) $current['source_commit_sha'], (string) $target['source_commit_sha'] )
			|| ! self::identity_matches( $current, $graph['current_identity'] ?? array() )
			|| 'historical_checkpoint_independent_blockers'
				!== ( $graph['checkpoint_operator_state']['state'] ?? '' )
			|| ! empty( $graph['checkpoint_operator_state']['replay_old_checkpoint_allowed'] ) ) return false;

		$blockers = $graph['required_blockers'] ?? null;
		$owner_only = array( 'authority_binding:owner_gate' ) === $blockers;
		$stale_owner = array( 'deployment:pending', 'authority_binding:owner_gate' ) === $blockers
			&& self::superseded_cached_release_only( $checkpoint, $current, $graph, true );
		if ( ! $owner_only && ! $stale_owner ) return false;
		$phases = $graph['phases'] ?? null;
		if ( ! is_array( $phases ) || ! isset( $phases['authority_binding'] )
			|| empty( $phases['authority_binding']['required'] )
			|| 'owner_gate' !== ( $phases['authority_binding']['state'] ?? '' ) ) return false;
		foreach ( $phases as $name => $phase ) {
			if ( ! is_array( $phase ) ) return false;
			if ( empty( $phase['required'] ) || 'authority_binding' === $name ) continue;
			if ( 'ready' !== ( $phase['state'] ?? '' )
				&& ! ( $stale_owner && 'deployment' === $name && 'pending' === ( $phase['state'] ?? '' ) ) ) return false;
		}
		return true;
	}

	/**
	 * Exact, read-only exception for a stale cached deployment target only.
	 * Reject any current update, equal/unknown version or additional required
	 * blocker. The old self-update checkpoint remains stored for audit.
	 */

	/**
	 * A historical self-update may not deny read-only MCP solely because the
	 * Staging *write* authority is waiting for an owner's new exact-head grant.
	 * This does not release restart_grace for ChatGPT/write/developer routes.
	 * The usual per-route read capability and OAuth policy remain mandatory.
	 */
	private static function superseded_checkpoint_mcp_read_safe( $checkpoint, $current, $not_before, $graph ) {
		if ( ! is_array( $checkpoint ) || ! is_array( $current ) || ! is_array( $graph )
			|| $not_before > time() || 'self_update' !== ( $checkpoint['source'] ?? '' )
			|| 'pending_manual_resume' !== ( $checkpoint['state'] ?? '' )
			|| 'mad4b_automation_automation_kill_switch' !== ( $checkpoint['resume_blocker'] ?? '' )
			|| 'staging' !== ( $graph['environment'] ?? '' )
			|| true !== ( $graph['phase_graph_valid'] ?? false )
			|| ! self::identity_matches( $current, $graph['current_identity'] ?? array() ) ) return false;
		// A verified obsolete release cache may add deployment:pending to the
		// owner-only gate. Permit READ diagnostics, never Write/Enrollment, when
		// the exact older signed target and all other required phases are safe.
		$stale_deployment_owner_only = array( 'deployment:pending', 'authority_binding:owner_gate' )
			=== ( $graph['required_blockers'] ?? null )
			&& self::superseded_cached_release_only( $checkpoint, $current, $graph, true );
		// Preserve the existing site-approved read-only allowance for a
		// historical managed-Skills checkpoint. This does not authorize any
		// MCP write request or change the independent authority gate.
		$managed_skills_owner_only = array( 'managed_skills:pending', 'authority_binding:owner_gate' )
			=== ( $graph['required_blockers'] ?? null )
			&& ! empty( $graph['phases']['managed_skills']['required'] )
			&& 'pending' === ( $graph['phases']['managed_skills']['state'] ?? '' );
		if ( array( 'authority_binding:owner_gate' ) !== ( $graph['required_blockers'] ?? null )
			&& ! $stale_deployment_owner_only && ! $managed_skills_owner_only ) return false;
		$target = is_array( $checkpoint['target_identity'] ?? null )
			? self::bounded_identity( $checkpoint['target_identity'] ) : array();
		$old_sha = strtolower( trim( (string) ( $target['source_commit_sha'] ?? '' ) ) );
		$new_sha = strtolower( trim( (string) ( $current['source_commit_sha'] ?? '' ) ) );
		if ( ! preg_match( '/^[a-f0-9]{40}$/D', $old_sha )
			|| ! preg_match( '/^[a-f0-9]{40}$/D', $new_sha )
			|| hash_equals( $old_sha, $new_sha )
			|| empty( $current['build_fingerprint'] ) || empty( $current['package_manifest_digest'] )
			|| ! version_compare( (string)( $current['version'] ?? '' ), (string)( $target['version'] ?? '' ), '>' ) ) return false;
		$operator = is_array( $graph['checkpoint_operator_state'] ?? null ) ? $graph['checkpoint_operator_state'] : array();
		if ( 'historical_checkpoint_independent_blockers' !== ( $operator['state'] ?? '' )
			|| ! empty( $operator['replay_old_checkpoint_allowed'] ) ) return false;
		$stored = is_array( $graph['checkpoint'] ?? null ) ? $graph['checkpoint'] : array();
		if ( 'pending_manual_resume' !== ( $stored['state'] ?? '' )
			|| 'self_update' !== ( $stored['source'] ?? '' )
			|| ! hash_equals( $old_sha, strtolower( trim( (string)( $stored['target_identity']['source_commit_sha'] ?? '' ) ) ) ) ) return false;
		$phases = $graph['phases'] ?? null;
		if ( ! is_array( $phases ) || ! isset( $phases['authority_binding'] )
			|| empty( $phases['authority_binding']['required'] )
			|| 'owner_gate' !== ( $phases['authority_binding']['state'] ?? '' ) ) return false;
		foreach ( $phases as $id => $phase ) {
			if ( ! is_array( $phase )
				|| ( 'authority_binding' !== $id && ! empty( $phase['required'] )
					&& 'ready' !== ( $phase['state'] ?? '' )
					&& ! ( $stale_deployment_owner_only && 'deployment' === $id
						&& 'pending' === ( $phase['state'] ?? '' ) )
				&& ! ( $managed_skills_owner_only && 'managed_skills' === $id
					&& 'pending' === ( $phase['state'] ?? '' ) ) ) ) return false;
		}
		return true;
	}

	/**
	 * A verified newer LOCAL build is not waiting for an obsolete remote
	 * update target on enrolled Staging. This changes status only; it never
	 * enrolls a grant or certifies an update. Production and same-version SHA
	 * conflicts retain the original deployment comparison.
	 */
	private static function staging_local_build_supersedes_target( $environment, $profile, $identity, $target ) {
		if ( 'staging' !== $environment || ! is_array( $profile )
			|| empty( $profile['origin_match'] )
			|| empty( $profile['deployment_binding_match'] )
			|| ! is_array( $identity ) || ! is_array( $target ) ) return false;
		$local_version = (string) ( $identity['version'] ?? '' );
		$cached_version = (string) ( $target['version'] ?? '' );
		if ( '' === $local_version || '' === $cached_version
			|| ! version_compare( $local_version, $cached_version, '>' ) ) return false;
		if ( ! preg_match( '/^[a-f0-9]{40}$/D', (string) ( $target['source_commit_sha'] ?? '' ) )
			|| ! preg_match( '/^[a-f0-9]{64}$/D', (string) ( $target['build_fingerprint'] ?? '' ) )
			|| ! preg_match( '/^[a-f0-9]{64}$/D', (string) ( $target['package_manifest_digest'] ?? '' ) ) ) return false;
		if ( ! class_exists( 'MAD4B_SCP_Live_Acceptance_Observer', false ) ) return false;
		$manifest = MAD4B_SCP_Live_Acceptance_Observer::build_provenance_identity_status();
		if ( ! is_array( $manifest ) || empty( $manifest['identity_ready'] )
			|| empty( $manifest['manifest_valid'] ) ) return false;
		foreach ( array( 'source_commit_sha', 'build_fingerprint', 'package_manifest_digest', 'artifact_identity' ) as $field ) {
			$expected = (string) ( $identity[ $field ] ?? '' );
			$actual = (string) ( $manifest[ $field ] ?? '' );
			if ( '' === $expected || '' === $actual || ! hash_equals( $expected, $actual ) ) return false;
		}
		return true;
	}

	private static function superseded_cached_release_only( $checkpoint, $current, $graph, $allow_owner_gate = false ) {
		if ( ! is_array( $graph )
			|| 'convergence_required' !== ( $graph['state'] ?? '' )
			|| ! empty( $graph['ready'] ) || true !== ( $graph['phase_graph_valid'] ?? false )
			|| ( $allow_owner_gate
				? array( 'deployment:pending', 'authority_binding:owner_gate' )
				: array( 'deployment:pending' ) ) !== ( $graph['required_blockers'] ?? null ) ) return false;
		$phases = $graph['phases'] ?? null;
		if ( ! is_array( $phases ) || ! isset( $phases['deployment'] )
			|| ! is_array( $phases['deployment'] )
			|| 'pending' !== ( $phases['deployment']['state'] ?? '' )
			|| empty( $phases['deployment']['required'] ) ) return false;
		foreach ( $phases as $phase_id => $phase ) {
			if ( ! is_array( $phase )
				|| ( 'deployment' !== $phase_id && ! empty( $phase['required'] )
					&& 'ready' !== ( $phase['state'] ?? '' )
					&& ! ( $allow_owner_gate && 'authority_binding' === $phase_id
						&& 'owner_gate' === ( $phase['state'] ?? '' ) ) ) ) return false;
		}
		$details = $phases['deployment']['details'] ?? array();
		$cached = is_array( $details['target_identity'] ?? null ) ? $details['target_identity'] : array();
		$checkpoint_target = is_array( $checkpoint['target_identity'] ?? null )
			? self::bounded_identity( $checkpoint['target_identity'] ) : array();
		$old_sha = strtolower( trim( (string) ( $checkpoint_target['source_commit_sha'] ?? '' ) ) );
		$cached_sha = strtolower( trim( (string) ( $cached['source_commit_sha'] ?? '' ) ) );
		$old_version = trim( (string) ( $checkpoint_target['version'] ?? '' ) );
		$cached_version = trim( (string) ( $cached['version'] ?? '' ) );
		$current_version = trim( (string) ( $current['version'] ?? '' ) );
		if ( empty( $details['cached_release_target_present'] )
			|| 'ready' !== ( $details['manifest_state'] ?? '' )
			|| ! preg_match( '/^[a-f0-9]{40}$/D', $old_sha )
			|| ! preg_match( '/^[a-f0-9]{40}$/D', $cached_sha )
			|| '' === $old_version || '' === $cached_version || '' === $current_version
			|| ! hash_equals( $old_version, $cached_version )
			|| ! version_compare( $current_version, $old_version, '>' )
			|| ! version_compare( $current_version, $cached_version, '>' ) ) return false;
		// Migration may preserve an old self-update checkpoint while a later
		// *different* certified release of the same old version is cached.
		// Identity SHA drift alone cannot release a barrier. Both obsolete
		// identities must be complete, the installed version strictly newer,
		// and the only required blocker must already be deployment:pending.
		$distinct_old_release = ! hash_equals( $old_sha, $cached_sha );
		foreach ( array( 'build_fingerprint', 'package_manifest_digest' ) as $field ) {
			$checkpoint_value = strtolower( trim( (string) ( $checkpoint_target[ $field ] ?? '' ) ) );
			$cached_value = strtolower( trim( (string) ( $cached[ $field ] ?? '' ) ) );
			if ( $distinct_old_release ) {
				if ( ! preg_match( '/^[a-f0-9]{64}$/D', $checkpoint_value )
					|| ! preg_match( '/^[a-f0-9]{64}$/D', $cached_value ) ) return false;
			} elseif ( '' !== $checkpoint_value && ( '' === $cached_value || ! hash_equals( $checkpoint_value, $cached_value ) ) ) {
				return false;
			}
		}
		return true;
	}

	public static function maintenance_lease_status() {
		return class_exists( 'MAD4B_SCP_Runtime_Maintenance_Lease' )
			? MAD4B_SCP_Runtime_Maintenance_Lease::status()
			: array(
				'contract' => 'mad4b.runtime-maintenance-lease.v1',
				'active' => false,
				'owner' => '',
				'expires_at' => 0,
				'hard_expires_at' => 0,
				'read_only' => true,
				'blocker' => 'maintenance_lease_coordinator_unavailable',
			);
	}

	public static function boot() {
		if ( self::$booted ) return;
		self::$booted = true;
		add_action( 'wp_abilities_api_init', array( __CLASS__, 'register_abilities' ), 12 );
		add_action( self::CRON_HOOK, array( __CLASS__, 'resume_safe_phases' ) );
		add_action( 'init', array( __CLASS__, 'retire_superseded_manual_checkpoint' ), 39 );
		add_action( 'init', array( __CLASS__, 'maybe_schedule_pending' ), 40 );
	}

	/**
	 * Retire a known obsolete self-update checkpoint after a newer verified
	 * package is running in any explicitly identified environment. Preserve a compact immutable audit receipt before
	 * removing the active barrier; never replay the old update or grant authority.
	 */
	public static function retire_superseded_manual_checkpoint() {
		if ( ! function_exists( 'get_option' ) || ! function_exists( 'delete_option' )
			|| ! function_exists( 'wp_next_scheduled' ) ) return array( 'state' => 'unavailable' );
		$environment = class_exists( 'MAD4B_SCP_Environment', false )
			? MAD4B_SCP_Environment::effective()
			: ( function_exists( 'wp_get_environment_type' ) ? sanitize_key( (string) wp_get_environment_type() ) : 'unknown' );
		if ( ! in_array( $environment, array( 'production', 'staging', 'development', 'local' ), true ) ) return array( 'state' => 'non_mutating_environment' );
		$checkpoint = get_option( self::CHECKPOINT_OPTION, null );
		if ( ! is_array( $checkpoint ) || 'self_update' !== ( $checkpoint['source'] ?? '' )
			|| 'pending_manual_resume' !== ( $checkpoint['state'] ?? '' )
			|| 'mad4b_automation_automation_kill_switch' !== ( $checkpoint['resume_blocker'] ?? '' ) ) return array( 'state' => 'not_a_retirable_checkpoint' );
		$target = is_array( $checkpoint['target_identity'] ?? null ) ? self::bounded_identity( $checkpoint['target_identity'] ) : array();
		$current_version = defined( 'MAD4B_SCP_VERSION' ) ? (string) MAD4B_SCP_VERSION : '';
		if ( '' === $current_version || '' === ( $target['version'] ?? '' )
			|| ! version_compare( $current_version, $target['version'], '>' ) ) return array( 'state' => 'version_supersession_unproven' );
		$lease = self::maintenance_lease_status();
		if ( ! is_array( $lease ) || ! array_key_exists( 'active', $lease ) || ! empty( $lease['active'] )
			|| ! empty( $lease['fence_token_conflict'] ) || ! empty( $lease['invalid_fence_count'] )
			|| ! empty( $lease['active_fence_count'] ) ) return array( 'state' => 'maintenance_fence_active_or_unverified' );
		if ( ! class_exists( 'MAD4B_SCP_G8_Record', false ) || ! MAD4B_SCP_G8_Record::inert( $checkpoint ) ) return array( 'state' => 'checkpoint_record_invalid' );
		$lock_name = 'mad4b_scp_checkpoint_retirement_lock_v1';
		$lock = array( 'expires_at' => time() + 300, 'checkpoint_sha256' => hash( 'sha256', serialize( $checkpoint ) ) );
		if ( ! add_option( $lock_name, $lock, '', false ) ) {
			$existing_lock = get_option( $lock_name, array() );
			if ( ! is_array( $existing_lock ) || absint( $existing_lock['expires_at'] ?? 0 ) >= time() ) return array( 'state' => 'retirement_already_running' );
			delete_option( $lock_name );
			if ( ! add_option( $lock_name, $lock, '', false ) ) return array( 'state' => 'retirement_lock_raced' );
		}
		try {
			if ( ! class_exists( 'MAD4B_SCP_G8_Record', false ) || ! MAD4B_SCP_G8_Record::inert( $checkpoint ) ) return array( 'state' => 'checkpoint_record_invalid' );
			$archive = get_option( 'mad4b_scp_runtime_checkpoint_archive_v1', array() );
			if ( ! is_array( $archive ) ) $archive = array();
			$receipt = array(
				'contract' => 'mad4b.runtime-checkpoint-archive.v1',
				'checkpoint_sha256' => $lock['checkpoint_sha256'],
				'checkpoint_source' => 'self_update',
				'checkpoint_state' => 'pending_manual_resume',
				'resume_blocker' => 'mad4b_automation_automation_kill_switch',
				'checkpoint_target_identity' => $target,
				'checkpoint_created_at' => isset( $checkpoint['created_at'] ) ? sanitize_text_field( (string) $checkpoint['created_at'] ) : '',
				'checkpoint_updated_at' => isset( $checkpoint['updated_at'] ) ? sanitize_text_field( (string) $checkpoint['updated_at'] ) : '',
				'installed_version_at_retirement' => $current_version,
				'environment' => $environment,
				'retired_at' => gmdate( 'c' ),
				'replay_performed' => false,
				'authority_granted' => false,
			);
			$found = false;
			foreach ( $archive as $row ) if ( is_array( $row ) && hash_equals( (string) ( $row['checkpoint_sha256'] ?? '' ), $lock['checkpoint_sha256'] ) ) $found = true;
			if ( ! $found ) $archive[] = $receipt;
			$archive = array_slice( $archive, -20 );
			if ( false === update_option( 'mad4b_scp_runtime_checkpoint_archive_v1', $archive, false )
				&& serialize( get_option( 'mad4b_scp_runtime_checkpoint_archive_v1', null ) ) !== serialize( $archive ) ) return array( 'state' => 'archive_persist_failed' );
			global $wpdb;
			if ( ! is_object( $wpdb ) || ! isset( $wpdb->options ) || ! method_exists( $wpdb, 'prepare' ) || ! method_exists( $wpdb, 'query' ) || ! function_exists( 'maybe_serialize' ) ) return array( 'state' => 'atomic_retirement_unavailable', 'archived' => true );
			if ( function_exists( 'wp_cache_delete' ) ) wp_cache_delete( self::CHECKPOINT_OPTION, 'options' );
			$stored = get_option( self::CHECKPOINT_OPTION, null );
			if ( ! is_array( $stored ) || serialize( $stored ) !== serialize( $checkpoint ) ) return array( 'state' => 'checkpoint_changed_after_archive', 'archived' => true );
			$deleted = $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND BINARY option_value = BINARY %s", self::CHECKPOINT_OPTION, maybe_serialize( $checkpoint ) ) );
			if ( 1 !== (int) $deleted ) return array( 'state' => 'checkpoint_retirement_raced', 'archived' => true );
			if ( function_exists( 'wp_cache_delete' ) ) { wp_cache_delete( self::CHECKPOINT_OPTION, 'options' ); wp_cache_delete( 'notoptions', 'options' ); }
			wp_clear_scheduled_hook( self::CRON_HOOK );
			return array( 'state' => 'retired_to_audit_archive', 'checkpoint_sha256' => $lock['checkpoint_sha256'], 'archived' => true, 'active_checkpoint_removed' => true, 'scheduled_resume_cleared' => true, 'replay_performed' => false, 'authority_granted' => false );
		} finally {
			delete_option( $lock_name );
		}
	}

	public static function register_abilities() {
		if ( self::$abilities_registered || ! function_exists( 'wp_register_ability' ) ) return;
		self::$abilities_registered = true;
		self::register_read(
			self::STATUS_ABILITY,
			'Get Runtime Convergence Status',
			'Inspect the generic post-deploy runtime convergence graph without mutation.',
			'status',
			array( 'type' => 'object', 'additionalProperties' => false )
		);
		self::register_read(
			self::PLAN_ABILITY,
			'Plan Runtime Convergence',
			'Build an exact dependency-ordered runtime convergence plan. Release update, owner authority and provider-write gates remain explicit.',
			'plan',
			array(
				'type' => 'object',
				'properties' => array(
					'reason' => array( 'type' => 'string', 'minLength' => 3, 'maxLength' => 500 ),
				),
				'required' => array( 'reason' ),
				'additionalProperties' => false,
			)
		);
		// Enrollment maintenance remains callable when ordinary governed-write
		// candidate binding is the stale component being diagnosed. The global
		// write-augmentation filter already excludes mcp.surface=enrollment, so do
		// not inspect the Ability registry or mutate hook state while that registry
		// itself is being materialized.
		wp_register_ability(
			self::APPLY_ABILITY,
				array(
					'label' => 'Converge Staging Runtime',
					'description' => 'Apply only exact-plan, idempotent Staging runtime convergence phases. Production, candidate binding and provider write certification are never auto-applied.',
					'category' => 'mad4b-governance',
					'execute_callback' => array( __CLASS__, 'apply' ),
					'permission_callback' => array( __CLASS__, 'can_apply' ),
					'input_schema' => array(
						'type' => 'object',
						'properties' => array(
							'reason' => array( 'type' => 'string', 'minLength' => 3, 'maxLength' => 500 ),
							'expected_plan_sha256' => array(
								'type' => 'string',
								'minLength' => 64,
								'maxLength' => 64,
								'pattern' => '^[A-Fa-f0-9]{64}$',
							),
							'confirmation' => array( 'type' => 'string', 'enum' => array( self::CONFIRMATION ) ),
						),
						'required' => array( 'reason', 'expected_plan_sha256', 'confirmation' ),
						'additionalProperties' => false,
					),
					'output_schema' => array( 'type' => 'object', 'additionalProperties' => true ),
					'meta' => array(
						'public' => false,
						'show_in_rest' => false,
						'mcp' => array(
							'public' => false,
							'type' => 'tool',
							'surface' => 'enrollment',
							'generic_remote_admin' => false,
							'production_mutation_allowed' => false,
						),
						'annotations' => array(
							'readonly' => false,
							'destructive' => false,
							'idempotent' => true,
						),
					),
				)
		);
	}

	private static function register_read( $name, $label, $description, $method, array $schema ) {
		wp_register_ability( $name, array(
			'label' => $label,
			'description' => $description,
			'category' => 'mad4b-read',
			'execute_callback' => array( __CLASS__, $method ),
			'permission_callback' => array( 'MAD4B_SCP_Policy', 'can_read' ),
			'input_schema' => $schema,
			'output_schema' => array( 'type' => 'object', 'additionalProperties' => true ),
			'meta' => array(
				'public' => false,
				'show_in_rest' => false,
				'mcp' => array( 'public' => false, 'type' => 'tool', 'surface' => 'read' ),
				'annotations' => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ),
			),
		) );
	}

	public static function can_apply( $input = null ) {
		unset( $input );
		if ( ! class_exists( 'MAD4B_SCP_Remote_Operation_Parity' ) || ! method_exists( 'MAD4B_SCP_Remote_Operation_Parity', 'can_execute' ) ) {
			return new WP_Error( 'mad4b_runtime_convergence_authority_unavailable', 'Runtime convergence requires the governed Staging enrollment authority.' );
		}
		return MAD4B_SCP_Remote_Operation_Parity::can_execute();
	}

	public static function status( $input = array() ) {
		unset( $input );
		$profile = class_exists( 'MAD4B_SCP_Site_Profile' ) ? MAD4B_SCP_Site_Profile::status() : array();
		$environment = isset( $profile['environment'] ) ? sanitize_key( (string) $profile['environment'] ) : ( class_exists( 'MAD4B_SCP_Environment' ) ? MAD4B_SCP_Environment::effective() : ( function_exists( 'wp_get_environment_type' ) ? sanitize_key( (string) wp_get_environment_type() ) : 'unknown' ) );
		$identity = self::current_identity();
		$update = class_exists( 'MAD4B_SCP_Self_Update' ) && method_exists( 'MAD4B_SCP_Self_Update', 'cached_status' ) ? MAD4B_SCP_Self_Update::cached_status() : array();
		$schema = class_exists( 'MAD4B_SCP_Schema' ) ? MAD4B_SCP_Schema::status( true ) : array();
		$skills = class_exists( 'MAD4B_SCP_Skill_Runtime_Certification' ) ? MAD4B_SCP_Skill_Runtime_Certification::current_status() : array();
		$skills_persisted = class_exists( 'MAD4B_SCP_Skill_Runtime_Certification' ) ? MAD4B_SCP_Skill_Runtime_Certification::persisted_status() : array();
		$write_authority = class_exists( 'MAD4B_SCP_Staging_Write_Authority' ) ? MAD4B_SCP_Staging_Write_Authority::persisted_status() : array();
		$candidate_binding = class_exists( 'MAD4B_SCP_Staging_Write_Authority' ) && method_exists( 'MAD4B_SCP_Staging_Write_Authority', 'candidate_binding_status' )
			? MAD4B_SCP_Staging_Write_Authority::candidate_binding_status()
			: array();
		$write_effective = class_exists( 'MAD4B_SCP_Staging_Write_Authority' ) && MAD4B_SCP_Staging_Write_Authority::effective();
		// Optional diagnostic providers must not crash the critical Deployment,
		// Skills and Write readback. Fail closed, with typed missing evidence.
		$optional_incidents = array();
		$rest = self::read_optional_observation( 'MAD4B_SCP_REST_Compatibility', 'rest_compatibility', $optional_incidents );
		$external_wpml = isset( $rest['external_wpml_acceptance'] ) && is_array( $rest['external_wpml_acceptance'] ) ? $rest['external_wpml_acceptance'] : array();
		$providers = self::read_optional_observation( 'MAD4B_SCP_Provider_Closure_Matrix', 'provider_closure', $optional_incidents );
		$performance = self::read_optional_observation( 'MAD4B_SCP_Admin_Query_Performance', 'query_performance', $optional_incidents );
		$local_oauth = class_exists( 'MAD4B_SCP_Local_OAuth_Server', false ) && method_exists( 'MAD4B_SCP_Local_OAuth_Server', 'runtime_identity_status' )
			? MAD4B_SCP_Local_OAuth_Server::runtime_identity_status()
			: array();
		$local_oauth_required = ! empty( $local_oauth['configured'] );
		$local_oauth_store_ready = ! $local_oauth_required || ! empty( $local_oauth['oauth_store_ready'] );

		$update_target = isset( $update['native_wordpress_update']['target'] ) && is_array( $update['native_wordpress_update']['target'] ) ? $update['native_wordpress_update']['target'] : array();
		$target_sha = isset( $update_target['source_commit_sha'] ) ? strtolower( trim( (string) $update_target['source_commit_sha'] ) ) : '';
		$current_sha = isset( $identity['source_commit_sha'] ) ? strtolower( trim( (string) $identity['source_commit_sha'] ) ) : '';
		$runtime_identity_complete = ! empty( $identity['source_commit_sha'] ) && ! empty( $identity['build_fingerprint'] ) && ! empty( $identity['package_manifest_digest'] );
		// A missing cached release target means "no update-channel observation", not
		// "runtime unknown". Exact on-disk identity is sufficient for local runtime
		// convergence; update freshness remains a separate advisory concern.
		$stale_cached_target = '' !== $target_sha && '' !== $current_sha
			&& ! hash_equals( $target_sha, $current_sha )
			&& $runtime_identity_complete
			&& self::staging_local_build_supersedes_target( $environment, $profile, $identity, $update_target );
		$deployment_state = '' === $target_sha
			? ( $runtime_identity_complete ? 'ready' : 'unknown' )
			: ( ( '' !== $current_sha && hash_equals( $target_sha, $current_sha ) ) || $stale_cached_target ? 'ready' : 'pending' );

		$write_enabled = ! empty( $profile['write_enabled'] );
		$skills_enabled = ! empty( $profile['skills_enabled'] );
		$acceptance_enabled = ! empty( $profile['acceptance_enabled'] );
		$wpml_required = $acceptance_enabled && ! empty( $rest['external_wpml_acceptance_required'] );
		$wpml_verified = ! $wpml_required || ! empty( $rest['external_wpml_acceptance_verified'] );
		$binding_required = ! empty( $candidate_binding['required'] );
		$binding_match = ! empty( $candidate_binding['match'] );
		$authority_ready = ! $write_enabled || ( ! empty( $write_authority['ready'] ) && $write_effective && ( ! $binding_required || $binding_match ) );

		$phases = array(
			'deployment' => self::phase( 'deployment', $deployment_state, true, array(), false, array(
				'current_identity' => $identity,
				'target_identity' => $update_target,
				'manifest_state' => isset( $update['native_wordpress_update']['manifest_state'] ) ? (string) $update['native_wordpress_update']['manifest_state'] : '',
				'cached_release_target_present' => '' !== $target_sha,
				'runtime_identity_complete' => $runtime_identity_complete,
				'readiness_basis' => $stale_cached_target ? 'verified_newer_staging_local_manifest'
					: ( '' === $target_sha && $runtime_identity_complete ? 'exact_current_runtime_identity' : 'cached_release_target' ),
				'cached_release_target_superseded' => $stale_cached_target,
			) ),
			'schema' => self::phase( 'schema', ! empty( $schema['ready'] ) ? 'ready' : 'pending', true, array( 'deployment' ), true, array(
				'expected_version' => isset( $schema['expected_version'] ) ? (int) $schema['expected_version'] : 0,
				'installed_version' => isset( $schema['installed_version'] ) ? (int) $schema['installed_version'] : 0,
				'integrity_token_valid' => ! empty( $schema['integrity_token_valid'] ),
				'physical_ready' => ! empty( $schema['physical_integrity']['ready'] ),
			) ),
			'local_oauth_store' => self::phase( 'local_oauth_store', $local_oauth_store_ready ? 'ready' : 'pending', $local_oauth_required, array( 'schema' ), true, array(
				'configured' => $local_oauth_required,
				'store_ready' => ! empty( $local_oauth['oauth_store_ready'] ),
				'installed_version' => isset( $local_oauth['oauth_store_version'] ) ? (int) $local_oauth['oauth_store_version'] : 0,
				'expected_version' => class_exists( 'MAD4B_SCP_Local_OAuth_Store', false ) ? (int) MAD4B_SCP_Local_OAuth_Store::VERSION : 0,
				'protocol_migration_allowed' => false,
			) ),
			'managed_skills' => self::phase( 'managed_skills', ! $skills_enabled || ( ! empty( $skills['ready'] ) && ! empty( $skills_persisted['ready'] ) && ! empty( $skills_persisted['build_identity_current'] ) ) ? 'ready' : 'pending', $skills_enabled, array( 'schema' ), true, array(
				'enabled' => $skills_enabled,
				'blockers' => isset( $skills['blockers'] ) && is_array( $skills['blockers'] ) ? array_values( $skills['blockers'] ) : array(),
				'persisted_build_identity_current' => ! empty( $skills_persisted['build_identity_current'] ),
				'persisted_ready' => ! empty( $skills_persisted['ready'] ),
				'provider_would_create' => isset( $skills['provider_inspection']['would_create'] ) && is_array( $skills['provider_inspection']['would_create'] ) ? array_values( $skills['provider_inspection']['would_create'] ) : array(),
				'provider_would_refresh' => isset( $skills['provider_inspection']['would_refresh'] ) && is_array( $skills['provider_inspection']['would_refresh'] ) ? array_values( $skills['provider_inspection']['would_refresh'] ) : array(),
			) ),
			'authority_binding' => self::phase( 'authority_binding', $authority_ready ? 'ready' : 'owner_gate', $write_enabled, array( 'deployment', 'schema' ), false, array(
				'write_enabled' => $write_enabled,
				'persisted_write_ready' => ! empty( $write_authority['ready'] ),
				'write_effective' => (bool) $write_effective,
				'candidate_binding_required' => $binding_required,
				'candidate_binding_match' => $binding_match,
				'current_source_commit_sha' => isset( $candidate_binding['current_source_commit_sha'] ) ? (string) $candidate_binding['current_source_commit_sha'] : '',
				'stored_source_commit_sha' => isset( $candidate_binding['stored_source_commit_sha'] ) ? (string) $candidate_binding['stored_source_commit_sha'] : '',
                'authority_discovery_ability' => 'mad4b/write-authority-reconciliation-plan',
                'manual_owner_review_path' => 'staging' === $environment ? 'tools.php?page=mad4b-staging-write-owner-review' : null,
                'manual_owner_confirmation' => 'staging' === $environment ? 'AUTHORIZE EXACT STAGING WRITE CONVERGENCE' : null,
                'remote_handshake_ability' => self::authority_review_ability( $environment ),
                'remote_apply_ability' => 'staging' === $environment ? 'mad4b/staging-write-authority-convergence-apply' : null,
                'remote_apply_confirmation' => 'staging' === $environment ? 'ENABLE GOVERNED STAGING WRITE AUTHORITY' : null,
                'remote_oauth_step_up_scope' => 'mad4b:authority:step-up',
                'after_owner_approval' => 'staging' === $environment ? 'exact_owner_intent_then_governed_remote_apply_then_independent_write_readback' : 'inspect_exact_current_environment_authority',
                'post_readback_ability' => 'staging' === $environment ? 'mad4b/staging-write-authority-convergence-status' : 'mad4b/write-authority-status',
                'safe_runtime_resumption' => 'requires_separate_signed_automation_policy_opt_in_and_slo_ticket',
                'approval_itself_mutates_grants' => false,
			) ),
			'external_acceptance' => self::phase( 'external_acceptance', $wpml_verified ? 'ready' : 'pending', $wpml_required, array( 'deployment', 'schema' ), false, array(
				'wpml_required' => $wpml_required,
				'external_verified' => $wpml_verified,
				'external_state' => isset( $rest['external_wpml_acceptance_state'] ) ? sanitize_key( (string) $rest['external_wpml_acceptance_state'] ) : '',
				'route_registered' => ! empty( $external_wpml['route_registered'] ),
				'response_status' => isset( $external_wpml['response_status'] ) ? (int) $external_wpml['response_status'] : 0,
				'internal_rest_state' => isset( $rest['wpml']['state'] ) ? sanitize_key( (string) $rest['wpml']['state'] ) : '',
			) ),
			'provider_closure' => self::phase( 'provider_closure', ! isset( $providers['provider_gated_count'] ) ? 'unverified' : ( 0 === (int) $providers['provider_gated_count'] ? 'ready' : 'conditional_gate' ), false, array( 'schema', 'managed_skills' ), false, array(
				'provider_gated_count' => isset( $providers['provider_gated_count'] ) ? (int) $providers['provider_gated_count'] : 0,
				'closure_class_counts' => isset( $providers['closure_class_counts'] ) && is_array( $providers['closure_class_counts'] ) ? $providers['closure_class_counts'] : array(),
			) ),
			'performance_advisory' => self::phase( 'performance_advisory', ! empty( $performance['ready'] ) ? 'ready' : 'advisory', false, array( 'schema' ), false, self::bounded_performance( $performance ) ),
		);

		$context = array(
			'environment' => $environment,
			'identity' => $identity,
			'profile' => $profile,
		);
		$phases = apply_filters( 'mad4b_scp_runtime_convergence_phases', $phases, $context );
		$phases = self::normalize_phases( $phases );
		$order_result = self::topological_order( $phases );
		$graph_valid = ! is_wp_error( $order_result );
		$order = $graph_valid ? $order_result : array_keys( $phases );
		$required_blockers = $graph_valid ? array() : array( 'phase_graph:cycle_or_invalid_dependency' );
		foreach ( $order as $phase_id ) {
			$phase = $phases[ $phase_id ];
			if ( empty( $phase['required'] ) ) continue;
			if ( 'ready' !== $phase['state'] ) $required_blockers[] = $phase_id . ':' . $phase['state'];
		}
		// Capability projection is separate from the original global release decision.
		$capability_blockers = self::capability_blocker_projection( $required_blockers, $graph_valid );
		$checkpoint = get_option( self::CHECKPOINT_OPTION, array() );
		$checkpoint_state = is_array( $checkpoint ) && isset( $checkpoint['state'] ) ? sanitize_key( (string) $checkpoint['state'] ) : '';
		$checkpoint_source = is_array( $checkpoint ) && isset( $checkpoint['source'] ) ? sanitize_key( (string) $checkpoint['source'] ) : '';
		$auto_pending = false;
		$gated_pending = false;
		foreach ( $phases as $phase ) {
			if ( empty( $phase['required'] ) || 'ready' === $phase['state'] ) continue;
			if ( ! empty( $phase['auto_safe'] ) ) $auto_pending = true;
			else $gated_pending = true;
		}
		$manual_resume_gate = 'pending_manual_resume' === $checkpoint_state && is_array( $checkpoint ) && ! empty( $checkpoint['resume_blocker'] );
		if ( empty( $required_blockers ) ) $autopilot_state = 'ready';
		elseif ( ! $graph_valid || 'blocked' === $checkpoint_state ) $autopilot_state = 'blocked';
		elseif ( $manual_resume_gate ) $autopilot_state = 'gated';
		elseif ( $auto_pending && 'plugin_activation' === $checkpoint_source ) $autopilot_state = 'bootstrapping';
		elseif ( ! $auto_pending && $gated_pending ) $autopilot_state = 'gated';
		elseif ( $auto_pending || in_array( $checkpoint_state, array( 'pending_restart', 'pending_safe_phases', 'pending_manual_resume', 'waiting_for_exact_runtime_restart' ), true ) ) $autopilot_state = 'converging';
		elseif ( $gated_pending ) $autopilot_state = 'gated';
		else $autopilot_state = 'blocked';
		return array(
			'contract' => self::CONTRACT,
			'state' => empty( $required_blockers ) ? 'ready' : 'convergence_required',
			'autopilot_state' => $autopilot_state,
			'ready' => empty( $required_blockers ),
			'environment' => $environment,
			'production_mutation_allowed' => false,
			'generic_shell' => false,
			'arbitrary_operations' => false,
			'current_identity' => $identity,
			'phase_order' => $order,
			'phase_graph_valid' => $graph_valid,
			'phase_graph_error' => $graph_valid ? '' : $order_result->get_error_code(),
			'phases' => $phases,
			'required_blockers' => $required_blockers,
			'capability_blockers' => $capability_blockers,
			'capability_readiness' => array_map( static function ( $blockers ) { return empty( $blockers ); }, $capability_blockers ),
			'capability_diagnostics_only' => true,
			'checkpoint' => is_array( $checkpoint ) ? $checkpoint : array(),
			'checkpoint_operator_state' => self::checkpoint_operator_state( $checkpoint, $identity, $required_blockers ),
			'optional_diagnostic_incidents' => $optional_incidents,
			'guided_next_actions' => self::guided_next_actions( $phases, $order, $environment ),
			'diagnostic_retry_policy' => self::diagnostic_retry_policy(),
			'automatic_checkpoint_gate' => self::automatic_checkpoint_gate( $checkpoint ),
			'dynamic_extension_filter' => 'mad4b_scp_runtime_convergence_phases',
			'read_only' => true,
			'mutation_performed' => false,
		);
	}

	/** Project independently relevant blockers; unknown phases always fail closed.
	 * This is not authority and never removes blockers from release or mutation. */
	public static function capability_blocker_projection( array $required_blockers, $graph_valid ) {
		$capability_blockers = array( 'read' => array(), 'managed_skills' => array(), 'write' => array(), 'release' => array() );
		if ( true !== $graph_valid ) {
			foreach ( $capability_blockers as $capability => $unused ) $capability_blockers[ $capability ][] = 'phase_graph:invalid';
		}
		foreach ( $required_blockers as $blocker ) {
			if ( ! is_string( $blocker ) || false === strpos( $blocker, ':' ) ) $blocker = 'phase_graph:invalid_blocker';
			$phase_name = explode( ':', $blocker, 2 )[0];
			// Keep the complete original requirements for any release or mutation.
			$capability_blockers['release'][] = $blocker;
			$capability_blockers['write'][] = $blocker;
			if ( 'managed_skills' === $phase_name || 'deployment' === $phase_name ) {
				$capability_blockers['managed_skills'][] = $blocker;
			} elseif ( 'authority_binding' === $phase_name ) {
				continue;
			} else {
				$capability_blockers['read'][] = $blocker;
				$capability_blockers['managed_skills'][] = $blocker;
			}
		}
		return array_map( static function ( $items ) { return array_values( array_unique( $items ) ); }, $capability_blockers );
	}

	/** Historical observation only. Independent package/site/auth checks are
	 * still mandatory at the authenticated transport, never a write grant. */
	private static function historical_capability_read_ready( $checkpoint, $current, $graph ) {
		if ( ! is_array( $checkpoint ) || ! is_array( $current ) || ! is_array( $graph )
			|| 'self_update' !== ( $checkpoint['source'] ?? '' )
			|| 'pending_manual_resume' !== ( $checkpoint['state'] ?? '' )
			|| true !== ( $graph['phase_graph_valid'] ?? false )
			|| ! self::automatic_identity_safe( $current )
			|| ! is_array( $graph['current_identity'] ?? null )
			|| ! self::identity_matches( $current, $graph['current_identity'] ) ) return false;
		$target = $checkpoint['target_identity'] ?? null;
		$stored = $graph['checkpoint'] ?? null;
		if ( ! self::automatic_identity_safe( $target ) || ! is_array( $stored )
			|| 'self_update' !== ( $stored['source'] ?? '' )
			|| 'pending_manual_resume' !== ( $stored['state'] ?? '' )
			|| ! self::automatic_identity_safe( $stored['target_identity'] ?? null )
			|| $target['version'] !== $stored['target_identity']['version']
			|| ! self::identity_matches( $target, $stored['target_identity'] )
			|| hash_equals( $target['source_commit_sha'], $current['source_commit_sha'] )
			|| ! version_compare( $current['version'], $target['version'], '>' )
			|| ! in_array( $graph['checkpoint_operator_state']['state'] ?? '', array( 'historical_checkpoint_independent_blockers', 'superseded_audit_only' ), true )
			|| false !== ( $graph['checkpoint_operator_state']['replay_old_checkpoint_allowed'] ?? null ) ) return false;
		$phases = $graph['phases'] ?? null;
		$blockers = $graph['required_blockers'] ?? null;
		if ( ! is_array( $phases ) || ! is_array( $blockers )
			|| 'ready' !== ( $phases['schema']['state'] ?? '' )
			|| ! isset( $phases['local_oauth_store'] )
			|| ( ! empty( $phases['local_oauth_store']['required'] ) && 'ready' !== ( $phases['local_oauth_store']['state'] ?? '' ) ) ) return false;
		// Recompute from the authoritative phase snapshot rather than trusting
		// a stored or caller-provided capability_readiness boolean.
		foreach ( $phases as $id => $phase ) {
			if ( ! is_array( $phase ) ) return false;
			if ( ! empty( $phase['required'] ) && 'ready' !== ( $phase['state'] ?? '' )
				&& ! in_array( $id . ':' . ( $phase['state'] ?? '' ), $blockers, true ) ) return false;
		}
		$projected = self::capability_blocker_projection( $blockers, true );
		return empty( $projected['read'] );
	}

	/** Fail-closed optional read adapter; never expose raw exception messages. */
	private static function read_optional_observation( $class, $id, array &$incidents ) {
		if ( ! class_exists( $class ) || ! method_exists( $class, 'status' ) && ! method_exists( $class, 'matrix' ) ) {
			$incidents[] = $id . '_unavailable';
			return array();
		}
		try {
			$method = 'MAD4B_SCP_Provider_Closure_Matrix' === $class ? 'matrix' : 'status';
			$observed = call_user_func( array( $class, $method ) );
			if ( ! is_array( $observed ) ) {
				$incidents[] = $id . '_invalid_response';
				return array();
			}
			return $observed;
		} catch ( Throwable $error ) {
			$incidents[] = $id . '_internal_exception';
			return array();
		}
	}

	/**
	 * Distinguish an old activation checkpoint from an active blocker. A saved
	 * record is audit history, not permission to replay an earlier package.
	 * The original checkpoint is preserved unchanged.
	 */
	public static function checkpoint_operator_state( $checkpoint, $identity, $required_blockers ) {
		$checkpoint = is_array( $checkpoint ) ? $checkpoint : array();
		$identity = is_array( $identity ) ? $identity : array();
		$required_blockers = is_array( $required_blockers ) ? $required_blockers : array( 'readiness_unverified' );
		$current = strtolower( trim( (string) ( $identity['source_commit_sha'] ?? '' ) ) );
		$target = isset( $checkpoint['target_identity']['source_commit_sha'] )
			? strtolower( trim( (string) $checkpoint['target_identity']['source_commit_sha'] ) ) : '';
		$state = isset( $checkpoint['state'] ) ? (string) $checkpoint['state'] : '';
		if ( '' === $state ) $outcome = 'no_checkpoint';
		elseif ( 1 !== preg_match( '/^[a-f0-9]{40}$/', $current ) || 1 !== preg_match( '/^[a-f0-9]{40}$/', $target ) ) $outcome = 'checkpoint_identity_unverified';
		elseif ( ! hash_equals( $current, $target ) ) $outcome = empty( $required_blockers ) ? 'superseded_audit_only' : 'historical_checkpoint_independent_blockers';
		else $outcome = empty( $required_blockers ) ? 'current_candidate_core_ready' : 'current_candidate_requires_reconciliation';
		return array(
			'contract' => 'mad4b.runtime-checkpoint-operator.v1',
			'state' => $outcome,
			'persisted_state' => $state,
			'current_source_commit_sha' => $current,
			'checkpoint_source_commit_sha' => $target,
			'checkpoint_matches_current_build' => 1 === preg_match( '/^[a-f0-9]{40}$/', $current ) && 1 === preg_match( '/^[a-f0-9]{40}$/', $target ) && hash_equals( $current, $target ),
			'current_required_blockers' => array_values( array_slice( $required_blockers, 0, 12 ) ),
			'replay_old_checkpoint_allowed' => false,
			'checkpoint_modified' => false,
			'read_only' => true,
		);
	}

	/**
	 * Single guided read-only handoff for Deployment -> Skills -> Write ->
	 * provider coverage -> external acceptance. Never dispatches writes.
	 */
	public static function authority_review_ability( $environment ) {
		if ( 'staging' === $environment ) return 'mad4b/staging-write-authority-convergence-handshake';
		if ( 'production' === $environment ) return 'mad4b/staging-write-grant-reconciliation-plan';
		return 'mad4b/write-authority-reconciliation-plan';
	}

	public static function guided_next_actions( $phases, $order, $environment = '' ) {
		$phases = is_array( $phases ) ? $phases : array();
		$order = is_array( $order ) ? $order : array();
		$abilities = array(
			'deployment' => 'mad4b/deployment-binding-status',
			'schema' => 'mad4b/runtime-convergence-plan',
			'local_oauth_store' => 'mad4b/runtime-convergence-plan',
			'managed_skills' => 'mad4b/skills-runtime-certification',
			'authority_binding' => self::authority_review_ability( $environment ),
			'provider_closure' => 'mad4b/provider-closure-matrix',
			'external_acceptance' => 'mad4b/browser-acceptance-plan',
			'performance_advisory' => 'mad4b/frontend-performance-status',
		);
		$steps = array();
		$next = '';
		foreach ( array_slice( $order, 0, 20 ) as $phase_id ) {
			if ( ! is_string( $phase_id ) || ! isset( $phases[ $phase_id ] ) || ! is_array( $phases[ $phase_id ] ) ) continue;
			$phase = $phases[ $phase_id ];
			$state = isset( $phase['state'] ) ? (string) $phase['state'] : 'unknown';
			$required = ! empty( $phase['required'] );
			$auto_safe = ! empty( $phase['auto_safe'] );
			if ( 'ready' === $state ) $lane = $required ? 'verified_core_only' : 'optional_phase_no_release_attestation';
			elseif ( $required && $auto_safe ) $lane = 'bounded_safe_reconciliation';
			elseif ( 'authority_binding' === $phase_id || 'owner_gate' === $state ) $lane = 'exact_owner_gate';
			else $lane = 'independent_evidence_or_manual_review';
			if ( '' === $next && 'ready' !== $state && ( $required || 'provider_closure' === $phase_id ) ) $next = $phase_id;
			$steps[] = array(
				'phase' => $phase_id,
				'state' => $state,
				'required_for_core' => $required,
				'processing_lane' => $lane,
				'next_read_or_plan_ability' => isset( $abilities[ $phase_id ] ) ? $abilities[ $phase_id ] : 'mad4b/runtime-convergence-status',
				'automatic_mutation_triggered' => false,
				'external_browser_verified' => false,
				'production_release_certified' => false,
			);
		}
		return array( 'contract' => 'mad4b.guided-convergence-handoff.v1', 'next_phase' => $next, 'steps' => $steps, 'owner_approval_bypassed' => false, 'production_authorized' => false, 'mutation_performed' => false );
	}

	/**
	 * Document a single-call fallback for transient MCP internal/timeout errors:
	 * never replay an uncertain write and never parallel-fan-out deep reads.
	 */
	public static function diagnostic_retry_policy() {
		return array(
			'contract' => 'mad4b.diagnostic-recovery-route.v1',
			'initial_read' => 'mad4b/session-safe-diagnostics',
			'initial_scope' => 'triage',
			'fallback_read' => 'mad4b/read-snapshot-header',
			'followup_read' => 'mad4b/read-diagnostic-bundle',
			'followup_scope' => 'one_generation_bound_bundle_per_request',
			'parallel_deep_probe_allowed' => false,
			'retry_uncertain_mutation_allowed' => false,
			'frontend_origin_500_is_release_acceptance' => false,
			'public_browser_challenge_403_is_browser_acceptance' => false,
			'owner_gate_skip_allowed' => false,
			'read_only' => true,
		);
	}

	public static function plan( $input ) {
		$input = is_array( $input ) ? $input : array();
		$reason = isset( $input['reason'] ) ? sanitize_text_field( (string) $input['reason'] ) : '';
		$status = self::status();
		$release = class_exists( 'MAD4B_SCP_Self_Update' ) ? MAD4B_SCP_Self_Update::native_plan( array( 'reason' => $reason ) ) : new WP_Error( 'mad4b_runtime_convergence_self_update_unavailable', 'Control Plane release planner is unavailable.' );
		$actions = array();
		$gated = array();

		if ( is_wp_error( $release ) ) {
			$gated[] = self::action( 'deployment', 'diagnose_release_channel', 'mad4b/control-plane-native-plan', false, true, array( 'error_code' => $release->get_error_code() ) );
		} else {
			$release_blockers = isset( $release['blockers'] ) && is_array( $release['blockers'] ) ? $release['blockers'] : array();
			if ( ! empty( $release['eligible'] ) ) {
				$gated[] = self::action( 'deployment', 'apply_certified_release', 'mad4b/control-plane-native-apply', false, true, array(
					'expected_plan_sha256' => isset( $release['plan_sha256'] ) ? (string) $release['plan_sha256'] : '',
					'target' => isset( $release['target'] ) ? $release['target'] : array(),
					'restart_boundary' => true,
				) );
			} elseif ( ! in_array( 'already_on_exact_source_commit', $release_blockers, true ) ) {
				$gated[] = self::action( 'deployment', 'resolve_release_blockers', 'mad4b/control-plane-native-plan', false, true, array( 'blockers' => $release_blockers ) );
			}
		}

		$phases = isset( $status['phases'] ) && is_array( $status['phases'] ) ? $status['phases'] : array();
		if ( isset( $phases['schema'] ) && 'ready' !== $phases['schema']['state'] ) {
			$actions[] = self::action( 'schema', 'reconcile_schema', self::APPLY_ABILITY, true, false );
		}
		if ( isset( $phases['local_oauth_store'] ) && 'ready' !== $phases['local_oauth_store']['state'] ) {
			$actions[] = self::action( 'local_oauth_store', 'reconcile_local_oauth_store', self::APPLY_ABILITY, true, false );
		}
		if ( isset( $phases['managed_skills'] ) && 'ready' !== $phases['managed_skills']['state'] ) {
			$actions[] = self::action( 'managed_skills', 'reconcile_managed_skills', self::APPLY_ABILITY, true, false );
		}
		if ( isset( $phases['authority_binding'] ) && 'ready' !== $phases['authority_binding']['state'] ) {
			$environment = $status['environment'] ?? '';
			$gated[] = self::action( 'authority_binding', 'owner_rebind_exact_candidate', self::authority_review_ability( $environment ), false, true );
		}
		if ( isset( $phases['external_acceptance'] ) && 'ready' !== $phases['external_acceptance']['state'] ) {
			$gated[] = self::action( 'external_acceptance', 'refresh_external_acceptance_evidence', 'mad4b/rest-compatibility-status', false, false );
		}
		if ( isset( $phases['performance_advisory']['details'] ) && is_array( $phases['performance_advisory']['details'] ) ) {
			$performance_details = $phases['performance_advisory']['details'];
			if ( ! empty( $performance_details['reconciliation_required'] ) ) {
				$gated[] = self::action( 'performance_advisory', 'reconcile_stale_performance_job', 'mad4b/admin-query-performance-reconcile', false, false, array( 'blind_retry_allowed' => false ) );
			} elseif ( empty( $performance_details['ready'] ) && ! empty( $performance_details['maintenance_executor_ready'] ) ) {
				$gated[] = self::action( 'performance_advisory', 'queue_bounded_performance_indexes', 'mad4b/admin-query-performance-apply', false, false, array( 'synchronous_ddl' => false ) );
			}
		}

		$plan = array(
			'contract' => 'mad4b.runtime-convergence-plan.v1',
			'reason' => $reason,
			'current_identity' => isset( $status['current_identity'] ) ? $status['current_identity'] : array(),
			'phase_order' => isset( $status['phase_order'] ) ? $status['phase_order'] : array(),
			'auto_safe_actions' => $actions,
			'gated_actions' => $gated,
			'release_plan' => is_wp_error( $release ) ? array( 'error_code' => $release->get_error_code() ) : $release,
			'production_mutation_allowed' => false,
			'candidate_binding_auto_refresh' => class_exists( 'MAD4B_SCP_Post_Update_Continuation' )
				&& ( function_exists( 'wp_get_environment_type' ) ? 'staging' === sanitize_key( (string) ( class_exists( 'MAD4B_SCP_Environment' ) ? MAD4B_SCP_Environment::effective() : wp_get_environment_type() ) ) : false )
				&& ( static function () {
					$status = MAD4B_SCP_Post_Update_Continuation::status();
					return ! empty( $status['active'] ) && MAD4B_SCP_Post_Update_Continuation::CLASS_ZERO === ( isset( $status['classification'] ) ? (string) $status['classification'] : '' );
				} )(),
			'candidate_binding_auto_refresh_policy' => 'post_update_zero_delta_continuation_only',
			'provider_write_auto_certification' => false,
			'raw_sql_breakglass' => false,
			'authorizing' => false,
			'mutation_performed' => false,
		);
		$plan['plan_sha256'] = self::digest( $plan );
		$plan['write_binding'] = array( 'expected_plan_sha256' => $plan['plan_sha256'], 'confirmation' => self::CONFIRMATION );
		return $plan;
	}

	public static function apply( $input ) {
		$input = is_array( $input ) ? $input : array();
		if ( self::CONFIRMATION !== ( isset( $input['confirmation'] ) ? (string) $input['confirmation'] : '' ) ) {
			return new WP_Error( 'mad4b_runtime_convergence_confirmation_required', 'Exact Staging runtime convergence confirmation is required.' );
		}
		$expected = isset( $input['expected_plan_sha256'] ) ? strtolower( trim( (string) $input['expected_plan_sha256'] ) ) : '';
		if ( 1 !== preg_match( '/^[a-f0-9]{64}$/', $expected ) ) return new WP_Error( 'mad4b_runtime_convergence_plan_digest_required', 'A reviewed runtime convergence plan digest is required.' );
		$plan = self::plan( array( 'reason' => isset( $input['reason'] ) ? (string) $input['reason'] : '' ) );
		if ( is_wp_error( $plan ) ) return $plan;
		if ( empty( $plan['plan_sha256'] ) || ! hash_equals( $plan['plan_sha256'], $expected ) ) {
			return new WP_Error( 'mad4b_runtime_convergence_plan_changed', 'Runtime convergence plan changed since review.', array( 'current_plan_sha256' => isset( $plan['plan_sha256'] ) ? $plan['plan_sha256'] : '', 'expected_plan_sha256' => $expected ) );
		}
		foreach ( isset( $plan['gated_actions'] ) && is_array( $plan['gated_actions'] ) ? $plan['gated_actions'] : array() as $action ) {
			if ( isset( $action['phase'], $action['action'] ) && 'deployment' === $action['phase'] && 'apply_certified_release' === $action['action'] ) {
				return new WP_Error( 'mad4b_runtime_convergence_release_update_required', 'Install the exact certified release first; runtime convergence resumes after the restart boundary.', array( 'release_action' => $action, 'plan_sha256' => $expected ) );
			}
		}
		$result = self::run_safe_phases( 'explicit_remote', $plan );
		if ( is_wp_error( $result ) ) return $result;
		$result['plan_sha256'] = $expected;
		$result['gated_actions'] = isset( $plan['gated_actions'] ) ? $plan['gated_actions'] : array();
		$result['production_mutation_performed'] = false;
		$result['candidate_binding_mutation_performed'] = false;
		$result['provider_write_certification_performed'] = false;
		return $result;
	}

	public static function mark_activation_pending() {
		$environment = class_exists( 'MAD4B_SCP_Environment' ) ? MAD4B_SCP_Environment::effective() : ( function_exists( 'wp_get_environment_type' ) ? sanitize_key( (string) wp_get_environment_type() ) : 'unknown' );
		if ( 'staging' !== $environment ) return array( 'scheduled' => false, 'state' => 'observe_only_non_staging', 'environment' => $environment );
		$previous_checkpoint = get_option( self::CHECKPOINT_OPTION, null );
		$existing = is_array( $previous_checkpoint ) ? $previous_checkpoint : array();
		$existing_source = is_array( $existing ) && isset( $existing['source'] ) ? sanitize_key( (string) $existing['source'] ) : '';
		$existing_state = is_array( $existing ) && isset( $existing['state'] ) ? sanitize_key( (string) $existing['state'] ) : '';
		if ( 'self_update' === $existing_source && 'blocked' === $existing_state ) {
			return array(
				'scheduled' => false,
				'state' => 'self_update_blocked_checkpoint_preserved',
				'last_error_code' => isset( $existing['last_error_code'] ) ? sanitize_key( (string) $existing['last_error_code'] ) : '',
				'target_identity' => isset( $existing['target_identity'] ) && is_array( $existing['target_identity'] ) ? self::bounded_identity( $existing['target_identity'] ) : array(),
				'production_mutation' => false,
			);
		}
		if ( 'self_update' === $existing_source && in_array( $existing_state, array( 'pending_restart', 'pending_safe_phases', 'pending_manual_resume', 'waiting_for_exact_runtime_restart' ), true ) ) {
			$scheduled = self::schedule_resume( self::maintenance_not_before() );
			return array(
				'scheduled' => (bool) $scheduled,
				'state' => 'self_update_checkpoint_preserved',
				'target_identity' => isset( $existing['target_identity'] ) && is_array( $existing['target_identity'] ) ? self::bounded_identity( $existing['target_identity'] ) : array(),
				'production_mutation' => false,
			);
		}
		$identity = self::current_identity();
		$identity_complete = ! empty( $identity['source_commit_sha'] ) && ! empty( $identity['build_fingerprint'] ) && ! empty( $identity['package_manifest_digest'] );
		if ( ! $identity_complete ) return array( 'scheduled' => false, 'state' => 'activation_identity_incomplete', 'environment' => $environment );
		// Schema completion and activation can both enqueue this same runtime.
		// Preserve an existing exact activation checkpoint, including its retry
		// budget and operator decisions, rather than starting the lifecycle again.
		if ( self::CONTRACT === ( $existing['contract'] ?? null )
			&& 'plugin_activation' === $existing_source
			&& in_array( $existing_state, array( 'pending_safe_phases', 'pending_manual_resume', 'blocked', 'pending_restart', 'waiting_for_exact_runtime_restart' ), true )
			&& is_array( $existing['target_identity'] ?? null )
			&& self::bounded_identity( $existing['target_identity'] ) === self::bounded_identity( $identity ) ) {
			$scheduled = 'pending_safe_phases' === $existing_state
				&& empty( $existing['resume_blocker'] )
				&& false !== ( $existing['automatic_retry_allowed'] ?? null )
				&& self::schedule_resume( self::maintenance_not_before() );
			return array(
				'scheduled' => (bool) $scheduled,
				'state' => $existing_state,
				'target_identity' => self::bounded_identity( $identity ),
				'production_mutation' => false,
			);
		}
		$checkpoint = array(
			'contract' => self::CONTRACT,
			'state' => 'pending_safe_phases',
			'source' => 'plugin_activation',
			'target_identity' => self::bounded_identity( $identity ),
			'automatic_retry_allowed' => true,
			'transient_retry_count' => 0,
			'created_at' => gmdate( 'c' ),
			'updated_at' => gmdate( 'c' ),
			'production_mutation' => false,
		);
		update_option( self::CHECKPOINT_OPTION, $checkpoint, false );
		$stored = get_option( self::CHECKPOINT_OPTION, array() );
		$stored_source = is_array( $stored ) && isset( $stored['source'] ) ? sanitize_key( (string) $stored['source'] ) : '';
		if ( ! is_array( $stored ) || 'plugin_activation' !== $stored_source || empty( $stored['target_identity'] ) || ! self::identity_matches( $checkpoint['target_identity'], $stored['target_identity'] ) ) {
			$checkpoint_restore_ok = self::restore_checkpoint_snapshot( $previous_checkpoint );
			return array(
				'scheduled' => false,
				'state' => 'checkpoint_persist_failed',
				'persist_phase' => 'pending_safe_phases',
				'checkpoint_restore_ok' => $checkpoint_restore_ok,
				'target_identity' => $checkpoint['target_identity'],
				'production_mutation' => false,
			);
		}
		$scheduled = self::schedule_resume();
		if ( ! $scheduled ) {
			$checkpoint['state'] = 'pending_manual_resume';
			$checkpoint['resume_blocker'] = defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ? 'wp_cron_disabled' : 'wp_cron_unavailable';
			$checkpoint['updated_at'] = gmdate( 'c' );
			update_option( self::CHECKPOINT_OPTION, $checkpoint, false );
			$stored = get_option( self::CHECKPOINT_OPTION, array() );
			if ( ! self::post_update_checkpoint_matches( $checkpoint, $stored ) ) {
				$checkpoint_restore_ok = self::restore_checkpoint_snapshot( $previous_checkpoint );
				return array(
					'scheduled' => false,
					'state' => 'checkpoint_persist_failed',
					'persist_phase' => 'pending_manual_resume',
					'checkpoint_restore_ok' => $checkpoint_restore_ok,
					'resume_blocker' => $checkpoint['resume_blocker'],
					'target_identity' => $checkpoint['target_identity'],
					'production_mutation' => false,
				);
			}
		}
		return array(
			'scheduled' => (bool) $scheduled,
			'state' => $scheduled ? 'pending_safe_phases' : 'pending_manual_resume',
			'target_identity' => $checkpoint['target_identity'],
			'production_mutation' => false,
		);
	}

	private static function restore_checkpoint_snapshot( $snapshot ) {
		if ( null === $snapshot ) {
			delete_option( self::CHECKPOINT_OPTION );
			return null === get_option( self::CHECKPOINT_OPTION, null );
		}
		update_option( self::CHECKPOINT_OPTION, $snapshot, false );
		return serialize( $snapshot ) === serialize( get_option( self::CHECKPOINT_OPTION, null ) );
	}

	private static function post_update_checkpoint_matches( array $expected, $stored ) {
		if ( ! is_array( $stored ) ) return false;
		foreach ( array( 'contract', 'state', 'source', 'channel', 'update_plan_sha256' ) as $field ) {
			$left = isset( $expected[ $field ] ) ? (string) $expected[ $field ] : '';
			$right = isset( $stored[ $field ] ) ? (string) $stored[ $field ] : '';
			if ( ! hash_equals( $left, $right ) ) return false;
		}
		foreach ( array( 'resume_not_before', 'quiet_period_seconds' ) as $field ) {
			if ( absint( isset( $expected[ $field ] ) ? $expected[ $field ] : 0 ) !== absint( isset( $stored[ $field ] ) ? $stored[ $field ] : 0 ) ) return false;
		}
		if ( (bool) ( isset( $expected['production_mutation'] ) ? $expected['production_mutation'] : false )
			!== (bool) ( isset( $stored['production_mutation'] ) ? $stored['production_mutation'] : false ) ) return false;
		if ( empty( $expected['target_identity'] ) || ! is_array( $expected['target_identity'] )
			|| empty( $stored['target_identity'] ) || ! is_array( $stored['target_identity'] )
			|| ! self::identity_matches( $expected['target_identity'], $stored['target_identity'] ) ) return false;
		if ( isset( $expected['resume_blocker'] ) ) {
			$expected_blocker = sanitize_key( (string) $expected['resume_blocker'] );
			$stored_blocker = isset( $stored['resume_blocker'] ) ? sanitize_key( (string) $stored['resume_blocker'] ) : '';
			if ( ! hash_equals( $expected_blocker, $stored_blocker ) ) return false;
		}
		if ( ! empty( $expected['continuation'] ) ) {
			if ( empty( $stored['continuation'] ) || ! is_array( $stored['continuation'] ) ) return false;
			foreach ( array( 'contract', 'permit_id', 'permit_digest', 'classification', 'state' ) as $field ) {
				$left = isset( $expected['continuation'][ $field ] ) ? (string) $expected['continuation'][ $field ] : '';
				$right = isset( $stored['continuation'][ $field ] ) ? (string) $stored['continuation'][ $field ] : '';
				if ( ! hash_equals( $left, $right ) ) return false;
			}
			if ( (int) ( isset( $expected['continuation']['generation'] ) ? $expected['continuation']['generation'] : 0 )
				!== (int) ( isset( $stored['continuation']['generation'] ) ? $stored['continuation']['generation'] : -1 ) ) return false;
		}
		return true;
	}

	public static function mark_post_update_pending( array $target, $channel = '', $plan_sha256 = '', array $continuation = array() ) {
		$environment = class_exists( 'MAD4B_SCP_Environment' ) ? MAD4B_SCP_Environment::effective() : ( function_exists( 'wp_get_environment_type' ) ? sanitize_key( (string) wp_get_environment_type() ) : 'unknown' );
		if ( 'staging' !== $environment ) return array( 'scheduled' => false, 'state' => 'ignored_non_staging' );
		$previous_checkpoint = get_option( self::CHECKPOINT_OPTION, null );
		$checkpoint = array(
			'contract' => self::CONTRACT,
			'state' => 'pending_restart',
			'source' => 'self_update',
			'channel' => sanitize_key( (string) $channel ),
			'resume_not_before' => time() + self::POST_UPDATE_QUIET_SECONDS,
			'quiet_period_seconds' => self::POST_UPDATE_QUIET_SECONDS,
			'target_identity' => self::bounded_identity( $target ),
			'update_plan_sha256' => strtolower( trim( (string) $plan_sha256 ) ),
			'continuation' => empty( $continuation ) ? array() : array(
				'contract' => isset( $continuation['contract'] ) ? (string) $continuation['contract'] : '',
				'permit_id' => isset( $continuation['permit_id'] ) ? (string) $continuation['permit_id'] : '',
				'permit_digest' => isset( $continuation['permit_digest'] ) ? (string) $continuation['permit_digest'] : '',
				'generation' => isset( $continuation['generation'] ) ? (int) $continuation['generation'] : 0,
				'classification' => isset( $continuation['classification'] ) ? (string) $continuation['classification'] : '',
				'state' => isset( $continuation['state'] ) ? sanitize_key( (string) $continuation['state'] ) : '',
			),
			'created_at' => gmdate( 'c' ),
			'updated_at' => gmdate( 'c' ),
			'production_mutation' => false,
		);
		update_option( self::CHECKPOINT_OPTION, $checkpoint, false );
		$stored = get_option( self::CHECKPOINT_OPTION, array() );
		if ( ! self::post_update_checkpoint_matches( $checkpoint, $stored ) ) {
			$checkpoint_restore_ok = self::restore_checkpoint_snapshot( $previous_checkpoint );
			return array(
				'scheduled' => false,
				'state' => 'checkpoint_persist_failed',
				'persist_phase' => 'pending_restart',
				'checkpoint_restore_ok' => $checkpoint_restore_ok,
				'target_identity' => $checkpoint['target_identity'],
				'production_mutation' => false,
			);
		}
		$scheduled = self::schedule_resume( isset( $checkpoint['resume_not_before'] ) ? absint( $checkpoint['resume_not_before'] ) : 0 );
		if ( ! $scheduled ) {
			$checkpoint['state'] = 'pending_manual_resume';
			$checkpoint['resume_blocker'] = defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ? 'wp_cron_disabled' : 'wp_cron_unavailable';
			$checkpoint['updated_at'] = gmdate( 'c' );
			update_option( self::CHECKPOINT_OPTION, $checkpoint, false );
			$stored = get_option( self::CHECKPOINT_OPTION, array() );
			if ( ! self::post_update_checkpoint_matches( $checkpoint, $stored ) ) {
				$checkpoint_restore_ok = self::restore_checkpoint_snapshot( $previous_checkpoint );
				return array(
					'scheduled' => false,
					'state' => 'checkpoint_persist_failed',
					'persist_phase' => 'pending_manual_resume',
					'checkpoint_restore_ok' => $checkpoint_restore_ok,
					'resume_blocker' => $checkpoint['resume_blocker'],
					'target_identity' => $checkpoint['target_identity'],
					'production_mutation' => false,
				);
			}
		}
		return array(
			'scheduled' => (bool) $scheduled,
			'state' => $scheduled ? 'pending_restart' : 'pending_manual_resume',
			'resume_blocker' => $scheduled ? '' : $checkpoint['resume_blocker'],
			'target_identity' => $checkpoint['target_identity'],
		);
	}

	/** Quarantine an already-persisted self-update checkpoint after a terminal apply failure. */
	public static function block_post_update( $reason, array $extra = array() ) {
		$reason = sanitize_key( (string) $reason );
		$checkpoint = get_option( self::CHECKPOINT_OPTION, array() );
		if ( ! is_array( $checkpoint ) || 'self_update' !== sanitize_key( (string) ( $checkpoint['source'] ?? '' ) ) ) {
			return new WP_Error( 'mad4b_runtime_convergence_checkpoint_missing', 'Self-update convergence checkpoint is unavailable for quarantine.' );
		}
		$checkpoint['state'] = 'blocked';
		$checkpoint['last_error_code'] = '' !== $reason ? $reason : 'self_update_terminal_failure';
		$checkpoint['retry_policy'] = 'explicit_resume_required';
		$checkpoint['automatic_retry_allowed'] = false;
		$checkpoint['updated_at'] = gmdate( 'c' );
		foreach ( array( 'rollback_ok', 'audit_error_code' ) as $field ) {
			if ( array_key_exists( $field, $extra ) ) $checkpoint[ $field ] = $extra[ $field ];
		}
		update_option( self::CHECKPOINT_OPTION, $checkpoint, false );
		$stored = get_option( self::CHECKPOINT_OPTION, array() );
		return is_array( $stored )
			&& 'blocked' === sanitize_key( (string) ( $stored['state'] ?? '' ) )
			&& hash_equals( $checkpoint['last_error_code'], sanitize_key( (string) ( $stored['last_error_code'] ?? '' ) ) )
			? $stored
			: new WP_Error( 'mad4b_runtime_convergence_checkpoint_block_failed', 'Self-update convergence checkpoint could not be quarantined.' );
	}

    /**
     * Pure, side-effect-free evaluation of a *previously denied* automatic
     * safe-phase checkpoint after an explicitly approved automation switch
     * change. This is NOT a write/Production authority transition.
     */
    public static function opt_in_recovery_preflight( $checkpoint, $switch, $identity_match ) {
        $result = array( 'contract'=>'mad4b.runtime-safe-opt-in.v1',
            'state'=>'BLOCKED', 'reason'=>'invalid_checkpoint', 'eligible'=>false,
            'authorizing'=>false, 'mutation_performed'=>false, 'production_mutation'=>false );
        if ( ! is_array( $checkpoint ) || ! is_array( $switch )
            || 'pending_manual_resume' !== ( $checkpoint['state'] ?? '' )
            || ! in_array( $checkpoint['source'] ?? '', array( 'plugin_activation', 'self_update' ), true )
            || 'mad4b_automation_automation_kill_switch' !== ( $checkpoint['resume_blocker'] ?? '' ) )
            return $result;
        if ( ! is_bool( $identity_match ) || ! $identity_match ) {
            $result['reason'] = 'exact_runtime_changed'; return $result;
        }
        if ( empty( $switch['integrity_valid'] ) || ! is_array( $switch['scopes'] ?? null ) ) {
            $result['reason'] = 'switch_integrity_invalid'; return $result;
        }
        foreach ( array( '*', 'runtime-convergence:*', 'runtime-convergence:safe-phases' ) as $scope ) {
            if ( ! empty( $switch['scopes'][ $scope ] ) ) {
                $result['reason'] = 'automation_scope_still_paused'; return $result;
            }
        }
        $result['state'] = 'SCHEDULE_SAFE_PHASES_ELIGIBLE';
        $result['reason'] = '';
        $result['eligible'] = true;
        return $result;
    }

    /**
     * Called ONLY after WP Admin's nonce-protected change_switch() succeeded.
     * Replay of failed/unknown SLO outcomes remains prohibited: the checkpoint
     * must be paused for the EXACT kill-switch reason, not another blocker.
     */
    public static function resume_after_automation_policy_opt_in() {
        if ( ! function_exists( 'is_admin' ) || ! is_admin()
            || ! current_user_can( 'manage_options' )
            || 'staging' !== ( class_exists( 'MAD4B_SCP_Environment' )
                ? MAD4B_SCP_Environment::effective()
                : ( function_exists( 'wp_get_environment_type' ) ? wp_get_environment_type() : '' ) ) )
            return array( 'state'=>'ADMIN_STAGING_REQUIRED', 'scheduled'=>false );
        $checkpoint = get_option( self::CHECKPOINT_OPTION, array() );
        if ( ! is_array( $checkpoint ) || ! class_exists( 'MAD4B_SCP_Automation_SLO', false ) )
            return array( 'state'=>'CHECKPOINT_OR_POLICY_UNAVAILABLE', 'scheduled'=>false );
        // An obsolete paused record is not a license to rerun ready phases.
        // Keep it for independent historical checkpoint review.
        $graph = self::status();
        if ( is_array( $graph ) && 'ready' === ( $graph['state'] ?? '' ) )
            return array( 'state'=>'ALREADY_CONVERGED_HISTORICAL_CHECKPOINT', 'scheduled'=>false,
                'owner_write_granted'=>false, 'production_mutation'=>false );
        $target = is_array( $checkpoint['target_identity'] ?? null ) ? $checkpoint['target_identity'] : array();
        $current = self::current_identity();
        $same = self::automatic_identity_safe( $target )
            && self::identity_matches( $target, $current );
        $status = self::opt_in_recovery_preflight( $checkpoint,
            MAD4B_SCP_Automation_SLO::switch_status(), (bool) $same );
        if ( ! $status['eligible'] )
            return array( 'state'=>$status['reason'], 'scheduled'=>false );
        $next = $checkpoint;
        $next['state'] = 'pending_safe_phases';
        $next['automatic_retry_allowed'] = true;
        $next['retry_policy'] = 'approved_safe_phase_opt_in_subject_to_slo_ticket';
        $next['updated_at'] = gmdate( 'c' );
        unset( $next['resume_blocker'] );
        // Two-phase safe handoff: queue an inert Cron wakeup BEFORE allowing
        // the checkpoint to become executable. A scheduling failure now leaves
        // the previous paused checkpoint untouched; no rollback CAS is needed.
        $scheduled = self::schedule_resume( self::maintenance_not_before() );
        if ( ! $scheduled )
            return array( 'state'=>'WP_CRON_NOT_SCHEDULED', 'scheduled'=>false,
                'checkpoint_unchanged'=>true, 'owner_write_granted'=>false, 'production_mutation'=>false );
        // A racing or failed CAS leaves an orphaned wakeup, never an executable
        // checkpoint: Cron independently checks its pending-safe-phase fence
        // and obtains a fresh SLO ticket before any work.
        $committed = self::automatic_checkpoint_cas( $checkpoint, $next );
        if ( is_wp_error( $committed ) || true !== $committed )
            return array( 'state'=>'CHECKPOINT_CAS_FAILED', 'scheduled'=>true,
                'checkpoint_activation_unverified'=>true,
                'owner_write_granted'=>false, 'production_mutation'=>false );
        return array( 'state'=>'SAFE_PHASES_QUEUED_FOR_SLO_ADMISSION',
            'scheduled'=>true, 'owner_write_granted'=>false, 'production_mutation'=>false );
    }

	public static function maybe_schedule_pending() {
		if ( class_exists( 'MAD4B_SCP_MCP_Request_Scope', false ) && MAD4B_SCP_MCP_Request_Scope::current_request_is_protocol_hotpath() ) return;
		$environment = class_exists( 'MAD4B_SCP_Environment' ) ? MAD4B_SCP_Environment::effective() : ( function_exists( 'wp_get_environment_type' ) ? sanitize_key( (string) wp_get_environment_type() ) : '' );
		if ( 'staging' !== $environment ) return;
		// Third-party wp-admin pages are pure request-serving surfaces. They must
		// never inspect build provenance, mutate checkpoints, schedule convergence,
		// or revive failed lifecycle jobs. Governed update/plugin lifecycle, MAD4B
		// operator pages, Cron/CLI and ordinary front-end traffic remain triggers.
		if ( ! self::convergence_trigger_allowed() ) return;

		$checkpoint = get_option( self::CHECKPOINT_OPTION, array() );
		$state = is_array( $checkpoint ) && isset( $checkpoint['state'] ) ? sanitize_key( (string) $checkpoint['state'] ) : '';
		// An automatic admission denial must not turn every request into a new Cron loop.
		if ( 'pending_manual_resume' === $state && is_array( $checkpoint )
			&& 0 === strpos( (string) ( $checkpoint['resume_blocker'] ?? '' ), 'mad4b_automation_' ) ) return;
		$not_before = is_array( $checkpoint ) && isset( $checkpoint['resume_not_before'] ) ? absint( $checkpoint['resume_not_before'] ) : 0;
		if ( $not_before > time() ) {
			self::schedule_resume( $not_before );
			return;
		}

		// A cron run can observe the old runtime during an update boundary and park
		// the checkpoint here. Do not spin/retry while identity still mismatches.
		// Once a later request sees the exact target identity, convert the checkpoint
		// back to a schedulable safe-phase state.
		if ( 'waiting_for_exact_runtime_restart' === $state && is_array( $checkpoint ) ) {
			$target = isset( $checkpoint['target_identity'] ) && is_array( $checkpoint['target_identity'] ) ? $checkpoint['target_identity'] : array();
			$current = self::current_identity();
			if ( ! self::identity_matches( $target, $current ) ) return;
			$checkpoint['state'] = 'pending_safe_phases';
			$checkpoint['restart_identity_now_matches'] = true;
			$checkpoint['current_identity'] = $current;
			$checkpoint['updated_at'] = gmdate( 'c' );
			unset( $checkpoint['resume_blocker'] );
			update_option( self::CHECKPOINT_OPTION, $checkpoint, false );
			$state = 'pending_safe_phases';
		}

		if ( 'blocked' === $state ) {
			$last_error = isset( $checkpoint['last_error_code'] ) ? sanitize_key( (string) $checkpoint['last_error_code'] ) : '';
			$retry_count = isset( $checkpoint['transient_retry_count'] ) ? absint( $checkpoint['transient_retry_count'] ) : 0;
			$policy = self::worker_error_policy( $last_error );
			$decision = isset( $policy['decision'] ) ? (string) $policy['decision'] : 'REVIEW_REQUIRED';
			// Retain the narrow legacy transient classification as read-only diagnostic
			// evidence for hotpath regression contracts. It does not authorize retry;
			// only the central registry decision below may return DEFER.
			$checkpoint['legacy_transient_hint'] = self::is_transient_error_code( $last_error );
			if ( 'DEFER' !== $decision || $retry_count >= self::MAX_TRANSIENT_RETRIES ) return;
			$checkpoint['state'] = 'pending_safe_phases';
			$checkpoint['retry_policy'] = 'automatic_bounded_retry';
			$checkpoint['automatic_retry_allowed'] = true;
			$checkpoint['auto_reconcile_decision'] = $decision;
			$checkpoint['auto_reconcile_policy_id'] = isset( $policy['policy_id'] ) ? sanitize_key( (string) $policy['policy_id'] ) : '';
			$checkpoint['auto_reconcile_policy_source'] = isset( $policy['policy_source'] ) ? sanitize_key( (string) $policy['policy_source'] ) : '';
			$checkpoint['updated_at'] = gmdate( 'c' );
			update_option( self::CHECKPOINT_OPTION, $checkpoint, false );
			$state = 'pending_safe_phases';
		}
		if ( ! in_array( $state, array( 'pending_restart', 'pending_safe_phases', 'pending_manual_resume' ), true ) ) {
			$detected = self::detect_lightweight_runtime_drift();
			if ( ! empty( $detected['detected'] ) && ! empty( $detected['identity_complete'] ) ) {
				$checkpoint = array(
					'contract' => self::CONTRACT,
					'state' => 'pending_safe_phases',
					'source' => 'lightweight_runtime_drift_detector',
					'target_identity' => $detected['identity'],
					'drift_reasons' => $detected['reasons'],
					'auto_reconciliation_scenario' => ( static function () use ( $detected ) {
						$binding = class_exists( 'MAD4B_SCP_Staging_Write_Authority' ) ? MAD4B_SCP_Staging_Write_Authority::candidate_binding_status() : array();
						$continuation = class_exists( 'MAD4B_SCP_Post_Update_Continuation' ) ? MAD4B_SCP_Post_Update_Continuation::status() : array();
						$context = self::reconciliation_context( $binding, $continuation, array( 'source' => 'lightweight_runtime_drift_detector' ), $detected['reasons'] );
						$scenario = self::central_reconciliation_scenario( $context );
						return isset( $scenario['scenario_id'] ) ? (string) $scenario['scenario_id'] : 'unclassified';
					} )(),
					'created_at' => gmdate( 'c' ),
					'updated_at' => gmdate( 'c' ),
					'production_mutation' => false,
				);
				update_option( self::CHECKPOINT_OPTION, $checkpoint, false );
				$state = 'pending_safe_phases';
			}
		}
		if ( ! in_array( $state, array( 'pending_restart', 'pending_safe_phases', 'pending_manual_resume' ), true ) ) return;
		if ( ! self::schedule_resume() && is_array( $checkpoint ) ) {
			$checkpoint['state'] = 'pending_manual_resume';
			$checkpoint['resume_blocker'] = defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ? 'wp_cron_disabled' : 'wp_cron_unavailable';
			$checkpoint['updated_at'] = gmdate( 'c' );
			update_option( self::CHECKPOINT_OPTION, $checkpoint, false );
		}
	}

	private static function convergence_trigger_allowed() {
		// Passive Connection/ChatGPT admin surfaces must remain passive even when
		// WordPress is executed through a CLI harness (for example runtime CI).
		// Ordinary CLI commands do not carry these admin page slugs and therefore
		// retain convergence authority below.
		if ( function_exists( 'is_admin' ) && is_admin() ) {
			$passive_page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( (string) $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- lifecycle classification only.
			if ( in_array( $passive_page, array( 'mad4b-control-plane-connection', 'mad4b-control-plane-chatgpt' ), true ) ) return false;
		}
		if ( defined( 'WP_CLI' ) && constant( 'WP_CLI' ) ) return true;
		// The dedicated CRON_HOOK executes resume_safe_phases() directly. The
		// generic wp-cron.php request must not run init-time drift detection or
		// schedule work merely because Site Health/WordPress spawned loopback cron.
		if ( class_exists( 'MAD4B_SCP_Provider_Diagnostic_Policy', false )
			&& MAD4B_SCP_Provider_Diagnostic_Policy::current_request_is_zero_touch_surface() ) return false;
		if ( function_exists( 'wp_doing_cron' ) && wp_doing_cron() ) return false;
		// Third-party REST traffic is request-serving work. At init time REST_REQUEST
		// may not be defined yet, so classify both rest_route and the request URI.
		$route = isset( $_GET['rest_route'] ) ? (string) wp_unslash( $_GET['rest_route'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- routing observation only.
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- routing observation only.
		$rest_prefix = function_exists( 'rest_get_url_prefix' ) ? trim( (string) rest_get_url_prefix(), '/' ) : 'wp-json';
		$uri_path = '' !== $uri && function_exists( 'wp_parse_url' ) ? (string) wp_parse_url( $uri, PHP_URL_PATH ) : '';
		if ( ( defined( 'REST_REQUEST' ) && REST_REQUEST )
			|| '' !== trim( $route )
			|| ( '' !== $uri_path && false !== strpos( '/' . ltrim( $uri_path, '/' ), '/' . $rest_prefix . '/' ) ) ) return false;
		if ( ! is_admin() ) return true;
		global $pagenow;
		$screen = isset( $pagenow ) ? sanitize_key( (string) $pagenow ) : '';
		$action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( (string) $_REQUEST['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- lifecycle classification only.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( (string) $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing.
		return self::admin_page_convergence_allowed( $page, $screen, $action );
	}

	private static function admin_page_convergence_allowed( $page, $screen, $action ) {
		$page = sanitize_key( (string) $page );
		$screen = sanitize_key( (string) $screen );
		$action = sanitize_key( (string) $action );
		if ( class_exists( 'MAD4B_SCP_MCP_Request_Scope', false )
			&& MAD4B_SCP_MCP_Request_Scope::current_request_is_passive_admin_hotpath() ) return false;
		// Passive GET/HEAD Control Plane screens were rejected above. POST/admin-post
		// lifecycle actions and explicit Connection > Endpoints diagnostics continue.
		if ( 0 === strpos( $page, 'mad4b-control-plane' ) || 'mad4b-approval-decisions' === $page ) return true;
		if ( in_array( $screen, array( 'update.php', 'update-core.php', 'plugin-install.php', 'plugins.php' ), true ) ) return true;
		return in_array( $action, array( 'upload-plugin', 'install-plugin', 'update-plugin', 'activate', 'deactivate', 'delete-selected' ), true );
	}


	/**
	 * Data-only reconciliation scenario registry.
	 *
	 * Extensions may append descriptors with the filter below, but descriptors
	 * cannot supply an executor, mutation class or authority policy.  Central
	 * preflight remains the only source of AUTO_REBIND eligibility.
	 */
	public static function reconciliation_scenario_registry() {
		if ( ! class_exists( 'MAD4B_SCP_Auto_Reconcile_Scenarios', false )
			|| ! method_exists( 'MAD4B_SCP_Auto_Reconcile_Scenarios', 'registry' ) ) return array();
		$out = array();
		foreach ( MAD4B_SCP_Auto_Reconcile_Scenarios::registry() as $scenario ) {
			if ( ! is_array( $scenario ) || empty( $scenario['id'] ) ) continue;
			$out[] = array(
				'id' => sanitize_key( (string) $scenario['id'] ),
				'priority' => isset( $scenario['priority'] ) ? (int) $scenario['priority'] : 0,
				'all' => isset( $scenario['signals_all'] ) && is_array( $scenario['signals_all'] ) ? $scenario['signals_all'] : array(),
				'any' => isset( $scenario['signals_any'] ) && is_array( $scenario['signals_any'] ) ? $scenario['signals_any'] : array(),
				'none' => isset( $scenario['signals_none'] ) && is_array( $scenario['signals_none'] ) ? $scenario['signals_none'] : array(),
				'authority_delta' => 'zero_required',
				'mutation_class' => 'candidate_binding_only',
				'production_allowed' => false,
				'breakglass_allowed' => false,
			);
		}
		return $out;
	}

	/**
	 * Adapt runtime evidence to the central scenario-registry context.
	 *
	 * This function is data-only.  It does not authorize, schedule or mutate.
	 */
	private static function reconciliation_context( array $binding, array $continuation, array $checkpoint = array(), array $drift_reasons = array() ) {
		$environment = class_exists( 'MAD4B_SCP_Environment' )
			? MAD4B_SCP_Environment::effective()
			: ( function_exists( 'wp_get_environment_type' ) ? wp_get_environment_type() : '' );
		$source = isset( $checkpoint['source'] ) ? sanitize_key( (string) $checkpoint['source'] ) : '';
		$reasons = array_fill_keys( array_map( 'sanitize_key', $drift_reasons ), true );
		if ( 'lightweight_runtime_drift_detector' === $source ) {
			if ( ! empty( $reasons['build_provenance_drift'] ) ) $source = 'build_stamp_drift';
			elseif ( ! empty( $binding['required'] ) && empty( $binding['match'] ) ) $source = 'candidate_binding_probe';
		}
		$runtime_identity_complete = ! empty( $binding['current_source_commit_sha'] )
			&& ! empty( $binding['current_build_fingerprint'] )
			&& ! empty( $binding['current_package_manifest_digest'] );
		if ( ! $runtime_identity_complete ) {
			$identity = self::current_identity();
			$runtime_identity_complete = ! empty( $identity['source_commit_sha'] )
				&& ! empty( $identity['build_fingerprint'] )
				&& ! empty( $identity['package_manifest_digest'] );
		}
		$persisted_authority = class_exists( 'MAD4B_SCP_Staging_Write_Authority', false )
			&& method_exists( 'MAD4B_SCP_Staging_Write_Authority', 'persisted_status' )
			? MAD4B_SCP_Staging_Write_Authority::persisted_status()
			: array();
		$breakglass_enabled = ! empty( $persisted_authority['breakglass_included'] )
			|| ! empty( $persisted_authority['breakglass_auto_enable'] )
			|| ! empty( $persisted_authority['raw_sql_breakglass_enabled'] );
		// Inspect live, exact-build Skills evidence instead of a fixed false signal.
		// The worker may refresh Skills first, but never self-approves Write grants.
		$skills_enabled = class_exists( 'MAD4B_SCP_Site_Profile', false )
			&& MAD4B_SCP_Site_Profile::skills_enabled();
		$skills_status = $skills_enabled && class_exists( 'MAD4B_SCP_Skill_Runtime_Certification', false )
			? MAD4B_SCP_Skill_Runtime_Certification::current_status()
			: array();
		$skills_persisted = $skills_enabled && class_exists( 'MAD4B_SCP_Skill_Runtime_Certification', false )
			? MAD4B_SCP_Skill_Runtime_Certification::persisted_status() : array();
		$skills_pending = $skills_enabled && ( empty( $skills_status['ready'] )
			|| empty( $skills_persisted['ready'] ) || empty( $skills_persisted['build_identity_current'] ) );
		$site_profile = class_exists( 'MAD4B_SCP_Site_Profile', false )
			? MAD4B_SCP_Site_Profile::status()
			: array();
		// A foreign/misbound profile is a safety gate, not version drift.
		// Recorded checkpoint hints cannot clear this observed authoritative fact.
		$site_profile_drift = empty( $site_profile['authority_ready'] );
		$checkpoint_signals = isset( $checkpoint['auto_reconcile_signals'] ) && is_array( $checkpoint['auto_reconcile_signals'] )
			? $checkpoint['auto_reconcile_signals'] : array();
		// Never allow stale checkpoint flags to override fresh, exact-site
		// authority observations in either direction.
		$checkpoint_signals['site_profile_drift'] = $site_profile_drift;
		return array(
			'environment' => sanitize_key( (string) $environment ),
			'source' => $source,
			'current_version' => defined( 'MAD4B_SCP_VERSION' ) ? trim( (string) MAD4B_SCP_VERSION ) : '',
			'stored_version' => trim( (string) get_option( 'mad4b_scp_version', '' ) ),
			'runtime_identity_complete' => $runtime_identity_complete,
			'candidate_binding' => $binding,
			'continuation' => $continuation,
			'maintenance' => array(),
			'version_drift' => ! empty( $reasons['plugin_version_drift'] ),
			'schema_drift' => ! empty( $reasons['schema_version_drift'] ),
			'build_changed' => ! empty( $reasons['build_provenance_drift'] )
				|| ( ! empty( $binding['required'] ) && ! empty( $binding['stored_bound'] ) && empty( $binding['match'] ) ),
			'skills_pending' => $skills_pending,
			'breakglass_enabled' => (bool) $breakglass_enabled,
			'signals' => $checkpoint_signals,
		);
	}

	private static function central_reconciliation_scenario( array $context ) {
		if ( class_exists( 'MAD4B_SCP_Auto_Reconcile_Scenarios', false )
			&& method_exists( 'MAD4B_SCP_Auto_Reconcile_Scenarios', 'evaluate' ) ) {
			$result = MAD4B_SCP_Auto_Reconcile_Scenarios::evaluate( $context );
			if ( is_array( $result ) && ! empty( $result['scenario_id'] ) ) return $result;
		}
		return array(
			'contract' => 'mad4b.auto-reconcile-scenarios.v1',
			'scenario_id' => 'registry_unavailable',
			'decision' => 'REVIEW_REQUIRED',
			'reason' => 'central_registry_unavailable',
			'mutation_allowed' => false,
			'authority_expansion_allowed' => false,
			'zero_delta_required_for_rebind' => true,
			'authorizing' => false,
		);
	}

	private static function observed_release_error_policy( $error ) {
		$code = is_wp_error( $error ) ? sanitize_key( (string) $error->get_error_code() ) : 'unknown_observed_release_error';
		$data = is_wp_error( $error ) && method_exists( $error, 'get_error_data' ) ? $error->get_error_data() : array();
		$data = is_array( $data ) ? $data : array();
		$status = isset( $data['status'] ) ? absint( $data['status'] ) : 0;
		$result = array(
			'disposition' => 'REVIEW_REQUIRED',
			'reasons' => array( $code ),
			'retryable' => false,
			'retry_after_seconds' => 0,
		);

		// Network availability is not an authority decision. Retry only bounded,
		// clearly transient fetch failures. 4xx channel errors are reviewable,
		// while 5xx/408/425/429 are transient.
		if ( preg_match( '/_(?:pointer|manifest)_fetch_failed$/', $code )
			|| 'mad4b_self_update_manifest_not_cached' === $code ) {
			$result['disposition'] = 'DEFER';
			$result['retryable'] = true;
			$result['retry_after_seconds'] = 15;
			return $result;
		}
		if ( preg_match( '/_(?:pointer|manifest)_http_error$/', $code ) ) {
			if ( in_array( $status, array( 408, 425, 429 ), true ) || $status >= 500 ) {
				$result['disposition'] = 'DEFER';
				$result['retryable'] = true;
				$result['retry_after_seconds'] = 30;
			}
			return $result;
		}

		// A valid but different installed package is not retried: it needs a new
		// trusted release observation or owner review. This is the expected
		// behavior for a non-master Integration Hub artifact.
		if ( 'mad4b_observed_release_identity_mismatch' === $code ) {
			$result['disposition'] = 'REVIEW_REQUIRED';
			return $result;
		}

		// Integrity, environment and release-root failures are terminal for
		// automatic reconciliation. No retry may turn them into authority.
		$hard_codes = array(
			'mad4b_observed_release_staging_required',
			'mad4b_observed_release_integrity_required',
			'mad4b_self_update_pointer_trust_invalid',
			'mad4b_self_update_manifest_digest_mismatch',
			'mad4b_self_update_pointer_source_mismatch',
			'mad4b_self_update_pointer_verdict_mismatch',
		);
		if ( in_array( $code, $hard_codes, true )
			|| preg_match( '/_(?:contract_mismatch|repository_mismatch|release_tag_mismatch|asset_invalid|source_invalid|verdict_invalid|digest_invalid|package_url_invalid|identity_invalid|size_invalid|version_invalid|pointer_invalid|manifest_invalid)$/', $code ) ) {
			$result['disposition'] = 'HARD_BLOCK';
			return $result;
		}

		// Unknown release-channel failures remain explicit review gates. They are
		// never silently retried and never auto-promoted.
		return $result;
	}

	private static function combine_reconciliation_disposition( $registry_decision, $preflight_disposition ) {
		$registry_decision = strtoupper( sanitize_key( (string) $registry_decision ) );
		$preflight_disposition = strtoupper( sanitize_key( (string) $preflight_disposition ) );
		$preflight_allowed = array( 'NO_OP', 'AUTO_REBIND', 'DEFER', 'REVIEW_REQUIRED', 'HARD_BLOCK' );
		if ( ! in_array( $preflight_disposition, $preflight_allowed, true ) ) $preflight_disposition = 'HARD_BLOCK';

		// Either side may tighten the result. The registry is the scenario-policy
		// ceiling; exact ZERO_DELTA preflight may authorize AUTO_REBIND only when
		// the registry explicitly selected SCHEDULE_PROBE.
		if ( 'HARD_BLOCK' === $registry_decision || 'HARD_BLOCK' === $preflight_disposition ) return 'HARD_BLOCK';
		if ( 'REVIEW_REQUIRED' === $registry_decision || 'REVIEW_REQUIRED' === $preflight_disposition ) return 'REVIEW_REQUIRED';
		if ( 'DEFER' === $registry_decision || 'DEFER' === $preflight_disposition ) return 'DEFER';
		if ( 'NO_OP' === $registry_decision ) return 'NO_OP';
		if ( 'SCHEDULE_PROBE' === $registry_decision ) return $preflight_disposition;
		return 'REVIEW_REQUIRED';
	}

	private static function reconciliation_decision( array $context, array $preflight = array() ) {
		$scenario = self::central_reconciliation_scenario( $context );
		$registry_decision = isset( $scenario['decision'] ) ? strtoupper( sanitize_key( (string) $scenario['decision'] ) ) : 'REVIEW_REQUIRED';
		$preflight_disposition = isset( $preflight['disposition'] ) ? strtoupper( sanitize_key( (string) $preflight['disposition'] ) ) : 'DEFER';
		$disposition = self::combine_reconciliation_disposition( $registry_decision, $preflight_disposition );
		$registry_reason = isset( $scenario['reason'] ) ? sanitize_key( (string) $scenario['reason'] ) : 'central_registry';
		$reasons = isset( $preflight['reasons'] ) && is_array( $preflight['reasons'] )
			? array_values( array_unique( array_map( 'sanitize_key', $preflight['reasons'] ) ) )
			: array();
		if ( '' !== $registry_reason ) $reasons[] = 'registry_' . $registry_reason;
		$reasons = array_values( array_unique( $reasons ) );
		$retryable = 'DEFER' === $disposition
			&& ( ! empty( $preflight['retryable'] ) || 'DEFER' === $registry_decision );
		$retry_after_seconds = $retryable
			? max( 5, min( 300, absint( isset( $preflight['retry_after_seconds'] ) && $preflight['retry_after_seconds'] ? $preflight['retry_after_seconds'] : 15 ) ) )
			: 0;
		return array(
			'contract' => 'mad4b.auto-reconciliation-decision.v1',
			'scenario_id' => isset( $scenario['scenario_id'] ) ? (string) $scenario['scenario_id'] : 'unclassified',
			'registry_decision' => $registry_decision,
			'registry_reason' => $registry_reason,
			'preflight_disposition' => $preflight_disposition,
			'disposition' => $disposition,
			// Persist the capability-local review worklist alongside the decision.
			// The registry ceiling remains authoritative; the plan never grants access.
			'selective_reconciliation_plan' => self::reconciliation_review_worklist( $preflight, $disposition ),
			'decision_combination_policy' => 'registry_safety_ceiling_then_exact_zero_delta_preflight',
			'authority_delta' => 'zero_required',
			'mutation_class' => 'candidate_binding_only',
			'production_allowed' => false,
			'breakglass_allowed' => false,
			'grant_mutation_allowed' => false,
			'subject_mutation_allowed' => false,
			'agent_mutation_allowed' => false,
			'reasons' => $reasons,
			'retryable' => $retryable,
			'retry_after_seconds' => $retry_after_seconds,
			'dynamic_registry' => true,
			'extension_filter' => 'mad4b_scp_auto_reconcile_scenarios',
			'read_only' => true,
			'mutation_performed' => false,
		);
	}

	private static function reconciliation_review_worklist( array $preflight, $disposition ) {
		$plan = $preflight['selective_reconciliation_plan'] ?? null;
		if ( ! is_array( $plan ) || 'observed' !== ( $plan['state'] ?? null )
			|| false !== ( $plan['authorizing'] ?? null ) || false !== ( $plan['automatic_execution_allowed'] ?? null )
			|| false !== ( $plan['mutation_performed'] ?? null ) || ! is_array( $plan['rows'] ?? null )
			|| ! is_array( $plan['counts'] ?? null ) ) return array( 'state' => 'not_observed', 'authorizing' => false );
		// Validate the projected worklist itself, not only its envelope.
		// A malformed or authority-bearing row must not be persisted as evidence.
		$seen = array(); $counts = array(); $review = array(); $retained = array();
		foreach ( $plan['rows'] as $row ) {
			if ( ! is_array( $row ) || ! is_string( $row['ability'] ?? null ) || '' === $row['ability']
				|| isset( $seen[$row['ability']] ) || ! is_string( $row['action'] ?? null ) || '' === $row['action']
				|| false !== ( $row['execution_authorized'] ?? null ) )
				return array( 'state' => 'not_observed', 'authorizing' => false );
			foreach ( array( 'provider_transfer_authorized', 'retirement_authorized', 'semantic_equivalence_verified' ) as $field ) {
				if ( array_key_exists( $field, $row ) && false !== $row[$field] )
					return array( 'state' => 'not_observed', 'authorizing' => false );
			}
			$seen[$row['ability']] = true;
			$action = $row['action'];
			$counts[$action] = ( $counts[$action] ?? 0 ) + 1;
			if ( 'retain_existing_grant' === $action && 'existing_record_and_contract_match' === ( $row['continuity_evidence'] ?? null )
				&& 'HARD_BLOCK' !== $disposition ) $retained[] = $row['ability'];
			else $review[] = $row['ability'];
		}
		$reported = $plan['counts'];
		ksort( $counts, SORT_STRING ); ksort( $reported, SORT_STRING );
		if ( $counts !== $reported ) return array( 'state' => 'not_observed', 'authorizing' => false );
		sort( $review, SORT_STRING ); sort( $retained, SORT_STRING );
		$plan['effective_disposition'] = (string) $disposition;
		$plan['read_only'] = true;
		$plan['review_scope'] = array(
			'retained_evidence_abilities' => $retained, 'review_abilities' => $review,
			'retained_evidence_count' => count( $retained ), 'review_count' => count( $review ),
			'authorizing' => false, 'partial_execution_allowed' => false,
		);
		return $plan;
	}

	/** Reflect terminal outcomes and retry exhaustion in the persisted worklist. */
	private static function finalize_reconciliation_worklist( array $decision ) {
		if ( array_key_exists( 'selective_reconciliation_plan', $decision ) ) {
			$decision['selective_reconciliation_plan'] = self::reconciliation_review_worklist(
				$decision, (string) ( $decision['disposition'] ?? 'HARD_BLOCK' ) );
		}
		return $decision;
	}

	private static function detect_lightweight_runtime_drift() {
		$current_version = defined( 'MAD4B_SCP_VERSION' ) ? trim( (string) MAD4B_SCP_VERSION ) : '';
		$stored_version = trim( (string) get_option( 'mad4b_scp_version', '' ) );
		$schema_version = class_exists( 'MAD4B_SCP_Schema' ) ? (int) get_option( MAD4B_SCP_Schema::OPTION, 0 ) : 0;
		$expected_schema = class_exists( 'MAD4B_SCP_Schema' ) ? (int) MAD4B_SCP_Schema::VERSION : 0;
		$current_provenance = defined( 'MAD4B_SCP_BOOT_PROVENANCE_SHA256' ) ? strtolower( trim( (string) MAD4B_SCP_BOOT_PROVENANCE_SHA256 ) ) : '';
		$stored_provenance = strtolower( trim( (string) get_option( 'mad4b_scp_boot_provenance_sha256', '' ) ) );
		$reasons = array();
		if ( '' !== $current_version && ! hash_equals( $current_version, $stored_version ) ) $reasons[] = 'plugin_version_drift';
		if ( $expected_schema > 0 && $schema_version < $expected_schema ) $reasons[] = 'schema_version_drift';
		if ( 1 === preg_match( '/^[a-f0-9]{64}$/', $current_provenance )
			&& ( 1 !== preg_match( '/^[a-f0-9]{64}$/', $stored_provenance ) || ! hash_equals( $current_provenance, $stored_provenance ) ) ) {
			$reasons[] = 'build_provenance_drift';
		}
		// No filesystem scan: compare the existing persisted Skills receipt with
		// the provenance digest already hashed at early plugin bootstrap.
		// Missing/older receipts get one guarded safe-phase convergence cycle.
		$skills_enrolled = class_exists( 'MAD4B_SCP_Site_Profile', false )
			&& MAD4B_SCP_Site_Profile::skills_enabled();
		if ( $skills_enrolled && 1 === preg_match( '/^[a-f0-9]{64}$/D', $current_provenance )
			&& class_exists( 'MAD4B_SCP_Skill_Runtime_Certification', false ) ) {
			$stored_skill = get_option( MAD4B_SCP_Skill_Runtime_Certification::OPTION, array() );
			$skill_provenance = is_array( $stored_skill ) && isset( $stored_skill['boot_provenance_sha256'] )
				? strtolower( trim( (string) $stored_skill['boot_provenance_sha256'] ) ) : '';
			if ( ! hash_equals( $current_provenance, $skill_provenance ) ) $reasons[] = 'skills_certification_drift';
		}

		// The common no-drift path remains option/constant only.  The provenance
		// file hash is computed once during plugin bootstrap, so comparing it here
		// adds no additional filesystem scan to ordinary request serving.
		if ( empty( $reasons ) ) {
			return array(
				'detected' => false,
				'reasons' => array(),
				'identity' => array(),
				'identity_complete' => false,
				'option_reads_only' => true,
				'bounded_provenance_file_read' => false,
				'filesystem_scan_performed' => false,
				'database_schema_probe_performed' => false,
			);
		}

		// Only observed drift justifies one bounded provenance-file read so the
		// queued convergence job can be exact-build fenced.
		$identity = self::current_identity();
		$identity_complete = ! empty( $identity['source_commit_sha'] )
			&& ! empty( $identity['build_fingerprint'] )
			&& ! empty( $identity['package_manifest_digest'] );
		return array(
			'detected' => true,
			'reasons' => array_values( array_unique( $reasons ) ),
			'identity' => $identity,
			'identity_complete' => $identity_complete,
			'option_reads_only' => false,
			'bounded_provenance_file_read' => true,
			'filesystem_scan_performed' => false,
			'database_schema_probe_performed' => false,
		);
	}

	private static function schedule_resume( $not_before = 0 ) {
		if ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ) return false;
		if ( ! function_exists( 'wp_next_scheduled' ) || ! function_exists( 'wp_schedule_single_event' ) ) return false;
		// The quiet window is an absolute barrier, not a sliding delay on
		// every request. An existing due event at or after the barrier must
		// remain runnable even during continuous traffic.
		$barrier = max( absint( $not_before ), self::maintenance_not_before() );
		$minimum = max( time() + 5, $barrier );
		$next = wp_next_scheduled( self::CRON_HOOK );
		if ( false !== $next && (int) $next >= $barrier ) return true;
		// Preserve a previously queued event if scheduling the replacement fails.
		// Clearing the entire hook first could silently lose the only recovery job.
		$scheduled = wp_schedule_single_event( $minimum, self::CRON_HOOK, array(), true );
		if ( ! is_wp_error( $scheduled ) && false !== $scheduled ) {
			if ( false !== $next && (int) $next < $minimum && function_exists( 'wp_unschedule_event' ) )
				wp_unschedule_event( (int) $next, self::CRON_HOOK, array(), true );
			return true;
		}
		$next = wp_next_scheduled( self::CRON_HOOK );
		return false !== $next && (int) $next >= $barrier;
	}

	private static function is_transient_error_code( $code ) {
		return in_array( sanitize_key( (string) $code ), array(
			'mad4b_runtime_convergence_busy',
			'mad4b_runtime_convergence_lock_failed',
		), true );
	}

	private static function worker_error_policy( $error_code ) {
		$error_code = sanitize_key( (string) $error_code );
		if ( class_exists( 'MAD4B_SCP_Auto_Reconcile_Scenarios', false )
			&& method_exists( 'MAD4B_SCP_Auto_Reconcile_Scenarios', 'classify_worker_error' ) ) {
			$policy = MAD4B_SCP_Auto_Reconcile_Scenarios::classify_worker_error( $error_code );
			if ( is_array( $policy ) && ! empty( $policy['decision'] ) ) return $policy;
		}
		return array(
			'contract' => 'mad4b.auto-reconcile-scenarios.v1',
			'error_code' => $error_code,
			'decision' => 'REVIEW_REQUIRED',
			'policy_id' => 'registry_unavailable',
			'policy_source' => 'runtime_fallback',
			'mutation_allowed' => false,
			'authority_expansion_allowed' => false,
			'zero_delta_required_for_rebind' => true,
			'authorizing' => false,
		);
	}

	/**
	 * Read-only checkpoint gate for observability and Cron dispatch. It does
	 * not imply independent SLO ticket, environment or owner authorization.
	 */
	public static function automatic_checkpoint_gate( $checkpoint = null ) {
		if ( null === $checkpoint ) $checkpoint = get_option( self::CHECKPOINT_OPTION, array() );
		$reason = 'checkpoint_not_scheduled';
		if ( ! is_array( $checkpoint ) || empty( $checkpoint ) )
			$reason = 'checkpoint_absent';
		elseif ( ! class_exists( 'MAD4B_SCP_G8_Record', false )
			|| ! MAD4B_SCP_G8_Record::inert( $checkpoint ) )
			$reason = 'checkpoint_untrusted_data';
		elseif ( ! in_array( $checkpoint['state'] ?? '', array( 'pending_restart', 'pending_safe_phases' ), true ) )
			$reason = 'checkpoint_state_not_scheduled';
		elseif ( array_key_exists( 'automatic_retry_allowed', $checkpoint )
			&& true !== $checkpoint['automatic_retry_allowed'] )
			$reason = 'checkpoint_automatic_retry_paused';
		else
			$reason = 'awaiting_independent_slo_ticket';
		return array( 'contract' => 'mad4b.g8-cron-checkpoint-gate.v1',
			'checkpoint_schedulable' => 'awaiting_independent_slo_ticket' === $reason,
			'reason' => $reason, 'slo_ticket_verified' => false,
			'mutation_performed' => false, 'authorizing' => false );
	}

	/** Exact SQL compare-and-swap for a live, already-existing Cron checkpoint. */
	private static function automatic_checkpoint_cas( $before, array $next ) {
		if ( ! class_exists( 'MAD4B_SCP_G8_Record', false )
			|| ! MAD4B_SCP_G8_Record::inert( $before )
			|| ! MAD4B_SCP_G8_Record::inert( $next ) )
			return new WP_Error( 'mad4b_automation_checkpoint_invalid', 'Automatic checkpoint contains non-passive data.' );
		global $wpdb;
		if ( ! is_array( $before ) || ! is_object( $wpdb ) || ! isset( $wpdb->options )
			|| ! method_exists( $wpdb, 'prepare' ) || ! method_exists( $wpdb, 'query' )
			|| ! function_exists( 'maybe_serialize' ) )
			return new WP_Error( 'mad4b_automation_checkpoint_atomic_unavailable', 'Atomic checkpoint update is required.' );
		if ( function_exists( 'wp_cache_delete' ) ) {
			wp_cache_delete( self::CHECKPOINT_OPTION, 'options' );
			wp_cache_delete( 'notoptions', 'options' );
		}
		$stored = get_option( self::CHECKPOINT_OPTION, null );
		if ( ! MAD4B_SCP_G8_Record::inert( $stored ) || serialize( $before ) !== serialize( $stored ) )
			return new WP_Error( 'mad4b_automation_checkpoint_raced', 'Automatic checkpoint was changed by another owner.' );
		if ( serialize( $before ) === serialize( $next ) ) return true;
		$affected = $wpdb->query( $wpdb->prepare(
			"UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND BINARY option_value = BINARY %s",
			maybe_serialize( $next ), self::CHECKPOINT_OPTION, maybe_serialize( $before )
		) );
		if ( 1 !== (int) $affected ) return new WP_Error( 'mad4b_automation_checkpoint_raced', 'Automatic checkpoint changed before atomic update.' );
		if ( function_exists( 'wp_cache_delete' ) ) {
			wp_cache_delete( self::CHECKPOINT_OPTION, 'options' );
			wp_cache_delete( 'notoptions', 'options' );
		}
		$readback = get_option( self::CHECKPOINT_OPTION, null );
		return MAD4B_SCP_G8_Record::inert( $readback )
			&& serialize( $readback ) === serialize( $next )
			? true : new WP_Error( 'mad4b_automation_checkpoint_readback_uncertain', 'Automatic checkpoint requires governed reconciliation.' );
	}

	/** No stale or terminal checkpoint can serve as an automatic outcome prestate. */
	private static function automatic_outcome_prestate( array $target ) {
		if ( function_exists( 'wp_cache_delete' ) ) {
			wp_cache_delete( self::CHECKPOINT_OPTION, 'options' );
			wp_cache_delete( 'notoptions', 'options' );
		}
		$checkpoint = get_option( self::CHECKPOINT_OPTION, null );
		$gate = self::automatic_checkpoint_gate( $checkpoint );
		if ( true !== $gate['checkpoint_schedulable']
			|| ! is_array( $checkpoint )
			|| ( $checkpoint['target_identity'] ?? null ) !== $target )
			return new WP_Error( 'mad4b_automation_checkpoint_disposition_raced', 'A terminal, manual or foreign checkpoint cannot be overwritten by Cron.' );
		return $checkpoint;
	}

	public static function resume_safe_phases() {
		$checkpoint = get_option( self::CHECKPOINT_OPTION, array() );
		$checkpoint_prestate = $checkpoint;
		// A previously scheduled event is not execution authority. Use
		// the same read-only state gate shown to the operator, then obtain
		// a separate exact, live SLO ticket before any automatic mutation.
		$checkpoint_gate = self::automatic_checkpoint_gate( $checkpoint );
		if ( true !== $checkpoint_gate['checkpoint_schedulable'] ) return;
		if ( 'staging' !== ( class_exists( 'MAD4B_SCP_Environment' ) ? MAD4B_SCP_Environment::effective() : ( function_exists( 'wp_get_environment_type' ) ? sanitize_key( (string) wp_get_environment_type() ) : '' ) ) ) return;
		$not_before = self::maintenance_not_before();
		if ( $not_before > time() ) {
			self::schedule_resume( $not_before );
			return;
		}
		$target = isset( $checkpoint['target_identity'] ) && is_array( $checkpoint['target_identity'] ) ? $checkpoint['target_identity'] : array();
		if ( ! self::automatic_identity_safe( $target ) ) return;
		$current = self::current_identity();
		if ( ! self::identity_matches( $target, $current ) ) {
			$checkpoint['state'] = 'waiting_for_exact_runtime_restart';
			$checkpoint['current_identity'] = $current;
			$checkpoint['updated_at'] = gmdate( 'c' );
			self::automatic_checkpoint_cas( $checkpoint_prestate, $checkpoint );
			return;
		}
		// G8 admission is an independent, non-authorizing boundary around the existing Cron worker.
		// Explicit governed/manual apply remains separate from this automatic ticket.
		// A partial update, stale autoloader or incomplete bootstrap must never
		// downgrade an automatic Cron invocation into the explicit/manual lane.
		if ( ! class_exists( 'MAD4B_SCP_Automation_SLO', false )
			|| ! method_exists( 'MAD4B_SCP_Automation_SLO', 'reserve' )
			|| ! method_exists( 'MAD4B_SCP_Automation_SLO', 'ticket_allowed' )
			|| ! method_exists( 'MAD4B_SCP_Automation_SLO', 'finish_existing' ) ) {
			$checkpoint['state'] = 'pending_manual_resume';
			$checkpoint['resume_blocker'] = 'mad4b_automation_guard_missing';
			$checkpoint['automatic_retry_allowed'] = false;
			$checkpoint['updated_at'] = gmdate( 'c' );
			self::automatic_checkpoint_cas( $checkpoint_prestate, $checkpoint );
			return;
		}
		$generation = hash( 'sha256', serialize( array( $target, $current ) ) );
		try {
			$ticket = MAD4B_SCP_Automation_SLO::reserve( 'runtime-convergence', 'safe-phases', $generation );
		} catch ( Throwable $error ) {
			// The admission implementation may itself be broken during a
			// partial update. Keep all automatic writes parked, without
			// exposing exception detail or falling through as manual.
			$ticket = new WP_Error( 'mad4b_automation_admission_exception', 'Automatic safety admission failed unexpectedly.' );
		}
		if ( is_wp_error( $ticket ) || ! is_array( $ticket ) ) {
			$checkpoint['state'] = 'pending_manual_resume';
			$checkpoint['resume_blocker'] = is_wp_error( $ticket ) ? $ticket->get_error_code() : 'mad4b_automation_ticket_invalid';
			$checkpoint['automatic_retry_allowed'] = false;
			$checkpoint['updated_at'] = gmdate( 'c' );
			self::automatic_checkpoint_cas( $checkpoint_prestate, $checkpoint );
			return;
		}
		try {
			$result = self::run_safe_phases( 'post_update_cron', array(), $ticket );
		} catch ( Throwable $error ) {
			$result = new WP_Error( 'mad4b_automation_worker_exception', 'Automatic maintenance failed unexpectedly; governed reconciliation may be required.' );
		}
		if ( ! is_wp_error( $result ) && ! is_array( $result ) )
			$result = new WP_Error( 'mad4b_automation_worker_result_invalid', 'Automatic maintenance returned an invalid outcome.' );
		try {
			$finished = MAD4B_SCP_Automation_SLO::finish_existing( $ticket, $result );
		} catch ( Throwable $error ) {
			$finished = new WP_Error( 'mad4b_automation_outcome_persist_exception', 'Automatic maintenance outcome persistence requires reconciliation.' );
		}
		if ( is_array( $ticket ) ) {
			if ( is_wp_error( $finished ) || true !== $finished ) {
				$checkpoint = self::automatic_outcome_prestate( $target );
				if ( is_wp_error( $checkpoint ) ) return;
				$prestate = $checkpoint;
				$checkpoint['state'] = 'pending_manual_resume';
				$checkpoint['resume_blocker'] = is_wp_error( $finished ) ? $finished->get_error_code() : 'mad4b_automation_outcome_persist_invalid';
				$checkpoint['automatic_retry_allowed'] = false;
				$checkpoint['updated_at'] = gmdate( 'c' );
				self::automatic_checkpoint_cas( $prestate, $checkpoint );
				return;
			}
		}
		if ( is_wp_error( $result ) ) {
			$checkpoint = self::automatic_outcome_prestate( $target );
			if ( is_wp_error( $checkpoint ) ) return;
			$prestate = $checkpoint;
			$error_code = sanitize_key( (string) $result->get_error_code() );
			$retry_count = isset( $checkpoint['transient_retry_count'] ) ? absint( $checkpoint['transient_retry_count'] ) : 0;
			$policy = self::worker_error_policy( $error_code );
			$decision = isset( $policy['decision'] ) ? (string) $policy['decision'] : 'REVIEW_REQUIRED';
			$checkpoint['last_error_code'] = $error_code;
			$checkpoint['auto_reconcile_decision'] = $decision;
			$checkpoint['auto_reconcile_policy_id'] = isset( $policy['policy_id'] ) ? sanitize_key( (string) $policy['policy_id'] ) : '';
			$checkpoint['auto_reconcile_policy_source'] = isset( $policy['policy_source'] ) ? sanitize_key( (string) $policy['policy_source'] ) : '';
			if ( 'DEFER' === $decision && $retry_count < self::MAX_TRANSIENT_RETRIES ) {
				$checkpoint['state'] = 'pending_safe_phases';
				$checkpoint['transient_retry_count'] = $retry_count + 1;
				$checkpoint['retry_policy'] = 'automatic_bounded_retry';
				$checkpoint['automatic_retry_allowed'] = true;
				$checkpoint['updated_at'] = gmdate( 'c' );
				if ( true === self::automatic_checkpoint_cas( $prestate, $checkpoint ) ) self::schedule_resume();
				return;
			}
			$checkpoint['state'] = 'blocked';
			$checkpoint['retry_policy'] = 'explicit_resume_required';
			$checkpoint['automatic_retry_allowed'] = false;
			$checkpoint['auto_reconcile_terminal_reason'] = 'DEFER' === $decision ? 'bounded_defer_exhausted' : ( 'HARD_BLOCK' === $decision ? 'hard_block_repair_required' : 'explicit_review_required' );
			$checkpoint['updated_at'] = gmdate( 'c' );
			self::automatic_checkpoint_cas( $prestate, $checkpoint );
		}
	}

	private static function guard_automatic_ticket( $ticket, $skills_capability = '' ) {
		if ( null === $ticket ) return true; // governed explicit/manual path remains unchanged.
		if ( ! is_array( $ticket ) || ! class_exists( 'MAD4B_SCP_Automation_SLO', false ) )
			return new WP_Error( 'mad4b_automation_guard_missing', 'Automatic safety admission cannot be verified.' );
		$allowed = self::guard_automatic_scope( $ticket, $skills_capability );
		if ( is_wp_error( $allowed ) ) return $allowed;
		$checkpoint = get_option( self::CHECKPOINT_OPTION, array() );
		$target = is_array( $checkpoint ) && is_array( $checkpoint['target_identity'] ?? null )
			? $checkpoint['target_identity'] : array();
		if ( ! self::automatic_identity_safe( $target ) )
			return new WP_Error( 'mad4b_automation_target_identity_invalid', 'Automatic checkpoint is not an exact bounded runtime identity.' );
		$current = self::current_identity();
		if ( ! self::identity_matches( $target, $current ) )
			return new WP_Error( 'mad4b_automation_target_identity_drift', 'Automatic worker target is no longer the exact current runtime.' );
		$generation = hash( 'sha256', serialize( array( $target, $current ) ) );
		if ( ! is_string( $ticket['generation'] ?? null ) || ! hash_equals( $generation, $ticket['generation'] ) )
			return new WP_Error( 'mad4b_automation_checkpoint_generation_drift', 'Automatic worker checkpoint changed after admission.' );
		// Re-read the checkpoint on every mutation boundary, not just at the
		// Cron entrypoint. A concurrent owner/worker pause must revoke this
		// ticket even if the package target hash is unchanged.
		$gate = self::automatic_checkpoint_gate( $checkpoint );
		if ( true !== $gate['checkpoint_schedulable'] ) {
			// The final safe-phase checkpoint is terminal BEFORE late local
			// version markers are written. Only the exact ticket that wrote
			// this completed checkpoint can finish its own metadata slice.
			$completion_owner = is_array( $checkpoint ) && 'completed' === ( $checkpoint['state'] ?? '' )
				&& is_string( $ticket['token'] ?? null )
				&& is_string( $checkpoint['g8_completion_ticket_sha256'] ?? null )
				&& hash_equals( hash( 'sha256', $ticket['token'] ), $checkpoint['g8_completion_ticket_sha256'] )
				&& is_string( $checkpoint['g8_completion_generation'] ?? null )
				&& hash_equals( $ticket['generation'], $checkpoint['g8_completion_generation'] );
			if ( ! $completion_owner )
				return new WP_Error( 'mad4b_automation_checkpoint_not_schedulable', 'Current checkpoint is paused, terminal or reserved for manual reconciliation.' );
		}
		// Checkpoint filters and disk readback can run after the first switch
		// check. A pause during either read must still stop the next effect.
		return self::guard_automatic_scope( $ticket, $skills_capability );
	}

	private static function guard_automatic_scope( array $ticket, $skills_capability ) {
		try {
			$allowed = MAD4B_SCP_Automation_SLO::ticket_allowed( $ticket );
		} catch ( Throwable $error ) {
			return new WP_Error( 'mad4b_automation_ticket_verification_exception', 'Automatic ticket verification failed unexpectedly.' );
		}
		if ( is_wp_error( $allowed ) ) return $allowed;
		if ( true !== $allowed )
			return new WP_Error( 'mad4b_automation_ticket_denied', 'Automatic ticket verifier did not explicitly permit the mutation.' );
		if ( '' !== $skills_capability ) {
			if ( ! method_exists( 'MAD4B_SCP_Automation_SLO', 'additional_scope_allowed' ) )
				return new WP_Error( 'mad4b_automation_scope_guard_missing', 'Managed Skills scope cannot be checked.' );
			try {
				$scope = MAD4B_SCP_Automation_SLO::additional_scope_allowed( $ticket, 'managed-skills', $skills_capability );
			} catch ( Throwable $error ) {
				return new WP_Error( 'mad4b_automation_scope_verification_exception', 'Automatic phase scope verification failed.' );
			}
			if ( is_wp_error( $scope ) ) return $scope;
			if ( true !== $scope ) return new WP_Error( 'mad4b_automation_scope_denied', 'Automatic phase scope was not explicitly permitted.' );
		}
		return true;
	}

	/** Classify the actual lifecycle return, never the preflight intention. */
	private static function continuation_slice_outcome( $result ) {
		if ( ! is_array( $result ) ) return 'INVALID';
		$state = $result['state'] ?? '';
		if ( 'completed' === $state ) {
			return 'ZERO_DELTA_CONTINUATION' === ( $result['classification'] ?? '' )
				&& 0 === ( $result['grant_changes'] ?? null )
				&& false === ( $result['production_mutation'] ?? null )
				&& false === ( $result['breakglass'] ?? null )
				&& true === ( $result['candidate_binding']['match'] ?? null )
				? 'COMPLETED' : 'INVALID';
		}
		if ( 'blocked' === $state ) return 'HARD_BLOCK';
		if ( 'owner_gate' === $state ) return 'REVIEW_REQUIRED';
		return 'INVALID';
	}

	/**
	 * A verified zero-delta continuation already proves the current package,
	 * unchanged write and transport authority, and atomic permit consumption.
	 * No second grant recovery is needed in that maintenance slice.
	 */
	private static function completed_continuation_recovery_receipt( $result ) {
		if ( 'COMPLETED' !== self::continuation_slice_outcome( $result ) ) return null;
		return array(
			'contract' => MAD4B_SCP_Post_Update_Approved_Grant_Recovery::CONTRACT,
			'state' => 'NO_OP',
			'reason' => 'verified_zero_delta_continuation_completed',
			'mutation_performed' => false,
			'production_allowed' => false,
			'result' => array( 'candidate_rebound' => false ),
		);
	}

	/** The same live evidence and current persisted certificate need no renewal. */
	private static function skill_certification_current( array $live, array $persisted ) {
		return true === ( $live['ready'] ?? null )
			&& 'read_only_live_inspection' === ( $live['persistence'] ?? null )
			&& true === ( $persisted['ready'] ?? null )
			&& true === ( $persisted['build_identity_current'] ?? null )
			&& is_string( $live['evidence_digest'] ?? null )
			&& 1 === preg_match( '/^[a-f0-9]{64}$/D', $live['evidence_digest'] )
			&& is_string( $persisted['evidence_digest'] ?? null )
			&& hash_equals( $live['evidence_digest'], $persisted['evidence_digest'] );
	}

	/** MCP recovery already owns OAuth store convergence under the shared
	 * lease. Only the independent OAuth lane calls the store directly. */
	private static function converge_transport_phases( $lock, $automatic_ticket ) {
		$changed = array();
		if ( class_exists( 'MAD4B_SCP_MCP_Runtime_Recovery', false )
			&& class_exists( 'MAD4B_SCP_Site_Profile', false )
			&& MAD4B_SCP_Site_Profile::nonproduction_governed( 'managed_runtime' ) ) {
			$automatic_gate = self::guard_automatic_ticket( $automatic_ticket );
			if ( is_wp_error( $automatic_gate ) ) return $automatic_gate;
			$recovery = MAD4B_SCP_MCP_Runtime_Recovery::run( $lock );
			if ( is_wp_error( $recovery ) ) return $recovery;
			if ( ! empty( $recovery['local_oauth_store']['changed'] ) ) $changed[] = 'local_oauth_store';
			$changed[] = 'mcp_runtime_bootstrap';
		} elseif ( class_exists( 'MAD4B_SCP_Local_OAuth_Server', false )
			&& method_exists( 'MAD4B_SCP_Local_OAuth_Server', 'converge_store_for_lifecycle' ) ) {
			$automatic_gate = self::guard_automatic_ticket( $automatic_ticket );
			if ( is_wp_error( $automatic_gate ) ) return $automatic_gate;
			$oauth_store = MAD4B_SCP_Local_OAuth_Server::converge_store_for_lifecycle();
			if ( is_wp_error( $oauth_store ) ) return $oauth_store;
			if ( is_array( $oauth_store ) && ! empty( $oauth_store['changed'] ) ) $changed[] = 'local_oauth_store';
		}
		return $changed;
	}

	private static function run_safe_phases( $source, array $plan, $automatic_ticket = null ) {
		$lock = self::acquire_lock();
		if ( is_wp_error( $lock ) ) return $lock;
		$existing_checkpoint = get_option( self::CHECKPOINT_OPTION, array() );
		$changed = is_array( $existing_checkpoint ) && isset( $existing_checkpoint['changed_safe_phases'] ) && is_array( $existing_checkpoint['changed_safe_phases'] )
			? array_values( array_unique( array_map( 'sanitize_key', $existing_checkpoint['changed_safe_phases'] ) ) )
			: array();
		$initial_changed = $changed;
		$schema_changed_this_slice = false;
		try {
			$lease_refresh = self::refresh_lock( $lock );
			if ( is_wp_error( $lease_refresh ) ) return $lease_refresh;
			$automatic_gate = self::guard_automatic_ticket( $automatic_ticket );
			if ( is_wp_error( $automatic_gate ) ) return $automatic_gate;
			$schema = class_exists( 'MAD4B_SCP_Schema' ) ? MAD4B_SCP_Schema::status( true ) : array();
			if ( empty( $schema['ready'] ) ) {
				$lease_refresh = self::refresh_lock( $lock );
				if ( is_wp_error( $lease_refresh ) ) return $lease_refresh;
				$automatic_gate = self::guard_automatic_ticket( $automatic_ticket );
				if ( is_wp_error( $automatic_gate ) ) return $automatic_gate;
				$result = MAD4B_SCP_Schema::install_or_upgrade();
				if ( is_wp_error( $result ) ) return $result;
				$schema = MAD4B_SCP_Schema::status( true );
				if ( empty( $schema['ready'] ) ) return new WP_Error( 'mad4b_runtime_convergence_schema_readback_failed', 'Schema convergence completed without a ready physical readback.' );
				$schema_changed_this_slice = true;
				$changed[] = 'schema';
				$changed = array_values( array_unique( $changed ) );
			}
			if ( class_exists( 'MAD4B_SCP_Schema_Lifecycle' ) && method_exists( 'MAD4B_SCP_Schema_Lifecycle', 'mark_current_package_applied' ) ) {
				$automatic_gate = self::guard_automatic_ticket( $automatic_ticket );
				if ( is_wp_error( $automatic_gate ) ) return $automatic_gate;
				if ( true !== MAD4B_SCP_Schema_Lifecycle::mark_current_package_applied( 'runtime_convergence' ) )
					return new WP_Error( 'mad4b_schema_lifecycle_completion_readback_failed', 'Schema lifecycle completion is not durably verified.' );
			}
			$transport_changes = self::converge_transport_phases( $lock, $automatic_ticket );
			if ( is_wp_error( $transport_changes ) ) return $transport_changes;
			$changed = array_values( array_unique( array_merge( $changed, $transport_changes ) ) );
			$profile = class_exists( 'MAD4B_SCP_Site_Profile' ) ? MAD4B_SCP_Site_Profile::status() : array();
			$skills_pending = false;
			$skills_persisted = array();
			if ( ! empty( $profile['skills_enabled'] ) && class_exists( 'MAD4B_SCP_Skill_Runtime_Certification' ) ) {
				$skills = MAD4B_SCP_Skill_Runtime_Certification::current_status();
				$skills_pending = empty( $skills['ready'] );
				$repair_required = true === ( $skills['repair_guidance']['skills_reconcile_required'] ?? null );
				if ( $skills_pending && ! $repair_required ) {
					// No evidence of file drift: preserve the actual certification
					// blocker instead of repeatedly reinstalling healthy Skills.
					return new WP_Error( 'mad4b_runtime_convergence_skills_readback_failed', 'Skill certification is incomplete; managed Skill file repair is not indicated.', array(
						'blockers' => isset( $skills['blockers'] ) ? $skills['blockers'] : array(),
					) );
				}
				if ( $schema_changed_this_slice && 'post_update_cron' === sanitize_key( (string) $source ) && $repair_required ) {
					return self::yield_safe_phases( $source, $changed, 'managed_skills', $automatic_ticket );
				}
				if ( $repair_required ) {
					$automatic_gate = self::guard_automatic_ticket( $automatic_ticket, 'reconcile' );
					if ( is_wp_error( $automatic_gate ) ) return $automatic_gate;
					if ( class_exists( 'MAD4B_SCP_Adapter_Registry' ) ) MAD4B_SCP_Adapter_Registry::instance()->register_defaults();
					$automatic_gate = self::guard_automatic_ticket( $automatic_ticket, 'reconcile' );
					if ( is_wp_error( $automatic_gate ) ) return $automatic_gate;
					$seed = MAD4B_SCP_Skill_Seeder::reconcile();
					if ( is_wp_error( $seed ) ) return $seed;
					$automatic_gate = self::guard_automatic_ticket( $automatic_ticket, 'reconcile' );
					if ( is_wp_error( $automatic_gate ) ) return $automatic_gate;
					$provider = MAD4B_SCP_Skill_Provider_Discovery::reconcile();
					if ( is_wp_error( $provider ) ) return $provider;
					$skills = MAD4B_SCP_Skill_Runtime_Certification::current_status();
					if ( empty( $skills['ready'] ) ) return new WP_Error( 'mad4b_runtime_convergence_skills_readback_failed', 'Managed Skill convergence did not reach ready readback.', array( 'blockers' => isset( $skills['blockers'] ) ? $skills['blockers'] : array() ) );
					$changed[] = 'managed_skills';
					$changed = array_values( array_unique( $changed ) );
				}

				// Reuse the live inspection already performed in this slice.
				// Only missing, stale or changed evidence needs certification work.
				$skills_persisted = MAD4B_SCP_Skill_Runtime_Certification::persisted_status();
				$certification_changed = ! self::skill_certification_current( $skills, $skills_persisted );
				if ( $certification_changed ) {
					$automatic_gate = self::guard_automatic_ticket( $automatic_ticket, 'certify' );
					if ( is_wp_error( $automatic_gate ) ) return $automatic_gate;
					$observed = MAD4B_SCP_Skill_Runtime_Certification::observe( true );
					if ( ! is_array( $observed ) || empty( $observed['ready'] ) ) {
						return new WP_Error( 'mad4b_runtime_convergence_skills_persist_failed', 'Managed Skills are live-ready but current-build certification could not be persisted.' );
					}
					$skills_persisted = MAD4B_SCP_Skill_Runtime_Certification::persisted_status();
					if ( ! is_string( $observed['evidence_digest'] ?? null )
						|| ! is_string( $skills_persisted['evidence_digest'] ?? null )
						|| ! hash_equals( $observed['evidence_digest'], $skills_persisted['evidence_digest'] ) )
						return new WP_Error( 'mad4b_runtime_convergence_skills_persist_failed', 'Skill certification evidence readback does not match the recorded observation.' );
				}
				if ( empty( $skills_persisted['ready'] ) || empty( $skills_persisted['build_identity_current'] ) ) {
					return new WP_Error( 'mad4b_runtime_convergence_skills_persisted_identity_stale', 'Managed Skills persisted certification is not bound to the exact current build.', array(
						'stale_reasons' => isset( $skills_persisted['stale_reasons'] ) ? $skills_persisted['stale_reasons'] : array(),
					) );
				}
				$continuation_status = class_exists( 'MAD4B_SCP_Post_Update_Continuation' ) ? MAD4B_SCP_Post_Update_Continuation::status() : array();
				$continuation_target = isset( $continuation_status['target_identity'] ) && is_array( $continuation_status['target_identity'] ) ? $continuation_status['target_identity'] : array();
				if ( ! empty( $continuation_status['active'] ) && ! empty( $continuation_target ) ) {
					foreach ( array( 'source_commit_sha', 'build_fingerprint', 'package_manifest_digest', 'artifact_identity' ) as $field ) {
						if ( empty( $skills_persisted[ $field ] ) || empty( $continuation_target[ $field ] ) || ! hash_equals( (string) $continuation_target[ $field ], (string) $skills_persisted[ $field ] ) ) {
							return new WP_Error( 'mad4b_runtime_convergence_skills_target_identity_mismatch', 'Persisted Skill certification does not match the continuation target.', array( 'field' => $field ) );
						}
					}
				}
				if ( $certification_changed ) {
					$changed[] = 'managed_skills_certification';
					$changed = array_values( array_unique( $changed ) );
				}
			}

			$continuation_result = array();
			$continuation_status = class_exists( 'MAD4B_SCP_Post_Update_Continuation' ) ? MAD4B_SCP_Post_Update_Continuation::status() : array();
			$observed_continuation = array();
			$auto_reconciliation = array(
				'contract' => 'mad4b.auto-reconciliation-decision.v1',
				'scenario_id' => 'unclassified',
				'disposition' => 'NO_OP',
				'authority_delta' => 'zero_required',
				'mutation_class' => 'candidate_binding_only',
				'production_allowed' => false,
				'breakglass_allowed' => false,
				'read_only' => true,
				'mutation_performed' => false,
			);
			$binding = class_exists( 'MAD4B_SCP_Staging_Write_Authority' ) ? MAD4B_SCP_Staging_Write_Authority::candidate_binding_status() : array();
			$drift_reasons = is_array( $existing_checkpoint ) && isset( $existing_checkpoint['drift_reasons'] ) && is_array( $existing_checkpoint['drift_reasons'] )
				? $existing_checkpoint['drift_reasons']
				: array();
			$reconciliation_context = self::reconciliation_context( $binding, $continuation_status, is_array( $existing_checkpoint ) ? $existing_checkpoint : array(), $drift_reasons );
			if ( ! empty( $binding['stored_bound'] ) && empty( $binding['match'] ) && empty( $continuation_status['active'] )
				&& ! in_array( $continuation_status['state'] ?? '', array( 'blocked', 'owner_gate', 'executing' ), true )
				&& class_exists( 'MAD4B_SCP_Self_Update' ) && method_exists( 'MAD4B_SCP_Self_Update', 'observed_release_target' )
				&& method_exists( 'MAD4B_SCP_Post_Update_Continuation', 'prepare_observed_update' )
				&& method_exists( 'MAD4B_SCP_Post_Update_Continuation', 'observed_reconciliation_preflight' ) ) {
				$trusted_target = MAD4B_SCP_Self_Update::observed_release_target();
				if ( is_wp_error( $trusted_target ) ) {
					$preflight = self::observed_release_error_policy( $trusted_target );
					$observed_continuation = $trusted_target;
				} else {
					$preflight = MAD4B_SCP_Post_Update_Continuation::observed_reconciliation_preflight( $trusted_target );
				}
				$auto_reconciliation = self::reconciliation_decision( $reconciliation_context, is_array( $preflight ) ? $preflight : array() );
				if ( 'AUTO_REBIND' === ( $auto_reconciliation['disposition'] ?? '' ) && ! is_wp_error( $trusted_target ) ) {
					$automatic_gate = self::guard_automatic_ticket( $automatic_ticket );
					if ( is_wp_error( $automatic_gate ) ) return $automatic_gate;
					$observed_continuation = MAD4B_SCP_Post_Update_Continuation::prepare_observed_update( $trusted_target, $lock );
					// Preflight is not a successful claim. Route an actual claim
					// failure through the existing bounded worker error policy.
					if ( is_wp_error( $observed_continuation ) ) return $observed_continuation;
					if ( ! is_array( $observed_continuation ) ) return new WP_Error( 'mad4b_runtime_continuation_claim_result_invalid', 'Observed continuation claim returned an invalid outcome.' );
					$continuation_status = MAD4B_SCP_Post_Update_Continuation::status();
				}
			} else {
				$auto_reconciliation = self::reconciliation_decision(
					$reconciliation_context,
					array(
						'disposition' => ! empty( $continuation_status['active'] ) ? 'DEFER' : 'NO_OP',
						'reasons' => ! empty( $continuation_status['active'] ) ? array( 'continuation_already_active' ) : array(),
						'retryable' => false,
						'retry_after_seconds' => 0,
					)
				);
			}
			if ( ! empty( $continuation_status['active'] ) && in_array( isset( $continuation_status['state'] ) ? (string) $continuation_status['state'] : '', array( 'exact_readback_verified', 'pending_convergence' ), true ) ) {
				$automatic_gate = self::guard_automatic_ticket( $automatic_ticket );
				if ( is_wp_error( $automatic_gate ) ) return $automatic_gate;
				$continuation_result = MAD4B_SCP_Post_Update_Continuation::evaluate_and_rebind( $lock );
				if ( is_wp_error( $continuation_result ) ) return $continuation_result;
				$outcome = self::continuation_slice_outcome( $continuation_result );
				if ( 'INVALID' === $outcome ) return new WP_Error( 'mad4b_runtime_continuation_slice_result_invalid', 'Continuation returned an unrecognized outcome.' );
				if ( 'COMPLETED' === $outcome ) {
					$changed[] = 'post_update_continuation';
					$changed = array_values( array_unique( $changed ) );
				} else {
					// Terminal review/block is a real outcome, not a successful
					// repair. Preserve the decision without counting an effect.
					$auto_reconciliation['disposition'] = $outcome;
					$auto_reconciliation['retryable'] = false;
					$auto_reconciliation['retry_after_seconds'] = 0;
					$auto_reconciliation['reasons'] = array_values( array_unique( array_merge(
						(array) ( $auto_reconciliation['reasons'] ?? array() ),
						array( 'continuation_terminal_' . sanitize_key( (string) $continuation_result['state'] ) )
					) ) );
				}
			}
			// Recover only grants proven by a sealed pre-update baseline. The
			// worker never creates OAuth authority for Cron; it defers when the
			// current request lacks verified permission and step-up.
			$automatic_gate = self::guard_automatic_ticket( $automatic_ticket );
			if ( is_wp_error( $automatic_gate ) ) return $automatic_gate;
			require_once __DIR__ . '/class-mad4b-scp-post-update-approved-grant-recovery.php';
			$approved_grant_recovery = self::completed_continuation_recovery_receipt( $continuation_result );
			if ( null === $approved_grant_recovery ) {
				$approved_grant_recovery = MAD4B_SCP_Post_Update_Approved_Grant_Recovery::attempt();
			}
			if ( 'COMPLETED' === ( $approved_grant_recovery['state'] ?? '' ) ) {
				$changed[] = 'approved_grant_recovery';
				$changed = array_values( array_unique( $changed ) );
			}
			$automatic_gate = self::guard_automatic_ticket( $automatic_ticket );
			if ( is_wp_error( $automatic_gate ) ) return $automatic_gate;
			$baseline = class_exists( 'MAD4B_SCP_Post_Update_Continuation' ) && method_exists( 'MAD4B_SCP_Post_Update_Continuation', 'capture_ready_baseline' ) ? MAD4B_SCP_Post_Update_Continuation::capture_ready_baseline( $lock ) : array();

			$lease_refresh = self::refresh_lock( $lock );
			if ( is_wp_error( $lease_refresh ) ) return $lease_refresh;
			$status = self::status();
			$final_continuation = class_exists( 'MAD4B_SCP_Post_Update_Continuation' ) ? MAD4B_SCP_Post_Update_Continuation::status() : array();
			$continuation_state = isset( $final_continuation['state'] ) ? sanitize_key( (string) $final_continuation['state'] ) : '';
			$checkpoint_state = empty( $status['required_blockers'] ) ? 'completed' : 'awaiting_gated_phases';
			if ( 'blocked' === $continuation_state ) $checkpoint_state = 'authority_blocked';

			$auto_retry_scheduled = false;
			$retry_count = is_array( $existing_checkpoint ) && isset( $existing_checkpoint['transient_retry_count'] )
				? absint( $existing_checkpoint['transient_retry_count'] )
				: 0;
			$retry_after_seconds = 0;
			if ( 'DEFER' === ( $auto_reconciliation['disposition'] ?? '' )
				&& ! empty( $auto_reconciliation['retryable'] )
				&& empty( $continuation_result ) ) {
				if ( $retry_count < self::MAX_TRANSIENT_RETRIES ) {
					++$retry_count;
					$retry_after_seconds = max(
						5,
						min(
							300,
							max( absint( $auto_reconciliation['retry_after_seconds'] ?? 15 ), 5 * ( 1 << min( 5, $retry_count - 1 ) ) )
						)
					);
					$checkpoint_state = 'pending_safe_phases';
					$auto_reconciliation['retry_attempt'] = $retry_count;
					$auto_reconciliation['retry_after_seconds'] = $retry_after_seconds;
					$auto_reconciliation['retry_policy'] = 'automatic_bounded_reconciliation_retry';
				} else {
					$auto_reconciliation['disposition'] = 'REVIEW_REQUIRED';
					$auto_reconciliation['retryable'] = false;
					$auto_reconciliation['retry_exhausted'] = true;
					$auto_reconciliation['retry_policy'] = 'explicit_review_after_retry_exhaustion';
					$auto_reconciliation['reasons'][] = 'bounded_retry_exhausted';
					$auto_reconciliation['reasons'] = array_values( array_unique( array_map( 'sanitize_key', $auto_reconciliation['reasons'] ) ) );
				}
			}
			$auto_reconciliation = self::finalize_reconciliation_worklist( $auto_reconciliation );
			$prior_source = is_array( $existing_checkpoint ) && isset( $existing_checkpoint['source'] ) ? sanitize_key( (string) $existing_checkpoint['source'] ) : '';
			$checkpoint_source = 'self_update' === $prior_source ? 'self_update' : sanitize_key( (string) $source );
			$checkpoint = array(
				'contract' => self::CONTRACT,
				'state' => $checkpoint_state,
				'source' => $checkpoint_source,
				'last_execution_source' => sanitize_key( (string) $source ),
				'current_identity' => self::current_identity(),
				// Preserve the exact Cron admission target through late checkpoint
				// and version writes; otherwise the last ticket fence would lose
				// the reference needed to reject a mid-slice runtime change.
				'target_identity' => is_array( $existing_checkpoint['target_identity'] ?? null ) ? $existing_checkpoint['target_identity'] : array(),
				'g8_completion_ticket_sha256' => null !== $automatic_ticket && is_string( $automatic_ticket['token'] ?? null )
					? hash( 'sha256', $automatic_ticket['token'] ) : '',
				'g8_completion_generation' => null !== $automatic_ticket && is_string( $automatic_ticket['generation'] ?? null )
					? $automatic_ticket['generation'] : '',
				'changed_safe_phases' => $changed,
				'required_blockers' => isset( $status['required_blockers'] ) ? $status['required_blockers'] : array(),
				'continuation' => $final_continuation,
				'observed_continuation' => is_wp_error( $observed_continuation ) ? array( 'state' => 'EXTERNAL_ACTION_REQUIRED', 'error_code' => $observed_continuation->get_error_code() ) : $observed_continuation,
				'auto_reconciliation' => $auto_reconciliation,
				'approved_grant_recovery' => $approved_grant_recovery,
				'authority_baseline' => is_wp_error( $baseline ) ? array( 'state' => 'NOT_OBSERVED', 'error_code' => $baseline->get_error_code() ) : $baseline,
				'updated_at' => gmdate( 'c' ),
				'production_mutation' => false,
				'candidate_binding_mutation' => is_array( $continuation_result ) && 'completed' === ( isset( $continuation_result['state'] ) ? (string) $continuation_result['state'] : '' ),
				'provider_write_certification' => false,
				'transient_retry_count' => $retry_count,
				'automatic_retry_allowed' => 'pending_safe_phases' === $checkpoint_state && ! empty( $auto_reconciliation['retryable'] ),
				'retry_policy' => isset( $auto_reconciliation['retry_policy'] ) ? (string) $auto_reconciliation['retry_policy'] : 'none',
				'retry_after_seconds' => $retry_after_seconds,
			);
			// Only changes attributable to THIS Cron slice can count toward the
			// repaired-workload numerator. Prior slices remain in the total diff
			// but may not be falsely attributed to the current ticket.
			$checkpoint['g8_current_slice_changed_safe_phases'] = array_values( array_diff( $changed, $initial_changed ) );
			if ( null !== $automatic_ticket && 'completed' === $checkpoint_state
				&& ! empty( $checkpoint['g8_current_slice_changed_safe_phases'] ) ) {
				$automatic_gate = self::guard_automatic_ticket( $automatic_ticket );
				if ( is_wp_error( $automatic_gate ) ) return $automatic_gate;
				$local_receipt = MAD4B_SCP_Automation_SLO::local_causal_receipt( $automatic_ticket, $checkpoint );
				if ( is_wp_error( $local_receipt ) ) return $local_receipt;
				$checkpoint['g8_local_causal_receipt'] = $local_receipt;
			}
			$automatic_gate = self::guard_automatic_ticket( $automatic_ticket );
			if ( is_wp_error( $automatic_gate ) ) return $automatic_gate;
			if ( null !== $automatic_ticket ) {
				$commit = self::automatic_checkpoint_cas( $existing_checkpoint, $checkpoint );
				if ( is_wp_error( $commit ) ) return $commit;
			} else update_option( self::CHECKPOINT_OPTION, $checkpoint, false );
			if ( 'pending_safe_phases' === $checkpoint_state && $retry_after_seconds > 0 ) {
				$automatic_gate = self::guard_automatic_ticket( $automatic_ticket );
				if ( is_wp_error( $automatic_gate ) ) return $automatic_gate;
				$auto_retry_scheduled = self::schedule_resume( time() + $retry_after_seconds );
				$previous_checkpoint = $checkpoint;
				$checkpoint['auto_retry_scheduled'] = (bool) $auto_retry_scheduled;
				if ( null !== $automatic_ticket ) {
					$commit = self::automatic_checkpoint_cas( $previous_checkpoint, $checkpoint );
					if ( is_wp_error( $commit ) ) return $commit;
				} else update_option( self::CHECKPOINT_OPTION, $checkpoint, false );
			}
			$automatic_gate = self::guard_automatic_ticket( $automatic_ticket );
			if ( is_wp_error( $automatic_gate ) ) return $automatic_gate;
			if ( defined( 'MAD4B_SCP_VERSION' ) ) update_option( 'mad4b_scp_version', (string) MAD4B_SCP_VERSION, false );
			if ( defined( 'MAD4B_SCP_BOOT_PROVENANCE_SHA256' ) && 1 === preg_match( '/^[a-f0-9]{64}$/', strtolower( (string) MAD4B_SCP_BOOT_PROVENANCE_SHA256 ) ) ) {
				update_option( 'mad4b_scp_boot_provenance_sha256', strtolower( (string) MAD4B_SCP_BOOT_PROVENANCE_SHA256 ), false );
			}
			if ( class_exists( 'MAD4B_SCP_Audit' ) ) {
				MAD4B_SCP_Audit::record( self::APPLY_ABILITY, array(
					'source' => $source,
					'changed_safe_phases' => $changed,
					'plan_sha256' => isset( $plan['plan_sha256'] ) ? (string) $plan['plan_sha256'] : '',
					'production_mutation_performed' => false,
					'candidate_binding_mutation_performed' => ! empty( $checkpoint['candidate_binding_mutation'] ),
				), 'ok' );
			}
			return array(
				'contract' => 'mad4b.runtime-convergence-apply.v1',
				'state' => $checkpoint['state'],
				'changed_safe_phases' => $changed,
				'readback' => $status,
				'continuation' => $final_continuation,
				'continuation_result' => $continuation_result,
				'checkpoint' => $checkpoint,
			);
		} finally {
			self::release_lock( $lock );
		}
	}

	private static function yield_safe_phases( $source, array $changed, $next_phase, $automatic_ticket = null ) {
		$automatic_gate = self::guard_automatic_ticket( $automatic_ticket );
		if ( is_wp_error( $automatic_gate ) ) return $automatic_gate;
		$current = self::current_identity();
		$checkpoint = get_option( self::CHECKPOINT_OPTION, array() );
		if ( ! is_array( $checkpoint ) ) $checkpoint = array();
		$previous_checkpoint = $checkpoint;
		$checkpoint['contract'] = self::CONTRACT;
		$checkpoint['state'] = 'pending_safe_phases';
		$prior_source = isset( $checkpoint['source'] ) ? sanitize_key( (string) $checkpoint['source'] ) : '';
		$execution_source = sanitize_key( (string) $source );
		// Keep the lifecycle provenance stable across sliced post-update work.
		// Restart gating keys off source=self_update; replacing it with the Cron
		// execution source would reopen MCP between two still-pending safe phases.
		$checkpoint['source'] = 'self_update' === $prior_source ? 'self_update' : $execution_source;
		$checkpoint['last_execution_source'] = $execution_source;
		$checkpoint['target_identity'] = $current;
		$checkpoint['current_identity'] = $current;
		$checkpoint['changed_safe_phases'] = array_values( array_unique( array_map( 'sanitize_key', $changed ) ) );
		$checkpoint['next_safe_phase'] = sanitize_key( (string) $next_phase );
		$checkpoint['maintenance_sliced'] = true;
		$checkpoint['updated_at'] = gmdate( 'c' );
		$checkpoint['production_mutation'] = false;
		$automatic_gate = self::guard_automatic_ticket( $automatic_ticket );
		if ( is_wp_error( $automatic_gate ) ) return $automatic_gate;
		if ( null !== $automatic_ticket ) {
			$commit = self::automatic_checkpoint_cas( $previous_checkpoint, $checkpoint );
			if ( is_wp_error( $commit ) ) return $commit;
		} else update_option( self::CHECKPOINT_OPTION, $checkpoint, false );
		// A subsequent slice must acquire a fresh exact-bound ticket.
		// It is not permissible to carry this ticket into the next Cron run.
		$scheduled = self::schedule_resume( time() + 5 );
		return array(
			'contract' => 'mad4b.runtime-convergence-apply.v1',
			'state' => 'pending_safe_phases',
			'changed_safe_phases' => $checkpoint['changed_safe_phases'],
			'next_safe_phase' => $checkpoint['next_safe_phase'],
			'maintenance_sliced' => true,
			'scheduled' => (bool) $scheduled,
			'checkpoint' => $checkpoint,
		);
	}

	private static function acquire_lock() {
		if ( ! class_exists( 'MAD4B_SCP_Runtime_Maintenance_Lease' ) ) return new WP_Error( 'mad4b_runtime_convergence_lock_failed', 'Runtime maintenance lease coordinator is unavailable.' );
		$lease = MAD4B_SCP_Runtime_Maintenance_Lease::acquire( 'runtime_convergence' );
		if ( ! is_wp_error( $lease ) ) return $lease;
		$code = sanitize_key( (string) $lease->get_error_code() );
		if ( 'mad4b_runtime_maintenance_busy' === $code ) return new WP_Error( 'mad4b_runtime_convergence_busy', $lease->get_error_message(), $lease->get_error_data() );
		return new WP_Error( 'mad4b_runtime_convergence_lock_failed', $lease->get_error_message(), array( 'cause' => $code ) );
	}

	private static function refresh_lock( $token ) {
		return class_exists( 'MAD4B_SCP_Runtime_Maintenance_Lease' )
			? MAD4B_SCP_Runtime_Maintenance_Lease::refresh( $token, 'runtime_convergence' )
			: new WP_Error( 'mad4b_runtime_convergence_lock_failed', 'Runtime maintenance lease coordinator is unavailable.' );
	}

	private static function release_lock( $token ) {
		if ( class_exists( 'MAD4B_SCP_Runtime_Maintenance_Lease' ) ) MAD4B_SCP_Runtime_Maintenance_Lease::release( $token, 'runtime_convergence' );
	}

	private static function current_identity() {
		$identity = array( 'version' => defined( 'MAD4B_SCP_VERSION' ) ? (string) MAD4B_SCP_VERSION : '', 'source_commit_sha' => '', 'build_fingerprint' => '', 'package_manifest_digest' => '', 'artifact_identity' => '' );
		$path = defined( 'MAD4B_SCP_DIR' ) ? rtrim( (string) MAD4B_SCP_DIR, "/\\" ) . '/MAD4B-BUILD-PROVENANCE.json' : '';
		if ( '' !== $path && is_file( $path ) && is_readable( $path ) && ! is_link( $path ) ) {
			$raw = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			$row = is_string( $raw ) ? json_decode( $raw, true ) : null;
			if ( is_array( $row ) ) {
				if ( isset( $row['control_plane_version'] ) && '' !== trim( (string) $row['control_plane_version'] ) ) $identity['version'] = trim( (string) $row['control_plane_version'] );
				foreach ( array( 'source_commit_sha', 'build_fingerprint', 'package_manifest_digest' ) as $field ) if ( isset( $row[ $field ] ) ) $identity[ $field ] = strtolower( trim( (string) $row[ $field ] ) );
				if ( isset( $row['artifact_identity'] ) ) $identity['artifact_identity'] = trim( (string) $row['artifact_identity'] );
			}
		}
		return self::bounded_identity( $identity );
	}

	/** Reject executable or expansive checkpoint identity data before hashing. */
	private static function automatic_identity_safe( $identity ) {
		if ( ! is_array( $identity ) || 5 !== count( $identity ) ) return false;
		foreach ( array( 'version', 'source_commit_sha', 'build_fingerprint', 'package_manifest_digest', 'artifact_identity' ) as $field ) {
			if ( ! is_string( $identity[ $field ] ?? null ) ) return false;
		}
		return '' !== $identity['version'] && strlen( $identity['version'] ) <= 64
			&& 1 === preg_match( '/^[a-f0-9]{40}$/D', $identity['source_commit_sha'] )
			&& 1 === preg_match( '/^[a-f0-9]{64}$/D', $identity['build_fingerprint'] )
			&& 1 === preg_match( '/^[a-f0-9]{64}$/D', $identity['package_manifest_digest'] )
			&& strlen( $identity['artifact_identity'] ) <= 255;
	}

	private static function bounded_identity( array $identity ) {
		return array(
			'version' => isset( $identity['version'] ) ? substr( sanitize_text_field( (string) $identity['version'] ), 0, 64 ) : '',
			'source_commit_sha' => isset( $identity['source_commit_sha'] ) && preg_match( '/^[a-f0-9]{40}$/', strtolower( trim( (string) $identity['source_commit_sha'] ) ) ) ? strtolower( trim( (string) $identity['source_commit_sha'] ) ) : '',
			'build_fingerprint' => isset( $identity['build_fingerprint'] ) && preg_match( '/^[a-f0-9]{64}$/', strtolower( trim( (string) $identity['build_fingerprint'] ) ) ) ? strtolower( trim( (string) $identity['build_fingerprint'] ) ) : '',
			'package_manifest_digest' => isset( $identity['package_manifest_digest'] ) && preg_match( '/^[a-f0-9]{64}$/', strtolower( trim( (string) $identity['package_manifest_digest'] ) ) ) ? strtolower( trim( (string) $identity['package_manifest_digest'] ) ) : '',
			'artifact_identity' => isset( $identity['artifact_identity'] ) ? substr( sanitize_text_field( trim( (string) $identity['artifact_identity'] ) ), 0, 255 ) : '',
		);
	}

	private static function identity_matches( array $expected, array $actual ) {
		foreach ( array( 'source_commit_sha', 'build_fingerprint', 'package_manifest_digest' ) as $field ) {
			if ( empty( $expected[ $field ] ) || empty( $actual[ $field ] ) || ! hash_equals( (string) $expected[ $field ], (string) $actual[ $field ] ) ) return false;
		}
		if ( ! empty( $expected['artifact_identity'] ) ) {
			if ( empty( $actual['artifact_identity'] ) || ! hash_equals( (string) $expected['artifact_identity'], (string) $actual['artifact_identity'] ) ) return false;
		}
		return true;
	}

	private static function phase( $id, $state, $required, array $dependencies, $auto_safe, array $details = array() ) {
		return array(
			'id' => sanitize_key( (string) $id ),
			'state' => sanitize_key( (string) $state ),
			'required' => (bool) $required,
			'dependencies' => array_values( array_unique( array_filter( array_map( 'sanitize_key', $dependencies ) ) ) ),
			'auto_safe' => (bool) $auto_safe,
			'details' => $details,
		);
	}

	private static function normalize_phases( $phases ) {
		if ( ! is_array( $phases ) ) return array();
		$out = array();
		foreach ( array_slice( $phases, 0, 100, true ) as $key => $phase ) {
			$id = sanitize_key( is_array( $phase ) && ! empty( $phase['id'] ) ? (string) $phase['id'] : (string) $key );
			if ( '' === $id || ! is_array( $phase ) ) continue;
			$deps = isset( $phase['dependencies'] ) && is_array( $phase['dependencies'] ) ? $phase['dependencies'] : array();
			$out[ $id ] = self::phase(
				$id,
				isset( $phase['state'] ) ? (string) $phase['state'] : 'unknown',
				! empty( $phase['required'] ),
				$deps,
				! empty( $phase['auto_safe'] ),
				isset( $phase['details'] ) && is_array( $phase['details'] ) ? $phase['details'] : array()
			);
		}
		return $out;
	}

	private static function topological_order( array $phases ) {
		$order = array();
		$temporary = array();
		$permanent = array();
		$cycle = false;
		$invalid_dependency = false;
		$visit = function ( $id ) use ( &$visit, &$order, &$temporary, &$permanent, &$cycle, &$invalid_dependency, $phases ) {
			if ( isset( $permanent[ $id ] ) ) return;
			if ( ! isset( $phases[ $id ] ) ) { $invalid_dependency = true; return; }
			if ( isset( $temporary[ $id ] ) ) { $cycle = true; return; }
			$temporary[ $id ] = true;
			foreach ( $phases[ $id ]['dependencies'] as $dep ) $visit( $dep );
			unset( $temporary[ $id ] );
			$permanent[ $id ] = true;
			$order[] = $id;
		};
		foreach ( array_keys( $phases ) as $id ) $visit( $id );
		if ( $cycle ) return new WP_Error( 'mad4b_runtime_convergence_phase_cycle', 'Runtime convergence phase graph contains a dependency cycle.' );
		if ( $invalid_dependency ) return new WP_Error( 'mad4b_runtime_convergence_phase_dependency_missing', 'Runtime convergence phase graph references a missing dependency.' );
		return array_values( array_unique( $order ) );
	}

	private static function action( $phase, $action, $ability, $auto_safe, $human_gate, array $extra = array() ) {
		return array_merge( array(
			'phase' => sanitize_key( (string) $phase ),
			'action' => sanitize_key( (string) $action ),
			'ability' => (string) $ability,
			'auto_safe' => (bool) $auto_safe,
			'human_gate' => (bool) $human_gate,
		), $extra );
	}

	private static function bounded_performance( $performance ) {
		if ( ! is_array( $performance ) ) return array();
		$indexes = isset( $performance['indexes'] ) && is_array( $performance['indexes'] ) ? $performance['indexes'] : array();
		$missing = array();
		foreach ( $indexes as $key => $row ) {
			if ( ! is_array( $row ) || ! empty( $row['present'] ) ) continue;
			$missing[] = sanitize_key( (string) $key );
			if ( count( $missing ) >= 32 ) break;
		}
		$job = isset( $performance['maintenance_job'] ) && is_array( $performance['maintenance_job'] ) ? $performance['maintenance_job'] : array();
		$health = isset( $performance['maintenance_job_health'] ) && is_array( $performance['maintenance_job_health'] ) ? $performance['maintenance_job_health'] : array();
		return array(
			'ready' => ! empty( $performance['ready'] ),
			'index_version' => isset( $performance['index_version'] ) ? (int) $performance['index_version'] : 0,
			'missing_index_count' => count( $missing ),
			'missing_indexes' => $missing,
			'maintenance_job_status' => isset( $job['status'] ) ? sanitize_key( (string) $job['status'] ) : '',
			'reconciliation_required' => ! empty( $health['reconciliation_required'] ),
			'maintenance_executor_ready' => ! empty( $performance['maintenance_executor_ready'] ),
			'wp_cron_disabled' => ! empty( $performance['wp_cron_disabled'] ),
			'automatic_apply' => false,
			'blind_retry_allowed' => false,
		);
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

MAD4B_SCP_Runtime_Convergence::boot();
