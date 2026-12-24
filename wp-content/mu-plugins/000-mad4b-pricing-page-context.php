<?php
/**
 * Plugin Name: MAD4B Pricing Page Context (Compatibility)
 * Description: Compatibility entrypoint; MAD4B Commerce owns the native module.
 * Version: 1.0.1
 */
defined('ABSPATH') || exit;
if (class_exists('MAD4B_Pricing_Page_Context_V1', false)) {
    return;
}
$mad4b_shim_000_mad4b_pricing_page_context = (defined('WP_PLUGIN_DIR') ? WP_PLUGIN_DIR : dirname(__DIR__) . '/plugins')
    . '/mad4b-commerce/modules/commerce/native-package-commercial/000-mad4b-pricing-page-context.php';
if (is_readable($mad4b_shim_000_mad4b_pricing_page_context)) {
    require_once $mad4b_shim_000_mad4b_pricing_page_context;
}
unset($mad4b_shim_000_mad4b_pricing_page_context);
