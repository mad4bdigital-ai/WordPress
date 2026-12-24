<?php
/**
 * Global JetEngine Swiper slider overflow guard across all Elementor templates.
 * Fixes horizontal overflow where .jet-listing-grid__slider.swiper computes to
 * overflow:visible (observed across 130 published templates on allroyalegypt.com).
 */
if (!defined('ABSPATH')) {
    return;
}
add_action('wp_head', static function (): void {
    if (is_admin()) {
        return;
    }
    echo '<style id="are-sidebar-slider-overflow-guard" data-no-optimize="1">'
        . '.elementor-widget-jet-listing-grid .jet-listing-grid__slider,'
        . '.elementor-widget-jet-listing-grid .jet-listing-grid__slider.swiper{'
        . 'overflow:hidden!important;max-width:100%!important;'
        . '}'
        . '.elementor-widget-jet-listing-grid .jet-listing-grid__slider:not(.swiper-initialized)>.swiper-wrapper>.swiper-slide{'
        . 'flex:0 0 100%!important;max-width:100%!important;min-width:0!important;'
        . '}'
        . '.elementor-element-29f3807b,'
        . '.elementor-element-29f3807b .elementor-widget-container{'
        . 'overflow:hidden!important;max-width:100%!important;'
        . '}'
        . '</style>' . "\n";
}, 99);
