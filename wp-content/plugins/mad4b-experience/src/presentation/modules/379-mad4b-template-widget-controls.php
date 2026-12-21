<?php
/**
 * MAD4B Presentation — Local Elementor Template & Brand Logo Controls.
 *
 * Replaces tenant-specific MU render guards (hardcoded template IDs and
 * attachment/element IDs) with native per-widget Elementor settings:
 * - `mad4b_hide_when_empty` on `template` widget
 * - `mad4b_eager_brand_logo` on `image` widget
 */
defined('ABSPATH') || exit;

if (!function_exists('mad4b_template_has_listing_results')) {
    function mad4b_template_has_listing_results(string $html): bool {
        if (preg_match('~<[^>]+\\bclass=(["\\x27])[^"\\x27]*\\bjet-listing-grid__item\\b[^"\\x27]*~is', $html)) return true;
        if (preg_match('~<[^>]+\\bclass=(["\\x27])[^"\\x27]*\\belementor-post\\b[^"\\x27]*~is', $html)) return true;
        if (preg_match('~<article\\b[^>]+\\bclass=(["\\x27])[^"\\x27]*\\bpost\\b[^"\\x27]*~is', $html)) return true;
        if (strpos($html, 'jet-smart-listing__post-content') !== false || strpos($html, 'jet-smart-listing__post-thumbnail') !== false) return true;
        return false;
    }
}

add_action('elementor/element/template/section_template/before_section_end', static function ($element): void {
    if (!class_exists('Elementor\\Controls_Manager')) return;
    if (method_exists($element, 'get_controls') && array_key_exists('mad4b_hide_when_empty', (array) $element->get_controls())) return;
    $element->add_control('mad4b_hide_when_empty', [
        'label' => __('Hide section when empty', 'mad4b-presentation-experience'),
        'type' => \Elementor\Controls_Manager::SWITCHER,
        'label_on' => __('Yes', 'mad4b-presentation-experience'),
        'label_off' => __('No', 'mad4b-presentation-experience'),
        'return_value' => 'yes',
        'default' => '',
        'description' => __('Hide this template widget on the frontend when its listing query returns no rendered items. Always stays editable in Elementor.', 'mad4b-presentation-experience'),
    ]);
}, 30);

$GLOBALS['mad4b_template_empty_results'] = [];

add_filter('elementor/widget/render_content', static function ($content, $widget) {
    if (!is_object($widget) || !method_exists($widget, 'get_name') || $widget->get_name() !== 'template') return $content;
    if (is_admin() || (class_exists('Elementor\\Plugin') && \Elementor\Plugin::$instance->editor->is_edit_mode())) return $content;
    $settings = method_exists($widget, 'get_settings_for_display') ? $widget->get_settings_for_display() : [];
    if (($settings['mad4b_hide_when_empty'] ?? '') !== 'yes') return $content;
    $id = method_exists($widget, 'get_id') ? (string) $widget->get_id() : '';
    $has = mad4b_template_has_listing_results((string) $content);
    if ($id !== '') $GLOBALS['mad4b_template_empty_results'][$id] = $has;
    return $has ? $content : '';
}, 90, 2);

add_filter('elementor/frontend/widget/should_render', static function ($render, $widget) {
    if (!$render || !is_object($widget) || !method_exists($widget, 'get_name') || $widget->get_name() !== 'template') return $render;
    if (is_admin() || (class_exists('Elementor\\Plugin') && \Elementor\Plugin::$instance->editor->is_edit_mode())) return $render;
    $id = method_exists($widget, 'get_id') ? (string) $widget->get_id() : '';
    if ($id !== '' && array_key_exists($id, $GLOBALS['mad4b_template_empty_results'] ?? [])) {
        return $render && (bool) $GLOBALS['mad4b_template_empty_results'][$id];
    }
    return $render;
}, 99, 2);

// Local Elementor control for eager header brand logo delivery.
add_action('elementor/element/image/section_image/before_section_end', static function ($element): void {
    if (!class_exists('Elementor\\Controls_Manager')) return;
    if (method_exists($element, 'get_controls') && array_key_exists('mad4b_eager_brand_logo', (array) $element->get_controls())) return;
    $element->add_control('mad4b_eager_brand_logo', [
        'label' => __('Eager brand logo delivery', 'mad4b-presentation-experience'),
        'type' => \Elementor\Controls_Manager::SWITCHER,
        'label_on' => __('Yes', 'mad4b-presentation-experience'),
        'label_off' => __('No', 'mad4b-presentation-experience'),
        'return_value' => 'yes',
        'default' => '',
        'description' => __('Load this header logo eagerly using a right-sized rendition without lazy-load delay.', 'mad4b-presentation-experience'),
    ]);
}, 30);

add_filter('elementor/widget/render_content', static function ($html, $widget) {
    if (is_admin() || !is_object($widget) || !method_exists($widget, 'get_name') || $widget->get_name() !== 'image') return $html;
    $settings = method_exists($widget, 'get_settings_for_display') ? $widget->get_settings_for_display() : [];
    if (($settings['mad4b_eager_brand_logo'] ?? '') !== 'yes') return $html;
    if (!class_exists('WP_HTML_Tag_Processor')) return $html;
    $tag = new \WP_HTML_Tag_Processor((string) $html);
    $updated = false;
    while ($tag->next_tag('img')) {
        $classes = (string) $tag->get_attribute('class');
        if (preg_match('/\bwp-image-(\d+)\b/', $classes, $m)) {
            $src = wp_get_attachment_image_src((int) $m[1], 'medium');
            if (is_array($src) && !empty($src[0]) && !empty($src[1]) && !empty($src[2])) {
                $tag->set_attribute('src', $src[0]);
                $tag->set_attribute('srcset', $src[0] . ' ' . (int) $src[1] . 'w');
                $tag->set_attribute('width', (string) (int) $src[1]);
                $tag->set_attribute('height', (string) (int) $src[2]);
            }
        }
        $tag->set_attribute('loading', 'eager');
        $tag->set_attribute('decoding', 'async');
        $tag->set_attribute('fetchpriority', 'high');
        $updated = true;
        break;
    }
    return $updated ? $tag->get_updated_html() : $html;
}, 80, 2);
