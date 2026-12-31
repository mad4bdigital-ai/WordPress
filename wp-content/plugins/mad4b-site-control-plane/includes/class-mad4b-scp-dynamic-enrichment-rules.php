<?php
/**
 * Dynamic Enrichment Rules & Admin Coverage for MAD4B Site Control Plane.
 *
 * Allows administrators to dynamically add, edit, toggle, delete, scan, and stage
 * evidence-backed enrichment rules across ANY registered post type and ANY taxonomy,
 * routing missing-data gaps into wp_mad4b_research_groups / wp_mad4b_research_records
 * without fabricating supplier costs, FX rates, markups, or unverified package_levels.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class MAD4B_SCP_Dynamic_Enrichment_Rules {

	const OPTION_KEY = 'mad4b_scp_dynamic_enrichment_rules_v1';
	const MENU_SLUG  = 'mad4b-scp-dynamic-enrichment';
	const PARENT_SLUG = 'mad4b-control-plane';
	const NONCE_ACTION = 'mad4b_scp_dyn_enrich_action';

	public static function register() {
		MAD4B_SCP_Admin_Route_Registry::register( 'mad4b-scp-dynamic-enrichment', 'manage_options' );
		MAD4B_SCP_Admin_Route_Registry::schedule_submenu( array( __CLASS__, 'register_menu' ), 60 );
		add_action( 'admin_post_mad4b_scp_dyn_enrich_save', array( __CLASS__, 'handle_save' ) );
		add_action( 'admin_post_mad4b_scp_dyn_enrich_delete', array( __CLASS__, 'handle_delete' ) );
		add_action( 'admin_post_mad4b_scp_dyn_enrich_toggle', array( __CLASS__, 'handle_toggle' ) );
		add_action( 'admin_post_mad4b_scp_dyn_enrich_stage', array( __CLASS__, 'handle_stage' ) );
		add_action( 'admin_post_mad4b_scp_dyn_enrich_set_ai_route', array( __CLASS__, 'handle_set_ai_route' ) );
		add_action( 'wp_abilities_api_init', array( __CLASS__, 'register_abilities' ) );
	}

	public static function register_menu() {
		add_submenu_page(
			self::PARENT_SLUG,
			__( 'Dynamic Enrichment Rules', 'mad4b-scp' ),
			__( 'Dynamic Enrichment', 'mad4b-scp' ),
			'manage_options',
			'mad4b-scp-dynamic-enrichment',
			array( __CLASS__, 'render_page' )
		);
	}

	public static function site_uuid() {
		$uuid = get_option( 'mad4b_scp_site_uuid', '' );
		if ( ! is_string( $uuid ) || ! preg_match( '/^[a-zA-Z0-9-]{16,64}$/', $uuid ) ) {
			global $wpdb;
			$existing = $wpdb->get_var( "SELECT site_uuid FROM {$wpdb->prefix}mad4b_research_groups WHERE site_uuid <> '' ORDER BY id DESC LIMIT 1" );
			if ( is_string( $existing ) && preg_match( '/^[a-zA-Z0-9-]{16,64}$/', $existing ) ) {
				$uuid = $existing;
			} else {
				$host = preg_replace( '/[^a-zA-Z0-9-]/', '-', (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
				$uuid = substr( strtolower( trim( $host, '-' ) ) . '-' . substr( md5( home_url() ), 0, 12 ), 0, 64 );
				if ( strlen( $uuid ) < 16 ) {
					$uuid = str_pad( $uuid, 16, '0' );
				}
			}
		}
		return $uuid;
	}

	public static function default_rules() {
		return array(
			'nile-cruise-missing-package' => array(
				'id'               => 'nile-cruise-missing-package',
				'label'            => 'Nile Cruise vessels missing package_levels',
				'post_type'        => 'properties',
				'post_status'      => 'publish',
				'scope_taxonomy'   => 'property-types',
				'scope_term'       => 'nile-cruise',
				'exclude_taxonomy' => '',
				'exclude_term'     => '',
				'check_mode'       => 'missing_taxonomy',
				'target_taxonomy'  => 'package_levels',
				'target_meta'      => '',
				'enrichment_kind'  => 'evidence_only',
				'provider_hint'    => 'native_wp_source',
				'enabled'          => 1,
				'notes'            => 'Stages missing package_levels gaps into Research Groups for evidence-backed review. Never auto-assigns unverified commercial tiers.',
			),
			'nile-cruise-missing-stars' => array(
				'id'               => 'nile-cruise-missing-stars',
				'label'            => 'Nile Cruise vessels missing stars classification',
				'post_type'        => 'properties',
				'post_status'      => 'publish',
				'scope_taxonomy'   => 'property-types',
				'scope_term'       => 'nile-cruise',
				'exclude_taxonomy' => '',
				'exclude_term'     => '',
				'check_mode'       => 'missing_taxonomy',
				'target_taxonomy'  => 'stars',
				'target_meta'      => '',
				'enrichment_kind'  => 'specs_evidence',
				'provider_hint'    => 'firecrawl',
				'enabled'          => 1,
				'notes'            => 'Identifies published Nile Cruise properties missing star-rating taxonomy terms.',
			),
			'dahabiya-missing-stars' => array(
				'id'               => 'dahabiya-missing-stars',
				'label'            => 'Dahabiya vessels missing stars classification',
				'post_type'        => 'properties',
				'post_status'      => 'publish',
				'scope_taxonomy'   => 'property-types',
				'scope_term'       => 'dahabiya-nile-cruise',
				'exclude_taxonomy' => '',
				'exclude_term'     => '',
				'check_mode'       => 'missing_taxonomy',
				'target_taxonomy'  => 'stars',
				'target_meta'      => '',
				'enrichment_kind'  => 'specs_evidence',
				'provider_hint'    => 'firecrawl',
				'enabled'          => 1,
				'notes'            => 'Covers Dahabiya properties separately from standard Nile Cruise packages.',
			),
			'tour-rates-missing-properties' => array(
				'id'               => 'tour-rates-missing-properties',
				'label'            => 'Nile Cruise tour rates missing linked properties',
				'post_type'        => 'tour-rates',
				'post_status'      => 'publish',
				'scope_taxonomy'   => '',
				'scope_term'       => '',
				'exclude_taxonomy' => '',
				'exclude_term'     => '',
				'check_mode'       => 'missing_meta',
				'target_taxonomy'  => '',
				'target_meta'      => 'properties',
				'enrichment_kind'  => 'evidence_only',
				'provider_hint'    => 'native_wp_source',
				'enabled'          => 1,
				'notes'            => 'Detects published tour-rate posts with empty linked properties meta.',
			),
		);
	}

	public static function get_rules() {
		$stored = get_option( self::OPTION_KEY, null );
		if ( ! is_array( $stored ) || empty( $stored ) ) {
			$defaults = self::default_rules();
			update_option( self::OPTION_KEY, $defaults, false );
			return $defaults;
		}
		$out = array();
		foreach ( $stored as $key => $rule ) {
			if ( is_array( $rule ) ) {
				$norm = self::normalize_rule( $rule );
				if ( $norm['id'] !== '' ) {
					$out[ $norm['id'] ] = $norm;
				}
			}
		}
		return $out;
	}

	public static function find_rule( $rule_id ) {
		$rule_id = self::sanitize_rule_id( $rule_id );
		$rules   = self::get_rules();
		return isset( $rules[ $rule_id ] ) ? $rules[ $rule_id ] : null;
	}

	public static function sanitize_rule_id( $raw ) {
		$id = strtolower( preg_replace( '/[^a-zA-Z0-9._-]+/', '-', (string) $raw ) );
		$id = trim( $id, '-._' );
		return substr( $id, 0, 64 );
	}

	public static function normalize_rule( array $input ) {
		$id = self::sanitize_rule_id( isset( $input['id'] ) ? $input['id'] : ( isset( $input['label'] ) ? $input['label'] : '' ) );
		$check_mode = isset( $input['check_mode'] ) ? sanitize_key( $input['check_mode'] ) : 'missing_taxonomy';
		if ( ! in_array( $check_mode, array( 'missing_taxonomy', 'missing_meta' ), true ) ) {
			$check_mode = 'missing_taxonomy';
		}
		$provider = isset( $input['provider_hint'] ) ? sanitize_key( $input['provider_hint'] ) : 'native_wp_source';
		if ( ! in_array( $provider, array( 'native_wp_source', 'firecrawl', 'serph_api', 'manual_research' ), true ) ) {
			$provider = 'native_wp_source';
		}
		$kind = isset( $input['enrichment_kind'] ) ? sanitize_key( $input['enrichment_kind'] ) : 'evidence_only';
		if ( ! in_array( $kind, array( 'evidence_only', 'specs_evidence' ), true ) ) {
			$kind = 'evidence_only';
		}
		$ai_provider = isset( $input['ai_provider'] ) ? sanitize_key( $input['ai_provider'] ) : 'inherit';
		if ( ! in_array( $ai_provider, array( 'inherit', 'mcp_chat_session', 'wp_core', 'google_dedicated', 'openrouter', 'custom', 'local_ollama' ), true ) ) {
			$ai_provider = 'inherit';
		}
		return array(
			'id'               => $id,
			'label'            => sanitize_text_field( isset( $input['label'] ) ? $input['label'] : $id ),
			'post_type'        => sanitize_key( isset( $input['post_type'] ) ? $input['post_type'] : 'post' ),
			'post_status'      => sanitize_key( isset( $input['post_status'] ) ? $input['post_status'] : 'publish' ),
			'scope_taxonomy'   => sanitize_key( isset( $input['scope_taxonomy'] ) ? $input['scope_taxonomy'] : '' ),
			'scope_term'       => sanitize_title( isset( $input['scope_term'] ) ? $input['scope_term'] : '' ),
			'exclude_taxonomy' => sanitize_key( isset( $input['exclude_taxonomy'] ) ? $input['exclude_taxonomy'] : '' ),
			'exclude_term'     => sanitize_title( isset( $input['exclude_term'] ) ? $input['exclude_term'] : '' ),
			'check_mode'       => $check_mode,
			'target_taxonomy'  => sanitize_key( isset( $input['target_taxonomy'] ) ? $input['target_taxonomy'] : '' ),
			'target_meta'      => sanitize_key( isset( $input['target_meta'] ) ? $input['target_meta'] : '' ),
			'enrichment_kind'  => $kind,
			'provider_hint'    => $provider,
			'ai_provider'      => $ai_provider,
			'enabled'          => ! empty( $input['enabled'] ) ? 1 : 0,
			'notes'            => sanitize_textarea_field( isset( $input['notes'] ) ? $input['notes'] : '' ),
			'updated_at'       => gmdate( 'c' ),
		);
	}

	public static function upsert_rule( array $input ) {
		$norm = self::normalize_rule( $input );
		if ( $norm['id'] === '' ) {
			return new WP_Error( 'invalid_rule_id', 'Rule ID is required.' );
		}
		if ( ! post_type_exists( $norm['post_type'] ) ) {
			return new WP_Error( 'invalid_post_type', 'Post type is not registered: ' . $norm['post_type'] );
		}
		if ( $norm['check_mode'] === 'missing_taxonomy' && ( $norm['target_taxonomy'] === '' || ! taxonomy_exists( $norm['target_taxonomy'] ) ) ) {
			return new WP_Error( 'invalid_target_taxonomy', 'Target taxonomy is not registered: ' . $norm['target_taxonomy'] );
		}
		if ( $norm['check_mode'] === 'missing_meta' && $norm['target_meta'] === '' ) {
			return new WP_Error( 'invalid_target_meta', 'Target meta key is required for missing_meta mode.' );
		}
		$rules = self::get_rules();
		$rules[ $norm['id'] ] = $norm;
		update_option( self::OPTION_KEY, $rules, false );
		return $norm;
	}

	public static function delete_rule( $rule_id ) {
		$rule_id = self::sanitize_rule_id( $rule_id );
		$rules   = self::get_rules();
		if ( ! isset( $rules[ $rule_id ] ) ) {
			return false;
		}
		unset( $rules[ $rule_id ] );
		update_option( self::OPTION_KEY, $rules, false );
		return true;
	}

	public static function scan_rule( $rule_or_id, $limit = 500 ) {
		$rule = is_array( $rule_or_id ) ? self::normalize_rule( $rule_or_id ) : self::find_rule( $rule_or_id );
		if ( ! $rule ) {
			return new WP_Error( 'rule_not_found', 'Dynamic enrichment rule not found.' );
		}
		if ( ! post_type_exists( $rule['post_type'] ) ) {
			return new WP_Error( 'invalid_post_type', 'Post type is not registered: ' . $rule['post_type'] );
		}

		$tax_query = array();
		if ( $rule['scope_taxonomy'] !== '' && $rule['scope_term'] !== '' && taxonomy_exists( $rule['scope_taxonomy'] ) ) {
			$tax_query[] = array(
				'taxonomy' => $rule['scope_taxonomy'],
				'field'    => 'slug',
				'terms'    => array( $rule['scope_term'] ),
			);
		}
		if ( $rule['exclude_taxonomy'] !== '' && $rule['exclude_term'] !== '' && taxonomy_exists( $rule['exclude_taxonomy'] ) ) {
			$tax_query[] = array(
				'taxonomy' => $rule['exclude_taxonomy'],
				'field'    => 'slug',
				'terms'    => array( $rule['exclude_term'] ),
				'operator' => 'NOT IN',
			);
		}

		$base_args = array(
			'post_type'      => $rule['post_type'],
			'post_status'    => $rule['post_status'] ? $rule['post_status'] : 'publish',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'no_found_rows'  => true,
			'suppress_filters' => true,
		);
		if ( ! empty( $tax_query ) ) {
			$base_args['tax_query'] = $tax_query;
		}
		$scope_ids = get_posts( $base_args );
		$total_scope = count( $scope_ids );

		$gap_ids = array();
		foreach ( $scope_ids as $pid ) {
			$pid = (int) $pid;
			if ( $rule['check_mode'] === 'missing_taxonomy' ) {
				if ( $rule['target_taxonomy'] === '' || ! taxonomy_exists( $rule['target_taxonomy'] ) ) {
					continue;
				}
				$terms = wp_get_object_terms( $pid, $rule['target_taxonomy'], array( 'fields' => 'ids' ) );
				if ( is_wp_error( $terms ) || empty( $terms ) ) {
					$gap_ids[] = $pid;
				}
			} else {
				$val = get_post_meta( $pid, $rule['target_meta'], true );
				if ( $val === '' || $val === null || $val === false || ( is_array( $val ) && empty( $val ) ) ) {
					$gap_ids[] = $pid;
				}
			}
		}

		$total_gaps = count( $gap_ids );
		if ( $limit > 0 && $total_gaps > $limit ) {
			$sample_ids = array_slice( $gap_ids, 0, $limit );
		} else {
			$sample_ids = $gap_ids;
		}

		return array(
			'rule_id'      => $rule['id'],
			'total_scope'  => $total_scope,
			'total_gaps'   => $total_gaps,
			'gap_ids'      => $sample_ids,
			'staged_count' => self::count_staged_for_rule( $rule['id'] ),
		);
	}

	public static function count_staged_for_rule( $rule_id ) {
		global $wpdb;
		$rule_id = self::sanitize_rule_id( $rule_id );
		$site_uuid = self::site_uuid();
		$prefix = 'dyn_enrich:' . $rule_id . ':%';
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->prefix}mad4b_research_groups WHERE site_uuid = %s AND task_key LIKE %s",
				$site_uuid,
				$prefix
			)
		);
	}

	public static function stage_rule_gaps( $rule_or_id, array $only_post_ids = array(), $max_items = 50 ) {
		global $wpdb;
		$rule = is_array( $rule_or_id ) ? self::normalize_rule( $rule_or_id ) : self::find_rule( $rule_or_id );
		if ( ! $rule ) {
			return new WP_Error( 'rule_not_found', 'Dynamic enrichment rule not found.' );
		}

		$scan = self::scan_rule( $rule, 0 );
		if ( is_wp_error( $scan ) ) {
			return $scan;
		}

		$target_ids = $scan['gap_ids'];
		if ( ! empty( $only_post_ids ) ) {
			$allow = array_map( 'intval', $only_post_ids );
			$target_ids = array_values( array_intersect( $target_ids, $allow ) );
		}
		if ( $max_items > 0 && count( $target_ids ) > $max_items ) {
			$target_ids = array_slice( $target_ids, 0, $max_items );
		}

		$groups_table  = $wpdb->prefix . 'mad4b_research_groups';
		$records_table = $wpdb->prefix . 'mad4b_research_records';
		$site_uuid     = self::site_uuid();
		$user_id       = (int) get_current_user_id();
		$now           = gmdate( 'Y-m-d H:i:s' );

		$created = 0;
		$reused  = 0;
		$items   = array();

		foreach ( $target_ids as $pid ) {
			$pid = (int) $pid;
			$post = get_post( $pid );
			if ( ! $post ) {
				continue;
			}
			$task_key = substr( 'dyn_enrich:' . $rule['id'] . ':' . $pid, 0, 128 );
			$group_id = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT id FROM {$groups_table} WHERE site_uuid = %s AND task_key = %s LIMIT 1",
					$site_uuid,
					$task_key
				)
			);

			$locale = function_exists( 'pll_get_post_language' ) ? (string) pll_get_post_language( $pid, 'slug' ) : '';
			if ( $locale === '' ) {
				$locale = substr( (string) get_locale(), 0, 12 );
			}

			if ( $group_id > 0 ) {
				$reused++;
				$items[] = array( 'post_id' => $pid, 'title' => $post->post_title, 'group_id' => $group_id, 'status' => 'reused' );
				continue;
			}

			$group_uid = 'grp_' . substr( md5( $site_uuid . '|' . $task_key ), 0, 24 );
			$inserted = $wpdb->insert(
				$groups_table,
				array(
					'group_uid'     => $group_uid,
					'task_key'      => $task_key,
					'site_uuid'     => $site_uuid,
					'source_locale' => substr( $locale, 0, 12 ),
					'created_by'    => $user_id,
					'created_at'    => $now,
				),
				array( '%s', '%s', '%s', '%s', '%d', '%s' )
			);

			if ( ! $inserted ) {
				continue;
			}
			$group_id = (int) $wpdb->insert_id;

			$permalink = (string) get_permalink( $pid );
			$payload   = array(
				'rule_id'         => $rule['id'],
				'rule_label'      => $rule['label'],
				'post_id'         => $pid,
				'post_title'      => $post->post_title,
				'post_type'       => $post->post_type,
				'check_mode'      => $rule['check_mode'],
				'target_taxonomy' => $rule['target_taxonomy'],
				'target_meta'     => $rule['target_meta'],
				'enrichment_kind' => $rule['enrichment_kind'],
				'provider_hint'   => $rule['provider_hint'],
				'guardrail'       => 'evidence_only_no_fabricated_pricing_or_tiers',
				'staged_at'       => gmdate( 'c' ),
			);
			$json = wp_json_encode( $payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
			$record_uid = 'rec_' . substr( md5( $group_uid . '|native_wp_source' ), 0, 24 );

			$wpdb->insert(
				$records_table,
				array(
					'group_id'      => $group_id,
					'record_uid'    => $record_uid,
					'provider_id'   => 'native_wp_source',
					'locale'        => substr( $locale, 0, 12 ),
					'source_url'    => substr( $permalink, 0, 2048 ),
					'source_sha256' => hash( 'sha256', (string) $json ),
					'data_json'     => (string) $json,
					'captured_at'   => $now,
				),
				array( '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
			);

			$created++;
			$items[] = array( 'post_id' => $pid, 'title' => $post->post_title, 'group_id' => $group_id, 'status' => 'created' );
		}

		return array(
			'rule_id' => $rule['id'],
			'created' => $created,
			'reused'  => $reused,
			'total'   => $created + $reused,
			'items'   => $items,
		);
	}

	private static function verify_admin_request() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'mad4b-scp' ) );
		}
		check_admin_referer( self::NONCE_ACTION );
	}

	private static function redirect_with_notice( $code, $msg = '' ) {
		$url = add_query_arg(
			array(
				'page'   => self::MENU_SLUG,
				'notice' => sanitize_key( $code ),
				'detail' => rawurlencode( substr( (string) $msg, 0, 180 ) ),
			),
			admin_url( 'admin.php' )
		);
		wp_safe_redirect( $url );
		exit;
	}

	public static function handle_save() {
		self::verify_admin_request();
		$res = self::upsert_rule(
			array(
				'id'               => isset( $_POST['rule_id'] ) ? wp_unslash( $_POST['rule_id'] ) : '',
				'label'            => isset( $_POST['label'] ) ? wp_unslash( $_POST['label'] ) : '',
				'post_type'        => isset( $_POST['post_type'] ) ? wp_unslash( $_POST['post_type'] ) : '',
				'post_status'      => isset( $_POST['post_status'] ) ? wp_unslash( $_POST['post_status'] ) : 'publish',
				'scope_taxonomy'   => isset( $_POST['scope_taxonomy'] ) ? wp_unslash( $_POST['scope_taxonomy'] ) : '',
				'scope_term'       => isset( $_POST['scope_term'] ) ? wp_unslash( $_POST['scope_term'] ) : '',
				'exclude_taxonomy' => isset( $_POST['exclude_taxonomy'] ) ? wp_unslash( $_POST['exclude_taxonomy'] ) : '',
				'exclude_term'     => isset( $_POST['exclude_term'] ) ? wp_unslash( $_POST['exclude_term'] ) : '',
				'check_mode'       => isset( $_POST['check_mode'] ) ? wp_unslash( $_POST['check_mode'] ) : 'missing_taxonomy',
				'target_taxonomy'  => isset( $_POST['target_taxonomy'] ) ? wp_unslash( $_POST['target_taxonomy'] ) : '',
				'target_meta'      => isset( $_POST['target_meta'] ) ? wp_unslash( $_POST['target_meta'] ) : '',
				'enrichment_kind'  => isset( $_POST['enrichment_kind'] ) ? wp_unslash( $_POST['enrichment_kind'] ) : 'evidence_only',
				'provider_hint'    => isset( $_POST['provider_hint'] ) ? wp_unslash( $_POST['provider_hint'] ) : 'native_wp_source',
				'ai_provider'      => isset( $_POST['ai_provider'] ) ? wp_unslash( $_POST['ai_provider'] ) : 'inherit',
				'enabled'          => ! empty( $_POST['enabled'] ) ? 1 : 0,
				'notes'            => isset( $_POST['notes'] ) ? wp_unslash( $_POST['notes'] ) : '',
			)
		);
		if ( is_wp_error( $res ) ) {
			self::redirect_with_notice( 'error', $res->get_error_message() );
		}
		self::redirect_with_notice( 'saved', $res['id'] );
	}

	public static function handle_delete() {
		self::verify_admin_request();
		$rule_id = isset( $_POST['rule_id'] ) ? wp_unslash( $_POST['rule_id'] ) : '';
		self::delete_rule( $rule_id );
		self::redirect_with_notice( 'deleted', $rule_id );
	}

	public static function handle_toggle() {
		self::verify_admin_request();
		$rule_id = isset( $_POST['rule_id'] ) ? wp_unslash( $_POST['rule_id'] ) : '';
		$rule    = self::find_rule( $rule_id );
		if ( ! $rule ) {
			self::redirect_with_notice( 'error', 'Rule not found.' );
		}
		$rule['enabled'] = empty( $rule['enabled'] ) ? 1 : 0;
		self::upsert_rule( $rule );
		self::redirect_with_notice( 'toggled', $rule['id'] );
	}

	public static function handle_stage() {
		self::verify_admin_request();
		$rule_id = isset( $_POST['rule_id'] ) ? wp_unslash( $_POST['rule_id'] ) : '';
		$limit   = isset( $_POST['max_items'] ) ? max( 1, min( 200, (int) $_POST['max_items'] ) ) : 50;
		$res     = self::stage_rule_gaps( $rule_id, array(), $limit );
		if ( is_wp_error( $res ) ) {
			self::redirect_with_notice( 'error', $res->get_error_message() );
		}
		self::redirect_with_notice( 'staged', 'created=' . $res['created'] . ', reused=' . $res['reused'] );
	}

	public static function suite_nav_groups() {
		$enrichment_url = add_query_arg( 'page', self::MENU_SLUG, admin_url( 'admin.php' ) );
		return array(
			'enrichment' => array(
				'label' => __( 'Enrichment & Quality', 'mad4b-scp' ),
				'items' => array(
					'rules'                            => array( 'label' => __( 'Rules & Queue', 'mad4b-scp' ), 'url' => add_query_arg( 'tab', 'rules', $enrichment_url ) ),
					'gate-policies'                    => array( 'label' => __( 'Gate Policies', 'mad4b-scp' ), 'url' => add_query_arg( 'tab', 'gate-policies', $enrichment_url ) ),
					'quality-tracks'                   => array( 'label' => __( 'Quality Tracks', 'mad4b-scp' ), 'url' => add_query_arg( 'tab', 'quality-tracks', $enrichment_url ) ),
					'field-aliases'                    => array( 'label' => __( 'Field Aliases', 'mad4b-scp' ), 'url' => add_query_arg( 'tab', 'field-aliases', $enrichment_url ) ),
					'mad4b-content-completeness'       => array( 'label' => __( 'Completeness & SEO', 'mad4b-scp' ), 'url' => admin_url( 'admin.php?page=mad4b-content-completeness' ) ),
					'mad4b-content-readiness-alerts'   => array( 'label' => __( 'Readiness Alerts', 'mad4b-scp' ), 'url' => admin_url( 'admin.php?page=mad4b-content-readiness-alerts' ) ),
					'mad4b-content-readiness-workflow' => array( 'label' => __( 'Follow-up & Notifications', 'mad4b-scp' ), 'url' => admin_url( 'admin.php?page=mad4b-content-readiness-workflow' ) ),
					'mad4b-frontend-impact-priority'   => array( 'label' => __( 'Impact Priority', 'mad4b-scp' ), 'url' => admin_url( 'admin.php?page=mad4b-frontend-impact-priority' ) ),
				),
			),
			'seo' => array(
				'label' => __( 'SEO & Search', 'mad4b-scp' ),
				'items' => array(
					'mad4b-search-intelligence'   => array( 'label' => __( 'Search Intelligence', 'mad4b-scp' ), 'url' => admin_url( 'admin.php?page=mad4b-search-intelligence' ) ),
					'mad4b-native-search-console' => array( 'label' => __( 'Search Console', 'mad4b-scp' ), 'url' => admin_url( 'admin.php?page=mad4b-native-search-console' ) ),
					'mad4b-dfsb-environments'     => array( 'label' => __( 'Dynamic SEO Envs', 'mad4b-scp' ), 'url' => admin_url( 'admin.php?page=mad4b-dfsb-environments' ) ),
					'mad4b-market-profiles'       => array( 'label' => __( 'Market Profiles', 'mad4b-scp' ), 'url' => admin_url( 'admin.php?page=mad4b-market-profiles' ) ),
					'mad4b-season-calendar'       => array( 'label' => __( 'Season Calendar', 'mad4b-scp' ), 'url' => admin_url( 'admin.php?page=mad4b-season-calendar' ) ),
					'mad4b-seo-opportunities'     => array( 'label' => __( 'SEO Opportunities', 'mad4b-scp' ), 'url' => admin_url( 'admin.php?page=mad4b-seo-opportunities' ) ),
					'mad4b-company-market-portfolio' => array( 'label' => __( 'Market Portfolio', 'mad4b-scp' ), 'url' => admin_url( 'admin.php?page=mad4b-company-market-portfolio' ) ),
				),
			),
			'research' => array(
				'label' => __( 'Research & AI', 'mad4b-scp' ),
				'items' => array(
					'mad4b-source-hub'             => array( 'label' => __( 'Source Hub', 'mad4b-scp' ), 'url' => admin_url( 'admin.php?page=mad4b-source-hub' ) ),
					'mad4b-firecrawl-provider'     => array( 'label' => __( 'Research Providers', 'mad4b-scp' ), 'url' => admin_url( 'admin.php?page=mad4b-firecrawl-provider' ) ),
					'mad4b-firecrawl-crawl-pages'  => array( 'label' => __( 'Crawl Pages', 'mad4b-scp' ), 'url' => admin_url( 'admin.php?page=mad4b-firecrawl-crawl-pages' ) ),
					'mad4b-growth-providers'       => array( 'label' => __( 'Growth Providers', 'mad4b-scp' ), 'url' => admin_url( 'admin.php?page=mad4b-growth-providers' ) ),
					'mad4b-ai-knowledge-workspace' => array( 'label' => __( 'AI & Knowledge', 'mad4b-scp' ), 'url' => admin_url( 'admin.php?page=mad4b-ai-knowledge-workspace' ) ),
				),
			),
		);
	}

	public static function render_suite_nav( $active = 'rules' ) {
		$groups = self::suite_nav_groups();
		echo '<div class="mad4b-suite-nav" role="navigation" aria-label="' . esc_attr__( 'Control Plane suite sections', 'mad4b-scp' ) . '" style="margin:12px 0 16px;padding:8px 10px;background:#fff;border:1px solid #c3c4c7;border-radius:4px;display:flex;flex-direction:column;gap:6px;">';
		foreach ( $groups as $group_key => $group ) {
			$group_active = isset( $group['items'][ $active ] );
			echo '<div class="mad4b-suite-nav-group" data-group="' . esc_attr( $group_key ) . '" style="display:flex;flex-wrap:wrap;align-items:center;gap:4px;">';
			echo '<span style="font-size:11px;font-weight:600;text-transform:uppercase;letter-spacing:.04em;color:' . ( $group_active ? '#1d2327' : '#646970' ) . ';min-width:142px;">' . esc_html( $group['label'] ) . '</span>';
			foreach ( $group['items'] as $key => $item ) {
				$is_active = ( $active === $key );
				$style     = $is_active
					? 'padding:3px 8px;border-radius:3px;font-size:12px;font-weight:600;text-decoration:none;background:#2271b1;color:#fff;'
					: 'padding:3px 8px;border-radius:3px;font-size:12px;text-decoration:none;background:#f6f7f7;color:#2c3338;border:1px solid #dcdcde;';
				$current   = $is_active ? ' aria-current="page"' : '';
				echo '<a class="mad4b-suite-link' . ( $is_active ? ' nav-tab-active' : '' ) . '"' . $current . ' style="' . esc_attr( $style ) . '" href="' . esc_url( $item['url'] ) . '">' . esc_html( $item['label'] ) . '</a>';
			}
			echo '</div>';
		}
		echo '</div>';
	}

	public static function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$rules      = self::get_rules();
		$post_types = get_post_types( array(), 'objects' );
		$taxonomies = get_taxonomies( array(), 'objects' );
		$edit_id    = isset( $_GET['edit'] ) ? self::sanitize_rule_id( wp_unslash( $_GET['edit'] ) ) : '';
		$editing    = $edit_id && isset( $rules[ $edit_id ] ) ? $rules[ $edit_id ] : array();
		$notice     = isset( $_GET['notice'] ) ? sanitize_key( wp_unslash( $_GET['notice'] ) ) : '';
		$detail     = isset( $_GET['detail'] ) ? sanitize_text_field( wp_unslash( $_GET['detail'] ) ) : '';
		$allowed_tabs = array( 'rules', 'gate-policies', 'quality-tracks', 'field-aliases' );
		$req_tab      = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'rules';
		$active_tab   = in_array( $req_tab, $allowed_tabs, true ) ? $req_tab : 'rules';
		$base_url   = add_query_arg( 'page', self::MENU_SLUG, admin_url( 'admin.php' ) );
		?>
		<div class="wrap">
			<h1><?php echo esc_html__( 'Dynamic Enrichment', 'mad4b-scp' ); ?></h1>
			<?php self::render_suite_nav( $active_tab ); ?>
			<?php if ( $notice ) : ?>
				<div class="notice notice-<?php echo $notice === 'error' ? 'error' : 'success'; ?> is-dismissible">
					<p><?php echo esc_html( strtoupper( $notice ) . ( $detail ? ': ' . $detail : '' ) ); ?></p>
				</div>
			<?php endif; ?>
			<?php
			if ( in_array( $active_tab, array( 'gate-policies', 'quality-tracks', 'field-aliases' ), true ) ) {
				if ( class_exists( 'MAD4B_SCP_Dynamic_Enrichment_Gate_Policies' ) ) {
					MAD4B_SCP_Dynamic_Enrichment_Gate_Policies::render_admin_tab( self::MENU_SLUG, $active_tab );
				} else {
					echo '<div class="notice notice-error inline"><p>Gate Policies module not loaded.</p></div>';
				}
				echo '</div>';
				return;
			}
			?>
			<div class="notice notice-warning inline">
				<p><strong><?php echo esc_html__( 'Commercial Guardrail:', 'mad4b-scp' ); ?></strong>
				<?php echo esc_html__( 'Rules stage missing-data gaps as evidence-only records inside wp_mad4b_research_groups / wp_mad4b_research_records. Supplier costs, FX rates, markups, and unverified package_levels are never fabricated or auto-assigned.', 'mad4b-scp' ); ?></p>
			</div>

			<?php self::render_ai_connector_panel(); ?>
			<table class="widefat striped" style="margin-top:16px;">
				<thead>
					<tr>
						<th>ID / Label</th>
						<th>Post Type & Scope</th>
						<th>Check / Target</th>
						<th>Provider</th>
						<th>Coverage (Scope / Gaps / Staged)</th>
						<th>Status</th>
						<th>Actions</th>
					</tr>
				</thead>
				<tbody>
				<?php foreach ( $rules as $rule ) :
					$scan = self::scan_rule( $rule, 10 );
					$scope_n  = is_wp_error( $scan ) ? 0 : (int) $scan['total_scope'];
					$gaps_n   = is_wp_error( $scan ) ? 0 : (int) $scan['total_gaps'];
					$staged_n = is_wp_error( $scan ) ? 0 : (int) $scan['staged_count'];
					?>
					<tr>
						<td><strong><?php echo esc_html( $rule['id'] ); ?></strong><br><small><?php echo esc_html( $rule['label'] ); ?></small></td>
						<td><?php echo esc_html( $rule['post_type'] ); ?><?php if ( $rule['scope_taxonomy'] ) echo '<br><small>' . esc_html( $rule['scope_taxonomy'] . '=' . $rule['scope_term'] ) . '</small>'; ?></td>
						<td><?php echo esc_html( $rule['check_mode'] ); ?><br><code><?php echo esc_html( $rule['check_mode'] === 'missing_taxonomy' ? $rule['target_taxonomy'] : $rule['target_meta'] ); ?></code></td>
						<td><?php echo esc_html( $rule['provider_hint'] ); ?><br><small>AI: <?php echo esc_html( self::effective_ai_provider( $rule ) ); ?></small></td>
						<td><?php echo esc_html( $scope_n . ' / ' . $gaps_n . ' / ' . $staged_n ); ?></td>
						<td><?php echo $rule['enabled'] ? 'Enabled' : 'Paused'; ?></td>
						<td>
							<a class="button button-small" href="<?php echo esc_url( add_query_arg( array( 'page' => self::MENU_SLUG, 'edit' => $rule['id'] ), admin_url( 'admin.php' ) ) ); ?>">Edit</a>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline;">
								<?php wp_nonce_field( self::NONCE_ACTION ); ?>
								<input type="hidden" name="action" value="mad4b_scp_dyn_enrich_toggle">
								<input type="hidden" name="rule_id" value="<?php echo esc_attr( $rule['id'] ); ?>">
								<button class="button button-small" type="submit"><?php echo $rule['enabled'] ? 'Pause' : 'Enable'; ?></button>
							</form>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline;">
								<?php wp_nonce_field( self::NONCE_ACTION ); ?>
								<input type="hidden" name="action" value="mad4b_scp_dyn_enrich_stage">
								<input type="hidden" name="rule_id" value="<?php echo esc_attr( $rule['id'] ); ?>">
								<input type="hidden" name="max_items" value="25">
								<button class="button button-small button-primary" type="submit">Stage (25)</button>
							</form>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline;" onsubmit="return confirm('Delete rule?');">
								<?php wp_nonce_field( self::NONCE_ACTION ); ?>
								<input type="hidden" name="action" value="mad4b_scp_dyn_enrich_delete">
								<input type="hidden" name="rule_id" value="<?php echo esc_attr( $rule['id'] ); ?>">
								<button class="button button-small" type="submit">Delete</button>
							</form>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>

			<?php self::render_staged_queue_panel(); ?>
			<h2 style="margin-top:24px;"><?php echo $editing ? 'Edit Rule: ' . esc_html( $editing['id'] ) : 'Add Dynamic Enrichment Rule'; ?></h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( self::NONCE_ACTION ); ?>
				<input type="hidden" name="action" value="mad4b_scp_dyn_enrich_save">
				<table class="form-table">
					<tr><th>Rule ID</th><td><input name="rule_id" type="text" class="regular-text" required value="<?php echo esc_attr( $editing['id'] ?? '' ); ?>"></td></tr>
					<tr><th>Label</th><td><input name="label" type="text" class="regular-text" required value="<?php echo esc_attr( $editing['label'] ?? '' ); ?>"></td></tr>
					<tr><th>Post Type</th><td><select name="post_type">
						<?php foreach ( $post_types as $pt => $obj ) : ?>
							<option value="<?php echo esc_attr( $pt ); ?>" <?php selected( $editing['post_type'] ?? 'properties', $pt ); ?>><?php echo esc_html( $pt . ' — ' . $obj->label ); ?></option>
						<?php endforeach; ?>
					</select></td></tr>
					<tr><th>Scope Taxonomy / Term</th><td>
						<select name="scope_taxonomy"><option value="">(none)</option>
						<?php foreach ( $taxonomies as $tx => $obj ) : ?>
							<option value="<?php echo esc_attr( $tx ); ?>" <?php selected( $editing['scope_taxonomy'] ?? '', $tx ); ?>><?php echo esc_html( $tx ); ?></option>
						<?php endforeach; ?>
						</select>
						<input name="scope_term" type="text" placeholder="term slug" value="<?php echo esc_attr( $editing['scope_term'] ?? '' ); ?>">
					</td></tr>
					<tr><th>Exclude Taxonomy / Term</th><td>
						<select name="exclude_taxonomy"><option value="">(none)</option>
						<?php foreach ( $taxonomies as $tx => $obj ) : ?>
							<option value="<?php echo esc_attr( $tx ); ?>" <?php selected( $editing['exclude_taxonomy'] ?? '', $tx ); ?>><?php echo esc_html( $tx ); ?></option>
						<?php endforeach; ?>
						</select>
						<input name="exclude_term" type="text" placeholder="term slug" value="<?php echo esc_attr( $editing['exclude_term'] ?? '' ); ?>">
					</td></tr>
					<tr><th>Check Mode</th><td><select name="check_mode">
						<option value="missing_taxonomy" <?php selected( $editing['check_mode'] ?? 'missing_taxonomy', 'missing_taxonomy' ); ?>>missing_taxonomy</option>
						<option value="missing_meta" <?php selected( $editing['check_mode'] ?? '', 'missing_meta' ); ?>>missing_meta</option>
					</select></td></tr>
					<tr><th>Target Taxonomy</th><td><select name="target_taxonomy"><option value="">(none)</option>
						<?php foreach ( $taxonomies as $tx => $obj ) : ?>
							<option value="<?php echo esc_attr( $tx ); ?>" <?php selected( $editing['target_taxonomy'] ?? '', $tx ); ?>><?php echo esc_html( $tx ); ?></option>
						<?php endforeach; ?>
					</select></td></tr>
					<tr><th>Target Meta Key</th><td><input name="target_meta" type="text" class="regular-text" value="<?php echo esc_attr( $editing['target_meta'] ?? '' ); ?>"></td></tr>
					<tr><th>Provider Hint</th><td><select name="provider_hint">
						<?php foreach ( array( 'native_wp_source', 'firecrawl', 'serph_api', 'manual_research' ) as $pv ) : ?>
							<option value="<?php echo esc_attr( $pv ); ?>" <?php selected( $editing['provider_hint'] ?? 'native_wp_source', $pv ); ?>><?php echo esc_html( $pv ); ?></option>
						<?php endforeach; ?>
					</select></td></tr>
					<tr><th>AI Execution Engine</th><td><select name="ai_provider">
						<?php foreach ( array( 'inherit' => 'Inherit Global Default (mcp_chat_session)', 'mcp_chat_session' => 'MCP / Active Chat Session', 'wp_core' => 'WordPress AI Client (Connectors)', 'google_dedicated' => 'Gemini API Connector', 'openrouter' => 'OpenRouter Connector', 'custom' => 'Custom HTTPS Endpoint', 'local_ollama' => 'Local Lab Ollama' ) as $ap => $al ) : ?>
							<option value="<?php echo esc_attr( $ap ); ?>" <?php selected( $editing['ai_provider'] ?? 'inherit', $ap ); ?>><?php echo esc_html( $al ); ?></option>
						<?php endforeach; ?>
					</select></td></tr>
					<tr><th>Enabled</th><td><label><input type="checkbox" name="enabled" value="1" <?php checked( ! isset( $editing['enabled'] ) || ! empty( $editing['enabled'] ) ); ?>> Active</label></td></tr>
					<tr><th>Notes</th><td><textarea name="notes" rows="2" class="large-text"><?php echo esc_textarea( $editing['notes'] ?? '' ); ?></textarea></td></tr>
				</table>
				<?php submit_button( $editing ? 'Update Rule' : 'Add Rule' ); ?>
			</form>
		</div>
		<?php
	}

	public static function global_ai_route() {
		if ( class_exists( 'MAD4B_SCP_AI_Model_Router' ) ) {
			return MAD4B_SCP_AI_Model_Router::provider_status();
		}
		return array( 'mode' => 'mcp_chat_session', 'credential_source' => 'mcp_active_chat_session', 'credential_ready' => true );
	}

	public static function effective_ai_provider( array $rule ) {
		$assigned = isset( $rule['ai_provider'] ) ? (string) $rule['ai_provider'] : 'inherit';
		if ( $assigned !== '' && $assigned !== 'inherit' ) {
			return $assigned;
		}
		$global = self::global_ai_route();
		return isset( $global['mode'] ) ? (string) $global['mode'] : 'mcp_chat_session';
	}

	public static function handle_set_ai_route() {
		self::verify_admin_request();
		if ( ! class_exists( 'MAD4B_SCP_AI_Model_Router' ) ) {
			self::redirect_with_notice( 'error', 'MAD4B_SCP_AI_Model_Router unavailable.' );
		}
		$mode = isset( $_POST['ai_route_mode'] ) ? sanitize_key( wp_unslash( $_POST['ai_route_mode'] ) ) : 'mcp_chat_session';
		$cfg  = MAD4B_SCP_AI_Model_Router::settings();
		$cfg['mode']    = $mode;
		$cfg['enabled'] = true;
		$norm = MAD4B_SCP_AI_Model_Router::normalize_settings( $cfg );
		if ( is_wp_error( $norm ) ) {
			self::redirect_with_notice( 'error', $norm->get_error_message() );
		}
		update_option( MAD4B_SCP_AI_Model_Router::OPTION, $norm, false );
		self::redirect_with_notice( 'ai_route_updated', $norm['mode'] );
	}

	public static function list_staged_queue( $rule_id = '', $limit = 25 ) {
		global $wpdb;
		$groups_table  = $wpdb->prefix . 'mad4b_research_groups';
		$records_table = $wpdb->prefix . 'mad4b_research_records';
		$site_uuid     = self::site_uuid();
		$limit         = max( 1, min( 100, (int) $limit ) );
		$like          = $rule_id !== '' ? 'dyn_enrich:' . self::sanitize_rule_id( $rule_id ) . ':%' : 'dyn_enrich:%';
		$rows          = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT g.id, g.group_uid, g.task_key, g.source_locale, g.created_at,
				        COUNT(r.id) AS record_count,
				        SUM(CASE WHEN r.provider_id <> 'native_wp_source' THEN 1 ELSE 0 END) AS external_evidence_count
				 FROM {$groups_table} g
				 LEFT JOIN {$records_table} r ON r.group_id = g.id
				 WHERE g.site_uuid = %s AND g.task_key LIKE %s
				 GROUP BY g.id
				 ORDER BY g.id DESC
				 LIMIT %d",
				$site_uuid,
				$like,
				$limit
			),
			ARRAY_A
		);
		$out = array();
		foreach ( (array) $rows as $row ) {
			$parts   = explode( ':', (string) $row['task_key'] );
			$rid     = isset( $parts[1] ) ? $parts[1] : '';
			$pid     = isset( $parts[2] ) ? (int) $parts[2] : 0;
			$post    = $pid > 0 ? get_post( $pid ) : null;
			$rule    = $rid !== '' ? self::find_rule( $rid ) : null;
			$out[]   = array(
				'group_id'                => (int) $row['id'],
				'task_key'                => (string) $row['task_key'],
				'rule_id'                 => $rid,
				'post_id'                 => $pid,
				'post_title'              => $post ? $post->post_title : '',
				'permalink'               => $post ? (string) get_permalink( $pid ) : '',
				'locale'                  => (string) $row['source_locale'],
				'target'                  => $rule ? ( $rule['check_mode'] === 'missing_taxonomy' ? $rule['target_taxonomy'] : $rule['target_meta'] ) : '',
				'effective_ai_provider'   => $rule ? self::effective_ai_provider( $rule ) : self::global_ai_route()['mode'],
				'record_count'            => (int) $row['record_count'],
				'external_evidence_count' => (int) $row['external_evidence_count'],
			);
		}
		return $out;
	}

	public static function submit_evidence( array $args ) {
		global $wpdb;
		$group_id   = isset( $args['group_id'] ) ? absint( $args['group_id'] ) : 0;
		$rule_id    = isset( $args['rule_id'] ) ? self::sanitize_rule_id( $args['rule_id'] ) : '';
		$post_id    = isset( $args['post_id'] ) ? absint( $args['post_id'] ) : 0;
		$source_url = isset( $args['source_url'] ) ? esc_url_raw( (string) $args['source_url'] ) : '';
		$provider   = isset( $args['provider_id'] ) ? sanitize_key( (string) $args['provider_id'] ) : 'manual_research';
		$locale     = isset( $args['locale'] ) ? strtolower( str_replace( '_', '-', sanitize_text_field( (string) $args['locale'] ) ) ) : 'en';
		$data       = isset( $args['evidence_data'] ) && is_array( $args['evidence_data'] ) ? $args['evidence_data'] : array();

		if ( ! in_array( $provider, array( 'firecrawl', 'serph_api', 'manual_research', 'native_wp_source' ), true ) ) {
			$provider = 'manual_research';
		}
		if ( ! wp_http_validate_url( $source_url ) ) {
			return new WP_Error( 'invalid_source_url', 'A valid HTTP/HTTPS source_url is required for evidence.' );
		}
		if ( empty( $data ) ) {
			return new WP_Error( 'empty_evidence_data', 'evidence_data array is required.' );
		}
		$blocked_keys = array( 'supplier_cost', 'property_rate', 'property-rates', 'markup', 'fx_rate', 'auto_assign_package_levels' );
		foreach ( array_keys( $data ) as $k ) {
			if ( in_array( strtolower( (string) $k ), $blocked_keys, true ) ) {
				return new WP_Error( 'commercial_guardrail_blocked', 'Forbidden commercial/unverified field in evidence_data: ' . $k );
			}
		}

		$groups_table  = $wpdb->prefix . 'mad4b_research_groups';
		$records_table = $wpdb->prefix . 'mad4b_research_records';
		if ( $group_id <= 0 && $rule_id !== '' && $post_id > 0 ) {
			$task_key = substr( 'dyn_enrich:' . $rule_id . ':' . $post_id, 0, 128 );
			$group_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$groups_table} WHERE site_uuid = %s AND task_key = %s LIMIT 1", self::site_uuid(), $task_key ) );
			if ( $group_id <= 0 ) {
				self::stage_rule_gaps( $rule_id, array( $post_id ), 1 );
				$group_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$groups_table} WHERE site_uuid = %s AND task_key = %s LIMIT 1", self::site_uuid(), $task_key ) );
			}
		}
		if ( $group_id <= 0 || ! $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$groups_table} WHERE id = %d", $group_id ) ) ) {
			return new WP_Error( 'group_not_found', 'Research group not found.' );
		}

		$gate_eval = null;
		if ( class_exists( 'MAD4B_SCP_Dynamic_Enrichment_Gate_Policies' ) ) {
			$eff_pid = $post_id;
			if ( $eff_pid <= 0 ) {
				$tk = (string) $wpdb->get_var( $wpdb->prepare( "SELECT task_key FROM {$groups_table} WHERE id = %d LIMIT 1", $group_id ) );
				$tp = explode( ':', $tk ); $eff_pid = isset( $tp[2] ) ? (int) $tp[2] : 0;
			}
			$eff_pt = $eff_pid > 0 ? (string) get_post_type( $eff_pid ) : 'default';
			$gate_eval = MAD4B_SCP_Dynamic_Enrichment_Gate_Policies::evaluate_evidence( $eff_pt, $data, $source_url );
			if ( $gate_eval['gate_status'] === 'BLOCKED' ) return new WP_Error( 'gate_policy_blocked', 'Blocked by post-type gate policy.', $gate_eval );
			if ( ! empty( $gate_eval['strict_mode'] ) && $gate_eval['gate_status'] !== 'PASS' ) return new WP_Error( 'gate_policy_incomplete', 'Incomplete submission under strict gate policy.', $gate_eval );
		}
		$payload = array_merge( array( 'execution_mode' => self::global_ai_route()['mode'], 'guardrail' => 'evidence_only', 'submitted_at' => gmdate( 'c' ), '_gate_evaluation' => $gate_eval ), $data );
		$json = wp_json_encode( $payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		if ( ! is_string( $json ) || strlen( $json ) > 65536 ) {
			return new WP_Error( 'evidence_too_large', 'Encoded evidence exceeds 64KB limit.' );
		}
		$sha = hash( 'sha256', $source_url . '|' . $json );
		$existing = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$records_table} WHERE group_id = %d AND source_sha256 = %s AND locale = %s AND provider_id = %s LIMIT 1", $group_id, $sha, substr( $locale, 0, 12 ), $provider ) );
		if ( $existing ) {
			return array( 'status' => 'reused', 'group_id' => $group_id, 'record_id' => (int) $existing, 'source_sha256' => $sha );
		}
		$uid = 'rr_' . substr( hash( 'sha256', $group_id . '|' . $provider . '|' . $locale . '|' . $sha ), 0, 40 );
		$ok  = $wpdb->insert(
			$records_table,
			array(
				'group_id'      => $group_id,
				'record_uid'    => $uid,
				'provider_id'   => $provider,
				'locale'        => substr( $locale, 0, 12 ),
				'source_url'    => substr( $source_url, 0, 2048 ),
				'source_sha256' => $sha,
				'data_json'     => $json,
				'captured_at'   => gmdate( 'Y-m-d H:i:s' ),
			),
			array( '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
		);
		if ( ! $ok ) {
			return new WP_Error( 'evidence_insert_failed', 'Failed to persist evidence record.' );
		}
		return array( 'status' => 'created', 'group_id' => $group_id, 'record_id' => (int) $wpdb->insert_id, 'source_sha256' => $sha, 'gate_evaluation' => $gate_eval );
	}

	public static function register_abilities() {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}
		$can_admin = function () { return current_user_can( 'manage_options' ); };

		if ( ! ( function_exists( 'wp_has_ability' ) && wp_has_ability( 'mad4b/dynamic-enrichment-list' ) ) ) {
			wp_register_ability( 'mad4b/dynamic-enrichment-list', array(
				'label'               => 'List Dynamic Enrichment Rules & AI Connectors',
				'description'         => 'Returns active AI execution route (default mcp_chat_session), API connector readiness (no secrets), and dynamic enrichment rule coverage across any post type/taxonomy.',
				'category'            => 'mad4b-read',
				'permission_callback' => $can_admin,
				'execute_callback'    => function () {
					$rules = array();
					foreach ( self::get_rules() as $id => $r ) {
						$rules[ $id ] = array( 'rule' => $r, 'effective_ai_provider' => self::effective_ai_provider( $r ), 'scan' => self::scan_rule( $r, 10 ) );
					}
					return array(
						'global_ai_route' => self::global_ai_route(),
						'connectors'      => class_exists( 'MAD4B_SCP_AI_Model_Router' ) ? MAD4B_SCP_AI_Model_Router::available_connectors_summary() : array(),
						'rules'           => $rules,
					);
				},
				'input_schema'        => array( 'type' => 'object', 'additionalProperties' => true ),
				'output_schema'       => array( 'type' => 'object', 'additionalProperties' => true ),
				'meta'                => array( 'public' => false, 'show_in_rest' => false, 'mcp' => array( 'public' => false, 'type' => 'tool', 'surface' => 'read' ), 'annotations' => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ) ),
			) );
		}

		if ( ! ( function_exists( 'wp_has_ability' ) && wp_has_ability( 'mad4b/dynamic-enrichment-queue' ) ) ) {
			wp_register_ability( 'mad4b/dynamic-enrichment-queue', array(
				'label'               => 'Get Dynamic Enrichment MCP Queue',
				'description'         => 'Lists staged wp_mad4b_research_groups items awaiting evidence research from the active MCP chat session or assigned AI connector.',
				'category'            => 'mad4b-read',
				'permission_callback' => $can_admin,
				'execute_callback'    => function ( $input = array() ) {
					$rid = is_array( $input ) && isset( $input['rule_id'] ) ? (string) $input['rule_id'] : '';
					$lim = is_array( $input ) && isset( $input['limit'] ) ? (int) $input['limit'] : 25;
					return array( 'global_ai_route' => self::global_ai_route()['mode'], 'items' => self::list_staged_queue( $rid, $lim ) );
				},
				'input_schema'        => array( 'type' => 'object', 'properties' => array( 'rule_id' => array( 'type' => 'string' ), 'limit' => array( 'type' => 'integer' ) ) ),
				'output_schema'       => array( 'type' => 'object', 'additionalProperties' => true ),
				'meta'                => array( 'public' => false, 'show_in_rest' => false, 'mcp' => array( 'public' => false, 'type' => 'tool', 'surface' => 'read' ), 'annotations' => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ) ),
			) );
		}

		if ( ! ( function_exists( 'wp_has_ability' ) && wp_has_ability( 'mad4b/dynamic-enrichment-submit-evidence' ) ) ) {
			wp_register_ability( 'mad4b/dynamic-enrichment-submit-evidence', array(
				'label'               => 'Submit Verified Enrichment Evidence (MCP)',
				'description'         => 'Persists verified external evidence into wp_mad4b_research_records with SHA-256 idempotency and commercial guardrails.',
				'category'            => 'mad4b-write',
				'permission_callback' => $can_admin,
				'execute_callback'    => function ( $input = array() ) {
					return self::submit_evidence( is_array( $input ) ? $input : array() );
				},
				'input_schema'        => array( 'type' => 'object', 'required' => array( 'source_url', 'evidence_data' ), 'properties' => array( 'group_id' => array( 'type' => 'integer' ), 'rule_id' => array( 'type' => 'string' ), 'post_id' => array( 'type' => 'integer' ), 'source_url' => array( 'type' => 'string' ), 'provider_id' => array( 'type' => 'string' ), 'locale' => array( 'type' => 'string' ), 'evidence_data' => array( 'type' => 'object' ) ) ),
				'output_schema'       => array( 'type' => 'object', 'additionalProperties' => true ),
				'meta'                => array( 'public' => false, 'show_in_rest' => false, 'mcp' => array( 'public' => false, 'type' => 'tool', 'surface' => 'write' ), 'annotations' => array( 'readonly' => false, 'destructive' => false, 'idempotent' => true ) ),
			) );
		}
	}

	private static function render_ai_connector_panel() {
		$route = self::global_ai_route();
		$connectors = class_exists( 'MAD4B_SCP_AI_Model_Router' ) ? MAD4B_SCP_AI_Model_Router::available_connectors_summary() : array();
		?>
		<div class="card" style="max-width:100%;margin-top:14px;padding:12px 16px;">
			<h2 style="margin:0 0 8px;">AI Execution Engine &amp; API Connectors</h2>
			<p style="margin:0 0 10px;">
				Active default: <strong><?php echo esc_html( $route['mode'] ); ?></strong>
				(source: <code><?php echo esc_html( $route['credential_source'] ); ?></code>,
				ready: <strong><?php echo ! empty( $route['credential_ready'] ) ? 'YES' : 'NO'; ?></strong>).
				<a href="<?php echo esc_url( admin_url( 'options-connectors.php' ) ); ?>">Manage API Connectors →</a>
			</p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
				<?php wp_nonce_field( self::NONCE_ACTION ); ?>
				<input type="hidden" name="action" value="mad4b_scp_dyn_enrich_set_ai_route">
				<select name="ai_route_mode">
					<?php foreach ( $connectors as $mode => $info ) : ?>
						<option value="<?php echo esc_attr( $mode ); ?>" <?php selected( $route['mode'], $mode ); ?>>
							<?php echo esc_html( $info['label'] . ' [' . ( $info['ready'] ? 'READY' : 'NOT CONFIGURED' ) . ']' ); ?>
						</option>
					<?php endforeach; ?>
				</select>
				<button type="submit" class="button button-primary">Switch Global AI Default</button>
			</form>
			<p style="margin:10px 0 0;color:#555;">
				MCP Abilities: <code>mad4b/dynamic-enrichment-list</code>, <code>mad4b/dynamic-enrichment-queue</code>, <code>mad4b/dynamic-enrichment-submit-evidence</code>
			</p>
		</div>
		<?php
	}

	private static function render_staged_queue_panel() {
		$items = self::list_staged_queue( '', 15 );
		?>
		<h2 style="margin-top:24px;">Staged MCP / Research Queue (latest <?php echo count( $items ); ?>)</h2>
		<table class="widefat striped">
			<thead><tr><th>Group ID</th><th>Post</th><th>Rule / Target</th><th>Effective AI Engine</th><th>Records (Total / External)</th></tr></thead>
			<tbody>
			<?php if ( empty( $items ) ) : ?>
				<tr><td colspan="5">No staged items yet. Click "Stage (25)" on any rule above.</td></tr>
			<?php else : foreach ( $items as $it ) : ?>
				<tr>
					<td><code>#<?php echo (int) $it['group_id']; ?></code></td>
					<td><strong><?php echo (int) $it['post_id']; ?></strong> — <?php echo esc_html( $it['post_title'] ); ?></td>
					<td><code><?php echo esc_html( $it['rule_id'] ); ?></code><br><small><?php echo esc_html( $it['target'] ); ?></small></td>
					<td><code><?php echo esc_html( $it['effective_ai_provider'] ); ?></code></td>
					<td><?php echo (int) $it['record_count']; ?> / <?php echo (int) $it['external_evidence_count']; ?></td>
				</tr>
			<?php endforeach; endif; ?>
			</tbody>
		</table>
		<?php
	}
}
