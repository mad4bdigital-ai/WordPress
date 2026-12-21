<?php
/**
 * Plugin Name: MAD4B Feature 009 Portable Mobile Archive Filters
 * Description: Scope-limited mobile disclosure of the existing JetSmartFilters archive panel.
 * Version: 1.1.0
 */
defined('ABSPATH') || exit;

add_action('wp_enqueue_scripts', static function (): void {
    // Company-neutral: the archive and its native Elementor widgets own this UI.
    // A missing DFSB SEO profile or an existing Elementor popup link must never
    // disable the full-width mobile filter disclosure on the tours archive.
    if (!is_post_type_archive('tours-and-activities')) { return; }

    $base = WP_CONTENT_DIR . '/mu-plugins/assets/feature009-mobile-filters/';
    $url = content_url('/mu-plugins/assets/feature009-mobile-filters/');
    $css = $base . 'mad4b-feature009-mobile-filters.css';
    $js = $base . 'mad4b-feature009-mobile-filters.js';

    if (!is_readable($css) || !is_readable($js)) {
        $fallback_base = dirname(__DIR__, 3) . '/legacy-mu-tree/assets/feature009-mobile-filters/';
        if (is_readable($fallback_base . 'mad4b-feature009-mobile-filters.css')
            && is_readable($fallback_base . 'mad4b-feature009-mobile-filters.js')
            && function_exists('plugins_url')) {
            $css = $fallback_base . 'mad4b-feature009-mobile-filters.css';
            $js = $fallback_base . 'mad4b-feature009-mobile-filters.js';
            $url = plugins_url('legacy-mu-tree/assets/feature009-mobile-filters/', dirname(__DIR__, 3) . '/mad4b-platform.php');
        }
    }

    if (is_readable($css)) {
        wp_enqueue_style('mad4b-feature009-mobile-archive-filters', $url . basename($css), [], (string)filemtime($css));
    }
    if (is_readable($js)) {
        wp_enqueue_script('mad4b-feature009-mobile-archive-filters', $url . basename($js), [], (string)filemtime($js), ['in_footer'=>true, 'strategy'=>'defer']);
    }
}, 110);
