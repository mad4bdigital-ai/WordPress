<?php
/**
 * Module Name: Wayfa — Stable First-Paint Controls
 * Version: 1.1.0
 * Description: Initialize share rail styling before JavaScript; retain the native WPML language selector.
 */
defined('ABSPATH') || exit;
function wayfa_controls_is_site(): bool {
    static $matched=null;
    if($matched!==null)return $matched;
    // Use the canonical WordPress home option, not WPML's dynamically
    // translated home_url() inside Elementor's per-widget render hooks.
    $home=(string)get_option('home','');
    return $matched=(class_exists('MAD4B_Site_Runtime_Context')&&MAD4B_Site_Runtime_Context::matches_option_host('mad4b_first_paint_controls_hosts'));
}

/** Register the real share widget's stable presentation class BEFORE
 * Elementor prints its wrapper. The existing JS may still apply its
 * managed state and initialize sharing links, without a layout change.
 */
add_action('elementor/frontend/widget/before_render',static function($widget){
    if(!is_object($widget)||$widget->get_name()!=='jet-dropbar'||
        is_admin()||!wayfa_controls_is_site())return;
    $settings=$widget->get_settings_for_display();
    if(($settings['content_type']??null)!=='template'||
        (int)($settings['template_id']??0)!==25031)return;
    $widget->add_render_attribute('_wrapper','class','mad4b-share-rail-prestyled');
},5);

