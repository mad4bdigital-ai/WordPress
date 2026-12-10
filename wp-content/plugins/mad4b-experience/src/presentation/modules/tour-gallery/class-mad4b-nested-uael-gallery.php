<?php
/** Admit native UAEL assets for galleries hidden inside nested Elementor templates. */
defined('ABSPATH') || exit;
final class MAD4B_Nested_UAEL_Gallery_V1 {
    public static function enqueue(): void {
        if (is_admin() || wp_doing_ajax() || !is_singular('tours-and-activities')) return;
        if (!class_exists('Elementor\Plugin', false)) return;
        $manager = \Elementor\Plugin::$instance->widgets_manager ?? null;
        if (!$manager || !is_callable([$manager,'get_widget_types'])) return;
        $widget = $manager->get_widget_types('uael-image-gallery');
        if (!$widget || !is_callable([$widget,'get_script_depends'])) return;
        $deps = $widget->get_script_depends();
        if (!in_array('uael-slick', $deps, true)) return;
        if (!wp_script_is('uael-slick', 'registered')) {
            // Invoke only the installed provider's own registration callback.
            global $wp_filter;
            $hook = $wp_filter['elementor/frontend/after_register_scripts'] ?? null;
            foreach (($hook->callbacks ?? []) as $callbacks) foreach ($callbacks as $entry) {
                $fn = $entry['function'] ?? null;
                if (is_array($fn) && is_object($fn[0] ?? null) && ($fn[1] ?? null)==='register_widget_scripts'
                    && is_a($fn[0], 'UltimateElementor\UAEL_Core_Plugin') && is_callable($fn)) {
                    call_user_func($fn);
                    break 2;
                }
            }
        }
        if (!wp_script_is('uael-slick', 'registered')) return;
        wp_enqueue_script('uael-slick');
        $asset='mad4b-nested-uael-carousel.js';
        if (is_readable(__DIR__.'/'.$asset) && !is_link(__DIR__.'/'.$asset))
            wp_enqueue_script('mad4b-nested-uael-carousel', plugins_url($asset,__FILE__), ['jquery','uael-slick'], (string)filemtime(__DIR__.'/'.$asset), true);
        // Semantic Tour layout roles, not Elementor document or element IDs.
        wp_add_inline_style('mad4b-tour-gallery-popup-layout',
            '.mad4b-tour-content-sorted{flex-direction:column!important;min-width:0}' .
            '.mad4b-tour-content-sorted :where(.e-con,.elementor-widget-text-editor,.elementor-widget-icon-list){min-width:0;max-width:100%}' .
            '.mad4b-tour-content-sorted :where(.elementor-icon-list-text,.elementor-widget-text-editor){overflow-wrap:anywhere}');
    }
}
