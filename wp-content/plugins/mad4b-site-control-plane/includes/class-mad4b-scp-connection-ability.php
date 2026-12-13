<?php

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Read-only connection tools.
 *
 * The compact preflight is the preferred first call for remote clients. It
 * executes independent checks sequentially through the shared resilience layer,
 * returns partial truth when one check fails, and observes an overall request
 * budget so a single diagnostics request does not become an unbounded fan-out.
 */
final class MAD4B_SCP_Connection_Ability {
	const ABILITY = 'mad4b/connection-status';
	const PREFLIGHT_ABILITY = 'mad4b/connector-preflight';
	const PREFLIGHT_CONTRACT = 'mad4b.connector-preflight.v1';
	const OAUTH_CONTINUITY_ABILITY = 'mad4b/oauth-connection-continuity-status';

	public static function boot() {
		add_action( 'wp_abilities_api_init', array( __CLASS__, 'register' ), 25 );
	}

	public static function register() {
		if ( ! function_exists( 'wp_register_ability' ) ) return;

		if ( ! ( function_exists( 'wp_has_ability' ) && wp_has_ability( self::ABILITY ) ) ) {
			wp_register_ability(
				self::ABILITY,
				array(
					'label' => 'Connection Status',
					'description' => 'Read-only MAD4B endpoint, transport, subject-bridge and MCP peer readiness.',
					'category' => 'mad4b-read',
					'execute_callback' => array( __CLASS__, 'execute' ),
					'permission_callback' => array( 'MAD4B_SCP_Policy', 'can_read' ),
					'output_schema' => array( 'type' => 'object', 'additionalProperties' => true ),
					'meta' => self::read_meta(),
				)
			);
		}

		if ( ! ( function_exists( 'wp_has_ability' ) && wp_has_ability( self::PREFLIGHT_ABILITY ) ) ) {
			wp_register_ability(
				self::PREFLIGHT_ABILITY,
				array(
					'label' => 'Connector Compact Preflight',
					'description' => 'Return compact fail-soft runtime, provenance, authority and certification truth for resilient MCP clients without large diagnostic payloads.',
					'category' => 'mad4b-read',
					'execute_callback' => array( __CLASS__, 'preflight' ),
					'permission_callback' => array( 'MAD4B_SCP_Policy', 'can_read' ),
					'input_schema' => array(
						'type' => 'object',
						'properties' => array(
							'operation_query' => array( 'type' => 'string', 'maxLength' => 160, 'default' => '' ),
							'include_operation_discovery' => array( 'type' => 'boolean', 'default' => false ),
							'include_staging_certification' => array( 'type' => 'boolean', 'default' => false ),
							'retry_transient_reads' => array( 'type' => 'boolean', 'default' => true ),
							'diagnostic_scope' => array( 'type' => 'string', 'enum' => array( 'identity', 'full' ), 'default' => 'full' ),
							'budget_ms' => array( 'type' => 'integer', 'minimum' => 1000, 'maximum' => 30000, 'default' => 12000 ),
						),
						'additionalProperties' => false,
					),
					'output_schema' => array( 'type' => 'object', 'additionalProperties' => true ),
					'meta' => self::read_meta(),
				)
			);
		}
		if ( ! ( function_exists( 'wp_has_ability' ) && wp_has_ability( self::OAUTH_CONTINUITY_ABILITY ) ) ) {
			wp_register_ability(
				self::OAUTH_CONTINUITY_ABILITY,
				array(
					'label' => 'OAuth Connection Continuity',
					'description' => 'Observe the current OAuth initiator and native refresh protocol readiness without accessing credentials, changing identity or granting execution authority.',
					'category' => 'mad4b-read',
					'execute_callback' => array( __CLASS__, 'oauth_continuity_status' ),
					'permission_callback' => array( 'MAD4B_SCP_Policy', 'can_read' ),
					'output_schema' => array( 'type' => 'object', 'additionalProperties' => true ),
					'meta' => self::read_meta(),
				)
			);
		}
	}

	private static function read_meta() {
		return array(
			'public' => false,
			'show_in_rest' => false,
			'mcp' => array( 'public' => false, 'type' => 'tool', 'surface' => 'read' ),
			'annotations' => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ),
		);
	}

	/**
	 * Observe continuity only. The OAuth client owns its refresh credential;
	 * refresh belongs to the existing token endpoint, not an MCP ability.
	 */
	public static function oauth_continuity_status() {
		$environment = class_exists( 'MAD4B_SCP_Environment' ) ? MAD4B_SCP_Environment::effective() : 'unknown';
		$local = array();
		$observation = array();
		$inspection_failed = false;
		try {
			if ( class_exists( 'MAD4B_SCP_Local_OAuth_Server' ) && method_exists( 'MAD4B_SCP_Local_OAuth_Server', 'runtime_identity_status' ) ) {
				$local = MAD4B_SCP_Local_OAuth_Server::runtime_identity_status();
			}
			if ( class_exists( 'MAD4B_SCP_Staging_Write_Planning_Guard' ) && method_exists( 'MAD4B_SCP_Staging_Write_Planning_Guard', 'oauth_initiator_observation' ) ) {
				$observation = MAD4B_SCP_Staging_Write_Planning_Guard::oauth_initiator_observation();
			}
		} catch ( Throwable $error ) {
			$inspection_failed = true;
		}
		$local = is_array( $local ) ? $local : array();
		$observation = is_array( $observation ) ? $observation : array();
		$state = isset( $observation['state'] ) && in_array( $observation['state'], array( 'not_observed', 'blocked', 'predicate_passed' ), true ) ? $observation['state'] : 'not_observed';
		$blocker = 'blocked' === $state && isset( $observation['blocker'] ) ? sanitize_key( (string) $observation['blocker'] ) : '';
		$action = 'observe_authenticated_oauth_request';
		if ( 'blocked' === $state ) $action = 'review_verified_initiator_binding';
		if ( 'predicate_passed' === $state ) $action = 'continue_normal_operation_preflight';
		if ( $inspection_failed ) {
			$state = 'not_observed';
			$blocker = 'continuity_inspection_failed';
			$action = 'inspect_connection_status';
		}
		return array(
			'contract' => 'mad4b.oauth-connection-continuity.v1',
			'environment' => $environment,
			'initiator_state' => $state,
			'initiator_blocker' => $blocker,
			'local_refresh_protocol_ready' => ! $inspection_failed && ! empty( $local['effective'] ) && ! empty( $local['oauth_store_ready'] ),
			'refresh_transport' => 'oauth_client_to_token_endpoint',
			'active_refresh_credential_observed' => false,
			'refresh_credential_status' => 'client_managed_not_observed',
			'refresh_requires_existing_valid_grant' => true,
			'refresh_can_repair_identity_mismatch' => false,
			'refresh_performed' => false,
			'next_action' => $action,
			'read_only' => true,
			'authorizing' => false,
			'mutation_performed' => false,
			'execution_authorized' => false,
		);
	}

	public static function execute() {
		if ( ! class_exists( 'MAD4B_SCP_Connection_Status' ) ) return new WP_Error( 'mad4b_connection_status_unavailable', 'MAD4B connection readiness service is unavailable.' );
		try {
			return MAD4B_SCP_Connection_Status::status();
		} catch ( Throwable $error ) {
			return new WP_Error( 'mad4b_connection_status_runtime_failure',
				'Connection status could not complete; inspect compact preflight.',
				array( 'status' => 503, 'retryable' => true, 'read_only' => true,
					'mutation_performed' => false, 'raw_exception_exposed' => false ) );
		}
	}

	public static function preflight( $input = array() ) {
		$input = is_array( $input ) ? $input : array();
		if ( ! class_exists( 'MAD4B_SCP_Connector_Resilience' ) ) {
			return new WP_Error( 'mad4b_connector_resilience_unavailable', 'Shared connector resilience service is unavailable.' );
		}

		$retry = ! array_key_exists( 'retry_transient_reads', $input ) || ! empty( $input['retry_transient_reads'] );
		$scope = isset( $input['diagnostic_scope'] ) && 'identity' === (string) $input['diagnostic_scope'] ? 'identity' : 'full';
		$budget_ms = isset( $input['budget_ms'] ) ? absint( $input['budget_ms'] ) : MAD4B_SCP_Connector_Resilience::DEFAULT_REQUEST_BUDGET_MS;
		$include_discovery = ! empty( $input['include_operation_discovery'] );
		$include_certification = ! empty( $input['include_staging_certification'] );
		$operation_query = isset( $input['operation_query'] ) ? sanitize_text_field( (string) $input['operation_query'] ) : '';

		$checks = array(
			'site_profile' => static function () {
				$status = class_exists( 'MAD4B_SCP_Site_Profile' ) ? MAD4B_SCP_Site_Profile::status() : array();
				return array(
					'configured' => ! empty( $status['configured'] ),
					'environment' => isset( $status['environment'] ) ? (string) $status['environment'] : '',
					'revision' => isset( $status['revision'] ) ? (int) $status['revision'] : 0,
					'profile_digest' => isset( $status['profile_digest'] ) ? (string) $status['profile_digest'] : '',
					'exact_profile_bound' => ! empty( $status['exact_profile_bound'] ) || ( class_exists( 'MAD4B_SCP_Site_Profile' ) && MAD4B_SCP_Site_Profile::origin_enrolled() && MAD4B_SCP_Site_Profile::site_urls_match_enrollment() ),
					'write_enabled' => ! empty( $status['write_enabled'] ),
					'skills_enabled' => ! empty( $status['skills_enabled'] ),
					'blockers' => isset( $status['blockers'] ) && is_array( $status['blockers'] ) ? array_values( array_slice( $status['blockers'], 0, 20 ) ) : array(),
				);
			},
			'build' => static function () {
				$status = class_exists( 'MAD4B_SCP_Live_Acceptance_Observer' ) ? MAD4B_SCP_Live_Acceptance_Observer::build_provenance_identity_status() : array();
				return array(
					'version' => isset( $status['version'] ) ? (string) $status['version'] : '',
					'source_commit_sha' => isset( $status['source_commit_sha'] ) ? (string) $status['source_commit_sha'] : '',
					'build_fingerprint' => isset( $status['build_fingerprint'] ) ? (string) $status['build_fingerprint'] : '',
					'package_manifest_digest' => isset( $status['package_manifest_digest'] ) ? (string) $status['package_manifest_digest'] : '',
					'artifact_identity' => isset( $status['artifact_identity'] ) ? (string) $status['artifact_identity'] : '',
					'mcp_adapter_version' => isset( $status['mcp_adapter_version'] ) ? (string) $status['mcp_adapter_version'] : '',
					'identity_ready' => ! empty( $status['identity_ready'] ),
					'full_runtime_hash_validation_deferred' => true,
					'identity_mismatch' => isset( $status['identity_mismatch'] ) && is_array( $status['identity_mismatch'] ) ? array_values( array_slice( $status['identity_mismatch'], 0, 20 ) ) : array(),
				);
			},
			'connection' => static function () {
				$status = class_exists( 'MAD4B_SCP_Connection_Status' ) ? MAD4B_SCP_Connection_Status::status() : array();
				return array(
					'environment' => isset( $status['environment'] ) ? (string) $status['environment'] : '',
					'control_plane_version' => isset( $status['control_plane_version'] ) ? (string) $status['control_plane_version'] : '',
					'mcp_adapter_version' => isset( $status['mcp_adapter_version'] ) ? (string) $status['mcp_adapter_version'] : '',
					'local_transport_ready' => ! empty( $status['local_transport_ready'] ),
					'remote_endpoint_preflight_ready' => ! empty( $status['remote_endpoint_preflight_ready'] ),
					'connection_certified' => ! empty( $status['connection_certified'] ),
					'certification_blockers' => isset( $status['certification_blockers'] ) && is_array( $status['certification_blockers'] ) ? array_values( array_slice( $status['certification_blockers'], 0, 20 ) ) : array(),
				);
			},
			'write_authority' => static function () {
				// Connection preflight is an explicit bounded diagnostic, so "ready" must
				// mean current execution truth rather than a persisted checkpoint. Keep
				// checkpoint/candidate evidence for explanation, but fail closed on live
				// broad/stale/deny/provider drift exactly as mutation admission does.
				$status = class_exists( 'MAD4B_SCP_Staging_Write_Authority' ) && method_exists( 'MAD4B_SCP_Staging_Write_Authority', 'persisted_status' )
					? MAD4B_SCP_Staging_Write_Authority::persisted_status()
					: array();
				$binding = class_exists( 'MAD4B_SCP_Staging_Write_Authority' ) && method_exists( 'MAD4B_SCP_Staging_Write_Authority', 'candidate_binding_status' )
					? MAD4B_SCP_Staging_Write_Authority::candidate_binding_status()
					: array();
				$current = class_exists( 'MAD4B_SCP_Staging_Write_Authority' ) && method_exists( 'MAD4B_SCP_Staging_Write_Authority', 'current_execution_readiness' )
					? MAD4B_SCP_Staging_Write_Authority::current_execution_readiness()
					: array(
						'ready' => false,
						'state' => 'unavailable',
						'blockers' => array( 'write_current_readiness_unavailable' ),
					);
				$current_ready = ! empty( $current['ready'] );
				return array(
					'persisted_ready' => ! empty( $status['ready'] ),
					'ready' => $current_ready,
					'state' => isset( $current['state'] ) ? (string) $current['state'] : ( $current_ready ? 'ready' : 'blocked_current_drift' ),
					'current_grant_snapshot_ready' => ! empty( $current['current_grant_snapshot_ready'] ),
					'candidate_binding_required' => isset( $current['candidate_binding_required'] ) ? ! empty( $current['candidate_binding_required'] ) : ! empty( $binding['required'] ),
					'candidate_binding_match' => isset( $current['candidate_binding_match'] ) ? ! empty( $current['candidate_binding_match'] ) : ! empty( $binding['match'] ),
					'current_source_commit_sha' => isset( $binding['current_source_commit_sha'] ) ? (string) $binding['current_source_commit_sha'] : '',
					'candidate_source_commit_sha' => isset( $binding['stored_source_commit_sha'] ) ? (string) $binding['stored_source_commit_sha'] : ( isset( $status['source_commit_sha'] ) ? (string) $status['source_commit_sha'] : '' ),
					'deep_authority_scan_deferred' => false,
					'current_execution_truth_evaluated' => true,
					'grant_rows_fingerprint' => isset( $current['grant_rows_fingerprint'] ) ? (string) $current['grant_rows_fingerprint'] : '',
					'write_tool_count' => isset( $status['write_tool_count'] ) ? (int) $status['write_tool_count'] : 0,
					'wildcard_grants' => isset( $status['wildcard_grants'] ) ? (int) $status['wildcard_grants'] : 0,
					'blockers' => isset( $current['blockers'] ) && is_array( $current['blockers'] ) ? array_values( array_slice( $current['blockers'], 0, 20 ) ) : array( 'write_current_readiness_unavailable' ),
				);
			},
		);

		// During a transport incident the caller can verify the site and exact
		// installed package without invoking current-grants and peer scans.
		// This is never a substitute for full write-authority acceptance.
		if ( 'identity' === $scope ) {
			unset( $checks['connection'], $checks['write_authority'] );
			$include_certification = false;
			$include_discovery = false;
		}
		if ( $include_certification ) {
			$checks['staging_certification'] = static function () {
				return class_exists( 'MAD4B_SCP_Staging_Certification' )
					? MAD4B_SCP_Staging_Certification::status( array( 'compact' => true ) )
					: array();
			};
		}

		if ( $include_discovery ) {
			$checks['operation_discovery'] = static function () use ( $operation_query ) {
				return class_exists( 'MAD4B_SCP_Remote_Operation_Parity' )
					? MAD4B_SCP_Remote_Operation_Parity::discover( array(
						'query' => $operation_query,
						'limit' => 10,
						'include_ability_hints' => false,
						'remote_ready_only' => false,
					) )
					: array();
			};
		}

		try {
			$result = MAD4B_SCP_Connector_Resilience::run_checks( $checks, array(
				'budget_ms' => $budget_ms,
				'retry_transient' => $retry,
			) );
			if ( ! is_array( $result ) ) throw new UnexpectedValueException( 'invalid_preflight_result' );
		} catch ( Throwable $error ) {
			// Diagnostic failure is explicitly partial, never a successful
			// status and never permission to retry a mutation.
			$result = array(
				'state' => 'partial', 'partial' => true, 'checks' => array(),
				'failed_checks' => array_keys( $checks ), 'retryable_checks' => array(),
				'error_code' => 'mad4b_preflight_internal_exception',
				'error_class' => get_class( $error ),
				'read_only' => true, 'mutation_performed' => false,
				'raw_exception_exposed' => false,
			);
		}

		$result['contract'] = self::PREFLIGHT_CONTRACT;
		$result['diagnostic_scope'] = $scope;
		$result['complete_runtime_authority_evaluated'] = 'full' === $scope &&
			isset( $result['checks']['write_authority'] ) &&
			is_array( $result['checks']['write_authority'] ) &&
			! empty( $result['checks']['write_authority']['ok'] );
		$result['deferred_scope_checks'] = 'identity' === $scope
			? array( 'connection', 'write_authority', 'staging_certification', 'operation_discovery' )
			: array();
		$result['full_readiness_inferred_from_identity_only'] = false;
		$result['payload_profile'] = 'compact';
		$result['included_staging_certification'] = $include_certification;
		$result['included_operation_discovery'] = $include_discovery;
		$result['resilience_contract'] = MAD4B_SCP_Connector_Resilience::CONTRACT;
		$result['client_guidance'] = MAD4B_SCP_Connector_Resilience::client_guidance();
		return $result;
	}
}
