<?php
/**
 * Plugin Name: MAD4B Tenant Pricing Options Parity
 * Description: Restores existing native pricing settings registration/reader in an enrolled tenant.
 * Version: 1.0.0
 */
defined('ABSPATH') || exit;
if(!class_exists('MAD4B_Tenant_Pricing_Options_Parity_V1',false)){
final class MAD4B_Tenant_Pricing_Options_Parity_V1 {
    public static function eligible():bool {
        return class_exists('MAD4B_Tenant_Service_Identity_Boundary_V1',false)
            && MAD4B_Tenant_Service_Identity_Boundary_V1::eligible();
    }
    public static function load_reader():void {
        if(function_exists('shared_product_pricing_setting')||!self::eligible())return;
        $file=(defined('WPMU_PLUGIN_DIR')?WPMU_PLUGIN_DIR:dirname(__DIR__,4).'/mu-plugins').'/shared-product-core/pricing/page-options-provider.php';
        if(!is_readable($file)){ $alt=dirname(__DIR__,2).'/legacy-mu-tree/shared-product-core/pricing/page-options-provider.php'; if(is_readable($alt)) $file=$alt; }
        if(is_file($file)&&is_readable($file))require_once $file;
    }
    /** Exact source controls only. Does not set values or change quote decisions. */
    public static function fields(array $fields,$page):array {
        if(!is_object($page) || !self::eligible())return $fields;
        // Resolve the unique stored pricing definition through its original reader.
        // Do not instantiate a JetEngine factory or replay registration filters.
        self::load_reader();
        if(!function_exists('shared_product_pricing_options_page'))return $fields;
        $native=shared_product_pricing_options_page();
        $slug=is_array($native)?($native['slug']??null):null;
        if(!is_string($slug)||!preg_match('/^[a-zA-Z0-9_-]+$/D',$slug)
            ||($page->slug??null)!==$slug)return $fields;
        foreach($fields as $key=>$field){
            if($key==='booking_fulfillment_mode'||(is_array($field)&&($field['name']??null)==='booking_fulfillment_mode'))return $fields;
        }
        $item=[
            'type'=>'select','object_type'=>'field','field_layout'=>'inline',
            'name'=>'booking_fulfillment_mode','hide_field_name'=>false,
            'element'=>'control','title'=>'Booking fulfillment mode','class'=>'',
            'description'=>'Global booking intent policy. Inquiry only, Request to Book, or Instant Booking. Effective Request/Instant additionally require Enable live booking ON, schedule eligibility, and original checkout readiness. Tour/Rate overrides inherit this default. Independent of dynamic pricing and stay price policy.',
            'options'=>[
                'inquiry_only'=>'Inquiry only',
                'request_to_book'=>'Request to Book (confirmation required)',
                'instant_booking'=>'Instant Booking (subject to eligibility)',
            ],
        ];
        $out=[];
        $list=array_is_list($fields);$added=false;
        foreach($fields as $key=>$value){
            if($list)$out[]=$value;else $out[$key]=$value;
            if(!$added&&($key==='booking_enabled'||(is_array($value)&&($value['name']??null)==='booking_enabled'))){
                if($list)$out[]=$item;else $out['booking_fulfillment_mode']=$item;
                $added=true;
            }
        }
        if(!$added){if($list)$out[]=$item;else $out['booking_fulfillment_mode']=$item;}
        return $out;
    }
    public static function boot():void {
        add_action('plugins_loaded',[__CLASS__,'load_reader'],5);
        add_filter('jet-engine/options-pages/raw-fields',[__CLASS__,'fields'],12,2);
    }
}
MAD4B_Tenant_Pricing_Options_Parity_V1::boot();
}
