<?php
/**
 * Plugin Name: MAD4B JetSmartFilters Destination Activation Sync V1
 * Description: Filters JetSmartFilters taxonomy options (including Hierarchical Select) for `destinations` against `destination-activation` settings (WPML-aware).
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('mad4b_jsf_dest_is_active_v1')) {
    function mad4b_jsf_dest_is_active_v1(int $term_id, array $active_continents, array $active_countries, array $active_governorates): bool {
        static $cache = [];
        if (isset($cache[$term_id])) {
            return $cache[$term_id];
        }
        // Resolve canonical EN term ID when WPML is active
        $canon_id = $term_id;
        if (has_filter('wpml_object_id')) {
            $default_lang = apply_filters('wpml_default_language', 'en');
            $mapped = apply_filters('wpml_object_id', $term_id, 'destinations', true, $default_lang);
            if ($mapped) {
                $canon_id = (int) $mapped;
            }
        }

        // Walk term + ancestors in canonical language
        $chain = [$canon_id];
        $ancestors = get_ancestors($canon_id, 'destinations', 'taxonomy');
        if (is_array($ancestors)) {
            foreach ($ancestors as $a) {
                $chain[] = (int) $a;
            }
        }

        $seen_country = false;
        $seen_gov = false;
        $allowed = true;

        foreach ($chain as $tid) {
            $dtype = (string) get_term_meta($tid, 'destination_type', true);
            if ($dtype === 'country') {
                $seen_country = true;
                if (!empty($active_countries) && !in_array($tid, $active_countries, true)) {
                    $allowed = false;
                    break;
                }
            } elseif ($dtype === 'state_governorate') {
                $seen_gov = true;
                if (!empty($active_governorates) && !in_array($tid, $active_governorates, true)) {
                    $allowed = false;
                    break;
                }
            } elseif ($dtype === 'continent') {
                if (!$seen_country && !empty($active_continents) && !in_array($tid, $active_continents, true)) {
                    $allowed = false;
                    break;
                }
            }
        }

        $cache[$term_id] = $allowed;
        return $allowed;
    }

    add_filter('jet-smart-filters/data/terms-for-options', static function ($options, $tax = '', $child_of_current = false) {
        if ($tax !== 'destinations' || !is_array($options) || empty($options)) {
            return $options;
        }
        if (is_admin() && !wp_doing_ajax()) {
            return $options;
        }
        $da = get_option('destination-activation', []);
        if (!is_array($da)) {
            return $options;
        }
        $active_continents   = array_values(array_filter(array_map('intval', (array) ($da['active_continents'] ?? []))));
        $active_countries    = array_values(array_filter(array_map('intval', (array) ($da['active_countries'] ?? []))));
        $active_governorates = array_values(array_filter(array_map('intval', (array) ($da['active_governorates'] ?? []))));
        if (empty($active_countries) && empty($active_governorates) && empty($active_continents)) {
            return $options;
        }

        $filtered = [];
        foreach ($options as $opt) {
            if (!is_array($opt) || !isset($opt['value'])) {
                $filtered[] = $opt;
                continue;
            }
            $tid = (int) $opt['value'];
            if ($tid <= 0 || mad4b_jsf_dest_is_active_v1($tid, $active_continents, $active_countries, $active_governorates)) {
                $filtered[] = $opt;
            }
        }
        return $filtered;
    }, 900, 3);
}
