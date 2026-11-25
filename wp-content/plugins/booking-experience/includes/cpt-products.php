<?php
namespace BookingExperience;
if (!defined('ABSPATH')) return;

/**
 * Compatibility with an enrolled CPT-to-WooCommerce product adapter.
 * The third-party integration owns all product and price mapping.
 * This extension only controls form-display and deposit-preview policy.
 */
function booking_experience_cpt_supported($post_type) {
 if (!is_string($post_type) || !post_type_exists($post_type) || !function_exists('cptwooint')) return false;
 $provider = 'TinySolutions\cptwooint\Helpers\Fns';
 return class_exists($provider) && $provider::is_supported($post_type);
}

/** True only when the existing integration itself exposes the native Product Data box. */
function booking_experience_cpt_product_panel($post_type) {
 if (!booking_experience_cpt_supported($post_type)) return false;
 $provider = 'TinySolutions\cptwooint\Helpers\Fns';
 return $provider::is_add_cpt_meta($post_type,'default_price_meta_field');
}

function booking_experience_product_panel_available($post_type) {
 return $post_type==='product' || booking_experience_cpt_product_panel($post_type);
}

// If a linked CPT is not exposing Product Data, its policy is handled by a
// dedicated Extend metabox instead of a tab that a user cannot open.
add_filter('woocommerce_product_data_tabs', static function($tabs) {
 global $post;
 if ($post instanceof \WP_Post && $post->post_type !== 'product'
     && !booking_experience_cpt_product_panel($post->post_type)) {
  unset($tabs['booking_experience']);
 }
 return $tabs;
}, 110);
