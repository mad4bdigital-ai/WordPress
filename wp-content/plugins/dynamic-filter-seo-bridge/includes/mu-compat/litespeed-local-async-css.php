<?php
/**
 * Plugin Name: LiteSpeed Local Async CSS (Compat Loader)
 * Description: Thin compatibility loader delegating to dynamic-filter-seo-bridge/includes/mu-compat/litespeed-local-async-css.php.
 * Version: 1.1.0
 */
defined('ABSPATH') || exit;
$target = (defined('WP_PLUGIN_DIR') ? WP_PLUGIN_DIR : dirname(__DIR__) . '/plugins')
    . '/dynamic-filter-seo-bridge/includes/mu-compat/litespeed-local-async-css.php';
if (is_readable($target)) {
    require_once $target;
}
