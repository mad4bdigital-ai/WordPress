<?php
/**
 * Module: MAD4B Critical Plugin Health Guard V1
 * Description: Read-only detection of deactivated critical filter/SEO plugins and structured Control Plane alert emission. Never mutates active_plugins during GET or admin_init.
 * Version: 1.0.0
 */

if (!defined('ABSPATH')) {
    return;
}

if (!class_exists('Mad4b_Critical_Plugin_Health_Guard_V1')) {
    final class Mad4b_Critical_Plugin_Health_Guard_V1
    {
        public const VERSION = '1.11.0';
        public const ALERT_SOURCE = 'mad4b_critical_plugin_health_guard';

        /**
         * Critical plugins whose silent deactivation breaks archive filters or SEO headings.
         *
         * @return array<string,array{label:string,impact:string,severity:string}>
         */
        public static function required_plugins(): array
        {
            $defaults = [
                'jet-smart-filters/jet-smart-filters.php' => [
                    'label'    => 'JetSmartFilters',
                    'impact'   => 'Archive filter widgets render empty boxes without options (destinations, price, duration, tour type).',
                    'severity' => 'critical',
                ],
                'dynamic-filter-seo-bridge/dynamic-filter-seo-bridge.php' => [
                    'label'    => 'Dynamic Filter SEO Bridge (DFSB)',
                    'impact'   => 'SSR archive headings and dynamic filter SEO variables disappear from filtered archive responses.',
                    'severity' => 'critical',
                ],
                'elementor/elementor.php' => [
                    'label'    => 'Elementor',
                    'impact'   => 'Pages and homepage templates render raw [elementor-template] shortcodes instead of layout.',
                    'severity' => 'critical',
                ],
                'jet-engine/jet-engine.php' => [
                    'label'    => 'JetEngine',
                    'impact'   => 'Dynamic listing grids, custom post types, and options pages stop rendering.',
                    'severity' => 'critical',
                ],
                'mad4b-platform/mad4b-platform.php' => [
                    'label'    => 'MAD4B Platform',
                    'impact'   => 'Core presentation, homepage section gating, and operational modules fail to load.',
                    'severity' => 'critical',
                ],
                'mad4b-site-control-plane/mad4b-site-control-plane.php' => [
                    'label'    => 'MAD4B Site Control Plane',
                    'impact'   => 'Health alerts, governance checks, and control-plane abilities become unavailable.',
                    'severity' => 'critical',
                ],
            ];

            if (function_exists('apply_filters')) {
                $filtered = apply_filters('mad4b_critical_plugins_manifest', $defaults);
                if (is_array($filtered)) {
                    return $filtered;
                }
            }

            return $defaults;
        }

        /**
         * Evaluate plugin activation state strictly read-only.
         *
         * @param array<int,string>|null   $active_plugins Optional injected active_plugins list for hermetic testing.
         * @param callable(string):bool|null $file_exists_fn Optional injected file existence predicate for hermetic testing.
         * @return array<int,array<string,mixed>>
         */
        public static function collect_alerts(?array $active_plugins = null, ?callable $file_exists_fn = null): array
        {
            if ($active_plugins === null) {
                $raw = function_exists('get_option') ? get_option('active_plugins', []) : [];
                $active_plugins = is_array($raw) ? $raw : [];
                if (function_exists('is_multisite') && is_multisite() && function_exists('get_site_option')) {
                    $network = get_site_option('active_sitewide_plugins', []);
                    if (is_array($network)) {
                        $active_plugins = array_merge($active_plugins, array_keys($network));
                    }
                }
            }

            $active_map = [];
            foreach ($active_plugins as $slug) {
                if (is_string($slug) && $slug !== '') {
                    $active_map[$slug] = true;
                }
            }

            $plugin_dir = defined('WP_PLUGIN_DIR') ? rtrim((string) WP_PLUGIN_DIR, '/') : '';
            $exists = $file_exists_fn ?? static function (string $slug) use ($plugin_dir): bool {
                if ($plugin_dir === '') {
                    return true;
                }
                return file_exists($plugin_dir . '/' . ltrim($slug, '/'));
            };

            $site = function_exists('home_url') ? (string) home_url('/') : '';
            $alerts = [];

            foreach (self::required_plugins() as $slug => $meta) {
                $is_active = !empty($active_map[$slug]);
                if ($is_active) {
                    continue;
                }
                $file_present = (bool) $exists($slug);
                $code = $file_present ? 'critical_plugin_deactivated' : 'critical_plugin_file_missing';
                $alerts[] = [
                    'source'        => self::ALERT_SOURCE,
                    'code'          => $code,
                    'severity'      => (string) ($meta['severity'] ?? 'critical'),
                    'plugin_slug'   => $slug,
                    'plugin_label'  => (string) ($meta['label'] ?? $slug),
                    'file_present'  => $file_present,
                    'site'          => $site,
                    'impact'        => (string) ($meta['impact'] ?? ''),
                    'remediation'   => $file_present
                        ? sprintf('Re-activate %s and flush WP/Elementor/origin page cache.', $slug)
                        : sprintf('Restore %s plugin files before activating.', $slug),
                ];
            }

            return $alerts;
        }


        /**
         * Evaluate cache coherence state strictly read-only.
         *
         * Detects:
         * - litespeed-cache active on Nginx (causes private Cache-Control & header bloat)
         * - litespeed-cache inactive on LiteSpeed (causes 10-20s uncached TTFB)
         * - Abnormal cache-ttl_pub / cache-ttl_frontpage (>30d typo or <60s)
         * - Missing object-cache.php drop-in when WP_CACHE + object cache are enabled
         * - Unverified edge isolation guard (intentional private header on LiteSpeed)
         *
         * @param array<int,string>|null      $active_plugins Optional active plugin slugs.
         * @param callable(string):bool|null  $file_exists_fn Optional plugin file predicate.
         * @param array<string,mixed>|null    $context        Optional server/option overrides for testing.
         * @return array<int,array<string,mixed>>
         */
        public static function collect_cache_alerts(?array $active_plugins = null, ?callable $file_exists_fn = null, ?array $context = null): array
        {
            if ($active_plugins === null) {
                $raw = function_exists('get_option') ? get_option('active_plugins', []) : [];
                $active_plugins = is_array($raw) ? $raw : [];
            }
            $active_map = [];
            foreach ($active_plugins as $slug) {
                if (is_string($slug) && $slug !== '') {
                    $active_map[$slug] = true;
                }
            }

            $plugin_dir = defined('WP_PLUGIN_DIR') ? rtrim((string) WP_PLUGIN_DIR, '/') : '';
            $exists = $file_exists_fn ?? static function (string $slug) use ($plugin_dir): bool {
                return $plugin_dir === '' ? true : file_exists($plugin_dir . '/' . ltrim($slug, '/'));
            };

            $server_sw = isset($context['server_software'])
                ? strtolower((string) $context['server_software'])
                : strtolower((string) ($_SERVER['SERVER_SOFTWARE'] ?? ''));
            $is_nginx = strpos($server_sw, 'nginx') !== false && strpos($server_sw, 'litespeed') === false;
            $is_litespeed = strpos($server_sw, 'litespeed') !== false;

            $ls_slug = 'litespeed-cache/litespeed-cache.php';
            $ls_active = !empty($active_map[$ls_slug]);
            $ls_present = (bool) $exists($ls_slug);

            $get_opt = isset($context['get_option']) && is_callable($context['get_option'])
                ? $context['get_option']
                : static function (string $key, $default = null) {
                    return function_exists('get_option') ? get_option($key, $default) : $default;
                };

            $site = function_exists('home_url') ? (string) home_url('/') : '';
            $alerts = [];

            if ($ls_active && $is_nginx) {
                $alerts[] = [
                    'source'       => self::ALERT_SOURCE,
                    'code'         => 'cache_litespeed_active_on_nginx',
                    'severity'     => 'warning',
                    'plugin_slug'  => $ls_slug,
                    'plugin_label' => 'LiteSpeed Cache',
                    'site'         => $site,
                    'impact'       => 'Triggers LITESPEED_ON on Nginx FastCGI, forcing private Cache-Control and emitting redundant X-LiteSpeed-* headers.',
                    'remediation'  => 'Deactivate litespeed-cache on Nginx origins; rely on Nginx FastCGI cache and mad4b-cache-lifecycle.',
                ];
            }

            if (!$ls_active && $ls_present && $is_litespeed) {
                $alerts[] = [
                    'source'       => self::ALERT_SOURCE,
                    'code'         => 'cache_litespeed_inactive_on_litespeed',
                    'severity'     => 'critical',
                    'plugin_slug'  => $ls_slug,
                    'plugin_label' => 'LiteSpeed Cache',
                    'site'         => $site,
                    'impact'       => 'Origin page cache is disabled on LiteSpeed, causing severe TTFB spikes (10-20s uncached renders).',
                    'remediation'  => 'Activate litespeed-cache, set cache-ttl_pub/frontpage to 604800, and purge all caches.',
                ];
            }

            foreach (['litespeed.conf.cache-ttl_pub', 'litespeed.conf.cache-ttl_frontpage'] as $ttl_key) {
                $raw_ttl = $get_opt($ttl_key, null);
                if ($raw_ttl !== null && $raw_ttl !== '' && is_numeric($raw_ttl)) {
                    $ttl = (int) $raw_ttl;
                    if ($ttl > 2592000 || ($ttl > 0 && $ttl < 60)) {
                        $alerts[] = [
                            'source'       => self::ALERT_SOURCE,
                            'code'         => 'cache_ttl_out_of_bounds',
                            'severity'     => 'warning',
                            'option_name'  => $ttl_key,
                            'option_value' => $ttl,
                            'site'         => $site,
                            'impact'       => sprintf('Option %s=%d is outside safe bounds (60..2592000s), risking stale pages or cache thrashing.', $ttl_key, $ttl),
                            'remediation'  => sprintf('Set %s to 604800 (7 days) unless an explicit override is documented.', $ttl_key),
                        ];
                    }
                }
            }

            $wp_cache_on = isset($context['wp_cache']) ? (bool) $context['wp_cache'] : (defined('WP_CACHE') && WP_CACHE);
            $obj_enabled = in_array((string) $get_opt('litespeed.conf.object', '0'), ['1', 'true'], true);
            $dropin_present = isset($context['object_cache_dropin'])
                ? (bool) $context['object_cache_dropin']
                : (defined('WP_CONTENT_DIR') && is_file(rtrim((string) WP_CONTENT_DIR, '/') . '/object-cache.php'));

            if ($wp_cache_on && $obj_enabled && !$dropin_present) {
                $alerts[] = [
                    'source'       => self::ALERT_SOURCE,
                    'code'         => 'cache_object_dropin_missing',
                    'severity'     => 'warning',
                    'site'         => $site,
                    'impact'       => 'WP_CACHE and litespeed.conf.object are enabled, but wp-content/object-cache.php is missing.',
                    'remediation'  => 'Deploy the object-cache.php drop-in or disable litespeed.conf.object.',
                ];
            }

            $edge_iso = $get_opt('mad4b_cache_lifecycle_edge_isolation_verified_v1', false);
            if ($ls_active && $is_litespeed && $edge_iso !== true) {
                $alerts[] = [
                    'source'       => self::ALERT_SOURCE,
                    'code'         => 'cache_edge_isolation_unverified',
                    'severity'     => 'info',
                    'option_name'  => 'mad4b_cache_lifecycle_edge_isolation_verified_v1',
                    'site'         => $site,
                    'impact'       => 'Origin LiteSpeed cache is active, while CDN edge receives private, max-age=0 to prevent currency/nationality leaks.',
                    'remediation'  => 'Keep false until CDN Cache-Vary/edge key isolation for currency and nationality cookies is verified.',
                ];
            }

            return $alerts;
        }

        /**
         * Append discovered critical-plugin alerts to Mad4b Site Control Plane alerts list.
         *
         * @param mixed $existing
         * @return array<int,array<string,mixed>>
         */
        
        /**
         * Collect read-only CSS unification and Elementor ownership alerts for Control Plane awareness.
         *
         * @param array<int,string>|null $active_plugins
         * @param array<string,mixed>|null $context
         * @return array<int,array<string,mixed>>
         */
        public static function collect_css_unification_alerts(?array $active_plugins = null, ?array $context = null): array
        {
            $alerts = [];
            $ctx = is_array($context) ? $context : [];
            $get_opt = isset($ctx['get_option']) && is_callable($ctx['get_option'])
                ? $ctx['get_option']
                : static function (string $name, $default = false) {
                    return function_exists('get_option') ? get_option($name, $default) : $default;
                };
            $server = isset($ctx['server']) ? strtolower((string) $ctx['server']) : strtolower((string) ($_SERVER['SERVER_SOFTWARE'] ?? ''));
            $is_nginx = strpos($server, 'nginx') !== false;
            $active = $active_plugins;
            if ($active === null) {
                $raw = $get_opt('active_plugins', []);
                $active = is_array($raw) ? array_map('strval', $raw) : [];
            }
            $has_plugin = static function (string $needle) use ($active): bool {
                foreach ($active as $slug) {
                    if (strpos($slug, $needle) !== false) {
                        return true;
                    }
                }
                return false;
            };

            $policy = $get_opt('mad4b_css_unification_policy_v1', null);
            if (!is_array($policy)) {
                $alerts[] = [
                    'code'        => 'css_unification_policy_unconfigured',
                    'severity'    => 'warning',
                    'option_name' => 'mad4b_css_unification_policy_v1',
                    'remediation' => 'Configure brand CSS unification policy under Settings > MAD4B CSS Unification.',
                ];
                return $alerts;
            }
            if (empty($policy['enabled'])) {
                $alerts[] = [
                    'code'        => 'css_unification_layer_disabled',
                    'severity'    => 'warning',
                    'option_name' => 'mad4b_css_unification_policy_v1',
                    'remediation' => 'Enable the brand CSS unification layer under Settings > MAD4B CSS Unification.',
                ];
            }
            if ($has_plugin('header-footer-elementor/') && empty($policy['dequeue_stale_hfe_elementor_overrides'])) {
                $alerts[] = [
                    'code'        => 'css_hfe_override_unprotected',
                    'severity'    => 'warning',
                    'option_name' => 'mad4b_css_unification_policy_v1',
                    'remediation' => 'Enable dequeue_stale_hfe_elementor_overrides to prevent HFE 3.x CSS from overriding Elementor 4.x.',
                ];
            }
            if ($is_nginx && (int) $get_opt('litespeed.conf.optm-css_comb', 0) === 1) {
                $alerts[] = [
                    'code'        => 'css_stale_litespeed_combine_on_nginx',
                    'severity'    => 'warning',
                    'option_name' => 'litespeed.conf.optm-css_comb',
                    'remediation' => 'Set litespeed.conf.optm-css_comb to 0 on Nginx origins.',
                ];
            }
            if ($has_plugin('elementor/')) {
                $kit_id = (int) $get_opt('elementor_active_kit', 0);
                if ($kit_id > 0 && function_exists('wp_upload_dir')) {
                    $uploads = wp_upload_dir();
                    $kit_file = rtrim((string) ($uploads['basedir'] ?? ''), '/') . '/elementor/css/post-' . $kit_id . '.css';
                    if (!file_exists($kit_file) || (int) filesize($kit_file) <= 0) {
                        $alerts[] = [
                            'code'        => 'css_elementor_kit_missing_or_empty',
                            'severity'    => 'critical',
                            'kit_id'      => $kit_id,
                            'remediation' => 'Regenerate Elementor CSS files so post-' . $kit_id . '.css exists and is non-empty.',
                        ];
                    }
                }
            }

            // Anonymous-only lazy background suppression (hides above-the-fold Top Cities photos for logged-out users)
            if ((string) $get_opt('mad4b_perf_lazy_jet_backgrounds_v1', 'off') === 'on') {
                $alerts[] = [
                    'code'        => 'perf_lazy_jet_bg_active_anon_mismatch',
                    'severity'    => 'warning',
                    'option_name' => 'mad4b_perf_lazy_jet_backgrounds_v1',
                    'remediation' => 'Set mad4b_perf_lazy_jet_backgrounds_v1 to off so anonymous visitors see Top Cities photos without blank first-paint cards.',
                ];
            }

            // Look & Feel city card radius drift check
            $laf = $get_opt('look-and-feel', []);
            if (is_array($laf) && isset($laf['mad4b_city_card_shape_v1']) && (string) $laf['mad4b_city_card_shape_v1'] !== 'circle') {
                if (!isset($laf['mad4b_city_card_radius_v1']) || !is_numeric($laf['mad4b_city_card_radius_v1']) || (int) $laf['mad4b_city_card_radius_v1'] < 0) {
                    $alerts[] = [
                        'code'        => 'elementor_city_card_radius_drift',
                        'severity'    => 'warning',
                        'option_name' => 'look-and-feel.mad4b_city_card_radius_v1',
                        'remediation' => 'Set a valid numeric mad4b_city_card_radius_v1 inside look-and-feel to keep card radius consistent across 419 and scenic-card-modes.',
                    ];
                }
            }

            // Duplicate / unguarded scenic card owner conflict check
            $content_dir = defined('WP_CONTENT_DIR') ? rtrim((string) WP_CONTENT_DIR, '/') : '';
            if ($content_dir !== '') {
                $mu_dir = $content_dir . '/mu-plugins';
                $mu_gov = $mu_dir . '/mad4b-governorate-scenic-card-v1.php';
                $mu_modes = $mu_dir . '/mad4b-scenic-card-modes-v1.php';
                $batch_gov = $content_dir . '/plugins/mad4b-platform/modules/presentation/mu-batch/mad4b-governorate-scenic-card-v1.php';
                if (is_file($mu_modes)) {
                    if (is_file($mu_gov)) {
                        $alerts[] = [
                            'code'        => 'scenic_card_duplicate_owner_conflict',
                            'severity'    => 'warning',
                            'file'        => 'mu-plugins/mad4b-governorate-scenic-card-v1.php',
                            'remediation' => 'Remove duplicate mu-plugins/mad4b-governorate-scenic-card-v1.php so MAD4B_Scenic_Card_Modes_V1 remains the single owner.',
                        ];
                    }
                    if (is_file($batch_gov) && is_readable($batch_gov)) {
                        $batch_src = (string) @file_get_contents($batch_gov);
                        if ($batch_src !== '' && strpos($batch_src, 'MAD4B_Scenic_Card_Modes_V1') === false) {
                            $alerts[] = [
                                'code'        => 'scenic_card_duplicate_owner_conflict',
                                'severity'    => 'warning',
                                'file'        => 'plugins/mad4b-platform/modules/presentation/mu-batch/mad4b-governorate-scenic-card-v1.php',
                                'remediation' => 'Guard mu-batch/mad4b-governorate-scenic-card-v1.php to yield when MAD4B_Scenic_Card_Modes_V1 is loaded.',
                            ];
                        }
                    }
                }

                // Header context controls mobile asset readability check (prevents 404 / 0600 regressions)
                $hdr_ctrl = $mu_dir . '/company-header-context-controls.php';
                if (is_file($hdr_ctrl)) {
                    foreach (['header-context-controls.css', 'header-context-controls.js'] as $asset_name) {
                        $asset_path = $mu_dir . '/assets/' . $asset_name;
                        if (is_file($asset_path) && !is_readable($asset_path)) {
                            $alerts[] = [
                                'code'        => 'mu_plugin_enqueued_asset_missing',
                                'severity'    => 'warning',
                                'file'        => 'mu-plugins/assets/' . $asset_name,
                                'remediation' => 'Ensure mu-plugins/assets/' . $asset_name . ' is readable (chmod 644) by the PHP/Nginx worker.',
                            ];
                        }
                    }
                }
            }

            // Foreign staging URLs in wp_termmeta.featured_image (e.g. broken migrated country/destination cards)
            global $wpdb;
            if (isset($wpdb) && is_object($wpdb) && !empty($wpdb->termmeta) && method_exists($wpdb, 'get_var')) {
                $foreign_count = (int) $wpdb->get_var(
                    "SELECT COUNT(*) FROM {$wpdb->termmeta} WHERE meta_key = 'featured_image' AND meta_value LIKE '%staging.egypttourgates.com%'"
                );
                if ($foreign_count > 0) {
                    $alerts[] = [
                        'code'          => 'termmeta_foreign_media_url',
                        'severity'      => 'warning',
                        'foreign_count' => $foreign_count,
                        'remediation'   => 'Replace foreign staging.egypttourgates.com URLs in wp_termmeta.featured_image with local wp_get_attachment_url(thumbnail_id).',
                    ];
                }
            }

            // Truncated Elementor CSS check for published jet-engine listings (e.g. 45928 missing 7/8 elements)
            if ($has_plugin('elementor/') && function_exists('get_posts') && function_exists('get_post_meta') && defined('WP_CONTENT_DIR')) {
                $listing_ids = get_posts([
                    'post_type'      => 'jet-engine',
                    'post_status'    => 'publish',
                    'posts_per_page' => 25,
                    'fields'         => 'ids',
                    'orderby'        => 'ID',
                    'order'          => 'DESC',
                    'no_found_rows'  => true,
                ]);
                $truncated = [];
                foreach ((array) $listing_ids as $lid) {
                    $lid = (int) $lid;
                    $css_path = rtrim((string) WP_CONTENT_DIR, '/') . '/uploads/elementor/css/post-' . $lid . '.css';
                    if (!is_file($css_path)) {
                        continue;
                    }
                    $css_txt = (string) @file_get_contents($css_path);
                    if ($css_txt === '') {
                        $truncated[] = $lid;
                        continue;
                    }
                    if (strpos($css_txt, '!importamt') !== false || strpos($css_txt, '; !important') !== false) {
                        $truncated[] = $lid;
                    }
                }
                if (!empty($truncated)) {
                    $alerts[] = [
                        'code'        => 'elementor_css_truncated_listing',
                        'severity'    => 'warning',
                        'listing_ids' => array_slice($truncated, 0, 10),
                        'remediation' => 'Fix custom_css syntax errors (!importamt / ; !important) and regenerate post-<ID>.css via Elementor.',
                    ];
                }
            }
            // Dynamic ATF Elementor CSS promotion awareness (prevents Frame-1 FOUC / CLS on front page)
            if ($has_plugin('elementor/') && function_exists('get_option')) {
                $atf_policy = get_option('mad4b_atf_css_policy_v1', []);
                $atf_enabled = !is_array($atf_policy) || !array_key_exists('enabled', $atf_policy) || (bool) $atf_policy['enabled'];
                $atf_loaded = class_exists('MAD4B_ATF_Elementor_CSS_V1', false) || class_exists('MAD4B_Home_ATF_Elementor_CSS_V1', false);
                if ($atf_enabled && !$atf_loaded) {
                    $alerts[] = [
                        'code'        => 'atf_elementor_css_missing_head_promotion',
                        'severity'    => 'warning',
                        'remediation' => 'Enable MAD4B_ATF_Elementor_CSS_V1 in mad4b-platform so above-the-fold front-page Elementor template CSS loads in <head> before first paint.',
                    ];
                }
            }

            // Scenic city/destination card look-and-feel vs native Elementor listing CSS drift check
            if ($has_plugin('elementor/') && function_exists('get_option') && function_exists('get_posts') && defined('WP_CONTENT_DIR')) {
                $laf = get_option('look-and-feel', []);
                if (is_array($laf)) {
                    $city_shape = (string) ($laf['mad4b_city_card_shape_v1'] ?? 'circle');
                    $top_shape  = (string) ($laf['top_cities_card_shape'] ?? '');
                    if (($city_shape === 'landscape' || $city_shape === 'wide') && $top_shape !== 'circle_center') {
                        $scenic_ids = get_posts([
                            'post_type'      => 'jet-engine',
                            'post_status'    => 'publish',
                            'posts_per_page' => 20,
                            'fields'         => 'ids',
                            's'              => 'Listing',
                            'no_found_rows'  => true,
                        ]);
                        $circle_conflicts = [];
                        foreach ((array) $scenic_ids as $sid) {
                            $sid = (int) $sid;
                            $scss_path = rtrim((string) WP_CONTENT_DIR, '/') . '/uploads/elementor/css/post-' . $sid . '.css';
                            if (!is_file($scss_path)) {
                                continue;
                            }
                            $scss = (string) @file_get_contents($scss_path);
                            if (strpos($scss, 'elementor-element-95d1c9c') !== false && (strpos($scss, 'aspect-ratio: 1 / 1 !important') !== false || strpos($scss, 'border-radius: 50% !important') !== false)) {
                                $circle_conflicts[] = $sid;
                            }
                        }
                        if (!empty($circle_conflicts)) {
                            $alerts[] = [
                                'code'        => 'scenic_card_look_and_feel_conflict',
                                'severity'    => 'warning',
                                'listing_ids' => $circle_conflicts,
                                'remediation' => 'Align native Elementor city listing templates (95d1c9c) to landscape/rounded_bottom matching JetEngine look-and-feel options and regenerate post-<ID>.css.',
                            ];
                        }
                    }
                }
            }
            // v1.7.0: Invisible listing grid, non-LiteSpeed mobile cache proof & oversized media awareness
            $front_id = (int) get_option('page_on_front');
            if ($front_id > 0 && isset($wpdb) && is_object($wpdb) && !empty($wpdb->postmeta)) {
                $grid_rows = $wpdb->get_col(
                    "SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_elementor_data' AND (meta_value LIKE '%jet-listing-grid%' OR meta_value LIKE '%loop-grid%') LIMIT 40"
                );
                $anim_grid_ids = [];
                foreach ((array) $grid_rows as $gpid) {
                    $graw = (string) get_post_meta((int) $gpid, '_elementor_data', true);
                    if ($graw !== '' && preg_match('/"widgetType":"(?:jet-listing-grid|loop-grid)".{0,500}"_animation":"(?!none|")[a-zA-Z]+"/', $graw)) {
                        $anim_grid_ids[] = (int) $gpid;
                    }
                }
                if (!empty($anim_grid_ids)) {
                    $alerts[] = [
                        'code'      => 'invisible_listing_grid',
                        'severity'  => 'warning',
                        'message'   => 'One or more listing grid templates retain blocking entrance animations (_animation) that can cause elementor-invisible blank states.',
                        'post_ids'  => array_slice($anim_grid_ids, 0, 12),
                    ];
                }
            }
            if (!defined('LSCWP_V') && get_option('mad4b_perf_native_css_cache_v1', 'off') !== 'on') {
                $alerts[] = [
                    'code'     => 'mobile_home_cache_vetoed',
                    'severity' => 'warning',
                    'message'  => 'Non-LiteSpeed environment has mad4b_perf_native_css_cache_v1 disabled, risking uncached mobile homepage TTFB spikes.',
                ];
            }
            if (is_array($context) && !empty($context['vary_duplicates'])) {
                $alerts[] = [
                    'code'     => 'vary_header_duplicate',
                    'severity' => 'warning',
                    'message'  => 'Duplicate Vary response header tokens detected (ensure fastcgi_hide_header Vary; is set on Nginx).',
                    'tokens'   => array_values((array) $context['vary_duplicates']),
                ];
            }
            $uploads_dir = defined('WP_CONTENT_DIR') ? rtrim((string) WP_CONTENT_DIR, '/') . '/uploads' : '';
            $webpc_dir   = defined('WP_CONTENT_DIR') ? rtrim((string) WP_CONTENT_DIR, '/') . '/uploads-webpc/uploads' : '';
            if ($uploads_dir !== '' && is_dir($uploads_dir) && $webpc_dir !== '' && is_dir($webpc_dir)) {
                $oversized_count = 0;
                $sample_files = glob($uploads_dir . '/' . gmdate('Y') . '/*/*.{jpg,jpeg}', GLOB_BRACE) ?: [];
                foreach (array_slice($sample_files, 0, 80) as $sf) {
                    if (@filesize($sf) > 262144) {
                        $rel = ltrim(substr($sf, strlen($uploads_dir)), '/');
                        if (!is_file($webpc_dir . '/' . $rel . '.webp')) {
                            $oversized_count++;
                        }
                    }
                }
                if ($oversized_count > 0) {
                    $alerts[] = [
                        'code'     => 'oversized_homepage_media',
                        'severity' => 'info',
                        'message'  => 'Large JPEG uploads (>256 KiB) detected without matching WebP twins in uploads-webpc.',
                        'count'    => $oversized_count,
                    ];
                }
            }


            // 1. ATF inline CSS budget guard (prevents Style & Layout bloat on mobile 4x CPU)
            if (function_exists('get_option')) {
                $atf_policy = get_option('mad4b_atf_css_policy_v1', null);
                if (is_array($atf_policy) && !empty($atf_policy['enabled'])) {
                    $max_total = isset($atf_policy['max_total_bytes']) ? (int) $atf_policy['max_total_bytes'] : 0;
                    if ($max_total === 0 || $max_total > 260000) {
                        $alerts[] = [
                            'code'     => 'atf_inline_css_bloat',
                            'severity' => 'warning',
                            'message'  => 'mad4b_atf_css_policy_v1 max_total_bytes is unbounded or >260 KiB, risking mobile Style & Layout regression.',
                            'value'    => $max_total,
                        ];
                    }
                }
            }

            // 2. Served WebP twin size guard (>260 KiB indicates unresized huge photo)
            if (function_exists('wp_upload_dir')) {
                $ud = wp_upload_dir();
                $basedir = is_array($ud) && !empty($ud['basedir']) ? rtrim((string) $ud['basedir'], '/') : '';
                if ($basedir !== '') {
                    $webpc_dir = dirname($basedir) . '/uploads-webpc/uploads';
                    $huge_webp = 0;
                    if (is_dir($webpc_dir)) {
                        $ym = gmdate('Y/m');
                        $scan_dir = $webpc_dir . '/' . $ym;
                        if (is_dir($scan_dir)) {
                            foreach (@scandir($scan_dir) ?: [] as $fn) {
                                if ($fn === '.' || $fn === '..' || substr($fn, -5) !== '.webp') continue;
                                $fp = $scan_dir . '/' . $fn;
                                if (is_file($fp) && @filesize($fp) > 266240) {
                                    $huge_webp++;
                                }
                            }
                        }
                    }
                    if ($huge_webp > 0) {
                        $alerts[] = [
                            'code'     => 'oversized_webp_twin_media',
                            'severity' => 'info',
                            'message'  => 'Served WebP twins (>260 KiB) found in current month uploads-webpc; resize to max 1200px and re-encode.',
                            'count'    => $huge_webp,
                        ];
                    }
                }
            }

            // 3. Carousel ARIA normalizer presence guard (W3C ul[role=presentation] + div[role=region])
            if (class_exists('MAD4B_Head_LCP_And_Render_Optimizer_V1') && !method_exists('MAD4B_Head_LCP_And_Render_Optimizer_V1', 'emit_carousel_aria_normalizer')) {
                $alerts[] = [
                    'code'     => 'carousel_aria_normalizer_missing',
                    'severity' => 'warning',
                    'message'  => 'MAD4B_Head_LCP_And_Render_Optimizer_V1 lacks emit_carousel_aria_normalizer for Swiper ARIA tree validity.',
                ];
            }


            // 4. Dimension-aware media optimizer guard
            if (!class_exists('MAD4B_Adaptive_Media_Optimizer_V1')) {
                $alerts[] = [
                    'code'     => 'adaptive_media_optimizer_missing',
                    'severity' => 'info',
                    'message'  => 'MAD4B_Adaptive_Media_Optimizer_V1 is not loaded; new uploads will not auto-generate bounded WebP twins.',
                ];
            }

            // 5. Device-aware Elementor dynamic breakpoint render guard (>= 1.1.0)
            if (!class_exists('MAD4B_Device_Aware_Render_Guard_V1') || version_compare((string) MAD4B_Device_Aware_Render_Guard_V1::VERSION, '1.1.0', '<')) {
                $alerts[] = [
                    'code'     => 'device_render_guard_missing_or_outdated',
                    'severity' => 'warning',
                    'message'  => 'MAD4B_Device_Aware_Render_Guard_V1 >= 1.1.0 is required for dynamic Elementor breakpoint pruning.',
                ];
            }

            // 6. Head LCP / CLS hard-protection optimizer version guard (>= 1.8.0)
            if (!class_exists('MAD4B_Head_LCP_And_Render_Optimizer_V1') || version_compare((string) MAD4B_Head_LCP_And_Render_Optimizer_V1::VERSION, '1.8.0', '<')) {
                $alerts[] = [
                    'code'     => 'head_lcp_optimizer_outdated',
                    'severity' => 'warning',
                    'message'  => 'MAD4B_Head_LCP_And_Render_Optimizer_V1 >= 1.8.0 is required for CLS hard guards and dynamic CLS probe.',
                ];
            }

            // 7. JetEngine dynamic CSS unification mu-plugin guard (440-mad4b-elementor-css-unification-v1.php)
            if (!function_exists('mad4b_dedupe_jetengine_inline_styles_buffer_v1')) {
                $alerts[] = [
                    'code'     => 'css_unification_440_missing',
                    'severity' => 'warning',
                    'message'  => '440-mad4b-elementor-css-unification-v1.php is missing; JetEngine dynamic inline CSS will bloat HTML & Style/Layout.',
                ];
            }

            // 8. CLS-sensitive deferred CSS handle guard
            $deferred_css = $get_opt('mad4b_head_defer_css_handles_v1', []);
            if (is_array($deferred_css)) {
                $cls_risky = [
                    'woocommerce-layout', 'woocommerce-smallscreen', 'woocommerce-general',
                    'uael-frontend', 'mad4b-consent-gateway', 'cms-navigation-style',
                    'cms-navigation-style-base', 'mad4b-country-switcher',
                    'travel-booking-nationality-switcher', 'jet-search', 'jet-blocks', 'jet-tabs',
                ];
                $found_risky = array_values(array_intersect($cls_risky, array_map('strval', $deferred_css)));
                if (!empty($found_risky)) {
                    $alerts[] = [
                        'code'     => 'cls_sensitive_css_deferred',
                        'severity' => 'warning',
                        'message'  => 'CLS-sensitive CSS handles found in mad4b_head_defer_css_handles_v1: ' . implode(', ', $found_risky),
                        'handles'  => $found_risky,
                    ];
                }
            }

            // 9. content-visibility fold-offset safety guard
            $cv_cfg = $get_opt('mad4b_perf_content_visibility_v1', []);
            if (is_array($cv_cfg) && isset($cv_cfg['skip_top_sections']) && (int) $cv_cfg['skip_top_sections'] < 5) {
                $alerts[] = [
                    'code'     => 'cv_top_sections_unsafe',
                    'severity' => 'warning',
                    'message'  => 'mad4b_perf_content_visibility_v1 skip_top_sections is < 5, risking above-the-fold CLS.',
                ];
            }

            // 10. Dynamic CLS telemetry regression alert
            $cls_tel = $get_opt('mad4b_cls_telemetry_last_v1', []);
            if (is_array($cls_tel)) {
                foreach ($cls_tel as $device => $entries) {
                    if (!is_array($entries) || empty($entries)) {
                        continue;
                    }
                    $latest = end($entries);
                    if (is_array($latest) && isset($latest['total']) && (float) $latest['total'] >= 0.10) {
                        $top_el = (!empty($latest['top'][0]['sources'][0]['el'])) ? (string) $latest['top'][0]['sources'][0]['el'] : 'unknown';
                        $alerts[] = [
                            'code'     => 'cls_telemetry_regression',
                            'severity' => ((float) $latest['total'] >= 0.25) ? 'error' : 'warning',
                            'device'   => sanitize_key((string) $device),
                            'cls'      => (float) $latest['total'],
                            'element'  => $top_el,
                            'message'  => sprintf('Recent CLS regression on %s: %.4f (top element: %s)', (string) $device, (float) $latest['total'], $top_el),
                        ];
                    }
                }
            }

            // 13. Dynamic UAEL stylesheet bloat & unused-widgets guard (v1.10.0)
            if (defined('WP_PLUGIN_DIR') && class_exists('\\UltimateElementor\\Classes\\UAEL_Helper')) {
                $uael_css_path = WP_PLUGIN_DIR . '/ultimate-elementor/assets/min-css/uael-frontend.min.css';
                if (!file_exists($uael_css_path) || (int) filesize($uael_css_path) === 0) {
                    $alerts[] = [
                        'code'     => 'uael_frontend_css_empty',
                        'severity' => 'error',
                        'path'     => $uael_css_path,
                        'message'  => 'uael-frontend.min.css is missing or 0 bytes while Ultimate Addons for Elementor is active.',
                    ];
                } else {
                    $uael_css_bytes = (int) filesize($uael_css_path);
                    if ($uael_css_bytes > 256000) {
                        $alerts[] = [
                            'code'     => 'uael_frontend_css_bloated',
                            'severity' => ($uael_css_bytes > 512000) ? 'error' : 'warning',
                            'bytes'    => $uael_css_bytes,
                            'limit'    => 256000,
                            'message'  => sprintf('uael-frontend.min.css grew to %s bytes (limit: 256,000 bytes / 250 KB). Disable unused UAEL widgets and regenerate stylesheet.', number_format($uael_css_bytes)),
                        ];
                    }
                }

                $uael_opts = get_option('_uael_widgets', null);
                $editor_only = ['Cross_Domain', 'Presets'];
                $used_slugs = get_transient('mad4b_hg_uael_used_slugs_v1');
                if (!is_array($used_slugs)) {
                    global $wpdb;
                    $used_slugs = [];
                    $rows = $wpdb->get_col("
                        SELECT pm.meta_value
                        FROM {$wpdb->postmeta} pm
                        JOIN {$wpdb->posts} p ON p.ID = pm.post_id
                        WHERE pm.meta_key = '_elementor_data'
                          AND p.post_status IN ('publish', 'private', 'draft')
                          AND pm.meta_value LIKE '%uael-%'
                    ");
                    foreach ((array) $rows as $json) {
                        if (is_string($json) && preg_match_all('/"widgetType"\s*:\s*"(uael-[a-z0-9_-]+)"/i', $json, $mm)) {
                            foreach ($mm[1] as $wt) {
                                $used_slugs[strtolower($wt)] = true;
                            }
                        }
                    }
                    set_transient('mad4b_hg_uael_used_slugs_v1', $used_slugs, HOUR_IN_SECONDS);
                }

                $wlist = \UltimateElementor\Classes\UAEL_Helper::get_widget_list();
                $unused_enabled = [];
                foreach ($wlist as $wkey => $winfo) {
                    if (in_array($wkey, $editor_only, true)) {
                        continue;
                    }
                    $is_enabled = !is_array($uael_opts)
                        ? !empty($winfo['default'])
                        : (isset($uael_opts[$wkey]) && $uael_opts[$wkey] !== 'disabled');
                    if (!$is_enabled) {
                        continue;
                    }
                    $slug = strtolower((string) ($winfo['slug'] ?? ''));
                    if ($slug !== '' && empty($used_slugs[$slug])) {
                        $unused_enabled[] = $wkey;
                    }
                }
                if (!empty($unused_enabled)) {
                    $alerts[] = [
                        'code'     => 'uael_unused_widgets_enabled',
                        'severity' => 'warning',
                        'count'    => count($unused_enabled),
                        'widgets'  => array_slice($unused_enabled, 0, 15),
                        'message'  => sprintf('%d unused UAEL widget(s) are enabled (e.g. %s). Disable unused widgets to keep uael-frontend.min.css compact.', count($unused_enabled), implode(', ', array_slice($unused_enabled, 0, 5))),
                    ];
                }
            }

            return $alerts;
        }


        /**
         * Read-only runtime policy & homepage section visibility alerts.
         * Detects missing wp-config runtime constants, blocked presentation policy,
         * and look-and-feel enabled homepage sections hidden by policy or empty content.
         *
         * @return array<int,array<string,mixed>>
         */
        public static function collect_runtime_policy_alerts(): array
        {
            $alerts = [];
            $has_presentation = defined('MAD4B_PRESENTATION_RUNTIME_ENABLED') && MAD4B_PRESENTATION_RUNTIME_ENABLED === true;
            $has_commerce     = defined('MAD4B_COMMERCE_RUNTIME_ENABLED') && MAD4B_COMMERCE_RUNTIME_ENABLED === true;
            if (!$has_presentation && !$has_commerce) {
                $alerts[] = [
                    'code'      => 'runtime_constants_missing',
                    'source'    => self::ALERT_SOURCE,
                    'severity'  => 'critical',
                    'surface'   => 'wp-config',
                    'message'   => 'Neither MAD4B_PRESENTATION_RUNTIME_ENABLED nor MAD4B_COMMERCE_RUNTIME_ENABLED is defined as true.',
                    'impact'    => 'Presentation policy blocks offer/archive surfaces (runtime_disabled), hiding homepage tour and day-trip sections.',
                ];
            }
            if (class_exists('Presentation_Policy_Context_v1')) {
                $decision = Presentation_Policy_Context_v1::decide('tours', 'archive', 'offer');
                if (($decision['allowed'] ?? false) !== true) {
                    $alerts[] = [
                        'code'      => 'presentation_policy_offer_blocked',
                        'source'    => self::ALERT_SOURCE,
                        'severity'  => 'critical',
                        'surface'   => 'tours/archive/offer',
                        'reason'    => (string) ($decision['reason'] ?? 'unknown'),
                        'message'   => 'Presentation_Policy_Context_v1 denied tours/archive/offer (' . (string) ($decision['reason'] ?? 'unknown') . ').',
                        'impact'    => 'Offer-gated homepage sections and tour archive listings are suppressed on the frontend.',
                    ];
                }
            }
            if (function_exists('get_option') && function_exists('mad4b_home_sections_policy_allows') && function_exists('mad4b_home_sections_has_content')) {
                $opts = get_option('look-and-feel', []);
                if (is_array($opts)) {
                    foreach (['home_section_tours', 'home_section_daytrips', 'home_section_nile', 'home_section_combined'] as $sec_key) {
                        $raw = $opts[$sec_key] ?? null;
                        $enabled = ($raw === true || $raw === 'on' || $raw === '1' || $raw === 1 || $raw === 'true');
                        if (!$enabled) {
                            continue;
                        }
                        if (!mad4b_home_sections_policy_allows($sec_key)) {
                            $alerts[] = [
                                'code'      => 'homepage_section_policy_blocked',
                                'source'    => self::ALERT_SOURCE,
                                'severity'  => 'critical',
                                'surface'   => 'homepage/' . $sec_key,
                                'message'   => "Homepage section {$sec_key} is enabled in look-and-feel but blocked by policy.",
                                'impact'    => "Elementor template for {$sec_key} is suppressed by should_render filter.",
                            ];
                        } elseif (!mad4b_home_sections_has_content($sec_key)) {
                            $alerts[] = [
                                'code'      => 'homepage_section_empty_content',
                                'source'    => self::ALERT_SOURCE,
                                'severity'  => 'warning',
                                'surface'   => 'homepage/' . $sec_key,
                                'message'   => "Homepage section {$sec_key} is enabled and policy-allowed but has no matching published content.",
                                'impact'    => "Elementor template for {$sec_key} is hidden on the homepage until matching published tours exist.",
                            ];
                        }
                    }
                }
            }
            return $alerts;
        }

        public static function merge_control_plane_alerts($existing): array
        {
            $list = is_array($existing) ? $existing : [];
            $alerts = array_merge(self::collect_alerts(), self::collect_cache_alerts(), self::collect_css_unification_alerts(), self::collect_runtime_policy_alerts());
            if (!$alerts) {
                return $list;
            }
            return array_merge($list, $alerts);
        }

        /**
         * Render a concise admin warning when a critical plugin is deactivated.
         */
        public static function render_admin_notice(): void
        {
            if (!function_exists('current_user_can') || !current_user_can('manage_options')) {
                return;
            }
            $alerts = self::collect_alerts();
            if (!$alerts) {
                return;
            }
            $items = [];
            foreach ($alerts as $alert) {
                $state = !empty($alert['file_present']) ? 'deactivated' : 'missing';
                $label = (string) $alert['plugin_label'];
                $slug  = (string) $alert['plugin_slug'];
                $items[] = sprintf('<strong>%s</strong> (<code>%s</code> — %s)', esc_html($label), esc_html($slug), esc_html($state));
            }
            echo '<div class="notice notice-error"><p><strong>MAD4B Control Plane Alert:</strong> Critical plugin health issue detected: ' . implode(', ', $items) . '.</p></div>';
        }

        public static function can_manage(): bool
        {
            return function_exists('current_user_can') && current_user_can('manage_options');
        }

        public static function audit_payload(): array
        {
            $plugin_alerts = self::collect_alerts();
            $cache_alerts = self::collect_cache_alerts();
            $css_alerts = self::collect_css_unification_alerts();
            $runtime_alerts = self::collect_runtime_policy_alerts();
            $alerts = array_merge($plugin_alerts, $cache_alerts, $css_alerts, $runtime_alerts);
            return ['ok' => count($alerts) === 0, 'version' => self::VERSION, 'required_plugins' => self::required_plugins(), 'alert_count' => count($alerts), 'cache_alert_count' => count($cache_alerts), 'css_alert_count' => count($css_alerts), 'runtime_policy_alert_count' => count($runtime_alerts), 'alerts' => $alerts];
        }

        public static function register_rest_routes(): void
        {
            if (!function_exists('register_rest_route')) { return; }
            register_rest_route('mad4b/v1', '/plugin-health/audit', [
                'methods' => 'GET',
                'permission_callback' => [self::class, 'can_manage'],
                'callback' => static fn(): array => self::audit_payload(),
            ]);
            register_rest_route('mad4b/v1', '/cls-telemetry', [
                [
                    'methods' => 'GET',
                    'permission_callback' => [self::class, 'can_manage'],
                    'callback' => static fn(): array => [
                        'ok' => true,
                        'probe_enabled' => get_option('mad4b_perf_cls_probe_v1', 'off') === 'on',
                        'telemetry' => get_option('mad4b_cls_telemetry_last_v1', []),
                    ],
                ],
                [
                    'methods' => 'POST',
                    'permission_callback' => static function (): bool {
                        return self::can_manage() || (function_exists('get_option') && get_option('mad4b_perf_cls_probe_v1', 'off') === 'on');
                    },
                    'callback' => static function ($request): array {
                        $body = is_object($request) && method_exists($request, 'get_json_params') ? $request->get_json_params() : [];
                        if (!is_array($body) || !isset($body['total'])) {
                            return ['ok' => false, 'error' => 'invalid_payload'];
                        }
                        $device = isset($body['device']) ? sanitize_key((string) $body['device']) : 'unknown';
                        if (!in_array($device, ['mobile', 'tablet', 'desktop', 'unknown'], true)) {
                            $device = 'unknown';
                        }
                        $entry = [
                            'ts'     => time(),
                            'total'  => round(min(5.0, max(0.0, (float) $body['total'])), 4),
                            'path'   => isset($body['path']) ? substr(sanitize_text_field((string) $body['path']), 0, 120) : '/',
                            'device' => $device,
                            'top'    => (isset($body['top']) && is_array($body['top'])) ? array_slice($body['top'], 0, 3) : [],
                        ];
                        $all = get_option('mad4b_cls_telemetry_last_v1', []);
                        if (!is_array($all)) {
                            $all = [];
                        }
                        if (!isset($all[$device]) || !is_array($all[$device])) {
                            $all[$device] = [];
                        }
                        $all[$device][] = $entry;
                        $all[$device] = array_slice($all[$device], -10);
                        update_option('mad4b_cls_telemetry_last_v1', $all, false);
                        return ['ok' => true, 'saved' => $entry];
                    },
                ],
            ]);
        }

        public static function register_abilities(): void
        {
            if (!function_exists('wp_register_ability') || (function_exists('wp_has_ability') && wp_has_ability('mad4b/plugin-health-audit'))) { return; }
            wp_register_ability('mad4b/plugin-health-audit', [
                'label' => 'Critical Plugin Health Audit',
                'description' => 'Read-only audit checking whether required MAD4B runtime plugins are active and present.',
                'category' => 'mad4b-read',
                'permission_callback' => [self::class, 'can_manage'],
                'execute_callback' => static fn(): array => self::audit_payload(),
                'input_schema' => ['type' => 'object', 'properties' => (object) [], 'additionalProperties' => false],
                'output_schema' => ['type' => 'object', 'additionalProperties' => true],
                'meta' => ['public' => false, 'show_in_rest' => true, 'mcp' => ['public' => false, 'type' => 'tool', 'surface' => 'read', 'production_mutation_allowed' => false], 'annotations' => ['readonly' => true, 'destructive' => false, 'idempotent' => true]],
            ]);
        }

        public static function boot(): void
        {
            if (function_exists('add_action')) {
                add_action('rest_api_init', [self::class, 'register_rest_routes']);
                add_action('wp_abilities_api_init', [self::class, 'register_abilities']);
            }
            if (function_exists('add_filter')) {
                add_filter('mad4b_scp_discovered_alerts', [self::class, 'merge_control_plane_alerts'], 20, 1);
            }
            if (function_exists('add_action')) {
                add_action('admin_notices', [self::class, 'render_admin_notice']);
            }
            if (defined('WP_CLI') && WP_CLI && class_exists('WP_CLI')) {
                WP_CLI::add_command('mad4b plugin-health audit', static function (): void {
                    $plugin_alerts = self::collect_alerts();
                    $cache_alerts  = self::collect_cache_alerts();
                    $css_alerts     = self::collect_css_unification_alerts();
                    $runtime_alerts = self::collect_runtime_policy_alerts();
                    $alerts = array_merge($plugin_alerts, $cache_alerts, $css_alerts, $runtime_alerts);
                    $payload = [
                        'ok'                         => count($alerts) === 0,
                        'version'                    => self::VERSION,
                        'alert_count'                => count($alerts),
                        'cache_alert_count'          => count($cache_alerts),
                        'css_alert_count'            => count($css_alerts),
                        'runtime_policy_alert_count' => count($runtime_alerts),
                        'alerts'                     => $alerts,
                    ];
                    WP_CLI::line(json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
                    if ($alerts) {
                        WP_CLI::halt(2);
                    }
                });
            }
        }
    }

    if (!function_exists('mad4b_critical_plugin_health_alerts')) {
        function mad4b_critical_plugin_health_alerts(): array
        {
            return Mad4b_Critical_Plugin_Health_Guard_V1::collect_alerts();
        }
    }

    Mad4b_Critical_Plugin_Health_Guard_V1::boot();
}
