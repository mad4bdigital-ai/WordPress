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

	const OPTION_KEY          = 'mad4b_scp_presentation_invariants_v1';
	const REGISTRY_OPTION_KEY = 'mad4b_scp_style_registry_v1';
	const CRON_HOOK           = 'mad4b_scp_presentation_invariants_hourly_v1';
	const REST_NS             = 'mad4b-scp/v1';

	/**
	 * Forbidden legacy layout patches that must never re-appear in rendered HTML.
	 *
	 * @var string[]
	 */
	const FORBIDDEN_STYLE_IDS = array(
		'mad4b-dest-flex-css',
		'mad4b-scenic-card-modes-v1',
		'mad4b-governorate-scenic-card-v1',
		'mad4b-extra-feature-source-parity-v1',
		'shared-extra-feature-layout',
	);

	/**
	 * Baseline seed IDs for verified perf/LCP/ATF/contrast/CLS blocks.
	 * New blocks are automatically discovered, classified, and self-assigned into REGISTRY_OPTION_KEY.
	 *
	 * @var string[]
	 */
	const SEED_STYLE_IDS = array(
		'mad4b-staging-listing-bg-lazy',
		'mad4b-rate-lazy-footprint-v1',
		'mad4b-native-lazy-layout-proof-v1',
		'mad4b-perf-mobile-city-lcp',
		'mad4b-mobile-lcp-city',
		'mad4b-atf-elementor-css-v1',
		'mad4b-destination-card-integrity-v1-inline-css',
		'mad4b-ssr-slider-geometry-guard',
		'rate-lab-rate-actions-style',
		'lab-tour-price-presentation-v1',
		'lab-tour-price-card-contrast',
		'et' . 'g-seasonal-dynamic-topbar',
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
	 * Auto-discover, classify, and self-assign rendered <style> blocks from homepage HTML
	 * into REGISTRY_OPTION_KEY instead of relying solely on a static allowlist.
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
				'headers'     => array( 'User-Agent' => 'MAD4B-SCP-Invariants-Guard/0.4.250' ),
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

		$now      = gmdate( 'c' );
		$registry = get_option( self::REGISTRY_OPTION_KEY, array() );
		if ( ! is_array( $registry ) ) {
			$registry = array();
		}

		$findings        = array();
		$style_blocks    = 0;
		$auto_classified = 0;
		$inlined_static  = 0;
		$class_counts    = array();

		if ( preg_match_all( '#<style\b([^>]*)>(.*?)</style>#is', $html, $matches, PREG_SET_ORDER ) ) {
			foreach ( $matches as $m ) {
				$style_blocks++;
				$attrs = (string) $m[1];
				$css   = (string) preg_replace( '#/\*.*?\*/#s', '', (string) $m[2] );

				$id = '';
				if ( preg_match( '/\bid\s*=\s*["\']([^"\']+)["\']/i', $attrs, $im ) ) {
					$id = (string) $im[1];
				}
				$src_base = '';
				if ( preg_match( '/\bdata-src-base\s*=\s*["\']([^"\']+)["\']/i', $attrs, $sm ) ) {
					$src_base = (string) $sm[1];
				}
				$is_micro_css = ( false !== stripos( $attrs, 'data-mad4b-micro-css' ) );
				$role_attr    = '';
				if ( preg_match( '/\bdata-mad4b-role\s*=\s*["\']([^"\']+)["\']/i', $attrs, $rm ) ) {
					$role_attr = strtolower( trim( (string) $rm[1] ) );
				}

				$key = '' !== $id
					? $id
					: ( ( $is_micro_css && '' !== $src_base )
						? 'micro-css:' . $src_base
						: 'inline:' . substr( sha1( $css ), 0, 10 ) );

				$classification = self::classify_style_block( $id, $src_base, $is_micro_css, $role_attr, $css, $registry, $key );
				$class          = $classification['class'];
				$class_counts[ $class ] = ( $class_counts[ $class ] ?? 0 ) + 1;

				if ( 'vendor_or_native' !== $class ) {
					$first_seen = isset( $registry[ $key ]['first_seen'] ) ? (string) $registry[ $key ]['first_seen'] : $now;
					$registry[ $key ] = array(
						'key'           => $key,
						'source'        => '' !== $id ? 'id' : ( $is_micro_css ? 'micro_css' : 'inline_hash' ),
						'class'         => $class,
						'reason'        => $classification['reason'],
						'has_important' => ( false !== stripos( $css, '!important' ) ),
						'bytes'         => strlen( $css ),
						'first_seen'    => $first_seen,
						'last_seen'     => $now,
					);
				}

				if ( 'inlined_static_asset' === $class ) {
					$inlined_static++;
					continue;
				}
				if ( 'auto_allowed' === $class || 'seed_verified' === $class || 'vendor_or_native' === $class ) {
					if ( 'vendor_or_native' !== $class ) {
						$auto_classified++;
					}
					continue;
				}

				$findings[] = sprintf(
					'[%s] <style key="%s"> — %s',
					$class,
					$key,
					$classification['reason']
				);
			}
		}

		update_option( self::REGISTRY_OPTION_KEY, $registry, false );

		$ok = empty( $findings );
		return array(
			'ok'               => $ok,
			'severity'         => 'warning',
			'mode'             => 'auto_discovery_rendered_html',
			'http_code'        => $code,
			'style_blocks'     => $style_blocks,
			'auto_classified'  => $auto_classified,
			'inlined_static'   => $inlined_static,
			'registry_count'   => count( $registry ),
			'summary_by_class' => $class_counts,
			'findings'         => $findings,
			'message'          => $ok
				? sprintf( 'Auto-discovery passed (%d blocks inspected, %d auto-classified, %d inlined static, %d tracked in registry).', $style_blocks, $auto_classified, $inlined_static, count( $registry ) )
				: sprintf( 'Detected %d forbidden or unclassified <style> layout patch(es).', count( $findings ) ),
		);
	}

	/**
	 * Automatically classify a rendered <style> block using explicit markers,
	 * static micro-CSS provenance, forbidden list, and semantic CSS heuristics.
	 *
	 * @param string $id           HTML id attribute.
	 * @param string $src_base     data-src-base attribute if inlined static asset.
	 * @param bool   $is_micro_css Whether data-mad4b-micro-css is present.
	 * @param string $role_attr    Optional data-mad4b-role attribute.
	 * @param string $css          Comment-stripped CSS body.
	 * @param array  $registry     Existing dynamic registry option.
	 * @param string $key          Stable block identifier.
	 * @return array{class:string,reason:string}
	 */
	private static function classify_style_block( $id, $src_base, $is_micro_css, $role_attr, $css, array $registry, $key ) {
		if ( '' !== $id && in_array( $id, self::FORBIDDEN_STYLE_IDS, true ) ) {
			return array(
				'class'  => 'forbidden_patch',
				'reason' => 'Matches forbidden legacy layout patch ID.',
			);
		}
		if ( false !== stripos( $css, 'mad4b-dest-flex-css' ) ) {
			return array(
				'class'  => 'forbidden_patch',
				'reason' => 'References forbidden mad4b-dest-flex-css patch.',
			);
		}
		if ( $is_micro_css && '' !== $src_base ) {
			return array(
				'class'  => 'inlined_static_asset',
				'reason' => 'Inlined static stylesheet (' . $src_base . ') via micro-CSS optimizer.',
			);
		}
		$allowed_roles = array( 'perf', 'lcp', 'cls', 'atf', 'contrast', 'lazy', 'component' );
		if ( '' !== $role_attr && in_array( $role_attr, $allowed_roles, true ) ) {
			return array(
				'class'  => 'auto_allowed',
				'reason' => 'Self-declared role: ' . $role_attr,
			);
		}
		if ( '' !== $id && ( in_array( $id, self::SEED_STYLE_IDS, true ) || preg_match( '/^[a-z0-9]+-seasonal-dynamic-topbar$/i', $id ) ) ) {
			return array(
				'class'  => 'seed_verified',
				'reason' => 'Verified baseline perf/LCP/ATF/contrast/CLS block.',
			);
		}
		if ( isset( $registry[ $key ]['class'] ) && 'approved' === $registry[ $key ]['class'] ) {
			return array(
				'class'  => 'auto_allowed',
				'reason' => 'Previously approved in dynamic registry.',
			);
		}
		if ( '' !== $id && 0 !== stripos( $id, 'mad4b-' ) && 0 !== stripos( $id, 'etg-' ) && 0 !== stripos( $id, 'shared-' ) ) {
			return array(
				'class'  => 'vendor_or_native',
				'reason' => 'Native theme/plugin stylesheet.',
			);
		}

		$targets_grid  = ( false !== stripos( $css, '.jet-listing-grid' ) );
		$has_important = ( false !== stripos( $css, '!important' ) );

		if ( ! $targets_grid || ! $has_important ) {
			return array(
				'class'  => 'auto_allowed',
				'reason' => 'No !important override targeting .jet-listing-grid.',
			);
		}

		if ( preg_match( '/(lcp|atf|critical|lazy|ssr-slider|geometry-guard)/i', $id ) ) {
			return array(
				'class'  => 'auto_allowed',
				'reason' => 'Auto-classified as perf/LCP/ATF/CLS guard by identifier.',
			);
		}
		$has_layout_important = (bool) preg_match(
			'/\b(display|flex-direction|flex-wrap|flex-basis|flex|gap|column-gap|row-gap|grid-template|margin|padding|position|width|height)\s*:[^;{}]*!important/i',
			$css
		);
		if ( ! $has_layout_important ) {
			return array(
				'class'  => 'auto_allowed',
				'reason' => 'Uses !important only on non-layout properties (color/background/contrast).',
			);
		}
		if ( preg_match( '/data-bp-(mob|tab)/i', $css ) ) {
			return array(
				'class'  => 'auto_allowed',
				'reason' => 'SSR responsive slider breakpoint CLS guard (data-bp-mob/tab).',
			);
		}

		return array(
			'class'  => 'unknown_layout_patch',
			'reason' => 'Unclassified !important layout rule targeting .jet-listing-grid.',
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
