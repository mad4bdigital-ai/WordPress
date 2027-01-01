<?php
/**
 * Plugin Name: MAD4B Adaptive CSS Rendering Engine (Compatibility)
 * Description: Thin delegating loader; MAD4B Adaptive Asset Intelligence owns the canonical module.
 * Version: 1.0.0
 */
defined('ABSPATH') || exit;
$mad4b_shim_004_mad4b_css_layout_perf = (defined('WP_PLUGIN_DIR') ? WP_PLUGIN_DIR : dirname(__DIR__) . '/plugins')
    . '/mad4b-adaptive-asset-intelligence/includes/mu-compat/004-mad4b-css-layout-perf.php';
if (is_readable($mad4b_shim_004_mad4b_css_layout_perf)) {
    require_once $mad4b_shim_004_mad4b_css_layout_perf;
}
unset($mad4b_shim_004_mad4b_css_layout_perf);
