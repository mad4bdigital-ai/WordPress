<?php
if (!defined('ABSPATH')) { exit; }

if (!class_exists('MAD4B_Entity_Policy_Registry_V1', false)) {
    final class MAD4B_Entity_Policy_Registry_V1 {
        const AWARENESS_OPT = 'mad4b_scp_entity_policy_awareness_v1';
        const USER_META_OPT = 'mad4b_user_meta_policy_rules_v1';
        const REST_NS       = 'mad4b-pricing/v1';

        const CRON_HOOK = 'mad4b_entity_policy_awareness_daily_sync';

        public static function boot(): void {
            add_action('rest_api_init', [self::class, 'register_routes']);
            add_action(self::CRON_HOOK, static function (): void { self::scan(true); });
            if (function_exists('wp_next_scheduled') && function_exists('wp_schedule_event') && !wp_next_scheduled(self::CRON_HOOK)) {
                wp_schedule_event(time() + 300, 'daily', self::CRON_HOOK);
            }
        }

        public static function scan(bool $persist = true): array {
            global $wpdb;

            // 1. Commerce CPTs & auto-discovered taxonomies
            $cpts = class_exists('MAD4B_Reactive_Rate_Cascade_V1')
                ? array_keys(MAD4B_Reactive_Rate_Cascade_V1::component_variant_spec())
                : ['properties', 'units', 'transportations'];
            $all_cpts = array_values(array_unique(array_merge(['tours-and-activities', 'tour-rates', 'property-rates', 'transport-rates'], $cpts)));

            $tax_map = [];
            foreach ($all_cpts as $pt) {
                if (!post_type_exists($pt)) { continue; }
                $taxes = get_object_taxonomies($pt, 'names');
                foreach ($taxes as $tx) {
                    $tax_map[$tx]['cpts'][] = $pt;
                }
            }
            $taxonomies = [];
            foreach ($tax_map as $tx => $info) {
                $cnt = (int) wp_count_terms(['taxonomy' => $tx, 'hide_empty' => false]);
                $has_policy_meta = (int) $wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(DISTINCT tm.term_id) FROM {$wpdb->termmeta} tm
                     INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = tm.term_id AND tt.taxonomy = %s
                     WHERE tm.meta_key LIKE '_mad4b_%policy%' OR tm.meta_key LIKE '_mad4b_%markup%' OR tm.meta_key LIKE '_mad4b_season_%'",
                    $tx
                ));
                $taxonomies[$tx] = [
                    'taxonomy' => $tx,
                    'attached_cpts' => array_values(array_unique($info['cpts'])),
                    'terms_count' => $cnt,
                    'terms_with_policy_meta' => $has_policy_meta,
                ];
            }

            // 2. Native JetEngine Meta Boxes
            $mbs = maybe_unserialize(get_option('jet_engine_meta_boxes', []));
            $meta_boxes = [];
            if (is_array($mbs)) {
                foreach ($mbs as $mb) {
                    $args = $mb['args'] ?? [];
                    $meta_boxes[] = [
                        'id' => (string) ($mb['id'] ?? ''),
                        'name' => (string) ($args['name'] ?? ''),
                        'object_type' => (string) ($args['object_type'] ?? 'post'),
                        'allowed_post_types' => array_values((array) ($args['allowed_post_type'] ?? [])),
                        'allowed_taxonomies' => array_values((array) ($args['allowed_tax'] ?? [])),
                    ];
                }
            }

            // 3. Theme Builder & Static Pages Tree
            $tb_counts = [];
            foreach (['page', 'elementor_library', 'jet-engine'] as $pt) {
                $tb_counts[$pt] = post_type_exists($pt) ? (int) (wp_count_posts($pt)->publish ?? 0) : 0;
            }
            $je_queries = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}jet_post_types WHERE status = 'query'");
            $je_cpts    = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}jet_post_types WHERE status = 'publish'");

            // 4. User Meta & Policy Scope
            $user_roles = array_keys(wp_roles()->roles ?? []);
            $user_rules = get_option(self::USER_META_OPT, [
                'enabled' => true,
                'supported_scopes' => ['administrator', 'b2b_agent', 'supplier', 'customer'],
                'meta_keys' => ['_mad4b_user_markup_override', '_mad4b_user_currency_pref', '_mad4b_user_tier_policy'],
            ]);

            $snapshot = [
                'contract' => 'mad4b.entity-policy-awareness.v1',
                'scopes' => [
                    'post_types_monitored' => count($all_cpts),
                    'post_types' => $all_cpts,
                    'taxonomies_discovered' => count($taxonomies),
                    'taxonomies_with_policy_meta' => count(array_filter($taxonomies, static fn($t) => $t['terms_with_policy_meta'] > 0)),
                    'jet_meta_boxes' => count($meta_boxes),
                    'jet_cpts' => $je_cpts,
                    'jet_queries' => $je_queries,
                    'static_pages_published' => $tb_counts['page'],
                    'elementor_templates_published' => $tb_counts['elementor_library'],
                    'jet_listings_published' => $tb_counts['jet-engine'],
                    'user_roles_count' => count($user_roles),
                ],
                'taxonomies' => $taxonomies,
                'meta_boxes' => $meta_boxes,
                'user_meta_policy' => $user_rules,
                'synced_at' => gmdate('c'),
            ];

            // Extra commerce surface counts (plugins, Fluent Forms, WooCommerce products)
            $active_plugins = count((array) get_option('active_plugins', []));
            $ff_tbl = $wpdb->prefix . 'fluentform_forms';
            $ff_cnt = ($wpdb->get_var("SHOW TABLES LIKE '{$ff_tbl}'") === $ff_tbl)
                ? (int) $wpdb->get_var("SELECT COUNT(*) FROM {$ff_tbl} WHERE status = 'published'")
                : 0;
            $woo_cnt = post_type_exists('product') ? (int) (wp_count_posts('product')->publish ?? 0) : 0;
            $snapshot['scopes']['active_plugins_count'] = $active_plugins;
            $snapshot['scopes']['fluent_forms_published'] = $ff_cnt;
            $snapshot['scopes']['woo_products_published'] = $woo_cnt;

            // Multilingual (WPML) awareness matrix
            $wpml_active = defined('ICL_SITEPRESS_VERSION');
            $wpml_matrix = [];
            $wpml_langs = [];
            if ($wpml_active) {
                $lang_objs = apply_filters('wpml_active_languages', null, ['skip_missing' => 0]);
                $wpml_langs = is_array($lang_objs) ? array_keys($lang_objs) : ['en'];
                foreach (['tours-and-activities', 'tour-rates', 'properties', 'page', 'elementor_library', 'jet-engine'] as $wpt) {
                    $rows = $wpdb->get_results($wpdb->prepare(
                        "SELECT tr.language_code, COUNT(DISTINCT p.ID) AS cnt
                         FROM {$wpdb->posts} p
                         LEFT JOIN {$wpdb->prefix}icl_translations tr ON tr.element_id = p.ID AND tr.element_type = %s
                         WHERE p.post_type = %s AND p.post_status = 'publish'
                         GROUP BY tr.language_code",
                        'post_' . $wpt, $wpt
                    ), ARRAY_A);
                    $by_lang = [];
                    foreach ($rows as $rr) { $by_lang[(string) ($rr['language_code'] ?: 'unassigned')] = (int) $rr['cnt']; }
                    $en_cnt = (int) ($by_lang['en'] ?? 0);
                    $gaps = [];
                    foreach ($wpml_langs as $lc) {
                        $c = (int) ($by_lang[$lc] ?? 0);
                        if ($lc !== 'en' && $en_cnt > $c) { $gaps[$lc] = $en_cnt - $c; }
                    }
                    $wpml_matrix[$wpt] = ['by_lang' => $by_lang, 'en_baseline' => $en_cnt, 'gaps_vs_en' => $gaps];
                }
            }
            $snapshot['scopes']['wpml_active'] = $wpml_active;
            $snapshot['scopes']['wpml_languages_count'] = count($wpml_langs);
            $snapshot['wpml'] = ['active' => $wpml_active, 'languages' => $wpml_langs, 'matrix' => $wpml_matrix];

            // Drift diff against previous persisted snapshot
            $prev = get_option(self::AWARENESS_OPT, []);
            $prev_scopes = (is_array($prev) && !empty($prev['scopes'])) ? (array) $prev['scopes'] : [];
            $drift = [];
            foreach ($snapshot['scopes'] as $k => $v) {
                if (is_int($v) && isset($prev_scopes[$k]) && is_int($prev_scopes[$k]) && $v !== $prev_scopes[$k]) {
                    $drift[$k] = ['before' => $prev_scopes[$k], 'after' => $v, 'delta' => $v - $prev_scopes[$k]];
                }
            }
            $snapshot['drift_detected'] = !empty($drift);
            $snapshot['drift'] = $drift;

            if ($persist) {
                update_option(self::AWARENESS_OPT, $snapshot, false);
                do_action('mad4b/scp/entity-policy-awareness-updated', $snapshot);
                if (!empty($drift)) {
                    do_action('mad4b/scp/entity-policy-drift-detected', $drift, $snapshot);
                }
            }
            return $snapshot;
        }

        public static function render_admin_section(): void {
            $s = get_option(self::AWARENESS_OPT, []);
            if (!is_array($s) || empty($s['scopes'])) { $s = self::scan(true); }
            $sc = $s['scopes'];
            echo '<hr style="margin:24px 0;"><h2>Generalized Entity &amp; Policy Awareness (Control Plane)</h2>';
            echo '<p><strong>CPTs:</strong> ' . (int) $sc['post_types_monitored']
                . ' | <strong>Taxonomies:</strong> ' . (int) $sc['taxonomies_discovered']
                . ' (policy-meta: ' . (int) $sc['taxonomies_with_policy_meta'] . ')'
                . ' | <strong>Jet Meta Boxes:</strong> ' . (int) $sc['jet_meta_boxes']
                . ' | <strong>Jet Queries:</strong> ' . (int) $sc['jet_queries']
                . ' | <strong>Pages:</strong> ' . (int) $sc['static_pages_published']
                . ' | <strong>Elementor Templates:</strong> ' . (int) $sc['elementor_templates_published']
                . ' | <strong>Jet Listings:</strong> ' . (int) $sc['jet_listings_published']
                . ' | <strong>User Roles:</strong> ' . (int) $sc['user_roles_count'] . '</p>';
        }

        public static function register_routes(): void {
            $perm = static fn(): bool => current_user_can('manage_options');
            register_rest_route(self::REST_NS, '/ops/entity-policy-registry', [
                'methods' => 'GET', 'permission_callback' => $perm,
                'callback' => static fn(): WP_REST_Response => new WP_REST_Response(self::scan(false), 200),
            ]);
            register_rest_route(self::REST_NS, '/ops/entity-policy-registry/sync', [
                'methods' => 'POST', 'permission_callback' => $perm,
                'callback' => static fn(): WP_REST_Response => new WP_REST_Response(self::scan(true), 200),
            ]);
        }
    }
    MAD4B_Entity_Policy_Registry_V1::boot();
}

add_filter("option_mad4b_scp_entity_policy_awareness_v1", function($val) {
    if (!is_array($val)) return $val;
    $cg = get_option("mad4b_completeness_gate_snapshot_v1", []);
    $cg_sum = [];
    if (is_array($cg) && !empty($cg["results"])) {
        foreach ($cg["results"] as $rid => $r) {
            $cg_sum[$rid] = ["severity" => $r["severity"] ?? "P1", "pct" => $r["completeness_pct"] ?? 0, "failed" => $r["failed"] ?? 0];
        }
    }
    $pb = get_option("mad4b_scp_priority_backlog_v1", []);
    $pb_counts = ["P0" => 0, "P1" => 0, "P2" => 0, "P3" => 0];
    if (is_array($pb) && !empty($pb["items"])) {
        foreach ($pb["items"] as $it) { $pr = $it["priority"] ?? "P3"; if (isset($pb_counts[$pr])) $pb_counts[$pr]++; }
    }
    $val["unified_governance"] = [
        "completeness_gates" => $cg_sum,
        "priority_backlog_counts" => $pb_counts,
        "field_scoping_query_ids" => array_map("intval", array_keys((array) get_option("mad4b_tour_rate_field_scoping_map_v1", []))),
        "cruise_runs_resolver_config" => get_option("mad4b_cruise_runs_resolver_config_v1", []),
        "pricing_rollup_governance" => [
            "config" => get_option("mad4b_tour_rate_pricing_mode_config_v1", []),
            "cron_hook" => "mad4b_pricing_source_audit_cron_v1",
            "next_scheduled_ts" => wp_next_scheduled("mad4b_pricing_source_audit_cron_v1") ?: null,
            "audit_snapshot_matrix" => (get_option("mad4b_pricing_source_audit_snapshot_v1", [])["matrix"] ?? []),
            "transitional_hybrid_rates_count" => (int)(get_option("mad4b_pricing_source_audit_snapshot_v1", [])["transitional_hybrid_rates_count"] ?? 0),
            "alerts_bundle" => get_option("mad4b_pricing_source_alerts_v1", []),
            "undocumented_manual_rates_count" => (function() {
                global $wpdb;
                return (int)$wpdb->get_var("SELECT COUNT(DISTINCT pm.post_id) FROM {$wpdb->postmeta} pm LEFT JOIN {$wpdb->postmeta} r ON r.post_id=pm.post_id AND r.meta_key=\x27_mad4b_manual_rate_reason_v1\x27 WHERE pm.meta_key=\x27_mad4b_pricing_mode_v1\x27 AND pm.meta_value=\x27manual_rate\x27 AND (r.meta_value IS NULL OR TRIM(r.meta_value)=\x27\x27)");
            })(),
        ],
    ];
    return $val;
});
