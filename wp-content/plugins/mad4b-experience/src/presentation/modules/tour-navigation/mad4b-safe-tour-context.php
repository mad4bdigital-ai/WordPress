<?php
/**
 * Plugin Name: MAD4B Safe Tour Singular Context
 * Description: Safe read-only tour detection inside JetEngine repeater item rendering.
 * Version: 1.0.0
 */
defined('ABSPATH') || exit;
if (!function_exists('mad4b_is_main_tour_singular')) {
    function mad4b_is_main_tour_singular(): bool {
        if (!is_singular()) return false;
        $obj=get_queried_object();
        return $obj instanceof WP_Post && $obj->post_type==='tours-and-activities';
    }
}

if (!function_exists('mad4b_native_asset_v1')) {
    function mad4b_native_asset_v1(string $name): ?array {
        // Only relative asset paths; no traversal, external URLs or dot segments.
        if (!preg_match('~^[a-zA-Z0-9][a-zA-Z0-9._-]*(?:/[a-zA-Z0-9][a-zA-Z0-9._-]*)*$~D',$name)) return null;
        $roots=[
            [__DIR__.'/assets/',content_url('plugins/mad4b-experience/src/presentation/modules/tour-navigation/assets/')],
            [WP_CONTENT_DIR.'/plugins/mad4b-platform/legacy-mu-tree/assets/',content_url('plugins/mad4b-platform/legacy-mu-tree/assets/')],
            [WPMU_PLUGIN_DIR.'/assets/',content_url('mu-plugins/assets/')]
        ];
        foreach($roots as [$dir,$url]) {
            if(is_file($dir.$name)&&is_readable($dir.$name))return ['path'=>$dir.$name,'url'=>$url.$name];
        }
        return null;
    }
}

if (!function_exists('mad4b_native_navigation_asset_v1')) {
    function mad4b_native_navigation_asset_v1(string $name): ?array {
        if (!preg_match('/^[a-zA-Z0-9._-]+$/D',$name)) return null;
        return mad4b_native_asset_v1($name);
    }
}
