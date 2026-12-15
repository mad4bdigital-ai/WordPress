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
    // Platform owns market identity. Load its existing read-only consumer before
    // seasonal content and targeting; never create another registry or grant.
    $market_owner = dirname(__DIR__, 3).'/mad4b-platform/modules/operations/107-mad4b-seasonal-market-registry.php';
    if (!function_exists('shared_offer_market_registry')
        && !function_exists('shared_offer_market_site_uuid')
        && !function_exists('shared_offer_verified_market')
        && !function_exists('shared_offer_current_visible_language')
        && is_readable($market_owner)) {
        require_once $market_owner;
    }
    if (!function_exists('shared_seasonal_announcement_shortcode') && !shortcode_exists('shared_season_announcement')) {
        require_once __DIR__.'/109-seasonal-topbar-content.php';
    }
    // The original targeting module registers the late taxonomy bindings and
    // eligibility filters. Preserve an existing owner and the Commerce gate.
    if (function_exists('shared_offer_current_visible_language')
        && !function_exists('shared_woo_approved_market_options')
        && !function_exists('shared_woo_market_rule_match')
        && !function_exists('shared_woo_campaign_season_eligible')
        && !function_exists('shared_woo_campaign_market_eligible')) {
        require_once __DIR__.'/111-woo-offer-shared-targeting.php';
    }
}


/** Preserve registered legacy owners and restore only complete missing providers. */
function mad4b_commerce_load_native_offer_shortcode_components(): void {
    if (!defined('MAD4B_COMMERCE_RUNTIME_ENABLED') || !MAD4B_COMMERCE_RUNTIME_ENABLED) return;
    if (defined('MAD4B_PRESENTATION_RUNTIME_ENABLED') && MAD4B_PRESENTATION_RUNTIME_ENABLED) return;
    if (did_action('init') || did_action('rest_api_init')) return;
    if (function_exists('global_offer_resolved')
        && function_exists('shared_global_offer_product_badge')
        && shortcode_exists('global_offer_product_badge')
        && !function_exists('shared_global_offer_template_id')
        && !function_exists('shared_global_offer_template_component')
        && !shortcode_exists('global_offer_template')) {
        $owner = WP_PLUGIN_DIR.'/mad4b-platform/modules/operations/104-global-offer-template-registry.php';
        if (is_readable($owner)) require_once $owner;
    }
    if (function_exists('shared_offer_seasonal_selection')
        && function_exists('shared_offer_seasonal_rules')
        && function_exists('shared_offer_seasonal_visible')
        && function_exists('shared_offer_valid_date')
        && function_exists('shared_offer_current_visible_language')
        && !function_exists('shared_seasonal_dynamic_copy')
        && !function_exists('shared_seasonal_dynamic_topbar_shortcode')
        && !shortcode_exists('shared_season_dynamic_bar')) {
        require_once __DIR__.'/110-seasonal-dynamic-topbar.php';
    }
}
