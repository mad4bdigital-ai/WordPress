<?php
/**
 * Native Platform presentation owner for localized destination archive routes.
 * Retains the public resolver function for compatibility with older callers.
 */
defined('ABSPATH') || exit;
if (!function_exists('mad4b_destination_taxonomy_query_fix')) {
    function mad4b_destination_taxonomy_query_fix($vars) {
        if (!is_array($vars) || !isset($vars['destination']) || !is_string($vars['destination']) || $vars['destination'] === '') return $vars;
        if (isset($vars['tax_query']) || isset($vars['error']) || !function_exists('get_term_by') || !taxonomy_exists('destinations')) return $vars;
        $path = trim($vars['destination'], '/');
        if ($path === '' || strpos($path, '..') !== false) return $vars;
        // WordPress may supply a decoded request path while term slugs are
        // percent-encoded. Normalize segments, not path boundaries.
        $normalize_path = static function (string $value): ?string {
            $parts = [];
            foreach (explode('/', trim($value, '/')) as $segment) {
                $decoded = rawurldecode($segment);
                if ($decoded === '' || $decoded === '.' || $decoded === '..' ||
                    str_contains($decoded, '/') || str_contains($decoded, chr(92)) ||
                    str_contains($decoded, chr(0))) return null;
                $parts[] = $decoded;
            }
            return implode('/', $parts);
        };
        $normalized_path = $normalize_path($path);
        if ($normalized_path === null) {
            unset($vars['destination']);
            $vars['error'] = '404';
            return $vars;
        }
        $matches_path = static function (string $canonical) use ($normalize_path, $normalized_path): bool {
            $candidate = $normalize_path($canonical);
            return $candidate !== null && ($candidate === $normalized_path ||
                str_ends_with($candidate, '/' . $normalized_path));
        };
        $slug = sanitize_title(basename($path));
        $term = get_term_by('slug', $slug, 'destinations');
        if (!$term || is_wp_error($term)) return $vars;
        // A shared slug may belong to multiple WPML translations. Never
        // select an arbitrary term when the earlier locale resolver did not.
        global $wpdb;
        $slug_count = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->terms} t JOIN {$wpdb->term_taxonomy} tt ON tt.term_id=t.term_id WHERE t.slug=%s AND tt.taxonomy=%s",
            $slug, 'destinations'
        ));
        if ($slug_count > 1) {
            $language = apply_filters('wpml_current_language', null);
            $ids = $wpdb->get_results($wpdb->prepare(
                "SELECT t.term_id, tt.term_taxonomy_id FROM {$wpdb->terms} t JOIN {$wpdb->term_taxonomy} tt ON tt.term_id=t.term_id WHERE t.slug=%s AND tt.taxonomy=%s",
                $slug, 'destinations'
            ), ARRAY_A);
            $matches = [];
            foreach ($ids as $identity) {
                $candidate_id = (int)$identity['term_id'];
                $candidate_tt = (int)$identity['term_taxonomy_id'];
                // Resolve language from the raw row before WPML localizes get_term().
                // Reject any alias of a different term or taxonomy identity.
                if ($language && has_filter('wpml_element_language_code')) {
                    $candidate_language = apply_filters('wpml_element_language_code', null, [
                        'element_id' => $candidate_tt,
                        'element_type' => 'tax_destinations',
                    ]);
                    if ($candidate_language !== $language) continue;
                }
                $candidate = get_term($candidate_id, 'destinations');
                if (!$candidate || is_wp_error($candidate)
                    || (int)$candidate->term_id !== $candidate_id
                    || (int)$candidate->term_taxonomy_id !== $candidate_tt) continue;
                $candidate_ancestors = array_reverse(get_ancestors($candidate->term_id, 'destinations', 'taxonomy'));
                $candidate_parts = [];
                foreach ($candidate_ancestors as $candidate_ancestor_id) {
                    $candidate_parent = get_term($candidate_ancestor_id, 'destinations');
                    if (!$candidate_parent || is_wp_error($candidate_parent)) continue 2;
                    $candidate_parts[] = $candidate_parent->slug;
                }
                $candidate_parts[] = $candidate->slug;
                $candidate_path = implode('/', $candidate_parts);
                if ($matches_path($candidate_path)) $matches[$candidate_tt] = $candidate;
            }
            if (count($matches) !== 1) {
                unset($vars['destination']);
                $vars['error'] = '404';
                return $vars;
            }
            $term = reset($matches);
        }
        // Preserve hierarchical destination URLs; do not map a mismatched parent path.
        if (strpos($path, '/') !== false && function_exists('get_term_parents_list')) {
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
            if (!$matches_path($canonical_path)) {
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
if (function_exists('has_filter') && function_exists('add_filter') && !has_filter('request', 'mad4b_destination_taxonomy_query_fix')) {
    add_filter('request', 'mad4b_destination_taxonomy_query_fix', PHP_INT_MAX);
}
