<?php
/**
 * MAD4B company-local homepage feature eligibility.
 * Explicitly opt-in via mad4b_homepage_featured_terms_args(); no global query mutation.
 */
if (!function_exists('mad4b_homepage_featured_terms_args')) {
    function mad4b_homepage_featured_terms_args(array $args, array $types = array()) {
        $args['taxonomy'] = array('destinations');
        $meta = isset($args['meta_query']) && is_array($args['meta_query']) ? $args['meta_query'] : array();
        if (strtoupper((string)($meta['relation']??''))==='OR') $meta=[$meta];
        $meta['relation'] = 'AND';
        if ($types) $meta[] = array('key' => 'destination_type', 'value' => array_values($types), 'compare' => 'IN');
        $meta[] = array('key' => 'destination_public_status', 'value' => '1', 'compare' => '=');
        $meta[] = array('key' => 'is_featured', 'value' => array('true', '1'), 'compare' => 'IN');
        $args['meta_query'] = $meta;
        return $args;
    }
}
if (!function_exists('mad4b_homepage_destination_active')) {
    function mad4b_homepage_destination_active($term) {
        if (!$term instanceof WP_Term || $term->taxonomy !== 'destinations') return false;
        $values = get_term_meta($term->term_id, 'destination_public_status', false);
        // Explicit local state is authoritative, including disabled or empty values.
        if ($values) return $values === array('1');
        $default = apply_filters('wpml_default_language', null);
        if (!is_string($default) || $default === '') return false;
        global $wpdb;
        $table = $wpdb->prefix . 'icl_translations';
        $row = $wpdb->get_results($wpdb->prepare("SELECT trid,language_code FROM `{$table}` WHERE element_type='tax_destinations' AND element_id=%d", $term->term_taxonomy_id), ARRAY_A);
        if (count($row) !== 1 || $row[0]['language_code'] === $default) return false;
        $peers = $wpdb->get_results($wpdb->prepare("SELECT tt.term_id,tt.parent FROM `{$table}` w JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id=w.element_id AND tt.taxonomy='destinations' WHERE w.element_type='tax_destinations' AND w.trid=%d AND w.language_code=%s", $row[0]['trid'], $default), ARRAY_A);
        if (count($peers) !== 1) return false;
        $anchor = WP_Term::get_instance((int) $peers[0]['term_id'], 'destinations');
        if (!$anchor instanceof WP_Term || $anchor->term_id === $term->term_id) return false;
        $role = get_term_meta($term->term_id, 'destination_type', false);
        if (count($role) !== 1 || $role !== get_term_meta($anchor->term_id, 'destination_type', false)) return false;
        // An inherited state requires equivalent parent identity, not just a label.
        if ((int)$term->parent !== 0 || (int)$anchor->parent !== 0) {
            if (!(int)$term->parent || !(int)$anchor->parent) return false;
            $a=WP_Term::get_instance((int)$term->parent,'destinations');
            $b=WP_Term::get_instance((int)$anchor->parent,'destinations');
            if (!$a instanceof WP_Term || !$b instanceof WP_Term) return false;
            $g=$wpdb->get_results($wpdb->prepare("SELECT element_id,trid,language_code FROM `{$table}` WHERE element_type='tax_destinations' AND element_id IN (%d,%d)",$a->term_taxonomy_id,$b->term_taxonomy_id),ARRAY_A);
            $by=array_column($g,null,'element_id');
            $x=$by[$a->term_taxonomy_id]??null;$y=$by[$b->term_taxonomy_id]??null;
            if (!$x || !$y || $x['trid']!==$y['trid'] || $x['language_code']!==$row[0]['language_code'] || $y['language_code']!==$default) return false;
        }
        return get_term_meta($anchor->term_id, 'destination_public_status', false) === array('1');
    }
}
if (!function_exists('mad4b_homepage_destination_is_eligible')) {
    function mad4b_homepage_destination_is_eligible($term_id, $require_featured = true) {
        $term = WP_Term::get_instance((int) $term_id, 'destinations');
        if (!$term instanceof WP_Term || is_wp_error($term)) return false;
        if (!mad4b_homepage_destination_active($term)) return false;
        if ($require_featured && !in_array((string) get_term_meta($term->term_id, 'is_featured', true), array('true', '1'), true)) return false;
        // Accept the canonical continent -> country -> descendants hierarchy,
        // and the legacy country-root hierarchy without relaxing activation.
        $seen = array();
        $current = $term;
        $country_found = false;
        while ($current instanceof WP_Term && !is_wp_error($current)) {
            $id = (int) $current->term_id;
            if (isset($seen[$id])) return false;
            $seen[$id] = true;
            if (!mad4b_homepage_destination_active($current)) return false;
            $role = (string) get_term_meta($id, 'destination_type', true);
            if ($country_found && $role !== 'continent') return false;
            if (!$country_found && $role === 'continent') return false;
            if ($role === 'country') $country_found = true;
            if ((int) $current->parent === 0) return $country_found && in_array($role, array('country', 'continent'), true);
            $current = WP_Term::get_instance((int) $current->parent, 'destinations');
        }
        return false;
    }
}
