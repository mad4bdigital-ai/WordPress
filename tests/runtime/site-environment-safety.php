<?php
/** Hermetic staging-only operational safeguards, independent of functional site admission. */
if (PHP_SAPI !== 'cli') exit(2);
define('ABSPATH', __DIR__ . '/');
$environment = $argv[1] ?? 'staging';
if (!in_array($environment, array('staging', 'production'), true)) exit(2);
$GLOBALS['mad4b_test_environment'] = $environment;
$GLOBALS['mad4b_test_hooks'] = array();
function wp_get_environment_type() { return $GLOBALS['mad4b_test_environment']; }
function get_option($key, $fallback = null) {
    return in_array($key, array('mad4b_staging_outbound_guard_enabled','mad4b_staging_plugin_lifecycle_enabled'), true) ? '1' : $fallback;
}
function has_filter($hook, $callback) {
    return isset($GLOBALS['mad4b_test_hooks'][$hook][$callback]);
}
function add_filter($hook, $callback, $priority = 10, $args = 1) {
    $GLOBALS['mad4b_test_hooks'][$hook][$callback] = true;
}
require __DIR__ . '/../../wp-content/plugins/mad4b-site-control-plane/includes/mad4b-site-environment-runtime.php';
mad4b_site_environment_register_outbound_guard();
mad4b_site_environment_register_lifecycle();
$staging = ('staging' === $environment);
if ((bool)has_filter('pre_wp_mail','mad4b_site_environment_block_mail') !== $staging) throw new RuntimeException('Outbound mail guard environment mismatch');
if ((bool)has_filter('woocommerce_available_payment_gateways','mad4b_site_environment_block_gateways') !== $staging) throw new RuntimeException('Payments guard environment mismatch');
if ((bool)has_filter('mad4b_scp_plugin_lifecycle_allowlist','mad4b_site_environment_lifecycle_allowlist') !== $staging) throw new RuntimeException('Lifecycle safeguard environment mismatch');
if (defined('MAD4B_MCP_PLUGIN_LIFECYCLE_ENABLED') !== $staging) throw new RuntimeException('Lifecycle constant leaked across environment');
$allowed = mad4b_site_environment_lifecycle_allowlist(array('existing/entry.php'), 'activate', 1);
if (!in_array('existing/entry.php', $allowed, true)) throw new RuntimeException('Caller allowlist overwritten');
if (in_array('fluent-smtp/fluent-smtp.php', $allowed, true) !== $staging) throw new RuntimeException('Staging activation allowlist environment mismatch');
echo "PASS site environment operational safety: {$environment}\n";
