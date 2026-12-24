<?php
/**
 * Contain JetEngine Swiper slider within its sidebar container on archive pages.
 * Fixes horizontal overflow caused by overflow:visible on .jet-listing-grid__slider.swiper.
 */
if (!defined('ABSPATH')) {
    return;
}
add_action('wp_head', static function (): void {
    if (is_admin()) {
        return;
    }
    echo '<style id="are-sidebar-slider-overflow-guard" data-no-optimize="1">'
        . '.elementor-element-29f3807b,'
        . '.elementor-element-29f3807b .elementor-widget-container,'
        . '.elementor-element-29f3807b .jet-listing-grid__slider,'
        . '.elementor-element-29f3807b .jet-listing-grid__slider.swiper{'
        . 'overflow:hidden!important;max-width:100%!important;'
        . '}'
        . '.elementor-element-29f3807b .jet-listing-grid__slider:not(.swiper-initialized)>.swiper-wrapper>.swiper-slide{'
        . 'flex:0 0 100%!important;width:100%!important;min-width:0!important;'
        . '}'
        . '</style>' . "\n";
}, 99);
