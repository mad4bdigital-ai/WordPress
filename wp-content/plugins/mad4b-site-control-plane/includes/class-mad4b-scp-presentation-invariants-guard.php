<?php
/**
 * Automated guard for Query 182 (single_tour_government) itinerary ordering
 * and native-only layout rules (no wp_head CSS !important layout patches).
 *
 * @package MAD4B_Site_Control_Plane
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MAD4B_SCP_Presentation_Invariants_Guard {

	const OPTION_KEY = 'mad4b_scp_presentation_invariants_v1';
	const CRON_HOOK  = 'mad4b_scp_presentation_invariants_hourly_v1';
	const REST_NS    = 'mad4b-scp/v1';

	/**
	 * Verified performance/LCP/lazy/CLS and component-style callbacks allowed in wp_head.
	 *
	 * @var string[]
	 */
	const ALLOWED_WP_HEAD_FILES = array(
		'412-mad4b-lazy-jet-backgrounds.php',
		'406-mad4b-shared-performance-parity.php',
		'native-listing-background-lazy.php',
		'410-mad4b-tour-rate-lazy-footprint.php',
		'secondary-listing-lazy.php',
		'rate-actions-styles.php',
		'local-tour-public-price-v1.php',
		'110-seasonal-dynamic-topbar.php',
	);

	/**
	 * Wire hooks (lightweight on frontend; heavy checks run only on cron / REST).
	 */
	public static function register() {
		add_action( 'init', array( __CLASS__, 'schedule_if_missing' ), 50 );
		add_action( self::CRON_HOOK, array( __CLASS__, 'audit' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'register_rest_routes' ) );
		add_action( 'admin_notices', array( __CLASS__, 'render_admin_notice' ) );
	}

	/**
	 * Ensure hourly cron event exists.
	 */
	public static function schedule_if_missing() {
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + 300, 'hourly', self::CRON_HOOK );
		}
	}

	/**
	 * Register REST read/refresh endpoint.
	 */
	public static function register_rest_routes() {
		register_rest_route(
			self::REST_NS,
			'/presentation-invariants',
			array(
				'methods'             => 'GET',
				'permission_callback' => array( __CLASS__, 'can_access' ),
				'callback'            => array( __CLASS__, 'rest_get_status' ),
			)
		);
	}

	/**
	 * Capability gate.
	 *
	 * @return bool
	 */
	public static function can_access() {
		return current_user_can( 'manage_options' );
	}

	/**
	 * REST handler.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function rest_get_status( $request ) {
		$refresh = $request->get_param( 'refresh' );
		if ( $refresh ) {
			$report = self::audit();
		} else {
			$report = get_option( self::OPTION_KEY, null );
			if ( ! is_array( $report ) ) {
				$report = self::audit();
			}
		}
		return new WP_REST_Response( $report, 200 );
	}

	/**
	 * Run all presentation invariants and persist report.
	 *
	 * @return array
	 */
	public static function audit() {
		$checks = array(
			'query_182_demand_rank_opt_out' => self::check_query_182_demand_rank_opt_out(),
			'query_182_itinerary_order'     => self::check_query_182_itinerary_order(),
			'wp_head_layout_patch_guard'    => self::check_wp_head_layout_patches(),
		);

		$alerts = array();
		foreach ( $checks as $code => $check ) {
			if ( empty( $check['ok'] ) ) {
				$alerts[] = array(
					'code'     => $code,
					'severity' => isset( $check['severity'] ) ? $check['severity'] : 'warning',
					'message'  => isset( $check['message'] ) ? $check['message'] : 'Invariant failed',
				);
			}
		}

		$report = array(
			'checked_at'  => gmdate( 'c' ),
			'status'      => empty( $alerts ) ? 'pass' : 'alert',
			'alert_count' => count( $alerts ),
			'alerts'      => $alerts,
			'checks'      => $checks,
		);

		update_option( self::OPTION_KEY, $report, false );
		return $report;
	}

	/**
	 * Verify Query 182 (single_tour_government) opts out of destination demand re-ranking.
	 *
	 * @return array
	 */
	private static function check_query_182_demand_rank_opt_out() {
		$enabled = apply_filters( 'mad4b/destination_demand_rank/enable', true, 182, 'jet-query-builder' );
		$ok      = ( false === $enabled );
		return array(
			'ok'       => $ok,
			'severity' => 'warning',
			'enabled'  => $enabled,
			'message'  => $ok
				? 'Query 182 (single_tour_government) is opted out of demand re-ranking.'
				: 'Query 182 (single_tour_government) is still subject to MAD4B_Destination_Demand_Rank_V1 re-ranking.',
		);
	}

	/**
	 * Compare itinerary order helper output against actual JetEngine Query 182 get_items() order.
	 *
	 * @return array
	 */
	private static function check_query_182_itinerary_order() {
		if ( ! function_exists( 'mad4b_get_tour_governorate_itinerary_order' ) ) {
			return array(
				'ok'       => false,
				'severity' => 'critical',
				'message'  => 'Helper mad4b_get_tour_governorate_itinerary_order() is missing.',
			);
		}
		if ( ! class_exists( '\\Jet_Engine\\Query_Builder\\Manager' ) ) {
			return array(
				'ok'       => true,
				'severity' => 'info',
				'skipped'  => true,
				'message'  => 'JetEngine Query Builder not loaded; skipped.',
			);
		}

		$candidates = array();
		if ( 'publish' === get_post_status( 60437 ) ) {
			$candidates[] = 60437;
		}
		$recent = get_posts(
			array(
				'post_type'      => 'tours-and-activities',
				'post_status'    => 'publish',
				'posts_per_page' => 5,
				'fields'         => 'ids',
				'orderby'        => 'date',
				'order'          => 'DESC',
			)
		);
		foreach ( (array) $recent as $pid ) {
			$pid = (int) $pid;
			if ( $pid > 0 && ! in_array( $pid, $candidates, true ) ) {
				$candidates[] = $pid;
			}
		}

		$prev_post  = isset( $GLOBALS['post'] ) ? $GLOBALS['post'] : null;
		$checked    = 0;
		$mismatches = array();

		foreach ( array_slice( $candidates, 0, 5 ) as $tour_id ) {
			$expected = mad4b_get_tour_governorate_itinerary_order( $tour_id );
			if ( ! is_array( $expected ) || count( $expected ) < 2 ) {
				continue;
			}
			$post = get_post( $tour_id );
			if ( ! $post instanceof WP_Post ) {
				continue;
			}
			$GLOBALS['post'] = $post;
			setup_postdata( $post );

			$mgr   = \Jet_Engine\Query_Builder\Manager::instance();
			$query = $mgr->get_query_by_id( 182 );
			if ( ! is_object( $query ) ) {
				continue;
			}
			$query->setup_query();
			$items  = $query->get_items();
			$actual = array();
			foreach ( (array) $items as $item ) {
				if ( $item instanceof WP_Term ) {
					$actual[] = (int) $item->term_id;
				}
			}

			$checked++;
			$expected_present = array_values( array_intersect( $expected, $actual ) );
			if ( count( $expected_present ) >= 2 && $expected_present !== array_values( array_intersect( $actual, $expected_present ) ) ) {
				$mismatches[] = array(
					'tour_id'    => $tour_id,
					'tour_title' => get_the_title( $tour_id ),
					'expected'   => $expected_present,
					'actual'     => $actual,
				);
			}
		}

		if ( $prev_post instanceof WP_Post ) {
			$GLOBALS['post'] = $prev_post;
			setup_postdata( $prev_post );
		} else {
			wp_reset_postdata();
		}

		$ok = empty( $mismatches );
		return array(
			'ok'         => $ok,
			'severity'   => 'critical',
			'checked'    => $checked,
			'mismatches' => $mismatches,
			'message'    => $ok
				? sprintf( 'Query 182 order matches itinerary across %d sampled tours.', $checked )
				: sprintf( 'Query 182 order mismatch detected on %d/%d sampled tours.', count( $mismatches ), $checked ),
		);
	}

	/**
	 * Detect forbidden wp_head CSS !important layout patches targeting Elementor/JetEngine grids.
	 * Skips script-only callbacks and verified perf/LCP/lazy/CLS/component files.
	 *
	 * @return array
	 */
	private static function check_wp_head_layout_patches() {
		$findings = array();
		$skipped  = array();
		$mu_file  = WP_CONTENT_DIR . '/mu-plugins/mad4b-single-tour-government-order.php';
		if ( is_readable( $mu_file ) ) {
			$src = (string) file_get_contents( $mu_file );
			if ( false !== strpos( $src, 'mad4b-dest-flex-css' ) || false !== stripos( $src, "add_action( 'wp_head'" ) || false !== stripos( $src, "add_action('wp_head'" ) ) {
				$findings[] = 'mu-plugins/mad4b-single-tour-government-order.php contains a wp_head style patch.';
			}
		}

		global $wp_filter;
		if ( isset( $wp_filter['wp_head'] ) && is_object( $wp_filter['wp_head'] ) && ! empty( $wp_filter['wp_head']->callbacks ) ) {
			foreach ( $wp_filter['wp_head']->callbacks as $prio => $callbacks ) {
				foreach ( (array) $callbacks as $entry ) {
					$fn = isset( $entry['function'] ) ? $entry['function'] : null;
					try {
						if ( $fn instanceof Closure ) {
							$ref = new ReflectionFunction( $fn );
						} elseif ( is_array( $fn ) && 2 === count( $fn ) ) {
							$ref = new ReflectionMethod( $fn[0], $fn[1] );
						} elseif ( is_string( $fn ) && function_exists( $fn ) ) {
							$ref = new ReflectionFunction( $fn );
						} else {
							continue;
						}
						$file = (string) $ref->getFileName();
						if ( '' === $file || ( false === strpos( $file, 'mad4b' ) && false === strpos( $file, 'mu-plugins' ) ) ) {
							continue;
						}
						$base = basename( $file );
						if ( in_array( $base, self::ALLOWED_WP_HEAD_FILES, true ) ) {
							$skipped[] = $base . ':' . (int) $ref->getStartLine();
							continue;
						}
						$lines = @file( $file );
						if ( ! is_array( $lines ) ) {
							continue;
						}
						$start   = max( 0, $ref->getStartLine() - 1 );
						$len     = max( 1, $ref->getEndLine() - $ref->getStartLine() + 1 );
						$snippet = implode( '', array_slice( $lines, $start, $len ) );
						// Ignore script-only callbacks (no <style output).
						if ( false === stripos( $snippet, '<style' ) ) {
							continue;
						}
						if ( false !== strpos( $snippet, 'mad4b-dest-flex-css' ) || ( false !== strpos( $snippet, 'jet-listing-grid' ) && false !== strpos( $snippet, '!important' ) ) ) {
							$findings[] = sprintf(
								'wp_head@%s (%s:%d) injects !important CSS targeting .jet-listing-grid or mad4b-dest-flex-css.',
								(string) $prio,
								$base,
								(int) $ref->getStartLine()
							);
						}
					} catch ( Throwable $e ) {
						continue;
					}
				}
			}
		}

		$ok = empty( $findings );
		return array(
			'ok'            => $ok,
			'severity'      => 'warning',
			'findings'      => $findings,
			'allowlisted'   => count( $skipped ),
			'message'       => $ok
				? sprintf( 'No forbidden wp_head layout !important patches detected (%d allowlisted perf/component hooks skipped).', count( $skipped ) )
				: sprintf( 'Detected %d forbidden wp_head layout patch(es) (%d allowlisted hooks skipped).', count( $findings ), count( $skipped ) ),
		);
	}

	/**
	 * Show lightweight admin warning when stored report has active alerts.
	 */
	public static function render_admin_notice() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$report = get_option( self::OPTION_KEY, null );
		if ( ! is_array( $report ) || empty( $report['alerts'] ) || ! is_array( $report['alerts'] ) ) {
			return;
		}
		echo '<div class="notice notice-warning"><p><strong>MAD4B Presentation Invariants Guard:</strong> ';
		$msgs = array();
		foreach ( $report['alerts'] as $a ) {
			$msgs[] = esc_html( ( $a['code'] ?? 'alert' ) . ': ' . ( $a['message'] ?? '' ) );
		}
		echo implode( ' | ', $msgs );
		echo '</p></div>';
	}
}
