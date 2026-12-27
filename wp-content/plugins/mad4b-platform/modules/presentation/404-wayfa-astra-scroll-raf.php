<?php
/**
 * Plugin Name: Wayfa — Astra Scroll-to-Top RAF Optimization
 * Description: Keep Astra navigation; replace its scroll-to-top layout reads with batched scroll state.
 * Version: 1.0.0
 */
defined('ABSPATH') || exit;

function wayfa_astra_scroll_raf_eligible(): bool {
    if (is_admin() || wp_doing_ajax() || is_preview()) {
        return false;
    }
    return class_exists('MAD4B_Site_Runtime_Context') && MAD4B_Site_Runtime_Context::matches_option_host('mad4b_astra_scroll_raf_hosts', false);
}

/**
 * Official Astra localization hook. Prevent the original scroll observer
 * from repeatedly invoking getComputedStyle() and offsetHeight after mutations.
 * The DOM markup and the rest of Astra frontend JS stay unchanged.
 */
add_filter('astra_theme_js_localize', static function ($settings) {
    if (!wayfa_astra_scroll_raf_eligible() || !is_array($settings)
        || empty($settings['is_scroll_to_top'])) {
        return $settings;
    }
    $settings['is_scroll_to_top'] = false;
    return $settings;
}, 100);

/* Execute immediately after Astra JS. No resizing/layout reads on scroll. */
add_action('wp_enqueue_scripts', static function () {
    if (!wayfa_astra_scroll_raf_eligible()) {
        return;
    }
    $script = <<<'JS'
(function(){
"use strict";
function init(){
    var button=document.getElementById('ast-scroll-top');
    if(!button || button.dataset.wayfaScrollRafReady === '1')return;
    button.dataset.wayfaScrollRafReady='1';
    var devices=button.dataset.onDevices||'both';
    var media=window.matchMedia('(max-width: 768px)');
    var active=false;
    var queued=false;
    function paint(){
        queued=false;
        var allowed=devices==='both'||(devices==='mobile'?media.matches:!media.matches);
        var shouldShow=allowed && window.scrollY>300;
        if(active===shouldShow)return;
        active=shouldShow;
        button.style.display=shouldShow?'block':'none';
    }
    function schedule(){
        if(queued)return;
        queued=true;
        requestAnimationFrame(paint);
    }
    window.addEventListener('scroll',schedule,{passive:true});
    if(typeof media.addEventListener==='function'){
        media.addEventListener('change',schedule);
    }else if(typeof media.addListener==='function'){
        media.addListener(schedule);
    }
    function goTop(event){
        event.preventDefault();
        window.scrollTo({
          top:0,left:0,
          behavior:window.matchMedia('(prefers-reduced-motion: reduce)').matches?'auto':'smooth'
        });
    }
    button.addEventListener('click',goTop);
    button.addEventListener('keydown',function(event){
        if(event.key==='Enter')goTop(event);
    });
    schedule();
}
if(document.readyState==='loading'){
    document.addEventListener('DOMContentLoaded',init,{once:true});
}else{
    init();
}
})();
JS;
    wp_add_inline_script('astra-theme-js', $script, 'after');
}, 100);
