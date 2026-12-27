<?php
/**
 * Plugin Name: MAD4B Adaptive Cache Parity
 * Description: Native infrastructure-aware cache coherence module inside mad4b-platform. Dynamically selects LiteSpeed native selective purge receipts (Hostinger) or Nginx FastCGI path-generation coherence (VPS + Redis) with zero hardcoded site IDs.
 * Version: 1.0.0
 */
defined('ABSPATH') || exit;

if (!class_exists('MAD4B_Adaptive_Cache_Parity_V1', false)) {
final class MAD4B_Adaptive_Cache_Parity_V1 {
    public const VERSION = '1.0.0';
    public const RECEIPTS_OPTION = 'mad4b_cache_purge_receipts_v1';
    public const FASTCGI_RECEIPTS = 'mad4b_litespeed_fastcgi_receipts_v1';
    public const FASTCGI_GAPS = 'mad4b_litespeed_fastcgi_unresolved_gaps_v1';
    public const MAX_ROWS = 100;
    private const BATCH_PATHS = 60;
    private const MAX_PATHS = 300;
    private const MAX_PENDING_LSC = 50;

    private static array $lsc_pending = [];
    private static bool $lsc_hooked_shutdown = false;
    private static array $fcgi_paths = [];
    private static array $fcgi_events = [];
    private static bool $fcgi_overflow = false;
    private static bool $fcgi_finished = false;

    public static function detect_backend(): string {
        if (defined('LSCWP_V') && function_exists('get_option')
            && (string) get_option('litespeed.conf.cache', '0') === '1') {
            return 'litespeed';
        }
        if (!defined('LSCWP_V') && class_exists('MAD4B_Cache_Control_V1', false)) {
            return 'fastcgi';
        }
        return 'none';
    }

    public static function normalize_js_exc($value) {
        if (is_array($value)) {
            return $value;
        }
        if (is_string($value) && $value !== '') {
            $decoded = json_decode($value, true);
            if (is_array($decoded)) {
                return array_values(array_unique(array_filter($decoded, 'is_string')));
            }
        }
        return [];
    }

    private static function queue_lsc(string $event, string $target): void {
        if (count(self::$lsc_pending) >= self::MAX_PENDING_LSC) {
            return;
        }
        self::$lsc_pending[] = [
            'ts'      => gmdate('c'),
            'backend' => 'litespeed',
            'event'   => $event,
            'target'  => substr($target, 0, 240),
        ];
        if (!self::$lsc_hooked_shutdown) {
            self::$lsc_hooked_shutdown = true;
            add_action('shutdown', [self::class, 'flush_lsc'], 9999);
        }
    }

    public static function url_path($url): ?string {
        if (!class_exists('MAD4B_Cache_Control_V1', false)
            || !is_string($url) || $url === '' || strlen($url) > 1024) {
            return null;
        }
        if ($url[0] === '/') {
            $parts = wp_parse_url($url);
            if (!is_array($parts) || isset($parts['host'])
                || isset($parts['query']) || isset($parts['fragment'])
                || isset($parts['user']) || isset($parts['pass'])) {
                return null;
            }
            $path = (string) ($parts['path'] ?? '');
            return MAD4B_Cache_Control_V1::is_safe_public_path($path) ? $path : null;
        }
        return MAD4B_Cache_Control_V1::path_from_url($url);
    }

    private static function record_fcgi_path(string $path, string $source): void {
        if (self::$fcgi_finished || self::$fcgi_overflow
            || !MAD4B_Cache_Control_V1::is_safe_public_path($path)) {
            return;
        }
        if (isset(self::$fcgi_paths[$path])) {
            return;
        }
        if (count(self::$fcgi_paths) >= self::MAX_PATHS) {
            self::$fcgi_overflow = true;
            self::$fcgi_paths = [];
            return;
        }
        self::$fcgi_paths[$path] = true;
        if (count(self::$fcgi_events) < 8) {
            self::$fcgi_events[$source] = true;
        }
    }

    public static function on_url($url): void {
        $backend = self::detect_backend();
        if ($backend === 'litespeed') {
            if (is_string($url) && $url !== '') {
                $path = wp_parse_url($url, PHP_URL_PATH);
                self::queue_lsc('litespeed_purged_link', is_string($path) ? $path : $url);
            }
            return;
        }
        if ($backend === 'fastcgi') {
            $path = self::url_path($url);
            if ($path !== null) {
                self::record_fcgi_path($path, 'litespeed_purged_link');
            }
        }
    }

    public static function on_post($post_id): void {
        $backend = self::detect_backend();
        if ($backend === 'litespeed') {
            $id = function_exists('absint') ? absint($post_id) : max(0, (int) $post_id);
            if ($id > 0) {
                self::queue_lsc('litespeed_purged_post', 'post:' . $id);
            }
            return;
        }
        if ($backend === 'fastcgi') {
            if (!is_numeric($post_id) || (int) $post_id < 1
                || self::$fcgi_overflow || self::$fcgi_finished) {
                return;
            }
            $preview = MAD4B_Cache_Control_V1::preview_target('post:' . (int) $post_id);
            if (isset($preview['error']) || !is_array($preview['paths'] ?? null)
                || count($preview['paths']) > self::MAX_PATHS) {
                return;
            }
            foreach ($preview['paths'] as $path) {
                if (is_string($path)) {
                    self::record_fcgi_path($path, 'litespeed_purged_post');
                }
            }
        }
    }

    public static function on_frontpage(): void {
        $backend = self::detect_backend();
        if ($backend === 'litespeed') {
            self::queue_lsc('litespeed_purged_frontpage', '/');
            return;
        }
        if ($backend === 'fastcgi') {
            $page = (int) get_option('page_on_front', 0);
            if ($page > 0) {
                self::on_post($page);
            }
        }
    }

    public static function flush_lsc(): void {
        if (empty(self::$lsc_pending)) {
            return;
        }
        $rows = get_option(self::RECEIPTS_OPTION, []);
        if (!is_array($rows)) {
            $rows = [];
        }
        $merged = array_merge($rows, self::$lsc_pending);
        if (count($merged) > self::MAX_ROWS) {
            $merged = array_slice($merged, -self::MAX_ROWS);
        }
        update_option(self::RECEIPTS_OPTION, $merged, false);
        self::$lsc_pending = [];
    }

    public static function flush_fcgi(): void {
        if (self::$fcgi_finished) {
            return;
        }
        self::$fcgi_finished = true;
        if (!self::$fcgi_overflow && !self::$fcgi_paths) {
            return;
        }
        $paths = array_keys(self::$fcgi_paths);
        $versioned = 0;
        $batch_count = 0;
        $failed_batches = 0;
        $result = ['status' => 'batch_overflow_skipped', 'versioned' => 0];
        if (!self::$fcgi_overflow) {
            foreach (array_chunk($paths, self::BATCH_PATHS) as $chunk) {
                $batch_count++;
                try {
                    $r = MAD4B_Cache_Control_V1::socket_purge($chunk);
                } catch (\Throwable $error) {
                    $r = ['status' => 'socket_exception', 'versioned' => 0];
                }
                $count = is_array($r) ? (int) ($r['versioned'] ?? 0) : 0;
                if (!is_array($r) || ($r['status'] ?? '') !== 'ok'
                    || $count !== count($chunk)) {
                    $failed_batches++;
                } else {
                    $versioned += $count;
                }
            }
            $result = [
                'status'         => $failed_batches ? 'partial_batch_failure' : 'ok',
                'versioned'      => $versioned,
                'batch_count'    => $batch_count,
                'failed_batches' => $failed_batches,
            ];
        }
        $gap = self::$fcgi_overflow || $failed_batches > 0;
        $receipt = [
            'contract'                     => 'mad4b.adaptive.cache.receipt.v1',
            'backend'                      => 'fastcgi',
            'at_utc'                       => gmdate('c'),
            'events'                       => array_keys(self::$fcgi_events),
            'paths_count'                  => count($paths),
            'sample_paths'                 => array_slice($paths, 0, 6),
            'result'                       => $result,
            'redis_flushed'                => false,
            'global_invalidation_performed'=> false,
            'invalidation_gap'             => $gap,
        ];
        if ($gap) {
            update_option(self::FASTCGI_GAPS, [
                'status'                  => $result['status'],
                'created_at_utc'          => $receipt['at_utc'],
                'known_paths'             => $paths,
                'truncated_unknown_paths' => self::$fcgi_overflow,
                'verified_paths'          => $versioned,
                'manual_review_required'  => true,
            ], false);
            do_action('mad4b/cache_control/fastcgi_invalidation_gap', $receipt);
        }
        $rows = (array) get_option(self::FASTCGI_RECEIPTS, []);
        $rows[] = $receipt;
        update_option(self::FASTCGI_RECEIPTS, array_slice($rows, -20), false);
        do_action('mad4b/cache_control/litespeed_fastcgi_receipt', $receipt);
        self::$fcgi_paths = [];
    }

    public static function status(): array {
        $backend = self::detect_backend();
        return [
            'contract'           => 'mad4b.adaptive.cache.parity.v1',
            'version'            => self::VERSION,
            'backend'            => $backend,
            'redis_flush_allowed'=> false,
            'global_purge_mapped'=> false,
            'receipts'           => $backend === 'fastcgi'
                ? array_reverse((array) get_option(self::FASTCGI_RECEIPTS, []))
                : array_reverse((array) get_option(self::RECEIPTS_OPTION, [])),
        ];
    }

    public static function admin_menu(): void {
        add_management_page(
            'MAD4B Adaptive Cache Parity',
            'MAD4B Cache Parity',
            'manage_options',
            'mad4b-adaptive-cache-parity',
            [self::class, 'admin_page']
        );
    }

    public static function admin_page(): void {
        if (!current_user_can('manage_options')) {
            wp_die('Forbidden');
        }
        $s = self::status();
        echo '<div class="wrap"><h1>MAD4B Adaptive Cache Parity</h1>';
        echo '<p><strong>Detected backend:</strong> <code>' . esc_html($s['backend']) . '</code></p>';
        echo '<p>Selective invalidation only — no <code>purge_all</code>, no Object Cache / Redis flush.</p>';
        if ($s['backend'] === 'fastcgi') {
            $gap = get_option(self::FASTCGI_GAPS, []);
            if (is_array($gap) && !empty($gap['manual_review_required'])) {
                echo '<div class="notice notice-warning"><p>Unresolved FastCGI gap: '
                    . esc_html((string) ($gap['status'] ?? 'unknown')) . '</p></div>';
            }
        }
        echo '<h2>Recent Receipts (' . count($s['receipts']) . ')</h2>';
        echo '<pre style="max-height:360px;overflow:auto;background:#fff;padding:12px;border:1px solid #ccd0d4">'
            . esc_html((string) wp_json_encode(array_slice($s['receipts'], 0, 20), JSON_PRETTY_PRINT))
            . '</pre></div>';
    }

    public static function boot(): void {
        if (class_exists('ARE_LiteSpeed_Cache_Parity_V1', false)
            || class_exists('MAD4B_LiteSpeed_FastCGI_Coherence_V1', false)) {
            return;
        }
        $backend = self::detect_backend();
        if ($backend === 'none') {
            return;
        }
        add_filter('option_litespeed.conf.optm-js_exc', [self::class, 'normalize_js_exc'], 1);
        add_action('litespeed_purged_link', [self::class, 'on_url'], 20, 1);
        add_action('litespeed_purged_post', [self::class, 'on_post'], 20, 1);
        add_action('litespeed_purged_frontpage', [self::class, 'on_frontpage'], 20);
        if ($backend === 'fastcgi') {
            add_action('shutdown', [self::class, 'flush_fcgi'], 9999);
        }
        add_action('admin_menu', [self::class, 'admin_menu'], 95);
    }
}

add_action('plugins_loaded', [MAD4B_Adaptive_Cache_Parity_V1::class, 'boot'], 20);
}
