<?php
/**
 * Plugin Name: MAD4B Platform
 * Description: Shared platform services and tenant presentation components; central administration remains separately scoped.
 * Version: 0.2.6
 * Requires PHP: 8.0
 */
defined('ABSPATH')||exit;
// Runtime modules are loaded early from the one MU bootstrap, in original
// order, to preserve authority and inter-module dependencies. This plugin
// supplies the inventory/Settings surface and the native presentation owners below.
final class MAD4B_Platform_Modules_V1 {
 public const VERSION='0.2.6';
 public static function installed():bool {return true;}
}

// Read-only operational inventory, no write or module-disable endpoints.
require_once __DIR__ . '/includes/class-mad4b-module-registry-admin.php';

// Transitional native owner of the original local lifecycle protection.
// Existing MU deployments retain the early owner and its original order.
add_action('plugins_loaded', static function (): void {
    if (class_exists('MAD4B_Lifecycle_Access', false) || did_action('init')) return;
    if (!class_exists('MAD4B_Commerce_Modules_V1', false)
        || !class_exists('MAD4B_Company_Runtime_Capability_Contract_V1', false)
        || MAD4B_Company_Runtime_Capability_Contract_V1::runtime_mode() !== 'commerce') return;
    if (class_exists('MAD4B_MU_File_Resolver_V1', false)) return;
    $file = __DIR__.'/modules/authority/003-mad4b-lifecycle-access.php';
    if (is_file($file) && is_readable($file)) require_once $file;
}, 6);

require_once __DIR__.'/includes/class-mad4b-native-presentation-loader.php';
add_action('plugins_loaded', [MAD4B_Native_Presentation_Loader_V1::class, 'boot'], 8);
add_action('plugins_loaded', [MAD4B_Native_Presentation_Loader_V1::class, 'boot_shared_providers'], 8);
// The original Commerce selection view owner is not a checkout grant.
add_action('plugins_loaded', static function (): void {
    if (!class_exists('MAD4B_Commerce_Modules_V1', false)
        || !class_exists('MAD4B_Company_Runtime_Capability_Contract_V1', false)
        || MAD4B_Company_Runtime_Capability_Contract_V1::runtime_mode() !== 'commerce'
        || class_exists('MAD4B_MU_File_Resolver_V1', false)
        || did_action('wp_enqueue_scripts')) return;
    $file = __DIR__.'/modules/compat/local-presentation-selection-registry-v1.php';
    if (is_readable($file)) require_once $file;
}, 8);

// Load the original WPML reconciliation owner before its plugins_loaded boot.
// Retain a pre-existing MU owner; discovery is independent of write opt-in.
add_action('plugins_loaded', static function (): void {
    if (!defined('ICL_SITEPRESS_VERSION') || class_exists('MAD4B_WPML_Design_Reconciliation_V1', false)
        || did_action('init')) return;
    $file=__DIR__.'/modules/presentation/349-mad4b-wpml-design-reconciliation.php';
    if (is_readable($file)) require_once $file;
}, 60);
