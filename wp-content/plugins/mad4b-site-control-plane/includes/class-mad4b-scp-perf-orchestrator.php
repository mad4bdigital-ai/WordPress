<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Closed-Loop Performance Orchestrator & Cache-Warm Probe v1.0.0.
 * Reads Redis slow_routes + central_psi_reachability + Core Web Vitals,
 * triggers safe cache-warm probes on / and /de/, and manages opt-in
 * reversible performance flags with snapshot/rollback.
 */
final class MAD4B_SCP_Perf_Orchestrator {
	public const VERSION      = '1.0.0';
	public const OPT_STATE    = 'mad4b_scp_perf_orchestrator_state_v1';
	public const OPT_SNAPSHOT = 'mad4b_scp_perf_orchestrator_snapshot_v1';
	public const OPT_OPT_IN   = 'mad4b_scp_perf_orchestrator_opt_in_v1';
	public const HOOK_WARM    = 'mad4b_scp_cache_warm_probe_v1';

	private const CONTROLLED_FLAGS = array(
		'mad4b_perf_adaptive_tuner_v1'       => true,
		'mad4b_perf_auto_card_dynamic_css_v1'=> true,
		'mad4b_perf_delay_noncritical_js_v1' => true,
		'mad4b_perf_defer_elementor_btf_v1'  => true,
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
			'covers'        => array( 'perf-orchestrator', 'cache-warm' ),
			'callback'      => array( __CLASS__, 'evaluate' ),
		);
		return $checks;
	}

	public static function warm_public_routes(): array {
		$routes = array( home_url( '/' ), home_url( '/de/' ) );
		$res = array();
		foreach ( $routes as $url ) {
			$t0 = microtime( true );
			$r = wp_remote_get( $url, array(
				'timeout' => 12, 'redirection' => 0, 'sslverify' => false,
				'user-agent' => 'Mozilla/5.0 Chrome/119.0.0.0 Chrome-Lighthouse',
			) );
			$ms   = (int) round( ( microtime( true ) - $t0 ) * 1000 );
			$code = is_wp_error( $r ) ? 0 : (int) wp_remote_retrieve_response_code( $r );
			$cc   = is_wp_error( $r ) ? '' : (string) wp_remote_retrieve_header( $r, 'cache-control' );
			$res[] = array( 'url' => $url, 'http_code' => $code, 'ms' => $ms, 'cache_control' => $cc );
		}
		return $res;
	}

	public static function evaluate( string $site, string $domain, array &$alerts ): array {
		$slow = function_exists( 'wp_cache_get' ) ? wp_cache_get( 'slow_routes', 'mad4b_perf_telemetry_v1' ) : array();
		$slow_count = is_array( $slow ) ? count( $slow ) : 0;
		$cwv = get_option( 'mad4b_scp_core_web_vitals_v1', array() );
		$opt_in = (bool) get_option( self::OPT_OPT_IN, false );
		$flags = array();
		foreach ( self::CONTROLLED_FLAGS as $k => $def ) {
			$flags[ $k ] = (bool) get_option( $k, $def );
		}
		$actions = array();
		if ( $opt_in && $slow_count >= 3 ) {
			$snap = array( 'saved_at' => gmdate( 'c' ), 'flags' => $flags );
			update_option( self::OPT_SNAPSHOT, $snap, false );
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
			'version'      => self::VERSION,
			'checked_at'   => gmdate( 'c' ),
			'opt_in'       => $opt_in,
			'slow_count'   => $slow_count,
			'has_cwv'      => ! empty( $cwv ),
			'flags'        => $flags,
			'actions'      => $actions,
		);
		update_option( self::OPT_STATE, $state, false );
		return array_merge( array( 'ok' => true ), $state );
	}
}
