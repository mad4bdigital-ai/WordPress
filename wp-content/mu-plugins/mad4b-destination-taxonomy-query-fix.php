<?php
/** Avoid expensive taxonomy-slug expansion on destination archives. */
defined('ABSPATH') || exit;
if (!function_exists('mad4b_destination_taxonomy_query_fix')) {
    function mad4b_destination_taxonomy_query_fix($vars) {
        if (!is_array($vars) || !isset($vars['destination']) || !is_string($vars['destination']) || $vars['destination'] === '') return $vars;
        if (isset($vars['tax_query']) || isset($vars['error']) || !function_exists('get_term_by') || !taxonomy_exists('destinations')) return $vars;
        $path = trim($vars['destination'], '/');
        if ($path === '' || str_contains($path, '..')) return $vars;
        $slug = basename($path);
        $term = get_term_by('slug', $slug, 'destinations');
        if (!$term || is_wp_error($term)) return $vars;
        // A shared slug may belong to multiple WPML translations. Never
        // select an arbitrary term when the earlier locale resolver did not.
        global $wpdb;
        $slug_count = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->terms} t JOIN {$wpdb->term_taxonomy} tt ON tt.term_id=t.term_id WHERE t.slug=%s AND tt.taxonomy=%s",
            $slug, 'destinations'
        ));
        if ($slug_count > 1) return $vars;
        // Preserve hierarchical destination URLs; do not map a mismatched parent path.
        if (str_contains($path, '/') && function_exists('get_term_parents_list')) {
            $ancestors = get_ancestors((int)$term->term_id, 'destinations', 'taxonomy');
            $expected = [];
            foreach (array_reverse($ancestors) as $ancestor_id) {
                $ancestor = get_term($ancestor_id, 'destinations');
                if (!$ancestor || is_wp_error($ancestor)) return $vars;
                $expected[] = $ancestor->slug;
            }
            $expected[] = $term->slug;
            $canonical_path = implode('/', $expected);
            // Accept only a valid trailing ancestor chain; preserve unrelated-path rejection.
            if ($canonical_path !== $path && !str_ends_with($canonical_path, '/' . $path)) {
                unset($vars['destination']);
                $vars['error'] = '404';
                return $vars;
            }
        }
        unset($vars['destination']);
        $vars['tax_query'][] = [
            'taxonomy' => 'destinations', 'field' => 'term_id',
            'terms' => [(int)$term->term_id], 'include_children' => true,
        ];
        return $vars;
    }
}
if (!has_filter('request', 'mad4b_destination_taxonomy_query_fix')) {
    add_filter('request', 'mad4b_destination_taxonomy_query_fix', PHP_INT_MAX);
}
