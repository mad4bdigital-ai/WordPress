<?php
/**
 * Plugin Name: MAD4B Platform
 * Description: Central-only control plane, site services, diagnostics and integrations modules.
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

require_once __DIR__.'/includes/class-mad4b-native-tour-navigation-loader.php';
add_action('plugins_loaded', [MAD4B_Native_Tour_Navigation_Loader_V1::class, 'boot'], 8);

// Optional separately catalogued gallery component.
add_action('plugins_loaded', static function (): void {
    $loader = __DIR__.'/includes/class-mad4b-native-tour-gallery-loader.php';
    if (!is_readable($loader)) return;
    require_once $loader;
    MAD4B_Native_Tour_Gallery_Loader_V1::boot();
}, 30);

add_action('plugins_loaded', static function (): void {
    $loader=__DIR__.'/includes/class-mad4b-native-destination-activity-loader.php';
    if(!is_readable($loader))return;
    require_once $loader;
    MAD4B_Native_Destination_Activity_Loader_V1::boot();
}, 31);

add_action('plugins_loaded',static function():void{
    $loader=__DIR__.'/includes/class-mad4b-native-contact-presentation-loader.php';
    if(!is_readable($loader))return;
    require_once $loader;
    MAD4B_Native_Contact_Presentation_Loader_V1::boot();
},32);

add_action('plugins_loaded',static function():void{
    $loader=__DIR__.'/includes/class-mad4b-native-contact-delivery-loader.php';
    if(!is_readable($loader))return;
    require_once $loader;
    MAD4B_Native_Contact_Delivery_Loader_V1::boot();
},33);

// Public contact details are independent of the operational mail owner.
add_action('plugins_loaded',static function():void{
    $module=__DIR__.'/modules/presentation/contact/public-details.php';
    if(is_readable($module)&&!class_exists('MAD4B_Native_Contact_Details_V1',false))
        require_once $module;
},34);
