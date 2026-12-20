<?php
/**
 * Thin MU loader delegating to canonical plugin file:
 * wp-content/plugins/mad4b-experience/includes/mu-compat/394-mad4b-uael-home-selective.php
 */
$mad4b_target = defined('WP_PLUGIN_DIR')
    ? WP_PLUGIN_DIR . '/mad4b-experience/includes/mu-compat/394-mad4b-uael-home-selective.php'
    : dirname(__DIR__) . '/plugins/mad4b-experience/includes/mu-compat/394-mad4b-uael-home-selective.php';
if (is_readable($mad4b_target)) {
    require_once $mad4b_target;
}
