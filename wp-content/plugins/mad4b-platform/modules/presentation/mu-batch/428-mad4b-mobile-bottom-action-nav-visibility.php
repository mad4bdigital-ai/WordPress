<?php
/**
 * Plugin Name: MAD4B Mobile Bottom Actions Navigation Visibility
 * Version: 1.2.10
 * Description: Give the real Elementor mobile menu priority over fixed lower
 * booking/inquiry actions, release layout containment and parent stacking-context
 * caps so single-tour sticky-bottom mobile CTA docks stay fixed above content
 * controls (sliders, arrows, form steppers) at the viewport bottom.
 */
defined('ABSPATH') || exit;

add_action('wp_head', static function (): void {
    if (is_admin() || wp_doing_ajax() || (defined('REST_REQUEST') && REST_REQUEST)) {
        return;
    }
    echo <<<'HTML'
<style id="mad4b-mobile-bottom-nav-policy-v1" data-no-optimize="1">
/* Only a genuinely OPEN Elementor mobile menu suspends floating page actions.
   Retain original Elementor dock and invisible layout spacer in the DOM.
   No page body transforms, reparenting, polling, or click interception. */
@media (max-width:1024px) {
 body.post-type-archive-tours-and-activities
 .mad4b-archive-dock:not([data-mad4b-dock-mounted])
 .mad4b-archive-price-value {
   visibility:hidden!important;
   pointer-events:none!important;
 }
 /* Release layout containment on ancestor template wrappers holding a
    sticky-bottom dock; contain:layout creates a containing block that traps
    position:fixed at the bottom of the template instead of the viewport. */
 body.single-tours-and-activities
 :is(.elementor-widget-template,.elementor-widget-template>.elementor-widget-container>.elementor-template>[data-elementor-type="section"]):has([data-settings*='"sticky":"bottom"']) {
   contain:style!important;
 }
 /* Prevent parent container --z-index (e.g. 999) from capping the fixed CTA
    dock below later page carousels, slider arrows, or form controls. */
 body.single-tours-and-activities
 .elementor-element:has(> [data-settings*='"sticky":"bottom"']) {
   z-index:auto!important;
 }
 /* Scope fixed docking strictly to Elementor's active sticky state so the
    bar floats cleanly at the viewport bottom while above its anchor, and
    returns naturally to its original in-flow position once scrolled there.
    (z-index:9990 stays above page controls and below open menus/dialogs.) */
 body.single-tours-and-activities
 [data-settings*='"sticky":"bottom"'].elementor-sticky--active:not(.elementor-sticky__spacer) {
   position:fixed!important;
   left:0!important;
   right:0!important;
   bottom:0!important;
   width:100%!important;
   z-index:9990!important;
   margin:0!important;
   padding-bottom:env(safe-area-inset-bottom,0px)!important;
 }
 body:has(.elementor-location-header .e-n-menu-toggle[aria-expanded="true"])
 :is(
  .mad4b-mobile-dock-host,
  [data-settings*='"sticky":"bottom"']:not(.elementor-sticky__spacer),
  .elementor-sticky--active[data-settings*='"sticky":"bottom"'],
  .mad4b-tour-mobile-action-dock.elementor-sticky--active,
  #ast-scroll-top,
  .ahc-btn
 ) {
   visibility:hidden!important;
   pointer-events:none!important;
   opacity:0!important;
 }
}
/* Single-tour inline-start icon-boxes (e.g. "Make it yours" card):
   keep logical start alignment consistently across desktop & mobile,
   preventing conflicting Elementor text-align:end and mobile text-align:center. */
body.single-tours-and-activities
.elementor-widget-icon-box.elementor-position-inline-start .elementor-icon-box-wrapper {
  align-items:flex-start!important;
  text-align:start!important;
}
body.single-tours-and-activities
.elementor-widget-icon-box.elementor-position-inline-start .elementor-icon-box-content {
  text-align:start!important;
}
</style>
HTML;
}, 6);

/* One-shot safe cleanup of Elementor template 24784 widget ae46f19 ('Make it yours') alignment: end/right/center -> start. */
add_action('init', static function () {
    $opt_key = 'mad4b_fix_24784_ae46f19_align_v1';
    if (get_option($opt_key)) {
        return;
    }
    $post_id = 24784;
    if (!get_post_status($post_id)) {
        update_option($opt_key, wp_json_encode(['status' => 'skipped_no_post']), false);
        return;
    }
    $raw = get_post_meta($post_id, '_elementor_data', true);
    if (!is_string($raw) || strpos($raw, 'ae46f19') === false) {
        update_option($opt_key, wp_json_encode(['status' => 'skipped_no_widget']), false);
        return;
    }
    $tree = json_decode($raw, true);
    if (!is_array($tree)) {
        return;
    }
    $changes = [];
    $walk = static function (&$nodes) use (&$walk, &$changes) {
        if (!is_array($nodes)) return;
        foreach ($nodes as &$node) {
            if (!is_array($node)) continue;
            if (($node['id'] ?? '') === 'ae46f19' && ($node['widgetType'] ?? '') === 'icon-box') {
                if (!isset($node['settings']) || !is_array($node['settings'])) {
                    $node['settings'] = [];
                }
                foreach (['text_align', 'text_align_tablet', 'text_align_mobile'] as $k) {
                    $val = $node['settings'][$k] ?? null;
                    if (is_string($val) && in_array($val, ['end', 'right', 'center'], true)) {
                        $node['settings'][$k] = 'start';
                        $changes[$k] = ['from' => $val, 'to' => 'start'];
                    }
                }
                if (empty($node['settings']['text_align'])) {
                    $node['settings']['text_align'] = 'start';
                    $changes['text_align'] = ['from' => '', 'to' => 'start'];
                }
                if (empty($node['settings']['text_align_mobile'])) {
                    $node['settings']['text_align_mobile'] = 'start';
                    $changes['text_align_mobile'] = ['from' => '', 'to' => 'start'];
                }
            }
            if (!empty($node['elements']) && is_array($node['elements'])) {
                $walk($node['elements']);
            }
        }
    };
    $walk($tree);
    if (!empty($changes)) {
        if (!get_option('mad4b_backup_24784_elementor_data_v1')) {
            update_option('mad4b_backup_24784_elementor_data_v1', $raw, false);
        }
        $encoded = wp_json_encode($tree);
        if (is_string($encoded) && $encoded !== '') {
            update_post_meta($post_id, '_elementor_data', wp_slash($encoded));
            delete_post_meta($post_id, '_elementor_css');
            if (class_exists('\Elementor\Plugin') && isset(\Elementor\Plugin::$instance->files_manager)) {
                \Elementor\Plugin::$instance->files_manager->clear_cache();
            }
        }
    }
    update_option($opt_key, wp_json_encode(['status' => empty($changes) ? 'already_clean' : 'updated', 'changes' => $changes]), false);
}, 25);

/* Native Elementor localization across all published templates for legacy price-migrated class (replaces CSS/JS overlay). */
add_action('init', static function () {
    $opt_key = 'mad4b_all_templates_price_cls_localized_v128';
    if (get_option($opt_key)) {
        return;
    }
    global $wpdb;
    if (!isset($wpdb) || !is_object($wpdb)) {
        return;
    }
    $like = '%' . $wpdb->esc_like('"css_classes":"price-migrated"') . '%';
    $rows = $wpdb->get_results($wpdb->prepare(
        "SELECT pm.post_id, pm.meta_value
         FROM {$wpdb->postmeta} pm
         INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
         WHERE pm.meta_key = '_elementor_data'
           AND p.post_status = 'publish'
           AND pm.meta_value LIKE %s",
        $like
    ), ARRAY_A);
    if (!is_array($rows) || empty($rows)) {
        update_option($opt_key, wp_json_encode(['status' => 'already_clean', 'updated' => []]), false);
        return;
    }
    $updated = [];
    foreach ($rows as $row) {
        $post_id = (int)($row['post_id'] ?? 0);
        $raw = (string)($row['meta_value'] ?? '');
        if ($post_id <= 0 || $raw === '') {
            continue;
        }
        $tree = json_decode($raw, true);
        if (!is_array($tree)) {
            continue;
        }
        $node_changes = [];
        $walk = static function (&$nodes) use (&$walk, &$node_changes) {
            foreach ($nodes as &$node) {
                $nid = (string)($node['id'] ?? '');
                if (isset($node['settings']) && is_array($node['settings'])) {
                    $old_cls = (string)($node['settings']['css_classes'] ?? '');
                    if ($old_cls === 'price-migrated') {
                        unset($node['settings']['css_classes']);
                        $cur_native = trim((string)($node['settings']['_css_classes'] ?? ''));
                        if (strpos($cur_native, 'etg-price-migrated') === false) {
                            $node['settings']['_css_classes'] = trim($cur_native . ' etg-price-migrated');
                        }
                        $node_changes[] = $nid;
                    }
                }
                if (!empty($node['elements']) && is_array($node['elements'])) {
                    $walk($node['elements']);
                }
            }
        };
        $walk($tree);
        if (!empty($node_changes)) {
            $backup_key = 'mad4b_backup_legacy_price_cls_v1_' . $post_id;
            if (!get_option($backup_key)) {
                update_option($backup_key, $raw, false);
            }
            $encoded = wp_json_encode($tree);
            if (is_string($encoded) && $encoded !== '') {
                update_post_meta($post_id, '_elementor_data', wp_slash($encoded));
                delete_post_meta($post_id, '_elementor_css');
                $updated[$post_id] = $node_changes;
            }
        }
    }
    if (!empty($updated) && class_exists('\Elementor\Plugin') && isset(\Elementor\Plugin::$instance->files_manager)) {
        \Elementor\Plugin::$instance->files_manager->clear_cache();
    }
    update_option($opt_key, wp_json_encode(['status' => empty($updated) ? 'already_clean' : 'updated', 'updated' => $updated]), false);
}, 26);

/* Server-side native markup upgrade for legacy plain etg-tour-price shortcode output (no JS/CSS overlay). */
add_filter('do_shortcode_tag', static function ($output, $tag) {
    if (!in_array($tag, ['etg_dynamic_tour_price', 'travel_dynamic_tour_price'], true)) {
        return $output;
    }
    if (!is_string($output) || $output === '' || strpos($output, 'etg-price-native') !== false) {
        return $output;
    }
    if (strpos($output, 'etg-tour-price') === false) {
        return $output;
    }
    return (string)preg_replace_callback(
        '/<span\s+class="etg-tour-price"([^>]*)>\s*(?:([A-Z]{3})\s+([\d,.]+)|([\d,.]+)\s+([A-Z]{3}))\s*<\/span>/u',
        static function ($m) {
            $attrs = $m[1];
            $code = $m[2] !== '' ? $m[2] : $m[5];
            $num  = $m[2] !== '' ? $m[3] : $m[4];
            $is_upcoming = strpos($attrs, 'data-price-period="upcoming"') !== false;
            $label = $is_upcoming ? __('Upcoming from', 'woocommerce') : __('From', 'woocommerce');
            if (strpos($attrs, 'data-price-surface=') === false) {
                $attrs .= ' data-price-surface="dark"';
            }
            return '<span class="etg-tour-price etg-price-native"' . $attrs . '>'
                . '<span class="etg-price-prefix">' . esc_html($label) . '</span> '
                . '<strong class="etg-price-number">' . esc_html($num) . '</strong> '
                . '<span class="etg-price-code">' . esc_html($code) . '</span>'
                . '</span>';
        },
        $output
    );
}, 20, 2);

/* Nile Cruise category grid fallback: if mad4b-nile-cruise-child-types resolved to [0]
 * (e.g., WPML family lookup returned empty or published cruises are assigned only to the
 * parent nile-cruises term), safely retry direct children then the parent term in the
 * active language while preserving all WP_Query visibility/demo/test exclusions.
 */
add_action('jet-engine/query-builder/query/after-query-setup', static function ($q) {
    if (!is_array($q->final_query ?? null)) {
        return;
    }
    $qid = (string)($q->query_id ?? '');
    $qtype = (string)($q->query_type ?? '');

    $resolve_family = static function (): array {
        $family = function_exists('mad4b_tour_type_family_ids')
            ? array_values(array_filter(array_map('intval', (array)mad4b_tour_type_family_ids('nile-cruises'))))
            : [];
        if (!empty($family)) {
            return $family;
        }
        $anchors = get_terms([
            'taxonomy'     => 'tour-types',
            'slug'         => 'nile-cruises',
            'hide_empty'   => false,
            'hierarchical' => false,
        ]);
        if (!is_array($anchors) || is_wp_error($anchors)) {
            return [];
        }
        $ids = [];
        foreach ($anchors as $t) {
            if ($t instanceof WP_Term && $t->taxonomy === 'tour-types') {
                $ids[] = (int)$t->term_id;
            }
        }
        return array_values(array_unique($ids));
    };

    if ($qid === 'mad4b-nile-cruise-child-types' && $qtype === 'terms'
        && array_values((array)($q->final_query['taxonomy'] ?? [])) === ['tour-types']) {
        $inc = array_values(array_map('intval', (array)($q->final_query['include'] ?? [])));
        if ($inc !== [0]) {
            return; // Primary query already resolved populated categories.
        }
        $family = $resolve_family();
        if (empty($family)) {
            return;
        }
        $all_terms = get_terms([
            'taxonomy'     => 'tour-types',
            'hide_empty'   => false,
            'hierarchical' => false,
        ]);
        if (!is_array($all_terms) || is_wp_error($all_terms)) {
            return;
        }
        $probe_has_posts = static function (int $term_id): bool {
            $probe = new WP_Query([
                'post_type'              => 'tours-and-activities',
                'post_status'            => 'publish',
                'posts_per_page'         => 1,
                'fields'                 => 'ids',
                'no_found_rows'          => true,
                'ignore_sticky_posts'    => true,
                'update_post_meta_cache' => false,
                'update_post_term_cache' => false,
                'tax_query'              => [[
                    'taxonomy'         => 'tour-types',
                    'field'            => 'term_id',
                    'terms'            => [$term_id],
                    'include_children' => true,
                ]],
            ]);
            return !empty($probe->posts);
        };
        $ids = [];
        foreach ($all_terms as $term) {
            if (!$term instanceof WP_Term || $term->taxonomy !== 'tour-types'
                || !in_array((int)$term->parent, $family, true)) {
                continue;
            }
            if ($probe_has_posts((int)$term->term_id)) {
                $ids[] = (int)$term->term_id;
            }
        }
        if (empty($ids)) {
            foreach ($all_terms as $term) {
                if (!$term instanceof WP_Term || $term->taxonomy !== 'tour-types'
                    || !in_array((int)$term->term_id, $family, true)) {
                    continue;
                }
                if ($probe_has_posts((int)$term->term_id)) {
                    $ids[] = (int)$term->term_id;
                }
            }
        }
        if (!empty($ids)) {
            $q->final_query['hide_empty'] = false;
            $q->final_query['include'] = array_values(array_unique($ids));
        }
        return;
    }

    if ($qid === 'mad4b-nile-cruise-type-count' && $qtype === 'posts'
        && array_values((array)($q->final_query['post_type'] ?? [])) === ['tours-and-activities']
        && array_values(array_map('intval', (array)($q->final_query['post__in'] ?? []))) === [0]) {
        $data = function_exists('jet_engine') ? (jet_engine()->listings->data ?? null) : null;
        $term = is_object($data) && is_callable([$data, 'get_current_object']) ? $data->get_current_object() : null;
        $family = $resolve_family();
        if (!$term instanceof WP_Term || $term->taxonomy !== 'tour-types' || empty($family)) {
            return;
        }
        if (!in_array((int)$term->parent, $family, true) && !in_array((int)$term->term_id, $family, true)) {
            return;
        }
        $base = (array)($q->query['tax_query'] ?? []);
        if (count($base) !== 1 || ($base[0]['taxonomy'] ?? '') !== 'tour-types' || !isset($base[0]['_id'])) {
            return;
        }
        $rows = [];
        foreach ((array)($q->final_query['tax_query'] ?? []) as $row) {
            if (!is_array($row)) continue;
            if (($row['taxonomy'] ?? '') === 'tour-types' && ($row['_id'] ?? null) === $base[0]['_id']) continue;
            $rows[] = $row;
        }
        $rows[] = [
            'taxonomy'         => 'tour-types',
            'field'            => 'term_id',
            'terms'            => [(int)$term->term_id],
            'operator'         => 'IN',
            'include_children' => true,
            'custom'           => true,
        ];
        unset($q->final_query['post__in']);
        $q->final_query['tax_query'] = $rows;
    }
}, 1007);
/* Defensive items-level safety net for mad4b-nile-cruise-child-types (v1.2.10):
 * if the terms query still produces an empty items list after all setup/filter
 * passes (e.g. legacy plugin mismatch or cached query state), re-resolve real
 * eligible child terms of nile-cruises, falling back to the parent term. */
add_filter('jet-engine/query-builder/query/items', static function ($items, $query) {
    if (is_array($items) && !empty($items)) {
        return $items;
    }
    if (!is_object($query)
        || (string)($query->query_id ?? '') !== 'mad4b-nile-cruise-child-types'
        || (string)($query->query_type ?? '') !== 'terms'
        || !taxonomy_exists('tour-types')) {
        return $items;
    }
    $family = function_exists('mad4b_tour_type_family_ids')
        ? array_values(array_filter(array_map('intval', (array)mad4b_tour_type_family_ids('nile-cruises'))))
        : [];
    if (empty($family)) {
        $anchors = get_terms([
            'taxonomy'     => 'tour-types',
            'slug'         => 'nile-cruises',
            'hide_empty'   => false,
            'hierarchical' => false,
        ]);
        if (is_array($anchors) && !is_wp_error($anchors)) {
            foreach ($anchors as $t) {
                if ($t instanceof WP_Term && $t->taxonomy === 'tour-types') {
                    $family[] = (int)$t->term_id;
                }
            }
            $family = array_values(array_unique($family));
        }
    }
    if (empty($family)) {
        return $items;
    }
    $all_terms = get_terms([
        'taxonomy'     => 'tour-types',
        'hide_empty'   => false,
        'hierarchical' => false,
    ]);
    if (!is_array($all_terms) || is_wp_error($all_terms)) {
        return $items;
    }
    $probe_has_posts = static function (int $term_id): bool {
        $probe = new WP_Query([
            'post_type'              => 'tours-and-activities',
            'post_status'            => 'publish',
            'posts_per_page'         => 1,
            'fields'                 => 'ids',
            'no_found_rows'          => true,
            'ignore_sticky_posts'    => true,
            'update_post_meta_cache' => false,
            'update_post_term_cache' => false,
            'tax_query'              => [[
                'taxonomy'         => 'tour-types',
                'field'            => 'term_id',
                'terms'            => [$term_id],
                'include_children' => true,
            ]],
        ]);
        return !empty($probe->posts);
    };
    $resolved = [];
    foreach ($all_terms as $term) {
        if ($term instanceof WP_Term && $term->taxonomy === 'tour-types'
            && in_array((int)$term->parent, $family, true)
            && $probe_has_posts((int)$term->term_id)) {
            $resolved[] = $term;
        }
    }
    if (empty($resolved)) {
        foreach ($all_terms as $term) {
            if ($term instanceof WP_Term && $term->taxonomy === 'tour-types'
                && in_array((int)$term->term_id, $family, true)
                && $probe_has_posts((int)$term->term_id)) {
                $resolved[] = $term;
            }
        }
    }
    return !empty($resolved) ? $resolved : $items;
}, 2800, 2);
