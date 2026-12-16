<?php
/**
 * Plugin Name: MAD4B Safe Tour Singular Context
 * Description: Safe read-only tour detection inside JetEngine repeater item rendering.
 * Version: 1.0.0
 */
defined('ABSPATH') || exit;
if (!function_exists('mad4b_main_tour_post_v1')) {
    /** Read the original WP main query, never the mutable Listing row.
     * Reuse the Commerce context contract when it is active; Experience
     * remains usable in presentation-only mode without Commerce.
     */
    function mad4b_main_tour_post_v1(): ?WP_Post {
        if (defined('MAD4B_COMMERCE_RUNTIME_ENABLED') && MAD4B_COMMERCE_RUNTIME_ENABLED
            && function_exists('shared_presentation_primary_tour_post_v1')) {
            return shared_presentation_primary_tour_post_v1();
        }
        $q=$GLOBALS['wp_the_query']??null;
        if (!$q instanceof WP_Query || !$q->is_singular) return null;
        $obj=$q->queried_object??null;
        $id=(int)($q->queried_object_id??0);
        if (!$obj instanceof WP_Post) {
            if ($id<1) return null;
            $post=$q->post??null;
            $obj=$post instanceof WP_Post && (int)$post->ID===$id ? $post : get_post($id);
        }
        return $obj instanceof WP_Post && $obj->post_type==='tours-and-activities'
            && (int)$obj->ID>0 && ($id<1 || (int)$obj->ID===$id) ? $obj : null;
    }
}
if (!function_exists('mad4b_is_main_tour_singular')) {
    function mad4b_is_main_tour_singular(): bool {
        return mad4b_main_tour_post_v1() instanceof WP_Post;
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
