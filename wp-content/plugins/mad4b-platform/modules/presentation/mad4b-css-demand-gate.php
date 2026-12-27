<?php
/**
 * Plugin Name: MAD4B Native Page CSS Admission
 * Version: 0.3.1
 * Description: Company-scoped, per-route native WP stylesheet dependency admission.
 * No duplicate renderer; CSS is removed only with exact evidence and critical-bundle certification.
 */
defined('ABSPATH') || exit;

final class MAD4B_Page_CSS_Demand_Gate_V1 {
    private const OPTION = 'mad4b_css_demand_gate_v2';
    private const CONTRACT = 'mad4b.native-css-admission.v2';
    private static array $result = [];
    private static string $status = 'not_selected';
    private static bool $probe = false;
    private static array $dynamic_restore = [];

    public static function policy(): array {
        $v = get_option(self::OPTION, []);
        if (!is_array($v) || ($v['contract'] ?? '') !== self::CONTRACT
            || !is_array($v['routes'] ?? null) || count($v['routes']) > 24) return [];
        $profile = class_exists('MAD4B_SCP_Site_Profile', false)
            ? MAD4B_SCP_Site_Profile::status() : [];
        if (!is_array($profile) || empty($profile['configured'])
            || empty($profile['origin_match']) || empty($profile['environment_match'])
            || empty($profile['deployment_binding_match'])
            || ($v['site_uuid'] ?? '') !== ($profile['site_uuid'] ?? null)) return [];
        $host = strtolower((string)wp_parse_url(home_url('/'), PHP_URL_HOST));
        if ($host === '' || ($v['site_host'] ?? '') !== $host) return [];
        return $v;
    }

    private static function route(): ?array {
        if (is_admin() || wp_doing_ajax() || is_user_logged_in()
            || (defined('REST_REQUEST') && REST_REQUEST)
            || (defined('WP_CLI') && WP_CLI)
            || ($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET'
            || !is_front_page() || !empty($_POST)
            || (string)($_SERVER['MAD4B_TRUSTED_DEVICE_CLASS'] ?? '') !== 'mobile') return null;
        $path = (string)wp_parse_url((string)($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
        if (!preg_match('~^/[A-Za-z0-9_/-]{0,200}$~D', $path)) return null;
        $locale = (string)apply_filters('wpml_current_language', null);
        if (!preg_match('/^[a-z]{2}(?:-[a-z]{2})?$/iD', $locale)) return null;
        if (!class_exists('MAD4B_Public_Cookie_Cache_Contract_V1', false)
            || !MAD4B_Public_Cookie_Cache_Contract_V1::allow((string)($_SERVER['HTTP_COOKIE'] ?? ''))) return null;
        $policy = self::policy();
        if (!$policy || !in_array($policy['mode'] ?? 'off', ['active','canary'], true)) return null;
        $query = (string)($_SERVER['QUERY_STRING'] ?? '');
        self::$probe = $policy['mode'] === 'canary'
            && $query === 'mad4b_css_scope_probe=1'
            && ($_SERVER['HTTP_X_MAD4B_BYPASS_CACHE'] ?? '') === '1'
            && ($_SERVER['HTTP_X_MAD4B_CSS_SCOPE_PROBE'] ?? '') === '1';
        if ($policy['mode'] === 'canary' && !self::$probe) return null;
        if ($policy['mode'] === 'active' && $query !== '') return null;
        $key = $path.'|'.$locale.'|mobile';
        $route = $policy['routes'][$key] ?? null;
        if (!is_array($route) || ($route['path'] ?? null) !== $path
            || ($route['locale'] ?? null) !== $locale
            || ($route['device'] ?? null) !== 'mobile'
            || count((array)($route['handles'] ?? [])) > 12
            || !is_array($route['handles'] ?? null)
            || (int)($route['css_epoch'] ?? -1) !== (int)get_option('mad4b_css_ai_epoch_v1',0)) return null;
        if (empty($route['handles'])) return null;
        $discovery = get_option('mad4b_adaptive_presentation_discovery_v1',[]);
        $brand = get_option('mad4b_scp_brand_context_profile_v1',[]);
        if (!is_array($discovery) || !is_array($brand)
            || ($discovery['site_uuid'] ?? '') !== ($profile_uuid = ($policy['site_uuid'] ?? ''))
            || ($brand['site_uuid'] ?? '') !== $profile_uuid
            || ($discovery['site_host'] ?? '') !== ($policy['site_host'] ?? null)
            || empty($discovery['scanned_at']) || !empty($discovery['truncated'])
            || (int)get_option('mad4b_adaptive_presentation_scan_needed_v1',0) !== 0
            || (int)($route['discovery_scanned_at'] ?? 0) !== (int)$discovery['scanned_at']) return null;
        if ($policy['mode'] === 'active' && !self::critical_certified($route,$locale)) return null;
        return $route;
    }

    private static function critical_certified(array $route, string $locale): bool {
        $sha = (string)($route['certified_bundle_sha256'] ?? '');
        if (!preg_match('/^[a-f0-9]{64}$/D',$sha)
            || ($route['proof_status'] ?? '') !== 'passed') return false;
        $file = WP_CONTENT_DIR.'/mad4b-critical-css-v1/manifest.json';
        if (is_link($file) || !is_file($file) || filesize($file)>32768) return false;
        $manifest = json_decode((string)file_get_contents($file),true);
        $entry = is_array($manifest) ? ($manifest['entries'][$sha] ?? null) : null;
        return is_array($entry) && ($entry['gate_status'] ?? '') === 'pass'
            && in_array($locale,(array)($entry['languages']??[]),true)
            && in_array('mobile',(array)($entry['devices']??[]),true)
            && is_file(WP_CONTENT_DIR.'/mad4b-critical-css-v1/'.($entry['file'] ?? '_'));
    }

    private static function source_matches(string $handle, string $expected, $styles): bool {
        if (!preg_match('/^[A-Za-z0-9_-]{2,96}$/D',$handle)
            || !preg_match('/^[a-f0-9]{64}$/D',$expected)
            || !isset($styles->registered[$handle])
            || !wp_style_is($handle,'enqueued')) return false;
        $obj = $styles->registered[$handle];
        if (!is_string($obj->src ?? null) || $obj->src === ''
            || !empty($obj->extra['after']) || !empty($obj->extra['conditional'])
            || !empty($obj->extra['rtl']) || !empty($obj->extra['alt'])) return false;
        $sourceHost = wp_parse_url($obj->src,PHP_URL_HOST);
        $host=wp_parse_url(home_url('/'), PHP_URL_HOST);
        if ($sourceHost !== null && $sourceHost !== false && $sourceHost !== $host) return false;
        $path=(string)wp_parse_url($obj->src,PHP_URL_PATH);
        if (!str_starts_with($path,'/wp-content/')) return false;
        $file=realpath(ABSPATH.ltrim($path,'/'));
        $base=realpath(WP_CONTENT_DIR);
        return is_string($file) && is_string($base)
            && str_starts_with($file,$base.'/') && is_file($file)
            && filesize($file)<1000000 && hash_file('sha256',$file)===$expected;
    }


    /**
     * The original Elementor widget registry determines which DOM widget
     * classes own the plugin's CSS. No template IDs or static widget lists.
     * If the native owner cannot be proven, do NOT remove the stylesheet.
     */
    private static function native_widget_restore(string $handle, $styles): ?array {
        $obj=$styles->registered[$handle] ?? null;
        if (!is_object($obj) || !is_string($obj->src ?? null)) return null;
        $source_host=(string)wp_parse_url($obj->src,PHP_URL_HOST);
        $public_host=(string)wp_parse_url(home_url('/'),PHP_URL_HOST);
        if ($source_host!=='' && $source_host!==$public_host) return null;
        $source_path=(string)wp_parse_url($obj->src,PHP_URL_PATH);
        $prefix='/wp-content/plugins/';
        if (!str_starts_with($source_path,$prefix)) return null;
        $relative=substr($source_path,strlen($prefix));
        $parts=explode('/',$relative);
        $plugin_slug=$parts[0]??'';
        if (!preg_match('/^[a-zA-Z0-9_-]{2,90}$/D',$plugin_slug)) return null;
        $root=realpath(WP_CONTENT_DIR.'/plugins/'.$plugin_slug);
        if (!is_string($root) || !class_exists('Elementor\\Plugin')) return null;
        try {
            $manager=\Elementor\Plugin::instance()->widgets_manager;
            $widgets=$manager->get_widget_types();
        } catch (\Throwable $e) { return null; }
        if (!is_array($widgets) || count($widgets)>1000) return null;
        $selectors=[];
        foreach ($widgets as $widget) {
            if (!is_object($widget) || !method_exists($widget,'get_name')) continue;
            try {
                $file=(new \ReflectionClass($widget))->getFileName();
                $name=(string)$widget->get_name();
            } catch (\Throwable $e) { continue; }
            if (!is_string($file) || !str_starts_with($file,$root.'/')
                || !preg_match('/^[a-z0-9_-]{2,90}$/D',$name)) continue;
            $selectors[]='.elementor-widget-'.$name;
        }
        $selectors=array_values(array_unique($selectors));
        if (!$selectors || count($selectors)>32) return null;
        $url=$obj->src;
        if ((string)wp_parse_url($url,PHP_URL_HOST)==='') {
            $url=home_url($source_path);
        }
        if (($obj->ver ?? null)!==null && ($obj->ver ?? '')!=='') {
            $url=add_query_arg('ver',(string)$obj->ver,$url);
        }
        // WordPress origin may register http:// even behind the production
        // HTTPS reverse proxy. We already verified the SAME host and real
        // wp-content file; require public HTTPS for dynamic CSS requests.
        if (wp_parse_url($url,PHP_URL_SCHEME)==='http') {
            $url=set_url_scheme($url,'https');
        }
        if (wp_parse_url($url,PHP_URL_SCHEME)!=='https') return null;
        return ['handle'=>$handle,'href'=>$url,'selectors'=>$selectors];
    }

    /**
     * On Ajax/Elementor Popup insertion, restore exactly the original
     * WordPress-registered CSS from its verified source. The existing CSS
     * combiner and Critical CSS manifest remain untouched.
     */
    public static function restore_dynamic_widgets(): void {
        if (!self::$dynamic_restore) return;
        $json=wp_json_encode(array_values(self::$dynamic_restore),
            JSON_UNESCAPED_SLASHES|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT);
        if (!is_string($json)) return;
        echo '<script id="mad4b-native-css-dynamic-restore" data-no-optimize="1" data-no-defer="1">';
        echo '(function(){"use strict";'
          .'var entries='.$json.';var observer=null;'
          .'function present(selector,node){'
            .'if(!node||node.nodeType!==1)return false;'
            .'if(node.matches&&node.matches(selector))return true;'
            .'return !!(node.querySelector&&node.querySelector(selector));'
          .'}'
          .'function loaded(href){'
            .'var links=document.querySelectorAll("link[rel=stylesheet]");'
            .'for(var i=0;i<links.length;i++){'
            .'if(links[i].href.split("?")[0]===href.split("?")[0])return true;}'
            .'return false;'
          .'}'
          .'function restore(entry){'
            .'if(entry.done)return;entry.done=true;'
            .'if(!loaded(entry.href)){'
              .'var link=document.createElement("link");link.rel="stylesheet";link.href=entry.href;'
              .'link.setAttribute("data-mad4b-dynamic-restored",entry.handle);'
              .'document.head.appendChild(link);'
            .'}'
          .'}'
          .'function scan(node){'
            .'entries.forEach(function(entry){'
              .'if(entry.done)return;'
              .'for(var i=0;i<entry.selectors.length;i++){'
                .'if(present(entry.selectors[i],node)){restore(entry);break;}'
              .'}'
            .'});'
            .'if(observer&&entries.every(function(x){return x.done;}))observer.disconnect();'
          .'}'
          .'function init(){'
            .'scan(document.documentElement);'
            .'if(entries.every(function(x){return x.done;}))return;'
            .'if(!window.MutationObserver)return;'
            .'observer=new MutationObserver(function(mutations){'
              .'for(var m=0;m<mutations.length;m++){'
                .'for(var i=0;i<mutations[m].addedNodes.length;i++){'
                  .'scan(mutations[m].addedNodes[i]);'
                .'}'
              .'}'
            .'});'
            .'observer.observe(document.documentElement,{childList:true,subtree:true});'
          .'}'
          .'if(document.readyState==="loading")document.addEventListener("DOMContentLoaded",init,{once:true});'
          .'else init();'
          .'})();';
        echo '</script>'.PHP_EOL;
        foreach(self::$dynamic_restore as $record) {
            echo '<noscript><link rel="stylesheet" href="'.
              esc_url($record['href']).'"></noscript>'.PHP_EOL;
        }
    }

    private static function dependent_in_queue(string $target, $styles): bool {
        $seen=[];
        $depends = static function($handle)use(&$depends,&$seen,$target,$styles): bool {
            if ($handle===$target) return true;
            if (isset($seen[$handle]))return false;
            $seen[$handle]=true;
            foreach ((array)($styles->registered[$handle]->deps ?? []) as $dep) {
                if ($depends((string)$dep)) return true;
            }
            return false;
        };
        foreach((array)($styles->queue ?? []) as $handle) {
            if ($handle!==$target && $depends((string)$handle)) return true;
        }
        return false;
    }

    public static function gate(): void {
        $route = self::route();
        if (!$route) return;
        $styles=wp_styles();
        if (!is_object($styles))return;
        // Atomic plan: never dequeue a subset of a certified multi-style policy.
        $validated=[];
        foreach($route['handles'] as $record) {
            $handle=is_array($record)?($record['handle'] ?? ''):'';
            $digest=is_array($record)?($record['source_sha256'] ?? ''):'';
            if (!is_string($handle)||!is_string($digest)
                || !self::source_matches($handle,$digest,$styles)
                || self::dependent_in_queue($handle,$styles)) {
                self::$status='hold_native_dependency_or_source_mismatch';
                return;
            }
            $restore=self::native_widget_restore($handle,$styles);
            if ($restore===null) {
                self::$status='hold_native_owner_unavailable';
                return;
            }
            $validated[$handle]=$restore;
        }
        if (!$validated) return;
        foreach(array_keys($validated)as $handle) {
            wp_dequeue_style($handle);
            self::$dynamic_restore[$handle]=$validated[$handle];
            self::$result[]=$handle;
        }
        self::$status='candidate_applied';
    }

    public static function diagnostics(): void {
        if (!self::$probe) return;
        echo '<meta name="mad4b-css-demand-gate" content="'.
            esc_attr(self::$status.':'.implode(',',self::$result)).'">'.PHP_EOL;
    }
}
add_action('wp_print_styles',[MAD4B_Page_CSS_Demand_Gate_V1::class,'gate'],1);
add_action('wp_head',[MAD4B_Page_CSS_Demand_Gate_V1::class,'restore_dynamic_widgets'],9);
add_action('wp_head',[MAD4B_Page_CSS_Demand_Gate_V1::class,'diagnostics'],15);
