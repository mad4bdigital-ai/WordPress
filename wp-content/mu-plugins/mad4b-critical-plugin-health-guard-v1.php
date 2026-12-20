<?php
/**
 * Plugin Name: MAD4B Critical Plugin Health Guard V1
 * Description: Read-only detection of deactivated critical filter/SEO plugins and structured Control Plane alert emission. Never mutates active_plugins during GET or admin_init.
 * Version: 1.0.0
 */

if (!defined('ABSPATH')) {
    return;
}

if (!class_exists('Mad4b_Critical_Plugin_Health_Guard_V1')) {
    final class Mad4b_Critical_Plugin_Health_Guard_V1
    {
        public const VERSION = '1.1.0';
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
         * Append discovered critical-plugin alerts to Mad4b Site Control Plane alerts list.
         *
         * @param mixed $existing
         * @return array<int,array<string,mixed>>
         */
        public static function merge_control_plane_alerts($existing): array
        {
            $list = is_array($existing) ? $existing : [];
            $alerts = self::collect_alerts();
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
            $alerts = self::collect_alerts();
            return ['ok' => count($alerts) === 0, 'version' => self::VERSION, 'required_plugins' => self::required_plugins(), 'alert_count' => count($alerts), 'alerts' => $alerts];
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
