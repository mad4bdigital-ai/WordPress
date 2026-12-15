<?php
/** Keep a single runtime owner when a site already supplies these modules. */
defined('ABSPATH') || exit;
if (!function_exists('get_option')) return;
if (get_option('mad4b_uael_tour_gallery_mode') !== 'active') return;
if (!class_exists('MAD4B_Gallery_Itinerary_Policy_V1', false)) require_once __DIR__.'/mad4b-gallery-itinerary-policy-v1.php';
if (!class_exists('MAD4B_Nile_Program_Itinerary_Bridge_V1', false)) require_once __DIR__.'/mad4b-nile-program-itinerary-bridge-v1.php';
if (!class_exists('MAD4B_Tour_Watermark_Guard_V1', false)) require_once __DIR__.'/mad4b-tour-watermark-guard.php';
if (!class_exists('MAD4B_Tour_Photo_Quality_V1', false)) {
    require_once __DIR__.'/mad4b-tour-photo-quality.php';
    require_once __DIR__.'/photo-quality-runtime.php';
}
if (!class_exists('MAD4B_Cruise_Gallery_Coverage_V1', false)) require_once __DIR__.'/mad4b-gallery-cruise-content-coverage-v1.php';
if (!class_exists('MAD4B_Tour_Story_Gallery_V1', false)) require_once __DIR__.'/mad4b-tour-story-gallery.php';
if (!class_exists('MAD4B_UAEL_Tour_Gallery_Addon_V1', false)) require_once __DIR__.'/mad4b-uael-tour-gallery-addon.php';

add_action('elementor/element/after_section_end', static function ($widget) {
    static $seen;
    if (!($widget instanceof \Elementor\Widget_Base)) return;
    $type = $widget->get_name();
    if (!in_array($type, ['uael-image-gallery', 'jet-listing-dynamic-field'], true)) return;
    $seen ??= new WeakMap();
    if (isset($seen[$widget])) return;
    $seen[$widget] = true;
    $widget->start_controls_section('mad4b_journey_palette', [
        'label' => __('Tour section colors', 'mad4b-platform'),
        'tab' => \Elementor\Controls_Manager::TAB_STYLE,
        'condition' => $type === 'jet-listing-dynamic-field' ? ['dynamic_field_post_meta' => 'tour_highlights_content'] : [],
    ]);
    foreach (['ink' => __('Heading', 'mad4b-platform'), 'accent' => __('Accent', 'mad4b-platform'), 'contrast' => __('Text on accent', 'mad4b-platform')] as $key => $label) {
        $widget->add_control('mad4b_journey_'.$key, [
            'label' => $label,
            'type' => \Elementor\Controls_Manager::COLOR,
            'selectors' => ['{{WRAPPER}}' => '--m4-journey-'.$key.': {{VALUE}};'],
        ]);
    }
    $widget->end_controls_section();
}, 22);

add_action('wp_enqueue_scripts', static function () {
    if (is_singular('tours-and-activities')) {
        wp_enqueue_style('mad4b-tour-sections', plugins_url('assets/sections.css', __FILE__), [], filemtime(__DIR__.'/assets/sections.css'));
    }
}, 99);
