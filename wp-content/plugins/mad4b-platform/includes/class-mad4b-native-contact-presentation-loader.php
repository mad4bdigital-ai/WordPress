<?php
/** Company-local public presentation only; no form submission or mail owner. */
defined('ABSPATH') || exit;
final class MAD4B_Native_Contact_Presentation_Loader_V1 {
    private static string $status='not_started';
    public static function boot():void {
        if(class_exists('MAD4B_Contact_Premium_Fields',false)){
            self::$status='existing_owner';return;
        }
        if(did_action('init')){
            self::$status='registration_already_completed';return;
        }
        foreach(['mad4b_contact_copy','mad4b_contact_media','mad4b_contact_benefit'] as $tag)
            if(shortcode_exists($tag)){self::$status='partial_existing_owner';return;}
        $file=dirname(__DIR__).'/modules/presentation/contact/premium-fields.php';
        if(!is_readable($file)){self::$status='file_missing';return;}
        require_once $file;
        self::$status=class_exists('MAD4B_Contact_Premium_Fields',false)
            ?'loaded':'symbol_missing_after_load';
    }
    public static function status():string{return self::$status;}
}
