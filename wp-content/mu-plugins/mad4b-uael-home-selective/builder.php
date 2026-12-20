<?php
/**
 * Thin MU loader delegating to canonical plugin file:
 * wp-content/plugins/mad4b-experience/includes/mu-compat/mad4b-uael-home-selective-builder.php
 */
$mad4b_target = defined('WP_PLUGIN_DIR')
    ? WP_PLUGIN_DIR . '/mad4b-experience/includes/mu-compat/mad4b-uael-home-selective-builder.php'
    : dirname(__DIR__, 2) . '/plugins/mad4b-experience/includes/mu-compat/mad4b-uael-home-selective-builder.php';
if (is_readable($mad4b_target)) {
    require_once $mad4b_target;
}
