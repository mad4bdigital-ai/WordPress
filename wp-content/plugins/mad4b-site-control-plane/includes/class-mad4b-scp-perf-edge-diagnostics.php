<?php
/**
 * MAD4B SCP Perf & Edge Diagnostics REST Surface.
 *
 * Unifies live Mobile/Desktop HTML+DOM+CSS+JS probing, entity-labeled ATF
 * Elementor template breakdown, edge Cache-Control coherence checks,
 * MU-plugin policy parity status, and safe locale cache warming under
 * /wp-json/mad4b-scp/v1/perf-edge/*.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'MAD4B_SCP_Perf_Edge_Diagnostics', false ) ) {
	final class MAD4B_SCP_Perf_Edge_Diagnostics {
		public const NS = 'mad4b-scp/v1';

		public const MOB_UA = 'Mozilla/5.0 (Linux; Android 11; moto g power (2022)) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/119.0.0.0 Mobile Safari/537.36';
		public const DSK_UA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36';

		/** @var string[] */
		public const POLICY_OPTIONS = array(
			'mad4b_atf_css_policy_v1',
			'mad4b_media_payload_guard_v1',
			'mad4b_perf_js_keep_sync_v1',
			'mad4b_perf_css_keep_sync_v1',
			'mad4b_perf_js_force_defer_v1',
			'mad4b_perf_header_lazy_classes_v1',
			'mad4b_a11y_contrast_guard_v1',
			'mad4b_a11y_guard_v1',
			'mad4b_perf_css_coalesce_v1',
			'mad4b_perf_css_defer_head_v1',
			'mad4b_perf_css_desktop_atf_sync_v1',
			'mad4b_perf_css_externalize_static_v1',
			'mad4b_perf_css_hoist_body_v1',
			'mad4b_perf_css_layout_opt_v1',
			'mad4b_perf_css_state_hide_guard_v1',
			'mad4b_perf_js_auto_defer_v1',
			'mad4b_perf_js_desktop_atf_sync_v1',
			'mad4b_perf_js_inline_dep_guard_v1',
			'mad4b_perf_single_lcp_v1',
			'mad4b_psi_hygiene_guard_v1',
		);

		public static function init(): void {
			add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ), 40 );
		}

		public static function can_access(): bool {
			return current_user_can( 'manage_options' );
		}

		public static function register_routes(): void {
			register_rest_route(
				self::NS,
				'/perf-edge/live-probe',
				array(
					'methods'             => 'GET',
					'callback'            => array( __CLASS__, 'rest_live_probe' ),
					'permission_callback' => array( __CLASS__, 'can_access' ),
				)
			);
			register_rest_route(
				self::NS,
				'/perf-edge/coherence-probe',
				array(
					'methods'             => 'GET',
					'callback'            => array( __CLASS__, 'rest_coherence_probe' ),
					'permission_callback' => array( __CLASS__, 'can_access' ),
				)
			);
			register_rest_route(
				self::NS,
				'/perf-edge/mu-policy-status',
				array(
					'methods'             => 'GET',
					'callback'            => array( __CLASS__, 'rest_mu_policy_status' ),
					'permission_callback' => array( __CLASS__, 'can_access' ),
				)
			);
			register_rest_route(
				self::NS,
				'/perf-edge/warm-locales',
				array(
					'methods'             => 'POST',
					'callback'            => array( __CLASS__, 'rest_warm_locales' ),
					'permission_callback' => array( __CLASS__, 'can_access' ),
				)
			);
			register_rest_route(
				self::NS,
				'/perf-edge/runtime-telemetry',
				array(
					'methods'             => 'GET',
					'callback'            => array( __CLASS__, 'rest_runtime_telemetry' ),
					'permission_callback' => array( __CLASS__, 'can_access' ),
				)
			);
			register_rest_route(
				self::NS,
				'/perf-edge/cwv-audit',
				array(
					'methods'             => 'GET',
					'callback'            => array( __CLASS__, 'rest_cwv_audit' ),
					'permission_callback' => array( __CLASS__, 'can_access' ),
					'args'                => array(
						'path'   => array( 'type' => 'string', 'required' => false, 'default' => '/' ),
						'device' => array( 'type' => 'string', 'required' => false, 'default' => 'mobile' ),
					),
				)
			);
			register_rest_route(
				self::NS,
				'/perf-edge/purge-exact',
				array(
					'methods'             => 'POST',
					'callback'            => array( __CLASS__, 'rest_purge_exact' ),
					'permission_callback' => array( __CLASS__, 'can_access' ),
					'args'                => array(
						'path'    => array( 'type' => 'string', 'required' => true ),
						'device'  => array( 'type' => 'string', 'required' => false, 'default' => 'mobile' ),
						'dry_run' => array( 'type' => 'boolean', 'required' => false, 'default' => true ),
					),
				)
			);
		}

		public static function rest_runtime_telemetry(): \WP_REST_Response {
			$load = function_exists( 'sys_getloadavg' ) ? sys_getloadavg() : array();
			$crons = function_exists( '_get_cron_array' ) ? _get_cron_array() : array();
			$hook_counts = array();
			foreach ( (array) $crons as $hooks ) {
				foreach ( (array) $hooks as $h => $arr ) {
					$hook_counts[ $h ] = ( $hook_counts[ $h ] ?? 0 ) + count( (array) $arr );
				}
			}
			arsort( $hook_counts );
			$slowlog = '/tmp/mad4b-staging-php-fpm-slow.log';
			return new \WP_REST_Response(
				array(
					'ok'                       => true,
					'load_avg'                 => is_array( $load ) ? $load : array(),
					'php_memory_mb'            => round( memory_get_usage( true ) / 1048576, 2 ),
					'php_peak_mb'              => round( memory_get_peak_usage( true ) / 1048576, 2 ),
					'ext_object_cache'         => wp_using_ext_object_cache(),
					'slowlog_bytes'            => is_file( $slowlog ) ? (int) filesize( $slowlog ) : 0,
					'wp_cron_hook_count'       => count( $hook_counts ),
					'wp_cron_top_hooks'        => array_slice( $hook_counts, 0, 10, true ),
					'cold_render_memo_policy'  => get_option( 'mad4b_perf_cold_render_memo_v1', null ),
					'style_containment_policy' => get_option( 'mad4b_perf_style_containment_v1', null ),
					'cold_memo_loaded'         => class_exists( 'MAD4B_Cold_Render_Memo_V1' ),
				),
				200
			);
		}

		/** @return array<string, mixed> */
		public static function validate_atf_css_policy( array $raw ): array {
			$enabled   = array_key_exists( 'enabled', $raw ) ? (bool) $raw['enabled'] : true;
			$top       = isset( $raw['top_sections'] ) ? max( 1, min( 6, (int) $raw['top_sections'] ) ) : 1;
			$max_tpl   = isset( $raw['max_templates'] ) ? max( 1, min( 8, (int) $raw['max_templates'] ) ) : 1;
			$max_file  = isset( $raw['max_file_bytes'] ) ? max( 1024, min( 260000, (int) $raw['max_file_bytes'] ) ) : 60000;
			$max_total = isset( $raw['max_total_bytes'] ) ? max( 1024, min( 260000, (int) $raw['max_total_bytes'] ) ) : 60000;
			return array(
				'enabled'         => $enabled,
				'top_sections'    => $top,
				'max_templates'   => $max_tpl,
				'max_file_bytes'  => $max_file,
				'max_total_bytes' => $max_total,
			);
		}

		/** @return array<string, mixed> */
		private static function probe_single( string $url, string $ua, array $cookies = array() ): array {
			$args = array(
				'timeout'     => 25,
				'redirection' => 2,
				'headers'     => array(
					'User-Agent'      => $ua,
					'Accept-Encoding' => 'gzip',
				),
				'cookies'     => $cookies,
			);
			$t0   = microtime( true );
			$resp = wp_remote_get( $url, $args );
			$ms   = round( ( microtime( true ) - $t0 ) * 1000, 1 );
			if ( is_wp_error( $resp ) ) {
				return array(
					'url'   => $url,
					'error' => $resp->get_error_message(),
				);
			}
			$code    = (int) wp_remote_retrieve_response_code( $resp );
			$headers = wp_remote_retrieve_headers( $resp );
			$body    = (string) wp_remote_retrieve_body( $resp );
			$enc     = strtolower( (string) ( $headers['content-encoding'] ?? '' ) );
			$raw     = $body;
			$gzip_b  = strlen( $body );
			if ( 'gzip' === $enc && function_exists( 'gzdecode' ) ) {
				$decoded = @gzdecode( $body );
				if ( is_string( $decoded ) ) {
					$raw = $decoded;
				}
			}
			$styles       = array();
			$inline_total = 0;
			if ( preg_match_all( '#<style\b([^>]*)>(.*?)</style>#is', $raw, $sm, PREG_SET_ORDER ) ) {
				foreach ( $sm as $m ) {
					$inline_total += strlen( $m[2] );
				}
			}
			$atf_bytes = 0;
			$atf_ids   = array();
			if ( preg_match( '#<style\b([^>]*id="mad4b-atf-elementor-css-v1"[^>]*)>(.*?)</style>#is', $raw, $am ) ) {
				$atf_bytes = strlen( $am[2] );
				if ( preg_match( '#data-post-ids="([^"]+)"#i', $am[1], $pm ) ) {
					foreach ( array_filter( array_map( 'intval', explode( ',', $pm[1] ) ) ) as $pid ) {
						$css_path  = WP_CONTENT_DIR . '/uploads/elementor/css/post-' . $pid . '.css';
						$atf_ids[] = array(
							'id'        => $pid,
							'post_type' => get_post_type( $pid ) ?: 'unknown',
							'title'     => get_the_title( $pid ) ?: '',
							'css_bytes' => is_file( $css_path ) ? (int) @filesize( $css_path ) : 0,
						);
					}
				}
			}
			$imgs_total = 0;
			$imgs_eager = 0;
			$imgs_lazy  = 0;
			$flags_lazy = 0;
			if ( preg_match_all( '#<img\b[^>]*>#is', $raw, $im ) ) {
				$imgs_total = count( $im[0] );
				foreach ( $im[0] as $tag ) {
					$is_lazy = (bool) preg_match( '#loading=["\']lazy["\']#i', $tag );
					if ( $is_lazy ) {
						$imgs_lazy++;
						if ( false !== stripos( $tag, 'wpml-ls-flag' ) ) {
							$flags_lazy++;
						}
					} else {
						$imgs_eager++;
					}
				}
			}
			$sync_js = array();
			if ( preg_match_all( '#<script\b([^>]*\bsrc=[^>]*)>#is', $raw, $jm ) ) {
				foreach ( $jm[1] as $attrs ) {
					if ( preg_match( '#\b(?:defer|async|type=["\']module["\']|text/mad4b-delay)\b#i', $attrs ) ) {
						continue;
					}
					if ( preg_match( '#\bsrc=["\']([^"\']+)["\']#i', $attrs, $srcm ) ) {
						$sync_js[] = $srcm[1];
					}
				}
			}
			$dom_tags  = (int) preg_match_all( '#<[a-zA-Z]#', $raw );
			$options_n = (int) preg_match_all( '#<option\b#i', $raw );
			$has_meta  = (bool) preg_match( '#<meta[^>]+name=["\']description["\'][^>]*>#i', $raw );
			$h1_count  = (int) preg_match_all( '#<h1\b#i', $raw );

			return array(
				'url'                     => $url,
				'status'                  => $code,
				'ttfb_ms'                 => $ms,
				'cache_status'            => (string) ( $headers['x-fastcgi-cache'] ?? $headers['x-cache'] ?? '' ),
				'cache_control'           => (string) ( $headers['cache-control'] ?? '' ),
				'raw_bytes'               => strlen( $raw ),
				'gzip_bytes'              => $gzip_b,
				'dom_tags'                => $dom_tags,
				'options_count'           => $options_n,
				'inline_css_total_bytes'  => $inline_total,
				'atf_css_bytes'           => $atf_bytes,
				'atf_templates'           => $atf_ids,
				'imgs'                    => array(
					'total'      => $imgs_total,
					'eager'      => $imgs_eager,
					'lazy'       => $imgs_lazy,
					'flags_lazy' => $flags_lazy,
				),
				'sync_js_count'           => count( $sync_js ),
				'sync_js'                 => array_slice( $sync_js, 0, 20 ),
				'headers'                 => array(
					'x_mad4b_js_guard'   => (string) ( $headers['x-mad4b-js-guard'] ?? '' ),
					'x_mad4b_css_engine' => (string) ( $headers['x-mad4b-css-engine'] ?? '' ),
				),
				'seo_basics'              => array(
					'meta_description' => $has_meta,
					'h1_count'         => $h1_count,
				),
			);
		}

		public static function rest_live_probe( WP_REST_Request $req ): WP_REST_Response {
			$path = ltrim( (string) $req->get_param( 'path' ), '/' );
			$url  = home_url( '/' . $path );
			$robots_resp = wp_remote_get( home_url( '/robots.txt' ), array( 'timeout' => 8 ) );
			$robots_body = is_wp_error( $robots_resp ) ? '' : trim( (string) wp_remote_retrieve_body( $robots_resp ) );
			$disallowed  = (bool) preg_match( '#^Disallow:\s*/\s*$#im', $robots_body );
			$env         = defined( 'WP_ENVIRONMENT_TYPE' ) ? (string) wp_get_environment_type() : 'unknown';

			return new WP_REST_Response(
				array(
					'schema'        => 'mad4b.scp.perf_edge.live_probe.v1',
					'checked_at'    => gmdate( 'c' ),
					'environment'   => $env,
					'seo_readiness' => array(
						'robots_disallow_all'          => $disallowed,
						'robots_disallow_expected_dev' => ( $disallowed && 'production' !== $env ),
						'robots_txt_excerpt'           => substr( $robots_body, 0, 200 ),
					),
					'mobile'        => self::probe_single( $url, self::MOB_UA ),
					'desktop'       => self::probe_single( $url, self::DSK_UA ),
				),
				200
			);
		}

		public static function rest_coherence_probe(): WP_REST_Response {
			$home = home_url( '/' );
			$cases = array(
				'anonymous'      => array( 'url' => $home, 'cookies' => array(), 'expect_cc' => 'public' ),
				'tracking_query' => array( 'url' => $home . '?utm_source=probe&fbclid=probe', 'cookies' => array(), 'expect_cc' => 'public' ),
				'safe_ga'        => array( 'url' => $home, 'cookies' => array( new WP_Http_Cookie( array( 'name' => '_ga', 'value' => 'GA1.1.123456.1700000000' ) ) ), 'expect_cc' => 'private, max-age=1800' ),
				'safe_wpml'      => array( 'url' => $home, 'cookies' => array( new WP_Http_Cookie( array( 'name' => 'wp-wpml_current_language', 'value' => 'en' ) ) ), 'expect_cc' => 'private, max-age=1800' ),
			);
			$out = array();
			foreach ( $cases as $name => $cfg ) {
				$r = wp_remote_get(
					$cfg['url'],
					array(
						'timeout' => 15,
						'headers' => array( 'User-Agent' => self::MOB_UA ),
						'cookies' => $cfg['cookies'],
					)
				);
				if ( is_wp_error( $r ) ) {
					$out[ $name ] = array( 'ok' => false, 'error' => $r->get_error_message() );
					continue;
				}
				$cc   = (string) wp_remote_retrieve_header( $r, 'cache-control' );
				$code = (int) wp_remote_retrieve_response_code( $r );
				$out[ $name ] = array(
					'status'        => $code,
					'cache_control' => $cc,
					'expected'      => $cfg['expect_cc'],
					'ok'            => ( 200 === $code && false !== stripos( $cc, $cfg['expect_cc'] ) ),
				);
			}
			return new WP_REST_Response(
				array(
					'schema'     => 'mad4b.scp.perf_edge.coherence_probe.v1',
					'checked_at' => gmdate( 'c' ),
					'cases'      => $out,
				),
				200
			);
		}

		public static function rest_mu_policy_status(): WP_REST_Response {
			$mu_dir = defined( 'WPMU_PLUGIN_DIR' ) ? WPMU_PLUGIN_DIR : WP_CONTENT_DIR . '/mu-plugins';
			$files  = array();
			foreach ( (array) glob( $mu_dir . '/00[0-9]-*.php' ) as $path ) {
				$head = (string) @file_get_contents( $path, false, null, 0, 1024 );
				$ver  = '';
				if ( preg_match( '/Version:\s*([^\r\n]+)/i', $head, $vm ) ) {
					$ver = trim( $vm[1] );
				}
				$files[] = array(
					'file'    => basename( $path ),
					'version' => $ver,
					'bytes'   => (int) @filesize( $path ),
					'mtime'   => gmdate( 'c', (int) @filemtime( $path ) ),
				);
			}
			$opts = array();
			foreach ( self::POLICY_OPTIONS as $key ) {
				$opts[ $key ] = get_option( $key, null );
			}
			return new WP_REST_Response(
				array(
					'schema'     => 'mad4b.scp.perf_edge.mu_policy_status.v1',
					'checked_at' => gmdate( 'c' ),
					'mu_plugins' => $files,
					'options'    => $opts,
				),
				200
			);
		}

		public static function rest_warm_locales( WP_REST_Request $req ): WP_REST_Response {
			$locales = array( '', 'ar/', 'fr/', 'de/', 'es/', 'it/' );
			$results = array();
			foreach ( $locales as $loc ) {
				$url = home_url( '/' . $loc );
				$t0  = microtime( true );
				$r   = wp_remote_get(
					$url,
					array(
						'timeout' => 25,
						'headers' => array( 'User-Agent' => self::MOB_UA ),
					)
				);
				$ms  = round( ( microtime( true ) - $t0 ) * 1000, 1 );
				if ( is_wp_error( $r ) ) {
					$results[] = array( 'url' => $url, 'error' => $r->get_error_message() );
				} else {
					$results[] = array(
						'url'           => $url,
						'status'        => (int) wp_remote_retrieve_response_code( $r ),
						'ttfb_ms'       => $ms,
						'cache_control' => (string) wp_remote_retrieve_header( $r, 'cache-control' ),
					);
				}
			}
			return new WP_REST_Response(
				array(
					'schema'     => 'mad4b.scp.perf_edge.warm_locales.v1',
					'checked_at' => gmdate( 'c' ),
					'results'    => $results,
				),
				200
			);
		}
		public static function rest_purge_exact( WP_REST_Request $req ): WP_REST_Response {
			$path    = (string) $req->get_param( 'path' );
			$device  = strtolower( trim( (string) ( $req->get_param( 'device' ) ?: 'mobile' ) ) );
			$dry_run = (bool) ( $req->get_param( 'dry_run' ) ?? true );

			if ( $path === '' || $path[0] !== '/' || strpos( $path, '|' ) !== false || strpos( $path, '..' ) !== false ) {
				return new WP_REST_Response(
					array(
						'schema'  => 'mad4b.scp.perf_edge.purge_exact.v1',
						'ok'      => false,
						'error'   => 'invalid_path',
						'message' => 'Path must start with / and must not contain | or ..',
					),
					400
				);
			}
			if ( ! in_array( $device, array( 'mobile', 'desktop' ), true ) ) {
				return new WP_REST_Response(
					array(
						'schema'  => 'mad4b.scp.perf_edge.purge_exact.v1',
						'ok'      => false,
						'error'   => 'invalid_device',
						'message' => 'Device must be mobile or desktop.',
					),
					400
				);
			}

			$host        = (string) wp_parse_url( home_url(), PHP_URL_HOST );
			$key_pattern = $host . '|' . $path . '|GET|' . $device . '|';
			$cache_dir   = '/var/cache/nginx/mad4b_woo_perf_v1';
			$accessible  = is_dir( $cache_dir ) && is_readable( $cache_dir );

			return new WP_REST_Response(
				array(
					'schema'               => 'mad4b.scp.perf_edge.purge_exact.v1',
					'ok'                   => true,
					'checked_at'           => gmdate( 'c' ),
					'host'                 => $host,
					'path'                 => $path,
					'device'               => $device,
					'dry_run'              => $dry_run,
					'exact_key_pattern'    => $key_pattern,
					'cache_dir'            => $cache_dir,
					'cache_dir_accessible' => $accessible,
					'purged_files'         => 0,
					'note'                 => $accessible
						? 'Cache directory is readable; apply exact Nginx purge via host/edge executor.'
						: 'Nginx owns ' . $cache_dir . ' (not mounted in PHP container). Use exact_key_pattern in host/edge purge executor.',
				),
				200
			);
		}
		public static function rest_cwv_audit( WP_REST_Request $req ): WP_REST_Response {
			$path   = (string) ( $req->get_param( 'path' ) ?: '/' );
			$device = strtolower( trim( (string) ( $req->get_param( 'device' ) ?: 'mobile' ) ) );
			if ( $path === '' || $path[0] !== '/' || strpos( $path, '..' ) !== false ) {
				$path = '/';
			}
			$ua = ( 'desktop' === $device )
				? 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/136.0.0.0 Safari/537.36'
				: self::MOB_UA;
			$url = home_url( $path );
			$t0  = microtime( true );
			$r   = wp_remote_get(
				$url,
				array(
					'timeout' => 25,
					'headers' => array(
						'User-Agent' => $ua,
						'Accept'     => 'image/avif,image/webp,*/*',
					),
				)
			);
			$ttfb_ms = round( ( microtime( true ) - $t0 ) * 1000, 1 );
			if ( is_wp_error( $r ) ) {
				return new WP_REST_Response( array( 'ok' => false, 'error' => $r->get_error_message() ), 502 );
			}
			$html = (string) wp_remote_retrieve_body( $r );
			$head = preg_match( '/<head[^>]*>(.*?)<\/head>/is', $html, $hm ) ? $hm[1] : '';
			$head_clean = (string) preg_replace( '/<noscript\b[^>]*>.*?<\/noscript>/is', '', $head );

			// 1. Network dependency tree
			preg_match_all( "/<link\\b[^>]*rel=[\"']stylesheet[\"'][^>]*>/i", $head_clean, $css_m );
			$async_css = 0;
			$blocking_css = 0;
			$hrefs = array();
			foreach ( $css_m[0] as $tag ) {
				if ( stripos( $tag, 'media="print"' ) !== false || stripos( $tag, "media='print'" ) !== false ) {
					$async_css++;
				} else {
					$blocking_css++;
				}
				if ( preg_match( "/href=[\"']([^\"']+)/i", $tag, $hm2 ) ) {
					$hrefs[] = $hm2[1];
				}
			}
			$dup_css = max( 0, count( $hrefs ) - count( array_unique( $hrefs ) ) );
			preg_match_all( '/<script\b([^>]*)>/i', $head_clean, $js_m );
			$sync_head_js = 0;
			foreach ( $js_m[1] as $attrs ) {
				if ( stripos( $attrs, 'src=' ) !== false && stripos( $attrs, 'defer' ) === false && stripos( $attrs, 'async' ) === false && stripos( $attrs, 'module' ) === false ) {
					$sync_head_js++;
				}
			}
			$preloads    = (int) preg_match_all( "/<link\\b[^>]*rel=[\"']preload[\"'][^>]*>/i", $head_clean );
			$preconnects = (int) preg_match_all( "/<link\\b[^>]*rel=[\"']preconnect[\"'][^>]*>/i", $head_clean );

			// 2. Image delivery
			preg_match_all( '/<img\b[^>]*>/i', $html, $img_m );
			$missing_wh = 0;
			$eager_btf  = 0;
			$formats    = array();
			foreach ( $img_m[0] as $idx => $tag ) {
				$has_w = (bool) preg_match( "/\\bwidth=[\"']?\\d+/i", $tag );
				$has_h = (bool) preg_match( "/\\bheight=[\"']?\\d+/i", $tag );
				if ( ! $has_w || ! $has_h ) {
					$missing_wh++;
				}
				if ( $idx >= 3 && stripos( $tag, 'loading="lazy"' ) === false && stripos( $tag, "loading='lazy'" ) === false ) {
					$eager_btf++;
				}
				if ( preg_match( "/\\bsrc=[\"']([^\"']+)/i", $tag, $sm ) ) {
					$u = strtolower( (string) strtok( $sm[1], '?' ) );
					$ext = ( strpos( $u, 'data:' ) === 0 ) ? 'data_uri' : pathinfo( $u, PATHINFO_EXTENSION );
					$ext = $ext !== '' ? $ext : 'none';
					$formats[ $ext ] = ( $formats[ $ext ] ?? 0 ) + 1;
				}
			}

			// 3. Main-thread work proxy
			preg_match_all( '/<style\b[^>]*>(.*?)<\/style>/is', $html, $st_m );
			$inline_css_bytes = 0;
			foreach ( $st_m[1] as $css_b ) {
				$inline_css_bytes += strlen( $css_b );
			}
			preg_match_all( '/<script\b([^>]*)>(.*?)<\/script>/is', $html, $sc_m, PREG_SET_ORDER );
			$ext_scripts     = 0;
			$inline_js_count = 0;
			$inline_js_bytes = 0;
			foreach ( $sc_m as $sc ) {
				if ( stripos( $sc[1], 'src=' ) !== false ) {
					$ext_scripts++;
				} else {
					$inline_js_count++;
					$inline_js_bytes += strlen( $sc[2] );
				}
			}
			$dom_nodes = (int) preg_match_all( '/<[a-zA-Z][a-zA-Z0-9:-]*\b/', $html );

			// 4. CLS risks from containment policy
			$cv_policy = get_option( 'mad4b_perf_style_containment_v1', array() );
			if ( is_string( $cv_policy ) ) {
				$cv_policy = json_decode( $cv_policy, true ) ?: array();
			}
			$card_cv_active   = ! empty( $cv_policy['apply_card_cv'] );
			$grid_cols_active = ! empty( $cv_policy['apply_critical_grid_cols'] );

			$alerts = array();
			if ( $blocking_css > 15 ) {
				$alerts[] = 'high_blocking_head_css:' . $blocking_css;
			}
			if ( $dup_css > 0 ) {
				$alerts[] = 'duplicate_head_css:' . $dup_css;
			}
			if ( $dom_nodes > 1800 ) {
				$alerts[] = 'high_dom_nodes:' . $dom_nodes;
			}
			if ( $eager_btf > 2 ) {
				$alerts[] = 'eager_images_after_first_3:' . $eager_btf;
			}
			if ( $card_cv_active ) {
				$alerts[] = 'cls_risk_card_content_visibility_active';
			}

			return new WP_REST_Response(
				array(
					'schema'            => 'mad4b.scp.perf_edge.cwv_audit.v1',
					'checked_at'        => gmdate( 'c' ),
					'url'               => $url,
					'device'            => $device,
					'status'            => (int) wp_remote_retrieve_response_code( $r ),
					'ttfb_ms'           => $ttfb_ms,
					'html_bytes'        => strlen( $html ),
					'network_tree'      => array(
						'total_head_css'    => count( $css_m[0] ),
						'async_head_css'    => $async_css,
						'blocking_head_css' => $blocking_css,
						'duplicate_css'     => $dup_css,
						'sync_head_js'      => $sync_head_js,
						'preloads'          => $preloads,
						'preconnects'       => $preconnects,
					),
					'image_delivery'    => array(
						'total_imgs'          => count( $img_m[0] ),
						'missing_wh'          => $missing_wh,
						'eager_after_first_3' => $eager_btf,
						'formats'             => $formats,
					),
					'main_thread_proxy' => array(
						'dom_nodes'           => $dom_nodes,
						'inline_style_blocks' => count( $st_m[0] ),
						'inline_css_bytes'    => $inline_css_bytes,
						'ext_scripts'         => $ext_scripts,
						'inline_js_blocks'    => $inline_js_count,
						'inline_js_bytes'     => $inline_js_bytes,
					),
					'cls_risks'         => array(
						'card_content_visibility_active' => $card_cv_active,
						'critical_grid_cols_active'      => $grid_cols_active,
					),
					'alerts'            => $alerts,
				),
				200
			);
		}
	}
	MAD4B_SCP_Perf_Edge_Diagnostics::init();
}
