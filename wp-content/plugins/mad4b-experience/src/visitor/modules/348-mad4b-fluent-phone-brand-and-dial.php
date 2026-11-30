<?php
/**
 * Plugin Name: MAD4B Fluent Forms Phone Brand and Dial
 * Description: Shared Elementor Kit styling for intl-tel-input and guarded international-prefix detection across Fluent Forms.
 * Source module: live WordPress implementation, generalized by site profile.
 */
defined('ABSPATH') || exit;
final class MAD4B_Fluent_Phone_Brand_And_Dial {
    public static function scope():bool { return MAD4B_Visitor_Experience::enabled('fluent-phone-brand-and-dial'); }
    public static function assets():void {
        if (!self::scope()||is_admin()||is_preview())return;
        // No Fluent form ID and no plugin source edits: selectors activate
        // only where the existing telephone library/form widgets are present.
        $base=MAD4B_Visitor_Experience::asset_path('');
        foreach (['css','js'] as $ext) {
            $name='mad4b-fluent-phone-brand-and-dial.'.$ext;
            $file=$base.$name;
            if (!is_readable($file))continue;
            $url=MAD4B_Visitor_Experience::asset_url($name);
            if ($ext==='css') {
                wp_enqueue_style('mad4b-fluent-phone-brand-and-dial',$url,[],(string)filemtime($file));
            } else {
                wp_enqueue_script('mad4b-fluent-phone-brand-and-dial',$url,[],(string)filemtime($file),['in_footer'=>true]);
            }
        }
    }
    public static function independent_script(string $tag,string $handle,string $src):string {
        if ($handle!=='mad4b-fluent-phone-brand-and-dial'||!self::scope())return $tag;
        return str_replace('id="mad4b-fluent-phone-brand-and-dial-js"',
            'data-no-optimize="1" data-no-defer="1" data-cfasync="false" id="mad4b-fluent-phone-brand-and-dial-js"',$tag);
    }
    public static function excluded($list) {
        if (!self::scope()||!is_array($list))return $list;
        $list[]='mad4b-fluent-phone-brand-and-dial.js';
        return array_values(array_unique($list));
    }
    /**
     * The native Fluent Forms phone controller is never rewritten.
     * Opt-in only: prevent an unused helper request on the homepage;
     * restore the original helper as soon as a native phone field appears.
     */
    public static function phone_bootstrap():void {
        if (!self::scope() || is_admin() || is_preview() || !function_exists('is_front_page')
            || !is_front_page()
            || get_option('mad4b_perf_home_phone_helper_on_demand_v1','off')!=='on'
            || !wp_script_is('mad4b-fluent-phone-brand-and-dial','enqueued')
            || wp_script_is('mad4b-fluent-phone-brand-and-dial','done')) return;

        $file=MAD4B_Visitor_Experience::asset_path('mad4b-fluent-phone-brand-and-dial.js');
        if (!is_readable($file)) return;
        $src=add_query_arg('ver',(string)filemtime($file),
             MAD4B_Visitor_Experience::asset_url('mad4b-fluent-phone-brand-and-dial.js'));
        $json=wp_json_encode($src,JSON_UNESCAPED_SLASHES|JSON_HEX_TAG|JSON_HEX_AMP);
        if (!is_string($json)) return;
        wp_dequeue_script('mad4b-fluent-phone-brand-and-dial');
        echo '<script id="mad4b-phone-helper-on-demand" data-no-optimize="1" data-no-defer="1">';
        echo '(function(){"use strict";'
           .'var selector=".fluentform input[type=tel]";'
           .'var src='.$json.';var observer=null,requested=false;'
           .'function load(){'
           .'if(requested)return;requested=true;'
           .'if(observer)observer.disconnect();'
           .'var script=document.createElement("script");'
           .'script.src=src;script.async=true;'
           .'script.id="mad4b-fluent-phone-brand-and-dial-js";'
           .'document.head.appendChild(script);'
           .'}'
           .'function inside(node){'
           .'if(!node||node.nodeType!==1)return false;'
           .'if(node.matches&&node.matches(selector))return true;'
           .'var form=node.closest&&node.closest(".fluentform");'
           .'if(form&&form.querySelector(selector))return true;'
           .'return !!(node.querySelector&&node.querySelector(selector));'
           .'}'
           .'function init(){'
           .'if(document.querySelector(selector)){load();return;}'
           .'if(!window.MutationObserver||!document.body)return;'
           .'observer=new MutationObserver(function(entries){'
           .'for(var i=0;i<entries.length&&!requested;i++){'
           .'var added=entries[i].addedNodes;'
           .'for(var j=0;j<added.length&&!requested;j++){'
           .'if(inside(added[j]))load();'
           .'}'
           .'}'
           .'});'
           .'observer.observe(document.body,{childList:true,subtree:true});'
           .'}'
           .'if(document.readyState==="loading")document.addEventListener("DOMContentLoaded",init,{once:true});'
           .'else init();'
           .'})();';
        echo '</script>'.PHP_EOL;
    }

    public static function boot():void {
        if (!self::scope())return;
        add_action('wp_enqueue_scripts',[__CLASS__,'assets'],125);
        add_action('wp_footer',[__CLASS__,'phone_bootstrap'],18);
        add_filter('script_loader_tag',[__CLASS__,'independent_script'],565,3);
        add_filter('litespeed_optimize_js_excludes',[__CLASS__,'excluded'],120);
    }
}
add_action('init',['MAD4B_Fluent_Phone_Brand_And_Dial','boot'],25);
