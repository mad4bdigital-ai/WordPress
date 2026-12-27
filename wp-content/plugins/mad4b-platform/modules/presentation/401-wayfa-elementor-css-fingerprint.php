<?php
/**
 * Plugin Name: Wayfa — Elementor Custom CSS Versioning
 * Version: 1.1.0
 * Description: Automatically bust the browser cache of in-place generated
 * custom CSS and active Kit CSS when Elementor rebuilds them. No QUIC.cloud or Nginx dependency.
 */
defined('ABSPATH') || exit;
add_filter('style_loader_src', static function($src) {
    if (!is_string($src) || !class_exists('MAD4B_Site_Runtime_Context')||!MAD4B_Site_Runtime_Context::matches_option_host('mad4b_elementor_css_fp_hosts',false))return $src;
    $path=wp_parse_url($src,PHP_URL_PATH);
    if (!is_string($path) || !preg_match('~^/wp-content/uploads/elementor/css/((?:custom-[a-zA-Z0-9_.-]+|post-60050)\.css)$~D',$path,$m))return $src;
    $real=realpath(WP_CONTENT_DIR.'/uploads/elementor/css/'.$m[1]);
    $base=realpath(WP_CONTENT_DIR.'/uploads/elementor/css');
    if (!$real || !$base || !str_starts_with($real,$base.'/') || !is_file($real))return $src;
    $mtime=filemtime($real);
    if (!$mtime)return $src;
    return add_query_arg('ver',(string)$mtime,$src);
}, 1001);
