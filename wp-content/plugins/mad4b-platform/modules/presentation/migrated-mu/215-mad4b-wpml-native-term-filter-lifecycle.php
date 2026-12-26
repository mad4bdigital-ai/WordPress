<?php
/**
 * Plugin Name: MAD4B Native WPML Term Filter Lifecycle
 * Description: Restore WPML's own term-query hooks after JetSmartFilters indexer temporarily unhooks them.
 * Version: 1.0.0
 */
defined('ABSPATH') || exit;

final class MAD4B_WPML_Native_Term_Filter_Lifecycle {
    public static function register(): void {
        // JetSmartFilters temporarily removes the original WPML term filters
        // to calculate its unfiltered index. Restore them immediately after
        // that operation without changing the indexer's own query arguments.
        add_filter('jet-smart-filters/indexer/tax-query-args', [self::class, 'restore_after_indexer'], 10000, 1);
        // The normal public JetEngine term query must also be covered when
        // an indexer removed hooks earlier in the same PHP request.
        add_action('pre_get_terms', [self::class, 'restore_for_public_term_query'], -1000, 1);
    }

    public static function restore_after_indexer($args) {
        self::restore_native_hooks();
        return $args;
    }

    public static function restore_for_public_term_query($query): void {
        if (!is_object($query) || !isset($query->query_vars) || !is_array($query->query_vars)) return;
        if (is_admin() && !wp_doing_ajax()) return;
        if (!empty($query->query_vars['suppress_filters']) || !empty($query->query_vars['_icl_show_all_langs'])) return;
        $taxonomies = (array) ($query->query_vars['taxonomy'] ?? []);
        if (!$taxonomies) return;
        $current = apply_filters('wpml_current_language', null);
        if (!is_string($current) || $current === '' || $current === 'all') return;
        $translated = false;
        foreach ($taxonomies as $tax) {
            if (is_string($tax) && apply_filters('wpml_is_translated_taxonomy', false, $tax)) {
                $translated = true;
                break;
            }
        }
        if ($translated) self::restore_native_hooks();
    }

    private static function restore_native_hooks(): void {
        if (!defined('ICL_SITEPRESS_VERSION')) return;
        $sitepress = $GLOBALS['sitepress'] ?? null;
        if (!is_object($sitepress)) return;
        foreach ([
            ['get_term', 'get_term_adjust_id', 1, 2],
            ['get_terms_args', 'get_terms_args_filter', 10, 2],
            ['terms_clauses', 'terms_clauses', 10, 3],
        ] as [$hook, $method, $priority, $args]) {
            $callback = [$sitepress, $method];
            if (is_callable($callback) && has_filter($hook, $callback) === false) {
                add_filter($hook, $callback, $priority, $args);
            }
        }
    }
}
MAD4B_WPML_Native_Term_Filter_Lifecycle::register();
