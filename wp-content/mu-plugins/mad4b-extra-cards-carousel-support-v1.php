<?php
/**
 * Thin MU loader delegating to canonical plugin file:
 * wp-content/plugins/mad4b-experience/includes/mu-compat/mad4b-extra-cards-carousel-support-v1.php
 */
$mad4b_target = defined('WP_PLUGIN_DIR')
    ? WP_PLUGIN_DIR . '/mad4b-experience/includes/mu-compat/mad4b-extra-cards-carousel-support-v1.php'
    : dirname(__DIR__) . '/plugins/mad4b-experience/includes/mu-compat/mad4b-extra-cards-carousel-support-v1.php';
if (is_readable($mad4b_target)) {
    require_once $mad4b_target;
}
