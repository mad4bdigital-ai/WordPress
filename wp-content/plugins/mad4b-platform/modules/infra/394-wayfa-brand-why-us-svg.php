<?php
/**
 * Plugin Name: Wayfa — Brand Message Icon System
 * Version: 1.0.0
 * Description: Unified Wayfa brand-messaging SVG icons using Elementor Global Accent and Primary tokens.
 */
defined('ABSPATH') || exit;
add_action('wp_enqueue_scripts',static function() {
    if(wp_parse_url(home_url('/'),PHP_URL_HOST)!=='wayfatours.com')return;
    $file=(defined('WPMU_PLUGIN_DIR') ? WPMU_PLUGIN_DIR : WP_CONTENT_DIR . '/mu-plugins').'/assets/wayfa-brand-why-us-svg.css';
    if(is_file($file))wp_enqueue_style(
      'wayfa-brand-why-us-svg',
      ((defined('WPMU_PLUGIN_URL') ? WPMU_PLUGIN_URL : content_url('/mu-plugins')) . '/assets/wayfa-brand-why-us-svg.css'),
      [],
      (string)filemtime($file)
    );
},75);
