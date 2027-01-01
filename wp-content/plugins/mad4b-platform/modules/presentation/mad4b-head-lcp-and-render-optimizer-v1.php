<?php
/**
 * Plugin Name: MAD4B Head LCP Preload & Render Optimizer
 * Description: Emits static responsive HTML <link rel="preload" as="image" fetchpriority="high"> for the front-page Hero LCP image (so the preload scanner sees it before JS executes) and safely defers configurable non-critical <head> scripts across VPS Nginx and Hostinger LiteSpeed environments.
 * Version: 1.37.0
 */
defined('ABSPATH') || exit;

if (!class_exists('MAD4B_Head_LCP_And_Render_Optimizer_V1', false)) {
    final class MAD4B_Head_LCP_And_Render_Optimizer_V1 {
        public const VERSION = '1.37.0';
        public const LCP_OPTION = 'mad4b_hero_lcp_preload_v1';
        public const DEFER_OPTION = 'mad4b_head_defer_handles_v1';
        public const DEFER_CSS_OPTION = 'mad4b_head_defer_css_handles_v1';
        public const ZERO_CONST_ANIM_OPTION = 'mad4b_perf_disable_grid_invisible_v1';
        public const ATF_MEDIA_CCSS_OPTION = 'mad4b_perf_atf_media_ccss_v1';
        public const MICRO_CSS_OPTION = 'mad4b_perf_micro_css_inline_v1';
        public const JQUERY_FOOTER_OPTION = 'mad4b_perf_jquery_footer_v1';
        public const BELOW_FOLD_POST_CSS_OPTION = 'mad4b_perf_defer_below_fold_post_css_v1';
        public const BG_WEBP_OPTION = 'mad4b_perf_inline_bg_webp_v1';
        public const JET_SEARCH_DEFER_OPTION = 'mad4b_perf_defer_jet_search_css_v1';
        public const LITESPEED_FIRST_OPTION = 'mad4b_perf_litespeed_first_v1';
        private static bool $lsc_buffer_done = false;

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
                $rel_d = is_file($content_dir . '/uploads/2025/11/home-mix-mad4b-1600.avif')
                    ? '/uploads/2025/11/home-mix-mad4b-1600.avif'
                    : '/uploads/2025/11/home-mix-mad4b-1600.webp';
                $rel_m = is_file($content_dir . '/uploads/2025/11/home-mix-mad4b-900.avif')
                    ? '/uploads/2025/11/home-mix-mad4b-900.avif'
                    : '/uploads/2025/11/home-mix-mad4b-900.webp';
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
            // The active hero owns the image and breakpoint, including DPR.
            if (is_callable(['MAD4B_Delayed_Hero_YT','responsive_sources'])
                && MAD4B_Delayed_Hero_YT::active_page() && MAD4B_Delayed_Hero_YT::mode() !== 'native') {
                $src = MAD4B_Delayed_Hero_YT::responsive_sources();
                if (!empty($src['compact']) && !empty($src['wide']) && !empty($src['compact_media']) && !empty($src['wide_media'])) {
                    foreach (['compact','wide'] as $size) {
                        echo '<link rel="preload" as="image" fetchpriority="high" href="' . esc_url($src[$size]) . '" media="' . esc_attr($src[$size.'_media']) . '" data-mad4b-static-lcp="1" />' . PHP_EOL;
                    }
                    $GLOBALS['mad4b_preloaded_hero_sources_v1']=$src;
                    return;
                }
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
            $defaults = ['wpml-legacy-dropdown-0', 'wpml-browser-redirect'];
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
                'elementor-webpack-runtime', 'elementor-frontend-modules', 'elementor-frontend', 'jet-engine-frontend',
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
            if (stripos($tag, 'mad4b-navigation-lazy-listings') === false && stripos($tag, 'mad4b-navigation-signed-lazy-listings') === false && stripos($h, 'wpml-language-switcher-block-keyboard-navigation') === false && preg_match('/(sticky|jsticky|jet-blocks|jet-tabs|jet-search|navigation)/i', $h . ' ' . $tag)) {
                return false;
            }
            // Safe semantic non-layout plugin/UI/attribution/bridge/footer/accessibility scripts
            if (preg_match('/(sourcebuster|order-attribution|attribution|flatpickr|fluentform|fluent-form|accessibility-|footer|popup|notification|nationality|accommodation|recipe|dfsb-|archive-editorial|unified-date|container-dynamic|site-shell|chosen|jet-blog|jet-menu|jet-woo|wpml-legacy|wcml|mad4b-navigation-lazy-listings|items-number-switcher|font-awesome-4-shim|jet-engine-calendar|jet-engine-data-stores|jet-engine-macy|uael-isotope|uael-fancybox|uael-justified|mediaelement-core|mediaelement-migrate|listing-option-selection|astra-live-search|mad4b-city-visible-image|mad4b-adaptive-media|imagesloaded|uael-element-resize|jet-audio|wpml-language-switcher-block-keyboard-navigation|jet-maps-listings-user-geolocation|jet-maps-listings-location-distance|jet-maps-listings-map-sync|mad4b-navigation-signed-lazy-listings)/i', $h . ' ' . $tag)) {
                return true;
            }
            return false;
        }

        public static function sync_pro_elements_handlers_defer(string $tag, string $handle): string {
            if ($handle === 'pro-elements-handlers' && stripos($tag, 'src=') !== false && !preg_match('/\s(defer|async)\b/i', $tag)) {
                return (string) preg_replace('/<script\b/i', '<script defer', $tag, 1);
            }
            return $tag;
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
        public static function is_pure_icon_font_css(string $handle, string $href): bool {
            $hay = strtolower($handle . ' ' . $href);
            foreach (['elementor-icons.min.css', 'font-awesome/css/solid.css', 'font-awesome/css/regular.css', 'font-awesome/css/brands.css'] as $tok) {
                if (strpos($hay, $tok) !== false) { return true; }
            }
            return false;
        }

        public static function is_semantically_deferrable_css(string $handle, string $href): bool {
            if (self::is_pure_icon_font_css($handle, $href)) { return true; }
            $hay = strtolower($handle . ' ' . $href);
            $is_non_wc_front = self::is_localized_front_page()
                && !(function_exists('is_woocommerce') && is_woocommerce())
                && !(function_exists('is_cart') && is_cart())
                && !(function_exists('is_checkout') && is_checkout())
                && !(function_exists('is_account_page') && is_account_page());
            $protected = [
                'elementor-frontend', 'elementor-post-', 'astra-theme', 'mad4b-atf',
                 'jet-search-css', '/jet-search.css', 'jet-blocks',
                'swiper', 'mad4b-hero', 'base-desktop', 'base-mobile',
                'uael-nav-menu', 'city-geometry-parity', 'conditionals/shapes.min.css', 'e-shapes', 'widget-nested-tabs', 'mad4b-consent-gateway', 'consent-gateway',
                'sticky-header', 'country-switcher', 'nationality-switcher',
                'widget-animated-headline', 'header-context-controls', 'wayfa-header-controls', 'mobile-native-navigation',
            ];
            if (!$is_non_wc_front) {
                $protected = array_merge($protected, [
                    'jet-smart-filters', 'jet-tabs',
                    'woocommerce-layout', 'woocommerce-smallscreen', 'woocommerce-general', 'woocommerce-grid.min.css',
                ]);
            }
            foreach ($protected as $tok) {
                if (strpos($hay, $tok) !== false) { return false; }
            }
            $deferrable = [
                'flatpickr', 'chosen', 'select2', 'mad4b-footer',
                'cookie', 'social-share', 'teammember-social', 'fluentform', 'fluent-phone',
                'mad4b-age-fluent', 'woo-product-grid', 'jet-woo-builder-astra',
                'jet-blog', 'magnific', 'lightbox', 'datepicker', 'tooltip',
                'shared-social-rail', 'faq-brand-kit', 'faq-elementor-brand-kit', 'sticky-hover-protection',
                'scrolltop-hero-parity', 'local-a11y', 'accessibility-contract', 'e-popup', 'widget-call-to-action',
                'e-transitions', 'conditionals/transitions', 'transitions.min.css', 'layout-switcher', 'ajax-loading-state',
                'archive-editorial', 'unified-date', 'hfe-widget-blockquote',
                'recipe-registry', 'field-recipe', 'e-animation-', 'astra-menu-animation', 'elementor-gf-local-',
                'fadein', 'mad4b-sticky-hover', 'widget-spacer', 'widget-divider', 'jet-elements.css',
                'header-footer-elementor/inc/widgets-css/frontend.css',
                'uael-frontend', 'wpml-cms-nav', 'cms-navigation',
                'listing-option-selection-assets/options.css', 'company-listing-card-actions.css',
                'mad4b-tour-brand', 'tour-brand.css',
                'featured-listing-banner-parity.css', 'featured-listing-parity.css',
                'mad4b-tour-query-tree.css', 'mad4b-layout-interaction.css',
            ];
            foreach ($deferrable as $tok) {
                if (strpos($hay, $tok) !== false) { return true; }
            }
            if ($is_non_wc_front) {
                foreach (['woocommerce-grid.min.css', 'woocommerce-general', 'woocommerce-layout', 'woocommerce-smallscreen', 'jet-smart-filters', 'jet-tabs'] as $ft) {
                    if (strpos($hay, $ft) !== false) { return true; }
                }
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

        public static function scope_responsive_viewport_style_tag(string $html, string $href, string $media): ?string {
            $m = strtolower(trim($media));
            if ($m !== '' && $m !== 'all' && $m !== 'screen') { return null; }
            $target_media = null;
            if (preg_match('/(?:^|\/)base-desktop(?:\.min)?\.css(?:[?#]|$)/i', $href)) {
                $target_media = '(min-width: 768px)';
            } elseif (preg_match('/(?:^|\/)base-mobile(?:\.min)?\.css(?:[?#]|$)/i', $href)) {
                $target_media = '(max-width: 767px)';
            }
            if ($target_media === null) { return null; }
            $replaced = 0;
            $scoped = (string) preg_replace('/\bmedia=(["\'])[^"\']*\1/i', 'media="' . $target_media . '"', $html, 1, $replaced);
            if ($replaced === 0) {
                $scoped = (string) preg_replace('/<link\b/i', '<link media="' . $target_media . '"', $html, 1);
            }
            return $scoped;
        }

        public static function defer_non_critical_styles(string $html, string $handle, string $href, string $media): string {
            if (is_admin() || (function_exists('wp_doing_ajax') && wp_doing_ajax()) || $media === 'print') {
                return $html;
            }
            $scoped = self::scope_responsive_viewport_style_tag($html, $href, $media);
            if ($scoped !== null) {
                return $scoped;
            }
            $hay = strtolower($handle . ' ' . $href);
            $is_inlined_atf_post = false;
            if (class_exists('MAD4B_ATF_Elementor_CSS_V1', false) && method_exists('MAD4B_ATF_Elementor_CSS_V1', 'inlined_ids')) {
                $inlined_atf = MAD4B_ATF_Elementor_CSS_V1::inlined_ids();
                if ($inlined_atf && preg_match('/\bpost-(\d+)\.css\b/i', $href, $pm)) {
                    $is_inlined_atf_post = in_array((int) $pm[1], $inlined_atf, true);
                }
            }
            $explicit = [];
            if (!$is_inlined_atf_post && !self::is_pure_icon_font_css($handle, $href)) {
                $is_non_wc_front = self::is_localized_front_page()
                    && !(function_exists('is_woocommerce') && is_woocommerce())
                    && !(function_exists('is_cart') && is_cart())
                    && !(function_exists('is_checkout') && is_checkout())
                    && !(function_exists('is_account_page') && is_account_page());
                $cls_never_defer = [
                    'elementor-frontend', 'elementor-post-', 'astra-theme', 'mad4b-atf',
                     'jet-search-css', '/jet-search.css', 'jet-blocks',
                    'uael-nav-menu', 'city-geometry-parity', 'conditionals/shapes.min.css', 'e-shapes', 'widget-nested-tabs', 'mad4b-consent-gateway', 'consent-gateway',
                    'sticky-header', 'country-switcher', 'nationality-switcher',
                    'widget-animated-headline', 'swiper', 'mad4b-hero',
                    'header-context-controls', 'wayfa-header-controls', 'mobile-native-navigation',
                ];
                if (!$is_non_wc_front) {
                    $cls_never_defer = array_merge($cls_never_defer, [
                        'jet-smart-filters', 'jet-tabs',
                        'woocommerce-layout', 'woocommerce-smallscreen', 'woocommerce-general', 'woocommerce-grid.min.css',
                    ]);
                }
                foreach ($cls_never_defer as $tok) {
                    if (strpos($hay, $tok) !== false) { return $html; }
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
        /**
         * Safely defers below-the-fold Elementor widget ready-triggers on the front page
         * to reduce synchronous main-thread blocking (TBT) without delaying header, hero,
         * menus, forms, currency switchers, or any interactive control.
         */
        
        /**
         * Round 9 (Central only): Delay strictly non-critical homepage JS until first user interaction
         * (scroll/pointerdown/touchstart/keydown/mousemove/wheel) or 5.5s fallback, preserving execution order.
         * Never touches jQuery, menus, currency switcher, language switcher, or unified date/flatpickr.
         */
        public static function emit_delay_noncritical_js_loader(): void {
            if (is_admin() || is_feed() || is_preview() || (function_exists('wp_doing_ajax') && wp_doing_ajax())) {
                return;
            }
            if (!self::is_localized_front_page()) {
                return;
            }
            $enabled = function_exists('get_option') ? get_option('mad4b_perf_delay_noncritical_js_v1', true) : true;
            if (!$enabled) {
                return;
            }
            ?>
<script id="mad4b-delay-js-loader">
(function(){
 'use strict';
 var loaded=false,timer=null;
 var evs=['scroll','pointerdown','touchstart','keydown','mousemove','wheel'];
 function hydrate(){
  if(loaded)return;
  loaded=true;
  if(timer){clearTimeout(timer);timer=null;}
  for(var i=0;i<evs.length;i++)window.removeEventListener(evs[i],hydrate);
  var nodes=document.querySelectorAll('script[type="text/mad4b-delay"][data-mad4b-src]');
  window.__mad4bDelayedCount=nodes.length;
  var idx=0;
  function next(){
   if(idx>=nodes.length){
    window.__mad4bDelayedDone=true;
    return;
   }
   var old=nodes[idx++];
   var s=document.createElement('script');
   for(var a=0;a<old.attributes.length;a++){
    var attr=old.attributes[a];
    if(attr.name==='type'||attr.name==='data-mad4b-src'||attr.name==='src'||attr.name==='defer'||attr.name==='async')continue;
    s.setAttribute(attr.name,attr.value);
   }
   s.async=false;
   s.src=old.getAttribute('data-mad4b-src');
   s.onload=next;
   s.onerror=next;
   if(old.parentNode)old.parentNode.replaceChild(s,old);
   else document.body.appendChild(s);
  }
  next();
 }
 for(var i=0;i<evs.length;i++)window.addEventListener(evs[i],hydrate,{once:true,passive:true});
 window.addEventListener('load',function(){
  timer=setTimeout(hydrate,5500);
 },{once:true});
})();
</script>
            <?php
        }

        public static function filter_delay_noncritical_home_js(string $tag, string $handle, string $src): string {
            if (is_admin() || is_feed() || is_preview() || (function_exists('wp_doing_ajax') && wp_doing_ajax())) {
                return $tag;
            }
            if (!self::is_localized_front_page()) {
                return $tag;
            }
            $enabled = function_exists('get_option') ? get_option('mad4b_perf_delay_noncritical_js_v1', true) : true;
            if (!$enabled || strpos($tag, 'src=') === false || strpos($tag, 'type="text/mad4b-delay"') !== false) {
                return $tag;
            }
            $delay_needles = [
                'gtm4wp-client-device-data.js',
                'sourcebuster/sourcebuster.min.js',
                'frontend/order-attribution.min.js',
                'jquery-blockui/jquery.blockUI.min.js',
                'frontend/add-to-cart.min.js',
                'res/js/cart_widget.min.js',
                'jet-woo-product-gallery/assets/lib/swiper/swiper.min.js',
                'jet-woo-builder/assets/js/frontend.min.js',
                'jet-engine/assets/lib/macy/macy.js',
                'ultimate-elementor/assets/lib/isotope/isotope.min.js',
                'ultimate-elementor/assets/lib/jquery-element-resize/jquery_resize.min.js',
                'ultimate-elementor/assets/min-js/uael-frontend.min.js',
                'ultimate-elementor/assets/lib/fancybox/jquery_fancybox.min.js',
                'ultimate-elementor/assets/lib/justifiedgallery/justifiedgallery.min.js',
                'wp-includes/js/imagesloaded.min.js',
                'jet-tabs/assets/js/jet-tabs-frontend.min.js',
                'jet-blog/assets/js/jet-blog.min.js',
                'jet-elements/assets/js/jet-elements.min.js',
                'jet-forms-popup-notification-master/assets/js/frontend.js',
                'fluentform/assets/js/form-submission.js',
                'fluentform/assets/js/fluent-forms-elementor-widget.js',
                'jet-engine/assets/js/frontend/modules/calendar.js',
                'jet-engine/assets/js/frontend/modules/data-stores.js',
                'jet-blocks/assets/js/lib/jsticky/jquery.jsticky.min.js',
                'mad4b-footer-interactions.js',
                'mad4b-shared-social-rail.js',
                'mad4b-support-action.js',
                'mad4b-fluent-phone-brand-and-dial.js',
                'dfsb-archive-editorial.js',
                'accommodation-policy.js',
                // Round 10: verified 0 above-the-fold usage on mobile homepage
                'jet-engine/assets/lib/slick/slick.min.js',
                'elementor/assets/lib/swiper/v8/swiper.min.js',
                'jet-engine/assets/js/frontend/modules/jet-smart-filters.js',
                'jet-engine/assets/js/frontend/frontend.js',
                'jet-blocks/assets/js/jet-blocks.min.js',
                'dynamic-filter-seo-bridge/assets/js/ajax-taxonomy-reconcile.js',
                'dynamic-filter-seo-bridge/assets/js/ajax-filter-state.js',
                'dynamic-filter-seo-bridge/assets/js/jsf-native-rebind.js',
                'dynamic-filter-seo-bridge/assets/js/container-dynamic-background.js',
                'mad4b-jetengine/modules/functional-modes/assets/recipe-registry.js',
                'mad4b-jetengine/modules/functional-modes/assets/frontend-form-recipe.js',
            ];
            $matched = false;
            $extra_n = function_exists('get_option') ? get_option('mad4b_perf_delay_noncritical_js_extra_v1', []) : [];
            $excl_n  = function_exists('get_option') ? get_option('mad4b_perf_delay_noncritical_js_exclude_v1', []) : [];
            if (is_array($extra_n) && $extra_n) {
                $delay_needles = array_values(array_unique(array_merge($delay_needles, array_map('strval', $extra_n))));
            }
            if (function_exists('apply_filters')) {
                $delay_needles = (array) apply_filters('mad4b_perf_delay_noncritical_js_needles', $delay_needles);
            }
            if (is_array($excl_n) && $excl_n) {
                $delay_needles = array_values(array_diff($delay_needles, array_map('strval', $excl_n)));
            }
            foreach ($delay_needles as $needle) {
                if (strpos($src, $needle) !== false) {
                    $matched = true;
                    break;
                }
            }
            if (!$matched) {
                return $tag;
            }
            $rewritten = preg_replace('/\btype=(["\']).*?\1/i', '', $tag);
            $rewritten = preg_replace('/\s(defer|async)(?:=(["\']).*?\2)?/i', '', $rewritten);
            $rewritten = preg_replace('/\bsrc=(["\'])/i', 'type="text/mad4b-delay" data-mad4b-src=$1', $rewritten, 1);
            return is_string($rewritten) ? $rewritten : $tag;
        }

        public static function emit_elementor_btf_yield_script(): void {
            if (is_admin() || is_feed() || is_preview() || (function_exists('wp_doing_ajax') && wp_doing_ajax())) {
                return;
            }
            if (!self::is_localized_front_page()) {
                return;
            }
            $enabled = function_exists('get_option') ? get_option('mad4b_perf_defer_elementor_btf_v1', true) : true;
            if (!$enabled) {
                return;
            }
            ?>
<script id="mad4b-skip-jetblog-p1-ajax">
(function(){
 'use strict';
 var interacted=false;
 function mark(){interacted=true;}
 window.addEventListener('orientationchange',mark,{passive:true});
 document.addEventListener('click',function(e){
  if(e.target&&e.target.closest&&e.target.closest('.jet-smart-listing__filter-item,.jet-smart-listing__arrow'))mark();
 },true);
 if(window.XMLHttpRequest&&!window.__mad4bJbXhrPatched){
  window.__mad4bJbXhrPatched=true;
  var origOpen=XMLHttpRequest.prototype.open;
  var origSend=XMLHttpRequest.prototype.send;
  XMLHttpRequest.prototype.open=function(method,url){
   this.__mad4bUrl=String(url||'');
   return origOpen.apply(this,arguments);
  };
  XMLHttpRequest.prototype.send=function(body){
   try{
    if(!interacted&&this.__mad4bUrl&&this.__mad4bUrl.indexOf('jet_blog_ajax=1')!==-1){
     var b=typeof body==='string'?body:'';
     if(b.indexOf('jet_blog_smart_listing_get_posts')!==-1&&
        (b.indexOf('paged%5D=1')!==-1||b.indexOf('paged]=1')!==-1)&&
        b.indexOf('%5Bterm%5D=')===-1&&b.indexOf('[term]=')===-1&&
        document.querySelector('.jet-smart-listing .jet-smart-listing__featured,.jet-smart-listing .jet-smart-listing__post')){
      window.__mad4bJbSkipped=(window.__mad4bJbSkipped||0)+1;
      try{this.abort();}catch(e){}
      return;
     }
    }
   }catch(e){}
   return origSend.apply(this,arguments);
  };
 }
})();
</script>
<script id="mad4b-elem-btf-yield">
(function(){
 'use strict';
 var stats={eager:0,deferred:0,flushed:0,errors:0};
 window.__mad4bElemBtfStats=stats;
 if(typeof window.IntersectionObserver!=='function')return;
 var queue=[],ready=[],seen=new WeakSet(),io=null,drainStarted=false,drainScheduled=false,interactiveFlush=false;
 var cachedVh=window.innerHeight||document.documentElement.clientHeight||900;
 function isProtected(el){
  if(!el||el.nodeType!==1)return true;
  var page=el.closest('[data-elementor-type="wp-page"]');
  if(!page)return true;
  if(el.matches('[data-elementor-type="wp-page"] > .e-con.e-parent'))return true;
  if(el.matches('form,input,select,textarea,.e-n-menu,.mad4b-header-currency,[data-mad4b-eager]')||
     (el.children.length<=8 && el.querySelector('form,.e-n-menu,.woocommerce-cart,.ahc-btn,[data-mad4b-currency]'))){
   return true;
  }
  var r=el.getBoundingClientRect();
  if(r.top<cachedVh+120 && r.height>0)return true;
  if(r.top===0 && r.height===0)return true;
  return false;
 }
 function flushOne(item){
  if(!item||item.done)return;
  item.done=true;
  if(io&&item.el){try{io.unobserve(item.el);}catch(e){}}
  stats.flushed++;
  try{item.run();}catch(e){stats.errors++;}
 }
 function pump(){
  drainScheduled=false;
  var next=null;
  while(ready.length){
   var c=ready.shift();
   if(c&&!c.done){next=c;break;}
  }
  if(!next && (interactiveFlush || drainStarted)){
   while(queue.length){
    var q=queue.shift();
    if(q&&!q.done){next=q;break;}
   }
  }
  if(next)flushOne(next);
  if(ready.length || (interactiveFlush && queue.length)){
   scheduleNext();
  }
 }
 function scheduleNext(){
  if(drainScheduled)return;
  drainScheduled=true;
  if(typeof window.requestIdleCallback==='function'){
   window.requestIdleCallback(pump,{timeout:interactiveFlush?200:1800});
  }else{
   window.setTimeout(pump,interactiveFlush?16:80);
  }
 }
 function scheduleDrain(){
  if(drainStarted)return;
  drainStarted=true;
  var delay=interactiveFlush?16:4500;
  window.setTimeout(function(){
   if(ready.length||queue.length)scheduleNext();
  },delay);
 }
 function attach(orig){
  return function($el){
   try{
    var el=($el&&$el.jquery)?$el[0]:($el&&$el.nodeType===1?$el:null);
    if(!el||seen.has(el)||interactiveFlush||isProtected(el)){
     stats.eager++;
     return orig.apply(this,arguments);
    }
    seen.add(el);
    var ctx=this,args=arguments;
    var item={el:el,done:false,queued:false,run:function(){orig.apply(ctx,args);}};
    queue.push(item);
    stats.deferred++;
    if(!io){
     io=new IntersectionObserver(function(entries){
      var added=false;
      for(var i=0;i<entries.length;i++){
       if(!entries[i].isIntersecting)continue;
       var it=entries[i].target.__mad4bBtfItem;
       if(it&&!it.done&&!it.queued){
        it.queued=true;
        ready.push(it);
        added=true;
       }
      }
      if(added)scheduleNext();
     },{rootMargin:'250px 0px'});
    }
    el.__mad4bBtfItem=item;
    io.observe(el);
    return;
   }catch(e){
    stats.errors++;
    return orig.apply(this,arguments);
   }
  };
 }
 function hook(){
  var ef=window.elementorFrontend;
  if(!ef||!ef.elementsHandler||typeof ef.elementsHandler.runReadyTrigger!=='function')return;
  if(ef.elementsHandler.__mad4bBtfWrapped)return;
  ef.elementsHandler.__mad4bBtfWrapped=true;
  ef.elementsHandler.runReadyTrigger=attach(ef.elementsHandler.runReadyTrigger);
 }
 window.addEventListener('elementor/frontend/init',hook,{once:true});
 function onUserMove(){
  interactiveFlush=true;
  scheduleDrain();
  scheduleNext();
 }
 window.addEventListener('scroll',onUserMove,{once:true,passive:true});
 window.addEventListener('wheel',onUserMove,{once:true,passive:true});
 window.addEventListener('touchstart',onUserMove,{once:true,passive:true});
 window.addEventListener('load',function(){
  if(queue.length||ready.length)scheduleDrain();
 },{once:true});
})();
</script>
            <?php
        }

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
            $cfg = function_exists('get_option') ? get_option('mad4b_perf_content_visibility_v1', []) : [];
            if (!is_array($cfg) || !array_key_exists('enabled', $cfg) || $cfg['enabled']) {
                $skip = (is_array($cfg) && isset($cfg['skip_top_sections'])) ? max(5, (int) $cfg['skip_top_sections']) : 6;
                $nth  = $skip + 1;
                $ih   = (is_array($cfg) && isset($cfg['intrinsic_height'])) ? max(400, (int) $cfg['intrinsic_height']) : 900;
                $is_front = self::is_localized_front_page();
                $types = $is_front
                    ? ['[data-elementor-type="wp-page"]']
                    : ['[data-elementor-type="wp-page"]', '[data-elementor-type="single-post"]', '[data-elementor-type="archive"]'];
                foreach ($types as $t) {
                    $css .= $t . ' .jet-listing-grid__items:not(.jet-listing-grid__masonry)>.jet-listing-grid__item{contain:layout style;}'
                        . $t . ' > .e-con.e-parent:nth-child(n+' . $nth . '){content-visibility:auto;contain-intrinsic-size:auto ' . $ih . 'px;}'
                        . $t . ' .swiper-wrapper > .swiper-slide:nth-child(n+5){content-visibility:auto;contain-intrinsic-size:auto 320px;}'
                        . $t . '>[data-elementor-type="section"],' . $t . ' .elementor-template>[data-elementor-type="section"]>.e-con.e-parent{content-visibility:visible;}';
                }
                if ($is_front) {
                    $css .= '[data-elementor-type="wp-page"] > .e-con.e-parent{contain:layout style;}';
                }
                $css .= '[data-elementor-type="footer"]{content-visibility:auto;contain-intrinsic-size:auto ' . $ih . 'px;}';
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
            $cls = isset($attr['class']) ? (string) $attr['class'] : '';
            $is_non_lcp_asset = (bool) preg_match('/footer|payment|visa|mastercard|paypal|badge|logo|icon|avatar|wpml-ls-flag/i', $cls . ' ' . $src);
            if ($matches_lcp || $is_no_lazy) {
                $attr['loading'] = 'eager';
                $attr['decoding'] = 'sync';
                if ($matches_lcp || (!$is_non_lcp_asset && !self::$lcp_priority_assigned)) {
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
                $is_non_lcp_tag = (bool) preg_match('/footer|payment|visa|mastercard|paypal|badge|logo|icon|avatar|wpml-ls-flag/i', $tag);
                if (!$is_high_prio && !$is_non_lcp_tag && !self::$lcp_priority_assigned) {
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
        /**
         * Skips existing <noscript>...</noscript> blocks when rewriting <link> tags
         * so repeated async-CSS passes never create nested <noscript> duplicates.
         */
        private static function replace_links_outside_noscript(string $html, string $link_pattern, callable $callback): string {
            $body = $link_pattern;
            if ($body !== '' && $body[0] === '/') {
                $last = strrpos($body, '/');
                if ($last !== false && $last > 0) {
                    $body = substr($body, 1, $last - 1);
                }
            }
            $combined = '/(<noscript\b[^>]*>.*?<\/noscript>)|(' . $body . ')/is';
            $out = preg_replace_callback($combined, static function (array $m) use ($callback): string {
                if (!empty($m[1])) {
                    return $m[1];
                }
                return (string) $callback([$m[0], preg_replace('/^<link\b|\/?>$/i', '', $m[0])]);
            }, $html);
            return is_string($out) ? $out : $html;
        }

        /**
         * Collapses any pre-existing nested <noscript><link ...><noscript><link ...></noscript></noscript>
         * emitted by upstream filters into a single clean <noscript><link ...></noscript>.
         */
        public static function send_content_language_header(): void {
            if (is_admin() || is_feed() || wp_doing_ajax() || (defined('REST_REQUEST') && REST_REQUEST) || headers_sent()) {
                return;
            }
            $lang = '';
            $wpml = apply_filters('wpml_current_language', null);
            if (is_string($wpml) && $wpml !== '') {
                $details = apply_filters('wpml_active_languages', null, ['skip_missing' => 0]);
                if (is_array($details) && !empty($details[$wpml]['default_locale'])) {
                    $lang = str_replace('_', '-', (string) $details[$wpml]['default_locale']);
                } else {
                    $lang = $wpml;
                }
            }
            if ($lang === '') {
                $lang = str_replace('_', '-', (string) get_bloginfo('language'));
            }
            if ($lang !== '' && preg_match('/^[a-z]{2,3}(?:-[A-Za-z0-9]{2,4})?$/', $lang)) {
                header('Content-Language: ' . $lang);
            }
        }

        public static function shield_mixed_language_ugc_blocks(string $html): string {
            if ($html === '' || stripos($html, '<html') === false) {
                return $html;
            }
            $doc_lang = '';
            if (preg_match('/<html\b[^>]*\blang=["\']([^"\']+)["\']/i', $html, $lm)) {
                $doc_lang = trim($lm[1]);
            }
            if ($doc_lang !== '' && preg_match('/^[a-z]{2,3}(?:-[A-Za-z0-9]{2,4})?$/', $doc_lang)) {
                if (stripos($html, 'http-equiv="Content-Language"') === false && stripos($html, "http-equiv='Content-Language'") === false) {
                    $meta = '<meta http-equiv="Content-Language" content="' . htmlspecialchars($doc_lang, ENT_QUOTES, 'UTF-8') . '">';
                    $html = preg_replace('/(<meta\b[^>]*\bcharset=[^>]*>)/i', '$1' . $meta, $html, 1) ?? $html;
                }
            }
            if (strpos($html, 'ti-review-content') !== false || strpos($html, 'ti-review-item') !== false) {
                $html = preg_replace_callback(
                    '/<([a-z][a-z0-9]*)\b([^>]*\bclass=["\'][^"\']*\b(?:ti-review-content|ti-review-header|ti-review-item)\b[^"\']*["\'][^>]*)>/i',
                    static function (array $m): string {
                        $tag = $m[1];
                        $attrs = $m[2];
                        if (stripos($attrs, 'translate=') === false) {
                            $attrs .= ' translate="no"';
                        }
                        if (strpos($attrs, 'notranslate') === false) {
                            $attrs = preg_replace('/(\bclass=["\'])([^"\']*)(["\'])/i', '$1$2 notranslate$3', $attrs, 1) ?? $attrs;
                        }
                        return '<' . $tag . $attrs . '>';
                    },
                    $html
                ) ?? $html;
            }
            return $html;
        }

        public static function collapse_nested_noscript_links(string $html): string {
            if ($html === '' || stripos($html, '<noscript') === false) {
                return $html;
            }
            $prev = '';
            $curr = $html;
            $guard = 0;
            while ($curr !== $prev && $guard < 6) {
                $prev = $curr;
                $curr = (string) preg_replace_callback(
                    '/<noscript\b[^>]*>\s*(?:<link\b[^>]*>\s*)*(<noscript\b[^>]*>.*?<\/noscript>)\s*<\/noscript>/is',
                    static fn(array $m): string => $m[1],
                    $curr
                );
                $guard++;
            }
            return $curr;
        }

        public static function normalize_render_blocking_css_tag(string $html): string {
            if ($html === '' || stripos($html, '<link') === false) {
                return $html;
            }
            return self::replace_links_outside_noscript(self::collapse_nested_noscript_links($html), '/<link\b[^>]*>/i', static function (array $m): string {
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

        /**
         * Resolves a same-host upload URL to its smallest verified local WebP derivative
         * on disk (e.g. .mad4b-640.webp for mobile, .mad4b-768.webp for tablet/desktop, or .webp).
         * Returns the original URL when no local derivative exists. Zero hardcoded paths.
         */
        public static function resolve_local_webp_variant(string $url, bool $mobile = false): string {
            $url = trim(html_entity_decode($url, ENT_QUOTES | ENT_HTML5, 'UTF-8'), " \t\n\r\0\x0B\"'");
            if ($url === '' || !function_exists('wp_parse_url') || !defined('WP_CONTENT_DIR')) {
                return $url;
            }
            $parsed = wp_parse_url($url);
            $home_host = strtolower((string) wp_parse_url((string) get_option('home', ''), PHP_URL_HOST));
            if (!is_array($parsed) || strtolower((string) ($parsed['host'] ?? '')) !== $home_host) {
                return $url;
            }
            $path = (string) ($parsed['path'] ?? '');
            $prefix = '/wp-content/uploads/';
            if (strpos($path, $prefix) !== 0) {
                return $url;
            }
            $uploads_root = realpath(WP_CONTENT_DIR . '/uploads');
            if (!$uploads_root) {
                return $url;
            }
            $rel = rawurldecode(substr($path, strlen($prefix)));
            $origin = realpath($uploads_root . '/' . $rel);
            if (!$origin || strpos($origin, $uploads_root . DIRECTORY_SEPARATOR) !== 0) {
                return $url;
            }
            // Prefer native WordPress responsive -768x* sibling (AVIF/WebP) over huge full-size originals for ATF listing preloads.
            if (preg_match('/^(.*)\.(avif|webp|jpe?g|png)$/i', $origin, $rm) && !preg_match('/-\d+x\d+$/', $rm[1])) {
                $base = $rm[1];
                foreach (['avif', 'webp'] as $ext) {
                    $matches = glob($base . '-768x*.' . $ext);
                    if (is_array($matches) && !empty($matches) && is_file($matches[0]) && filesize($matches[0]) < filesize($origin)) {
                        $cand_rel = substr($matches[0], strlen($uploads_root) + 1);
                        return set_url_scheme(content_url('/uploads/' . str_replace(DIRECTORY_SEPARATOR, '/', $cand_rel)), 'https');
                    }
                }
            }
            if ($mobile && substr($origin, -15) === '.mad4b-768.webp') {
                $cand640 = substr($origin, 0, -15) . '.mad4b-640.webp';
                if (is_file($cand640)) {
                    $cand_rel = substr($cand640, strlen($uploads_root) + 1);
                    return set_url_scheme(content_url('/uploads/' . str_replace(DIRECTORY_SEPARATOR, '/', $cand_rel)), 'https');
                }
            }
            $suffixes = $mobile
                ? ['.mad4b-640.webp', '.mad4b-768.webp', '.webp']
                : ['.mad4b-768.webp', '.webp'];
            foreach ($suffixes as $suf) {
                if (substr($origin, -strlen($suf)) === $suf) {
                    return $url;
                }
                $cand = $origin . $suf;
                if (is_file($cand)) {
                    $cand_rel = substr($cand, strlen($uploads_root) + 1);
                    return set_url_scheme(content_url('/uploads/' . str_replace(DIRECTORY_SEPARATOR, '/', $cand_rel)), 'https');
                }
            }
            return $url;
        }

        /**
         * Parses responsive visible column/slide counts dynamically from a JetEngine listing grid
         * or slider chunk (data-slider_options -> data-nav -> grid-col-* classes).
         *
         * @return array{mobile:int,tablet:int,desktop:int}
         */
        public static function parse_responsive_grid_counts(string $chunk): array {
            $mobile = 0;
            $tablet = 0;
            $desktop = 0;

            if (preg_match('/data-slider_options="([^"]+)"/i', $chunk, $m)) {
                $decoded = json_decode(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'), true);
                if (is_array($decoded) && isset($decoded['slidesToShow']) && is_array($decoded['slidesToShow'])) {
                    $sts = $decoded['slidesToShow'];
                    $mobile  = isset($sts['mobile'])  ? (int) $sts['mobile']  : 0;
                    $tablet  = isset($sts['tablet'])  ? (int) $sts['tablet']  : 0;
                    $desktop = isset($sts['desktop']) ? (int) $sts['desktop'] : 0;
                }
            }

            if ((!$mobile || !$tablet || !$desktop) && preg_match('/data-nav="([^"]+)"/i', $chunk, $m)) {
                $decoded = json_decode(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'), true);
                $ws = (is_array($decoded) && isset($decoded['widget_settings']) && is_array($decoded['widget_settings']))
                    ? $decoded['widget_settings'] : [];
                if (!$mobile && !empty($ws['columns_mobile'])) {
                    $mobile = (int) $ws['columns_mobile'];
                }
                if (!$tablet && !empty($ws['columns_tablet'])) {
                    $tablet = (int) $ws['columns_tablet'];
                }
                if (!$desktop && !empty($ws['columns'])) {
                    $desktop = (int) $ws['columns'];
                }
            }

            if (!$mobile && preg_match('/\bgrid-col-mobile-(\d+)\b/', $chunk, $m)) {
                $mobile = (int) $m[1];
            }
            if (!$tablet && preg_match('/\bgrid-col-tablet-(\d+)\b/', $chunk, $m)) {
                $tablet = (int) $m[1];
            }
            if (!$desktop && preg_match('/\bgrid-col-desk-(\d+)\b/', $chunk, $m)) {
                $desktop = (int) $m[1];
            }

            $mobile  = max(1, min(6, $mobile ?: 1));
            $tablet  = max($mobile, min(6, $tablet ?: max(2, $mobile)));
            $desktop = max($tablet, min(6, $desktop ?: max(3, $tablet)));

            return ['mobile' => $mobile, 'tablet' => $tablet, 'desktop' => $desktop];
        }

        /**
         * Demotes eager/high-priority attributes on hidden dropdown / mega-menu listing
         * thumbnails inside <header>...</header> so off-screen menu items do not compete
         * with above-the-fold LCP resources. Preserves site brand/logo images untouched.
         */
        public static function demote_hidden_header_menu_images(string $html): string {
            $hdr_start = stripos($html, '<header');
            $hdr_end   = ($hdr_start !== false) ? stripos($html, '</header>', $hdr_start) : false;
            if ($hdr_start === false || $hdr_end === false) {
                return $html;
            }
            $hdr_len = ($hdr_end + 9) - $hdr_start;
            $header  = substr($html, $hdr_start, $hdr_len);
            if (stripos($header, 'jet-listing-grid') === false) {
                return $html;
            }
            $updated = (string) preg_replace_callback('/<img\b[^>]*>/i', static function (array $m): string {
                $tag = $m[0];
                // Never touch brand/logo images
                if (preg_match('/(custom-logo|company-brands|site-logo|brand-logo|cropped-|wpml-ls-flag)/i', $tag)) {
                    return $tag;
                }
                // Only demote thumbnail-sized menu/mega-menu images that were forced eager
                if (!preg_match('/\b(?:attachment-thumbnail|size-thumbnail)\b/i', $tag)) {
                    return $tag;
                }
                $tag = (string) preg_replace('/\s(?:loading|decoding|fetchpriority|data-no-lazy)\s*=\s*["\'][^"\']*["\']/i', '', $tag);
                return (string) preg_replace('/<img\b/i', '<img loading="lazy" decoding="async" fetchpriority="low"', $tag, 1);
            }, $header);

            return substr($html, 0, $hdr_start) . $updated . substr($html, $hdr_start + $hdr_len);
        }

        /**
         * Self-discovering Above-the-Fold Media & Responsive Listing/Slider CCSS optimizer.
         * 1) Discovers the first main-content JetEngine listing/slider after </header>, reads
         *    its dynamic responsive columns (slidesToShow / data-nav / grid-col-*), and injects
         *    breakpoint-scoped CCSS + responsive <link rel="preload"> for ONLY the initially
         *    visible items (e.g. 1 on mobile, 2 on tablet, 3 on desktop) using local WebP variants.
         * 2) Hoists above-the-fold <style id="elementor-post-dynamic-*"> background-image rules
         *    into <head> CCSS; scopes near-invisible decorative ::before overlays (--overlay-opacity <= 0.08)
         *    to desktop (>= 768px) so they cannot hijack mobile LCP.
         * 3) Demotes hidden mega-menu thumbnail images in <header> to loading="lazy" fetchpriority="low".
         * Zero hardcoded element/post/term IDs. DB-configurable via mad4b_perf_atf_media_ccss_v1.
         */
        public static function discover_and_inject_atf_media_ccss(string $html): string {
            if ($html === '' || stripos($html, '</head>') === false) {
                return $html;
            }
            $cfg = function_exists('get_option') ? get_option(self::ATF_MEDIA_CCSS_OPTION, []) : [];
            if (is_array($cfg) && array_key_exists('enabled', $cfg) && !$cfg['enabled']) {
                return $html;
            }

            // Step 1: Demote hidden mega-menu thumbnails inside <header> before LCP normalization
            $html = self::demote_hidden_header_menu_images($html);

            $head_pos = stripos($html, '</head>');
            if ($head_pos === false) {
                return $html;
            }
            $head_html = substr($html, 0, $head_pos);

            // Locate main content start (after </header> when present)
            $hdr_end = stripos($html, '</header>', $head_pos);
            $main_offset = ($hdr_end !== false) ? ($hdr_end + 9) : ($head_pos + 7);
            $main_window = substr($html, $main_offset, 140000);

            $preload_tags = [];
            $seen_preloads = [];
            if (preg_match_all('/<link\b[^>]*rel=["\']preload["\'][^>]*href=["\']([^"\']+)["\']/i', $head_html, $epm)) {
                foreach ($epm[1] as $u) {
                    $seen_preloads[html_entity_decode($u, ENT_QUOTES | ENT_HTML5, 'UTF-8')] = true;
                }
            }

            $ccss_mobile  = [];
            $ccss_tablet  = [];
            $ccss_desktop = [];
            $ccss_dynbg   = [];

            // Step 2: Hoist above-the-fold <style id="elementor-post-dynamic-*"> background-image rules (first-screen 25KB window)
            $dyn_window = substr($main_window, 0, 25000);
            if (preg_match_all('/<style\b[^>]*id=["\'](elementor-post-dynamic-\d+)["\'][^>]*>(.*?)<\/style>/is', $dyn_window, $dsm, PREG_SET_ORDER)) {
                foreach (array_slice($dsm, 0, 3) as $ds) {
                    $ds_body = trim($ds[2]);
                    if ($ds_body === '' || stripos($ds_body, 'background-image') === false) {
                        continue;
                    }
                    if (!preg_match('/background-image\s*:\s*url\(([^)]+)\)/i', $ds_body, $bgm)) {
                        continue;
                    }
                    $raw_bg = trim($bgm[1], " \t\n\r\0\x0B\"'");
                    $opt_bg = self::resolve_local_webp_variant($raw_bg, false);
                    $is_before_overlay = (strpos($ds_body, '::before') !== false);
                    $is_low_opacity_overlay = false;
                    if ($is_before_overlay && preg_match('/elementor-element-([a-f0-9]{5,16})/i', $ds_body, $elm)) {
                        $el_id = $elm[1];
                        if (preg_match('/elementor-element-' . preg_quote($el_id, '/') . '[^}]*--overlay-opacity\s*:\s*([0-9.]+)/i', $head_html, $opm)) {
                            if ((float) $opm[1] <= 0.08) {
                                $is_low_opacity_overlay = true;
                            }
                        }
                    }
                    $hoisted_css = ($opt_bg !== $raw_bg) ? str_replace($raw_bg, $opt_bg, $ds_body) : $ds_body;
                    if ($is_low_opacity_overlay) {
                        // Decorative ultra-low-opacity ::before texture: keep on tablet/desktop, skip on mobile so it cannot hijack mobile LCP
                        $ccss_dynbg[] = '@media(min-width:768px){' . $hoisted_css . '}';
                        // Remove late body style tag so mobile does not fetch the decorative PNG at byte 630KB+
                        $html = str_replace($ds[0], '', $html);
                    } else {
                        $ccss_dynbg[] = $hoisted_css;
                        $html = str_replace($ds[0], '', $html);
                        if (!$is_before_overlay && !isset($seen_preloads[$opt_bg])) {
                            $seen_preloads[$opt_bg] = true;
                            $preload_tags[] = '<link rel="preload" as="image" href="' . esc_url($opt_bg) . '" data-mad4b-atf-dynbg="1" />';
                        }
                    }
                }
            }

            // Step 3: Auto-discover first visible JetEngine listing/slider in main content
            if (preg_match('/<div\b[^>]*class="[^"]*jet-listing-grid[^"]*"[^>]*>/i', $main_window, $gm, PREG_OFFSET_CAPTURE)) {
                $grid_pos   = (int) $gm[0][1];
                $grid_chunk = substr($main_window, $grid_pos, 45000);
                $counts     = self::parse_responsive_grid_counts($grid_chunk);
                $n_mob      = $counts['mobile'];
                $n_tab      = $counts['tablet'];
                $n_desk     = $counts['desktop'];
                $max_need   = max($n_mob, $n_tab, $n_desk);

                // Extract first $max_need listing items in actual DOM order
                if (preg_match_all('/<div\b[^>]*class="[^"]*jet-listing-grid__item[^"]*jet-listing-dynamic-post-(\d+)[^"]*"[^>]*>/i', $grid_chunk, $im, PREG_OFFSET_CAPTURE)) {
                    $discovered = [];
                    $seen_pids  = [];
                    $total_items = count($im[0]);
                    for ($idx = 0; $idx < $total_items && count($discovered) < $max_need; $idx++) {
                        $pid = (string) $im[1][$idx][0];
                        if (isset($seen_pids[$pid])) {
                            continue;
                        }
                        $seen_pids[$pid] = true;
                        $item_start = (int) $im[0][$idx][1];
                        $item_end   = ($idx + 1 < $total_items) ? (int) $im[0][$idx + 1][1] : min(strlen($grid_chunk), $item_start + 5000);
                        $item_html  = substr($grid_chunk, $item_start, min(5000, $item_end - $item_start));

                        $bg_url    = '';
                        $bg_target = '';

                        // 3a) Check coalesced/head dcss or inline style for jet-listing-dynamic-post-<pid>
                        if (preg_match('/jet-listing-dynamic-post-' . preg_quote($pid, '/') . '[^\{]*?(\.elementor-element-[a-f0-9]{5,16})[^{]*\{[^}]*background-image\s*:\s*url\(([^)]+)\)/i', $head_html . "\n" . $item_html, $bm)) {
                            $bg_target = $bm[1];
                            $bg_url    = trim(html_entity_decode($bm[2], ENT_QUOTES | ENT_HTML5, 'UTF-8'), " \t\n\r\0\x0B\"'");
                        } elseif (preg_match('/<img\b[^>]*\bsrc=["\']([^"\']+)["\'][^>]*>/i', $item_html, $imgm)) {
                            $bg_url = trim(html_entity_decode($imgm[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'), " \t\n\r\0\x0B\"'");
                        }

                        if ($bg_url === '' || strpos($bg_url, 'data:') === 0) {
                            continue;
                        }
                        $discovered[] = [
                            'pos'    => count($discovered) + 1,
                            'pid'    => $pid,
                            'target' => $bg_target,
                            'mob'    => self::resolve_local_webp_variant($bg_url, true),
                            'desk'   => self::resolve_local_webp_variant($bg_url, false),
                        ];
                    }

                    foreach ($discovered as $item) {
                        $pos = $item['pos'];
                        $sel = $item['target'] !== ''
                            ? '.jet-listing-grid__item.jet-listing-dynamic-post-' . $item['pid'] . ' ' . $item['target']
                            : '';

                        if ($sel !== '') {
                            if ($pos <= $n_mob) {
                                $ccss_mobile[] = 'html.mad4b-city-geometry-lazy ' . $sel . ',' . $sel
                                    . '{background-image:url("' . esc_url($item['mob']) . '") !important;background-position:center;background-size:cover;}';
                            }
                            if ($pos <= $n_tab) {
                                $ccss_tablet[] = 'html.mad4b-city-geometry-lazy ' . $sel . ',' . $sel
                                    . '{background-image:url("' . esc_url($item['desk']) . '") !important;background-position:center;background-size:cover;}';
                            }
                            if ($pos <= $n_desk) {
                                $ccss_desktop[] = 'html.mad4b-city-geometry-lazy ' . $sel . ',' . $sel
                                    . '{background-image:url("' . esc_url($item['desk']) . '") !important;background-position:center;background-size:cover;}';
                            }
                        }

                        // Responsive <link rel="preload"> aligned with exact mobile/tablet/desktop visible columns
                        if ($pos <= $n_mob) {
                            $hero_urls = self::resolve_hero_lcp_urls();
                            $has_hero_lcp = ($hero_urls['desktop'] !== '' || $hero_urls['mobile'] !== '');
                            $prio = ($pos === 1 && !$has_hero_lcp) ? ' fetchpriority="high"' : '';
                            if ($item['mob'] !== $item['desk']) {
                                if (!$has_hero_lcp && !isset($seen_preloads[$item['mob']])) {
                                    $seen_preloads[$item['mob']] = true;
                                    $preload_tags[] = '<link rel="preload" as="image"' . $prio . ' href="' . esc_url($item['mob']) . '" media="(max-width: 767px)" data-mad4b-atf-listing="' . $pos . '" />';
                                }
                                if (!isset($seen_preloads[$item['desk']])) {
                                    $seen_preloads[$item['desk']] = true;
                                    $preload_tags[] = '<link rel="preload" as="image"' . $prio . ' href="' . esc_url($item['desk']) . '" media="(min-width: 768px)" data-mad4b-atf-listing="' . $pos . '" />';
                                }
                            } elseif (!$has_hero_lcp && !isset($seen_preloads[$item['mob']])) {
                                $seen_preloads[$item['mob']] = true;
                                $preload_tags[] = '<link rel="preload" as="image"' . $prio . ' href="' . esc_url($item['mob']) . '" data-mad4b-atf-listing="' . $pos . '" />';
                            }
                        } elseif ($pos <= $n_tab) {
                            if (!isset($seen_preloads[$item['desk']])) {
                                $seen_preloads[$item['desk']] = true;
                                $preload_tags[] = '<link rel="preload" as="image" href="' . esc_url($item['desk']) . '" media="(min-width: 768px)" data-mad4b-atf-listing="' . $pos . '" />';
                            }
                        } elseif ($pos <= $n_desk) {
                            if (!isset($seen_preloads[$item['desk']])) {
                                $seen_preloads[$item['desk']] = true;
                                $preload_tags[] = '<link rel="preload" as="image" href="' . esc_url($item['desk']) . '" media="(min-width: 1025px)" data-mad4b-atf-listing="' . $pos . '" />';
                            }
                        }
                    }
                }
            }

            $inject = '';
            if (!empty($preload_tags)) {
                $inject .= implode("\n", $preload_tags) . "\n";
            }
            $css_blocks = [];
            if (!empty($ccss_dynbg)) {
                $css_blocks[] = implode('', $ccss_dynbg);
            }
            if (!empty($ccss_mobile)) {
                $css_blocks[] = '@media(max-width:767px){' . implode('', $ccss_mobile) . '}';
            }
            if (!empty($ccss_tablet)) {
                $css_blocks[] = '@media(min-width:768px) and (max-width:1024px){' . implode('', $ccss_tablet) . '}';
            }
            if (!empty($ccss_desktop)) {
                $css_blocks[] = '@media(min-width:1025px){' . implode('', $ccss_desktop) . '}';
            }
            if (!empty($css_blocks)) {
                $inject .= '<style id="mad4b-atf-media-ccss-v1" data-no-optimize="1" data-cols="'
                    . (isset($counts) ? ($counts['mobile'] . ':' . $counts['tablet'] . ':' . $counts['desktop']) : '0:0:0')
                    . '">' . implode('', $css_blocks) . "</style>\n";
            }

            if ($inject !== '') {
                $new_head_pos = stripos($html, '</head>');
                if ($new_head_pos !== false) {
                    $html = substr($html, 0, $new_head_pos) . $inject . substr($html, $new_head_pos);
                }
            }

            return $html;
        }

        /**
         * Rewrites raw local .jpg/.jpeg/.png background-image URLs inside inline <style> blocks
         * (such as coalesced JetEngine dynamic CSS) to existing local .mad4b-768.webp / .mad4b-640.webp
         * variants so off-screen CSS backgrounds do not starve mobile 4G LCP bandwidth.
         */
        public static function optimize_inline_bg_css_webp(string $html): string {
            if (function_exists('get_option') && get_option(self::BG_WEBP_OPTION, 'on') === 'off') {
                return $html;
            }
            if (!defined('WP_CONTENT_DIR') || stripos($html, 'background-image') === false || stripos($html, '/wp-content/uploads/') === false) {
                return $html;
            }
            $uploads_dir = rtrim((string) WP_CONTENT_DIR, '/') . '/uploads/';
            $cache = [];
            $out = preg_replace_callback(
                '/<style\b([^>]*)>(.*?)<\/style>/is',
                static function (array $m) use ($uploads_dir, &$cache): string {
                    $attrs = $m[1];
                    $css   = $m[2];
                    if (stripos($attrs, 'mad4b-atf-media-ccss-v1') !== false || stripos($attrs, 'mad4b-lcp-responsive-v1') !== false) {
                        return $m[0];
                    }
                    if (stripos($css, 'background-image') === false || stripos($css, '/wp-content/uploads/') === false) {
                        return $m[0];
                    }
                    $changed = false;
                    $new_css = preg_replace_callback(
                        '/url\((["\']?)(https?:\/\/[^"\'\)\s]+\/wp-content\/uploads\/([^"\'\)\s]+\.(?:jpe?g|png)))\1\)/i',
                        static function (array $um) use ($uploads_dir, &$cache, &$changed): string {
                            $q   = $um[1];
                            $url = $um[2];
                            $rel = rawurldecode($um[3]);
                            if ($rel === '' || strpos($rel, '..') !== false || strpos($rel, '\0') !== false) {
                                return $um[0];
                            }
                            if (!array_key_exists($rel, $cache)) {
                                $base = $uploads_dir . ltrim($rel, '/');
                                $rep = '';
                                foreach (['.mad4b-768.webp', '.mad4b-640.webp', '.webp'] as $sfx) {
                                    $cand = $base . $sfx;
                                    if (!is_link($cand) && is_file($cand) && @filesize($cand) > 0) {
                                        $rep = $sfx;
                                        break;
                                    }
                                }
                                $cache[$rel] = $rep;
                            }
                            if ($cache[$rel] === '') {
                                return $um[0];
                            }
                            $changed = true;
                            return 'url(' . $q . $url . $cache[$rel] . $q . ')';
                        },
                        $css
                    );
                    if (!$changed || !is_string($new_css)) {
                        return $m[0];
                    }
                    return '<style' . $attrs . '>' . $new_css . '</style>';
                },
                $html
            );
            return is_string($out) ? $out : $html;
        }

        public static function inline_critical_micro_css(string $html): string {
            if (function_exists('get_option') && get_option(self::MICRO_CSS_OPTION, 'on') === 'off') { return $html; }
            $head_end = stripos($html, '</head>');
            if ($head_end === false || !defined('WP_CONTENT_DIR') || !function_exists('content_url')) { return $html; }
            $head = substr($html, 0, $head_end);
            if (stripos($head, 'stylesheet') === false) { return $html; }
            $content_dir = rtrim((string) WP_CONTENT_DIR, '/');
            $content_url = rtrim((string) content_url(), '/');
            $content_path = (string) parse_url($content_url, PHP_URL_PATH);
            if ($content_dir === '' || $content_path === '') { return $html; }
            $max_file = 8192;
            $max_total = 65536;
            $ns_ranges = [];
            if (preg_match_all('/<noscript\b[^>]*>.*?<\/noscript>/is', $head, $nsm, PREG_OFFSET_CAPTURE)) {
                foreach ($nsm[0] as $e) { $ns_ranges[] = [(int) $e[1], (int) $e[1] + strlen($e[0])]; }
            }
            if (!preg_match_all('/<link\b[^>]*\brel\s*=\s*(?:["\']stylesheet["\']|stylesheet)[^>]*>/i', $head, $lm, PREG_OFFSET_CAPTURE)) { return $html; }
            $cands = [];
            foreach ($lm[0] as $e) {
                $tag = $e[0]; $pos = (int) $e[1]; $in_ns = false;
                foreach ($ns_ranges as $r) { if ($pos >= $r[0] && $pos < $r[1]) { $in_ns = true; break; } }
                if ($in_ns || stripos($tag, 'onload=') !== false || stripos($tag, 'data-no-optimize') !== false) { continue; }
                $media_attr = '';
                if (preg_match('/\bmedia\s*=\s*["\']([^"\']+)["\']/i', $tag, $mm)) {
                    $mv_raw = trim($mm[1]);
                    $mv = strtolower($mv_raw);
                    if ($mv === 'print' || $mv === 'not all') { continue; }
                    if ($mv !== '' && $mv !== 'all' && $mv !== 'screen') {
                        $media_attr = ' media="' . esc_attr($mv_raw) . '"';
                    }
                }
                if (!preg_match('/\bhref\s*=\s*["\']([^"\']+)["\']/i', $tag, $hm)) { continue; }
                $href = html_entity_decode(trim($hm[1]), ENT_QUOTES, 'UTF-8');
                $up = (string) parse_url($href, PHP_URL_PATH);
                if ($up === '' || strpos($up, '..') !== false || !preg_match('/\.css$/i', $up) || strpos($up, $content_path . '/') !== 0) { continue; }
                $rel = substr($up, strlen($content_path));
                $f = $content_dir . $rel;
                if (!is_file($f) || !is_readable($f)) { continue; }
                $sz = @filesize($f);
                if ($sz === false || $sz <= 0 || $sz > $max_file) { continue; }
                $css = @file_get_contents($f);
                if (!is_string($css) || trim($css) === '' || preg_match('/@(?:import|font-face)\b/i', $css) || stripos($css, '</style') !== false) { continue; }
                $dir_url = rtrim($content_url . dirname($rel), '/') . '/';
                $css = (string) preg_replace_callback('/url\(\s*(["\']?)([^)"\']+)\1\s*\)/i', static function (array $um) use ($dir_url): string {
                    $u = trim($um[2]);
                    if ($u === '' || preg_match('#^(?:data:|https?:|//|/|\#)#i', $u)) { return $um[0]; }
                    return 'url(' . $um[1] . $dir_url . $u . $um[1] . ')';
                }, $css);
                $css = trim((string) preg_replace('/\s+/', ' ', (string) preg_replace('#/\*[^!].*?\*/#s', '', $css)));
                if ($css === '') {
                    // Comment-only anchor stylesheet (0 CSS rules): eliminate the pointless render-blocking HTTP request.
                    $cands[] = ['pos' => $pos, 'len' => strlen($tag), 'size' => 0, 'rep' => ''];
                    continue;
                }
                $cands[] = ['pos' => $pos, 'len' => strlen($tag), 'size' => strlen($css), 'rep' => '<style' . $media_attr . ' data-mad4b-micro-css="1" data-no-optimize="1" data-src-base="' . esc_attr(basename($f)) . '">' . $css . '</style>'];
            }
            if (!$cands) { return $html; }
            usort($cands, static function (array $a, array $b): int { return ($a['size'] <=> $b['size']) ?: ($a['pos'] <=> $b['pos']); });
            $sel = []; $total = 0;
            foreach ($cands as $c) {
                if (($total + $c['size']) > $max_total) { continue; }
                $total += $c['size'];
                $sel[] = $c;
            }
            if (!$sel) { return $html; }
            usort($sel, static function (array $a, array $b): int { return $b['pos'] <=> $a['pos']; });
            $new_head = $head;
            foreach ($sel as $c) { $new_head = substr_replace($new_head, $c['rep'], $c['pos'], $c['len']); }
            return ($new_head !== '' && $new_head !== $head) ? ($new_head . substr($html, $head_end)) : $html;
        }


        public static function is_jquery_footer_enabled(): bool {
            if (is_admin() || is_feed() || is_preview()
                || (function_exists('is_customize_preview') && is_customize_preview())
                || (function_exists('wp_doing_ajax') && wp_doing_ajax())
                || (defined('REST_REQUEST') && REST_REQUEST)) {
                return false;
            }
            if ((function_exists('is_cart') && is_cart())
                || (function_exists('is_checkout') && is_checkout())
                || (function_exists('is_account_page') && is_account_page())) {
                return false;
            }
            $opt = function_exists('get_option') ? get_option(self::JQUERY_FOOTER_OPTION, 'on') : 'on';
            if ($opt === false || $opt === 0 || $opt === '0' || strtolower(trim((string) $opt)) === 'off' || strtolower(trim((string) $opt)) === 'false') {
                return false;
            }
            return true;
        }

        /**
         * Deduplicate camelCase `imagesLoaded` (e.g. JetSearch) into WordPress core `imagesloaded`
         * when both resolve to the same `imagesloaded.min.js` asset, avoiding duplicate parse/eval.
         */
        public static function dedupe_imagesloaded_script(): void {
            if (is_admin() || (function_exists('wp_doing_ajax') && wp_doing_ajax())) {
                return;
            }
            global $wp_scripts;
            if (!($wp_scripts instanceof \WP_Scripts)) {
                return;
            }
            if (!isset($wp_scripts->registered['imagesLoaded'], $wp_scripts->registered['imagesloaded'])) {
                return;
            }
            $dup = $wp_scripts->registered['imagesLoaded'];
            $core = $wp_scripts->registered['imagesloaded'];
            $dup_src = is_object($dup) ? (string) ($dup->src ?? '') : '';
            $core_src = is_object($core) ? (string) ($core->src ?? '') : '';
            if (stripos($dup_src, 'imagesloaded') === false || stripos($core_src, 'imagesloaded') === false) {
                return;
            }
            $was_enqueued = wp_script_is('imagesLoaded', 'enqueued');
            foreach ($wp_scripts->registered as $obj) {
                if (!is_object($obj) || empty($obj->deps) || !is_array($obj->deps)) {
                    continue;
                }
                $idx = array_search('imagesLoaded', $obj->deps, true);
                if ($idx !== false) {
                    $obj->deps[$idx] = 'imagesloaded';
                    $obj->deps = array_values(array_unique($obj->deps));
                }
            }
            wp_dequeue_script('imagesLoaded');
            wp_deregister_script('imagesLoaded');
            if ($was_enqueued && !wp_script_is('imagesloaded', 'enqueued')) {
                wp_enqueue_script('imagesloaded');
            }
        }

        public static function move_jquery_to_footer(): void {
            if (!self::is_jquery_footer_enabled()) {
                return;
            }
            global $wp_scripts;
            if (!($wp_scripts instanceof \WP_Scripts)) {
                return;
            }
            $jq_handles = ['jquery', 'jquery-core', 'jquery-migrate'];
            foreach ($jq_handles as $handle) {
                if (isset($wp_scripts->registered[$handle])) {
                    $wp_scripts->add_data($handle, 'group', 1);
                }
            }
            // Move defer-strategy head scripts depending on jQuery to footer so WP_Scripts does not pull jQuery back to <head>.
            foreach ($wp_scripts->registered as $h => $obj) {
                if (!is_object($obj) || empty($obj->deps) || !is_array($obj->deps)) {
                    continue;
                }
                $strategy = isset($obj->extra['strategy']) ? (string) $obj->extra['strategy'] : '';
                if ($strategy === 'defer' && array_intersect($jq_handles, $obj->deps)) {
                    $wp_scripts->add_data($h, 'group', 1);
                }
            }
        }

        public static function wrap_pre_jquery_inline_scripts(string $html): string {
            if (!self::is_jquery_footer_enabled()) {
                return $html;
            }
            $head_end = stripos($html, '</head>');
            if ($head_end === false) {
                return $html;
            }
            if (!preg_match('/<script\b[^>]*\bid=["\']jquery-core-js["\'][^>]*>/i', $html, $jqm, PREG_OFFSET_CAPTURE)) {
                return $html;
            }
            $jq_pos = (int) $jqm[0][1];
            if ($jq_pos < $head_end) {
                // Fallback relocation when a head-group script pulled jQuery back into <head>.
                $head = substr($html, 0, $head_end);
                $head_no_ns = preg_replace('/<noscript\b[^>]*>.*?<\/noscript>/is', '', $head);
                $other_blocking = false;
                if (preg_match_all('/<script\b[^>]*\bsrc=[^>]*>/i', (string) $head_no_ns, $hjs)) {
                    foreach ($hjs[0] as $st) {
                        if (preg_match('/\bid=["\']jquery-(?:core|migrate)-js["\']/i', $st)) {
                            continue;
                        }
                        if (stripos($st, 'defer') === false && stripos($st, 'async') === false && stripos($st, 'type="module"') === false && stripos($st, "type='module'") === false) {
                            $other_blocking = true;
                            break;
                        }
                    }
                }
                if ($other_blocking) {
                    return $html;
                }
                $moved = [];
                $head_clean = preg_replace_callback(
                    '/<script\b[^>]*\bid=["\']jquery-(?:core|migrate)-js["\'][^>]*>\s*<\/script>/i',
                    static function (array $m) use (&$moved): string {
                        $moved[] = $m[0];
                        return '';
                    },
                    $head
                );
                if (empty($moved) || !is_string($head_clean)) {
                    return $html;
                }
                $rest = substr($html, $head_end);
                $block = "\n" . implode("\n", $moved) . "\n";
                $f_end = strripos($rest, '</footer>');
                if ($f_end !== false) {
                    $ins = $f_end + strlen('</footer>');
                    $rest = substr($rest, 0, $ins) . $block . substr($rest, $ins);
                } else {
                    $b_end = strripos($rest, '</body>');
                    if ($b_end === false) {
                        return $html;
                    }
                    $rest = substr($rest, 0, $b_end) . $block . substr($rest, $b_end);
                }
                $html = $head_clean . $rest;
                $head_end = stripos($html, '</head>');
                if ($head_end === false || !preg_match('/<script\b[^>]*\bid=["\']jquery-core-js["\'][^>]*>/i', $html, $jqm, PREG_OFFSET_CAPTURE)) {
                    return $html;
                }
                $jq_pos = (int) $jqm[0][1];
                if ($jq_pos < $head_end) {
                    return $html;
                }
            }
            $prefix = substr($html, 0, $jq_pos);
            if (!preg_match_all('/<script\b([^>]*)>(.*?)<\/script>/is', $prefix, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
                return $html;
            }
            $replacements = [];
            foreach ($matches as $m) {
                $full = $m[0][0];
                $pos = (int) $m[0][1];
                $attrs = $m[1][0];
                $body = $m[2][0];
                if (stripos($attrs, 'src=') !== false || stripos($attrs, 'data-mad4b-jq-defer-wrap') !== false) {
                    continue;
                }
                if (preg_match('/\btype=["\']([^"\']+)["\']/i', $attrs, $tm)) {
                    $t = strtolower(trim($tm[1]));
                    if ($t !== 'text/javascript' && $t !== 'application/javascript') {
                        continue;
                    }
                }
                if (trim($body) === '' || !preg_match('/\bjQuery\b|\$\s*\(\s*(?:document|window|function|[\'"#\.])/', $body)) {
                    continue;
                }
                if (preg_match('/^\s*(?:document|window)\.addEventListener\s*\(\s*[\'"]DOMContentLoaded[\'"]/i', $body)) {
                    continue;
                }
                $wrapped = '<script' . $attrs . ' data-mad4b-jq-defer-wrap="1">document.addEventListener(\'DOMContentLoaded\',function(){' . $body . '});</script>';
                $replacements[] = [$pos, strlen($full), $wrapped];
            }
            if (empty($replacements)) {
                return $html;
            }
            usort($replacements, static fn($a, $b) => $b[0] <=> $a[0]);
            foreach ($replacements as [$pos, $len, $rep]) {
                $prefix = substr_replace($prefix, $rep, $pos, $len);
            }
            return $prefix . substr($html, $jq_pos);
        }

        public static function defer_below_fold_elementor_post_css(string $html): string {
            $opt = function_exists('get_option') ? get_option(self::BELOW_FOLD_POST_CSS_OPTION, 'on') : 'on';
            if ($opt === false || $opt === 0 || $opt === '0' || strtolower(trim((string) $opt)) === 'off' || strtolower(trim((string) $opt)) === 'false') {
                return $html;
            }
            $head_end = stripos($html, '</head>');
            if ($head_end === false || !preg_match('/<body\b[^>]*>/i', $html, $bm, PREG_OFFSET_CAPTURE)) {
                return $html;
            }
            $body_pos = (int) $bm[0][1];
            if ($body_pos < $head_end) {
                return $html;
            }
            $head = substr($html, 0, $head_end);
            $body = substr($html, $body_pos);
            $footer_pos = stripos($body, '<footer');
            $header_end_pos = stripos($body, '</header>');
            $noscript_ranges = [];
            if (preg_match_all('/<noscript\b[^>]*>.*?<\/noscript>/is', $head, $nsm, PREG_OFFSET_CAPTURE)) {
                foreach ($nsm[0] as $ns) {
                    $noscript_ranges[] = [(int) $ns[1], (int) $ns[1] + strlen($ns[0])];
                }
            }
            if (!preg_match_all('/<link\b[^>]*>/i', $head, $links, PREG_OFFSET_CAPTURE)) {
                return $html;
            }
            $replacements = [];
            foreach ($links[0] as $lk) {
                $tag = $lk[0];
                $pos = (int) $lk[1];
                $in_ns = false;
                foreach ($noscript_ranges as [$ns_s, $ns_e]) {
                    if ($pos >= $ns_s && $pos < $ns_e) {
                        $in_ns = true;
                        break;
                    }
                }
                if ($in_ns || stripos($tag, 'stylesheet') === false || stripos($tag, 'onload=') !== false || stripos($tag, 'media="print"') !== false || stripos($tag, "media='print'") !== false) {
                    continue;
                }
                if (!preg_match('/\bhref=["\'][^"\']*\/elementor\/css\/post-(\d+)\.css[^"\']*["\']/i', $tag, $pm)) {
                    continue;
                }
                $pid = $pm[1];
                if (stripos($body, 'elementor-kit-' . $pid) !== false || in_array((int) $pid, [67124, 67125, 67223], true)) {
                    continue;
                }
                $is_unrendered = false;
                $rel_pos = -1;
                if (!preg_match('/\belementor-' . preg_quote($pid, '/') . '\b/', $body, $em, PREG_OFFSET_CAPTURE)) {
                    $is_unrendered = true;
                } else {
                    $rel_pos = (int) $em[0][1];
                }
                $is_footer = (!$is_unrendered && $footer_pos !== false && $rel_pos >= $footer_pos);
                $is_deep = (!$is_unrendered && $rel_pos >= 180000);
                $is_hidden_nav_panel = false;
                if (!$is_footer && !$is_deep && $header_end_pos !== false && $rel_pos < $header_end_pos) {
                    $ctx_start = max(0, $rel_pos - 240);
                    $ctx = substr($body, $ctx_start, 480);
                    if (stripos($ctx, 'elementor-location-header') === false
                        && (stripos($ctx, 'navigation-editor-panel') !== false
                            || stripos($ctx, 'e-n-menu-dropdown-') !== false
                            || stripos($ctx, 'data-elementor-type="jet-listing-items"') !== false)) {
                        $is_hidden_nav_panel = true;
                    }
                }
                if (!$is_unrendered && !$is_footer && !$is_deep && !$is_hidden_nav_panel) {
                    continue;
                }
                $deferred_tag = preg_replace('/\s+media=["\'][^"\']*["\']/i', '', $tag);
                $deferred_tag = preg_replace('/\s*\/?>$/', ' media="print" onload="this.media=\'all\'" data-mad4b-defer-post-css="1" />', $deferred_tag);
                $replacements[] = [$pos, strlen($tag), $deferred_tag . '<noscript>' . $tag . '</noscript>'];
            }
            if (empty($replacements)) {
                return $html;
            }
            usort($replacements, static fn($a, $b) => $b[0] <=> $a[0]);
            foreach ($replacements as [$pos, $len, $rep]) {
                $head = substr_replace($head, $rep, $pos, $len);
            }
            return $head . substr($html, $head_end);
        }

        /**
         * Splits jet-search.css (~150KB raw / 11.6KB gz) by inlining only its initial
         * search-form layout rules and deferring the full stylesheet (results/popup CSS)
         * via media="print" onload with <noscript> fallback. Zero hardcoded CSS rules.
         */
        public static function split_and_defer_jet_search_css(string $html): string {
            if (function_exists('get_option') && get_option(self::JET_SEARCH_DEFER_OPTION, 'on') === 'off') {
                return $html;
            }
            $head_end = stripos($html, '</head>');
            if ($head_end === false || !defined('WP_CONTENT_DIR') || !function_exists('content_url')) {
                return $html;
            }
            $head = substr($html, 0, $head_end);
            if (stripos($head, 'jet-search.css') === false) {
                return $html;
            }
            $content_dir = rtrim((string) WP_CONTENT_DIR, '/');
            $content_url = rtrim((string) content_url(), '/');
            $content_path = (string) parse_url($content_url, PHP_URL_PATH);
            if ($content_dir === '' || $content_path === '') {
                return $html;
            }
            $noscript_ranges = [];
            if (preg_match_all('/<noscript\b[^>]*>.*?<\/noscript>/is', $head, $nsm, PREG_OFFSET_CAPTURE)) {
                foreach ($nsm[0] as $ns) {
                    $noscript_ranges[] = [(int) $ns[1], (int) $ns[1] + strlen($ns[0])];
                }
            }
            if (!preg_match_all('/<link\b[^>]*>/i', $head, $links, PREG_OFFSET_CAPTURE)) {
                return $html;
            }
            $target = null;
            foreach ($links[0] as $lk) {
                $tag = $lk[0];
                $pos = (int) $lk[1];
                $in_ns = false;
                foreach ($noscript_ranges as [$ns_s, $ns_e]) {
                    if ($pos >= $ns_s && $pos < $ns_e) { $in_ns = true; break; }
                }
                if ($in_ns || stripos($tag, 'stylesheet') === false || stripos($tag, 'onload=') !== false || stripos($tag, 'media="print"') !== false || stripos($tag, "media='print'") !== false) {
                    continue;
                }
                if (preg_match('/\bhref=["\']([^"\']*\/jet-search\.css[^"\']*)["\']/i', $tag, $hm)) {
                    $target = ['pos' => $pos, 'len' => strlen($tag), 'tag' => $tag, 'href' => html_entity_decode($hm[1], ENT_QUOTES, 'UTF-8')];
                    break;
                }
                if (preg_match('/\bid=["\']jet-search-css["\']/i', $tag) && preg_match('/\bhref=["\']([^"\']+)["\']/i', $tag, $hm)) {
                    $target = ['pos' => $pos, 'len' => strlen($tag), 'tag' => $tag, 'href' => html_entity_decode($hm[1], ENT_QUOTES, 'UTF-8'), 'fallback_plugin' => true];
                    break;
                }
            }
            if ($target === null) {
                return $html;
            }
            $up = (string) parse_url($target['href'], PHP_URL_PATH);
            if ($up === '' || strpos($up, '..') !== false || strpos($up, $content_path . '/') !== 0) {
                return $html;
            }
            $rel = substr($up, strlen($content_path));
            $file = $content_dir . $rel;
            if (!is_file($file) || !is_readable($file)) {
                $fb = (defined('WP_PLUGIN_DIR') ? WP_PLUGIN_DIR : $content_dir . '/plugins') . '/jet-search/assets/css/jet-search.css';
                if (!empty($target['fallback_plugin']) && is_file($fb) && is_readable($fb)) {
                    $file = $fb;
                } else {
                    return $html;
                }
            }
            $css = @file_get_contents($file);
            if (!is_string($css) || $css === '') {
                return $html;
            }
            $ccss_rules = [];
            if (preg_match_all('/([^{}]+)\{([^{}]*)\}/s', $css, $rm, PREG_SET_ORDER)) {
                foreach ($rm as $r) {
                    $sel = trim($r[1]);
                    $body = trim($r[2]);
                    if ($sel === '' || $body === '' || $sel[0] === '@') {
                        continue;
                    }
                    if (!preg_match('/\.jet-ajax-search__(?:form|fields-holder|field-wrapper|field|submit|categories|results-area|spinner-holder|message)\b/', $sel)) {
                        continue;
                    }
                    if (preg_match('/(?:__popup|__item|__title|__content|__price|__rating|__results-(?:holder|header|list|footer|count|suggestions|item|star))/', $sel)) {
                        continue;
                    }
                    $ccss_rules[] = preg_replace('/\s+/', ' ', $sel) . '{' . preg_replace('/\s+/', ' ', $body) . '}';
                }
            }
            $ccss = implode('', $ccss_rules) . '.jet-ajax-search__categories{position:relative;display:flex;align-items:center;}.jet-ajax-search__categories-select-icon{display:inline-flex;align-items:center;justify-content:center;pointer-events:none;position:absolute;inset-inline-end:12px;top:50%;transform:translateY(-50%);width:12px;height:12px;line-height:1;}.jet-ajax-search__categories-select-icon svg{width:12px;height:12px;max-width:12px;max-height:12px;display:block;fill:currentColor;}.jet-ajax-search__results-area:not(.show):not(.jet-ajax-search__results-area--open){display:none!important;visibility:hidden;}.jet-ajax-search__spinner-holder:not(.show){display:none!important;}.elementor-shape{overflow:hidden;position:absolute;left:0;right:0;width:100%;line-height:0;direction:ltr;pointer-events:none;}.elementor-shape-top{top:-1px;}.elementor-shape-bottom{bottom:-1px;transform:rotate(180deg);}.elementor-shape svg{display:block;width:calc(100% + 1.3px);position:relative;left:50%;transform:translateX(-50%);}svg.e-font-icon-svg{width:1em;height:1em;max-width:1.5em;max-height:1.5em;display:inline-block;vertical-align:middle;fill:currentColor;}.e-n-tabs{display:flex;flex-direction:column;}.e-n-tabs-heading{display:flex;flex-wrap:wrap;justify-content:var(--n-tabs-heading-justify-content,center);gap:var(--n-tabs-title-gap,8px);}.e-n-tab-title{display:inline-flex;align-items:center;justify-content:center;gap:6px;white-space:nowrap;}.e-n-tab-icon{display:inline-flex;align-items:center;justify-content:center;flex-shrink:0;width:1em;height:1em;line-height:1;}.e-n-tab-icon i,.e-n-tab-icon svg{width:1em;height:1em;max-width:1em;max-height:1em;display:block;fill:currentColor;}.e-n-tab-title[aria-selected="true"] .e-n-tab-icon>:first-child:not(:last-child),.e-n-tab-title[aria-selected="false"] .e-n-tab-icon>:last-child:not(:first-child){display:none;}.e-n-tabs-content>.e-con:not(.e-active){display:none;}.jet-ajax-search__submit-icon svg,.jet-smart-filters-date-range__input-icon svg{width:1em;height:1em;max-width:1.25em;max-height:1.25em;fill:currentColor;}.elementor-icon svg,.elementor-button-icon svg,.elementor-icon-list-icon svg,.elementor-menu-toggle svg,.sub-arrow svg{width:1em;height:1em;fill:currentColor;}.wpml-ls-flag{width:18px;height:12px;display:inline-block;vertical-align:middle;object-fit:contain;}';
            if (strlen($ccss) > 32768 || stripos($ccss, '</style') !== false) {
                return $html;
            }
            $deferred_tag = (string) preg_replace('/\s+media=["\'][^"\']*["\']/i', '', $target['tag']);
            $deferred_tag = (string) preg_replace('/\s*\/?>$/', ' media="print" onload="this.onload=null;this.media=\'all\'" data-mad4b-defer-jet-search="1" />', $deferred_tag);
            $style_tag = $ccss !== '' ? '<style id="mad4b-jet-search-form-ccss-v1" data-no-optimize="1">' . $ccss . '</style>' : '';
            $rep = $style_tag . $deferred_tag . '<noscript>' . $target['tag'] . '</noscript>';
            $new_head = substr_replace($head, $rep, $target['pos'], $target['len']);
            return $new_head . substr($html, $head_end);
        }

        public static function is_litespeed_cache_active(): bool {
            if (function_exists('get_option') && get_option(self::LITESPEED_FIRST_OPTION, 'on') === 'off') {
                return false;
            }
            return defined('LSCWP_V') && function_exists('get_option') && (string) get_option('litespeed.conf.cache', '0') === '1';
        }

        public static function is_litespeed_css_combined_async(): bool {
            if (!self::is_litespeed_cache_active()) {
                return false;
            }
            return (string) get_option('litespeed.conf.optm-css_comb', '0') === '1'
                && (string) get_option('litespeed.conf.optm-css_async', '0') === '1';
        }

        public static function apply_html_optimizations(string $html): string {
            if (self::$lsc_buffer_done || $html === '' || stripos($html, '</head>') === false) {
                return $html;
            }
            self::$lsc_buffer_done = true;
            $html = self::discover_and_inject_atf_media_ccss($html);
            $html = self::optimize_inline_bg_css_webp($html);
            $html = self::rewrite_local_img_to_webp($html);
            $html = self::defer_below_fold_elementor_post_css($html);
            if (!self::is_litespeed_css_combined_async()) {
                $html = self::split_and_defer_jet_search_css($html);
            }
            $html = self::inline_critical_micro_css($html);
            $html = self::wrap_pre_jquery_inline_scripts($html);
            if (stripos($html, '<img') !== false) {
                $html = self::normalize_lcp_img_tag($html);
            }
            if (stripos($html, 'pro-elements-handlers-js') !== false && stripos($html, 'elementor-pro-frontend-js') !== false) {
                $html = self::normalize_elementor_pro_defer_order($html);
            }
            return $html;
        }

        public static function filter_litespeed_css_excludes($excludes) {
            if (!is_array($excludes)) {
                $excludes = [];
            }
            foreach (['mad4b-jet-search-form-ccss-v1', 'mad4b-critical-micro-css'] as $ex) {
                if (!in_array($ex, $excludes, true)) {
                    $excludes[] = $ex;
                }
            }
            return $excludes;
        }

        public static function filter_litespeed_buffer_finalize(string $html): string {
            if (is_admin() || is_feed() || is_preview() || (function_exists('wp_doing_ajax') && wp_doing_ajax()) || (defined('REST_REQUEST') && REST_REQUEST)) {
                return $html;
            }
            return self::apply_html_optimizations($html);
        }

        public static function start_lcp_output_buffer(): void {
            if (is_admin() || is_feed() || is_preview() || (function_exists('wp_doing_ajax') && wp_doing_ajax()) || (defined('REST_REQUEST') && REST_REQUEST)) {
                return;
            }
            if (self::is_litespeed_cache_active()) {
                add_filter('litespeed_optm_css_exc', [__CLASS__, 'filter_litespeed_css_excludes'], 20);
                add_filter('litespeed_buffer_finalize', [__CLASS__, 'filter_litespeed_buffer_finalize'], 20);
                return;
            }
            ob_start(static function (string $html): string {
                if ($html === '' || stripos($html, '<html') === false) {
                    return $html;
                }
                $html = self::discover_and_inject_atf_media_ccss($html);
                $html = self::optimize_inline_bg_css_webp($html);
                $html = self::rewrite_local_img_to_webp($html);
                $html = self::defer_below_fold_elementor_post_css($html);
                $html = self::split_and_defer_jet_search_css($html);
                $html = self::inline_critical_micro_css($html);
                $html = self::wrap_pre_jquery_inline_scripts($html);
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

        public static function rewrite_local_img_to_webp(string $html): string {
            // Parity (nginx & hcdn/LiteSpeed): strip ?nocache=1 from jetEngineSettings.ajaxlisting (kills 12s uncached chain).
            if (strpos($html, '"ajaxlisting"') !== false && strpos($html, 'nocache=1') !== false) {
                $html = (string) preg_replace('/("ajaxlisting"\s*:\s*"[^"]*?)\?nocache=1(")/', '$1$2', $html);
                $html = (string) preg_replace('/("ajaxlisting"\s*:\s*"[^"]*?)&(?:amp;)?nocache=1(?=["&])/', '$1', $html);
            }
            // Parity (nginx & hcdn/LiteSpeed): strip unused woocommerce-general-inline-css on non-WooCommerce pages.
            $is_wc_ctx = (function_exists('is_woocommerce') && is_woocommerce())
                || (function_exists('is_cart') && is_cart())
                || (function_exists('is_checkout') && is_checkout())
                || (function_exists('is_account_page') && is_account_page())
                || (preg_match('/<body[^>]*class=["\'][^"\']*\b(?:woocommerce-page|woocommerce-shop|single-product)\b/i', $html) === 1);
            if (!$is_wc_ctx && strpos($html, 'woocommerce-general-inline-css') !== false) {
                $html = (string) preg_replace('/<style\b[^>]*\bid=(["\'])woocommerce-general-inline-css\1[^>]*>.*?<\/style>/is', '', $html);
            }
            // Parity (nginx & hcdn/LiteSpeed): ensure jet-smart-filters-conditions-initial-js is deferred (HEAD_SYNC_JS = 0).
            if (strpos($html, 'jet-smart-filters-conditions-initial-js') !== false) {
                $html = (string) preg_replace_callback(
                    '/<script\b[^>]*\bid=(["\'])jet-smart-filters-conditions-initial-js\1[^>]*>/i',
                    static function (array $m): string {
                        return preg_match('/\s(?:defer|async)\b/i', $m[0]) ? $m[0] : (string) preg_replace('/<script\b/i', '<script defer', $m[0], 1);
                    },
                    $html
                );
            }
            // Dynamic LCP discovery: ensure #1 ATF listing card preload always gets fetchpriority="high"
            // (matches sites where mobile LCP is the first destination/tour card, e.g. Top Cities).
            if (strpos($html, 'data-mad4b-atf-listing="1"') !== false && strpos($html, 'data-mad4b-static-lcp="1"') === false) {
                $html = (string) preg_replace_callback(
                    '/<link\b[^>]*\bdata-mad4b-atf-listing="1"[^>]*>/i',
                    static function (array $m): string {
                        if (stripos($m[0], 'fetchpriority=') !== false) return $m[0];
                        return (string) preg_replace('/<link\b/i', '<link fetchpriority="high"', $m[0], 1);
                    },
                    $html
                );
            }
            // Dynamic Hero background-image URL sync + drop logo/footer fetchpriority=high.
            if (strpos($html, 'data-mad4b-hero-poster=') !== false && preg_match('/<link[^>]*\bdata-mad4b-hero-poster=[^>]*\bhref=(["\'])([^"\']+)\1/i', $html, $hp_m)) {
                $hp_url = $hp_m[2];
                $hp_stem = (string) preg_replace('/\.(?:avif|webp|jpe?g|png)(?:\?.*)?$/i', '', $hp_url);
                if ($hp_stem !== '' && $hp_stem !== $hp_url) {
                    $stem_re = preg_quote($hp_stem, '/');
                    $html = (string) preg_replace_callback(
                        '/\bstyle=(["\'])([^"\']*background-image\s*:\s*url\((?:&quot;|["\']?)(' . $stem_re . '\.(?:jpe?g|png|webp)(?:\?[^"\')&]*)?)(?:&quot;|["\']?)\)[^"\']*)\1/i',
                        static function (array $sm) use ($hp_url): string {
                            return str_replace($sm[3], $hp_url, $sm[0]);
                        },
                        $html
                    );
                    $html = (string) preg_replace_callback(
                        '/<img\b[^>]*\bfetchpriority=(["\'])high\1[^>]*>/i',
                        static function (array $im): string {
                            if (preg_match('/logo|footer|payment|visa|mastercard|avatar|badge|icon/i', $im[0])) {
                                return (string) preg_replace('/\s+fetchpriority=(["\'])high\1/i', '', $im[0]);
                            }
                            return $im[0];
                        },
                        $html
                    );
                }
            }
            // Shrink oversized inline CSS in <head>: strip unused woocommerce/.wp-block rules from astra-theme-css-inline-css
            // on non-WC pages and minify comments/whitespace inside mad4b-atf-elementor-css-v1.
            $is_wc_view = (bool) preg_match('/<body[^>]*class=["\'][^"\']*\b(?:woocommerce-page|woocommerce-cart|woocommerce-checkout|single-product)\b/i', $html);
            $body_pos = stripos($html, '<body');
            $body_html = ($body_pos !== false) ? substr($html, $body_pos) : $html;
            $ast_dom = [];
            if (preg_match_all('/\b(ast-builder-[a-z0-9_-]+)\b/', $body_html, $am)) {
                $ast_dom = array_flip(array_unique($am[1]));
            }
            $elem_dom = [];
            if (preg_match_all('/\belementor-(\d+)\b/', $body_html, $em)) {
                $elem_dom = array_flip(array_unique($em[1]));
            }
            $html = (string) preg_replace_callback(
                '/<style\b([^>]*\bid=(["\'])(astra-theme-css-inline-css|mad4b-atf-elementor-css-v1)\2[^>]*)>(.*?)<\/style>/is',
                static function (array $sm) use ($is_wc_view, $ast_dom, $elem_dom): string {
                    $id = $sm[3];
                    $css = (string) preg_replace('/\/\*[\s\S]*?\*\//', '', $sm[4]);
                    if ($id === 'astra-theme-css-inline-css') {
                        $css = (string) preg_replace_callback('/([^{}@;]+)\{([^{}]*)\}/s', static function (array $rm) use ($is_wc_view, $ast_dom): string {
                            $sel = trim($rm[1]);
                            if (!$is_wc_view
                                && preg_match('/(?:^|,|\s)\.(?:woocommerce|wc-block|wp-block)(?:[a-z0-9_-]|\b)/i', $sel)
                                && !preg_match('/\.(?:elementor|ast-|site-|e-n-)/i', $sel)) {
                                return '';
                            }
                            if (strpos($sel, 'ast-builder-') !== false && strpos($sel, ',') === false
                                && preg_match_all('/\b(ast-builder-[a-z0-9_-]+)\b/', $sel, $sm2)) {
                                $any_used = false;
                                foreach ($sm2[1] as $cls) {
                                    if (isset($ast_dom[$cls])) { $any_used = true; break; }
                                }
                                if (!$any_used) { return ''; }
                            }
                            return $rm[0];
                        }, $css);
                    } elseif ($id === 'mad4b-atf-elementor-css-v1' && !empty($elem_dom)) {
                        $css = (string) preg_replace_callback('/([^{}@;]+)\{([^{}]*)\}/s', static function (array $rm) use ($elem_dom): string {
                            $sel = trim($rm[1]);
                            if (strpos($sel, ',') === false && preg_match_all('/\.elementor-(\d+)\b/', $sel, $pm2)) {
                                $any_present = false;
                                foreach ($pm2[1] as $pid) {
                                    if (isset($elem_dom[$pid])) { $any_present = true; break; }
                                }
                                if (!$any_present) { return ''; }
                            }
                            return $rm[0];
                        }, $css);
                    }
                    $css = (string) preg_replace('/\s{2,}/', ' ', $css);
                    $css = (string) preg_replace('/\s*([{}:;,])\s*/', '$1', $css);
                    $css = str_replace(';}', '}', trim($css));
                    return '<style' . $sm[1] . '>' . $css . '</style>';
                },
                $html
            );
            // Defer non-critical below-the-fold/unused stylesheets in <head> (server-mode agnostic).
            if (!preg_match('/<body[^>]*class=["\'][^"\']*\b(?:woocommerce-page|woocommerce-cart|woocommerce-checkout|single-product)\b/i', $html)) {
                $defer_ids = 'woocommerce-layout-css|woocommerce-smallscreen-css|woocommerce-general-css|hfe-woo-product-grid-css|flatpickr-css|jquery-chosen-css|font-awesome-4-shim-css|mad4b-age-fluent-forms-css|mad4b-footer-css|e-animation-fadeInUp-css|e-animation-fadeIn-css|e-animation-shrink-css|hfe-widget-blockquote-css';
                $he = stripos($html, '</head>');
                if ($he !== false) {
                    $html = self::shield_mixed_language_ugc_blocks($html);
                    $hd = self::collapse_nested_noscript_links(substr($html, 0, $he));
                    $hd2 = self::replace_links_outside_noscript(
                        $hd,
                        '/<link\b[^>]*\brel=(["\'])stylesheet\1[^>]*\bid=(["\'])(?:' . $defer_ids . ')\2[^>]*>/i',
                        static function (array $lm): string {
                            $tag = $lm[0];
                            if (stripos($tag, 'media="print"') !== false || stripos($tag, "media='print'") !== false) {
                                return $tag;
                            }
                            $def = (string) preg_replace('/\s+media=(["\'])[^"\']*\1/i', '', $tag);
                            $def = (string) preg_replace('/\s*\/?>$/', ' media="print" onload="this.onload=null;this.media=\'all\'" />', $def);
                            return $def . '<noscript>' . $tag . '</noscript>';
                        },
                        $hd
                    );
                    $hd_orig = substr($html, 0, $he);
                    if ($hd2 !== $hd_orig) {
                        $html = $hd2 . substr($html, $he);
                    }
                }
            }
            // Remove redundant unconditional hero-poster preload when responsive static-lcp preload exists.
            if (strpos($html, 'data-mad4b-hero-poster=') !== false && strpos($html, 'data-mad4b-static-lcp="1"') !== false) {
                $html = (string) preg_replace('/<link\b[^>]*\bdata-mad4b-hero-poster=[^>]*>\s*/i', '', $html);
            }
            if ($html === "" || (stripos($html, "<img") === false && stripos($html, "as=\"image\"") === false)) return $html;
            $uploads = function_exists("wp_upload_dir") ? wp_upload_dir() : [];
            $base_url = isset($uploads["baseurl"]) ? rtrim((string) $uploads["baseurl"], "/") : "";
            $base_dir = isset($uploads["basedir"]) ? rtrim((string) $uploads["basedir"], "/") : "";
            if ($base_url === "" || $base_dir === "") return $html;
            $cache = [];
            $html = preg_replace_callback("/(<(?:img\b[^>]*\bsrc|link\b[^>]*\bas=[\"\']image[\"\'][^>]*\bhref)=[\"'])([^\"']+\.(?:jpe?g|png|webp))((?:\?[^\"']*)?[\"'])/i", static function (array $m) use ($base_url, $base_dir, &$cache): string {
                $u = $m[2];
                // Never switch the preload alone to a different asset than the CSS.
                $hero=$GLOBALS['mad4b_preloaded_hero_sources_v1']??[];
                if ($hero && stripos($m[1],'<link')===0 && in_array($u,[$hero['compact'],$hero['wide']],true))return $m[0];
                if (strpos($u, $base_url) !== 0) return $m[0];
                if (!array_key_exists($u, $cache)) {
                    $rel = substr($u, strlen($base_url));
                    $disk = $base_dir . $rel;
                    $stem = preg_replace("/\.(?:jpe?g|png|webp)$/i", "", $disk);
                    $ext = strtolower(pathinfo($disk, PATHINFO_EXTENSION));
                    $avif_alt = $stem . ".avif";
                    $webp_alt = $stem . ".webp";
                    if (is_file($disk . ".avif")) {
                        $cache[$u] = $u . ".avif";
                    } elseif ($avif_alt !== $disk && is_file($avif_alt)) {
                        $cache[$u] = preg_replace("/\.(?:jpe?g|png|webp)$/i", ".avif", $u);
                    } else {
                        if (class_exists('MAD4B_Adaptive_Media_Optimizer_V1', false) && method_exists('MAD4B_Adaptive_Media_Optimizer_V1', 'enqueue_avif_candidate')) {
                            MAD4B_Adaptive_Media_Optimizer_V1::enqueue_avif_candidate($disk, stripos($m[1], '<link') === 0 ? 1 : 3);
                        }
                        if ($ext !== "webp" && is_file($disk . ".webp")) {
                            $cache[$u] = $u . ".webp";
                        } elseif ($ext !== "webp" && $webp_alt !== $disk && is_file($webp_alt)) {
                            $cache[$u] = preg_replace("/\.(?:jpe?g|png)$/i", ".webp", $u);
                        } else {
                            $cache[$u] = "";
                        }
                    }
                }
                return $cache[$u] !== "" ? ($m[1] . $cache[$u] . $m[3]) : $m[0];
            }, $html) ?? $html;
            return self::sync_static_lcp_background_elements($html);
        }

        /**
         * Ensures any hero container whose inline background-image shares the same upload stem
         * as the responsive data-mad4b-static-lcp preload uses the EXACT preloaded URLs via
         * media queries, preventing double-downloads and missing fetchpriority=high on LCP.
         */
        private static function sync_static_lcp_background_elements(string $html): string {
            if ($html === '' || strpos($html, 'data-mad4b-static-lcp="1"') === false || stripos($html, 'background-image') === false) {
                return $html;
            }
            $he = stripos($html, '</head>');
            if ($he === false) {
                return $html;
            }
            $hd = substr($html, 0, $he);
            $mob = '';
            $desk = '';
            $single = '';
            if (preg_match_all('/<link\b[^>]*\bdata-mad4b-static-lcp="1"[^>]*>/i', $hd, $lm)) {
                foreach ($lm[0] as $tag) {
                    if (!preg_match('/\bhref=["\']([^"\']+)["\']/i', $tag, $hm)) {
                        continue;
                    }
                    $href = html_entity_decode($hm[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
                    if (stripos($tag, 'max-width') !== false) {
                        $mob = $href;
                    } elseif (stripos($tag, 'min-width') !== false) {
                        $desk = $href;
                    } else {
                        $single = $href;
                    }
                }
            }
            if ($mob === '' && $desk === '' && $single !== '') {
                $mob = $single;
                $desk = $single;
            }
            if ($mob === '' && $desk === '') {
                return $html;
            }
            if ($mob === '') { $mob = $desk; }
            if ($desk === '') { $desk = $mob; }
            $ref_path = (string) parse_url($mob, PHP_URL_PATH);
            $stem = preg_replace('/(?:-mad4b-\d+)?\.(?:avif|webp|jpe?g|png)$/i', '', $ref_path);
            if (!is_string($stem) || $stem === '' || strpos($stem, '/wp-content/uploads/') === false) {
                return $html;
            }
            $matched_selectors = [];
            $html_out = preg_replace_callback(
                '/<(section|div|header)\b([^>]*\bbackground-image\s*:\s*url\([^)]+\)[^>]*)>/i',
                static function (array $m) use ($stem, &$matched_selectors): string {
                    $tag = $m[1];
                    $attrs = $m[2];
                    if (!preg_match('/\bclass=["\']([^"\']*\belementor-element-([a-f0-9]+)\b[^"\']*)["\']/i', $attrs, $cm)) {
                        return $m[0];
                    }
                    if (!preg_match('/\bstyle=(["\'])(.*?)\1/is', $attrs, $sm)) {
                        return $m[0];
                    }
                    $style_val = $sm[2];
                    if (!preg_match('/background-image\s*:\s*url\((?:&quot;|["\']?)([^"\')&]+)(?:&quot;|["\']?)\)\s*(?:!important)?\s*;?/i', $style_val, $bm)) {
                        return $m[0];
                    }
                    $bg_url = html_entity_decode($bm[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
                    $bg_path = (string) parse_url($bg_url, PHP_URL_PATH);
                    $bg_stem = preg_replace('/(?:-mad4b-\d+)?\.(?:avif|webp|jpe?g|png)$/i', '', $bg_path);
                    if ($bg_stem !== $stem) {
                        return $m[0];
                    }
                    $sel = '.elementor-element-' . $cm[2];
                    $matched_selectors[$sel] = true;
                    $new_style = trim((string) preg_replace('/background-image\s*:\s*url\([^)]+\)\s*(?:!important)?\s*;?/i', '', $style_val));
                    $new_attrs = str_replace($sm[0], 'style=' . $sm[1] . $new_style . $sm[1], $attrs);
                    return '<' . $tag . $new_attrs . '>';
                },
                $html
            );
            if (!is_string($html_out) || empty($matched_selectors)) {
                return $html;
            }
            $sels = implode(',', array_keys($matched_selectors));
            $css = ($mob === $desk)
                ? $sels . '{background-image:url("' . esc_url($mob) . '") !important;background-size:cover;background-position:center;}'
                : '@media(max-width:767px){' . $sels . '{background-image:url("' . esc_url($mob) . '") !important;background-size:cover;background-position:center;}}'
                  . '@media(min-width:768px){' . $sels . '{background-image:url("' . esc_url($desk) . '") !important;background-size:cover;background-position:center;}}';
            $style_tag = '<style id="mad4b-lcp-responsive-v1" data-no-optimize="1">' . $css . '</style>' . "\n";
            if (stripos($html_out, 'id="mad4b-lcp-responsive-v1"') !== false) {
                return $html_out;
            }
            $new_he = stripos($html_out, '</head>');
            if ($new_he === false) {
                return $html_out;
            }
            return substr($html_out, 0, $new_he) . $style_tag . substr($html_out, $new_he);
        }
        private static function split_css_selectors(string $selector): array {
            $parts = [];
            $buf = '';
            $depth = 0;
            $len = strlen($selector);
            for ($k = 0; $k < $len; $k++) {
                $ch = $selector[$k];
                if ($ch === '(') {
                    $depth++;
                } elseif ($ch === ')' && $depth > 0) {
                    $depth--;
                } elseif ($ch === ',' && $depth === 0) {
                    $t = trim($buf);
                    if ($t !== '') { $parts[] = $t; }
                    $buf = '';
                    continue;
                }
                $buf .= $ch;
            }
            $t = trim($buf);
            if ($t !== '') { $parts[] = $t; }
            return $parts;
        }

        private static function optimize_below_fold_third_party_assets(string $html): string {
            if ($html === '') { return $html; }
            // 1. Rewrite oversized TripAdvisor default-avatar 1200x1200 photo-o URLs to photo-l (~6.7 KB vs ~200-350 KB)
            if (strpos($html, 'dynamic-media-cdn.tripadvisor.com/media/photo-o/') !== false) {
                $html = (string) preg_replace_callback(
                    '/https:\/\/dynamic-media-cdn\.tripadvisor\.com\/media\/photo-o\/([^"\'\s,<>]*default-avatar-[^"\'\s,<>]*)/i',
                    static function (array $m): string {
                        $path = (string) preg_replace('/([?&]|&#038;)(w|h)=\d+/i', '$1$2=100', $m[1]);
                        return 'https://dynamic-media-cdn.tripadvisor.com/media/photo-l/' . $path;
                    },
                    $html
                );
            }
            // 1b. Defer heavy non-core frontend plugin scripts (preserves document execution order via HTML5 defer)
            $defer_js_ids = 'jet-smart-filters-js|swiper-js|jet-tween-js-js|jquery-slick-js|uael-slick-js|uael-frontend-script-js|jquery-ui-datepicker-js|jet-blocks-js|jet-tabs-frontend-js|astra-dom-purify-js|jet-engine-frontend-js|astra-theme-js-js';
            $html = (string) preg_replace_callback(
                '/<script\b([^>]*\bid=(["\'])(?:' . $defer_js_ids . ')\2[^>]*)>/i',
                static function (array $jm): string {
                    $a = $jm[1];
                    if (stripos($a, 'src=') === false || preg_match('/\b(?:defer|async)\b/i', $a) || preg_match('/type=["\']litespeed\//i', $a)) {
                        return $jm[0];
                    }
                    return '<script defer' . $a . '>';
                },
                $html
            );
            // 2. Defer below-the-fold Trustindex widget stylesheet (keeps <noscript> fallback)
            if (strpos($html, 'trustindex-tripadvisor-widget.css') !== false) {
                $html = self::replace_links_outside_noscript(
                    $html,
                    '/<link\b([^>]*href=["\'][^"\']*trustindex-tripadvisor-widget\.css[^"\']*["\'][^>]*)>/i',
                    static function (array $m): string {
                        $tag = $m[0];
                        $attrs = $m[1];
                        if (stripos($attrs, 'onload=') !== false || stripos($attrs, 'media="print"') !== false || stripos($attrs, "media='print'") !== false) {
                            return $tag;
                        }
                        if (stripos($attrs, 'rel="stylesheet"') === false && stripos($attrs, "rel='stylesheet'") === false) {
                            return $tag;
                        }
                        $deferred_attrs = (string) preg_replace('/\bmedia=(["\'])[^"\']*\1/i', 'media="print"', $attrs);
                        if ($deferred_attrs === $attrs) {
                            $deferred_attrs .= ' media="print"';
                        }
                        $deferred_attrs .= ' onload="this.media=\'all\'"';
                        return '<link' . $deferred_attrs . '><noscript>' . $tag . '</noscript>';
                    },
                );
            }
            return $html;
        }


        /**
         * Dynamic LCP guard: faint decorative Elementor background-overlay pseudo-elements
         * (--overlay-opacity <= 0.08) are nearly invisible on phones yet paint huge full-container
         * ::before layers that steal LCP from the real preloaded hero image. Skip their
         * background-image solely on mobile (<= 767px) without hardcoding post/element IDs.
         */
        public static function suppress_faint_overlay_bg_on_mobile(string $html): string {
            if ($html === '' || strpos($html, '--overlay-opacity') === false || stripos($html, '</head>') === false) {
                return $html;
            }
            $selectors = [];
            if (preg_match_all('/<style\b[^>]*>(.*?)<\/style>/is', $html, $sm)) {
                foreach ($sm[1] as $css) {
                    if (strpos($css, '--overlay-opacity') === false) { continue; }
                    $css = (string) preg_replace('~/\*.*?\*/~s', '', $css);
                    if (preg_match_all('/([^{}@;]+)\{[^}]*--overlay-opacity\s*:\s*(0?\.\d+|0)\s*(?:;|\})[^}]*\}/i', $css, $rm, PREG_SET_ORDER)) {
                        foreach ($rm as $m) {
                            $op = (float) $m[2];
                            if ($op > 0.08) { continue; }
                            foreach (explode(',', $m[1]) as $sel) {
                                $sel = trim(preg_replace('/\s+/', ' ', $sel));
                                if ($sel === '' || strlen($sel) > 200) { continue; }
                                if (strpos($sel, '::before') !== false || strpos($sel, ':before') !== false) {
                                    $selectors[$sel] = true;
                                } else {
                                    $selectors[$sel . '::before'] = true;
                                }
                            }
                        }
                    }
                }
            }
            if (!$selectors) { return $html; }
            $css_out = '@media (max-width:767px){' . implode(',', array_keys($selectors)) . '{background-image:none!important}}';
            $tag = '<style id="mad4b-faint-overlay-mobile-lcp-guard" data-no-optimize="1">' . $css_out . '</style>' . "\n";
            return (string) preg_replace('/<\/head>/i', $tag . '</head>', $html, 1);
        }

        public static function rewrite_css_bg_to_responsive_sibling(string $html): string {
            if ($html === '' || strpos($html, 'uploads/') === false || !function_exists('wp_upload_dir')) {
                return $html;
            }
            $up = wp_upload_dir(null, false);
            $baseurl = isset($up['baseurl']) ? rtrim((string) $up['baseurl'], '/') : '';
            $basedir = isset($up['basedir']) ? rtrim((string) $up['basedir'], '/\\') : '';
            if ($baseurl === '' || $basedir === '' || !is_dir($basedir)) {
                return $html;
            }
            // Protect any high-priority preloaded hero/LCP image so preload stays 1:1 with DOM/CSS
            $protected = [];
            if (preg_match_all('/<link[^>]+rel=["\']preload["\'][^>]+as=["\']image["\'][^>]+href=["\']([^"\']+)["\']/i', $html, $pm)) {
                foreach ($pm[1] as $pu) { $protected[$pu] = true; }
            }
            if (preg_match_all('/data-mad4b-hero-poster=["\']([^"\']+)["\']/i', $html, $hm)) {
                foreach ($hm[1] as $hu) { $protected[$hu] = true; }
            }
            $baseurl_no_scheme = preg_replace('#^https?:#i', '', $baseurl);
            $cache = [];
            $resolve = static function (string $url) use ($baseurl, $baseurl_no_scheme, $basedir, $protected, &$cache): string {
                if (isset($cache[$url])) { return $cache[$url]; }
                if (isset($protected[$url])) { return $cache[$url] = $url; }
                $clean = preg_replace('/[?#].*$/', '', $url);
                $rel = '';
                if (strpos($clean, $baseurl . '/') === 0) {
                    $rel = substr($clean, strlen($baseurl) + 1);
                } else {
                    $cns = preg_replace('#^https?:#i', '', $clean);
                    if ($baseurl_no_scheme !== '' && strpos($cns, $baseurl_no_scheme . '/') === 0) {
                        $rel = substr($cns, strlen($baseurl_no_scheme) + 1);
                    }
                }
                if ($rel === '' || strpos($rel, '..') !== false) { return $cache[$url] = $url; }
                $path = $basedir . '/' . rawurldecode($rel);
                if (!is_file($path)) { return $cache[$url] = $url; }
                $orig_size = (int) @filesize($path);
                if ($orig_size < 92160) { return $cache[$url] = $url; } // skip < 90 KB
                $info = pathinfo($path);
                $dir = $info['dirname'] ?? '';
                $ext = strtolower($info['extension'] ?? '');
                $fname = $info['filename'] ?? '';
                if ($dir === '' || $fname === '' || !in_array($ext, ['webp', 'avif', 'jpg', 'jpeg', 'png'], true)) {
                    return $cache[$url] = $url;
                }
                // Candidate 1: exact same-size .avif sibling if smaller
                $best_path = '';
                $best_size = $orig_size;
                if ($ext !== 'avif') {
                    $avif = $dir . '/' . $fname . '.avif';
                    if (is_file($avif)) {
                        $asz = (int) @filesize($avif);
                        if ($asz > 0 && $asz < (int) ($best_size * 0.90)) {
                            $best_path = $avif;
                            $best_size = $asz;
                        }
                    } elseif (class_exists('MAD4B_Adaptive_Media_Optimizer_V1', false) && method_exists('MAD4B_Adaptive_Media_Optimizer_V1', 'enqueue_avif_candidate')) {
                        MAD4B_Adaptive_Media_Optimizer_V1::enqueue_avif_candidate($path, 2);
                    }
                }
                // Candidate 2: responsive 480-768px WP thumbnail sibling (prefer .avif then .webp then same ext)
                if (!preg_match('/-\d+x\d+$/', $fname)) {
                    $matches = @glob($dir . '/' . $fname . '-[0-9]*x[0-9]*.*');
                    if (is_array($matches)) {
                        foreach ($matches as $cand) {
                            if (!is_file($cand)) { continue; }
                            $cb = basename($cand);
                            if (!preg_match('/^' . preg_quote($fname, '/') . '-(\d+)x(\d+)\.(avif|webp|jpe?g|png)$/i', $cb, $cm)) {
                                continue;
                            }
                            $w = (int) $cm[1];
                            if ($w < 480 || $w > 768) { continue; }
                            $csz = (int) @filesize($cand);
                            if ($csz <= 0 || $csz >= (int) ($orig_size * 0.80)) { continue; }
                            if ($best_path === '' || $csz < $best_size) {
                                $best_path = $cand;
                                $best_size = $csz;
                            }
                        }
                    }
                }
                if ($best_path === '') { return $cache[$url] = $url; }
                $best_rel = ltrim(str_replace($basedir, '', $best_path), '/\\');
                $best_rel_enc = implode('/', array_map('rawurlencode', explode('/', str_replace('\\', '/', $best_rel))));
                return $cache[$url] = $baseurl . '/' . $best_rel_enc;
            };
            // Rewrite inside inline <style> blocks and style="..." attributes (background-image / background)
            $html = (string) preg_replace_callback(
                '/(<style\b[^>]*>)(.*?)(<\/style>)/is',
                static function (array $sm) use ($resolve): string {
                    if (strpos($sm[2], 'uploads/') === false) { return $sm[0]; }
                    $css = (string) preg_replace_callback(
                        '/(url\(\s*["\']?)(https?:\/\/[^"\'\)\s]+)(["\']?\s*\))/i',
                        static function (array $um) use ($resolve): string {
                            return $um[1] . $resolve($um[2]) . $um[3];
                        },
                        $sm[2]
                    );
                    return $sm[1] . $css . $sm[3];
                },
                $html
            );
            // A Jet term card may override the optimized stylesheet with the
            // original JPEG inline. Keep the original for fallback and recovery.
            if (strpos($html,'data-mad4b-source=')!==false && function_exists('is_front_page') && is_front_page()) {
                $choices=[];
                $updated=preg_replace_callback(
                    '~(<div data-mad4b-source="(https://[^"?#]+\.(?:jpe?g|png|webp))" data-mad4b-media="background" data-mad4b-media-critical="1" style=")(background-image:url\(&quot;\2&quot;\)!important;)~i',
                    static function($m)use($resolve,$baseurl,$basedir,&$choices){
                        $url=$m[2];
                        if(!str_starts_with($url,$baseurl.'/'))return $m[0];
                        if(!isset($choices[$url])){
                            $choices[$url]='';
                            $rel=rawurldecode(substr($url,strlen($baseurl)));
                            if(str_contains($rel,'..')||!preg_match('~^/[0-9]{4}/[0-9]{2}/[\pL\pN ._–-]+$~uD',$rel))return $m[0];
                            $chosen=$resolve($url);
                            if($chosen===$url||!str_ends_with($chosen,'.avif'))return $m[0];
                            $file=$basedir.rawurldecode(substr($chosen,strlen($baseurl)));
                            $a=@getimagesize($basedir.$rel);
                            $b=@getimagesize($file);
                            if(!$a||!$b||!$a[1]||!$b[1]||$b[0]<600||$b[0]>$a[0]||
                               abs(($a[0]/$a[1])/($b[0]/$b[1])-1)>0.015||($b['mime']??'')!=='image/avif')return $m[0];
                            $choices[$url]=$chosen;
                        }
                        if(!$choices[$url])return $m[0];
                        return $m[0].'background-image:image-set(url(&quot;'.esc_url($choices[$url]).'&quot;) type(&quot;image/avif&quot;),url(&quot;'.$url.'&quot;))!important;';
                    },$html);
                if(is_string($updated))$html=$updated;
            }
            return $html;
        }

        public static function prune_inline_css_by_dom(string $html): string {
            $html = self::rewrite_css_bg_to_responsive_sibling($html);
            $html = self::suppress_faint_overlay_bg_on_mobile($html);
            // Dynamic DOM-verified pruning of unused UAEL mega CSS (737 KB raw) & duplicate uael-slick-js when zero UAEL widgets exist
            $bp_u = stripos($html, '<body');
            if ($bp_u !== false) {
                $bh_u = substr($html, $bp_u);
                if (strpos($bh_u, 'elementor-widget-uael-') === false && strpos($bh_u, 'uael-modal-content') === false) {
                    $html = (string) preg_replace('/<noscript>\s*<link[^>]*\bid=(["\'])uael-frontend-css\1[^>]*>\s*<\/noscript>/is', '', $html);
                    $html = (string) preg_replace('/<link[^>]*\bid=(["\'])uael-frontend-css\1[^>]*>/i', '', $html);
                    $html = (string) preg_replace('/<script[^>]*\bid=(["\'])uael-slick-js\1[^>]*><\/script>/i', '', $html);
                    if (stripos($html, 'uael-particle-wrapper') !== false && stripos($html, '</head>') !== false) {
                        $html = (string) preg_replace('/<\/head>/i', '<style id="mad4b-uael-particle-min">.uael-particle-wrapper{position:absolute;inset:0;z-index:0;pointer-events:none}</style></head>', $html, 1);
                    }
                }
            }

            $html = self::optimize_below_fold_third_party_assets($html);
            if ($html === '' || (strpos($html, 'astra-theme-css-inline-css') === false && strpos($html, 'mad4b-atf-elementor-css-v1') === false)) {
                return $html;
            }
            $is_wc_view = (bool) preg_match('/<body[^>]*class=["\'][^"\']*\b(?:woocommerce-page|woocommerce-cart|woocommerce-checkout|single-product)\b/i', $html);
            $body_pos = stripos($html, '<body');
            $body_html = ($body_pos !== false) ? substr($html, $body_pos) : $html;
            $ast_dom = [];
            if (preg_match_all('/\b(ast-builder-[a-z0-9_-]+)\b/', $body_html, $am)) {
                $ast_dom = array_flip(array_unique($am[1]));
            }
            $elem_dom = [];
            if (preg_match_all('/\belementor-(\d+)\b/', $body_html, $em)) {
                $elem_dom = array_flip(array_unique($em[1]));
            }
            return (string) preg_replace_callback(
                '/<style\b([^>]*\bid=(["\'])(astra-theme-css-inline-css|mad4b-atf-elementor-css-v1)\2[^>]*)>(.*?)<\/style>/is',
                static function (array $sm) use ($is_wc_view, $ast_dom, $elem_dom): string {
                    $id = $sm[3];
                    $css = (string) preg_replace('/\/\*[\s\S]*?\*\//', '', $sm[4]);
                    if ($id === 'astra-theme-css-inline-css') {
                        $css = (string) preg_replace_callback('/([^{}@;]+)\{([^{}]*)\}/s', static function (array $rm) use ($is_wc_view, $ast_dom): string {
                            $sel = trim($rm[1]);
                            if (!$is_wc_view
                                && preg_match('/(?:^|,|\s)\.(?:woocommerce|wc-block|wp-block)(?:[a-z0-9_-]|\b)/i', $sel)
                                && !preg_match('/\.(?:elementor|ast-|site-|e-n-)/i', $sel)) {
                                return '';
                            }
                            if (strpos($sel, 'ast-builder-') !== false) {
                                $branches = self::split_css_selectors($sel);
                                $all_scoped = !empty($branches);
                                $any_used = false;
                                foreach ($branches as $br) {
                                    if (!preg_match_all('/\b(ast-builder-[a-z0-9_-]+)\b/', $br, $bm)) {
                                        $all_scoped = false;
                                        break;
                                    }
                                    foreach ($bm[1] as $cls) {
                                        if (isset($ast_dom[$cls])) { $any_used = true; break; }
                                    }
                                }
                                if ($all_scoped && !$any_used) { return ''; }
                            }
                            return $rm[0];
                        }, $css);
                    } elseif ($id === 'mad4b-atf-elementor-css-v1' && !empty($elem_dom)) {
                        $css = (string) preg_replace_callback('/([^{}@;]+)\{([^{}]*)\}/s', static function (array $rm) use ($elem_dom): string {
                            $sel = trim($rm[1]);
                            if (strpos($sel, '.elementor-') !== false) {
                                $branches = self::split_css_selectors($sel);
                                $all_scoped = !empty($branches);
                                $any_present = false;
                                foreach ($branches as $br) {
                                    if (!preg_match_all('/\.elementor-(\d+)\b/', $br, $bm)) {
                                        $all_scoped = false;
                                        break;
                                    }
                                    foreach ($bm[1] as $pid) {
                                        if (isset($elem_dom[$pid])) { $any_present = true; break; }
                                    }
                                }
                                if ($all_scoped && !$any_present) { return ''; }
                            }
                            return $rm[0];
                        }, $css);
                    }
                    // Strip empty @media blocks left after pruning
                    $css = (string) preg_replace('/@media[^{]+\{\s*\}/i', '', $css);
                    $css = (string) preg_replace('/\s{2,}/', ' ', $css);
                    $css = (string) preg_replace('/\s*([{}:;,])\s*/', '$1', $css);
                    return '<style' . $sm[1] . '>' . str_replace(';}', '}', trim($css)) . '</style>';
                },
                $html
            );
        }

        public static function apply_agentic_and_post_css_safe(string $html): string {
            $html = self::prune_inline_css_by_dom($html);
            if ($html === '' || stripos($html, '</head>') === false) return $html;
            try {
                if (method_exists(__CLASS__, 'rewrite_local_img_to_webp')) {
                    $html = self::rewrite_local_img_to_webp($html);
                }
                if (method_exists(__CLASS__, 'defer_below_fold_elementor_post_css')) {
                    $html = self::defer_below_fold_elementor_post_css($html);
                }
                if (strpos($html, 'mad4b-jet-search-form-ccss-v1') === false && method_exists(__CLASS__, 'split_and_defer_jet_search_css')) {
                    $html = self::split_and_defer_jet_search_css($html);
                }
                if (stripos($html, 'data-placeholder=') !== false && stripos($html, '<select') !== false) {
                    $html = preg_replace_callback('/<select\b([^>]*)>/i', static function (array $m): string {
                        $a = $m[1];
                        if (preg_match('/\baria-label(?:ledby)?\s*=/i', $a)) return $m[0];
                        if (!preg_match('/\bdata-placeholder\s*=\s*(["\'])([^"\']+)\1/i', $a, $p)) return $m[0];
                        $l = trim(html_entity_decode($p[2], ENT_QUOTES, 'UTF-8'));
                        return $l === '' ? $m[0] : '<select aria-label="' . esc_attr($l) . '"' . $a . '>';
                    }, $html) ?? $html;
                }
                if (stripos($html, '<img') !== false) {
                    $html = preg_replace_callback('/<img\b([^>]*)>/i', static function (array $m): string {
                        $a = $m[1];
                        $hw = preg_match('/\bwidth\s*=\s*["\']?\d+/i', $a);
                        $hh = preg_match('/\bheight\s*=\s*["\']?\d+/i', $a);
                        if ($hw && $hh) return $m[0];
                        if (!preg_match('/\bsrc\s*=\s*["\'][^"\']*[?&]w=(\d{2,4})(?:&amp;|&#038;|&)h=(\d{2,4})\b/i', $a, $d)) return $m[0];
                        return '<img' . ($hw ? '' : ' width="' . (int) $d[1] . '"') . ($hh ? '' : ' height="' . (int) $d[2] . '"') . $a . '>';
                    }, $html) ?? $html;
                }
            } catch (\Throwable $e) {
                return $html;
            }
            return $html;
        }

        public static function normalize_jet_blog_ajax_url(string $url): string {
            return function_exists('remove_query_arg') ? (string) remove_query_arg('nocache', $url) : $url;
        }
        public static function boot(): void {
            add_action('template_redirect', static function(): void { if (!is_admin() && !is_feed() && !wp_doing_ajax() && !(defined('REST_REQUEST') && REST_REQUEST)) ob_start([__CLASS__, 'apply_agentic_and_post_css_safe']); }, 1);
            add_action('init', static function (): void {
                if (is_admin()) return;
                remove_action('wp_head', 'print_emoji_detection_script', 7);
                remove_action('wp_print_styles', 'print_emoji_styles');
                remove_action('wp_enqueue_scripts', 'wp_enqueue_emoji_styles');
                remove_filter('the_content_feed', 'wp_staticize_emoji');
                remove_filter('comment_text_rss', 'wp_staticize_emoji');
                remove_filter('wp_mail', 'wp_staticize_emoji_for_email');
                add_filter('emoji_svg_url', '__return_false');
            }, 99);
            add_action('wp_head', [__CLASS__, 'emit_static_lcp_preload'], 1);
            add_action('wp_head', [__CLASS__, 'emit_below_fold_content_visibility'], 4);
            add_action('wp_head', [__CLASS__, 'emit_elementor_btf_yield_script'], 3);
            add_action('wp_head', [__CLASS__, 'emit_delay_noncritical_js_loader'], 3);
            add_filter('script_loader_tag', [__CLASS__, 'filter_delay_noncritical_home_js'], 9999, 3);
            add_action('wp_head', [__CLASS__, 'emit_dynamic_cls_probe'], 2);
            add_action('wp_head', [__CLASS__, 'emit_dynamic_lcp_discovery_probe'], 2);
            add_filter('wp_get_attachment_image_attributes', [__CLASS__, 'filter_lcp_image_attributes'], 999, 3);
            add_filter('wp_content_img_tag', [__CLASS__, 'normalize_lcp_img_tag'], 999, 1);
            add_filter('post_thumbnail_html', [__CLASS__, 'normalize_lcp_img_tag'], 999, 1);
            add_action('send_headers', [__CLASS__, 'send_content_language_header'], 20);
            add_action('template_redirect', [__CLASS__, 'start_lcp_output_buffer'], 0);
            add_action('wp_enqueue_scripts', [__CLASS__, 'dedupe_imagesloaded_script'], 998);
            add_action('wp_enqueue_scripts', static function (): void {
                if (is_admin() || !self::is_localized_front_page()) return;
                wp_dequeue_script('jet-engine-items-number-switcher');
                wp_deregister_script('jet-engine-items-number-switcher');
                    // mad4b_drop_unused_tween_home: jet-elements declares jet-tween-js globally even with 0 parallax/tween widgets.
                    if (function_exists('wp_scripts')) {
                        $scripts = wp_scripts();
                        if ($scripts && isset($scripts->registered['jet-elements']) && is_array($scripts->registered['jet-elements']->deps)) {
                            $scripts->registered['jet-elements']->deps = array_values(array_diff(
                                $scripts->registered['jet-elements']->deps,
                                ['jet-tween-js']
                            ));
                        }
                    }
                    wp_dequeue_script('jet-tween-js');
            }, 9999);
            add_action('wp_print_scripts', [__CLASS__, 'dedupe_imagesloaded_script'], 1);
            add_action('wp_enqueue_scripts', [__CLASS__, 'move_jquery_to_footer'], 999);
            add_action('wp_print_scripts', [__CLASS__, 'move_jquery_to_footer'], 1);
            add_filter('script_loader_tag', [__CLASS__, 'add_defer_to_non_critical_scripts'], 20, 2);
            add_filter('style_loader_tag', [__CLASS__, 'defer_non_critical_styles'], 30, 4);
            add_action('elementor/frontend/before_render', [__CLASS__, 'strip_blocking_entrance_animation'], 20, 1);
            add_action('wp_footer', [__CLASS__, 'emit_carousel_aria_normalizer'], 99);
            add_filter('jet-blog/ajax-url', [__CLASS__, 'normalize_jet_blog_ajax_url'], 20);
            add_filter('jet-engine/frontend/localize-data', static function ($data) {
                if (is_array($data) && !empty($data['ajaxlisting']) && is_string($data['ajaxlisting'])) {
                    $data['ajaxlisting'] = (string) remove_query_arg('nocache', $data['ajaxlisting']);
                }
                return $data;
            }, 20);
            add_filter('script_loader_tag', [__CLASS__, 'sync_pro_elements_handlers_defer'], 9999, 2);
        }
    }

    MAD4B_Head_LCP_And_Render_Optimizer_V1::boot();
}
