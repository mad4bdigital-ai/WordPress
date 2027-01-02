<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Closed-Loop Performance Orchestrator & Native WPML Staggered Cache-Warm Probe v1.2.0.
 * Auto-discovers WPML languages (including hidden languages natively),
 * warms public routes asynchronously one language per cron tick (30s timeout),
 * reads Redis slow_routes + Core Web Vitals, and manages opt-in reversible performance flags.
 */
final class MAD4B_SCP_Perf_Orchestrator {
	public const VERSION              = '1.2.0';
	public const OPT_STATE            = 'mad4b_scp_perf_orchestrator_state_v1';
	public const OPT_SNAPSHOT         = 'mad4b_scp_perf_orchestrator_snapshot_v1';
	public const OPT_OPT_IN           = 'mad4b_scp_perf_orchestrator_opt_in_v1';
	public const OPT_WARM_QUEUE       = 'mad4b_scp_perf_warm_queue_v1';
	public const HOOK_WARM            = 'mad4b_scp_cache_warm_probe_v1';
	public const HOOK_WARM_TICK       = 'mad4b_scp_cache_warm_tick_v1';
	public const WARM_TIMEOUT_SECONDS = 30;
	public const TICK_DELAY_SECONDS   = 5;

	private const CONTROLLED_FLAGS = array(
		'mad4b_perf_adaptive_tuner_v1'        => true,
		'mad4b_perf_auto_card_dynamic_css_v1' => true,
		'mad4b_perf_delay_noncritical_js_v1'  => true,
		'mad4b_perf_defer_elementor_btf_v1'   => true,
	);

	public static function register(): void {
		add_filter( 'mad4b_scp_proactive_checks', array( __CLASS__, 'register_check' ), 30 );
		add_action( self::HOOK_WARM, array( __CLASS__, 'warm_public_routes' ) );
		add_action( self::HOOK_WARM_TICK, array( __CLASS__, 'run_warm_tick' ) );
		add_action( 'litespeed_purged_all', array( __CLASS__, 'schedule_warm' ) );
		add_action( 'mad4b_cache_purged', array( __CLASS__, 'schedule_warm' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'register_rest' ) );
	}

	public static function schedule_warm(): void {
		self::enqueue_warm_queue();
	}

	public static function get_warm_queue(): array {
		$q = get_option( self::OPT_WARM_QUEUE, array() );
		return is_array( $q ) ? $q : array();
	}

	public static function enqueue_warm_queue( array $routes = array() ): array {
		$routes = ! empty( $routes ) ? array_values( $routes ) : self::discover_wpml_routes();
		$now    = gmdate( 'c' );
		$queue  = array(
			'mode'            => 'async_staggered',
			'timeout_seconds' => self::WARM_TIMEOUT_SECONDS,
			'created_at'      => $now,
			'updated_at'      => $now,
			'finished_at'     => '',
			'queued'          => count( $routes ),
			'pending'         => $routes,
			'results'         => array(),
			'completed'       => empty( $routes ),
		);
		update_option( self::OPT_WARM_QUEUE, $queue, false );
		if ( ! empty( $routes ) && function_exists( 'wp_next_scheduled' ) && function_exists( 'wp_schedule_single_event' ) && ! wp_next_scheduled( self::HOOK_WARM_TICK ) ) {
			wp_schedule_single_event( time() + self::TICK_DELAY_SECONDS, self::HOOK_WARM_TICK );
		}
		return $queue;
	}

	public static function warm_single_route( array $rt, int $timeout = self::WARM_TIMEOUT_SECONDS ): array {
		$t0 = microtime( true );
		$r  = wp_remote_get( $rt['url'], array(
			'timeout'     => max( 5, $timeout ),
			'redirection' => 0,
			'sslverify'   => false,
			'user-agent'  => 'Mozilla/5.0 Chrome/119.0.0.0 Chrome-Lighthouse',
		) );
		$ms   = (int) round( ( microtime( true ) - $t0 ) * 1000 );
		$code = is_wp_error( $r ) ? 0 : (int) wp_remote_retrieve_response_code( $r );
		$cc   = is_wp_error( $r ) ? '' : (string) wp_remote_retrieve_header( $r, 'cache-control' );
		$hidden = ! empty( $rt['hidden'] );
		return array(
			'code'          => (string) ( $rt['code'] ?? '' ),
			'url'           => (string) ( $rt['url'] ?? '' ),
			'hidden'        => $hidden,
			'is_default'    => ! empty( $rt['is_default'] ),
			'http_code'     => $code,
			'ms'            => $ms,
			'cache_control' => $cc,
			'ok'            => $hidden ? ( $code === 200 || $code === 404 || $code === 302 ) : ( $code === 200 ),
			'warmed_at'     => gmdate( 'c' ),
		);
	}

	public static function run_warm_tick(): array {
		$queue   = self::get_warm_queue();
		$pending = isset( $queue['pending'] ) && is_array( $queue['pending'] ) ? array_values( $queue['pending'] ) : array();
		$results = isset( $queue['results'] ) && is_array( $queue['results'] ) ? array_values( $queue['results'] ) : array();
		if ( empty( $pending ) ) {
			$queue['pending']     = array();
			$queue['results']     = $results;
			$queue['completed']   = true;
			$queue['updated_at']  = gmdate( 'c' );
			$queue['finished_at'] = ! empty( $queue['finished_at'] ) ? $queue['finished_at'] : gmdate( 'c' );
			update_option( self::OPT_WARM_QUEUE, $queue, false );
			return array( 'completed' => true, 'remaining' => 0, 'tick' => null );
		}

		$next = array_shift( $pending );
		$tick = is_array( $next ) ? self::warm_single_route( $next, self::WARM_TIMEOUT_SECONDS ) : null;
		if ( is_array( $tick ) ) {
			$results[] = $tick;
		}
		$done = empty( $pending );
		$queue['mode']            = 'async_staggered';
		$queue['timeout_seconds'] = self::WARM_TIMEOUT_SECONDS;
		$queue['pending']         = $pending;
		$queue['results']         = $results;
		$queue['completed']       = $done;
		$queue['updated_at']      = gmdate( 'c' );
		if ( $done ) {
			$queue['finished_at'] = gmdate( 'c' );
		}
		update_option( self::OPT_WARM_QUEUE, $queue, false );

		if ( ! $done && function_exists( 'wp_next_scheduled' ) && function_exists( 'wp_schedule_single_event' ) && ! wp_next_scheduled( self::HOOK_WARM_TICK ) ) {
			wp_schedule_single_event( time() + self::TICK_DELAY_SECONDS, self::HOOK_WARM_TICK );
		}
		return array(
			'completed' => $done,
			'remaining' => count( $pending ),
			'tick'      => $tick,
		);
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
			'callback' => static function ( $request ): array {
				$sync = is_object( $request ) && method_exists( $request, 'get_param' ) ? (bool) $request->get_param( 'sync' ) : false;
				return self::warm_public_routes( $sync );
			},
		) );
		register_rest_route( 'mad4b-scp/v1', '/perf-warm-queue', array(
			'methods' => 'GET',
			'permission_callback' => static fn(): bool => current_user_can( 'manage_options' ),
			'callback' => static fn(): array => self::get_warm_queue(),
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

	public static function warm_public_routes( bool $sync = false ): array {
		$routes = self::discover_wpml_routes();
		if ( ! $sync ) {
			return self::enqueue_warm_queue( $routes );
		}
		$res = array();
		foreach ( $routes as $rt ) {
			$res[] = self::warm_single_route( $rt, self::WARM_TIMEOUT_SECONDS );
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
			$queued = self::warm_public_routes( false );
			$actions[] = 'cache_warm_queued:' . (int) ( $queued['queued'] ?? 0 );
		}
		$queue = self::get_warm_queue();
		$state = array(
			'version'              => self::VERSION,
			'checked_at'           => gmdate( 'c' ),
			'opt_in'               => $opt_in,
			'slow_count'           => $slow_count,
			'has_cwv'              => ! empty( $cwv ),
			'discovered_langs'     => count( $routes ),
			'hidden_langs'         => count( array_filter( $routes, static fn( $x ): bool => ! empty( $x['hidden'] ) ) ),
			'warm_timeout_seconds' => self::WARM_TIMEOUT_SECONDS,
			'warm_queue_pending'   => isset( $queue['pending'] ) && is_array( $queue['pending'] ) ? count( $queue['pending'] ) : 0,
			'flags'                => $flags,
			'actions'              => $actions,
		);
		update_option( self::OPT_STATE, $state, false );
		return array_merge( array( 'ok' => true ), $state );
	}
}
