<?php
/**
 * Plugin Name: MAD4B Destination Demand Order — Shared Presentation Policy
 * Description: Service-Activation-aware, WPML-aware destination demand ranking and native JetEngine Dynamic Visibility condition for standalone service activation.
 * Version: 1.4.3
 */
defined('ABSPATH') || exit;

final class MAD4B_Destination_Demand_Rank_V1 {
    public const CONTRACT = 'mad4b.destination-demand-order.v1';
    private const MAX_TERMS = 200;
    private const MAX_VISIBLE_ITEMS = 4000;
    private const ALLOWED_TYPES = ['country', 'state_governorate', 'city', 'zone_area', 'place_attraction'];
    public const SERVICE_FAMILIES = [
        'tours' => 'tours-and-activities',
        'properties' => 'properties',
        'transportations' => 'transportations',
        'visas' => 'travel-visa',
    ];
    private static $count_memo = [];
    private static $visible_index_memo = [];

    public static function language(string $language = ''): string {
        $language = $language ?: (string)apply_filters('wpml_current_language', 'en');
        return preg_match('/^[a-z]{2}(?:-[A-Za-z]{2})?$/D', $language) ? $language : '';
    }

    public static function is_service_standalone_active(string $family): bool {
        $family = strtolower(trim($family));
        $cpt = self::SERVICE_FAMILIES[$family] ?? '';
        if ($cpt === '') return false;
        if (class_exists('MAD4B_Service_Public_Entry_Guard_V1', false)) {
            return MAD4B_Service_Public_Entry_Guard_V1::standaloneAllowed($cpt);
        }
        if (function_exists('service_channel_allowed')) {
            return (bool)service_channel_allowed($family, 'standalone');
        }
        $opt = function_exists('get_option') ? get_option('service-activation', []) : [];
        if (!is_array($opt)) return $family === 'tours';
        $active = (array)($opt['active_services'] ?? []);
        if (!in_array($family, $active, true)) return false;
        $mode_key = $family . '_channel_mode';
        if (isset($opt[$mode_key]) && (string)$opt[$mode_key] === 'tour_only') return false;
        return true;
    }

    public static function active_catalog_post_types(): array {
        $types = [];
        foreach (self::SERVICE_FAMILIES as $family => $pt) {
            if ((!function_exists('post_type_exists') || post_type_exists($pt)) && self::is_service_standalone_active($family)) {
                $types[] = $pt;
            }
        }
        return $types ?: ['tours-and-activities'];
    }

    public static function reset_memo(): void {
        self::$count_memo = [];
        self::$visible_index_memo = [];
    }

    private static function visible_term_index(string $language): ?array {
        global $wpdb;
        $active_pts = self::active_catalog_post_types();
        $cache_key = $language . '|' . implode(',', $active_pts);
        if (array_key_exists($cache_key, self::$visible_index_memo)) {
            return self::$visible_index_memo[$cache_key];
        }
        if (!($wpdb instanceof wpdb)) return null;
        $previous = (string)apply_filters('wpml_current_language', '');
        $switch = defined('ICL_SITEPRESS_VERSION') && $previous !== $language;
        if ($switch) do_action('wpml_switch_language', $language);
        try {
            $query = new WP_Query([
                'post_type' => $active_pts,
                'post_status' => 'publish',
                'posts_per_page' => self::MAX_VISIBLE_ITEMS + 1,
                'fields' => 'ids',
                'no_found_rows' => true,
                'suppress_filters' => false,
                'ignore_sticky_posts' => true,
                'update_post_meta_cache' => false,
                'update_post_term_cache' => false,
            ]);
            $posts = array_values(array_unique(array_filter(array_map('absint', (array)$query->posts))));
            if (count($posts) > self::MAX_VISIBLE_ITEMS) return null;
            if (!$posts) return self::$visible_index_memo[$cache_key] = [];
            $placeholders = implode(',', array_fill(0, count($posts), '%d'));
            $sql = "SELECT tr.object_id AS post_id, tt.term_id AS term_id
                FROM {$wpdb->term_relationships} tr
                INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
                WHERE tt.taxonomy = 'destinations' AND tr.object_id IN ($placeholders)";
            $rows = $wpdb->get_results($wpdb->prepare($sql, ...$posts), ARRAY_A);
            if (!is_array($rows) || $wpdb->last_error) return null;
            $index = [];
            foreach ($rows as $row) {
                $term = (int)($row['term_id'] ?? 0);
                $post = (int)($row['post_id'] ?? 0);
                if ($term > 0 && $post > 0) $index[$term][$post] = true;
            }
            return self::$visible_index_memo[$cache_key] = $index;
        } finally {
            if ($switch) do_action('wpml_switch_language', $previous ?: null);
        }
    }

    public static function counts(array $term_ids, string $language = ''): ?array {
        $language = self::language($language);
        if ($language === '') return null;
        $ids = array_values(array_unique(array_filter(array_map('absint', $term_ids))));
        if (!$ids || count($ids) > self::MAX_TERMS) return null;
        sort($ids, SORT_NUMERIC);
        $key = $language . '|' . implode(',', self::active_catalog_post_types()) . '|' . implode(',', $ids);
        if (array_key_exists($key, self::$count_memo)) return self::$count_memo[$key];
        $index = self::visible_term_index($language);
        if ($index === null) return null;
        $default = (string)apply_filters('wpml_default_language', 'en');
        $out = [];
        foreach ($ids as $term) {
            $original = defined('ICL_SITEPRESS_VERSION')
                ? (int)apply_filters('wpml_object_id', $term, 'destinations', false, $default)
                : $term;
            $visible = $index[$term] ?? [];
            if ($original > 0 && $original !== $term) $visible += ($index[$original] ?? []);
            $out[$term] = count($visible);
        }
        return self::$count_memo[$key] = $out;
    }

    public static function rank_terms(array $items, string $language = ''): array {
        if (count($items) < 2 || count($items) > self::MAX_TERMS) return $items;
        $ids = [];
        foreach ($items as $item) {
            if (!($item instanceof WP_Term) || $item->taxonomy !== 'destinations') return $items;
            $ids[] = (int)$item->term_id;
        }
        $counts = self::counts($ids, $language);
        if ($counts === null) return $items;
        $rows = [];
        foreach (array_values($items) as $i => $term) {
            $rows[] = ['term' => $term, 'index' => $i, 'n' => $counts[(int)$term->term_id] ?? 0];
        }
        usort($rows, static function ($a, $b) {
            return ($b['n'] <=> $a['n']) ?: ($a['index'] <=> $b['index']);
        });
        return array_map(static function ($r) { return $r['term']; }, $rows);
    }

    public static function rank_ids(array $ids, string $language = ''): array {
        $ids = array_values(array_unique(array_filter(array_map('absint', $ids))));
        if (count($ids) < 2 || count($ids) > self::MAX_TERMS) return $ids;
        $terms = [];
        foreach ($ids as $id) {
            $term = WP_Term::get_instance($id);
            if (!($term instanceof WP_Term) || $term->taxonomy !== 'destinations') return $ids;
            $terms[] = $term;
        }
        return array_map(static function ($t) { return (int)$t->term_id; }, self::rank_terms($terms, $language));
    }

    public static function query_qualifies($query): bool {
        if (!is_object($query) || (string)($query->query_type ?? '') !== 'terms') return false;
        $q = (array)($query->query ?? []);
        $tax = (array)($q['taxonomy'] ?? []);
        if (count($tax) !== 1 || (string)reset($tax) !== 'destinations') return false;
        $sort = strtolower((string)($q['orderby'] ?? ''));
        if ($sort !== '' && !in_array($sort, ['name', 'term_id', 'count'], true)) return false;
        if (!empty($q['object_ids'])) return false;
        $qname = strtolower((string)($query->name ?? ''));
        if ($qname !== '' && (strpos($qname, 'parent') !== false || strpos($qname, 'origin') !== false)) return false;

        $has_type_clause = false;
        foreach ((array)($q['meta_query'] ?? []) as $clause) {
            if (!is_array($clause) || (string)($clause['key'] ?? '') !== 'destination_type') continue;
            $has_type_clause = true;
            $cmp = strtoupper((string)($clause['compare'] ?? '='));
            $val = $clause['value'] ?? '';
            if ($cmp === '=') {
                if (!in_array((string)$val, self::ALLOWED_TYPES, true)) return false;
            } elseif ($cmp === 'IN') {
                $vals = is_array($val)
                    ? $val
                    : array_filter(array_map('trim', explode(',', (string)$val)), static function ($s) { return $s !== ''; });
                if (!$vals) return false;
                foreach ($vals as $v) {
                    if (!in_array(trim((string)$v), self::ALLOWED_TYPES, true)) return false;
                }
            } else {
                return false;
            }
        }
        return $has_type_clause ? true : empty($q['child_of']);
    }

    public static function sort_query_items($items, $query) {
        if (!is_array($items) || !self::query_qualifies($query)) return $items;
        $enabled = apply_filters('mad4b/destination_demand_rank/enable', true, (int)($query->id ?? 0), 'jet-query-builder');
        if (!$enabled) return $items;
        if (!empty($query->query['hide_empty'])) {
            $ids = [];
            foreach ($items as $item) {
                if ($item instanceof WP_Term && $item->taxonomy === 'destinations') {
                    $ids[] = (int)$item->term_id;
                }
            }
            $counts = $ids ? self::counts($ids) : null;
            if (is_array($counts)) {
                $items = array_values(array_filter($items, static function ($item) use ($counts) {
                    return !($item instanceof WP_Term) || $item->taxonomy !== 'destinations'
                        || (($counts[(int)$item->term_id] ?? 0) > 0);
                }));
            }
        }
        return count($items) >= 2 ? self::rank_terms($items) : $items;
    }

    public static function sort_nav_query_args($args, $grid, $settings) {
        if (!is_array($args) || !is_array($settings)) return $args;
        $css = (string)($settings['_css_classes'] ?? '');
        $tax = (array)($args['taxonomy'] ?? []);
        $is_nav = strpos($css, 'navigation-editor-grid') !== false;
        $is_dest_tax = count($tax) === 1 && (string)reset($tax) === 'destinations';
        if (!$is_nav && !$is_dest_tax) return $args;
        $ids = array_values(array_filter(array_map('absint', (array)($args['include'] ?? []))));
        if (count($ids) < 2 || count($ids) > self::MAX_TERMS) return $args;
        $language = function_exists('native_destination_language') ? native_destination_language() : self::language();
        $ordered = self::rank_ids($ids, $language);
        if (count($ordered) !== count($ids) || array_diff($ordered, $ids) || array_diff($ids, $ordered)) return $args;
        $args['include'] = $ordered;
        $args['orderby'] = 'include';
        $args['order'] = 'ASC';
        return $args;
    }

    public static function publication_changed($new_status, $old_status, $post): void {
        if (!($post instanceof WP_Post) || !in_array($post->post_type, array_values(self::SERVICE_FAMILIES), true)) return;
        if (($new_status === 'publish') === ($old_status === 'publish')) return;
        self::reset_memo();
        do_action('mad4b/public_html/safe_purge_all', 'destination_demand_rank_publication_changed');
    }

    public static function service_activation_changed(): void {
        self::reset_memo();
        do_action('mad4b/public_html/safe_purge_all', 'destination_demand_rank_service_activation_changed');
    }

    public static function sort_eligible_child_ids($ids, $parent_id, $language) {
        if (!is_array($ids)) return $ids;
        $enabled = apply_filters('mad4b/destination_demand_rank/enable', true, 0, 'native-nested-tabs');
        return $enabled ? self::rank_ids($ids, (string)$language) : $ids;
    }

    public static function render_multi_badge_css(): void {
        if (is_admin() || is_feed() || is_preview() || wp_doing_ajax()) return;
        echo '<style id="mad4b-destination-service-badges-v1" data-no-optimize="1">'
            . '.mad4b-role-scenic-counts-row{display:flex!important;flex-direction:row!important;flex-wrap:wrap!important;align-items:center!important;justify-content:center!important;gap:6px!important;width:auto!important;max-width:100%!important;padding:0!important;margin:0!important;z-index:2;}'
            . 'body.home .mad4b-role-top-cities-listing .mad4b-role-scenic-counts-row{justify-content:flex-start!important;gap:5px!important;}'
            . '.mad4b-role-scenic-counts-row .mad4b-role-scenic-count{width:max-content!important;max-width:100%!important;margin:0!important;flex:0 0 auto!important;}'
            . '.mad4b-role-scenic-counts-row .mad4b-role-scenic-count .jet-listing-dynamic-field__content{white-space:nowrap;}'
            . '.mad4b-nav-service-counts-row,.mad4b-search-service-counts-row{justify-content:flex-start!important;gap:4px!important;margin-top:4px!important;}'
            . '.mad4b-nav-service-counts-row .mad4b-role-scenic-count .jet-listing-dynamic-field__content,.mad4b-search-service-counts-row .mad4b-role-scenic-count .jet-listing-dynamic-field__content{display:inline-flex!important;padding:2px 7px!important;border-radius:999px!important;background:rgba(15,23,42,.08)!important;color:#0f172a!important;font-size:11px!important;font-weight:600!important;line-height:1.25!important;}'
            . '</style>';
    }

    public static function register_visibility_condition($manager): void {
        if (!class_exists('\\Jet_Engine\\Modules\\Dynamic_Visibility\\Conditions\\Base')) return;
        $condition = new class extends \Jet_Engine\Modules\Dynamic_Visibility\Conditions\Base {
            public function get_id() { return 'mad4b-service-standalone-active'; }
            public function get_name() { return 'MAD4B Service Standalone Active'; }
            public function get_group() { return 'general'; }
            public function is_for_fields() { return false; }
            public function need_value_detect() { return true; }
            public function check($args = []) {
                $type = !empty($args['type']) ? $args['type'] : 'show';
                $family = isset($args['value']) ? trim((string)$args['value']) : '';
                if ($family === '') return true;
                $active = MAD4B_Destination_Demand_Rank_V1::is_service_standalone_active($family);
                return ($type === 'hide') ? !$active : $active;
            }
        };
        $manager->register_condition($condition);
    }
}

add_action('jet-engine/modules/dynamic-visibility/conditions/register', [MAD4B_Destination_Demand_Rank_V1::class, 'register_visibility_condition'], 10, 1);
add_action('transition_post_status', [MAD4B_Destination_Demand_Rank_V1::class, 'publication_changed'], 25, 3);
add_action('update_option_service-activation', [MAD4B_Destination_Demand_Rank_V1::class, 'service_activation_changed'], 25, 0);
add_action('wp_head', [MAD4B_Destination_Demand_Rank_V1::class, 'render_multi_badge_css'], 115);
add_filter('jet-engine/query-builder/query/items', [MAD4B_Destination_Demand_Rank_V1::class, 'sort_query_items'], 2700, 2);
add_filter('jet-engine/listing/grid/terms-query-args', [MAD4B_Destination_Demand_Rank_V1::class, 'sort_nav_query_args'], 90, 3);
add_filter('mad4b/destination_demand_rank/eligible_child_ids', [MAD4B_Destination_Demand_Rank_V1::class, 'sort_eligible_child_ids'], 10, 3);
// The Platform ordered map is an integrity/inventory contract;
$mad4b_demand_bridge = WP_PLUGIN_DIR . '/mad4b-platform/modules/presentation/mad4b-destination-demand-rank-v1.php';
if (is_readable($mad4b_demand_bridge)) require_once $mad4b_demand_bridge;
