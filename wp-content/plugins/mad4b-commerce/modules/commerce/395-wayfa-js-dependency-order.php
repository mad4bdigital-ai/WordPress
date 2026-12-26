<?php
/**
 * Plugin Name: Wayfa — WP JS Dependency Order
 * Version: 1.0.0
 * Description: Load WordPress hooks and i18n before Elementor frontend initialization.
 */
defined('ABSPATH') || exit;
add_action('wp_enqueue_scripts', static function () {
    if (wp_parse_url(home_url('/'), PHP_URL_HOST) !== 'wayfatours.com') {
        return;
    }
    wp_enqueue_script('wp-hooks');
    wp_enqueue_script('wp-i18n');
}, 1);
