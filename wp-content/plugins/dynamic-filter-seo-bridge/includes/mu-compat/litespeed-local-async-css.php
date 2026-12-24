<?php
/**
 * Plugin Name: LiteSpeed Local Async CSS (QUIC-free)
 * Description: Defers strictly allowlisted non-critical frontend stylesheets asynchronously using media="print" onload swap with <noscript> fallback. Never defers critical layout, slider (swiper/e-swiper), or theme stylesheets so CSS combiners cannot wrap them in @media print.
 * Version: 1.1.0
 */
defined('ABSPATH') || exit;

add_filter('style_loader_tag', static function (string $html, string $handle, string $href, string $media): string {
    if (is_admin() || is_user_logged_in() || is_customize_preview() || isset($_GET['elementor-preview'])) {
        return $html;
    }
    if (defined('REST_REQUEST') && REST_REQUEST) {
        return $html;
    }
    // Strictly allowlisted non-critical, below-the-fold / interaction-only stylesheets.
    // Never include 'swiper', 'e-swiper', 'jet-swiper', or 'elementor-frontend'.
    static $defer_handles = [
        'dashicons',
        'font-awesome-5-all',
        'font-awesome-4-shim',
        'e-animations',
        'photoswipe',
        'photoswipe-default-skin',
        'jet-popup-frontend',
        'jet-elements-skin',
        'fluent-form-styles',
        'fluentform-public-default',
    ];
    if (!in_array($handle, $defer_handles, true)) {
        return $html;
    }
    if (strpos($html, 'onload=') !== false || strpos($html, "media='print'") !== false || strpos($html, 'media="print"') !== false) {
        return $html;
    }
    $async_tag = preg_replace(
        '/media=([\"\'])[^\"\']*\1/i',
        'media="print" onload="this.media=\'all\'"',
        $html,
        1,
        $count
    );
    if (!$count) {
        $async_tag = str_replace('rel=', 'media="print" onload="this.media=\'all\'" rel=', $html);
    }
    if (!is_string($async_tag) || $async_tag === $html) {
        return $html;
    }
    return $async_tag . '<noscript>' . $html . '</noscript>';
}, 99, 4);
