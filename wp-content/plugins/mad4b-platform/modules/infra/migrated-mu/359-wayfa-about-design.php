<?php
/**
 * Plugin Name: Wayfa About — Brand Editorial Layout
 * Description: Scoped EN/ES About Us styling inspired by editorial hierarchy, using Wayfa's own brand kit and artwork. No footer modifications.
 * Version: 2.0.0
 */
defined('ABSPATH') || exit;
add_filter('body_class', static function(array $classes): array {
    if(is_page([68813,69013]))$classes[]='wayfa-about-page';
    return $classes;
},20);
add_action('wp_enqueue_scripts',static function():void {
    if(!is_page([68813,69013]))return;
    $path=is_file(__DIR__.'/assets/wayfa-about-v2.css')?__DIR__.'/assets/wayfa-about-v2.css':((defined('WPMU_PLUGIN_DIR') ? WPMU_PLUGIN_DIR : WP_CONTENT_DIR . '/mu-plugins').'/assets/wayfa-about-v2.css');
    wp_enqueue_style('wayfa-about-v2',plugins_url('assets/wayfa-about-v2.css', __FILE__),[],is_file($path)?(string)filemtime($path):'2.0.0');
},90);
