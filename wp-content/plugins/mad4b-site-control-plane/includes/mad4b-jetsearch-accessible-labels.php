<?php
/**
 * Module Name: MAD4B JetSearch Accessible Labels
 * Description: Add effective labels at render time, without JavaScript, extra CSS, or DOM traversal.
 * Version: 0.1.0
 */
defined('ABSPATH') || exit;

add_filter('wp_dropdown_cats', static function ($html, $args) {
    if (!is_string($html) || !is_array($args)
        || ($args['name'] ?? '') !== 'jet_ajax_search_categories') {
        return $html;
    }
    $id = (string) ($args['id'] ?? '');
    if (strpos($id, 'jet_ajax_search_categories_') !== 0
        || strpos($html, '<select ') === false
        || stripos($html, 'aria-label=') !== false
        || stripos($html, 'aria-labelledby=') !== false) {
        return $html;
    }
    $label = trim(wp_strip_all_tags((string) ($args['show_option_all'] ?? '')));
    if ($label === '') {
        $label = __('Tour Type', 'jet-search');
    }
    // One string substitution at the native WordPress dropdown render boundary.
    return preg_replace('/<select\b/', '<select aria-label="' . esc_attr($label) . '"', $html, 1);
}, 10, 2);

