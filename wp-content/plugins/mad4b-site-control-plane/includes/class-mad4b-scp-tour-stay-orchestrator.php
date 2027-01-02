<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

final class MAD4B_SCP_Tour_Stay_Orchestrator {
	public const CONTRACT = 'mad4b.scp-tour-stay-orchestrator.v2';

	public static function boot(): void {
		add_action( 'wp_abilities_api_init', array( __CLASS__, 'register_abilities' ), 20 );
		add_filter( 'mad4b_scp_proactive_checks', array( __CLASS__, 'register_proactive_checks' ), 20 );
	}

	public static function can_manage( $input = null ): bool {
		return current_user_can( 'manage_options' );
	}

	public static function register_proactive_checks( $checks ): array {
		$checks = is_array( $checks ) ? $checks : array();
		$ids = array_column( $checks, 'id' );
		$defs = array(
			array( 'tour_stay_wpml_integrity', array( 'mad4b-commerce', 'wpml', 'tour-rates', 'stay-stages' ), 'check_wpml_integrity' ),
			array( 'tour_stay_commercial_readiness', array( 'mad4b-commerce', 'tour-rates', 'commercial-readiness' ), 'check_commercial_readiness' ),
			array( 'tour_stay_property_relations_drift', array( 'mad4b-commerce', 'tour-rates', 'property-relations' ), 'check_property_relations_drift' ),
		);
		foreach ( $defs as $d ) {
			if ( ! in_array( $d[0], $ids, true ) ) {
				$checks[] = array( 'id' => $d[0], 'scope' => 'commerce', 'tier' => '0_dry_run', 'covers' => $d[1], 'callback' => array( __CLASS__, $d[2] ) );
			}
		}
		return $checks;
	}

	public static function register_abilities(): void {
		if ( ! function_exists( 'wp_register_ability' ) ) { return; }
		$mr = array( 'public' => false, 'show_in_rest' => true, 'mcp' => array( 'public' => false, 'type' => 'tool', 'surface' => 'admin' ), 'annotations' => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ) );
		$mw = array( 'public' => false, 'show_in_rest' => true, 'mcp' => array( 'public' => false, 'type' => 'tool', 'surface' => 'admin' ), 'annotations' => array( 'readonly' => false, 'destructive' => false, 'idempotent' => true ) );
		$os = array( 'type' => 'object', 'additionalProperties' => true );

		wp_register_ability( 'mad4b/tour-stay-overnight-source-audit', array(
			'label' => 'Audit Tour Overnight Source', 'description' => 'Inspect itinerary_item overnight stages, geometry digest, and WPML sync state for a tour.',
			'category' => 'mad4b-read', 'permission_callback' => array( __CLASS__, 'can_manage' ), 'meta' => $mr, 'output_schema' => $os,
			'input_schema' => array( 'type' => 'object', 'required' => array( 'tour_id' ), 'properties' => array( 'tour_id' => array( 'type' => 'integer' ) ), 'additionalProperties' => false ),
			'execute_callback' => static function ( $i = null ) { return self::audit_overnight_source( (int) ( $i['tour_id'] ?? 0 ) ); },
		) );
		wp_register_ability( 'mad4b/tour-stay-stage-promoter-preview', array(
			'label' => 'Preview Tour Stage Promotion', 'description' => 'Dry-run promotion of itinerary_item stages into tour-rates stay stages with exact blockers.',
			'category' => 'mad4b-read', 'permission_callback' => array( __CLASS__, 'can_manage' ), 'meta' => $mr, 'output_schema' => $os,
			'input_schema' => array( 'type' => 'object', 'required' => array( 'tour_id' ), 'properties' => array( 'tour_id' => array( 'type' => 'integer' ) ), 'additionalProperties' => false ),
			'execute_callback' => static function ( $i = null ) { return self::promote_tour_stages( (int) ( $i['tour_id'] ?? 0 ), 'dry-run', false ); },
		) );
		wp_register_ability( 'mad4b/tour-stay-stage-promoter-apply', array(
			'label' => 'Apply Tour Stage Promotion', 'description' => 'Promote validated itinerary_item stages into tour-rates and sync WPML translations (requires confirm_apply=true).',
			'category' => 'mad4b-write', 'permission_callback' => array( __CLASS__, 'can_manage' ), 'meta' => $mw, 'output_schema' => $os,
			'input_schema' => array( 'type' => 'object', 'required' => array( 'tour_id', 'confirm_apply' ), 'properties' => array( 'tour_id' => array( 'type' => 'integer' ), 'confirm_apply' => array( 'type' => 'boolean' ) ), 'additionalProperties' => false ),
			'execute_callback' => static function ( $i = null ) { return self::promote_tour_stages( (int) ( $i['tour_id'] ?? 0 ), 'apply', ! empty( $i['confirm_apply'] ) ); },
		) );
		wp_register_ability( 'mad4b/tour-stay-commercial-readiness', array(
			'label' => 'Audit Tour Stay Commercial Readiness', 'description' => 'Execute mad4b_tour_stay_commercial_readiness_v1() across published tour-rates.',
			'category' => 'mad4b-read', 'permission_callback' => array( __CLASS__, 'can_manage' ), 'meta' => $mr, 'output_schema' => $os,
			'input_schema' => array( 'type' => 'object', 'properties' => array( 'limit' => array( 'type' => 'integer' ) ), 'additionalProperties' => false ),
			'execute_callback' => static function ( $i = null ) { return self::run_commercial_readiness( isset( $i['limit'] ) ? max( 1, min( 5000, (int) $i['limit'] ) ) : 1000 ); },
		) );
		wp_register_ability( 'mad4b/tour-stay-discover-candidates', array(
			'label' => 'Discover Multi-Stage Tour Candidates', 'description' => 'Dynamically scan canonical published tours with itinerary_item metadata and classify readiness and blockers.',
			'category' => 'mad4b-read', 'permission_callback' => array( __CLASS__, 'can_manage' ), 'meta' => $mr, 'output_schema' => $os,
			'input_schema' => array( 'type' => 'object', 'properties' => array( 'limit' => array( 'type' => 'integer' ) ), 'additionalProperties' => false ),
			'execute_callback' => static function ( $i = null ) { return self::discover_multi_stage_candidates( isset( $i['limit'] ) ? max( 1, min( 500, (int) $i['limit'] ) ) : 100 ); },
		) );
		wp_register_ability( 'mad4b/tour-stay-reconcile-property-relations', array(
			'label' => 'Reconcile Property Relation Drift', 'description' => 'Inspect _mad4b_property_relation_reconcile_v1 rows on published tour-rates and optionally resolve verified stale entries.',
			'category' => 'mad4b-write', 'permission_callback' => array( __CLASS__, 'can_manage' ), 'meta' => $mw, 'output_schema' => $os,
			'input_schema' => array( 'type' => 'object', 'properties' => array( 'apply' => array( 'type' => 'boolean' ) ), 'additionalProperties' => false ),
			'execute_callback' => static function ( $i = null ) { return self::reconcile_property_relations( ! empty( $i['apply'] ) ); },
		) );
		wp_register_ability( 'mad4b/tour-stay-sync-research-queue', array(
			'label' => 'Sync Tour Stay Web Research Queue', 'description' => 'Idempotently enqueue remaining cruise, cabin unit, price-tie, transport preflight, and structural tour blockers into mad4b_web_search_trigger_queue_v1.',
			'category' => 'mad4b-write', 'permission_callback' => array( __CLASS__, 'can_manage' ), 'meta' => $mw, 'output_schema' => $os,
			'input_schema' => array( 'type' => 'object', 'properties' => array( 'apply' => array( 'type' => 'boolean' ) ), 'additionalProperties' => false ),
			'execute_callback' => static function ( $i = null ) { return self::sync_research_trigger_queue( ! empty( $i['apply'] ) ); },
		) );
		wp_register_ability( 'mad4b/tour-stay-autonomous-cycle', array(
			'label' => 'Run Autonomous Tour Stay Cycle', 'description' => 'Orchestrate discover -> inspect -> safe remediate across WPML integrity, readiness, property relations, and multi-stage candidates.',
			'category' => 'mad4b-write', 'permission_callback' => array( __CLASS__, 'can_manage' ), 'meta' => $mw, 'output_schema' => $os,
			'input_schema' => array( 'type' => 'object', 'properties' => array( 'auto_heal' => array( 'type' => 'boolean' ), 'candidate_limit' => array( 'type' => 'integer' ) ), 'additionalProperties' => false ),
			'execute_callback' => static function ( $i = null ) { return self::run_autonomous_cycle( ! empty( $i['auto_heal'] ), isset( $i['candidate_limit'] ) ? max( 1, min( 500, (int) $i['candidate_limit'] ) ) : 100 ); },
		) );
	}

	public static function audit_overnight_source( int $tour_id ) {
		if ( $tour_id <= 0 ) { return new WP_Error( 'mad4b_tour_stay_invalid_tour', 'Valid tour_id required.' ); }
		if ( ! class_exists( 'MAD4B_Itinerary_Overnight_Source_V1' ) ) { return new WP_Error( 'mad4b_tour_stay_source_missing', 'MAD4B_Itinerary_Overnight_Source_V1 is not loaded.' ); }
		if ( ! get_post( $tour_id ) ) { return new WP_Error( 'mad4b_tour_stay_tour_not_found', 'Tour not found.' ); }
		$canonical = method_exists( 'MAD4B_Itinerary_Overnight_Source_V1', 'canonical' ) ? MAD4B_Itinerary_Overnight_Source_V1::canonical( $tour_id ) : $tour_id;
		$payload = array(
			'contract' => self::CONTRACT, 'tour_id' => $tour_id,
			'tour_title' => html_entity_decode( get_the_title( $tour_id ), ENT_QUOTES, 'UTF-8' ),
			'canonical_tour_id' => $canonical,
		);
		if ( method_exists( 'MAD4B_Itinerary_Overnight_Source_V1', 'reconcile' ) ) {
			$rec = MAD4B_Itinerary_Overnight_Source_V1::reconcile( $canonical, 'read' );
			if ( is_wp_error( $rec ) ) { return $rec; }
			$payload['reconcile'] = $rec;
			$payload['geometry_digest'] = $rec['projection']['geometry_digest'] ?? ( $rec['geometry_digest'] ?? null );
		}
		return $payload;
	}

	public static function promote_tour_stages( int $tour_id, string $mode, bool $confirm_apply ) {
		if ( $tour_id <= 0 ) { return new WP_Error( 'mad4b_tour_stay_invalid_tour', 'Valid tour_id required.' ); }
		if ( ! class_exists( 'MAD4B_Itinerary_Stage_Promoter_V1' ) ) { return new WP_Error( 'mad4b_tour_stay_promoter_missing', 'MAD4B_Itinerary_Stage_Promoter_V1 is not loaded.' ); }
		if ( $mode === 'apply' && ! $confirm_apply ) { return new WP_Error( 'mad4b_tour_stay_apply_unconfirmed', 'Explicit confirm_apply=true is required for apply mode.' ); }
		return MAD4B_Itinerary_Stage_Promoter_V1::promote( $tour_id, ( $mode === 'apply' ) ? 'apply' : 'dry-run' );
	}

	public static function run_commercial_readiness( int $limit = 1000 ): array {
		if ( ! function_exists( 'mad4b_tour_stay_commercial_readiness_v1' ) ) {
			return array( 'ok' => false, 'error' => 'mad4b_tour_stay_commercial_readiness_v1_missing', 'checked' => gmdate( 'c' ) );
		}
		$res = mad4b_tour_stay_commercial_readiness_v1( $limit );
		return array( 'contract' => self::CONTRACT, 'limit' => $limit, 'checked' => gmdate( 'c' ), 'result' => is_array( $res ) ? $res : array( 'raw' => $res ) );
	}

	public static function discover_multi_stage_candidates( int $limit = 100 ): array {
		global $wpdb;
		$limit = max( 1, min( 500, $limit ) );
		$icl = $wpdb->prefix . 'icl_translations';
		$has_icl = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $icl ) ) === $icl;
		$sql = $has_icl
			? $wpdb->prepare( "SELECT DISTINCT p.ID, p.post_title FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = 'itinerary_item' INNER JOIN {$icl} t ON t.element_id = p.ID AND t.element_type = 'post_tours-and-activities' WHERE p.post_type = 'tours-and-activities' AND p.post_status = 'publish' AND (t.source_language_code IS NULL OR t.source_language_code = '') ORDER BY p.ID ASC LIMIT %d", $limit )
			: $wpdb->prepare( "SELECT DISTINCT p.ID, p.post_title FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = 'itinerary_item' WHERE p.post_type = 'tours-and-activities' AND p.post_status = 'publish' ORDER BY p.ID ASC LIMIT %d", $limit );
		$rows = $wpdb->get_results( $sql, ARRAY_A );
		$rows = is_array( $rows ) ? $rows : array();
		$has_promoter = class_exists( 'MAD4B_Itinerary_Stage_Promoter_V1' );
		$ready = array(); $blocked = array(); $already = array(); $simple = array(); $day_no_rate = array();
		foreach ( $rows as $row ) {
			$tid = (int) ( $row['ID'] ?? 0 );
			if ( $tid <= 0 ) { continue; }
			$rate_ids = self::find_tour_rate_ids_for_tour( $tid );
			$is_multi = false;
			foreach ( $rate_ids as $rid ) {
				$st = get_post_meta( $rid, '_booking_experience_stay_stages_v1', true );
				if ( is_array( $st ) && count( $st ) >= 2 ) { $is_multi = true; break; }
			}
			$entry = array( 'tour_id' => $tid, 'tour_title' => html_entity_decode( (string) ( $row['post_title'] ?? '' ), ENT_QUOTES, 'UTF-8' ), 'tour_rate_count' => count( $rate_ids ), 'tour_rate_ids' => $rate_ids );
			if ( ! $has_promoter ) {
				$entry['status'] = $is_multi ? 'already_multi_stage' : 'promoter_missing';
				if ( $is_multi ) { $already[] = $entry; } else { $blocked[] = $entry; }
				continue;
			}
			$prev = MAD4B_Itinerary_Stage_Promoter_V1::promote( $tid, 'dry-run' );
			if ( is_wp_error( $prev ) ) {
				$ec = $prev->get_error_code();
				$entry['error_code'] = $ec; $entry['error'] = $prev->get_error_message();
				if ( count( $rate_ids ) === 0 && in_array( $ec, array( 'overnight_structured_fields_incomplete', 'overnight_itinerary_day_count_invalid' ), true ) ) { $day_no_rate[] = $entry; } else { $blocked[] = $entry; }
				continue;
			}
			$eligible = ! empty( $prev['eligible_for_multi_stage'] ) || ! empty( $prev['eligible'] ) || ! empty( $prev['preview_eligible'] );
			$blockers = self::extract_blockers( $prev );
			$stage_count = (int) ( $prev['stage_count'] ?? ( is_array( $prev['stages'] ?? null ) ? count( $prev['stages'] ) : 0 ) );
			$entry['stage_count'] = $stage_count; $entry['eligible'] = $eligible; $entry['blockers'] = $blockers;
			if ( $is_multi ) { $already[] = $entry; }
			elseif ( $eligible && $stage_count >= 2 ) { $ready[] = $entry; }
			elseif ( count( $rate_ids ) === 0 && in_array( 'no_published_tour_rates', $blockers, true ) ) { $day_no_rate[] = $entry; }
			elseif ( ! empty( $blockers ) || $stage_count >= 2 ) { $blocked[] = $entry; }
			else { $simple[] = $entry; }
		}
		return array(
			'contract' => self::CONTRACT, 'checked' => gmdate( 'c' ),
			'summary' => array( 'scanned_canonical_tours' => count( $rows ), 'multi_stage_ready' => count( $ready ), 'multi_stage_blocked' => count( $blocked ), 'already_multi_stage' => count( $already ), 'day_or_no_rate_tours' => count( $day_no_rate ), 'single_or_simple' => count( $simple ) ),
			'multi_stage_ready' => $ready, 'multi_stage_blocked' => $blocked, 'already_multi_stage' => $already, 'day_or_no_rate_count' => count( $day_no_rate ),
		);
	}

	private static function find_tour_rate_ids_for_tour( int $tour_id ): array {
		global $wpdb;
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT p.ID FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID WHERE p.post_type = 'tour-rates' AND p.post_status = 'publish' AND pm.meta_key IN ('tour_id', 'related_tour_id', 'parent_tour_id', '_mad4b_tour_id') AND pm.meta_value = %s ORDER BY p.ID ASC", (string) $tour_id ) );
		return array_values( array_unique( array_map( 'intval', is_array( $ids ) ? $ids : array() ) ) );
	}

	private static function extract_blockers( array $preview ): array {
		$out = array();
		foreach ( (array) ( $preview['blockers'] ?? array() ) as $b ) {
			if ( is_array( $b ) ) { foreach ( $b as $sub ) { if ( is_string( $sub ) && $sub !== '' ) { $out[] = $sub; } } }
			elseif ( is_string( $b ) && $b !== '' ) { $out[] = $b; }
		}
		foreach ( (array) ( $preview['rates'] ?? array() ) as $rate ) {
			if ( ! is_array( $rate ) ) { continue; }
			foreach ( (array) ( $rate['blockers'] ?? array() ) as $b ) { if ( is_string( $b ) && $b !== '' ) { $out[] = $b; } }
		}
		return array_values( array_unique( $out ) );
	}

	private static function parse_property_ids( $raw ): array {
		if ( ! is_array( $raw ) ) {
			$raw = maybe_unserialize( $raw );
			if ( is_string( $raw ) && trim( $raw ) !== '' ) { $raw = preg_split( '/[\s,;|]+/', trim( $raw ) ); }
			elseif ( is_numeric( $raw ) ) { $raw = array( (int) $raw ); }
			elseif ( ! is_array( $raw ) ) { $raw = array(); }
		}
		$out = array();
		foreach ( $raw as $v ) { $id = (int) $v; if ( $id > 0 ) { $out[] = $id; } }
		return array_values( array_unique( $out ) );
	}

	public static function reconcile_property_relations( bool $apply = false ): array {
		global $wpdb;
		$rows = $wpdb->get_results( "SELECT pm.meta_id, pm.post_id, p.post_title, pm.meta_value FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE pm.meta_key = '_mad4b_property_relation_reconcile_v1' AND p.post_type = 'tour-rates' AND p.post_status = 'publish' ORDER BY pm.post_id ASC", ARRAY_A );
		$rows = is_array( $rows ) ? $rows : array();
		$before = array(); $eligible = array(); $attention = array(); $resolved_now = array(); $already = 0;
		foreach ( $rows as $row ) {
			$pid = (int) ( $row['post_id'] ?? 0 );
			$ptitle = html_entity_decode( (string) ( $row['post_title'] ?? '' ), ENT_QUOTES, 'UTF-8' );
			$payload = maybe_unserialize( $row['meta_value'] ?? '' );
			if ( is_string( $payload ) ) { $dec = json_decode( $payload, true ); if ( is_array( $dec ) ) { $payload = $dec; } }
			$payload = is_array( $payload ) ? $payload : array( 'raw' => $payload );
			$status = ( isset( $payload['status'] ) && is_string( $payload['status'] ) && $payload['status'] !== '' ) ? $payload['status'] : 'unknown';
			$before[ $status ] = ( $before[ $status ] ?? 0 ) + 1;
			if ( $status === 'resolved' ) { $already++; continue; }
			$prop_ids = self::parse_property_ids( get_post_meta( $pid, 'related_properties_id', true ) );
			$valid = array(); $titles = array(); $invalid = array();
			foreach ( $prop_ids as $rid ) {
				$pp = get_post( $rid );
				if ( $pp && $pp->post_type === 'properties' && $pp->post_status === 'publish' ) {
					$valid[] = $rid;
					$titles[] = $rid . ' (' . html_entity_decode( $pp->post_title, ENT_QUOTES, 'UTF-8' ) . ')';
				} else {
					$invalid[] = array( 'id' => $rid, 'post_type' => $pp ? $pp->post_type : 'missing', 'post_status' => $pp ? $pp->post_status : 'missing' );
				}
			}
			$rec = array( 'tour_rate_id' => $pid, 'tour_rate_title' => $ptitle, 'previous_status' => $status, 'property_count' => count( $prop_ids ), 'valid_count' => count( $valid ), 'invalid_ids' => $invalid );
			if ( ! empty( $valid ) && empty( $invalid ) ) {
				$eligible[] = $rec;
				if ( $apply ) {
					$payload['previous_status'] = $status;
					$payload['status'] = 'resolved';
					$payload['resolved_at'] = gmdate( 'c' );
					$payload['resolved_by'] = 'MAD4B_SCP_Tour_Stay_Orchestrator';
					$payload['verified_property_ids'] = $valid;
					$payload['verified_property_titles'] = $titles;
					update_post_meta( $pid, '_mad4b_property_relation_reconcile_v1', $payload );
					$resolved_now[] = $pid;
				}
			} else {
				$attention[] = $rec;
			}
		}
		return array(
			'contract' => self::CONTRACT, 'mode' => $apply ? 'apply' : 'dry-run', 'checked' => gmdate( 'c' ),
			'summary' => array( 'total_rows' => count( $rows ), 'status_counts_before' => $before, 'already_resolved' => $already, 'eligible_to_resolve' => count( $eligible ), 'resolved_now' => count( $resolved_now ), 'needs_attention' => count( $attention ) ),
			'resolved_now_ids' => $resolved_now, 'eligible_sample' => array_slice( $eligible, 0, 20 ), 'needs_attention' => $attention,
		);
	}

	public static function check_wpml_integrity(): array {
		if ( ! class_exists( 'MAD4B_Accommodation_Transport_Integrity_Alerts_V1' ) ) { return array( 'ok' => true, 'skipped' => true, 'reason' => 'integrity_alerts_class_missing' ); }
		$scan = MAD4B_Accommodation_Transport_Integrity_Alerts_V1::scan();
		$m = (int) ( $scan['tour_rate_stages_parity_mismatches'] ?? 0 ) + (int) ( $scan['tour_rate_stay_stages_meta_parity_mismatches'] ?? 0 );
		return array( 'ok' => $m === 0, 'issues' => $m, 'scan' => $scan );
	}

	public static function check_commercial_readiness(): array {
		if ( ! function_exists( 'mad4b_tour_stay_commercial_readiness_v1' ) ) { return array( 'ok' => true, 'skipped' => true, 'reason' => 'readiness_function_missing' ); }
		$res = mad4b_tour_stay_commercial_readiness_v1( 1000 );
		$sum = is_array( $res['summary'] ?? null ) ? $res['summary'] : ( is_array( $res ) ? $res : array() );
		$err = (int) ( $sum['native_plan_error'] ?? 0 ) + (int) ( $sum['no_eligible_properties'] ?? 0 );
		return array( 'ok' => $err === 0, 'issues' => $err, 'summary' => $sum );
	}

	public static function check_property_relations_drift(): array {
		$rec = self::reconcile_property_relations( false );
		$sum = is_array( $rec['summary'] ?? null ) ? $rec['summary'] : array();
		$iss = (int) ( $sum['eligible_to_resolve'] ?? 0 ) + (int) ( $sum['needs_attention'] ?? 0 );
		return array( 'ok' => $iss === 0, 'issues' => $iss, 'summary' => $sum );
	}

	public static function sync_research_trigger_queue( bool $apply = false ): array {
		global $wpdb;
		$opt_name = 'mad4b_web_search_trigger_queue_v1';
		$queue = get_option( $opt_name, array() );
		if ( ! is_array( $queue ) ) { $queue = array(); }
		$before = count( $queue );
		$added = array();
		$skipped = 0;
		$auto_closed = 0;
		$active_keys = array();
		$now = gmdate( 'c' );

		$enqueue = static function ( string $post_type, int $post_id, string $reason, string $query, array $extra = array() ) use ( &$queue, &$added, &$skipped, &$active_keys, $now ): void {
			if ( $post_id <= 0 ) { return; }
			$key = $post_type . ':' . $post_id . ':' . $reason;
			$active_keys[ $key ] = true;
			$hash = hash( 'sha256', $key . '|' . $query );
			if ( isset( $queue[ $key ] ) ) {
				if ( ( $queue[ $key ]['status'] ?? '' ) === 'auto_closed' ) {
					$queue[ $key ]['status'] = 'pending_web_research';
					$queue[ $key ]['reopened_at'] = $now;
					$queue[ $key ]['content_hash'] = $hash;
					$added[ $reason ] = ( $added[ $reason ] ?? 0 ) + 1;
				} else {
					if ( empty( $queue[ $key ]['content_hash'] ) ) { $queue[ $key ]['content_hash'] = $hash; }
					$skipped++;
				}
				return;
			}
			$queue[ $key ] = array_merge( array(
				'post_type' => $post_type,
				'post_id' => $post_id,
				'title' => html_entity_decode( (string) get_the_title( $post_id ), ENT_QUOTES, 'UTF-8' ),
				'reason' => $reason,
				'status' => 'pending_web_research',
				'source' => 'mad4b-scp-tour-stay-orchestrator',
				'content_hash' => $hash,
				'query' => $query,
				'queued_at' => $now,
			), $extra );
			$added[ $reason ] = ( $added[ $reason ] ?? 0 ) + 1;
		};

		// 1. Dynamic slug-based query for EN published Nile Cruises missing package_levels
		$cruise_ids = $wpdb->get_col( "
			SELECT DISTINCT p.ID FROM {$wpdb->posts} p
			INNER JOIN {$wpdb->prefix}icl_translations t
				ON t.element_id = p.ID AND t.element_type = 'post_properties' AND t.language_code = 'en'
			INNER JOIN {$wpdb->term_relationships} tr_type ON tr_type.object_id = p.ID
			INNER JOIN {$wpdb->term_taxonomy} tt_type
				ON tt_type.term_taxonomy_id = tr_type.term_taxonomy_id AND tt_type.taxonomy = 'property-types'
			INNER JOIN {$wpdb->terms} trm ON trm.term_id = tt_type.term_id
				AND trm.slug IN ('nile-cruise', 'cruise')
			WHERE p.post_type = 'properties' AND p.post_status = 'publish'
				AND NOT EXISTS (
					SELECT 1 FROM {$wpdb->term_relationships} tr_pkg
					INNER JOIN {$wpdb->term_taxonomy} tt_pkg
						ON tt_pkg.term_taxonomy_id = tr_pkg.term_taxonomy_id AND tt_pkg.taxonomy = 'package_levels'
					WHERE tr_pkg.object_id = p.ID
				)
			ORDER BY p.ID ASC
		" );
		foreach ( (array) $cruise_ids as $cid ) {
			$cid = (int) $cid;
			$title = html_entity_decode( (string) get_the_title( $cid ), ENT_QUOTES, 'UTF-8' );
			$enqueue( 'properties', $cid, 'cruise_missing_package_levels', trim( $title . ' Nile Cruise star rating category luxury standard' ) );
		}

		// 2. Dynamic full-set query for published transportations missing core taxonomy bindings (no 20-item cap)
		$tr_ids = $wpdb->get_col( "
			SELECT p.ID FROM {$wpdb->posts} p
			INNER JOIN {$wpdb->prefix}icl_translations t
				ON t.element_id = p.ID AND t.element_type = 'post_transportations' AND t.language_code = 'en'
			WHERE p.post_type = 'transportations' AND p.post_status = 'publish'
				AND (
					NOT EXISTS ( SELECT 1 FROM {$wpdb->term_relationships} tr1 INNER JOIN {$wpdb->term_taxonomy} tt1 ON tt1.term_taxonomy_id = tr1.term_taxonomy_id AND tt1.taxonomy = 'transportation-types' WHERE tr1.object_id = p.ID )
					OR NOT EXISTS ( SELECT 1 FROM {$wpdb->term_relationships} tr2 INNER JOIN {$wpdb->term_taxonomy} tt2 ON tt2.term_taxonomy_id = tr2.term_taxonomy_id AND tt2.taxonomy = 'package_levels' WHERE tr2.object_id = p.ID )
					OR NOT EXISTS ( SELECT 1 FROM {$wpdb->term_relationships} tr3 INNER JOIN {$wpdb->term_taxonomy} tt3 ON tt3.term_taxonomy_id = tr3.term_taxonomy_id AND tt3.taxonomy = 'destinations' WHERE tr3.object_id = p.ID )
				)
			ORDER BY p.ID ASC
		" );
		foreach ( (array) $tr_ids as $trid ) {
			$trid = (int) $trid;
			$title = html_entity_decode( (string) get_the_title( $trid ), ENT_QUOTES, 'UTF-8' );
			$enqueue( 'transportations', $trid, 'transport_preflight_incomplete', trim( $title . ' passenger seat capacity luggage limit Egypt transfer' ) );
		}

		// 3. Pull live integrity scan issues (cabin units + price ties)
		$wpml = self::check_wpml_integrity();
		foreach ( (array) ( $wpml['scan']['issues'] ?? array() ) as $iss ) {
			$code = (string) ( $iss['code'] ?? '' );
			$ids = (array) ( $iss['source_evidence']['sample_ids'] ?? array() );
			if ( $code === 'integrity_cruise_property_units_missing' ) {
				foreach ( $ids as $tid ) {
					$tid = (int) $tid;
					$title = html_entity_decode( (string) get_the_title( $tid ), ENT_QUOTES, 'UTF-8' );
					$enqueue( 'tours-and-activities', $tid, 'cruise_missing_cabin_units_enrichment', trim( $title . ' cabin types deck plan suites specifications' ) );
				}
			} elseif ( $code === 'integrity_tour_rate_package_price_tie' ) {
				foreach ( $ids as $rid ) {
					$rid = (int) $rid;
					$tid = (int) get_post_meta( $rid, 'related_tour_id', true );
					$t_title = $tid ? html_entity_decode( (string) get_the_title( $tid ), ENT_QUOTES, 'UTF-8' ) : '';
					$enqueue( 'tour-rates', $rid, 'package_tier_price_tie_needs_diff', trim( $t_title . ' hotel tier difference Silver Gold Diamond Egypt' ), array( 'related_tour_id' => $tid ) );
				}
			}
		}

		// 4. Dynamic scan across published EN tours-and-activities that have published tour-rates (zero hardcoded IDs, fast)
		$en_tours = $wpdb->get_col( "
			SELECT DISTINCT p.ID FROM {$wpdb->posts} p
			INNER JOIN {$wpdb->prefix}icl_translations t
				ON t.element_id = p.ID AND t.element_type = 'post_tours-and-activities' AND t.language_code = 'en'
			INNER JOIN {$wpdb->postmeta} pm_rel
				ON pm_rel.meta_key = 'related_tour_id' AND pm_rel.meta_value = CAST(p.ID AS CHAR)
			INNER JOIN {$wpdb->posts} rp
				ON rp.ID = pm_rel.post_id AND rp.post_type = 'tour-rates' AND rp.post_status = 'publish'
			WHERE p.post_type = 'tours-and-activities' AND p.post_status = 'publish'
			ORDER BY p.ID ASC
		" );
		foreach ( (array) $en_tours as $tid ) {
			$tid = (int) $tid;
			$prev = self::promote_tour_stages( $tid, 'dry-run', false );
			$title = html_entity_decode( (string) get_the_title( $tid ), ENT_QUOTES, 'UTF-8' );
			if ( is_wp_error( $prev ) ) {
				$code = $prev->get_error_code();
				if ( $code === 'less_than_two_stages' || $code === 'no_overnight_items' ) { continue; }
				$enqueue( 'tours-and-activities', $tid, 'tour_stay_blocker_' . $code, trim( $title . ' itinerary overnight hotels destination schedule' ), array( 'blocker_code' => $code ) );
			} elseif ( ! empty( $prev['blockers'] ) ) {
				$flat = array();
				array_walk_recursive( $prev['blockers'], static function ( $v ) use ( &$flat ) { if ( is_string( $v ) && $v !== '' ) { $flat[ $v ] = $v; } } );
				unset( $flat['less_than_two_stages'], $flat['no_overnight_items'] );
				if ( ! empty( $flat ) ) {
					$enqueue( 'tours-and-activities', $tid, 'tour_stay_missing_transport_or_stage', trim( $title . ' itinerary overnight hotels transport schedule' ), array( 'blockers' => array_values( $flat ) ) );
				}
			}
		}

		// 5. Auto-close orchestrator-owned pending tasks whose condition is no longer active
		foreach ( $queue as $key => &$item ) {
			if ( ! is_array( $item ) ) { continue; }
			if ( ( $item['source'] ?? '' ) === 'mad4b-scp-tour-stay-orchestrator'
				&& ( $item['status'] ?? '' ) === 'pending_web_research'
				&& ! isset( $active_keys[ $key ] ) ) {
				$item['status'] = 'auto_closed';
				$item['closed_at'] = $now;
				$auto_closed++;
			}
		}
		unset( $item );

		$added_total = array_sum( $added );
		if ( $apply && ( $added_total > 0 || $auto_closed > 0 ) ) {
			update_option( $opt_name, $queue, false );
		}
		return array(
			'contract' => self::CONTRACT,
			'applied' => $apply,
			'queue_option' => $opt_name,
			'count_before' => $before,
			'added_total' => $added_total,
			'added_by_reason' => $added,
			'skipped_existing' => $skipped,
			'auto_closed' => $auto_closed,
			'count_after' => $apply ? count( $queue ) : $before,
		);
	}

	public static function run_autonomous_cycle( bool $auto_heal = false, int $candidate_limit = 100 ): array {
		$wpml = self::check_wpml_integrity();
		$comm = self::check_commercial_readiness();
		$rels = self::reconcile_property_relations( $auto_heal );
		$disc = self::discover_multi_stage_candidates( $candidate_limit );
		$promoted = array();
		if ( $auto_heal && ! empty( $disc['multi_stage_ready'] ) ) {
			foreach ( $disc['multi_stage_ready'] as $c ) {
				$tid = (int) ( $c['tour_id'] ?? 0 );
				if ( $tid <= 0 ) { continue; }
				$res = self::promote_tour_stages( $tid, 'apply', true );
				$promoted[] = array( 'tour_id' => $tid, 'tour_title' => $c['tour_title'] ?? '', 'applied' => ! is_wp_error( $res ) && ! empty( $res['applied'] ), 'result' => is_wp_error( $res ) ? $res->get_error_message() : $res );
			}
		}
		$ok = ! empty( $wpml['ok'] ) && ! empty( $comm['ok'] ) && ( (int) ( $rels['summary']['needs_attention'] ?? 0 ) === 0 );
		$research_sync = self::sync_research_trigger_queue( $auto_heal );
		return array( 'contract' => self::CONTRACT, 'executed_at' => gmdate( 'c' ), 'auto_heal' => $auto_heal, 'overall_ok' => $ok, 'wpml_integrity' => $wpml, 'commercial' => $comm, 'property_drift' => $rels, 'discovery' => $disc, 'auto_promoted' => $promoted, 'research_queue_sync' => $research_sync );
	}
}

MAD4B_SCP_Tour_Stay_Orchestrator::boot();
