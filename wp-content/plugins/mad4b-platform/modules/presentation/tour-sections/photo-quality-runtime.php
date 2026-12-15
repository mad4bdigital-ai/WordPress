<?php
/** Native Photo Quality runtime. Loaded only when Platform owns the class. */
defined('ABSPATH') || exit;

// Inherit existing recurrence; new recurring scans require site policy.
// The filter governs scheduling, not cancellation of existing events.
function mad4b_native_photo_quality_scheduling_enabled(): bool {
    return (bool) apply_filters('mad4b/tour_photo_quality/scheduling_enabled',
        (bool) wp_get_schedule('mad4b_tour_photo_quality_scan'));
}

add_filter('mad4b/content_readiness/external_issues',[MAD4B_Tour_Photo_Quality_V1::class,'issues'],26,2);
add_action('mad4b_tour_photo_quality_scan',[MAD4B_Tour_Photo_Quality_V1::class,'scheduled']);
add_action('mad4b_tour_photo_quality_scan_one',[MAD4B_Tour_Photo_Quality_V1::class,'scheduled_one']);
$mad4b_photo_quality_meta_changed=static function($meta_id,$post_id,$key,$value){
    if(!mad4b_native_photo_quality_scheduling_enabled())return;
    if(!in_array((string)$key,['gallery','image_vertical','_thumbnail_id',
        '_mad4b_media_focal_points_v1','mad4b_media_frame_focus_v2','_mad4b_media_subject_evidence_v1',
        '_mad4b_tour_media_association_v1'],true)
        && !preg_match('/^grid_image_[a-zA-Z0-9_]{1,80}$/D',(string)$key))return;
    if(get_post_type((int)$post_id)!=='tours-and-activities')return;
    if(!wp_next_scheduled('mad4b_tour_photo_quality_scan_one',[(int)$post_id]))
        wp_schedule_single_event(time()+20,'mad4b_tour_photo_quality_scan_one',[(int)$post_id]);
};
foreach(['added_post_meta','updated_post_meta','deleted_post_meta'] as $meta_hook)
    add_action($meta_hook,$mad4b_photo_quality_meta_changed,30,4);
add_filter('cron_schedules',static function($schedules){
    $schedules['mad4b_photo_quality_hourly']=['interval'=>3600,'display'=>'MAD4B Photo Quality hourly'];
    $schedules['mad4b_photo_quality_quarter_hour']=['interval'=>900,'display'=>'MAD4B Photo Quality 15 min'];
    $schedules['mad4b_photo_quality_five_minutes']=['interval'=>300,'display'=>'MAD4B Photo Quality 5 min'];
    return $schedules;
});
add_action('admin_init',static function(){
    if(mad4b_native_photo_quality_scheduling_enabled())
        MAD4B_Tour_Photo_Quality_V1::ensure_scan_schedule();
});
add_action('transition_post_status',static function($new,$old,$post){
    if(!$post instanceof WP_Post || $post->post_type!=='tours-and-activities'
        || $new===$old || ($old!=='publish'&&$new!=='publish'))return;
    if(mad4b_native_photo_quality_scheduling_enabled())
        MAD4B_Tour_Photo_Quality_V1::ensure_scan_schedule();
    if($new==='publish'){
        if(!mad4b_native_photo_quality_scheduling_enabled())return;
        if(!wp_next_scheduled('mad4b_tour_photo_quality_scan_one',[(int)$post->ID]))
            wp_schedule_single_event(time()+20,'mad4b_tour_photo_quality_scan_one',[(int)$post->ID]);
    }else{
        // Remove retired tours from the live alert index, without deleting
        // their media or editorial evidence.
        $state=get_option(MAD4B_Tour_Photo_Quality_V1::OPTION,[]);
        if(is_array($state)&&isset($state['tours'][$post->ID])){
            unset($state['tours'][$post->ID]);
            update_option(MAD4B_Tour_Photo_Quality_V1::OPTION,$state,false);
        }
    }
},30,3);

if(defined('WP_CLI')&&WP_CLI)WP_CLI::add_command('mad4b tour-photo-quality',[MAD4B_Tour_Photo_Quality_V1::class,'cli']);
