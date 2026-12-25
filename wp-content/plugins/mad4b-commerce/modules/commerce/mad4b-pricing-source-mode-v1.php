<?php
/**
 * Unified External (Google Sheets) <-> Internal (WordPress) Pricing Source Mode Resolver.
 * Hierarchy: post > term > cpt > default_mode.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

if ( ! class_exists( 'MAD4B_Pricing_Source_Mode_V1' ) ) {
	final class MAD4B_Pricing_Source_Mode_V1 {
		const OPTION_KEY    = 'mad4b_pricing_source_mode_v1';
		const REST_NS       = 'mad4b-pricing/v1';
		const MODE_EXTERNAL = 'external_sheet';
		const MODE_INTERNAL = 'internal_wp';
		const MODE_INHERIT  = 'inherit';

		public static function init() {
			add_action( 'rest_api_init', array( __CLASS__, 'register_rest_routes' ) );
			add_action( 'admin_notices', array( __CLASS__, 'render_admin_notices' ) );
			if ( defined( 'WP_CLI' ) && WP_CLI ) {
				self::register_cli();
			}
		}

		public static function defaults() {
			return array(
				'version' => 1, 'default_mode' => self::MODE_EXTERNAL,
				'cpt_modes' => array(), 'term_modes' => array(), 'post_modes' => array(),
				'updated_at' => '', 'updated_by' => '',
			);
		}

		public static function get_config() {
			$raw = get_option( self::OPTION_KEY, array() );
			$cfg = array_merge( self::defaults(), is_array( $raw ) ? $raw : array() );
			if ( ! in_array( $cfg['default_mode'], array( self::MODE_EXTERNAL, self::MODE_INTERNAL ), true ) ) {
				$cfg['default_mode'] = self::MODE_EXTERNAL;
			}
			foreach ( array( 'cpt_modes', 'term_modes', 'post_modes' ) as $k ) {
				if ( ! is_array( $cfg[ $k ] ) ) { $cfg[ $k ] = array(); }
			}
			return $cfg;
		}

		private static function actor() {
			if ( function_exists( 'wp_get_current_user' ) ) {
				$u = wp_get_current_user();
				if ( $u && ! empty( $u->user_login ) ) { return (string) $u->user_login; }
			}
			return ( defined( 'WP_CLI' ) && WP_CLI ) ? 'wp-cli' : 'system';
		}

		public static function resolve( $post_id = 0, $post_type = '' ) {
			$cfg = self::get_config();
			$post_id = (int) $post_id;
			if ( '' === $post_type && $post_id > 0 && function_exists( 'get_post_type' ) ) {
				$pt = get_post_type( $post_id );
				if ( is_string( $pt ) ) { $post_type = $pt; }
			}
			$post_type = sanitize_key( (string) $post_type );

			if ( $post_id > 0 && isset( $cfg['post_modes'][ (string) $post_id ] ) && is_array( $cfg['post_modes'][ (string) $post_id ] ) ) {
				$e = $cfg['post_modes'][ (string) $post_id ];
				$m = (string) ( $e['mode'] ?? self::MODE_INHERIT );
				if ( in_array( $m, array( self::MODE_EXTERNAL, self::MODE_INTERNAL ), true ) ) {
					return array(
						'effective_mode' => $m, 'matched_scope' => 'post', 'matched_key' => (string) $post_id,
						'post_id' => $post_id, 'post_type' => $post_type, 'reason' => (string) ( $e['reason'] ?? '' ),
						'override_price' => isset( $e['override_price'] ) ? $e['override_price'] : null,
						'override_currency' => (string) ( $e['override_currency'] ?? '' ),
					);
				}
			}
			if ( $post_id > 0 && ! empty( $cfg['term_modes'] ) && function_exists( 'get_object_taxonomies' ) && function_exists( 'wp_get_post_terms' ) ) {
				foreach ( (array) ( '' !== $post_type ? get_object_taxonomies( $post_type ) : array() ) as $tax ) {
					$terms = wp_get_post_terms( $post_id, $tax, array( 'fields' => 'ids' ) );
					if ( is_wp_error( $terms ) || empty( $terms ) ) { continue; }
					foreach ( $terms as $tid ) {
						$tk = $tax . ':' . (int) $tid;
						if ( isset( $cfg['term_modes'][ $tk ] ) && is_array( $cfg['term_modes'][ $tk ] ) ) {
							$e = $cfg['term_modes'][ $tk ];
							$m = (string) ( $e['mode'] ?? self::MODE_INHERIT );
							if ( in_array( $m, array( self::MODE_EXTERNAL, self::MODE_INTERNAL ), true ) ) {
								return array( 'effective_mode' => $m, 'matched_scope' => 'term', 'matched_key' => $tk, 'post_id' => $post_id, 'post_type' => $post_type, 'taxonomy' => $tax, 'term_id' => (int) $tid, 'reason' => (string) ( $e['reason'] ?? '' ) );
							}
						}
					}
				}
			}
			if ( '' !== $post_type && isset( $cfg['cpt_modes'][ $post_type ] ) && is_array( $cfg['cpt_modes'][ $post_type ] ) ) {
				$e = $cfg['cpt_modes'][ $post_type ];
				$m = (string) ( $e['mode'] ?? self::MODE_INHERIT );
				if ( in_array( $m, array( self::MODE_EXTERNAL, self::MODE_INTERNAL ), true ) ) {
					return array( 'effective_mode' => $m, 'matched_scope' => 'cpt', 'matched_key' => $post_type, 'post_id' => $post_id, 'post_type' => $post_type, 'reason' => (string) ( $e['reason'] ?? '' ) );
				}
			}
			return array( 'effective_mode' => $cfg['default_mode'], 'matched_scope' => 'default', 'matched_key' => 'default_mode', 'post_id' => $post_id, 'post_type' => $post_type, 'reason' => '' );
		}

		public static function is_internal( $post_id = 0, $post_type = '' ) {
			$r = self::resolve( $post_id, $post_type );
			return self::MODE_INTERNAL === ( $r['effective_mode'] ?? self::MODE_EXTERNAL );
		}
		public static function set_mode( $p ) {
			$scope = sanitize_key( (string) ( $p['scope'] ?? '' ) );
			$mode  = sanitize_key( (string) ( $p['mode'] ?? '' ) );
			if ( ! in_array( $scope, array( 'default', 'cpt', 'term', 'post' ), true ) ) {
				return new WP_Error( 'invalid_scope', 'Scope must be default, cpt, term, or post.', array( 'status' => 400 ) );
			}
			$allowed = 'default' === $scope ? array( self::MODE_EXTERNAL, self::MODE_INTERNAL ) : array( self::MODE_EXTERNAL, self::MODE_INTERNAL, self::MODE_INHERIT );
			if ( ! in_array( $mode, $allowed, true ) ) {
				return new WP_Error( 'invalid_mode', 'Invalid mode.', array( 'status' => 400 ) );
			}
			$cfg = self::get_config();
			$now = gmdate( 'c' );
			$actor = self::actor();
			$reason = sanitize_text_field( (string) ( $p['reason'] ?? '' ) );

			if ( 'default' === $scope ) {
				$cfg['default_mode'] = $mode;
			} elseif ( 'cpt' === $scope ) {
				$cpt = sanitize_key( (string) ( $p['cpt'] ?? $p['post_type'] ?? '' ) );
				if ( '' === $cpt ) { return new WP_Error( 'missing_cpt', 'cpt is required.', array( 'status' => 400 ) ); }
				if ( self::MODE_INHERIT === $mode ) { unset( $cfg['cpt_modes'][ $cpt ] ); }
				else { $cfg['cpt_modes'][ $cpt ] = array( 'post_type' => $cpt, 'mode' => $mode, 'reason' => $reason, 'updated_by' => $actor, 'updated_at' => $now ); }
			} elseif ( 'term' === $scope ) {
				$tax = sanitize_key( (string) ( $p['taxonomy'] ?? '' ) );
				$tid = (int) ( $p['term_id'] ?? $p['term'] ?? 0 );
				if ( '' === $tax || $tid <= 0 ) { return new WP_Error( 'missing_term', 'taxonomy and term_id are required.', array( 'status' => 400 ) ); }
				$tk = $tax . ':' . $tid;
				if ( self::MODE_INHERIT === $mode ) { unset( $cfg['term_modes'][ $tk ] ); }
				else { $cfg['term_modes'][ $tk ] = array( 'taxonomy' => $tax, 'term_id' => $tid, 'mode' => $mode, 'reason' => $reason, 'updated_by' => $actor, 'updated_at' => $now ); }
			} else {
				$pid = (int) ( $p['post_id'] ?? $p['post'] ?? 0 );
				if ( $pid <= 0 ) { return new WP_Error( 'missing_post', 'post_id is required.', array( 'status' => 400 ) ); }
				if ( self::MODE_INHERIT === $mode ) { unset( $cfg['post_modes'][ (string) $pid ] ); }
				else {
					$row = array( 'post_id' => $pid, 'post_type' => (string) ( get_post_type( $pid ) ?: '' ), 'mode' => $mode, 'reason' => $reason, 'updated_by' => $actor, 'updated_at' => $now );
					if ( isset( $p['override_price'] ) && '' !== (string) $p['override_price'] ) { $row['override_price'] = (float) $p['override_price']; }
					if ( ! empty( $p['override_currency'] ) ) { $row['override_currency'] = strtoupper( substr( preg_replace( '/[^A-Za-z]/', '', (string) $p['override_currency'] ), 0, 3 ) ); }
					$cfg['post_modes'][ (string) $pid ] = $row;
				}
			}
			$cfg['updated_at'] = $now;
			$cfg['updated_by'] = $actor;
			update_option( self::OPTION_KEY, $cfg, false );
			return $cfg;
		}

		public static function collect_alerts() {
			$cfg = self::get_config();
			$alerts = array();
			foreach ( $cfg['cpt_modes'] as $cpt => $r ) {
				if ( self::MODE_INTERNAL === ( $r['mode'] ?? '' ) ) {
					$alerts[] = array( 'severity' => 'warning', 'code' => 'cpt_internal_override', 'scope' => 'cpt', 'target' => (string) $cpt, 'message' => sprintf( 'CPT "%s" uses internal_wp; Google Sheets sync is bypassed.', $cpt ), 'reason' => (string) ( $r['reason'] ?? '' ) );
				}
			}
			foreach ( $cfg['term_modes'] as $tk => $r ) {
				if ( self::MODE_INTERNAL === ( $r['mode'] ?? '' ) ) {
					$alerts[] = array( 'severity' => 'info', 'code' => 'term_internal_override', 'scope' => 'term', 'target' => (string) $tk, 'message' => sprintf( 'Term "%s" uses internal_wp; Google Sheets sync is bypassed.', $tk ), 'reason' => (string) ( $r['reason'] ?? '' ) );
				}
			}
			foreach ( $cfg['post_modes'] as $pid => $r ) {
				$m = (string) ( $r['mode'] ?? '' );
				$cpt = (string) ( $r['post_type'] ?? '' );
				if ( self::MODE_INTERNAL === $m ) {
					$alerts[] = array( 'severity' => 'info', 'code' => 'post_internal_override', 'scope' => 'post', 'target' => (string) $pid, 'message' => sprintf( 'Post #%s (%s) uses internal_wp; Google Sheets sync is bypassed.', $pid, $cpt ?: 'unknown' ), 'reason' => (string) ( $r['reason'] ?? '' ) );
				}
				if ( '' !== $cpt && isset( $cfg['cpt_modes'][ $cpt ] ) && ( $cfg['cpt_modes'][ $cpt ]['mode'] ?? '' ) !== $m ) {
					$alerts[] = array( 'severity' => 'warning', 'code' => 'post_vs_cpt_mode_conflict', 'scope' => 'post', 'target' => (string) $pid, 'message' => sprintf( 'Post #%s overrides CPT "%s" (%s vs %s).', $pid, $cpt, $m, $cfg['cpt_modes'][ $cpt ]['mode'] ), 'reason' => (string) ( $r['reason'] ?? '' ) );
				}
			}
			return array(
				'default_mode' => $cfg['default_mode'],
				'counts' => array( 'cpt_overrides' => count( $cfg['cpt_modes'] ), 'term_overrides' => count( $cfg['term_modes'] ), 'post_overrides' => count( $cfg['post_modes'] ), 'alerts' => count( $alerts ) ),
				'alerts' => $alerts,
			);
		}
		public static function register_rest_routes() {
			$perm = static function () { return current_user_can( 'manage_options' ); };
			register_rest_route( self::REST_NS, '/source-mode', array(
				array( 'methods' => 'GET', 'permission_callback' => $perm, 'callback' => static function () { return rest_ensure_response( array( 'config' => self::get_config(), 'alerts' => self::collect_alerts() ) ); } ),
				array( 'methods' => 'POST', 'permission_callback' => $perm, 'callback' => static function ( $req ) {
					$p = is_object( $req ) && method_exists( $req, 'get_json_params' ) ? ( $req->get_json_params() ?: $req->get_params() ) : array();
					$r = self::set_mode( is_array( $p ) ? $p : array() );
					return is_wp_error( $r ) ? $r : rest_ensure_response( array( 'updated' => true, 'config' => $r, 'alerts' => self::collect_alerts() ) );
				} ),
			) );
			register_rest_route( self::REST_NS, '/source-mode/resolve', array(
				'methods' => 'GET', 'permission_callback' => $perm,
				'callback' => static function ( $req ) { return rest_ensure_response( self::resolve( (int) $req->get_param( 'post_id' ), (string) $req->get_param( 'post_type' ) ) ); },
			) );
			register_rest_route( self::REST_NS, '/source-mode/alerts', array(
				'methods' => 'GET', 'permission_callback' => $perm,
				'callback' => static function () { return rest_ensure_response( self::collect_alerts() ); },
			) );
		}

		public static function render_admin_notices() {
			if ( ! current_user_can( 'manage_options' ) || ! function_exists( 'get_current_screen' ) ) { return; }
			$sc = get_current_screen();
			if ( ! $sc ) { return; }
			if ( 'post' === $sc->base && ! empty( $_GET['post'] ) ) { // phpcs:ignore
				$r = self::resolve( (int) $_GET['post'] ); // phpcs:ignore
				if ( self::MODE_INTERNAL === ( $r['effective_mode'] ?? '' ) ) {
					echo '<div class="notice notice-warning is-dismissible"><p><strong>MAD4B Source Mode:</strong> Using <code>internal_wp</code> (matched at <strong>' . esc_html( $r['matched_scope'] ) . '</strong>). External Google Sheets sync is bypassed.' . ( ! empty( $r['reason'] ) ? ' Reason: ' . esc_html( $r['reason'] ) : '' ) . '</p></div>';
				}
				return;
			}
			$page = isset( $_GET['page'] ) ? (string) $_GET['page'] : ''; // phpcs:ignore
			if ( '' !== $page && false !== strpos( $page, 'mad4b' ) ) {
				$a = self::collect_alerts();
				if ( ! empty( $a['counts']['alerts'] ) ) {
					echo '<div class="notice notice-info inline"><p><strong>MAD4B Source Mode Alerts:</strong> ' . (int) $a['counts']['cpt_overrides'] . ' CPT, ' . (int) $a['counts']['term_overrides'] . ' term, ' . (int) $a['counts']['post_overrides'] . ' post overrides active (' . (int) $a['counts']['alerts'] . ' alert(s)).</p></div>';
				}
			}
		}

		private static function register_cli() {
			WP_CLI::add_command( 'mad4b source-mode status', static function () { WP_CLI::line( wp_json_encode( self::get_config(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) ); } );
			WP_CLI::add_command( 'mad4b source-mode alerts', static function () { WP_CLI::line( wp_json_encode( self::collect_alerts(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) ); } );
			WP_CLI::add_command( 'mad4b source-mode resolve', static function ( $a, $o ) { WP_CLI::line( wp_json_encode( self::resolve( (int) ( $o['post'] ?? 0 ), (string) ( $o['cpt'] ?? '' ) ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) ); } );
			WP_CLI::add_command( 'mad4b source-mode set', static function ( $a, $o ) {
				$r = self::set_mode( array( 'scope' => $o['scope'] ?? '', 'mode' => $o['mode'] ?? '', 'cpt' => $o['cpt'] ?? '', 'taxonomy' => $o['taxonomy'] ?? '', 'term_id' => $o['term'] ?? 0, 'post_id' => $o['post'] ?? 0, 'reason' => $o['reason'] ?? '', 'override_price' => $o['price'] ?? '', 'override_currency' => $o['currency'] ?? '' ) );
				if ( is_wp_error( $r ) ) { WP_CLI::error( $r->get_error_message() ); }
				WP_CLI::success( 'Updated mad4b_pricing_source_mode_v1.' );
			} );
			WP_CLI::add_command( 'mad4b source-mode clear', static function ( $a, $o ) {
				$r = self::set_mode( array( 'scope' => $o['scope'] ?? '', 'mode' => self::MODE_INHERIT, 'cpt' => $o['cpt'] ?? '', 'taxonomy' => $o['taxonomy'] ?? '', 'term_id' => $o['term'] ?? 0, 'post_id' => $o['post'] ?? 0 ) );
				if ( is_wp_error( $r ) ) { WP_CLI::error( $r->get_error_message() ); }
				WP_CLI::success( 'Cleared source mode override.' );
			} );
		}
	}
	MAD4B_Pricing_Source_Mode_V1::init();
}
