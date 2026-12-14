<?php
/** Reuse original cruise providers; never activate a second owner or a commercial grant. */
defined('ABSPATH') || exit;
final class MAD4B_Native_Cruise_Commercial_Dependencies_Loader_V1 {
    public static function boot(): array {
        if(!MAD4B_Company_Runtime_Capability_Contract_V1::operational_provider_fallback_enabled())return ['state'=>'runtime_not_selected'];
        if(did_action('init')||did_action('rest_api_init'))return ['state'=>'registration_already_completed'];
        $plan=[
            'MAD4B_Cruise_Program_Composer_V1'=>static function():bool {
                if(!is_readable(__DIR__.'/native-cruise-program-composer-v1.php'))return false;
                require_once __DIR__.'/native-cruise-program-composer-v1.php';
                return true;
            },
            'MAD4B_Nile_Program_First_Editor_V1'=>static function():bool {
                if(!is_readable(__DIR__.'/native-nile-program-first-editor-v1.php'))return false;
                require_once __DIR__.'/native-nile-program-first-editor-v1.php';
                return true;
            },
            'MAD4B_Package_Stage_Rate_Guard_V1'=>static function():bool {
                if(!is_readable(__DIR__.'/../../legacy-mu-tree/shared-product-core/pricing/package-stage-rate-guard-v1.php'))return false;
                require_once __DIR__.'/../../legacy-mu-tree/shared-product-core/pricing/package-stage-rate-guard-v1.php';
                return true;
            },
            'MAD4B_Cruise_Price_Source_Fallback_V1'=>static function():bool {
                if(!is_readable(__DIR__.'/native-cruise-price-source-fallback-v1.php'))return false;
                require_once __DIR__.'/native-cruise-price-source-fallback-v1.php';
                return true;
            },
        ];
        $results=[];
        foreach($plan as $owner=>$load){
            if(class_exists($owner,false)){$results[$owner]='existing_owner';continue;}
            if(!$load()){$results[$owner]='provider_missing';continue;}
            $results[$owner]=class_exists($owner,false)?'loaded':'provider_unavailable';
        }
        return $results;
    }
}
