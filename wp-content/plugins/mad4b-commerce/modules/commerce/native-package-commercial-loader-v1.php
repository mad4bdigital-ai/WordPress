<?php
/** Original commercial owners. Preserve the selected mode and explicit authority. */
defined('ABSPATH') || exit;
final class MAD4B_Native_Package_Commercial_Loader_V1 {
    /** Policy owners must be available before the existing projection at priority 9. */
    public static function bootPolicy(): array {
        if(MAD4B_Company_Runtime_Capability_Contract_V1::runtime_mode()!=='commerce')return ['state'=>'commerce_not_selected'];
        if(did_action('init')||did_action('rest_api_init'))return ['state'=>'registration_already_completed'];
        $results=[];
        $registry='MAD4B_Company_Policy_Registry_V2';
        if(class_exists($registry,false))$results[$registry]='existing_owner';
        elseif(function_exists('mad4b_policy_register_provider')||function_exists('mad4b_policy_resolve'))$results[$registry]='partial_provider_conflict';
        elseif(is_readable(__DIR__.'/native-package-commercial/mad4b-company-policy-registry-v2.php')){
            require_once __DIR__.'/native-package-commercial/mad4b-company-policy-registry-v2.php';
            $results[$registry]=class_exists($registry,false)?'loaded':'provider_unavailable';
        }else $results[$registry]='provider_missing';
        $adaptive='MAD4B_Company_Adaptive_Controls';
        if(class_exists($adaptive,false))$results[$adaptive]='existing_owner';
        elseif(class_exists($registry,false)&&defined('WP_PLUGIN_DIR')&&is_readable(WP_PLUGIN_DIR.'/mad4b-platform/modules/operations/company-adaptive-policy-v1.php')){
            require_once WP_PLUGIN_DIR.'/mad4b-platform/modules/operations/company-adaptive-policy-v1.php';
            $results[$adaptive]=class_exists($adaptive,false)?'loaded':'provider_unavailable';
        }else $results[$adaptive]='provider_missing';
        $levels='MAD4B_Company_Package_Levels_V1';
        if(class_exists($levels,false))$results[$levels]='existing_owner';
        elseif(is_readable(__DIR__.'/native-package-commercial/mad4b-company-package-levels-v1.php')){
            require_once __DIR__.'/native-package-commercial/mad4b-company-package-levels-v1.php';
            $results[$levels]=class_exists($levels,false)?'loaded':'provider_unavailable';
        }else $results[$levels]='provider_missing';
        $selector='MAD4B_Policy_Native_Rate_Selection_V2';
        $auto=function_exists('mad4b_policy_auto_rate_select_v2');
        $hotel=function_exists('mad4b_policy_hotel_rate_select_v2');
        if(class_exists($selector,false)&&$auto&&$hotel)$results[$selector]='existing_owner';
        elseif(class_exists($selector,false)||$auto||$hotel)$results[$selector]='partial_provider_conflict';
        elseif(is_readable(__DIR__.'/native-package-commercial/mad4b-company-pricing-native-selection-v2.php')){
            require_once __DIR__.'/native-package-commercial/mad4b-company-pricing-native-selection-v2.php';
            $results[$selector]=class_exists($selector,false)&&function_exists('mad4b_policy_auto_rate_select_v2')
                &&function_exists('mad4b_policy_hotel_rate_select_v2')?'loaded':'provider_unavailable';
        }else $results[$selector]='provider_missing';
        if(class_exists($registry,false)&&class_exists($levels,false)&&
            !isset($registry::providers()[$levels::PROVIDER]))$levels::register();
        return $results;
    }
    public static function boot(): array {
        if(MAD4B_Company_Runtime_Capability_Contract_V1::runtime_mode()!=='commerce')return ['state'=>'commerce_not_selected'];
        if(did_action('init')||did_action('rest_api_init'))return ['state'=>'registration_already_completed'];
        $plan=[
            'MAD4B_Pricing_Page_Context_V1'=>static function():bool {
                if(!is_readable(__DIR__.'/native-package-commercial/000-mad4b-pricing-page-context.php'))return false;
                require_once __DIR__.'/native-package-commercial/000-mad4b-pricing-page-context.php';
                return true;
            },
            'MAD4B_Hotel_Meal_Base_Policy_V1'=>static function():bool {
                if(!is_readable(__DIR__.'/native-package-commercial/005-mad4b-hotel-meal-base-policy.php'))return false;
                require_once __DIR__.'/native-package-commercial/005-mad4b-hotel-meal-base-policy.php';
                return true;
            },
            'MAD4B_Stay_Layered_Pricing_V1'=>static function():bool {
                if(!is_readable(__DIR__.'/native-package-commercial/006-mad4b-accommodation-layered-pricing.php'))return false;
                require_once __DIR__.'/native-package-commercial/006-mad4b-accommodation-layered-pricing.php';
                return true;
            },
            'MAD4B_Geographic_Route_Registry_V1'=>static function():bool {
                if(!is_readable(__DIR__.'/native-package-commercial/mad4b-geographic-route-registry-v1.php'))return false;
                require_once __DIR__.'/native-package-commercial/mad4b-geographic-route-registry-v1.php';
                return true;
            },
            'MAD4B_Package_Company_Supplier_V1'=>static function():bool {
                if(!is_readable(__DIR__.'/native-package-commercial/mad4b-package-company-self-supplier-v1.php'))return false;
                require_once __DIR__.'/native-package-commercial/mad4b-package-company-self-supplier-v1.php';
                return true;
            },
            'MAD4B_Package_Cost_Receipt_Gate_V1'=>static function():bool {
                if(!is_readable(__DIR__.'/native-package-commercial/mad4b-package-cost-receipt-gate-v1.php'))return false;
                require_once __DIR__.'/native-package-commercial/mad4b-package-cost-receipt-gate-v1.php';
                return true;
            },
            'MAD4B_Package_Stage_Sourcing_V1'=>static function():bool {
                if(!is_readable(__DIR__.'/native-package-commercial/mad4b-package-stage-sourcing-v1.php'))return false;
                require_once __DIR__.'/native-package-commercial/mad4b-package-stage-sourcing-v1.php';
                return true;
            },
            'MAD4B_Cost_Source_Registry_V1'=>static function():bool {
                if(!is_readable(__DIR__.'/native-package-commercial/mad4b-cost-source-registry-v1.php'))return false;
                require_once __DIR__.'/native-package-commercial/mad4b-cost-source-registry-v1.php';
                return true;
            },
            'MAD4B_Tour_Pricing_Breakdown_V1'=>static function():bool {
                if(!is_readable(__DIR__.'/native-package-commercial/mad4b-tour-pricing-breakdown-v1.php'))return false;
                require_once __DIR__.'/native-package-commercial/mad4b-tour-pricing-breakdown-v1.php';
                return true;
            },
            'MAD4B_Entrance_Source_Rates_V1'=>static function():bool {
                if(!is_readable(__DIR__.'/native-package-commercial/mad4b-entrance-source-rates-v1.php'))return false;
                require_once __DIR__.'/native-package-commercial/mad4b-entrance-source-rates-v1.php';
                return true;
            },
            'MAD4B_Package_Transport_Needs_V2'=>static function():bool {
                if(!is_readable(__DIR__.'/native-package-commercial/mad4b-package-transport-needs-v2.php'))return false;
                require_once __DIR__.'/native-package-commercial/mad4b-package-transport-needs-v2.php';
                return true;
            },
            'MAD4B_Generic_Cost_Composition_V1'=>static function():bool {
                if(!is_readable(__DIR__.'/native-package-commercial/mad4b-generic-cost-composition-v1.php'))return false;
                require_once __DIR__.'/native-package-commercial/mad4b-generic-cost-composition-v1.php';
                return true;
            },
            'MAD4B_Daily_Cost_Components_V1'=>static function():bool {
                if(!is_readable(__DIR__.'/native-package-commercial/mad4b-daily-cost-components-v1.php'))return false;
                require_once __DIR__.'/native-package-commercial/mad4b-daily-cost-components-v1.php';
                return true;
            },
            'MAD4B_Guide_Service_Composition_V1'=>static function():bool {
                if(!is_readable(__DIR__.'/native-package-commercial/mad4b-guide-service-composition-v1.php'))return false;
                require_once __DIR__.'/native-package-commercial/mad4b-guide-service-composition-v1.php';
                return true;
            },
            'MAD4B_Transport_Start_Price_Roles_V1'=>static function():bool {
                if(!is_readable(__DIR__.'/native-package-commercial/mad4b-transport-start-price-roles-v1.php'))return false;
                require_once __DIR__.'/native-package-commercial/mad4b-transport-start-price-roles-v1.php';
                return true;
            },
            'MAD4B_Package_Commercial_Cost_Preflight_V1'=>static function():bool {
                if(!is_readable(__DIR__.'/native-package-commercial/mad4b-package-commercial-cost-preflight-v1.php'))return false;
                require_once __DIR__.'/native-package-commercial/mad4b-package-commercial-cost-preflight-v1.php';
                return true;
            },
            'MAD4B_Package_Supplier_Admission_V1'=>static function():bool {
                if(!is_readable(__DIR__.'/native-package-commercial/mad4b-package-supplier-admission-v1.php'))return false;
                require_once __DIR__.'/native-package-commercial/mad4b-package-supplier-admission-v1.php';
                return true;
            },
            'MAD4B_Company_Cost_Source_Admission_V1'=>static function():bool {
                if(!is_readable(__DIR__.'/native-package-commercial/mad4b-company-cost-source-admission-v1.php'))return false;
                require_once __DIR__.'/native-package-commercial/mad4b-company-cost-source-admission-v1.php';
                return true;
            },
            'MAD4B_Company_Global_Profit_V1'=>static function():bool {
                if(!is_readable(__DIR__.'/native-package-commercial/mad4b-company-global-profit-v1.php'))return false;
                require_once __DIR__.'/native-package-commercial/mad4b-company-global-profit-v1.php';
                return true;
            },
            'MAD4B_Cost_Component_Rules_V1'=>static function():bool {
                if(!is_readable(__DIR__.'/native-package-commercial/mad4b-cost-component-rules-v1.php'))return false;
                require_once __DIR__.'/native-package-commercial/mad4b-cost-component-rules-v1.php';
                return true;
            },
            'MAD4B_Entrance_Tariff_Catalog_V1'=>static function():bool {
                if(!is_readable(__DIR__.'/native-package-commercial/mad4b-entrance-tariff-catalog-v1.php'))return false;
                require_once __DIR__.'/native-package-commercial/mad4b-entrance-tariff-catalog-v1.php';
                return true;
            },
            'MAD4B_Guide_Taxonomy_Pricing_V1'=>static function():bool {
                if(!is_readable(__DIR__.'/native-package-commercial/mad4b-guide-taxonomy-pricing-v1.php'))return false;
                require_once __DIR__.'/native-package-commercial/mad4b-guide-taxonomy-pricing-v1.php';
                return true;
            },
            'MAD4B_Package_Components_Editor_Context_V1'=>static function():bool {
                if(!is_readable(__DIR__.'/native-package-commercial/mad4b-package-components-editor-context-v1.php'))return false;
                require_once __DIR__.'/native-package-commercial/mad4b-package-components-editor-context-v1.php';
                return true;
            },
            'MAD4B_Product_Cost_Review_Ledger_V1'=>static function():bool {
                if(!is_readable(__DIR__.'/native-package-commercial/mad4b-product-cost-review-ledger-v1.php'))return false;
                require_once __DIR__.'/native-package-commercial/mad4b-product-cost-review-ledger-v1.php';
                return true;
            },
            'MAD4B_Unified_Cost_Ledger_V1'=>static function():bool {
                if(!is_readable(__DIR__.'/native-package-commercial/mad4b-unified-cost-ledger-v1.php'))return false;
                require_once __DIR__.'/native-package-commercial/mad4b-unified-cost-ledger-v1.php';
                return true;
            },
            'MAD4B_Pricing_Coverage_Audit_V1'=>static function():bool {
                if(!is_readable(__DIR__.'/native-package-commercial/mad4b-pricing-coverage-audit-v1.php'))return false;
                require_once __DIR__.'/native-package-commercial/mad4b-pricing-coverage-audit-v1.php';
                if(class_exists('MAD4B_Pricing_Coverage_Audit_V1',false))MAD4B_Pricing_Coverage_Audit_V1::init();
                return true;
            },
            'MAD4B_Dynamic_Cost_Alerts_V1'=>static function():bool {
                if(!is_readable(__DIR__.'/native-package-commercial/mad4b-dynamic-cost-alerts-v1.php'))return false;
                require_once __DIR__.'/native-package-commercial/mad4b-dynamic-cost-alerts-v1.php';
                if(is_readable(__DIR__.'/native-package-commercial/mad4b-reactive-rate-cascade-v1.php')){require_once __DIR__.'/native-package-commercial/mad4b-reactive-rate-cascade-v1.php';}
                return true;
            },
            'MAD4B_Rate_Planner'=>static function():bool {
                if(!is_readable(__DIR__.'/../../legacy-mu-tree/shared-product-core/pricing/rate-planner.php'))return false;
                require_once __DIR__.'/../../legacy-mu-tree/shared-product-core/pricing/rate-planner.php';
                return true;
            },
            'MAD4B_Hotel_Nightly_Cost_Basis_V1'=>static function():bool {
                if(!is_readable(__DIR__.'/native-package-commercial/mad4b-hotel-nightly-cost-basis-v1.php'))return false;
                require_once __DIR__.'/native-package-commercial/mad4b-hotel-nightly-cost-basis-v1.php';
                return true;
            },
            'MAD4B_Package_Pricing_Lab_Readiness_V1'=>static function():bool {
                if(!is_readable(__DIR__.'/native-package-commercial/mad4b-package-pricing-lab-readiness-v1.php'))return false;
                require_once __DIR__.'/native-package-commercial/mad4b-package-pricing-lab-readiness-v1.php';
                return true;
            },
            'MAD4B_Neutral_Option_Alias_V1'=>static function():bool {
                if(!is_readable(__DIR__.'/native-package-commercial/mad4b-neutral-option-alias-v1.php'))return false;
                require_once __DIR__.'/native-package-commercial/mad4b-neutral-option-alias-v1.php';
                return true;
            },
            'MAD4B_Multi_Stage_Rate_Cost_Engine_V1'=>static function():bool {
                if(!is_readable(__DIR__.'/native-package-commercial/mad4b-multi-stage-rate-cost-engine-v1.php'))return false;
                require_once __DIR__.'/native-package-commercial/mad4b-multi-stage-rate-cost-engine-v1.php';
                return true;
            },
            'MAD4B_Package_Notes_Dynamic_Sync_V1'=>static function():bool {
                if(!is_readable(__DIR__.'/native-package-commercial/mad4b-package-notes-dynamic-sync-v1.php'))return false;
                require_once __DIR__.'/native-package-commercial/mad4b-package-notes-dynamic-sync-v1.php';
                if(class_exists('MAD4B_Package_Notes_Dynamic_Sync_V1',false))MAD4B_Package_Notes_Dynamic_Sync_V1::boot();
                return true;
            },
            'MAD4B_Itinerary_Order_Orchestrator_V1'=>static function():bool {
                if(!is_readable(__DIR__.'/native-package-commercial/mad4b-itinerary-order-orchestrator-v1.php'))return false;
                require_once __DIR__.'/native-package-commercial/mad4b-itinerary-order-orchestrator-v1.php';
                if(class_exists('MAD4B_Itinerary_Order_Orchestrator_V1',false))MAD4B_Itinerary_Order_Orchestrator_V1::boot();
                return true;
            },
            'MAD4B_Role_Gated_Staff_Notes_V1'=>static function():bool {
                if(!is_readable(__DIR__.'/native-package-commercial/mad4b-role-gated-staff-notes-v1.php'))return false;
                require_once __DIR__.'/native-package-commercial/mad4b-role-gated-staff-notes-v1.php';
                if(class_exists('MAD4B_Role_Gated_Staff_Notes_V1',false))MAD4B_Role_Gated_Staff_Notes_V1::boot();
                return true;
            },
            'MAD4B_Pricing_Workbench'=>static function():bool {
                if(!is_readable(__DIR__.'/370-mad4b-pricing-workbench.php'))return false;
                require_once __DIR__.'/370-mad4b-pricing-workbench.php';
                return true;
            },
        ];
        $results=self::bootPolicy();
        foreach($plan as $owner=>$load){
            if(class_exists($owner,false)){$results[$owner]='existing_owner';continue;}
            if($owner==='MAD4B_Stay_Layered_Pricing_V1' && function_exists('mad4b_stay_layered_price_preview_v1')){$results[$owner]='partial_provider_conflict';continue;}
            if(!$load()){$results[$owner]='provider_missing';continue;}
            $results[$owner]=class_exists($owner,false)?'loaded':'provider_unavailable';
        }
        return $results;
    }
}
