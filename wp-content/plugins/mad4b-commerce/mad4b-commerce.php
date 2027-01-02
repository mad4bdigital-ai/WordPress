<?php
/**
 * Plugin Name: MAD4B Commerce
 * Description: Pricing, travel booking and WooCommerce modules; internal staged loading.
 * Version: 0.1.110
 * Requires PHP: 8.0
 */
defined('ABSPATH')||exit;

require_once __DIR__.'/modules/presentation/vessel-preferences.php';
/* MAD4B_EARLY_NATIVE_OWNERSHIP_BOOT */
if (is_readable(__DIR__ . '/includes/class-mad4b-native-migrated-mu-loader.php')) {
    require_once __DIR__ . '/includes/class-mad4b-native-migrated-mu-loader.php';
}
if (is_readable(__DIR__ . '/includes/class-mad4b-explicit-shim-registry.php')) {
    require_once __DIR__ . '/includes/class-mad4b-explicit-shim-registry.php';
}


// Read-only company capability inventory; never a booking/payment grant.
if (is_readable(__DIR__ . '/modules/presentation/company-runtime-capability-contract-v1.php')) { require_once __DIR__ . '/modules/presentation/company-runtime-capability-contract-v1.php'; }
// Commercial qualification and decisions are owned by MAD4B Commerce.
add_action('plugins_loaded', static function (): void {
    if (MAD4B_Company_Runtime_Capability_Contract_V1::runtime_mode() !== 'commerce') return;
    foreach (['company-source-semantic-map-v1.php','company-commercial-automation-v1.php','company-commercial-admin-rest-v1.php','company-commercial-ability-v1.php'] as $file) {
        require_once __DIR__.'/modules/compat/'.$file;
    }
}, 10);

// Native plugin lane: preserve the original early MU owner if present.
// All regular plugins are available at plugins_loaded, before the later
// presentation and pricing fallback callbacks. No mode is selected here.
add_action('plugins_loaded', static function (): void {
    if (MAD4B_Company_Runtime_Capability_Contract_V1::runtime_mode() !== 'commerce') return;
    if (class_exists('MAD4B_MU_File_Resolver_V1', false)) return;
    if (did_action('init') || did_action('rest_api_init')) return;
    if (is_readable(__DIR__ . '/modules/compat/shared-product-core-loader.php')) { require_once __DIR__ . '/modules/compat/shared-product-core-loader.php'; }
    if (!function_exists('shared_product_verified_presentation_tour_id') && is_readable(__DIR__.'/modules/commerce/096-verified-tour-render-context.php')) {
        if (is_readable(__DIR__ . '/modules/commerce/096-verified-tour-render-context.php')) { require_once __DIR__ . '/modules/commerce/096-verified-tour-render-context.php'; }
    }
    // Restore the complete original offer owner only when no legacy symbols exist.
    if (!function_exists('global_offer_integrated_types')
        && !function_exists('global_offer_excluded')
        && !function_exists('global_offer_product_eligible')) {
        if (is_readable(__DIR__ . '/modules/commerce/099-global-offer-product-eligibility.php')) { require_once __DIR__ . '/modules/commerce/099-global-offer-product-eligibility.php'; }
    }
    if (is_readable(__DIR__.'/modules/commerce/100-global-offers-lab.php')) { require_once __DIR__.'/modules/commerce/100-global-offers-lab.php'; }
    if (function_exists('global_offer_resolved')
        && function_exists('global_offer_product_eligible')
        && !function_exists('shared_global_offer_product_badge')
        && !shortcode_exists('global_offer_product_badge')) {
        if (is_readable(__DIR__ . '/modules/commerce/103-global-offer-product-badge.php')) { require_once __DIR__ . '/modules/commerce/103-global-offer-product-badge.php'; }
    }
    // Restore the original seasonal offer group after the native offer owner.
    if (is_readable(__DIR__ . '/modules/commerce/native-seasonal-offer-loader.php')) { require_once __DIR__ . '/modules/commerce/native-seasonal-offer-loader.php'; }
    mad4b_commerce_load_native_seasonal_offer_group();
}, 7);

// Recover missing shortcode owners even when a partial legacy MU router exists.
if (is_readable(__DIR__ . '/modules/commerce/native-seasonal-offer-loader.php')) { require_once __DIR__ . '/modules/commerce/native-seasonal-offer-loader.php'; }
if (function_exists('mad4b_commerce_load_native_offer_shortcode_components')) { add_action('plugins_loaded', 'mad4b_commerce_load_native_offer_shortcode_components', 8); }
if (class_exists('MAD4B_Company_Runtime_Capability_Contract_V1', false)) { add_action('plugins_loaded', [MAD4B_Company_Runtime_Capability_Contract_V1::class, 'load_adaptive_policy_projection'], 9); }
// Request-local presentation owner, without requiring the legacy MU bootstrap.
if (class_exists('MAD4B_Company_Runtime_Capability_Contract_V1', false)) { add_action('plugins_loaded', [MAD4B_Company_Runtime_Capability_Contract_V1::class, 'load_tour_css_stability'], 15); }
if (is_readable(__DIR__ . '/modules/presentation/company-booking-v2-readonly-bootstrap-v1.php')) { require_once __DIR__ . '/modules/presentation/company-booking-v2-readonly-bootstrap-v1.php'; }
// Shared read-only price card recovery for both Commerce and Presentation.
if (is_readable(__DIR__ . '/modules/presentation/shared-tour-card-price-recovery-v1.php')) { require_once __DIR__ . '/modules/presentation/shared-tour-card-price-recovery-v1.php'; }
// The original MU bootstrap and native plugin lane share one phase loader.
// Both preserve existing runtime mode and inter-module dependencies.
// Source must not rely on the central MU Router for tenant UI parity.
// The following first-party adapter only restores original *read-only*
// native Rate price tags and Rate selection controls on Presentation-only
// companies. It cannot provide payment or a second booking implementation.
if (is_readable(__DIR__ . '/modules/presentation/native-rate-runtime-owner-v1.php')) { require_once __DIR__ . '/modules/presentation/native-rate-runtime-owner-v1.php'; }
if (is_readable(__DIR__ . '/modules/presentation/mad4b-unit-quickview-elementor-v1.php')) { require_once __DIR__ . '/modules/presentation/mad4b-unit-quickview-elementor-v1.php'; }
if (is_readable(__DIR__ . '/modules/presentation/native-package-context-v1.php')) { require_once __DIR__ . '/modules/presentation/native-package-context-v1.php'; }
// Rate locale policy is independent of the optional Ordered MU Router.
if (is_readable(__DIR__ . '/modules/presentation/native-rate-language-loader-v1.php')) { require_once __DIR__ . '/modules/presentation/native-rate-language-loader-v1.php'; }
if (class_exists('MAD4B_Native_Rate_Language_Loader_V1', false)) { add_action('plugins_loaded', [MAD4B_Native_Rate_Language_Loader_V1::class, 'boot'],8); }
// Native owner for shared last-minute policy; keep the original MU source
// and its priority while allowing the compatibility loader to be retired.
add_action('plugins_loaded', static function (): void {
    $presentation = defined('MAD4B_PRESENTATION_RUNTIME_ENABLED') && MAD4B_PRESENTATION_RUNTIME_ENABLED === true;
    $commerce = defined('MAD4B_COMMERCE_RUNTIME_ENABLED') && MAD4B_COMMERCE_RUNTIME_ENABLED === true;
    if (!$presentation && !$commerce) return;
    $root = WPMU_PLUGIN_DIR . '/shared-product-core/pricing/';
    foreach ([
        'MAD4B_Shared_Inventory_Signal_V1' => 'inventory-signal-v1.php',
        'MAD4B_Shared_Last_Minute_V1' => 'last-minute-policy-v1.php',
        'MAD4B_Last_Minute_Campaign_Events_V1' => 'campaign-event-v1.php',
    ] as $symbol => $relative) {
        if (class_exists($symbol, false)) continue;
        $file = $root . $relative;
        if (is_file($file) && is_readable($file)) require_once $file;
    }
}, 7);

// The native price unit resolver is shared presentation infrastructure.
// It must remain available even when checkout/supplier Commerce Runtime is
// disabled. Never load a financial mutation adapter from this boot path.
add_action('plugins_loaded', static function (): void {
    $pending = [];
    foreach (MAD4B_Company_Runtime_Capability_Contract_V1::shared_preview_load_plan() as $provider) {
        $loaded = $provider['kind'] === 'function'
            ? function_exists($provider['symbol']) : class_exists($provider['symbol'], false);
        if (!$loaded) $pending[] = $provider;
    }
    $root = MAD4B_Company_Runtime_Capability_Contract_V1::shared_pricing_root(array_column($pending, 'file'));
    if ($root === null) return;
    foreach ($pending as $provider) require_once $root . $provider['file'];
}, 10);

if (is_readable(__DIR__ . '/modules/presentation/extra-selection-ui.php')) { require_once __DIR__ . '/modules/presentation/extra-selection-ui.php'; }
if (is_readable(__DIR__ . '/modules/presentation/company-top-cities-eligibility.php')) { require_once __DIR__ . '/modules/presentation/company-top-cities-eligibility.php'; }
if (is_readable(__DIR__ . '/modules/presentation/company-listing-card-actions.php')) { require_once __DIR__ . '/modules/presentation/company-listing-card-actions.php'; }
if (is_readable(__DIR__ . '/modules/presentation/company-global-offer-empty-wrapper.php')) { require_once __DIR__ . '/modules/presentation/company-global-offer-empty-wrapper.php'; }
if (is_readable(__DIR__ . '/modules/presentation/company-responsive-source-visual-v1.php')) { require_once __DIR__ . '/modules/presentation/company-responsive-source-visual-v1.php'; }
if (is_readable(__DIR__ . '/modules/presentation/extra-quote-readonly-runtime-v1.php')) { require_once __DIR__ . '/modules/presentation/extra-quote-readonly-runtime-v1.php'; }
if (is_readable(__DIR__ . '/modules/presentation/company-presentation-form6-price-readonly-v1.php')) { require_once __DIR__ . '/modules/presentation/company-presentation-form6-price-readonly-v1.php'; }
if (is_readable(__DIR__ . '/modules/presentation/unified-date-presentation-v1.php')) { require_once __DIR__ . '/modules/presentation/unified-date-presentation-v1.php'; }
if (is_readable(__DIR__ . '/modules/compat/local-presentation-fluent-projection-v1.php')) { require_once __DIR__ . '/modules/compat/local-presentation-fluent-projection-v1.php'; }
if (is_readable(__DIR__ . '/modules/presentation/company-price-preview-reconcile-provider-v1.php')) { require_once __DIR__ . '/modules/presentation/company-price-preview-reconcile-provider-v1.php'; }
if (is_readable(__DIR__ . '/modules/presentation/company-system-appearance-v1.php')) { require_once __DIR__ . '/modules/presentation/company-system-appearance-v1.php'; }
if (is_readable(__DIR__ . '/modules/presentation/company-admin-ui-translation-contentjobs-v1.php')) { require_once __DIR__ . '/modules/presentation/company-admin-ui-translation-contentjobs-v1.php'; }
if (is_readable(__DIR__ . '/modules/presentation/local-presentation-selection-registry-v1.php')) { require_once __DIR__ . '/modules/presentation/local-presentation-selection-registry-v1.php'; }
add_action('plugins_loaded', static function (): void {
    MAD4B_Company_Runtime_Capability_Contract_V1::load_presentation_projection_group();
    MAD4B_Company_Runtime_Capability_Contract_V1::load_presentation_preview_group();
}, 12);
// The native Fluent Forms and Woo travel-logistics adapter is part of the
// original MAD4B Commerce plugin, not a second checkout or shipping engine.
// Earlier versions left its existing module unregistered in Presentation mode.
add_action('plugins_loaded', static function (): void {
    if (class_exists('MAD4B_Booking_Pickup_Fields', false)) return;
    if (!MAD4B_Company_Runtime_Capability_Contract_V1::operational_provider_fallback_enabled()) return;
    if (!class_exists('WooCommerce', false) || !defined('FLUENTFORM')) {
        // Fluent Forms may not define FLUENTFORM on every edition; inspect
        // the plugin's actual public class/function below as well.
        if (!function_exists('wpFluentForm') || !class_exists('WooCommerce', false)) return;
    }
    $policy=__DIR__.'/modules/commerce/362-mad4b-booking-pickup-policy.php';
    $file=__DIR__.'/modules/commerce/362-mad4b-booking-pickup-fields.php';
    if (!is_readable($policy) || !is_readable($file)) return;
    require_once $policy;
    require_once $file;
}, 25);

// Site-bound Rail supplier review settings are safe in Presentation-only mode:
// registration exposes WooCommerce settings but cannot create a Rate, Cart,
// Order, supplier approval or payment. The original Commerce loader remains
// authoritative when full Commerce is enabled.
add_action('plugins_loaded', static function (): void {
    if (class_exists('MAD4B_Rail_Woo_Settings_V1', false)) return;
    if (!MAD4B_Company_Runtime_Capability_Contract_V1::operational_provider_fallback_enabled()) return;
    if (is_readable(__DIR__ . '/modules/commerce/374-mad4b-rail-woocommerce-settings.php')) { require_once __DIR__ . '/modules/commerce/374-mad4b-rail-woocommerce-settings.php'; }
}, 14);

// Source Commerce may already own this module; require_once preserves it.
// Presentation-only companies get a bound, stale-only fallback, not a second
// pricing or checkout system.
add_action('plugins_loaded', static function (): void {
    if (function_exists('mad4b_fx_snapshot_file')) return;
    if (!MAD4B_Company_Runtime_Capability_Contract_V1::operational_provider_fallback_enabled()) return;
    if (is_readable(__DIR__ . '/modules/compat/pricing-fx-auto-refresh.php')) { require_once __DIR__ . '/modules/compat/pricing-fx-auto-refresh.php'; }
}, 14);

// Currency rendering is presentation functionality: independent of checkout.
// Preserve the source-native owner when the original Commerce bootstrap loaded it.
add_action('plugins_loaded', static function (): void {
    MAD4B_Company_Runtime_Capability_Contract_V1::load_presentation_ui(15);
}, 15);


// Load the read-only public price resolver in either active runtime.
// Register renderer fallbacks only for unowned shortcodes; never write prices.
add_action('plugins_loaded', static function (): void {
    MAD4B_Company_Runtime_Capability_Contract_V1::load_presentation_ui(25);
}, 25);

final class MAD4B_Commerce_Modules_V1 {
 public const VERSION='0.1.110';
 public static function installed():bool {return true;}
}

if (is_readable(__DIR__ . '/modules/presentation/company-mode-pricing-defaults-v1.php')) { require_once __DIR__ . '/modules/presentation/company-mode-pricing-defaults-v1.php'; }

if (is_readable(__DIR__ . '/modules/presentation/native-component-price-loader.php')) { require_once __DIR__ . '/modules/presentation/native-component-price-loader.php'; }
if (class_exists('MAD4B_Native_Component_Price_Loader_V1', false)) { add_action('plugins_loaded', [MAD4B_Native_Component_Price_Loader_V1::class, 'boot'], 26); }

// Tour Layout owns local presentation controls, not booking or pricing.
add_action('plugins_loaded',static function():void{
    $loader=__DIR__.'/modules/presentation/native-tour-layout-loader.php';
    if(!is_readable($loader))return;
    require_once $loader;
    MAD4B_Native_Tour_Layout_Loader_V1::boot();
},27);

// Preserve the original tour-origin callback and its edit_post guard.
if (is_readable(__DIR__ . '/modules/presentation/native-tour-origin-loader.php')) { require_once __DIR__ . '/modules/presentation/native-tour-origin-loader.php'; }
if (class_exists('MAD4B_Native_Tour_Origin_Loader_V1', false)) { add_action('plugins_loaded', [MAD4B_Native_Tour_Origin_Loader_V1::class, 'boot'],28); }

// Native Extra display preserves the existing Commerce-mode presentation owner.
if (is_readable(__DIR__ . '/modules/presentation/native-extra-display-loader-v1.php')) { require_once __DIR__ . '/modules/presentation/native-extra-display-loader-v1.php'; }
if (class_exists('MAD4B_Native_Extra_Display_Loader_V1', false)) { add_action('plugins_loaded', [MAD4B_Native_Extra_Display_Loader_V1::class, 'boot'],29); }

// Shared Cruise Property editor and REST owner; preserve any original MU owner.
if (is_readable(__DIR__ . '/modules/presentation/native-cruise-property-loader-v1.php')) { require_once __DIR__ . '/modules/presentation/native-cruise-property-loader-v1.php'; }
if (class_exists('MAD4B_Native_Cruise_Property_Loader_V1', false)) { add_action('plugins_loaded', [MAD4B_Native_Cruise_Property_Loader_V1::class, 'boot'],30); }

// Shared vessel-owned sailing schedules; retain any live legacy owner until cutover.
if (is_readable(__DIR__ . '/modules/presentation/native-property-cruise-runs-loader-v1.php')) { require_once __DIR__ . '/modules/presentation/native-property-cruise-runs-loader-v1.php'; }
if (class_exists('MAD4B_Native_Property_Cruise_Runs_Loader_V1', false)) { add_action('plugins_loaded', [MAD4B_Native_Property_Cruise_Runs_Loader_V1::class, 'boot'],31); }

// Shared cruise program, vessel pricing and package source qualification providers.
if (is_readable(__DIR__ . '/modules/presentation/native-cruise-commercial-dependencies-loader-v1.php')) { require_once __DIR__ . '/modules/presentation/native-cruise-commercial-dependencies-loader-v1.php'; }
if (class_exists('MAD4B_Native_Cruise_Commercial_Dependencies_Loader_V1', false)) { add_action('plugins_loaded', [MAD4B_Native_Cruise_Commercial_Dependencies_Loader_V1::class, 'boot'],32); }

// Full commercial providers retain their original actor, receipt and source checks.
if (is_readable(__DIR__ . '/modules/commerce/native-package-commercial-loader-v1.php')) { require_once __DIR__ . '/modules/commerce/native-package-commercial-loader-v1.php'; }
if (is_readable(__DIR__ . '/modules/commerce/native-package-commercial/mad4b-itinerary-order-orchestrator-v1.php')) { require_once __DIR__ . '/modules/commerce/native-package-commercial/mad4b-itinerary-order-orchestrator-v1.php'; if (class_exists('MAD4B_Itinerary_Order_Orchestrator_V1', false)) { MAD4B_Itinerary_Order_Orchestrator_V1::boot(); } }
if (class_exists('MAD4B_Native_Package_Commercial_Loader_V1', false)) { add_action('plugins_loaded', [MAD4B_Native_Package_Commercial_Loader_V1::class, 'bootPolicy'],8); }
if (is_readable(__DIR__ . '/modules/commerce/native-pricing-admin-loader-v1.php')) {
    if (is_readable(__DIR__ . '/modules/commerce/native-pricing-admin-loader-v1.php')) { require_once __DIR__ . '/modules/commerce/native-pricing-admin-loader-v1.php'; }
    if (class_exists('MAD4B_Native_Pricing_Admin_Loader_V1', false)) { add_action('plugins_loaded', [MAD4B_Native_Pricing_Admin_Loader_V1::class, 'boot'],11); }
}
if (class_exists('MAD4B_Native_Package_Commercial_Loader_V1', false)) { add_action('plugins_loaded', [MAD4B_Native_Package_Commercial_Loader_V1::class, 'boot'],33); }

// Preserve the live native tour presentation controls in the release package.
if (is_readable(__DIR__ . '/modules/presentation/tour-widget-controls.php')) { require_once __DIR__ . '/modules/presentation/tour-widget-controls.php'; }

// Site-neutral JetEngine tour-rates listing wrapper class compatibility.
if (is_readable(__DIR__ . '/modules/presentation/shared-tour-rate-template-class-compat-v1.php')) { require_once __DIR__ . '/modules/presentation/shared-tour-rate-template-class-compat-v1.php'; }
if (is_readable(__DIR__ . '/modules/commerce/mad4b-tour-pricing-control-v1.php')) {
    if (is_readable(__DIR__ . '/modules/commerce/mad4b-tour-pricing-control-v1.php')) { require_once __DIR__ . '/modules/commerce/mad4b-tour-pricing-control-v1.php'; }
}
if (is_readable(__DIR__ . '/modules/commerce/mad4b-tour-card-integrity-guard-v1.php')) { require_once __DIR__ . '/modules/commerce/mad4b-tour-card-integrity-guard-v1.php'; }
if (is_readable(__DIR__ . '/modules/commerce/mad4b-catalog-operations-control-v1.php')) { require_once __DIR__ . '/modules/commerce/mad4b-catalog-operations-control-v1.php'; }
if (is_readable(__DIR__ . '/modules/commerce/booking-fulfillment-policy-v1.php')) { require_once __DIR__ . '/modules/commerce/booking-fulfillment-policy-v1.php'; }
if (is_readable(__DIR__ . '/modules/commerce/mad4b-property-cost-sheet-sync-v1.php')) { require_once __DIR__ . '/modules/commerce/mad4b-property-cost-sheet-sync-v1.php'; }
if (is_readable(__DIR__ . '/modules/commerce/mad4b-tour-cost-composition-v1.php')) { require_once __DIR__ . '/modules/commerce/mad4b-tour-cost-composition-v1.php'; }
if (is_readable(__DIR__ . '/modules/commerce/mad4b-tour-cost-sheet-sync-v1.php')) { require_once __DIR__ . '/modules/commerce/mad4b-tour-cost-sheet-sync-v1.php'; }
if (is_readable(__DIR__ . '/modules/commerce/mad4b-dynamic-cpt-sheet-sync-v1.php')) { require_once __DIR__ . '/modules/commerce/mad4b-dynamic-cpt-sheet-sync-v1.php'; }
if (is_readable(__DIR__ . '/modules/commerce/mad4b-pricing-source-mode-v1.php')) { require_once __DIR__ . '/modules/commerce/mad4b-pricing-source-mode-v1.php'; }


/* MAD4B_PACKAGE_OPS_CONTROL_V1 */
if (is_readable(__DIR__ . '/modules/commerce/native-pricing-admin/mad4b-package-ops-control-v1.php')) {
    require_once __DIR__ . '/modules/commerce/native-pricing-admin/mad4b-package-ops-control-v1.php';
}

/* MAD4B_ITINERARY_STAGE_PROMOTER_V1 */
if (is_readable(__DIR__ . '/modules/commerce/native-pricing-admin/mad4b-itinerary-stage-promoter-v1.php')) {
    require_once __DIR__ . '/modules/commerce/native-pricing-admin/mad4b-itinerary-stage-promoter-v1.php';
    if (class_exists('MAD4B_Itinerary_Stage_Promoter_V1', false) && method_exists('MAD4B_Itinerary_Stage_Promoter_V1', 'boot')) {
        MAD4B_Itinerary_Stage_Promoter_V1::boot();
    }
}

/* MAD4B_NATIVE_MIGRATED_MU_LOADER */
if (is_readable(__DIR__ . '/includes/class-mad4b-native-migrated-mu-loader.php')) { require_once __DIR__ . '/includes/class-mad4b-native-migrated-mu-loader.php'; }

/* MAD4B_EXPLICIT_SHIM_REGISTRY */
if (is_readable(__DIR__ . '/includes/class-mad4b-explicit-shim-registry.php')) { require_once __DIR__ . '/includes/class-mad4b-explicit-shim-registry.php'; }
