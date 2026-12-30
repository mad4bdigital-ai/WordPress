<?php
/**
 * Plugin Name: MAD4B Self-Classifying Elementor Fragment Cache
 * Description: Dynamic, device-scoped, zero-hardcode self-classifying fragment cache for Elementor widgets/containers. Works independently of elementor_element_cache_ttl. Automatically classifies any existing or newly added widget as global_cacheable, route_scoped, unsafe, or too_fast.
 * Version: 2.0.0
 */
defined('ABSPATH') || exit;

final class MAD4B_Self_Classifying_Fragment_Cache_V3 {
    public const GROUP = 'mad4b_frag_v3';
    public const CLI_GROUP = 'mad4b_frag_v3_cli';
    public const CLS_TTL = 1800;
    public const FRAG_TTL = 1800;
    public const MIN_MS = 35.0;
    public const MIN_BYTES = 1024;
    public const MAX_BYTES = 750000;
    public const MAX_DATA_LEN = 500000;

    private static int $doc_depth = 0;
    private static bool $in_native = false;
    private static bool $filter_attached = false;
    /** @var array<int, array<string, mixed>> */
    private static array $receipts = [];

    public static function eligible_request(): bool {
        if (!wp_using_ext_object_cache()) {
            return false;
        }
        if (is_admin() || wp_doing_ajax() || (defined('REST_REQUEST') && REST_REQUEST)
            || (defined('WP_CLI') && WP_CLI && empty($GLOBALS['mad4b_frag_v3_cli_bench']))
            || is_preview() || is_user_logged_in()) {
            return false;
        }
        if (defined('DOING_CRON') && DOING_CRON) {
            return false;
        }
        $method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        if ($method !== 'GET') {
            return false;
        }
        if (!empty($_GET) || !empty($_POST) || !empty($_SERVER['QUERY_STRING'])) {
            return false;
        }
        foreach (['HTTP_AUTHORIZATION', 'PHP_AUTH_USER', 'HTTP_X_WP_NONCE', 'HTTP_X_REQUESTED_WITH'] as $h) {
            if (!empty($_SERVER[$h])) {
                return false;
            }
        }
        $wire = (string)($_SERVER['HTTP_COOKIE'] ?? '');
        if ($wire !== '' && preg_match('/(?:wordpress_logged_in_|woocommerce_items_in_cart|woocommerce_cart_hash|wp_woocommerce_session_|comment_author_)/i', $wire)) {
            return false;
        }
        return true;
    }

    public static function revision(): string {
        static $rev = null;
        if ($rev !== null) {
            return $rev;
        }
        $deps = [
            'p' => wp_cache_get_last_changed('posts'),
            't' => wp_cache_get_last_changed('terms'),
            'v' => '3.1.0',
            'grid_renderer'=>defined('MAD4B_Below_Fold_Lazy_Grids_V1::VERSION') ? MAD4B_Below_Fold_Lazy_Grids_V1::VERSION : '',
            'grid_shapes'=>is_file(__DIR__.'/mad4b-grid-shapes.php') ? filemtime(__DIR__.'/mad4b-grid-shapes.php') : 0,
        ];
        foreach ([
            'mad4b_render_query_data_generation',
            'mad4b_css_ai_epoch_v1',
            'mad4b_shell_cache_epoch_v1',
            'mad4b_compiled_termmeta_epoch_v1',
            'service-activation',
            'destination-activation',
            'product_navigation_sources',
            'mad4b_perf_lazy_grids_v1',
            'mad4b_grid_skeleton_mode',
            'mad4b_scp_grid_rules_v1',
            'mad4b_grid_shapes_v1',
            'icl_sitepress_settings',
            'elementor_active_kit',
            'permalink_structure',
            '_elementor_element_cache_unique_id',
        ] as $name) {
            $val = get_option($name);
            $deps[$name] = is_scalar($val) || $val === null ? $val : hash('sha256', serialize($val));
        }
        $rev = hash('sha256', serialize($deps));
        return $rev;
    }

    public static function filter_should_render_shortcode($should): bool {
        if (self::$in_native) {
            return false;
        }
        return true;
    }

    public static function on_before_get_builder_content($document, $is_excerpt): void {
        if ($is_excerpt || self::$in_native || !self::eligible_request()) {
            return;
        }
        if (self::$doc_depth === 0 && !self::$filter_attached) {
            add_filter('elementor/element/should_render_shortcode', [self::class, 'filter_should_render_shortcode'], 99);
            self::$filter_attached = true;
        }
        self::$doc_depth++;
    }

    public static function on_get_builder_content($document, $is_excerpt, $with_css): void {
        if ($is_excerpt) {
            return;
        }
        if (self::$doc_depth > 0) {
            self::$doc_depth--;
        }
        if (self::$doc_depth === 0 && self::$filter_attached) {
            remove_filter('elementor/element/should_render_shortcode', [self::class, 'filter_should_render_shortcode'], 99);
            self::$filter_attached = false;
        }
    }

    public static function on_the_content($content) {
        if (!is_string($content) || strpos($content, '[elementor-element ') === false) {
            return $content;
        }
        return preg_replace_callback(
            '/\[elementor-element\s+([^\]]+)\]/',
            [self::class, 'resolve_shortcode_match'],
            $content
        ) ?? $content;
    }

    private static function unsafe_reason(string $html): string {
        if (preg_match('~<\s*(?:form|input|select|textarea)\b~i', $html)) {
            return 'form_markup';
        }
        if (preg_match('~(?:_wpnonce|\bnonce\b|csrf|data-session|data-user|wp-admin|add-to-cart|data-cart|wc-cart|woocommerce_cart|checkout|payment)~i', $html)) {
            return 'private_or_commerce';
        }
        if (preg_match('~(?:aria-current=["\']page["\']|\be-current\b|current-menu-item)~i', $html)) {
            return 'route_active_marker';
        }
        return '';
    }

    private static function route_id(): string {
        $uri = (string)($_SERVER['REQUEST_URI'] ?? '/');
        $path = (string)(parse_url($uri, PHP_URL_PATH) ?: '/');
        return hash('sha256', $path);
    }

    private static function base_key(string $sig, string $rev, string $device, string $wpml): string {
        return 'f_' . hash('sha256', wp_json_encode([
            'v'      => 3,
            'rev'    => $rev,
            'site'   => home_url('/'),
            'host'   => (string)($_SERVER['HTTP_HOST'] ?? ''),
            'theme'  => get_stylesheet(),
            'sig'    => $sig,
            'locale' => get_locale(),
            'wpml'   => $wpml,
            'dev'    => $device,
            'sapi'   => (PHP_SAPI === 'cli' ? 'cli' : 'web'),
        ]));
    }

    private static function enqueue_assets(array $js, array $css): void {
        foreach ($js as $h) {
            if (is_string($h) && $h !== '' && wp_script_is($h, 'registered')) {
                wp_enqueue_script($h);
            }
        }
        foreach ($css as $h) {
            if (is_string($h) && $h !== '' && wp_style_is($h, 'registered')) {
                wp_enqueue_style($h);
            }
        }
    }

    private static function render_native(array $attrs, string $raw_match): array {
        global $shortcode_tags, $wp_scripts, $wp_styles;
        $callback = $shortcode_tags['elementor-element'] ?? null;
        if (!is_callable($callback)) {
            return ['html' => $raw_match, 'js' => [], 'css' => [], 'ms' => 0.0, 'ok' => false];
        }
        $prev_js = $wp_scripts instanceof WP_Scripts ? $wp_scripts->queue : [];
        $prev_css = $wp_styles instanceof WP_Styles ? $wp_styles->queue : [];
        $prev_in_native = self::$in_native;
        self::$in_native = true;
        $t0 = microtime(true);
        try {
            $out = call_user_func($callback, $attrs, null, 'elementor-element');
        } finally {
            self::$in_native = $prev_in_native;
        }
        $ms = round((microtime(true) - $t0) * 1000, 2);
        if (!is_string($out)) {
            return ['html' => '', 'js' => [], 'css' => [], 'ms' => $ms, 'ok' => false];
        }
        $fresh_js = $wp_scripts instanceof WP_Scripts ? array_values(array_diff($wp_scripts->queue, $prev_js)) : [];
        $fresh_css = $wp_styles instanceof WP_Styles ? array_values(array_diff($wp_styles->queue, $prev_css)) : [];
        return ['html' => $out, 'js' => $fresh_js, 'css' => $fresh_css, 'ms' => $ms, 'ok' => true];
    }

    public static function resolve_shortcode_match(array $m): string {
        $raw_match = $m[0];
        $attrs = shortcode_parse_atts($m[1] ?? '');
        if (!is_array($attrs) || !isset($attrs['data']) || !is_string($attrs['data']) || strlen($attrs['data']) > self::MAX_DATA_LEN) {
            $res = self::render_native(is_array($attrs) ? $attrs : [], $raw_match);
            return $res['html'];
        }
        $decoded = base64_decode($attrs['data'], true);
        $d = is_string($decoded) ? json_decode($decoded, true) : null;
        if (!is_array($d)) {
            $res = self::render_native($attrs, $raw_match);
            return $res['html'];
        }

        $widget_type = (string)($d['widgetType'] ?? $d['elType'] ?? 'unknown');
        $el_id = (string)($d['id'] ?? 'unknown');
        $rev = self::revision();
        $device = (function_exists('wp_is_mobile') && wp_is_mobile()) ? 'mobile' : 'desktop';
        $wpml = (string)apply_filters('wpml_current_language', '');
        $doc=class_exists('\Elementor\Plugin',false)?(\Elementor\Plugin::$instance->documents??null):null;
        $current=$doc?$doc->get_current():null;
        $document=$current?(int)$current->get_main_id():0;
        $sig = hash('sha256', $document . '|' . $widget_type . '|' . $el_id . '|' . hash('sha256', $attrs['data']));
        $cls_key = 'cls_' . hash('sha256', $rev . '|' . $device . '|' . $wpml . '|' . $sig);
        $global_key = self::base_key($sig, $rev, $device, $wpml);
        $route = self::route_id();
        $route_key = $global_key . '_r_' . substr($route, 0, 16);

        $cls = wp_cache_get($cls_key, self::GROUP);
        $cls_state = is_array($cls) ? (string)($cls['state'] ?? '') : '';

        // 1. Denylisted or too-fast widgets: render natively with minimal overhead.
        if ($cls_state === 'unsafe' || $cls_state === 'too_fast') {
            $res = self::render_native($attrs, $raw_match);
            self::$receipts[] = [
                'widget' => $widget_type, 'id' => $el_id,
                'status' => $cls_state === 'unsafe' ? 'SKIP_UNSAFE' : 'SKIP_TOO_FAST',
                'reason' => (string)($cls['reason'] ?? ''),
                'ms' => $res['ms'], 'bytes' => strlen($res['html']),
            ];
            return $res['html'];
        }

        // 2. Global cacheable HIT check.
        if ($cls_state === 'global_cacheable') {
            $t0 = microtime(true);
            $cached = wp_cache_get($global_key, self::GROUP);
            if (is_array($cached) && is_string($cached['html'] ?? null)
                && is_string($cached['sha'] ?? null)
                && hash_equals($cached['sha'], hash('sha256', $cached['html']))) {
                self::enqueue_assets($cached['js'] ?? [], $cached['css'] ?? []);
                self::$receipts[] = [
                    'widget' => $widget_type, 'id' => $el_id,
                    'status' => 'GLOBAL_HIT',
                    'ms' => round((microtime(true) - $t0) * 1000, 2),
                    'bytes' => strlen($cached['html']),
                ];
                return $cached['html'];
            }
        }

        // 3. Route-scoped HIT check (for candidate_global or route_scoped).
        if ($cls_state === 'route_scoped' || $cls_state === 'candidate_global') {
            $t0 = microtime(true);
            $cached = wp_cache_get($route_key, self::GROUP);
            if (is_array($cached) && is_string($cached['html'] ?? null)
                && is_string($cached['sha'] ?? null)
                && hash_equals($cached['sha'], hash('sha256', $cached['html']))) {
                self::enqueue_assets($cached['js'] ?? [], $cached['css'] ?? []);
                self::$receipts[] = [
                    'widget' => $widget_type, 'id' => $el_id,
                    'status' => $cls_state === 'route_scoped' ? 'ROUTE_HIT' : 'CANDIDATE_HIT',
                    'ms' => round((microtime(true) - $t0) * 1000, 2),
                    'bytes' => strlen($cached['html']),
                ];
                return $cached['html'];
            }
        }

        // 4. MISS: render natively, measure, inspect HTML, and self-classify!
        $res = self::render_native($attrs, $raw_match);
        $html = $res['html'];
        $bytes = strlen($html);
        $ms = $res['ms'];

        if (!$res['ok'] || $bytes === 0) {
            return $html;
        }

        $unsafe = self::unsafe_reason($html);
        // route_active_marker isn't globally safe, but IS safe per route if heavy!
        if ($unsafe !== '' && $unsafe !== 'route_active_marker') {
            wp_cache_set($cls_key, ['state' => 'unsafe', 'reason' => $unsafe, 'ms' => $ms, 'bytes' => $bytes], self::GROUP, self::CLS_TTL);
            self::$receipts[] = [
                'widget' => $widget_type, 'id' => $el_id,
                'status' => 'MISS_CLASSIFIED_UNSAFE', 'reason' => $unsafe,
                'ms' => $ms, 'bytes' => $bytes,
            ];
            return $html;
        }

        if ($bytes > self::MAX_BYTES) {
            wp_cache_set($cls_key, ['state' => 'unsafe', 'reason' => 'too_large', 'ms' => $ms, 'bytes' => $bytes], self::GROUP, self::CLS_TTL);
            self::$receipts[] = [
                'widget' => $widget_type, 'id' => $el_id,
                'status' => 'MISS_TOO_LARGE', 'ms' => $ms, 'bytes' => $bytes,
            ];
            return $html;
        }

        if ($ms < self::MIN_MS && $bytes < self::MIN_BYTES * 8) {
            wp_cache_set($cls_key, ['state' => 'too_fast', 'reason' => 'below_threshold', 'ms' => $ms, 'bytes' => $bytes], self::GROUP, self::CLS_TTL);
            self::$receipts[] = [
                'widget' => $widget_type, 'id' => $el_id,
                'status' => 'MISS_TOO_FAST', 'ms' => $ms, 'bytes' => $bytes,
            ];
            return $html;
        }

        $sha = hash('sha256', $html);
        $entry = ['html' => $html, 'sha' => $sha, 'js' => $res['js'], 'css' => $res['css']];

        // If revision changed mid-render, skip storing.
        if (!hash_equals($rev, self::revision())) {
            return $html;
        }

        if ($unsafe === 'route_active_marker') {
            wp_cache_set($cls_key, ['state' => 'route_scoped', 'reason' => 'route_active_marker', 'ms' => $ms, 'bytes' => $bytes], self::GROUP, self::CLS_TTL);
            wp_cache_set($route_key, $entry, self::GROUP, self::FRAG_TTL);
            $status = 'MISS_STORED_ROUTE';
        } elseif ($cls_state === '') {
            // First observation: store route-scoped AND mark as candidate_global to verify on a second route.
            wp_cache_set($cls_key, [
                'state' => 'candidate_global',
                'first_route' => $route,
                'first_sha' => $sha,
                'ms' => $ms,
                'bytes' => $bytes,
            ], self::GROUP, self::CLS_TTL);
            wp_cache_set($route_key, $entry, self::GROUP, self::FRAG_TTL);
            $status = 'MISS_CANDIDATE';
        } elseif ($cls_state === 'candidate_global' && ($cls['first_route'] ?? '') !== $route) {
            // Second distinct route observed!
            if (hash_equals((string)($cls['first_sha'] ?? ''), $sha)) {
                wp_cache_set($cls_key, ['state' => 'global_cacheable', 'reason' => 'verified_2_routes', 'ms' => $ms, 'bytes' => $bytes], self::GROUP, self::CLS_TTL);
                wp_cache_set($global_key, $entry, self::GROUP, self::FRAG_TTL);
                $status = 'MISS_PROMOTED_GLOBAL';
            } else {
                wp_cache_set($cls_key, ['state' => 'route_scoped', 'reason' => 'route_variant_detected', 'ms' => $ms, 'bytes' => $bytes], self::GROUP, self::CLS_TTL);
                wp_cache_set($route_key, $entry, self::GROUP, self::FRAG_TTL);
                $status = 'MISS_LOCKED_ROUTE';
            }
        } elseif ($cls_state === 'global_cacheable') {
            wp_cache_set($global_key, $entry, self::GROUP, self::FRAG_TTL);
            $status = 'MISS_STORED_GLOBAL';
        } else {
            wp_cache_set($route_key, $entry, self::GROUP, self::FRAG_TTL);
            $status = 'MISS_STORED_ROUTE';
        }

        self::$receipts[] = [
            'widget' => $widget_type, 'id' => $el_id,
            'status' => $status, 'ms' => $ms, 'bytes' => $bytes,
            'js' => count($res['js']), 'css' => count($res['css']),
        ];
        return $html;
    }

    public static function get_receipts(): array {
        return self::$receipts;
    }

    public static function boot(): void {
        add_action('elementor/frontend/before_get_builder_content', [self::class, 'on_before_get_builder_content'], 1, 2);
        add_action('elementor/frontend/get_builder_content', [self::class, 'on_get_builder_content'], 999, 3);
        add_filter('elementor/frontend/the_content', [self::class, 'on_the_content'], 1);
    }
}

MAD4B_Self_Classifying_Fragment_Cache_V3::boot();

register_shutdown_function(static function () {
    $recs = MAD4B_Self_Classifying_Fragment_Cache_V3::get_receipts();
    if (empty($recs)) {
        return;
    }
    if (($_SERVER['HTTP_X_MAD4B_NAV_CACHE_RECEIPT'] ?? '') === 'receipt-20261124') {
        @file_put_contents(
            '/tmp/mad4b-native-nav-cache-receipts-20261124.jsonl',
            json_encode($recs, JSON_UNESCAPED_SLASHES) . PHP_EOL,
            FILE_APPEND | LOCK_EX
        );
    }
});
