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
        public const VERSION = '1.3.0';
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
            return $alerts;
        }

        public static function merge_control_plane_alerts($existing): array
        {
            $list = is_array($existing) ? $existing : [];
            $alerts = array_merge(self::collect_alerts(), self::collect_cache_alerts(), self::collect_css_unification_alerts());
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
            $alerts = array_merge($plugin_alerts, $cache_alerts);
            return ['ok' => count($alerts) === 0, 'version' => self::VERSION, 'required_plugins' => self::required_plugins(), 'alert_count' => count($alerts), 'cache_alert_count' => count($cache_alerts), 'alerts' => $alerts];
        }

        public static function register_rest_routes(): void
        {
            if (!function_exists('register_rest_route')) { return; }
            register_rest_route('mad4b/v1', '/plugin-health/audit', [
                'methods' => 'GET',
                'permission_callback' => [self::class, 'can_manage'],
                'callback' => static fn(): array => self::audit_payload(),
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
                    $alerts = self::collect_alerts();
                    $payload = [
                        'ok'      => count($alerts) === 0,
                        'version' => self::VERSION,
                        'alerts'  => $alerts,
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
