<?php
/** MAD4B per-site environment runtime. Shared by the regular plugin and minimal MU loaders. */
defined('ABSPATH') || exit;
if (!function_exists('mad4b_site_environment_feature_enabled')) {
    function mad4b_site_environment_feature_enabled($option) {
        if (!function_exists('wp_get_environment_type') || 'staging' !== wp_get_environment_type()) return false;
        if (!function_exists('get_option')) return false;
        return '1' === (string) get_option($option, '0');
    }
}
if (!function_exists('mad4b_site_environment_register_outbound_guard')) {
    function mad4b_site_environment_register_outbound_guard() {
        if (!mad4b_site_environment_feature_enabled('mad4b_staging_outbound_guard_enabled')) return;
        if (function_exists('has_filter') && has_filter('pre_wp_mail', 'mad4b_site_environment_block_mail')) return;
        add_filter('pre_wp_mail', 'mad4b_site_environment_block_mail', PHP_INT_MAX);
        add_filter('woocommerce_available_payment_gateways', 'mad4b_site_environment_block_gateways', PHP_INT_MAX);
    }
}
if (!function_exists('mad4b_site_environment_block_mail')) {
    function mad4b_site_environment_block_mail($pre) { return false; }
}
if (!function_exists('mad4b_site_environment_block_gateways')) {
    function mad4b_site_environment_block_gateways($gateways) { return array(); }
}
if (!function_exists('mad4b_site_environment_register_lifecycle')) {
    function mad4b_site_environment_register_lifecycle() {
        if (!mad4b_site_environment_feature_enabled('mad4b_staging_plugin_lifecycle_enabled')) return;
        if (!defined('MAD4B_MCP_PLUGIN_LIFECYCLE_ENABLED')) define('MAD4B_MCP_PLUGIN_LIFECYCLE_ENABLED', true);
        if (!has_filter('mad4b_scp_plugin_lifecycle_allowlist', 'mad4b_site_environment_lifecycle_allowlist')) {
            add_filter('mad4b_scp_plugin_lifecycle_allowlist', 'mad4b_site_environment_lifecycle_allowlist', 20, 3);
        }
    }
}
if (!function_exists('mad4b_site_environment_lifecycle_allowlist')) {
    function mad4b_site_environment_lifecycle_allowlist($allowed, $operation, $user_id) {
        $allowed = is_array($allowed) ? $allowed : array();
        if ('activate' !== $operation || !mad4b_site_environment_feature_enabled('mad4b_staging_plugin_lifecycle_enabled')) return $allowed;
        $candidates = array('fluent-smtp/fluent-smtp.php', 'mad4b-dfsb-native-presentation/mad4b-dfsb-native-presentation.php', 'mad4b-distribution-connectors/mad4b-distribution-connectors.php');
        return array_values(array_unique(array_merge($allowed, $candidates)));
    }
}
