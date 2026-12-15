<?php
/**
 * Plugin Name: MAD4B — FAQ Elementor Brand Kit Skin
 * Description: One shared FAQ skin for JetEngine/Nested and JetElements/Classic accordion, inherited from the site's active Elementor Global Kit.
 * Version: 1.0.0
 */
defined('ABSPATH') || exit;
add_action('wp_enqueue_scripts', static function (): void {
    // This stylesheet uses native Elementor Global Kit tokens, but is safe
    // to enqueue before Elementor initializes because every selector is scoped.
    $asset = function_exists('mad4b_native_asset_v1') ? mad4b_native_asset_v1('mad4b-faq-brand-kit.css') : null;
    if (!$asset) {
        $relative = 'plugins/mad4b-platform/legacy-mu-tree/assets/mad4b-faq-brand-kit.css';
        $file = WP_CONTENT_DIR . '/' . $relative;
        if (!is_file($file) || !is_readable($file)) {
            $relative = 'mu-plugins/assets/mad4b-faq-brand-kit.css';
            $file = WP_CONTENT_DIR . '/' . $relative;
        }
        if (!is_file($file) || !is_readable($file)) return;
        $asset = ['path'=>$file, 'url'=>content_url($relative)];
    }
    $version = hash_file('sha256', $asset['path']);
    if (!is_string($version)) return;
    wp_enqueue_style(
        'mad4b-faq-elementor-brand-kit',
        $asset['url'],
        [],
        $version
    );
}, 120);
