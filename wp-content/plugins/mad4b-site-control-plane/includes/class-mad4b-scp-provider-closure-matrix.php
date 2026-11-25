<?php

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Read-only closure matrix for provider-gated governed write abilities.
 *
 * This class never certifies, mounts or activates a provider capability. It
 * correlates the live write-catalog partition with capability-first provider
 * certification truth so operators and remote agents can discover the exact
 * next safe action without hard-coding vendor/version assumptions.
 */
final class MAD4B_SCP_Provider_Closure_Matrix {
	const CONTRACT = 'mad4b.provider-closure-matrix.v1';
	const ABILITY = 'mad4b/provider-closure-matrix';

	private static $booted = false;

	public static function boot() {
		if ( self::$booted ) return;
		self::$booted = true;
		add_action( 'wp_abilities_api_init', array( __CLASS__, 'register_ability' ), 39 );
	}

	public static function register_ability() {
		if ( ! function_exists( 'wp_register_ability' ) ) return;
		if ( function_exists( 'wp_has_ability' ) && wp_has_ability( self::ABILITY ) ) return;
		wp_register_ability(
			self::ABILITY,
			array(
				'label' => 'Provider Closure Matrix',
				'description' => 'Correlate live provider-gated governed write abilities with capability certification evidence and the next safe closure action. Read-only and non-authorizing.',
				'category' => 'mad4b-read',
				'execute_callback' => array( __CLASS__, 'matrix' ),
				'permission_callback' => array( 'MAD4B_SCP_Policy', 'can_read' ),
				'input_schema' => array(
					'type' => 'object',
					'properties' => array(
						'ability' => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 160, 'pattern' => '^[A-Za-z0-9._/-]+$' ),
						'provider' => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 96, 'pattern' => '^[A-Za-z0-9._-]+$' ),
						'include_plugin_fleet' => array( 'type' => 'boolean', 'default' => false ),
						'plugin_fleet_offset' => array( 'type' => 'integer', 'minimum' => 0, 'maximum' => 500, 'default' => 0 ),
						'plugin_fleet_limit' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 50, 'default' => 32 ),
					),
					'additionalProperties' => false,
				),
				'output_schema' => array( 'type' => 'object', 'additionalProperties' => true ),
				'meta' => array(
					'public' => false,
					'show_in_rest' => false,
					'mcp' => array( 'public' => false, 'type' => 'tool', 'surface' => 'read' ),
					'annotations' => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ),
				),
			)
		);
	}

	public static function matrix( $input = array() ) {
		$input = is_array( $input ) ? $input : array();
		$ability_filter = isset( $input['ability'] ) ? trim( (string) $input['ability'] ) : '';
		$provider_filter = isset( $input['provider'] ) ? sanitize_key( (string) $input['provider'] ) : '';
		$include_plugin_fleet = ! empty( $input['include_plugin_fleet'] );
		$fleet_offset = isset( $input['plugin_fleet_offset'] ) ? max( 0, min( 500, (int) $input['plugin_fleet_offset'] ) ) : 0;
		$fleet_limit = isset( $input['plugin_fleet_limit'] ) ? max( 1, min( 50, (int) $input['plugin_fleet_limit'] ) ) : 32;

		$blocked = class_exists( 'MAD4B_SCP_Servers' ) && method_exists( 'MAD4B_SCP_Servers', 'blocked_write_tools' )
			? array_values( (array) MAD4B_SCP_Servers::blocked_write_tools() )
			: array();
		$authority_status = class_exists( 'MAD4B_SCP_Staging_Write_Authority' ) && method_exists( 'MAD4B_SCP_Staging_Write_Authority', 'status' )
			? (array) MAD4B_SCP_Staging_Write_Authority::status()
			: array();
		$binding_status = class_exists( 'MAD4B_SCP_Staging_Write_Authority' ) && method_exists( 'MAD4B_SCP_Staging_Write_Authority', 'candidate_binding_status' )
			? (array) MAD4B_SCP_Staging_Write_Authority::candidate_binding_status()
			: array();

		$current_readiness = class_exists( 'MAD4B_SCP_Staging_Write_Authority' ) && method_exists( 'MAD4B_SCP_Staging_Write_Authority', 'current_execution_readiness' )
			? MAD4B_SCP_Staging_Write_Authority::current_execution_readiness()
			: array();
		$current_readiness = is_array( $current_readiness ) ? $current_readiness : array();
		$current_grants_ready = ! empty( $current_readiness['ready'] );
		$current_readiness_blockers = isset( $current_readiness['blockers'] ) && is_array( $current_readiness['blockers'] )
			? array_values( array_unique( array_filter( array_map( 'sanitize_key', $current_readiness['blockers'] ) ) ) )
			: array( 'write_current_readiness_unavailable' );
		$candidate_binding_match = isset( $binding_status['match'] )
			? (bool) $binding_status['match']
			: ( isset( $authority_status['candidate_binding_match'] ) ? (bool) $authority_status['candidate_binding_match'] : false );
		$checkpoint_ready = isset( $authority_status['ready'] ) ? (bool) $authority_status['ready'] : false;
		$write_authority_ready = $checkpoint_ready && $current_grants_ready && $candidate_binding_match;
		$write_authority_blockers = $current_readiness_blockers;
		if ( ! $checkpoint_ready ) $write_authority_blockers[] = 'write_authority_checkpoint_not_ready';
		if ( ! $candidate_binding_match ) $write_authority_blockers[] = 'runtime_authority_candidate_not_reconciled';
		$write_authority_blockers = array_values( array_unique( array_filter( array_map( 'sanitize_key', $write_authority_blockers ) ) ) );
		sort( $write_authority_blockers, SORT_STRING );

		$inventory = class_exists( 'MAD4B_SCP_Provider_Compatibility_Certification' )
			? MAD4B_SCP_Provider_Compatibility_Certification::inventory()
			: array();
		$providers = isset( $inventory['providers'] ) && is_array( $inventory['providers'] ) ? $inventory['providers'] : array();
		$ability_index = self::ability_index( $providers );

		$provider_families = self::provider_family_states();

		$items = array();
		foreach ( $blocked as $row ) {
			if ( ! is_array( $row ) ) continue;
			$ability = isset( $row['ability'] ) ? trim( (string) $row['ability'] ) : '';
			$surface_provider = isset( $row['provider'] ) ? sanitize_key( (string) $row['provider'] ) : '';
			$surface_reason = isset( $row['reason'] ) ? sanitize_key( (string) $row['reason'] ) : 'provider_gated';
			$runtime_eligibility_code = isset( $row['runtime_eligibility_code'] ) ? sanitize_key( (string) $row['runtime_eligibility_code'] ) : '';
			$surface_violations = isset( $row['violations'] ) && is_array( $row['violations'] )
				? array_values( array_unique( array_filter( array_map( 'sanitize_key', $row['violations'] ) ) ) )
				: array();
			if ( '' === $ability ) continue;
			if ( '' !== $ability_filter && $ability !== $ability_filter ) continue;
			if ( '' !== $provider_filter && $surface_provider !== $provider_filter ) {
				$matches_provider = false;
				foreach ( isset( $ability_index[ $ability ] ) ? $ability_index[ $ability ] : array() as $candidate ) {
					if ( $provider_filter === sanitize_key( (string) $candidate['provider_id'] ) ) { $matches_provider = true; break; }
				}
				if ( ! $matches_provider ) continue;
			}

			$candidates = isset( $ability_index[ $ability ] ) ? $ability_index[ $ability ] : array();
			$selection = self::select_candidate( $surface_provider, $candidates );
			$selected = isset( $selection['selected'] ) && is_array( $selection['selected'] ) ? $selection['selected'] : array();
			$ambiguous = ! empty( $selection['ambiguous'] );
			$applicability = self::site_applicability( $ability, $surface_provider, $selected, $providers, $provider_families );
			$closure = $ambiguous
				? array(
					'closure_class' => 'ambiguous_provider_capability_mapping',
					'next_action' => 'resolve_provider_capability_mapping',
					'evidence_required' => array( 'surface_provider', 'candidate_provider_ids', 'candidate_capability_ids', 'provider_capability_contract' ),
					'owner_review_required' => false,
				)
				: self::closure_for( $ability, $surface_reason, $selected, $providers, $runtime_eligibility_code, $surface_violations );
			if ( 'inactive' === $applicability['state'] ) {
				$closure = array(
					'closure_class' => 'not_applicable_on_site',
					'next_action' => 'no_action_required_while_provider_inactive',
					'evidence_required' => array( 'provider_family', 'provider_active', 'provider_coverage_state' ),
					'owner_review_required' => false,
				);
			}
			$operational_action_required = 'inactive' !== $applicability['state'] && empty( $selected['status']['write_eligible'] );

			$items[] = array(
				'ability' => $ability,
				'surface_provider' => $surface_provider,
				'surface_reason' => $surface_reason,
				'runtime_eligibility_code' => $runtime_eligibility_code,
				'surface_violations' => $surface_violations,
				'applicability_state' => $applicability['state'],
				'site_applicable' => $applicability['site_applicable'],
				'provider_family' => $applicability['provider_family'],
				'provider_family_active' => $applicability['provider_family_active'],
				'provider_adapter_ready' => $applicability['provider_adapter_ready'],
				'provider_coverage_state' => $applicability['provider_coverage_state'],
				'operational_action_required' => $operational_action_required,
				'catalog_provider_id' => isset( $selected['provider_id'] ) ? (string) $selected['provider_id'] : '',
				'ambiguous_mapping' => $ambiguous,
				'candidate_count' => count( $candidates ),
				'candidates' => array_values( array_map( static function ( $candidate ) {
					return array(
						'provider_id' => isset( $candidate['provider_id'] ) ? (string) $candidate['provider_id'] : '',
						'capability_id' => isset( $candidate['capability_id'] ) ? (string) $candidate['capability_id'] : '',
					);
				}, $candidates ) ),
				'capability_id' => isset( $selected['capability_id'] ) ? (string) $selected['capability_id'] : '',
				'risk' => isset( $selected['status']['risk'] ) ? (string) $selected['status']['risk'] : 'unknown',
				'certification_level' => isset( $selected['status']['certification_level'] ) ? (string) $selected['status']['certification_level'] : 'UNKNOWN',
				'certification_source' => isset( $selected['status']['certification_source'] ) ? (string) $selected['status']['certification_source'] : 'unknown',
				'activation_stage' => isset( $selected['status']['activation_stage'] ) ? (string) $selected['status']['activation_stage'] : 'shadow',
				'read_eligible' => ! empty( $selected['status']['read_eligible'] ),
				'write_eligible' => ! empty( $selected['status']['write_eligible'] ),
				'reversible' => ! empty( $selected['status']['reversible'] ),
				'canary_eligible' => ! empty( $selected['status']['canary_eligible'] ),
				'artifact_authority_required' => ! empty( $selected['status']['artifact_authority_required'] ),
				'artifact_authority_bound' => ! empty( $selected['status']['artifact_authority_bound'] ),
				'behavioral_evidence_state' => isset( $selected['status']['behavioral_evidence']['state'] ) ? (string) $selected['status']['behavioral_evidence']['state'] : 'unavailable',
				'closure_class' => $closure['closure_class'],
				'next_action' => $closure['next_action'],
				'evidence_required' => $closure['evidence_required'],
				'owner_review_required' => $closure['owner_review_required'],
				// A missing source and an unattested provider are independent
				// blockers. Report both, in dependency order, rather than implying
				// source enrollment alone authorizes the downstream write.
				'prerequisite_chain' => self::prerequisite_chain( $runtime_eligibility_code, $selected ),
				'auto_activation_allowed' => false,
			);
		}
		usort( $items, static function ( $a, $b ) { return strcmp( $a['ability'], $b['ability'] ); } );

		$counts = array();
		$applicability_counts = array( 'active' => 0, 'inactive' => 0, 'unresolved' => 0 );
		$action_required_count = 0;
		$owner_review_required_count = 0;
		foreach ( $items as $item ) {
			$key = isset( $item['closure_class'] ) ? (string) $item['closure_class'] : 'unknown';
			$counts[ $key ] = isset( $counts[ $key ] ) ? $counts[ $key ] + 1 : 1;
			$applicability_key = isset( $item['applicability_state'] ) ? sanitize_key( (string) $item['applicability_state'] ) : 'unresolved';
			if ( ! isset( $applicability_counts[ $applicability_key ] ) ) $applicability_counts[ $applicability_key ] = 0;
			++$applicability_counts[ $applicability_key ];
			if ( ! empty( $item['operational_action_required'] ) ) ++$action_required_count;
			if ( ! empty( $item['operational_action_required'] ) && ! empty( $item['owner_review_required'] ) ) ++$owner_review_required_count;
		}
		ksort( $counts, SORT_STRING );
		ksort( $applicability_counts, SORT_STRING );

		return array(
			'contract' => self::CONTRACT,
			'read_only' => true,
			'authorizing' => false,
			'mutation_performed' => false,
			'provider_gated_count' => count( $items ),
			'closure_class_counts' => $counts,
			'applicability_state_counts' => $applicability_counts,
			'site_applicable_count' => isset( $applicability_counts['active'] ) ? (int) $applicability_counts['active'] : 0,
			'not_applicable_count' => isset( $applicability_counts['inactive'] ) ? (int) $applicability_counts['inactive'] : 0,
			'unresolved_applicability_count' => isset( $applicability_counts['unresolved'] ) ? (int) $applicability_counts['unresolved'] : 0,
			'operational_action_required_count' => $action_required_count,
			'owner_review_required_count' => $owner_review_required_count,
			'plugin_fleet' => $include_plugin_fleet ? self::plugin_fleet_summary(
				class_exists( 'MAD4B_SCP_Plugin_Discovery' ) && method_exists( 'MAD4B_SCP_Plugin_Discovery', 'provider_candidate_matrix' )
					? MAD4B_SCP_Plugin_Discovery::provider_candidate_matrix() : array()
			, $fleet_offset, $fleet_limit ) : array( 'included' => false ),
			'operational_state' => $action_required_count > 0 ? 'provider_closure_actions_pending' : 'provider_closure_operationally_clean',
			'items' => $items,
			'candidate_binding_match' => $candidate_binding_match,
			'write_authority_ready' => $write_authority_ready,
			'write_authority_state' => $write_authority_ready ? 'write_authority_current' : 'write_authority_reconciliation_required',
			'write_authority_ready_semantics' => 'checkpoint_plus_current_exact_grants_plus_current_candidate_binding',
			'write_authority_checkpoint_ready' => $checkpoint_ready,
			'write_authority_current_grant_snapshot_ready' => $current_grants_ready,
			'write_authority_blockers' => $write_authority_blockers,
			'write_authority_reconciliation_required' => ! $write_authority_ready,
			'write_authority_recovery_action' => ! $write_authority_ready ? 'reconcile_exact_staging_write_authority_then_refresh_provider_closure_matrix' : '',
			'principle' => 'observe_live_gate_then_correlate_capability_truth_then_require_exact_evidence_before_activation',
		);
	}

	/**
	 * Optional bounded whole-plugin inventory. This is a plan, NEVER a promotion.
	 * Prevents an operator from mistaking 102 current grants for all vendors being
	 * certified. Unknown/inactive/high-risk plugins remain fail-closed.
	 */
	public static function plugin_fleet_summary( $candidate_matrix, $offset = 0, $limit = 200 ) {
		if ( ! is_array( $candidate_matrix ) || ! isset( $candidate_matrix['items'] ) || ! is_array( $candidate_matrix['items'] ) ) {
			return array( 'included' => true, 'ready' => false, 'reason' => 'plugin_discovery_unavailable', 'mutation_performed' => false, 'authority_created' => false );
		}
		$items = array();
		$level_counts = array( 'L0_inventory' => 0, 'L1_lifecycle' => 0, 'L2_read' => 0, 'L3_governed_write' => 0, 'L4_certified_governed' => 0 );
		$source = $candidate_matrix['items'];
		$offset = max( 0, min( 500, (int) $offset ) );
		$limit = max( 1, min( 200, (int) $limit ) );
		foreach ( array_slice( $source, $offset, $limit ) as $row ) {
			if ( ! is_array( $row ) ) continue;
			$plugin_file = isset( $row['plugin_file'] ) ? (string) $row['plugin_file'] : '';
			$level = isset( $row['support_level'] ) ? (string) $row['support_level'] : 'L0_inventory';
			if ( '' === $plugin_file ) continue;
			if ( ! array_key_exists( $level, $level_counts ) ) $level = 'L0_inventory';
			++$level_counts[ $level ];
			$items[] = array(
				'plugin_file' => $plugin_file,
				'active' => ! empty( $row['active'] ),
				'support_level' => $level,
				'risk' => isset( $row['risk'] ) ? (string) $row['risk'] : 'unknown',
				'coverage_state' => isset( $row['coverage_state'] ) ? (string) $row['coverage_state'] : 'unknown',
				'next_gate' => isset( $row['next_gate'] ) ? (string) $row['next_gate'] : 'risk_classification_required',
				'capability_transition_mode' => 'runtime_discovery_not_version_lock',
				'read_observation_action' => empty( $row['active'] ) ? 'wait_for_plugin_activation'
					: ( 'L0_inventory' === $level ? 'inspect_runtime_capabilities' : 'revalidate_observed_read_contract' ),
				'exact_write_recertification_required_on_contract_change' => true,
				'version_change_blocks_unrelated_plugins' => false,
				'promotion_approved' => false,
				'write_authority_granted' => false,
			);
		}
		usort( $items, static function ( $a, $b ) { return strcmp( $a['plugin_file'], $b['plugin_file'] ); } );
		return array(
			'contract' => 'mad4b.provider-fleet-summary.v1',
			'included' => true,
			'ready' => true,
			'observed_count' => count( $items ),
			'discovered_count' => isset( $candidate_matrix['count'] ) ? (int) $candidate_matrix['count'] : count( $source ),
			'level_counts_observed' => $level_counts,
			'level_counts_discovered' => isset( $candidate_matrix['counts'] ) && is_array( $candidate_matrix['counts'] ) ? $candidate_matrix['counts'] : array(),
			'offset' => $offset,
			'limit' => $limit,
			'next_offset' => count( $source ) > $offset + $limit ? $offset + $limit : null,
			'source_truncated' => ! empty( $candidate_matrix['truncated'] ),
			'output_truncated' => count( $source ) > $offset + $limit,
			'items' => $items,
			'unknown_plugin_write_default' => 'deny',
			'fleet_transition_policy' => 'capability_first_per_plugin_fail_closed_for_writes',
			'refresh_after_plugin_change' => 'reinspect_only_affected_plugin_and_capability',
			'version_is_diagnostic_not_global_read_gate' => true,
			'authority_created' => false,
			'mutation_performed' => false,
			'auto_promotion' => false,
		);
	}

	private static function ability_index( array $providers ) {
		$index = array();
		foreach ( $providers as $provider_id => $assessment ) {
			foreach ( (array) ( isset( $assessment['capabilities'] ) ? $assessment['capabilities'] : array() ) as $capability_id => $status ) {
				foreach ( (array) ( isset( $status['abilities'] ) ? $status['abilities'] : array() ) as $ability ) {
					$ability = trim( (string) $ability );
					if ( '' === $ability ) continue;
					if ( ! isset( $index[ $ability ] ) ) $index[ $ability ] = array();
					$index[ $ability ][] = array(
						'provider_id' => sanitize_key( (string) $provider_id ),
						'capability_id' => (string) $capability_id,
						'status' => is_array( $status ) ? $status : array(),
					);
				}
			}
		}
		return $index;
	}

	private static function select_candidate( $surface_provider, array $candidates ) {
		if ( empty( $candidates ) ) return array( 'selected' => array(), 'ambiguous' => false );
		$surface_provider = sanitize_key( (string) $surface_provider );
		$exact = array_values( array_filter( $candidates, static function ( $candidate ) use ( $surface_provider ) {
			return '' !== $surface_provider
				&& $surface_provider === sanitize_key( (string) ( isset( $candidate['provider_id'] ) ? $candidate['provider_id'] : '' ) );
		} ) );
		if ( 1 === count( $exact ) ) return array( 'selected' => $exact[0], 'ambiguous' => false );
		if ( count( $exact ) > 1 ) return array( 'selected' => array(), 'ambiguous' => true );
		if ( 1 === count( $candidates ) ) return array( 'selected' => $candidates[0], 'ambiguous' => false );
		return array( 'selected' => array(), 'ambiguous' => true );
	}

	private static function provider_family_states() {
		if ( ! class_exists( 'MAD4B_SCP_Skill_Provider_Discovery' ) || ! method_exists( 'MAD4B_SCP_Skill_Provider_Discovery', 'inspect' ) ) return array();
		$inspection = MAD4B_SCP_Skill_Provider_Discovery::inspect();
		if ( ! is_array( $inspection ) || ! isset( $inspection['families'] ) || ! is_array( $inspection['families'] ) ) return array();
		return $inspection['families'];
	}

	private static function family_candidates( $ability, $surface_provider, array $selected, array $providers ) {
		$candidates = array();
		$push = static function ( $value ) use ( &$candidates ) {
			$value = sanitize_key( (string) $value );
			if ( '' === $value ) return;
			$candidates[] = $value;
			$candidates[] = str_replace( '_', '-', $value );
			$candidates[] = str_replace( '-', '_', $value );
		};
		$push( $surface_provider );
		$provider_id = isset( $selected['provider_id'] ) ? sanitize_key( (string) $selected['provider_id'] ) : '';
		$push( $provider_id );
		if ( '' !== $provider_id && isset( $providers[ $provider_id ] ) && is_array( $providers[ $provider_id ] ) ) {
			$push( isset( $providers[ $provider_id ]['adapter_id'] ) ? $providers[ $provider_id ]['adapter_id'] : '' );
		}
		$parts = explode( '/', (string) $ability, 2 );
		$push( isset( $parts[0] ) ? $parts[0] : '' );
		return array_values( array_unique( array_filter( $candidates ) ) );
	}

	private static function site_applicability( $ability, $surface_provider, array $selected, array $providers, array $families ) {
		$matches = array();
		foreach ( self::family_candidates( $ability, $surface_provider, $selected, $providers ) as $family ) {
			if ( ! isset( $families[ $family ] ) || ! is_array( $families[ $family ] ) ) continue;
			$matches[ $family ] = $families[ $family ];
		}
		if ( empty( $matches ) ) {
			return array(
				'state' => 'unresolved',
				'site_applicable' => null,
				'provider_family' => '',
				'provider_family_active' => null,
				'provider_adapter_ready' => null,
				'provider_coverage_state' => '',
			);
		}
		$selected_family = '';
		$family_state = array();
		foreach ( $matches as $family => $state ) {
			if ( ! empty( $state['active'] ) ) {
				$selected_family = $family;
				$family_state = $state;
				break;
			}
		}
		if ( '' === $selected_family ) {
			$selected_family = (string) array_key_first( $matches );
			$family_state = $matches[ $selected_family ];
		}
		$active = ! empty( $family_state['active'] );
		return array(
			'state' => $active ? 'active' : 'inactive',
			'site_applicable' => $active,
			'provider_family' => sanitize_key( $selected_family ),
			'provider_family_active' => $active,
			'provider_adapter_ready' => ! empty( $family_state['adapter_ready'] ),
			'provider_coverage_state' => isset( $family_state['coverage_state'] ) ? sanitize_key( (string) $family_state['coverage_state'] ) : '',
		);
	}

	/**
	 * Read-only dependency graph for governed provider activation. Each item
	 * remains independently necessary: OAuth never grants source ownership,
	 * artifact identity never grants behavioral evidence, and neither permits
	 * create until compensation/rollback is certified.
	 */
	private static function prerequisite_chain( $runtime_code, array $selected ) {
		$status = isset( $selected['status'] ) && is_array( $selected['status'] ) ? $selected['status'] : array();
		$steps = array();
		if ( ! empty( $status['artifact_authority_required'] ) || empty( $status['artifact_authority_bound'] ) ) {
			$steps[] = array( 'gate' => 'artifact_identity', 'state' => 'blocked',
				'evidence' => array( 'exact_package_identity', 'critical_file_hashes', 'runtime_artifact_fingerprint' ) );
		}
		$source_code = sanitize_key( (string) $runtime_code );
		if ( in_array( $source_code, array( 'mad4b_context_source_required_for_write',
			'mad4b_context_source_policy_blocks_write' ), true ) ) {
			$steps[] = array( 'gate' => 'governed_context_source', 'state' => 'blocked',
				'evidence' => array( 'site_bound_source_id', 'owner_evidence', 'source_write_policy' ) );
		}
		$behavioral = isset( $status['behavioral_evidence'] ) && is_array( $status['behavioral_evidence'] )
			? $status['behavioral_evidence'] : array();
		if ( ! empty( $status['risk'] ) && 'read' !== $status['risk']
			&& ( empty( $behavioral['behavioral_verified'] )
				|| ( ! empty( $status['reversible'] ) && empty( $behavioral['rollback_verified'] ) ) ) ) {
			$steps[] = array( 'gate' => 'behavioral_and_rollback_evidence', 'state' => 'blocked',
				'evidence' => array( 'bounded_canary', 'exact_readback', 'rollback_receipt' ) );
		}
		if ( 'mad4b_google_drive_create_rollback_not_certified' === $source_code ) {
			$steps[] = array( 'gate' => 'drive_create_compensation', 'state' => 'blocked',
				'evidence' => array( 'exact_created_file_identity', 'rollback_contract', 'compensation_readback' ) );
		}
		return $steps;
	}

	private static function closure_for( $ability, $surface_reason, array $selected, array $providers, $runtime_eligibility_code = '', array $surface_violations = array() ) {
		$status = isset( $selected['status'] ) && is_array( $selected['status'] ) ? $selected['status'] : array();
		$provider_id = isset( $selected['provider_id'] ) ? sanitize_key( (string) $selected['provider_id'] ) : '';
		$capability_id = isset( $selected['capability_id'] ) ? (string) $selected['capability_id'] : '';

		$plan_step = array();
		if ( '' !== $provider_id && class_exists( 'MAD4B_SCP_Provider_Compatibility_Certification' ) ) {
			$plan = MAD4B_SCP_Provider_Compatibility_Certification::recertification_plan( array( 'provider_id' => $provider_id, 'capability_id' => $capability_id, 'ability' => $ability ) );
			foreach ( (array) ( is_array( $plan ) && isset( $plan['steps'] ) ? $plan['steps'] : array() ) as $step ) {
				if ( is_array( $step ) && isset( $step['capability_id'] ) && (string) $step['capability_id'] === $capability_id ) { $plan_step = $step; break; }
			}
		}

		$next = isset( $plan_step['action'] ) ? sanitize_key( (string) $plan_step['action'] ) : '';
		$evidence = array();
		$owner = false;
		$class = 'diagnostic_required';

		// Runtime capability blockers are stronger evidence than downstream catalog
		// or artifact state. Preserve the exact operational prerequisite instead of
		// replacing it with a generic artifact/certification diagnosis.
		if ( 'adapter_runtime_capability_not_eligible' === $surface_reason ) {
			$code = sanitize_key( (string) $runtime_eligibility_code );
			$runtime_classes = array(
				'mad4b_google_drive_create_rollback_not_certified' => array( 'rollback_contract_certification', 'certify_exact_create_identity_and_rollback_contract', array( 'exact_create_identity', 'post_create_readback', 'delete_or_compensation_contract', 'rollback_verification' ), true ),
				'mad4b_google_drive_write_scope_required' => array( 'provider_scope_prerequisite', 'grant_bounded_google_drive_write_scope_then_refresh', array( 'google_oauth_access_mode', 'write_scope_presence', 'connection_readback' ), true ),
				'mad4b_context_source_required_for_write' => array( 'provider_source_prerequisite', 'select_governed_context_source_then_refresh', array( 'selected_source_id', 'source_boundary', 'write_policy' ), true ),
				'mad4b_context_source_policy_blocks_write' => array( 'provider_source_policy', 'update_governed_source_write_policy_then_refresh', array( 'source_id', 'requested_operation', 'source_write_policy' ), true ),
				'mad4b_context_provider_contract_not_ready' => array( 'runtime_contract_certification', 'reconcile_first_party_context_provider_contract', array( 'control_plane_build_fingerprint', 'critical_file_hashes', 'rollback_contracts' ), false ),
				'mad4b_context_write_operation_unknown' => array( 'adapter_contract_defect', 'map_context_write_operation_before_execution', array( 'ability', 'provider_contract', 'source_policy_mapping' ), false ),
				'mad4b_provider_import_reversibility_unverified' => array( 'rollback_contract_certification', 'certify_provider_import_compensation_before_mount', array( 'provider_identity', 'bounded_target', 'compensation_contract', 'rollback_readback' ), true ),
				'mad4b_native_provider_write_mode_unverified' => array( 'provider_transport_prerequisite', 'reconcile_provider_native_write_mode', array( 'native_ability', 'annotations', 'transport_contract' ), false ),
				'mad4b_native_provider_operation_unavailable' => array( 'provider_transport_prerequisite', 'restore_reviewed_provider_native_transport_then_refresh', array( 'provider_transport_status', 'reviewed_route_contract', 'runtime_inventory' ), false ),
			);
			if ( isset( $runtime_classes[ $code ] ) ) {
				$mapped = $runtime_classes[ $code ];
				return array(
					'closure_class' => $mapped[0],
					'next_action' => $mapped[1],
					'evidence_required' => $mapped[2],
					'owner_review_required' => (bool) $mapped[3],
				);
			}
			return array(
				'closure_class' => 'runtime_capability_prerequisite',
				'next_action' => '' !== $code ? $code : 'reconcile_adapter_runtime_capability_prerequisite',
				'evidence_required' => array_values( array_unique( array_merge( array( 'adapter_runtime_status', 'ability_runtime_contract' ), $surface_violations ) ) ),
				'owner_review_required' => false,
			);
		}

		if ( empty( $selected['provider_id'] ) || empty( $status ) ) {
			$class = 'adapter_or_catalog_reconciliation';
			$next = 'correlate_adapter_surface_with_provider_capability_catalog';
			$evidence = array( 'adapter_surface', 'provider_capability_contract', 'exact_runtime_version' );
		} elseif ( ! empty( $status['artifact_authority_required'] ) && empty( $status['artifact_authority_bound'] ) ) {
			$class = 'artifact_authority';
			if ( '' === $next ) $next = 'establish_artifact_authority_before_behavioral_recertification';
			$evidence = array( 'exact_package_identity', 'runtime_artifact_fingerprint', 'capability_contract_digest' );
			$owner = true;
		} elseif ( 'provider_runtime_contract_not_certified' === $surface_reason ) {
			$class = 'runtime_contract_certification';
			if ( '' === $next ) $next = 'certify_exact_runtime_contract';
			$evidence = array( 'installed_version', 'runtime_artifact_fingerprint', 'structural_probe', 'capability_contract' );
		} elseif ( ! empty( $status['reversible'] ) && empty( $status['write_eligible'] ) ) {
			$class = 'behavioral_recertification';
			if ( '' === $next ) $next = 'run_behavioral_and_rollback_probe';
			$evidence = array( 'bounded_target', 'before_readback', 'mutation_result', 'after_readback', 'exact_rollback_readback', 'signed_behavioral_receipt' );
			$owner = true;
		} elseif ( 'high_risk_write' === ( isset( $status['risk'] ) ? (string) $status['risk'] : '' ) && 'active' !== ( isset( $status['activation_stage'] ) ? (string) $status['activation_stage'] : 'shadow' ) ) {
			$class = 'canary_activation';
			if ( '' === $next ) $next = 'owner_governed_canary_execution_required';
			$evidence = array( 'behavioral_receipt', 'canary_plan', 'bounded_target', 'rollback_contract', 'owner_approval' );
			$owner = true;
		} elseif ( empty( $status['write_eligible'] ) ) {
			$class = 'capability_write_certification';
			if ( '' === $next ) $next = 'run_behavioral_probe_and_owner_review';
			$evidence = array( 'structural_compatibility', 'behavioral_evidence', 'capability_contract_digest' );
			$owner = true;
		} else {
			$class = 'mount_or_runtime_reconciliation';
			if ( '' === $next ) $next = 'reconcile_runtime_mount_projection';
			$evidence = array( 'write_eligible_capability', 'adapter_mount_projection', 'runtime_catalog_readback' );
		}
		if ( ! empty( $plan_step['action'] ) ) $owner = $owner || in_array( (string) $plan_step['action'], array( 'owner_governed_canary_execution_required', 'run_behavioral_probe_then_owner_authorize_canary', 'run_behavioral_probe_and_owner_review', 'run_behavioral_and_rollback_probe', 'establish_artifact_authority_before_behavioral_recertification' ), true );

		return array(
			'closure_class' => $class,
			'next_action' => $next,
			'evidence_required' => array_values( array_unique( $evidence ) ),
			'owner_review_required' => $owner,
		);
	}
}

MAD4B_SCP_Provider_Closure_Matrix::boot();
