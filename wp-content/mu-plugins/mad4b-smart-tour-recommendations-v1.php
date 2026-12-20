<?php
/**
 * Plugin Name: MAD4B Smart Tour Recommendations V1 (MU Loader)
 * Description: Thin MU loader delegating to mad4b-experience canonical implementation.
 * Version: 1.1.0
 */
if (!defined('ABSPATH')) {
    return;
}
$mad4b_target = defined('WP_PLUGIN_DIR')
    ? WP_PLUGIN_DIR . '/mad4b-experience/includes/class-mad4b-smart-tour-recommendations-v1.php'
    : dirname(__DIR__) . '/plugins/mad4b-experience/includes/class-mad4b-smart-tour-recommendations-v1.php';
if (is_readable($mad4b_target)) {
    require_once $mad4b_target;
}
