<?php
/**
 * Plugin Name: LiteSpeed Local Async CSS Loader
 * Description: Thin delegating loader for Slider CSS Guard safe async CSS deferral.
 */
defined('ABSPATH') || exit;
$target = WP_PLUGIN_DIR . '/slider-css-guard/includes/litespeed-local-async-css.php';
if (is_file($target)) {
    require_once $target;
}
