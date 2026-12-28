<?php
/**
 * Read-only fleet performance, device-parity, AVIF/LCP, ARD reachability, and asset-integrity audit.
 *
 * Exposes:
 *  - REST:    GET /wp-json/mad4b/v1/perf-parity
 *  - WP-CLI:  wp mad4b perf-parity [--format=json|table]
 *  - Ability: mad4b/perf-parity-audit
 */
defined( 'ABSPATH' ) || exit;

final class MAD4B_SCP_Perf_Parity_Audit {
	public const NS = 'mad4b/v1';
	private const MAX_AUDIT_FILE_BYTES = 524288;
	private const MAX_IMAGE_AUDIT_FILES = 1000;
	private const MAX_IMAGE_AUDIT_DIRECTORIES = 200;
	private const MAX_IMAGE_DIRECTORY_ENTRIES = 25000;

	private static function read_bounded_file( string $path ): string {
		if ( ! is_file( $path ) || ! is_readable( $path ) ) {
			return '';
		}
		$size = @filesize( $path );
		if ( $size === false || $size > self::MAX_AUDIT_FILE_BYTES ) {
			return '';
		}
		$content = @file_get_contents( $path, false, null, 0, self::MAX_AUDIT_FILE_BYTES + 1 );
		return is_string( $content ) && strlen( $content ) <= self::MAX_AUDIT_FILE_BYTES ? $content : '';
	}

	private static function local_content_file_from_url( string $url ): ?string {
		if ( ! defined( 'WP_CONTENT_DIR' ) || ! function_exists( 'wp_parse_url' ) ) {
			return null;
		}
		$path = wp_parse_url( $url, PHP_URL_PATH );
		if ( ! is_string( $path ) || strpos( $path, '/wp-content/' ) !== 0 ) {
			return null;
		}
		$decoded = rawurldecode( $path );
		if ( strpos( $decoded, "\0" ) !== false || preg_match( '#(?:^|/)\.{1,2}(?:/|$)#', $decoded ) ) {
			return null;
		}
		$root = realpath( WP_CONTENT_DIR );
		if ( ! is_string( $root ) || $root === '' ) {
			return null;
		}
		$relative = substr( $decoded, strlen( '/wp-content/' ) );
		if ( $relative === '' || strpos( $relative, '\\' ) !== false ) {
			return null;
		}
		$candidate = $root . DIRECTORY_SEPARATOR . str_replace( '/', DIRECTORY_SEPARATOR, $relative );
		$resolved  = realpath( $candidate );
		$prefix    = rtrim( $root, DIRECTORY_SEPARATOR ) . DIRECTORY_SEPARATOR;
		return is_string( $resolved ) && is_file( $resolved ) && strpos( $resolved, $prefix ) === 0 ? $resolved : null;
	}

	private static function collect_image_files( string $base_dir ): array {
		$root = realpath( $base_dir );
		if ( ! is_string( $root ) || ! is_dir( $root ) ) {
			return array( 'files' => array(), 'truncated' => false );
		}
		$files = array();
		$directory_count = 0;
		$entry_count = 0;
		try {
			foreach ( new DirectoryIterator( $root ) as $year ) {
				if ( $year->isDot() ) {
					continue;
				}
				if ( $entry_count >= self::MAX_IMAGE_DIRECTORY_ENTRIES ) {
					return array( 'files' => $files, 'truncated' => true );
				}
				++$entry_count;
				if ( ! $year->isDir() || $year->isLink() ) {
					continue;
				}
				if ( ++$directory_count > self::MAX_IMAGE_AUDIT_DIRECTORIES ) {
					return array( 'files' => $files, 'truncated' => true );
				}
				foreach ( new DirectoryIterator( $year->getPathname() ) as $month ) {
					if ( $month->isDot() ) {
						continue;
					}
					if ( $entry_count >= self::MAX_IMAGE_DIRECTORY_ENTRIES ) {
						return array( 'files' => $files, 'truncated' => true );
					}
					++$entry_count;
					if ( ! $month->isDir() || $month->isLink() ) {
						continue;
					}
					if ( ++$directory_count > self::MAX_IMAGE_AUDIT_DIRECTORIES ) {
						return array( 'files' => $files, 'truncated' => true );
					}
					foreach ( new DirectoryIterator( $month->getPathname() ) as $file ) {
						if ( $file->isDot() ) {
							continue;
						}
						if ( $entry_count >= self::MAX_IMAGE_DIRECTORY_ENTRIES ) {
							return array( 'files' => $files, 'truncated' => true );
						}
						++$entry_count;
						if ( ! $file->isFile() || $file->isLink() ) {
							continue;
						}
						$name = $file->getFilename();
						if ( preg_match( '/-(100x100|150x150|300x\\d+)\\.jpg$/i', $name ) ) {
							continue;
						}
						if ( preg_match( '/^mad4b-gov-.*\\.jpg$/i', $name ) ) {
							$limit = 131072;
						} elseif ( preg_match( '/^home-mix-mad4b-.*\\.webp$/i', $name ) ) {
							$limit = 65536;
						} else {
							continue;
						}
						if ( count( $files ) >= self::MAX_IMAGE_AUDIT_FILES ) {
							return array( 'files' => $files, 'truncated' => true );
						}
						$files[] = array( 'path' => $file->getPathname(), 'limit' => $limit );
					}
				}
			}
		} catch ( UnexpectedValueException $e ) {
			return array( 'files' => $files, 'truncated' => true );
		}
		return array( 'files' => $files, 'truncated' => false );
	}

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
			'ok'         => ( (string) $ttl_effective === 'disable' && $ecache_rows === 0 ),
			'ttl'        => (string) $ttl_effective,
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

		// 5. Hero LCP preload option must be configured and prefer AVIF over WebP.
		$lcp_opt  = get_option( 'mad4b_hero_lcp_preload_v1', array() );
		$mob_url  = is_array( $lcp_opt ) ? trim( (string) ( $lcp_opt['mobile'] ?? '' ) ) : '';
		$desk_url = is_array( $lcp_opt ) ? trim( (string) ( $lcp_opt['desktop'] ?? '' ) ) : '';
		$mob_path = $mob_url !== '' ? (string) wp_parse_url( $mob_url, PHP_URL_PATH ) : '';
		$is_logo  = ( $mob_path !== '' && (bool) preg_match( '/logo/i', basename( $mob_path ) ) );
		$is_avif  = ( $mob_path !== '' && (bool) preg_match( '/\.avif$/i', $mob_path ) );
		$is_webp  = ( $mob_path !== '' && (bool) preg_match( '/\.webp$/i', $mob_path ) );
		$has_modern_format = ( $is_avif || $is_webp );
		$mob_bytes = -1;
		$avif_sidecar_exists = false;
		$disk = $mob_url !== '' ? self::local_content_file_from_url( $mob_url ) : null;
		$local_path_expected = ( strpos( $mob_path, '/wp-content/' ) === 0 );
		$local_file_valid = ! $local_path_expected || $disk !== null;
		if ( $disk !== null ) {
			$disk_size = @filesize( $disk );
			if ( $disk_size === false ) {
				$local_file_valid = false;
			} else {
				$mob_bytes = (int) $disk_size;
			}
			if ( $is_avif ) {
				$avif_sidecar_exists = true;
			} elseif ( preg_match( '/\.(jpe?g|png|webp)$/i', $disk ) ) {
				$sidecar = preg_replace( '/\.(jpe?g|png|webp)$/i', '.avif', $disk );
				$sidecar = is_string( $sidecar ) ? realpath( $sidecar ) : false;
				$root    = realpath( WP_CONTENT_DIR );
				$prefix  = is_string( $root ) ? rtrim( $root, DIRECTORY_SEPARATOR ) . DIRECTORY_SEPARATOR : '';
				$avif_sidecar_exists = is_string( $sidecar ) && is_file( $sidecar ) && $prefix !== '' && strpos( $sidecar, $prefix ) === 0;
			}
		}
		$checks['hero_lcp_preload'] = array(
			'ok'               => ( $mob_url !== '' && $local_file_valid && ! $is_logo && $has_modern_format && ( $mob_bytes < 0 || $mob_bytes <= 184320 ) ),
			'mobile_url'       => $mob_url,
			'desktop_url'      => $desk_url,
			'mobile_bytes'     => $mob_bytes,
			'local_file_valid' => $local_file_valid,
			'preferred_format' => $is_avif ? 'avif' : ( $is_webp ? 'webp' : 'legacy' ),
			'is_avif'          => $is_avif,
			'is_webp'          => $is_webp,
			'avif_available'   => $avif_sidecar_exists,
			'is_logo'          => $is_logo,
		);

		// 6. Cache parity snapshot (read-only).
		$lsc_active = defined( 'LSCWP_V' ) || class_exists( '\\LiteSpeed\\Conf' );
		$lsc_mobile = $lsc_active ? (string) get_option( 'litespeed.conf.cache-mobile', '' ) : 'n/a';
		$checks['cache_parity'] = array(
			'ok'           => true,
			'engine'       => $lsc_active ? 'litespeed' : 'nginx_or_other',
			'cache_mobile' => $lsc_mobile,
		);

		// 7. Migrated-mu canary asset URL integrity (prevents 404 script regressions).
		$canary_ok   = true;
		$canary_info = array();
		if ( class_exists( 'MAD4B_JetBlog_Mobile_Lazy_Canary', false ) && method_exists( 'MAD4B_JetBlog_Mobile_Lazy_Canary', 'enabled' ) ) {
			$canary_info['jetblog_mobile_lazy_enabled'] = MAD4B_JetBlog_Mobile_Lazy_Canary::enabled();
			if ( defined( 'WP_CONTENT_DIR' ) ) {
				$mu_dir = WP_CONTENT_DIR . '/plugins/mad4b-platform/modules/presentation/migrated-mu';
				$code   = is_file( $mu_dir . '/mad4b-jetblog-mobile-lazy-canary.php' ) ? self::read_bounded_file( $mu_dir . '/mad4b-jetblog-mobile-lazy-canary.php' ) : '';
				$uses_bad_mu_url = ( strpos( $code, "plugins_url('assets/'" ) === false && is_file( $mu_dir . '/assets/mad4b-jetblog-lazy-mobile.js' ) && ! is_file( WP_CONTENT_DIR . '/mu-plugins/assets/mad4b-jetblog-lazy-mobile.js' ) );
				if ( $uses_bad_mu_url ) {
					$canary_ok = false;
				}
				$canary_info['jetblog_asset_url_matches_disk'] = ! $uses_bad_mu_url;
			}
		}
		$checks['migrated_mu_asset_integrity'] = array_merge( array( 'ok' => $canary_ok ), $canary_info );

		// 8. Critical image delivery hygiene & AVIF-first coverage (dynamic scan).
		$oversized    = array();
		$total_scan   = 0;
		$avif_covered = 0;
		$image_scan_truncated = false;
		$uploads      = function_exists( 'wp_upload_dir' ) ? wp_upload_dir() : array();
		$base_dir     = isset( $uploads['basedir'] ) ? rtrim( (string) $uploads['basedir'], '/' ) : '';
		if ( $base_dir !== '' && is_dir( $base_dir ) ) {
			$image_inventory = self::collect_image_files( $base_dir );
			$image_scan_truncated = ! empty( $image_inventory['truncated'] );
			foreach ( $image_inventory['files'] as $image ) {
				$img_path = (string) $image['path'];
				$limit    = (int) $image['limit'];
				if ( ! is_file( $img_path ) ) {
					$image_scan_truncated = true;
					continue;
				}
				$bn = basename( $img_path );
				$total_scan++;
				$size = @filesize( $img_path );
				if ( $size === false ) {
					$image_scan_truncated = true;
					continue;
				}
				$sz = (int) $size;
				$avif_sib = (string) preg_replace( '/\.(jpe?g|png|webp)$/i', '.avif', $img_path );
				$avif_size = ( $avif_sib !== $img_path && is_file( $avif_sib ) && ! is_link( $avif_sib ) ) ? @filesize( $avif_sib ) : false;
				$has_avif = ( $avif_size !== false && $avif_size > 0 && $avif_size < $sz );
				if ( $has_avif ) {
					$avif_covered++;
					continue;
				}
				if ( $sz > $limit ) {
					$oversized[] = array( 'file' => $bn, 'bytes' => $sz, 'limit' => $limit, 'has_avif' => false );
				}
			}
		}
		$checks['image_delivery_hygiene'] = array(
			'ok'            => empty( $oversized ) && ! $image_scan_truncated,
			'scanned'       => $total_scan,
			'scan_truncated' => $image_scan_truncated,
			'avif_covered'  => $avif_covered,
			'avif_coverage' => $total_scan > 0 ? round( $avif_covered / $total_scan, 3 ) : 1.0,
			'oversized'     => array_slice( $oversized, 0, 20 ),
			'count'         => count( $oversized ),
		);

		// 9. /.well-known/ard.json reachability (catches nginx dotfile 403 blocks for Agentic browsing 4/4).
		$ard_disk = defined( 'ABSPATH' ) ? is_file( rtrim( ABSPATH, '/' ) . '/.well-known/ard.json' ) : false;
		$ard_http = -1;
		if ( function_exists( 'wp_safe_remote_head' ) ) {
			$resp = wp_safe_remote_head( home_url( '/.well-known/ard.json' ), array( 'timeout' => 4, 'redirection' => 0 ) );
			if ( ! is_wp_error( $resp ) ) {
				$ard_http = (int) wp_remote_retrieve_response_code( $resp );
			}
		}
		$checks['ard_manifest_reachable'] = array(
			'ok'          => ( $ard_disk && $ard_http === 200 ),
			'disk_exists' => $ard_disk,
			'http_status' => $ard_http,
		);

		// 10. Shared social rail script must not use data-no-defer="1" (prevents critical request chain stalls).
		$sr_ok   = true;
		$sr_path = defined( 'WP_CONTENT_DIR' ) ? WP_CONTENT_DIR . '/plugins/mad4b-platform/modules/compat/345-mad4b-shared-social-rail.php' : '';
		if ( $sr_path !== '' && is_file( $sr_path ) ) {
			$sr_code = self::read_bounded_file( $sr_path );
			if ( $sr_code === '' || strpos( $sr_code, 'data-no-defer="1"' ) !== false ) {
				$sr_ok = false;
			}
		}
		$checks['social_rail_deferred'] = array(
			'ok'      => $sr_ok,
			'checked' => ( $sr_path !== '' && is_file( $sr_path ) ),
		);

		// 11. DFSB BootGuard & archive AJAX runtime health (prevents silent hold breaking dynamic archive widgets).
		$dfsb_ok   = true;
		$dfsb_info = array( 'active' => false );
		if ( class_exists( '\\DynamicFilterSEOBridge\\Runtime\\BootGuard' ) && method_exists( '\\DynamicFilterSEOBridge\\Runtime\\BootGuard', 'status' ) ) {
			$dfsb_info['active'] = true;
			$bg = \DynamicFilterSEOBridge\Runtime\BootGuard::status();
			$hold    = ! empty( $bg['effective_hold'] );
			$boot_ok = ! empty( $bg['boot_ok'] );
			$rel_ok  = ! empty( $bg['release_ready'] );
			$reason  = (string) ( $bg['release_reason'] ?? '' );
			$dfsb_ok = ( ! $hold && $rel_ok && $boot_ok );
			$dfsb_info['effective_hold'] = $hold;
			$dfsb_info['boot_ok']        = $boot_ok;
			$dfsb_info['release_ready']  = $rel_ok;
			$dfsb_info['release_reason'] = $reason;
			$dfsb_info['build_matches']  = ! empty( $bg['build_matches'] );
			if ( class_exists( '\\DynamicFilterSEOBridge\\Diagnostics\\BuildIdentity' ) && method_exists( '\\DynamicFilterSEOBridge\\Diagnostics\\BuildIdentity', 'collect' ) ) {
				$bid = \DynamicFilterSEOBridge\Diagnostics\BuildIdentity::collect();
				$dfsb_info['embedded_identity_valid'] = ! empty( $bid['valid'] );
				$dfsb_info['installed_content_valid'] = ! empty( $bid['installed_content_valid'] );
				$dfsb_info['installed_content_reason'] = (string) ( $bid['installed_content_reason'] ?? '' );
			}
			global $wp_scripts;
			$handles = array( 'dfsb-archive-editorial', 'etg-dfsb-container-background', 'etg-dfsb-ajax-taxonomy-reconcile', 'etg-dfsb-ajax-filter-state', 'dfsb-jsf-native-rebind' );
			$registered = array();
			if ( is_object( $wp_scripts ) && isset( $wp_scripts->registered ) && is_array( $wp_scripts->registered ) ) {
				foreach ( $handles as $h ) {
					if ( isset( $wp_scripts->registered[ $h ] ) ) {
						$registered[] = $h;
					}
				}
			}
			$dfsb_info['registered_handles'] = $registered;
			$dfsb_info['expected_handles']   = $handles;
		}
		$checks['dfsb_archive_ajax_health'] = array_merge( array( 'ok' => $dfsb_ok ), $dfsb_info );


		// 12. Style Layer Parity & Un-homed Override Audit (separates hardcoded Elementor ID overrides from dynamic runtime guards).
		$mu_dir       = defined( 'WPMU_PLUGIN_DIR' ) ? WPMU_PLUGIN_DIR : ( defined( 'WP_CONTENT_DIR' ) ? WP_CONTENT_DIR . '/mu-plugins' : '' );
		$platform_dir = defined( 'WP_PLUGIN_DIR' ) ? WP_PLUGIN_DIR . '/mad4b-platform/modules/presentation' : ( defined( 'WP_CONTENT_DIR' ) ? WP_CONTENT_DIR . '/plugins/mad4b-platform/modules/presentation' : '' );
		$search_dirs  = array_filter( array( $platform_dir, $mu_dir . '/portable-modules', $mu_dir ), static fn( $d ) => $d !== '' && is_dir( $d ) );

		$atf_dedup_active      = false;
		$noscript_guard_active = false;
		$hardcoded_overrides   = array();
		$runtime_guards        = array();
		$scanned_files         = 0;

		foreach ( $search_dirs as $dir ) {
			if ( ! $atf_dedup_active && is_file( $dir . '/mad4b-atf-elementor-css-v1.php' ) ) {
				$atf_src = self::read_bounded_file( $dir . '/mad4b-atf-elementor-css-v1.php' );
				$atf_dedup_active = ( strpos( $atf_src, 'function deduplicate_same_scope_css' ) !== false );
			}
			if ( ! $noscript_guard_active && is_file( $dir . '/mad4b-head-lcp-and-render-optimizer-v1.php' ) ) {
				$opt_src = self::read_bounded_file( $dir . '/mad4b-head-lcp-and-render-optimizer-v1.php' );
				$noscript_guard_active = ( strpos( $opt_src, 'function collapse_nested_noscript_links' ) !== false );
			}
		}

		$skip_files = array(
			'mad4b-atf-elementor-css-v1.php',
			'mad4b-head-lcp-and-render-optimizer-v1.php',
		);
		$seen_bases = array();
		foreach ( $search_dirs as $dir ) {
			$files = glob( $dir . '/*.php' );
			if ( ! is_array( $files ) ) {
				continue;
			}
			foreach ( $files as $file ) {
				$base = basename( $file );
				if ( in_array( $base, $skip_files, true ) || isset( $seen_bases[ $base ] ) || ! is_file( $file ) ) {
					continue;
				}
				$seen_bases[ $base ] = true;
				++$scanned_files;
				$size = @filesize( $file );
				if ( $size === false || $size > 524288 ) {
					continue;
				}
				$content = self::read_bounded_file( $file );
				if ( $content === '' ) {
					continue;
				}
				$has_elementor_sel = (bool) preg_match( '/\.elementor-(?:element|widget|icon-box|heading|button)[a-z0-9_-]*/i', $content );
				$inline_style_hits = (int) preg_match_all( '/<style\b/i', $content );
				$js_style_hits     = (int) preg_match_all( '/(?:\.style\.(?:alignItems|textAlign|flexDirection|justifyContent|display|position|cssText)\b|\.cssText\s*=|setProperty\s*\([^)]*important)/i', $content );
				$important_hits    = $has_elementor_sel ? (int) preg_match_all( '/(?:align-items|text-align|flex-direction|justify-content)\s*:[^;}]*!important/i', $content ) : 0;

				$hardcoded_ids = array();
				if ( preg_match_all( '/\.elementor-(?:element-)?([0-9a-f]{7,8}|\d{4,})\b/i', $content, $idm ) ) {
					$hardcoded_ids = array_values( array_unique( $idm[1] ) );
				}

				if ( ( $has_elementor_sel && ( $inline_style_hits > 0 || $important_hits > 0 ) ) || $js_style_hits > 0 ) {
					$is_hardcoded = ! empty( $hardcoded_ids );
					$recommended  = $is_hardcoded ? 'elementor_widget' : 'runtime_guard_keep';
					if ( ! $is_hardcoded && $js_style_hits > 0 ) {
						$recommended = 'registered_stylesheet';
					}
					$entry = array(
						'file'                  => $base,
						'category'              => $is_hardcoded ? 'hardcoded_override' : 'runtime_guard',
						'inline_style_hits'     => $inline_style_hits,
						'js_style_hits'         => $js_style_hits,
						'important_hits'        => $important_hits,
						'hardcoded_element_ids' => $hardcoded_ids,
						'recommended_layer'     => $recommended,
					);
					if ( $is_hardcoded ) {
						$hardcoded_overrides[] = $entry;
					} else {
						$runtime_guards[] = $entry;
					}
				}
			}
		}

		$style_layer_ok = ( $atf_dedup_active && $noscript_guard_active );
		$checks['style_layer_parity_audit'] = array(
			'ok'                       => $style_layer_ok,
			'atf_dedup_active'         => $atf_dedup_active,
			'noscript_guard_active'    => $noscript_guard_active,
			'scanned_files'            => $scanned_files,
			'hardcoded_override_count' => count( $hardcoded_overrides ),
			'runtime_guard_count'      => count( $runtime_guards ),
			'hardcoded_overrides'      => $hardcoded_overrides,
			'runtime_guards'           => $runtime_guards,
		);

		// 13. Cross-Site Perf Feature Parity (guards versions of core defer/cache/lazy modules & all-template content-visibility).
		$min_versions = array(
			'mad4b-head-lcp-and-render-optimizer-v1.php' => '1.37.0',
			'mad4b-atf-elementor-css-v1.php'             => '1.3.3',
			'secondary-listing-lazy.php'                 => '1.0.16',
			'native-listing-background-lazy.php'         => '1.1.0',
		);
		$parity_modules = array();
		$parity_drift   = array();
		$cv_all_templates = false;
		foreach ( $min_versions as $mfile => $min_ver ) {
			$found_path = '';
			foreach ( $search_dirs as $dir ) {
				if ( is_file( $dir . '/' . $mfile ) ) {
					$found_path = $dir . '/' . $mfile;
						break;
					}
				}
				$cur_ver = '';
				if ( $found_path !== '' ) {
					$head = substr( self::read_bounded_file( $found_path ), 0, 2000 );
					if ( preg_match( '/(?:\*\s*Version:\s*|const\s+VERSION\s*=\s*[\'\"])([0-9][0-9a-zA-Z.\-]*)/', $head, $vm ) ) {
						$cur_ver = $vm[1];
					}
					if ( $mfile === 'mad4b-head-lcp-and-render-optimizer-v1.php' ) {
						$full_opt = self::read_bounded_file( $found_path );
						$cv_all_templates = ( strpos( $full_opt, '[data-elementor-type="single-post"]' ) !== false );
					}
				}
			$mod_ok = ( $cur_ver !== '' && version_compare( $cur_ver, $min_ver, '>=' ) );
			$parity_modules[ $mfile ] = array(
				'version'     => $cur_ver !== '' ? $cur_ver : 'missing',
				'min_version' => $min_ver,
				'ok'          => $mod_ok,
			);
			if ( ! $mod_ok ) {
				$parity_drift[] = $mfile . ':' . ( $cur_ver !== '' ? $cur_ver : 'missing' ) . '<' . $min_ver;
			}
		}
		if ( ! $cv_all_templates ) {
			$parity_drift[] = 'content_visibility_missing_single_post_archive';
		}
		$checks['cross_site_perf_feature_parity'] = array(
			'ok'               => ( empty( $parity_drift ) && $cv_all_templates ),
			'cv_all_templates' => $cv_all_templates,
			'drift'            => $parity_drift,
			'modules'          => $parity_modules,
		);

		// 14. Mobile Sticky-Bottom CTA Dock Integrity (prevents contain:layout trap & z-index overlap).
		$dock_dirs = array_filter(
			array(
				$platform_dir !== '' ? $platform_dir . '/mu-batch' : '',
				$platform_dir,
				$mu_dir . '/portable-modules',
				$mu_dir,
			),
			static fn( $d ) => $d !== '' && is_dir( $d )
		);
		$dock_file          = '';
		$dock_contain_style = false;
		$dock_parent_auto   = false;
		$dock_safe_area     = false;
		$dock_z_index       = 0;
		foreach ( $dock_dirs as $d ) {
			$candidate = $d . '/428-mad4b-mobile-bottom-action-nav-visibility.php';
			if ( is_file( $candidate ) ) {
				$dock_file = $candidate;
				$dock_src  = self::read_bounded_file( $candidate );
				$dock_contain_style = ( strpos( $dock_src, 'contain:style!important' ) !== false );
				$dock_parent_auto   = ( strpos( $dock_src, 'z-index:auto!important' ) !== false );
				$dock_safe_area     = ( strpos( $dock_src, 'safe-area-inset-bottom' ) !== false );
				if ( preg_match_all( '/z-index\s*:\s*(\d+)\s*!important/i', $dock_src, $zm ) ) {
					foreach ( $zm[1] as $zv ) {
						$zi = (int) $zv;
						if ( $zi > $dock_z_index ) {
							$dock_z_index = $zi;
						}
					}
				}
				break;
			}
		}
		$dock_applicable = ( $dock_file !== '' );
		$dock_ok = ! $dock_applicable || ( $dock_contain_style && $dock_parent_auto && $dock_safe_area && $dock_z_index >= 9990 );
		$checks['mobile_sticky_dock_integrity'] = array(
			'ok'                 => $dock_ok,
			'applicable'         => $dock_applicable,
			'source'             => $dock_file !== '' ? basename( dirname( $dock_file ) ) . '/' . basename( $dock_file ) : '',
			'contain_style'      => $dock_contain_style,
			'parent_zindex_auto' => $dock_parent_auto,
			'safe_area_padding'  => $dock_safe_area,
			'dock_z_index'       => $dock_z_index,
			'min_z_index'        => 9990,
		);

		// 15. Passport Country Single-Control Parity (prevents legacy select + modern picker showing simultaneously).
		$wp_content_dir = defined( 'WP_CONTENT_DIR' ) ? WP_CONTENT_DIR : '';
		$pp_php = $platform_dir !== '' ? $platform_dir . '/327-mad4b-fluent-passport-locale.php' : '';
		$pp_css = $wp_content_dir !== '' ? $wp_content_dir . '/plugins/mad4b-platform/legacy-mu-tree/assets/mad4b-passport-country-ajax-v1.css' : '';
		$pp_js  = $wp_content_dir !== '' ? $wp_content_dir . '/plugins/mad4b-platform/legacy-mu-tree/assets/mad4b-passport-country-ajax-v1.js' : '';
		$pp_applicable = ( $pp_php !== '' && is_file( $pp_php ) && $pp_css !== '' && is_file( $pp_css ) && $pp_js !== '' && is_file( $pp_js ) );
		$pp_hidden_css = false;
			$pp_no_opt     = false;
			$pp_exclusive  = false;
			if ( $pp_applicable ) {
				$pp_css_src = self::read_bounded_file( $pp_css );
				$pp_php_src = self::read_bounded_file( $pp_php );
				$pp_js_src  = self::read_bounded_file( $pp_js );
			$pp_hidden_css = ( strpos( $pp_css_src, '.mad4b-passport-native-hidden' ) !== false && strpos( $pp_css_src, 'left:-9999px!important' ) !== false );
			$pp_no_opt     = ( strpos( $pp_php_src, 'mad4b-passport-single-control-css' ) !== false && strpos( $pp_php_src, 'data-no-optimize="1"' ) !== false );
			$pp_exclusive  = ( strpos( $pp_js_src, 'mad4bPassportMode' ) !== false );
		}
		$pp_ok = ! $pp_applicable || ( $pp_hidden_css && $pp_no_opt && $pp_exclusive );
		$checks['passport_single_control_parity'] = array(
			'ok'                             => $pp_ok,
			'applicable'                     => $pp_applicable,
			'native_hidden_strong_css'       => $pp_hidden_css,
			'no_optimize_inline_guard'       => $pp_no_opt,
			'modern_mode_mutually_exclusive' => $pp_exclusive,
		);

		$alerts = array();
		foreach ( $checks as $k => $c ) {
			if ( empty( $c['ok'] ) ) {
				$alerts[] = $k;
			}
		}
		$all_ok = empty( $alerts );

		return array(
			'site'       => home_url( '/' ),
			'ok'         => $all_ok,
			'checked_at' => gmdate( 'c' ),
			'alerts'     => $alerts,
			'checks'     => $checks,
		);
	}

	public static function run_scheduled_audit(): array {
		$report = self::evaluate();
		$prev   = function_exists( 'get_option' ) ? get_option( 'mad4b_scp_last_perf_parity_audit', array() ) : array();
		$prev_alerts = is_array( $prev ) && isset( $prev['alerts'] ) && is_array( $prev['alerts'] ) ? $prev['alerts'] : array();
		if ( function_exists( 'update_option' ) ) {
			update_option( 'mad4b_scp_last_perf_parity_audit', $report, false );
		}
		if ( empty( $report['ok'] ) && $report['alerts'] !== $prev_alerts ) {
			@error_log( '[MAD4B SCP perf-parity alert] ' . wp_json_encode( array( 'site' => $report['site'], 'alerts' => $report['alerts'] ) ) );
		}
		return $report;
	}

	public static function ensure_cron(): void {
		if ( function_exists( 'wp_next_scheduled' ) && function_exists( 'wp_schedule_event' ) ) {
			if ( ! wp_next_scheduled( 'mad4b_scp_perf_parity_audit_cron' ) ) {
				wp_schedule_event( time() + 300, 'daily', 'mad4b_scp_perf_parity_audit_cron' );
			}
		}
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
		register_rest_route(
			self::NS,
			'/perf-parity/last',
			array(
				'methods'             => 'GET',
				'permission_callback' => array( __CLASS__, 'can_manage' ),
				'callback'            => static fn() => rest_ensure_response( get_option( 'mad4b_scp_last_perf_parity_audit', array( 'status' => 'never_run' ) ) ),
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
				'description'         => 'Read-only audit of Elementor cache TTL, device-aware render guard, faint-overlay mobile LCP guard, deferred WPML redirect JS, AVIF-preferred hero LCP preload, migrated-mu asset integrity, image delivery hygiene, ARD manifest reachability, social rail defer, DFSB BootGuard/archive AJAX runtime health, and style-layer parity/un-homed Elementor override audit.',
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
		add_action( 'init', array( __CLASS__, 'ensure_cron' ), 25 );
		add_action( 'mad4b_scp_perf_parity_audit_cron', array( __CLASS__, 'run_scheduled_audit' ) );
		self::register_cli();
	}
}

MAD4B_SCP_Perf_Parity_Audit::boot();
