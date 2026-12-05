<?php
/** Native owner of the existing destination hierarchy expansion asset. */
defined('ABSPATH') || exit;

function mad4b_destination_continent_expansion_enqueue(): void {
    if (is_admin() || !is_post_type_archive('tours-and-activities')
        || !taxonomy_exists('destinations') || !function_exists('jet_smart_filters')) return;

    $ids = get_terms([
        'taxonomy' => 'destinations',
        'parent' => 0,
        'hide_empty' => false,
        'fields' => 'ids',
        'meta_query' => [['key' => 'destination_type', 'value' => 'continent', 'compare' => '=']],
    ]);
    if (is_wp_error($ids) || !is_array($ids)) return;
    $ids = array_values(array_unique(array_filter(array_map('absint', $ids))));
    $relative = 'legacy-mu-tree/assets/mad4b-destination-first-root-expanded.js';
    $owner = dirname(__DIR__, 2) . '/mad4b-platform.php';
    $path = dirname($owner) . '/' . $relative;
    if (!is_readable($path)) return;
    $digest = hash_file('sha256', $path);
    $config = wp_json_encode(['continentIds' => $ids]);
    if (!$digest || !$config) return;

    // The historical MU loader used this handle at priority 98. Replace its
    // registration before printing, rather than running two competing scripts.
    $handle = 'mad4b-destination-first-root-expanded';
    if (wp_script_is($handle, 'done')) return;
    wp_dequeue_script($handle);
    wp_deregister_script($handle);
    $dependencies = wp_script_is('jet-smart-filters', 'registered') ? ['jet-smart-filters'] : [];
    wp_enqueue_script($handle, plugins_url($relative, $owner), $dependencies, $digest, true);
    wp_add_inline_script($handle, 'window.mad4bDestinationExpansion = ' . $config . ';', 'before');
}
add_action('wp_enqueue_scripts', 'mad4b_destination_continent_expansion_enqueue', 1000);
