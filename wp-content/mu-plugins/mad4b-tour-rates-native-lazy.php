<?php
/**
 * Thin MU loader delegating to canonical plugin file:
 * wp-content/plugins/mad4b-commerce/modules/commerce/mu-compat/mad4b-tour-rates-native-lazy.php
 */
$mad4b_target = defined('WP_PLUGIN_DIR')
    ? WP_PLUGIN_DIR . '/mad4b-commerce/modules/commerce/mu-compat/mad4b-tour-rates-native-lazy.php'
    : dirname(__DIR__) . '/plugins/mad4b-commerce/modules/commerce/mu-compat/mad4b-tour-rates-native-lazy.php';
if (is_readable($mad4b_target)) {
    require_once $mad4b_target;
}
