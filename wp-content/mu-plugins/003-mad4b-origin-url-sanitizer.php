<?php
/**
 * Plugin Name: MAD4B Origin URL Sanitizer & Leak Detector (Compatibility)
 * Description: Thin delegating loader; MAD4B Adaptive Asset Intelligence owns the canonical module.
 * Version: 1.0.0
 */
defined('ABSPATH') || exit;
$mad4b_shim_003_mad4b_origin_url_sanitizer = (defined('WP_PLUGIN_DIR') ? WP_PLUGIN_DIR : dirname(__DIR__) . '/plugins')
    . '/mad4b-adaptive-asset-intelligence/includes/mu-compat/003-mad4b-origin-url-sanitizer.php';
if (is_readable($mad4b_shim_003_mad4b_origin_url_sanitizer)) {
    require_once $mad4b_shim_003_mad4b_origin_url_sanitizer;
}
unset($mad4b_shim_003_mad4b_origin_url_sanitizer);
