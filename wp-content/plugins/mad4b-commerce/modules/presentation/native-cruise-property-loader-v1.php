<?php
/** Select one native Cruise Property owner in either operational runtime. */
defined('ABSPATH') || exit;
final class MAD4B_Native_Cruise_Property_Loader_V1 {
    public static function boot(): string {
        $owner='MAD4B_Tour_Cruise_Property_Field_V1';
        if (class_exists($owner,false)) return 'existing_owner';
        if (!MAD4B_Company_Runtime_Capability_Contract_V1::operational_provider_fallback_enabled()) return 'runtime_not_selected';
        if (did_action('init') || did_action('rest_api_init')) return 'registration_already_completed';
        require_once __DIR__.'/native-cruise-property-owner-v1.php';
        return class_exists($owner,false) && has_action('init',[$owner,'register_meta'])===99
            ? 'loaded' : 'registration_incomplete';
    }
}
