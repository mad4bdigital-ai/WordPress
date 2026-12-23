<?php
/**
 * Contract test for the 3-package split of legacy mu-plugins 489 + 490:
 * - mad4b-platform: MAD4B_Service_Fulfillment_Authority_V1
 * - mad4b-commerce: MAD4B_Booking_Fulfillment_Policy_V1 + MAD4B_Unified_Booking_Fulfillment_V2
 * - booking-experience: BookingExperience\Fulfillment_Override_Admin
 */
if (!defined('ABSPATH')) {
    define('ABSPATH', __DIR__ . '/');
}
if (!class_exists('WP_Error')) {
    class WP_Error {
        public string $code;
        public function __construct(string $code = '') { $this->code = $code; }
        public function get_error_code(): string { return $this->code; }
    }
}
if (!function_exists('is_wp_error')) {
    function is_wp_error($thing): bool { return $thing instanceof WP_Error; }
}
if (!function_exists('add_filter')) {
    function add_filter($hook, $cb, $prio = 10, $args = 1): bool { return true; }
}
if (!function_exists('add_action')) {
    function add_action($hook, $cb, $prio = 10, $args = 1): bool { return true; }
}
if (!function_exists('is_admin')) {
    function is_admin(): bool { return true; }
}
if (!function_exists('get_option')) {
    function get_option($key, $default = null) { return $default; }
}
if (!function_exists('service_channel_mode')) {
    function service_channel_mode($family): string {
        return $family === 'tours' ? 'standalone_and_tour' : 'tour_only';
    }
}

$plugins = dirname(__DIR__, 2);
require_once $plugins . '/mad4b-platform/modules/services/service-fulfillment-authority-v1.php';
require_once $plugins . '/mad4b-commerce/modules/commerce/booking-fulfillment-policy-v1.php';
require_once $plugins . '/booking-experience/includes/fulfillment-override-admin.php';

$checks = [
    'service_activation_fields_count' => count(MAD4B_Service_Fulfillment_Authority_V1::fields([], (object)['slug' => 'service-activation'])) === 4,
    'tours_channel_delegated' => MAD4B_Unified_Booking_Fulfillment_V2::service_mode('tours') === 'standalone_and_tour',
    'properties_default_inherit' => MAD4B_Unified_Booking_Fulfillment_V2::configured('properties') === 'inherit',
    'global_mode_default_inquiry' => MAD4B_Booking_Fulfillment_Policy_V1::global_mode() === 'inquiry_only',
    'metabox_legacy_guard_false' => BookingExperience\Fulfillment_Override_Admin::legacy_mu_owns_metabox() === false,
];
foreach ($checks as $name => $ok) {
    if (!$ok) {
        fwrite(STDERR, "FAIL fulfillment-policy-split: {$name}\n");
        exit(1);
    }
}
echo "PASS fulfillment-policy-split: " . count($checks) . " checks\n";
