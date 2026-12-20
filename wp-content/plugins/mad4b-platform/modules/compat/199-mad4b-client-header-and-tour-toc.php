<?php
/**
 * Plugin Name: MAD4B Client Header & Mobile Tour Navigation
 * Description: Client-facing passport label, Elementor Kit color inheritance and mobile nested tour contents.
 * Version: 1.0.0
 * Author: MAD4B
 *
 * UI-only enhancement. Existing Elementor JSON, visitor-nationality pricing,
 * WooCommerce, WPML, and booking context remain unchanged.
 */

defined('ABSPATH') || exit;
if (defined('MAD4B_CLIENT_HEADER_TOUR_TOC_V1_LOADED')) return;
define('MAD4B_CLIENT_HEADER_TOUR_TOC_V1_LOADED', true);

if (!function_exists('mad4b_customer_header_passport_label')) {
    function mad4b_customer_header_passport_label($locale = null) {
        $names = [
            'en' => 'Passport',
            'ar' => 'جواز السفر',
            'fr' => 'Passeport',
            'de' => 'Reisepass',
            'it' => 'Passaporto',
            'es' => 'Pasaporte',
        ];
        if (!is_string($locale) || !isset($names[$locale])) {
            $locale = apply_filters('wpml_current_language', null);
        }
        $locale = is_string($locale) ? $locale : '';
        if (!isset($names[$locale])) {
            $locale = substr((string)get_locale(), 0, 2);
        }
        return $names[$locale] ?? $names['en'];
    }
}

if (!function_exists('mad4b_customer_header_label_html')) {
    function mad4b_customer_header_label_html($html, $label) {
        if (!is_string($html) || strpos($html, 'data-header-context-label') === false) {
            return $html;
        }
        // Replace *only* the dedicated client-facing context label element.
        // Market remains a distinct INTERNAL pricing/availability identifier.
        return preg_replace_callback(
            '~(<span\s+data-header-context-label\s+data-fallback=")[^"]*(">)[^<]*(</span>)~u',
            static function ($matches) use ($label) {
                return $matches[1] . esc_attr($label) . $matches[2]
                    . esc_html($label) . $matches[3];
            },
            $html,
            1
        );
    }
}

add_filter('elementor/widget/render_content', static function ($html, $widget) {
    if (!is_object($widget) || !method_exists($widget, 'get_name')
        || !method_exists($widget, 'get_id') || $widget->get_name() !== 'html'
        || $widget->get_id() !== 'c0a29f0') {
        return $html;
    }
    return mad4b_customer_header_label_html($html, mad4b_customer_header_passport_label());
}, 55, 2);

add_action('wp_enqueue_scripts', static function () {
    $plugin_root = dirname(__DIR__, 2);
    $resolve = static function (string $file) use ($plugin_root): ?array {
        $candidates = [
            [WPMU_PLUGIN_DIR . '/assets/' . $file, content_url('mu-plugins/assets/' . $file)],
            [$plugin_root . '/legacy-mu-tree/assets/' . $file, plugins_url('legacy-mu-tree/assets/' . $file, $plugin_root . '/mad4b-platform.php')],
            [$plugin_root . '/assets/bundled-mu/assets/' . $file, plugins_url('assets/bundled-mu/assets/' . $file, $plugin_root . '/mad4b-platform.php')],
        ];
        foreach ($candidates as $c) {
            if (is_readable($c[0])) return $c;
        }
        return null;
    };

    $main_css = $resolve('mad4b-header-tour-ux.css');
    if ($main_css !== null) {
        wp_enqueue_style(
            'mad4b-header-tour-ux',
            $main_css[1],
            [],
            (string)filemtime($main_css[0])
        );
    }

    // Never load/execute mobile TOC code on other content types or archives.
    if (is_singular('tours-and-activities')) {
        $js = $resolve('mad4b-mobile-tour-toc.js');
        if ($js !== null) {
            wp_enqueue_script(
                'mad4b-mobile-tour-toc',
                $js[1],
                [],
                (string)filemtime($js[0]),
                true
            );
        }
    }
}, 95);
