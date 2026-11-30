<?php
/** Read-only, CLI-invoked discovery. No registered remote action or mutation. */
defined('ABSPATH') || exit;
function mad4b_pricing_writer_inventory_v1(): array {
    $out=['contract'=>'travel.pricing-writer-inventory.v1','state'=>'UNVERIFIED',
        'site_slug'=>null,'native_factory_observed'=>false,'rest_exposed_fields'=>[],
        'definition_mutation_routes'=>[],'settings_mutation_route_observed'=>false,
        'admin_save_callback_registered'=>false,'wp_cron_disabled'=>null,
        'external_object_cache'=>null,'maintenance'=>null,
        'writer_quiescence_verified'=>false,'authorization_issued'=>false,'mutation_performed'=>false];
    if(!function_exists('shared_product_pricing_options_page')||!function_exists('jet_engine'))return $out;
    $page=shared_product_pricing_options_page();
    $slug=$page['slug']??null;
    if(!is_string($slug)||!preg_match('/^[a-zA-Z0-9_-]+$/D',$slug))return $out;
    $factory=jet_engine()->options_pages->registered_pages[$slug]??null;
    if(!($factory instanceof Jet_Engine_Options_Page_Factory)||$factory->slug!==$slug
        ||($factory->page['slug']??null)!==$slug||!is_array($factory->show_in_rest))return $out;
    $out['site_slug']=$slug;$out['native_factory_observed']=true;
    $names=[];
    foreach($factory->show_in_rest as $field){
        $name=$field['name']??null;
        if(!is_string($name)||!preg_match('/^[a-zA-Z0-9_-]+$/D',$name)||isset($names[$name]))return $out;
        $names[$name]=true;
    }
    $out['rest_exposed_fields']=array_keys($names);sort($out['rest_exposed_fields']);
    foreach(rest_get_server()->get_routes() as $route=>$handlers){
        if(!is_string($route)||!is_array($handlers))continue;
        $definition_route=preg_match('~^/jet-engine/[^/]+/(?:add|edit|delete)-options-page(?:/|$)~D',$route)===1;
        if(!$definition_route&&$route!=='/wp/v2/settings')continue;
        $verbs=[];
        foreach($handlers as $handler){
            if(!is_array($handler)||!is_array($handler['methods']??null))continue;
            foreach(['POST','PUT','PATCH','DELETE'] as $verb)
                if(($handler['methods'][$verb]??false)===true)$verbs[$verb]=true;
        }
        if(!$verbs)continue;
        if($definition_route)$out['definition_mutation_routes'][$route]=array_keys($verbs);
        else $out['settings_mutation_route_observed']=true;
    }
    ksort($out['definition_mutation_routes']);
    $out['admin_save_callback_registered']=has_action('admin_init',[$factory,'save'])!==false;
    $out['wp_cron_disabled']=defined('DISABLE_WP_CRON')&&DISABLE_WP_CRON;
    $out['external_object_cache']=wp_using_ext_object_cache();
    if(class_exists('MAD4B_SCP_Runtime_Maintenance_Lease',false)){
        $s=MAD4B_SCP_Runtime_Maintenance_Lease::preflight('pricing_namespace_observation');
        if(is_array($s))$out['maintenance']=array_intersect_key($s,array_flip(
            ['contract','classification','active','safe_to_acquire','active_fence_count','read_only','mutation_performed']));
    }
    // CLI registration is a context-specific observation, not proof of absence
    // of admin or other writers. REST permissions remain owned by the vendor.
    $out['state']='OBSERVED_SURFACES_ONLY';
    $out['unverified_writer_families']=['in_flight_http','wp_cli','wp_cron','central_executor','direct_database'];
    return $out;
}
