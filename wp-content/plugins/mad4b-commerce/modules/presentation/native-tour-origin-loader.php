<?php
/** Native registration of the existing tour-origin save callback; no writes at boot. */
defined('ABSPATH') || exit;
final class MAD4B_Native_Tour_Origin_Loader_V1 {
    public static function boot(): string {
        if (defined('TK_TOUR_ORIGIN_SYNC_ENABLED') && !TK_TOUR_ORIGIN_SYNC_ENABLED) return 'module_disabled';
        $owner=MAD4B_Company_Runtime_Capability_Contract_V1::compatibility_owner_observations()['tour_origin_sync'];
        if (in_array($owner['state'], ['partial','mixed'], true)) return 'partial_existing_owner';
        if ($owner['state'] !== 'absent') {
            $hook='save_post_'.tk_tour_origin_sync_post_type();
            return has_action($hook,'tk_tour_origin_sync_save')===20?'existing_owner':'existing_owner_hook_mismatch';
        }
        if ($owner['legacy_file_included'] || $owner['native_file_included']) return 'included_owner_unavailable';
        if (!MAD4B_Company_Runtime_Capability_Contract_V1::operational_provider_fallback_enabled()) return 'runtime_not_selected';
        // The legacy router may still register its original provider later.
        if (class_exists('MAD4B_MU_File_Resolver_V1',false)) return 'legacy_router_present';
        $type=defined('TK_TOUR_ORIGIN_SYNC_POST_TYPE')?(string)TK_TOUR_ORIGIN_SYNC_POST_TYPE:'tours-and-activities';
        $hook='save_post_'.$type;
        if (did_action('init') || did_action('save_post') || did_action($hook)) return 'registration_already_completed';
        if (has_action($hook,'tk_tour_origin_sync_save')!==false) return 'existing_owner_hook_mismatch';
        $file=dirname(__DIR__).'/commerce/tour-origin-sync.php';
        if (!is_readable($file)) return 'file_missing';
        require_once $file;
        return function_exists('tk_tour_origin_sync_save') && has_action($hook,'tk_tour_origin_sync_save')===20
            ? 'loaded' : 'registration_incomplete';
    }
}
