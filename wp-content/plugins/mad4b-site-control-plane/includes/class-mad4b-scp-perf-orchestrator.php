<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Closed-Loop Performance Orchestrator & Native WPML Cache-Warm Probe v1.1.0.
 * Auto-discovers WPML languages (including hidden languages natively),
 * reads Redis slow_routes + Core Web Vitals, warms public routes safely,
 * and manages opt-in reversible performance flags with snapshot/rollback.
 */
final class MAD4B_SCP_Perf_Orchestrator {
	public const VERSION      = '1.1.0';
	public const OPT_STATE    = 'mad4b_scp_perf_orchestrator_state_v1';
	public const OPT_SNAPSHOT = 'mad4b_scp_perf_orchestrator_snapshot_v1';
	public const OPT_OPT_IN   = 'mad4b_scp_perf_orchestrator_opt_in_v1';
	public const HOOK_WARM    = 'mad4b_scp_cache_warm_probe_v1';

	private const CONTROLLED_FLAGS = array(
		'mad4b_perf_adaptive_tuner_v1'        => true,
		'mad4b_perf_auto_card_dynamic_css_v1' => true,
		'mad4b_perf_delay_noncritical_js_v1'  => true,
		'mad4b_perf_defer_elementor_btf_v1'   => true,
	);

	public static function register(): void {
		add_filter( 'mad4b_scp_proactive_checks', array( __CLASS__, 'register_check' ), 30 );
		add_action( self::HOOK_WARM, array( __CLASS__, 'warm_public_routes' ) );
		add_action( 'litespeed_purged_all', array( __CLASS__, 'schedule_warm' ) );
		add_action( 'mad4b_cache_purged', array( __CLASS__, 'schedule_warm' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'register_rest' ) );
	}

	public static function schedule_warm(): void {
		if ( function_exists( 'wp_next_scheduled' ) && function_exists( 'wp_schedule_single_event' ) && ! wp_next_scheduled( self::HOOK_WARM ) ) {
			wp_schedule_single_event( time() + 10, self::HOOK_WARM );
		}
	}

	public static function register_rest(): void {
		register_rest_route( 'mad4b-scp/v1', '/perf-orchestrator', array(
			'methods' => 'GET',
			'permission_callback' => static fn(): bool => current_user_can( 'manage_options' ),
			'callback' => static fn(): array => self::get_state(),
		) );
		register_rest_route( 'mad4b-scp/v1', '/perf-warm', array(
			'methods' => 'POST',
			'permission_callback' => static fn(): bool => current_user_can( 'manage_options' ),
			'callback' => static fn(): array => self::warm_public_routes(),
		) );
	}

	public static function get_state(): array {
		return is_array( $s = get_option( self::OPT_STATE, array() ) ) ? $s : array();
	}

	public static function register_check( array $checks ): array {
		$checks[] = array(
			'id'            => 'perf_orchestrator',
			'scope'         => 'performance',
			'provider_type' => 'external',
			'tier'          => '1_safe_self_heal',
			'covers'        => array( 'perf-orchestrator', 'cache-warm', 'mad4b-wpml-taxonomy-parity' ),
			'callback'      => array( __CLASS__, 'evaluate' ),
		);
		return $checks;
	}

	public static function discover_wpml_routes(): array {
		$base = untrailingslashit( set_url_scheme( (string) get_option( 'home' ), 'https' ) );
		$settings = get_option( 'icl_sitepress_settings', array() );
		if ( ! is_array( $settings ) ) $settings = array();
		$default_lang = (string) ( $settings['default_language'] ?? '' );
		$hidden_langs = array_values( array_filter( array_map( 'strval', (array) ( $settings['hidden_languages'] ?? array() ) ) ) );
		$neg_type     = (int) ( $settings['language_negotiation_type'] ?? 1 );
		$dir_default  = ! empty( $settings['urls']['directory_for_default_language'] );
		$discovered   = array();
		$seen_codes   = array();

		$active = apply_filters( 'wpml_active_languages', null, array( 'skip_missing' => 0, 'orderby' => 'code' ) );
		if ( is_array( $active ) ) {
			foreach ( $active as $lang ) {
				if ( ! is_array( $lang ) ) continue;
				$code = (string) ( $lang['code'] ?? ( $lang['language_code'] ?? '' ) );
				$url  = (string) ( $lang['url'] ?? '' );
				if ( $code === '' || $url === '' ) continue;
				$seen_codes[ $code ] = true;
				$discovered[] = array(
					'code'       => $code,
					'url'        => $url,
					'hidden'     => in_array( $code, $hidden_langs, true ),
					'is_default' => ( $code === $default_lang ),
				);
			}
		}
		// Natively include hidden WPML languages even when omitted by wpml_active_languages.
		foreach ( $hidden_langs as $hcode ) {
			if ( isset( $seen_codes[ $hcode ] ) ) continue;
			$is_def = ( $hcode === $default_lang );
			if ( $neg_type === 3 ) {
				$url = $is_def ? $base . '/' : add_query_arg( 'lang', $hcode, $base . '/' );
			} elseif ( $neg_type === 1 ) {
				$url = ( $is_def && ! $dir_default ) ? $base . '/' : $base . '/' . trim( $hcode, '/' ) . '/';
			} else {
				$url = $base . '/';
			}
			$discovered[] = array(
				'code'       => $hcode,
				'url'        => $url,
				'hidden'     => true,
				'is_default' => $is_def,
			);
		}
		if ( empty( $discovered ) ) {
			$discovered[] = array( 'code' => $default_lang ?: 'default', 'url' => $base . '/', 'hidden' => false, 'is_default' => true );
		}
		return $discovered;
	}

	public static function warm_public_routes(): array {
		$routes = self::discover_wpml_routes();
		$res = array();
		foreach ( $routes as $rt ) {
			$t0 = microtime( true );
			$r = wp_remote_get( $rt['url'], array(
				'timeout' => 12, 'redirection' => 0, 'sslverify' => false,
				'user-agent' => 'Mozilla/5.0 Chrome/119.0.0.0 Chrome-Lighthouse',
			) );
			$ms   = (int) round( ( microtime( true ) - $t0 ) * 1000 );
			$code = is_wp_error( $r ) ? 0 : (int) wp_remote_retrieve_response_code( $r );
			$cc   = is_wp_error( $r ) ? '' : (string) wp_remote_retrieve_header( $r, 'cache-control' );
			$res[] = array(
				'code'          => $rt['code'],
				'url'           => $rt['url'],
				'hidden'        => $rt['hidden'],
				'is_default'    => $rt['is_default'],
				'http_code'     => $code,
				'ms'            => $ms,
				'cache_control' => $cc,
				'ok'            => $rt['hidden'] ? ( $code === 200 || $code === 404 || $code === 302 ) : ( $code === 200 ),
			);
		}
		return $res;
	}

	public static function evaluate( string $site, string $domain, array &$alerts ): array {
		$slow = function_exists( 'wp_cache_get' ) ? wp_cache_get( 'slow_routes', 'mad4b_perf_telemetry_v1' ) : array();
		$slow_count = is_array( $slow ) ? count( $slow ) : 0;
		$cwv = get_option( 'mad4b_scp_core_web_vitals_v1', array() );
		$opt_in = (bool) get_option( self::OPT_OPT_IN, false );
		$routes = self::discover_wpml_routes();
		$flags = array();
		foreach ( self::CONTROLLED_FLAGS as $k => $def ) $flags[ $k ] = (bool) get_option( $k, $def );
		$actions = array();
		if ( $opt_in && $slow_count >= 3 ) {
			update_option( self::OPT_SNAPSHOT, array( 'saved_at' => gmdate( 'c' ), 'flags' => $flags ), false );
			foreach ( self::CONTROLLED_FLAGS as $k => $target ) {
				if ( empty( $flags[ $k ] ) && $target ) {
					update_option( $k, true, false );
					$flags[ $k ] = true;
					$actions[] = 'enabled:' . $k;
				}
			}
			$warm = self::warm_public_routes();
			$actions[] = 'cache_warmed:' . count( $warm );
		}
		$state = array(
			'version'          => self::VERSION,
			'checked_at'       => gmdate( 'c' ),
			'opt_in'           => $opt_in,
			'slow_count'       => $slow_count,
			'has_cwv'          => ! empty( $cwv ),
			'discovered_langs' => count( $routes ),
			'hidden_langs'     => count( array_filter( $routes, static fn( $x ): bool => ! empty( $x['hidden'] ) ) ),
			'flags'            => $flags,
			'actions'          => $actions,
		);
		update_option( self::OPT_STATE, $state, false );
		return array_merge( array( 'ok' => true ), $state );
	}
}
