<?php
/**
 * Plugin Name: Wayfa Home Destinations Query Context
 * Description: Restore homepage term context for JetEngine Query Builder #288 without changing shared source data.
 * Version: 1.1.0
 */
if (!defined('ABSPATH') || (!class_exists('MAD4B_Site_Runtime_Context') || !MAD4B_Site_Runtime_Context::matches_option_host('mad4b_home_destinations_fallback_hosts', false))) return;

// Query #288 uses %queried_term_parent_id%, which has no term context on the home page.
// Hook the actual Query Builder result filter, not the obsolete listing-grid query hook.
add_filter('jet-engine/query-builder/query/items', static function ($items, $query) {
    if (!is_object($query) || (int)($query->id ?? 0) !== 288
        || ($query->query_type ?? '') !== 'terms') return $items;
    if (is_array($items) && count($items)) return $items;

    $lang = (string)apply_filters('wpml_current_language', 'en');
    if (!in_array($lang, ['en', 'es'], true)) return $items;
    $front = (int)get_option('page_on_front');
    $translated = (int)apply_filters('wpml_object_id', $front, 'page', false, $lang);
    if (!is_front_page() && !is_page($front) && !($translated > 0 && is_page($translated))) return $items;
    if (!function_exists('service_channel_allowed') || !service_channel_allowed('tours', 'destination_discovery')) return $items;

    $root = (int)apply_filters('wpml_object_id', 665, 'destinations', false, $lang);
    if (!$root) return $items;

    $terms = get_terms([
        'taxonomy' => 'destinations',
        'parent' => $root,
        'hide_empty' => true,
        'orderby' => 'name',
        'order' => 'ASC',
        'number' => 12,
        'lang' => $lang,
        'meta_query' => [
            'relation' => 'AND',
            ['key' => 'destination_type', 'value' => 'state_governorate', 'compare' => '='],
            ['key' => 'destination_public_status', 'value' => '1', 'compare' => '='],
        ],
    ]);
    if (is_wp_error($terms) || !is_array($terms)) return $items;
    return array_values(array_filter($terms, static function ($term) {
        return $term instanceof WP_Term && !is_wp_error(get_term_link($term));
    }));
}, 40, 2);
