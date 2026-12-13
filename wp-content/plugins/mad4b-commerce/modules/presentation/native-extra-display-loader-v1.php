<?php
/** Select the original Extra display owner without requiring the legacy MU router. */
defined('ABSPATH') || exit;
final class MAD4B_Native_Extra_Display_Loader_V1 {
    private static string $status='not_started';
    public static function boot():void {
        if(MAD4B_Company_Runtime_Capability_Contract_V1::runtime_mode()!=='commerce'){
            self::$status='inactive_mode';return;
        }
        $helper=function_exists('mad4b_shared_extra_locale_value_v1');
        $shortcode=shortcode_exists('extra_options_field');
        if($helper && $shortcode){self::$status='existing_owner';return;}
        if($helper || $shortcode){self::$status='partial_owner_hold';return;}
        foreach(['init','admin_init','rest_api_init','elementor/frontend/init'] as $hook){
            if(did_action($hook)){self::$status='registration_already_completed';return;}
        }
        $file=dirname(__DIR__).'/compat/shared-extra-display-mode.php';
        if(!is_file($file)||!is_readable($file)){
            self::$status='file_missing';return;
        }
        require_once $file;
        self::$status=function_exists('mad4b_shared_extra_locale_value_v1') && shortcode_exists('extra_options_field')
            ?'loaded':'owner_missing_after_load';
    }
    public static function status():string{return self::$status;}
}
