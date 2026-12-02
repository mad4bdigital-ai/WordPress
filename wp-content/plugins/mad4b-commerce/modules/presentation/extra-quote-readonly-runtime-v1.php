<?php
/**
 * Source-native Extras read-only presentation contract.
 *
 * Safe to load without the full Commerce Runtime. It does not register any
 * checkout, order, payment, supplier or inventory write handlers. It never
 * fabricates a price when the canonical pricing providers are unavailable.
 */
defined('ABSPATH') || exit;

// Keep one implementation for Direct and Rate-backed optional-tour reads.
// The existing capability contract selects and checks the original provider
// cohort; do not introduce a second allowlist when that cohort is unavailable.
if (class_exists('MAD4B_Company_Runtime_Capability_Contract_V1', false)) {
    // The strategy registry's existing group owns its initial load at priority
    // 12. Do not pre-register its context and cause a partial-group conflict.
    add_action('plugins_loaded', [MAD4B_Company_Runtime_Capability_Contract_V1::class,
        'load_optional_tour_relations_readonly'], 13);
}

final class MAD4B_Extra_Readonly_Quote_Runtime_V1 {
    public const CONTRACT = 'mad4b.extra-readonly-quote-runtime.v1';

    /**
     * Status is diagnostic only: PHP declarations alone do not certify
     * published inventory, valid rates, FX policy or commercial authority.
     */
    public static function status(): array {
        $required = [
            'shared_product_optional_tour_ids_for_tour',
            'shared_product_extra_source_quote',
            'shared_product_resolve_price_sources',
            'shared_product_unit_extended_amount',
            'shared_product_strategy_quote',
            'shared_product_resolve_strategy',
            'pricing_audience_quote',
            'shared_product_quote_snapshot',
            'shared_product_booking_v2_rate_covers_date',
            'pricing_currency_convert',
        ];
        $present = [];
        foreach ($required as $function) $present[$function] = function_exists($function);
        $ready = !in_array(false, $present, true);
        return [
            'contract' => self::CONTRACT,
            'status' => $ready
                ? 'SOURCE_PRICING_FUNCTIONS_PRESENT_DATA_UNVERIFIED'
                : 'CANONICAL_QUOTE_DEPENDENCIES_UNAVAILABLE',
            'required_functions' => $present,
            'read_only_preview_dispatch_available' => $ready,
            'rate_eligibility_verified' => false,
            'commercial_pricing_approved' => false,
            'checkout_or_financial_write_enabled_by_adapter' => false,
        ];
    }

    /**
     * Dispatches only to the original pricing source resolver; no arithmetic
     * or client-provided monetary values are accepted as authoritative.
     */
    public static function quote($parentId, array $extra, $audience, $occupancy,
                                  array $quantities, $date = null, $currency = null) {
        if (!self::status()['read_only_preview_dispatch_available'])
            return new WP_Error('extra_quote_runtime_unavailable',
                'Canonical non-financial Extra pricing is not loaded');
        return shared_product_extra_source_quote(
            $parentId, $extra, $audience, $occupancy, $quantities, $date, $currency);
    }
}
