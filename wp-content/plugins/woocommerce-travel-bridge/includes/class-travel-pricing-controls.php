<?php
defined('ABSPATH') || exit;
/** Read raw values from the one native registered pricing options definition. */
final class Travel_Pricing_Controls {
    private const SIGNATURE=['tax_percent','service_fee_percent','pricing_engine_enabled'];
    private const FIELDS=['pricing_engine_enabled','booking_enabled','price_formula_version','tour_formula',
        'property_formula','transport_formula','default_currency','tax_percent','service_fee_percent',
        'minimum_booking_lead_hours','quote_ttl_minutes','require_availability','allow_manual_overrides','stop_sale_global'];

    private static function page() {
        // Reuse the installed shared provider when it is available; otherwise
        // discover the identical native definition, not another options store.
        if(function_exists('shared_product_pricing_options_page'))return shared_product_pricing_options_page();
        if(!function_exists('jet_engine')||!isset(jet_engine()->options_pages->data))return null;
        $matches=[];
        foreach((array)jet_engine()->options_pages->data->get_items() as $page){
            if(!is_array($page))continue;
            $fields=maybe_unserialize($page['meta_fields']??[]);
            if(is_array($fields)&&!array_diff(self::SIGNATURE,array_column($fields,'name')))$matches[]=$page;
        }
        return count($matches)===1?$matches[0]:null;
    }

    public static function controls(): array {
        if(function_exists('shared_product_pricing_controls_raw_v1'))return shared_product_pricing_controls_raw_v1();
        $out=array_fill_keys(self::FIELDS,null);
        $page=self::page();
        if(!is_array($page))return $out;
        $slug=$page['slug']??null;
        $args=maybe_unserialize($page['args']??[]);
        $fields=maybe_unserialize($page['meta_fields']??[]);
        if(!is_string($slug)||!preg_match('/^[a-zA-Z0-9_-]+$/D',$slug)
            ||!is_array($args)||!is_array($fields))return $out;
        $names=array_column($fields,'name');
        if(array_diff(self::SIGNATURE,$names)||count($names)!==count(array_unique($names)))return $out;
        $separate=($args['storage_type']??'')==='separate';
        $group=$separate?null:get_option($slug,null);
        foreach(self::FIELDS as $key){
            if(!in_array($key,$names,true))continue;
            $out[$key]=$separate?get_option(!empty($args['option_prefix'])?$slug.'_'.$key:$key,null)
                :(is_array($group)&&array_key_exists($key,$group)?$group[$key]:null);
        }
        return $out;
    }
}
