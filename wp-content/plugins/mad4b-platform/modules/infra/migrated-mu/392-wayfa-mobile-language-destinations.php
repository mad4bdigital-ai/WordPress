<?php
/**
 * Plugin Name: Wayfa — Accessible Destination Cards
 * Description: Full-area links for the existing JetEngine city cards; native WPML language switching stays untouched.
 * Version: 1.1.0
 */
defined('ABSPATH') || exit;
add_action('wp_enqueue_scripts',static function() {
    if(!class_exists('MAD4B_Site_Runtime_Context',false)||!MAD4B_Site_Runtime_Context::matches_option_host('mad4b_destination_card_links_hosts'))return;
    $lb=__DIR__.'/assets/';$base=is_dir($lb)?$lb:((defined('WPMU_PLUGIN_DIR') ? WPMU_PLUGIN_DIR : WP_CONTENT_DIR . '/mu-plugins').'/assets/');
    $css=$base.'wayfa-destination-card-links.css';
    $js=$base.'wayfa-destination-card-links.js';
    $cu=is_file(__DIR__.'/assets/wayfa-destination-card-links.css')?plugins_url('assets/wayfa-destination-card-links.css',__FILE__):((defined('WPMU_PLUGIN_URL') ? WPMU_PLUGIN_URL : content_url('/mu-plugins')) . '/assets/wayfa-destination-card-links.css');if(is_file($css))wp_enqueue_style('wayfa-destination-card-links',$cu,[],(string)filemtime($css));
    // Mobile menu must initialize before LiteSpeed delayed JS bundle; printed below without optimization.
},80);

