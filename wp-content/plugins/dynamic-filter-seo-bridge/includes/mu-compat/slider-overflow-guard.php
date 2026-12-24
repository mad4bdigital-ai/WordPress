<?php
/**
 * Plugin Name: Slider Overflow Guard
 * Description: Ensures JetEngine/Elementor Swiper carousels always clip horizontally within their container across all templates and directions (LTR/RTL) as defense-in-depth alongside native swiper.min.css.
 * Version: 1.1.0
 */
defined('ABSPATH') || exit;

add_action('wp_head', static function (): void {
    if (is_admin() || (defined('REST_REQUEST') && REST_REQUEST)) {
        return;
    }
    $css = '.elementor-widget-jet-listing-grid:has(.jet-listing-grid__slider.swiper){overflow:hidden;max-width:100%;min-width:0;}'
        . '.elementor-widget-jet-listing-grid .jet-listing-grid__slider,'
        . '.elementor-widget-jet-listing-grid .jet-listing-grid__slider.swiper{'
        . 'overflow:hidden !important;max-width:100% !important;min-width:0 !important;box-sizing:border-box;'
        . '}'
        . '.elementor-widget-jet-listing-grid .jet-listing-grid__slider:not(.swiper-initialized)>.swiper-wrapper>.swiper-slide{'
        . 'max-width:100%;min-width:0;box-sizing:border-box;'
        . '}';
    echo '<style id="slider-overflow-guard">' . $css . '</style>' . "\n";
}, 100);
