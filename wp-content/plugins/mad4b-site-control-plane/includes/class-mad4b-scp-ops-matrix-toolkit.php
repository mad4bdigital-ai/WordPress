<?php
/**
 * MAD4B SCP Ops Matrix Toolkit (v1)
 *
 * Implements high-leverage P0/P1/P2 operational surfaces identified in the SCP MCP audit:
 * - Taxonomy-registration & plugin-version parity checks
 * - Fast WPML-safe bulk taxonomy term sync (with optional create_if_missing + parent_slug)
 * - Research trigger queue summary grouped by WPML canonical trid with human-readable titles
 * - Governed on_request unit publishing referencing approved vessel-level costs
 * - Normalized cache purge wrapper accepting full URLs or relative paths
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'MAD4B_SCP_Ops_Matrix_Toolkit' ) ) {
	class MAD4B_SCP_Ops_Matrix_Toolkit {
		const CONTRACT = 'mad4b.scp-ops-matrix-toolkit.v1';

		public static function boot(): void {
			add_action( 'rest_api_init', array( __CLASS__, 'register_rest_routes' ) );
			if ( defined( 'WP_CLI' ) && WP_CLI ) {
				self::register_cli_commands();
			}
		}

		public static function can_manage(): bool {
			return current_user_can( 'manage_options' );
		}

		public static function register_rest_routes(): void {
			register_rest_route(
				'mad4b-scp/v1',
				'/ops/parity-check',
				array(
					'methods'             => 'GET',
					'permission_callback' => array( __CLASS__, 'can_manage' ),
					'callback'            => array( __CLASS__, 'rest_parity_check' ),
				)
			);
			register_rest_route(
				'mad4b-scp/v1',
				'/ops/research-queue/summary',
				array(
					'methods'             => 'GET',
					'permission_callback' => array( __CLASS__, 'can_manage' ),
					'callback'            => array( __CLASS__, 'rest_research_queue_summary' ),
				)
			);
			register_rest_route(
				'mad4b-scp/v1',
				'/ops/taxonomy-terms-bulk-sync',
				array(
					'methods'             => 'POST',
					'permission_callback' => array( __CLASS__, 'can_manage' ),
					'callback'            => array( __CLASS__, 'rest_taxonomy_bulk_sync' ),
				)
			);
			register_rest_route(
				'mad4b-scp/v1',
				'/ops/unit-publish-on-request',
				array(
					'methods'             => 'POST',
					'permission_callback' => array( __CLASS__, 'can_manage' ),
					'callback'            => array( __CLASS__, 'rest_unit_publish_on_request' ),
				)
			);
			register_rest_route(
				'mad4b-scp/v1',
				'/ops/cache-purge',
				array(
					'methods'             => 'POST',
					'permission_callback' => array( __CLASS__, 'can_manage' ),
					'callback'            => array( __CLASS__, 'rest_cache_purge' ),
				)
			);
		}

		public static function register_cli_commands(): void {
			\WP_CLI::add_command(
				'mad4b ops parity-check',
				static function () {
					\WP_CLI::line( wp_json_encode( self::parity_check(), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT ) );
				}
			);
			\WP_CLI::add_command(
				'mad4b research-queue status',
				static function ( $args, $assoc_args ) {
					$group_by = (string) ( $assoc_args['group-by'] ?? '' );
					$reason   = (string) ( $assoc_args['reason'] ?? '' );
					$data     = self::research_queue_summary( $group_by, $reason );
					\WP_CLI::line( wp_json_encode( $data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT ) );
				}
			);
			\WP_CLI::add_command(
				'mad4b research-queue sync',
				static function ( $args, $assoc_args ) {
					$apply = isset( $assoc_args['apply'] );
					if ( ! class_exists( 'MAD4B_SCP_Tour_Stay_Orchestrator' ) ) {
						$f = __DIR__ . '/class-mad4b-scp-tour-stay-orchestrator.php';
						if ( file_exists( $f ) ) {
							require_once $f;
						}
					}
					$res = MAD4B_SCP_Tour_Stay_Orchestrator::sync_research_trigger_queue( $apply );
					\WP_CLI::line( wp_json_encode( $res, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT ) );
				}
			);
		}

		public static function parity_check(): array {
			$plugins = array(
				'mad4b-site-control-plane/mad4b-site-control-plane.php',
				'mad4b-commerce/mad4b-commerce.php',
				'mad4b-platform/mad4b-platform.php',
			);
			$versions = array();
			if ( ! function_exists( 'get_plugin_data' ) && file_exists( ABSPATH . 'wp-admin/includes/plugin.php' ) ) {
				require_once ABSPATH . 'wp-admin/includes/plugin.php';
			}
			foreach ( $plugins as $rel ) {
				$path = WP_PLUGIN_DIR . '/' . $rel;
				$slug = dirname( $rel );
				if ( file_exists( $path ) && function_exists( 'get_plugin_data' ) ) {
					$pd                = get_plugin_data( $path, false, false );
					$versions[ $slug ] = (string) ( $pd['Version'] ?? 'unknown' );
				} else {
					$versions[ $slug ] = 'missing';
				}
			}
			$required_taxonomies = array(
				'transportation-types',
				'transport-vehicle-types',
				'package_levels',
				'destinations',
				'property-types',
				'season',
			);
			$tax_status = array();
			$missing    = array();
			foreach ( $required_taxonomies as $tx ) {
				$ok                = taxonomy_exists( $tx );
				$tax_status[ $tx ] = $ok;
				if ( ! $ok ) {
					$missing[] = $tx;
				}
			}
			return array(
				'contract'           => self::CONTRACT,
				'ok'                 => empty( $missing ),
				'plugin_versions'    => $versions,
				'taxonomies'         => $tax_status,
				'missing_taxonomies' => $missing,
			);
		}

		public static function research_queue_summary( string $group_by = '', string $reason_filter = '' ): array {
			$q     = get_option( 'mad4b_web_search_trigger_queue_v1', array() );
			$items = ( isset( $q['items'] ) && is_array( $q['items'] ) ) ? $q['items'] : ( is_array( $q ) ? $q : array() );

			$by_status         = array();
			$pending_by_reason = array();
			$grouped_trids     = array();

			foreach ( $items as $row ) {
				if ( ! is_array( $row ) ) {
					continue;
				}
				$st = (string) ( $row['status'] ?? 'unknown' );
				$rs = (string) ( $row['reason'] ?? ( $row['trigger_reason'] ?? 'unknown' ) );
				$by_status[ $st ] = ( $by_status[ $st ] ?? 0 ) + 1;
				if ( $st === 'pending_web_research' ) {
					$pending_by_reason[ $rs ] = ( $pending_by_reason[ $rs ] ?? 0 ) + 1;
					if ( $group_by === 'trid' && ( $reason_filter === '' || $rs === $reason_filter ) ) {
						$pid = (int) ( $row['post_id'] ?? $row['entity_id'] ?? $row['object_id'] ?? 0 );
						$pt  = (string) ( $row['post_type'] ?? ( $pid ? get_post_type( $pid ) : '' ) );
						$tr  = ( $pid && $pt ) ? apply_filters( 'wpml_element_trid', null, $pid, 'post_' . $pt ) : null;
						$gk  = $tr ? ( $pt . ':trid:' . (int) $tr ) : ( $pt . ':id:' . $pid );
						if ( ! isset( $grouped_trids[ $gk ] ) ) {
							$grouped_trids[ $gk ] = array(
								'canonical_key' => $gk,
								'reason'        => $rs,
								'title'         => $pid ? html_entity_decode( (string) get_the_title( $pid ), ENT_QUOTES, 'UTF-8' ) : '',
								'post_ids'      => array(),
							);
						}
						$grouped_trids[ $gk ]['post_ids'][] = $pid;
					}
				}
			}
			ksort( $by_status );
			arsort( $pending_by_reason );

			$out = array(
				'contract'          => self::CONTRACT,
				'total'             => count( $items ),
				'by_status'         => $by_status,
				'pending_by_reason' => $pending_by_reason,
			);
			if ( $group_by === 'trid' ) {
				$out['unique_entities'] = count( $grouped_trids );
				$out['entities_sample'] = array_slice( array_values( $grouped_trids ), 0, 50 );
			}
			return $out;
		}

		public static function taxonomy_bulk_sync( array $params ) {
			global $wpdb;
			$taxonomy          = sanitize_key( (string) ( $params['taxonomy'] ?? '' ) );
			$post_ids          = array_values( array_unique( array_filter( array_map( 'intval', (array) ( $params['post_ids'] ?? array() ) ) ) ) );
			$terms_input       = (array) ( $params['terms'] ?? array() );
			$create_if_missing = ! empty( $params['create_if_missing'] );
			$parent_slug       = sanitize_title( (string) ( $params['parent_slug'] ?? '' ) );
			$bypass_hooks      = ! isset( $params['bypass_heavy_hooks'] ) || ! empty( $params['bypass_heavy_hooks'] );

			if ( $taxonomy === '' || ! taxonomy_exists( $taxonomy ) ) {
				return new \WP_Error( 'invalid_taxonomy', sprintf( 'Taxonomy %s does not exist.', $taxonomy ), array( 'status' => 400 ) );
			}
			if ( empty( $post_ids ) || empty( $terms_input ) ) {
				return new \WP_Error( 'missing_arguments', 'post_ids and terms are required.', array( 'status' => 400 ) );
			}

			$parent_id = 0;
			if ( $parent_slug !== '' ) {
				$parent_term = get_term_by( 'slug', $parent_slug, $taxonomy );
				if ( $parent_term && ! is_wp_error( $parent_term ) ) {
					$parent_id = (int) $parent_term->term_id;
				}
			}

			$resolved = array();
			$created  = array();
			foreach ( $terms_input as $raw_term ) {
				$label = trim( (string) $raw_term );
				if ( $label === '' ) {
					continue;
				}
				$slug = sanitize_title( $label );
				$term = get_term_by( 'slug', $slug, $taxonomy );
				if ( ! $term || is_wp_error( $term ) ) {
					$term = get_term_by( 'name', $label, $taxonomy );
				}
				if ( ( ! $term || is_wp_error( $term ) ) && $create_if_missing ) {
					$ins = wp_insert_term( $label, $taxonomy, array( 'slug' => $slug, 'parent' => $parent_id ) );
					if ( is_wp_error( $ins ) ) {
						return $ins;
					}
					$term      = get_term( (int) $ins['term_id'], $taxonomy );
					$created[] = array( 'term_id' => (int) $ins['term_id'], 'name' => $label, 'slug' => $slug );
				}
				if ( $term && ! is_wp_error( $term ) ) {
					$resolved[] = array(
						'term_id'          => (int) $term->term_id,
						'term_taxonomy_id' => (int) $term->term_taxonomy_id,
						'name'             => (string) $term->name,
						'slug'             => (string) $term->slug,
					);
				}
			}

			$tt_ids   = array_values( array_unique( array_map( static fn( $r ) => $r['term_taxonomy_id'], $resolved ) ) );
			$term_ids = array_values( array_unique( array_map( static fn( $r ) => $r['term_id'], $resolved ) ) );
			foreach ( $post_ids as $pid ) {
				if ( $bypass_hooks ) {
					foreach ( $tt_ids as $tt_id ) {
						$wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->term_relationships} (object_id, term_taxonomy_id, term_order) VALUES (%d, %d, 0)", $pid, $tt_id ) );
					}
					clean_object_term_cache( $pid, get_post_type( $pid ) ?: 'post' );
				} else {
					wp_set_object_terms( $pid, $term_ids, $taxonomy, true );
				}
			}
			if ( $bypass_hooks && ! empty( $tt_ids ) ) {
				wp_update_term_count_now( $tt_ids, $taxonomy );
			}

			return array(
				'contract'       => self::CONTRACT,
				'taxonomy'       => $taxonomy,
				'post_ids'       => $post_ids,
				'resolved_terms' => $resolved,
				'created_terms'  => $created,
				'bypass_hooks'   => $bypass_hooks,
			);
		}

		public static function unit_publish_on_request( array $params ) {
			$property_id = (int) ( $params['property_id'] ?? 0 );
			$unit_ids    = array_values( array_unique( array_filter( array_map( 'intval', (array) ( $params['unit_ids'] ?? array() ) ) ) ) );
			$note        = trim( (string) ( $params['note'] ?? '' ) );
			if ( $property_id <= 0 || empty( $unit_ids ) ) {
				return new \WP_Error( 'missing_arguments', 'property_id and unit_ids are required.', array( 'status' => 400 ) );
			}
			$approval = (string) get_post_meta( $property_id, 'property_cost_approval_status', true );
			if ( $approval !== 'approved' ) {
				return new \WP_Error( 'vessel_cost_not_approved', sprintf( 'Property %d cost approval status is %s (expected approved).', $property_id, $approval ?: 'empty' ), array( 'status' => 409 ) );
			}
			$cost_ref = array(
				'property_id'     => $property_id,
				'property_title'  => html_entity_decode( (string) get_the_title( $property_id ), ENT_QUOTES, 'UTF-8' ),
				'currency'        => (string) get_post_meta( $property_id, 'property_cost_currency', true ),
				'basis'           => (string) get_post_meta( $property_id, 'property_cost_basis', true ),
				'double_cost'     => get_post_meta( $property_id, 'property_double_cost', true ),
				'single_cost'     => get_post_meta( $property_id, 'property_single_cost', true ),
				'triple_cost'     => get_post_meta( $property_id, 'property_triple_cost', true ),
				'approval_status' => $approval,
				'synced_at'       => (string) get_post_meta( $property_id, 'property_cost_last_synced_at', true ),
			);
			$published = array();
			foreach ( $unit_ids as $uid ) {
				if ( get_post_type( $uid ) !== 'units' ) {
					continue;
				}
				wp_update_post( array( 'ID' => $uid, 'post_status' => 'publish', 'post_parent' => $property_id ) );
				update_post_meta( $uid, 'related_property_id', $property_id );
				update_post_meta( $uid, '_mad4b_pricing_mode', 'on_request' );
				update_post_meta( $uid, '_mad4b_on_request_acknowledged', '1' );
				update_post_meta( $uid, '_mad4b_on_request_note', $note !== '' ? $note : 'Vessel-level cost approved; pending cabin-specific rate deltas & individual photos.' );
				update_post_meta( $uid, 'unit_readiness', 'on_request_pending_cabin_delta_and_photos' );
				update_post_meta( $uid, 'unit_is_public', '1' );
				update_post_meta( $uid, 'unit_available', '1' );
				update_post_meta( $uid, '_mad4b_vessel_cost_ref_v1', $cost_ref );
				$published[] = $uid;
			}
			return array(
				'contract'    => self::CONTRACT,
				'property_id' => $property_id,
				'cost_ref'    => $cost_ref,
				'published'   => $published,
			);
		}

		public static function normalize_cache_paths( array $raw_paths ): array {
			$out = array();
			foreach ( $raw_paths as $item ) {
				$s = trim( (string) $item );
				if ( $s === '' ) {
					continue;
				}
				if ( preg_match( '#^https?://#i', $s ) ) {
					$p = wp_parse_url( $s, PHP_URL_PATH );
					$s = is_string( $p ) && $p !== '' ? $p : '/';
				}
				if ( $s[0] !== '/' ) {
					$s = '/' . $s;
				}
				$out[] = $s;
			}
			return array_values( array_unique( $out ) );
		}

		public static function rest_parity_check(): \WP_REST_Response {
			return rest_ensure_response( self::parity_check() );
		}

		public static function rest_research_queue_summary( \WP_REST_Request $request ): \WP_REST_Response {
			$group_by = sanitize_key( (string) $request->get_param( 'group_by' ) );
			$reason   = sanitize_key( (string) $request->get_param( 'reason' ) );
			return rest_ensure_response( self::research_queue_summary( $group_by, $reason ) );
		}

		public static function rest_taxonomy_bulk_sync( \WP_REST_Request $request ) {
			return rest_ensure_response( self::taxonomy_bulk_sync( (array) $request->get_json_params() ) );
		}

		public static function rest_unit_publish_on_request( \WP_REST_Request $request ) {
			return rest_ensure_response( self::unit_publish_on_request( (array) $request->get_json_params() ) );
		}

		public static function rest_cache_purge( \WP_REST_Request $request ) {
			$params = (array) $request->get_json_params();
			$paths  = self::normalize_cache_paths( (array) ( $params['paths'] ?? $params['urls'] ?? array() ) );
			if ( empty( $paths ) ) {
				return new \WP_Error( 'missing_paths', 'Provide paths or urls array.', array( 'status' => 400 ) );
			}
			$result = class_exists( 'MAD4B_Cache_Control_V1' ) && method_exists( 'MAD4B_Cache_Control_V1', 'socket_purge' )
				? \MAD4B_Cache_Control_V1::socket_purge( $paths )
				: array( 'status' => 'skipped', 'reason' => 'MAD4B_Cache_Control_V1::socket_purge unavailable' );
			return rest_ensure_response( array( 'contract' => self::CONTRACT, 'normalized_paths' => $paths, 'result' => $result ) );
		}
	}

	MAD4B_SCP_Ops_Matrix_Toolkit::boot();
}
