<?php
/**
 * Native Pricing, Rate Authoring, Stay Cost, Dynamic Pricing Control Support,
 * Dynamic Field Mapping & Readiness Admin Loader.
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
            'MAD4B_Property_Standard_Base_V1' => '014-mad4b-property-standard-base-v1.php',
            'MAD4B_Stay_Commercial_Readiness_V1' => '020-mad4b-stay-commercial-readiness.php',
            'MAD4B_Pricing_Booking_Date_Policy_V1' => '277-mad4b-pricing-booking-date-policy.php',
            'MAD4B_Source_Components_V1' => '996-mad4b-source-components-v1.php',
            'MAD4B_Source_Component_Options_V1' => '997-mad4b-source-component-options-v1.php',
            'MAD4B_Accommodation_Weight_Policies_V1' => 'mad4b-accommodation-weight-policies-v1.php',
            'MAD4B_Age_Policy_Integrity_V1' => 'mad4b-age-policy-integrity-v1.php',
            'MAD4B_Autonomous_Rate_Plan_Watchdog_V1' => 'mad4b-autonomous-rate-plan-watchdog-v1.php',
            'MAD4B_Company_Hotel_Source_Offer_V1' => 'mad4b-company-hotel-source-offer-v1.php',
            'MAD4B_Component_Cost_Contract_V1' => 'mad4b-component-cost-contract-v1.php',
            'MAD4B_CP4_Cost_Alerts_V1' => 'mad4b-cp4-cost-readiness-alerts-v1.php',
            'MAD4B_Dynamic_Dimensions_V1' => 'mad4b-dynamic-dimensions-preview-v1.php',
            'MAD4B_Dynamic_Field_Mapping_REST_V1' => 'mad4b-dynamic-field-mapping-rest-v1.php',
            'MAD4B_Guide_Daily_Base_Cost_V1' => 'mad4b-guide-daily-base-cost-v1.php',
            'MAD4B_Itinerary_Transport_Audit_UI_V1' => 'mad4b-itinerary-transport-pricing-inspector-v1.php',
            'MAD4B_JetEngine_Native_Pricing_CAS_V1' => 'mad4b-jetengine-native-pricing-cas-v1.php',
            'MAD4B_Native_Pricing_Save_Proof_V1' => 'mad4b-native-pricing-save-proof-v1.php',
            'MAD4B_Nile_Jet_Schema_Reconciler_V1' => 'mad4b-nile-jet-schema-reconciler-v1.php',
            'MAD4B_Package_Cruise_Run_Preview_V1' => 'mad4b-package-cruise-run-preview-v1.php',
            'MAD4B_Package_Hotel_Stage_Cost_Preview_V1' => 'mad4b-package-hotel-stage-cost-preview-v1.php',
            'MAD4B_Package_Indicative_Offer_V1' => 'mad4b-package-indicative-offer-v1.php',
            'MAD4B_Package_Rate_Component_Contract_V1' => 'mad4b-package-rate-component-contract-v1.php',
            'MAD4B_Package_Transport_Signal_Audit_V1' => 'mad4b-package-transport-signal-audit-v1.php',
            'MAD4B_Price_Evaluator_Shadow_V1' => 'mad4b-price-evaluator-shadow-v1.php',
            'MAD4B_Pricing_Cache_Inheritance_V1' => 'mad4b-pricing-cache-inheritance.php',
            'MAD4B_Pricing_Entity_Picker_V1' => 'mad4b-pricing-entity-picker-v1.php',
            'MAD4B_Pricing_Policy_Write_Preflight_V1' => 'mad4b-pricing-policy-write-preflight-v1.php',
            'MAD4B_Property_Rate_Scope_UI_V1' => 'mad4b-property-rate-scope-ui-v1.php',
            'MAD4B_Rate_Filter_Provider_Binding_V1' => 'mad4b-rate-filter-provider-binding-v1.php',
            'MAD4B_Rate_Naming_And_Note_V1' => 'mad4b-rate-naming-and-note-v1.php',
            'MAD4B_Rate_Program_Policy_V1' => 'mad4b-rate-program-policy-v1.php',
            'MAD4B_Rate_Season_Calendar_Integrity_V1' => 'mad4b-rate-season-calendar-integrity-v1.php',
            'MAD4B_Self_Rate_Supersession_V1' => 'mad4b-self-rate-supersession-v1.php',
            'MAD4B_Tour_Optional_Authoring_Preview_V1' => 'mad4b-tour-optional-authoring-preview-v1.php',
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
        foreach (['002-mad4b-accommodation-policy.php', '484-mad4b-component-shadow.php'] as $procedural) {
            $p = $base . $procedural;
            if (is_readable($p)) {
                require_once $p;
                $results[$procedural] = 'loaded';
            } else {
                $results[$procedural] = 'provider_missing';
            }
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
