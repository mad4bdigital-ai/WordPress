<?php
/**
 * Shared site-neutral Tour Rates listing wrapper class compatibility bridge.
 *
 * Ensures JetEngine Elementor listing templates targeting the `tour-rates`
 * post type carry the canonical shared tour-rate listing wrapper class on any
 * tenant site so scoped native tour-rate presentation CSS/JS rules apply
 * regardless of each site's local template post ID.
 */
defined('ABSPATH') || exit;

if (!class_exists('MAD4B_Shared_Tour_Rate_Template_Class_Compat_V1', false)) {
    final class MAD4B_Shared_Tour_Rate_Template_Class_Compat_V1 {
        public const CANONICAL_DOCUMENT_ID = 46193;
        public const SEMANTIC_CLASS = 'mad4b-tour-rate-listing-card';

        public static function is_tour_rate_listing_document(int $post_id): bool {
            if ($post_id <= 0) {
                return false;
            }
            if (!function_exists('get_post_type') || get_post_type($post_id) !== 'jet-engine') {
                return false;
            }
            if (!function_exists('get_post_meta')) {
                return false;
            }
            $listing_data = get_post_meta($post_id, '_listing_data', true);
            if (!is_array($listing_data)) {
                return false;
            }
            $source = isset($listing_data['source']) ? (string) $listing_data['source'] : '';
            $post_type = isset($listing_data['post_type']) ? (string) $listing_data['post_type'] : '';
            if ($source !== 'posts' || $post_type !== 'tour-rates') {
                return false;
            }
            $listing_type = (string) get_post_meta($post_id, '_listing_type', true);
            return $listing_type === '' || $listing_type === 'elementor';
        }

        public static function canonical_wrapper_class(int $id, $document): string {
            $default = 'elementor-' . self::CANONICAL_DOCUMENT_ID;
            if (function_exists('apply_filters')) {
                $default = trim((string) apply_filters('mad4b_tour_rate_canonical_wrapper_class', $default, $id, $document));
            }
            return $default;
        }

        public static function filter_wrapper_attributes($attributes, $document) {
            if (!is_array($attributes) || !is_object($document) || !method_exists($document, 'get_main_id')) {
                return $attributes;
            }
            $id = (int) $document->get_main_id();
            $matched = self::is_tour_rate_listing_document($id);
            if (function_exists('apply_filters')) {
                $matched = (bool) apply_filters('mad4b_tour_rate_template_class_compat_match', $matched, $id, $document);
            }
            if (!$matched) {
                return $attributes;
            }
            $existing = isset($attributes['class']) ? (string) $attributes['class'] : '';
            $tokens = preg_split('/\s+/', trim($existing)) ?: [];
            $to_add = [self::SEMANTIC_CLASS, self::canonical_wrapper_class($id, $document)];
            foreach ($to_add as $cls) {
                if ($cls !== '' && !in_array($cls, $tokens, true)) {
                    $tokens[] = $cls;
                }
            }
            $attributes['class'] = trim(implode(' ', array_filter($tokens, static fn($t) => $t !== '')));
            return $attributes;
        }

        public static function boot(): void {
            if (function_exists('add_filter')) {
                add_filter('elementor/document/wrapper_attributes', [self::class, 'filter_wrapper_attributes'], 20, 2);
            }
        }
    }

    MAD4B_Shared_Tour_Rate_Template_Class_Compat_V1::boot();
}
