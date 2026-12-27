<?php
/**
 * Plugin Name: Wayfa — Data-Driven Visibility
 * Version: 1.1.0
 * Description: Only show dynamic home sections with real rendered results; hide Need Help unless support URLs are configured. Empty sections return automatically when data arrives.
 */
defined('ABSPATH') || exit;

function wayfa_visibility_company(): bool {
    static $is_wayfa=null;
    if($is_wayfa!==null)return $is_wayfa;
    // Raw configured home is stable for this company. Avoid repeatedly calling
    // home_url(), which runs WPML language filters for EVERY Elementor element.
    $configured=(string)get_option('home','');
    return $is_wayfa=(class_exists('MAD4B_Site_Runtime_Context',false)&&MAD4B_Site_Runtime_Context::matches_option_host('mad4b_dynamic_visibility_hosts'));
}
function wayfa_visibility_editing(): bool {
    try {
        return class_exists('Elementor\Plugin') &&
            \Elementor\Plugin::$instance->editor->is_edit_mode();
    } catch (\Throwable $e) {
        return false;
    }
}
function wayfa_visibility_home(): bool {
    return is_page([35138,43775]) || is_front_page();
}
/** Inspect actual server-rendered card markup, not misleading taxonomy counts. */
function wayfa_visibility_has_results(string $html): bool {
    if(preg_match('~<[^>]+\bclass=(["\x27])[^"\x27]*\bjet-listing-grid__item\b[^"\x27]*\1~is',$html))return true;
    if(preg_match('~<[^>]+\bclass=(["\x27])[^"\x27]*\belementor-post\b[^"\x27]*\1~is',$html))return true;
    if(preg_match('~<article\b[^>]+\bclass=(["\x27])[^"\x27]*\bpost\b[^"\x27]*\1~is',$html))return true;
    return false;
}
// Computed during Elementor's widget render_content, before Elementor decides
// whether to print the wrapper in frontend/widget/should_render.
$GLOBALS['wayfa_home_visibility_results']=[];
add_filter('elementor/widget/render_content',static function($content,$widget,$args=[]) {
    // The filter runs for every Elementor widget: reject unrelated widgets
    // before any WPML, queried-object or edit-mode inspection.
    if(!is_object($widget)||$widget->get_name()!=='template')return $content;
    $id=$widget->get_id();
    $watched=['a43662b','a28340c','2df64aa'];
    if(!in_array($id,$watched,true))return $content;
    if(!wayfa_visibility_company()||!wayfa_visibility_home()||wayfa_visibility_editing())return $content;
    $has=wayfa_visibility_has_results((string)$content);
    $GLOBALS['wayfa_home_visibility_results'][$id]=$has;
    return $has?$content:'';
},90,3);
add_filter('elementor/frontend/widget/should_render',static function($render,$widget) {
    // This hook is hit for every nested Elementor element; only matching
    // templates need a visibility lookup.
    if(!is_object($widget)||$widget->get_name()!=='template')return $render;
    $id=$widget->get_id();
    if(!in_array($id,['a43662b','a28340c','2df64aa'],true))return $render;
    if(!wayfa_visibility_company()||!wayfa_visibility_home()||wayfa_visibility_editing())return $render;
    if(array_key_exists($id,$GLOBALS['wayfa_home_visibility_results']??[])) {
        return $render && (bool)$GLOBALS['wayfa_home_visibility_results'][$id];
    }
    return $render;
},99,2);
// Need Help is now managed by the common, company-aware
// mad4b-need-help-native-visibility.php controller on every MAD4B site.
// Keep Wayfa-specific homepage listing logic below unchanged.
// Recompute homepage sections after new published posts / tour types / blogs.
add_action('transition_post_status',static function($to,$from,$post) {
    if(!wayfa_visibility_company()||!$post||$to===$from)return;
    if(!in_array($post->post_type,['tours-and-activities','post'],true))return;
    if($to!=='publish'&&$from!=='publish')return;
    foreach([home_url('/'),home_url('/es/pagina-de-inicio/')] as $url) {
        if(has_action('litespeed_purge_url'))do_action('litespeed_purge_url',$url);
    }
},20,3);
