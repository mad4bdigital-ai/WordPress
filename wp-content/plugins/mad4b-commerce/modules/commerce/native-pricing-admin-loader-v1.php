<?php
/**
 * Native Pricing, Rate Authoring, Stay Cost & Readiness Admin Loader.
 * Owns all administrative pricing, dimension, unit cost, rate generation,
 * and stay/hotel readiness modules natively inside mad4b-commerce when
 * Commerce mode is active, without requiring legacy wp-content/mu-plugins/ files.
 */
defined('ABSPATH') || exit;

if (!class_exists('MAD4B_Native_Pricing_Admin_Loader_V1', false)):
final class MAD4B_Native_Pricing_Admin_Loader_V1 {
    public static function manifest(): array {
        return [
            'MAD4B_Native_Rate_Authoring' => '004-mad4b-rate-authoring.php',
            'MAD4B_Stay_Secondary_Self_Supplier_V1' => '009-mad4b-stay-secondary-supplier.php',
            'MAD4B_Stay_Unmanaged_Stock_Policy_V1' => '021-mad4b-stay-unmanaged-stock.php',
            'MAD4B_Stay_Layers_Admin_V1' => '007-mad4b-stay-price-layers-admin.php',
            'MAD4B_Stay_Pricing_Controls_Panel_V1' => '008-mad4b-stay-pricing-controls-panel.php',
            'MAD4B_Component_Selling_Basis_V1' => '013-mad4b-component-selling-basis-v1.php',
            'MAD4B_Stay_Commercial_Readiness_V1' => '020-mad4b-stay-commercial-readiness.php',
            'MAD4B_Accommodation_Weight_Policies_V1' => 'mad4b-accommodation-weight-policies-v1.php',
            'MAD4B_Component_Cost_Contract_V1' => 'mad4b-component-cost-contract-v1.php',
            'MAD4B_CP4_Cost_Alerts_V1' => 'mad4b-cp4-cost-readiness-alerts-v1.php',
            'MAD4B_Guide_Daily_Base_Cost_V1' => 'mad4b-guide-daily-base-cost-v1.php',
            'MAD4B_Itinerary_Transport_Audit_UI_V1' => 'mad4b-itinerary-transport-pricing-inspector-v1.php',
            'MAD4B_Package_Hotel_Stage_Cost_Preview_V1' => 'mad4b-package-hotel-stage-cost-preview-v1.php',
            'MAD4B_Package_Rate_Component_Contract_V1' => 'mad4b-package-rate-component-contract-v1.php',
            'MAD4B_Rate_Naming_And_Note_V1' => 'mad4b-rate-naming-and-note-v1.php',
            'MAD4B_Rate_Program_Policy_V1' => 'mad4b-rate-program-policy-v1.php',
            'MAD4B_Tour_Price_Distribution_V1' => 'mad4b-tour-price-distribution-v1.php',
            'MAD4B_Company_Policy_REST_V2' => 'mad4b-company-policy-rest-v2.php',
            'MAD4B_Company_Policy_Broker_Bridge' => 'mad4b-company-policy-broker-bridge.php',
            'MAD4B_Unified_Pricing_Policy_Registry_V1' => 'mad4b-unified-pricing-policy-registry-v1.php',
            'MAD4B_Pricing_Rules_Visibility_V1' => 'mad4b-pricing-rules-visibility-v1.php',
            'MAD4B_Tenant_Pricing_Options_Parity_V1' => 'mad4b-tenant-pricing-options-parity-v1.php',
        ];
    }

    public static function boot(): array {
        if (!class_exists('MAD4B_Company_Runtime_Capability_Contract_V1', false)
            || MAD4B_Company_Runtime_Capability_Contract_V1::runtime_mode() !== 'commerce') {
            return ['state' => 'commerce_not_selected'];
        }
        if (did_action('init') || did_action('rest_api_init')) {
            return ['state' => 'registration_already_completed'];
        }
        $pageCtx = __DIR__ . '/native-package-commercial/000-mad4b-pricing-page-context.php';
        if (!class_exists('MAD4B_Pricing_Page_Context_V1', false) && is_readable($pageCtx)) {
            require_once $pageCtx;
        }
        $base = __DIR__ . '/native-pricing-admin/';
        $results = [];
        $accomPolicy = $base . '002-mad4b-accommodation-policy.php';
        if (is_readable($accomPolicy)) {
            require_once $accomPolicy;
            $results['002-mad4b-accommodation-policy.php'] = 'loaded';
        } else {
            $results['002-mad4b-accommodation-policy.php'] = 'provider_missing';
        }
        foreach (self::manifest() as $class => $file) {
            if (class_exists($class, false)) {
                $results[$class] = 'existing_owner';
                continue;
            }
            $path = $base . $file;
            if (!is_readable($path)) {
                $results[$class] = 'provider_missing';
                continue;
            }
            require_once $path;
            $results[$class] = class_exists($class, false) ? 'loaded' : 'provider_unavailable';
        }
        return $results;
    }
}
endif;
