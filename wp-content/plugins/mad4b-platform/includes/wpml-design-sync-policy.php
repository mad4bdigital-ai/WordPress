<?php
defined('ABSPATH') || exit;
/** Shared guard for 301, 305 and 349. Defaults ON, never controls cross-company operations. */
function mad4b_wpml_auto_sync_allowed_v1($source_id=0,$target_id=0) {
    if(get_option('mad4b_wpml_design_auto_sync_enabled_v1','yes')!=='yes')return false;
    foreach([(int)$source_id,(int)$target_id] as $post_id) {
        if($post_id>0&&get_post_meta($post_id,'_mad4b_wpml_auto_sync_excluded',true)==='yes')return false;
    }
    return true;
}

/** Local provider discovery: no identity, domain or deployment environment. */
function mad4b_wpml_native_available_v1():bool {
    if(!defined('ICL_SITEPRESS_VERSION')||!function_exists('has_filter'))return false;
    foreach(['wpml_default_language','wpml_post_language_details','wpml_element_trid','wpml_get_element_translations','wpml_object_id'] as $hook)
        if(has_filter($hook)===false)return false;
    $default=apply_filters('wpml_default_language',null);
    return is_string($default)&&preg_match('/^[a-z]{2,8}(?:[-_][a-z0-9]{2,8})*$/iD',$default)===1;
}
function mad4b_wpml_native_auto_sync_v1(int $source=0,int $target=0):bool {
    return mad4b_wpml_native_available_v1()
        && get_option('mad4b_wpml_design_auto_sync_enabled_v1',false)==='yes'
        && mad4b_wpml_auto_sync_allowed_v1($source,$target);
}
