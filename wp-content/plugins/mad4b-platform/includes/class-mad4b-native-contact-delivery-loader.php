<?php
/** Native owner for the existing company contact form contract. */
defined('ABSPATH')||exit;
final class MAD4B_Native_Contact_Delivery_Loader_V1 {
    private static string $status='not_started';
    public static function boot():void {
        if(class_exists('MAD4B_Company_Contact_Delivery',false)){
            self::$status='existing_owner';return;
        }
        if(did_action('init')){
            self::$status='registration_already_completed';return;
        }
        if(shortcode_exists('mad4b_contact_form')){
            self::$status='existing_shortcode_owner';return;
        }
        $file=dirname(__DIR__).'/modules/presentation/contact/form-delivery.php';
        if(!is_readable($file)){self::$status='file_missing';return;}
        require_once $file;
        self::$status=class_exists('MAD4B_Company_Contact_Delivery',false)
            ?'loaded':'symbol_missing_after_load';
    }
    public static function status():string{return self::$status;}
}
