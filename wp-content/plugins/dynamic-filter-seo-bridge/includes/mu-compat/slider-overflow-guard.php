<?php
/**
 * Plugin Name: Slider Overflow Guard (Compat Loader)
 * Description: Thin compatibility loader delegating to dynamic-filter-seo-bridge/includes/mu-compat/slider-overflow-guard.php.
 * Version: 1.1.0
 */
defined('ABSPATH') || exit;
$target = (defined('WP_PLUGIN_DIR') ? WP_PLUGIN_DIR : dirname(__DIR__) . '/plugins')
    . '/dynamic-filter-seo-bridge/includes/mu-compat/slider-overflow-guard.php';
if (is_readable($target)) {
    require_once $target;
}
