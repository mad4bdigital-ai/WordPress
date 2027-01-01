<?php
/**
 * Plugin Name: MAD4B Adaptive CSS Rendering Engine
 * Description: Self-discovering, lifecycle-classified CSS engine (v2.1.0): preserves exact cascade order for externalized core-static CSS, protects script/template/noscript during body style hoisting, normalizes ../ URLs, deduplicates links, coalesces local media=print stylesheets into 3 lifecycle bundles (vendor/mad4b/templates), writes immutable .htaccess for LiteSpeed/Apache, and applies mobile-safe content-visibility.
 * Version: 2.9.2
 */
defined('ABSPATH') || exit;

if (PHP_SAPI === 'cli' || is_admin() || wp_doing_ajax() || wp_doing_cron()) {
    return;
}
if (get_option('mad4b_perf_css_layout_opt_v1', 'on') !== 'on') {
    return;
}

if (!function_exists('mad4b_css_safe_minify')) {
    function mad4b_css_safe_minify(string $css): string {
        $orig_len = strlen($css);
        if ($orig_len < 256) return $css;
        $out = '';
        $pos = 0;
        while (($start = strpos($css, '/*', $pos)) !== false) {
            $out .= substr($css, $pos, $start - $pos);
            $end = strpos($css, '*/', $start + 2);
            if ($end === false) {
                $out .= substr($css, $start);
                $pos = $orig_len;
                break;
            }
            if (substr($css, $start + 2, 1) === '!') {
                $out .= substr($css, $start, ($end + 2) - $start);
            }
            $pos = $end + 2;
        }
        $out .= substr($css, $pos);
        $r1 = preg_replace('#\s+#', ' ', $out);
        if (!is_string($r1)) return $css;
        $r2 = preg_replace('#\s*([{}:;,>~])\s*#', '$1', $r1);
        if (!is_string($r2)) return $css;
        $min = str_replace(';}', '}', trim($r2));
        $new_len = strlen($min);
        if ($new_len === 0 || $new_len < (int) ($orig_len * 0.45) || $new_len >= $orig_len) {
            return $css;
        }
        if (stripos($min, '@font-face') !== false) {
            $ff = preg_replace_callback(
                '#(@font-face\{)([^}]+)(\})#i',
                static function (array $m): string {
                    return stripos($m[2], 'font-display') !== false
                        ? $m[0]
                        : ($m[1] . rtrim($m[2], ';') . ';font-display:swap' . $m[3]);
                },
                $min
            );
            if (is_string($ff)) $min = $ff;
        }
        return $min;
    }
}

if (!function_exists('mad4b_css_normalize_url_path')) {
    function mad4b_css_normalize_url_path(string $path): string {
        $qpos = strpos($path, '?');
        $hpos = strpos($path, '#');
        $cut = strlen($path);
        if ($qpos !== false && $qpos < $cut) $cut = $qpos;
        if ($hpos !== false && $hpos < $cut) $cut = $hpos;
        $base = substr($path, 0, $cut);
        $suffix = substr($path, $cut);
        $parts = [];
        foreach (explode('/', $base) as $seg) {
            if ($seg === '' || $seg === '.') continue;
            if ($seg === '..') {
                array_pop($parts);
                continue;
            }
            $parts[] = $seg;
        }
        return '/' . implode('/', $parts) . $suffix;
    }
}

if (!function_exists('mad4b_css_rewrite_urls')) {
    function mad4b_css_rewrite_urls(string $css, string $base_url_dir): string {
        $res = preg_replace_callback(
            '#url\(\s*([\'"]?)([^\'")]+)\1\s*\)#i',
            static function (array $m) use ($base_url_dir): string {
                $raw = trim($m[2]);
                if ($raw === '' || str_starts_with($raw, 'data:') || str_starts_with($raw, 'http://')
                    || str_starts_with($raw, 'https://') || str_starts_with($raw, '//')
                    || str_starts_with($raw, '/') || str_starts_with($raw, '#')) {
                    return $m[0];
                }
                $joined = mad4b_css_normalize_url_path(rtrim($base_url_dir, '/') . '/' . ltrim($raw, '/'));
                return 'url(' . $m[1] . $joined . $m[1] . ')';
            },
            $css
        );
        return is_string($res) ? $res : $css;
    }
}

if (!function_exists('mad4b_css_write_bundle')) {
    function mad4b_css_write_bundle(string $prefix, string $content, string $bundle_dir, string $bundle_url): string {
        // Ensure LiteSpeed/Apache immutable caching .htaccess exists
        $ht = $bundle_dir . '/.htaccess';
        if (!is_file($ht)) {
            @file_put_contents($ht, "<IfModule mod_headers.c>\n  Header set Cache-Control \"public, max-age=31536000, immutable\"\n</IfModule>\n", LOCK_EX);
        }
        $hash = substr(hash('sha256', $content), 0, 16);
        $file = $prefix . '-' . $hash . '.css';
        $path = $bundle_dir . '/' . $file;
        if (!is_file($path)) {
            $tmp = $path . '.tmp.' . getmypid();
            if (@file_put_contents($tmp, $content, LOCK_EX) === false) {
                @unlink($tmp);
                return '';
            }
            @chmod($tmp, 0644);
            if (!@rename($tmp, $path)) {
                @unlink($tmp);
                return '';
            }
            if (mt_rand(1, 200) === 1) {
                $cutoff = time() - (7 * 86400);
                foreach ((array) @glob($bundle_dir . '/*.css') as $old) {
                    if (is_file($old) && @filemtime($old) < $cutoff) {
                        @unlink($old);
                    }
                }
            }
        }
        return $bundle_url . '/' . $file;
    }
}

add_action('template_redirect', static function (): void {
    if (defined('REST_REQUEST') && REST_REQUEST) return;
    $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    if ($method !== 'GET' && $method !== 'HEAD') return;

    $uploads = wp_get_upload_dir();
    $bundle_dir = rtrim((string) ($uploads['basedir'] ?? ''), '/') . '/mad4b-css-bundles';
    $bundle_url = rtrim(set_url_scheme((string) ($uploads['baseurl'] ?? ''), 'https'), '/') . '/mad4b-css-bundles';
    $home_host = strtolower((string) wp_parse_url(home_url('/'), PHP_URL_HOST));
    $can_bundle = ($bundle_dir !== '/mad4b-css-bundles') && (is_dir($bundle_dir) || @wp_mkdir_p($bundle_dir)) && is_writable($bundle_dir);

    ob_start(static function (string $html) use ($bundle_dir, $bundle_url, $home_host, $can_bundle): string {
        if ($html === '' || stripos($html, '</head>') === false) {
            return $html;
        }

        $dupes_removed = 0;
        $hoisted_count = 0;
        $ext_bytes = 0;
        $coalesced_count = 0;
        $bundles_emitted = 0;
        $bytes_saved = 0;

        // Protect <noscript> blocks while transforming links
        $ns_map = [];
        $tmp = preg_replace_callback(
            '#<noscript\b[^>]*>.*?</noscript>#is',
            static function (array $m) use (&$ns_map): string {
                $k = '<!--MAD4B_NS_' . count($ns_map) . '-->';
                $ns_map[$k] = $m[0];
                return $k;
            },
            $html
        );
        if (is_string($tmp)) $html = $tmp;

        // 1. Deduplicate duplicate real <link rel="stylesheet"> tags
        $seen_hrefs = [];
        $tmp = preg_replace_callback(
            '#<link\b[^>]*\brel=[\'"]stylesheet[\'"][^>]*>#i',
            static function (array $m) use (&$seen_hrefs, &$dupes_removed, &$bytes_saved): string {
                $tag = $m[0];
                if (!preg_match('#\bhref=[\'"]([^\'"]+)[\'"]#i', $tag, $hm)) return $tag;
                $href = html_entity_decode($hm[1], ENT_QUOTES, 'UTF-8');
                if ($href === '') return $tag;
                if (isset($seen_hrefs[$href])) {
                    $dupes_removed++;
                    $bytes_saved += strlen($tag);
                    return '';
                }
                $seen_hrefs[$href] = true;
                return $tag;
            },
            $html
        );
        if (is_string($tmp)) $html = $tmp;

        // 2. Lifecycle Auto-Classifier & Coalescer for local media="print" stylesheets
        if ($can_bundle && get_option('mad4b_perf_css_coalesce_v1', 'on') === 'on') {
            $layers = ['vendor' => [], 'mad4b' => [], 'templates' => []];
            $tmp = preg_replace_callback(
                '#<link\b[^>]*\brel=[\'"]stylesheet[\'"][^>]*>#i',
                static function (array $m) use (&$layers, &$coalesced_count, $home_host): string {
                    $tag = $m[0];
                    if (stripos($tag, 'data-no-bundle') !== false || !preg_match('#\bmedia=[\'"]print[\'"]#i', $tag)) {
                        return $tag;
                    }
                    if (!preg_match('#\bhref=[\'"]([^\'"]+)[\'"]#i', $tag, $hm)) return $tag;
                    $href = html_entity_decode($hm[1], ENT_QUOTES, 'UTF-8');
                    $parts = wp_parse_url($href);
                    $host = strtolower((string) ($parts['host'] ?? ''));
                    if ($host !== '' && $host !== $home_host) return $tag;
                    $url_path = (string) ($parts['path'] ?? '');
                    if (!str_starts_with($url_path, '/wp-content/') && !str_starts_with($url_path, '/wp-includes/')) {
                        return $tag;
                    }
                    if (!str_ends_with(strtolower($url_path), '.css')) return $tag;
                    $abs_path = rtrim(ABSPATH, '/') . $url_path;
                    if (!is_file($abs_path) || !is_readable($abs_path)) return $tag;
                    $css = @file_get_contents($abs_path);
                    if (!is_string($css) || $css === '') return $tag;

                    if (str_contains($url_path, '/uploads/elementor/css/post-')) {
                        $layer = 'templates';
                    } elseif (str_contains($url_path, '/plugins/mad4b-')) {
                        $layer = 'mad4b';
                    } else {
                        $layer = 'vendor';
                    }
                    $css = mad4b_css_rewrite_urls($css, dirname($url_path));
                    $css = mad4b_css_safe_minify($css);
                    $layers[$layer][] = '/* ' . basename($url_path) . " */\n" . $css;
                    $coalesced_count++;
                    return '';
                },
                $html
            );
            if (is_string($tmp)) $html = $tmp;

            $bundle_tags = '';
            foreach (['vendor', 'mad4b', 'templates'] as $layer) {
                if (empty($layers[$layer])) continue;
                $url = mad4b_css_write_bundle('bundle-' . $layer, implode("\n", $layers[$layer]), $bundle_dir, $bundle_url);
                if ($url !== '') {
                    $bundles_emitted++;
                    $bundle_tags .= '<link rel="stylesheet" id="mad4b-bundle-' . $layer . '-v2" href="' . esc_url($url) . '" media="print" onload="this.media=\'all\'" data-mad4b-layer="' . $layer . '" data-no-optimize="1"><noscript><link rel="stylesheet" href="' . esc_url($url) . '" data-no-optimize="1"></noscript>';
                }
            }
            if ($bundle_tags !== '') {
                $hpos = stripos($html, '</head>');
                if ($hpos !== false) {
                    $html = substr_replace($html, $bundle_tags, $hpos, 0);
                }
            }
        }

        // 3. Restore <noscript> blocks
        if ($ns_map) $html = strtr($html, $ns_map);

        // 4. Safely minify inline <style> blocks
        $tmp = preg_replace_callback(
            '#(<style\b([^>]*)>)(.*?)(</style>)#is',
            static function (array $m) use (&$bytes_saved): string {
                if (stripos($m[2], 'data-no-minify') !== false) return $m[0];
                $min = mad4b_css_safe_minify($m[3]);
                if (strlen($min) < strlen($m[3])) {
                    $bytes_saved += (strlen($m[3]) - strlen($min));
                    return $m[1] . $min . $m[4];
                }
                return $m[0];
            },
            $html
        );
        if (is_string($tmp)) $html = $tmp;

        // 5. Externalize large static core inline <style> blocks PRESERVING EXACT CASCADE POSITION
        if ($can_bundle && get_option('mad4b_perf_css_externalize_static_v1', 'on') === 'on') {
            $static_ids = ['astra-theme-css-inline-css', 'wp-block-navigation-inline-css', 'global-styles-inline-css', 'woocommerce-general-inline-css'];
            $core_parts = [];
            $anchor = '<!--MAD4B_CORE_STATIC_ANCHOR-->';
            $anchored = false;
            $tmp = preg_replace_callback(
                '#<style\b([^>]*)>(.*?)</style>#is',
                static function (array $m) use ($static_ids, &$core_parts, &$ext_bytes, &$anchored, $anchor): string {
                    foreach ($static_ids as $sid) {
                        if (str_contains($m[1], 'id="' . $sid . '"') || str_contains($m[1], "id='" . $sid . "'")) {
                            $core_parts[] = '/* ' . $sid . " */\n" . $m[2];
                            $ext_bytes += strlen($m[2]);
                            if (!$anchored) {
                                $anchored = true;
                                return $anchor;
                            }
                            return '';
                        }
                    }
                    return $m[0];
                },
                $html
            );
            if (is_string($tmp) && !empty($core_parts)) {
                $core_url = mad4b_css_write_bundle('core-static', implode("\n", $core_parts), $bundle_dir, $bundle_url);
                if ($core_url !== '') {
                    $tag = '<link rel="stylesheet" id="mad4b-core-static-v2" href="' . esc_url($core_url) . '" media="all" data-no-optimize="1">';
                    $html = str_replace($anchor, $tag, $tmp);
                }
            }
        }

        // 6. Hoist & deduplicate mid-body <style> blocks (PROTECTING <script>, <template>, <noscript>)
        if (get_option('mad4b_perf_css_hoist_body_v1', 'on') === 'on') {
            $fx_hoisted = 0;
            $hpos0 = stripos($html, '</head>');
            if ($hpos0 !== false && preg_match('#<style\b[^>]*id=[\'"]mad4b-fx-views[\'"][^>]*>.*?</style>#is', $html, $fxm, PREG_OFFSET_CAPTURE)) {
                $fx_tag = $fxm[0][0];
                $fx_off = $fxm[0][1];
                if ($fx_off > $hpos0) {
                    $html = substr_replace($html, '', $fx_off, strlen($fx_tag));
                    $html = substr_replace($html, $fx_tag, $hpos0, 0);
                    $fx_hoisted = 1;
                }
            }
            $hpos = stripos($html, '</head>');
            if ($hpos !== false) {
                $head = substr($html, 0, $hpos);
                $body = substr($html, $hpos);
                $masks = [];
                $body_masked = preg_replace_callback(
                    '#<(script|template|noscript)\b[^>]*>.*?</\1>#is',
                    static function (array $m) use (&$masks): string {
                        $k = '<!--MAD4B_BM_' . count($masks) . '-->';
                        $masks[$k] = $m[0];
                        return $k;
                    },
                    $body
                );
                if (is_string($body_masked)) {
                    $seen_body_css = [];
                    $hoisted = [];
                    $body_clean = preg_replace_callback(
                        '#<style\b([^>]*)>(.*?)</style>#is',
                        static function (array $m) use (&$seen_body_css, &$hoisted, &$hoisted_count, &$bytes_saved): string {
                            if (stripos($m[1], 'data-no-hoist') !== false) return $m[0];
                            $css = trim($m[2]);
                            $hoisted_count++;
                            if ($css === '') return '';
                            $sig = sha1($css);
                            if (isset($seen_body_css[$sig])) {
                                $bytes_saved += strlen($css);
                                return '';
                            }
                            $seen_body_css[$sig] = true;
                            $hoisted[] = $css;
                            return '';
                        },
                        $body_masked
                    );
                    if (is_string($body_clean) && !empty($hoisted)) {
                        if ($masks) $body_clean = strtr($body_clean, $masks);
                        $body_css = implode("\n", $hoisted);
                        $body_ext_url = $can_bundle ? mad4b_css_write_bundle('body-consolidated', $body_css, $bundle_dir, $bundle_url) : '';
                        if ($body_ext_url !== '') {
                            $ext_bytes += strlen($body_css);
                            $is_mob_body = function_exists('wp_is_mobile') && wp_is_mobile();
                            if ($is_mob_body) {
                                $consolidated = '<link rel="stylesheet" id="mad4b-body-consolidated-v2" href="' . esc_url($body_ext_url) . '" media="print" onload="this.media=\'all\'" data-no-optimize="1"><noscript><link rel="stylesheet" href="' . esc_url($body_ext_url) . '" data-no-optimize="1"></noscript>';
                            } else {
                                $consolidated = '<link rel="stylesheet" id="mad4b-body-consolidated-v2" href="' . esc_url($body_ext_url) . '" media="all" data-no-optimize="1" data-mad4b-atf-keep="desktop">';
                            }
                        } else {
                            $consolidated = '<style id="mad4b-body-consolidated-v2">' . $body_css . '</style>';
                        }
                        $html = $head . $consolidated . $body_clean;
                    }
                }
            }
        }

        // 6b. Self-discovering allowlist CSS auto-classifier (zero manual defer lists!)
        $deferred_head = 0;
        $deferred_body = 0;
        if (get_option('mad4b_perf_css_defer_head_v1', 'on') === 'on') {
            $is_mob = function_exists('wp_is_mobile') && wp_is_mobile();
            $is_ar  = (bool) preg_match('#<html\b[^>]*\blang=[\'"]ar#i', substr($html, 0, 1200));
            $default_keep = [
                'astra-theme-css',
                'mad4b-core-static',
                'elementor-frontend',
                'elementor-post-',
                'company-header-context-controls',
                'company-native-mobile-navigation',
                'mad4b-header-tour-ux',
                'hfe-nav-menu-widget',
                'tour-rate-native-display',
                'shared-presentation-price-first',
            ];
            if ($is_ar) {
                $default_keep[] = 'cairo.css';
            }
            // Self-discovering ATF widget scan on Desktop (prevents frame-1 FOUC/shift in header, hero, tabs, headline, wave shapes)
            // Universal (Mobile + Desktop) state-hiding / overlay / card-geometry guard:
            // Never defer CSS that hides dropdown submenus (WPML/WCML), styles consent overlays, or locks ATF city card geometry.
            $state_keep = 0;
            if (get_option('mad4b_perf_css_state_hide_guard_v1', 'on') === 'on') {
                $univ_map = [
                    'wpml-ls'        => ['wpml-legacy-dropdown', 'wcml-dropdown'],
                    'mad4b-consent'  => ['mad4b-consent-gateway'],
                    'mad4b-city'     => ['mad4b-city-geometry-parity'],
                    'company-header' => ['header-control-appearance'],
                    'header-control' => ['header-control-appearance'],
                    'hero-poster'       => ['mad4b-hero-poster'],
                    'jet-smart-filters' => ['mad4b-bundle-mad4b-v2', 'mad4b-body-consolidated-v2'],
                    'jet-checkboxes'    => ['mad4b-bundle-mad4b-v2', 'mad4b-body-consolidated-v2'],
                    'jet-listing-grid'  => ['jet-engine-frontend', 'mad4b-bundle-mad4b-v2'],
                    'swiper'            => ['swiper-css', 'e-swiper-css'],
                ];
                // v2.9.6: bundle-vendor-v2 (~942KB) and bundle-templates-v2 (~498KB) contain zero Hero/ATF templates; keep them async (media="print" onload="all") to cut render-blocking CSS by ~1.44MB.
                foreach ($univ_map as $marker => $handles) {
                    if (stripos($html, $marker) !== false) {
                        foreach ($handles as $h) {
                            if (!in_array($h, $default_keep, true)) {
                                $default_keep[] = $h;
                                $state_keep++;
                            }
                        }
                    }
                }
            }
            $atf_detected = $state_keep;
            $desktop_atf_sync = (!$is_mob) && (get_option('mad4b_perf_css_desktop_atf_sync_v1', 'on') === 'on');
            if ($desktop_atf_sync) {
                $bpos = stripos($html, '<body');
                // Scan header/mega-menu slice PLUS first 160 KB of main content so mega-menu HTML never hides hero/headline/shape widgets
                $atf_slice = '';
                if ($bpos !== false) {
                    $atf_slice = substr($html, $bpos, 450000);
                    foreach (['data-elementor-type="wp-page"', 'data-elementor-type="archive"', 'data-elementor-type="single"', '<main'] as $main_marker) {
                        $mpos = stripos($html, $main_marker, $bpos);
                        if ($mpos !== false && $mpos > ($bpos + 290000)) {
                            $atf_slice .= substr($html, $mpos, 160000);
                            break;
                        }
                    }
                }
                if ($atf_slice !== '') {
                    $atf_map = [
                        'icon-list'               => ['widget-icon-list', 'custom-widget-icon-list', 'hfe-icons-list'],
                        'e-n-tabs'                => ['nested-tabs'],
                        'nested-tabs'             => ['nested-tabs'],
                        'elementor-headline'      => ['animated-headline'],
                        'animated-headline'       => ['animated-headline'],
                        'elementor-shape'         => ['e-shapes', 'shapes.min.css'],
                        'e-shape'                 => ['e-shapes', 'shapes.min.css'],
                        'ast-desktop'             => ['astra-addon'],
                        'jet-blocks'              => ['jet-blocks'],
                        'mad4b-body-consolidated' => ['mad4b-body-consolidated'],
                        'header-control'          => ['header-control-appearance'],
                        'company-header'          => ['header-control-appearance'],
                        'elementor-widget-heading'=> ['widget-heading'],
                        'elementor-widget-image'  => ['widget-image'],
                        'mad4b-dfsb'                => ['mad4b-dfsb-container-background'],
                        'hero-poster'             => ['mad4b-hero-poster'],
                        'jet-smart-filters'       => ['jet-smart-filters', 'mad4b-unified-date'],
                    ];
                    foreach ($atf_map as $marker => $handles) {
                        if (stripos($atf_slice, $marker) !== false) {
                            foreach ($handles as $h) {
                                if (!in_array($h, $default_keep, true)) {
                                    $default_keep[] = $h;
                                    $atf_detected++;
                                }
                            }
                        }
                    }
                    // Always keep desktop mega-menu, body-consolidated & icon-list if header exists above the fold
                    foreach (['mad4b-body-consolidated', 'widget-icon-list', 'hfe-icons-list', 'widget-mega-menu', 'hfe-mega-menu', 'astra-addon', 'header-control-appearance', 'mad4b-hero-poster', 'product-native-navigation', 'hfe-style', 'jet-blocks', 'mad4b-dfsb-container-background'] as $dk) {
                        if (!in_array($dk, $default_keep, true)) {
                            $default_keep[] = $dk;
                        }
                    }
                }
            }
            $extra_keep = get_option('mad4b_perf_css_keep_sync_v1', []);
            if (is_array($extra_keep)) {
                $default_keep = array_values(array_unique(array_merge($default_keep, array_filter(array_map('strval', $extra_keep)))));
            }
            $hpos = stripos($html, '</head>');
            if ($hpos !== false) {
                $head = substr($html, 0, $hpos);
                $rest = substr($html, $hpos);
                $head_new = preg_replace_callback(
                    '#<noscript\b[^>]*>.*?</noscript>|<link\b[^>]*\brel=[\'"]stylesheet[\'"][^>]*>#is',
                    static function (array $m) use ($default_keep, $is_mob, &$deferred_head): string {
                        $tag = $m[0];
                        if (stripos($tag, '<noscript') === 0) return $tag;
                        if (stripos($tag, 'media="print"') !== false || stripos($tag, "media='print'") !== false || stripos($tag, 'data-no-defer') !== false || stripos($tag, 'onload=') !== false) {
                            // Promote already-emitted async bundles/consolidated CSS to media="all" when guarded by $default_keep
                            if (stripos($tag, 'data-no-defer') === false && (stripos($tag, 'mad4b-bundle-') !== false || stripos($tag, 'mad4b-body-consolidated') !== false)) {
                                foreach ($default_keep as $keep) {
                                    if ($keep !== '' && stripos($tag, $keep) !== false) {
                                        $p = preg_replace('#\s+media=(?:"[^"]*"|\'[^\']*\')#i', '', $tag);
                                        $p = preg_replace('#\s+onload=(?:"[^"]*"|\'[^\']*\')#i', '', (string) $p);
                                        $p = rtrim(substr((string) $p, 0, -1), " \t\r\n/") . ' media="all" data-mad4b-bundle-promoted="1">';
                                        return $p;
                                    }
                                }
                            }
                            return $tag;
                        }
                        // Mobile never needs desktop mega-menu CSS blocking initial paint
                        $force_mob_defer = $is_mob && (stripos($tag, 'mega-menu') !== false);
                        if (!$force_mob_defer) {
                            foreach ($default_keep as $keep) {
                                if ($keep !== '' && stripos($tag, $keep) !== false) {
                                    return $tag;
                                }
                            }
                        }
                        $deferred_head++;
                        $t = preg_replace('#\s+media=[\'"][^\'"]*[\'"]#i', '', $tag);
                        if (!is_string($t)) return $tag;
                        $deferred_tag = rtrim(substr($t, 0, -1), " \t\r\n/") . ' media="print" onload="this.media=\'all\'" data-mad4b-css-defer="auto">';
                        if (preg_match('#\bhref=[\'"]([^\'"]+)[\'"]#i', $tag, $hm)) {
                            $deferred_tag .= '<noscript><link rel="stylesheet" href="' . $hm[1] . '" data-no-optimize="1"></noscript>';
                        }
                        return $deferred_tag;
                    },
                    $head
                );
                if (is_string($head_new)) $head = $head_new;
                // v2.9.8: Remove HFE stock twin CSS only when Elementor custom-breakpoint copy is active AND sync (not media="print") in <head>
                $twin_map = [
                    'widget-icon-list-css' => 'hfe-icons-list-css',
                    'widget-mega-menu-css' => 'hfe-mega-menu-css',
                ];
                foreach ($twin_map as $custom_id => $stock_id) {
                    $custom_sync = false;
                    if (preg_match('#<link\b[^>]*\bid=[\'"]' . preg_quote($custom_id, '#') . '[\'"][^>]*>#i', $head, $cm)) {
                        $custom_sync = (stripos($cm[0], 'media="print"') === false && stripos($cm[0], "media='print'") === false);
                    }
                    if ($custom_sync && stripos($head, $stock_id) !== false) {
                        $head = (string) preg_replace('#<link\b[^>]*\bid=[\'"]' . preg_quote($stock_id, '#') . '[\'"][^>]*>#i', '', $head, 1);
                        $dupes_removed++;
                    }
                }

                // Auto-defer ALL non-noscript <body> <link rel="stylesheet"> tags
                $rest_new = preg_replace_callback(
                    '#<noscript\b[^>]*>.*?</noscript>|<script\b[^>]*>.*?</script>|<link\b[^>]*\brel=[\'"]stylesheet[\'"][^>]*>#is',
                    static function (array $m) use (&$deferred_body, $desktop_atf_sync, $default_keep): string {
                        $tag = $m[0];
                        if (stripos($tag, '<noscript') === 0 || stripos($tag, '<script') === 0) return $tag;
                        if (stripos($tag, 'media="print"') !== false || stripos($tag, "media='print'") !== false || stripos($tag, 'data-no-defer') !== false || stripos($tag, 'onload=') !== false) {
                            return $tag;
                        }
                        if ($desktop_atf_sync) {
                            foreach ($default_keep as $keep) {
                                if ($keep !== '' && stripos($tag, $keep) !== false) {
                                    return $tag;
                                }
                            }
                        }
                        $deferred_body++;
                        $t = preg_replace('#\s+media=[\'"][^\'"]*[\'"]#i', '', $tag);
                        if (!is_string($t)) return $tag;
                        $deferred_btag = rtrim(substr($t, 0, -1), " \t\r\n/") . ' media="print" onload="this.media=\'all\'">';
                        if (preg_match('#\bhref=[\'"]([^\'"]+)[\'"]#i', $tag, $hm)) {
                            $deferred_btag .= '<noscript><link rel="stylesheet" href="' . $hm[1] . '" data-no-optimize="1"></noscript>';
                        }
                        return $deferred_btag;
                    },
                    $rest
                );
                if (is_string($rest_new)) $rest = $rest_new;
                $html = $head . $rest;
            }
        }

        // 6c. Focus mobile bandwidth on the single true LCP image (max 1 preload image & 1 fetchpriority=high <img>)
        $lcp_trimmed = 0;
        if (get_option('mad4b_perf_single_lcp_v1', 'on') === 'on') {
            $hpos = stripos($html, '</head>');
            if ($hpos !== false) {
                $head = substr($html, 0, $hpos);
                $rest = substr($html, $hpos);
                $seen_preload_img = false;
                $head_new = preg_replace_callback(
                    '#<link\b[^>]*\brel=[\'"]preload[\'"][^>]*\bas=[\'"]image[\'"][^>]*>#i',
                    static function (array $m) use (&$seen_preload_img, &$lcp_trimmed): string {
                        if (!$seen_preload_img) {
                            $seen_preload_img = true;
                            return $m[0];
                        }
                        $lcp_trimmed++;
                        return '';
                    },
                    $head
                );
                if (is_string($head_new)) $head = $head_new;

                $seen_fp_high = false;
                $rest_new = preg_replace_callback(
                    '#<img\b[^>]*\bfetchpriority=[\'"]high[\'"][^>]*>#i',
                    static function (array $m) use (&$seen_fp_high, &$lcp_trimmed): string {
                        if (!$seen_fp_high) {
                            $seen_fp_high = true;
                            return $m[0];
                        }
                        $lcp_trimmed++;
                        $t = preg_replace('#\s*\bfetchpriority=[\'"]high[\'"]#i', '', $m[0]);
                        return is_string($t) ? $t : $m[0];
                    },
                    $rest
                );
                if (is_string($rest_new)) $rest = $rest_new;
                $html = $head . $rest;
            }
        }

        // 7. Mobile-safe below-the-fold content-visibility
        $cv_css = '<style id="mad4b-btf-css-opt-v1">@media (max-width:1024px){[data-elementor-type="wp-page"]>.e-con.e-parent:nth-child(n+3),[data-elementor-type="wp-page"]>.elementor-section:nth-child(n+3),[data-elementor-type="footer"],footer.site-footer{content-visibility:auto;contain-intrinsic-size:auto 700px}.jet-listing-grid__items:not(.jet-listing-grid__masonry):not(.swiper-wrapper)>.jet-listing-grid__item:nth-child(n+3){content-visibility:auto;contain-intrinsic-size:auto 360px}}@media (min-width:1025px){[data-elementor-type="wp-page"]>.e-con.e-parent:nth-child(n+4),[data-elementor-type="footer"],footer.site-footer{content-visibility:auto;contain-intrinsic-size:auto 650px}.jet-listing-grid__items:not(.jet-listing-grid__masonry):not(.swiper-wrapper)>.jet-listing-grid__item:nth-child(n+5){content-visibility:auto;contain-intrinsic-size:auto 380px}}</style>';
        $hpos = stripos($html, '</head>');
        
        // 7b. Site-wide self-generalizing SSR pre-init Swiper geometry guard (all pages & sliders)
        if ($hpos !== false && str_contains($html, 'jet-listing-grid__slider') && !str_contains($html, 'mad4b-ssr-slider-geometry-guard')) {
            $kit_id = function_exists('get_option') ? (int) get_option('elementor_active_kit', 0) : 0;
            $kit_ps = ($kit_id > 0 && function_exists('get_post_meta')) ? get_post_meta($kit_id, '_elementor_page_settings', true) : [];
            $bp_mob = (is_array($kit_ps) && !empty($kit_ps['viewport_mobile'])) ? (int) $kit_ps['viewport_mobile'] : 767;
            $bp_tab = (is_array($kit_ps) && !empty($kit_ps['viewport_tablet'])) ? (int) $kit_ps['viewport_tablet'] : 991;
            if ($bp_mob < 480 || $bp_mob > 1024) $bp_mob = 767;
            if ($bp_tab <= $bp_mob || $bp_tab > 1440) $bp_tab = 991;
            $bp_desk_min = $bp_tab + 1;
            $bp_tab_min  = $bp_mob + 1;
            $s = '.jet-listing-grid__slider:not(.swiper-initialized)';
            $rules = [
                "{$s}{overflow:hidden!important}",
                "{$s}>.swiper-wrapper{display:flex!important;flex-wrap:nowrap!important}",
            ];
            $d_rules = [];
            for ($c = 1; $c <= 6; $c++) {
                $w = ($c === 1) ? '100%' : "calc(100% / {$c})";
                $d_rules[] = "{$s}>.swiper-wrapper.grid-col-desk-{$c}>.swiper-slide{flex:0 0 {$w}!important;width:{$w}!important;max-width:{$w}!important;box-sizing:border-box!important}";
            }
            $t_rules = [];
            for ($c = 1; $c <= 4; $c++) {
                $w = ($c === 1) ? '100%' : "calc(100% / {$c})";
                $t_rules[] = "{$s}>.swiper-wrapper.grid-col-tablet-{$c}>.swiper-slide{flex:0 0 {$w}!important;width:{$w}!important;max-width:{$w}!important;box-sizing:border-box!important}";
            }
            $m_rules = [];
            for ($c = 1; $c <= 3; $c++) {
                $w = ($c === 1) ? '100%' : "calc(100% / {$c})";
                $m_rules[] = "{$s}>.swiper-wrapper.grid-col-mobile-{$c}>.swiper-slide{flex:0 0 {$w}!important;width:{$w}!important;max-width:{$w}!important;box-sizing:border-box!important}";
            }
            $rules[] = "@media (min-width:{$bp_desk_min}px){" . implode('', $d_rules) . "}";
            $rules[] = "@media (min-width:{$bp_tab_min}px) and (max-width:{$bp_tab}px){" . implode('', $t_rules) . "}";
            $rules[] = "@media (max-width:{$bp_mob}px){" . implode('', $m_rules) . "}";
            $sg_css = '<style id="mad4b-ssr-slider-geometry-guard" data-no-optimize="1" data-bp-mob="' . $bp_mob . '" data-bp-tab="' . $bp_tab . '">' . implode('', $rules) . '</style>';
            $html = substr_replace($html, $sg_css, $hpos, 0);
            $hpos += strlen($sg_css);
        }

        if ($hpos !== false && !str_contains($html, 'mad4b-btf-css-opt-v1')) {
            $html = substr_replace($html, $cv_css, $hpos, 0);
        }

        // v2.9.8: Single-page / mobile-layout runtime guard — skip <noscript>, promote bundle-templates ONLY on singular tours
        $is_single_tour = (function_exists('is_singular') && is_singular('tours-and-activities'));
        $is_mob_rt = (stripos($html, 'data-mad4b-mobile-layout-runtime="1"') !== false);
        if ($is_single_tour || $is_mob_rt) {
            $html = preg_replace_callback(
                '#<noscript\b[^>]*>.*?</noscript>|<link\b[^>]*\brel=[\'"]stylesheet[\'"][^>]*>#is',
                static function (array $mm) use ($is_single_tour): string {
                    $t = $mm[0];
                    if (stripos($t, '<noscript') === 0) {
                        return $t;
                    }
                    if (stripos($t, 'media="print"') === false && stripos($t, "media='print'") === false) {
                        return $t;
                    }
                    $promote_tpl = $is_single_tour && (stripos($t, 'mad4b-bundle-templates-') !== false);
                    if ($promote_tpl
                        || stripos($t, 'data-mad4b-mobile-layout-runtime') !== false
                        || stripos($t, 'mad4b-tour-toc-native-') !== false
                        || stripos($t, 'mobile-layout.css') !== false) {
                        $p = preg_replace('#\s+media=(?:"[^"]*"|\'[^\']*\')#i', '', $t);
                        $p = preg_replace('#\s+onload=(?:"[^"]*"|\'[^\']*\')#i', '', (string) $p);
                        $p = preg_replace('#\s+data-mad4b-css-defer=(?:"[^"]*"|\'[^\']*\')#i', '', (string) $p);
                        return rtrim(substr((string) $p, 0, -1), " \t\r\n/") . ' media="all" data-mad4b-single-promoted="1">';
                    }
                    return $t;
                },
                $html
            ) ?? $html;
        }

        // Self-healing critical state guard: JSF hidden checkbox input (missing from some mobile vendor bundles) + FX view safety
        $guard_css = '';
        if (stripos($html, 'jet-checkboxes-list__input') !== false && stripos($html, 'mad4b-jsf-cb-guard') === false) {
            $guard_css .= '.jet-checkboxes-list .jet-checkboxes-list__item .jet-checkboxes-list__input{outline:0;visibility:hidden;margin:0;float:left;font-size:inherit;width:0;height:0;display:none!important}';
        }
        if (stripos($html, 'class="m4-money"') !== false) {
            $fx_codes = ['USD', 'EUR', 'GBP', 'EGP'];
            if (preg_match_all('#\bm4-([A-Z]{3})\b#', $html, $fxm)) {
                foreach ($fxm[1] as $fc) {
                    if (!in_array($fc, $fx_codes, true)) {
                        $fx_codes[] = $fc;
                    }
                }
            }
            sort($fx_codes);
            $guard_css .= '.m4-money>.m4-unit{display:none!important}.m4-money[data-m4-view="base"]>.m4-default{display:inline!important}';
            foreach ($fx_codes as $fc) {
                $guard_css .= '.m4-money[data-m4-view="' . $fc . '"]>.m4-' . $fc . '{display:inline!important}';
            }
        }
        if ($guard_css !== '' && stripos($html, 'id="mad4b-jsf-cb-guard"') === false) {
            $hp = stripos($html, '</head>');
            if ($hp !== false) {
                $html = substr_replace($html, '<style id="mad4b-jsf-cb-guard" data-no-optimize="1">' . $guard_css . '</style>', $hp, 0);
            }
        }

        // v2.9.9: 1) Device-scoped ATF Critical CSS extractor (Header + first 2 sections on mobile / 3 on desktop)
        // Extracts matching rules from local deferred bundle-templates-*.css so widgets like nested-tabs paint final colors at T0.
        $atf_css_bytes = 0;
        $atf_scope = $is_mob ? 'mobile_2sec' : 'desktop_3sec';
        $atf_max_sec = $is_mob ? 2 : 3;
        $atf_cap_bytes = $is_mob ? 32768 : 49152;
        if (stripos($html, 'id="mad4b-atf-critical-v1"') === false
            && preg_match('#<link\b[^>]*id=["\']mad4b-bundle-templates-v2["\'][^>]*>#i', $html, $tbm_tag) && stripos($tbm_tag[0], 'media="print"') !== false && preg_match('#\bhref=["\']([^"\']+)["\']#i', $tbm_tag[0], $tbm)
        ) {
            $tpl_url = html_entity_decode($tbm[1], ENT_QUOTES, 'UTF-8');
            $tpl_path = '';
            if (preg_match('#(/wp-content/uploads/mad4b-css-bundles/bundle-templates-[a-f0-9]+\.css)#i', $tpl_url, $pm)) {
                $cand = (defined('ABSPATH') ? rtrim(ABSPATH, '/') : '') . $pm[1];
                if ($cand !== '' && is_file($cand) && is_readable($cand)) {
                    $tpl_path = $cand;
                }
            }
            if ($tpl_path !== '') {
                $bpos = stripos($html, '<body');
                $atf_dom = '';
                if ($bpos !== false) {
                    // Header region
                    if (preg_match('#<(?:header\b|[^>]*data-elementor-type=["\']header["\'][^>]*>).*?(?:</header>|(?=<div[^>]*data-elementor-type=["\'](?:wp-page|archive|single)["\'])|<main\b)#is', substr($html, $bpos), $hm)) {
                        $atf_dom .= $hm[0];
                    } else {
                        $atf_dom .= substr($html, $bpos, 180000);
                    }
                    // First N top-level sections inside main/page container
                    $main_off = $bpos;
                    foreach (['data-elementor-type="wp-page"', 'data-elementor-type="archive"', 'data-elementor-type="single"', '<main'] as $mk) {
                        $mp = stripos($html, $mk, $bpos);
                        if ($mp !== false) {
                            $main_off = $mp;
                            break;
                        }
                    }
                    $main_tail = substr($html, $main_off, 520000);
                    $sec_pos = [];
                    if (preg_match_all('#class=["\'][^"\']*\b(?:e-parent|elementor-section)\b[^"\']*["\']#i', $main_tail, $sm, PREG_OFFSET_CAPTURE)) {
                        foreach ($sm[0] as $match) {
                            $sec_pos[] = $match[1];
                            if (count($sec_pos) > $atf_max_sec) {
                                break;
                            }
                        }
                    }
                    if (count($sec_pos) > $atf_max_sec) {
                        $atf_dom .= substr($main_tail, 0, $sec_pos[$atf_max_sec]);
                    } else {
                        $atf_dom .= substr($main_tail, 0, 260000);
                    }
                }
                if ($atf_dom !== '') {
                    $has_tabs = (stripos($atf_dom, 'e-n-tab-title') !== false || stripos($atf_dom, 'elementor-widget-nested-tabs') !== false);
                    $el_ids = [];
                    if (preg_match_all('#\belementor-element-([a-f0-9]{6,10})\b#i', $atf_dom, $em)) {
                        foreach (array_unique($em[1]) as $eid) {
                            $el_ids['elementor-element-' . strtolower($eid)] = true;
                        }
                    }
                    $raw_css = (string) file_get_contents($tpl_path);
                    if ($raw_css !== '' && ($has_tabs || !empty($el_ids))) {
                        $out_rules = [];
                        $out_len = 0;
                        // Extract CSS rules while preserving @media / @supports / @container wrappers natively
                        $parse_css_rules = static function (string $css_text, string $media_ctx = '') use (&$parse_css_rules): array {
                            $rules_out = [];
                            $len = strlen($css_text);
                            $pos = 0;
                            while ($pos < $len) {
                                $open = strpos($css_text, '{', $pos);
                                if ($open === false) {
                                    break;
                                }
                                $header = trim(substr($css_text, $pos, $open - $pos));
                                $depth = 1;
                                $cur = $open + 1;
                                while ($cur < $len && $depth > 0) {
                                    $ch = $css_text[$cur];
                                    if ($ch === '{') {
                                        $depth++;
                                    } elseif ($ch === '}') {
                                        $depth--;
                                    }
                                    $cur++;
                                }
                                if ($depth !== 0) {
                                    break;
                                }
                                $body = substr($css_text, $open + 1, ($cur - $open) - 2);
                                $pos = $cur;
                                if ($header === '') {
                                    continue;
                                }
                                if (strpos($header, '@') === 0) {
                                    $h_low = strtolower($header);
                                    if (strpos($h_low, '@media') === 0 || strpos($h_low, '@supports') === 0 || strpos($h_low, '@container') === 0 || strpos($h_low, '@layer') === 0) {
                                        $nested_ctx = ($media_ctx === '') ? $header : ($media_ctx . '{' . $header);
                                        foreach ($parse_css_rules($body, $nested_ctx) as $nr) {
                                            $rules_out[] = $nr;
                                        }
                                    }
                                    continue;
                                }
                                $body_t = trim($body);
                                if ($body_t === '') {
                                    continue;
                                }
                                $rules_out[] = [$header, $body_t, $media_ctx];
                            }
                            return $rules_out;
                        };
                        $parsed_rules = $parse_css_rules($raw_css);
                        if (!empty($parsed_rules)) {
                            $pass1 = [];
                            $pass2 = [];
                            foreach ($parsed_rules as $rule) {
                                [$sel, $decl, $media_ctx] = $rule;
                                $inner = $sel . '{' . $decl . '}';
                                if ($media_ctx !== '') {
                                    $parts = explode('{', $media_ctx);
                                    $chunk = implode('{', $parts) . '{' . $inner . str_repeat('}', count($parts));
                                } else {
                                    $chunk = $inner;
                                }
                                // PASS 1: nested-tabs / aria-selected / pill styling (highest priority — prevents dark-teal -> gold/white flash!)
                                if ($has_tabs && stripos($sel, 'native-destinations-tabs') === false && (stripos($sel, 'e-n-tab-title') !== false || stripos($sel, 'e-n-tabs-heading') !== false || stripos($decl, '--n-tabs-title-') !== false)) {
                                    $pass1[] = $chunk;
                                    continue;
                                }
                                // PASS 2: exact ATF elementor-element-<id> rules
                                if (!empty($el_ids) && stripos($sel, 'elementor-element-') !== false) {
                                    if (preg_match_all('#\belementor-element-([a-f0-9]{6,10})\b#i', $sel, $sem)) {
                                        foreach ($sem[1] as $seid) {
                                            if (isset($el_ids['elementor-element-' . strtolower($seid)])) {
                                                $pass2[] = $chunk;
                                                break;
                                            }
                                        }
                                    }
                                }
                            }
                            foreach (array_merge($pass1, $pass2) as $chunk) {
                                $clen = strlen($chunk);
                                if (($out_len + $clen) > $atf_cap_bytes) {
                                    break;
                                }
                                $out_rules[] = $chunk;
                                $out_len += $clen;
                            }
                        }
                        if (!empty($out_rules)) {
                            $hp = stripos($html, '</head>');
                            if ($hp !== false) {
                                $css_tag = '<style id="mad4b-atf-critical-v1" data-no-optimize="1" data-atf-scope="' . $atf_scope . '">' . implode('', $out_rules) . '</style>';
                                $html = substr_replace($html, $css_tag, $hp, 0);
                                $atf_css_bytes = $out_len;
                            }
                        }
                    }
                }
            }
        }

        // v2.9.9: 2) Region-based Header media priority — remove loading="lazy" / fetchpriority="low" on header logos, flags & icons
        $hdr_eager = 0;
        $bpos_h = stripos($html, '<body');
        if ($bpos_h !== false) {
            $body_part = substr($html, $bpos_h);
            $h_new = preg_replace_callback(
                '#<header\b[^>]*>.*?</header>#is',
                static function (array $hm) use (&$hdr_eager): string {
                    return (string) preg_replace_callback(
                        '#<img\b[^>]*>#is',
                        static function (array $im) use (&$hdr_eager): string {
                            $tag = $im[0];
                            if (stripos($tag, 'loading="lazy"') === false && stripos($tag, "loading='lazy'") === false && stripos($tag, 'fetchpriority="low"') === false && stripos($tag, "fetchpriority='low'") === false && stripos($tag, 'fetchpriority="high"') === false && stripos($tag, "fetchpriority='high'") === false) {
                                return $tag;
                            }
                            $t = preg_replace('#\s+loading=(?:"lazy"|\'lazy\')#i', ' loading="eager"', $tag);
                            $t = preg_replace('#\s+decoding=(?:"async"|\'async\')#i', ' decoding="sync"', (string) $t);
                            $t = preg_replace('#\s+fetchpriority=(?:"(?:low|high)"|\'(?:low|high)\')#i', '', (string) $t);
                            if ($t !== $tag) {
                                $hdr_eager++;
                            }
                            return (string) $t;
                        },
                        $hm[0]
                    );
                },
                $body_part
            );
            if (is_string($h_new)) {
                // Also upgrade any WPML flag or cropped logo outside <header> (e.g. Elementor header container)
                $h_new = (string) preg_replace_callback(
                    '#<img\b[^>]*>#is',
                    static function (array $im) use (&$hdr_eager): string {
                        $tag = $im[0];
                        if (stripos($tag, 'mad4b-footer-logo') !== false) {
                            return $tag;
                        }
                        $is_flag_or_logo = (stripos($tag, 'wpml-ls-flag') !== false)
                            || (stripos($tag, 'cropped-') !== false && stripos($tag, 'footer') === false);
                        if (!$is_flag_or_logo) {
                            return $tag;
                        }
                        if (stripos($tag, 'loading="lazy"') === false && stripos($tag, "loading='lazy'") === false && stripos($tag, 'fetchpriority="low"') === false && stripos($tag, "fetchpriority='low'") === false && stripos($tag, 'fetchpriority="high"') === false && stripos($tag, "fetchpriority='high'") === false) {
                            return $tag;
                        }
                        $t = preg_replace('#\s+loading=(?:"lazy"|\'lazy\')#i', ' loading="eager"', $tag);
                        $t = preg_replace('#\s+decoding=(?:"async"|\'async\')#i', ' decoding="sync"', (string) $t);
                        $t = preg_replace('#\s+fetchpriority=(?:"(?:low|high)"|\'(?:low|high)\')#i', '', (string) $t);
                        if ($t !== $tag) {
                            $hdr_eager++;
                        }
                        return (string) $t;
                    },
                    $h_new
                );
                if ($hdr_eager > 0) {
                    $html = substr($html, 0, $bpos_h) . $h_new;
                }
            }
        }

        // v2.9.12: Self-generalizing LCP preload discovery — ensures every device class (including Desktop >=768px)
        // has a matching <link rel="preload" as="image" fetchpriority="high"> for the actual --mad4b-lcp-image URL.
        $lcp_auto = 0;
        if (stripos($html, '--mad4b-lcp-image') !== false) {
            $has_desk_preload = false;
            if (preg_match_all('#<link\b[^>]*rel=["\']preload["\'][^>]*as=["\']image["\'][^>]*>#i', $html, $plm)) {
                foreach ($plm[0] as $pl_tag) {
                    $has_mob_only = (stripos($pl_tag, 'max-width') !== false && stripos($pl_tag, 'min-width') === false);
                    if (!$has_mob_only && stripos($pl_tag, 'fetchpriority="high"') !== false) {
                        $has_desk_preload = true;
                        break;
                    }
                }
            }
            if (!$has_desk_preload) {
                $desk_url = '';
                // Pick the last (desktop/default) --mad4b-lcp-image URL outside a max-width media query if possible
                if (preg_match_all('#--mad4b-lcp-image\s*:\s*url\(\s*["\']?([^"\'\)\s]+)["\']?\s*\)#i', $html, $lm)) {
                    $candidates = array_values(array_unique($lm[1]));
                    if (!empty($candidates)) {
                        $desk_url = end($candidates);
                    }
                }
                if ($desk_url !== '') {
                    $hp_lcp = stripos($html, '</head>');
                    if ($hp_lcp !== false) {
                        $preload_tag = '<link rel="preload" as="image" fetchpriority="high" href="' . esc_url($desk_url) . '" media="(min-width:768px)" data-mad4b-auto-lcp="1">';
                        $html = substr_replace($html, $preload_tag, $hp_lcp, 0);
                        $lcp_auto = 1;
                    }
                }
            }
        }

        if (!headers_sent()) {
            header('X-MAD4B-CSS-Engine: v2.9.12;mode=' . ($is_mob ? 'mobile_async' : 'desktop_atf_guard') . ';fx_hoist=' . ($fx_hoisted ?? 0) . ';atf_keep=' . ($atf_detected ?? 0) . ';dedupe=' . $dupes_removed . ';coalesced=' . $coalesced_count . ';bundles=' . $bundles_emitted . ';ext=' . $ext_bytes . ';hoist=' . $hoisted_count . ';defer=' . $deferred_head . ';defer_body=' . $deferred_body . ';lcp_trim=' . $lcp_trimmed . ';atf_scope=' . $atf_scope . ';atf_css_b=' . $atf_css_bytes . ';hdr_eager=' . $hdr_eager . ';lcp_auto=' . $lcp_auto . ';saved=' . $bytes_saved, true);
        }
        return $html;
    });
}, 1);
