<?php
/**
 * Plugin Name: MAD4B Featured Listing Banner Parity
 * Description: Match injected Elementor CTA banner dimensions to its own JetEngine listing card design without altering unrelated CTA widgets.
 * Supports local Elementor control `mad4b_listing_banner_variant` (`attractions_400` / `destinations_400`) alongside legacy widget selectors.
 */
defined('ABSPATH') || exit;

add_action('elementor/element/jet-listing-grid/section_general/before_section_end', static function ($element): void {
 if (!class_exists('Elementor\\Controls_Manager')) return;
 if (method_exists($element, 'get_controls') && array_key_exists('mad4b_listing_banner_variant', (array) $element->get_controls())) return;
 $element->add_control('mad4b_listing_banner_variant', [
  'label' => __('Banner parity variant', 'mad4b-presentation-experience'),
  'type' => \Elementor\Controls_Manager::SELECT,
  'default' => '',
  'options' => [
   '' => __('None (default)', 'mad4b-presentation-experience'),
   'attractions_400' => __('Attractions card (400px, 25px radius)', 'mad4b-presentation-experience'),
   'destinations_400' => __('Destinations card (400px, 100px radius)', 'mad4b-presentation-experience'),
  ],
  'description' => __('Align injected CTA banners inside this listing grid without relying on Elementor element IDs.', 'mad4b-presentation-experience'),
 ]);
}, 30);

add_action('elementor/frontend/widget/before_render', static function ($widget): void {
 if (!is_object($widget) || !method_exists($widget, 'get_name') || $widget->get_name() !== 'jet-listing-grid') return;
 $settings = method_exists($widget, 'get_settings_for_display') ? $widget->get_settings_for_display() : [];
 $variant = (string) ($settings['mad4b_listing_banner_variant'] ?? '');
 if (in_array($variant, ['attractions_400', 'destinations_400'], true)) {
  $widget->add_render_attribute('_wrapper', 'data-mad4b-banner-variant', $variant);
 }
}, 20);

add_action('wp_enqueue_scripts', static function (): void {
 if (!MAD4B_Presentation_Experience::enabled('featured-listing-banner') || is_admin() || !is_front_page()) return;
 $file = MAD4B_Presentation_Experience::asset_path('mad4b-featured-listing-banner-parity.css');
 if (!is_readable($file)) return;
 wp_enqueue_style(
  'mad4b-featured-listing-banner-parity',
  MAD4B_Presentation_Experience::asset_url('mad4b-featured-listing-banner-parity.css'),
  [],
  (string) filemtime($file)
 );
}, 120);

$mad4b_banner_subslot_options = [
 '' => 'None (default)',
 'attractions_card' => 'Attractions card wrapper',
 'attractions_surface' => 'Attractions card surface',
 'attractions_title' => 'Attractions card title',
 'attractions_meta' => 'Attractions card meta',
 'destinations_surface' => 'Destinations card surface',
 'destinations_title' => 'Destinations card title',
 'destinations_meta' => 'Destinations card meta',
 'destinations_cta' => 'Destinations card CTA',
 'banner_grid_parent' => 'Banner grid parent',
 'banner_grid_child' => 'Banner grid child',
];
$mad4b_register_banner_subslot = static function ($element) use ($mad4b_banner_subslot_options): void {
 if (!class_exists('Elementor\\Controls_Manager')) return;
 if (method_exists($element, 'get_controls') && array_key_exists('mad4b_banner_subslot', (array) $element->get_controls())) return;
 $element->start_controls_section('mad4b_banner_subslot_section', [
  'label' => __('MAD4B Banner Card Slot', 'mad4b-presentation-experience'),
  'tab' => \Elementor\Controls_Manager::TAB_ADVANCED,
 ]);
 $element->add_control('mad4b_banner_subslot', [
  'label' => __('Banner card sub-element slot', 'mad4b-presentation-experience'),
  'type' => \Elementor\Controls_Manager::SELECT,
  'default' => '',
  'options' => $mad4b_banner_subslot_options,
  'description' => __('Bind featured listing card sub-element styles without hardcoded Elementor element IDs.', 'mad4b-presentation-experience'),
 ]);
 $element->end_controls_section();
};
add_action('elementor/element/container/section_layout/after_section_end', $mad4b_register_banner_subslot, 30);
add_action('elementor/element/common/_section_style/after_section_end', $mad4b_register_banner_subslot, 30);
$mad4b_apply_banner_subslot = static function ($element) use ($mad4b_banner_subslot_options): void {
 if (!is_object($element) || !method_exists($element, 'get_settings_for_display')) return;
 $settings = $element->get_settings_for_display();
 $slot = (string) ($settings['mad4b_banner_subslot'] ?? '');
 if ($slot !== '' && array_key_exists($slot, $mad4b_banner_subslot_options)) {
  $element->add_render_attribute('_wrapper', 'data-mad4b-banner-slot', $slot);
 }
};
add_action('elementor/frontend/element/before_render', $mad4b_apply_banner_subslot, 20);
add_action('elementor/frontend/widget/before_render', $mad4b_apply_banner_subslot, 20);
