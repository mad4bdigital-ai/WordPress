<?php
/**
 * Automated guard for Query 182 (single_tour_government) itinerary ordering
 * and native-only layout rules (inspects rendered <style> tags instead of raw source).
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
	 * Verified perf/LCP/lazy/CLS and component <style id="..."> blocks allowed in rendered HTML.
	 *
	 * @var string[]
	 */
	const ALLOWED_STYLE_IDS = array(
		'mad4b-staging-listing-bg-lazy',
		'mad4b-rate-lazy-footprint-v1',
		'mad4b-native-lazy-layout-proof-v1',
		'mad4b-perf-mobile-city-lcp',
		'rate-lab-rate-actions-style',
		'lab-tour-price-presentation-v1',
		'lab-tour-price-card-contrast',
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
		$primary_pt = (string) apply_filters( 'mad4b_scp_presentation_invariants_post_type', get_option( 'mad4b_scp_primary_listing_post_type', '' ) );
		$recent = $primary_pt === '' ? array() : get_posts(
			array(
				'post_type'      => (string) apply_filters( 'mad4b_scp_presentation_invariants_post_type', get_option( 'mad4b_scp_primary_listing_post_type', '' ) ),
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
				? sprintf( 'Query 182 order matches itinerary across %d sampled items.', $checked )
				: sprintf( 'Query 182 order mismatch detected on %d/%d sampled items.', count( $mismatches ), $checked ),
		);
	}

	/**
	 * Fetch rendered homepage HTML and inspect actual emitted <style> tags
	 * (zero false positives from PHP comments or early-returned dormant callbacks).
	 *
	 * @return array
	 */
	private static function check_wp_head_layout_patches() {
		$url      = home_url( '/' );
		$response = wp_remote_get(
			$url,
			array(
				'timeout'     => 30,
				'redirection' => 3,
				'sslverify'   => false,
				'headers'     => array( 'User-Agent' => 'MAD4B-SCP-Invariants-Guard/0.4.249' ),
			)
		);

		if ( is_wp_error( $response ) ) {
			return array(
				'ok'       => false,
				'severity' => 'warning',
				'findings' => array( 'Failed to fetch rendered homepage: ' . $response->get_error_message() ),
				'message'  => 'Could not inspect rendered <style> tags on homepage.',
			);
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$html = (string) wp_remote_retrieve_body( $response );
		if ( 200 !== $code || '' === $html ) {
			return array(
				'ok'       => false,
				'severity' => 'warning',
				'findings' => array( sprintf( 'Homepage returned HTTP %d (bytes=%d).', $code, strlen( $html ) ) ),
				'message'  => sprintf( 'Homepage returned HTTP %d during <style> inspection.', $code ),
			);
		}

		$findings     = array();
		$allowlisted  = 0;
		$style_blocks = 0;

		if ( preg_match_all( '#<style\b([^>]*)>(.*?)</style>#is', $html, $matches, PREG_SET_ORDER ) ) {
			foreach ( $matches as $m ) {
				$style_blocks++;
				$attrs = (string) $m[1];
				$css   = preg_replace( '#/\*.*?\*/#s', '', (string) $m[2] );
				$id    = '';
				if ( preg_match( '/\bid\s*=\s*["\']([^"\']+)["\']/i', $attrs, $im ) ) {
					$id = (string) $im[1];
				}
				if ( 'mad4b-dest-flex-css' === $id ) {
					$findings[] = 'Rendered HTML contains forbidden <style id="mad4b-dest-flex-css"> patch.';
					continue;
				}
				if ( '' !== $id && ( in_array( $id, self::ALLOWED_STYLE_IDS, true ) || preg_match( '/^[a-z0-9]+-seasonal-dynamic-topbar$/i', $id ) ) ) {
					$allowlisted++;
					continue;
				}
				if ( false !== stripos( $css, 'mad4b-dest-flex-css' ) ) {
					$findings[] = sprintf( 'Rendered <style id="%s"> references mad4b-dest-flex-css.', $id ?: '(inline)' );
					continue;
				}
				// Skip Elementor/JetEngine native generated styles; flag only inline mad4b layout !important patches.
				if ( '' !== $id && 0 !== stripos( $id, 'mad4b-' ) && 0 !== stripos( $id, 'shared-' ) && ! preg_match( '/^[a-z0-9]+-(?:dest|layout|listing|grid)-/i', $id ) ) {
					continue;
				}
				if ( false !== stripos( $css, '.jet-listing-grid' ) && false !== stripos( $css, '!important' ) ) {
					$findings[] = sprintf( 'Rendered <style id="%s"> injects !important CSS targeting .jet-listing-grid.', $id ?: '(inline)' );
				}
			}
		}

		$ok = empty( $findings );
		return array(
			'ok'           => $ok,
			'severity'     => 'warning',
			'mode'         => 'rendered_html',
			'http_code'    => $code,
			'style_blocks' => $style_blocks,
			'allowlisted'  => $allowlisted,
			'findings'     => $findings,
			'message'      => $ok
				? sprintf( 'No forbidden rendered <style> layout patches found (%d blocks checked, %d allowlisted).', $style_blocks, $allowlisted )
				: sprintf( 'Detected %d forbidden rendered <style> layout patch(es).', count( $findings ) ),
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
