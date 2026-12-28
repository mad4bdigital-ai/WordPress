<?php
/**
 * Read-only fleet performance, device-parity, and LCP invariant audit.
 *
 * Exposes:
 *  - REST:    GET /wp-json/mad4b/v1/perf-parity
 *  - WP-CLI:  wp mad4b perf-parity [--format=json|table]
 *  - Ability: mad4b/perf-parity-audit
 */
defined( 'ABSPATH' ) || exit;

final class MAD4B_SCP_Perf_Parity_Audit {
	public const NS = 'mad4b/v1';

	public static function can_manage(): bool {
		return current_user_can( 'manage_options' );
	}

	/** @return array<string, mixed> */
	public static function evaluate(): array {
		global $wpdb;

		$checks = array();

		// 1. Elementor element cache TTL must resolve to 'disable' for device-aware pruning.
		$ttl_effective = get_option( 'elementor_element_cache_ttl', '' );
		$ecache_rows   = isset( $wpdb ) ? (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = '_elementor_element_cache'" ) : -1;
		$checks['elementor_element_cache'] = array(
			'ok'        => ( (string) $ttl_effective === 'disable' && $ecache_rows === 0 ),
			'ttl'       => (string) $ttl_effective,
			'cache_rows' => $ecache_rows,
		);

		// 2. Device-aware render guard must be loaded and >= 1.2.0.
		$guard_loaded = class_exists( 'MAD4B_Device_Aware_Render_Guard_V1' );
		$guard_ver    = ( $guard_loaded && defined( 'MAD4B_Device_Aware_Render_Guard_V1::VERSION' ) )
			? (string) MAD4B_Device_Aware_Render_Guard_V1::VERSION
			: '';
		$checks['device_render_guard'] = array(
			'ok'      => ( $guard_loaded && version_compare( $guard_ver, '1.2.0', '>=' ) ),
			'loaded'  => $guard_loaded,
			'version' => $guard_ver,
		);

		// 3. Faint-overlay mobile LCP guard must exist on the head/LCP optimizer.
		$opt_loaded = class_exists( 'MAD4B_Head_LCP_And_Render_Optimizer_V1' );
		$has_faint  = $opt_loaded && method_exists( 'MAD4B_Head_LCP_And_Render_Optimizer_V1', 'suppress_faint_overlay_bg_on_mobile' );
		$checks['faint_overlay_lcp_guard'] = array(
			'ok'        => $has_faint,
			'available' => $has_faint,
		);

		// 4. wpml-browser-redirect must be deferred (prevents head render-blocking JS).
		$defer_handles = ( $opt_loaded && method_exists( 'MAD4B_Head_LCP_And_Render_Optimizer_V1', 'defer_handles' ) )
			? MAD4B_Head_LCP_And_Render_Optimizer_V1::defer_handles()
			: array();
		$wpml_deferred = in_array( 'wpml-browser-redirect', $defer_handles, true );
		$checks['wpml_browser_redirect_deferred'] = array(
			'ok'       => $wpml_deferred,
			'deferred' => $wpml_deferred,
			'handles'  => array_values( $defer_handles ),
		);

		// 5. Hero LCP preload option must be configured and avoid raw logo/heavy non-WebP assets.
		$lcp_opt  = get_option( 'mad4b_hero_lcp_preload_v1', array() );
		$mob_url  = is_array( $lcp_opt ) ? trim( (string) ( $lcp_opt['mobile'] ?? '' ) ) : '';
		$desk_url = is_array( $lcp_opt ) ? trim( (string) ( $lcp_opt['desktop'] ?? '' ) ) : '';
		$is_logo  = ( $mob_url !== '' && (bool) preg_match( '/logo/i', basename( (string) wp_parse_url( $mob_url, PHP_URL_PATH ) ) ) );
		$is_webp  = ( $mob_url !== '' && (bool) preg_match( '/\.(webp|avif)(\?|$)/i', $mob_url ) );
		$mob_bytes = -1;
		if ( $mob_url !== '' && defined( 'WP_CONTENT_DIR' ) ) {
			$path = (string) wp_parse_url( $mob_url, PHP_URL_PATH );
			if ( strpos( $path, '/wp-content/' ) === 0 ) {
				$disk = rtrim( WP_CONTENT_DIR, '/' ) . substr( $path, strlen( '/wp-content' ) );
				if ( is_file( $disk ) ) {
					$mob_bytes = (int) filesize( $disk );
				}
			}
		}
		$checks['hero_lcp_preload'] = array(
			'ok'           => ( $mob_url !== '' && ! $is_logo && $is_webp && ( $mob_bytes < 0 || $mob_bytes <= 102400 ) ),
			'mobile_url'   => $mob_url,
			'desktop_url'  => $desk_url,
			'mobile_bytes' => $mob_bytes,
			'is_webp'      => $is_webp,
			'is_logo'      => $is_logo,
		);

		// 6. Cache parity snapshot (read-only).
		$lsc_active = defined( 'LSCWP_V' ) || class_exists( '\\LiteSpeed\\Conf' );
		$lsc_mobile = $lsc_active ? (string) get_option( 'litespeed.conf.cache-mobile', '' ) : 'n/a';
		$checks['cache_parity'] = array(
			'ok'           => true,
			'engine'       => $lsc_active ? 'litespeed' : 'nginx_or_other',
			'cache_mobile' => $lsc_mobile,
		);

		$all_ok = true;
		foreach ( $checks as $c ) {
			if ( empty( $c['ok'] ) ) {
				$all_ok = false;
				break;
			}
		}

		return array(
			'site'       => home_url( '/' ),
			'ok'         => $all_ok,
			'checked_at' => gmdate( 'c' ),
			'checks'     => $checks,
		);
	}

	public static function register_rest(): void {
		register_rest_route(
			self::NS,
			'/perf-parity',
			array(
				'methods'             => 'GET',
				'permission_callback' => array( __CLASS__, 'can_manage' ),
				'callback'            => static fn() => rest_ensure_response( self::evaluate() ),
			)
		);
	}

	public static function register_abilities(): void {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}
		wp_register_ability(
			'mad4b/perf-parity-audit',
			array(
				'label'               => 'Performance & Device Parity Audit',
				'description'         => 'Read-only audit of Elementor cache TTL, device-aware render guard, faint-overlay mobile LCP guard, deferred WPML redirect JS, and responsive WebP hero LCP preload.',
				'category'            => 'mad4b-read',
				'permission_callback' => array( __CLASS__, 'can_manage' ),
				'meta'                => array(
					'public'       => false,
					'show_in_rest' => true,
					'mcp'          => array( 'public' => false, 'type' => 'tool', 'surface' => 'admin' ),
					'annotations'  => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ),
				),
				'input_schema'        => array( 'type' => 'object', 'additionalProperties' => false ),
				'output_schema'       => array( 'type' => 'object', 'additionalProperties' => true ),
				'execute_callback'    => static fn() => self::evaluate(),
			)
		);
	}

	public static function register_cli(): void {
		if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
			return;
		}
		\WP_CLI::add_command(
			'mad4b perf-parity',
			static function ( array $args, array $assoc_args ): void {
				$report = self::evaluate();
				$format = isset( $assoc_args['format'] ) ? (string) $assoc_args['format'] : 'json';
				if ( $format === 'table' ) {
					$rows = array();
					foreach ( $report['checks'] as $k => $v ) {
						$rows[] = array(
							'check'  => $k,
							'status' => ! empty( $v['ok'] ) ? 'PASS' : 'WARN',
							'detail' => wp_json_encode( $v ),
						);
					}
					\WP_CLI\Utils\format_items( 'table', $rows, array( 'check', 'status', 'detail' ) );
					return;
				}
				\WP_CLI::line( wp_json_encode( $report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) );
			}
		);
	}

	public static function boot(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'register_rest' ) );
		add_action( 'wp_abilities_api_init', array( __CLASS__, 'register_abilities' ) );
		self::register_cli();
	}
}

MAD4B_SCP_Perf_Parity_Audit::boot();
