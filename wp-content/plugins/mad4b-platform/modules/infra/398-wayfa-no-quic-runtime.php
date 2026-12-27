<?php
/**
 * Plugin Name: Wayfa — No QUIC.cloud Runtime Dependency
 * Version: 1.0.0
 * Description: Stop optional QUIC.cloud cloud-work cron rescheduling while
 * image, CCSS, VPI and CDN remote services are disabled for Wayfa.
 */
defined('ABSPATH')||exit;
function wayfa_no_quic_remote_jobs($event) {
    if(!is_object($event)||!isset($event->hook))return $event;
    if(!class_exists('MAD4B_Site_Runtime_Context')||!MAD4B_Site_Runtime_Context::matches_option_host('mad4b_no_quic_hosts',false))return $event;
    static $quicHooks=[
       'litespeed_task_imgoptm_req'=>true,
       'litespeed_task_imgoptm_pull'=>true,
       'litespeed_task_ccss'=>true,
       'litespeed_task_vpi'=>true,
       'litespeed_task_ucss'=>true,
       'litespeed_task_lqip'=>true,
       'litespeed_task_guest_sync'=>true,
    ];
    // Remains reversible: native scheduling resumes if corresponding
    // QUIC features are explicitly re-enabled.
    if(isset($quicHooks[$event->hook]) &&
       (string)get_option('litespeed.conf.cdn-quic','')==='0' &&
       (string)get_option('litespeed.conf.img_optm-auto','')==='0' &&
       (string)get_option('litespeed.conf.media-vpi','')==='0' &&
       (string)get_option('litespeed.conf.optm-css_async','')==='0')return false;
    return $event;
}
add_filter('schedule_event','wayfa_no_quic_remote_jobs',100);
add_filter('schedule_single_event','wayfa_no_quic_remote_jobs',100);
