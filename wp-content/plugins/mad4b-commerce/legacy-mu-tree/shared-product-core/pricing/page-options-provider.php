<?php
/** Reusable JetEngine Options Page provider. No website-specific slugs or prefixes. */
if (!defined('ABSPATH')) exit;
function shared_product_pricing_options_page() {
    if (!function_exists('jet_engine') || !isset(jet_engine()->options_pages->data)) return null;
    $matches=[];
    foreach ((array) jet_engine()->options_pages->data->get_items() as $page) {
        $fields=maybe_unserialize($page['meta_fields']??[]);
        if (!is_array($fields)) continue;
        $names=array_column($fields,'name');
        if (in_array('tax_percent',$names,true) && in_array('service_fee_percent',$names,true)
            && in_array('pricing_engine_enabled',$names,true)) $matches[]=$page;
    }
    return count($matches)===1?$matches[0]:null;
}
function shared_product_pricing_setting($key) {
    $allowed=['tax_percent','service_fee_percent','default_currency','pricing_engine_enabled','booking_enabled','require_availability','stop_sale_global','quote_ttl_minutes'];
    if (!in_array($key,$allowed,true)) return new WP_Error('setting_not_allowed');
    $page=shared_product_pricing_options_page();
    if (!$page) return new WP_Error('pricing_page_missing_or_ambiguous');
    $args=maybe_unserialize($page['args']??[]);
    $slug=$page['slug'];
    $separate=($args['storage_type']??'')==='separate';
    $option_key=$separate ? (!empty($args['option_prefix'])?$slug.'_'.$key:$key) : $slug;
    $sentinel='__shared_product_option_not_set__';
    $stored=get_option($option_key,$sentinel);
    $value=$separate?$stored:(is_array($stored)?($stored[$key]??$sentinel):$sentinel);
    if ($value===$sentinel || $value===null || $value==='') return new WP_Error('pricing_setting_not_configured');
    if (in_array($key,['tax_percent','service_fee_percent'],true)) {
        if (!is_numeric($value) || !is_finite((float)$value) || (float)$value<0 || (float)$value>100) return new WP_Error('invalid_percentage');
        return (float)$value;
    }
    if ($key==='quote_ttl_minutes') {
        if(!is_numeric($value)|| (int)$value<1 || (int)$value>1440) return new WP_Error('invalid_ttl');
        return (int)$value;
    }
    if ($key==='default_currency') {
        if(!is_string($value) || !preg_match('/^[A-Z]{3}$/D',strtoupper($value)))return new WP_Error('invalid_currency');
        return strtoupper($value);
    }
    return in_array($value,['1',1,true,'true','on'],true);
}

/** Observe the already constructed native factory, never instantiate one or replay hooks.
 * Stored definition is used only before the registered factory is available.
 * A conflicting registered factory is not silently replaced by stored data.
 */
function shared_product_pricing_field_inventory_v1(): ?array {
    $page=shared_product_pricing_options_page();
    if(!is_array($page))return null;
    $slug=$page['slug']??null;
    $args=maybe_unserialize($page['args']??[]);
    $stored=maybe_unserialize($page['meta_fields']??[]);
    if(!is_string($slug)||!preg_match('/^[a-zA-Z0-9_-]+$/D',$slug)
        ||!is_array($args)||!is_array($stored))return null;
    $names_of=static function($fields): ?array {
        if(!is_array($fields))return null;
        $names=[];
        foreach($fields as $field){
            if(!is_array($field))return null;
            $name=$field['name']??null;
            // Layout elements without a storage name are not option keys.
            if($name===null||$name==='')continue;
            if(!is_string($name)||!preg_match('/^[a-zA-Z0-9_-]+$/D',$name)
                ||isset($names[$name]))return null;
            $names[$name]=true;
        }
        return array_keys($names);
    };
    $stored_names=$names_of($stored);
    if($stored_names===null)return null;
    $storage=$args['storage_type']??'default';
    if(!in_array($storage,['default','single','separate'],true))return null;
    $storage=$storage==='separate'?'separate':'default';
    $prefix=!empty($args['option_prefix']);
    $effective=$stored_names;$state='stored_definition_only';
    $registered=jet_engine()->options_pages->registered_pages??[];
    if(!is_array($registered))return null;
    if(array_key_exists($slug,$registered)){
        $factory=$registered[$slug];
        if(!($factory instanceof Jet_Engine_Options_Page_Factory)
            ||$factory->slug!==$slug||($factory->page['slug']??null)!==$slug
            ||$factory->storage_type!==$storage
            ||!empty($factory->page['option_prefix'])!==$prefix)return null;
        $effective=$names_of($factory->meta_box??null);
        if($effective===null)return null;
        $state='native_runtime_observed';
    }
    if(array_diff(['tax_percent','service_fee_percent','pricing_engine_enabled'],$effective))return null;
    return ['contract'=>'travel.pricing-field-inventory.v1','state'=>$state,
        'slug'=>$slug,'storage_type'=>$storage,'option_prefix'=>$prefix,
        'stored_names'=>$stored_names,'effective_names'=>$effective,
        'runtime_added_names'=>array_values(array_diff($effective,$stored_names)),
        'runtime_removed_names'=>array_values(array_diff($stored_names,$effective)),
        'mutation_performed'=>false];
}

/** Read-only raw projection from the registered page, without writing options.
 * Restricted to the existing public pricing control fields, not arbitrary options.
 */
function shared_product_pricing_controls_raw_v1(): array {
    $keys=['pricing_engine_enabled','booking_enabled','price_formula_version','tour_formula',
        'property_formula','transport_formula','default_currency','tax_percent','service_fee_percent',
        'minimum_booking_lead_hours','quote_ttl_minutes','require_availability','allow_manual_overrides','stop_sale_global'];
    $out=array_fill_keys($keys,null);
    $inventory=shared_product_pricing_field_inventory_v1();
    if($inventory===null)return $out;
    $slug=$inventory['slug'];$names=$inventory['effective_names'];
    $separate=$inventory['storage_type']==='separate';
    $group=$separate?null:get_option($slug,null);
    foreach($keys as $key){
        if(!in_array($key,$names,true))continue;
        $out[$key]=$separate?get_option($inventory['option_prefix']?$slug.'_'.$key:$key,null)
            :(is_array($group)&&array_key_exists($key,$group)?$group[$key]:null);
    }
    return $out;
}

/** Read only the existing selling/fulfillment policy family from the native storage.
 * Runtime-added fields have known logical roles even before factory registration.
 * An ambiguous definition is not an invitation to read the legacy namespace.
 */
function shared_product_pricing_policy_observation_v1(string $key,$default=''): array {
    $known=['default_currency','booking_fulfillment_mode','component_sale_unit_default',
        'component_sale_unit_tour','component_sale_unit_cruise_tour','component_sale_unit_activity',
        'component_sale_unit_extra_trip','component_sale_unit_accommodation',
        'component_sale_unit_transport','component_sale_unit_guide','component_sale_unit_woocommerce'];
    $inventory=shared_product_pricing_field_inventory_v1();
    if($inventory===null)return ['state'=>'unverified','source'=>null,'value'=>$default];
    if(!in_array($key,$known,true) && !(preg_match('/^component_sale_unit_[a-z0-9_-]+$/D',$key)
        && in_array($key,$inventory['effective_names'],true)))
        return ['state'=>'unregistered','source'=>null,'value'=>$default];
    $slug=$inventory['slug'];
    $separate=$inventory['storage_type']==='separate';
    $physical=$separate?($inventory['option_prefix']?$slug.'_'.$key:$key):$slug;
    $stored=get_option($physical,$default);
    $value=$separate?$stored:(is_array($stored)&&array_key_exists($key,$stored)?$stored[$key]:$default);
    return ['state'=>'observed','source'=>$physical,'value'=>$value];
}
