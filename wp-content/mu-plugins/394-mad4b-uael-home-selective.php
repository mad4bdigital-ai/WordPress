<?php
/**
 * Plugin Name: MAD4B UAEL Home Selective CSS V1
 * Description: Off-request, revision-gated UAEL CSS exclusion for verified anonymous homepages only.
 * Version: 1.0.4
 */
defined('ABSPATH') || exit;
final class MAD4B_UAEL_Home_Select_V1 {
    private const OPTION='mad4b_uael_home_selective_v1';
    private const EPOCH='mad4b_uael_home_tree_epoch_v1';
    private const MANIFEST='/mad4b-uael-home-v1/manifest.json';
    private static ?array $manifest=null;
    private static bool $manifest_loaded=false;
    private static bool $eligibility_checked=false;
    private static bool $eligible=false;

    public static function option(): string {
        $v=get_option(self::OPTION,'off');
        return in_array($v,['off','canary','on'],true)?$v:'off';
    }
    public static function is_canary():bool {
        return ($_GET['mad4b_uael_css_probe']??'')==='v1'
            && ($_SERVER['HTTP_X_MAD4B_UAEL_CANARY']??'')==='v1';
    }
    public static function manifest():?array {
        if(self::$manifest_loaded)return self::$manifest;
        self::$manifest_loaded=true;
        $f=WP_CONTENT_DIR.self::MANIFEST;
        if(!is_file($f) || is_link($f) || !is_readable($f) || filesize($f)>32768)return null;
        $v=json_decode((string)file_get_contents($f),true);
        if(is_array($v) && ($v['contract']??'')==='mad4b.uael-home.manifest.v1')self::$manifest=$v;
        return self::$manifest;
    }
    public static function eligible():bool {
        if(self::$eligibility_checked)return self::$eligible;
        self::$eligibility_checked=true;
        $mode=self::option();
        if($mode==='off' || ($mode==='canary'&&!self::is_canary()))return false;
        if(is_admin() || wp_doing_ajax() || wp_is_json_request() || !is_front_page()
          || is_user_logged_in() || ($_SERVER['REQUEST_METHOD']??'GET')!=='GET'
          || isset($_GET['elementor-preview']) || isset($_GET['preview'])
          || (function_exists('is_customize_preview')&&is_customize_preview()))return false;
        // Cached public pages are already split from logged-in and private paths.
        // Preserve UAEL if WooCommerce state or authenticated context is present.
        if(!empty($_SERVER['HTTP_AUTHORIZATION']))return false;
        foreach(array_keys($_COOKIE??[]) as $name) {
            if(preg_match('/^(?:wordpress_(?:logged_in_|sec_)|wp_woocommerce_session_|woocommerce_items_in_cart$|woocommerce_cart_hash$)/i',(string)$name))return false;
        }
        $m=self::manifest();
        if(!$m || ($m['site_home']??'')!==(string)get_option('home')
           || ($m['epoch']??null)!==(string)get_option(self::EPOCH,'0')
           || ($m['uael_version']??'')!==(defined('UAEL_VER')?UAEL_VER:'')
           || ($m['ready']??false)!==true
           || !is_string($m['generated_at']??null)
           || ($created=strtotime($m['generated_at']))===false
           || $created>time()+300 || time()-$created>7*DAY_IN_SECONDS)return false;
        $lang=(string)apply_filters('wpml_current_language',null);
        $id=(int)get_queried_object_id();
        if(!in_array($lang,['en','es'],true)
           || !$id || (int)($m['home_ids'][$lang]??0)!==$id)return false;
        $path=WP_PLUGIN_DIR.'/ultimate-elementor/assets/min-css/uael-frontend.min.css';
        $st=@stat($path);
        if(!$st || (int)($m['uael_css_size']??-1)!==$st['size']
           || (int)($m['uael_css_mtime']??-1)!==$st['mtime'])return false;
        self::$eligible=true;
        return true;
    }
    public static function prevent_cache_canary():void {
        if(self::option()!=='canary' || !self::is_canary())return;
        if(!defined('DONOTCACHEPAGE'))define('DONOTCACHEPAGE',true);
        nocache_headers();
        if(!headers_sent())header('X-MAD4B-UAEL-Home-Canary: candidate',true);
    }
    public static function dequeue():void {
        if(!self::eligible())return;
        global $wp_styles;
        if(!($wp_styles instanceof WP_Styles) || !wp_style_is('uael-frontend','enqueued'))return;
        // Any enqueued direct OR transitive dependent style cancels exclusion.
        $queued=array_fill_keys((array)$wp_styles->queue,true);
        $needed=['uael-frontend'=>true];
        $dependents=function($handle,$depth)use(&$dependents,$wp_styles,&$needed):bool {
            if($depth>16)return true;
            $reg=$wp_styles->registered[$handle]??null;
            if(!$reg)return false;
            foreach((array)$reg->deps as $dep) {
                if($dep==='uael-frontend')return true;
                if(isset($needed[$dep]))continue;
                $needed[$dep]=true;
                if($dependents($dep,$depth+1))return true;
            }
            return false;
        };
        foreach(array_keys($queued) as $handle) {
            if($handle==='uael-frontend')continue;
            if($dependents($handle,0))return;
        }
        wp_dequeue_style('uael-frontend');
    }
    private static bool $pending_invalidation=false;
    public static function mark_tree_changed():void {
        if(self::$pending_invalidation)return;
        self::$pending_invalidation=true;
        update_option(self::EPOCH,sprintf('%.6F',microtime(true)),false);
        // Invalidate cached public HTML too, not merely next uncached WordPress
        // request; otherwise a newly inserted UAEL widget could lack its CSS.
        // Purge is editor/release-only and once per PHP request.
        // Also purge when the mode changes from ON to OFF: old optimized
        // HTML must not survive a rollback to the full UAEL stylesheet.
        add_action('shutdown',[self::class,'purge_changed_homes'],9999);
    }
    public static function purge_changed_homes():void {
        $paths=['/','/es/'];
        if(class_exists('MAD4B_Cache_Control_V1') && method_exists('MAD4B_Cache_Control_V1','socket_purge')) {
            MAD4B_Cache_Control_V1::socket_purge($paths);
        }
        $origin=rtrim((string)get_option('home'),'/');
        foreach($paths as $path)do_action('litespeed_purge_url',$origin.$path);
    }
    public static function invalidate($meta_id,$object_id,$meta_key):void {
        if(!in_array((string)$meta_key,['_elementor_data','_elementor_page_settings','_elementor_template_type','_elementor_conditions'],true))return;
        $type=get_post_type((int)$object_id);
        if(!in_array($type,['page','elementor_library','elementor-hf'],true))return;
        self::mark_tree_changed();
    }
    public static function on_save($post_id,$post,$update):void {
        if(wp_is_post_revision($post_id) || !in_array($post->post_type,['page','elementor_library','elementor-hf'],true))return;
        self::mark_tree_changed();
    }
    private static function relevant_option($option):bool {
        return in_array((string)$option,[
            'page_on_front','show_on_front','look-and-feel',
            'elementor_active_kit',self::OPTION,
        ],true);
    }
    public static function option_updated($option,$old,$new):void {
        if($old!==$new && self::relevant_option($option))self::mark_tree_changed();
    }
    public static function option_added_or_deleted($option):void {
        if(self::relevant_option($option))self::mark_tree_changed();
    }
    public static function template_removed($post_id):void {
        if(in_array(get_post_type((int)$post_id),['page','elementor_library','elementor-hf'],true))
            self::mark_tree_changed();
    }
    public static function theme_changed():void {
        self::mark_tree_changed();
    }
}
add_action('template_redirect',['MAD4B_UAEL_Home_Select_V1','prevent_cache_canary'],0);
add_action('elementor/frontend/after_enqueue_styles',['MAD4B_UAEL_Home_Select_V1','dequeue'],99999);
add_action('wp_enqueue_scripts',['MAD4B_UAEL_Home_Select_V1','dequeue'],99999);
add_action('wp_print_styles',['MAD4B_UAEL_Home_Select_V1','dequeue'],99999);
// On edits: force fail-open until off-request builder validates the new graph.
foreach(['added_post_meta','updated_post_meta','deleted_post_meta'] as $hook)
    add_action($hook,['MAD4B_UAEL_Home_Select_V1','invalidate'],10,3);
add_action('save_post',['MAD4B_UAEL_Home_Select_V1','on_save'],10,3);
add_action('updated_option',['MAD4B_UAEL_Home_Select_V1','option_updated'],10,3);
add_action('added_option',['MAD4B_UAEL_Home_Select_V1','option_added_or_deleted'],10,1);
add_action('deleted_option',['MAD4B_UAEL_Home_Select_V1','option_added_or_deleted'],10,1);
add_action('wp_trash_post',['MAD4B_UAEL_Home_Select_V1','template_removed'],10,1);
add_action('untrash_post',['MAD4B_UAEL_Home_Select_V1','template_removed'],10,1);
add_action('before_delete_post',['MAD4B_UAEL_Home_Select_V1','template_removed'],10,1);
add_action('switch_theme',['MAD4B_UAEL_Home_Select_V1','theme_changed'],10,0);
add_action('customize_save_after',['MAD4B_UAEL_Home_Select_V1','theme_changed'],10,0);
add_action('upgrader_process_complete',static function($upgrader,$extra):void {
    if(!is_array($extra) || ($extra['type']??'')!=='plugin')return;
    $plugins=array_merge((array)($extra['plugins']??[]),[(string)($extra['plugin']??'')]);
    foreach($plugins as $plugin){
        if(str_starts_with((string)$plugin,'ultimate-elementor/')){
            MAD4B_UAEL_Home_Select_V1::mark_tree_changed();
            break;
        }
    }
},10,2);

