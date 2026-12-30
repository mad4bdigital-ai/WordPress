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

class MAD4B_SCP_Dynamic_Enrichment_Rules {

	const OPTION_KEY = 'mad4b_scp_dynamic_enrichment_rules_v1';
	const MENU_SLUG  = 'mad4b-scp-dynamic-enrichment';
	const PARENT_SLUG = 'mad4b-control-plane';
	const NONCE_ACTION = 'mad4b_scp_dyn_enrich_action';

	public static function register() {
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ), 60 );
		add_action( 'admin_post_mad4b_scp_dyn_enrich_save', array( __CLASS__, 'handle_save' ) );
		add_action( 'admin_post_mad4b_scp_dyn_enrich_delete', array( __CLASS__, 'handle_delete' ) );
		add_action( 'admin_post_mad4b_scp_dyn_enrich_toggle', array( __CLASS__, 'handle_toggle' ) );
		add_action( 'admin_post_mad4b_scp_dyn_enrich_stage', array( __CLASS__, 'handle_stage' ) );
	}

	public static function register_menu() {
		add_submenu_page(
			self::PARENT_SLUG,
			__( 'Dynamic Enrichment Rules', 'mad4b-scp' ),
			__( 'Dynamic Enrichment', 'mad4b-scp' ),
			'manage_options',
			self::MENU_SLUG,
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
		?>
		<div class="wrap">
			<h1><?php echo esc_html__( 'Dynamic Enrichment Rules', 'mad4b-scp' ); ?></h1>
			<div class="notice notice-warning inline">
				<p><strong><?php echo esc_html__( 'Commercial Guardrail:', 'mad4b-scp' ); ?></strong>
				<?php echo esc_html__( 'Rules stage missing-data gaps as evidence-only records inside wp_mad4b_research_groups / wp_mad4b_research_records. Supplier costs, FX rates, markups, and unverified package_levels are never fabricated or auto-assigned.', 'mad4b-scp' ); ?></p>
			</div>
			<?php if ( $notice ) : ?>
				<div class="notice notice-<?php echo $notice === 'error' ? 'error' : 'success'; ?> is-dismissible">
					<p><?php echo esc_html( strtoupper( $notice ) . ( $detail ? ': ' . $detail : '' ) ); ?></p>
				</div>
			<?php endif; ?>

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
						<td><?php echo esc_html( $rule['provider_hint'] ); ?></td>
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
					<tr><th>Enabled</th><td><label><input type="checkbox" name="enabled" value="1" <?php checked( ! isset( $editing['enabled'] ) || ! empty( $editing['enabled'] ) ); ?>> Active</label></td></tr>
					<tr><th>Notes</th><td><textarea name="notes" rows="2" class="large-text"><?php echo esc_textarea( $editing['notes'] ?? '' ); ?></textarea></td></tr>
				</table>
				<?php submit_button( $editing ? 'Update Rule' : 'Add Rule' ); ?>
			</form>
		</div>
		<?php
	}
}
