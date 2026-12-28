<?php
/**
 * Deep per-site optimization planner and safe allowlisted customizer.
 *
 * Introspects active plugin capability surfaces and builds or applies
 * server-mode-agnostic, DB-driven optimization plans with zero hardcoded
 * site/post IDs or hostnames.
 *
 * Exposes:
 *  - REST:      GET  /wp-json/mad4b/v1/optimization-plan
 *               POST /wp-json/mad4b/v1/optimization-plan/apply
 *  - WP-CLI:    wp mad4b optimization-plan [--profile=max|balanced|audit] [--apply] [--format=json|table]
 *  - Abilities: mad4b/site-optimization-plan, mad4b/site-optimization-apply
 */
defined( 'ABSPATH' ) || exit;

final class MAD4B_SCP_Site_Optimization_Planner {
	public const NS      = 'mad4b/v1';
	public const VERSION = '1.0.0';

	/** @var array<string, string> */
	public const ALLOWED_OPTIONS = array(
		'hero-lcp-preload'               => 'mad4b_hero_lcp_preload_v1',
		'device-render-prune'            => 'mad4b_perf_device_render_prune_v1',
		'head-defer-handles'             => 'mad4b_head_defer_handles_v1',
		'head-defer-css-handles'         => 'mad4b_head_defer_css_handles_v1',
		'perf-inline-bg-webp'            => 'mad4b_perf_inline_bg_webp_v1',
		'perf-atf-media-ccss'            => 'mad4b_perf_atf_media_ccss_v1',
		'perf-defer-below-fold-post-css' => 'mad4b_perf_defer_below_fold_post_css_v1',
		'perf-defer-jet-search-css'      => 'mad4b_perf_defer_jet_search_css_v1',
		'perf-lcp-probe'                 => 'mad4b_perf_lcp_probe_v1',
		'elementor-element-cache-ttl'    => 'elementor_element_cache_ttl',
	);

	/** @var array<int, string> */
	public const PROTECTED_OPTIONS = array( 'litespeed.conf.cache-mobile' );

	/** @var array<int, string> */
	public const PROFILES = array( 'audit', 'balanced', 'max' );

	public static function can_manage(): bool {
		return current_user_can( 'manage_options' );
	}

	public static function normalize_profile( string $profile ): string {
		$p = strtolower( trim( $profile ) );
		return in_array( $p, self::PROFILES, true ) ? $p : 'max';
	}

	/** @return array<string, mixed> */
	public static function discover_capabilities(): array {
		$plugins_dir = defined( 'WP_PLUGIN_DIR' ) ? rtrim( WP_PLUGIN_DIR, '/' ) : '';
		$opt_class   = 'MAD4B_Head_LCP_And_Render_Optimizer_V1';
		$guard_class = 'MAD4B_Device_Aware_Render_Guard_V1';
		$audit_class = 'MAD4B_SCP_Perf_Parity_Audit';
		$pol_class   = 'MAD4B_SCP_Site_Policy_Operations';

		$lsc_active  = defined( 'LSCWP_V' ) || class_exists( '\\LiteSpeed\\Conf' );
		$wpml_active = defined( 'ICL_SITEPRESS_VERSION' ) || class_exists( 'SitePress' );
		$elem_active = defined( 'ELEMENTOR_VERSION' ) || class_exists( '\\Elementor\\Plugin' );

		$registered_keys = array();
		if ( class_exists( $pol_class ) && defined( $pol_class . '::DOMAIN_POLICIES' ) ) {
			$all = constant( $pol_class . '::DOMAIN_POLICIES' );
			if ( is_array( $all ) ) {
				foreach ( array_keys( self::ALLOWED_OPTIONS ) as $key ) {
					if ( array_key_exists( $key, $all ) ) {
						$registered_keys[] = $key;
					}
				}
			}
		}

		$mad4b_routes = 0;
		if ( function_exists( 'rest_get_server' ) && did_action( 'rest_api_init' ) ) {
			$server = rest_get_server();
			if ( is_object( $server ) && method_exists( $server, 'get_routes' ) ) {
				foreach ( array_keys( (array) $server->get_routes() ) as $route ) {
					if ( strpos( $route, '/mad4b/v1/' ) === 0 || strpos( $route, '/mad4b-pricing/v1/' ) === 0 ) {
						$mad4b_routes++;
					}
				}
			}
		}

		return array(
			'mad4b_platform' => array(
				'head_lcp_optimizer'         => class_exists( $opt_class ),
				'faint_overlay_mobile_guard' => class_exists( $opt_class ) && method_exists( $opt_class, 'suppress_faint_overlay_bg_on_mobile' ),
				'hero_lcp_resolver'          => class_exists( $opt_class ) && method_exists( $opt_class, 'resolve_hero_lcp_urls' ),
				'defer_handles_api'          => class_exists( $opt_class ) && method_exists( $opt_class, 'defer_handles' ),
				'device_render_guard'        => class_exists( $guard_class ),
				'device_render_guard_ver'    => ( class_exists( $guard_class ) && defined( $guard_class . '::VERSION' ) ) ? (string) constant( $guard_class . '::VERSION' ) : '',
				'cache_coherence_module'     => $plugins_dir !== '' && is_file( $plugins_dir . '/mad4b-platform/modules/cache/000-mad4b-elementor-device-mode-cache.php' ),
			),
			'mad4b_site_control_plane' => array(
				'perf_parity_audit'      => class_exists( $audit_class ),
				'registered_policy_keys' => $registered_keys,
				'registered_policy_cnt'  => count( $registered_keys ),
				'mad4b_rest_routes'      => $mad4b_routes,
			),
			'mad4b_cache_lifecycle'        => array( 'present' => $plugins_dir !== '' && is_dir( $plugins_dir . '/mad4b-cache-lifecycle' ) ),
			'mad4b_litespeed_local_bridge' => array( 'present' => $plugins_dir !== '' && is_dir( $plugins_dir . '/mad4b-litespeed-local-bridge' ) ),
			'elementor'                    => array( 'active' => $elem_active, 'version' => defined( 'ELEMENTOR_VERSION' ) ? (string) ELEMENTOR_VERSION : '' ),
			'wpml'                         => array( 'active' => $wpml_active, 'version' => defined( 'ICL_SITEPRESS_VERSION' ) ? (string) ICL_SITEPRESS_VERSION : '' ),
			'litespeed'                    => array( 'active' => $lsc_active, 'version' => defined( 'LSCWP_V' ) ? (string) LSCWP_V : '', 'cache_mobile' => $lsc_active ? (string) get_option( 'litespeed.conf.cache-mobile', '' ) : 'n/a' ),
		);
	}

	/** @return array<string, string> */
	private static function detect_hero_candidate( array $caps ): array {
		$current = get_option( 'mad4b_hero_lcp_preload_v1', array() );
		if ( is_array( $current ) && ! empty( $current['mobile'] ) ) {
			return array(
				'mobile'  => (string) $current['mobile'],
				'desktop' => (string) ( $current['desktop'] ?? $current['mobile'] ),
			);
		}
		if ( ! empty( $caps['mad4b_platform']['hero_lcp_resolver'] ) ) {
			try {
				$resolved = MAD4B_Head_LCP_And_Render_Optimizer_V1::resolve_hero_lcp_urls();
				if ( is_array( $resolved ) && ! empty( $resolved['mobile'] ) ) {
					return array(
						'mobile'  => (string) $resolved['mobile'],
						'desktop' => (string) ( $resolved['desktop'] ?? $resolved['mobile'] ),
					);
				}
			} catch ( \Throwable $e ) {
				return array();
			}
		}
		return array();
	}

	private static function is_valid_hero_url( string $url ): bool {
		if ( $url === '' ) { return false; }
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		if ( preg_match( '/logo/i', basename( $path ) ) ) { return false; }
		return (bool) preg_match( '/\.(webp|avif)(\?|$)/i', $url );
	}

	/**
	 * @param string               $profile
	 * @param array<string, mixed> $overrides
	 * @return array<string, mixed>
	 */
	public static function build_plan( string $profile = 'max', array $overrides = array() ): array {
		$profile     = self::normalize_profile( $profile );
		$caps        = self::discover_capabilities();
		$actions     = array();
		$lsc_active  = ! empty( $caps['litespeed']['active'] );
		$is_max      = ( $profile === 'max' );
		$is_balanced = ( $profile === 'balanced' );

		$add = static function ( string $key, $current, $target, bool $available, string $reason ) use ( &$actions, $overrides ): void {
			$option = self::ALLOWED_OPTIONS[ $key ] ?? '';
			if ( array_key_exists( $key, $overrides ) ) {
				$target = $overrides[ $key ];
				$reason = 'explicit_override';
			}
			$status = ! $available ? 'unavailable' : ( ( $current === $target ) ? 'aligned' : 'change_recommended' );
			$actions[] = array( 'policy_key' => $key, 'option_name' => $option, 'current' => $current, 'target' => $target, 'status' => $status, 'reason' => $reason );
		};

		$add( 'elementor-element-cache-ttl', (string) get_option( 'elementor_element_cache_ttl', '' ), 'disable', ! empty( $caps['elementor']['active'] ) || ! empty( $caps['mad4b_platform']['device_render_guard'] ), 'Prevents stale cross-device Elementor widget HTML caching.' );

		$prune_curr = (string) get_option( 'mad4b_perf_device_render_prune_v1', '' );
		$add( 'device-render-prune', $prune_curr, ( $is_max || $is_balanced ) ? '1' : $prune_curr, ! empty( $caps['mad4b_platform']['device_render_guard'] ), 'Prunes non-matching desktop/mobile Elementor subtrees server-side.' );

		$defer_curr = get_option( 'mad4b_head_defer_handles_v1', array() );
		$defer_curr = is_array( $defer_curr ) ? array_values( array_unique( $defer_curr ) ) : array();
		$defer_tgt  = $defer_curr;
		if ( ( $is_max || $is_balanced ) && ! empty( $caps['wpml']['active'] ) && ! in_array( 'wpml-browser-redirect', $defer_tgt, true ) ) {
			$defer_tgt[] = 'wpml-browser-redirect';
		}
		sort( $defer_curr ); sort( $defer_tgt );
		$add( 'head-defer-handles', $defer_curr, $defer_tgt, ! empty( $caps['mad4b_platform']['defer_handles_api'] ), 'Eliminates render-blocking head JS (including wpml-browser-redirect).' );

		$opt_on = ! empty( $caps['mad4b_platform']['head_lcp_optimizer'] );
		$v_bg   = (string) get_option( 'mad4b_perf_inline_bg_webp_v1', '' );
		$add( 'perf-inline-bg-webp', $v_bg, ( $is_max || $is_balanced ) ? '1' : $v_bg, $opt_on, 'Rewrites eligible inline CSS backgrounds to WebP/AVIF siblings.' );
		$v_atf = (string) get_option( 'mad4b_perf_atf_media_ccss_v1', '' );
		$add( 'perf-atf-media-ccss', $v_atf, $is_max ? '1' : $v_atf, $opt_on, 'Aligns above-the-fold critical CSS with responsive LCP media.' );
		$v_post = (string) get_option( 'mad4b_perf_defer_below_fold_post_css_v1', '' );
		$add( 'perf-defer-below-fold-post-css', $v_post, $is_max ? '1' : $v_post, $opt_on, 'Defers non-critical below-the-fold Elementor post stylesheets.' );
		$v_jet = (string) get_option( 'mad4b_perf_defer_jet_search_css_v1', '' );
		$add( 'perf-defer-jet-search-css', $v_jet, $is_max ? '1' : $v_jet, $opt_on, 'Defers non-critical JetSearch stylesheet off the initial render path.' );
		$v_prb = (string) get_option( 'mad4b_perf_lcp_probe_v1', '' );
		$add( 'perf-lcp-probe', $v_prb, $is_max ? '1' : $v_prb, $opt_on, 'Enables runtime LCP element discovery diagnostics.' );

		$hero_curr = get_option( 'mad4b_hero_lcp_preload_v1', array() );
		$hero_cand = self::detect_hero_candidate( $caps );
		$hero_ok   = ! empty( $hero_cand['mobile'] ) && self::is_valid_hero_url( (string) $hero_cand['mobile'] );
		$add( 'hero-lcp-preload', is_array( $hero_curr ) ? $hero_curr : array(), $hero_ok ? $hero_cand : ( is_array( $hero_curr ) ? $hero_curr : array() ), $hero_ok, $hero_ok ? 'Pins responsive non-logo WebP/AVIF hero candidate for instant LCP preload.' : 'No verified non-logo WebP/AVIF hero candidate auto-detected; supply explicit override.' );

		$aligned = 0; $changes = 0; $unavail = 0;
		foreach ( $actions as $a ) {
			if ( $a['status'] === 'aligned' ) { $aligned++; }
			elseif ( $a['status'] === 'change_recommended' ) { $changes++; }
			else { $unavail++; }
		}
		return array(
			'site'              => home_url( '/' ),
			'profile'           => $profile,
			'generated_at'      => gmdate( 'c' ),
			'environment'       => array( 'engine' => $lsc_active ? 'litespeed_or_hcdn' : 'nginx_or_other', 'is_ssl' => function_exists( 'is_ssl' ) ? is_ssl() : false, 'php_version' => PHP_VERSION ),
			'capabilities'      => $caps,
			'protected_options' => self::PROTECTED_OPTIONS,
			'summary'           => array( 'total_checks' => count( $actions ), 'aligned_count' => $aligned, 'recommended_changes' => $changes, 'unavailable_count' => $unavail ),
			'actions'           => $actions,
		);
	}

	/**
	 * @param string               $profile
	 * @param array<string, mixed> $overrides
	 * @param bool                 $apply
	 * @return array<string, mixed>
	 */
	public static function apply_plan( string $profile = 'max', array $overrides = array(), bool $apply = false ): array {
		$plan    = self::build_plan( $profile, $overrides );
		$applied = array();
		$skipped = array();
		if ( $plan['profile'] === 'audit' ) { $apply = false; }

		foreach ( $plan['actions'] as $action ) {
			$key    = (string) ( $action['policy_key'] ?? '' );
			$option = (string) ( $action['option_name'] ?? '' );
			$status = (string) ( $action['status'] ?? '' );
			if ( $option === '' || ! array_key_exists( $key, self::ALLOWED_OPTIONS ) || in_array( $option, self::PROTECTED_OPTIONS, true ) ) {
				$skipped[] = array( 'policy_key' => $key, 'reason' => 'not_allowlisted_or_protected' );
				continue;
			}
			if ( $status !== 'change_recommended' ) {
				$skipped[] = array( 'policy_key' => $key, 'reason' => $status );
				continue;
			}
			if ( ! $apply ) {
				$skipped[] = array( 'policy_key' => $key, 'reason' => 'dry_run', 'target' => $action['target'] );
				continue;
			}
			update_option( $option, $action['target'] );
			$applied[] = array( 'policy_key' => $key, 'option_name' => $option, 'value' => $action['target'] );
		}

		$purged = false;
		if ( $apply && ! empty( $applied ) && has_action( 'litespeed_purge_url' ) ) {
			do_action( 'litespeed_purge_url', home_url( '/' ) );
			$purged = true;
		}
		$parity = class_exists( 'MAD4B_SCP_Perf_Parity_Audit' ) ? MAD4B_SCP_Perf_Parity_Audit::evaluate() : null;
		return array(
			'site'           => $plan['site'],
			'profile'        => $plan['profile'],
			'dry_run'        => ! $apply,
			'applied_count'  => count( $applied ),
			'applied'        => $applied,
			'skipped'        => $skipped,
			'targeted_purge' => $purged,
			'parity_after'   => $parity,
		);
	}

	public static function register_rest(): void {
		register_rest_route(
			self::NS,
			'/optimization-plan',
			array(
				'methods'             => 'GET',
				'permission_callback' => array( __CLASS__, 'can_manage' ),
				'args'                => array( 'profile' => array( 'type' => 'string', 'default' => 'max' ) ),
				'callback'            => static fn( \WP_REST_Request $req ) => rest_ensure_response( self::build_plan( (string) ( $req->get_param( 'profile' ) ?: 'max' ) ) ),
			)
		);
		register_rest_route(
			self::NS,
			'/optimization-plan/apply',
			array(
				'methods'             => 'POST',
				'permission_callback' => array( __CLASS__, 'can_manage' ),
				'args'                => array(
					'profile'   => array( 'type' => 'string', 'default' => 'max' ),
					'overrides' => array( 'type' => 'object', 'default' => array() ),
					'apply'     => array( 'type' => 'boolean', 'default' => false ),
				),
				'callback'            => static function ( \WP_REST_Request $req ) {
					$ov = $req->get_param( 'overrides' );
					return rest_ensure_response( self::apply_plan( (string) ( $req->get_param( 'profile' ) ?: 'max' ), is_array( $ov ) ? $ov : array(), (bool) $req->get_param( 'apply' ) ) );
				},
			)
		);
	}

	public static function register_abilities(): void {
		if ( ! function_exists( 'wp_register_ability' ) ) { return; }
		$schema = array( 'type' => 'object', 'additionalProperties' => false, 'properties' => array( 'profile' => array( 'type' => 'string', 'enum' => self::PROFILES ), 'overrides' => array( 'type' => 'object' ) ) );
		wp_register_ability( 'mad4b/site-optimization-plan', array(
			'label' => 'Site Optimization Plan', 'description' => 'Introspect active plugin capabilities and generate a deep per-site performance optimization plan.',
			'category' => 'mad4b-read', 'permission_callback' => array( __CLASS__, 'can_manage' ),
			'meta' => array( 'public' => false, 'show_in_rest' => true, 'mcp' => array( 'public' => false, 'type' => 'tool', 'surface' => 'admin' ), 'annotations' => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ) ),
			'input_schema' => $schema, 'output_schema' => array( 'type' => 'object', 'additionalProperties' => true ),
			'execute_callback' => static fn( $in = array() ) => self::build_plan( is_array( $in ) ? (string) ( $in['profile'] ?? 'max' ) : 'max', ( is_array( $in ) && isset( $in['overrides'] ) && is_array( $in['overrides'] ) ) ? $in['overrides'] : array() ),
		) );
		$apply_schema = $schema;
		$apply_schema['properties']['apply'] = array( 'type' => 'boolean' );
		wp_register_ability( 'mad4b/site-optimization-apply', array(
			'label' => 'Apply Site Optimization Plan', 'description' => 'Safely preview or apply allowlisted per-site performance options with targeted single-URL purge only.',
			'category' => 'mad4b-write', 'permission_callback' => array( __CLASS__, 'can_manage' ),
			'meta' => array( 'public' => false, 'show_in_rest' => true, 'mcp' => array( 'public' => false, 'type' => 'tool', 'surface' => 'admin' ), 'annotations' => array( 'readonly' => false, 'destructive' => false, 'idempotent' => true ) ),
			'input_schema' => $apply_schema, 'output_schema' => array( 'type' => 'object', 'additionalProperties' => true ),
			'execute_callback' => static fn( $in = array() ) => self::apply_plan( is_array( $in ) ? (string) ( $in['profile'] ?? 'max' ) : 'max', ( is_array( $in ) && isset( $in['overrides'] ) && is_array( $in['overrides'] ) ) ? $in['overrides'] : array(), is_array( $in ) && ! empty( $in['apply'] ) ),
		) );
	}

	public static function register_cli(): void {
		if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) { return; }
		\WP_CLI::add_command( 'mad4b optimization-plan', static function ( array $args, array $assoc_args ): void {
			$profile = isset( $assoc_args['profile'] ) ? (string) $assoc_args['profile'] : 'max';
			$apply   = ! empty( $assoc_args['apply'] );
			$format  = isset( $assoc_args['format'] ) ? (string) $assoc_args['format'] : 'json';
			$res     = $apply ? self::apply_plan( $profile, array(), true ) : self::build_plan( $profile );
			if ( $format === 'table' && isset( $res['actions'] ) && is_array( $res['actions'] ) ) {
				$rows = array();
				foreach ( $res['actions'] as $a ) {
					$rows[] = array( 'policy_key' => $a['policy_key'], 'status' => $a['status'], 'current' => wp_json_encode( $a['current'] ), 'target' => wp_json_encode( $a['target'] ) );
				}
				\WP_CLI\Utils\format_items( 'table', $rows, array( 'policy_key', 'status', 'current', 'target' ) );
				return;
			}
			\WP_CLI::line( wp_json_encode( $res, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) );
		} );
	}

	public static function boot(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'register_rest' ) );
		add_action( 'wp_abilities_api_init', array( __CLASS__, 'register_abilities' ) );
		self::register_cli();
	}
}

MAD4B_SCP_Site_Optimization_Planner::boot();
