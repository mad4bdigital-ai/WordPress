<?php
/**
 * Plugin Name: MAD4B Wayfatours — Disable Unbounded Speculative Document Prefetch
 * Description: Disables WordPress-generated speculative prefetch rules; preserves ordinary navigation and asset preloads.
 * Version: 1.0.0
 */
defined('ABSPATH') || exit;
// WordPress 6.8+: null is the documented no-speculation contract.
// Sitewide on this tenant: even cached listings can resolve expensive WPML,
// Elementor and JetEngine documents on speculative touch/click.
add_filter('wp_speculation_rules_configuration',static function($configuration) {
    return null;
},PHP_INT_MAX);
