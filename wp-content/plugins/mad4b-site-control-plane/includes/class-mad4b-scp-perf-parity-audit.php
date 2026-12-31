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
		$is_logo  = ( $mob_url !== '' && (bool) preg_match( '/logo/i', basename( (string) wp_parse_url( $mob_url, PHP_URL_PATH ) ) ) );
		$is_avif  = ( $mob_url !== '' && (bool) preg_match( '/\.avif(\?|$)/i', $mob_url ) );
		$is_webp  = ( $mob_url !== '' && (bool) preg_match( '/\.(webp|avif)(\?|$)/i', $mob_url ) );
		$mob_bytes = -1;
		$avif_sidecar_exists = false;
		$local_path_expected = ( $mob_url !== '' && strpos( (string) wp_parse_url( $mob_url, PHP_URL_PATH ), '/wp-content/' ) === 0 );
		$disk = $mob_url !== '' ? self::local_content_file_from_url( $mob_url ) : null;
		$local_file_valid = ! $local_path_expected || $disk !== null;
		if ( $disk !== null ) {
			$mob_bytes = (int) filesize( $disk );
			if ( $is_avif ) {
				$avif_sidecar_exists = true;
			} else {
				$sidecar = (string) preg_replace( '/\.(jpe?g|png|webp)$/i', '.avif', $disk );
				$avif_sidecar_exists = ( $sidecar !== $disk && is_file( $sidecar ) );
			}
		}
		$checks['hero_lcp_preload'] = array(
			'ok'               => ( $mob_url !== '' && $local_file_valid && ! $is_logo && $is_webp && ( $mob_bytes < 0 || $mob_bytes <= 184320 ) ),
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
				$code   = is_file( $mu_dir . '/mad4b-jetblog-mobile-lazy-canary.php' ) ? (string) self::read_bounded_file( $mu_dir . '/mad4b-jetblog-mobile-lazy-canary.php'  ) : '';
				$uses_bad_mu_url = ( strpos( $code, "plugins_url('assets/'" ) === false && is_file( $mu_dir . '/assets/mad4b-jetblog-lazy-mobile.js' ) && ! is_file( WP_CONTENT_DIR . '/mu-plugins/assets/mad4b-jetblog-lazy-mobile.js' ) );
				if ( $uses_bad_mu_url ) {
					$canary_ok = false;
				}
				$canary_info['jetblog_asset_url_matches_disk'] = ! $uses_bad_mu_url;
			}
		}
		$checks['migrated_mu_asset_integrity'] = array_merge( array( 'ok' => $canary_ok ), $canary_info );

		// 8. Critical image delivery hygiene & AVIF-first coverage (dynamic scan).
		$oversized            = array();
		$total_scan           = 0;
		$avif_covered         = 0;
		$image_scan_truncated = false;
		$uploads              = function_exists( 'wp_upload_dir' ) ? wp_upload_dir() : array();
		$base_dir             = isset( $uploads['basedir'] ) ? rtrim( (string) $uploads['basedir'], '/' ) : '';
		if ( $base_dir !== '' && is_dir( $base_dir ) ) {
			$image_scan           = self::collect_image_files( $base_dir );
			$image_scan_truncated = ! empty( $image_scan['truncated'] );
			foreach ( $image_scan['files'] as $entry ) {
				$img_path = (string) $entry['path'];
				$limit    = (int) $entry['limit'];
				$bn       = basename( $img_path );
				$total_scan++;
				$sz       = (int) filesize( $img_path );
				$avif_sib = (string) preg_replace( '/\.(jpe?g|png|webp)$/i', '.avif', $img_path );
				$has_avif = ( $avif_sib !== $img_path && is_file( $avif_sib ) && (int) filesize( $avif_sib ) > 0 && (int) filesize( $avif_sib ) < $sz );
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
			'ok'             => empty( $oversized ) && ! $image_scan_truncated,
			'scanned'        => $total_scan,
			'scan_truncated' => $image_scan_truncated,
			'avif_covered'   => $avif_covered,
			'avif_coverage'  => $total_scan > 0 ? round( $avif_covered / $total_scan, 3 ) : 1.0,
			'oversized'      => array_slice( $oversized, 0, 20 ),
			'count'          => count( $oversized ),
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
			$sr_code = (string) self::read_bounded_file( $sr_path  );
			if ( strpos( $sr_code, 'data-no-defer="1"' ) !== false ) {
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
				$atf_src = (string) self::read_bounded_file( $dir . '/mad4b-atf-elementor-css-v1.php'  );
				$atf_dedup_active = ( strpos( $atf_src, 'function deduplicate_same_scope_css' ) !== false );
			}
			if ( ! $noscript_guard_active && is_file( $dir . '/mad4b-head-lcp-and-render-optimizer-v1.php' ) ) {
				$opt_src = (string) self::read_bounded_file( $dir . '/mad4b-head-lcp-and-render-optimizer-v1.php'  );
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
				$content = (string) self::read_bounded_file( $file  );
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
				$head = (string) substr( self::read_bounded_file( $found_path ), 0, 2000 );
				if ( preg_match( '/(?:\*\s*Version:\s*|const\s+VERSION\s*=\s*[\'"])([0-9][0-9a-zA-Z.\-]*)/', $head, $vm ) ) {
					$cur_ver = $vm[1];
				}
				if ( $mfile === 'mad4b-head-lcp-and-render-optimizer-v1.php' ) {
					$full_opt = (string) self::read_bounded_file( $found_path  );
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
				$dock_src  = (string) self::read_bounded_file( $candidate  );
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
			$pp_css_src = (string) self::read_bounded_file( $pp_css  );
			$pp_php_src = (string) self::read_bounded_file( $pp_php  );
			$pp_js_src  = (string) self::read_bounded_file( $pp_js  );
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

		// 16. Archive Filter, Multi-Facet Price & Runtime HTML/Inline-CSS Budget Parity (autonomous alerts & jobs).
		$budget_cfg = function_exists( 'get_option' ) ? get_option( 'mad4b_scp_perf_budget_config_v1', array() ) : array();
		if ( ! is_array( $budget_cfg ) ) {
			$budget_cfg = array();
		}
		$max_html_bytes  = isset( $budget_cfg['max_html_bytes'] ) ? max( 300000, (int) $budget_cfg['max_html_bytes'] ) : 1250000;
		$max_style_bytes = isset( $budget_cfg['max_style_bytes'] ) ? max( 50000, (int) $budget_cfg['max_style_bytes'] ) : 250000;
		$req_versions    = array(
			'jsf_css_guarantee'      => array( 'path' => $wp_content_dir . '/plugins/mad4b-site-control-plane/includes/mad4b-jsf-css-guarantee.php', 'min' => '1.1.0' ),
			'archive_price_compat'   => array( 'path' => $wp_content_dir . '/plugins/mad4b-platform/modules/compat/342-mad4b-archive-compact-hero-price.php', 'min' => '0.2.0' ),
			'head_lcp_optimizer'     => array( 'path' => $wp_content_dir . '/plugins/mad4b-platform/modules/presentation/mad4b-head-lcp-and-render-optimizer-v1.php', 'min' => '1.37.0' ),
			'atf_elementor_css'      => array( 'path' => $wp_content_dir . '/plugins/mad4b-platform/modules/presentation/mad4b-atf-elementor-css-v1.php', 'min' => '1.3.3' ),
			'listing_bg_lazy'        => array( 'path' => $wp_content_dir . '/plugins/mad4b-platform/modules/presentation/native-listing-background-lazy.php', 'min' => '1.1.0' ),
			'css_unification_440' => array(
				'path' => 'plugins/mad4b-platform/modules/presentation/migrated-mu/440-mad4b-elementor-css-unification-v1.php',
				'alt'  => 'mu-plugins/440-mad4b-elementor-css-unification-v1.php',
				'min'  => '1.3.0',
			),
		);
		$ver_drift = array();
		$ver_state = array();
		foreach ( $req_versions as $mkey => $spec ) {
			$mpath = (string) $spec['path'];
			if ( ! is_file( $mpath ) ) {
				continue;
			}
			$head = (string) substr( self::read_bounded_file( $mpath ), 0, 1024 );
			$cur  = '';
			if ( preg_match( '/^\s*\*\s*Version:\s*([0-9]+(?:\.[0-9]+){1,3})/m', $head, $vm ) ) {
				$cur = (string) $vm[1];
			}
			$ver_state[ $mkey ] = $cur !== '' ? $cur : 'missing_header';
			if ( $cur === '' || version_compare( $cur, (string) $spec['min'], '<' ) ) {
				$ver_drift[] = $mkey . ':' . ( $cur !== '' ? $cur : 'none' ) . '<' . $spec['min'];
			}
		}
		$probe = function_exists( 'get_transient' ) ? get_transient( 'mad4b_scp_last_home_probe' ) : false;
		$html_ok = true;
		$probe_summary = array( 'status' => 'cached_or_skipped' );
		if ( is_array( $probe ) && isset( $probe['html_bytes'], $probe['style_bytes'] ) ) {
			$html_ok = ( (int) $probe['html_bytes'] <= $max_html_bytes && (int) $probe['style_bytes'] <= $max_style_bytes );
			$probe_summary = $probe;
		}
		$recommended_jobs = array();
		if ( ! empty( $ver_drift ) ) {
			$recommended_jobs[] = 'sync_presentation_modules';
		}
		if ( ! $html_ok ) {
			$recommended_jobs[] = 'audit_inline_css_and_html_budget';
			$recommended_jobs[] = 'warm_public_routes';
		}
		$checks['archive_filter_and_perf_budget_parity'] = array(
			'ok'               => empty( $ver_drift ) && $html_ok,
			'module_versions'  => $ver_state,
			'version_drift'    => $ver_drift,
			'max_html_bytes'   => $max_html_bytes,
			'max_style_bytes'  => $max_style_bytes,
			'home_probe'       => $probe_summary,
			'recommended_jobs' => $recommended_jobs,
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

	public static function run_live_home_probe( bool $force = false ): array {
		if ( ! $force && function_exists( 'get_transient' ) ) {
			$cached = get_transient( 'mad4b_scp_last_home_probe' );
			if ( is_array( $cached ) && isset( $cached['http_code'], $cached['html_bytes'] ) ) {
				return $cached;
			}
		}
		if ( ! function_exists( 'wp_remote_get' ) ) {
			return array( 'status' => 'unavailable' );
		}
		$ua = 'Mozilla/5.0 (Linux; Android 11; moto g power (2022)) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/119.0.0.0 Mobile Safari/537.36 Chrome-Lighthouse';
		$t0 = microtime( true );
		$resp = wp_remote_get(
			home_url( '/' ),
			array(
				'timeout'     => 30,
				'redirection' => 2,
				'cookies'     => array(),
				'headers'     => array( 'User-Agent' => $ua ),
			)
		);
		$total_ms = (int) round( ( microtime( true ) - $t0 ) * 1000 );
		if ( is_wp_error( $resp ) ) {
			$probe = array(
				'status'     => 'error',
				'error'      => $resp->get_error_message(),
				'total_ms'   => $total_ms,
				'probed_at'  => gmdate( 'c' ),
			);
		} else {
			$body = (string) wp_remote_retrieve_body( $resp );
			$styles = array();
			$style_bytes = 0;
			if ( preg_match_all( '/<style\b[^>]*>(.*?)<\/style>/is', $body, $sm ) ) {
				$styles = $sm[1];
				foreach ( $styles as $sb ) {
					$style_bytes += strlen( (string) $sb );
				}
			}
			$coalesced_bytes = -1;
			if ( preg_match( '/<style[^>]*id=["\']mad4b-je-dcss-coalesced-v1["\'][^>]*>(.*?)<\/style>/is', $body, $cm ) ) {
				$coalesced_bytes = strlen( (string) $cm[1] );
			}
			$probe = array(
				'status'              => 'ok',
				'http_code'           => (int) wp_remote_retrieve_response_code( $resp ),
				'total_ms'            => $total_ms,
				'html_bytes'          => strlen( $body ),
				'style_blocks'        => count( $styles ),
				'style_bytes'         => $style_bytes,
				'coalesced_bytes'     => $coalesced_bytes,
				'cache_control'       => (string) wp_remote_retrieve_header( $resp, 'cache-control' ),
				'x_litespeed_cache'   => strtolower( (string) wp_remote_retrieve_header( $resp, 'x-litespeed-cache' ) ),
				'x_mad4b_edge_policy' => (string) wp_remote_retrieve_header( $resp, 'x-mad4b-edge-policy' ),
				'x_hcdn_cache_status' => (string) wp_remote_retrieve_header( $resp, 'x-hcdn-cache-status' ),
				'probed_at'           => gmdate( 'c' ),
			);
		}
		if ( function_exists( 'set_transient' ) ) {
			set_transient( 'mad4b_scp_last_home_probe', $probe, HOUR_IN_SECONDS );
		}
		return $probe;
	}

	public static function discover_public_warm_urls( int $limit = 6 ): array {
		$urls = array( home_url( '/' ) );
		if ( function_exists( 'get_post_types' ) && function_exists( 'get_post_type_archive_link' ) ) {
			$pts = get_post_types( array( 'public' => true, 'has_archive' => true ), 'names' );
			if ( is_array( $pts ) ) {
				foreach ( $pts as $pt ) {
					if ( count( $urls ) >= $limit ) {
						break;
					}
					$link = get_post_type_archive_link( $pt );
					if ( is_string( $link ) && $link !== '' && ! in_array( $link, $urls, true ) ) {
						$urls[] = $link;
					}
				}
			}
		}
		return array_slice( $urls, 0, $limit );
	}

	public static function run_autonomous_remediation( array $probe, bool $force = false ): array {
		$needs_warm = $force
			|| ( isset( $probe['x_litespeed_cache'] ) && $probe['x_litespeed_cache'] === 'miss' )
			|| ( isset( $probe['total_ms'] ) && (int) $probe['total_ms'] > 2500 );
		$edge_policy = isset( $probe['x_mad4b_edge_policy'] ) ? (string) $probe['x_mad4b_edge_policy'] : '';
		$result = array(
			'triggered'             => false,
			'edge_isolation_policy' => $edge_policy !== '' ? $edge_policy : 'public-edge-or-direct',
			'warmed_urls'           => array(),
			'before_ms'             => isset( $probe['total_ms'] ) ? (int) $probe['total_ms'] : -1,
			'after_ms'              => -1,
			'after_lsc'             => '',
		);
		if ( ! $needs_warm || ! function_exists( 'wp_remote_get' ) ) {
			return $result;
		}
		if ( ! $force && function_exists( 'get_transient' ) && get_transient( 'mad4b_scp_auto_warm_lock' ) ) {
			$result['skipped'] = 'throttle_lock_active';
			return $result;
		}
		if ( function_exists( 'set_transient' ) ) {
			set_transient( 'mad4b_scp_auto_warm_lock', 1, 15 * MINUTE_IN_SECONDS );
		}
		$result['triggered'] = true;
		$ua = 'Mozilla/5.0 (Linux; Android 11; moto g power (2022)) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/119.0.0.0 Mobile Safari/537.36 Chrome-Lighthouse';
		foreach ( self::discover_public_warm_urls( 6 ) as $url ) {
			$t0 = microtime( true );
			$r  = wp_remote_get(
				$url,
				array(
					'timeout'     => 25,
					'redirection' => 2,
					'cookies'     => array(),
					'headers'     => array( 'User-Agent' => $ua ),
				)
			);
			$ms = (int) round( ( microtime( true ) - $t0 ) * 1000 );
			$result['warmed_urls'][] = array(
				'url'  => $url,
				'code' => is_wp_error( $r ) ? 0 : (int) wp_remote_retrieve_response_code( $r ),
				'ms'   => $ms,
				'lsc'  => is_wp_error( $r ) ? 'err' : strtolower( (string) wp_remote_retrieve_header( $r, 'x-litespeed-cache' ) ),
			);
		}
		$after = self::run_live_home_probe( true );
		$result['after_ms']  = isset( $after['total_ms'] ) ? (int) $after['total_ms'] : -1;
		$result['after_lsc'] = isset( $after['x_litespeed_cache'] ) ? (string) $after['x_litespeed_cache'] : '';
		return $result;
	}

	public static function get_remediation_registry(): array {
		$defaults = array(
			'schema'              => 'mad4b.scp.perf-remediation-registry.v1',
			'enforced_db_options' => array(
				'mad4b_secondary_grid_lazy_inner_mode'          => 'auto',
				'mad4b_secondary_grid_lazy_heavy_terms_mode'    => 'auto',
				'mad4b_secondary_grid_lazy_public_context_mode' => 'auto',
				'mad4b_jetblog_mobile_lazy_v1'                  => 'on',
			),
			'enforced_litespeed_options' => array(
				'litespeed.conf.crawler'              => '1',
				'litespeed.conf.crawler-run_interval' => 600,
			),
			'measured_chromium_baselines' => array(),
			'updated_at'                  => gmdate( 'c' ),
		);
		$saved = function_exists( 'get_option' ) ? get_option( 'mad4b_scp_perf_remediation_registry_v1', array() ) : array();
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		return array(
			'schema'                      => 'mad4b.scp.perf-remediation-registry.v1',
			'enforced_db_options'         => array_merge( $defaults['enforced_db_options'], isset( $saved['enforced_db_options'] ) && is_array( $saved['enforced_db_options'] ) ? $saved['enforced_db_options'] : array() ),
			'enforced_litespeed_options'  => array_merge( $defaults['enforced_litespeed_options'], isset( $saved['enforced_litespeed_options'] ) && is_array( $saved['enforced_litespeed_options'] ) ? $saved['enforced_litespeed_options'] : array() ),
			'measured_chromium_baselines' => isset( $saved['measured_chromium_baselines'] ) && is_array( $saved['measured_chromium_baselines'] ) ? $saved['measured_chromium_baselines'] : array(),
			'updated_at'                  => isset( $saved['updated_at'] ) ? (string) $saved['updated_at'] : gmdate( 'c' ),
		);
	}

	public static function enforce_remediation_registry_fallbacks(): array {
		$reg      = self::get_remediation_registry();
		$restored = array();
		if ( function_exists( 'get_option' ) && function_exists( 'update_option' ) ) {
			// Persist registry baseline itself if missing so invariants survive future rollbacks.
			if ( get_option( 'mad4b_scp_perf_remediation_registry_v1', null ) === null ) {
				update_option( 'mad4b_scp_perf_remediation_registry_v1', $reg, false );
			}
			foreach ( $reg['enforced_db_options'] as $opt => $expected ) {
				$cur = get_option( $opt, '__MAD4B_UNSET__' );
				if ( $cur === '__MAD4B_UNSET__' || $cur === '' || $cur === null ) {
					update_option( $opt, $expected, true );
					$restored[] = $opt;
				}
			}
			if ( defined( 'LITESPEED_ON' ) && LITESPEED_ON ) {
				foreach ( $reg['enforced_litespeed_options'] as $opt => $expected ) {
					$cur = get_option( $opt, '__MAD4B_UNSET__' );
					if ( $cur === '__MAD4B_UNSET__' || $cur === '' || $cur === null ) {
						update_option( $opt, $expected );
						$restored[] = $opt;
					}
				}
			}
		}
		return $restored;
	}

	public static function discover_sitewide_sample_urls(): array {
		$samples = array( 'home' => home_url( '/' ) );
		if ( function_exists( 'get_post_types' ) && function_exists( 'get_post_type_archive_link' ) ) {
			$pts = get_post_types( array( 'public' => true, 'has_archive' => true ), 'names' );
			if ( is_array( $pts ) ) {
				foreach ( $pts as $pt ) {
					if ( $pt === 'post' || $pt === 'attachment' ) {
						continue;
					}
					$link = get_post_type_archive_link( $pt );
					if ( is_string( $link ) && $link !== '' ) {
						$samples['archive'] = $link;
						break;
					}
				}
			}
		}
		if ( function_exists( 'get_posts' ) && function_exists( 'get_permalink' ) ) {
			$posts = get_posts( array( 'post_type' => 'any', 'post_status' => 'publish', 'posts_per_page' => 5, 'orderby' => 'modified', 'order' => 'DESC', 'suppress_filters' => false ) );
			if ( is_array( $posts ) ) {
				$front_id = function_exists( 'get_option' ) ? (int) get_option( 'page_on_front' ) : 0;
				foreach ( $posts as $p ) {
					if ( is_object( $p ) && (int) $p->ID !== $front_id && ! in_array( $p->post_type, array( 'attachment', 'elementor_library' ), true ) ) {
						$perm = get_permalink( $p->ID );
						if ( is_string( $perm ) && $perm !== '' ) {
							$samples['singular'] = $perm;
							break;
						}
					}
				}
			}
		}
		if ( function_exists( 'get_taxonomies' ) && function_exists( 'get_terms' ) && function_exists( 'get_term_link' ) ) {
			$taxes = get_taxonomies( array( 'public' => true ), 'names' );
			if ( is_array( $taxes ) ) {
				foreach ( $taxes as $tx ) {
					$terms = get_terms( array( 'taxonomy' => $tx, 'hide_empty' => true, 'number' => 1 ) );
					if ( is_array( $terms ) && ! empty( $terms[0] ) && is_object( $terms[0] ) ) {
						$tl = get_term_link( $terms[0] );
						if ( ! is_wp_error( $tl ) && is_string( $tl ) && $tl !== '' ) {
							$samples['taxonomy'] = $tl;
							break;
						}
					}
				}
			}
		}
		return $samples;
	}

	public static function run_live_sitewide_probe( bool $force = false ): array {
		if ( ! $force && function_exists( 'get_transient' ) ) {
			$cached = get_transient( 'mad4b_scp_last_sitewide_probe' );
			if ( is_array( $cached ) && ! empty( $cached ) ) {
				return $cached;
			}
		}
		if ( ! function_exists( 'wp_remote_get' ) ) {
			return array();
		}
		$ua = 'Mozilla/5.0 (Linux; Android 11; moto g power (2022)) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/119.0.0.0 Mobile Safari/537.36 Chrome-Lighthouse';
		$out = array();
		foreach ( self::discover_sitewide_sample_urls() as $kind => $url ) {
			$t0 = microtime( true );
			$resp = wp_remote_get( $url, array( 'timeout' => 25, 'redirection' => 2, 'cookies' => array(), 'headers' => array( 'User-Agent' => $ua ) ) );
			$ms = (int) round( ( microtime( true ) - $t0 ) * 1000 );
			if ( is_wp_error( $resp ) ) {
				$out[ $kind ] = array( 'url' => $url, 'status' => 'error', 'error' => $resp->get_error_message(), 'total_ms' => $ms );
				continue;
			}
			$body = (string) wp_remote_retrieve_body( $resp );
			$out[ $kind ] = array(
				'url'                 => $url,
				'http_code'           => (int) wp_remote_retrieve_response_code( $resp ),
				'total_ms'            => $ms,
				'html_bytes'          => strlen( $body ),
				'lazy_refs'           => substr_count( $body, 'jet-listing-grid--lazy-load' ),
				'has_currency_sync'   => ( strpos( $body, 'syncCurrencyFromCookie' ) !== false ),
				'x_litespeed_cache'   => strtolower( (string) wp_remote_retrieve_header( $resp, 'x-litespeed-cache' ) ),
				'x_hcdn_cache_status' => (string) wp_remote_retrieve_header( $resp, 'x-hcdn-cache-status' ),
			);
		}
		if ( function_exists( 'set_transient' ) ) {
			set_transient( 'mad4b_scp_last_sitewide_probe', $out, HOUR_IN_SECONDS );
		}
		return $out;
	}

	public static function audit_runtime_invariants(): array {
		$pres = defined( 'WP_PLUGIN_DIR' ) ? WP_PLUGIN_DIR . '/mad4b-platform/modules/presentation' : '';
		$comm = defined( 'WP_PLUGIN_DIR' ) ? WP_PLUGIN_DIR . '/mad4b-commerce/modules/commerce' : '';
		$agentic_ok = $pres !== '' && is_readable( $pres . '/mad4b-agentic-discovery-v1.php' );
		$signed_362_loaded = function_exists( 'mad4b_nav_signed_lazy_allowed_listing_v1' );
		$guard_src = ( $pres !== '' && is_readable( $pres . '/secondary-listing-delivery-guard.php' ) ) ? (string) self::read_bounded_file( $pres . '/secondary-listing-delivery-guard.php'  ) : '';
		$guard_allows_nav_lazy = ( $guard_src !== '' && strpos( $guard_src, 'navigation-editor-grid' ) !== false );
		$pnd_src = ( $pres !== '' && is_readable( $pres . '/product-navigation-native-destinations.php' ) ) ? (string) self::read_bounded_file( $pres . '/product-navigation-native-destinations.php'  ) : '';
		$pnd_lazy_count = $pnd_src !== '' ? substr_count( $pnd_src, "['lazy_load']='yes'" ) : 0;
		$pnd_requires_362 = ( $pnd_src !== '' && strpos( $pnd_src, '362-mad4b-native-destination-signed-lazy.php' ) !== false );
		$phs_src = ( $comm !== '' && is_readable( $comm . '/pricing-header-switcher.php' ) ) ? (string) self::read_bounded_file( $comm . '/pricing-header-switcher.php'  ) : '';
		$currency_hydrated = ( $phs_src !== '' && strpos( $phs_src, 'syncCurrencyFromCookie' ) !== false );
		$f445_src = ( $pres !== '' && is_readable( $pres . '/migrated-mu/445-mad4b-below-fold-lazy-grids-skeleton.php' ) ) ? (string) self::read_bounded_file( $pres . '/migrated-mu/445-mad4b-below-fold-lazy-grids-skeleton.php'  ) : '';
		$lazy445_sitewide = ( $f445_src !== '' && strpos( $f445_src, 'is_archive' ) !== false && strpos( $f445_src, 'is_singular' ) !== false );
		$lazy445_protects_journey_ssr = ( $f445_src !== '' && strpos( $f445_src, 'is_inside_related_group' ) !== false );
		$lazy445_protects_nested_parent_context = ( $f445_src !== '' && strpos( $f445_src, 'parent_context' ) !== false );
		$f422_src = ( $pres !== '' && is_readable( $pres . '/mu-batch/422-mad4b-destination-card-integrity.php' ) ) ? (string) self::read_bounded_file( $pres . '/mu-batch/422-mad4b-destination-card-integrity.php'  ) : '';
		$integrity422_protects_wpml_ls = ( $f422_src !== '' && strpos( $f422_src, 'wpml-ls' ) !== false && strpos( $f422_src, 'hreflang' ) !== false );
		$highlights_group_api_ready = class_exists( 'MAD4B_Tour_Highlights_V1', false ) && method_exists( 'MAD4B_Tour_Highlights_V1', 'is_inside_related_group' );
		$lazy445_class_loaded = class_exists( 'MAD4B_Below_Fold_Lazy_Grids_V1', false )
			&& function_exists( 'has_filter' )
			&& (bool) has_filter( 'jet-engine/listing/grid/is_lazy_load', array( 'MAD4B_Below_Fold_Lazy_Grids_V1', 'filter_is_lazy_load' ) );
		$hlcp_src = ( $pres !== '' && is_readable( $pres . '/mad4b-head-lcp-and-render-optimizer-v1.php' ) ) ? (string) self::read_bounded_file( $pres . '/mad4b-head-lcp-and-render-optimizer-v1.php'  ) : '';
		$head_lcp_css_trim_active = ( $hlcp_src !== '' && strpos( $hlcp_src, 'astra-theme-css-inline-css' ) !== false && strpos( $hlcp_src, 'mad4b-atf-elementor-css-v1' ) !== false );
		$active_stylesheet = function_exists( 'get_option' ) ? (string) get_option( 'stylesheet', '' ) : '';
		$active_template = function_exists( 'get_option' ) ? (string) get_option( 'template', '' ) : '';
		$theme_is_astra_child = ( $active_stylesheet === 'astra-child' && $active_template === 'astra' );
		$combined_missing_evidence = 0;
		$combined_out_of_scope = 0;
		$combined_checked = 0;
		if ( function_exists( 'get_posts' ) && function_exists( 'get_option' ) && function_exists( 'get_post_meta' ) ) {
			$sa_opt = get_option( 'service-activation', array() );
			$op_countries = ( is_array( $sa_opt ) && isset( $sa_opt['operating_country_ids'] ) && is_array( $sa_opt['operating_country_ids'] ) )
				? array_values( array_unique( array_filter( array_map( 'intval', $sa_opt['operating_country_ids'] ) ) ) )
				: array();
			$scope_pt = ( is_array( $sa_opt ) && ! empty( $sa_opt['combined_item_post_type'] ) ) ? (string) $sa_opt['combined_item_post_type'] : '';
			$scope_tx = ( is_array( $sa_opt ) && ! empty( $sa_opt['combined_item_taxonomy'] ) ) ? (string) $sa_opt['combined_item_taxonomy'] : '';
			$scope_tm = ( is_array( $sa_opt ) && ! empty( $sa_opt['combined_item_term'] ) ) ? (string) $sa_opt['combined_item_term'] : '';
			if ( function_exists( 'apply_filters' ) ) {
				$scope_pt = (string) apply_filters( 'mad4b_scp_combined_scope_post_type', $scope_pt );
				$scope_tx = (string) apply_filters( 'mad4b_scp_combined_scope_taxonomy', $scope_tx );
				$scope_tm = (string) apply_filters( 'mad4b_scp_combined_scope_term', $scope_tm );
			}
			$combined_ids = ( $scope_pt !== '' && $scope_tx !== '' && $scope_tm !== '' ) ? get_posts( array(
				'post_type'        => $scope_pt,
				'post_status'      => 'publish',
				'numberposts'      => -1,
				'fields'           => 'ids',
				'suppress_filters' => true,
				'tax_query'        => array(
					array(
						'taxonomy' => $scope_tx,
						'field'    => 'slug',
						'terms'    => $scope_tm,
					),
				),
			) ) : array();
			if ( is_array( $combined_ids ) ) {
				foreach ( $combined_ids as $cid ) {
					$cid = (int) $cid;
					$en_id = ( $scope_pt !== '' && function_exists( 'apply_filters' ) ) ? (int) apply_filters( 'wpml_object_id', $cid, $scope_pt, false, 'en' ) : $cid;
					$source_id = $en_id > 0 ? $en_id : $cid;
					$req_meta = get_post_meta( $source_id, '_mad4b_required_country_ids_v1', true );
					$req_ids = is_array( $req_meta ) ? array_values( array_unique( array_filter( array_map( 'intval', $req_meta ) ) ) ) : array();
					$combined_checked++;
					if ( empty( $req_ids ) ) {
						$combined_missing_evidence++;
					} elseif ( ! empty( $op_countries ) && array_diff( $req_ids, $op_countries ) ) {
						$combined_out_of_scope++;
					}
				}
			}
		}
		$combined_tours_scope_ready = ( $combined_missing_evidence === 0 && $combined_out_of_scope === 0 );
		$ok = $agentic_ok && $signed_362_loaded && $guard_allows_nav_lazy && $pnd_lazy_count >= 3 && $pnd_requires_362 && $currency_hydrated && $lazy445_sitewide && $lazy445_protects_journey_ssr && $lazy445_protects_nested_parent_context && $integrity422_protects_wpml_ls && $highlights_group_api_ready && $lazy445_class_loaded && $head_lcp_css_trim_active && $theme_is_astra_child && $combined_tours_scope_ready;
		return array(
			'ok'                             => $ok,
			'agentic_readable'               => $agentic_ok,
			'signed_362_loaded'              => $signed_362_loaded,
			'guard_allows_nav_lazy'          => $guard_allows_nav_lazy,
			'pnd_lazy_sites'                 => $pnd_lazy_count,
			'pnd_requires_362'               => $pnd_requires_362,
			'currency_hydrated'              => $currency_hydrated,
			'lazy445_sitewide'               => $lazy445_sitewide,
			'lazy445_protects_journey_ssr'   => $lazy445_protects_journey_ssr,
			'lazy445_protects_nested_parent_context' => $lazy445_protects_nested_parent_context,
			'integrity422_protects_wpml_ls'          => $integrity422_protects_wpml_ls,
			'highlights_group_api_ready'     => $highlights_group_api_ready,
			'lazy445_class_loaded'           => $lazy445_class_loaded,
			'head_lcp_css_trim_active'       => $head_lcp_css_trim_active,
			'theme_is_astra_child'           => $theme_is_astra_child,
			'combined_tours_checked'         => $combined_checked,
			'combined_tours_missing_evidence'=> $combined_missing_evidence,
			'combined_tours_out_of_scope'    => $combined_out_of_scope,
			'combined_tours_scope_ready'     => $combined_tours_scope_ready,
		);
	}

	public static function audit_edge_context_isolation(): array {
		$raw_vary = function_exists( 'get_option' ) ? get_option( 'litespeed.conf.cache-vary_cookies', array() ) : array();
		if ( is_string( $raw_vary ) && $raw_vary !== '' ) {
			$decoded = json_decode( $raw_vary, true );
			$vary_cookies = is_array( $decoded ) ? array_values( array_filter( array_map( 'strval', $decoded ) ) ) : array();
		} elseif ( is_array( $raw_vary ) ) {
			$vary_cookies = array_values( array_filter( array_map( 'strval', $raw_vary ) ) );
		} else {
			$vary_cookies = array();
		}
		$esi_enabled = function_exists( 'get_option' ) ? (string) get_option( 'litespeed.conf.esi', '' ) === '1' : false;
		$edge_verified = function_exists( 'get_option' ) ? get_option( 'mad4b_cache_lifecycle_edge_isolation_verified_v1', false ) === true : false;
		$comm = defined( 'WP_PLUGIN_DIR' ) ? WP_PLUGIN_DIR . '/mad4b-commerce/modules/commerce' : '';
		$phs_src = ( $comm !== '' && is_readable( $comm . '/pricing-header-switcher.php' ) ) ? (string) self::read_bounded_file( $comm . '/pricing-header-switcher.php'  ) : '';
		$currency_hydrated = ( $phs_src !== '' && strpos( $phs_src, 'syncCurrencyFromCookie' ) !== false );
		$nat_file = defined( 'WP_PLUGIN_DIR' ) ? WP_PLUGIN_DIR . '/mad4b-traveller-nationality/mad4b-traveller-nationality.php' : '';
		$nat_src = ( $nat_file !== '' && is_readable( $nat_file ) ) ? (string) self::read_bounded_file( $nat_file  ) : '';
		$nationality_hydrated = ( $nat_src !== '' && strpos( $nat_src, 'travel_booking_nationality_state' ) !== false );
		$blockers = array();
		if ( ! $currency_hydrated ) {
			$blockers[] = 'currency_switcher_not_client_hydrated';
		}
		if ( ! $nationality_hydrated && in_array( 'travel_booking_nationality_preference_v1', $vary_cookies, true ) ) {
			$blockers[] = 'nationality_switcher_not_client_hydrated';
		}
		if ( ! $edge_verified ) {
			$blockers[] = 'edge_isolation_not_yet_certified';
		}
		return array(
			'vary_cookies'         => $vary_cookies,
			'esi_enabled'          => $esi_enabled,
			'edge_verified'        => $edge_verified,
			'currency_hydrated'    => $currency_hydrated,
			'nationality_hydrated' => $nationality_hydrated,
			'ready_for_edge_pilot' => ( $currency_hydrated && $nationality_hydrated ),
			'blockers'             => $blockers,
		);
	}

	public static function run_scheduled_audit( bool $force_heal = false ): array {
		$restored = self::enforce_remediation_registry_fallbacks();
		$probe    = self::run_live_home_probe( $force_heal );
		$remed    = self::run_autonomous_remediation( $probe, $force_heal );
		$remed['restored_options'] = $restored;
		$report = self::evaluate();
		$prev   = function_exists( 'get_option' ) ? get_option( 'mad4b_scp_last_perf_parity_audit', array() ) : array();
		$prev_alerts = is_array( $prev ) && isset( $prev['alerts'] ) && is_array( $prev['alerts'] ) ? $prev['alerts'] : array();
		$report['auto_remediation'] = $remed;
		$report['resolved_alerts']       = array_values( array_diff( $prev_alerts, $report['alerts'] ) );
		$report['runtime_invariants']    = self::audit_runtime_invariants();
		$report['edge_context_status']   = self::audit_edge_context_isolation();
		$report['sitewide_probe']        = self::run_live_sitewide_probe( $force_heal );
		if ( function_exists( 'update_option' ) ) {
			$reg = self::get_remediation_registry();
			$reg['runtime_invariants']  = $report['runtime_invariants'];
			$reg['edge_context_status'] = $report['edge_context_status'];
			$reg['sitewide_probe']      = $report['sitewide_probe'];
			$reg['updated_at']          = gmdate( 'c' );
			update_option( 'mad4b_scp_perf_remediation_registry_v1', $reg, false );
		}
		if ( function_exists( 'update_option' ) ) {
			update_option( 'mad4b_scp_last_perf_parity_audit', $report, false );
		}
		if ( empty( $report['ok'] ) && $report['alerts'] !== $prev_alerts ) {
			@error_log( '[MAD4B SCP perf-parity alert] ' . wp_json_encode( array( 'site' => $report['site'], 'alerts' => $report['alerts'], 'auto_remediation' => $remed ) ) );
		}
		return $report;
	}

	public static function ensure_cron(): void {
		if ( function_exists( 'wp_next_scheduled' ) && function_exists( 'wp_schedule_event' ) ) {
			$next = wp_next_scheduled( 'mad4b_scp_perf_parity_audit_cron' );
			if ( ! $next ) {
				wp_schedule_event( time() + 180, 'hourly', 'mad4b_scp_perf_parity_audit_cron' );
			} elseif ( function_exists( 'wp_get_schedule' ) && wp_get_schedule( 'mad4b_scp_perf_parity_audit_cron' ) === 'daily' && function_exists( 'wp_clear_scheduled_hook' ) ) {
				wp_clear_scheduled_hook( 'mad4b_scp_perf_parity_audit_cron' );
				wp_schedule_event( time() + 180, 'hourly', 'mad4b_scp_perf_parity_audit_cron' );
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
		register_rest_route(
			self::NS,
			'/perf-parity/auto-heal',
			array(
				'methods'             => 'POST',
				'permission_callback' => array( __CLASS__, 'can_manage' ),
				'callback'            => static fn() => rest_ensure_response( self::run_scheduled_audit( true ) ),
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

if (is_readable(__DIR__.'/class-mad4b-scp-grid-policy.php')) {
    require_once __DIR__.'/class-mad4b-scp-grid-policy.php';
}
