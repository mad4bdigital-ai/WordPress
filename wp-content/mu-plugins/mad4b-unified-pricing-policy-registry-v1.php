<?php
/**
 * Plugin Name: MAD4B Unified Pricing Policy Registry (Compatibility)
 * Description: Compatibility entrypoint; MAD4B Commerce owns the native module.
 * Version: 1.0.1
 */
defined('ABSPATH') || exit;
if (class_exists('MAD4B_Unified_Pricing_Policy_Registry_V1', false)) {
    return;
}
$mad4b_shim_mad4b_unified_pricing_policy_registry_v1 = (defined('WP_PLUGIN_DIR') ? WP_PLUGIN_DIR : dirname(__DIR__) . '/plugins')
    . '/mad4b-commerce/modules/commerce/native-pricing-admin/mad4b-unified-pricing-policy-registry-v1.php';
if (is_readable($mad4b_shim_mad4b_unified_pricing_policy_registry_v1)) {
    require_once $mad4b_shim_mad4b_unified_pricing_policy_registry_v1;
}
unset($mad4b_shim_mad4b_unified_pricing_policy_registry_v1);
