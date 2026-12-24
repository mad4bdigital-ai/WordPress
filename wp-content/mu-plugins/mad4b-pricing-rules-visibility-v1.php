<?php
/**
 * Plugin Name: MAD4B Pricing Rules Visibility (Compatibility)
 * Description: Compatibility entrypoint; MAD4B Commerce owns the native module.
 * Version: 1.0.1
 */
defined('ABSPATH') || exit;
if (class_exists('MAD4B_Pricing_Rules_Visibility_V1', false)) {
    return;
}
$mad4b_shim_mad4b_pricing_rules_visibility_v1 = (defined('WP_PLUGIN_DIR') ? WP_PLUGIN_DIR : dirname(__DIR__) . '/plugins')
    . '/mad4b-commerce/modules/commerce/native-pricing-admin/mad4b-pricing-rules-visibility-v1.php';
if (is_readable($mad4b_shim_mad4b_pricing_rules_visibility_v1)) {
    require_once $mad4b_shim_mad4b_pricing_rules_visibility_v1;
}
unset($mad4b_shim_mad4b_pricing_rules_visibility_v1);
