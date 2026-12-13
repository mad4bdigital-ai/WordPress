<?php

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Tenant-bound governed write authority for ChatGPT/MCP.
 *
 * Installation is never authority. The write plane becomes eligible only after
 * an exact MAD4B Site Profile is enrolled for the live origin/environment and
 * its governed-write feature is enabled. OAuth remains identity only; execution
 * still requires an enabled NHI, exact provider/ability grant, runtime/provider
 * certification, mutation budget, and audit. Normal writes require one-time
 * exact human approval; the dedicated Context AI review ability may instead use
 * only an explicitly configured, exact-agent, Staging-only standing delegation.
 * Production governed writes are supported, but all Production remote writes
 * require one-time exact approval and no standing delegation is honored.
 *
 * Breakglass/raw SQL are never included in this authority.
 */
final class MAD4B_SCP_Staging_Write_Authority {
	const CONTRACT = 'mad4b.governed-write-authority.v2';
	const CANDIDATE_BINDING_CONTRACT = 'mad4b.governed-write-authority-candidate-binding.v2';
	const CANDIDATE_BOOTSTRAP_CONTRACT = 'mad4b.governed-write-candidate-bootstrap.v1';
	const CANDIDATE_BOOTSTRAP_ABILITY = 'mad4b/acceptance-target-provision';
	const OPTION = 'mad4b_scp_staging_write_authority_v1';
	const VERSION = 2;
	const APPROVAL_INPUT_KEY = '_mad4b_approval_ticket_id';
	const CONTEXT_RECEIPT_INPUT_KEY = '_mad4b_context_receipt';

	private static $booted = false;
	private static $reconciling = false;
	private static $status = array();
	private static $candidate_identity = null;

	public static function request_scope_state() {
		return array(
			'reconciling' => self::$reconciling,
			'status_cached' => ! empty( self::$status ),
			'candidate_identity_cached' => null !== self::$candidate_identity,
		);
	}

	public static function reset_request_cache() {
		if ( self::$reconciling ) return new WP_Error( 'mad4b_request_scope_reconciliation_active', 'Write-authority reconciliation is active and cannot cross a request boundary.' );
		self::$status = array();
		self::$candidate_identity = null;
		return true;
	}

	public static function bootstrap() {
		$status = self::base_status();
		if ( empty( $status['eligible'] ) ) {
			self::$status = $status;
			return $status;
		}

		if ( defined( 'MAD4B_MCP_MUTATION_ENABLED' ) && true !== constant( 'MAD4B_MCP_MUTATION_ENABLED' ) ) {
			$status['blocker'] = 'explicit_mutation_disabled';
			$status['state'] = 'blocked';
			self::$status = $status;
			return $status;
		}

		$environment = isset( $status['environment'] ) ? sanitize_key( (string) $status['environment'] ) : self::current_environment();
		$configuration_source = 'site_profile';
		if ( 'production' === $environment ) {
			if ( ! class_exists( 'MAD4B_SCP_Governed_Runtime_Gates' ) || ! MAD4B_SCP_Governed_Runtime_Gates::production_mutation_enabled() ) {
				$status['blocker'] = 'production_mutation_gate_disabled';
				$status['state'] = 'blocked';
				$status['mutation_gate_configured'] = false;
				$status['configuration_source'] = 'governed_runtime_gates';
				self::$status = $status;
				return $status;
			}
			$configuration_source = 'governed_runtime_gates';
			if ( MAD4B_SCP_Governed_Runtime_Gates::production_auto_enable() && ! defined( 'MAD4B_MCP_MUTATION_ENABLED' ) ) {
				define( 'MAD4B_MCP_MUTATION_ENABLED', true );
			}
		} elseif ( ! defined( 'MAD4B_MCP_MUTATION_ENABLED' ) ) {
			define( 'MAD4B_MCP_MUTATION_ENABLED', true );
		}

		$status['mutation_gate_configured'] = true;
		$status['configuration_source'] = $configuration_source;
		$status = self::restore_persisted_ready_status( $status );
		$status['mutation_gate_configured'] = true;
		$status['configuration_source'] = $configuration_source;
		self::$status = $status;
		return $status;
	}

	private static function restore_persisted_ready_status( array $current ) {
		$stored = get_option( self::OPTION, array() );
		if ( ! is_array( $stored )
			|| ! isset( $stored['contract'] )
			|| self::CONTRACT !== (string) $stored['contract']
			|| empty( $stored['ready'] )
			|| 'ready' !== ( isset( $stored['state'] ) ? (string) $stored['state'] : '' )
			|| ! empty( $stored['blocker'] )
			|| empty( $stored['agent_public_id'] )
			|| ! preg_match( '/^[a-f0-9-]{36}$/i', (string) $stored['agent_public_id'] )
			|| empty( $stored['write_tool_count'] )
			|| empty( $stored['write_inventory_fingerprint'] )
			|| ! preg_match( '/^[a-f0-9]{64}$/', (string) $stored['write_inventory_fingerprint'] ) ) {
			return $current;
		}
		foreach ( array( 'site_uuid', 'site_profile_revision', 'site_profile_digest', 'environment', 'origin' ) as $key ) {
			if ( ! array_key_exists( $key, $stored ) || ! array_key_exists( $key, $current ) || (string) $stored[ $key ] !== (string) $current[ $key ] ) return $current;
		}
		$stored['mutation_gate_configured'] = true;
		foreach ( array( 'production_mutation_enabled', 'production_auto_enable', 'raw_sql_breakglass_enabled', 'raw_sql_write_enabled', 'raw_sql_ddl_enabled', 'breakglass_auto_enable', 'breakglass_included' ) as $projection_key ) {
			if ( array_key_exists( $projection_key, $current ) ) $stored[ $projection_key ] = $current[ $projection_key ];
		}
		$stored['restored_from_persisted_authority'] = true;
		return $stored;
	}

	public static function boot() {
		if ( self::$booted ) return;
		self::$booted = true;
		self::bootstrap();

		add_filter( 'wp_register_ability_args', array( __CLASS__, 'augment_write_ability' ), 70, 2 );
		add_filter( 'mad4b_scp_low_impact_requires_approval', array( __CLASS__, 'force_remote_write_approval' ), 100, 4 );
		add_action( 'wp_abilities_api_init', array( __CLASS__, 'register_status_ability' ), 35 );

		// Grant/subject reconciliation is mutation authority and must never run
		// automatically during Abilities bootstrap or ordinary wp-admin lifecycle.
		// Explicit bounded bootstrap surfaces call reconcile() after exact validation.
	}

	public static function eligible() {
		$status = self::base_status();
		return ! empty( $status['eligible'] );
	}

	/**
	 * Whether a resolved NHI is the exact Site Profile-managed ChatGPT write agent.
	 * Other exact-grant agents remain governed by their own live Agent Registry
	 * grant, approval, budget, policy, execution-fence and audit checks and must
	 * never inherit or be blocked by another agent's persisted candidate state.
	 */
	public static function manages_agent( array $agent ) {
		$slug = isset( $agent['slug'] ) ? sanitize_key( (string) $agent['slug'] ) : '';
		$expected = self::agent_slug();
		return '' !== $slug && '' !== $expected && hash_equals( $expected, $slug );
	}

	public static function effective() {
		// Authorization hot paths must not recursively rebuild the provider/write
		// inventory. Only an explicitly reconciled persisted authority may enable
		// this predicate. Packaged runtimes additionally require the persisted
		// authority to be bound to the exact current package candidate.
		// The readiness predicate does not consume the approval-policy projection.
		// Keep identity and grant readiness separate from optional AI/Context
		// catalogue discovery; actual approval checks remain at execution.
		$status = self::raw_status();
		if ( empty( $status['ready'] ) ) return false;
		return self::binding_effective( $status, self::candidate_binding_for_status( $status ) );
	}

	private static function binding_effective( array $status, array $binding ) {
		return ! empty( $status['ready'] ) && ( empty( $binding['required'] ) || ! empty( $binding['match'] ) );
	}

	/**
	 * Deep mutation-bound authority truth.
	 *
	 * effective() intentionally remains a cheap persisted/candidate predicate for
	 * request-serving hotpaths. Explicit planning and mutation admission can afford
	 * one bulk grant snapshot. Only proven unrelated missing grants can be
	 * isolated at exact-provider mutation admission; shared drift fails closed.
	 */
	public static function current_execution_readiness( $ability_name = '', $input = null, $exact_provider = '' ) {
		$ability_name = trim( (string) $ability_name );
		if ( self::CANDIDATE_BOOTSTRAP_ABILITY === $ability_name && self::candidate_bootstrap_allowed( $ability_name, $input ) ) {
			return array(
				'contract' => 'mad4b.governed-write-current-execution-readiness.v1',
				'ready' => true,
				'state' => 'candidate_bootstrap_exception',
				'candidate_bootstrap_exception' => true,
				'current_grant_snapshot_ready' => null,
				'candidate_binding_match' => false,
				'blockers' => array(),
				'read_only' => true,
				'mutation_performed' => false,
			);
		}

		$status = self::raw_status();
		$binding = self::candidate_binding_for_status( $status );
		$cheap_effective = self::binding_effective( $status, $binding );
		$plan = self::reconciliation_plan();
		if ( ! is_array( $plan ) ) {
			return array(
				'contract' => 'mad4b.governed-write-current-execution-readiness.v1',
				'ready' => false,
				'state' => 'unavailable',
				'candidate_bootstrap_exception' => false,
				'cheap_effective' => $cheap_effective,
				'current_grant_snapshot_ready' => false,
				'candidate_binding_match' => ! empty( $binding['match'] ),
				'blockers' => array( 'write_reconciliation_plan_unavailable' ),
				'read_only' => true,
				'mutation_performed' => false,
			);
		}

		// Provider/registry inspection may change request-local or persisted
		// readiness. Require agreement at both ends of the bulk scan; neither
		// an old successful binding nor an old grant plan can authorize alone.
		$cheap_effective = $cheap_effective && true === ( $plan['effective_ready'] ?? null )
			&& $binding === ( $plan['candidate_binding'] ?? null );

		$blockers = isset( $plan['current_readiness_blockers'] ) && is_array( $plan['current_readiness_blockers'] )
			? array_values( array_unique( array_map( 'sanitize_key', $plan['current_readiness_blockers'] ) ) )
			: array();
		if ( isset( $plan['subject_preflight_blockers'] ) && is_array( $plan['subject_preflight_blockers'] ) ) {
			$blockers = array_merge( $blockers, array_map( 'sanitize_key', $plan['subject_preflight_blockers'] ) );
		}
		if ( ! $cheap_effective || ( ! empty( $binding['required'] ) && empty( $binding['match'] ) ) ) $blockers[] = 'runtime_authority_candidate_not_reconciled';
		$blockers = array_values( array_unique( $blockers ) );
		$global_blockers = $blockers;
		// Only the mutation admission caller supplies the provider after the live
		// exact-grant check. Global status and all other callers keep zero-drift semantics.
		$scoped_coverage_gap = $cheap_effective && '' !== $exact_provider
			&& ( empty( $binding['required'] ) || ! empty( $binding['match'] ) )
			&& class_exists( 'MAD4B_SCP_Truth_Projection' )
			&& method_exists( 'MAD4B_SCP_Truth_Projection', 'unrelated_missing_write_grants_only' )
			&& MAD4B_SCP_Truth_Projection::unrelated_missing_write_grants_only( $plan, $ability_name, $exact_provider );
		if ( $scoped_coverage_gap ) $blockers = array_values( array_diff( $blockers, array( 'exact_write_grants_incomplete', 'exact_write_grants_missing' ) ) );
		$ready = $cheap_effective && ( ! empty( $plan['current_ready'] ) || $scoped_coverage_gap ) && empty( $blockers );

		return array(
			'contract' => 'mad4b.governed-write-current-execution-readiness.v1',
			'ready' => (bool) $ready,
			'state' => $ready ? ( $scoped_coverage_gap ? 'ready_with_unrelated_coverage_gap' : 'ready' ) : 'blocked_current_drift',
			'global_readiness_blockers' => $global_blockers,
			'unrelated_coverage_gap_observed' => $scoped_coverage_gap,
			'candidate_bootstrap_exception' => false,
			'cheap_effective' => (bool) $cheap_effective,
			'persisted_ready' => ! empty( $plan['persisted_ready'] ),
			'current_grant_snapshot_ready' => ! empty( $plan['current_ready'] ),
			'candidate_binding_required' => ! empty( $binding['required'] ),
			'candidate_binding_match' => ! empty( $binding['match'] ),
			// Separate independently evaluated sources of truth. Package provenance
			// never grants authority, and historical grants cannot attest to a
			// different installed candidate.
			'package_binding_drift' => ! empty( $binding['required'] ) && empty( $binding['match'] ),
			'write_grant_drift' => empty( $plan['current_ready'] ),
			'next_reconciliation' => ( ! empty( $binding['required'] ) && empty( $binding['match'] ) )
				? 'review_exact_installed_candidate_before_binding'
				: ( empty( $plan['current_ready'] ) ? 'review_exact_live_write_grants' : 'none' ),
			'grant_rows_fingerprint' => isset( $plan['grant_rows_fingerprint'] ) ? (string) $plan['grant_rows_fingerprint'] : '',
			'ability_grant_observation' => '' !== $ability_name && class_exists( 'MAD4B_SCP_Truth_Projection' )
				&& method_exists( 'MAD4B_SCP_Truth_Projection', 'write_ability_grant_observation' )
				? MAD4B_SCP_Truth_Projection::write_ability_grant_observation( $plan, $ability_name ) : null,
			'blockers' => $blockers,
			'read_only' => true,
			'mutation_performed' => false,
		);
	}

	public static function persisted_status() {
		$status = self::raw_status();
		$status['approval_policy_projection_deferred'] = true;
		return $status;
	}

	public static function status() {
		$status = self::raw_status();
		return array_merge( $status, self::approval_policy_projection() );
	}


	/**
	 * Explicit deep read surface for current authority truth.
	 *
	 * status()/persisted_status() remain bounded checkpoint reads for hotpaths and
	 * admin projections. Remote status consumers must not confuse that historical
	 * checkpoint with current zero-drift execution readiness.
	 */
	public static function current_status() {
		$checkpoint = self::status();
		$current = self::current_execution_readiness();
		$checkpoint_ready = ! empty( $checkpoint['ready'] );
		$current_ready = is_array( $current ) && ! empty( $current['ready'] );

		$checkpoint['persisted_ready'] = $checkpoint_ready;
		$checkpoint['checkpoint_ready'] = $checkpoint_ready;
		$checkpoint['ready'] = $current_ready;
		$checkpoint['state'] = $current_ready ? 'ready' : 'blocked_current_truth';
		$checkpoint['current_grant_snapshot_ready'] = is_array( $current ) && ! empty( $current['current_grant_snapshot_ready'] );
		$checkpoint['candidate_binding_required'] = is_array( $current ) && ! empty( $current['candidate_binding_required'] );
		$checkpoint['candidate_binding_match'] = is_array( $current ) && ! empty( $current['candidate_binding_match'] );
		$checkpoint['current_readiness_blockers'] = is_array( $current ) && isset( $current['blockers'] ) && is_array( $current['blockers'] ) ? $current['blockers'] : array( 'write_current_readiness_unavailable' );
		$checkpoint['repair_guidance'] = self::repair_guidance( is_array( $current ) ? $current : array() );
		$checkpoint['current_truth'] = true;
		$checkpoint['deep_grant_scan_performed'] = true;
		$checkpoint['mutation_performed'] = false;
		return $checkpoint;
	}

	/** Read-only advice from an explicit deep scan; never an admission decision. */
	public static function repair_guidance( array $current ) {
		$blockers = isset( $current['blockers'] ) && is_array( $current['blockers'] ) ? $current['blockers'] : null;
		$binding_only = true === ( $current['current_grant_snapshot_ready'] ?? false )
			&& true === ( $current['persisted_ready'] ?? false )
			&& true === ( $current['candidate_binding_required'] ?? false )
			&& false === ( $current['candidate_binding_match'] ?? null )
			&& is_array( $blockers ) && ! empty( $blockers )
			&& ! array_diff( $blockers, array( 'runtime_authority_candidate_not_reconciled' ) );
		return array(
			'contract' => 'mad4b.write-authority-repair-guidance.v1',
			'next_action' => $binding_only ? 'prepare_exact_candidate_binding_reconciliation' : ( true === ( $current['ready'] ?? false ) ? 'none' : 'inspect_current_authority_and_grant_drift' ),
			'candidate_binding_only' => $binding_only,
			'grant_recreation_required_by_binding_drift' => false,
			'existing_reconciliation_preflight_required' => $binding_only,
			'provider_certification_evaluated' => false,
			'execution_allowed_by_guidance' => false, 'mutation_performed' => false,
		);
	}

	public static function approval_policy_projection( $candidate_bootstrap_exception_active = null ) {
		$resolved = is_bool( $candidate_bootstrap_exception_active );
		$active = true === $candidate_bootstrap_exception_active;
		$environment = self::current_environment();
		$production = 'production' === $environment;
		$ai_ability = class_exists( 'MAD4B_SCP_Context_Authority' ) ? MAD4B_SCP_Context_Authority::AI_REVIEW_ABILITY : 'mad4b/context-ai-review';
		$ai_configured = class_exists( 'MAD4B_SCP_Context_Authority' ) && MAD4B_SCP_Context_Authority::ai_review_catalog_eligible();
		$ai_approval_ability = class_exists( 'MAD4B_SCP_AI_Approval' ) ? MAD4B_SCP_AI_Approval::ABILITY : 'mad4b/approval-ai-decide';
		$ai_approval_configured = class_exists( 'MAD4B_SCP_AI_Approval' ) && MAD4B_SCP_AI_Approval::catalog_eligible();
		$ai_approval_scoped_request = ! $production && class_exists( 'MAD4B_SCP_AI_Approval' )
			&& MAD4B_SCP_AI_Approval::oauth_auto_all_delegation_active();
		$policy = array(
			'approval_policy_contract' => 'mad4b.remote-write-approval-policy.v2',
			'approval_policy_scope' => $resolved ? 'effective_runtime' : 'capability_definition',
			'approval_policy_effective_state_resolved' => $resolved,
			'normal_remote_writes_require_exact_approval' => true,
			'all_remote_writes_require_exact_approval' => false,
			'remote_write_approval_policy' => 'exact_approval_with_bounded_standing_exceptions',
			'production_exact_approval_only' => $production,
			'candidate_bootstrap_exception_defined' => true,
			'candidate_bootstrap_contract' => self::CANDIDATE_BOOTSTRAP_CONTRACT,
			'ai_review_standing_delegation_defined' => true,
			'ai_review_standing_delegation_contract' => class_exists( 'MAD4B_SCP_Context_Authority' ) ? MAD4B_SCP_Context_Authority::AI_REVIEW_CONTRACT : 'mad4b.context-ai-agent-review.v1',
			'ai_review_standing_delegation_configured' => $ai_configured,
			'ai_approval_standing_delegation_defined' => true,
			'ai_approval_standing_delegation_contract' => class_exists( 'MAD4B_SCP_AI_Approval' ) ? MAD4B_SCP_AI_Approval::DELEGATION_CONTRACT : 'mad4b.ai-approval-standing-delegation.v1',
			'ai_approval_standing_delegation_configured' => $ai_approval_configured,
			'owner_oauth_ai_auto_approval_effective_for_current_request' => $ai_approval_scoped_request,
			'owner_oauth_ai_auto_scope' => $production ? '' : 'mad4b:approval:auto:all',
			'owner_oauth_remote_token_grant_readback' => $ai_approval_scoped_request ? 'verified_current_request' : 'not_verified_on_this_request',
			'ai_approval_operation_classification_contract' => class_exists( 'MAD4B_SCP_Impact_Policy' ) ? MAD4B_SCP_Impact_Policy::CLASSIFICATION_CONTRACT : 'mad4b.operation-classification.v1',
			// Keep the baseline-owned package contract literal intact, then extend it
			// with the separately governed AI approval standing delegation below.
			'remote_write_prior_approval_exceptions' => array( self::CANDIDATE_BOOTSTRAP_ABILITY, 'mad4b/context-ai-review' ),
		);
		if ( 'mad4b/context-ai-review' !== $ai_ability ) {
			$policy['remote_write_prior_approval_exceptions'][1] = $ai_ability;
		}
		$policy['remote_write_prior_approval_exceptions'][] = $ai_approval_ability;
		$policy['environment'] = $environment;
		// Reassert the environment-bound Production policy after baseline defaults.
		$policy['production_exact_approval_only'] = $production && ! $ai_approval_configured;
		if ( $production ) {
			$policy['remote_write_prior_approval_exceptions'] = $ai_approval_configured ? array( $ai_approval_ability ) : array();
		}
		if ( $resolved ) {
			$exceptions = array();
			if ( ! $production && $active ) $exceptions[] = self::CANDIDATE_BOOTSTRAP_ABILITY;
			if ( ! $production && $ai_configured ) $exceptions[] = $ai_ability;
			if ( $ai_approval_configured || $ai_approval_scoped_request ) $exceptions[] = $ai_approval_ability;
			$policy['candidate_bootstrap_exception_active'] = ! $production && $active;
			$policy['all_remote_writes_require_exact_approval'] = empty( $exceptions );
			$policy['remote_write_approval_policy'] = empty( $exceptions ) ? 'exact_approval_required' : 'exact_approval_with_bounded_standing_exceptions';
			$policy['remote_write_approval_exceptions'] = $exceptions;
		} else {
			// Definition scope declares the bounded possible exceptions without
			// claiming that request-time identity/grant/candidate checks are satisfied.
			$policy['all_remote_writes_require_exact_approval'] = $production && ! $ai_approval_configured;
			$policy['remote_write_approval_policy'] = $production && ! $ai_approval_configured ? 'exact_approval_required' : 'exact_approval_with_bounded_standing_exceptions';
		}
		return $policy;
	}

	private static function raw_status() {
		if ( ! empty( self::$status ) && isset( self::$status['contract'] ) ) return self::$status;
		$stored = get_option( self::OPTION, array() );
		if ( is_array( $stored ) && isset( $stored['contract'] ) && self::CONTRACT === (string) $stored['contract'] ) return $stored;
		return self::base_status();
	}

	public static function persistence_checkpoint() {
		$stored = get_option( self::OPTION, false );
		$exists = false !== $stored;
		return array(
			'contract' => 'mad4b.governed-write-authority-persistence-checkpoint.v1',
			'exists' => $exists,
			'status' => $exists && is_array( $stored ) ? $stored : array(),
		);
	}

	/**
	 * Lightweight, read-only presence probe for bootstrap/update admission.
	 *
	 * This deliberately avoids rebuilding provider/write inventories. It answers
	 * only whether durable or registry-backed managed authority already exists,
	 * so a missing checkpoint cannot silently reclassify orphaned authority as a
	 * fresh bootstrap site.
	 */
	public static function authority_presence_status() {
		$checkpoint = self::persistence_checkpoint();
		$agent = self::agent_by_slug( self::agent_slug() );
		$grant_count = 0;
		if ( is_array( $agent ) && ! empty( $agent['id'] ) && class_exists( 'MAD4B_SCP_Agent_Registry' ) ) {
			$grants = MAD4B_SCP_Agent_Registry::grants_for_agent( (int) $agent['id'], 'mad4b-write' );
			$grant_count = is_array( $grants ) ? count( $grants ) : 0;
		}
		$checkpoint_exists = is_array( $checkpoint ) && ! empty( $checkpoint['exists'] );
		$checkpoint_status = $checkpoint_exists && isset( $checkpoint['status'] ) && is_array( $checkpoint['status'] )
			? $checkpoint['status']
			: array();
		$managed_agent_present = is_array( $agent ) && ! empty( $agent['id'] );
		$residue = ! $checkpoint_exists && ( $managed_agent_present || $grant_count > 0 );

		return array(
			'contract' => 'mad4b.governed-write-authority-presence.v1',
			'checkpoint_exists' => $checkpoint_exists,
			'checkpoint_ready' => ! empty( $checkpoint_status['ready'] ),
			'managed_agent_present' => $managed_agent_present,
			'managed_grant_count' => $grant_count,
			'authority_residue_without_checkpoint' => $residue,
			'fresh_bootstrap_candidate' => ! $checkpoint_exists && ! $managed_agent_present && 0 === $grant_count,
			'read_only' => true,
			'mutation_performed' => false,
		);
	}

	public static function restore_persistence_checkpoint( $checkpoint ) {
		if ( ! is_array( $checkpoint ) || 'mad4b.governed-write-authority-persistence-checkpoint.v1' !== ( isset( $checkpoint['contract'] ) ? (string) $checkpoint['contract'] : '' ) ) {
			return new WP_Error( 'mad4b_write_authority_checkpoint_invalid', 'Persisted authority checkpoint is invalid.' );
		}
		$exists = ! empty( $checkpoint['exists'] );
		if ( $exists ) {
			$status = isset( $checkpoint['status'] ) && is_array( $checkpoint['status'] ) ? $checkpoint['status'] : null;
			if ( ! is_array( $status ) ) return new WP_Error( 'mad4b_write_authority_checkpoint_status_invalid', 'Persisted authority checkpoint status is invalid.' );
			update_option( self::OPTION, $status, false );
			$stored = get_option( self::OPTION, false );
			if ( ! is_array( $stored ) || serialize( $stored ) !== serialize( $status ) ) return new WP_Error( 'mad4b_write_authority_checkpoint_restore_failed', 'Persisted authority checkpoint could not be restored exactly.' );
			self::$status = $stored;
			return true;
		}
		delete_option( self::OPTION );
		if ( false !== get_option( self::OPTION, false ) ) return new WP_Error( 'mad4b_write_authority_checkpoint_delete_failed', 'Persisted authority checkpoint could not be cleared.' );
		self::$status = self::base_status();
		return true;
	}

	public static function fail_closed_persisted_authority( $blocker ) {
		$blocker = sanitize_key( (string) $blocker );
		if ( '' === $blocker ) $blocker = 'authority_transaction_failed';
		$previous = get_option( self::OPTION, array() );
		return self::persist_blocked_checkpoint( self::blocked_checkpoint( self::base_status(), $blocker, $previous ) );
	}

	private static function blocked_checkpoint( array $status, $blocker, $previous ) {
		$status['ready'] = false;
		$status['state'] = 'blocked';
		$status['blocker'] = $blocker;
		$status['candidate_binding_contract'] = self::CANDIDATE_BINDING_CONTRACT;
		$status['source_commit_sha'] = '';
		$status['build_fingerprint'] = '';
		$status['package_manifest_digest'] = '';
		$status['artifact_identity'] = '';
		$status['candidate_bound_at'] = '';
		$status['updated_at'] = gmdate( 'c' );
		if ( is_array( $previous ) && self::has_binding_history( $previous ) ) {
			$status['candidate_binding_invalidated'] = true;
		}
		return $status;
	}

	/** Retire the old ready record before changing its underlying authority.
	 * A missing or already blocked checkpoint needs no new persistent write.
	 * Do not delete binding history here: a failed preparation stops mutation.
	 */
	private static function prepare_registry_change( array $status ) {
		$previous = get_option( self::OPTION, array() );
		if ( ! is_array( $previous ) || empty( $previous['ready'] ) ) {
			self::$status = $status;
			return true;
		}
		return self::persist_blocked_checkpoint(
			self::blocked_checkpoint( $status, 'authority_reconciliation_in_progress', $previous ), false );
	}

	private static function has_binding_history( array $status ) {
		return true === ( $status['candidate_binding_invalidated'] ?? false )
			|| 'unbound' !== self::candidate_binding_snapshot( $status )['identity_completeness']
			|| ! empty( $status['candidate_bound_at'] );
	}

	/** Existing recovery owner: verify the blocked record or its removal. */
	private static function persist_blocked_checkpoint( array $status, $allow_delete = true ) {
		update_option( self::OPTION, $status, false );
		$stored = get_option( self::OPTION, false );
		if ( $stored !== $status ) {
			if ( ! $allow_delete ) {
				self::$status = $status;
				return new WP_Error( 'mad4b_write_authority_fail_closed_persist_failed', 'Unable to verify blocked authority before registry change.' );
			}
			delete_option( self::OPTION );
			if ( false !== get_option( self::OPTION, false ) ) {
				self::$status = $status;
				return new WP_Error( 'mad4b_write_authority_fail_closed_persist_failed', 'Unable to persist or clear blocked governed-write authority after transactional failure.' );
			}
			self::$status = $status;
			return true;
		}
		self::$status = $stored;
		return true;
	}

	private static function artifact_identity_matches_source( $artifact_identity, $source_commit_sha ) {
		$artifact_identity = trim( (string) $artifact_identity );
		$source_commit_sha = strtolower( trim( (string) $source_commit_sha ) );
		if ( 1 !== preg_match( '/^[a-f0-9]{40}$/', $source_commit_sha ) ) return false;
		if ( '' === $artifact_identity || strlen( $artifact_identity ) > 191 ) return false;
		if ( 0 !== strpos( $artifact_identity, 'mad4b-site-control-plane-' ) ) return false;
		if ( 1 !== preg_match( '/^[A-Za-z0-9._-]+$/', $artifact_identity ) ) return false;
		return 1 === preg_match( '/-' . preg_quote( $source_commit_sha, '/' ) . '$/', $artifact_identity );
	}

	public static function candidate_binding_status() {
		return self::candidate_binding_for_status( self::raw_status() );
	}

	private static function candidate_binding_for_status( array $status ) {
		$current = self::current_candidate_identity();
		$stored = self::candidate_binding_snapshot( $status );
		$stored_sha = $stored['source_commit_sha'];
		$stored_build = $stored['build_fingerprint'];
		$stored_manifest = $stored['package_manifest_digest'];
		$stored_artifact = $stored['artifact_identity'];
		$source_build_bound = 1 === preg_match( '/^[a-f0-9]{40}$/', $stored_sha ) && 1 === preg_match( '/^[a-f0-9]{64}$/', $stored_build );
		$identity_complete = 'complete' === $stored['identity_completeness'];
		// A partial persisted binding or a malformed installed manifest is
		// not equivalent to a source tree that never had package provenance.
		$required = ! empty( $current['available'] ) || ! empty( $current['manifest_present'] )
			|| 'unbound' !== $stored['identity_completeness'] || ! empty( $status['candidate_bound_at'] )
			|| true === ( $status['candidate_binding_invalidated'] ?? false );
		$match = ! empty( $current['available'] )
			&& $identity_complete
			&& hash_equals( (string) $current['source_commit_sha'], $stored_sha )
			&& hash_equals( (string) $current['build_fingerprint'], $stored_build )
			&& hash_equals( (string) $current['package_manifest_digest'], $stored_manifest )
			&& hash_equals( (string) $current['artifact_identity'], $stored_artifact );
		return array(
			'contract' => self::CANDIDATE_BINDING_CONTRACT,
			'required' => $required,
			'stored_bound' => $source_build_bound,
			'identity_completeness' => $stored['identity_completeness'],
			'match' => $match,
			'stored_source_commit_sha' => $stored_sha,
			'stored_build_fingerprint' => $stored_build,
			'stored_package_manifest_digest' => $stored_manifest,
			'stored_artifact_identity' => $stored_artifact,
			'current_source_commit_sha' => isset( $current['source_commit_sha'] ) ? (string) $current['source_commit_sha'] : '',
			'current_build_fingerprint' => isset( $current['build_fingerprint'] ) ? (string) $current['build_fingerprint'] : '',
			'current_package_manifest_digest' => isset( $current['package_manifest_digest'] ) ? (string) $current['package_manifest_digest'] : '',
			'current_artifact_identity' => isset( $current['artifact_identity'] ) ? (string) $current['artifact_identity'] : '',
		);
	}

	private static function candidate_binding_snapshot( array $status ) {
		$sha = isset( $status['source_commit_sha'] ) ? strtolower( trim( (string) $status['source_commit_sha'] ) ) : '';
		$build = isset( $status['build_fingerprint'] ) ? strtolower( trim( (string) $status['build_fingerprint'] ) ) : '';
		$manifest = isset( $status['package_manifest_digest'] ) ? strtolower( trim( (string) $status['package_manifest_digest'] ) ) : '';
		$artifact = isset( $status['artifact_identity'] ) ? trim( (string) $status['artifact_identity'] ) : '';
		$complete = 1 === preg_match( '/^[a-f0-9]{40}$/', $sha )
			&& 1 === preg_match( '/^[a-f0-9]{64}$/', $build )
			&& 1 === preg_match( '/^[a-f0-9]{64}$/', $manifest )
			&& self::artifact_identity_matches_source( $artifact, $sha );
		return array(
			'source_commit_sha' => $sha,
			'build_fingerprint' => $build,
			'package_manifest_digest' => $manifest,
			'artifact_identity' => $artifact,
			'identity_completeness' => $complete ? 'complete' : ( '' !== $sha || '' !== $build || '' !== $manifest || '' !== $artifact ? 'legacy_partial' : 'unbound' ),
		);
	}

	private static function normalize_candidate_binding_context( $context, array $current ) {
		if ( ! is_array( $context ) || empty( $context ) ) return new WP_Error( 'mad4b_candidate_binding_audit_context_required', 'Candidate binding requires an explicit auditable operation context.' );
		if ( ! isset( $context['contract'] ) || 'mad4b.staging-write-candidate-binding.v2' !== (string) $context['contract'] ) return new WP_Error( 'mad4b_candidate_binding_audit_context_contract_invalid', 'Candidate binding audit context contract is invalid.' );
		$operation_id = isset( $context['operation_id'] ) ? strtolower( trim( (string) $context['operation_id'] ) ) : '';
		$correlation_id = isset( $context['correlation_id'] ) ? substr( sanitize_text_field( (string) $context['correlation_id'] ), 0, 100 ) : '';
		if ( 1 !== preg_match( '/^[a-f0-9-]{36}$/', $operation_id ) || '' === $correlation_id ) return new WP_Error( 'mad4b_candidate_binding_operation_identity_invalid', 'Candidate binding operation/correlation identity is invalid.' );
		$actor = isset( $context['actor'] ) && is_array( $context['actor'] ) ? $context['actor'] : array();
		$operation_basis_probe = isset( $context['operation_basis'] ) && is_array( $context['operation_basis'] ) ? $context['operation_basis'] : array();
		$authorization_kind=sanitize_key((string)($operation_basis_probe['source']??''));
		$continuation_source = 'self_update_continuation' === $authorization_kind;
		$host_source = 'binding_only_host' === $authorization_kind;
		if ( $host_source ) {
			$facts = class_exists('MAD4B_SCP_CLI_Execution_Context')
				? MAD4B_SCP_CLI_Execution_Context::resolve('candidate.binding',true) : array();
			$principal = class_exists('MAD4B_SCP_Execution_Authority')
				? MAD4B_SCP_Execution_Authority::resolve('apply')
				: new WP_Error('mad4b_candidate_host_actor_missing','Host actor unavailable.');
			if ( ! defined('WP_CLI') || true !== WP_CLI || 'cli' !== PHP_SAPI
				|| ! function_exists('posix_geteuid') || 0 !== posix_geteuid()
				|| 0 !== get_current_user_id()
				|| ! is_array($facts) || empty($facts['local_operation_authorized'])
				|| empty($facts['host_site_binding_verified']) || ! empty($facts['blockers'])
				|| is_wp_error($principal) || ! is_array($principal)
				|| empty($principal['authenticated']) || empty($principal['registry_bound'])
				|| 'host_cli' !== (string)($principal['transport']??'')
				|| 'host_operator' !== (string)($principal['subject_type']??'')
				|| 'staging' !== (string)($principal['environment']??'')
				|| 0 !== (int)($principal['wp_user_id']??-1)
				|| 0 !== (int)($actor['wp_user_id']??-1)
				|| (int)($principal['registered_host_agent_id']??0) < 1
				|| (int)($actor['registered_host_agent_id']??0)
					!== (int)$principal['registered_host_agent_id']
				|| ! hash_equals((string)($principal['registered_host_agent_public_id']??''),
					(string)($actor['registered_host_agent_public_id']??''))
				|| 'registered_host_wpcli' !== (string)($actor['identity_method']??'')
				|| 'host_operator' !== (string)($actor['actor_type']??'')
				|| (string)($actor['transport_server_id']??'') !== 'local_root_ssh_host_operator'
				|| ! preg_match('/^[a-f0-9]{64}$/',(string)($actor['subject_fingerprint']??''))
				|| ! hash_equals((string)($principal['subject_fingerprint']??''),(string)($actor['subject_fingerprint']??'')) )
				return new WP_Error('mad4b_candidate_binding_host_actor_mismatch','Exact registered Host Operator does not match candidate audit actor.');
		} elseif ( $continuation_source ) {
			if ( ! class_exists( 'MAD4B_SCP_Post_Update_Continuation' ) ) return new WP_Error( 'mad4b_candidate_binding_continuation_unavailable', 'Post-update continuation authority is unavailable.' );
			$continuation_check = MAD4B_SCP_Post_Update_Continuation::validate_binding_context( $context, $current );
			if ( is_wp_error( $continuation_check ) ) return $continuation_check;
			if ( ! isset( $actor['identity_method'] ) || 'self_update_continuation' !== (string) $actor['identity_method'] ) return new WP_Error( 'mad4b_candidate_binding_actor_method_invalid', 'Continuation candidate binding requires captured OAuth attribution, not a live OAuth session.' );
			if ( empty( $actor['wp_user_id'] ) ) return new WP_Error( 'mad4b_candidate_binding_actor_user_mismatch', 'Continuation actor is missing the pre-update WordPress user attribution.' );
			foreach ( array( 'subject_fingerprint', 'issuer_fingerprint', 'client_fingerprint', 'session_fingerprint' ) as $fingerprint_field ) {
				$actor_value = isset( $actor[ $fingerprint_field ] ) ? strtolower( trim( (string) $actor[ $fingerprint_field ] ) ) : '';
				if ( 1 !== preg_match( '/^[a-f0-9]{64}$/', $actor_value ) ) return new WP_Error( 'mad4b_candidate_binding_actor_attribution_mismatch', 'Continuation actor attribution is incomplete.', array( 'field' => $fingerprint_field ) );
			}
		} elseif ( ! $host_source ) {
			$identity = class_exists( 'MAD4B_SCP_Identity_Context' ) ? MAD4B_SCP_Identity_Context::current() : array();
			if ( is_wp_error( $identity ) || empty( $identity['authenticated'] ) || 'oauth2_bearer' !== ( isset( $identity['auth_method'] ) ? (string) $identity['auth_method'] : '' ) ) return new WP_Error( 'mad4b_candidate_binding_primitive_oauth_required', 'Candidate binding primitive requires the live verified OAuth governance identity.' );
			$subject_fingerprint = isset( $actor['subject_fingerprint'] ) ? strtolower( trim( (string) $actor['subject_fingerprint'] ) ) : '';
			$identity_subject = isset( $identity['subject_fingerprint'] ) ? strtolower( trim( (string) $identity['subject_fingerprint'] ) ) : '';
			if ( 1 !== preg_match( '/^[a-f0-9]{64}$/', $subject_fingerprint ) || ! hash_equals( $identity_subject, $subject_fingerprint ) ) return new WP_Error( 'mad4b_candidate_binding_subject_context_mismatch', 'Candidate binding actor fingerprint does not match the live OAuth subject.' );
			foreach ( array( 'issuer_fingerprint', 'client_fingerprint', 'session_fingerprint' ) as $fingerprint_field ) {
				$actor_value = isset( $actor[ $fingerprint_field ] ) ? strtolower( trim( (string) $actor[ $fingerprint_field ] ) ) : '';
				$identity_value = isset( $identity[ $fingerprint_field ] ) ? strtolower( trim( (string) $identity[ $fingerprint_field ] ) ) : '';
				if ( 1 !== preg_match( '/^[a-f0-9]{64}$/', $actor_value ) || 1 !== preg_match( '/^[a-f0-9]{64}$/', $identity_value ) || ! hash_equals( $identity_value, $actor_value ) ) {
					return new WP_Error( 'mad4b_candidate_binding_actor_attribution_mismatch', 'Candidate binding actor attribution does not match the live verified OAuth identity.', array( 'field' => $fingerprint_field ) );
				}
			}
			if ( (int) ( isset( $actor['wp_user_id'] ) ? $actor['wp_user_id'] : 0 ) !== get_current_user_id() || (int) $identity['wp_user_id'] !== get_current_user_id() ) return new WP_Error( 'mad4b_candidate_binding_actor_user_mismatch', 'Candidate binding actor does not match the authenticated WordPress user.' );
			if ( ! isset( $actor['identity_method'] ) || 'oauth2_bearer' !== (string) $actor['identity_method'] ) return new WP_Error( 'mad4b_candidate_binding_actor_method_invalid', 'Candidate binding actor identity method is invalid.' );
		}
		$target = isset( $context['target_binding'] ) && is_array( $context['target_binding'] ) ? $context['target_binding'] : array();
		foreach ( array( 'source_commit_sha', 'build_fingerprint', 'package_manifest_digest', 'artifact_identity' ) as $key ) {
			if ( ! isset( $target[ $key ], $current[ $key ] ) || ! hash_equals( (string) $current[ $key ], (string) $target[ $key ] ) ) return new WP_Error( 'mad4b_candidate_binding_target_context_mismatch', 'Candidate binding target identity changed after operator review.', array( 'field' => $key ) );
		}
		$write = isset( $context['write_snapshot'] ) && is_array( $context['write_snapshot'] ) ? $context['write_snapshot'] : array();
		if ( empty( $write['write_tool_count'] ) || (int) $write['write_tool_count'] < 1
			|| empty( $write['write_inventory_fingerprint'] ) || 1 !== preg_match( '/^[a-f0-9]{64}$/', (string) $write['write_inventory_fingerprint'] )
			|| empty( $write['grant_rows_fingerprint'] ) || 1 !== preg_match( '/^[a-f0-9]{64}$/', (string) $write['grant_rows_fingerprint'] ) ) {
			return new WP_Error( 'mad4b_candidate_binding_write_snapshot_invalid', 'Candidate binding write snapshot is invalid.' );
		}
		foreach ( array(
			'exact_grants_missing_count',
			'stale_allow_grants_count',
			'unreviewed_stale_allow_grants_count',
			'broad_environment_grants_count',
			'duplicate_exact_allow_grants_count',
			'current_agent_wildcard_grants',
			'global_registry_wildcard_grants',
		) as $clean_field ) {
			if ( ! array_key_exists( $clean_field, $write ) || 0 !== (int) $write[ $clean_field ] ) {
				return new WP_Error( 'mad4b_candidate_binding_write_snapshot_not_clean', 'Candidate binding requires a zero-drift reviewed write snapshot.', array( 'field' => $clean_field, 'value' => isset( $write[ $clean_field ] ) ? $write[ $clean_field ] : null ) );
			}
		}
		$operation_basis = isset( $context['operation_basis'] ) && is_array( $context['operation_basis'] ) ? $context['operation_basis'] : array();
		$authorization_source = isset( $operation_basis['source'] ) ? sanitize_key( (string) $operation_basis['source'] ) : '';
		$authorization_contract = isset( $operation_basis['contract'] ) ? trim( (string) $operation_basis['contract'] ) : '';
		$authorization_confirmation = isset( $operation_basis['confirmation'] ) ? (string) $operation_basis['confirmation'] : '';
		$context_confirmation = isset( $context['confirmation'] ) ? (string) $context['confirmation'] : '';
		$binding_confirmation = class_exists( 'MAD4B_SCP_Staging_Write_Candidate_Binding' ) && method_exists( 'MAD4B_SCP_Staging_Write_Candidate_Binding', 'required_confirmation' )
			? (string) MAD4B_SCP_Staging_Write_Candidate_Binding::required_confirmation()
			: 'BIND EXACT CURRENT STAGING WRITE CANDIDATE';
		$direct_authorization = 'binding_only_mcp' === $authorization_source
			&& 'mad4b.staging-write-candidate-binding.v2' === $authorization_contract
			&& hash_equals( $binding_confirmation, $authorization_confirmation );
		$reconcile_contract = class_exists( 'MAD4B_SCP_Staging_Write_Grant_Reconciliation' )
			? (string) MAD4B_SCP_Staging_Write_Grant_Reconciliation::CONTRACT
			: '';
		$reconcile_confirmation = class_exists( 'MAD4B_SCP_Staging_Write_Grant_Reconciliation' )
			? ( method_exists( 'MAD4B_SCP_Staging_Write_Grant_Reconciliation', 'required_confirmation' )
				? (string) MAD4B_SCP_Staging_Write_Grant_Reconciliation::required_confirmation()
				: (string) MAD4B_SCP_Staging_Write_Grant_Reconciliation::CONFIRMATION )
			: '';
		$reconcile_authorization = 'grant_reconciliation' === $authorization_source
			&& '' !== $reconcile_contract
			&& hash_equals( $reconcile_contract, $authorization_contract )
			&& hash_equals( $reconcile_confirmation, $authorization_confirmation );
		$continuation_authorization = 'self_update_continuation' === $authorization_source
			&& class_exists( 'MAD4B_SCP_Post_Update_Continuation' )
			&& hash_equals( (string) MAD4B_SCP_Post_Update_Continuation::CONTRACT, $authorization_contract )
			&& 1 === preg_match( '/^[a-f0-9]{64}$/', strtolower( $authorization_confirmation ) );
		$host_authorization = $host_source
			&& 'mad4b.staging-write-candidate-binding.v2' === $authorization_contract
			&& hash_equals($binding_confirmation,$authorization_confirmation);
		if ( ( ! $direct_authorization && ! $reconcile_authorization && ! $continuation_authorization && ! $host_authorization ) || ! hash_equals( $authorization_confirmation, $context_confirmation ) ) {
			return new WP_Error( 'mad4b_candidate_binding_confirmation_context_invalid', 'Candidate binding audit context authorization/confirmation is invalid.' );
		}
		return $context;
	}

	private static function candidate_binding_audit( $event, array $context, array $extra = array(), $status = 'ok', $join_transaction = false ) {
		if ( ! class_exists( 'MAD4B_SCP_Audit' ) ) return new WP_Error( 'mad4b_candidate_binding_audit_unavailable', 'Append-only audit is unavailable.' );
		return MAD4B_SCP_Audit::record( $event, array_merge( $context, $extra ), $status, (bool) $join_transaction );
	}

	private static function authority_option_from_database( $for_update = false ) {
		global $wpdb;
		$sql = "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s" . ( $for_update ? ' FOR UPDATE' : '' );
		$raw = $wpdb->get_var( $wpdb->prepare( $sql, self::OPTION ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		if ( null === $raw ) return new WP_Error( 'mad4b_candidate_binding_authority_option_missing', 'Persisted governed-write authority option is missing.' );
		$value = maybe_unserialize( $raw );
		if ( ! is_array( $value ) || ! isset( $value['contract'] ) || self::CONTRACT !== (string) $value['contract'] ) {
			return new WP_Error( 'mad4b_candidate_binding_authority_option_invalid', 'Persisted governed-write authority option is invalid.' );
		}
		return $value;
	}

	private static function reset_authority_option_cache( array $status = array() ) {
		wp_cache_delete( self::OPTION, 'options' );
		wp_cache_delete( 'alloptions', 'options' );
		self::$status = $status;
	}

	private static function rollback_candidate_binding_transaction( array $before, array $context, $reason, array $extra = array() ) {
		global $wpdb;
		$rolled_back = false !== $wpdb->query( 'ROLLBACK' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		if ( class_exists( 'MAD4B_SCP_Audit' ) && method_exists( 'MAD4B_SCP_Audit', 'transaction_rolled_back' ) ) MAD4B_SCP_Audit::transaction_rolled_back();
		self::reset_authority_option_cache( $before );
		$rollback = self::candidate_binding_audit(
			'mad4b/staging-write-candidate-binding-rollback',
			$context,
			array_merge(
				array(
					'state' => 'rollback',
					'reason' => sanitize_key( (string) $reason ),
					'database_transaction_rolled_back' => $rolled_back,
					'mutation_performed' => false,
					'binding_mutation_performed' => false,
					'grant_mutation_performed' => false,
					'subject_mutation_performed' => false,
					'agent_mutation_performed' => false,
					'reconcile_called' => false,
					'production_mutation' => self::production_environment(),
				),
				$extra
			),
			'error',
			false
		);
		return array(
			'database_transaction_rolled_back' => $rolled_back,
			'rollback_audit_recorded' => ! is_wp_error( $rollback ),
		);
	}

	private static function commit_candidate_binding_transaction( array $committed_status = array() ) {
		global $wpdb;
		$committed = false !== $wpdb->query( 'COMMIT' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		if ( ! $committed ) return new WP_Error( 'mad4b_candidate_binding_commit_failed', 'Candidate binding transaction could not be committed.' );
		// The authority option is written directly inside the SQL transaction so
		// persistent object caches cannot expose uncommitted binding state. Only
		// after COMMIT do we invalidate the option cache, before audit dispatch.
		if ( ! empty( $committed_status ) ) self::reset_authority_option_cache( $committed_status );
		if ( class_exists( 'MAD4B_SCP_Audit' ) && method_exists( 'MAD4B_SCP_Audit', 'transaction_committed' ) ) MAD4B_SCP_Audit::transaction_committed();
		return true;
	}

	public static function bind_candidate_identity( $source_commit_sha, $build_fingerprint, $context = array() ) {
		global $wpdb;
		$source_commit_sha = strtolower( trim( (string) $source_commit_sha ) );
		$build_fingerprint = strtolower( trim( (string) $build_fingerprint ) );
		if ( 1 !== preg_match( '/^[a-f0-9]{40}$/', $source_commit_sha ) || 1 !== preg_match( '/^[a-f0-9]{64}$/', $build_fingerprint ) ) {
			return new WP_Error( 'mad4b_write_authority_candidate_invalid', 'Exact source commit and build fingerprint are required to bind write authority.' );
		}
		$current = self::current_candidate_identity();
		if ( empty( $current['available'] )
			|| ! hash_equals( (string) $current['source_commit_sha'], $source_commit_sha )
			|| ! hash_equals( (string) $current['build_fingerprint'], $build_fingerprint )
			|| empty( $current['package_manifest_digest'] )
			|| empty( $current['artifact_identity'] ) ) {
			return new WP_Error( 'mad4b_write_authority_candidate_mismatch', 'Current package candidate does not match the reviewed reconciliation candidate.' );
		}
		$context = self::normalize_candidate_binding_context( $context, $current );
		if ( is_wp_error( $context ) ) return $context;

		// The reviewed write snapshot must already be zero-drift before the
		// candidate-binding primitive opens a transaction. A second in-transaction
		// reconciliation_plan() comparison below protects against TOCTOU changes.
		$reviewed_write_snapshot = isset( $context['write_snapshot'] ) && is_array( $context['write_snapshot'] ) ? $context['write_snapshot'] : array();
		foreach ( array(
			'exact_grants_missing_count',
			'stale_allow_grants_count',
			'unreviewed_stale_allow_grants_count',
			'broad_environment_grants_count',
			'duplicate_exact_allow_grants_count',
			'current_agent_wildcard_grants',
			'global_registry_wildcard_grants',
		) as $clean_field ) {
			if ( ! array_key_exists( $clean_field, $reviewed_write_snapshot ) || 0 !== (int) $reviewed_write_snapshot[ $clean_field ] ) {
				return new WP_Error(
					'mad4b_candidate_binding_write_snapshot_not_clean',
					'Candidate binding primitive requires a zero-drift reviewed write snapshot.',
					array(
						'field' => $clean_field,
						'value' => isset( $reviewed_write_snapshot[ $clean_field ] ) ? $reviewed_write_snapshot[ $clean_field ] : null,
					)
				);
			}
		}

		$audit_status = class_exists( 'MAD4B_SCP_Audit' ) ? MAD4B_SCP_Audit::storage_status() : array( 'ready' => false );
		if ( empty( $audit_status['ready'] ) || empty( $audit_status['head_initialized'] ) ) return new WP_Error( 'mad4b_candidate_binding_audit_required', 'Ready initialized append-only audit storage is required by the binding primitive.' );
		if ( ! class_exists( 'MAD4B_SCP_Audit_Integrity' ) || ! MAD4B_SCP_Audit_Integrity::transactional_table( $wpdb->options ) ) {
			return new WP_Error( 'mad4b_candidate_binding_transactional_options_required', 'Candidate binding requires transactional WordPress option storage.' );
		}
		if ( class_exists( 'MAD4B_SCP_Budgets' ) && method_exists( 'MAD4B_SCP_Budgets', 'transaction_is_open' ) && MAD4B_SCP_Budgets::transaction_is_open() ) {
			return new WP_Error( 'mad4b_candidate_binding_nested_transaction_denied', 'Candidate binding cannot run inside another governed database transaction.' );
		}

		$started = $wpdb->query( 'START TRANSACTION' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		if ( false === $started ) return new WP_Error( 'mad4b_candidate_binding_transaction_start_failed', 'Candidate binding transaction could not be started.' );
		$transaction_open = true;
		$before = array();

		try {
			$locked = self::authority_option_from_database( true );
			if ( is_wp_error( $locked ) ) {
				$wpdb->query( 'ROLLBACK' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
				$transaction_open = false;
				if ( method_exists( 'MAD4B_SCP_Audit', 'transaction_rolled_back' ) ) MAD4B_SCP_Audit::transaction_rolled_back();
				return $locked;
			}
			$before = $locked;
			self::$status = $locked;
			if ( empty( $locked['ready'] ) || empty( $locked['write_inventory_fingerprint'] ) || empty( $locked['agent_public_id'] ) ) {
				$wpdb->query( 'ROLLBACK' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
				$transaction_open = false;
				if ( method_exists( 'MAD4B_SCP_Audit', 'transaction_rolled_back' ) ) MAD4B_SCP_Audit::transaction_rolled_back();
				return new WP_Error( 'mad4b_write_authority_not_ready_for_candidate_binding', 'Write authority must be reconciled before binding the exact package candidate.' );
			}

			if ( 'self_update_continuation' === ( $context['operation_basis']['source'] ?? '' ) ) {
				$verified = MAD4B_SCP_Post_Update_Continuation::validate_binding_context( $context, $current );
				if ( is_wp_error( $verified ) ) { self::rollback_candidate_binding_transaction( $before, $context, 'continuation_fence_lost' ); $transaction_open = false; return $verified; }
			}
			$before_binding = self::candidate_binding_snapshot( $locked );
			$binding = self::candidate_binding_status();
			$write_snapshot = $context['write_snapshot'];
			$plan_before = self::reconciliation_plan();
			$clean_fields = array(
				'exact_grants_missing_count',
				'stale_allow_grants_count',
				'unreviewed_stale_allow_grants_count',
				'broad_environment_grants_count',
				'duplicate_exact_allow_grants_count',
				'current_agent_wildcard_grants',
				'global_registry_wildcard_grants',
			);
			$clean_snapshot = is_array( $plan_before );
			if ( $clean_snapshot ) {
				foreach ( $clean_fields as $clean_field ) {
					if ( ! array_key_exists( $clean_field, $write_snapshot )
						|| ! array_key_exists( $clean_field, $plan_before )
						|| 0 !== (int) $write_snapshot[ $clean_field ]
						|| 0 !== (int) $plan_before[ $clean_field ] ) {
						$clean_snapshot = false;
						break;
					}
				}
			}
			if ( ! $clean_snapshot
				|| (int) $plan_before['write_tool_count'] !== (int) $write_snapshot['write_tool_count']
				|| ! hash_equals( (string) $plan_before['write_inventory_fingerprint'], (string) $write_snapshot['write_inventory_fingerprint'] )
				|| ! hash_equals( (string) $plan_before['grant_rows_fingerprint'], (string) $write_snapshot['grant_rows_fingerprint'] ) ) {
				$wpdb->query( 'ROLLBACK' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
				$transaction_open = false;
				if ( method_exists( 'MAD4B_SCP_Audit', 'transaction_rolled_back' ) ) MAD4B_SCP_Audit::transaction_rolled_back();
				return new WP_Error( 'mad4b_candidate_binding_primitive_snapshot_drift', 'Write/grant snapshot changed before the candidate-binding primitive.' );
			}

			if ( ! empty( $binding['match'] ) ) {
				if ( ! self::effective() || (int) $plan_before['exact_grants_existing'] !== (int) $write_snapshot['write_tool_count'] ) {
					$rollback = self::rollback_candidate_binding_transaction( $before, $context, 'noop_postcondition_failed', array( 'previous_binding' => $before_binding ) );
					$transaction_open = false;
					return new WP_Error( 'mad4b_candidate_binding_noop_postcondition_failed', 'Matching candidate binding is not effective.', $rollback );
				}
				$noop = self::candidate_binding_audit( 'mad4b/staging-write-candidate-binding-noop', $context, array(
					'state' => 'already_bound',
					'idempotent' => true,
					'mutation_performed' => false,
					'binding_mutation_performed' => false,
					'grant_mutation_performed' => false,
					'subject_mutation_performed' => false,
					'agent_mutation_performed' => false,
					'reconcile_called' => false,
					'production_mutation' => self::production_environment(),
					'previous_binding' => $before_binding,
					'new_binding' => $before_binding,
					'candidate_binding_match' => true,
					'effective_before' => true,
					'effective_after' => true,
				), 'ok', true );
				if ( is_wp_error( $noop ) ) {
					$rollback = self::rollback_candidate_binding_transaction( $before, $context, 'noop_audit_failed', array( 'previous_binding' => $before_binding ) );
					$transaction_open = false;
					return new WP_Error( 'mad4b_candidate_binding_noop_audit_failed', 'Idempotent candidate-binding evidence could not be committed.', $rollback );
				}
			if ( 'self_update_continuation' === ( $context['operation_basis']['source'] ?? '' ) ) {
				$consumed = MAD4B_SCP_Post_Update_Continuation::consume_binding_context( $context );
				if ( is_wp_error( $consumed ) ) { self::rollback_candidate_binding_transaction( $before, $context, 'continuation_consume_failed' ); $transaction_open = false; return $consumed; }
			}
				$commit = self::commit_candidate_binding_transaction( $before );
				if ( is_wp_error( $commit ) ) {
					$rollback = self::rollback_candidate_binding_transaction( $before, $context, 'noop_commit_failed', array( 'previous_binding' => $before_binding ) );
					$transaction_open = false;
					return new WP_Error( 'mad4b_candidate_binding_noop_commit_failed', 'Idempotent candidate-binding evidence could not be committed.', $rollback );
				}
				$transaction_open = false;
				return array(
					'contract' => 'mad4b.staging-write-candidate-binding.v2',
					'operation_id' => (string) $context['operation_id'],
					'state' => 'already_bound',
					'idempotent' => true,
					'mutation_performed' => false,
					'binding_mutation_performed' => false,
					'previous_binding' => $before_binding,
					'new_binding' => $before_binding,
					'effective' => true,
					'write_tool_count' => (int) $plan_before['write_tool_count'],
					'exact_grants_existing' => (int) $plan_before['exact_grants_existing'],
					'write_inventory_fingerprint' => (string) $plan_before['write_inventory_fingerprint'],
					'grant_rows_fingerprint' => (string) $plan_before['grant_rows_fingerprint'],
				);
			}

			$effective_before = self::effective();
			$intent = self::candidate_binding_audit( 'mad4b/staging-write-candidate-binding-authorized', $context, array(
				'state' => 'authorized',
				'mutation_performed' => false,
				'binding_mutation_performed' => false,
				'grant_mutation_performed' => false,
				'subject_mutation_performed' => false,
				'agent_mutation_performed' => false,
				'reconcile_called' => false,
				'production_mutation' => self::production_environment(),
				'previous_binding' => $before_binding,
				'target_binding' => $context['target_binding'],
				'effective_before' => $effective_before,
			), 'ok', true );
			if ( is_wp_error( $intent ) ) {
				$rollback = self::rollback_candidate_binding_transaction( $before, $context, 'authorization_audit_failed', array( 'previous_binding' => $before_binding ) );
				$transaction_open = false;
				return new WP_Error( 'mad4b_candidate_binding_intent_audit_failed', 'Candidate binding authorization evidence could not be appended before mutation.', $rollback );
			}

			$next = $locked;
			$next['candidate_binding_contract'] = self::CANDIDATE_BINDING_CONTRACT;
			$next['source_commit_sha'] = $source_commit_sha;
			$next['build_fingerprint'] = $build_fingerprint;
			$next['package_manifest_digest'] = (string) $current['package_manifest_digest'];
			$next['artifact_identity'] = (string) $current['artifact_identity'];
			$next['candidate_bound_at'] = gmdate( 'c' );
			unset( $next['candidate_binding_invalidated'] );
			$updated = $wpdb->update(
				$wpdb->options,
				array( 'option_value' => maybe_serialize( $next ) ),
				array( 'option_name' => self::OPTION ),
				array( '%s' ),
				array( '%s' )
			); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$stored = self::authority_option_from_database( false );
			$persisted_ok = ! is_wp_error( $stored )
				&& isset( $stored['source_commit_sha'], $stored['build_fingerprint'], $stored['package_manifest_digest'], $stored['artifact_identity'] )
				&& hash_equals( $source_commit_sha, (string) $stored['source_commit_sha'] )
				&& hash_equals( $build_fingerprint, (string) $stored['build_fingerprint'] )
				&& hash_equals( (string) $current['package_manifest_digest'], (string) $stored['package_manifest_digest'] )
				&& hash_equals( (string) $current['artifact_identity'], (string) $stored['artifact_identity'] );
			if ( false === $updated || ! $persisted_ok ) {
				$rollback = self::rollback_candidate_binding_transaction( $before, $context, 'persist_failed', array( 'previous_binding' => $before_binding ) );
				$transaction_open = false;
				return new WP_Error( 'mad4b_write_authority_candidate_persist_failed', 'Exact four-part package candidate binding could not be persisted.', $rollback );
			}
			self::$status = $stored;

			$after_plan = self::reconciliation_plan();
			$after_binding_status = self::candidate_binding_status();
			$post_ok = is_array( $after_plan )
				&& ! empty( $after_binding_status['match'] )
				&& 'complete' === ( isset( $after_binding_status['identity_completeness'] ) ? (string) $after_binding_status['identity_completeness'] : '' )
				&& (int) $after_plan['write_tool_count'] === (int) $write_snapshot['write_tool_count']
				&& (int) $after_plan['exact_grants_existing'] === (int) $write_snapshot['write_tool_count']
				&& 0 === (int) $after_plan['exact_grants_missing_count']
				&& 0 === (int) $after_plan['stale_allow_grants_count']
				&& 0 === (int) $after_plan['unreviewed_stale_allow_grants_count']
				&& 0 === (int) $after_plan['broad_environment_grants_count']
				&& 0 === (int) $after_plan['duplicate_exact_allow_grants_count']
				&& 0 === (int) $after_plan['current_agent_wildcard_grants']
				&& 0 === (int) $after_plan['global_registry_wildcard_grants']
				&& hash_equals( (string) $after_plan['write_inventory_fingerprint'], (string) $write_snapshot['write_inventory_fingerprint'] )
				&& hash_equals( (string) $after_plan['grant_rows_fingerprint'], (string) $write_snapshot['grant_rows_fingerprint'] )
				&& self::effective();
			if ( ! $post_ok ) {
				$rollback = self::rollback_candidate_binding_transaction( $before, $context, 'postcondition_failed', array( 'previous_binding' => $before_binding ) );
				$transaction_open = false;
				return new WP_Error( 'mad4b_candidate_binding_primitive_postcondition_failed', 'Candidate-binding primitive postconditions failed; database transaction was rolled back.', $rollback );
			}

			if ( 'self_update_continuation' === ( $context['operation_basis']['source'] ?? '' ) ) {
				$consumed = MAD4B_SCP_Post_Update_Continuation::consume_binding_context( $context );
				if ( is_wp_error( $consumed ) ) { self::rollback_candidate_binding_transaction( $before, $context, 'continuation_consume_failed' ); $transaction_open = false; return $consumed; }
			}
			$new_binding = self::candidate_binding_snapshot( $stored );
			$completion = self::candidate_binding_audit( 'mad4b/staging-write-candidate-binding-complete', $context, array(
				'state' => 'bound',
				'idempotent' => false,
				'mutation_performed' => true,
				'binding_mutation_performed' => true,
				'grant_mutation_performed' => false,
				'subject_mutation_performed' => false,
				'agent_mutation_performed' => false,
				'reconcile_called' => false,
				'production_mutation' => self::production_environment(),
				'previous_binding' => $before_binding,
				'new_binding' => $new_binding,
				'candidate_binding_match' => true,
				'effective_before' => $effective_before,
				'effective_after' => true,
			), 'ok', true );
			if ( is_wp_error( $completion ) ) {
				$rollback = self::rollback_candidate_binding_transaction( $before, $context, 'completion_audit_failed', array( 'previous_binding' => $before_binding, 'attempted_binding' => $new_binding ) );
				$transaction_open = false;
				return new WP_Error( 'mad4b_candidate_bind_completion_audit_failed', 'Candidate binding completion audit failed; database transaction was rolled back.', $rollback );
			}

			$commit = self::commit_candidate_binding_transaction( $stored );
			if ( is_wp_error( $commit ) ) {
				$rollback = self::rollback_candidate_binding_transaction( $before, $context, 'commit_failed', array( 'previous_binding' => $before_binding, 'attempted_binding' => $new_binding ) );
				$transaction_open = false;
				return new WP_Error( 'mad4b_candidate_binding_commit_failed', 'Candidate binding transaction failed to commit.', $rollback );
			}
			$transaction_open = false;

			return array(
				'contract' => 'mad4b.staging-write-candidate-binding.v2',
				'operation_id' => (string) $context['operation_id'],
				'state' => 'bound',
				'idempotent' => false,
				'mutation_performed' => true,
				'binding_mutation_performed' => true,
				'grant_mutation_performed' => false,
				'subject_mutation_performed' => false,
				'agent_mutation_performed' => false,
				'reconcile_called' => false,
				'production_mutation' => self::production_environment(),
				'previous_binding' => $before_binding,
				'new_binding' => $new_binding,
				'effective' => true,
				'write_tool_count' => (int) $after_plan['write_tool_count'],
				'exact_grants_existing' => (int) $after_plan['exact_grants_existing'],
				'write_inventory_fingerprint' => (string) $after_plan['write_inventory_fingerprint'],
				'grant_rows_fingerprint' => (string) $after_plan['grant_rows_fingerprint'],
			);
		} finally {
			if ( $transaction_open ) {
				$wpdb->query( 'ROLLBACK' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
				if ( class_exists( 'MAD4B_SCP_Audit' ) && method_exists( 'MAD4B_SCP_Audit', 'transaction_rolled_back' ) ) MAD4B_SCP_Audit::transaction_rolled_back();
				if ( ! empty( $before ) ) self::reset_authority_option_cache( $before );
			}
		}
	}

	private static function current_candidate_identity() {
		if ( null !== self::$candidate_identity ) return self::$candidate_identity;
		$base = array(
			'available' => false,
			'source_commit_sha' => '',
			'build_fingerprint' => '',
			'package_manifest_digest' => '',
			'artifact_identity' => '',
		);
		$path = defined( 'MAD4B_SCP_DIR' ) ? MAD4B_SCP_DIR . 'MAD4B-BUILD-PROVENANCE.json' : '';
		$base['manifest_present'] = '' !== $path && ( file_exists( $path ) || is_link( $path ) );
		if ( '' === $path || ! is_readable( $path ) ) return self::$candidate_identity = $base;
		$raw = file_get_contents( $path );
		$data = is_string( $raw ) ? json_decode( $raw, true ) : null;
		if ( ! is_array( $data ) ) return self::$candidate_identity = $base;
		$sha = isset( $data['source_commit_sha'] ) ? strtolower( trim( (string) $data['source_commit_sha'] ) ) : '';
		$build = isset( $data['build_fingerprint'] ) ? strtolower( trim( (string) $data['build_fingerprint'] ) ) : '';
		if ( 1 !== preg_match( '/^[a-f0-9]{40}$/', $sha ) || 1 !== preg_match( '/^[a-f0-9]{64}$/', $build ) ) return self::$candidate_identity = $base;
		$base['available'] = true;
		$base['source_commit_sha'] = $sha;
		$base['build_fingerprint'] = $build;
		$base['package_manifest_digest'] = isset( $data['package_manifest_digest'] ) && 1 === preg_match( '/^[a-f0-9]{64}$/', (string) $data['package_manifest_digest'] ) ? strtolower( (string) $data['package_manifest_digest'] ) : '';
		$base['artifact_identity'] = isset( $data['artifact_identity'] ) ? sanitize_text_field( (string) $data['artifact_identity'] ) : '';
		return self::$candidate_identity = $base;
	}

	public static function write_tools() {
		if ( ! class_exists( 'MAD4B_SCP_Servers' ) ) return array();
		$tools = MAD4B_SCP_Servers::write_tools();
		$tools = array_values( array_unique( array_filter( array_map( 'strval', is_array( $tools ) ? $tools : array() ) ) ) );
		return array_values( array_diff( $tools, array( 'mad4b/database-raw-query' ) ) );
	}

	public static function is_write_ability( $ability_name ) {
		return in_array( (string) $ability_name, self::write_tools(), true );
	}

	public static function approval_ticket_from_input( $input ) {
		if ( ! is_array( $input ) || ! isset( $input[ self::APPROVAL_INPUT_KEY ] ) ) return '';
		return class_exists( 'MAD4B_SCP_Identifiers' )
			? MAD4B_SCP_Identifiers::approval_ticket_id( $input[ self::APPROVAL_INPUT_KEY ] )
			: '';
	}

	public static function context_receipt_from_input( $input ) {
		if ( ! is_array( $input ) || ! isset( $input[ self::CONTEXT_RECEIPT_INPUT_KEY ] ) || ! is_array( $input[ self::CONTEXT_RECEIPT_INPUT_KEY ] ) ) return array();
		return $input[ self::CONTEXT_RECEIPT_INPUT_KEY ];
	}

	public static function authorization_input( $input, $ability_name = '' ) {
		if ( ! is_array( $input ) ) return $input;
		$clean = $input;
		unset( $clean[ self::APPROVAL_INPUT_KEY ] );
		$filtered = apply_filters(
			'mad4b_scp_authorization_input',
			$clean,
			(string) $ability_name,
			$input
		);
		return is_array( $filtered ) ? $filtered : $clean;
	}

	public static function provider_input( $input ) {
		$clean = self::authorization_input( $input );
		if ( is_array( $clean ) ) unset( $clean[ self::CONTEXT_RECEIPT_INPUT_KEY ] );
		return $clean;
	}

	/**
	 * Narrow pre-binding bootstrap for the isolated acceptance target.
	 *
	 * This does not grant mutation authority. It only allows the stable ChatGPT
	 * transport to delegate this one exact ability to mad4b-write while the
	 * persisted authority is ready but stale against a newly deployed package.
	 * Central authorization still resolves the OAuth/NHI identity, exact grant,
	 * budget and audit path. A prior approval ticket is intentionally not required
	 * for this bootstrap operation because approval planning itself is candidate-
	 * bound and would otherwise recreate the same circular dependency.
	 */
	public static function candidate_bootstrap_status( $ability_name, $input = null ) {
		$ability_name = (string) $ability_name;
		$blockers = array();
		$input_binding_verified = false;
		$target = array();
		$binding = self::candidate_binding_status();
		$authority = self::raw_status();

		if ( self::CANDIDATE_BOOTSTRAP_ABILITY !== $ability_name ) $blockers[] = 'ability_not_bootstrap_allowlisted';
		if ( ! self::eligible() ) $blockers[] = 'write_authority_ineligible';
		if ( ! class_exists( 'MAD4B_SCP_Site_Profile' ) || ! MAD4B_SCP_Site_Profile::configured() ) {
			$blockers[] = 'site_profile_missing';
		} else {
			if ( 'staging' !== MAD4B_SCP_Site_Profile::current_environment() ) $blockers[] = 'environment_not_staging';
			if ( ! MAD4B_SCP_Site_Profile::origin_enrolled() || ! MAD4B_SCP_Site_Profile::site_urls_match_enrollment() ) $blockers[] = 'site_profile_origin_mismatch';
			if ( ! MAD4B_SCP_Site_Profile::write_enabled() ) $blockers[] = 'site_profile_write_disabled';
		}
		$mutation_gate = class_exists( 'MAD4B_SCP_Policy' ) && method_exists( 'MAD4B_SCP_Policy', 'mutation_gate_status' )
			? MAD4B_SCP_Policy::mutation_gate_status()
			: array( 'effective' => false );
		if ( empty( $mutation_gate['effective'] ) ) $blockers[] = 'mutation_gate_disabled';
		if ( empty( $authority['ready'] ) || ! empty( $authority['blocker'] ) ) $blockers[] = 'persisted_authority_not_ready';
		if ( empty( $authority['agent_public_id'] ) || 1 !== preg_match( '/^[a-f0-9-]{36}$/i', (string) $authority['agent_public_id'] ) ) $blockers[] = 'canonical_agent_missing';
		if ( empty( $authority['write_inventory_fingerprint'] ) || 1 !== preg_match( '/^[a-f0-9]{64}$/', (string) $authority['write_inventory_fingerprint'] ) ) $blockers[] = 'write_inventory_unbound';
		if ( ! empty( $authority['breakglass_included'] ) || in_array( 'mad4b/database-raw-query', self::write_tools(), true ) ) $blockers[] = 'breakglass_leak';
		if ( class_exists( 'MAD4B_SCP_Policy' ) && MAD4B_SCP_Policy::can_breakglass() ) $blockers[] = 'breakglass_enabled';

		if ( empty( $binding['required'] ) ) $blockers[] = 'candidate_binding_not_required';
		if ( ! empty( $binding['match'] ) ) $blockers[] = 'candidate_already_bound';
		$current_sha = isset( $binding['current_source_commit_sha'] ) ? strtolower( (string) $binding['current_source_commit_sha'] ) : '';
		$current_build = isset( $binding['current_build_fingerprint'] ) ? strtolower( (string) $binding['current_build_fingerprint'] ) : '';
		if ( 1 !== preg_match( '/^[a-f0-9]{40}$/', $current_sha ) || 1 !== preg_match( '/^[a-f0-9]{64}$/', $current_build ) ) $blockers[] = 'current_candidate_provenance_invalid';

		if ( is_array( $input ) ) {
			$expected_sha = isset( $input['expected_source_commit_sha'] ) ? strtolower( trim( (string) $input['expected_source_commit_sha'] ) ) : '';
			$expected_build = isset( $input['expected_build_fingerprint'] ) ? strtolower( trim( (string) $input['expected_build_fingerprint'] ) ) : '';
			$expected_revision = isset( $input['expected_revision'] ) ? absint( $input['expected_revision'] ) : 0;
			$expected_digest = isset( $input['expected_profile_digest'] ) ? strtolower( trim( (string) $input['expected_profile_digest'] ) ) : '';
			$current_revision = class_exists( 'MAD4B_SCP_Site_Profile' ) ? (int) MAD4B_SCP_Site_Profile::revision() : 0;
			$current_digest = class_exists( 'MAD4B_SCP_Site_Profile' ) ? strtolower( (string) MAD4B_SCP_Site_Profile::profile_digest() ) : '';
			if ( 1 !== preg_match( '/^[a-f0-9]{40}$/', $expected_sha ) || ! hash_equals( $current_sha, $expected_sha ) ) $blockers[] = 'candidate_input_sha_mismatch';
			if ( 1 !== preg_match( '/^[a-f0-9]{64}$/', $expected_build ) || ! hash_equals( $current_build, $expected_build ) ) $blockers[] = 'candidate_input_build_mismatch';
			if ( $expected_revision < 1 || $expected_revision !== $current_revision ) $blockers[] = 'candidate_input_revision_mismatch';
			if ( 1 !== preg_match( '/^[a-f0-9]{64}$/', $expected_digest ) || ! hash_equals( $current_digest, $expected_digest ) ) $blockers[] = 'candidate_input_profile_mismatch';
			$input_binding_verified = empty( array_intersect( $blockers, array( 'candidate_input_sha_mismatch', 'candidate_input_build_mismatch', 'candidate_input_revision_mismatch', 'candidate_input_profile_mismatch' ) ) );
		} else {
			$blockers[] = 'exact_bootstrap_input_required';
		}

		if ( class_exists( 'MAD4B_SCP_Agent_Registry' ) && class_exists( 'MAD4B_SCP_Schema' ) && MAD4B_SCP_Schema::is_ready() ) {
			$counts = MAD4B_SCP_Agent_Registry::counts();
			if ( ! empty( $counts['wildcard_grants'] ) ) $blockers[] = 'wildcard_grants_detected';
		} else {
			$blockers[] = 'grant_registry_unavailable';
		}

		$bootstrap_provider = null;
		if ( ! in_array( self::CANDIDATE_BOOTSTRAP_ABILITY, self::write_tools(), true ) ) $blockers[] = 'bootstrap_ability_not_runtime_eligible';
		if ( class_exists( 'MAD4B_SCP_Servers' ) ) {
			$bootstrap_provider = MAD4B_SCP_Servers::provider_for_ability( 'mad4b-write', self::CANDIDATE_BOOTSTRAP_ABILITY );
			if ( null === $bootstrap_provider ) $blockers[] = 'bootstrap_provider_unmounted';
			if ( ! MAD4B_SCP_Servers::ability_is_mounted( 'mad4b-write', self::CANDIDATE_BOOTSTRAP_ABILITY ) ) $blockers[] = 'bootstrap_ability_unmounted';
		} else {
			$blockers[] = 'server_registry_unavailable';
		}

		// Actual execution eligibility additionally proves the same OAuth/NHI and
		// exact ability/provider grant that central authorization will re-check.
		// Policy projection without an input remains read-only and does not require
		// an active bearer identity or a deep grant scan.
		if ( is_array( $input ) ) {
			// Candidate bootstrap is allowed to run before candidate binding and before
			// reconcilable grant cleanup, but it must never bypass unknown/stale
			// authority that the Full Staging composite classifies as non-reconcilable.
			// One bulk reconciliation snapshot keeps this execution-only exception
			// aligned with the canonical current grant truth.
			$bootstrap_write_plan = self::reconciliation_plan();
			if ( ! is_array( $bootstrap_write_plan ) ) {
				$blockers[] = 'bootstrap_write_reconciliation_unavailable';
			} elseif ( ! empty( $bootstrap_write_plan['unreviewed_stale_allow_grants_count'] ) ) {
				$blockers[] = 'bootstrap_unreviewed_stale_write_authority';
			}
			if ( ! class_exists( 'MAD4B_SCP_Identity_Context' ) || ! class_exists( 'MAD4B_SCP_Agent_Registry' ) ) {
				$blockers[] = 'bootstrap_identity_registry_unavailable';
			} else {
				$identity = MAD4B_SCP_Identity_Context::current();
				if ( is_wp_error( $identity ) || empty( $identity['authenticated'] ) || 'oauth2_bearer' !== ( isset( $identity['auth_method'] ) ? (string) $identity['auth_method'] : '' ) ) {
					$blockers[] = 'bootstrap_oauth_identity_required';
				} else {
					$agent = MAD4B_SCP_Agent_Registry::resolve_agent( $identity );
					if ( is_wp_error( $agent ) || empty( $agent['id'] ) || 'chatgpt-governed-write' !== ( isset( $agent['slug'] ) ? (string) $agent['slug'] : '' ) || 'staging' !== ( isset( $agent['environment'] ) ? (string) $agent['environment'] : '' ) ) {
						$blockers[] = 'bootstrap_canonical_agent_required';
					} elseif ( null === $bootstrap_provider ) {
						$blockers[] = 'bootstrap_exact_grant_provider_missing';
					} else {
						$grant = MAD4B_SCP_Agent_Registry::exact_grant( (int) $agent['id'], 'mad4b-write', self::CANDIDATE_BOOTSTRAP_ABILITY, sanitize_key( (string) $bootstrap_provider ) );
						if ( ! is_array( $grant ) || 'allow' !== ( isset( $grant['effect'] ) ? (string) $grant['effect'] : '' ) || 'staging' !== ( isset( $grant['environment'] ) ? (string) $grant['environment'] : '' ) ) $blockers[] = 'bootstrap_exact_nhi_grant_missing';
					}
				}
			}
		}

		if ( class_exists( 'MAD4B_SCP_Adapter_Registry' ) ) {
			$registry = MAD4B_SCP_Adapter_Registry::instance();
			$registry->register_defaults();
			$adapter = null;
			foreach ( $registry->all() as $candidate_adapter ) {
				if ( is_object( $candidate_adapter ) && method_exists( $candidate_adapter, 'id' ) && 'acceptance-target' === (string) $candidate_adapter->id() ) { $adapter = $candidate_adapter; break; }
			}
			if ( $adapter && method_exists( $adapter, 'target_status' ) ) {
				$target = $adapter->target_status();
				if ( is_wp_error( $target ) ) {
					$blockers[] = 'acceptance_target_status_error';
					$target = array( 'error_code' => $target->get_error_code() );
				} else {
					if ( ! empty( $target['exists'] ) ) $blockers[] = 'acceptance_target_already_exists';
					if ( empty( $target['safe_for_mutation_acceptance'] ) ) $blockers[] = 'acceptance_target_not_safe';
					if ( empty( $target['isolated'] ) ) $blockers[] = 'acceptance_target_not_isolated';
				}
			} else {
				$blockers[] = 'acceptance_target_adapter_unavailable';
			}
		} else {
			$blockers[] = 'adapter_registry_unavailable';
		}

		$blockers = array_values( array_unique( $blockers ) );
		$policy_blockers = array_values( array_diff( $blockers, array( 'exact_bootstrap_input_required' ) ) );
		return array(
			'contract' => self::CANDIDATE_BOOTSTRAP_CONTRACT,
			'ability' => $ability_name,
			'applicable' => self::CANDIDATE_BOOTSTRAP_ABILITY === $ability_name,
			'policy_available' => empty( $policy_blockers ),
			'allowed' => empty( $blockers ) && $input_binding_verified,
			'blockers' => $blockers,
			'input_binding_verified' => $input_binding_verified,
			'prior_approval_required' => false,
			'exact_nhi_grant_verified' => is_array( $input ) && ! in_array( 'bootstrap_exact_nhi_grant_missing', $blockers, true ) && ! in_array( 'bootstrap_exact_grant_provider_missing', $blockers, true ) && ! in_array( 'bootstrap_oauth_identity_required', $blockers, true ) && ! in_array( 'bootstrap_canonical_agent_required', $blockers, true ),
			'exact_nhi_grant_required_downstream' => true,
			'budget_required_downstream' => true,
			'audit_required_downstream' => true,
			'breakglass_allowed' => false,
			'candidate_binding_match' => ! empty( $binding['match'] ),
			'current_source_commit_sha' => $current_sha,
			'current_build_fingerprint' => $current_build,
			'acceptance_target' => is_array( $target ) ? $target : array(),
		);
	}

	public static function candidate_bootstrap_allowed( $ability_name, $input = null ) {
		$status = self::candidate_bootstrap_status( $ability_name, $input );
		return ! empty( $status['allowed'] );
	}


	public static function ai_review_delegation_status( $ability_name, $input = null, $identity = null ) {
		$ability_name = (string) $ability_name;
		$ai_ability = class_exists( 'MAD4B_SCP_Context_Authority' ) ? MAD4B_SCP_Context_Authority::AI_REVIEW_ABILITY : 'mad4b/context-ai-review';
		$blockers = array();
		$agent = array();
		$policy = class_exists( 'MAD4B_SCP_Context_Authority' ) ? MAD4B_SCP_Context_Authority::review_policy() : array();
		if ( $ai_ability !== $ability_name ) $blockers[] = 'ability_not_ai_review';
		if ( ! self::effective() ) $blockers[] = 'write_authority_not_effective';
		if ( ! self::is_write_ability( $ability_name ) ) $blockers[] = 'ai_review_not_runtime_eligible';
		if ( 'human_and_ai' !== ( isset( $policy['mode'] ) ? (string) $policy['mode'] : 'human_only' ) ) $blockers[] = 'ai_review_mode_disabled';
		$configured_agent = isset( $policy['ai_agent_public_id'] ) ? strtolower( trim( (string) $policy['ai_agent_public_id'] ) ) : '';
		if ( 1 !== preg_match( '/^[a-f0-9-]{36}$/', $configured_agent ) ) $blockers[] = 'ai_review_agent_unconfigured';
		if ( ! class_exists( 'MAD4B_SCP_Site_Profile' ) || ! method_exists( 'MAD4B_SCP_Site_Profile', 'current_environment' ) || 'staging' !== MAD4B_SCP_Site_Profile::current_environment() ) $blockers[] = 'ai_review_staging_only';
		if ( '' !== self::approval_ticket_from_input( $input ) ) $blockers[] = 'ai_review_approval_ticket_not_allowed';

		if ( ! is_array( $input ) ) {
			$blockers[] = 'ai_review_exact_input_required';
		} else {
			$asset_id = isset( $input['asset_id'] ) ? strtolower( trim( (string) $input['asset_id'] ) ) : '';
			$decision = isset( $input['decision'] ) ? sanitize_key( (string) $input['decision'] ) : '';
			$content_hash = isset( $input['expected_content_hash'] ) ? strtolower( trim( (string) $input['expected_content_hash'] ) ) : '';
			$revision = isset( $input['expected_registry_revision'] ) ? (int) $input['expected_registry_revision'] : -1;
			$authority_hash = isset( $input['expected_authority_manifest_fingerprint'] ) ? strtolower( trim( (string) $input['expected_authority_manifest_fingerprint'] ) ) : '';
			if ( 1 !== preg_match( '/^[a-f0-9]{64}$/', $asset_id ) ) $blockers[] = 'ai_review_asset_id_invalid';
			if ( ! in_array( $decision, array( 'approve', 'needs_changes', 'reject' ), true ) ) $blockers[] = 'ai_review_decision_invalid';
			if ( 1 !== preg_match( '/^[a-f0-9]{64}$/', $content_hash ) ) $blockers[] = 'ai_review_content_hash_invalid';
			if ( $revision < 0 ) $blockers[] = 'ai_review_registry_revision_invalid';
			if ( 1 !== preg_match( '/^[a-f0-9]{64}$/', $authority_hash ) ) $blockers[] = 'ai_review_authority_fingerprint_invalid';
			foreach ( array( 'category', 'authority_class', 'required', 'required_scope_confirmed', 'quality_mode', 'quality_score' ) as $forbidden_key ) {
				if ( array_key_exists( $forbidden_key, $input ) ) $blockers[] = 'ai_review_governance_mutation_forbidden';
			}
		}

		if ( null === $identity ) {
			if ( ! class_exists( 'MAD4B_SCP_Identity_Context' ) ) $blockers[] = 'ai_review_identity_unavailable';
			else {
				$identity = MAD4B_SCP_Identity_Context::current();
				if ( is_wp_error( $identity ) ) { $blockers[] = 'ai_review_identity_unavailable'; $identity = array(); }
			}
		}
		if ( ! is_array( $identity ) || empty( $identity['authenticated'] ) || 'oauth2_bearer' !== ( isset( $identity['auth_method'] ) ? (string) $identity['auth_method'] : '' ) ) {
			$blockers[] = 'ai_review_oauth_identity_required';
		} elseif ( ! class_exists( 'MAD4B_SCP_Agent_Registry' ) ) {
			$blockers[] = 'ai_review_agent_registry_unavailable';
		} else {
			$agent = MAD4B_SCP_Agent_Registry::resolve_agent( $identity );
			if ( is_wp_error( $agent ) || empty( $agent['id'] ) || empty( $agent['public_id'] ) ) {
				$blockers[] = 'ai_review_agent_unresolved';
				$agent = array();
			} else {
				if ( '' === $configured_agent || ! hash_equals( $configured_agent, (string) $agent['public_id'] ) ) $blockers[] = 'ai_review_agent_mismatch';
				if ( 'enabled' !== ( isset( $agent['status'] ) ? (string) $agent['status'] : '' ) || 'staging' !== ( isset( $agent['environment'] ) ? (string) $agent['environment'] : '' ) ) $blockers[] = 'ai_review_agent_ineligible';
				$profile_agent_slug = class_exists( 'MAD4B_SCP_Site_Profile' ) && method_exists( 'MAD4B_SCP_Site_Profile', 'agent_slug' ) ? sanitize_key( (string) MAD4B_SCP_Site_Profile::agent_slug() ) : '';
				if ( '' === $profile_agent_slug || $profile_agent_slug !== sanitize_key( isset( $agent['slug'] ) ? (string) $agent['slug'] : '' ) ) $blockers[] = 'ai_review_agent_not_profile_owned';
				$grant = MAD4B_SCP_Agent_Registry::exact_grant( (int) $agent['id'], 'mad4b-write', $ai_ability, 'core' );
				if ( ! is_array( $grant ) || 'allow' !== ( isset( $grant['effect'] ) ? (string) $grant['effect'] : '' ) || 'staging' !== ( isset( $grant['environment'] ) ? (string) $grant['environment'] : '' ) ) $blockers[] = 'ai_review_exact_nhi_grant_missing';
			}
		}
		$blockers = array_values( array_unique( $blockers ) );
		return array(
			'contract' => 'mad4b.context-ai-review-standing-delegation.v1',
			'ability' => $ai_ability,
			'applicable' => $ai_ability === $ability_name,
			'allowed' => empty( $blockers ),
			'blockers' => $blockers,
			'configured_agent_public_id' => $configured_agent,
			'resolved_agent_public_id' => isset( $agent['public_id'] ) ? (string) $agent['public_id'] : '',
			'prior_approval_required' => false,
			'exact_nhi_grant_required' => true,
			'candidate_binding_required' => true,
			'budget_required' => true,
			'audit_required' => true,
			'governance_metadata_mutation_allowed' => false,
			'production_authorized' => false,
		);
	}

	public static function ai_review_delegation_allowed( $ability_name, $input = null, $identity = null ) {
		$status = self::ai_review_delegation_status( $ability_name, $input, $identity );
		return ! empty( $status['allowed'] );
	}

	/**
	 * Allow the compact ChatGPT write dispatcher to cross OAuth scope evaluation
	 * only when its exact target is a current mad4b-write ability with a matching
	 * live input schema. This is transport delegation, not target authority:
	 * the nested target execution still performs its own exact NHI grant,
	 * approval/bounded exception, budget, policy, commit-guard and audit checks.
	 */
	private static function write_dispatch_scope_delegation_allowed( $server_id, $input ) {
		$server_id = sanitize_key( (string) $server_id );
		if ( 'mad4b-chatgpt' !== $server_id || ! self::effective() ) return false;
		if ( ! class_exists( 'MAD4B_SCP_Transport_Context' ) || 'mad4b-chatgpt' !== MAD4B_SCP_Transport_Context::current_server_id() ) return false;
		if ( ! is_array( $input ) ) return false;

		$target_ability = isset( $input['ability_name'] ) ? trim( (string) $input['ability_name'] ) : '';
		if ( '' === $target_ability || in_array( $target_ability, array( 'mad4b/write-execute', 'mad4b/enrollment-execute', 'mad4b/database-raw-query' ), true ) ) return false;
		if ( ! self::is_write_ability( $target_ability ) ) return false;
		if ( ! class_exists( 'MAD4B_SCP_Servers' ) || null === MAD4B_SCP_Servers::provider_for_ability( 'mad4b-write', $target_ability ) ) return false;

		if ( ! function_exists( 'wp_has_ability' ) || ! function_exists( 'wp_get_ability' ) || ! wp_has_ability( $target_ability ) ) return false;
		$ability = wp_get_ability( $target_ability );
		if ( ! is_object( $ability ) || ! method_exists( $ability, 'get_input_schema' ) || ! method_exists( $ability, 'get_meta' ) ) return false;
		$meta = $ability->get_meta();
		$annotations = isset( $meta['annotations'] ) && is_array( $meta['annotations'] ) ? $meta['annotations'] : array();
		if ( ! array_key_exists( 'readonly', $annotations ) || false !== $annotations['readonly'] ) return false;

		$expected_schema_sha256 = isset( $input['expected_input_schema_sha256'] ) ? strtolower( trim( (string) $input['expected_input_schema_sha256'] ) ) : '';
		if ( 1 !== preg_match( '/^[a-f0-9]{64}$/', $expected_schema_sha256 ) ) return false;
		$encoded_schema = wp_json_encode( $ability->get_input_schema(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		if ( false === $encoded_schema ) return false;
		$actual_schema_sha256 = hash( 'sha256', $encoded_schema );
		return hash_equals( $actual_schema_sha256, $expected_schema_sha256 );
	}

	public static function remote_scope_delegation_allowed( array $identity, $server_id, $ability_name, $input ) {
		$bootstrap = self::candidate_bootstrap_allowed( $ability_name, $input );
		$server_id = sanitize_key( (string) $server_id );
		if ( empty( $identity['authenticated'] ) || 'oauth2_bearer' !== ( isset( $identity['auth_method'] ) ? (string) $identity['auth_method'] : '' ) ) return false;
		$scopes = isset( $identity['token_scopes'] ) && is_array( $identity['token_scopes'] ) ? $identity['token_scopes'] : array();
		if ( ! in_array( 'mad4b:read', $scopes, true ) ) return false;

		// The compact ChatGPT mutation transport has its own exact Staging NHI grant.
		// Its OAuth bearer intentionally carries identity/read scope rather than a
		// generic write scope. Permit only an exact, schema-bound dispatch to a
		// currently mounted mad4b-write target; the target then authorizes itself.
		if ( 'mad4b/write-execute' === (string) $ability_name ) {
			return self::write_dispatch_scope_delegation_allowed( $server_id, $input );
		}

		// approval-plan is declared on mad4b-admin but, when invoked through the
		// compact ChatGPT write dispatcher, central authorization may resolve the
		// exact external-write candidate onto mad4b-write before scope evaluation.
		// Accept only those two planner identities here. The dedicated planning
		// guard still binds the target itself to mad4b-write, the exact governed
		// agent/provider/candidate, Context preflight and mutation-class tickets.
		if ( class_exists( 'MAD4B_SCP_Staging_Write_Planning_Guard' ) && MAD4B_SCP_Staging_Write_Planning_Guard::ABILITY === (string) $ability_name ) {
			if ( ! in_array( $server_id, array( 'mad4b-admin', 'mad4b-write' ), true ) || ! self::effective() ) return false;
			$canonical = MAD4B_SCP_Staging_Write_Planning_Guard::canonicalize_remote_plan_input( $input );
			if ( is_wp_error( $canonical ) ) return false;
			$guard = MAD4B_SCP_Staging_Write_Planning_Guard::validate_remote_plan_input( $canonical );
			return ! is_wp_error( $guard );
		}

		// Exact nested write-dispatch scope delegation is transport-only. Once
		// write-execute has bound a specific target/schema request-locally, allow
		// that target to cross the OAuth scope boundary without requiring its
		// approval ticket to exist first. NHI, approval, budget, policy and commit
		// guards still execute independently inside the target authorization path.
		if ( 'mad4b-write' === $server_id
			&& class_exists( 'MAD4B_SCP_Transport_Context' )
			&& method_exists( 'MAD4B_SCP_Transport_Context', 'bounded_write_dispatch_active_for' )
			&& MAD4B_SCP_Transport_Context::bounded_write_dispatch_active_for( $ability_name ) ) {
			return self::effective() && self::is_write_ability( $ability_name );
		}

		if ( 'mad4b-write' !== $server_id ) return false;
		$production = 'production' === self::current_environment();
		if ( ! $production && $bootstrap ) return true;
		if ( ! $production && self::ai_review_delegation_allowed( $ability_name, $input, $identity ) ) return true;
		if ( class_exists( 'MAD4B_SCP_AI_Approval' ) && MAD4B_SCP_AI_Approval::delegation_allowed( $ability_name, $input, $identity ) ) return true;
		if ( ! self::effective() || ! self::is_write_ability( $ability_name ) ) return false;
		return '' !== self::approval_ticket_from_input( $input );
	}

	public static function force_remote_write_approval( $required, $ability_name, $provider, $input ) {
		if ( $required ) return true;
		if ( ! self::is_write_ability( $ability_name ) ) return $required;
		if ( ! class_exists( 'MAD4B_SCP_OAuth_Resource_Bridge' ) || ! MAD4B_SCP_OAuth_Resource_Bridge::verified_bearer_active() ) return $required;
		$current = class_exists( 'MAD4B_SCP_Transport_Context' ) ? MAD4B_SCP_Transport_Context::current_server_id() : '';
		if ( ! in_array( $current, array( 'mad4b-chatgpt', 'mad4b-write' ), true ) ) return $required;
		if ( 'production' === self::current_environment() ) {
			if ( class_exists( 'MAD4B_SCP_AI_Approval' ) && MAD4B_SCP_AI_Approval::delegation_allowed( $ability_name, $input ) ) return false;
			return self::effective() ? true : $required;
		}
		if ( self::candidate_bootstrap_allowed( $ability_name, $input ) ) return false;
		if ( self::ai_review_delegation_allowed( $ability_name, $input ) ) return false;
		if ( class_exists( 'MAD4B_SCP_AI_Approval' ) && MAD4B_SCP_AI_Approval::delegation_allowed( $ability_name, $input ) ) return false;
		return self::effective() ? true : $required;
	}

	public static function augment_write_ability( $args, $name ) {
		if ( ! is_array( $args ) || 'mad4b/approval-plan' === (string) $name ) return $args;
		$meta = isset( $args['meta'] ) && is_array( $args['meta'] ) ? $args['meta'] : array();
		$annotations = isset( $meta['annotations'] ) && is_array( $meta['annotations'] ) ? $meta['annotations'] : array();
		if ( ! array_key_exists( 'readonly', $annotations ) || false !== $annotations['readonly'] ) return $args;
		$mcp = isset( $meta['mcp'] ) && is_array( $meta['mcp'] ) ? $meta['mcp'] : array();
		$mcp_surface = isset( $mcp['surface'] ) ? sanitize_key( (string) $mcp['surface'] ) : '';
		// Bounded Enrollment has its own Staging-only authority plane: exact OAuth
		// step-up scope, exact ChatGPT client, enrolled administrator, allowlisted
		// Remote Operation Parity target, and exact registration/policy/schema
		// digests. It must never inherit normal governed-write/NHI approval metadata.
		// Dispatch surfaces are authenticated envelopes, not provider mutation
		// boundaries. Their nested target is revalidated request-locally and owns
		// the exact NHI grant, approval, budget, policy, commit-guard and audit.
		if ( in_array( $mcp_surface, array( 'enrollment', 'developer-dispatch', 'write-dispatch' ), true ) ) return $args;

		// Direct Profile owns precisely two authenticated WordPress post writes.
		// Do not convert their separately scoped OAuth + WP-capability admission
		// into an unrelated governed NHI/approval-ticket operation. This exemption
		// requires the ORIGINAL registered permission closure and execute method,
		// never a generic surface=direct label or an arbitrary callback. The
		// original Direct_Profile::permitted(true) still denies Production writes.
		if ( 'direct' === $mcp_surface
			&& 'mad4b-content' === ( $args['category'] ?? null )
			&& class_exists( 'MAD4B_SCP_Direct_Profile', false )
			&& isset( $args['execute_callback'], $args['permission_callback'] )
			&& $args['permission_callback'] instanceof Closure ) {
			$direct_methods = array(
				MAD4B_SCP_Direct_Profile::CREATE_POST => 'create_post',
				MAD4B_SCP_Direct_Profile::UPDATE_POST => 'update_post',
			);
			$method = isset( $direct_methods[ $name ] ) ? $direct_methods[ $name ] : '';
			if ( '' !== $method
				&& $args['execute_callback'] === array( 'MAD4B_SCP_Direct_Profile', $method ) ) {
				try {
					$reflection = new ReflectionFunction( $args['permission_callback'] );
					$registration = new ReflectionMethod( 'MAD4B_SCP_Direct_Profile', 'register_abilities' );
					$scope = $reflection->getClosureScopeClass();
					$captured = $reflection->getStaticVariables();
					if ( $scope && 'MAD4B_SCP_Direct_Profile' === $scope->getName()
						&& realpath( (string) $reflection->getFileName() ) === realpath( __DIR__ . '/class-mad4b-scp-direct-profile.php' )
						&& $reflection->getStartLine() >= $registration->getStartLine()
						&& $reflection->getEndLine() <= $registration->getEndLine()
						&& ( $captured['method'] ?? null ) === $method
						&& is_array( $captured['def'] ?? null )
						&& false === ( $captured['def'][3] ?? null ) ) return $args;
				} catch ( Throwable $error ) { /* Unknown origin retains governed admission. */ }
			}
		}

		$ai_review = class_exists( 'MAD4B_SCP_Context_Authority' ) && MAD4B_SCP_Context_Authority::AI_REVIEW_ABILITY === (string) $name;
		$ai_approval = class_exists( 'MAD4B_SCP_AI_Approval' ) && MAD4B_SCP_AI_Approval::ABILITY === (string) $name;
		$production_batch_configured = class_exists( 'MAD4B_SCP_Production_Automation' ) && '' !== MAD4B_SCP_Production_Automation::agent_id();
		$standing_ai_delegation = ( 'production' !== self::current_environment() && ( $ai_review || $ai_approval ) ) || ( $ai_approval && $production_batch_configured );
		if ( ! $standing_ai_delegation && isset( $args['input_schema'] ) && is_array( $args['input_schema'] ) ) {
			if ( ! isset( $args['input_schema']['properties'] ) || ! is_array( $args['input_schema']['properties'] ) ) $args['input_schema']['properties'] = array();
			$args['input_schema']['properties'][ self::APPROVAL_INPUT_KEY ] = array(
				'type' => 'string',
				'minLength' => 36,
				'maxLength' => 36,
				'pattern' => MAD4B_SCP_Identifiers::APPROVAL_TICKET_SCHEMA_PATTERN,
				'description' => 'One-time exact MAD4B approval ticket required for remote governed writes.',
			);
			$args['input_schema']['properties'][ self::CONTEXT_RECEIPT_INPUT_KEY ] = array(
				'type' => 'object',
				'additionalProperties' => true,
				'description' => 'Governed Context Receipt returned by mad4b/skill-get. Required automatically for brand-bearing content text mutations and bound into the exact approval payload.',
			);
		}

		if ( isset( $args['execute_callback'] ) && is_callable( $args['execute_callback'] ) ) {
			$original = $args['execute_callback'];
			$args['execute_callback'] = static function ( $input = null ) use ( $original ) {
				$clean = MAD4B_SCP_Staging_Write_Authority::provider_input( $input );
				return call_user_func( $original, $clean );
			};
		}
		if ( ! isset( $args['meta'] ) || ! is_array( $args['meta'] ) ) $args['meta'] = array();
		if ( ! isset( $args['meta']['mcp'] ) || ! is_array( $args['meta']['mcp'] ) ) $args['meta']['mcp'] = array();
		$args['meta']['mcp']['mad4b_governed_write_authority'] = self::CONTRACT;
		$args['meta']['mcp']['mad4b_remote_write_approval_required'] = ! $standing_ai_delegation;
		if ( $ai_review ) {
			$args['meta']['mcp']['mad4b_ai_review_standing_delegation'] = 'mad4b.context-ai-review-standing-delegation.v1';
			$args['meta']['mcp']['mad4b_ai_review_exact_agent_required'] = true;
			$args['meta']['mcp']['mad4b_ai_review_governance_metadata_mutation_allowed'] = false;
		}
		if ( $ai_approval ) {
			$args['meta']['mcp']['mad4b_ai_approval_standing_delegation'] = MAD4B_SCP_AI_Approval::DELEGATION_CONTRACT;
			$args['meta']['mcp']['mad4b_ai_approval_exact_agent_required'] = true;
			$args['meta']['mcp']['mad4b_ai_approval_operation_classification_required'] = true;
			$args['meta']['mcp']['mad4b_ai_approval_production_authorized'] = $production_batch_configured;
			$args['meta']['mcp']['mad4b_ai_approval_breakglass_authorized'] = false;
		}
		if ( self::CANDIDATE_BOOTSTRAP_ABILITY === (string) $name ) {
			$args['meta']['mcp']['mad4b_candidate_bootstrap_contract'] = self::CANDIDATE_BOOTSTRAP_CONTRACT;
			$args['meta']['mcp']['mad4b_candidate_bootstrap_prior_approval_exception'] = 'production' !== self::current_environment();
		}
		return $args;
	}

	/**
	 * Canonical order for exact grant-plan evidence, independent of database
	 * row arrival order, registry iteration, or WordPress/MCP entry point.
	 * Never discard rows: a duplicate or deny remains visible to fail-closed gates.
	 */
	public static function canonical_plan_rows( array $rows ) {
		$rows = array_map( array( __CLASS__, 'canonical_plan_value' ), $rows );
		usort( $rows, static function ( $a, $b ) {
			$left = wp_json_encode( $a, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
			$right = wp_json_encode( $b, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
			return strcmp( (string) $left, (string) $right );
		} );
		return $rows;
	}

	/** Sort object keys recursively; preserve list order and every grant field. */
	public static function canonical_plan_value( $value ) {
		if ( ! is_array( $value ) ) return $value;
		if ( ! empty( $value ) && array_keys( $value ) !== range( 0, count( $value ) - 1 ) ) ksort( $value, SORT_STRING );
		foreach ( $value as $key => $item ) $value[ $key ] = self::canonical_plan_value( $item );
		return $value;
	}

	public static function reconciliation_plan() {
		$status = self::base_status();
		$tools = self::write_tools();
		// One live provider snapshot rather than rebuilding the full dynamic
		// adapter certification catalog for every candidate in $tools.
		$providers = class_exists( 'MAD4B_SCP_Servers' )
			&& method_exists( 'MAD4B_SCP_Servers', 'live_write_provider_snapshot' )
			? MAD4B_SCP_Servers::live_write_provider_snapshot() : array();
		$rows = array();
		$missing = array();
		$stale = array();
		$unreviewed_stale = array();
		$duplicates = array();
		$broad_environment = array();
		$existing_count = 0;
		$agent = self::agent_by_slug( self::agent_slug() );
		$environment = self::current_environment();
		$grants = array();

		if ( is_array( $agent ) && ! empty( $agent['id'] ) && class_exists( 'MAD4B_SCP_Agent_Registry' ) ) {
			$grants = MAD4B_SCP_Agent_Registry::grants_for_agent( (int) $agent['id'], 'mad4b-write' );
		}
		$grants = is_array( $grants ) ? $grants : array();

		// Mirror reconcile() subject admission before any mutation. This lookup is
		// deliberately read-only and includes disabled subject rows, because
		// the registry enforces global subject uniqueness regardless of status.
		$subject_preflight_blockers = array();
		$issuer = self::oauth_issuer();
		$user_ids = self::enrolled_user_ids();
		if ( '' === $issuer ) {
			$subject_preflight_blockers[] = 'oauth_issuer_unavailable';
		} elseif ( empty( $user_ids ) ) {
			$subject_preflight_blockers[] = 'oauth_subject_unavailable';
		} elseif ( ! class_exists( 'MAD4B_SCP_Agent_Registry' ) || ! method_exists( 'MAD4B_SCP_Agent_Registry', 'subject_binding' ) ) {
			$subject_preflight_blockers[] = 'agent_registry_subject_lookup_unavailable';
		} else {
			foreach ( $user_ids as $user_id ) {
				if ( ! class_exists( 'MAD4B_SCP_Policy' ) || ! MAD4B_SCP_Policy::can_connect_user( $user_id ) ) {
					$subject_preflight_blockers[] = 'oauth_subject_not_enrolled';
					continue;
				}
				$fingerprint = self::subject_fingerprint( $issuer, $user_id );
				$binding = MAD4B_SCP_Agent_Registry::subject_binding( 'oauth', $fingerprint );
				if ( is_wp_error( $binding ) ) {
					$subject_preflight_blockers[] = sanitize_key( $binding->get_error_code() );
					continue;
				}
				if ( ! is_array( $binding ) ) continue;
				$expected_agent_id = is_array( $agent ) && ! empty( $agent['id'] ) ? (int) $agent['id'] : 0;
				if ( $expected_agent_id < 1 || (int) $binding['agent_id'] !== $expected_agent_id ) {
					$other = MAD4B_SCP_Agent_Registry::get_agent_by_id( (int) $binding['agent_id'] );
					if ( 'enabled' !== (string) ( $binding['status'] ?? '' )
						|| ! self::is_exact_delegated_oauth_agent( $other, $user_id ) ) {
						$subject_preflight_blockers[] = 'oauth_subject_bound_to_other_agent';
					}
				}
			}
		}
		$subject_preflight_blockers = array_values( array_unique( array_filter( array_map( 'sanitize_key', $subject_preflight_blockers ) ) ) );

		// Build one in-memory grant snapshot for the whole projection. This keeps
		// consent/dashboard reads O(1) in database lookups instead of one
		// exact_grant() query per runtime write ability.
		$allow_current = array();
		$allow_all = array();
		$deny_effective = array();
		$current_agent_wildcards = 0;
		foreach ( $grants as $grant ) {
			if ( ! is_array( $grant ) ) continue;
			$ability = isset( $grant['ability_name'] ) ? (string) $grant['ability_name'] : '';
			$provider = isset( $grant['provider'] ) ? (string) $grant['provider'] : '';
			$grant_environment = isset( $grant['environment'] ) ? (string) $grant['environment'] : '';
			$effect = isset( $grant['effect'] ) ? (string) $grant['effect'] : '';
			$key = $ability . "\0" . $provider;
			if ( false !== strpos( $ability, '*' ) || false !== strpos( $ability, '?' ) ) ++$current_agent_wildcards;
			if ( 'deny' === $effect && in_array( $grant_environment, array( 'all', $environment ), true ) ) {
				if ( ! isset( $deny_effective[ $key ] ) ) $deny_effective[ $key ] = array();
				$deny_effective[ $key ][] = $grant;
				continue;
			}
			if ( 'allow' !== $effect ) continue;
			if ( $environment === $grant_environment ) {
				if ( ! isset( $allow_current[ $key ] ) ) $allow_current[ $key ] = array();
				$allow_current[ $key ][] = $grant;
			} elseif ( 'all' === $grant_environment ) {
				if ( ! isset( $allow_all[ $key ] ) ) $allow_all[ $key ] = array();
				$allow_all[ $key ][] = $grant;
			}
		}

		$desired = array();
		foreach ( $tools as $ability ) {
			$provider = isset( $providers[ $ability ] ) ? $providers[ $ability ] : null;
			$row = array(
				'ability' => (string) $ability,
				'provider' => null === $provider ? '' : (string) $provider,
				'mounted' => null !== $provider,
				'exact_grant_present' => false,
				'grant_state' => 'unmounted',
			);
			if ( null !== $provider ) {
				$key = (string) $ability . "\0" . (string) $provider;
				$desired[ $key ] = true;
				if ( ! empty( $deny_effective[ $key ] ) ) {
					$row['grant_state'] = 'explicit_deny';
					$missing[] = array( 'ability' => (string) $ability, 'provider' => (string) $provider, 'reason' => 'explicit_deny' );
				} elseif ( ! empty( $allow_current[ $key ] ) ) {
					$row['exact_grant_present'] = true;
					$row['grant_state'] = 'exact_current_environment';
					++$existing_count;
					if ( count( $allow_current[ $key ] ) > 1 ) {
						$duplicates[] = array(
							'ability' => (string) $ability,
							'provider' => (string) $provider,
							'environment' => $environment,
							'count' => count( $allow_current[ $key ] ),
							'excess_count' => count( $allow_current[ $key ] ) - 1,
						);
					}
					// A broad allow is drift even when an exact current-environment allow
					// also exists. Reconcile already revokes this row; the read-only plan
					// must expose the same truth so mutation admission fails closed.
					if ( ! empty( $allow_all[ $key ] ) ) {
						foreach ( $allow_all[ $key ] as $broad_grant ) {
							$broad_environment[] = array(
								'id' => isset( $broad_grant['id'] ) ? (int) $broad_grant['id'] : 0,
								'ability' => (string) $ability,
								'provider' => (string) $provider,
								'environment' => 'all',
							);
						}
					}
				} elseif ( ! empty( $allow_all[ $key ] ) ) {
					$row['grant_state'] = 'broad_environment_grant';
					foreach ( $allow_all[ $key ] as $broad_grant ) {
						$broad_environment[] = array(
							'id' => isset( $broad_grant['id'] ) ? (int) $broad_grant['id'] : 0,
							'ability' => (string) $ability,
							'provider' => (string) $provider,
							'environment' => 'all',
						);
					}
					$missing[] = array( 'ability' => (string) $ability, 'provider' => (string) $provider, 'reason' => 'broad_environment_grant' );
				} else {
					$row['grant_state'] = 'missing_exact_grant';
					$missing[] = array( 'ability' => (string) $ability, 'provider' => (string) $provider, 'reason' => 'missing_exact_grant' );
				}
			} else {
				$missing[] = array( 'ability' => (string) $ability, 'provider' => '', 'reason' => 'write_provider_unmounted' );
			}
			$rows[] = $row;
		}

		$retirement_providers = class_exists( 'MAD4B_SCP_Staging_Write_Grant_Reconciliation' )
			? MAD4B_SCP_Staging_Write_Grant_Reconciliation::retirable_stale_ability_providers()
			: array();
		foreach ( $grants as $grant ) {
			if ( ! is_array( $grant ) || 'allow' !== ( isset( $grant['effect'] ) ? (string) $grant['effect'] : '' ) ) continue;
			$ability = isset( $grant['ability_name'] ) ? (string) $grant['ability_name'] : '';
			$provider = isset( $grant['provider'] ) ? sanitize_key( (string) $grant['provider'] ) : '';
			$key = $ability . "\0" . $provider;
			$grant_environment = isset( $grant['environment'] ) ? (string) $grant['environment'] : '';
			if ( isset( $desired[ $key ] ) && in_array( $grant_environment, array( $environment, 'all' ), true ) ) continue;
			if ( isset( $desired[ $key ] ) && $environment !== $grant_environment ) {
				$unreviewed_stale[] = array(
					'id' => isset( $grant['id'] ) ? (int) $grant['id'] : 0,
					'ability' => $ability,
					'provider' => $provider,
					'environment' => $grant_environment,
					'reason' => 'non_current_environment_allow',
				);
				continue;
			}
			if ( ! isset( $desired[ $key ] ) ) {
				$row = array(
					'id' => isset( $grant['id'] ) ? (int) $grant['id'] : 0,
					'ability' => $ability,
					'provider' => $provider,
					'environment' => $grant_environment,
					'reason' => 'not_in_current_runtime_inventory',
				);
				$reviewed_retirement = $environment === $grant_environment
					&& isset( $retirement_providers[ $ability ] )
					&& sanitize_key( (string) $retirement_providers[ $ability ] ) === $provider;
				if ( $reviewed_retirement ) $stale[] = $row;
				else {
					$row['reason'] = 'stale_allow_unreviewed';
					$unreviewed_stale[] = $row;
				}
			}
		}

		// A semantic change changes the exact fingerprint; list ordering alone
		// must not invalidate a signed owner plan between two read transports.
		$rows = self::canonical_plan_rows( $rows );
		$missing = self::canonical_plan_rows( $missing );
		$stale = self::canonical_plan_rows( $stale );
		$unreviewed_stale = self::canonical_plan_rows( $unreviewed_stale );
		$duplicates = self::canonical_plan_rows( $duplicates );
		$broad_environment = self::canonical_plan_rows( $broad_environment );
		sort( $subject_preflight_blockers, SORT_STRING );

		$registry_counts = is_array( $agent ) && class_exists( 'MAD4B_SCP_Agent_Registry' ) ? MAD4B_SCP_Agent_Registry::counts() : array();
		$global_wildcards = isset( $registry_counts['wildcard_grants'] ) ? (int) $registry_counts['wildcard_grants'] : 0;
		$duplicate_excess = 0;
		foreach ( $duplicates as $duplicate ) $duplicate_excess += isset( $duplicate['excess_count'] ) ? (int) $duplicate['excess_count'] : 0;

		$persisted_status = self::raw_status();
		$persisted_ready = ! empty( $persisted_status['ready'] );
		$candidate_binding = self::candidate_binding_for_status( $persisted_status );
		$effective_ready = self::binding_effective( $persisted_status, $candidate_binding );
		// Compare the mounted inventory independently of historical grant approval.
		// Use the same ordered ability/provider representation as reconciliation.
		$live_inventory = array();
		$live_inventory_complete = ! empty( $tools );
		foreach ( $rows as $row ) {
			if ( true !== $row['mounted'] || '' === $row['provider'] || 'mad4b/database-raw-query' === $row['ability'] ) {
				$live_inventory_complete = false;
				continue;
			}
			$live_inventory[] = array( 'ability' => $row['ability'], 'provider' => $row['provider'] );
		}
		usort( $live_inventory, static function ( $a, $b ) { return strcmp( $a['ability'] . "\0" . $a['provider'], $b['ability'] . "\0" . $b['provider'] ); } );
		$live_inventory_encoded = wp_json_encode( $live_inventory, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		$live_inventory_complete = $live_inventory_complete && is_string( $live_inventory_encoded )
			&& count( $live_inventory ) === count( $tools );
		$live_inventory_fingerprint = $live_inventory_complete ? hash( 'sha256', $live_inventory_encoded ) : '';
		$stored_inventory_fingerprint = (string) ( $persisted_status['write_inventory_fingerprint'] ?? '' );
		$inventory_comparison = ! $live_inventory_complete ? 'incomplete_live_inventory'
			: ( 1 !== preg_match( '/^[a-f0-9]{64}$/D', $stored_inventory_fingerprint ) ? 'historical_inventory_unbound'
				: ( hash_equals( $stored_inventory_fingerprint, $live_inventory_fingerprint ) ? 'match' : 'drift' ) );
		$grant_rows_fingerprint = hash( 'sha256', wp_json_encode( $rows, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
		$grant_records = $grants; usort( $grant_records, static function ( $a, $b ) { return (int) ( $a['id'] ?? 0 ) <=> (int) ( $b['id'] ?? 0 ); } );
		$persisted_grant_records_fingerprint = hash( 'sha256', wp_json_encode( self::canonical_plan_value( $grant_records ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
		$grant_truth = class_exists( 'MAD4B_SCP_Truth_Projection' ) && method_exists( 'MAD4B_SCP_Truth_Projection', 'governed_write_grant_snapshot' )
			? MAD4B_SCP_Truth_Projection::governed_write_grant_snapshot( array(
				'persisted_ready' => $persisted_ready,
				'eligible' => ! empty( $status['eligible'] ),
				'agent_present' => is_array( $agent ) && ! empty( $agent['id'] ),
				'write_tool_count' => count( $tools ),
				'exact_grants_existing' => $existing_count,
				'exact_grants_missing_count' => count( $missing ),
				'stale_allow_grants_count' => count( $stale ),
				'unreviewed_stale_allow_grants_count' => count( $unreviewed_stale ),
				'broad_environment_grants_count' => count( $broad_environment ),
				'duplicate_exact_allow_grants_count' => $duplicate_excess,
				'current_agent_wildcard_grants' => $current_agent_wildcards,
				'global_registry_wildcard_grants' => $global_wildcards,
				'breakglass_included' => in_array( 'mad4b/database-raw-query', $tools, true ),
			) )
			: array( 'current_ready' => false, 'blockers' => array( 'truth_projection_unavailable' ) );
		$current_readiness_blockers = isset( $grant_truth['blockers'] ) && is_array( $grant_truth['blockers'] )
			? $grant_truth['blockers']
			: array();
		$current_readiness_blockers = array_values( array_unique( array_filter( array_map(
			'sanitize_key',
			array_merge( $current_readiness_blockers, $subject_preflight_blockers )
		) ) ) );
		sort( $current_readiness_blockers, SORT_STRING );

		return array(
			'contract' => 'mad4b.governed-write-authority-reconciliation-plan.v2',
			'read_only' => true,
			'mutation_performed' => false,
			'eligible' => ! empty( $status['eligible'] ),
			'subject_preflight_ready' => empty( $subject_preflight_blockers ),
			'subject_preflight_blockers' => $subject_preflight_blockers,
			'current_ready' => ! empty( $grant_truth['current_ready'] ) && empty( $subject_preflight_blockers ),
			'current_readiness_blockers' => $current_readiness_blockers,
			'persisted_ready' => $persisted_ready,
			'effective_ready' => $effective_ready,
			'environment' => $environment,
			'agent_present' => is_array( $agent ) && ! empty( $agent['id'] ),
			'agent_public_id' => is_array( $agent ) && isset( $agent['public_id'] ) ? (string) $agent['public_id'] : '',
			'write_tool_count' => count( $tools ),
			'write_inventory_fingerprint' => isset( $persisted_status['write_inventory_fingerprint'] ) ? (string) $persisted_status['write_inventory_fingerprint'] : '',
			'live_write_inventory_complete' => $live_inventory_complete,
			'live_write_inventory_fingerprint' => $live_inventory_fingerprint,
			'write_inventory_comparison' => $inventory_comparison,
			'grant_rows_fingerprint' => $grant_rows_fingerprint,
			'persisted_grant_records_fingerprint' => $persisted_grant_records_fingerprint,
			'exact_grants_existing' => $existing_count,
			'exact_grants_missing_count' => count( $missing ),
			'exact_grants_missing' => $missing,
			'stale_allow_grants_count' => count( $stale ),
			'stale_allow_grants' => $stale,
			'unreviewed_stale_allow_grants_count' => count( $unreviewed_stale ),
			'unreviewed_stale_allow_grants' => $unreviewed_stale,
			'unknown_stale_authority_fail_closed' => true,
			'broad_environment_grants_count' => count( $broad_environment ),
			'broad_environment_grants' => $broad_environment,
			'duplicate_exact_allow_grants_count' => $duplicate_excess,
			'duplicate_retention_policy' => 'lowest_grant_id',
			'duplicate_exact_allow_grants' => $duplicates,
			'current_agent_wildcard_grants' => $current_agent_wildcards,
			'global_registry_wildcard_grants' => $global_wildcards,
			'wildcard_grants' => $global_wildcards,
			'grant_lookup_strategy' => 'bulk_agent_grant_snapshot',
			'bulk_agent_grant_rows' => count( $grants ),
			'breakglass_included' => in_array( 'mad4b/database-raw-query', $tools, true ),
			'candidate_binding' => $candidate_binding,
			'rows' => $rows,
			'apply_requires_explicit_operator_action' => true,
			'apply_method' => 'MAD4B_SCP_Staging_Write_Authority::reconcile',
		);
	}

	public static function reconcile() {
		$lease_token = null;
		$lease_owner = 'governed_write_reconciliation';
		if ( class_exists( 'MAD4B_SCP_Runtime_Maintenance_Lease' ) ) {
			$lease_token = MAD4B_SCP_Runtime_Maintenance_Lease::acquire( $lease_owner );
			if ( is_wp_error( $lease_token ) ) {
				$status = self::base_status();
				$status['ready'] = false;
				$status['state'] = 'blocked';
				$status['blocker'] = $lease_token->get_error_code();
				$status['runtime_maintenance_serialized'] = true;
				$status['mutation_performed'] = false;
				return $status;
			}
		}
		try {
			return self::reconcile_under_runtime_fence();
		} finally {
			if ( is_string( $lease_token ) && '' !== $lease_token && class_exists( 'MAD4B_SCP_Runtime_Maintenance_Lease' ) ) {
				MAD4B_SCP_Runtime_Maintenance_Lease::release( $lease_token, $lease_owner );
			}
		}
	}

	private static function reconcile_under_runtime_fence() {
		if ( self::$reconciling ) return self::status();
		self::$reconciling = true;
		$status = self::base_status();
		$status['mutation_gate_configured'] = defined( 'MAD4B_MCP_MUTATION_ENABLED' ) && true === constant( 'MAD4B_MCP_MUTATION_ENABLED' );

		if ( empty( $status['eligible'] ) || empty( $status['mutation_gate_configured'] ) ) {
			if ( ! empty( $status['eligible'] ) && empty( $status['mutation_gate_configured'] ) ) {
				$status['blocker'] = 'mutation_gate_disabled';
				$status['state'] = 'blocked';
			}
			self::deprovision_managed_authority( $status );
			self::$status = $status;
			self::$reconciling = false;
			return $status;
		}

		if ( ! class_exists( 'MAD4B_SCP_Schema' ) || ! MAD4B_SCP_Schema::critical_ready() ) {
			$status['blocker'] = 'governance_schema_unavailable';
			$status['state'] = 'blocked';
			self::$status = $status;
			self::$reconciling = false;
			return $status;
		}

		$audit = class_exists( 'MAD4B_SCP_Audit' ) ? MAD4B_SCP_Audit::storage_status() : array( 'ready' => false );
		if ( empty( $audit['ready'] ) ) {
			$status['blocker'] = 'audit_unavailable';
			$status['state'] = 'blocked';
			self::$status = $status;
			self::$reconciling = false;
			return $status;
		}

		if ( ! function_exists( 'wp_get_ability' ) || ! class_exists( 'MAD4B_SCP_Servers' ) ) {
			$status['blocker'] = 'abilities_runtime_unavailable';
			$status['state'] = 'blocked';
			self::$status = $status;
			self::$reconciling = false;
			return $status;
		}

		$issuer = self::oauth_issuer();
		if ( '' === $issuer ) {
			$status['blocker'] = 'oauth_issuer_unavailable';
			$status['state'] = 'blocked';
			self::$status = $status;
			self::$reconciling = false;
			return $status;
		}

		$user_ids = self::enrolled_user_ids();
		if ( empty( $user_ids ) ) {
			$status['blocker'] = 'oauth_subject_unavailable';
			$status['state'] = 'blocked';
			self::$status = $status;
			self::$reconciling = false;
			return $status;
		}
		foreach ( $user_ids as $user_id ) {
			if ( ! class_exists( 'MAD4B_SCP_Policy' ) || ! MAD4B_SCP_Policy::can_connect_user( $user_id ) ) {
				$status['blocker'] = 'oauth_subject_not_enrolled';
				$status['state'] = 'blocked';
				$status['invalid_user_id'] = absint( $user_id );
				self::$status = $status;
				self::$reconciling = false;
				return $status;
			}
		}

		// Unknown stale authority is not a reconciliation target. Detect it from the
		// read-only bulk grant snapshot before creating/updating agents, subjects or
		// grants. The only allowed mutation here is authority narrowing: invalidate
		// the persisted ready checkpoint so ordinary write hotpaths fail closed.
		$preflight_plan = self::reconciliation_plan();
		if ( ! is_array( $preflight_plan ) ) return self::finish_blocked( $status, 'write_reconciliation_preflight_unavailable' );
		if ( ! empty( $preflight_plan['unreviewed_stale_allow_grants_count'] ) ) {
			$invalidated = self::fail_closed_persisted_authority( 'unreviewed_stale_write_authority' );
			if ( is_wp_error( $invalidated ) ) return self::finish_blocked( $status, 'unreviewed_stale_authority_invalidation_failed' );
			return self::finish_blocked( $status, 'unreviewed_stale_write_authority' );
		}

		// Admission must finish BEFORE create/update of any Agent, subject or grant.
		// An OAuth subject already bound to a delegated user is not free to move
		// to the governed-write Agent. Preserve that binding and fail closed.
		if ( ! empty( $preflight_plan['subject_preflight_blockers'] ) ) {
			$status['subject_preflight_blockers'] = $preflight_plan['subject_preflight_blockers'];
			$status['mutation_performed'] = false;
			return self::finish_blocked( $status, 'write_identity_preflight_blocked' );
		}

		// Mounted ability != approved privilege. Every missing grant must
		// match the exact, source-reviewed provider policy BEFORE any of the
		// requested grants is issued or any stale grant is revoked.
		if ( ! class_exists( 'MAD4B_SCP_Staging_Write_Grant_Reconciliation' ) ) {
			return self::finish_blocked( $status, 'reviewed_grant_policy_unavailable' );
		}
		$reviewed_provider_policy = MAD4B_SCP_Staging_Write_Grant_Reconciliation::allowed_ability_providers();
		if ( ! is_array( $reviewed_provider_policy ) ) {
			return self::finish_blocked( $status, 'reviewed_grant_policy_unavailable' );
		}
		$unapproved_missing = array();
		foreach ( (array) ( $preflight_plan['exact_grants_missing'] ?? array() ) as $grant_row ) {
			$ability = (string) ( $grant_row['ability'] ?? '' );
			$provider = sanitize_key( (string) ( $grant_row['provider'] ?? '' ) );
			if ( 'missing_exact_grant' !== (string) ( $grant_row['reason'] ?? '' )
				|| '' === $ability || '' === $provider
				|| ! isset( $reviewed_provider_policy[ $ability ] )
				|| sanitize_key( (string) $reviewed_provider_policy[ $ability ] ) !== $provider ) {
				$unapproved_missing[] = $ability;
			}
		}
		if ( ! empty( $unapproved_missing ) ) {
			$status['source_policy_unapproved_missing_count'] = count( $unapproved_missing );
			$status['mutation_performed'] = false;
			return self::finish_blocked( $status, 'write_grant_source_policy_preflight_blocked' );
		}

		$environment = self::current_environment();
		$agent_slug = self::agent_slug();
		$agent = self::agent_by_slug( $agent_slug );
		$primary_user_id = (int) reset( $user_ids );
		$label = 'ChatGPT Governed Write';
		if ( class_exists( 'MAD4B_SCP_Site_Profile' ) ) {
			$display = trim( (string) MAD4B_SCP_Site_Profile::display_name() );
			if ( '' !== $display ) $label .= ' — ' . $display;
		}
		$label = substr( $label, 0, 191 );

		// The existing maintenance fence owns this reconciliation. Only the
		// first actual authority change retires the old ready checkpoint.
		$registry_prepared = false;
		$prepare_registry_change = static function () use ( &$registry_prepared, $status ) {
			if ( $registry_prepared ) return true;
			$result = self::prepare_registry_change( $status );
			$registry_prepared = true === $result;
			return $result;
		};

		if ( ! $agent ) {
			if ( true !== $prepare_registry_change() ) return self::finish_blocked( $status, 'authority_checkpoint_preparation_failed' );
			$agent = MAD4B_SCP_Agent_Registry::create_agent( array(
				'slug' => $agent_slug,
				'label' => $label,
				'status' => 'enabled',
				'wp_user_id' => $primary_user_id,
				'environment' => $environment,
			) );
			if ( is_wp_error( $agent ) ) return self::finish_blocked( $status, $agent->get_error_code() );
		} else {
			$changes = array();
			if ( 'enabled' !== (string) $agent['status'] ) $changes['status'] = 'enabled';
			if ( $environment !== (string) $agent['environment'] ) $changes['environment'] = $environment;
			if ( (int) $agent['wp_user_id'] !== $primary_user_id ) $changes['wp_user_id'] = $primary_user_id;
			if ( $label !== (string) $agent['label'] ) $changes['label'] = $label;
			if ( ! empty( $changes ) ) {
				if ( array_diff( array_keys( $changes ), array( 'label' ) )
					&& true !== $prepare_registry_change() ) return self::finish_blocked( $status, 'authority_checkpoint_preparation_failed' );
				$updated = MAD4B_SCP_Agent_Registry::update_agent( $agent['public_id'], $changes, (int) $agent['revision'] );
				if ( is_wp_error( $updated ) ) return self::finish_blocked( $status, $updated->get_error_code() );
				$agent = $updated;
			}
		}

		$desired_subjects = array();
		$subject_blockers = array();
		foreach ( $user_ids as $user_id ) {
			$fingerprint = self::subject_fingerprint( $issuer, $user_id );
			$desired_subjects[ $fingerprint ] = true;
			$identity = array( 'authenticated' => true, 'subject_type' => 'oauth', 'subject_fingerprint' => $fingerprint );
			$bound = MAD4B_SCP_Agent_Registry::resolve_agent( $identity );
			if ( is_wp_error( $bound ) ) {
				if ( 'mad4b_nhi_subject_unbound' !== $bound->get_error_code() ) {
					$subject_blockers[] = $bound->get_error_code() . ':user:' . $user_id;
					continue;
				}
				if ( true !== $prepare_registry_change() ) return self::finish_blocked( $status, 'authority_checkpoint_preparation_failed' );
				$binding = MAD4B_SCP_Agent_Registry::bind_subject( $agent['public_id'], 'oauth', $fingerprint, 'Local OAuth user:' . $user_id );
				if ( is_wp_error( $binding ) ) $subject_blockers[] = $binding->get_error_code() . ':user:' . $user_id;
			} elseif ( (int) $bound['id'] !== (int) $agent['id'] ) {
				// Keep the delegated user's OAuth subject with its original Agent.
				// Never bind/transfer it to governed-write merely to pass readiness.
				if ( ! self::is_exact_delegated_oauth_agent( $bound, $user_id ) ) {
					$subject_blockers[] = 'oauth_subject_bound_to_other_agent:user:' . $user_id;
				}
			}
		}

		$subjects = MAD4B_SCP_Agent_Registry::subjects_for_agent( $agent['id'], 'oauth' );
		$subjects_disabled = 0;
		foreach ( $subjects as $subject ) {
			$fingerprint = isset( $subject['subject_fingerprint'] ) ? strtolower( (string) $subject['subject_fingerprint'] ) : '';
			if ( isset( $desired_subjects[ $fingerprint ] ) ) continue;
			if ( 'enabled' !== (string) $subject['status'] ) continue;
			if ( true !== $prepare_registry_change() ) return self::finish_blocked( $status, 'authority_checkpoint_preparation_failed' );
			$disabled = MAD4B_SCP_Agent_Registry::set_subject_status( $agent['public_id'], 'oauth', $fingerprint, 'disabled' );
			if ( is_wp_error( $disabled ) ) $subject_blockers[] = $disabled->get_error_code() . ':stale_subject';
			else ++$subjects_disabled;
		}

		$tools = self::write_tools();
		if ( empty( $tools ) ) return self::finish_blocked( $status, 'write_tool_inventory_empty' );

		$desired_grants = array();
		$inventory_rows = array();
		$grant_blockers = array();
		foreach ( $tools as $ability ) {
			if ( 'mad4b/database-raw-query' === $ability ) {
				$grant_blockers[] = 'breakglass_leak';
				continue;
			}
			$provider = MAD4B_SCP_Servers::provider_for_ability( 'mad4b-write', $ability );
			if ( null === $provider ) {
				$grant_blockers[] = 'unmounted:' . $ability;
				continue;
			}
			$key = (string) $ability . "\0" . (string) $provider;
			$desired_grants[ $key ] = array( 'ability' => (string) $ability, 'provider' => (string) $provider );
			$inventory_rows[] = array( 'ability' => (string) $ability, 'provider' => (string) $provider );
		}

		$grants_revoked = 0;
		$duplicate_grants_revoked = 0;
		$broad_environment_grants_revoked = 0;
		$reviewed_stale_grants_revoked = 0;
		$retirement_providers = class_exists( 'MAD4B_SCP_Staging_Write_Grant_Reconciliation' )
			? MAD4B_SCP_Staging_Write_Grant_Reconciliation::retirable_stale_ability_providers()
			: array();
		$existing_grants = MAD4B_SCP_Agent_Registry::grants_for_agent( $agent['id'], 'mad4b-write' );
		$seen_current_exact_allow = array();
		foreach ( $existing_grants as $grant ) {
			if ( 'allow' !== (string) $grant['effect'] ) continue;
			$ability = (string) $grant['ability_name'];
			$provider = sanitize_key( (string) $grant['provider'] );
			$key = $ability . "\0" . $provider;
			$grant_environment = isset( $grant['environment'] ) ? (string) $grant['environment'] : '';
			$desired_pair = isset( $desired_grants[ $key ] );
			$duplicate = false;
			if ( $desired_pair && $environment === $grant_environment ) {
				if ( isset( $seen_current_exact_allow[ $key ] ) ) $duplicate = true;
				else $seen_current_exact_allow[ $key ] = true;
			}
			$broad_current = $desired_pair && 'all' === $grant_environment;
			$reviewed_stale = ! $desired_pair
				&& $environment === $grant_environment
				&& isset( $retirement_providers[ $ability ] )
				&& sanitize_key( (string) $retirement_providers[ $ability ] ) === $provider;
			$unsafe_stale = ( ! $desired_pair || ( $desired_pair && ! in_array( $grant_environment, array( $environment, 'all' ), true ) ) )
				&& ! $reviewed_stale;
			if ( $unsafe_stale ) {
				$grant_blockers[] = ( $desired_pair ? 'non_current_environment_allow:' : 'stale_allow_unreviewed:' ) . $ability;
				continue;
			}
			if ( ! $duplicate && ! $broad_current && ! $reviewed_stale ) continue;
			if ( true !== $prepare_registry_change() ) return self::finish_blocked( $status, 'authority_checkpoint_preparation_failed' );
			$revoked = MAD4B_SCP_Agent_Registry::revoke_allow_grant_by_id( $agent['public_id'], (int) $grant['id'], 'mad4b-write' );
			if ( is_wp_error( $revoked ) ) {
				$grant_blockers[] = $revoked->get_error_code() . ( $duplicate ? ':duplicate_grant' : ( $broad_current ? ':broad_environment_grant' : ':reviewed_stale_grant' ) );
			} else {
				++$grants_revoked;
				if ( $duplicate ) ++$duplicate_grants_revoked;
				elseif ( $broad_current ) ++$broad_environment_grants_revoked;
				elseif ( $reviewed_stale ) ++$reviewed_stale_grants_revoked;
			}
		}

		$granted = 0;
		$existing = 0;
		foreach ( $desired_grants as $desired ) {
			$grant = MAD4B_SCP_Agent_Registry::exact_grant( $agent['id'], 'mad4b-write', $desired['ability'], $desired['provider'] );
			if ( ! is_wp_error( $grant ) ) {
				if ( $environment === (string) $grant['environment'] ) ++$existing;
				continue;
			}
			if ( 'mad4b_nhi_grant_denied' === $grant->get_error_code() ) {
				$grant_blockers[] = 'explicit_deny:' . $desired['ability'];
				continue;
			}
			if ( 'mad4b_nhi_grant_missing' !== $grant->get_error_code() ) {
				$grant_blockers[] = $grant->get_error_code() . ':' . $desired['ability'];
				continue;
			}
			if ( true !== $prepare_registry_change() ) return self::finish_blocked( $status, 'authority_checkpoint_preparation_failed' );
			$created = MAD4B_SCP_Agent_Registry::grant_ability( $agent['public_id'], 'mad4b-write', $desired['ability'], $desired['provider'], array(), 'allow', $environment );
			if ( is_wp_error( $created ) ) $grant_blockers[] = $created->get_error_code() . ':' . $desired['ability'];
			else ++$granted;
		}

		usort( $inventory_rows, static function ( $a, $b ) { return strcmp( $a['ability'] . "\0" . $a['provider'], $b['ability'] . "\0" . $b['provider'] ); } );
		$all_blockers = array_values( array_unique( array_merge( $subject_blockers, $grant_blockers ) ) );
		$status['agent_public_id'] = (string) $agent['public_id'];
		$status['agent_slug'] = $agent_slug;
		$status['oauth_user_ids'] = array_values( array_map( 'absint', $user_ids ) );
		$status['subject_count_expected'] = count( $desired_subjects );
		$status['stale_subjects_disabled'] = $subjects_disabled;
		$status['write_tool_count'] = count( $tools );
		$status['write_inventory_fingerprint'] = hash( 'sha256', wp_json_encode( $inventory_rows, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
		$status['exact_grants_existing'] = $existing;
		$status['exact_grants_created'] = $granted;
		$status['stale_allow_grants_revoked'] = $reviewed_stale_grants_revoked;
		$status['broad_environment_grants_revoked'] = $broad_environment_grants_revoked;
		$status['duplicate_exact_allow_grants_revoked'] = $duplicate_grants_revoked;
		$status['unknown_stale_authority_fail_closed'] = true;
		$status['grant_blockers'] = $all_blockers;
		$status = array_merge( $status, self::approval_policy_projection( false ) );
		$status['production_write_confirmed'] = 'production' === $environment && class_exists( 'MAD4B_SCP_Site_Profile' ) && MAD4B_SCP_Site_Profile::write_enabled();
		$status['breakglass_included'] = in_array( 'mad4b/database-raw-query', $tools, true );
		$status['ready'] = empty( $all_blockers ) && ! $status['breakglass_included'];
		$status['state'] = $status['ready'] ? 'ready' : 'blocked';
		$status['blocker'] = $status['ready'] ? '' : ( ! empty( $all_blockers ) ? 'authority_reconciliation_incomplete' : 'breakglass_leak' );
		$status['updated_at'] = gmdate( 'c' );
		$status['remote_transport'] = 'mad4b-chatgpt';
		$status['authority_server'] = 'mad4b-write';
		$status['oauth_role'] = 'identity_only';
		$status['write_authority_components'] = array( 'site_profile', 'exact_origin', 'oauth_identity', 'nhi_subject_binding', 'exact_mad4b_write_grant', 'provider_runtime', 'global_mutation_gate', 'budget_reservation', 'normal_write_one_time_exact_approval_or_bounded_ai_review_delegation', 'audit' );

		if ( $status['ready'] ) self::persist_ready_status( $status, $granted, $existing, $grants_revoked, $subjects_disabled );
		self::$status = $status;
		self::$reconciling = false;
		return $status;
	}

	public static function finalize_exact_existing_authority() {
		$status = self::base_status();
		$status['mutation_gate_configured'] = defined( 'MAD4B_MCP_MUTATION_ENABLED' ) && true === constant( 'MAD4B_MCP_MUTATION_ENABLED' );
		if ( empty( $status['eligible'] ) || empty( $status['mutation_gate_configured'] ) ) return self::finish_blocked( $status, empty( $status['eligible'] ) ? ( isset( $status['blocker'] ) ? $status['blocker'] : 'authority_ineligible' ) : 'mutation_gate_disabled' );
		if ( ! class_exists( 'MAD4B_SCP_Schema' ) || ! MAD4B_SCP_Schema::critical_ready() ) return self::finish_blocked( $status, 'governance_schema_unavailable' );
		$audit = class_exists( 'MAD4B_SCP_Audit' ) ? MAD4B_SCP_Audit::storage_status() : array( 'ready' => false );
		if ( empty( $audit['ready'] ) ) return self::finish_blocked( $status, 'audit_unavailable' );
		if ( ! function_exists( 'wp_get_ability' ) || ! class_exists( 'MAD4B_SCP_Servers' ) ) return self::finish_blocked( $status, 'abilities_runtime_unavailable' );
		$issuer = self::oauth_issuer();
		if ( '' === $issuer ) return self::finish_blocked( $status, 'oauth_issuer_unavailable' );
		$user_ids = self::enrolled_user_ids();
		if ( empty( $user_ids ) ) return self::finish_blocked( $status, 'oauth_subject_unavailable' );
		foreach ( $user_ids as $user_id ) {
			if ( ! class_exists( 'MAD4B_SCP_Policy' ) || ! MAD4B_SCP_Policy::can_connect_user( $user_id ) ) return self::finish_blocked( $status, 'oauth_subject_not_enrolled' );
		}
		$environment = self::current_environment();
		$agent_slug = self::agent_slug();
		$agent = self::agent_by_slug( $agent_slug );
		$primary_user_id = (int) reset( $user_ids );
		if ( ! $agent ) return self::finish_blocked( $status, 'exact_agent_missing' );
		if ( 'enabled' !== (string) $agent['status'] || $environment !== (string) $agent['environment'] || (int) $agent['wp_user_id'] !== $primary_user_id ) return self::finish_blocked( $status, 'exact_agent_state_mismatch' );

		$desired_subjects = array();
		$subject_blockers = array();
		foreach ( $user_ids as $user_id ) {
			$fingerprint = self::subject_fingerprint( $issuer, $user_id );
			$desired_subjects[ $fingerprint ] = true;
			$identity = array( 'authenticated' => true, 'subject_type' => 'oauth', 'subject_fingerprint' => $fingerprint );
			$bound = MAD4B_SCP_Agent_Registry::resolve_agent( $identity );
			if ( is_wp_error( $bound ) || ( (int) ($bound['id'] ?? 0) !== (int) $agent['id']
				&& ! self::is_exact_delegated_oauth_agent( $bound, $user_id ) ) )
				$subject_blockers[] = 'exact_subject_binding_missing:user:' . $user_id;
		}
		$subjects = MAD4B_SCP_Agent_Registry::subjects_for_agent( $agent['id'], 'oauth' );
		foreach ( $subjects as $subject ) {
			$fingerprint = isset( $subject['subject_fingerprint'] ) ? strtolower( (string) $subject['subject_fingerprint'] ) : '';
			if ( 'enabled' === (string) $subject['status'] && ! isset( $desired_subjects[ $fingerprint ] ) ) $subject_blockers[] = 'stale_enabled_subject:' . $fingerprint;
		}

		$tools = self::write_tools();
		if ( empty( $tools ) ) return self::finish_blocked( $status, 'write_tool_inventory_empty' );
		$desired_grants = array();
		$inventory_rows = array();
		$grant_blockers = array();
		foreach ( $tools as $ability ) {
			if ( 'mad4b/database-raw-query' === $ability ) { $grant_blockers[] = 'breakglass_leak'; continue; }
			$provider = MAD4B_SCP_Servers::provider_for_ability( 'mad4b-write', $ability );
			if ( null === $provider ) { $grant_blockers[] = 'unmounted:' . $ability; continue; }
			$key = (string) $ability . "\0" . (string) $provider;
			$desired_grants[ $key ] = array( 'ability' => (string) $ability, 'provider' => (string) $provider );
			$inventory_rows[] = array( 'ability' => (string) $ability, 'provider' => (string) $provider );
		}
		$existing_grants = MAD4B_SCP_Agent_Registry::grants_for_agent( $agent['id'], 'mad4b-write' );
		$seen = array();
		foreach ( $existing_grants as $grant ) {
			if ( 'allow' !== (string) $grant['effect'] ) continue;
			$key = (string) $grant['ability_name'] . "\0" . (string) $grant['provider'];
			if ( ! isset( $desired_grants[ $key ] ) ) $grant_blockers[] = 'stale_allow:' . (string) $grant['ability_name'];
			if ( $environment !== (string) $grant['environment'] ) $grant_blockers[] = 'non_environment_allow:' . (string) $grant['ability_name'];
			if ( isset( $seen[ $key ] ) ) $grant_blockers[] = 'duplicate_allow:' . (string) $grant['ability_name'];
			$seen[ $key ] = true;
		}
		$existing = 0;
		foreach ( $desired_grants as $desired ) {
			$grant = MAD4B_SCP_Agent_Registry::exact_grant( $agent['id'], 'mad4b-write', $desired['ability'], $desired['provider'] );
			if ( is_wp_error( $grant ) || $environment !== (string) $grant['environment'] || 'allow' !== (string) $grant['effect'] ) {
				$grant_blockers[] = 'exact_grant_missing:' . $desired['ability'];
				continue;
			}
			++$existing;
		}
		usort( $inventory_rows, static function ( $a, $b ) { return strcmp( $a['ability'] . "\0" . $a['provider'], $b['ability'] . "\0" . $b['provider'] ); } );
		$registry_counts = MAD4B_SCP_Agent_Registry::counts();
		if ( ! empty( $registry_counts['wildcard_grants'] ) ) $grant_blockers[] = 'wildcard_grant_detected';
		$all_blockers = array_values( array_unique( array_merge( $subject_blockers, $grant_blockers ) ) );
		sort( $all_blockers, SORT_STRING );
		$status['agent_public_id'] = (string) $agent['public_id'];
		$status['agent_slug'] = $agent_slug;
		$status['oauth_user_ids'] = array_values( array_map( 'absint', $user_ids ) );
		$status['subject_count_expected'] = count( $desired_subjects );
		$status['stale_subjects_disabled'] = 0;
		$status['write_tool_count'] = count( $tools );
		$status['write_inventory_fingerprint'] = hash( 'sha256', wp_json_encode( $inventory_rows, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
		$status['exact_grants_existing'] = $existing;
		$status['exact_grants_created'] = 0;
		$status['stale_allow_grants_revoked'] = 0;
		$status['grant_blockers'] = $all_blockers;
		$status = array_merge( $status, self::approval_policy_projection( false ) );
		$status['production_write_confirmed'] = 'production' === $environment && class_exists( 'MAD4B_SCP_Site_Profile' ) && MAD4B_SCP_Site_Profile::write_enabled();
		$status['breakglass_included'] = in_array( 'mad4b/database-raw-query', $tools, true );
		$status['ready'] = empty( $all_blockers ) && ! $status['breakglass_included'];
		$status['state'] = $status['ready'] ? 'ready' : 'blocked';
		$status['blocker'] = $status['ready'] ? '' : ( ! empty( $all_blockers ) ? 'authority_exact_state_incomplete' : 'breakglass_leak' );
		$status['updated_at'] = gmdate( 'c' );
		$status['remote_transport'] = 'mad4b-chatgpt';
		$status['authority_server'] = 'mad4b-write';
		$status['oauth_role'] = 'identity_only';
		$status['write_authority_components'] = array( 'site_profile', 'exact_origin', 'oauth_identity', 'nhi_subject_binding', 'exact_mad4b_write_grant', 'provider_runtime', 'global_mutation_gate', 'budget_reservation', 'normal_write_one_time_exact_approval_or_bounded_ai_review_delegation', 'audit' );
		if ( $status['ready'] ) self::persist_ready_status( $status, 0, $existing, 0, 0 );
		self::$status = $status;
		return $status;
	}

	/** Explicit remote diagnostic; keep the internal execution hot path unchanged. */
	public static function reconciliation_plan_with_actor_observation() {
		$plan = self::reconciliation_plan();
		$plan['exact_plan_actor_observation'] = class_exists( 'MAD4B_SCP_Staging_Write_Grant_Reconciliation_Plan' )
			? MAD4B_SCP_Staging_Write_Grant_Reconciliation_Plan::observe_actor_binding()
			: array( 'state' => 'not_observed', 'blockers' => array(),
				'read_only' => true, 'authorizing' => false, 'mutation_performed' => false );
		return $plan;
	}

	public static function register_status_ability() {
		if ( ! function_exists( 'wp_register_ability' ) ) return;
		if ( ! wp_has_ability( 'mad4b/write-authority-status' ) ) wp_register_ability( 'mad4b/write-authority-status', array(
			'label' => 'Get Governed Write Authority Status',
			'description' => 'Read current candidate-bound, zero-drift NHI/grant/approval truth for governed writes; persisted checkpoint readiness is reported separately.',
			'category' => 'mad4b-read',
			'execute_callback' => array( __CLASS__, 'current_status' ),
			'permission_callback' => array( 'MAD4B_SCP_Policy', 'can_read' ),
			'output_schema' => array( 'type' => 'object', 'additionalProperties' => true ),
			'meta' => array(
				'public' => false,
				'show_in_rest' => false,
				'mcp' => array( 'public' => false, 'type' => 'tool', 'surface' => 'read' ),
				'annotations' => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ),
			),
		) );

		if ( ! wp_has_ability( 'mad4b/write-authority-reconciliation-plan' ) ) wp_register_ability( 'mad4b/write-authority-reconciliation-plan', array(
			'label' => 'Get Governed Write Authority Reconciliation Plan',
			'description' => 'Read the exact missing/stale governed write grants without mutating authority.',
			'category' => 'mad4b-read',
			'execute_callback' => array( __CLASS__, 'reconciliation_plan_with_actor_observation' ),
			'permission_callback' => array( 'MAD4B_SCP_Policy', 'can_read' ),
			'input_schema' => array( 'type' => 'object', 'additionalProperties' => false ),
			'output_schema' => array( 'type' => 'object', 'additionalProperties' => true ),
			'meta' => array(
				'public' => false,
				'show_in_rest' => false,
				'mcp' => array( 'public' => false, 'type' => 'tool', 'surface' => 'read' ),
				'annotations' => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ),
			),
		) );
	}

	private static function persist_ready_status( array &$status, $granted, $existing, $revoked, $subjects_disabled ) {
		$stored = get_option( self::OPTION, array() );
		$keys = array( 'agent_public_id', 'write_tool_count', 'write_inventory_fingerprint', 'site_uuid', 'site_profile_revision', 'site_profile_digest', 'environment', 'origin' );
		// Inventory equality is not proof that the underlying grants are
		// unchanged. Persist real reconciliation changes even when the list of
		// mounted abilities stays identical.
		$changed = ! is_array( $stored ) || self::CONTRACT !== ( $stored['contract'] ?? null )
			|| 'ready' !== ( $stored['state'] ?? null ) || empty( $stored['ready'] ) || ! empty( $stored['blocker'] )
			|| 0 !== (int) $granted || 0 !== (int) $revoked || 0 !== (int) $subjects_disabled
			|| ! empty( $status['broad_environment_grants_revoked'] ) || ! empty( $status['duplicate_exact_allow_grants_revoked'] );
		foreach ( $keys as $key ) {
			if ( $changed ) break;
			if ( ! array_key_exists( $key, $stored ) || ! array_key_exists( $key, $status ) || (string) $stored[ $key ] !== (string) $status[ $key ] ) $changed = true;
		}
		if ( $changed ) {
			// Never carry a binding from the superseded checkpoint into a new
			// grant state. Record actual invalidation separately from legacy
			// records containing only the contract name and no binding evidence.
			if ( is_array( $stored ) && self::has_binding_history( $stored ) ) {
				$status['candidate_binding_invalidated'] = true;
			}
			foreach ( array( 'source_commit_sha', 'build_fingerprint', 'package_manifest_digest', 'artifact_identity', 'candidate_bound_at' ) as $key ) unset( $status[ $key ] );
			if ( class_exists( 'MAD4B_SCP_Audit' ) ) {
				MAD4B_SCP_Audit::record( 'mad4b/governed-write-authority-reconciled', array(
					'agent_public_id' => $status['agent_public_id'],
					'site_uuid' => $status['site_uuid'],
					'site_profile_revision' => $status['site_profile_revision'],
					'site_profile_digest' => $status['site_profile_digest'],
					'write_tool_count' => $status['write_tool_count'],
					'write_inventory_fingerprint' => $status['write_inventory_fingerprint'],
					'exact_grants_created' => (int) $granted,
					'exact_grants_existing' => (int) $existing,
					'stale_allow_grants_revoked' => (int) $revoked,
					'stale_subjects_disabled' => (int) $subjects_disabled,
					'environment' => $status['environment'],
					'origin' => $status['origin'],
					'breakglass_included' => false,
				), 'ok' );
			}
			update_option( self::OPTION, $status, false );
			if ( get_option( self::OPTION, false ) !== $status ) {
				$status['ready'] = false;
				$status['state'] = 'blocked';
				$status['blocker'] = 'authority_checkpoint_readback_failed';
				$status['persistence'] = 'readback_failed';
				$recovery = self::persist_blocked_checkpoint( $status );
				$status['checkpoint_fail_closed_verified'] = true === $recovery;
				if ( is_wp_error( $recovery ) ) {
					$status['recovery_required'] = true;
					$status['recovery_error'] = $recovery->get_error_code();
				}
				return;
			}
			$status['persistence'] = 'recorded';
		} else {
			$status['persistence'] = 'unchanged';
			$status['persisted_updated_at'] = isset( $stored['updated_at'] ) ? (string) $stored['updated_at'] : '';
			// A no-op finalizer publishes a new request-local status. Keep the
			// existing binding evidence instead of masking it until the next
			// request. Never create, refresh or transfer a binding on this path.
			if ( self::CONTRACT === ( $stored['contract'] ?? null ) && 'ready' === ( $stored['state'] ?? null )
				&& 0 === (int) $granted && 0 === (int) $revoked && 0 === (int) $subjects_disabled
				&& empty( $status['broad_environment_grants_revoked'] ) && empty( $status['duplicate_exact_allow_grants_revoked'] ) ) {
				foreach ( array( 'candidate_binding_contract', 'source_commit_sha', 'build_fingerprint', 'package_manifest_digest', 'artifact_identity', 'candidate_bound_at', 'candidate_binding_invalidated' ) as $key ) {
					if ( array_key_exists( $key, $stored ) ) $status[ $key ] = $stored[ $key ];
				}
			}
		}
	}

	private static function deprovision_managed_authority( array &$status ) {
		if ( ! class_exists( 'MAD4B_SCP_Schema' ) || ! MAD4B_SCP_Schema::critical_ready() || ! class_exists( 'MAD4B_SCP_Agent_Registry' ) ) return;
		$agent = self::agent_by_slug( self::agent_slug() );
		if ( ! $agent ) return;
		$changed = false;
		$subjects = MAD4B_SCP_Agent_Registry::subjects_for_agent( $agent['id'], 'oauth' );
		foreach ( $subjects as $subject ) {
			if ( 'enabled' !== (string) $subject['status'] ) continue;
			$result = MAD4B_SCP_Agent_Registry::set_subject_status( $agent['public_id'], 'oauth', $subject['subject_fingerprint'], 'disabled' );
			if ( ! is_wp_error( $result ) ) $changed = true;
		}
		$grants = MAD4B_SCP_Agent_Registry::grants_for_agent( $agent['id'], 'mad4b-write' );
		foreach ( $grants as $grant ) {
			if ( 'allow' !== (string) $grant['effect'] ) continue;
			$result = MAD4B_SCP_Agent_Registry::revoke_allow_grant_by_id( $agent['public_id'], (int) $grant['id'], 'mad4b-write' );
			if ( ! is_wp_error( $result ) ) $changed = true;
		}
		if ( 'enabled' === (string) $agent['status'] ) {
			$result = MAD4B_SCP_Agent_Registry::disable_agent( $agent['public_id'], (int) $agent['revision'] );
			if ( ! is_wp_error( $result ) ) $changed = true;
		}
		if ( $changed && class_exists( 'MAD4B_SCP_Audit' ) ) {
			MAD4B_SCP_Audit::record( 'mad4b/governed-write-authority-deprovisioned', array(
				'agent_public_id' => (string) $agent['public_id'],
				'site_uuid' => isset( $status['site_uuid'] ) ? (string) $status['site_uuid'] : '',
				'environment' => isset( $status['environment'] ) ? (string) $status['environment'] : '',
				'origin' => isset( $status['origin'] ) ? (string) $status['origin'] : '',
				'blocker' => isset( $status['blocker'] ) ? (string) $status['blocker'] : '',
			), 'ok' );
		}
	}

	private static function finish_blocked( array $status, $blocker ) {
		$status['blocker'] = sanitize_key( (string) $blocker );
		$status['state'] = 'blocked';
		$status['ready'] = false;
		self::$status = $status;
		self::$reconciling = false;
		return $status;
	}

	private static function agent_by_slug( $slug ) {
		global $wpdb;
		if ( ! class_exists( 'MAD4B_SCP_Schema' ) ) return null;
		$t = MAD4B_SCP_Schema::tables();
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t['agents']} WHERE slug = %s LIMIT 1", sanitize_key( (string) $slug ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		return $row ? $row : null;
	}

	private static function enrolled_user_ids() {
		$users = class_exists( 'MAD4B_SCP_Site_Profile' ) ? MAD4B_SCP_Site_Profile::oauth_user_ids() : array();
		if ( ! empty( $users ) ) return $users;
		$oauth = class_exists( 'MAD4B_SCP_Staging_OAuth_Autoconfig' ) ? MAD4B_SCP_Staging_OAuth_Autoconfig::status() : array();
		$user_id = isset( $oauth['wp_user_id'] ) ? absint( $oauth['wp_user_id'] ) : 0;
		return $user_id > 0 ? array( $user_id ) : array();
	}

	private static function oauth_issuer() {
		return class_exists( 'MAD4B_SCP_Local_OAuth_Server' ) ? rtrim( (string) MAD4B_SCP_Local_OAuth_Server::issuer(), '/' ) : '';
	}

	/**
	 * An enrolled OAuth user may legitimately authenticate through the
	 * existing delegated-user Agent instead of the governed-write Agent.
	 * This recognizes the identity owner; it DOES NOT grant any write ability.
	 * Exact write authorization remains operation/provider/target scoped.
	 */
	public static function is_exact_delegated_oauth_agent( $other, $user_id ) {
		$user_id = absint( $user_id );
		return $user_id > 0 && is_array( $other )
			&& 'mad4b-delegated-user-' . $user_id === (string) ( $other['slug'] ?? '' )
			&& 'enabled' === (string) ( $other['status'] ?? '' )
			&& (int) ( $other['wp_user_id'] ?? 0 ) === $user_id
			&& self::current_environment() === (string) ( $other['environment'] ?? '' )
			&& class_exists( 'MAD4B_SCP_Policy' )
			// WP_Error and other truthy policy results must never be accepted
			// as an explicit delegated-user connection decision.
			&& true === MAD4B_SCP_Policy::can_connect_user( $user_id );
	}

	private static function subject_fingerprint( $issuer, $user_id ) {
		return hash( 'sha256', 'oauth' . "\0" . (string) $issuer . "\0" . 'user:' . absint( $user_id ) );
	}

	private static function agent_slug() {
		if ( class_exists( 'MAD4B_SCP_Site_Profile' ) ) return sanitize_key( (string) MAD4B_SCP_Site_Profile::agent_slug() );
		return 'chatgpt-governed-write';
	}

	private static function current_environment() {
		return class_exists( 'MAD4B_SCP_Environment' ) ? MAD4B_SCP_Environment::effective() : ( class_exists( 'MAD4B_SCP_Site_Profile' ) ? sanitize_key( (string) MAD4B_SCP_Site_Profile::current_environment() ) : ( function_exists( 'wp_get_environment_type' ) ? sanitize_key( (string) wp_get_environment_type() ) : 'unknown' ) );
	}

	private static function production_environment() {
		return 'production' === self::current_environment();
	}

	private static function base_status() {
		$environment = self::current_environment();
		$origin = class_exists( 'MAD4B_SCP_Site_Profile' ) ? MAD4B_SCP_Site_Profile::current_origin() : '';
		$profile_status = class_exists( 'MAD4B_SCP_Site_Profile' ) ? MAD4B_SCP_Site_Profile::status() : array();
		$configured = ! empty( $profile_status['configured'] );
		$origin_enrolled = class_exists( 'MAD4B_SCP_Site_Profile' ) && MAD4B_SCP_Site_Profile::origin_enrolled();
		$site_urls_match = class_exists( 'MAD4B_SCP_Site_Profile' ) && MAD4B_SCP_Site_Profile::site_urls_match_enrollment();
		$exact_profile_bound = $origin_enrolled && $site_urls_match;
		$write_enabled = class_exists( 'MAD4B_SCP_Site_Profile' ) && MAD4B_SCP_Site_Profile::write_enabled();
		$eligible = $configured && $exact_profile_bound && $write_enabled;
		$blocker = '';
		if ( ! $configured ) $blocker = 'site_profile_unconfigured';
		elseif ( ! $origin_enrolled ) {
			$profile_blockers = isset( $profile_status['blockers'] ) && is_array( $profile_status['blockers'] ) ? $profile_status['blockers'] : array();
			$blocker = ! empty( $profile_blockers ) ? sanitize_key( (string) reset( $profile_blockers ) ) : 'site_profile_drift';
		} elseif ( ! $site_urls_match ) $blocker = 'site_profile_site_urls_mismatch';
		elseif ( ! $write_enabled ) $blocker = 'site_profile_write_disabled';

		$status = array(
			'contract' => self::CONTRACT,
			'version' => self::VERSION,
			'environment' => $environment,
			'origin' => $origin,
			'host' => class_exists( 'MAD4B_SCP_Site_Profile' ) ? MAD4B_SCP_Site_Profile::current_host() : '',
			'site_uuid' => class_exists( 'MAD4B_SCP_Site_Profile' ) ? MAD4B_SCP_Site_Profile::site_uuid() : '',
			'site_profile_revision' => class_exists( 'MAD4B_SCP_Site_Profile' ) ? MAD4B_SCP_Site_Profile::revision() : 0,
			'site_profile_digest' => class_exists( 'MAD4B_SCP_Site_Profile' ) ? MAD4B_SCP_Site_Profile::profile_digest() : '',
			'profile_origin_enrolled' => $origin_enrolled,
			'profile_site_urls_match' => $site_urls_match,
			'exact_profile_bound' => $exact_profile_bound,
			'profile_write_enabled' => $write_enabled,
			'eligible' => $eligible,
			'ready' => false,
			'state' => $eligible ? 'pending' : 'ineligible',
			'blocker' => $blocker,
			'mutation_gate_configured' => false,
			'configuration_source' => 'none',
			'production_mutation_enabled' => class_exists( 'MAD4B_SCP_Governed_Runtime_Gates' ) ? MAD4B_SCP_Governed_Runtime_Gates::production_mutation_enabled() : false,
			'production_auto_enable' => class_exists( 'MAD4B_SCP_Governed_Runtime_Gates' ) ? MAD4B_SCP_Governed_Runtime_Gates::production_auto_enable() : false,
			'raw_sql_breakglass_enabled' => class_exists( 'MAD4B_SCP_Governed_Runtime_Gates' ) ? MAD4B_SCP_Governed_Runtime_Gates::raw_sql_breakglass_enabled() : false,
			'raw_sql_write_enabled' => class_exists( 'MAD4B_SCP_Governed_Runtime_Gates' ) ? MAD4B_SCP_Governed_Runtime_Gates::raw_sql_write_enabled() : false,
			'raw_sql_ddl_enabled' => class_exists( 'MAD4B_SCP_Governed_Runtime_Gates' ) ? MAD4B_SCP_Governed_Runtime_Gates::raw_sql_ddl_enabled() : false,
			'production_write_confirmed' => 'production' === $environment && $write_enabled,
			'breakglass_auto_enable' => false,
			'breakglass_included' => false,
		);
		// Observe the approval policy once per projection, not once per field.
		// Independent calls still re-evaluate current eligibility and request scope.
		$approval_policy = self::approval_policy_projection();
		return $status + array(
			'all_remote_writes_require_exact_approval' => $approval_policy['all_remote_writes_require_exact_approval'],
			'normal_remote_writes_require_exact_approval' => true,
			'remote_write_approval_policy' => $approval_policy['remote_write_approval_policy'],
			'remote_write_prior_approval_exceptions' => $approval_policy['remote_write_prior_approval_exceptions'],
			'candidate_bootstrap_contract' => self::CANDIDATE_BOOTSTRAP_CONTRACT,
			'remote_transport' => 'mad4b-chatgpt',
			'authority_server' => 'mad4b-write',
			'oauth_role' => 'identity_only',
		);
	}
}

