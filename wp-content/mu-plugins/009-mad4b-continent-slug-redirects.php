<?php
/**
 * Plugin Name: MAD4B Continent Slug 301 Redirects (Compatibility)
 * Description: Thin delegating loader; MAD4B Adaptive Asset Intelligence owns the canonical module.
 * Version: 1.0.0
 */
defined('ABSPATH') || exit;
$mad4b_shim_009_mad4b_continent_slug_redirects = (defined('WP_PLUGIN_DIR') ? WP_PLUGIN_DIR : dirname(__DIR__) . '/plugins')
    . '/mad4b-adaptive-asset-intelligence/includes/mu-compat/009-mad4b-continent-slug-redirects.php';
if (is_readable($mad4b_shim_009_mad4b_continent_slug_redirects)) {
    require_once $mad4b_shim_009_mad4b_continent_slug_redirects;
}
unset($mad4b_shim_009_mad4b_continent_slug_redirects);
