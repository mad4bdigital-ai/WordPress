<?php
/**
 * Plugin Name: MAD4B Origin URL Sanitizer & Leak Detector
 * Description: Self-heals leaked localhost/127.0.0.1 media URLs to canonical home_url() on non-local sites and logs throttled leak telemetry. Works on Nginx, LiteSpeed, and Apache.
 * Version: 1.0.0
 */
defined('ABSPATH') || exit;

if (PHP_SAPI === 'cli' || is_admin() || wp_doing_ajax() || wp_doing_cron()) {
    return;
}
if (get_option('mad4b_perf_origin_url_sanitizer_v1', 'on') !== 'on') {
    return;
}

add_action('template_redirect', static function (): void {
    if (defined('REST_REQUEST') && REST_REQUEST) return;
    $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    if ($method !== 'GET' && $method !== 'HEAD') return;

    $home = untrailingslashit(set_url_scheme(home_url('/'), 'https'));
    $host = strtolower((string) wp_parse_url($home, PHP_URL_HOST));
    if ($host === '' || in_array($host, ['localhost', '127.0.0.1', '::1'], true)) {
        return;
    }
    $home_escaped = str_replace('/', '\\/', $home);

    ob_start(static function (string $html) use ($home, $home_escaped): string {
        if ($html === '' || (!str_contains($html, 'localhost') && !str_contains($html, '127.0.0.1'))) {
            return $html;
        }
        $count = 0;
        $c1 = $c2 = 0;
        $html = (string) preg_replace(
            '~https?://(?:localhost|127\.0\.0\.1)(?::\d{2,5})?(?=/wp-content/)~i',
            $home,
            $html,
            -1,
            $c1
        );
        $html = (string) preg_replace(
            '~https?:\\\\/\\\\/(?:localhost|127\.0\.0\.1)(?::\d{2,5})?(?=\\\\/wp-content\\\\/)~i',
            $home_escaped,
            $html,
            -1,
            $c2
        );
        $count = $c1 + $c2;
        if ($count > 0) {
            if (!headers_sent()) {
                header('X-MAD4B-Origin-Sanitized: ' . $count, true);
            }
            $uri = (string) wp_parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
            $log = wp_cache_get('origin_url_leaks', 'mad4b_perf_telemetry_v1');
            if (!is_array($log)) $log = [];
            $log[$uri] = [
                'count' => $count,
                'ts'    => gmdate('c'),
            ];
            if (count($log) > 50) {
                $log = array_slice($log, -50, 50, true);
            }
            wp_cache_set('origin_url_leaks', $log, 'mad4b_perf_telemetry_v1', 86400);
        }
        return $html;
    });
}, 0);
