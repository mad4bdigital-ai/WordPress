<?php
/**
 * Plugin Name: LiteSpeed Local Async CSS Loader
 * Description: Thin delegating loader for canonical DFSB mu-compat safe async CSS deferral.
 */
defined('ABSPATH') || exit;
$target = WP_PLUGIN_DIR . '/dynamic-filter-seo-bridge/includes/mu-compat/litespeed-local-async-css.php';
if (is_file($target)) {
    require_once $target;
}
