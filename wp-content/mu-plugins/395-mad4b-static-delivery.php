<?php
/**
 * Thin MU loader delegating to canonical plugin file:
 * wp-content/plugins/mad4b-adaptive-asset-intelligence/includes/mu-compat/395-mad4b-static-delivery.php
 */
$mad4b_target = defined('WP_PLUGIN_DIR')
    ? WP_PLUGIN_DIR . '/mad4b-adaptive-asset-intelligence/includes/mu-compat/395-mad4b-static-delivery.php'
    : dirname(__DIR__) . '/plugins/mad4b-adaptive-asset-intelligence/includes/mu-compat/395-mad4b-static-delivery.php';
if (is_readable($mad4b_target)) {
    require_once $mad4b_target;
}
