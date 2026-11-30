<?php
/**
 * MAD4B company-local homepage feature eligibility.
 * Explicitly opt-in via mad4b_homepage_featured_terms_args(); no global query mutation.
 */
if (!function_exists('mad4b_homepage_featured_terms_args')) {
    function mad4b_homepage_featured_terms_args(array $args, array $types = array()) {
        $args['taxonomy'] = array('destinations');
        $meta = isset($args['meta_query']) && is_array($args['meta_query']) ? $args['meta_query'] : array();
        $meta['relation'] = 'AND';
        if ($types) $meta[] = array('key' => 'destination_type', 'value' => array_values($types), 'compare' => 'IN');
        $meta[] = array('key' => 'destination_public_status', 'value' => '1', 'compare' => '=');
        $meta[] = array('key' => 'is_featured', 'value' => array('true', '1'), 'compare' => 'IN');
        $args['meta_query'] = $meta;
        return $args;
    }
}
if (!function_exists('mad4b_homepage_destination_is_eligible')) {
    function mad4b_homepage_destination_is_eligible($term_id, $require_featured = true) {
        $term = get_term((int) $term_id, 'destinations');
        if (!$term instanceof WP_Term || is_wp_error($term)) return false;
        if ((string) get_term_meta($term->term_id, 'destination_public_status', true) !== '1') return false;
        if ($require_featured && !in_array((string) get_term_meta($term->term_id, 'is_featured', true), array('true', '1'), true)) return false;
        $parents = get_ancestors($term->term_id, 'destinations', 'taxonomy');
        foreach ($parents as $parent_id) {
            if ((string) get_term_meta($parent_id, 'destination_public_status', true) !== '1') return false;
        }
        if ($parents) {
            $root = get_term(end($parents), 'destinations');
            return $root instanceof WP_Term && (int) $root->parent === 0 && (string) get_term_meta($root->term_id, 'destination_type', true) === 'country';
        }
        return (int) $term->parent === 0 && (string) get_term_meta($term->term_id, 'destination_type', true) === 'country';
    }
}
