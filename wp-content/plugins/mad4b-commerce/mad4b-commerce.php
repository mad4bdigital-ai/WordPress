<?php
/**
 * Plugin Name: MAD4B Commerce
 * Description: Pricing, travel booking and WooCommerce modules; internal staged loading.
 * Version: 0.1.4
 * Requires PHP: 8.0
 */
defined('ABSPATH')||exit;
// Read-only company capability inventory; never a booking/payment grant.
require_once __DIR__.'/modules/presentation/company-runtime-capability-contract-v1.php';
add_action('plugins_loaded', [MAD4B_Company_Runtime_Capability_Contract_V1::class,'load_adaptive_policy_projection'], 9);
require_once __DIR__.'/modules/presentation/company-booking-v2-readonly-bootstrap-v1.php';
// Shared read-only price card recovery for both Commerce and Presentation.
require_once __DIR__.'/modules/presentation/shared-tour-card-price-recovery-v1.php';
// Runtime modules are loaded early from the one MU bootstrap, in original
// order, to preserve authority and inter-module dependencies. This plugin
// supplies the inventory/Settings surface, not a second module-loader.
// Source must not rely on the central MU Router for tenant UI parity.
// The following first-party adapter only restores original *read-only*
// native Rate price tags and Rate selection controls on Presentation-only
// companies. It cannot provide payment or a second booking implementation.
require_once __DIR__.'/modules/presentation/native-rate-runtime-owner-v1.php';
// The native price unit resolver is shared presentation infrastructure.
// It must remain available even when checkout/supplier Commerce Runtime is
// disabled. Never load a financial mutation adapter from this boot path.
add_action('plugins_loaded', static function (): void {
    $root = WPMU_PLUGIN_DIR . '/shared-product-core/pricing/';
    foreach (MAD4B_Company_Runtime_Capability_Contract_V1::shared_preview_load_plan() as $provider) {
        $loaded = $provider['kind'] === 'function'
            ? function_exists($provider['symbol']) : class_exists($provider['symbol'], false);
        if (!$loaded && is_readable($root . $provider['file'])) {
            require_once $root . $provider['file'];
        }
    }
}, 10);

require_once __DIR__ . '/modules/presentation/extra-selection-ui.php';
require_once __DIR__ . '/modules/presentation/company-top-cities-eligibility.php';
require_once __DIR__ . '/modules/presentation/company-listing-card-actions.php';
require_once __DIR__ . '/modules/presentation/company-global-offer-empty-wrapper.php';
require_once __DIR__ . '/modules/presentation/company-responsive-source-visual-v1.php';
require_once __DIR__ . '/modules/presentation/extra-quote-readonly-runtime-v1.php';
require_once __DIR__ . '/modules/presentation/company-presentation-form6-price-readonly-v1.php';
require_once __DIR__ . '/modules/presentation/unified-date-presentation-v1.php';
require_once __DIR__ . '/modules/compat/local-presentation-fluent-projection-v1.php';
require_once __DIR__ . '/modules/presentation/company-price-preview-reconcile-provider-v1.php';
require_once __DIR__ . '/modules/presentation/company-system-appearance-v1.php';
require_once __DIR__ . '/modules/presentation/company-admin-ui-translation-contentjobs-v1.php';
require_once __DIR__ . '/modules/presentation/local-presentation-selection-registry-v1.php';
add_action('plugins_loaded', static function (): void {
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
    require_once __DIR__ . '/modules/commerce/374-mad4b-rail-woocommerce-settings.php';
}, 14);

// Source Commerce may already own this module; require_once preserves it.
// Presentation-only companies get a bound, stale-only fallback, not a second
// pricing or checkout system.
add_action('plugins_loaded', static function (): void {
    if (function_exists('mad4b_fx_snapshot_file')) return;
    if (!MAD4B_Company_Runtime_Capability_Contract_V1::operational_provider_fallback_enabled()) return;
    require_once __DIR__ . '/modules/compat/pricing-fx-auto-refresh.php';
}, 14);

// Currency rendering is presentation functionality: independent of checkout.
// Preserve the source-native owner when the original Commerce bootstrap loaded it.
add_action('plugins_loaded', static function (): void {
    MAD4B_Company_Runtime_Capability_Contract_V1::load_presentation_ui(15);
}, 15);


// The primary Tour context resolver reads the original main query only.
add_action('plugins_loaded', static function (): void {
    $file = __DIR__ . '/legacy-mu-tree/shared-product-core/contracts/primary-tour-query-context-v1.php';
    if (!function_exists('shared_presentation_primary_tour_post_v1') && is_file($file) && is_readable($file) && !is_link($file)) require_once $file;
}, 29);

// Restore the source-owned read-only Tour Rate field presenter. Every quote
// remains subject to native locale, stop-sale, date and currency validation.
// This does not load any booking endpoint, cart or payment adapter.
add_action('init', static function (): void {
    if (shortcode_exists('pricing_rate_field')) return;
    $root = __DIR__ . '/legacy-mu-tree/shared-product-core/pricing/';
    $providers = [
        'rate-locale-policy.php' => 'shared_product_rate_locale_decision',
        'rate-date-eligibility-readonly-v1.php' => 'shared_product_booking_v2_rate_covers_date',
        'audience-resolver.php' => 'pricing_audience_quote',
    ];
    foreach ($providers as $file => $symbol) {
        if (function_exists($symbol)) continue;
        $path = $root . $file;
        if (!is_file($path) || !is_readable($path) || is_link($path)) return;
        require_once $path;
    }
    if (!function_exists('pricing_audience_display') ||
        !function_exists('pricing_display_currency') ||
        !function_exists('pricing_currency_convert') ||
        !function_exists('wc_price')) return;
    $presenter = $root . 'rate-field-presenter.php';
    if (is_file($presenter) && is_readable($presenter) && !is_link($presenter)) require_once $presenter;
}, 20);

// Restore the existing extras-label provider independently of financial runtime.
add_action('plugins_loaded', static function (): void {
    if (shortcode_exists('extra_options_field')) return;
    $file = __DIR__ . '/modules/compat/shared-extra-display-mode.php';
    if (is_file($file) && is_readable($file) && !is_link($file)) require_once $file;
}, 30);

// Restore the source-owned read-only currency display shortcode on tenants
// without activating booking, checkout or supplier mutation providers.
// The original renderer returns "Price on request" when no certified quote
// or FX conversion exists; it must never manufacture a numeric price.
add_action('plugins_loaded', static function (): void {
    if (shortcode_exists('pricing_currency_price') || function_exists('pricing_post_currency_display')) return;
    $root = __DIR__ . '/legacy-mu-tree/shared-product-core/pricing/';
    $fx = $root . 'currency-provider.php';
    $presenter = $root . 'price-presenter.php';
    if (!is_file($presenter) || !is_readable($presenter) || is_link($presenter)) return;
    if (!function_exists('pricing_public_fx_rate') && is_file($fx) && is_readable($fx) && !is_link($fx)) {
        require_once $fx;
    }
    if (!function_exists('pricing_public_fx_rate')) return;
    // Source-native presenter is a display-only provider. Never load the
    // financial runtime, booking modules, or any missing source price data.
    require_once $presenter;
}, 30);

// Load the original public price renderer in tenant Presentation-only mode.
// It owns just the public shortcode and its CSS, never checkout or pricing writes.
add_action('plugins_loaded', static function (): void {
    MAD4B_Company_Runtime_Capability_Contract_V1::load_presentation_ui(25);
}, 25);

final class MAD4B_Commerce_Modules_V1 {
 public const VERSION='0.1.4';
 public static function installed():bool {return true;}
}

require_once __DIR__.'/modules/presentation/company-mode-pricing-defaults-v1.php';
