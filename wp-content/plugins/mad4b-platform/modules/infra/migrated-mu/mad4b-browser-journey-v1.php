<?php
/**
 * Plugin Name: MAD4B Browser Journey Diagnostics (staging)
 * Description: Lightweight staging-only browser journey diagnostics script loader.
 */
defined('ABSPATH') || exit;
add_action('wp_enqueue_scripts', static function() {
    if (wp_get_environment_type() !== 'staging' || is_admin() || wp_doing_ajax()) return;
    $path = __DIR__ . '/assets/mad4b-browser-journey-v1.js';
    if (!is_file($path)) return;
    wp_enqueue_script(
        'mad4b-browser-journey-v1',
        plugins_url('assets/mad4b-browser-journey-v1.js', __FILE__),
        [],
        (string) filemtime($path),
        true
    );
}, 20);
