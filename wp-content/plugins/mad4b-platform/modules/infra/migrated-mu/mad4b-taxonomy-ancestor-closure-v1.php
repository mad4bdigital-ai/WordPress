<?php
/**
 * Plugin Name: MAD4B Taxonomy Ancestor Closure (v1.1)
 * Description: Automatically assigns all hierarchical ancestor terms when a child term is assigned to supported post types (WPML-aware, excludes legacy *_jet taxonomies).
 * Version: 1.1.0
 */
defined('ABSPATH') || exit;

if (!class_exists('MAD4B_Taxonomy_Ancestor_Closure_V1', false)) {
    final class MAD4B_Taxonomy_Ancestor_Closure_V1 {
        private static array $busy = [];

        public static function boot(): void {
            add_action('set_object_terms', [__CLASS__, 'on_set_object_terms'], 90, 6);
        }

        public static function post_types(): array {
            $types = apply_filters('mad4b/taxonomy-ancestor-closure/post_types', [
                'tours-and-activities',
                'properties',
                'transportations',
                'stations',
                'attractions',
                'locations',
                'location',
                'post',
            ]);
            return is_array($types) ? array_values(array_filter(array_map('sanitize_key', $types))) : [];
        }

        public static function excluded_taxonomies(): array {
            $excluded = apply_filters('mad4b/taxonomy-ancestor-closure/excluded_taxonomies', [
                'location_jet',
                'durations_jet',
                'guide-languages_jet',
                'tour_categories_jet',
                'tour-styles_jet',
                'tour-types_jet',
                'translation_priority',
            ]);
            return is_array($excluded) ? array_values(array_filter(array_map('sanitize_key', $excluded))) : [];
        }

        public static function on_set_object_terms($object_id, $terms, $tt_ids, $taxonomy, $append, $old_tt_ids): void {
            $object_id = (int) $object_id;
            $taxonomy  = (string) $taxonomy;
            if ($object_id <= 0 || $taxonomy === '' || empty($tt_ids)) return;
            if (in_array($taxonomy, self::excluded_taxonomies(), true)) return;
            if (!taxonomy_exists($taxonomy) || !is_taxonomy_hierarchical($taxonomy)) return;
            $post_type = get_post_type($object_id);
            if (!$post_type || !in_array($post_type, self::post_types(), true)) return;

            $lock = $object_id . '|' . $taxonomy;
            if (!empty(self::$busy[$lock])) return;

            $current = wp_get_object_terms($object_id, $taxonomy, ['fields' => 'ids']);
            if (is_wp_error($current) || empty($current)) return;
            $current = array_values(array_unique(array_map('intval', $current)));
            $target  = $current;

            $post_lang = null;
            if (has_filter('wpml_post_language_details')) {
                $details = apply_filters('wpml_post_language_details', null, $object_id);
                if (is_array($details) && !empty($details['language_code'])) {
                    $post_lang = (string) $details['language_code'];
                }
            }

            foreach ($current as $term_id) {
                $ancestors = get_ancestors($term_id, $taxonomy, 'taxonomy');
                if (empty($ancestors) || !is_array($ancestors)) continue;
                foreach ($ancestors as $anc_id) {
                    $anc_id = (int) $anc_id;
                    if ($anc_id <= 0) continue;
                    if ($post_lang && has_filter('wpml_object_id')) {
                        $translated = (int) apply_filters('wpml_object_id', $anc_id, $taxonomy, false, $post_lang);
                        if ($translated > 0) $anc_id = $translated;
                    }
                    if (!in_array($anc_id, $target, true)) $target[] = $anc_id;
                }
            }

            if (count($target) === count($current)) return;

            self::$busy[$lock] = true;
            try {
                wp_set_object_terms($object_id, $target, $taxonomy, false);
            } finally {
                unset(self::$busy[$lock]);
            }
        }
    }
    MAD4B_Taxonomy_Ancestor_Closure_V1::boot();
}
