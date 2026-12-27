<?php
/**
 * Plugin Name: MAD4B Below-the-Fold Lazy Listing Grids & Skeleton Loader
 * Description: Converts below-the-fold non-navigation JetEngine listing grids on the localized front page to native lazy_load with a fixed-height, GPU-friendly skeleton placeholder to slash initial HTML, DOM nodes, and Style & Layout work without affecting above-the-fold LCP/SEO or navigation menus.
 * Version: 1.1.0
 */
defined('ABSPATH') || exit;

if (!class_exists('MAD4B_Below_Fold_Lazy_Grids_V1', false)) {
    final class MAD4B_Below_Fold_Lazy_Grids_V1 {
        public const VERSION = '1.1.0';
        public const OPTION = 'mad4b_perf_lazy_grids_v1';

        private static int $non_nav_rendered = 0;

        /** @return array{enabled:bool,ssr_first:int,offset_px:int,min_height_px:int} */
        public static function config(): array {
            $raw = function_exists('get_option') ? get_option(self::OPTION, []) : [];
            $cfg = is_array($raw) ? $raw : [];
            return [
                'enabled'       => !array_key_exists('enabled', $cfg) || (bool) $cfg['enabled'],
                'ssr_first'     => isset($cfg['ssr_first']) ? max(1, (int) $cfg['ssr_first']) : 3,
                'offset_px'     => isset($cfg['offset_px']) ? max(0, (int) $cfg['offset_px']) : 450,
                'min_height_px' => isset($cfg['min_height_px']) ? max(120, (int) $cfg['min_height_px']) : 300,
            ];
        }

        private static function is_eligible_request(): bool {
            if (is_admin() || is_feed() || is_preview() || is_customize_preview()) {
                return false;
            }
            if ((function_exists('wp_doing_ajax') && wp_doing_ajax()) || (function_exists('wp_doing_cron') && wp_doing_cron())) {
                return false;
            }
            if (defined('REST_REQUEST') && REST_REQUEST) {
                return false;
            }
            if (!empty($_GET['elementor-preview']) || !empty($_GET['jet_engine_action'])) {
                return false;
            }
            if (function_exists('is_front_page') && is_front_page()) {
                return true;
            }
            if (function_exists('is_page') && is_page()) {
                $front = (int) get_option('page_on_front');
                if ($front > 0) {
                    $lang = (string) apply_filters('wpml_current_language', 'en');
                    $localized = (int) apply_filters('wpml_object_id', $front, 'page', false, $lang);
                    return $localized > 0 && (int) get_queried_object_id() === $localized;
                }
            }
            return false;
        }

        public static function filter_is_lazy_load($is_lazy, $settings) {
            $cfg = self::config();
            if (!$cfg['enabled'] || !self::is_eligible_request()) {
                return $is_lazy;
            }
            // Always preserve native SSR for navigation grids
            if (function_exists('mad4b_nav_grid_requires_native_ssr') && mad4b_nav_grid_requires_native_ssr($settings)) {
                return false;
            }
            // Already marked lazy by JetEngine or another guard — keep it
            if ($is_lazy) {
                return true;
            }
            self::$non_nav_rendered++;
            if (self::$non_nav_rendered <= $cfg['ssr_first']) {
                return false;
            }
            return true;
        }

        public static function filter_lazy_load_options($options, $settings) {
            $cfg = self::config();
            if (!$cfg['enabled'] || !is_array($options) || !self::is_eligible_request()) {
                return $options;
            }
            if (empty($options['offset']) || $options['offset'] === '0px') {
                $options['offset'] = $cfg['offset_px'] . 'px';
            }
            return $options;
        }

        public static function emit_skeleton_css(): void {
            $cfg = self::config();
            if (!$cfg['enabled'] || !self::is_eligible_request()) {
                return;
            }
            $mh = (int) $cfg['min_height_px'];
            echo '<style id="mad4b-lazy-grid-skeleton-v1">'
                . '.jet-listing-grid--lazy-load.jet-listing-grid-loading{'
                . 'position:relative;overflow:hidden;min-height:' . $mh . 'px;border-radius:12px;'
                . 'background:linear-gradient(90deg,#f1f5f9 0%,#e2e8f0 50%,#f1f5f9 100%) no-repeat,'
                . '#f8fafc;'
                . 'background-size:100% 100%;contain:layout style paint;}'
                . '.jet-listing-grid--lazy-load.jet-listing-grid-loading::after{'
                . 'content:"";position:absolute;inset:0;pointer-events:none;'
                . 'background:linear-gradient(90deg,transparent 0%,rgba(255,255,255,.55) 50%,transparent 100%);'
                . 'transform:translateX(-100%);animation:mad4bSkelSweep 1.35s ease-in-out infinite;}'
                . '@keyframes mad4bSkelSweep{to{transform:translateX(100%);}}'
                . '@media(prefers-reduced-motion:reduce){.jet-listing-grid--lazy-load.jet-listing-grid-loading::after{animation:none;opacity:0;}}'
                . '.jet-listing-grid--lazy-load.jet-listing-grid-loading > .jet-listing-grid__loader{opacity:0;}'
                . "</style>\n";
        }

        public static function boot(): void {
            // Run at priority 1002 so it applies after secondary-listing-delivery-guard (1000)
            // while explicitly preserving navigation SSR guard (1001).
            add_filter('jet-engine/listing/grid/is_lazy_load', [__CLASS__, 'filter_is_lazy_load'], 1002, 2);
            add_filter('jet-engine/listing/grid/lazy-load/options', [__CLASS__, 'filter_lazy_load_options'], 1002, 2);
            add_action('wp_head', [__CLASS__, 'emit_skeleton_css'], 6);
        }
    }

    MAD4B_Below_Fold_Lazy_Grids_V1::boot();
}
