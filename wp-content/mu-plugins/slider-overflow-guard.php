<?php
/**
 * Plugin Name: Slider Overflow Guard Loader
 * Description: Thin delegating loader for canonical DFSB mu-compat slider overflow guard.
 */
defined('ABSPATH') || exit;
$target = WP_PLUGIN_DIR . '/dynamic-filter-seo-bridge/includes/mu-compat/slider-overflow-guard.php';
if (is_file($target)) {
    require_once $target;
}
