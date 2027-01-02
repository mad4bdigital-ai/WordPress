<?php
/**
 * Unified Tour Stay & Commercial Readiness Orchestrator for MAD4B Site Control Plane.
 * Reuses MAD4B_Itinerary_Overnight_Source_V1, MAD4B_Itinerary_Stage_Promoter_V1,
 * MAD4B_Accommodation_Transport_Integrity_Alerts_V1, and mad4b_tour_stay_commercial_readiness_v1().
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class MAD4B_SCP_Tour_Stay_Orchestrator {
	public const CONTRACT = 'mad4b.scp-tour-stay-orchestrator.v1';

	public static function boot(): void {
		add_action( 'wp_abilities_api_init', array( __CLASS__, 'register_abilities' ), 20 );
		add_filter( 'mad4b_scp_proactive_checks', array( __CLASS__, 'register_proactive_checks' ), 20 );
	}

	public static function can_manage( $input = null ): bool {
		return current_user_can( 'manage_options' );
	}

	public static function register_proactive_checks( $checks ): array {
		$checks = is_array( $checks ) ? $checks : array();
		$existing_ids = array_column( $checks, 'id' );
		if ( ! in_array( 'tour_stay_wpml_integrity', $existing_ids, true ) ) {
			$checks[] = array(
				'id'       => 'tour_stay_wpml_integrity',
				'scope'    => 'commerce',
				'tier'     => '0_dry_run',
				'covers'   => array( 'mad4b-commerce', 'wpml', 'tour-rates', 'stay-stages' ),
				'callback' => array( __CLASS__, 'check_wpml_integrity' ),
			);
		}
		if ( ! in_array( 'tour_stay_commercial_readiness', $existing_ids, true ) ) {
			$checks[] = array(
				'id'       => 'tour_stay_commercial_readiness',
				'scope'    => 'commerce',
				'tier'     => '0_dry_run',
				'covers'   => array( 'mad4b-commerce', 'tour-rates', 'commercial-readiness' ),
				'callback' => array( __CLASS__, 'check_commercial_readiness' ),
			);
		}
		return $checks;
	}

	public static function register_abilities(): void {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}
		$meta_r = array(
			'public'       => false,
			'show_in_rest' => true,
			'mcp'          => array( 'public' => false, 'type' => 'tool', 'surface' => 'admin' ),
			'annotations'  => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ),
		);
		$meta_w = array(
			'public'       => false,
			'show_in_rest' => true,
			'mcp'          => array( 'public' => false, 'type' => 'tool', 'surface' => 'admin' ),
			'annotations'  => array( 'readonly' => false, 'destructive' => false, 'idempotent' => true ),
		);

		wp_register_ability(
			'mad4b/tour-stay-overnight-source-audit',
			array(
				'label'               => 'Audit Tour Overnight Source',
				'description'         => 'Inspect itinerary_item overnight stages, geometry digest, and WPML sync state for a tour.',
				'category'            => 'mad4b-read',
				'permission_callback' => array( __CLASS__, 'can_manage' ),
				'meta'                => $meta_r,
				'input_schema'        => array(
					'type'                 => 'object',
					'required'             => array( 'tour_id' ),
					'properties'           => array( 'tour_id' => array( 'type' => 'integer' ) ),
					'additionalProperties' => false,
				),
				'output_schema'       => array( 'type' => 'object', 'additionalProperties' => true ),
				'execute_callback'    => static function ( $input = null ) {
					return self::audit_overnight_source( (int) ( $input['tour_id'] ?? 0 ) );
				},
			)
		);

		wp_register_ability(
			'mad4b/tour-stay-stage-promoter-preview',
			array(
				'label'               => 'Preview Tour Stage Promotion',
				'description'         => 'Run dry-run promotion of itinerary_item stages into tour-rates stay stages with exact blockers.',
				'category'            => 'mad4b-read',
				'permission_callback' => array( __CLASS__, 'can_manage' ),
				'meta'                => $meta_r,
				'input_schema'        => array(
					'type'                 => 'object',
					'required'             => array( 'tour_id' ),
					'properties'           => array( 'tour_id' => array( 'type' => 'integer' ) ),
					'additionalProperties' => false,
				),
				'output_schema'       => array( 'type' => 'object', 'additionalProperties' => true ),
				'execute_callback'    => static function ( $input = null ) {
					return self::promote_tour_stages( (int) ( $input['tour_id'] ?? 0 ), 'dry-run', false );
				},
			)
		);

		wp_register_ability(
			'mad4b/tour-stay-stage-promoter-apply',
			array(
				'label'               => 'Apply Tour Stage Promotion',
				'description'         => 'Promote validated itinerary_item stages into tour-rates and sync WPML translations (requires confirm_apply=true).',
				'category'            => 'mad4b-write',
				'permission_callback' => array( __CLASS__, 'can_manage' ),
				'meta'                => $meta_w,
				'input_schema'        => array(
					'type'                 => 'object',
					'required'             => array( 'tour_id', 'confirm_apply' ),
					'properties'           => array(
						'tour_id'       => array( 'type' => 'integer' ),
						'confirm_apply' => array( 'type' => 'boolean' ),
					),
					'additionalProperties' => false,
				),
				'output_schema'       => array( 'type' => 'object', 'additionalProperties' => true ),
				'execute_callback'    => static function ( $input = null ) {
					return self::promote_tour_stages(
						(int) ( $input['tour_id'] ?? 0 ),
						'apply',
						! empty( $input['confirm_apply'] )
					);
				},
			)
		);

		wp_register_ability(
			'mad4b/tour-stay-commercial-readiness',
			array(
				'label'               => 'Audit Tour Stay Commercial Readiness',
				'description'         => 'Execute mad4b_tour_stay_commercial_readiness_v1() across published tour-rates.',
				'category'            => 'mad4b-read',
				'permission_callback' => array( __CLASS__, 'can_manage' ),
				'meta'                => $meta_r,
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array( 'limit' => array( 'type' => 'integer' ) ),
					'additionalProperties' => false,
				),
				'output_schema'       => array( 'type' => 'object', 'additionalProperties' => true ),
				'execute_callback'    => static function ( $input = null ) {
					$limit = isset( $input['limit'] ) ? max( 1, min( 5000, (int) $input['limit'] ) ) : 1000;
					return self::run_commercial_readiness( $limit );
				},
			)
		);
	}

	public static function audit_overnight_source( int $tour_id ) {
		if ( $tour_id <= 0 ) {
			return new WP_Error( 'mad4b_tour_stay_invalid_tour', 'Valid tour_id required.' );
		}
		if ( ! class_exists( 'MAD4B_Itinerary_Overnight_Source_V1' ) ) {
			return new WP_Error( 'mad4b_tour_stay_source_missing', 'MAD4B_Itinerary_Overnight_Source_V1 is not loaded.' );
		}
		$post = get_post( $tour_id );
		if ( ! $post ) {
			return new WP_Error( 'mad4b_tour_stay_tour_not_found', 'Tour not found.' );
		}
		$payload = array(
			'contract'   => self::CONTRACT,
			'tour_id'    => $tour_id,
			'tour_title' => html_entity_decode( get_the_title( $tour_id ), ENT_QUOTES, 'UTF-8' ),
		);
		$canonical = method_exists( 'MAD4B_Itinerary_Overnight_Source_V1', 'canonical' )
			? MAD4B_Itinerary_Overnight_Source_V1::canonical( $tour_id )
			: $tour_id;
		$payload['canonical_tour_id'] = $canonical;
		if ( method_exists( 'MAD4B_Itinerary_Overnight_Source_V1', 'reconcile' ) ) {
			$rec = MAD4B_Itinerary_Overnight_Source_V1::reconcile( $canonical, 'read' );
			if ( is_wp_error( $rec ) ) {
				return $rec;
			}
			$payload['reconcile'] = $rec;
			$payload['geometry_digest'] = $rec['projection']['geometry_digest'] ?? ( $rec['geometry_digest'] ?? null );
		}
		return $payload;
	}

	public static function promote_tour_stages( int $tour_id, string $mode, bool $confirm_apply ) {
		if ( $tour_id <= 0 ) {
			return new WP_Error( 'mad4b_tour_stay_invalid_tour', 'Valid tour_id required.' );
		}
		if ( ! class_exists( 'MAD4B_Itinerary_Stage_Promoter_V1' ) ) {
			return new WP_Error( 'mad4b_tour_stay_promoter_missing', 'MAD4B_Itinerary_Stage_Promoter_V1 is not loaded.' );
		}
		if ( $mode === 'apply' && ! $confirm_apply ) {
			return new WP_Error( 'mad4b_tour_stay_apply_unconfirmed', 'Explicit confirm_apply=true is required for apply mode.' );
		}
		$safe_mode = ( $mode === 'apply' ) ? 'apply' : 'dry-run';
		return MAD4B_Itinerary_Stage_Promoter_V1::promote( $tour_id, $safe_mode );
	}

	public static function run_commercial_readiness( int $limit = 1000 ): array {
		if ( ! function_exists( 'mad4b_tour_stay_commercial_readiness_v1' ) ) {
			return array(
				'ok'      => false,
				'error'   => 'mad4b_tour_stay_commercial_readiness_v1_missing',
				'checked' => gmdate( 'c' ),
			);
		}
		$res = mad4b_tour_stay_commercial_readiness_v1( $limit );
		return array(
			'contract' => self::CONTRACT,
			'limit'    => $limit,
			'checked'  => gmdate( 'c' ),
			'result'   => is_array( $res ) ? $res : array( 'raw' => $res ),
		);
	}

	public static function check_wpml_integrity(): array {
		if ( ! class_exists( 'MAD4B_Accommodation_Transport_Integrity_Alerts_V1' ) ) {
			return array( 'ok' => true, 'skipped' => true, 'reason' => 'integrity_alerts_class_missing' );
		}
		$scan = MAD4B_Accommodation_Transport_Integrity_Alerts_V1::scan();
		$mismatches = (int) ( $scan['tour_rate_stages_parity_mismatches'] ?? 0 )
			+ (int) ( $scan['tour_rate_stay_stages_meta_parity_mismatches'] ?? 0 );
		return array(
			'ok'     => $mismatches === 0,
			'issues' => $mismatches,
			'scan'   => $scan,
		);
	}

	public static function check_commercial_readiness(): array {
		if ( ! function_exists( 'mad4b_tour_stay_commercial_readiness_v1' ) ) {
			return array( 'ok' => true, 'skipped' => true, 'reason' => 'readiness_function_missing' );
		}
		$res = mad4b_tour_stay_commercial_readiness_v1( 1000 );
		$summary = is_array( $res['summary'] ?? null ) ? $res['summary'] : ( is_array( $res ) ? $res : array() );
		$errors = (int) ( $summary['native_plan_error'] ?? 0 ) + (int) ( $summary['no_eligible_properties'] ?? 0 );
		return array(
			'ok'      => $errors === 0,
			'issues'  => $errors,
			'summary' => $summary,
		);
	}
}

MAD4B_SCP_Tour_Stay_Orchestrator::boot();
