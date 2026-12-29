<?php
/**
 * Plugin Name: MAD4B Device-Aware Elementor Render Guard
 * Description: Dynamically reads Elementor active kit breakpoints (mobile, mobile_extra, tablet, tablet_extra, laptop, desktop, widescreen) and prevents rendering of universally hidden subtrees and device-hidden subtrees via native should_render filters. Safe with device-keyed Nginx/LiteSpeed caches. DB-controlled via mad4b_perf_device_render_prune_v1.
 * Version: 1.2.0
 */
defined('ABSPATH') || exit;

if (!class_exists('MAD4B_Device_Aware_Render_Guard_V1', false)) {
    final class MAD4B_Device_Aware_Render_Guard_V1 {
        public const VERSION = '1.2.0';
        public const POLICY_OPTION = 'mad4b_perf_device_render_prune_v1';

        /** @var array<string, mixed>|null */
        private static $resolved_breakpoints_cache = null;

        /** @return array<string, mixed> */
        private static function get_policy(): array {
            $defaults = [
                'enabled'               => true,
                'prune_always_hidden'   => true,
                'prune_phone_hidden'    => true,
                'prune_tablet_hidden'   => false,
                'prune_desktop_hidden'  => true,
            ];
            if (!function_exists('get_option')) {
                return $defaults;
            }
            $opt = get_option(self::POLICY_OPTION, 'on');
            if ($opt === 'off' || $opt === false || $opt === '0') {
                $defaults['enabled'] = false;
                return $defaults;
            }
            if (is_array($opt)) {
                return array_merge($defaults, $opt);
            }
            return $defaults;
        }

        private static function is_editor_or_non_public(): bool {
            if (is_admin() || is_feed() || is_preview()) {
                return true;
            }
            if ((function_exists('wp_doing_ajax') && wp_doing_ajax()) || (defined('REST_REQUEST') && REST_REQUEST)) {
                return true;
            }
            if (isset($_GET['elementor-preview'])) {
                return true;
            }
            if (class_exists('\Elementor\Plugin') && isset(\Elementor\Plugin::$instance->editor) && is_object(\Elementor\Plugin::$instance->editor) && method_exists(\Elementor\Plugin::$instance->editor, 'is_edit_mode') && \Elementor\Plugin::$instance->editor->is_edit_mode()) {
                return true;
            }
            return false;
        }

        /**
         * Dynamically resolves all active Elementor breakpoints from runtime API (fallback: active kit meta).
         * Returns map of breakpoint_key => ['setting' => 'hide_<bp>', 'class' => 'hidden-<bp>', 'val' => int|null, 'dir' => string].
         *
         * @return array<string, array{setting: string, value: string, val: int|null, dir: string}>
         */
        public static function get_active_visibility_breakpoints(): array {
            if (self::$resolved_breakpoints_cache !== null) {
                return self::$resolved_breakpoints_cache;
            }

            $map = [
                'desktop' => [
                    'setting' => 'hide_desktop',
                    'value'   => 'hidden-desktop',
                    'val'     => null,
                    'dir'     => 'default',
                ],
            ];

            $found_runtime = false;
            if (class_exists('\Elementor\Plugin') && isset(\Elementor\Plugin::$instance->breakpoints) && is_object(\Elementor\Plugin::$instance->breakpoints) && method_exists(\Elementor\Plugin::$instance->breakpoints, 'get_active_breakpoints')) {
                $active = \Elementor\Plugin::$instance->breakpoints->get_active_breakpoints();
                if (is_array($active) && !empty($active)) {
                    $found_runtime = true;
                    foreach ($active as $bp_key => $bp_obj) {
                        $key = sanitize_key((string) $bp_key);
                        if ($key === '' || $key === 'desktop') {
                            continue;
                        }
                        $val = (is_object($bp_obj) && method_exists($bp_obj, 'get_value')) ? (int) $bp_obj->get_value() : null;
                        $dir = (is_object($bp_obj) && method_exists($bp_obj, 'get_direction')) ? (string) $bp_obj->get_direction() : 'max';
                        $map[$key] = [
                            'setting' => 'hide_' . $key,
                            'value'   => 'hidden-' . $key,
                            'val'     => $val,
                            'dir'     => $dir,
                        ];
                    }
                }
            }

            if (!$found_runtime && function_exists('get_option')) {
                $kit_id = (int) get_option('elementor_active_kit');
                $kit_settings = $kit_id > 0 ? get_post_meta($kit_id, '_elementor_page_settings', true) : [];
                $active_list = (is_array($kit_settings) && !empty($kit_settings['active_breakpoints']) && is_array($kit_settings['active_breakpoints']))
                    ? $kit_settings['active_breakpoints']
                    : ['viewport_mobile', 'viewport_tablet'];
                foreach ($active_list as $raw_key) {
                    $key = preg_replace('/^viewport_/', '', sanitize_key((string) $raw_key));
                    if ($key === '' || $key === 'desktop') {
                        continue;
                    }
                    $val = isset($kit_settings['viewport_' . $key]) ? (int) $kit_settings['viewport_' . $key] : null;
                    $map[$key] = [
                        'setting' => 'hide_' . $key,
                        'value'   => 'hidden-' . $key,
                        'val'     => $val,
                        'dir'     => ($key === 'widescreen') ? 'min' : 'max',
                    ];
                }
            }

            self::$resolved_breakpoints_cache = $map;
            return $map;
        }

        /**
         * Classifies the request UA strictly to match the fleet Nginx device-key contract:
         * - 'tablet' for iPad/Tablet/Kindle/Silk
         * - 'mobile' for phone-class mobile UAs
         * - 'desktop' for everything else
         */
        public static function get_device_class(): string {
            $ua = isset($_SERVER['HTTP_USER_AGENT']) ? (string) $_SERVER['HTTP_USER_AGENT'] : '';
            if ($ua === '') {
                return 'desktop';
            }
            if (preg_match('/iPad|PlayBook|Silk|Kindle|KFAPWI|Tab\b|Tablet/i', $ua)) {
                return 'tablet';
            }
            if (preg_match('/Mobile|Android.*Mobile|iPhone|iPod|BlackBerry|IEMobile|Opera Mini|Opera Mobi/i', $ua)) {
                return 'mobile';
            }
            if (function_exists('wp_is_mobile') && wp_is_mobile()) {
                return 'mobile';
            }
            return 'desktop';
        }

        /** @return bool */
        public static function is_phone_mobile(): bool {
            return self::get_device_class() === 'mobile';
        }

        /**
         * Groups active breakpoints into device classes so an element is only pruned on a
         * device class when it is hidden across ALL breakpoints belonging to that class.
         *
         * @return array{all: string[], mobile: string[], tablet: string[], desktop: string[]}
         */
        public static function get_device_breakpoint_groups(): array {
            $active = self::get_active_visibility_breakpoints();
            $groups = [
                'all'     => array_keys($active),
                'mobile'  => [],
                'tablet'  => [],
                'desktop' => [],
            ];
            foreach (array_keys($active) as $key) {
                if ($key === 'mobile') {
                    $groups['mobile'][] = $key;
                } elseif (strpos($key, 'tablet') === 0) {
                    $groups['tablet'][] = $key;
                } else {
                    // desktop, laptop, widescreen, mobile_extra (non-phone-portrait safety excluded below)
                    if ($key === 'mobile_extra') {
                        continue;
                    }
                    $groups['desktop'][] = $key;
                }
            }
            return $groups;
        }

        /**
         * @param mixed $element
         * @param string[] $bp_keys
         * @param array<string, array{setting: string, value: string, val: int|null, dir: string}> $active_map
         */
        private static function is_hidden_on_all($element, array $bp_keys, array $active_map): bool {
            if (empty($bp_keys)) {
                return false;
            }
            foreach ($bp_keys as $key) {
                if (!isset($active_map[$key])) {
                    return false;
                }
                $setting = $active_map[$key]['setting'];
                $expected = $active_map[$key]['value'];
                if ((string) $element->get_settings($setting) !== $expected) {
                    return false;
                }
            }
            return true;
        }

        /** @param bool $should_render @param mixed $element */
        public static function should_render_element($should_render, $element) {
            if (!$should_render || !is_object($element) || !method_exists($element, 'get_settings')) {
                return $should_render;
            }
            $policy = self::get_policy();
            if (empty($policy['enabled']) || self::is_editor_or_non_public()) {
                return $should_render;
            }

            $active_map = self::get_active_visibility_breakpoints();
            $groups = self::get_device_breakpoint_groups();

            // 1. Universal dead subtree: hidden on EVERY active breakpoint (safe on all devices & resizes).
            if (!empty($policy['prune_always_hidden']) && self::is_hidden_on_all($element, $groups['all'], $active_map)) {
                return false;
            }

            $device = self::get_device_class();

            // 2. Phone mobile: prune elements hidden on mobile.
            if ($device === 'mobile' && !empty($policy['prune_phone_hidden'])) {
                if (self::is_hidden_on_all($element, $groups['mobile'], $active_map)) {
                    return false;
                }
            }

            // 3. Tablet (optional, disabled by default because Nginx groups tablet with desktop).
            if ($device === 'tablet' && !empty($policy['prune_tablet_hidden'])) {
                if (self::is_hidden_on_all($element, $groups['tablet'], $active_map)) {
                    return false;
                }
            }

            // 4. Desktop: prune elements hidden across ALL desktop-range breakpoints (desktop + laptop + widescreen).
            if ($device === 'desktop' && !empty($policy['prune_desktop_hidden'])) {
                if (self::is_hidden_on_all($element, $groups['desktop'], $active_map)) {
                    return false;
                }
            }

            return $should_render;
        }

        /**
         * Prevents Elementor's device-blind Element Cache (_elementor_element_cache)
         * from freezing one device class's pruned DOM and serving it to another.
         *
         * @param mixed $value
         * @return mixed
         */
        public static function filter_element_cache_ttl($value) {
            $policy = self::get_policy();
            if (!empty($policy['enabled']) && (!empty($policy['prune_phone_hidden']) || !empty($policy['prune_desktop_hidden']))) {
                return 'disable';
            }
            return $value;
        }

        public static function boot(): void {
            add_filter('pre_option_elementor_element_cache_ttl', [__CLASS__, 'filter_element_cache_ttl'], 99);
            foreach (['container', 'section', 'column', 'widget'] as $kind) {
                add_filter('elementor/frontend/' . $kind . '/should_render', [__CLASS__, 'should_render_element'], 5, 2);
            }
            if (defined('WP_CLI') && WP_CLI && class_exists('WP_CLI')) {
                \WP_CLI::add_command('mad4b device-render-guard', function () {
                    $report = [
                        'version'            => self::VERSION,
                        'policy_option'      => self::POLICY_OPTION,
                        'policy'             => self::get_policy(),
                        'active_kit'         => (int) get_option('elementor_active_kit'),
                        'active_breakpoints' => self::get_active_visibility_breakpoints(),
                        'device_groups'      => self::get_device_breakpoint_groups(),
                    ];
                    \WP_CLI::line(wp_json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
                });
            }
        }
    }

    MAD4B_Device_Aware_Render_Guard_V1::boot();
}
