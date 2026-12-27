<?php
/**
 * Plugin Name: MAD4B Home Destinations Active Tours Filter
 * Description: Filters JetEngine home destination carousels (MAD4B Home Authorized States and Cities / Zones Static) to keep only terms linked to at least 1 published tours-and-activities post, preventing properties-only terms (0 tours) from appearing without a tour count badge.
 * Version: 1.0.0
 */
if (!defined('ABSPATH')) exit;

add_filter('jet-engine/query-builder/query/items', function ($items, $query) {
    if (is_admin() || empty($items) || !is_array($items) || !is_object($query)) {
        return $items;
    }
    $label = '';
    if (!empty($query->name)) {
        $label = (string)$query->name;
    } elseif (!empty($query->query_settings['labels']['name'])) {
        $label = (string)$query->query_settings['labels']['name'];
    }
    $target_names = [
        'MAD4B Home Authorized States and Cities',
        'MAD4B Home Zones Static',
    ];
    if (!in_array($label, $target_names, true)) {
        return $items;
    }
    $term_ids = [];
    foreach ($items as $it) {
        if ($it instanceof \WP_Term && $it->taxonomy === 'destinations') {
            $term_ids[] = (int)$it->term_id;
        }
    }
    if (empty($term_ids)) {
        return $items;
    }
    global $wpdb;
    $placeholders = implode(',', array_fill(0, count($term_ids), '%d'));
    $sql = $wpdb->prepare(
        "SELECT DISTINCT tt.term_id
         FROM {$wpdb->term_taxonomy} tt
         INNER JOIN {$wpdb->term_relationships} tr ON tt.term_taxonomy_id = tr.term_taxonomy_id
         INNER JOIN {$wpdb->posts} p ON p.ID = tr.object_id
         WHERE tt.taxonomy = 'destinations'
           AND tt.term_id IN ($placeholders)
           AND p.post_type = 'tours-and-activities'
           AND p.post_status = 'publish'",
        ...$term_ids
    );
    $active = array_map('intval', $wpdb->get_col($sql));
    if (empty($active)) {
        return $items; // Safety fallback: never blank the section completely
    }
    $active_set = array_flip($active);
    return array_values(array_filter($items, function ($it) use ($active_set) {
        return !($it instanceof \WP_Term && $it->taxonomy === 'destinations') || isset($active_set[(int)$it->term_id]);
    }));
}, 20, 2);
