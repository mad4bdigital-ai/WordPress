<?php
/** Native owner selection for the existing Rate language policy. */
defined('ABSPATH') || exit;
final class MAD4B_Native_Rate_Language_Loader_V1 {
    private static string $status='not_started';
    public static function boot():void {
        if(class_exists('MAD4B_Tour_Rate_Language_Policy_V1',false)){
            self::$status='existing_owner';return;
        }
        if(MAD4B_Company_Runtime_Capability_Contract_V1::runtime_mode()!=='commerce'){
            self::$status='inactive_mode';return;
        }
        foreach(['init','admin_init','rest_api_init','elementor/frontend/init'] as $hook){
            if(did_action($hook)){self::$status='registration_already_completed';return;}
        }
        $file=dirname(__DIR__).'/compat/tour-rate-language-policy.php';
        if(!is_file($file)||!is_readable($file)){
            self::$status='file_missing';return;
        }
        require_once $file;
        self::$status=class_exists('MAD4B_Tour_Rate_Language_Policy_V1',false)
            ?'loaded':'symbol_missing_after_load';
    }
    public static function status():string{return self::$status;}
}
