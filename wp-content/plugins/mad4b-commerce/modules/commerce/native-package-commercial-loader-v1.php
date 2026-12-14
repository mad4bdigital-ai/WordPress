<?php
/** Original commercial owners. Preserve the selected mode and explicit authority. */
defined('ABSPATH') || exit;
final class MAD4B_Native_Package_Commercial_Loader_V1 {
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
        ];
        $results=[];
        foreach($plan as $owner=>$load){
            if(class_exists($owner,false)){$results[$owner]='existing_owner';continue;}
            if($owner==='MAD4B_Stay_Layered_Pricing_V1' && function_exists('mad4b_stay_layered_price_preview_v1')){$results[$owner]='partial_provider_conflict';continue;}
            if(!$load()){$results[$owner]='provider_missing';continue;}
            $results[$owner]=class_exists($owner,false)?'loaded':'provider_unavailable';
        }
        return $results;
    }
}
