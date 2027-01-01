<?php
/**
 * Generic DB-driven Google Sheets cost sync runner for dynamic CPTs
 * configured in wp_option `mad4b_sheet_sync_config_v1`.
 *
 * Skips `tours-and-activities` and `properties`, which use their
 * dedicated sync engines (`mad4b-tour-cost-sheet-sync-v1.php` and
 * `mad4b-property-cost-sheet-sync-v1.php`).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'MAD4B_Dynamic_CPT_Sheet_Sync_V1', false ) ) {
	final class MAD4B_Dynamic_CPT_Sheet_Sync_V1 {
		const CONFIG_OPTION        = 'mad4b_sheet_sync_config_v1';
		const REPORT_OPTION        = 'mad4b_dynamic_cpt_sheet_sync_last_report_v1';
		const CRON_HOOK            = 'mad4b_dynamic_cpt_sheet_sync_cron';
		const CRON_ENABLED_OPTION  = 'mad4b_dynamic_cpt_sheet_sync_cron_enabled';
		const RESERVED_CPTS        = array( 'tours-and-activities', 'properties' );
		const DEFAULT_PRICE_COL    = 'C';

		public static function init() {
			add_action( self::CRON_HOOK, array( __CLASS__, 'run_cron' ) );
			add_action( 'admin_post_mad4b_dynamic_cpt_sync_now', array( __CLASS__, 'on_admin_post_sync' ) );
			add_action( 'rest_api_init', array( __CLASS__, 'register_rest_routes' ) );
		}

		public static function provider_available() {
			return class_exists( 'MAD4B_SCP_Google_Drive_Context', false )
				&& method_exists( 'MAD4B_SCP_Google_Drive_Context', 'sheets_read_values' );
		}

		public static function get_registered_cpts() {
			$all = get_option( self::CONFIG_OPTION, array() );
			if ( ! is_array( $all ) ) {
				return array();
			}
			$out = array();
			foreach ( $all as $cpt => $cfg ) {
				$cpt = sanitize_key( (string) $cpt );
				if ( '' === $cpt || in_array( $cpt, self::RESERVED_CPTS, true ) || ! is_array( $cfg ) ) {
					continue;
				}
				if ( ! post_type_exists( $cpt ) ) {
					continue;
				}
				$out[ $cpt ] = $cfg;
			}
			return $out;
		}

		public static function col_to_index( $col ) {
			$col = strtoupper( preg_replace( '/[^A-Z]/', '', (string) $col ) );
			if ( '' === $col ) {
				return null;
			}
			$idx = 0;
			$len = strlen( $col );
			for ( $i = 0; $i < $len; $i++ ) {
				$idx = $idx * 26 + ( ord( $col[ $i ] ) - ord( 'A' ) + 1 );
			}
			return $idx - 1;
		}

		public static function parse_price( $raw ) {
			if ( is_int( $raw ) || is_float( $raw ) ) {
				return (float) $raw;
			}
			$s = trim( (string) $raw );
			if ( '' === $s ) {
				return null;
			}
			$clean = preg_replace( '/[^0-9.,-]/', '', $s );
			if ( '' === $clean ) {
				return null;
			}
			if ( strpos( $clean, ',' ) !== false && strpos( $clean, '.' ) !== false ) {
				$clean = str_replace( ',', '', $clean );
			} elseif ( strpos( $clean, ',' ) !== false ) {
				$parts = explode( ',', $clean );
				$clean = ( count( $parts ) === 2 && strlen( $parts[1] ) <= 2 )
					? str_replace( ',', '.', $clean )
					: str_replace( ',', '', $clean );
			}
			return is_numeric( $clean ) ? round( (float) $clean, 2 ) : null;
		}

		private static function resolve_tab_name( $sheet_id, $gid, $tab_name ) {
			$tab_name = trim( (string) $tab_name );
			if ( '' !== $tab_name ) {
				return $tab_name;
			}
			if ( '' === trim( (string) $gid ) || ! method_exists( 'MAD4B_SCP_Google_Drive_Context', 'sheets_list_tabs' ) ) {
				return new WP_Error( 'mad4b_dynamic_cpt_tab_missing', 'Missing tab name and gid could not be resolved.' );
			}
			$meta = MAD4B_SCP_Google_Drive_Context::sheets_list_tabs( $sheet_id );
			if ( is_wp_error( $meta ) ) {
				return $meta;
			}
			foreach ( ( $meta['tabs'] ?? array() ) as $t ) {
				if ( (int) ( $t['sheet_id'] ?? -1 ) === (int) $gid ) {
					return (string) ( $t['title'] ?? '' );
				}
			}
			return new WP_Error( 'mad4b_dynamic_cpt_gid_not_found', 'No worksheet tab matched gid ' . (int) $gid . '.' );
		}

		private static function escape_tab_for_a1( $tab ) {
			return "'" . str_replace( "'", "''", (string) $tab ) . "'";
		}

		public static function sync_cpt( $cpt, $force = false ) {
			$cpt = sanitize_key( (string) $cpt );
			$all = self::get_registered_cpts();
			if ( ! isset( $all[ $cpt ] ) ) {
				return array( 'cpt' => $cpt, 'status' => 'not_registered', 'counts' => array( 'total' => 0, 'updated' => 0, 'skipped' => 0, 'error' => 0 ) );
			}
			$cfg           = $all[ $cpt ];
			$sheet_id      = trim( (string) ( $cfg['sheet_id'] ?? '' ) );
			$tab_name      = trim( (string) ( $cfg['tab_name'] ?? '' ) );
			$gid           = trim( (string) ( $cfg['gid'] ?? '' ) );
			$key_col       = strtoupper( trim( (string) ( $cfg['key_col'] ?? 'A' ) ) );
			$key_meta      = sanitize_key( (string) ( $cfg['key_meta'] ?? '' ) );
			$id_col        = strtoupper( trim( (string) ( $cfg['id_col'] ?? '' ) ) );
			$allow_title   = array_key_exists( 'allow_title_fallback', $cfg ) ? (bool) $cfg['allow_title_fallback'] : ( '' === $key_meta );
			$price_col     = strtoupper( trim( (string) ( $cfg['price_col'] ?? self::DEFAULT_PRICE_COL ) ) );
			$currency_col  = strtoupper( trim( (string) ( $cfg['currency_col'] ?? '' ) ) );
			$basis_col     = strtoupper( trim( (string) ( $cfg['basis_col'] ?? '' ) ) );
			$price_meta    = sanitize_key( (string) ( $cfg['price_meta'] ?? ( $cpt . '_start_cost' ) ) );
			$currency_meta = sanitize_key( (string) ( $cfg['currency_meta'] ?? ( $cpt . '_cost_currency' ) ) );
			$basis_meta    = sanitize_key( (string) ( $cfg['basis_meta'] ?? ( $cpt . '_cost_basis' ) ) );
			$sheet_meta    = $cpt . '_cost_source_sheet_id';
			$row_meta      = $cpt . '_cost_source_row_start';
			$hash_meta     = $cpt . '_cost_source_row_hash';
			$status_meta   = $cpt . '_cost_sync_status';
			$synced_meta   = $cpt . '_cost_last_synced_at';

			if ( '' === $sheet_id ) {
				return array( 'cpt' => $cpt, 'status' => 'unconfigured_sheet', 'counts' => array( 'total' => 0, 'updated' => 0, 'skipped' => 0, 'error' => 0 ) );
			}
			if ( ! self::provider_available() ) {
				return array( 'cpt' => $cpt, 'status' => 'provider_unavailable', 'counts' => array( 'total' => 0, 'updated' => 0, 'skipped' => 0, 'error' => 1 ) );
			}

			$resolved_tab = self::resolve_tab_name( $sheet_id, $gid, $tab_name );
			if ( is_wp_error( $resolved_tab ) ) {
				return array( 'cpt' => $cpt, 'status' => 'error', 'message' => $resolved_tab->get_error_message(), 'counts' => array( 'total' => 0, 'updated' => 0, 'skipped' => 0, 'error' => 1 ) );
			}

			$res = MAD4B_SCP_Google_Drive_Context::sheets_read_values( $sheet_id, self::escape_tab_for_a1( $resolved_tab ) . '!A1:Z2000' );
			if ( is_wp_error( $res ) ) {
				return array( 'cpt' => $cpt, 'status' => 'error', 'message' => $res->get_error_message(), 'counts' => array( 'total' => 0, 'updated' => 0, 'skipped' => 0, 'error' => 1 ) );
			}

			$rows    = is_array( $res['values'] ?? null ) ? $res['values'] : array();
			$p_idx   = self::col_to_index( $price_col );
			$c_idx   = '' !== $currency_col ? self::col_to_index( $currency_col ) : null;
			$b_idx   = '' !== $basis_col ? self::col_to_index( $basis_col ) : null;
			$k_idx   = '' !== $key_col ? self::col_to_index( $key_col ) : 0;
			$id_idx  = '' !== $id_col ? self::col_to_index( $id_col ) : 0;
			$key_map = array();
			$id_map  = array();
			$ttl_map = array();

			foreach ( $rows as $i => $row ) {
				if ( ! is_array( $row ) ) {
					continue;
				}
				$row_num = $i + 1;
				if ( 0 === $i ) {
					// Skip header row if it does not hold a numeric ID.
					$hdr_id = trim( (string) ( $row[ $id_idx ] ?? '' ) );
					if ( ! ctype_digit( $hdr_id ) ) {
						continue;
					}
				}
				if ( '' !== $key_meta && null !== $k_idx ) {
					$col_k = strtolower( trim( (string) ( $row[ $k_idx ] ?? '' ) ) );
					if ( '' !== $col_k ) {
						$key_map[ $col_k ] = $row_num;
					}
				}
				$col_id = ( null !== $id_idx ) ? trim( (string) ( $row[ $id_idx ] ?? '' ) ) : '';
				if ( ctype_digit( $col_id ) ) {
					$id_map[ (int) $col_id ] = $row_num;
				}
				if ( $allow_title ) {
					$col_b = trim( (string) ( $row[1] ?? '' ) );
					if ( '' !== $col_b ) {
						$ttl_map[ strtolower( $col_b ) ] = $row_num;
					}
				}
			}

			$posts = get_posts(
				array(
					'post_type'      => $cpt,
					'post_status'    => array( 'publish', 'draft' ),
					'posts_per_page' => -1,
					'fields'         => 'ids',
				)
			);

			$counts      = array( 'total' => 0, 'updated' => 0, 'skipped' => 0, 'error' => 0 );
			$match_stats = array( 'by_key' => 0, 'by_explicit_row' => 0, 'by_id' => 0, 'by_title' => 0 );
			$now         = gmdate( 'Y-m-d H:i:s' ) . ' UTC';

			foreach ( $posts as $post_id ) {
				$post_id = (int) $post_id;
				if ( class_exists( 'MAD4B_Pricing_Source_Mode_V1' ) && MAD4B_Pricing_Source_Mode_V1::is_internal( $post_id, $cpt ) ) { $counts['skipped']++; continue; }
				if ( 'disabled' === (string) get_post_meta( $post_id, $status_meta, true ) ) {
					$counts['skipped']++;
					continue;
				}
				$row_num = 0;
				$post_key = ( '' !== $key_meta ) ? strtolower( trim( (string) get_post_meta( $post_id, $key_meta, true ) ) ) : '';
				if ( '' !== $post_key && isset( $key_map[ $post_key ] ) ) {
					$row_num = $key_map[ $post_key ];
					$match_stats['by_key']++;
				} else {
					$explicit_row = (int) get_post_meta( $post_id, $row_meta, true );
					if ( $explicit_row > 0 && isset( $rows[ $explicit_row - 1 ] ) ) {
						$row_num = $explicit_row;
						$match_stats['by_explicit_row']++;
					} elseif ( isset( $id_map[ $post_id ] ) ) {
						$row_num = $id_map[ $post_id ];
						$match_stats['by_id']++;
					} elseif ( $allow_title ) {
						$ttl_key = strtolower( trim( (string) get_the_title( $post_id ) ) );
						if ( '' !== $ttl_key && isset( $ttl_map[ $ttl_key ] ) ) {
							$row_num = $ttl_map[ $ttl_key ];
							$match_stats['by_title']++;
						}
					}
				}
				if ( $row_num <= 0 || ! isset( $rows[ $row_num - 1 ] ) ) {
					$counts['skipped']++;
					continue;
				}
				$counts['total']++;
				$row      = $rows[ $row_num - 1 ];
				$price    = null !== $p_idx ? self::parse_price( $row[ $p_idx ] ?? null ) : null;
				$currency = ( null !== $c_idx ) ? strtoupper( trim( (string) ( $row[ $c_idx ] ?? '' ) ) ) : '';
				$basis    = ( null !== $b_idx ) ? sanitize_key( trim( (string) ( $row[ $b_idx ] ?? '' ) ) ) : '';
				$payload  = array( 'start_cost' => null !== $price ? (string) $price : '', 'currency' => $currency, 'basis' => $basis );
				$hash     = hash( 'sha256', (string) wp_json_encode( $payload ) );
				$prev     = (string) get_post_meta( $post_id, $hash_meta, true );

				if ( ! $force && $prev === $hash ) {
					$counts['skipped']++;
					continue;
				}
				if ( null !== $price && $price > 0 ) {
					update_post_meta( $post_id, $price_meta, $price );
				}
				if ( '' !== $currency ) {
					update_post_meta( $post_id, $currency_meta, $currency );
				}
				if ( '' !== $basis ) {
					update_post_meta( $post_id, $basis_meta, $basis );
				}
				update_post_meta( $post_id, $sheet_meta, $sheet_id );
				update_post_meta( $post_id, $row_meta, $row_num );
				update_post_meta( $post_id, $hash_meta, $hash );
				update_post_meta( $post_id, $status_meta, 'synced' );
				update_post_meta( $post_id, $synced_meta, $now );
				$counts['updated']++;
			}

			$report = array(
				'cpt'      => $cpt,
				'at'       => $now,
				'status'   => 'completed',
				'sheet_id' => $sheet_id,
				'tab'         => $resolved_tab,
				'match_mode'  => '' !== $key_meta ? 'canonical_key' : ( $allow_title ? 'id_or_title' : 'id_only' ),
				'match_stats' => $match_stats,
				'counts'      => $counts,
			);
			$all_reports         = get_option( self::REPORT_OPTION, array() );
			$all_reports         = is_array( $all_reports ) ? $all_reports : array();
			$all_reports[ $cpt ] = $report;
			update_option( self::REPORT_OPTION, $all_reports, false );

			return $report;
		}

		public static function sync_all_registered( $force = false ) {
			$results = array();
			foreach ( array_keys( self::get_registered_cpts() ) as $cpt ) {
				$results[ $cpt ] = self::sync_cpt( $cpt, $force );
			}
			return $results;
		}

		public static function run_cron() {
			if ( ! get_option( self::CRON_ENABLED_OPTION, false ) ) {
				return;
			}
			self::sync_all_registered( false );
		}

		public static function on_admin_post_sync() {
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( esc_html__( 'Unauthorized', 'mad4b-commerce' ) );
			}
			$cpt = isset( $_POST['cpt'] ) ? sanitize_key( wp_unslash( $_POST['cpt'] ) ) : '';
			check_admin_referer( 'mad4b_dynamic_cpt_sync_now_' . $cpt );
			$res = '' !== $cpt ? self::sync_cpt( $cpt, true ) : self::sync_all_registered( true );
			$ref = wp_get_referer();
			$url = $ref ? $ref : admin_url( 'edit.php?post_type=tours-and-activities&page=mad4b-pricing-control' );
			$url = add_query_arg(
				array(
					'mad4b_dcpt_sync' => ( is_array( $res ) && isset( $res['status'] ) ) ? sanitize_key( $res['status'] ) : 'done',
					'cpt'             => $cpt,
				),
				$url
			);
			wp_safe_redirect( $url );
			exit;
		}

		public static function register_rest_routes() {
			register_rest_route(
				'mad4b-pricing/v1',
				'/dynamic-cpt-sync/status',
				array(
					'methods'             => 'GET',
					'permission_callback' => function () {
						return current_user_can( 'manage_options' );
					},
					'callback'            => function () {
						return array(
							'provider_available' => self::provider_available(),
							'registered_cpts'    => array_keys( self::get_registered_cpts() ),
							'cron_enabled'       => (bool) get_option( self::CRON_ENABLED_OPTION, false ),
							'last_reports'       => get_option( self::REPORT_OPTION, array() ),
						);
					},
				)
			);
			register_rest_route(
				'mad4b-pricing/v1',
				'/dynamic-cpt-sync/apply',
				array(
					'methods'             => 'POST',
					'permission_callback' => function () {
						return current_user_can( 'manage_options' );
					},
					'callback'            => function ( $req ) {
						$cpt   = sanitize_key( (string) $req->get_param( 'cpt' ) );
						$force = (bool) $req->get_param( 'force' );
						return '' !== $cpt ? self::sync_cpt( $cpt, $force ) : self::sync_all_registered( $force );
					},
				)
			);
		}
	}

	MAD4B_Dynamic_CPT_Sheet_Sync_V1::init();
}

if ( defined( 'WP_CLI' ) && WP_CLI && class_exists( 'MAD4B_Dynamic_CPT_Sheet_Sync_V1', false ) ) {
	WP_CLI::add_command(
		'mad4b dynamic-cpt-sync',
		function ( $args, $assoc_args ) {
			$sub = isset( $args[0] ) ? strtolower( (string) $args[0] ) : 'status';
			if ( 'apply' === $sub ) {
				$cpt   = isset( $assoc_args['cpt'] ) ? sanitize_key( (string) $assoc_args['cpt'] ) : '';
				$force = isset( $assoc_args['force'] );
				$res   = '' !== $cpt
					? MAD4B_Dynamic_CPT_Sheet_Sync_V1::sync_cpt( $cpt, $force )
					: MAD4B_Dynamic_CPT_Sheet_Sync_V1::sync_all_registered( $force );
				WP_CLI::line( wp_json_encode( $res ) );
				return;
			}
			$out = array(
				'provider_available' => MAD4B_Dynamic_CPT_Sheet_Sync_V1::provider_available(),
				'registered_cpts'    => array_keys( MAD4B_Dynamic_CPT_Sheet_Sync_V1::get_registered_cpts() ),
				'cron_enabled'       => (bool) get_option( MAD4B_Dynamic_CPT_Sheet_Sync_V1::CRON_ENABLED_OPTION, false ),
				'last_reports'       => get_option( MAD4B_Dynamic_CPT_Sheet_Sync_V1::REPORT_OPTION, array() ),
			);
			WP_CLI::line( wp_json_encode( $out ) );
		}
	);
}
