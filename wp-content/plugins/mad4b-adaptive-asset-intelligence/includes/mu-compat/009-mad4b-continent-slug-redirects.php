<?php
/**
 * Plugin Name: MAD4B Continent Slug 301 Redirects
 * Description: Permanent 301 redirects from typo continent slugs (africa-containent, africa-containent-ar, asia-containent) to corrected spellings across all subpaths and WPML languages.
 * Version: 1.0.0
 */
defined('ABSPATH') || exit;

add_action('template_redirect', static function (): void {
    if (is_admin() || wp_doing_ajax() || wp_doing_cron()) return;
    $uri = isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '';
    if ($uri === '' || stripos($uri, 'containent') === false) return;

    $parts = explode('?', $uri, 2);
    $path = $parts[0];
    $qs   = isset($parts[1]) && $parts[1] !== '' ? ('?' . $parts[1]) : '';

    // Order matters: match -ar suffix before base slug.
    $map = [
        'africa-containent-ar' => 'africa-continent-ar',
        'africa-containent'    => 'africa-continent',
        'asia-containent'      => 'asia-continent',
    ];
    $new_path = str_replace(array_keys($map), array_values($map), $path);
    if ($new_path === $path) return;

    $target = home_url($new_path . $qs);
    wp_safe_redirect($target, 301, 'MAD4B-Continent-Slug-Fix');
    exit;
}, 1);
