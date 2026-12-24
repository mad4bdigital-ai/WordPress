<?php
/**
 * Plugin Name: MAD4B Company Global Profit Policy (Compatibility)
 * Description: Compatibility entrypoint; MAD4B Commerce owns the native global profit policy module.
 * Version: 1.0.1
 */
defined('ABSPATH') || exit;
if (class_exists('MAD4B_Company_Global_Profit_V1', false)) {
    return;
}
$mad4b_global_profit_provider = (defined('WP_PLUGIN_DIR') ? WP_PLUGIN_DIR : dirname(__DIR__) . '/plugins')
    . '/mad4b-commerce/modules/commerce/native-package-commercial/mad4b-company-global-profit-v1.php';
if (is_readable($mad4b_global_profit_provider)) {
    require_once $mad4b_global_profit_provider;
}
unset($mad4b_global_profit_provider);
