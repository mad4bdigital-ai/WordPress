<?php
/**
 * Plugin Name: Slider Overflow Guard Loader
 * Description: Thin delegating loader for Slider CSS Guard overflow protection.
 */
defined('ABSPATH') || exit;
$target = WP_PLUGIN_DIR . '/slider-css-guard/includes/slider-overflow-guard.php';
if (is_file($target)) {
    require_once $target;
}
