<?php
/**
 * Thin MU loader delegating to canonical plugin file:
 * wp-content/plugins/mad4b-platform/includes/consent/mad4b-consent-settings.php
 */
$mad4b_target = defined('WP_PLUGIN_DIR')
    ? WP_PLUGIN_DIR . '/mad4b-platform/includes/consent/mad4b-consent-settings.php'
    : dirname(__DIR__) . '/plugins/mad4b-platform/includes/consent/mad4b-consent-settings.php';
if (is_readable($mad4b_target)) {
    require_once $mad4b_target;
}
