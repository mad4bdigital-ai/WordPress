<?php
/** Load the shared Property Cruise Runs owner once, before init. */
defined('ABSPATH') || exit;
final class MAD4B_Native_Property_Cruise_Runs_Loader_V1 {
    public static function boot(): string {
        $owner='MAD4B_Property_Cruise_Runs_V1';
        if(class_exists($owner,false))return 'existing_owner';
        if(!MAD4B_Company_Runtime_Capability_Contract_V1::operational_provider_fallback_enabled())return 'runtime_not_selected';
        if(did_action('init')||did_action('rest_api_init'))return 'registration_already_completed';
        require_once __DIR__.'/native-property-cruise-runs-v1.php';
        return class_exists($owner,false)&&has_filter('jet-engine/meta-boxes/raw-fields',[$owner,'dynamicFields'])===100
            ?'loaded':'registration_incomplete';
    }
}
