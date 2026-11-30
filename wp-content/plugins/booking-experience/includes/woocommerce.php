<?php
namespace BookingExperience;
if (!defined('ABSPATH')) return;

// Standard WooCommerce Settings tab, no changes to payments or checkout.
add_filter('woocommerce_settings_tabs_array', static function ($tabs) {
 if (is_array($tabs)) $tabs['booking_experience'] = 'Booking Experience';
 return $tabs;
}, 62);
add_action('woocommerce_settings_tabs_booking_experience', static function () {
 if (!current_user_can('manage_woocommerce')) return;
 $stored = get_option('booking_experience_global_policy', []);
 $policy = array_replace(booking_experience_global_defaults(), is_array($stored) ? $stored : []);
 echo '<h2>Extend · Booking Experience</h2>';
 echo '<p>Configure inquiry/booking forms and advance-payment previews. This does not collect payments.</p>';
 booking_experience_admin_fields($policy, true);
 booking_experience_render_type_settings();
});
add_action('woocommerce_update_options_booking_experience', static function () {
 if (!current_user_can('manage_woocommerce')) return;
 $raw = $_POST['booking_experience_global'] ?? [];
 if (!is_array($raw)) return;
 $data = [];
 foreach (array_keys(booking_experience_policy_fields()) as $key)
  if (isset($raw[$key]) && is_string($raw[$key])) $data[$key] = sanitize_text_field(wp_unslash($raw[$key]));
 $checked = booking_experience_policy_validate($data, false);
 if (is_wp_error($checked)) {
  if (class_exists('\WC_Admin_Settings')) \WC_Admin_Settings::add_error('Booking Experience policy not saved: invalid selection.');
  return;
 }
 $types=booking_experience_save_type_request();
 if(is_wp_error($types)) {
  if(class_exists('\\WC_Admin_Settings')) \WC_Admin_Settings::add_error('Invalid product content types. Settings were not saved.');
  return;
 }
 update_option('booking_experience_global_policy', $checked, false);
});

// Native WooCommerce Product Data tab named Extend · Booking.
add_filter('woocommerce_product_data_tabs', static function ($tabs) {
 if (is_array($tabs)) $tabs['booking_experience'] = [
  'label' => 'Extend · Booking',
  'target' => 'booking_experience_product_data',
  'priority' => 75,
  'class' => [],
 ];
 return $tabs;
}, 70);
add_action('woocommerce_product_data_panels', static function () {
 if (!current_user_can('edit_products')) return;
 global $post;
 if (!($post instanceof \WP_Post) || !booking_experience_product_panel_available($post->post_type)) return;
 $current = booking_experience_policy_on($post->ID);
 echo '<div id="booking_experience_product_data" class="panel woocommerce_options_panel hidden"><div class="options_group" style="padding:14px 16px">';
 echo '<p><strong>Extend · Booking Experience</strong></p><p>Override forms and deposit policy for this product, without activating checkout payments.</p>';
 wp_nonce_field('booking_experience_product_'.$post->ID, 'booking_experience_product_nonce');
 if (!is_wp_error($current)) booking_experience_admin_fields($current);
 else echo '<p>Existing policy is invalid.</p>';
 market_rule_editor_link($post->ID);
 echo '</div></div>';
});
add_action('woocommerce_admin_process_product_object', static function ($product) {
 if (!($product instanceof \WC_Product)) return;
 $id = (int)$product->get_id();
 if (!$id || !current_user_can('edit_post', $id) || !booking_experience_product_panel_available(get_post_type($id))) return;
 $nonce = $_POST['booking_experience_product_nonce'] ?? '';
 if (!is_string($nonce) || !wp_verify_nonce(sanitize_text_field(wp_unslash($nonce)), 'booking_experience_product_'.$id)) return;
 $raw = $_POST['booking_experience_policy'] ?? [];
 if (!is_array($raw)) return;
 $data = [];
 foreach (array_keys(booking_experience_policy_fields()) as $key)
  if (isset($raw[$key]) && is_string($raw[$key])) $data[$key] = sanitize_text_field(wp_unslash($raw[$key]));
 $checked = booking_experience_policy_validate($data, true);
 if (is_wp_error($checked)) return;
 if ($checked) update_post_meta($id, '_booking_experience_policy', $checked);
 else delete_post_meta($id, '_booking_experience_policy');
}, 20);
