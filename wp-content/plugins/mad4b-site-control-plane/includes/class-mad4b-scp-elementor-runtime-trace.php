<?php
/**
 * Request-local Elementor document invocation trace.
 *
 * Captures Elementor's native before_get_builder_content / get_builder_content
 * lifecycle. It records nested document execution, but deliberately does not
 * claim a PHP call-site, non-empty HTML, browser visibility, or complete
 * consumer coverage. Browser DOM evidence must be correlated separately.
 */
defined('ABSPATH') || exit;

final class MAD4B_SCP_Elementor_Runtime_Trace {
    public const CONTRACT = 'mad4b.elementor-runtime-document-trace.v1';
    private const MAX_EVENTS = 200;
    private const MAX_DEPTH = 32;
    private static $registered = false;
    private static $request_id = '';
    private static $sequence = 0;
    private static $events = array();
    private static $stack = array();
    private static $overflow = false;
    private static $emitted = false;

    public static function register(): void {
        if (self::$registered || !function_exists('add_action') ||
            !function_exists('did_action') || !did_action('wp') ||
            !function_exists('is_admin') || is_admin() ||
            (function_exists('is_preview') && is_preview()) ||
            (function_exists('is_user_logged_in') && is_user_logged_in()) ||
            (function_exists('wp_doing_ajax') && wp_doing_ajax()) ||
            (function_exists('is_feed') && is_feed()) ||
            (function_exists('is_404') && is_404()) ||
            (defined('REST_REQUEST') && REST_REQUEST) ||
            ($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET' || !empty($_GET) ||
            !class_exists('Elementor\\Plugin', false)) return;
        self::$registered = true;
        self::$request_id = self::new_request_id();
        add_action('elementor/frontend/before_get_builder_content', array(__CLASS__, 'begin_document'), 0, 2);
        add_action('elementor/frontend/get_builder_content', array(__CLASS__, 'end_document'), PHP_INT_MAX, 3);
        add_action('wp_footer', array(__CLASS__, 'emit'), PHP_INT_MAX - 5);
    }

    private static function new_request_id(): string {
        try {
            $nonce = function_exists('wp_generate_uuid4') ? wp_generate_uuid4() : bin2hex(random_bytes(16));
        } catch (Throwable $e) {
            $nonce = uniqid('', true);
        }
        return hash('sha256', (string) get_current_blog_id() . '|' . microtime(true) . '|' . $nonce);
    }

    private static function document_id($document): int {
        if (!is_object($document) || !is_callable(array($document, 'get_id'))) return 0;
        try {
            $id = $document->get_id();
            return (is_int($id) || (is_string($id) && ctype_digit($id))) ? (int) $id : 0;
        } catch (Throwable $e) {
            return 0;
        }
    }

    private static function language(): ?string {
        try {
            $locale = function_exists('get_locale') ? get_locale() : '';
            $active = function_exists('has_filter') &&
                (has_filter('wpml_current_language') !== false || has_filter('wpml_default_language') !== false);
            $language = $active && function_exists('apply_filters')
                ? apply_filters('wpml_current_language', null)
                : str_replace('_', '-', (string) $locale);
            return is_string($language) && preg_match('/^[A-Za-z]{2,8}(?:[-_][A-Za-z0-9]{1,8}){0,5}$/D', $language)
                ? $language : null;
        } catch (Throwable $e) {
            return null;
        }
    }

    private static function route_digest(): ?string {
        $uri = isset($_SERVER['REQUEST_URI']) && is_string($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '';
        $path = function_exists('wp_parse_url') ? wp_parse_url($uri, PHP_URL_PATH) : parse_url($uri, PHP_URL_PATH);
        return is_string($path) && $path !== '' ? hash('sha256', $path) : null;
    }

    public static function begin_document($document, $is_excerpt = false): void {
        $id = self::document_id($document);
        if ($id < 1 || count(self::$events) >= self::MAX_EVENTS || count(self::$stack) >= self::MAX_DEPTH) {
            self::$overflow = true;
            return;
        }
        $parent = self::$stack ? self::$stack[count(self::$stack) - 1] : null;
        $sequence = ++self::$sequence;
        $post_type = function_exists('get_post_type') ? get_post_type($id) : null;
        $template_type = function_exists('get_post_meta') ? get_post_meta($id, '_elementor_template_type', true) : null;
        self::$events[$sequence] = array(
            'sequence' => $sequence, 'document_id' => $id,
            'document_post_type' => is_string($post_type) ? $post_type : null,
            'template_type' => is_string($template_type) && $template_type !== '' ? $template_type : null,
            'parent_sequence' => $parent,
            'parent_document_id' => $parent !== null && isset(self::$events[$parent]) ? self::$events[$parent]['document_id'] : null,
            'depth' => count(self::$stack),
            'invocation_kind' => $parent === null ? 'root_document_render' : 'nested_document_render',
            'excerpt' => (bool) $is_excerpt, 'language' => self::language(),
            'route_sha256' => self::route_digest(), 'started_at' => gmdate('c'),
            'runtime_method' => 'elementor/frontend/before_get_builder_content',
            'completion_hook' => 'elementor/frontend/get_builder_content',
            'state' => 'pending', 'builder_content_pipeline_completed' => false,
            'dom_match' => 'not_observed', 'php_callsite' => 'not_exposed_by_native_hook',
            'authorizing' => false,
        );
        self::$stack[] = $sequence;
    }

    public static function end_document($document, $is_excerpt = false, $with_css = false): void {
        $id = self::document_id($document);
        if ($id < 1) { self::$overflow = true; return; }
        $match = null;
        for ($i = count(self::$stack) - 1; $i >= 0; $i--) {
            $sequence = self::$stack[$i];
            if (isset(self::$events[$sequence]) && self::$events[$sequence]['document_id'] === $id) {
                $match = $i; break;
            }
        }
        if ($match === null) { self::$overflow = true; return; }
        while (count(self::$stack) - 1 > $match) {
            $orphan = array_pop(self::$stack);
            if (isset(self::$events[$orphan])) self::$events[$orphan]['state'] = 'incomplete_unclosed_nested_document';
        }
        $sequence = array_pop(self::$stack);
        self::$events[$sequence]['state'] = 'builder_content_pipeline_completed';
        self::$events[$sequence]['builder_content_pipeline_completed'] = true;
        self::$events[$sequence]['with_css'] = (bool) $with_css;
        self::$events[$sequence]['completed_at'] = gmdate('c');
    }

    public static function snapshot(): array {
        $events = array_values(self::$events);
        $unclosed = array();
        foreach ($events as $event) {
            if (($event['state'] ?? '') === 'pending' ||
                ($event['state'] ?? '') === 'incomplete_unclosed_nested_document') $unclosed[] = $event['sequence'];
        }
        $complete = !self::$overflow && !$unclosed && !self::$stack;
        return array(
            'contract' => self::CONTRACT, 'request_id_sha256' => self::$request_id,
            'route_sha256' => self::route_digest(), 'language' => self::language(),
            'events' => $events, 'event_count' => count($events),
            'unclosed_sequences' => $unclosed, 'stack_depth' => count(self::$stack),
            'overflow' => self::$overflow, 'trace_complete' => $complete,
            'rendered_documents' => array_values(array_unique(array_map(
                static function ($event) { return (int) $event['document_id']; },
                array_filter($events, static function ($event) { return !empty($event['builder_content_pipeline_completed']); })
            ))),
            'php_callsite_verified' => false, 'dom_correlation_verified' => false,
            'coverage_complete' => false, 'absence_proven' => false, 'authorizing' => false,
        );
    }

    public static function emit(): void {
        if (self::$emitted || !self::$registered || !self::$events) return;
        $trace_allowed = (function_exists('current_user_can') && current_user_can('manage_options')) || (!empty($_SERVER['HTTP_X_MAD4B_TRACE']) && $_SERVER['HTTP_X_MAD4B_TRACE'] === '1') || (function_exists('get_option') && get_option('mad4b_perf_public_traces_v1', 'off') === 'on'); if (!$trace_allowed) return;
        self::$emitted = true;
        $flags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
        $json = function_exists('wp_json_encode') ? wp_json_encode(self::snapshot(), $flags) : json_encode(self::snapshot(), $flags);
        if (!is_string($json)) return;
        echo '<script type="application/json" id="mad4b-elementor-runtime-trace">' . $json . '</script>';
    }
}
