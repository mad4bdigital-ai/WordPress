<?php
/**
 * Plugin Name: MAD4B Adaptive JS Auto-Defer & Heavy-DOM Guard
 * Version: 1.5.1
 * Description: Self-discovering, device-aware, inline-dependency-safe JS defer classifier and dynamic heavy-DOM containment for anonymous frontend GET/HEAD requests. Zero hardcoded site URLs or paths.
 */
if (!defined('ABSPATH')) {
    exit;
}

add_action('template_redirect', static function (): void {
    if (is_admin() || wp_doing_ajax() || wp_doing_cron() || (defined('REST_REQUEST') && REST_REQUEST)) {
        return;
    }
    $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    if ($method !== 'GET' && $method !== 'HEAD') {
        return;
    }
    if (is_user_logged_in()) {
        return;
    }
    if (function_exists('is_cart') && is_cart()) return;
    if (function_exists('is_checkout') && is_checkout()) return;
    if (function_exists('is_account_page') && is_account_page()) return;
    if (get_option('mad4b_perf_js_auto_defer_v1', 'on') !== 'on') {
        return;
    }

    $is_mob = function_exists('wp_is_mobile') && wp_is_mobile();
    $desktop_atf_js = (!$is_mob) && (get_option('mad4b_perf_js_desktop_atf_sync_v1', 'on') === 'on');
    $inline_dep_guard = (get_option('mad4b_perf_js_inline_dep_guard_v1', 'on') === 'on');

    $keep_sync_default = [
        'jquery-core',
        'jquery.min.js',
        '/jquery.js',
        'jquery-migrate',
        'wp-polyfill',
        'regenerator-runtime',
        'wp-hooks',
        'wp-i18n',
        'elementor-webpack-runtime',
        'id="elementor-frontend-js"',
        "id='elementor-frontend-js'",
        'id="elementor-frontend-modules-js"',
        'id="elementor-pro-frontend-js"',
        'mad4b-elementor-anchor-coalesced-',
        'id="jet-plugins-js"',
        'webpack.runtime',
        'jquery-ui-core',
        'ui/core.min.js',
        'js.stripe.com',
        'paypal.com/sdk',
        'recaptcha',
        'turnstile',
        'challenges.cloudflare',
    ];
    if ($desktop_atf_js) {
        $keep_sync_default = array_merge($keep_sync_default, [
            'header-context-controls.js',
            'header-market-country-search.js',
            'container-dynamic-background.js',
            'recipe-registry.js',
            'frontend-form-recipe.js',
            'themes/astra/assets/js/minified/frontend.min.js',
            'uploads/astra-addon/astra-addon-',
        ]);
    }
    $extra_keep = get_option('mad4b_perf_js_keep_sync_v1', []);
    if (is_array($extra_keep)) {
        $keep_sync_default = array_values(array_unique(array_merge($keep_sync_default, array_filter(array_map('strval', $extra_keep)))));
    }

    ob_start(static function (string $html) use ($keep_sync_default, $is_mob, $desktop_atf_js, $inline_dep_guard): string {
        if (strlen($html) < 512 || stripos($html, '<html') === false) {
            return $html;
        }
        $auto_deferred = 0;
        $kept_sync = 0;
        $dep_keep = 0;
        $undelayed = 0;
        $undelay_needles = [];

        // Self-discovering inline-script global dependency scanner
        if ($inline_dep_guard) {
            $inline_js = '';
            if (preg_match_all('#<script\b([^>]*)>(.*?)</script>#is', $html, $im, PREG_SET_ORDER)) {
                foreach ($im as $hit) {
                    $attrs_i = $hit[1] ?? '';
                    if (preg_match('#\bsrc\s*=#i', $attrs_i)) {
                        continue;
                    }
                    if (preg_match('#type\s*=\s*[\'"]?application/ld\+json#i', $attrs_i)) {
                        continue;
                    }
                    $inline_js .= $hit[2] . "\n";
                }
            }
            if ($inline_js !== '') {
                $dep_map = [
                    'elementorFrontend' => [
                        'elementor/assets/js/frontend-modules.min.js',
                        'elementor/assets/js/frontend.min.js',
                    ],
                    'elementorProFrontend' => [
                        'elementor-pro/assets/js/frontend',
                    ],
                    'JetEngine' => [
                        'jet-search/assets/lib/jet-plugins/jet-plugins.js',
                        'jet-engine/assets/js/frontend/frontend.js',
                    ],
                    'flatpickr' => [
                        'flatpickr',
                    ],
                    'intlTelInput' => [
                        'intlTelInput',
                    ],
                ];
                if ($desktop_atf_js) {
                    $dep_map['astra'] = [
                        'themes/astra/assets/js/minified/frontend.min.js',
                        'uploads/astra-addon/astra-addon-',
                    ];
                    $dep_map['JetTabs'] = [
                        'jet-tabs/assets/js/jet-tabs-frontend.min.js',
                    ];
                    $dep_map['fluentForm'] = [
                        'fluentform/assets/js/form-submission.js',
                        'fluentform/assets/js/fluent-forms-elementor-widget.js',
                    ];
                    $dep_map['fluent_form'] = [
                        'fluentform/assets/js/form-submission.js',
                        'fluentform/assets/js/fluent-forms-elementor-widget.js',
                    ];
                    $dep_map['Swiper'] = [
                        'elementor/assets/lib/swiper/v8/swiper.min.js',
                    ];
                }
                // Universal (Mobile + Desktop) DOM-driven un-delay guard for text/mad4b-delay scripts
                $undelay_dom_map = [
                    'jet-listing-grid' => [
                        'jet-engine/assets/js/frontend/frontend.js',
                        'jet-engine/assets/lib/slick/slick.min.js',
                        'elementor/assets/lib/swiper/v8/swiper.min.js',
                        'wp-includes/js/imagesloaded.min.js',
                        'jet-engine/assets/lib/macy/macy.js',
                    ],
                    'swiper' => [
                        'elementor/assets/lib/swiper/v8/swiper.min.js',
                        'jet-woo-product-gallery/assets/lib/swiper/swiper.min.js',
                    ],
                    'jet-smart-filters' => [
                        'jet-engine/assets/js/frontend/modules/jet-smart-filters.js',
                        'jet-engine/assets/js/frontend/modules/calendar.js',
                        'dynamic-filter-seo-bridge/assets/js/ajax-filter-state.js',
                        'dynamic-filter-seo-bridge/assets/js/ajax-taxonomy-reconcile.js',
                        'dynamic-filter-seo-bridge/assets/js/jsf-native-rebind.js',
                    ],
                    'etg-dfsb-container-background' => [
                        'dynamic-filter-seo-bridge/assets/js/container-dynamic-background.js',
                    ],
                    'uael-' => [
                        'ultimate-elementor/assets/min-js/uael-frontend.min.js',
                        'ultimate-elementor/assets/lib/isotope/isotope.min.js',
                        'ultimate-elementor/assets/lib/jquery-element-resize/jquery_resize.min.js',
                    ],
                    'jet-elements' => [
                        'jet-elements/assets/js/jet-elements.min.js',
                    ],
                    'jet-blocks' => [
                        'jet-blocks/assets/js/jet-blocks.min.js',
                    ],
                    'jet-tabs' => [
                        'jet-tabs/assets/js/jet-tabs-frontend.min.js',
                    ],
                ];
                foreach ($undelay_dom_map as $u_marker => $u_needles) {
                    if (stripos($html, $u_marker) !== false) {
                        foreach ($u_needles as $u_n) {
                            if (!in_array($u_n, $undelay_needles, true)) {
                                $undelay_needles[] = $u_n;
                            }
                        }
                    }
                }
                // Universal (Mobile + Desktop) DOM-driven filter/calendar/rebind JS guard
                $univ_dom_js_map = [
                    'jet-smart-filters' => [
                        'jet-engine/assets/js/frontend/modules/jet-smart-filters.js',
                        'jet-engine/assets/js/frontend/modules/calendar.js',
                        'dynamic-filter-seo-bridge/assets/js/ajax-filter-state.js',
                        'dynamic-filter-seo-bridge/assets/js/ajax-taxonomy-reconcile.js',
                        'dynamic-filter-seo-bridge/assets/js/jsf-native-rebind.js',
                    ],
                ];
                foreach ($univ_dom_js_map as $marker => $needles) {
                    if (stripos($html, $marker) !== false) {
                        foreach ($needles as $needle) {
                            if (!in_array($needle, $keep_sync_default, true)) {
                                $keep_sync_default[] = $needle;
                                $dep_keep++;
                            }
                        }
                    }
                }
                // Desktop-only header/hero widget JS guard
                if ($desktop_atf_js) {
                    $desk_dom_js_map = [
                        'jet-blocks' => [
                            'jet-blocks/assets/js/jet-blocks.min.js',
                        ],
                        'jet-elements' => [
                            'jet-elements/assets/js/jet-elements.min.js',
                        ],
                        'jet-listing-grid' => [
                            'jet-engine/assets/lib/slick/slick.min.js',
                            'wp-includes/js/imagesloaded.min.js',
                            'jet-engine/assets/lib/macy/macy.js',
                        ],
                        'uael-' => [
                            'ultimate-elementor/assets/min-js/uael-frontend.min.js',
                            'ultimate-elementor/assets/lib/isotope/isotope.min.js',
                            'ultimate-elementor/assets/lib/jquery-element-resize/jquery_resize.min.js',
                        ],
                        'swiper' => [
                            'jet-woo-product-gallery/assets/lib/swiper/swiper.min.js',
                        ],
                    ];
                    foreach ($desk_dom_js_map as $marker => $needles) {
                        if (stripos($html, $marker) !== false) {
                            foreach ($needles as $needle) {
                                if (!in_array($needle, $keep_sync_default, true)) {
                                    $keep_sync_default[] = $needle;
                                    $dep_keep++;
                                }
                            }
                        }
                    }
                }
                foreach ($dep_map as $global_token => $needles) {
                    if (strpos($inline_js, $global_token) !== false) {
                        foreach ($needles as $needle) {
                            if (!in_array($needle, $keep_sync_default, true)) {
                                $keep_sync_default[] = $needle;
                                $dep_keep++;
                            }
                        }
                    }
                }
            }
        }

        // Protect <noscript> and <template> blocks while scanning all <script src="..."> tags
        $new_html = preg_replace_callback(
            '#<noscript\b[^>]*>.*?</noscript>|<template\b[^>]*>.*?</template>|<script\b([^>]*)>#is',
            static function (array $m) use ($keep_sync_default, $undelay_needles, &$auto_deferred, &$kept_sync, &$undelayed): string {
                $full = $m[0];
                if (stripos($full, '<noscript') === 0 || stripos($full, '<template') === 0) {
                    return $full;
                }
                $attrs = $m[1] ?? '';
                if ($attrs === '') {
                    return $full;
                }
                if (stripos($attrs, 'text/mad4b-delay') !== false && preg_match('#\bdata-mad4b-src\s*=\s*([\'"])(.*?)\1#i', $attrs, $dm)) {
                    $d_src = $dm[2];
                    $should_undelay = false;
                    foreach ($undelay_needles as $u_n) {
                        if ($u_n !== '' && stripos($d_src, $u_n) !== false) {
                            $should_undelay = true;
                            break;
                        }
                    }
                    if ($should_undelay) {
                        $restored = preg_replace('#\s+type\s*=\s*([\'"])text/mad4b-delay\1#i', '', $attrs);
                        $restored = preg_replace('#\bdata-mad4b-src\s*=#i', 'src=', (string) $restored, 1);
                        if (!preg_match('#\b(?:defer|async)\b#i', (string) $restored)) {
                            $restored = ' defer' . $restored;
                        }
                        $undelayed++;
                        return '<script data-mad4b-undelayed="1"' . $restored . '>';
                    }
                    return $full;
                }
                if (!preg_match('#\bsrc\s*=#i', $attrs)) {
                    return $full;
                }
                if (preg_match('#\b(?:defer|async|data-no-defer)\b#i', $attrs)) {
                    return $full;
                }
                if (preg_match('#\btype\s*=\s*[\'"]?module\b#i', $attrs)) {
                    return $full;
                }
                if (preg_match('#data-cfasync\s*=\s*[\'"]?false\b#i', $attrs)) {
                    $kept_sync++;
                    return $full;
                }
                foreach ($keep_sync_default as $needle) {
                    if ($needle !== '' && stripos($attrs, $needle) !== false) {
                        $kept_sync++;
                        return $full;
                    }
                }
                $auto_deferred++;
                return '<script defer data-mad4b-js-defer="auto"' . $attrs . '>';
            },
            $html
        );
        if (is_string($new_html)) {
            $html = $new_html;
        }

        // Dynamic heavy-DOM detection & zero-:has() containment for massive tour/archive pages
        $dom_tags = (int) preg_match_all('#<[a-zA-Z]#', $html);
        $heavy_cv = 0;
        if ($dom_tags > 4500 && stripos($html, 'mad4b-heavy-dom-cv-v1') === false) {
            $heavy_cv = 1;
            $heavy_css = '<style id="mad4b-heavy-dom-cv-v1" data-no-optimize="1">'
                . '.elementor-accordion-item:nth-child(n+3),'
                . '.jet-accordion__item:nth-child(n+3),'
                . '.jet-toggle:nth-child(n+3),'
                . '.mad4b-itinerary-day:nth-child(n+3),'
                . '.comment-list>li:nth-child(n+4)'
                . '{content-visibility:auto;contain-intrinsic-size:auto 240px}'
                . '</style>';
            $hpos = stripos($html, '</head>');
            if ($hpos !== false) {
                $html = substr_replace($html, $heavy_css, $hpos, 0);
            }

            // Record heavy route in bounded object-cache ring (max 25 routes, zero DB bloat)
            $req_path = (string) (parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/');
            if ($req_path !== '' && strpos($req_path, '/wp-') !== 0 && function_exists('wp_cache_get')) {
                $ring = wp_cache_get('heavy_dom_routes', 'mad4b_perf_telemetry_v1');
                if (!is_array($ring)) {
                    $ring = [];
                }
                $ring[$req_path] = ['dom_tags' => $dom_tags, 'bytes' => strlen($html), 'ts' => time()];
                if (count($ring) > 25) {
                    uasort($ring, static fn($a, $b) => ($b['dom_tags'] ?? 0) <=> ($a['dom_tags'] ?? 0));
                    $ring = array_slice($ring, 0, 25, true);
                }
                wp_cache_set('heavy_dom_routes', $ring, 'mad4b_perf_telemetry_v1', 86400);
            }
        }

        if (!headers_sent()) {
            $mode = $is_mob ? 'mobile_dep_guard' : 'desktop_dep_guard';
            header('X-MAD4B-JS-Guard: v1.5.1;mode=' . $mode . ';auto_defer=' . $auto_deferred . ';kept_sync=' . $kept_sync . ';dep_keep=' . $dep_keep . ';undelayed=' . $undelayed . ';dom_tags=' . $dom_tags . ';heavy_cv=' . $heavy_cv, true);
        }
        return $html;
    });
}, 2);
