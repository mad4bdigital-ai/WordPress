<?php
/** Read-only WP-CLI regression: booking compatibility shim admin registration. */
if (!defined('ABSPATH') || !class_exists('MAD4B_Booking_Fulfillment_Policy_V1')) {
    throw new RuntimeException('BOOKING_POLICY_CLASS_MISSING');
}
$class = 'MAD4B_Booking_Fulfillment_Policy_V1';
$before = has_action('admin_init', [$class, 'redirect_legacy_page']);
if ($before !== false) {
    throw new RuntimeException('UNEXPECTED_CLI_ADMIN_HOOK');
}
$GLOBALS['current_screen'] = WP_Screen::get('dashboard');
$class::boot();
$after = has_action('admin_init', [$class, 'redirect_legacy_page']);
if ($after !== 2) {
    throw new RuntimeException('ADMIN_HOOK_PRIORITY_MISMATCH');
}
$invalid = $class::resolve(0);
if (!is_wp_error($invalid) || $invalid->get_error_code() !== 'fulfillment_tour_invalid') {
    throw new RuntimeException('INVALID_TOUR_GUARD_FAILED');
}
echo "BOOKING_POLICY_ADMIN_CONDITIONAL_PASS\n";
