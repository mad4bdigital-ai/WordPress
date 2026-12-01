<?php
/**
 * Company-scoped, read-only runtime capability inventory.
 *
 * Execution authority belongs to the installed Booking Fulfillment, WooCommerce,
 * Master Admin and signed Host policies. This contract never grants any of it.
 */
defined('ABSPATH') || exit;

if (!class_exists('MAD4B_Company_Runtime_Capability_Contract_V1', false)) {
final class MAD4B_Company_Runtime_Capability_Contract_V1 {
    public const BOOKING_OPTION = 'etg-dynamic-pricing-controls_booking_fulfillment_mode';

    public static function runtime_mode(): string {
        $commerce = defined('MAD4B_COMMERCE_RUNTIME_ENABLED') && MAD4B_COMMERCE_RUNTIME_ENABLED === true;
        $presentation = defined('MAD4B_PRESENTATION_RUNTIME_ENABLED') && MAD4B_PRESENTATION_RUNTIME_ENABLED === true;
        return $commerce && $presentation ? 'conflict_hold' : ($commerce ? 'commerce' : ($presentation ? 'presentation' : 'disabled'));
    }

    /** Fixed read-only provider set. No arbitrary include or operation authority. */
    public static function shared_preview_load_plan(): array {
        if (!in_array(self::runtime_mode(), ['commerce', 'presentation'], true)) return [];
        return [
            ['file' => 'unit-resolver.php', 'symbol' => 'shared_product_resolve_price_unit', 'kind' => 'function'],
            ['file' => 'shared-extra-unit-v1.php', 'symbol' => 'Shared_Extra_Unit_V1', 'kind' => 'class'],
        ];
    }

    /** Existing presentation-only preview group. Preserve original include order. */
    public static function presentation_preview_load_plan(): array {
        if (self::runtime_mode() !== 'presentation') return [];
        return [
            ['file' => 'audience-resolver.php', 'symbols' => ['pricing_audience_quote', 'pricing_audience_display']],
            ['file' => 'strategy-registry.php', 'symbols' => ['shared_product_tour_context', 'shared_product_strategy_types', 'shared_product_strategy_policy', 'shared_product_resolve_strategy', 'shared_product_strategy_quote']],
            ['file' => 'quote-snapshot-readonly-v1.php', 'symbols' => ['shared_product_quote_snapshot']],
            ['file' => 'rate-date-eligibility-readonly-v1.php', 'symbols' => ['shared_product_booking_v2_rate_iso', 'shared_product_booking_v2_rate_effective_window', 'shared_product_booking_v2_rate_covers_date', 'shared_product_booking_v2_rate_covers_window']],
            ['file' => 'extra-source-quote.php', 'symbols' => ['shared_product_extra_source_visible', 'shared_product_extra_source_quote']],
        ];
    }

    /** Preflight the whole existing group before including any absent provider. */
    public static function load_presentation_preview_group(): string {
        $plan = self::presentation_preview_load_plan();
        if (!$plan) return 'not_applicable';
        $root = WPMU_PLUGIN_DIR . '/shared-product-core/pricing/';
        $pending = [];
        foreach ($plan as $provider) {
            $count = count(array_filter($provider['symbols'], 'function_exists'));
            if ($count === count($provider['symbols'])) continue;
            if ($count !== 0) return 'partial_provider_conflict';
            $file = $root . $provider['file'];
            if (!is_readable($file) || !is_file($file)) return 'provider_missing';
            $pending[] = $provider;
        }
        foreach ($pending as $provider) {
            require_once $root . $provider['file'];
            foreach ($provider['symbols'] as $symbol) {
                if (!function_exists($symbol)) return 'provider_unavailable';
            }
        }
        return 'symbols_available';
    }

    /** Existing UI-only adapters, fixed paths and original priorities. */
    public static function presentation_ui_load_plan(): array {
        $mode = self::runtime_mode();
        // The currency selector is read-only UI and must remain available even
        // when financial Commerce execution is disabled on a tenant.
        if ($mode === 'conflict_hold') return [];
        $plan = [
            ['file' => 'pricing-header-switcher.php', 'priority' => 15, 'symbols' => ['pricing_render_currency_header'], 'shortcode' => 'pricing_header_switcher'],
        ];
        if ($mode === 'presentation') {
            $plan[] = ['file' => 'local-tour-public-price-v1.php', 'priority' => 25, 'symbols' => ['shared_lab_tour_price_resolve', 'shared_lab_tour_price_resolve_uncached'], 'shortcode' => 'etg_dynamic_tour_price'];
        }
        return $plan;
    }

    public static function load_presentation_ui(int $priority): string {
        foreach (self::presentation_ui_load_plan() as $provider) {
            if ($provider['priority'] !== $priority) continue;
            if (shortcode_exists($provider['shortcode'])) return 'existing_shortcode_owner';
            $count = count(array_filter($provider['symbols'], 'function_exists'));
            if ($count === count($provider['symbols'])) return 'existing_symbol_owner';
            if ($count !== 0) return 'partial_provider_conflict';
            $file = dirname(__DIR__) . '/commerce/' . $provider['file'];
            if (!is_file($file) || !is_readable($file)) return 'provider_missing';
            require_once $file;
            foreach ($provider['symbols'] as $symbol) {
                if (!function_exists($symbol)) return 'provider_unavailable';
            }
            return 'symbols_available';
        }
        return 'not_applicable';
    }

    /** Same policy owner in Commerce and Presentation; no new mutation authority. */
    public static function load_adaptive_policy_projection(): string {
        if(!in_array(self::runtime_mode(),['commerce','presentation'],true))return 'not_applicable';
        if(!defined('MAD4B_Company_Adaptive_Controls::OWNER'))return 'legacy_or_missing_owner';
        foreach(['company-adaptive-pricing-bridge-v1.php','company-adaptive-listing-policy-v1.php'] as $file){
            if(!is_readable(__DIR__.'/'.$file))return 'provider_missing';
        }
        require_once __DIR__.'/company-adaptive-pricing-bridge-v1.php';
        require_once __DIR__.'/company-adaptive-listing-policy-v1.php';
        MAD4B_Company_Adaptive_Listing_Policy_V1::boot();
        return function_exists('mad4b_company_adaptive_pricing_resolve')?'symbols_available':'provider_unavailable';
    }

    /** Existing operational fallback eligibility only; not write authorization.
     * A conflicting or disabled runtime must not select fallback providers.
     */
    public static function operational_provider_fallback_enabled(): bool {
        return in_array(self::runtime_mode(), ['commerce', 'presentation'], true);
    }

    /** Existing early Commerce phases. Ordering only, not admission or write authority. */
    public static function commerce_phase_order(): array {
        return [
            '00-foundation.php',
            '10-financial.php',
            '20-pricing.php',
            '30-presentation.php',
            '40-booking-and-filters.php',
        ];
    }

    public static function snapshot(): array {
        $mode = self::runtime_mode();
        $active = in_array($mode, ['commerce', 'presentation'], true);
        // The native booking policy owns fulfillment normalization. Keep
        // the original physical option as a standalone compatibility reader.
        $owner = class_exists('MAD4B_Booking_Fulfillment_Policy_V1', false)
            && is_callable(['MAD4B_Booking_Fulfillment_Policy_V1', 'global_mode']);
        $observation = $owner && is_callable(['MAD4B_Booking_Fulfillment_Policy_V1','global_observation'])
            ? MAD4B_Booking_Fulfillment_Policy_V1::global_observation() : null;
        $policy = $observation !== null ? $observation['mode'] : ($owner
            ? MAD4B_Booking_Fulfillment_Policy_V1::global_mode() : get_option(self::BOOKING_OPTION, 'inquiry_only'));
        if (!is_string($policy) || !in_array($policy, ['inquiry_only', 'request_to_book', 'instant_booking'], true)) {
            $policy = 'inquiry_only';
        }
        $read = $active && function_exists('tour_component_structured_price_value')
            && function_exists('tour_component_price_evidence');
        $preview = $active && function_exists('shared_lab_tour_price_resolve');
        $requestCandidate = $active && in_array($policy, ['request_to_book', 'instant_booking'], true);
        $instantCandidate = $active && $policy === 'instant_booking';

        return [
            'contract' => 'mad4b.company-runtime-capability.readonly.v1',
            'runtime_mode' => $mode,
            'booking_policy_source' => $observation !== null ? $observation['source'] : self::BOOKING_OPTION,
            'booking_policy' => $policy,
            'readiness' => [
                'native_price_display' => $read,
                'public_indicative_quote' => $preview,
                'booking_v2_preview' => $active && function_exists('shared_product_booking_v2_preview'),
                'form6_booking_v2' => $active && function_exists('shared_presentation_form6_price_quote'),
                'pricing_rules_v2' => $active && function_exists('shared_product_pricing_quote_contract_v2'),
                'rate_generation_provider' => $active && class_exists('Shared_Product_Rate_Generation', false),
                'price_cache_recovery' => $active && function_exists('mad4b_commerce_native_card_price_cache_reconcile_v1'),
            ],
            // Global options identify possible intent only. Every actual Tour/Rate
            // still requires native per-product authorization and readiness.
            'intents' => [
                'inquiry_preview' => $preview,
                'quote_preview' => $preview,
                'request_candidate' => $requestCandidate,
                'instant_candidate' => $instantCandidate,
                'request_authorized' => false,
                'instant_authorized' => false,
            ],
            'execution_authority' => [
                'granted_by_this_contract' => false,
                'order_write' => 'delegate_to_native_booking_and_woocommerce',
                'payment' => 'delegate_to_gateway_and_native_readiness',
                'refund' => 'delegate_to_native_financial_authority',
                'production_deployment' => 'delegate_to_original313_release_policy',
            ],
            'price_data_written' => false,
            'booking_created' => false,
        ];
    }
}
}
