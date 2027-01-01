<?php
/**
 * Plugin Name: MAD4B Adaptive Performance Profile & Self-Telemetry
 * Version: 1.0.0
 * Description: Unified read-only performance profile header, Redis-only slow-route ring buffer (zero DB writes),
 *              and admin-gated REST telemetry endpoint (/wp-json/mad4b-perf/v1/profile).
 *              Kill-switch: mad4b_perf_adaptive_tuner_v1 (default: true).
 */
defined('ABSPATH') || exit;

(static function (): void {
    if (PHP_SAPI === 'cli' || (defined('WP_CLI') && WP_CLI)) {
        return;
    }
    $t0 = defined('MAD4B_SCP_BOOT_START_AT') ? (float) MAD4B_SCP_BOOT_START_AT : microtime(true);

    $is_enabled = static function (): bool {
        return !function_exists('get_option') || (bool) get_option('mad4b_perf_adaptive_tuner_v1', true);
    };

    // Emit unified profile header early on anonymous frontend GET/HEAD requests.
    add_action('send_headers', static function () use ($t0, $is_enabled): void {
        if (!$is_enabled() || headers_sent() || (function_exists('is_admin') && is_admin())) {
            return;
        }
        $flags = [];
        if (defined('MAD4B_SCP_EARLY_ZERO_TOUCH_REASON') && MAD4B_SCP_EARLY_ZERO_TOUCH_REASON === 'anonymous_frontend_split_v1') {
            $flags[] = 'scp-split';
        }
        if ((bool) get_option('mad4b_perf_auto_card_dynamic_css_v1', true)) {
            $flags[] = 'card-css';
        }
        if ((bool) get_option('mad4b_perf_delay_noncritical_js_v1', true)) {
            $flags[] = 'js-delay';
        }
        if ((bool) get_option('mad4b_perf_defer_elementor_btf_v1', true)) {
            $flags[] = 'btf-yield';
        }
        if (function_exists('wp_cache_get')) {
            $fv = (int) wp_cache_get('ver', 'mad4b_tour_facets_v1');
            $flags[] = 'facets-v' . $fv;
        }
        header('X-MAD4B-Perf-Profile: ' . implode(',', $flags), true);
        header('X-MAD4B-Gen-Ms: ' . (int) round((microtime(true) - $t0) * 1000), true);
    }, 999);

    // Record slow anonymous frontend requests (>= 2500ms) into Redis ring buffer (zero DB writes).
    add_action('shutdown', static function () use ($t0, $is_enabled): void {
        if (!$is_enabled() || !function_exists('wp_cache_get') || !function_exists('wp_cache_set')) {
            return;
        }
        if ((defined('DOING_AJAX') && DOING_AJAX)
            || (defined('DOING_CRON') && DOING_CRON)
            || (defined('REST_REQUEST') && REST_REQUEST)
            || (function_exists('is_admin') && is_admin())) {
            return;
        }
        $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        if ($method !== 'GET') {
            return;
        }
        $ms = (microtime(true) - $t0) * 1000;
        if ($ms < 2500.0) {
            return;
        }
        $path = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
        $lang = function_exists('apply_filters') ? (string) apply_filters('wpml_current_language', '') : '';
        $ring = wp_cache_get('slow_routes', 'mad4b_perf_telemetry_v1');
        if (!is_array($ring)) {
            $ring = [];
        }
        $ring[] = [
            'path'   => substr($path, 0, 120),
            'lang'   => substr($lang, 0, 8),
            'ms'     => (int) round($ms),
            'mem_mb' => (int) round(memory_get_peak_usage(true) / 1048576),
            'ts'     => time(),
        ];
        if (count($ring) > 40) {
            $ring = array_slice($ring, -40);
        }
        wp_cache_set('slow_routes', $ring, 'mad4b_perf_telemetry_v1', 3600);
    }, PHP_INT_MAX);

    // Admin-only read-only telemetry endpoint.
    add_action('rest_api_init', static function () use ($is_enabled): void {
        register_rest_route('mad4b-perf/v1', '/profile', [
            'methods'             => 'GET',
            'permission_callback' => static function (): bool {
                return current_user_can('manage_options');
            },
            'callback'            => static function () use ($is_enabled): array {
                $slow = function_exists('wp_cache_get') ? wp_cache_get('slow_routes', 'mad4b_perf_telemetry_v1') : [];
                return [
                    'adaptive_tuner'   => $is_enabled(),
                    'scp_split'        => (bool) get_option('mad4b_perf_scp_frontend_split_v1', true),
                    'auto_card_css'    => (bool) get_option('mad4b_perf_auto_card_dynamic_css_v1', true),
                    'delay_js'         => (bool) get_option('mad4b_perf_delay_noncritical_js_v1', true),
                    'btf_yield'        => (bool) get_option('mad4b_perf_defer_elementor_btf_v1', true),
                    'facets_version'   => function_exists('wp_cache_get') ? (int) wp_cache_get('ver', 'mad4b_tour_facets_v1') : 0,
                    'slow_routes_cnt'  => is_array($slow) ? count($slow) : 0,
                    'slow_routes'      => is_array($slow) ? array_slice($slow, -15) : [],
                ];
            },
        ]);
    });
})();
