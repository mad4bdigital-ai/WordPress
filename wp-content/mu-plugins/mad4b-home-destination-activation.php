<?php
/** Scoped hierarchy activation for MAD4B homepage states/cities. */
add_filter('get_terms', function($terms, $taxonomies, $args, $term_query) {
    if (!is_array($terms) || !in_array('destinations', (array)$taxonomies, true)) return $terms;
    $mq = $args['meta_query'] ?? [];
    $type = false; $published = false;
    foreach ((array)$mq as $clause) {
        if (!is_array($clause)) continue;
        if (($clause['key'] ?? '') === 'destination_type' && ($clause['compare'] ?? '') === 'IN' && ($clause['value'] ?? null) === ['state_governorate','city']) $type = true;
        if (($clause['key'] ?? '') === 'destination_public_status' && (string)($clause['value'] ?? '') === '1') $published = true;
    }
    if (!$type || !$published) return $terms;
    return array_values(array_filter($terms, function($term) {
        if (!($term instanceof WP_Term)) return true;
        $ancestors = get_ancestors($term->term_id, 'destinations', 'taxonomy');
        if (!$ancestors) return false;
        foreach ($ancestors as $id) {
            if ((string)get_term_meta($id, 'destination_public_status', true) !== '1') return false;
        }
        $root = get_term(end($ancestors), 'destinations');
        return $root instanceof WP_Term && $root->parent === 0 && get_term_meta($root->term_id, 'destination_type', true) === 'country';
    }));
}, 20, 4);

