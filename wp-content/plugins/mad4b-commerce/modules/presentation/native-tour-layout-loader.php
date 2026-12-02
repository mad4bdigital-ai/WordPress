<?php
/** Independent local presentation owner for existing Tour Layout settings. */
defined('ABSPATH') || exit;
final class MAD4B_Native_Tour_Layout_Loader_V1 {
    private static string $status='not_started';
    public static function boot():void {
        if(class_exists('MAD4B_Tour_Layout_Control_V1',false)){
            self::$status='existing_owner';return;
        }
        if(did_action('admin_init') || did_action('elementor/frontend/init')){
            self::$status='registration_already_completed';return;
        }
        $file=dirname(__DIR__).'/compat/tour-content-layout-control.php';
        if(!is_file($file)||!is_readable($file)){
            self::$status='file_missing';return;
        }
        require_once $file;
        self::$status=class_exists('MAD4B_Tour_Layout_Control_V1',false)
            ?'loaded':'symbol_missing_after_load';
    }
    public static function status():string{return self::$status;}
}
