<?php
/**
 * Plugin Name: Wayfa — WP JS Dependency Order
 * Version: 1.0.0
 * Description: Load WordPress hooks and i18n before Elementor frontend initialization.
 */
defined('ABSPATH') || exit;
add_action('wp_enqueue_scripts', static function () {
    if (!class_exists('MAD4B_Site_Runtime_Context') || !MAD4B_Site_Runtime_Context::matches_option_host('mad4b_js_dep_order_hosts', false)) {
        return;
    }
    wp_enqueue_script('wp-hooks');
    wp_enqueue_script('wp-i18n');
}, 1);
