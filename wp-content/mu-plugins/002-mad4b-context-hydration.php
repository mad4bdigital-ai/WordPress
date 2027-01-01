<?php
/**
 * Plugin Name: MAD4B Context Shell & Hydration (Compatibility)
 * Description: Thin delegating loader; MAD4B Adaptive Asset Intelligence owns the canonical module.
 * Version: 1.0.0
 */
defined('ABSPATH') || exit;
$mad4b_shim_002_mad4b_context_hydration = (defined('WP_PLUGIN_DIR') ? WP_PLUGIN_DIR : dirname(__DIR__) . '/plugins')
    . '/mad4b-adaptive-asset-intelligence/includes/mu-compat/002-mad4b-context-hydration.php';
if (is_readable($mad4b_shim_002_mad4b_context_hydration)) {
    require_once $mad4b_shim_002_mad4b_context_hydration;
}
unset($mad4b_shim_002_mad4b_context_hydration);
