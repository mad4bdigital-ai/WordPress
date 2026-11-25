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

    public static function snapshot(): array {
        $mode = self::runtime_mode();
        $active = in_array($mode, ['commerce', 'presentation'], true);
        $policy = get_option(self::BOOKING_OPTION, 'inquiry_only');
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
            'booking_policy_source' => self::BOOKING_OPTION,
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
