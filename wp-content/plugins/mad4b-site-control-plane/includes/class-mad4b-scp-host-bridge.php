<?php

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * WordPress control/enqueue plane for bounded Host Runner operations.
 *
 * This class never executes host commands. It writes hashed semantic submissions
 * to a dedicated spool after normal MAD4B authority checks.
 */
final class MAD4B_SCP_Host_Bridge {
	const CONTRACT = 'mad4b.host-bridge.v1';
	const PLAN_CONTRACT = 'mad4b.host-operation-plan.v1';
	const SUBMISSION_CONTRACT = 'mad4b.host-bridge-submission.v1';
	const MAX_JSON_BYTES = 131072;

	private static $booted = false;

	private static $operations = array(
		'runtime.status.read' => array( 'version' => 1, 'risk' => 'read_only', 'approval_required' => false ),
		'operator.shell' => array( 'version' => 1, 'risk' => 'reversible_write', 'approval_required' => true ),
		'operator.wp-cli' => array( 'version' => 1, 'risk' => 'reversible_write', 'approval_required' => true ),
		'operator.sql.read' => array( 'version' => 1, 'risk' => 'read_only', 'approval_required' => false ),
		'operator.sql.write' => array( 'version' => 1, 'risk' => 'reversible_write', 'approval_required' => true ),
		'operator.sql.schema' => array( 'version' => 1, 'risk' => 'reversible_write', 'approval_required' => true ),
		'filesystem.hash.read' => array( 'version' => 1, 'risk' => 'read_only', 'approval_required' => false ),
		'package.integrity.verify' => array( 'version' => 1, 'risk' => 'read_only', 'approval_required' => false ),
		'workspace.file.replace' => array( 'version' => 1, 'risk' => 'reversible_write', 'approval_required' => true ),
		'workspace.file.rollback' => array( 'version' => 1, 'risk' => 'reversible_write', 'approval_required' => true ),
		'wordpress_plugin_deploy' => array( 'version' => 1, 'risk' => 'reversible_write', 'approval_required' => true ),
		'wordpress_plugin_rollback' => array( 'version' => 1, 'risk' => 'reversible_write', 'approval_required' => true ),
		'wordpress_environment_sync' => array( 'version' => 1, 'risk' => 'reversible_write', 'approval_required' => true ),
		'wordpress_environment_rollback' => array( 'version' => 1, 'risk' => 'reversible_write', 'approval_required' => true ),
	);

	public static function boot() {
		if ( self::$booted ) return;
		self::$booted = true;
		add_action( 'wp_abilities_api_init', array( __CLASS__, 'register_abilities' ), 40 );
	}

	public static function register_abilities() {
		if ( ! function_exists( 'wp_register_ability' ) ) return;
		self::register( 'mad4b/host-operation-capabilities', 'Host Operation Capabilities', 'capabilities', true );
		self::register( 'mad4b/host-operation-plan', 'Plan Host Operation', 'plan', true );
		self::register( 'mad4b/site-profile-environment-reconcile-plan', 'Plan Profile Environment Reconciliation', 'profile_environment_reconcile_plan', true );
		self::register( 'mad4b/host-operation-apply', 'Apply Host Operation Plan', 'apply', false );
		self::register( 'mad4b/host-operation-status', 'Host Operation Status', 'status', true );
		self::register( 'mad4b/host-operation-cancel', 'Cancel Queued Host Operation', 'cancel', false );
		self::register( 'mad4b/host-operation-repair-plan', 'Plan Host Operation Repair', 'repair_plan', true );
		self::register( 'mad4b/host-operation-requeue', 'Requeue Host Operation', 'requeue', false );
		self::register( 'mad4b/host-operation-receipt', 'Read Host Operation Receipt', 'receipt', true );
		self::register( 'mad4b/host-node-inventory-verification', 'Verify Signed Host Node Inventory', 'node_inventory_verification', true );
		self::register( 'mad4b/host-environment-sync-verification', 'Verify Fresh Host Environment Synchronization', 'environment_sync_verification', true );
		self::register( 'mad4b/host-doctor', 'Host Runner Doctor', 'doctor', true );
		self::register( 'mad4b/host-identity-migration-plan', 'Dynamic Host Identity Migration Readiness', 'host_identity_migration_plan', true );
	}

	private static function register( $name, $label, $method, $readonly ) {
		if ( function_exists( 'wp_has_ability' ) && wp_has_ability( $name ) ) return;
		wp_register_ability(
			$name,
			array(
				'label' => $label,
				'description' => $label . ' through the bounded MAD4B Host Bridge.',
				'category' => $readonly ? 'mad4b-read' : 'mad4b-write',
				'execute_callback' => array( __CLASS__, $method ),
				'permission_callback' => $readonly ? array( 'MAD4B_SCP_Policy', 'can_read' ) : array( 'MAD4B_SCP_Policy', 'can_mutate' ),
				'input_schema' => array( 'type' => 'object', 'additionalProperties' => true ),
				'output_schema' => array( 'type' => 'object', 'additionalProperties' => true ),
				'meta' => array(
					'public' => false,
					'show_in_rest' => false,
					'mcp' => array( 'public' => false, 'type' => 'tool', 'surface' => $readonly ? 'read' : 'write' ),
					'annotations' => array(
						'readonly' => (bool) $readonly,
						'destructive' => ! $readonly,
						'idempotent' => (bool) $readonly,
					),
				),
			)
		);
	}

	public static function capabilities( $input = array() ) {
		unset( $input );
		$ops = array();
		foreach ( self::$operations as $id => $row ) {
			$ops[] = array(
				'operation_id' => $id,
				'operation_version' => (int) $row['version'],
				'risk' => (string) $row['risk'],
				'approval_required' => (bool) $row['approval_required'],
				'execution_location' => 'host_runner',
			);
		}
		return array(
			'contract' => self::CONTRACT,
			'operations' => $ops,
			'generic_shell_available' => false,
			'raw_sql_available' => false,
			'caller_executable_paths_allowed' => false,
			'caller_command_strings_allowed' => false,
			'production_authorized' => false,
			'authorizing' => false,
			'mutation_performed' => false,
		);
	}

	/**
	 * Pure migration reducer. A read-only signature is evidence of the Host
	 * identity for this request, never an authorization for an existing write.
	 * Neither the legacy HMAC consumer nor the Host Runner job integrity MAC
	 * can be derived from a host signature.
	 */
	public static function identity_migration_decision( array $site, array $host ) {
		$staging = 'staging' === (string) ( $site['configured_environment'] ?? '' )
			&& 'staging' === (string) ( $site['wordpress_environment'] ?? '' )
			&& ! empty( $site['wordpress_environment_explicit'] )
			&& ! empty( $site['origin_match'] ) && ! empty( $site['environment_match'] )
			&& ! empty( $site['authority_ready'] );
		$signed = ! empty( $host['verified'] )
			&& 'fresh_host_identity_verified' === (string) ( $host['state'] ?? '' )
			&& ! empty( $host['one_authoritative_source'] )
			&& empty( $host['authorizing'] ) && empty( $host['mutation_performed'] );
		$legacy = ! empty( $site['deployment_binding_configured'] );
		$dual = $signed && $legacy;
		$state = ! $staging ? 'blocked_non_staging_or_inexact_site'
			: ( $dual ? 'blocked_multiple_host_identity_roots'
			: ( ! $signed ? 'signed_host_proof_not_verified'
			: 'signed_host_verified_legacy_consumers_not_migrated' ) );
		$action = ! $staging ? 'review_exact_staging_profile'
			: ( $dual ? 'resolve_source_conflict_without_creating_second_secret'
			: ( ! $signed ? 'establish_fresh_enrolled_host_signature'
			: 'implement_versioned_signed_host_operation_adapter' ) );
		$operations = array();
		foreach ( array(
			'wordpress_environment_sync' => 'legacy_deployment_hmac_and_host_receipt',
			'wordpress_environment_rollback' => 'legacy_signed_receipt_and_job_approval',
			'wordpress_plugin_deploy' => 'host_runner_integrity_mac_and_exact_package',
			'wordpress_plugin_rollback' => 'host_runner_integrity_mac_and_exact_receipt',
		) as $id => $legacy_protocol ) {
			$operations[] = array(
				'operation_id' => $id,
				'legacy_protocol' => $legacy_protocol,
				'new_signed_protocol_accepted' => false,
				'write_execution_unlocked' => false,
				'fresh_plan_and_owner_approval_required' => true,
			);
		}
		return array(
			'contract' => 'mad4b.host-identity-migration-plan.v1',
			'state' => $state,
			'next_action_id' => $action,
			'current_enrolled_host_signer_verified' => $signed,
			'legacy_deployment_binding_present' => $legacy,
			'multiple_identity_roots_detected' => $dual,
			'physical_target_binding_required' => true,
			'legacy_operations' => $operations,
			'operation_approval_migrated' => false,
			'rollout_policy' => array(
				'one_enrolled_host_signer' => true,
				'no_implicit_hmac_substitution' => true,
				'fresh_host_attestation_per_sensitive_operation' => true,
				'exact_plan_and_host_target_binding' => true,
				'write_grant_requires_independent_approval' => true,
				'read_not_apply' => true,
			),
			'ready_for_host_write' => false,
			'authorizing' => false, 'read_only' => true,
			'mutation_performed' => false, 'production_authorized' => false,
		);
	}

	public static function host_identity_migration_plan( $input = array() ) {
		if ( null === $input ) $input = array();
		if ( ! is_array( $input ) || ! empty( $input ) )
			return new WP_Error( 'mad4b_host_identity_migration_input_invalid', 'Only empty read-only discovery input is accepted.' );
		$site = class_exists( 'MAD4B_SCP_Site_Profile' ) ? MAD4B_SCP_Site_Profile::status() : array();
		$host = class_exists( 'MAD4B_SCP_Host_Identity_Live' )
			? MAD4B_SCP_Host_Identity_Live::observe( is_array( $site ) ? $site : array() ) : array();
		return self::identity_migration_decision(
			is_array( $site ) ? $site : array(), is_array( $host ) ? $host : array()
		);
	}

	/** Profile drives the desired environment; no caller-supplied host values. */
	public static function profile_environment_reconcile_readiness( array $status ) {
		if ( 'staging' !== (string) ( $status['configured_environment'] ?? '' ) ) return 'blocked_non_staging_profile';
		if ( 'host_managed' !== (string) ( $status['environment_sync_mode'] ?? '' ) ) return 'blocked_host_managed_mode_disabled';
		if ( 'host_aligned' === (string) ( $status['environment_sync_state'] ?? '' ) ) return 'already_aligned';
		if ( ! empty( $status['wordpress_environment_explicit'] ) ) return 'blocked_explicit_host_conflict';
		if ( empty( $status['authority_ready'] ) || empty( $status['origin_match'] )
			|| empty( $status['environment_match'] ) || empty( $status['profile_environment_authoritative'] ) ) return 'blocked_site_identity';
		if ( empty( $status['deployment_binding_configured'] ) || empty( $status['deployment_binding_bound'] )
			|| empty( $status['deployment_binding_match'] ) || empty( $status['same_origin_clone_protection'] ) ) return 'blocked_host_binding';
		if ( 'production' !== (string) ( $status['wordpress_environment'] ?? '' )
			|| 'awaiting_host_bootstrap' !== (string) ( $status['environment_sync_state'] ?? '' ) )
			return 'blocked_host_environment_conflict';
		return 'ready_for_host_plan';
	}

	public static function profile_environment_reconcile_plan( $input = array() ) {
		if ( ! is_array( $input ) || array_diff( array_keys( $input ), array( 'runner_profile_id', 'reason' ) ) )
			return new WP_Error( 'mad4b_host_profile_reconcile_input_invalid', 'Only exact Host Runner profile and reason are accepted.' );
		if ( ! class_exists( 'MAD4B_SCP_Site_Profile' ) )
			return new WP_Error( 'mad4b_host_profile_reconcile_profile_missing', 'Site Profile unavailable.' );
		$status = MAD4B_SCP_Site_Profile::status();
		$decision = is_array( $status ) ? self::profile_environment_reconcile_readiness( $status ) : 'blocked_profile_unavailable';
		$result = array(
			'contract' => 'mad4b.site-profile-host-environment-reconcile.v1',
			'state' => $decision,
			'desired_wordpress_environment' => 'ready_for_host_plan' === $decision ? 'staging' : '',
			'host_plan' => array(), 'eligible' => false, 'approval_required' => true,
			'fresh_wordpress_request_verification_required' => true,
			'authorizing' => false, 'host_mutation_performed' => false, 'production_authorized' => false,
		);
		if ( 'ready_for_host_plan' !== $decision ) return $result;
		$id = isset( $input['runner_profile_id'] ) ? sanitize_key( (string) $input['runner_profile_id'] ) : '';
		$reason = isset( $input['reason'] ) ? trim( sanitize_text_field( (string) $input['reason'] ) ) : '';
		if ( '' === $id || strlen( $reason ) < 3 || strlen( $reason ) > 500 ) {
			$result['state'] = 'blocked_runner_profile_or_reason_required';
			return $result;
		}
		$plan = self::plan( array( 'operation_id' => 'wordpress_environment_sync',
			'runner_profile_id' => $id, 'arguments' => array( 'reason' => $reason ) ) );
		if ( is_wp_error( $plan ) ) { $result['state'] = $plan->get_error_code(); return $result; }
		$result['state'] = 'host_plan_ready_for_separate_approval';
		$result['host_plan'] = $plan;
		$result['eligible'] = true;
		return $result;
	}

	public static function plan( $input ) {
		$operation_id = isset( $input['operation_id'] ) ? (string) $input['operation_id'] : '';
		if ( ! isset( self::$operations[ $operation_id ] ) ) return new WP_Error( 'mad4b_host_operation_unknown', 'Host operation is not in the bounded registry.' );
		$args = isset( $input['arguments'] ) && is_array( $input['arguments'] ) ? $input['arguments'] : array();
		$profile_id = isset( $input['runner_profile_id'] ) ? sanitize_key( (string) $input['runner_profile_id'] ) : '';
		if ( '' === $profile_id ) return new WP_Error( 'mad4b_host_runner_profile_required', 'Exact Host Runner profile is required.' );
		if ( 0 === strpos( $operation_id, 'operator.' ) ) {
			$expected_profile = MAD4B_SCP_Operator_Runner_Profile::current_id();
			if ( is_wp_error( $expected_profile ) ) return $expected_profile;
			if ( ! hash_equals( $expected_profile, $profile_id ) ||
				! class_exists( 'MAD4B_SCP_Operator_Bridge' ) ||
				! MAD4B_SCP_Operator_Bridge::request_authority_matches( $operation_id, $args ) )
				return new WP_Error( 'mad4b_host_operator_scope_required', 'Only a verified request-local OAuth operator session may submit operator jobs.' );
		}

		$target = self::target_identity();
		if ( is_wp_error( $target ) ) return $target;
		if ( 'wordpress_plugin_deploy' === $operation_id ) {
			$args = self::wordpress_plugin_deploy_arguments( $args, $profile_id, $target );
			if ( is_wp_error( $args ) ) return $args;
		}
		if ( 'wordpress_plugin_rollback' === $operation_id ) {
			$args = self::wordpress_plugin_rollback_arguments( $args, $profile_id, $target );
			if ( is_wp_error( $args ) ) return $args;
		}
		if ( 'wordpress_environment_sync' === $operation_id ) {
			$args = self::wordpress_environment_sync_arguments( $args, $profile_id, $target );
			if ( is_wp_error( $args ) ) return $args;
		}
		if ( 'wordpress_environment_rollback' === $operation_id ) {
			$args = self::wordpress_environment_rollback_arguments( $args, $profile_id, $target );
			if ( is_wp_error( $args ) ) return $args;
		}
		$plan = array(
			'contract' => self::PLAN_CONTRACT,
			'operation_id' => $operation_id,
			'operation_version' => (int) self::$operations[ $operation_id ]['version'],
			'risk' => (string) self::$operations[ $operation_id ]['risk'],
			'approval_required' => (bool) self::$operations[ $operation_id ]['approval_required'],
			'runner_profile_id' => $profile_id,
			'target' => $target,
			'arguments' => self::canonicalize( $args ),
			'submission_location' => 'wordpress_request',
			'execution_location' => 'host_runner',
			'commit_location' => 'host_runner',
			'production_authorized' => false,
			'created_at' => gmdate( 'c' ),
		);
		if ( is_wp_error( $plan['arguments'] ) ) return $plan['arguments'];
		$plan['plan_sha256'] = self::digest( $plan );
		$plan['authorizing'] = false;
		$plan['mutation_performed'] = false;
		return $plan;
	}

	public static function apply( $input ) {
		$plan = isset( $input['plan'] ) && is_array( $input['plan'] ) ? $input['plan'] : array();
		$plan_check = self::validate_plan( $plan );
		if ( is_wp_error( $plan_check ) ) return $plan_check;
		$operation_id = (string) $plan['operation_id'];
		if ( 'wordpress_environment_sync' === $operation_id ) {
			$nested = isset( $plan['arguments']['plan'] ) && is_array( $plan['arguments']['plan'] )
				? $plan['arguments']['plan'] : array();
			$target = self::target_identity();
			if ( is_wp_error( $target ) ) return $target;
			$expected = self::wordpress_environment_sync_arguments(
				array( 'reason' => $nested['reason'] ?? '' ), (string) $plan['runner_profile_id'], $target
			);
			if ( is_wp_error( $expected ) ) return $expected;
			if ( ! hash_equals( (string) ( $expected['plan']['plan_sha256'] ?? '' ),
				(string) ( $nested['plan_sha256'] ?? '' ) ) ) {
				return new WP_Error( 'mad4b_host_wp_environment_profile_plan_stale',
					'Host-managed Site Profile or deployment binding changed since the exact plan was reviewed.' );
			}
		}
		$is_write = 'read_only' !== (string) self::$operations[ $operation_id ]['risk'];
		$approval_ref = isset( $input['approval_ref'] ) ? trim( (string) $input['approval_ref'] ) : '';
		if ( $is_write && '' === $approval_ref ) return new WP_Error( 'mad4b_host_operation_approval_required', 'Reversible Host operation requires an approval reference.' );

		$authority = array(
			'allowed' => true,
			'policy_decision_sha256' => '',
			'agent_public_id' => '',
			'approval_ticket_id' => '',
		);
		if ( $is_write ) {
			if ( ! class_exists( 'MAD4B_SCP_Authorization' ) ) return new WP_Error( 'mad4b_host_authorization_unavailable', 'MAD4B authorization service is unavailable.' );
			$server_id = isset( $input['server_id'] ) ? sanitize_key( (string) $input['server_id'] ) : '';
			if ( '' === $server_id ) return new WP_Error( 'mad4b_host_server_id_required', 'Exact MCP server id is required for Host write submission.' );
			$auth_input = array(
				'plan_sha256' => (string) $plan['plan_sha256'],
				'operation_id' => $operation_id,
				'runner_profile_id' => (string) $plan['runner_profile_id'],
				'approval_ref' => $approval_ref,
				'_mad4b_approval_ticket_id' => isset( $input['_mad4b_approval_ticket_id'] ) ? (string) $input['_mad4b_approval_ticket_id'] : '',
			);
			$authority = MAD4B_SCP_Authorization::claim_mutation( 'mad4b/host-operation-apply', $server_id, 'core', $auth_input );
			if ( is_wp_error( $authority ) ) return $authority;
		}

		$spool = self::spool_root();
		if ( is_wp_error( $spool ) ) return $spool;
		$job_id = isset( $input['job_id'] ) ? strtolower( trim( (string) $input['job_id'] ) ) : strtolower( wp_generate_uuid4() );
		if ( 1 !== preg_match( '/^[a-f0-9-]{36}$/', $job_id ) ) return new WP_Error( 'mad4b_host_job_id_invalid', 'Host job id is invalid.' );
		$idempotency_key = isset( $input['idempotency_key'] ) ? trim( (string) $input['idempotency_key'] ) : '';
		if ( '' === $idempotency_key || strlen( $idempotency_key ) > 191 ) return new WP_Error( 'mad4b_host_idempotency_invalid', 'Host idempotency key is required.' );

		$submission = array(
			'contract' => self::SUBMISSION_CONTRACT,
			'job_id' => $job_id,
			'idempotency_key' => $idempotency_key,
			'plan' => $plan,
			'plan_sha256' => (string) $plan['plan_sha256'],
			'approval_ref' => $approval_ref,
			'authority' => array(
				'policy_decision_sha256' => isset( $authority['policy_decision_sha256'] ) ? (string) $authority['policy_decision_sha256'] : '',
				'agent_public_id' => isset( $authority['agent_public_id'] ) ? (string) $authority['agent_public_id'] : '',
				'approval_ticket_id' => isset( $authority['approval_ticket_id'] ) ? (string) $authority['approval_ticket_id'] : '',
			),
			'submission_location' => 'wordpress_request',
			'execution_location' => 'host_runner',
			'commit_location' => 'host_runner',
			'created_at' => isset( $plan['created_at'] ) ? (string) $plan['created_at'] : '',
			'production_authorized' => false,
		);
		$submission['submission_sha256'] = self::digest( $submission );
        // An Operator job MUST carry a separate asymmetric seal. Do not alter
        // submission_sha256 semantics; the external worker verifies BOTH.
        $operator_seal = null;
        if ( 0 === strpos( $operation_id, 'operator.' ) ) {
            if ( ! class_exists( 'MAD4B_SCP_Operator_Attestation' ) ) {
                return new WP_Error( 'mad4b_operator_attestation_missing', 'Staging signing contract missing.' );
            }
            $operator_seal = MAD4B_SCP_Operator_Attestation::seal( $submission );
            if ( is_wp_error( $operator_seal ) ) return $operator_seal;
        }
		$path = $spool . '/queued/' . $job_id . '.json';
		if ( file_exists( $path ) ) {
			$existing = self::read_json( $path );
			if ( is_wp_error( $existing ) ) return $existing;
			if ( ! hash_equals( (string) $existing['submission_sha256'], (string) $submission['submission_sha256'] ) ) {
				return new WP_Error( 'mad4b_host_job_replay_conflict', 'Host job id already exists with different semantic submission.' );
			}
			$existing['replayed'] = true;
			$existing['host_mutation_performed'] = false;
			$existing['host_verification_pending'] = true;
			return $existing;
		}
		// Persist immutable detached seal before making the queued job visible.
        $seal_path = '';
        if ( null !== $operator_seal ) {
            $seal_dir = $spool . '/attestations';
            if ( is_link( $seal_dir ) || ( ! is_dir( $seal_dir ) && ! wp_mkdir_p( $seal_dir ) ) ) {
                return new WP_Error( 'mad4b_operator_attestation_directory_denied', 'Attestation store unavailable.' );
            }
            $seal_path = $seal_dir . '/' . $job_id . '.json';
            if ( file_exists( $seal_path ) || is_link( $seal_path ) ) {
                return new WP_Error( 'mad4b_operator_attestation_replay_denied', 'Operator seal already exists.' );
            }
            $seal_written = self::atomic_write( $seal_path, $operator_seal );
            if ( is_wp_error( $seal_written ) ) return $seal_written;
        }
        $write = self::atomic_write( $path, $submission );
        if ( is_wp_error( $write ) && '' !== $seal_path ) @unlink( $seal_path );
		if ( is_wp_error( $write ) ) return $write;
		$submission['queued'] = true;
		$submission['replayed'] = false;
		$submission['mutation_performed'] = true;
		// This describes the WordPress bridge spool write only. The Host config
		// remains untouched until independent Host Runner execution and readback.
		$submission['host_mutation_performed'] = false;
		$submission['host_verification_pending'] = true;
		return $submission;
	}

	public static function status( $input ) {
		$job_id = self::job_id_from_input( $input );
		if ( is_wp_error( $job_id ) ) return $job_id;
		$spool = self::spool_root();
		if ( is_wp_error( $spool ) ) return $spool;
		foreach ( array( 'receipts' => 'completed', 'recovery-required' => 'recovery_required', 'dead-letter' => 'dead_lettered', 'running' => 'running', 'queued' => 'queued', 'cancelled' => 'cancelled' ) as $dir => $state ) {
			$path = $spool . '/' . $dir . '/' . $job_id . '.json';
			if ( is_file( $path ) ) {
				return array(
					'contract' => 'mad4b.host-operation-status.v1',
					'job_id' => $job_id,
					'state' => $state,
					'evidence' => self::read_json( $path ),
					'mutation_performed' => false,
				);
			}
		}
		return new WP_Error( 'mad4b_host_job_missing', 'Host job was not found in the bounded spool.' );
	}

	public static function receipt( $input ) {
		$job_id = self::job_id_from_input( $input );
		if ( is_wp_error( $job_id ) ) return $job_id;
		$spool = self::spool_root();
		if ( is_wp_error( $spool ) ) return $spool;
		$path = $spool . '/receipts/' . $job_id . '.json';
		if ( ! is_file( $path ) ) return new WP_Error( 'mad4b_host_receipt_missing', 'Host execution receipt is not available.' );
		$row = self::read_json( $path );
		if ( is_wp_error( $row ) ) return $row;
        $seal_path = $spool . '/attestations/' . $job_id . '.json';
        if ( is_file( $seal_path ) || is_link( $seal_path ) ) {
            $seal = self::read_json( $seal_path );
            if ( is_wp_error( $seal ) ) return $seal;
            if ( ! class_exists( 'MAD4B_SCP_Operator_Receipt_Verifier' ) )
                return new WP_Error( 'mad4b_operator_receipt_verifier_missing', 'Operator verifier not registered.' );
            $target = self::target_identity();
            if ( is_wp_error( $target ) ) return $target;
            $verified = MAD4B_SCP_Operator_Receipt_Verifier::verify( $row, $seal, $job_id, $target );
            if ( is_wp_error( $verified ) ) return $verified;
            return array( 'contract' => 'mad4b.host-operation-receipt-read.v1',
                'receipt' => $row, 'operator_verification' => $verified, 'mutation_performed' => false );
        }
        $claimed_op = (string) ( $row['body']['operation_id'] ?? $row['operation_id'] ?? '' );
        if ( 0 === strpos( $claimed_op, 'operator.' ) )
            return new WP_Error( 'mad4b_operator_receipt_seal_missing', 'Operator receipt lacks its original signed job.' );
		return array( 'contract' => 'mad4b.host-operation-receipt-read.v1', 'receipt' => $row, 'mutation_performed' => false );
	}

	/**
	 * Independently join the durable Runner receipt to a NEW WordPress request.
	 * File readback alone is not evidence of a working Staging bootstrap.
	 * Never returns wp-config contents, binding secret or Host credentials.
	 */
    /**
     * PERMANENT ORIGINAL HOST NODE INVENTORY TRUST BOUNDARY:
     * Never accept a spool file, Option flag, or SHA as proof of a Host
     * membership. Reconstruct the exact read-only payload and verify it
     * with the ALREADY ENROLLED Host Ed25519 public key.
     * A signed local node is NOT an attestation of whole-company topology.
     */
    public static function node_inventory_verification( $input ) {
        if ( ! is_array( $input ) || array_keys( $input ) !== array( 'job_id' ) )
            return new WP_Error( 'mad4b_host_node_exact_job_required' );
        $read = self::receipt( $input );
        if ( is_wp_error( $read ) ) return $read;
        $row = $read['receipt'] ?? null;
        $result = is_array( $row['result'] ?? null ) ? $row['result'] : array();
        $seal = is_array( $row['host_node_inventory_attestation'] ?? null )
            ? $row['host_node_inventory_attestation'] : array();
        $target = self::target_identity();
        if ( is_wp_error( $target ) ) return $target;
        $job_id = self::job_id_from_input( $input );
        if ( is_wp_error( $job_id ) ) return $job_id;
        if ( ! is_array( $row ) || ( $row['contract'] ?? '' ) !== 'mad4b.tool-execution-receipt.v1'
            || ( $row['job_id'] ?? '' ) !== $job_id
            || ( $row['operation_id'] ?? '' ) !== 'host.node-inventory.read'
            || ( $row['site_uuid'] ?? '' ) !== $target['site_uuid']
            || ( $row['environment'] ?? '' ) !== $target['environment']
            // PERMANENT CROSS-MOUNT NODE RECEIPT CONTRACT:
            // VPS and Docker have different physical WordPress root paths.
            // The original Host signer and shared Site Binding, not the
            // raw physical path, establish this READ-ONLY node observation.
            || ( $row['target_fingerprint'] ?? '' ) !== ( $result['target_fingerprint'] ?? '' )
            || ( $row['mutation_performed'] ?? true ) !== false
            || ( $row['readback_verdict'] ?? '' ) !== 'PASS'
            || ( $result['contract'] ?? '' ) !== 'mad4b.host-node-inventory-observation.v1'
            || ( $result['operation_id'] ?? '' ) !== 'host.node-inventory.read'
            || ( $result['site_uuid'] ?? '' ) !== $target['site_uuid']
            || ( $result['environment'] ?? '' ) !== $target['environment']
            || ( $result['wp_config_sha256'] ?? '' ) !== $target['wp_config_sha256']
            || ( $result['site_binding_sha256'] ?? '' ) !== self::digest( array(
                'site_uuid' => $target['site_uuid'],
                'environment' => $target['environment'],
                'wp_config_sha256' => $target['wp_config_sha256'],
            ) )
            || ( $result['runner_profile_id'] ?? '' ) !== ( $row['profile_id'] ?? '' )
            || ( $result['runner_source_sha256'] ?? '' ) !== ( $row['runner_source_sha256'] ?? '' )
            || ( $result['executor_fingerprint'] ?? '' ) !== ( $row['executor_fingerprint'] ?? '' )
            || ( $result['read_only'] ?? false ) !== true
            || ( $result['mutation_performed'] ?? true ) !== false
            || ( $result['entire_fleet_certified'] ?? true ) !== false
            || ( $result['company_topology_certified'] ?? true ) !== false )
            return new WP_Error( 'mad4b_host_node_receipt_scope_untrusted' );
        $completed = strtotime( (string) ( $row['completed_at'] ?? '' ) );
        if ( false === $completed || $completed > time() + 30 || $completed < time() - 900 )
            return new WP_Error( 'mad4b_host_node_receipt_stale' );
        $public_b64 = defined( 'MAD4B_SCP_HOST_ENVIRONMENT_RECEIPT_PUBLIC_KEY_B64' )
            ? (string) MAD4B_SCP_HOST_ENVIRONMENT_RECEIPT_PUBLIC_KEY_B64 : '';
        $public = base64_decode( $public_b64, true );
        $signature = base64_decode( (string) ( $seal['signature_b64'] ?? '' ), true );
        if ( ! function_exists( 'sodium_crypto_sign_verify_detached' )
            || ! is_string( $public ) || strlen( $public ) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES
            || ! is_string( $signature ) || strlen( $signature ) !== SODIUM_CRYPTO_SIGN_BYTES
            || ( $seal['contract'] ?? '' ) !== 'mad4b.host-node-inventory-ed25519-attestation.v1'
            || ( $seal['payload_contract'] ?? '' ) !== 'mad4b.host-node-inventory-signed-payload.v1'
            || ( $seal['algorithm'] ?? '' ) !== 'Ed25519'
            || ! hash_equals( hash( 'sha256', $public ), (string) ( $seal['pinned_public_key_sha256'] ?? '' ) ) )
            return new WP_Error( 'mad4b_host_node_signed_receipt_unavailable' );
        $result_json = wp_json_encode( self::canonicalize( $result ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
        if ( ! is_string( $result_json ) )
            return new WP_Error( 'mad4b_host_node_result_invalid' );
        $payload = array(
            'contract' => 'mad4b.host-node-inventory-signed-payload.v1',
            'job_id' => $row['job_id'],
            'profile_id' => $row['profile_id'],
            'site_uuid' => $row['site_uuid'],
            'environment' => $row['environment'],
            'operation_id' => $row['operation_id'],
            'target_fingerprint' => $row['target_fingerprint'],
            'runner_source_sha256' => $row['runner_source_sha256'],
            'executor_fingerprint' => $row['executor_fingerprint'],
            'plan_sha256' => $row['plan_sha256'],
            'completed_at' => $row['completed_at'],
            'readback_verdict' => $row['readback_verdict'],
            'mutation_performed' => $row['mutation_performed'],
            'result_sha256' => hash( 'sha256', $result_json ),
        );
        $encoded = wp_json_encode( self::canonicalize( $payload ),
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
        if ( ! is_string( $encoded ) || ! sodium_crypto_sign_verify_detached( $signature, $encoded, $public ) )
            return new WP_Error( 'mad4b_host_node_independent_signature_invalid' );
        $node_id = (string) ( $result['node_id'] ?? '' );
        $enrolled = 1 === preg_match( '/^[A-Za-z0-9._:-]{1,128}$/D', $node_id )
            && ( $result['node_id_enrolled'] ?? false ) === true;
        return array(
            'contract' => 'mad4b.host-node-inventory-signed-readback.v1',
            'job_id' => $job_id,
            'signature_verified' => true,
            'local_node_enrolled' => $enrolled,
            'node_id' => $enrolled ? $node_id : null,
            'runner_profile_id' => (string) $row['profile_id'],
            'site_uuid' => (string) $row['site_uuid'],
            'environment' => (string) $row['environment'],
            'target_fingerprint' => (string) $row['target_fingerprint'],
            'site_binding_sha256' => (string) $result['site_binding_sha256'],
            'site_binding_independent_of_container_mount' => true,
            'local_node_proof' => $enrolled ? 'SIGNED_LOCAL_NODE_OBSERVED' : 'SIGNED_UNENROLLED_NODE',
            'company_topology_verified' => false,
            'cluster_verified' => false,
            'write_authority_issued' => false,
            'mutation_performed' => false,
        );
    }

	public static function environment_sync_verification( $input ) {
		if ( ! is_array( $input ) || array_diff( array_keys( $input ), array( 'job_id' ) ) )
			return new WP_Error( 'mad4b_host_environment_verification_input_invalid', 'Only an exact Host job ID may be inspected.' );
		$job_id = self::job_id_from_input( $input );
		if ( is_wp_error( $job_id ) ) return $job_id;
		$spool = self::spool_root( false );
		if ( is_wp_error( $spool ) ) return $spool;
		$receipt_path = $spool . '/receipts/' . $job_id . '.json';
		if ( is_link( $receipt_path ) || ! is_file( $receipt_path ) )
			return new WP_Error( 'mad4b_host_environment_receipt_missing', 'Independent Host Runner execution receipt is not yet available.' );
		$receipt = self::read_json( $receipt_path );
		if ( is_wp_error( $receipt ) ) return $receipt;
		if ( ! class_exists( 'MAD4B_SCP_Site_Profile' ) )
			return new WP_Error( 'mad4b_host_environment_profile_unavailable', 'Exact Site Profile is unavailable.' );
		$status = MAD4B_SCP_Site_Profile::status();
		$target = self::target_identity();
		if ( is_wp_error( $target ) ) return $target;
		$details = isset( $receipt['result'] ) && is_array( $receipt['result'] ) ? $receipt['result'] : array();
		$blocking = array();
		$receipt_ok = 'mad4b.tool-execution-receipt.v1' === (string) ( $receipt['contract'] ?? '' )
			&& 'mad4b.host-bridge-execution.v1' === (string) ( $receipt['bridge_contract'] ?? '' )
			&& 'wordpress_environment_sync' === (string) ( $receipt['operation_id'] ?? '' )
			&& hash_equals( $job_id, (string) ( $receipt['job_id'] ?? '' ) )
			&& 'staging' === (string) ( $receipt['environment'] ?? '' )
			&& hash_equals( (string) $target['site_uuid'], (string) ( $receipt['site_uuid'] ?? '' ) )
			&& true === ( $receipt['mutation_performed'] ?? false )
			&& 'PASS' === (string) ( $receipt['readback_verdict'] ?? '' )
			&& true === ( $details['host_file_readback_verified'] ?? false )
			&& false === ( $details['fresh_wordpress_bootstrap_verified'] ?? true )
			&& 1 === preg_match( '/^[a-f0-9]{64}$/D', (string) ( $receipt['runner_source_sha256'] ?? '' ) )
			&& 1 === preg_match( '/^[a-f0-9]{64}$/D', (string) ( $receipt['plan_sha256'] ?? '' ) )
			&& 1 === preg_match( '/^[a-f0-9]{64}$/D', (string) ( $receipt['authority_ref'] ?? '' ) )
			&& 1 === preg_match( '/^[a-f0-9]{64}$/D', (string) ( $receipt['target_fingerprint'] ?? '' ) )
			&& 1 === preg_match( '/^[a-f0-9]{64}$/D', (string) ( $details['before_sha256'] ?? '' ) )
			&& '' !== (string) ( $receipt['approval_ref'] ?? '' );
		// The Bridge spool is WordPress-writeable; even a structurally valid
		// receipt is untrusted until an independently pinned Host public key
		// verifies the detached signature of its exact bounded payload.
		$attestation = isset( $receipt['host_environment_attestation'] ) && is_array( $receipt['host_environment_attestation'] )
			? $receipt['host_environment_attestation'] : array();
		$payload = array(
			'contract' => 'mad4b.host-environment-receipt-payload.v1',
			'job_id' => $receipt['job_id'] ?? null,
			'site_uuid' => $receipt['site_uuid'] ?? null,
			'environment' => $receipt['environment'] ?? null,
			'operation_id' => $receipt['operation_id'] ?? null,
			'plan_sha256' => $receipt['plan_sha256'] ?? null,
			'authority_ref' => $receipt['authority_ref'] ?? null,
			'approval_ref' => $receipt['approval_ref'] ?? null,
			'target_fingerprint' => $receipt['target_fingerprint'] ?? null,
			'runner_source_sha256' => $receipt['runner_source_sha256'] ?? null,
			'completed_at' => $receipt['completed_at'] ?? null,
			'readback_verdict' => $receipt['readback_verdict'] ?? null,
			'mutation_performed' => $receipt['mutation_performed'] ?? null,
			'result' => array(
				'before_sha256' => $details['before_sha256'] ?? null,
				'after_sha256' => $details['after_sha256'] ?? null,
				'expected_site_profile_digest' => $details['expected_site_profile_digest'] ?? null,
				'expected_site_profile_revision' => $details['expected_site_profile_revision'] ?? null,
				'expected_deployment_binding_digest' => $details['expected_deployment_binding_digest'] ?? null,
				'host_file_readback_verified' => $details['host_file_readback_verified'] ?? null,
			),
		);
		$public_b64 = defined( 'MAD4B_SCP_HOST_ENVIRONMENT_RECEIPT_PUBLIC_KEY_B64' )
			? (string) MAD4B_SCP_HOST_ENVIRONMENT_RECEIPT_PUBLIC_KEY_B64 : '';
		$public = base64_decode( $public_b64, true );
		$signature = base64_decode( (string) ( $attestation['signature_b64'] ?? '' ), true );
		$encoded = wp_json_encode( self::canonicalize( $payload ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		$sig_ok = function_exists( 'sodium_crypto_sign_verify_detached' )
			&& 'mad4b.host-environment-ed25519-attestation.v1' === (string) ( $attestation['contract'] ?? '' )
			&& 'mad4b.host-environment-receipt-payload.v1' === (string) ( $attestation['payload_contract'] ?? '' )
			&& 'Ed25519' === (string) ( $attestation['algorithm'] ?? '' )
			&& is_string( $public ) && 32 === strlen( $public )
			&& is_string( $signature ) && 64 === strlen( $signature )
			&& is_string( $encoded )
			&& hash_equals( hash( 'sha256', $public ), (string) ( $attestation['pinned_public_key_sha256'] ?? '' ) )
			&& sodium_crypto_sign_verify_detached( $signature, $encoded, $public );
		if ( ! $receipt_ok ) $blocking[] = 'host_receipt_untrusted_or_incomplete';
		if ( ! $sig_ok ) $blocking[] = 'host_receipt_signature_missing_or_invalid';
		$profile_ok = ! empty( $status['authority_ready'] ) && ! empty( $status['origin_match'] )
			&& ! empty( $status['environment_match'] ) && ! empty( $status['deployment_binding_match'] )
			&& ! empty( $status['same_origin_clone_protection'] )
			&& 'staging' === (string) ( $status['configured_environment'] ?? '' )
			&& 'staging' === (string) ( $status['environment'] ?? '' )
			&& 'host_managed' === (string) ( $status['environment_sync_mode'] ?? '' )
			&& 'host_aligned' === (string) ( $status['environment_sync_state'] ?? '' )
			&& hash_equals( (string) ( $status['profile_digest'] ?? '' ), (string) ( $details['expected_site_profile_digest'] ?? '' ) )
			&& (int) ( $status['revision'] ?? 0 ) > 0
			&& (int) ( $status['revision'] ?? 0 ) === (int) ( $details['expected_site_profile_revision'] ?? 0 )
			&& hash_equals( (string) MAD4B_SCP_Site_Profile::deployment_binding_digest(),
				(string) ( $details['expected_deployment_binding_digest'] ?? '' ) );
		if ( ! $profile_ok ) $blocking[] = 'current_profile_or_host_binding_not_equal_to_receipt';
		$bootstrap_ok = ! empty( $status['wordpress_environment_explicit'] )
			&& 'staging' === (string) ( $status['wordpress_environment'] ?? '' );
		if ( ! $bootstrap_ok ) $blocking[] = 'wordpress_explicit_staging_not_observed';
		$config_sha = (string) ( $details['after_sha256'] ?? '' );
		$config_ok = 1 === preg_match( '/^[a-f0-9]{64}$/D', $config_sha )
			&& hash_equals( $config_sha, (string) ( $target['wp_config_sha256'] ?? '' ) );
		if ( ! $config_ok ) $blocking[] = 'wp_config_changed_since_host_receipt';
		// A call in the SAME PHP request that queued a Host mutation cannot
		// substitute for independent post-commit WordPress bootstrap evidence.
		$finished = strtotime( (string) ( $receipt['completed_at'] ?? '' ) );
		$started = isset( $_SERVER['REQUEST_TIME_FLOAT'] ) && is_numeric( $_SERVER['REQUEST_TIME_FLOAT'] )
			? (float) $_SERVER['REQUEST_TIME_FLOAT'] : 0.0;
		$fresh = false !== $finished && $finished > 0 && $started > (float) $finished + 1.0;
		if ( ! $fresh ) $blocking[] = 'fresh_wordpress_request_after_host_receipt_required';
		return array(
			'contract' => 'mad4b.host-environment-sync-verification.v1',
			'job_id' => $job_id,
			'ready' => empty( $blocking ),
			'state' => empty( $blocking ) ? 'VERIFIED_STAGING_HOST_ALIGNED' : 'BLOCKED',
			'host_file_receipt_verified' => $receipt_ok && $sig_ok,
			'host_receipt_signature_verified' => $sig_ok,
			'site_profile_and_binding_verified' => $profile_ok,
			'wordpress_explicit_staging_verified' => $bootstrap_ok,
			'wp_config_receipt_hash_verified' => $config_ok,
			'fresh_wordpress_bootstrap_observed' => $fresh,
			'blocking_reasons' => $blocking,
			'mutation_performed' => false,
			'release_certified' => false,
			'production_authorized' => false,
		);
	}

	public static function cancel( $input ) {
		$job_id = self::job_id_from_input( $input );
		if ( is_wp_error( $job_id ) ) return $job_id;
		$spool = self::spool_root();
		if ( is_wp_error( $spool ) ) return $spool;
		$queued = $spool . '/queued/' . $job_id . '.json';
		if ( ! is_file( $queued ) ) return new WP_Error( 'mad4b_host_cancel_not_queued', 'Only queued host submissions can be cancelled by the WordPress bridge.' );
		$row = self::read_json( $queued );
		if ( is_wp_error( $row ) ) return $row;
		$cancelled = $spool . '/cancelled/' . $job_id . '.json';
		$mark = array(
			'contract' => 'mad4b.host-operation-cancel.v1',
			'job_id' => $job_id,
			'submission_sha256' => isset( $row['submission_sha256'] ) ? (string) $row['submission_sha256'] : '',
			'requested_at' => gmdate( 'c' ),
			'cooperative_only' => true,
			'external_side_effect_stopped' => false,
			'mutation_performed' => true,
		);
		$write = self::atomic_write( $cancelled, $mark );
		if ( is_wp_error( $write ) ) return $write;
		@unlink( $queued );
		return $mark;
	}

	public static function repair_plan( $input ) {
		$job_id = self::job_id_from_input( $input );
		if ( is_wp_error( $job_id ) ) return $job_id;
		$spool = self::spool_root();
		if ( is_wp_error( $spool ) ) return $spool;
		$dead = $spool . '/dead-letter/' . $job_id . '.json';
		$recovery = $spool . '/recovery-required/' . $job_id . '.json';
		if ( is_file( $recovery ) ) {
			$incident = self::read_json( $recovery );
			$repair = array(
				'contract' => 'mad4b.host-operation-repair-plan.v1',
				'source_job_id' => $job_id,
				'incident_state' => 'RECOVERY_REQUIRED',
				'incident_sha256' => is_wp_error( $incident ) ? '' : self::digest( $incident ),
				'requeue_allowed' => false,
				'reconciliation_required' => true,
				'blind_retry_allowed' => false,
				'fresh_job_id_required' => true,
				'fresh_idempotency_required' => true,
				'fresh_authorization_required' => true,
				'mutation_performed' => false,
			);
			$repair['repair_plan_sha256'] = self::digest( $repair );
			return $repair;
		}
		if ( ! is_file( $dead ) ) return new WP_Error( 'mad4b_host_incident_missing', 'No dead-letter/recovery incident exists for this Host job.' );
		$incident = self::read_json( $dead );
		if ( is_wp_error( $incident ) ) return $incident;
		$replacement_plan = isset( $input['replacement_plan'] ) && is_array( $input['replacement_plan'] ) ? $input['replacement_plan'] : array();
		$valid = self::validate_plan( $replacement_plan );
		if ( is_wp_error( $valid ) ) return $valid;
		$repair = array(
			'contract' => 'mad4b.host-operation-repair-plan.v1',
			'source_job_id' => $job_id,
			'incident_state' => 'DEAD_LETTERED',
			'incident_sha256' => self::digest( $incident ),
			'replacement_plan' => $replacement_plan,
			'replacement_plan_sha256' => (string) $replacement_plan['plan_sha256'],
			'requeue_allowed' => true,
			'reconciliation_required' => false,
			'blind_retry_allowed' => false,
			'fresh_job_id_required' => true,
			'fresh_idempotency_required' => true,
			'fresh_authorization_required' => true,
			'mutation_performed' => false,
		);
		$repair['repair_plan_sha256'] = self::digest( $repair );
		return $repair;
	}

	public static function requeue( $input ) {
		$repair = isset( $input['repair_plan'] ) && is_array( $input['repair_plan'] ) ? $input['repair_plan'] : array();
		if ( 'mad4b.host-operation-repair-plan.v1' !== (string) ( $repair['contract'] ?? '' ) ) return new WP_Error( 'mad4b_host_repair_plan_invalid', 'Host repair plan contract is invalid.' );
		$repair_sha = isset( $repair['repair_plan_sha256'] ) ? strtolower( trim( (string) $repair['repair_plan_sha256'] ) ) : '';
		if ( 1 !== preg_match( '/^[a-f0-9]{64}$/', $repair_sha ) || ! hash_equals( $repair_sha, self::digest( $repair ) ) ) return new WP_Error( 'mad4b_host_repair_plan_digest_invalid', 'Host repair plan digest mismatch.' );
		if ( empty( $repair['requeue_allowed'] ) || ! empty( $repair['reconciliation_required'] ) ) return new WP_Error( 'mad4b_host_requeue_reconciliation_required', 'Recovery-required Host incidents cannot be requeued before reconciliation.' );
		$source_job_id = isset( $repair['source_job_id'] ) ? strtolower( trim( (string) $repair['source_job_id'] ) ) : '';
		if ( 1 !== preg_match( '/^[a-f0-9-]{36}$/', $source_job_id ) ) return new WP_Error( 'mad4b_host_job_id_invalid', 'Source Host job id is invalid.' );
		$spool = self::spool_root();
		if ( is_wp_error( $spool ) ) return $spool;
		$incident_path = $spool . '/dead-letter/' . $source_job_id . '.json';
		if ( ! is_file( $incident_path ) ) return new WP_Error( 'mad4b_host_incident_missing', 'Source dead-letter incident is unavailable.' );
		$incident = self::read_json( $incident_path );
		if ( is_wp_error( $incident ) ) return $incident;
		if ( ! hash_equals( (string) $repair['incident_sha256'], self::digest( $incident ) ) ) return new WP_Error( 'mad4b_host_incident_changed', 'Source Host incident changed since repair planning.' );

		$new_job_id = isset( $input['job_id'] ) ? strtolower( trim( (string) $input['job_id'] ) ) : '';
		if ( 1 !== preg_match( '/^[a-f0-9-]{36}$/', $new_job_id ) || hash_equals( $new_job_id, $source_job_id ) ) return new WP_Error( 'mad4b_host_requeue_job_id_invalid', 'Requeue requires a fresh Host job id.' );
		$idempotency_key = isset( $input['idempotency_key'] ) ? trim( (string) $input['idempotency_key'] ) : '';
		if ( '' === $idempotency_key || strlen( $idempotency_key ) > 191 ) return new WP_Error( 'mad4b_host_idempotency_invalid', 'Requeue requires a fresh idempotency key.' );

		$apply_input = array(
			'plan' => $repair['replacement_plan'],
			'job_id' => $new_job_id,
			'idempotency_key' => $idempotency_key,
			'approval_ref' => isset( $input['approval_ref'] ) ? (string) $input['approval_ref'] : '',
			'server_id' => isset( $input['server_id'] ) ? (string) $input['server_id'] : '',
			'_mad4b_approval_ticket_id' => isset( $input['_mad4b_approval_ticket_id'] ) ? (string) $input['_mad4b_approval_ticket_id'] : '',
		);
		$result = self::apply( $apply_input );
		if ( is_wp_error( $result ) ) return $result;
		$result['repair_plan_sha256'] = $repair_sha;
		$result['requeued_from_job_id'] = $source_job_id;
		$result['blind_retry'] = false;
		return $result;
	}

	public static function doctor( $input = array() ) {
		unset( $input );
		$spool = self::spool_root( false );
		if ( is_wp_error( $spool ) ) return $spool;
		$counts = array();
		foreach ( array( 'queued', 'running', 'receipts', 'cancelled', 'dead-letter', 'recovery-required' ) as $dir ) {
			$path = $spool . '/' . $dir;
			$counts[ $dir ] = is_dir( $path ) ? count( glob( $path . '/*.json' ) ?: array() ) : 0;
		}
		return array(
			'contract' => 'mad4b.host-bridge-doctor.v1',
			'spool_root' => $spool,
			'counts' => $counts,
			'operator_review_required' => ( $counts['dead-letter'] + $counts['recovery-required'] ) > 0,
			'generic_shell_available' => false,
			'production_authorized' => false,
			'mutation_performed' => false,
		);
	}

	/**
	 * MCP exposes only a semantic, signed Host Runner plan, never a host path,
	 * arbitrary PHP snippet, remote shell or an implicit Production downgrade.
	 * An approved external Runner owns the actual reversible file edit.
	 */
	private static function wordpress_environment_sync_arguments( array $input, $profile_id, array $target ) {
		if ( array_diff( array_keys( $input ), array( 'reason' ) ) )
			return new WP_Error( 'mad4b_host_wp_environment_input_invalid', 'Environment synchronization accepts a reason only, not a path, command, value or credential.' );
		$reason = trim( (string) ( $input['reason'] ?? '' ) );
		if ( strlen( $reason ) < 3 || strlen( $reason ) > 500 )
			return new WP_Error( 'mad4b_host_wp_environment_reason_invalid', 'A bounded reason is required.' );
		if ( ! class_exists( 'MAD4B_SCP_Site_Profile' ) )
			return new WP_Error( 'mad4b_host_wp_environment_profile_unavailable', 'Site Profile is unavailable.' );
		$status = MAD4B_SCP_Site_Profile::status();
		if ( ! is_array( $status ) || empty( $status['authority_ready'] ) || empty( $status['origin_match'] ) || empty( $status['environment_match'] )
			|| empty( $status['deployment_binding_configured'] ) || empty( $status['deployment_binding_bound'] )
			|| empty( $status['deployment_binding_match'] ) || empty( $status['same_origin_clone_protection'] ) )
			return new WP_Error( 'mad4b_host_wp_environment_binding_required', 'Exact enrolled origin, authority and unique external Host deployment binding are mandatory.' );
		if ( 'host_managed' !== (string) ( $status['environment_sync_mode'] ?? '' ) )
			return new WP_Error( 'mad4b_host_wp_environment_mode_required', 'Host-Managed Sync must be selected and persisted first.' );
		if ( 'staging' !== (string) ( $status['configured_environment'] ?? '' )
			|| 'staging' !== (string) $target['environment'] || 'staging' !== (string) ( $status['environment'] ?? '' )
			|| ! hash_equals( (string) $status['site_uuid'], (string) $target['site_uuid'] ) )
			return new WP_Error( 'mad4b_host_wp_environment_production_denied', 'Only a verified, bound Staging host may request this operation.' );
		if ( ! empty( $status['wordpress_environment_explicit'] ) || 'production' !== (string) ( $status['wordpress_environment'] ?? '' )
			|| 'awaiting_host_bootstrap' !== (string) ( $status['environment_sync_state'] ?? '' ) )
			return new WP_Error( 'mad4b_host_wp_environment_not_eligible', 'Only the unconfigured implicit WordPress Production default may be synchronized.' );
		$config_sha = strtolower( trim( (string) ( $target['wp_config_sha256'] ?? '' ) ) );
		if ( 1 !== preg_match( '/^[a-f0-9]{64}$/D', $config_sha ) )
			return new WP_Error( 'mad4b_host_wp_environment_config_identity_invalid', 'Host config SHA is unavailable.' );
		$binding = strtolower( trim( (string) MAD4B_SCP_Site_Profile::deployment_binding_digest() ) );
		if ( 1 !== preg_match( '/^[a-f0-9]{64}$/D', $binding ) )
			return new WP_Error( 'mad4b_host_wp_environment_binding_invalid', 'Host-only deployment identity is missing.' );
		$plan = array(
			'contract' => 'mad4b.host-runner-wordpress-environment-sync-plan.v1',
			'operation_id' => 'wordpress_environment_sync',
			'operation_version' => 1,
			'runner_profile_id' => (string) $profile_id,
			'site_uuid' => (string) $target['site_uuid'],
			'environment' => 'staging',
			'target_fingerprint' => (string) $target['target_fingerprint'],
			'expected_wp_config_sha256' => $config_sha,
			'expected_wordpress_environment' => 'production',
			'desired_wordpress_environment' => 'staging',
			'expected_profile_digest' => (string) $status['profile_digest'],
			'expected_profile_revision' => (int) $status['revision'],
			'deployment_binding_digest' => $binding,
			'change_strategy' => 'guarded_wp_config_insert_before_settings',
			'backup_before_replace' => true,
			'rollback_on_failed_readback' => true,
			'require_new_bootstrap_verification' => true,
			'caller_supplied_path_allowed' => false,
			'caller_supplied_php_allowed' => false,
			'production_authorized' => false,
			'reason' => $reason,
		);
		$plan['plan_sha256'] = self::digest( $plan );
		return array( 'plan' => $plan );
	}

	/** The rollback requires an original durable, successful Runner receipt. */
	private static function wordpress_environment_rollback_arguments( array $input, $profile_id, array $target ) {
		if ( array_diff( array_keys( $input ), array( 'source_job_id', 'reason' ) ) )
			return new WP_Error( 'mad4b_host_wp_environment_rollback_input_invalid', 'Rollback only accepts a source job ID and reason.' );
		$id = strtolower( trim( (string) ( $input['source_job_id'] ?? '' ) ) );
		$reason = trim( (string) ( $input['reason'] ?? '' ) );
		if ( 1 !== preg_match( '/^[a-f0-9-]{36}$/D', $id ) || strlen( $reason ) < 3 || strlen( $reason ) > 500 )
			return new WP_Error( 'mad4b_host_wp_environment_rollback_identity_invalid', 'Exact source job and bounded reason are required.' );
		if ( 'staging' !== (string) $target['environment'] )
			return new WP_Error( 'mad4b_host_wp_environment_rollback_production_denied', 'Only Staging Host environment rollback is supported.' );
		$spool = self::spool_root( false );
		if ( is_wp_error( $spool ) ) return $spool;
		$receipt_path = $spool . '/receipts/' . $id . '.json';
		if ( is_link( $receipt_path ) || ! is_file( $receipt_path ) ) return new WP_Error( 'mad4b_host_wp_environment_source_missing', 'Verified Host source receipt is missing.' );
		$receipt = self::read_json( $receipt_path );
		if ( is_wp_error( $receipt ) ) return $receipt;
		$result = isset( $receipt['result'] ) && is_array( $receipt['result'] ) ? $receipt['result'] : array();
		if ( 'wordpress_environment_sync' !== (string) ( $receipt['operation_id'] ?? '' )
			|| true !== (bool) ( $receipt['mutation_performed'] ?? false )
			|| 'PASS' !== (string) ( $receipt['readback_verdict'] ?? '' )
			|| 'staging' !== (string) ( $receipt['environment'] ?? '' )
			|| (string) $target['site_uuid'] !== (string) ( $receipt['site_uuid'] ?? '' ) )
			return new WP_Error( 'mad4b_host_wp_environment_source_invalid', 'Source receipt is not a verified same-site Staging sync.' );
		$before = strtolower( (string) ( $result['before_sha256'] ?? '' ) );
		$after = strtolower( (string) ( $result['after_sha256'] ?? '' ) );
		if ( 1 !== preg_match( '/^[a-f0-9]{64}$/D', $before ) || 1 !== preg_match( '/^[a-f0-9]{64}$/D', $after )
			|| ! hash_equals( $after, (string) $target['wp_config_sha256'] ) )
			return new WP_Error( 'mad4b_host_wp_environment_state_drift', 'Current wp-config identity no longer matches successful source receipt.' );
		$plan = array(
			'contract' => 'mad4b.host-runner-wordpress-environment-rollback-plan.v1',
			'operation_id' => 'wordpress_environment_rollback',
			'operation_version' => 1,
			'runner_profile_id' => (string) $profile_id,
			'site_uuid' => (string) $target['site_uuid'],
			'environment' => 'staging',
			'target_fingerprint' => (string) $target['target_fingerprint'],
			'source_job_id' => $id,
			'source_receipt_sha256' => hash_file( 'sha256', $receipt_path ),
			'expected_wp_config_sha256' => $after,
			'restore_wp_config_sha256' => $before,
			'backup_before_replace' => true,
			'rollback_on_failed_readback' => true,
			'require_new_bootstrap_verification' => true,
			'caller_supplied_path_allowed' => false,
			'caller_supplied_php_allowed' => false,
			'production_authorized' => false,
			'reason' => $reason,
		);
		$plan['plan_sha256'] = self::digest( $plan );
		return array( 'plan' => $plan );
	}

	private static function wordpress_plugin_deploy_arguments( array $input, $profile_id, array $target ) {
		$allowed = array(
			'source_commit_sha',
			'build_fingerprint',
			'package_manifest_digest',
			'archive_sha256',
			'control_plane_version',
			'artifact_identity',
			'reason',
		);
		if ( array_diff( array_keys( $input ), $allowed ) ) {
			return new WP_Error( 'mad4b_host_plugin_deploy_input_invalid', 'Plugin deployment accepts exact package identity only; caller paths, URLs, credentials and commands are forbidden.' );
		}
		$source = strtolower( trim( (string) ( $input['source_commit_sha'] ?? '' ) ) );
		$build = strtolower( trim( (string) ( $input['build_fingerprint'] ?? '' ) ) );
		$manifest = strtolower( trim( (string) ( $input['package_manifest_digest'] ?? '' ) ) );
		$archive = strtolower( trim( (string) ( $input['archive_sha256'] ?? '' ) ) );
		$version = trim( (string) ( $input['control_plane_version'] ?? '' ) );
		$artifact = trim( (string) ( $input['artifact_identity'] ?? '' ) );
		$reason = trim( (string) ( $input['reason'] ?? '' ) );
		if ( 1 !== preg_match( '/^[a-f0-9]{40}$/', $source ) ) return new WP_Error( 'mad4b_host_plugin_deploy_source_invalid', 'Exact candidate source commit SHA is required.' );
		foreach ( array( 'build_fingerprint' => $build, 'package_manifest_digest' => $manifest, 'archive_sha256' => $archive ) as $label => $value ) {
			if ( 1 !== preg_match( '/^[a-f0-9]{64}$/', $value ) ) return new WP_Error( 'mad4b_host_plugin_deploy_digest_invalid', 'Exact candidate ' . $label . ' is required.' );
		}
		if ( 1 !== preg_match( '/^[A-Za-z0-9][A-Za-z0-9._-]{0,63}$/', $version ) ) return new WP_Error( 'mad4b_host_plugin_deploy_version_invalid', 'Control Plane version is invalid.' );
		$expected_artifact = 'mad4b-site-control-plane-general-distribution-kit-' . $source;
		if ( ! hash_equals( $expected_artifact, $artifact ) ) return new WP_Error( 'mad4b_host_plugin_deploy_artifact_invalid', 'Distribution artifact identity must be derived from the exact source commit.' );
		if ( strlen( $reason ) < 3 || strlen( $reason ) > 500 ) return new WP_Error( 'mad4b_host_plugin_deploy_reason_invalid', 'Deployment reason must contain 3..500 characters.' );
		if ( ! class_exists( 'MAD4B_SCP_Live_Acceptance_Observer' ) || ! method_exists( 'MAD4B_SCP_Live_Acceptance_Observer', 'build_provenance_status' ) ) {
			return new WP_Error( 'mad4b_host_plugin_deploy_provenance_unavailable', 'Current exact build provenance is unavailable.' );
		}
		$current = MAD4B_SCP_Live_Acceptance_Observer::build_provenance_status();
		if ( ! is_array( $current ) || empty( $current['runtime_manifest_match'] ) || ! empty( $current['stale'] ) ) {
			return new WP_Error( 'mad4b_host_plugin_deploy_current_build_untrusted', 'Current plugin build is not an exact trusted runtime candidate.' );
		}
		$current_identity = array(
			'source_commit_sha' => strtolower( trim( (string) ( $current['source_commit_sha'] ?? '' ) ) ),
			'build_fingerprint' => strtolower( trim( (string) ( $current['build_fingerprint'] ?? '' ) ) ),
			'package_manifest_digest' => strtolower( trim( (string) ( $current['package_manifest_digest'] ?? '' ) ) ),
		);
		if ( 1 !== preg_match( '/^[a-f0-9]{40}$/', $current_identity['source_commit_sha'] )
			|| 1 !== preg_match( '/^[a-f0-9]{64}$/', $current_identity['build_fingerprint'] )
			|| 1 !== preg_match( '/^[a-f0-9]{64}$/', $current_identity['package_manifest_digest'] ) ) {
			return new WP_Error( 'mad4b_host_plugin_deploy_current_identity_invalid', 'Current plugin package identity is incomplete.' );
		}
		$candidate = array(
			'source_commit_sha' => $source,
			'build_fingerprint' => $build,
			'package_manifest_digest' => $manifest,
			'archive_sha256' => $archive,
			'control_plane_version' => $version,
			'artifact_identity' => $artifact,
		);
		if ( hash_equals( $current_identity['source_commit_sha'], $source )
			&& hash_equals( $current_identity['build_fingerprint'], $build )
			&& hash_equals( $current_identity['package_manifest_digest'], $manifest ) ) {
			return new WP_Error( 'mad4b_host_plugin_deploy_already_current', 'The exact Control Plane candidate is already installed.' );
		}
		$deploy = array(
			'contract' => 'mad4b.host-runner-wordpress-plugin-deploy-plan.v1',
			'operation_id' => 'wordpress_plugin_deploy',
			'operation_version' => 1,
			'runner_profile_id' => (string) $profile_id,
			'site_uuid' => (string) $target['site_uuid'],
			'environment' => (string) $target['environment'],
			'target_fingerprint' => (string) $target['target_fingerprint'],
			'plugin_slug' => 'mad4b-site-control-plane',
			'bundle_key' => $source,
			'current' => $current_identity,
			'candidate' => $candidate,
			'active_runtime_observed' => true,
			'backup_before_replace' => true,
			'atomic_replace_required' => true,
			'same_cycle_file_readback_required' => true,
			'rollback_on_failed_readback' => true,
			'caller_supplied_path_allowed' => false,
			'caller_supplied_url_allowed' => false,
			'caller_supplied_credentials_allowed' => false,
			'production_authorized' => false,
			'reason' => $reason,
		);
		$deploy['plan_sha256'] = self::digest( $deploy );
		if ( 1 !== preg_match( '/^[a-f0-9]{64}$/', (string) $deploy['plan_sha256'] ) ) return new WP_Error( 'mad4b_host_plugin_deploy_plan_invalid', 'Unable to bind the exact plugin deployment plan.' );
		return array( 'plan' => $deploy );
	}

	private static function wordpress_plugin_rollback_arguments( array $input, $profile_id, array $target ) {
		$allowed = array( 'source_job_id', 'reason' );
		if ( array_diff( array_keys( $input ), $allowed ) ) {
			return new WP_Error( 'mad4b_host_plugin_rollback_input_invalid', 'Plugin rollback accepts only source_job_id and reason; caller paths, URLs, credentials and package identities are forbidden.' );
		}
		$source_job_id = strtolower( trim( (string) ( $input['source_job_id'] ?? '' ) ) );
		$reason = trim( (string) ( $input['reason'] ?? '' ) );
		if ( 1 !== preg_match( '/^[a-f0-9-]{36}$/', $source_job_id ) ) return new WP_Error( 'mad4b_host_plugin_rollback_source_invalid', 'Exact successful deployment job id is required.' );
		if ( strlen( $reason ) < 3 || strlen( $reason ) > 500 ) return new WP_Error( 'mad4b_host_plugin_rollback_reason_invalid', 'Rollback reason must contain 3..500 characters.' );

		$spool = self::spool_root();
		if ( is_wp_error( $spool ) ) return $spool;
		$receipt_path = $spool . '/receipts/' . $source_job_id . '.json';
		if ( is_link( $receipt_path ) || ! is_file( $receipt_path ) ) return new WP_Error( 'mad4b_host_plugin_rollback_receipt_missing', 'Exact deployment receipt is unavailable.' );
		$receipt = self::read_json( $receipt_path );
		if ( is_wp_error( $receipt ) ) return $receipt;
		if ( 'wordpress_plugin_deploy' !== (string) ( $receipt['operation_id'] ?? '' )
			|| true !== (bool) ( $receipt['mutation_performed'] ?? false )
			|| 'PASS' !== (string) ( $receipt['readback_verdict'] ?? '' ) ) {
			return new WP_Error( 'mad4b_host_plugin_rollback_receipt_invalid', 'Source receipt is not a verified successful Control Plane deployment.' );
		}
		$result = isset( $receipt['result'] ) && is_array( $receipt['result'] ) ? $receipt['result'] : array();
		$previous = isset( $result['previous_identity'] ) && is_array( $result['previous_identity'] ) ? $result['previous_identity'] : array();
		$current_identity = array(
			'source_commit_sha' => strtolower( trim( (string) ( $result['source_commit_sha'] ?? '' ) ) ),
			'build_fingerprint' => strtolower( trim( (string) ( $result['build_fingerprint'] ?? '' ) ) ),
			'package_manifest_digest' => strtolower( trim( (string) ( $result['package_manifest_digest'] ?? '' ) ) ),
		);
		$restore_identity = array(
			'source_commit_sha' => strtolower( trim( (string) ( $previous['source_commit_sha'] ?? '' ) ) ),
			'build_fingerprint' => strtolower( trim( (string) ( $previous['build_fingerprint'] ?? '' ) ) ),
			'package_manifest_digest' => strtolower( trim( (string) ( $previous['package_manifest_digest'] ?? '' ) ) ),
			'control_plane_version' => trim( (string) ( $previous['control_plane_version'] ?? '' ) ),
		);
		foreach ( array( $current_identity, $restore_identity ) as $identity ) {
			if ( 1 !== preg_match( '/^[a-f0-9]{40}$/', (string) $identity['source_commit_sha'] )
				|| 1 !== preg_match( '/^[a-f0-9]{64}$/', (string) $identity['build_fingerprint'] )
				|| 1 !== preg_match( '/^[a-f0-9]{64}$/', (string) $identity['package_manifest_digest'] ) ) {
				return new WP_Error( 'mad4b_host_plugin_rollback_identity_invalid', 'Rollback receipt package identity is incomplete.' );
			}
		}
		if ( 1 !== preg_match( '/^[A-Za-z0-9][A-Za-z0-9._-]{0,63}$/', $restore_identity['control_plane_version'] ) ) {
			return new WP_Error( 'mad4b_host_plugin_rollback_version_invalid', 'Rollback restore version is invalid.' );
		}
		$before_sha = strtolower( trim( (string) ( $result['before_sha256'] ?? '' ) ) );
		$after_sha = strtolower( trim( (string) ( $result['after_sha256'] ?? '' ) ) );
		if ( 1 !== preg_match( '/^[a-f0-9]{64}$/', $before_sha ) || 1 !== preg_match( '/^[a-f0-9]{64}$/', $after_sha ) ) {
			return new WP_Error( 'mad4b_host_plugin_rollback_state_invalid', 'Rollback receipt state identity is invalid.' );
		}

		if ( ! class_exists( 'MAD4B_SCP_Live_Acceptance_Observer' ) || ! method_exists( 'MAD4B_SCP_Live_Acceptance_Observer', 'build_provenance_status' ) ) {
			return new WP_Error( 'mad4b_host_plugin_rollback_provenance_unavailable', 'Current exact build provenance is unavailable.' );
		}
		$live = MAD4B_SCP_Live_Acceptance_Observer::build_provenance_status();
		if ( ! is_array( $live ) || empty( $live['runtime_manifest_match'] ) || ! empty( $live['stale'] ) ) {
			return new WP_Error( 'mad4b_host_plugin_rollback_current_build_untrusted', 'Current plugin build is not an exact trusted runtime candidate.' );
		}
		$live_identity = array(
			'source_commit_sha' => strtolower( trim( (string) ( $live['source_commit_sha'] ?? '' ) ) ),
			'build_fingerprint' => strtolower( trim( (string) ( $live['build_fingerprint'] ?? '' ) ) ),
			'package_manifest_digest' => strtolower( trim( (string) ( $live['package_manifest_digest'] ?? '' ) ) ),
		);
		foreach ( $current_identity as $key => $expected ) {
			if ( ! isset( $live_identity[ $key ] ) || ! hash_equals( (string) $expected, (string) $live_identity[ $key ] ) ) {
				return new WP_Error( 'mad4b_host_plugin_rollback_current_state_changed', 'Current plugin identity no longer matches the successful deployment receipt.' );
			}
		}
		$receipt_sha = hash_file( 'sha256', $receipt_path );
		if ( ! is_string( $receipt_sha ) || 1 !== preg_match( '/^[a-f0-9]{64}$/', $receipt_sha ) ) return new WP_Error( 'mad4b_host_plugin_rollback_receipt_hash_invalid', 'Rollback source receipt could not be bound.' );

		$rollback = array(
			'contract' => 'mad4b.host-runner-wordpress-plugin-rollback-plan.v1',
			'operation_id' => 'wordpress_plugin_rollback',
			'operation_version' => 1,
			'runner_profile_id' => (string) $profile_id,
			'site_uuid' => (string) $target['site_uuid'],
			'environment' => (string) $target['environment'],
			'target_fingerprint' => (string) $target['target_fingerprint'],
			'plugin_slug' => 'mad4b-site-control-plane',
			'source_job_id' => $source_job_id,
			'source_bridge_receipt_sha256' => $receipt_sha,
			'expected_current' => $current_identity,
			'restore' => $restore_identity,
			'expected_current_sha256' => $after_sha,
			'restore_sha256' => $before_sha,
			'caller_supplied_path_allowed' => false,
			'caller_supplied_url_allowed' => false,
			'caller_supplied_credentials_allowed' => false,
			'production_authorized' => false,
			'reason' => $reason,
		);
		$rollback['plan_sha256'] = self::digest( $rollback );
		if ( 1 !== preg_match( '/^[a-f0-9]{64}$/', (string) $rollback['plan_sha256'] ) ) return new WP_Error( 'mad4b_host_plugin_rollback_plan_invalid', 'Unable to bind the exact plugin rollback plan.' );
		return array( 'plan' => $rollback );
	}

	private static function validate_plan( array $plan ) {
		if ( self::PLAN_CONTRACT !== (string) ( $plan['contract'] ?? '' ) ) return new WP_Error( 'mad4b_host_plan_contract_invalid', 'Host plan contract is invalid.' );
		$operation_id = isset( $plan['operation_id'] ) ? (string) $plan['operation_id'] : '';
		if ( ! isset( self::$operations[ $operation_id ] ) ) return new WP_Error( 'mad4b_host_operation_unknown', 'Host operation is not in the bounded registry.' );
		if ( (int) $plan['operation_version'] !== (int) self::$operations[ $operation_id ]['version'] ) return new WP_Error( 'mad4b_host_operation_version_stale', 'Host operation version changed.' );
		if ( 0 === strpos( $operation_id, 'operator.' ) ) {
			$args = $plan['arguments'] ?? null;
			$expected_profile = MAD4B_SCP_Operator_Runner_Profile::current_id();
			if ( is_wp_error( $expected_profile ) ) return $expected_profile;
			if ( ! is_array( $args ) || ! hash_equals( $expected_profile, (string) ( $plan['runner_profile_id'] ?? '' ) ) ||
				! class_exists( 'MAD4B_SCP_Operator_Bridge' ) ||
				! MAD4B_SCP_Operator_Bridge::request_authority_matches( $operation_id, $args ) )
				return new WP_Error( 'mad4b_host_operator_scope_required', 'Operator job must retain the exact authenticated request-local session.' );
			if ( (int) ( $args['session_expires_at_epoch'] ?? 0 ) <= time() ||
				( (int) ( $args['session_expires_at_epoch'] ?? 0 ) - time() ) > 900 ||
				$operation_id !== 'operator.' . (string) ( $args['operation'] ?? '' ) ||
				! class_exists( 'MAD4B_SCP_Operator_Operation_Policy' ) )
				return new WP_Error( 'mad4b_host_operator_plan_stale', 'Operator plan expiry or operation binding invalid.' );
			$inspected = MAD4B_SCP_Operator_Operation_Policy::inspect( array(
				'operation' => (string) $args['operation'],
				'payload' => $args['payload'] ?? null,
			) );
			if ( is_wp_error( $inspected ) || ! hash_equals( (string) ( $inspected['payload_sha256'] ?? '' ),
				(string) ( $args['payload_sha256'] ?? '' ) ) )
				return new WP_Error( 'mad4b_host_operator_payload_changed', 'Operator command or SQL payload changed after OAuth admission.' );
		}

		$sha = isset( $plan['plan_sha256'] ) ? strtolower( trim( (string) $plan['plan_sha256'] ) ) : '';
		if ( 1 !== preg_match( '/^[a-f0-9]{64}$/', $sha ) || ! hash_equals( $sha, self::digest( $plan ) ) ) return new WP_Error( 'mad4b_host_plan_digest_invalid', 'Host plan digest mismatch.' );
		$current = self::target_identity();
		if ( is_wp_error( $current ) ) return $current;
		if ( ! isset( $plan['target']['target_fingerprint'] ) || ! hash_equals( (string) $current['target_fingerprint'], (string) $plan['target']['target_fingerprint'] ) ) {
			return new WP_Error( 'mad4b_host_plan_target_stale', 'Host target changed since plan.' );
		}
		if ( 'wordpress_request' !== (string) ( $plan['submission_location'] ?? '' ) ) return new WP_Error( 'mad4b_host_submission_location_invalid', 'Host plan submission location is not WordPress request.' );
		if ( 'host_runner' !== (string) ( $plan['execution_location'] ?? '' ) ) return new WP_Error( 'mad4b_host_execution_location_invalid', 'Host plan execution location is not Host Runner.' );
		if ( 'host_runner' !== (string) ( $plan['commit_location'] ?? '' ) ) return new WP_Error( 'mad4b_host_commit_location_invalid', 'Host plan commit location is not Host Runner.' );
		return true;
	}

	/** WordPress wp-load.php: first root, then one parent only if parent is not another WP root. */
	private static function wordpress_config_path( $root ) {
		$root = rtrim( (string) $root, '/\\' );
		if ( '' === $root || ! is_dir( $root ) )
			return new WP_Error( 'mad4b_host_wordpress_root_unavailable', 'Verified WordPress root is unavailable.' );
		$local = $root . DIRECTORY_SEPARATOR . 'wp-config.php';
		$parent_dir = dirname( $root );
		$parent = $parent_dir . DIRECTORY_SEPARATOR . 'wp-config.php';
		if ( is_link( $local ) || is_link( $parent ) || is_link( $parent_dir ) )
			return new WP_Error( 'mad4b_host_wp_config_link_forbidden', 'Linked WordPress configuration paths are forbidden.' );
		if ( is_file( $local ) ) return $local;
		if ( file_exists( $local ) ) return new WP_Error( 'mad4b_host_wp_config_type_invalid', 'Root configuration is not a regular file.' );
		if ( file_exists( $parent_dir . DIRECTORY_SEPARATOR . 'wp-settings.php' )
			|| is_link( $parent_dir . DIRECTORY_SEPARATOR . 'wp-settings.php' ) )
			return new WP_Error( 'mad4b_host_wp_config_parent_root_denied', 'Parent is another WordPress root.' );
		if ( ! is_file( $parent ) ) return new WP_Error( 'mad4b_host_wp_config_unavailable', 'WordPress configuration identity is unavailable.' );
		return $parent;
	}

	/**
	 * Canonical physical install fingerprint already used by Host Runner job
	 * validation. Expose only the digest for a fresh, non-authorizing Host
	 * identity challenge; never expose absolute filesystem paths to MCP.
	 */
	public static function target_fingerprint_readonly() {
		$target = self::target_identity();
		if ( is_wp_error( $target ) || ! is_array( $target ) ) return '';
		$fp = (string) ( $target['target_fingerprint'] ?? '' );
		return 1 === preg_match( '/^[a-f0-9]{64}$/D', $fp ) ? $fp : '';
	}

	/**
	 * Container-aware physical target identity for the enrolled Host signer.
	 * The PHP-visible ABSPATH may be /var/www/html while the Host Runner's
	 * canonical root is the bind-mount source on the host. This separate method
	 * uses only the server-owned Host root constant; all other Host Bridge
	 * consumers retain the original ABSPATH fingerprint.
	 */
	public static function target_fingerprint_enrolled_host_readonly() {
		$target = self::target_identity( true );
		if ( is_wp_error( $target ) || ! is_array( $target ) ) return '';
		$fp = (string) ( $target['target_fingerprint'] ?? '' );
		return 1 === preg_match( '/^[a-f0-9]{64}$/D', $fp ) ? $fp : '';
	}

	private static function target_identity( $use_enrolled_host_root = false ) {
		if ( ! class_exists( 'MAD4B_SCP_Site_Profile' ) ) return new WP_Error( 'mad4b_host_site_profile_unavailable', 'Site Profile is unavailable.' );
		$site_uuid = strtolower( trim( (string) MAD4B_SCP_Site_Profile::site_uuid() ) );
		if ( 1 !== preg_match( '/^[a-f0-9-]{36}$/', $site_uuid ) ) return new WP_Error( 'mad4b_host_site_identity_invalid', 'Site identity is invalid.' );
		$environment = class_exists( 'MAD4B_SCP_Environment' ) ? MAD4B_SCP_Environment::effective() : ( function_exists( 'wp_get_environment_type' ) ? sanitize_key( (string) wp_get_environment_type() ) : 'unknown' );
		$runtime_root = defined( 'ABSPATH' ) ? realpath( ABSPATH ) : false;
		if ( false === $runtime_root ) return new WP_Error( 'mad4b_host_wordpress_root_unavailable', 'WordPress root is unavailable.' );
		$root = $runtime_root;
		if ( $use_enrolled_host_root ) {
			$host_root = defined( 'MAD4B_SCP_HOST_WORDPRESS_ROOT' ) ? trim( (string) constant( 'MAD4B_SCP_HOST_WORDPRESS_ROOT' ) ) : '';
			$parts = '' !== $host_root ? explode( '/', trim( $host_root, '/' ) ) : array();
			if ( '' === $host_root || '/' !== substr( $host_root, 0, 1 )
				|| 1 !== preg_match( '#^/(?:[A-Za-z0-9._-]+/)*[A-Za-z0-9._-]+$#D', $host_root )
				|| in_array( '.', $parts, true ) || in_array( '..', $parts, true ) ) {
				return new WP_Error( 'mad4b_host_enrolled_root_invalid', 'Enrolled Host WordPress root mapping is unavailable or invalid.' );
			}
			$root = rtrim( $host_root, '/' );
		}
		$wp_config = self::wordpress_config_path( $runtime_root );
		if ( is_wp_error( $wp_config ) ) return $wp_config;
		$wp_config_sha256 = hash_file( 'sha256', $wp_config );
		if ( ! is_string( $wp_config_sha256 ) || 1 !== preg_match( '/^[a-f0-9]{64}$/', $wp_config_sha256 ) ) {
			return new WP_Error( 'mad4b_host_wp_config_identity_invalid', 'WordPress configuration identity could not be resolved.' );
		}
		$payload = array(
			'site_uuid' => $site_uuid,
			'environment' => $environment,
			'wordpress_root' => $root,
			'wp_config_sha256' => $wp_config_sha256,
		);
		$payload['target_fingerprint'] = self::digest( $payload );
		return $payload;
	}

	private static function spool_root( $create = true ) {
		if ( ! defined( 'WP_CONTENT_DIR' ) ) return new WP_Error( 'mad4b_host_spool_root_unavailable', 'WordPress content root is unavailable.' );
		$base = realpath( WP_CONTENT_DIR );
		if ( false === $base ) return new WP_Error( 'mad4b_host_spool_root_unavailable', 'WordPress content root is unavailable.' );
		$root = $base . '/mad4b-runner/bridge';
		if ( is_link( $root ) ) return new WP_Error( 'mad4b_host_spool_symlink_forbidden', 'Host bridge spool root cannot be a symlink.' );
		if ( $create ) {
			foreach ( array( '', '/queued', '/running', '/receipts', '/cancelled', '/dead-letter', '/recovery-required' ) as $suffix ) {
				$dir = $root . $suffix;
				if ( is_link( $dir ) ) return new WP_Error( 'mad4b_host_spool_symlink_forbidden', 'Host bridge spool directory cannot be a symlink.' );
				if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) return new WP_Error( 'mad4b_host_spool_create_failed', 'Unable to prepare Host bridge spool.' );
			}
		}
		return $root;
	}

	private static function job_id_from_input( $input ) {
		$id = isset( $input['job_id'] ) ? strtolower( trim( (string) $input['job_id'] ) ) : '';
		return 1 === preg_match( '/^[a-f0-9-]{36}$/', $id ) ? $id : new WP_Error( 'mad4b_host_job_id_invalid', 'Host job id is invalid.' );
	}

	private static function atomic_write( $path, array $value ) {
		$raw = wp_json_encode( $value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		if ( false === $raw || strlen( $raw ) > self::MAX_JSON_BYTES ) return new WP_Error( 'mad4b_host_spool_payload_invalid', 'Host spool payload is invalid or too large.' );
		$tmp = $path . '.tmp-' . wp_generate_uuid4();
		if ( false === file_put_contents( $tmp, $raw . "\n", LOCK_EX ) ) return new WP_Error( 'mad4b_host_spool_write_failed', 'Unable to persist Host spool payload.' );
		if ( ! rename( $tmp, $path ) ) { @unlink( $tmp ); return new WP_Error( 'mad4b_host_spool_commit_failed', 'Unable to atomically commit Host spool payload.' ); }
		return true;
	}

	private static function read_json( $path ) {
		if ( is_link( $path ) || ! is_file( $path ) ) return new WP_Error( 'mad4b_host_spool_entry_invalid', 'Host spool entry is unavailable.' );
		$raw = file_get_contents( $path );
		if ( false === $raw || strlen( $raw ) > self::MAX_JSON_BYTES ) return new WP_Error( 'mad4b_host_spool_entry_invalid', 'Host spool entry is invalid.' );
		$row = json_decode( $raw, true );
		return is_array( $row ) ? $row : new WP_Error( 'mad4b_host_spool_entry_invalid', 'Host spool entry is not valid JSON.' );
	}

	private static function digest( array $value ) {
		unset( $value['plan_sha256'], $value['repair_plan_sha256'], $value['submission_sha256'], $value['authorizing'], $value['mutation_performed'], $value['queued'], $value['replayed'] );
		$value = self::canonicalize( $value );
		if ( is_wp_error( $value ) ) return '';
		$json = wp_json_encode( $value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		return false === $json ? '' : hash( 'sha256', $json );
	}

	private static function canonicalize( $value ) {
		if ( is_array( $value ) ) {
			$is_list = empty( $value ) || array_keys( $value ) === range( 0, count( $value ) - 1 );
			if ( ! $is_list ) ksort( $value, SORT_STRING );
			foreach ( $value as $key => $item ) {
				$value[ $key ] = self::canonicalize( $item );
				if ( is_wp_error( $value[ $key ] ) ) return $value[ $key ];
			}
			return $value;
		}
		if ( is_string( $value ) || is_int( $value ) || is_bool( $value ) || null === $value ) return $value;
		if ( is_float( $value ) && is_finite( $value ) ) return $value;
		return new WP_Error( 'mad4b_host_value_invalid', 'Host operation input contains unsupported value type.' );
	}
}

MAD4B_SCP_Host_Bridge::boot();
