<?php
/**
 * Plugin Name: MAD4B Critical Plugin Health Guard V1 (MU Loader)
 * Description: Thin MU loader delegating to mad4b-site-control-plane canonical implementation.
 * Version: 1.1.0
 */
if (!defined('ABSPATH')) {
    return;
}
$mad4b_target = defined('WP_PLUGIN_DIR')
    ? WP_PLUGIN_DIR . '/mad4b-site-control-plane/includes/class-mad4b-critical-plugin-health-guard-v1.php'
    : dirname(__DIR__) . '/plugins/mad4b-site-control-plane/includes/class-mad4b-critical-plugin-health-guard-v1.php';
if (is_readable($mad4b_target)) {
    require_once $mad4b_target;
}
