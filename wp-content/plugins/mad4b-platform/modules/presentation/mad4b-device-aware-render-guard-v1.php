<?php
/**
 * Plugin Name: MAD4B Device-Aware Elementor Render Guard
 * Description: Prevents Elementor from rendering DOM subtrees marked hidden for the current device class (e.g. hide_mobile on phones) using native should_render filters, eliminating dead hidden DOM nodes and Style & Layout work on mobile. Safe with device-keyed Nginx/LiteSpeed caches (Vary: User-Agent). DB-controlled via mad4b_perf_device_render_prune_v1.
 * Version: 1.0.0
 */
defined('ABSPATH') || exit;

if (!class_exists('MAD4B_Device_Aware_Render_Guard_V1', false)) {
    final class MAD4B_Device_Aware_Render_Guard_V1 {
        public const VERSION = '1.0.0';
        public const POLICY_OPTION = 'mad4b_perf_device_render_prune_v1';

        private static function is_enabled(): bool {
            $opt = function_exists('get_option') ? get_option(self::POLICY_OPTION, 'on') : 'on';
            if (is_array($opt)) {
                return !array_key_exists('enabled', $opt) || (bool) $opt['enabled'];
            }
            return $opt !== 'off' && $opt !== false && $opt !== '0';
        }

        private static function is_editor_or_non_public(): bool {
            if (is_admin() || is_feed() || is_preview()) {
                return true;
            }
            if ((function_exists('wp_doing_ajax') && wp_doing_ajax()) || (defined('REST_REQUEST') && REST_REQUEST)) {
                return true;
            }
            if (isset($_GET['elementor-preview'])) {
                return true;
            }
            if (class_exists('\Elementor\Plugin') && isset(\Elementor\Plugin::$instance->editor) && \Elementor\Plugin::$instance->editor->is_edit_mode()) {
                return true;
            }
            return false;
        }

        /**
         * Returns true strictly for phone-class mobile UAs (excludes iPad/tablets so tablet layouts stay intact).
         */
        public static function is_phone_mobile(): bool {
            $ua = isset($_SERVER['HTTP_USER_AGENT']) ? (string) $_SERVER['HTTP_USER_AGENT'] : '';
            if ($ua === '') {
                return false;
            }
            // Exclude tablet devices so tablet breakpoints never lose hidden-mobile elements
            if (preg_match('/iPad|PlayBook|Silk|Kindle|KFAPWI|Tab\b|Tablet/i', $ua)) {
                return false;
            }
            if (function_exists('wp_is_mobile') && wp_is_mobile()) {
                return true;
            }
            return (bool) preg_match('/Mobile|Android.*Mobile|iPhone|iPod|BlackBerry|IEMobile|Opera Mini/i', $ua);
        }

        /** @param bool $should_render @param mixed $element */
        public static function should_render_element($should_render, $element) {
            if (!$should_render || !is_object($element) || !method_exists($element, 'get_settings')) {
                return $should_render;
            }
            if (!self::is_enabled() || self::is_editor_or_non_public() || !self::is_phone_mobile()) {
                return $should_render;
            }
            $hide_mobile = (string) $element->get_settings('hide_mobile');
            if ($hide_mobile === 'hidden-mobile') {
                return false;
            }
            return $should_render;
        }

        public static function boot(): void {
            foreach (['container', 'section', 'column', 'widget'] as $kind) {
                add_filter('elementor/frontend/' . $kind . '/should_render', [__CLASS__, 'should_render_element'], 5, 2);
            }
        }
    }

    MAD4B_Device_Aware_Render_Guard_V1::boot();
}
