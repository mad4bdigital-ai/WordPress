<?php
/**
 * Plugin Name: MAD4B Adaptive Performance Profile & Self-Telemetry (Compatibility)
 * Description: Thin delegating loader; MAD4B Adaptive Asset Intelligence owns the canonical module.
 * Version: 1.0.0
 */
defined('ABSPATH') || exit;
$mad4b_shim_001_mad4b_adaptive_perf_tuner = (defined('WP_PLUGIN_DIR') ? WP_PLUGIN_DIR : dirname(__DIR__) . '/plugins')
    . '/mad4b-adaptive-asset-intelligence/includes/mu-compat/001-mad4b-adaptive-perf-tuner.php';
if (is_readable($mad4b_shim_001_mad4b_adaptive_perf_tuner)) {
    require_once $mad4b_shim_001_mad4b_adaptive_perf_tuner;
}
unset($mad4b_shim_001_mad4b_adaptive_perf_tuner);
