<?php
/**
 * Plugin Name: MAD4B Policy Native Rate Selection (Compatibility)
 * Description: Compatibility entrypoint; MAD4B Commerce owns native Rate selection.
 * Version: 2.2.0
 */
defined('ABSPATH') || exit;
$mad4b_selector_provider = (defined('WP_PLUGIN_DIR') ? WP_PLUGIN_DIR : dirname(__DIR__).'/plugins')
    . '/mad4b-commerce/modules/commerce/native-package-commercial/mad4b-company-pricing-native-selection-v2.php';
if (is_readable($mad4b_selector_provider)) {
    require_once $mad4b_selector_provider;
} else {
    do_action('mad4b/policy_rate_selection/gap','mad4b_rate_native_provider_unavailable',[]);
}
unset($mad4b_selector_provider);
