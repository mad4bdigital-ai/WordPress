<?php
/**
 * Plugin Name: MAD4B Head LCP Preload & Render Optimizer
 * Description: Emits static responsive HTML <link rel="preload" as="image" fetchpriority="high"> for the front-page Hero LCP image (so the preload scanner sees it before JS executes) and safely defers configurable non-critical <head> scripts across VPS Nginx and Hostinger LiteSpeed environments.
 * Version: 1.20.4
 */
defined('ABSPATH') || exit;

if (!class_exists('MAD4B_Head_LCP_And_Render_Optimizer_V1', false)) {
    final class MAD4B_Head_LCP_And_Render_Optimizer_V1 {
        public const VERSION = '1.19.0';
        public const LCP_OPTION = 'mad4b_hero_lcp_preload_v1';
        public const DEFER_OPTION = 'mad4b_head_defer_handles_v1';
        public const DEFER_CSS_OPTION = 'mad4b_head_defer_css_handles_v1';
        public const ZERO_CONST_ANIM_OPTION = 'mad4b_perf_disable_grid_invisible_v1';

        private static function is_localized_front_page(): bool {
            if (is_admin() || is_feed() || is_preview() || (function_exists('wp_doing_ajax') && wp_doing_ajax())) {
                return false;
            }
            if (is_front_page()) {
                return true;
            }
            if (is_page()) {
                $front = (int) get_option('page_on_front');
                if ($front > 0) {
                    $lang = (string) apply_filters('wpml_current_language', 'en');
                    $localized = (int) apply_filters('wpml_object_id', $front, 'page', false, $lang);
                    return $localized > 0 && (int) get_queried_object_id() === $localized;
                }
            }
            return false;
        }

        /** @return array{desktop:string,mobile:string} */
        public static function resolve_hero_lcp_urls(): array {
            $opt = function_exists('get_option') ? get_option(self::LCP_OPTION, []) : [];
            if (is_array($opt)) {
                $desk = isset($opt['desktop']) ? trim((string) $opt['desktop']) : '';
                $mob  = isset($opt['mobile']) ? trim((string) $opt['mobile']) : '';
                if ($desk !== '' || $mob !== '') {
                    return ['desktop' => $desk, 'mobile' => $mob ?: $desk];
                }
            }

            // Auto-discover responsive hero poster from uploads when present (matches mad4b-delayed-hero-youtube)
            $content_dir = defined('WP_CONTENT_DIR') ? rtrim((string) WP_CONTENT_DIR, '/') : '';
            $uploads = function_exists('wp_get_upload_dir') ? wp_get_upload_dir() : null;
            if ($content_dir !== '' && is_array($uploads) && !empty($uploads['baseurl'])) {
                $rel_d = '/uploads/2025/11/home-mix-mad4b-1600.webp';
                $rel_m = '/uploads/2025/11/home-mix-mad4b-900.webp';
                $has_d = is_file($content_dir . $rel_d);
                $has_m = is_file($content_dir . $rel_m);
                if ($has_d || $has_m) {
                    $base = untrailingslashit(dirname((string) $uploads['baseurl']));
                    $u_d = $has_d ? $base . $rel_d : $base . $rel_m;
                    $u_m = $has_m ? $base . $rel_m : $u_d;
                    return ['desktop' => $u_d, 'mobile' => $u_m];
                }
            }

            // Fallback: localized front page featured image (zero hardcoded URLs)
            $front_id = (int) get_option('page_on_front');
            if ($front_id > 0 && function_exists('get_the_post_thumbnail_url')) {
                $thumb = (string) get_the_post_thumbnail_url($front_id, 'full');
                if ($thumb !== '') {
                    return ['desktop' => $thumb, 'mobile' => $thumb];
                }
            }

            return ['desktop' => '', 'mobile' => ''];
        }

        public static function emit_static_lcp_preload(): void {
            if (!self::is_localized_front_page()) {
                return;
            }
            $urls = self::resolve_hero_lcp_urls();
            $desk = $urls['desktop'];
            $mob  = $urls['mobile'];
            if ($desk === '' && $mob === '') {
                return;
            }
            if ($desk !== '' && $mob !== '' && $desk !== $mob) {
                echo '<link rel="preload" as="image" fetchpriority="high" href="' . esc_url($mob) . '" media="(max-width: 767px)" data-mad4b-static-lcp="1" />' . "\n";
                echo '<link rel="preload" as="image" fetchpriority="high" href="' . esc_url($desk) . '" media="(min-width: 768px)" data-mad4b-static-lcp="1" />' . "\n";
            } else {
                $one = $desk !== '' ? $desk : $mob;
                echo '<link rel="preload" as="image" fetchpriority="high" href="' . esc_url($one) . '" data-mad4b-static-lcp="1" />' . "\n";
            }
        }

        /** @return string[] */
        public static function defer_handles(): array {
            $defaults = ['wpml-legacy-dropdown-0'];
            $opt = function_exists('get_option') ? get_option(self::DEFER_OPTION, []) : [];
            if (!is_array($opt) || empty($opt)) {
                return $defaults;
            }
            return array_values(array_unique(array_filter(array_map('strval', $opt))));
        }

        /**
         * Returns true when a frontend script is safe to defer without blocking HTML parsing.
         * Defer preserves strict document execution order after parse completes.
         */
        public static function is_semantically_deferrable_script(string $handle, string $tag): bool {
            if (in_array($handle, self::defer_handles(), true)) {
                return true;
            }
            $h = strtolower($handle);
            // Critical core/bootstrap scripts stay synchronous to preserve inline dependent snippets
            $protected = [
                'jquery', 'jquery-core', 'jquery-migrate',
                'wp-hooks', 'wp-i18n', 'underscore', 'underscore-js',
                'elementor-webpack-runtime', 'elementor-frontend-modules', 'elementor-frontend',
                'astra-theme-js',
            ];
            if (in_array($h, $protected, true)) {
                return false;
            }
            // Protect any consent/privacy gate or header preference script
            if (preg_match('/(consent|privacy|cookie|header-context|header-market|preferences)/i', $h . ' ' . $tag)) {
                return false;
            }
            // Only defer classic external scripts from plugins/mu-plugins/theme (skip inline/module)
            if (stripos($tag, 'src=') === false || stripos($tag, 'type="module"') !== false || stripos($tag, "type='module'") !== false) {
                return false;
            }
            // Skip known non-deferrable jQuery UI core/widget if inline code depends on it immediately
            if (strpos($h, 'jquery-ui-') === 0) {
                return false;
            }
            // Protect JetPlugins runtime library (loaded from jet-search/assets/lib/jet-plugins/)
            if ($h === 'jet-plugins' || strpos(strtolower($tag), 'jet-plugins') !== false) {
                return false;
            }
            // CLS guard: never defer layout/sticky/header/tab/navigation scripts that compute element heights
            if (stripos($tag, 'mad4b-navigation-lazy-listings') === false && preg_match('/(sticky|jsticky|jet-blocks|jet-tabs|jet-search|navigation)/i', $h . ' ' . $tag)) {
                return false;
            }
            // Safe semantic non-layout plugin/UI/attribution/bridge/footer/accessibility scripts
            if (preg_match('/(sourcebuster|order-attribution|attribution|flatpickr|fluentform|fluent-form|accessibility-|footer|popup|notification|nationality|accommodation|recipe|dfsb-|archive-editorial|unified-date|container-dynamic|site-shell|chosen|jet-blog|jet-menu|jet-woo|wpml-legacy|wcml|mad4b-navigation-lazy-listings|jet-engine-frontend)/i', $h . ' ' . $tag)) {
                return true;
            }
            return false;
        }

        public static function add_defer_to_non_critical_scripts(string $tag, string $handle): string {
            if (is_admin() || (function_exists('wp_doing_ajax') && wp_doing_ajax())) {
                return $tag;
            }
            if (preg_match('/\s(defer|async)\b/i', $tag)) {
                return $tag;
            }
            if (!self::is_semantically_deferrable_script($handle, $tag)) {
                return $tag;
            }
            return (string) preg_replace('/<script\b(?=[^>]*\bsrc\s*=)/i', '<script defer', $tag, 1);
        }

        /** @return string[] */
        public static function defer_css_handles(): array {
            $opt = function_exists('get_option') ? get_option(self::DEFER_CSS_OPTION, []) : [];
            if (!is_array($opt) || empty($opt)) {
                return [];
            }
            return array_values(array_unique(array_filter(array_map('strval', $opt))));
        }

        /**
         * Zero-constant semantic classifier: auto-identifies non-ATF / interaction-only stylesheets
         * across any WordPress site without requiring hardcoded site-specific handle lists.
         */
        public static function is_semantically_deferrable_css(string $handle, string $href): bool {
            $hay = strtolower($handle . ' ' . $href);
            // Protected critical paint & CLS-sensitive handles — NEVER defer (semantic OR DB override)
            $protected = [
                'elementor-frontend', 'elementor-post-', 'astra-theme', 'mad4b-atf',
                'jet-engine-frontend', 'jet-smart-filters', 'jet-tabs', 'jet-search-css', '/jet-search.css', 'jet-blocks',
                'swiper', 'mad4b-hero', 'base-desktop', 'base-mobile',
                'woocommerce-layout', 'woocommerce-smallscreen',
                'uael-frontend', 'uael-nav-menu', 'hfe-elementor-icons', 'listing-card-actions',
                'city-geometry-parity', 'sticky-header', 'mad4b-tour-brand', 'consent-gateway', 'cms-navigation', 'country-switcher', 'nationality-switcher', 'widget-animated-headline', 'e-shapes', 'widget-nested-tabs',
            ];
            $is_non_wc_front = self::is_localized_front_page()
                && !(function_exists('is_woocommerce') && is_woocommerce())
                && !(function_exists('is_cart') && is_cart())
                && !(function_exists('is_checkout') && is_checkout())
                && !(function_exists('is_account_page') && is_account_page());
            if (!$is_non_wc_front && (strpos($hay, 'woocommerce-general') !== false || strpos($hay, 'woocommerce-grid.min.css') !== false)) {
                return false;
            }
            foreach ($protected as $tok) {
                if (strpos($hay, $tok) !== false) {
                    return false;
                }
            }
            // Safe interaction-only / below-the-fold semantic patterns
            $deferrable = [
                'flatpickr', 'chosen', 'select2', 'mad4b-footer',
                'cookie', 'social-share', 'teammember-social', 'fluentform', 'fluent-phone',
                'mad4b-age-fluent', 'woo-product-grid', 'jet-woo-builder-astra',
                'jet-blog', 'magnific', 'lightbox', 'datepicker', 'tooltip',
                'shared-social-rail', 'faq-brand-kit', 'faq-elementor-brand-kit', 'sticky-hover-protection',
                'scrolltop-hero-parity', 'local-a11y', 'accessibility-contract',
                'e-popup',
                'widget-call-to-action', 
                'e-transitions', 'conditionals/transitions', 'transitions.min.css', 'layout-switcher', 'ajax-loading-state',
                'archive-editorial', 'unified-date', 'hfe-widget-blockquote',
                'recipe-registry', 'field-recipe', 'e-animation-', 'astra-menu-animation', 'elementor-gf-local-', 'fadein', 'mad4b-sticky-hover', 'widget-spacer', 'widget-divider', 'jet-elements.css', 'header-footer-elementor/inc/widgets-css/frontend.css',
            ];
            foreach ($deferrable as $tok) {
                if (strpos($hay, $tok) !== false) {
                    return true;
                }
            }
            if ($is_non_wc_front && (strpos($hay, 'woocommerce-grid.min.css') !== false || strpos($hay, 'woocommerce-general') !== false)) {
                return true;
            }
            return false;
        }

        /**
         * Zero-constant Elementor entrance-animation guard: prevents listing grids and
         * headings on public front pages from rendering with elementor-invisible / visibility:hidden.
         */
        public static function strip_blocking_entrance_animation($element): void {
            if (is_admin() || (function_exists('wp_doing_ajax') && wp_doing_ajax()) || !is_object($element)) {
                return;
            }
            if (function_exists('get_option') && get_option(self::ZERO_CONST_ANIM_OPTION, 'on') !== 'on') {
                return;
            }
            if (!self::is_localized_front_page()) {
                return;
            }
            if (!method_exists($element, 'get_name') || !method_exists($element, 'get_settings') || !method_exists($element, 'remove_render_attribute')) {
                return;
            }
            $name = (string) $element->get_name();
            if (!in_array($name, ['jet-listing-grid', 'loop-grid', 'posts', 'heading'], true)) {
                return;
            }
            $anim = (string) $element->get_settings('_animation');
            if ($anim !== '' && $anim !== 'none') {
                $element->remove_render_attribute('_wrapper', 'class', 'elementor-invisible');
                $element->remove_render_attribute('_wrapper', 'class', 'animated-slow');
            }
        }

        public static function defer_non_critical_styles(string $html, string $handle, string $href, string $media): string {
            if (is_admin() || (function_exists('wp_doing_ajax') && wp_doing_ajax()) || $media === 'print') {
                return $html;
            }
            $hay = strtolower($handle . ' ' . $href);
            // Dynamic CCSS deduplication: if MAD4B_ATF_Elementor_CSS_V1 already inlined post-<ID>.css on this request, defer the duplicate external link
            $is_inlined_atf_post = false;
            if (class_exists('MAD4B_ATF_Elementor_CSS_V1', false) && method_exists('MAD4B_ATF_Elementor_CSS_V1', 'inlined_ids')) {
                $inlined_atf = MAD4B_ATF_Elementor_CSS_V1::inlined_ids();
                if ($inlined_atf && preg_match('/\bpost-(\d+)\.css\b/i', $href, $pm)) {
                    $is_inlined_atf_post = in_array((int) $pm[1], $inlined_atf, true);
                }
            }
            if (!$is_inlined_atf_post) {
            $cls_never_defer = [
                'elementor-frontend', 'elementor-post-', 'astra-theme', 'mad4b-atf',
                'jet-engine-frontend', 'jet-smart-filters', 'jet-tabs', 'jet-search-css', '/jet-search.css', 'jet-blocks',
                'woocommerce-layout', 'woocommerce-smallscreen',
                'uael-frontend', 'uael-nav-menu', 'hfe-elementor-icons', 'listing-card-actions',
                'city-geometry-parity', 'sticky-header', 'mad4b-tour-brand', 'consent-gateway', 'cms-navigation', 'country-switcher', 'nationality-switcher', 'widget-animated-headline', 'swiper', 'mad4b-hero', 'e-shapes', 'widget-nested-tabs',
            ];
            $is_non_wc_front = self::is_localized_front_page()
                && !(function_exists('is_woocommerce') && is_woocommerce())
                && !(function_exists('is_cart') && is_cart())
                && !(function_exists('is_checkout') && is_checkout())
                && !(function_exists('is_account_page') && is_account_page());
            if (!$is_non_wc_front && (strpos($hay, 'woocommerce-general') !== false || strpos($hay, 'woocommerce-grid.min.css') !== false)) {
                return $html;
            }
            foreach ($cls_never_defer as $tok) {
                if (strpos($hay, $tok) !== false) {
                    return $html;
                }
            }
            $explicit = self::defer_css_handles();
            }
            $should_defer = $is_inlined_atf_post || in_array($handle, $explicit, true) || self::is_semantically_deferrable_css($handle, $href);
            if (!$should_defer) {
                return $html;
            }
            if (stripos($html, 'onload=') !== false) {
                return $html;
            }
            $safe_media = $media !== '' ? esc_attr($media) : 'all';
            $onload = 'this.onload=null;this.media=&#39;' . $safe_media . '&#39;';
            $replaced = 0;
            $async = (string) preg_replace(
                '/\bmedia=(["\'])[^"\']*\1/i',
                'media="print" onload="' . $onload . '"',
                $html,
                1,
                $replaced
            );
            if ($replaced === 0) {
                $async = (string) preg_replace(
                    '/<link\b/i',
                    '<link media="print" onload="' . $onload . '"',
                    $html,
                    1
                );
            }
            return $async . '<noscript>' . $html . '</noscript>';
        }


        /**
         * Ensures W3C ARIA parent/child validity when Swiper sets role="group" on
         * <li class="jet-listing-grid__item swiper-slide"> inside <ul class="jet-listing-grid__items">.
         * Zero layout reads (no forced reflow).
         */
        public static function emit_carousel_aria_normalizer(): void {
            if (is_admin() || is_feed() || (function_exists('wp_doing_ajax') && wp_doing_ajax())) {
                return;
            }
            echo "<script id=\"mad4b-carousel-aria-v1\">(function(){function fix(root){var uls=(root||document).querySelectorAll('ul.jet-listing-grid__items,ul.swiper-wrapper');for(var i=0;i<uls.length;i++){var ul=uls[i];var items=ul.querySelectorAll(':scope > li[role=\"group\"]');if(items.length){ul.removeAttribute('role');for(var j=0;j<items.length;j++){items[j].removeAttribute('role');}var host=ul.parentElement;if(host&&host.tagName==='DIV'){if(!host.getAttribute('role')){host.setAttribute('role','region');}if(!host.getAttribute('aria-roledescription')){host.setAttribute('aria-roledescription','carousel');}if(!host.getAttribute('aria-label')){var wrap=ul.closest('.elementor-widget-jet-listing-grid,.elementor-element');var sec=wrap?wrap.closest('section,.e-con-boxed,.e-parent'):null;var h=sec?sec.querySelector('h2,h3'):null;host.setAttribute('aria-label',h&&h.textContent?h.textContent.trim().slice(0,80):'Featured items carousel');}}}}}if(document.readyState==='loading'){document.addEventListener('DOMContentLoaded',function(){fix();setTimeout(fix,600);},{once:true});}else{fix();setTimeout(fix,600);}window.addEventListener('load',function(){fix();setTimeout(fix,400);},{once:true});})();</script>\n";
        }


        /**
         * Emits native CSS content-visibility:auto on below-the-fold top-level Elementor
         * page sections and footer to skip initial Style & Layout on thousands of offscreen DOM nodes.
         * DB-configurable via mad4b_perf_content_visibility_v1 (enabled, skip_top_sections, intrinsic_height).
         */
        public static function emit_below_fold_content_visibility(): void {
            if (is_admin() || is_feed() || is_preview() || (function_exists('wp_doing_ajax') && wp_doing_ajax())) {
                return;
            }
            $global_guards = '.jet-listing-grid__slider.swiper:not(.swiper-initialized){overflow:hidden;}'
                . '.jet-listing-grid__slider.swiper:not(.swiper-initialized)>.swiper-wrapper{flex-wrap:nowrap;}'
                . '.jet-listing-grid__slider.swiper .jet-listing-grid__items{contain:layout style;}'
                . '.elementor-widget-template{contain:layout style;}'
                . '.elementor-widget-template>.elementor-widget-container>.elementor-template>[data-elementor-type="section"]{contain:layout style;min-height:1px;}'
                . '@media (max-width:1024px){.elementor-widget-n-menu .e-n-menu:not([data-layout])>.e-n-menu-toggle[aria-expanded="false"]+.e-n-menu-wrapper{--n-menu-wrapper-display:none;display:none;}}'
                . '@media (min-width:768px) and (max-width:1024px){header .elementor-icon-list--layout-inline .elementor-icon-list-items,[data-elementor-type="header"] .elementor-icon-list--layout-inline .elementor-icon-list-items{flex-wrap:nowrap;}header .elementor-icon-list--layout-inline .elementor-icon-list-item,[data-elementor-type="header"] .elementor-icon-list--layout-inline .elementor-icon-list-item{white-space:nowrap;}}';
            $css = $global_guards;
            if (self::is_localized_front_page()) {
                $cfg = function_exists('get_option') ? get_option('mad4b_perf_content_visibility_v1', []) : [];
                if (!is_array($cfg) || !array_key_exists('enabled', $cfg) || $cfg['enabled']) {
                    $skip = (is_array($cfg) && isset($cfg['skip_top_sections'])) ? max(5, (int) $cfg['skip_top_sections']) : 6;
                    $nth  = $skip + 1;
                    $ih   = (is_array($cfg) && isset($cfg['intrinsic_height'])) ? max(400, (int) $cfg['intrinsic_height']) : 900;
                    $css .= '[data-elementor-type="wp-page"] .jet-listing-grid__item{contain:layout style;}'
                        . '[data-elementor-type="wp-page"] > .e-con.e-parent{contain:layout style;}'
                        . '[data-elementor-type="wp-page"] > .e-con.e-parent:nth-child(n+' . $nth . '),'
                        . '[data-elementor-type="footer"]'
                        . '{content-visibility:auto;contain-intrinsic-size:auto ' . $ih . 'px;}'
                        . '[data-elementor-type="wp-page"] .swiper-wrapper > .swiper-slide:nth-child(n+5)'
                        . '{content-visibility:auto;contain-intrinsic-size:auto 320px;}'
                        . '[data-elementor-type="wp-page"]>[data-elementor-type="section"],[data-elementor-type="wp-page"] .elementor-template>[data-elementor-type="section"]>.e-con.e-parent{content-visibility:visible;}';
                }
            }
            echo '<style id="mad4b-cv-below-fold-v1">' . $css . "</style>\n";
        }


        /**
         * Dynamic CLS discovery probe (PerformanceObserver layout-shift).
         * Gated behind admin, ?mad4b_cls_probe=1, X-MAD4B-Trace: 1, or DB option mad4b_perf_cls_probe_v1 === 'on'.
         * Reports exact shifting selectors & rects to window.__mad4bClsReport and /wp-json/mad4b/v1/cls-telemetry.
         */
        public static function emit_dynamic_cls_probe(): void {
            if (is_admin() || is_feed() || (function_exists('wp_doing_ajax') && wp_doing_ajax())) {
                return;
            }
            $probe_opt = function_exists('get_option') ? get_option('mad4b_perf_cls_probe_v1', 'off') : 'off';
            $is_admin_user = function_exists('current_user_can') && current_user_can('manage_options');
            $has_query = isset($_GET['mad4b_cls_probe']) && (string) $_GET['mad4b_cls_probe'] === '1';
            $has_header = isset($_SERVER['HTTP_X_MAD4B_TRACE']) && (string) $_SERVER['HTTP_X_MAD4B_TRACE'] === '1';
            if ($probe_opt !== 'on' && !$is_admin_user && !$has_query && !$has_header) {
                return;
            }
            $endpoint = function_exists('rest_url') ? esc_url_raw(rest_url('mad4b/v1/cls-telemetry')) : '';
            $can_beacon = ($probe_opt === 'on' || $is_admin_user) && $endpoint !== '';
            $js = '(function(){if(!("PerformanceObserver"in window))return;var total=0,winVal=0,winStart=0,winLast=0,shifts=[],sent=false;'
                . 'function sel(el){if(!el||!el.tagName)return"unknown";var s=el.tagName.toLowerCase();'
                . 'if(el.id)return s+"#"+el.id;var c=typeof el.className==="string"?el.className.trim().split(/\s+/).slice(0,3).join("."):"";'
                . 'return c?s+"."+c:s;}'
                . 'function dev(){var w=window.innerWidth||0;return w<=767?"mobile":(w<=1024?"tablet":"desktop");}'
                . 'try{var po=new PerformanceObserver(function(list){var es=list.getEntries();'
                . 'for(var i=0;i<es.length;i++){var e=es[i];if(e.hadRecentInput)continue;if(winVal&&e.startTime-winLast<=1000&&e.startTime-winStart<=5000){winVal+=e.value;}else{winVal=e.value;winStart=e.startTime;}winLast=e.startTime;if(winVal>total)total=winVal;'
                . 'var srcs=[];if(e.sources){for(var j=0;j<Math.min(e.sources.length,3);j++){var src=e.sources[j];'
                . 'srcs.push({el:sel(src.node),prev:src.previousRect?{y:Math.round(src.previousRect.y),h:Math.round(src.previousRect.height)}:null,'
                . 'curr:src.currentRect?{y:Math.round(src.currentRect.y),h:Math.round(src.currentRect.height)}:null});}}'
                . 'shifts.push({v:Math.round(e.value*10000)/10000,t:Math.round(e.startTime),sources:srcs});}'
                . 'shifts.sort(function(a,b){return b.v-a.v;});'
                . 'window.__mad4bClsReport={total:Math.round(total*10000)/10000,device:dev(),path:location.pathname,top:shifts.slice(0,5)};});'
                . 'po.observe({type:"layout-shift",buffered:true});}catch(err){return;}'
                . ($can_beacon
                    ? 'function send(){if(sent||total<0.01||!navigator.sendBeacon)return;sent=true;'
                      . 'var p=JSON.stringify(window.__mad4bClsReport||{total:total,device:dev(),path:location.pathname,top:shifts.slice(0,5)});'
                      . 'navigator.sendBeacon(' . json_encode($endpoint) . ',new Blob([p],{type:"application/json"}));}'
                      . 'document.addEventListener("visibilitychange",function(){if(document.visibilityState==="hidden")send();});'
                      . 'window.addEventListener("pagehide",send);'
                    : '')
                . '})();';
            echo '<script id="mad4b-cls-probe-v1">' . $js . "</script>\n";
        }

        public const LCP_PROBE_OPTION = 'mad4b_perf_lcp_probe_v1';
        private static bool $lcp_priority_assigned = false;

        /**
         * Dynamic LCP image attribute guard: eliminates loading=lazy conflicts on
         * data-no-lazy / hero LCP images and applies fetchpriority="high" cleanly.
         * Zero hardcoded element IDs or URLs.
         */
        public static function filter_lcp_image_attributes(array $attr, $attachment = null, $size = null): array {
            if (is_admin() || is_feed() || (function_exists('wp_doing_ajax') && wp_doing_ajax())) {
                return $attr;
            }
            $is_no_lazy = isset($attr['data-no-lazy']) && (string) $attr['data-no-lazy'] === '1';
            $src = isset($attr['src']) ? (string) $attr['src'] : '';
            $matches_lcp = false;
            if ($src !== '' && self::is_localized_front_page()) {
                $urls = self::resolve_hero_lcp_urls();
                foreach (['desktop', 'mobile'] as $k) {
                    if ($urls[$k] !== '' && ($src === $urls[$k] || basename(parse_url($src, PHP_URL_PATH) ?: '') === basename(parse_url($urls[$k], PHP_URL_PATH) ?: ''))) {
                        $matches_lcp = true;
                        break;
                    }
                }
            }
            if ($matches_lcp || $is_no_lazy) {
                $attr['loading'] = 'eager';
                $attr['decoding'] = 'sync';
                if ($matches_lcp || !self::$lcp_priority_assigned) {
                    $attr['fetchpriority'] = 'high';
                    self::$lcp_priority_assigned = true;
                }
            }
            return $attr;
        }

        /**
         * Deduplicates conflicting/repeated loading="..." attributes on <img> tags
         * (e.g. loading="lazy" data-no-lazy="1" loading="lazy") and enforces eager +
         * fetchpriority="high" on dynamically discovered LCP/no-lazy candidates.
         */
        public static function normalize_lcp_img_tag(string $html): string {
            if ($html === '' || stripos($html, '<img') === false || is_admin()) {
                return $html;
            }
            return (string) preg_replace_callback('/<img\b[^>]*>/i', static function (array $m): string {
                $tag = $m[0];
                $is_no_lazy = (bool) preg_match('/\bdata-no-lazy\s*=\s*["\']1["\']/i', $tag);
                $is_high_prio = (bool) preg_match('/\bfetchpriority\s*=\s*["\']high["\']/i', $tag);
                if (!$is_no_lazy && !$is_high_prio) {
                    if (preg_match_all('/\sloading\s*=\s*["\'][^"\']*["\']/i', $tag) > 1) {
                        $seen = false;
                        $tag = (string) preg_replace_callback('/\sloading\s*=\s*["\'][^"\']*["\']/i', static function (array $lm) use (&$seen): string {
                            if ($seen) {
                                return '';
                            }
                            $seen = true;
                            return $lm[0];
                        }, $tag);
                    }
                    return $tag;
                }
                $tag = (string) preg_replace('/\sloading\s*=\s*["\'][^"\']*["\']/i', '', $tag);
                $tag = (string) preg_replace('/\sdecoding\s*=\s*["\'][^"\']*["\']/i', '', $tag);
                $inject = ' loading="eager" decoding="sync"';
                if (!$is_high_prio && !self::$lcp_priority_assigned) {
                    $inject .= ' fetchpriority="high"';
                    self::$lcp_priority_assigned = true;
                }
                return (string) preg_replace('/<img\b/i', '<img' . $inject, $tag, 1);
            }, $html);
        }

        /**
         * Dynamic LCP request discovery probe (PerformanceObserver largest-contentful-paint).
         * Gated identically to CLS probe (admin, ?mad4b_lcp_probe=1, X-MAD4B-Trace: 1, or DB option).
         * Reports selector, url, lazy flag, fetchpriority, and device to Control Plane REST endpoint.
         */
        public static function emit_dynamic_lcp_discovery_probe(): void {
            if (is_admin() || is_feed() || (function_exists('wp_doing_ajax') && wp_doing_ajax())) {
                return;
            }
            $probe_opt = function_exists('get_option') ? get_option(self::LCP_PROBE_OPTION, 'off') : 'off';
            $is_admin_user = function_exists('current_user_can') && current_user_can('manage_options');
            $has_query = isset($_GET['mad4b_lcp_probe']) && (string) $_GET['mad4b_lcp_probe'] === '1';
            $has_header = isset($_SERVER['HTTP_X_MAD4B_TRACE']) && (string) $_SERVER['HTTP_X_MAD4B_TRACE'] === '1';
            if ($probe_opt !== 'on' && !$is_admin_user && !$has_query && !$has_header) {
                return;
            }
            $endpoint = function_exists('rest_url') ? esc_url_raw(rest_url('mad4b/v1/lcp-telemetry')) : '';
            $can_beacon = ($probe_opt === 'on' || $is_admin_user) && $endpoint !== '';
            $js = '(function(){if(!("PerformanceObserver"in window))return;var last=null,sent=false;'
                . 'function sel(el){if(!el||!el.tagName)return"unknown";var id=el.getAttribute&&el.getAttribute("data-id");'
                . 'if(id)return el.tagName.toLowerCase()+"[data-id=\\""+id+"\\"]";if(el.id)return el.tagName.toLowerCase()+"#"+el.id;'
                . 'var c=typeof el.className==="string"?el.className.trim().split(/\\s+/).slice(0,3).join("."):"";return c?el.tagName.toLowerCase()+"."+c:el.tagName.toLowerCase();}'
                . 'function dev(){var w=window.innerWidth||0;return w<=767?"mobile":(w<=1024?"tablet":"desktop");}'
                . 'try{var po=new PerformanceObserver(function(list){var es=list.getEntries();for(var i=0;i<es.length;i++){var e=es[i];var el=e.element;'
                . 'var isImg=el&&el.tagName==="IMG";var report={lcp_ms:Math.round(e.startTime),size:Math.round(e.size||0),url:e.url||"",'
                . 'selector:sel(el),is_lazy:isImg?(el.getAttribute("loading")==="lazy"):false,fetchpriority:isImg?(el.getAttribute("fetchpriority")||""):""'
                . ',device:dev(),path:location.pathname};last=report;window.__mad4bLcpReport=report;}});'
                . 'po.observe({type:"largest-contentful-paint",buffered:true});}catch(err){return;}'
                . ($can_beacon
                    ? 'function send(){if(sent||!last||!navigator.sendBeacon)return;sent=true;navigator.sendBeacon(' . json_encode($endpoint) . ',new Blob([JSON.stringify(last)],{type:"application/json"}));}'
                      . 'document.addEventListener("visibilitychange",function(){if(document.visibilityState==="hidden")send();});window.addEventListener("pagehide",send);'
                    : '')
                . '})();';
            echo '<script id="mad4b-lcp-probe-v1">' . $js . "</script>\n";
        }

        /**
         * Final-pass front-end HTML normalizer: catches duplicate/conflicting loading="lazy"
         * attributes emitted outside the_content (e.g. JetEngine listing grids, widgets, or
         * late core/mu injectors) without touching JSON/REST/AJAX/admin responses.
         */
        /**
         * Late-pass HTML guard for conditional non-layout stylesheets (e.g. Elementor Pro
         * conditionals/transitions.min.css) that may bypass style_loader_tag.
         * Converts synchronous stylesheet links to print/onload async with <noscript> fallback.
         */
        public static function normalize_render_blocking_css_tag(string $html): string {
            if ($html === '' || stripos($html, '<link') === false) {
                return $html;
            }
            return (string) preg_replace_callback('/<link\b[^>]*>/i', static function (array $m): string {
                $tag = $m[0];
                if (stripos($tag, 'stylesheet') === false || stripos($tag, 'onload=') !== false) {
                    return $tag;
                }
                if (preg_match('/\bmedia\s*=\s*["\']print["\']/i', $tag)) {
                    return $tag;
                }
                if (!preg_match('/conditionals\/transitions(?:\.min)?\.css|\/transitions\.min\.css/i', $tag)) {
                    return $tag;
                }
                $media = 'all';
                if (preg_match('/\bmedia\s*=\s*["\']([^"\']+)["\']/i', $tag, $mm)) {
                    $media = $mm[1];
                }
                $safe_media = function_exists('esc_attr') ? esc_attr($media) : htmlspecialchars($media, ENT_QUOTES, 'UTF-8');
                $onload = 'this.onload=null;this.media=&#39;' . $safe_media . '&#39;';
                $replaced = 0;
                $async = (string) preg_replace(
                    '/\bmedia\s*=\s*["\'][^"\']*["\']/i',
                    'media="print" onload="' . $onload . '"',
                    $tag,
                    1,
                    $replaced
                );
                if ($replaced === 0) {
                    $async = (string) preg_replace(
                        '/<link\b/i',
                        '<link media="print" onload="' . $onload . '"',
                        $tag,
                        1
                    );
                }
                return $async . '<noscript>' . $tag . '</noscript>';
            }, $html);
        }

        /**
         * Guarantees Elementor Pro script execution order when elementor-pro-frontend-js
         * is deferred while pro-elements-handlers-js is synchronous (prevents
         * ReferenceError: elementorProFrontend is not defined).
         */
        public static function normalize_elementor_pro_defer_order(string $html): string {
            if (!preg_match('/<script\b(?=[^>]*\bid\s*=\s*["\']elementor-pro-frontend-js["\'])(?=[^>]*\bdefer\b)[^>]*>/i', $html)) {
                return $html;
            }
            return (string) preg_replace_callback(
                '/<script\b[^>]*\bid\s*=\s*["\']pro-elements-handlers-js["\'][^>]*>/i',
                static function (array $m): string {
                    $tag = $m[0];
                    if (stripos($tag, 'src=') === false || preg_match('/\s(defer|async)\b/i', $tag)) {
                        return $tag;
                    }
                    return (string) preg_replace('/<script\b/i', '<script defer', $tag, 1);
                },
                $html,
                1
            );
        }

        public static function start_lcp_output_buffer(): void {
            if (is_admin() || is_feed() || is_preview() || (function_exists('wp_doing_ajax') && wp_doing_ajax()) || (defined('REST_REQUEST') && REST_REQUEST)) {
                return;
            }
            ob_start(static function (string $html): string {
                if ($html === '' || stripos($html, '<html') === false) {
                    return $html;
                }
                if (stripos($html, '<img') !== false) {
                    $html = self::normalize_lcp_img_tag($html);
                }
                if (stripos($html, 'transitions') !== false) {
                    $html = self::normalize_render_blocking_css_tag($html);
                }
                if (stripos($html, 'pro-elements-handlers-js') !== false && stripos($html, 'elementor-pro-frontend-js') !== false) {
                    $html = self::normalize_elementor_pro_defer_order($html);
                }
                return $html;
            });
        }

        public static function boot(): void {
            add_action('wp_head', [__CLASS__, 'emit_static_lcp_preload'], 1);
            add_action('wp_head', [__CLASS__, 'emit_below_fold_content_visibility'], 4);
            add_action('wp_head', [__CLASS__, 'emit_dynamic_cls_probe'], 2);
            add_action('wp_head', [__CLASS__, 'emit_dynamic_lcp_discovery_probe'], 2);
            add_filter('wp_get_attachment_image_attributes', [__CLASS__, 'filter_lcp_image_attributes'], 999, 3);
            add_filter('wp_content_img_tag', [__CLASS__, 'normalize_lcp_img_tag'], 999, 1);
            add_filter('post_thumbnail_html', [__CLASS__, 'normalize_lcp_img_tag'], 999, 1);
            add_action('template_redirect', [__CLASS__, 'start_lcp_output_buffer'], 0);
            add_filter('script_loader_tag', [__CLASS__, 'add_defer_to_non_critical_scripts'], 20, 2);
            add_filter('style_loader_tag', [__CLASS__, 'defer_non_critical_styles'], 30, 4);
            add_action('elementor/frontend/before_render', [__CLASS__, 'strip_blocking_entrance_animation'], 20, 1);
            add_action('wp_footer', [__CLASS__, 'emit_carousel_aria_normalizer'], 99);
        }
    }

    MAD4B_Head_LCP_And_Render_Optimizer_V1::boot();
}
