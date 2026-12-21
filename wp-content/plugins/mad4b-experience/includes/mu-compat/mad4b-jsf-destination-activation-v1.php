<?php
/**
 * Plugin Name: MAD4B JetSmartFilters Destination Activation Sync V1
 * Description: Filters JetSmartFilters taxonomy options (including Hierarchical Select) for `destinations`, public `tours-and-activities` archive/listing queries, and single-country home Featured Destinations sections against `destination-activation` settings (WPML-aware).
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

    /**
     * Returns true when `destination-activation` is configured with exactly ONE
     * active country-type destination (single-country site mode).
     */
    function mad4b_dest_activation_is_single_country_mode_v1(): bool {
        $da = get_option('destination-activation', []);
        if (!is_array($da)) {
            return false;
        }
        $active_countries = array_values(array_unique(array_filter(array_map('intval', (array) ($da['active_countries'] ?? [])))));
        return count($active_countries) === 1;
    }

    /**
     * Returns numeric JetEngine Query Builder IDs whose semantic `query_id` is
     * `mad4b_home_active_countries` (home Featured Destinations countries grid).
     */
    function mad4b_dest_activation_home_countries_query_ids_v1(): array {
        static $memo = null;
        if ($memo !== null) {
            return $memo;
        }
        $ids = [];
        if (class_exists('\Jet_Engine\Query_Builder\Manager')) {
            $manager = \Jet_Engine\Query_Builder\Manager::instance();
            if ($manager && method_exists($manager, 'get_queries')) {
                foreach ((array) $manager->get_queries() as $q) {
                    if (!is_object($q)) {
                        continue;
                    }
                    if (($q->query_type ?? '') === 'terms' && ($q->query_id ?? '') === 'mad4b_home_active_countries') {
                        $qid = (int) ($q->id ?? 0);
                        if ($qid > 0) {
                            $ids[] = $qid;
                        }
                    }
                }
            }
        }
        return $memo = array_values(array_unique($ids));
    }

    /**
     * Checks whether an Elementor node tree contains a JetEngine Listing Grid
     * bound to one of the `mad4b_home_active_countries` query IDs.
     */
    function mad4b_dest_activation_node_has_home_countries_grid_v1(array $node, array $query_ids): bool {
        if (empty($query_ids)) {
            return false;
        }
        $settings = is_array($node['settings'] ?? null) ? $node['settings'] : [];
        if (($node['widgetType'] ?? '') === 'jet-listing-grid') {
            $qid = (int) ($settings['custom_query_id'] ?? ($settings['query_id'] ?? 0));
            if ($qid > 0 && in_array($qid, $query_ids, true)) {
                return true;
            }
        }
        if (!empty($node['elements']) && is_array($node['elements'])) {
            foreach ($node['elements'] as $child) {
                if (is_array($child) && mad4b_dest_activation_node_has_home_countries_grid_v1($child, $query_ids)) {
                    return true;
                }
            }
        }
        return false;
    }

    /**
     * An isolated section owns a direct countries grid and only its presentation
     * widgets. A nested/mixed ancestor must be retained and traversed instead.
     */
    function mad4b_dest_activation_is_isolated_countries_section_v1(array $node, array $query_ids): bool {
        if (!in_array($node['elType'] ?? '', ['container', 'section', 'column'], true)) {
            return false;
        }
        $has_grid = false;
        foreach ((array) ($node['elements'] ?? []) as $child) {
            if (!is_array($child)) {
                return false;
            }
            $type = $child['widgetType'] ?? '';
            if ($type === 'jet-listing-grid'
                && mad4b_dest_activation_node_has_home_countries_grid_v1($child, $query_ids)) {
                $has_grid = true;
                continue;
            }
            if (!in_array($type, ['heading', 'spacer', 'divider'], true) || !empty($child['elements'])) {
                return false;
            }
        }
        return $has_grid;
    }

    /**
     * Checks whether an Elementor Library template post contains the
     * `mad4b_home_active_countries` grid (memoized per template ID).
     */
    function mad4b_dest_activation_template_is_home_countries_v1(int $template_id, array $query_ids): bool {
        static $tpl_cache = [];
        if ($template_id <= 0 || empty($query_ids)) {
            return false;
        }
        if (array_key_exists($template_id, $tpl_cache)) {
            return $tpl_cache[$template_id];
        }
        $raw = get_post_meta($template_id, '_elementor_data', true);
        if (!is_string($raw) || $raw === '') {
            return $tpl_cache[$template_id] = false;
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return $tpl_cache[$template_id] = false;
        }
        // A template may include multiple unrelated sections. Hide the embedding
        // widget only when the complete template is an isolated countries section.
        return $tpl_cache[$template_id] = count($decoded) === 1
            && is_array($decoded[0] ?? null)
            && mad4b_dest_activation_is_isolated_countries_section_v1($decoded[0], $query_ids);
    }

    /**
     * Compute tax_query exclusion clauses for public `tours-and-activities` queries
     * based on `destination-activation` (`active_countries`):
     * 1. Exclude any tour linked to an inactive country (across all WPML translations).
     * 2. When fewer than 2 countries are active, also exclude `combined-tours`
     *    in `tour-types` (across all WPML translations) to enforce single-country policy.
     */
    function mad4b_dest_activation_active_countries_v1(): array {
        $da = get_option('destination-activation', []);
        if (!is_array($da)) {
            return [];
        }
        return array_values(array_unique(array_filter(array_map('intval', (array) ($da['active_countries'] ?? [])))));
    }

    function mad4b_dest_activation_default_language_v1(): string {
        $default_lang = function_exists('has_filter') && has_filter('wpml_default_language')
            ? (string) apply_filters('wpml_default_language', 'en')
            : 'en';
        return $default_lang !== '' ? $default_lang : 'en';
    }

    function mad4b_dest_activation_tour_exclusion_clauses_v1(): array {
        static $memo = null;
        if ($memo !== null) {
            return $memo;
        }
        $active_countries = mad4b_dest_activation_active_countries_v1();
        if (empty($active_countries)) {
            return $memo = [];
        }

        global $wpdb;
        $default_lang = mad4b_dest_activation_default_language_v1();

        $clauses = [];

        // 1. Find all `destinations` country terms across all languages whose canonical term is NOT in active_countries.
        $country_rows = $wpdb->get_results(
            "SELECT tt.term_id, tt.term_taxonomy_id
             FROM {$wpdb->term_taxonomy} tt
             INNER JOIN {$wpdb->termmeta} tm ON tm.term_id = tt.term_id
             WHERE tt.taxonomy = 'destinations'
               AND tm.meta_key = 'destination_type'
               AND tm.meta_value = 'country'"
        );

        $inactive_country_ids = [];
        if (is_array($country_rows) && !empty($country_rows)) {
            $wpml_table = $wpdb->prefix . 'icl_translations';
            $has_wpml = ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpml_table)) === $wpml_table);
            $ttid_to_canon = [];

            if ($has_wpml) {
                $map_rows = $wpdb->get_results($wpdb->prepare(
                    "SELECT t_any.element_id AS ttid, tt_def.term_id AS canon_term_id
                     FROM {$wpml_table} t_any
                     INNER JOIN {$wpml_table} t_def
                        ON t_def.trid = t_any.trid
                       AND t_def.element_type = 'tax_destinations'
                       AND t_def.language_code = %s
                     INNER JOIN {$wpdb->term_taxonomy} tt_def
                        ON tt_def.term_taxonomy_id = t_def.element_id
                     WHERE t_any.element_type = 'tax_destinations'",
                    $default_lang
                ));
                if (is_array($map_rows)) {
                    foreach ($map_rows as $mr) {
                        $ttid_to_canon[(int) $mr->ttid] = (int) $mr->canon_term_id;
                    }
                }
            }

            foreach ($country_rows as $row) {
                $tid = (int) $row->term_id;
                $ttid = (int) $row->term_taxonomy_id;
                $canon = $ttid_to_canon[$ttid] ?? $tid;
                if (!in_array($canon, $active_countries, true)) {
                    $inactive_country_ids[] = $tid;
                }
            }
            $inactive_country_ids = array_values(array_unique($inactive_country_ids));
        }

        if (!empty($inactive_country_ids)) {
            $clauses[] = [
                'taxonomy'         => 'destinations',
                'field'            => 'term_id',
                'terms'            => $inactive_country_ids,
                'operator'         => 'NOT IN',
                'include_children' => true,
            ];
        }

        // 2. Single-country policy: when fewer than 2 countries are active, exclude `combined-tours` in `tour-types`.
        if (count($active_countries) < 2 && taxonomy_exists('tour-types')) {
            $combined_ids = [];
            $wpml_table = $wpdb->prefix . 'icl_translations';
            $has_wpml = ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpml_table)) === $wpml_table);

            $base_ttid = (int) $wpdb->get_var(
                "SELECT tt.term_taxonomy_id
                 FROM {$wpdb->terms} t
                 INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = t.term_id
                 WHERE tt.taxonomy = 'tour-types' AND t.slug = 'combined-tours'
                 LIMIT 1"
            );

            if ($base_ttid > 0) {
                if ($has_wpml) {
                    $trid = (int) $wpdb->get_var($wpdb->prepare(
                        "SELECT trid FROM {$wpml_table} WHERE element_type = 'tax_tour-types' AND element_id = %d LIMIT 1",
                        $base_ttid
                    ));
                    if ($trid > 0) {
                        $col = $wpdb->get_col($wpdb->prepare(
                            "SELECT tt.term_id
                             FROM {$wpml_table} tr
                             INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.element_id
                             WHERE tr.element_type = 'tax_tour-types' AND tr.trid = %d",
                            $trid
                        ));
                        if (is_array($col)) {
                            $combined_ids = array_map('intval', $col);
                        }
                    }
                }
                if (empty($combined_ids)) {
                    $base_tid = (int) $wpdb->get_var($wpdb->prepare(
                        "SELECT term_id FROM {$wpdb->term_taxonomy} WHERE term_taxonomy_id = %d LIMIT 1",
                        $base_ttid
                    ));
                    if ($base_tid > 0) {
                        $combined_ids = [$base_tid];
                    }
                }
            }

            $combined_ids = array_values(array_unique(array_filter($combined_ids)));
            if (!empty($combined_ids)) {
                $clauses[] = [
                    'taxonomy' => 'tour-types',
                    'field'    => 'term_id',
                    'terms'    => $combined_ids,
                    'operator' => 'NOT IN',
                ];
            }
        }

        return $memo = $clauses;
    }

    function mad4b_dest_activation_merge_tax_query_v1($existing, array $clauses): array {
        if (empty($clauses)) {
            return is_array($existing) ? $existing : [];
        }
        $tax_query = is_array($existing) ? $existing : [];
        if (empty($tax_query)) {
            return array_merge(['relation' => 'AND'], $clauses);
        }
        // Preserve existing relation by wrapping existing tax_query if its relation is OR.
        if (isset($tax_query['relation']) && strtoupper((string) $tax_query['relation']) === 'OR') {
            $tax_query = ['relation' => 'AND', $tax_query];
        } elseif (!isset($tax_query['relation'])) {
            $tax_query['relation'] = 'AND';
        }
        foreach ($clauses as $clause) {
            $tax_query[] = $clause;
        }
        return $tax_query;
    }

    // Filter JetSmartFilters taxonomy options for `destinations` and `tour-types`.
    add_filter('jet-smart-filters/data/terms-for-options', static function ($options, $tax = '', $child_of_current = false) {
        if (!is_array($options) || empty($options)) {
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

        if ($tax === 'tour-types' && !empty($active_countries) && count($active_countries) < 2) {
            $clauses = mad4b_dest_activation_tour_exclusion_clauses_v1();
            $blocked_tt = [];
            foreach ($clauses as $c) {
                if (($c['taxonomy'] ?? '') === 'tour-types' && !empty($c['terms'])) {
                    $blocked_tt = array_merge($blocked_tt, array_map('intval', (array) $c['terms']));
                }
            }
            if (!empty($blocked_tt)) {
                return array_values(array_filter($options, static function ($opt) use ($blocked_tt) {
                    if (!is_array($opt) || !isset($opt['value'])) {
                        return true;
                    }
                    return !in_array((int) $opt['value'], $blocked_tt, true);
                }));
            }
            return $options;
        }

        if ($tax !== 'destinations') {
            return $options;
        }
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

    // Enforce Destination Activation country & single-country combined-tour policy on public `tours-and-activities` WP_Query.
    if (function_exists('add_action')) {
    add_action('pre_get_posts', static function ($query): void {
        if (!$query instanceof WP_Query) {
            return;
        }
        if ((is_admin() && !wp_doing_ajax()) || $query->get('suppress_filters') || $query->get('_mad4b_da_enforced')) {
            return;
        }
        $post_type = $query->get('post_type');
        $targets_tours = false;
        if (is_string($post_type) && $post_type === 'tours-and-activities') {
            $targets_tours = true;
        } elseif (is_array($post_type) && in_array('tours-and-activities', $post_type, true)) {
            $targets_tours = true;
        } elseif (empty($post_type) && $query->is_post_type_archive('tours-and-activities')) {
            $targets_tours = true;
        }
        if (!$targets_tours) {
            return;
        }
        // Do not alter singular direct lookups by name/p/page_id.
        if ($query->is_singular() || $query->get('p') || $query->get('name')) {
            return;
        }
        $clauses = mad4b_dest_activation_tour_exclusion_clauses_v1();
        if (empty($clauses)) {
            return;
        }
        $query->set('tax_query', mad4b_dest_activation_merge_tax_query_v1($query->get('tax_query'), $clauses));
        $query->set('_mad4b_da_enforced', 1);
    }, 105);
    }

    // Also attach exclusion clauses to JetEngine Query Builder posts queries targeting `tours-and-activities`.
    add_filter('jet-engine/query-builder/types/posts-query/args', static function ($args, $query) {
        if (!is_array($args) || (is_admin() && !wp_doing_ajax()) || !empty($args['_mad4b_da_enforced'])) {
            return $args;
        }
        $pt = $args['post_type'] ?? [];
        $targets_tours = (is_string($pt) && $pt === 'tours-and-activities')
            || (is_array($pt) && in_array('tours-and-activities', $pt, true));
        if (!$targets_tours) {
            return $args;
        }
        $clauses = mad4b_dest_activation_tour_exclusion_clauses_v1();
        if (empty($clauses)) {
            return $args;
        }
        $args['tax_query'] = mad4b_dest_activation_merge_tax_query_v1($args['tax_query'] ?? [], $clauses);
        $args['_mad4b_da_enforced'] = 1;
        return $args;
    }, 2550, 2);

    // Hide the Home "Featured Destinations" Countries section/template when only 1 country is active.
    // Remains visible and editable inside Elementor editor / preview mode.
    add_filter('elementor/frontend/builder_content_data', static function ($nodes, $post_id) {
        if (!is_array($nodes) || empty($nodes)) {
            return $nodes;
        }
        if (is_admin() || (class_exists('\Elementor\Plugin') && \Elementor\Plugin::$instance && \Elementor\Plugin::$instance->preview && \Elementor\Plugin::$instance->preview->is_preview_mode())) {
            return $nodes;
        }
        if (!mad4b_dest_activation_is_single_country_mode_v1()) {
            return $nodes;
        }
        $query_ids = mad4b_dest_activation_home_countries_query_ids_v1();
        if (empty($query_ids)) {
            return $nodes;
        }

        $walk = static function (array $items) use (&$walk, $query_ids): array {
            $out = [];
            foreach ($items as $item) {
                if (!is_array($item)) {
                    $out[] = $item;
                    continue;
                }
                $el_type = (string) ($item['elType'] ?? '');
                $widget_type = (string) ($item['widgetType'] ?? '');
                $settings = is_array($item['settings'] ?? null) ? $item['settings'] : [];

                // Prune any Elementor Template widget embedding the Countries section template.
                if ($widget_type === 'template') {
                    $tpl_id = (int) ($settings['template_id'] ?? 0);
                    if ($tpl_id > 0 && mad4b_dest_activation_template_is_home_countries_v1($tpl_id, $query_ids)) {
                        continue;
                    }
                }

                // Prune only an isolated countries section, not an ancestor with siblings.
                if (mad4b_dest_activation_is_isolated_countries_section_v1($item, $query_ids)) {
                    continue;
                }
                // Mixed containers keep other widgets; remove only the matching countries grid.
                if ($widget_type === 'jet-listing-grid'
                    && mad4b_dest_activation_node_has_home_countries_grid_v1($item, $query_ids)) {
                    continue;
                }

                if (!empty($item['elements']) && is_array($item['elements'])) {
                    $item['elements'] = $walk($item['elements']);
                }
                $out[] = $item;
            }
            return $out;
        };

        return $walk($nodes);
    }, 106, 2);

    // Defense-in-depth: also empty `mad4b_home_active_countries` terms query in single-country public mode.
    if (function_exists('add_action')) {
    add_action('jet-engine/query-builder/query/after-query-setup', static function ($q): void {
        if (!is_object($q) || ($q->query_type ?? '') !== 'terms' || ($q->query_id ?? '') !== 'mad4b_home_active_countries') {
            return;
        }
        if (is_admin() || (class_exists('\Elementor\Plugin') && \Elementor\Plugin::$instance && \Elementor\Plugin::$instance->preview && \Elementor\Plugin::$instance->preview->is_preview_mode())) {
            return;
        }
        if (!mad4b_dest_activation_is_single_country_mode_v1()) {
            return;
        }
        if (is_array($q->final_query ?? null)) {
            $q->final_query['include'] = [0];
        }
    }, 1150);
    }
}
