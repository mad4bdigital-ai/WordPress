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
