<?php
/**
 * Plugin Name: MAD4B Shared Social Rail
 * Description: Unified JetElements Dropbar + UAEL Social Share interaction across frontend pages and Elementor templates.
 * Version: 0.2.0
 */
defined('ABSPATH') || exit;
final class MAD4B_Shared_Social_Rail {
    public static function scope(): bool {
        // This provider only controls safe frontend UI; no order or booking
        // mutation. Trust the established tenant identity and host binding,
        // not a hard-coded WordPress environment name.
        if (!class_exists('MAD4B_SCP_Site_Profile', false)) return false;
        $status = MAD4B_SCP_Site_Profile::status();
        return is_array($status) && !empty($status['configured'])
            && !empty($status['site_uuid']) && !empty($status['origin_match'])
            && !empty($status['environment_match'])
            && !empty($status['deployment_binding_match']);
    }
    public static function frontend(): bool {
        return self::scope() && !is_admin() && !is_preview();
    }
    public static function assets(): void {
        if (!self::frontend()) return;
        $base = WP_CONTENT_DIR . '/mu-plugins/assets/';
        foreach (['css', 'js'] as $extension) {
            $file = $base . 'mad4b-shared-social-rail.' . $extension;
            if (!is_readable($file)) continue;
            $url = content_url('mu-plugins/assets/mad4b-shared-social-rail.' . $extension);
            if ($extension === 'css') {
                wp_enqueue_style('mad4b-shared-social-rail', $url, [], (string) filemtime($file));
            } else {
                wp_enqueue_script('mad4b-shared-social-rail', $url, [], (string) filemtime($file), ['in_footer' => true, 'strategy' => 'defer']);
            }
        }
    }
    public static function no_optimize(string $tag, string $handle, string $src): string {
        if (!self::frontend() || $handle !== 'mad4b-shared-social-rail') return $tag;
        return str_replace('id="mad4b-shared-social-rail-js"',
            'defer data-no-optimize="1" data-cfasync="false" id="mad4b-shared-social-rail-js"',
            $tag);
    }
    public static function exclude($list) {
        if (!self::scope() || !is_array($list)) return $list;
        $list[] = 'mad4b-shared-social-rail.js';
        return array_values(array_unique($list));
    }

    private static bool $native_dropbar_rendered = false;

    /**
     * Only the original Elementor widget renderer may certify initial presence.
     * Do not inspect/guess Elementor template IDs or mutate their content.
     */
    public static function native_widget_seen($widget): void {
        if (!is_object($widget) || !method_exists($widget,'get_name')) return;
        if ($widget->get_name()==='jet-dropbar') self::$native_dropbar_rendered = true;
    }

    /**
     * Home-only opt-in asset admission. Original registered script stays
     * authoritative for a live JetElements widget or any non-home page.
     * For a later AJAX Popup, the original JS is fetched only when its
     * expected widget markup is inserted. It self-initializes after DOM ready.
     */
    public static function on_demand_footer(): void {
        if (!self::frontend() || !function_exists('is_front_page') || !is_front_page()
            || get_option('mad4b_perf_home_social_rail_on_demand_v1','off') !== 'on'
            || self::$native_dropbar_rendered
            || !wp_script_is('mad4b-shared-social-rail','enqueued')
            || wp_script_is('mad4b-shared-social-rail','done')) return;
        $file=WP_CONTENT_DIR.'/mu-plugins/assets/mad4b-shared-social-rail.js';
        if (!is_readable($file)) return;
        $src=add_query_arg('ver',(string)filemtime($file),
            content_url('mu-plugins/assets/mad4b-shared-social-rail.js'));
        $src_json=wp_json_encode($src,JSON_UNESCAPED_SLASHES|JSON_HEX_TAG|JSON_HEX_AMP);
        if (!is_string($src_json)) return;
        wp_dequeue_script('mad4b-shared-social-rail');
        echo '<script id="mad4b-social-rail-on-demand" data-no-optimize="1">';
        echo '(function(){"use strict";'
            .'var selector=".elementor-widget-jet-dropbar .jet-dropbar__content-wrapper .uael-container.uael-style-inline";'
            .'var scriptUrl='.$src_json.';var observer=null,requested=false;'
            .'function activate(){'
              .'if(requested||window.__mad4bSharedSocialRailBooted)return;'
              .'requested=true;if(observer)observer.disconnect();'
              .'var el=document.createElement("script");'
              .'el.src=scriptUrl;el.async=true;el.id="mad4b-shared-social-rail-js";'
              .'document.head.appendChild(el);'
            .'}'
            .'function found(node){'
              .'if(!node||node.nodeType!==1)return false;'
              .'if(node.matches&&node.matches(selector))return true;'
              .'if(node.closest&&node.closest(".elementor-widget-jet-dropbar")'
                .'&&node.closest(".elementor-widget-jet-dropbar").querySelector(selector))return true;'
              .'return !!(node.querySelector&&node.querySelector(selector));'
            .'}'
            .'function init(){'
              .'if(document.querySelector(selector)){activate();return;}'
              .'if(!window.MutationObserver||!document.body)return;'
              .'observer=new MutationObserver(function(records){'
                .'for(var i=0;i<records.length&&!requested;i++){'
                .'var list=records[i].addedNodes;'
                .'for(var j=0;j<list.length&&!requested;j++){'
                  .'if(found(list[j]))activate();'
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

    public static function boot(): void {
        if (!self::scope()) return;
        add_action('wp_enqueue_scripts', [__CLASS__, 'assets'], 120);
        add_action('elementor/frontend/widget/before_render',[__CLASS__,'native_widget_seen'],12);
        add_action('wp_footer',[__CLASS__,'on_demand_footer'],18);
        // Source UI asset fallback: rendered directly where a page optimizer
        // drops a registered but unprinted MU script. JS is idempotent.

        add_filter('script_loader_tag', [__CLASS__, 'no_optimize'], 560, 3);
        add_filter('litespeed_optimize_js_excludes', [__CLASS__, 'exclude'], 115);
    }
}
add_action('init', ['MAD4B_Shared_Social_Rail', 'boot'], 25);
