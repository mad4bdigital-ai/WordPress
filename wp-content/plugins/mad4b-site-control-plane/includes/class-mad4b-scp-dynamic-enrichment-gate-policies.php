<?php
/**
 * Per-Post-Type Gate Policies & Extraction Profiles for Dynamic Enrichment.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MAD4B_SCP_Dynamic_Enrichment_Gate_Policies {

	const OPTION_KEY = 'mad4b_scp_enrichment_gate_policies_v1';
	const DEFAULT_BLOCKED = array( 'supplier_cost', 'property_rate', 'property-rates', 'markup', 'fx_rate', 'auto_assign_package_levels' );

	public static function register() {
		add_action( 'wp_abilities_api_init', array( __CLASS__, 'register_abilities' ) );
	}

	public static function default_policies() {
		return array(
			'properties' => array(
				'post_type'            => 'properties',
				'label'                => 'Properties (Nile Cruises, Hotels, Dahabiyas)',
				'required_fields'      => array( 'vessel_name', 'vessel_subtype', 'reported_stars', 'cabins_count', 'amenities', 'board_type', 'destinations', 'evidence_source' ),
				'recommended_fields'   => array( 'cabin_size_sqm', 'cabin_breakdown', 'balcony_type', 'decks', 'elevator', 'sail_schedule', 'renovation_reported', 'operator', 'review_scores', 'accessibility', 'good_for', 'secondary_source' ),
				'blocked_fields'       => self::DEFAULT_BLOCKED,
				'min_sources'          => 1,
				'min_completeness_pct' => 75,
				'strict_mode'          => false,
			),
			'tours-and-activities' => array(
				'post_type'            => 'tours-and-activities',
				'label'                => 'Tours & Activities',
				'required_fields'      => array( 'tour_title', 'tour_type', 'destinations', 'duration', 'inclusions', 'exclusions', 'itinerary_highlights', 'evidence_source' ),
				'recommended_fields'   => array( 'guide_languages', 'pickup_policy', 'accessibility', 'good_for', 'best_season', 'review_scores', 'secondary_source' ),
				'blocked_fields'       => self::DEFAULT_BLOCKED,
				'min_sources'          => 1,
				'min_completeness_pct' => 75,
				'strict_mode'          => false,
			),
			'transportations' => array(
				'post_type'            => 'transportations',
				'label'                => 'Transportations',
				'required_fields'      => array( 'service_name', 'vehicle_type', 'capacity_passengers', 'route_destinations', 'amenities', 'evidence_source' ),
				'recommended_fields'   => array( 'luggage_capacity', 'vehicle_class', 'schedule_days', 'accessibility', 'operator', 'secondary_source' ),
				'blocked_fields'       => self::DEFAULT_BLOCKED,
				'min_sources'          => 1,
				'min_completeness_pct' => 70,
				'strict_mode'          => false,
			),
			'units' => array(
				'post_type'            => 'units',
				'label'                => 'Units (Cabins / Rooms / Suites)',
				'required_fields'      => array( 'unit_name', 'unit_type', 'max_occupancy', 'bed_config', 'size_sqm', 'amenities', 'evidence_source' ),
				'recommended_fields'   => array( 'balcony_type', 'view_type', 'board_type', 'bathroom_features', 'secondary_source' ),
				'blocked_fields'       => self::DEFAULT_BLOCKED,
				'min_sources'          => 1,
				'min_completeness_pct' => 75,
				'strict_mode'          => false,
			),
			'default' => array(
				'post_type'            => 'default',
				'label'                => 'Default Fallback (All Other Post Types)',
				'required_fields'      => array( 'entity_name', 'category_or_type', 'summary_facts', 'evidence_source' ),
				'recommended_fields'   => array( 'destinations', 'secondary_source', 'review_scores' ),
				'blocked_fields'       => self::DEFAULT_BLOCKED,
				'min_sources'          => 1,
				'min_completeness_pct' => 60,
				'strict_mode'          => false,
			),
		);
	}

	public static function get_policies() {
		$stored = get_option( self::OPTION_KEY, null );
		if ( ! is_array( $stored ) || empty( $stored ) ) {
			$defaults = self::default_policies();
			update_option( self::OPTION_KEY, $defaults, false );
			return $defaults;
		}
		return $stored;
	}

	public static function get_policy_for_post_type( $post_type ) {
		$pt       = sanitize_key( (string) $post_type );
		$policies = self::get_policies();
		if ( $pt !== '' && isset( $policies[ $pt ] ) && is_array( $policies[ $pt ] ) ) {
			return $policies[ $pt ];
		}
		return isset( $policies['default'] ) ? $policies['default'] : self::default_policies()['default'];
	}

	private static function field_is_present( array $data, $field ) {
		$candidates = array( $field );
		if ( $field === 'reported_stars' ) {
			$candidates = array( 'reported_stars', 'reported_stars_eta', 'agency_reported_stars', 'reported_stars_agency', 'official_site_stars', 'official_eha_grade_reported' );
		}
		foreach ( $candidates as $k ) {
			if ( array_key_exists( $k, $data ) ) {
				$v = $data[ $k ];
				if ( is_bool( $v ) || is_numeric( $v ) ) return true;
				if ( is_array( $v ) && ! empty( $v ) ) return true;
				if ( is_string( $v ) && trim( $v ) !== '' ) return true;
			}
		}
		return false;
	}

	public static function evaluate_evidence( $post_type, array $data, $source_url = '' ) {
		$policy = self::get_policy_for_post_type( $post_type );
		$req    = (array) ( $policy['required_fields'] ?? array() );
		$rec    = (array) ( $policy['recommended_fields'] ?? array() );
		$blk    = array_map( 'strtolower', (array) ( $policy['blocked_fields'] ?? self::DEFAULT_BLOCKED ) );

		$blocked_hits = array();
		foreach ( array_keys( $data ) as $k ) {
			if ( in_array( strtolower( (string) $k ), $blk, true ) ) $blocked_hits[] = (string) $k;
		}
		$missing_req = array(); $present_req = 0;
		foreach ( $req as $f ) {
			if ( self::field_is_present( $data, $f ) ) $present_req++; else $missing_req[] = $f;
		}
		$missing_rec = array(); $present_rec = 0;
		foreach ( $rec as $f ) {
			if ( self::field_is_present( $data, $f ) ) $present_rec++; else $missing_rec[] = $f;
		}
		$total = count( $req ) + count( $rec );
		$pct   = $total > 0 ? (int) round( ( ( $present_req + $present_rec ) / $total ) * 100 ) : 100;
		$srcs  = wp_http_validate_url( (string) $source_url ) ? 1 : 0;
		if ( ! empty( $data['secondary_source'] ) && wp_http_validate_url( (string) $data['secondary_source'] ) ) $srcs++;
		$min_s = max( 1, (int) ( $policy['min_sources'] ?? 1 ) );
		$min_p = (int) ( $policy['min_completeness_pct'] ?? 70 );

		$status = ! empty( $blocked_hits ) ? 'BLOCKED' : ( ( empty( $missing_req ) && $srcs >= $min_s && $pct >= $min_p ) ? 'PASS' : 'PARTIAL' );
		return array(
			'policy_post_type'     => $policy['post_type'],
			'gate_status'          => $status,
			'completeness_pct'     => $pct,
			'required_met'         => $present_req,
			'required_total'       => count( $req ),
			'recommended_met'      => $present_rec,
			'recommended_total'    => count( $rec ),
			'source_count'         => $srcs,
			'min_sources'          => $min_s,
			'min_completeness_pct' => $min_p,
			'strict_mode'          => ! empty( $policy['strict_mode'] ),
			'blocked_hits'         => $blocked_hits,
			'missing_required'     => $missing_req,
			'missing_recommended'  => $missing_rec,
		);
	}

	public static function audit_existing_records( $rule_id = 'nile-cruise-missing-package', $limit = 100 ) {
		global $wpdb;
		$g = $wpdb->prefix . 'mad4b_research_groups';
		$r = $wpdb->prefix . 'mad4b_research_records';
		$like = 'dyn_enrich:' . sanitize_title( (string) $rule_id ) . ':%';
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT g.id AS group_id, g.task_key, rec.id AS record_id, rec.source_url, rec.data_json FROM {$g} g INNER JOIN {$r} rec ON rec.group_id = g.id WHERE g.task_key LIKE %s AND rec.provider_id <> 'native_wp_source' ORDER BY g.id ASC LIMIT %d", $like, max( 1, min( 500, (int) $limit ) ) ), ARRAY_A );
		$counts = array( 'PASS' => 0, 'PARTIAL' => 0, 'BLOCKED' => 0 ); $pct_sum = 0; $mf = array(); $items = array();
		foreach ( (array) $rows as $row ) {
			$parts = explode( ':', (string) $row['task_key'] );
			$pid   = isset( $parts[2] ) ? (int) $parts[2] : 0;
			$pt    = $pid > 0 ? (string) get_post_type( $pid ) : 'default';
			$data  = json_decode( (string) $row['data_json'], true );
			$ev    = self::evaluate_evidence( $pt, is_array( $data ) ? $data : array(), (string) $row['source_url'] );
			$counts[ $ev['gate_status'] ]++;
			$pct_sum += $ev['completeness_pct'];
			foreach ( $ev['missing_required'] as $m ) $mf[ $m ] = ( $mf[ $m ] ?? 0 ) + 1;
			$items[] = array( 'group_id' => (int) $row['group_id'], 'record_id' => (int) $row['record_id'], 'post_id' => $pid, 'gate_status' => $ev['gate_status'], 'completeness_pct' => $ev['completeness_pct'], 'missing_required' => $ev['missing_required'] );
		}
		arsort( $mf );
		return array( 'total_audited' => count( $items ), 'counts' => $counts, 'avg_completeness_pct' => count( $items ) ? round( $pct_sum / count( $items ), 1 ) : 0, 'top_missing_required' => $mf, 'items' => $items );
	}

	public static function register_abilities() {
		if ( ! function_exists( 'wp_register_ability' ) ) return;
		$can = function () { return current_user_can( 'manage_options' ); };
		if ( ! ( function_exists( 'wp_has_ability' ) && wp_has_ability( 'mad4b/enrichment-gate-policy-get' ) ) ) {
			wp_register_ability( 'mad4b/enrichment-gate-policy-get', array(
				'label' => 'Get Enrichment Gate Policy for Post Type', 'description' => 'Returns required/recommended extraction fields and thresholds for a post type before MCP research.', 'category' => 'mad4b-read', 'permission_callback' => $can,
				'execute_callback' => function ( $input = array() ) { return self::get_policy_for_post_type( is_array( $input ) ? ( $input['post_type'] ?? 'properties' ) : 'properties' ); },
				'input_schema' => array( 'type' => 'object', 'properties' => array( 'post_type' => array( 'type' => 'string' ) ) ),
				'output_schema' => array( 'type' => 'object', 'additionalProperties' => true ),
				'meta' => array( 'public' => false, 'show_in_rest' => false, 'mcp' => array( 'public' => false, 'type' => 'tool', 'surface' => 'read' ), 'annotations' => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ) ),
			) );
		}
		if ( ! ( function_exists( 'wp_has_ability' ) && wp_has_ability( 'mad4b/enrichment-gate-audit-existing' ) ) ) {
			wp_register_ability( 'mad4b/enrichment-gate-audit-existing', array(
				'label' => 'Audit Research Records Against Gate Policies', 'description' => 'Audits existing external evidence records against per-post-type Gate Policies.', 'category' => 'mad4b-read', 'permission_callback' => $can,
				'execute_callback' => function ( $input = array() ) { return self::audit_existing_records( is_array( $input ) ? ( $input['rule_id'] ?? 'nile-cruise-missing-package' ) : 'nile-cruise-missing-package', is_array( $input ) ? (int) ( $input['limit'] ?? 100 ) : 100 ); },
				'input_schema' => array( 'type' => 'object', 'properties' => array( 'rule_id' => array( 'type' => 'string' ), 'limit' => array( 'type' => 'integer' ) ) ),
				'output_schema' => array( 'type' => 'object', 'additionalProperties' => true ),
				'meta' => array( 'public' => false, 'show_in_rest' => false, 'mcp' => array( 'public' => false, 'type' => 'tool', 'surface' => 'read' ), 'annotations' => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ) ),
			) );
		}
	}
}
