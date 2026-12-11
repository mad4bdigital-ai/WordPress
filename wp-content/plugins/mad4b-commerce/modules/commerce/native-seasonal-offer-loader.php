<?php
/** Load the original offer providers in their native dependency order. */
defined('ABSPATH') || exit;

function mad4b_commerce_load_native_seasonal_offer_group(): void {
    if (!defined('MAD4B_COMMERCE_RUNTIME_ENABLED') || !MAD4B_COMMERCE_RUNTIME_ENABLED) return;
    if (!function_exists('global_offer_resolved') || !shortcode_exists('global_offer_top_bar')) return;
    if (!function_exists('shared_global_offers_admin_screen')) {
        require_once __DIR__.'/102-global-offers-woocommerce-admin.php';
    }
    if (!function_exists('shared_offer_seasonal_master_shortcode') && !shortcode_exists('global_offer_master_top_bar')) {
        require_once __DIR__.'/105-global-offer-seasonal-master.php';
    }
    if (!function_exists('shared_offer_seasonal_selection') || !function_exists('shared_offer_seasonal_rules') || !shortcode_exists('global_offer_master_top_bar')) return;
    if (!function_exists('shared_offer_mad4b_context')) {
        require_once __DIR__.'/106-seasonal-mad4b-context-bridge.php';
    }
    if (!function_exists('shared_seasonal_announcement_shortcode') && !shortcode_exists('shared_season_announcement')) {
        require_once __DIR__.'/109-seasonal-topbar-content.php';
    }
}
