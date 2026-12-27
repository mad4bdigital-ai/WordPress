<?php
/**
 * Plugin Name: Wayfa — Brand Message Icon System
 * Version: 1.0.0
 * Description: Unified Wayfa brand-messaging SVG icons using Elementor Global Accent and Primary tokens.
 */
defined('ABSPATH') || exit;
add_action('wp_enqueue_scripts',static function() {
    if(!class_exists('MAD4B_Site_Runtime_Context')||!MAD4B_Site_Runtime_Context::matches_option_host('mad4b_brand_why_us_svg_hosts',false))return;
    $file=(defined('WPMU_PLUGIN_DIR') ? WPMU_PLUGIN_DIR : WP_CONTENT_DIR . '/mu-plugins').'/assets/wayfa-brand-why-us-svg.css';
    if(is_file($file))wp_enqueue_style(
      'wayfa-brand-why-us-svg',
      ((defined('WPMU_PLUGIN_URL') ? WPMU_PLUGIN_URL : content_url('/mu-plugins')) . '/assets/wayfa-brand-why-us-svg.css'),
      [],
      (string)filemtime($file)
    );
},75);
