<?php
/**
 * Plugin Name: MAD4B Feature 009 Portable Mobile Archive Filters
 * Description: Scope-limited mobile disclosure of the existing JetSmartFilters archive panel.
 * Version: 1.1.0
 */
defined('ABSPATH') || exit;
add_action('wp_enqueue_scripts', static function (): void {
    // Company-neutral: the archive and its native Elementor widgets own this UI.
    // A missing DFSB SEO profile must never disable the mobile filter disclosure.
    if (!is_post_type_archive('tours-and-activities')) { return; }
    if (function_exists('mad4b_native_asset_v1')) {
        $css = mad4b_native_asset_v1('feature009-mobile-filters/mad4b-feature009-mobile-filters.css');
        $js = mad4b_native_asset_v1('feature009-mobile-filters/mad4b-feature009-mobile-filters.js');
        // CSS and JS are one disclosure contract; never load only one half or a mixed source pair.
        if (!$css || !$js || dirname($css['path']) !== dirname($js['path'])) { return; }
        $css_version = hash_file('sha256', $css['path']);
        $js_version = hash_file('sha256', $js['path']);
        if (!is_string($css_version) || !is_string($js_version)) { return; }
        wp_enqueue_style('mad4b-feature009-mobile-archive-filters', $css['url'], [], $css_version);
        wp_enqueue_script('mad4b-feature009-mobile-archive-filters', $js['url'], [], $js_version, ['in_footer'=>true,'strategy'=>'defer']);
        return;
    }
    $base = WP_CONTENT_DIR . '/mu-plugins/assets/feature009-mobile-filters/';
    $url = content_url('/mu-plugins/assets/feature009-mobile-filters/');
    $css_path = $base . 'mad4b-feature009-mobile-filters.css';
    $js_path = $base . 'mad4b-feature009-mobile-filters.js';
    if (is_readable($css_path) && is_readable($js_path)) {
        wp_enqueue_style('mad4b-feature009-mobile-archive-filters', $url . basename($css_path), [], (string)filemtime($css_path));
        wp_enqueue_script('mad4b-feature009-mobile-archive-filters', $url . basename($js_path), [], (string)filemtime($js_path), ['in_footer'=>true,'strategy'=>'defer']);
    }
}, 110);
