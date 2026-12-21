<?php
/**
 * MAD4B Platform — Dynamic Home Sections Visibility
 * Replaces the legacy Wayfa-only 393-wayfa-dynamic-visibility.php MU plugin.
 * Hides watched dynamic homepage template widgets when they render zero real
 * results (JetEngine Listing Grid or JetBlog Smart Listing), and purges
 * LiteSpeed homepage URLs across active WPML languages when posts/tours
 * transition to or from publish.
 */
defined('ABSPATH') || exit;

if (class_exists('MAD4B_Dynamic_Home_Visibility_V1', false)) {
    return;
}

final class MAD4B_Dynamic_Home_Visibility_V1 {
    private const WATCHED_WIDGETS = ['a43662b', 'a28340c', '2df64aa'];

    /** @var array<string,bool> */
    private static array $results = [];

    public static function boot(): void {
        add_filter('elementor/widget/render_content', [self::class, 'filter_render_content'], 90, 3);
        add_filter('elementor/frontend/widget/should_render', [self::class, 'filter_should_render'], 99, 2);
        add_action('transition_post_status', [self::class, 'purge_home_on_status_change'], 20, 3);
    }

    public static function is_editing(): bool {
        try {
            return class_exists('Elementor\\Plugin')
                && isset(\Elementor\Plugin::$instance->editor)
                && \Elementor\Plugin::$instance->editor->is_edit_mode();
        } catch (\Throwable $e) {
            return false;
        }
    }

    public static function is_home_page(): bool {
        if (is_admin()) {
            return false;
        }
        if (is_front_page()) {
            return true;
        }
        $front_id = (int) get_option('page_on_front');
        if ($front_id < 1) {
            return false;
        }
        $queried_id = (int) get_queried_object_id();
        if ($queried_id === $front_id) {
            return true;
        }
        $language = (string) apply_filters('wpml_current_language', null);
        if ($language !== '') {
            $translated_id = (int) apply_filters('wpml_object_id', $front_id, 'page', false, $language);
            return $translated_id > 0 && $queried_id === $translated_id;
        }
        return false;
    }

    /** Inspect actual server-rendered card markup, not taxonomy counts. */
    public static function has_results(string $html): bool {
        if (preg_match('~<[^>]+\\bclass=(["\\x27])[^"\\x27]*\\bjet-listing-grid__item\\b[^"\\x27]*\\1~is', $html)) {
            return true;
        }
        if (preg_match('~<[^>]+\\bclass=(["\\x27])[^"\\x27]*\\belementor-post\\b[^"\\x27]*\\1~is', $html)) {
            return true;
        }
        if (preg_match('~<article\\b[^>]+\\bclass=(["\\x27])[^"\\x27]*\\bpost\\b[^"\\x27]*\\1~is', $html)) {
            return true;
        }
        if (strpos($html, 'jet-smart-listing__post-content') !== false
            || strpos($html, 'jet-smart-listing__post-thumbnail') !== false) {
            return true;
        }
        return false;
    }

    public static function filter_render_content($content, $widget, $args = []) {
        if (!is_object($widget) || !method_exists($widget, 'get_name') || $widget->get_name() !== 'template') {
            return $content;
        }
        $id = $widget->get_id();
        if (!in_array($id, self::WATCHED_WIDGETS, true)) {
            return $content;
        }
        if (!self::is_home_page() || self::is_editing()) {
            return $content;
        }
        $has = self::has_results((string) $content);
        self::$results[$id] = $has;
        return $has ? $content : '';
    }

    public static function filter_should_render($render, $widget) {
        if (!is_object($widget) || !method_exists($widget, 'get_name') || $widget->get_name() !== 'template') {
            return $render;
        }
        $id = $widget->get_id();
        if (!in_array($id, self::WATCHED_WIDGETS, true)) {
            return $render;
        }
        if (!self::is_home_page() || self::is_editing()) {
            return $render;
        }
        if (array_key_exists($id, self::$results)) {
            return $render && self::$results[$id];
        }
        return $render;
    }

    public static function purge_home_on_status_change($to, $from, $post): void {
        if (!$post || $to === $from) {
            return;
        }
        if (!in_array($post->post_type ?? '', ['tours-and-activities', 'post'], true)) {
            return;
        }
        if ($to !== 'publish' && $from !== 'publish') {
            return;
        }
        if (!has_action('litespeed_purge_url')) {
            return;
        }
        $urls = [];
        $base = home_url('/');
        if (is_string($base) && $base !== '') {
            $urls[$base] = true;
        }
        $languages = apply_filters('wpml_active_languages', null, ['skip_missing' => 0]);
        if (is_array($languages)) {
            foreach ($languages as $lang) {
                $url = is_array($lang) ? (string) ($lang['url'] ?? '') : '';
                if ($url !== '') {
                    $urls[$url] = true;
                }
            }
        }
        foreach (array_keys($urls) as $url) {
            do_action('litespeed_purge_url', $url);
        }
    }
}

MAD4B_Dynamic_Home_Visibility_V1::boot();
