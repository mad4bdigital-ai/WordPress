<?php
/**
 * Plugin Name: MAD4B Self-Discovering Component Dependency Matrix & Alert Auto-Refresh
 * Description: Generalized, DB-configurable dependency matrix across Tours, Properties, Units, Transportations, Rates, and Taxonomies. Auto-triggers downstream rate/field reconciliation and auto-refreshes stale Content Readiness alerts.
 * Version: 1.2.0
 */
defined('ABSPATH') || exit;

if (!class_exists('MAD4B_Component_Dependency_Matrix_V1', false)) {
final class MAD4B_Component_Dependency_Matrix_V1 {
    public const CONTRACT = 'mad4b.component-dependency-matrix.v1';
    public const CONFIG_OPT = 'mad4b_component_dependency_matrix_v1';
    public const STATE_OPT = 'mad4b_component_dependency_matrix_state_v1';
    public const REST_NS = 'mad4b-pricing/v1';

    private static bool $running = false;

    public static function default_edges(): array {
        return [
            [
                'id' => 'units_to_property_rates',
                'link_mode' => 'jet_engine_relation',
                'enabled' => true,
                'source_type' => 'units',
                'target_type' => 'property-rates',
                'action' => 'variant_auto_reconcile',
                'description' => 'When a hotel/cruise room unit is created or updated, refresh parent property rate metadata and readiness alerts.',
            ],
            [
                'id' => 'properties_to_property_rates',
                'link_mode' => 'jet_engine_relation',
                'enabled' => true,
                'source_type' => 'properties',
                'target_type' => 'property-rates',
                'action' => 'property_tax_and_alert_refresh',
                'description' => 'When a property (hotel/cruise) or its taxonomies change, refresh dependent property-rates readiness and cruise alerts.',
            ],
            [
                'id' => 'property_rates_to_tour_rates',
                'link_mode' => 'code_direct_query',
                'enabled' => true,
                'source_type' => 'property-rates',
                'target_type' => 'tour-rates',
                'action' => 'rate_cascade_and_alert_refresh',
                'description' => 'When property-rates are published/updated, cascade into affected tour-rates and refresh pricing_property_rate_missing.',
            ],
            [
                'id' => 'transportations_to_transport_rates',
                'link_mode' => 'jet_engine_relation',
                'enabled' => true,
                'source_type' => 'transportations',
                'target_type' => 'transport-rates',
                'action' => 'variant_auto_reconcile',
                'description' => 'When a transportation vehicle/capacity changes, reconcile transport-rates and capacity integrity alerts.',
            ],
            [
                'id' => 'transport_rates_to_tour_rates',
                'link_mode' => 'code_direct_query',
                'enabled' => true,
                'source_type' => 'transport-rates',
                'target_type' => 'tour-rates',
                'action' => 'rate_cascade_and_alert_refresh',
                'description' => 'When transport-rates are published/updated, cascade into affected tour-rates and refresh pricing_transport_rate_missing.',
            ],
            [
                'id' => 'tours_to_tour_rates',
                'link_mode' => 'jet_engine_relation',
                'enabled' => true,
                'source_type' => 'tours-and-activities',
                'target_type' => 'tour-rates',
                'action' => 'tour_rate_auto_reconcile',
                'description' => 'When a tour is published/updated, reconcile linked tour-rates fields and readiness status.',
            ],
            [
                'id' => 'mad4b_rate_plan_to_readiness_matrix',
                'link_mode' => 'code_direct_query',
                'enabled' => true,
                'source_type' => 'mad4b_rate_plan',
                'target_type' => 'tour-rates',
                'action' => 'alert_refresh_only',
                'description' => 'Private pricing rate plans (4,417): auto-refresh readiness alerts on save.',
            ],
            [
                'id' => 'operational_services_to_tours',
                'link_mode' => 'jet_engine_relation',
                'enabled' => true,
                'source_type' => 'operational-services',
                'target_type' => 'tours-and-activities',
                'action' => 'alert_refresh_only',
                'description' => 'JetEngine Rel #397 (tours-and-activities <-> operational-services).',
            ],
            [
                'id' => 'stations_to_transportations',
                'link_mode' => 'postmeta_fk',
                'enabled' => true,
                'source_type' => 'stations',
                'target_type' => 'transportations',
                'action' => 'alert_refresh_only',
                'description' => 'Meta FK: trans_from_station_id, trans_to_station_id, trans_train_stops_station_id.',
            ],
            [
                'id' => 'train_line_to_transportations',
                'link_mode' => 'postmeta_fk',
                'enabled' => true,
                'source_type' => 'train_line',
                'target_type' => 'transportations',
                'action' => 'alert_refresh_only',
                'description' => 'Meta FK: transportations.trans_train_line_id.',
            ],
            [
                'id' => 'mad4b_hub_nile_to_properties',
                'enabled' => true,
                'source_type' => 'mad4b_hub_nile',
                'target_type' => 'properties',
                'link_mode' => 'code_direct_query',
                'action' => 'alert_refresh_only',
                'description' => 'Code link: 210-mad4b-tourism-source-view.php reads mad4b_hub_nile (417 published).',
            ],
            [
                'id' => 'travel_visa_to_tours',
                'link_mode' => 'code_tax_query',
                'enabled' => true,
                'source_type' => 'travel-visa',
                'target_type' => 'tours-and-activities',
                'action' => 'alert_refresh_only',
                'description' => 'Code/tax link: mad4b-package-ops-control-v1.php (destinations=665) & mad4b-booking-operations-order-v1.php.',
            ],
            [
                'id' => 'shared_vehicle_lines_to_transport',
                'link_mode' => 'postmeta_fk',
                'enabled' => true,
                'source_type' => 'shared-vehicle-lines',
                'target_type' => 'transport-rates',
                'action' => 'alert_refresh_only',
                'description' => 'Meta FK: _mad4b_shared_vehicle_line_id (transportations & transport-rates).',
            ],
            [
                'id' => 'tour_rates_self_reconcile',
                'link_mode' => 'wpml_trid_parity',
                'enabled' => true,
                'source_type' => 'tour-rates',
                'target_type' => 'tour-rates',
                'action' => 'tour_rate_auto_reconcile',
                'description' => 'When a tour-rate is added/updated, trigger self-reconciliation and refresh accommodation/WPML parity alerts.',
            ],
        ];
    }

    public static function config(): array {
        $defaults = [
            'contract' => self::CONTRACT,
            'enabled' => true,
            'mode' => 'auto_reconcile', // auto_reconcile | shadow_queue | preview_only
            'auto_refresh_alerts' => true,
            'auto_resolve_stale_pricing_alerts' => true,
            'edges' => self::default_edges(),
        ];
        $saved = get_option(self::CONFIG_OPT, []);
        if (!is_array($saved)) {
            return $defaults;
        }
        $merged = array_merge($defaults, $saved);
        if (empty($merged['edges']) || !is_array($merged['edges'])) {
            $merged['edges'] = self::default_edges();
        }
        return $merged;
    }

    public static function link_mode_catalog(): array {
        return [
            'jet_engine_relation' => 'Registered JetEngine relation in wp_jet_rel_default (e.g. Rel #223, #359, #360, #397).',
            'postmeta_fk' => 'Direct scalar/serialized postmeta foreign key (e.g. trans_from_station_id, trans_train_line_id, _mad4b_shared_vehicle_line_id).',
            'code_tax_query' => 'Programmatic PHP query combining post_type + taxonomy/tax_query (e.g. travel-visa via destinations=665).',
            'code_direct_query' => 'Programmatic PHP lookup by post_type or contract (e.g. mad4b_hub_nile in 210-mad4b-tourism-source-view.php).',
            'wpml_trid_parity' => 'WPML translation group link via wp_icl_translations.trid (e.g. tour-rates & JetEngine listings).',
            'elementor_or_jet_query' => 'Presentation-layer binding via Elementor template or JetEngine Query Builder (Q#310/326/225/248/176/438).',
        ];
    }

    public static function discover_relation_edges(): array {
        $core = ['tours-and-activities','tour-rates','properties','units','property-rates','transportations','transport-rates','operational-services','stations','train_line','shared-vehicle-lines'];
        $map = array_flip($core);
        $out = [];
        if (function_exists('jet_engine') && isset(jet_engine()->relations)) {
            foreach ((array)jet_engine()->relations->get_active_relations() as $rid => $r) {
                $a = $r->get_args();
                $p = str_replace('posts::', '', (string)($a['parent_object'] ?? ''));
                $ch = str_replace('posts::', '', (string)($a['child_object'] ?? ''));
                if (isset($map[$p]) || isset($map[$ch])) {
                    $out[] = ['relation_id' => (int)$rid, 'name' => (string)($a['name'] ?? ''), 'parent' => $p, 'child' => $ch];
                }
            }
        }
        return $out;
    }

    public static function boot(): void {
        add_action('save_post', [self::class, 'on_post_saved'], 95, 3);
        add_action('transition_post_status', [self::class, 'on_status_transition'], 95, 3);
        add_action('set_object_terms', [self::class, 'on_terms_changed'], 95, 4);
        add_action('rest_api_init', [self::class, 'register_routes']);
    }

    public static function discover_matrix(): array {
        global $wpdb;
        $cfg = self::config();
        $core_cpts = [
            'tours-and-activities',
            'tour-rates',
            'properties',
            'units',
            'property-rates',
            'transportations',
            'transport-rates',
            'mad4b_rate_plan',
            'operational-services',
            'stations',
            'train_line',
            'shared-vehicle-lines',
            'travel-visa',
            'mad4b_hub_nile',
        ];
        $nodes = [];
        foreach ($core_cpts as $cpt) {
            $exists = post_type_exists($cpt);
            $pub = $exists ? (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type=%s AND post_status='publish'", $cpt)) : 0;
            $draft = $exists ? (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type=%s AND post_status='draft'", $cpt)) : 0;
            $nodes[$cpt] = [
                'registered' => $exists,
                'publish' => $pub,
                'draft' => $draft,
                'taxonomies' => $exists ? array_values(get_object_taxonomies($cpt, 'names')) : [],
            ];
        }
        return [
            'contract' => self::CONTRACT,
            'config_mode' => $cfg['mode'],
            'enabled' => (bool)$cfg['enabled'],
            'auto_refresh_alerts' => (bool)$cfg['auto_refresh_alerts'],
            'nodes' => $nodes,
            'edges' => $cfg['edges'],
            'link_modes' => self::link_mode_catalog(),
            'discovered_jet_relations' => self::discover_relation_edges(),
            'last_reconcile' => get_option(self::STATE_OPT, []),
        ];
    }

    /**
     * Auto-refresh stale site-level pricing & integrity alerts inside mad4b_content_readiness_issues_v1.
     */
    public static function reconcile_alerts(bool $apply = true): array {
        global $wpdb;
        $cfg = self::config();
        $issues = get_option('mad4b_content_readiness_issues_v1', []);
        if (!is_array($issues)) {
            $issues = [];
        }
        $now = gmdate('c');
        $pub_prop_rates = (int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type='property-rates' AND post_status='publish'");
        $pub_trans_rates = (int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type='transport-rates' AND post_status='publish'");

        $resolved = [];
        $updated = [];

        if (!empty($cfg['auto_resolve_stale_pricing_alerts'])) {
            foreach ($issues as $id => &$row) {
                if (!is_array($row)) {
                    continue;
                }
                $code = (string)($row['code'] ?? '');
                $status = (string)($row['status'] ?? '');
                if ($code === 'pricing_property_rate_missing' && $status === 'open' && $pub_prop_rates > 0) {
                    if ($apply) {
                        $row['status'] = 'resolved';
                        $row['resolved_at'] = $now;
                        $row['last_seen'] = $now;
                        $row['auto_resolved_reason'] = sprintf('Auto-resolved by dependency matrix: %d published property-rates detected.', $pub_prop_rates);
                    }
                    $resolved[] = ['id' => $id, 'code' => $code, 'evidence_count' => $pub_prop_rates];
                }
                if ($code === 'pricing_transport_rate_missing' && $status === 'open' && $pub_trans_rates > 0) {
                    if ($apply) {
                        $row['status'] = 'resolved';
                        $row['resolved_at'] = $now;
                        $row['last_seen'] = $now;
                        $row['auto_resolved_reason'] = sprintf('Auto-resolved by dependency matrix: %d published transport-rates detected.', $pub_trans_rates);
                    }
                    $resolved[] = ['id' => $id, 'code' => $code, 'evidence_count' => $pub_trans_rates];
                }
            }
            unset($row);
        }

        // Refresh our 5 live integrity alerts from MAD4B_Accommodation_Transport_Integrity_Alerts_V1
        $integrity_summary = [];
        if (class_exists('MAD4B_Accommodation_Transport_Integrity_Alerts_V1', false)) {
            $scan = MAD4B_Accommodation_Transport_Integrity_Alerts_V1::scan();
            $integrity_summary = $scan['summary'] ?? [];
            $live_by_id = [];
            foreach (($scan['issues'] ?? []) as $iss) {
                $live_by_id[$iss['id']] = $iss;
            }
            foreach ($live_by_id as $iid => $iss) {
                if ($apply) {
                    if (!isset($issues[$iid]) || !is_array($issues[$iid])) {
                        $iss['status'] = 'open';
                        $iss['first_seen'] = $now;
                        $iss['last_seen'] = $now;
                        $iss['resolved_at'] = null;
                        $iss['reopens'] = 0;
                        $issues[$iid] = $iss;
                    } else {
                        $prev_status = (string)($issues[$iid]['status'] ?? 'open');
                        $issues[$iid]['label'] = $iss['label'];
                        $issues[$iid]['severity'] = $iss['severity'];
                        $issues[$iid]['source_evidence'] = $iss['source_evidence'];
                        $issues[$iid]['last_seen'] = $now;
                        $issues[$iid]['status'] = 'open';
                        if ($prev_status === 'resolved') {
                            $issues[$iid]['reopens'] = (int)($issues[$iid]['reopens'] ?? 0) + 1;
                            $issues[$iid]['resolved_at'] = null;
                        }
                    }
                }
                $updated[] = ['id' => $iid, 'code' => $iss['code'], 'count' => (int)($iss['source_evidence']['count'] ?? 0)];
            }
            // Auto-resolve any previously open integrity alert that is now 0!
            foreach ($issues as $iid => &$row) {
                if (!is_array($row)) continue;
                if (($row['source'] ?? '') === 'mad4b-accommodation-transport-integrity'
                    && ($row['status'] ?? '') === 'open'
                    && !isset($live_by_id[$iid])) {
                    if ($apply) {
                        $row['status'] = 'resolved';
                        $row['resolved_at'] = $now;
                        $row['last_seen'] = $now;
                        $row['auto_resolved_reason'] = 'Auto-resolved by dependency matrix: count reached 0 on live scan.';
                    }
                    $resolved[] = ['id' => $iid, 'code' => (string)($row['code'] ?? ''), 'evidence_count' => 0];
                }
            }
            unset($row);
        }

        if ($apply && ($resolved || $updated)) {
            update_option('mad4b_content_readiness_issues_v1', $issues, false);
        }

        $receipt = [
            'contract' => self::CONTRACT,
            'applied' => $apply,
            'checked_at' => $now,
            'published_property_rates' => $pub_prop_rates,
            'published_transport_rates' => $pub_trans_rates,
            'resolved_alerts' => $resolved,
            'refreshed_integrity_alerts' => $updated,
            'integrity_summary' => $integrity_summary,
        ];
        if ($apply) {
            update_option(self::STATE_OPT, $receipt, false);
        }
        return $receipt;
    }

    private static function dispatch_change(int $post_id, string $post_type, string $trigger): void {
        if (self::$running || wp_is_post_autosave($post_id) || wp_is_post_revision($post_id)) {
            return;
        }
        $cfg = self::config();
        if (empty($cfg['enabled']) || ($cfg['mode'] ?? '') === 'preview_only') {
            return;
        }
        $matched_edges = array_filter($cfg['edges'], static function ($e) use ($post_type) {
            return is_array($e) && !empty($e['enabled']) && ($e['source_type'] ?? '') === $post_type;
        });
        if (!$matched_edges) {
            return;
        }

        self::$running = true;
        try {
            foreach ($matched_edges as $edge) {
                $action = (string)($edge['action'] ?? '');
                if (($cfg['mode'] ?? '') === 'auto_reconcile') {
                    if ($action === 'variant_auto_reconcile') {
                        do_action('mad4b/rate-cascade/variant-auto-reconcile', $post_id, $post_type);
                    } elseif ($action === 'tour_rate_auto_reconcile' && $post_type === 'tour-rates') {
                        do_action('mad4b/rate-cascade/auto-reconcile', $post_id);
                    }
                }
            }
            if (!empty($cfg['auto_refresh_alerts'])) {
                self::reconcile_alerts(true);
            }
            do_action('mad4b/dependency-matrix/dispatched', [
                'post_id' => $post_id,
                'post_type' => $post_type,
                'trigger' => $trigger,
                'edge_count' => count($matched_edges),
                'mode' => $cfg['mode'],
            ]);
        } finally {
            self::$running = false;
        }
    }

    public static function on_post_saved(int $post_id, $post, bool $update): void {
        if (!$post instanceof WP_Post) return;
        self::dispatch_change($post_id, (string)$post->post_type, $update ? 'save_update' : 'save_create');
    }

    public static function on_status_transition(string $new_status, string $old_status, $post): void {
        if (!$post instanceof WP_Post || $new_status === $old_status) return;
        self::dispatch_change((int)$post->ID, (string)$post->post_type, 'status_' . $old_status . '_to_' . $new_status);
    }

    public static function on_terms_changed(int $object_id, array $terms, array $tt_ids, string $taxonomy): void {
        if (!in_array($taxonomy, ['destinations', 'package_levels', 'property-types', 'stars'], true)) return;
        $pt = (string)get_post_type($object_id);
        if (!$pt) return;
        self::dispatch_change($object_id, $pt, 'taxonomy_' . $taxonomy);
    }

    public static function register_routes(): void {
        $perm = static fn() => current_user_can('manage_options');
        register_rest_route(self::REST_NS, '/dependency-matrix', [
            'methods' => 'GET',
            'permission_callback' => $perm,
            'callback' => static fn() => rest_ensure_response(self::discover_matrix()),
        ]);
        register_rest_route(self::REST_NS, '/dependency-matrix/reconcile', [
            'methods' => 'POST',
            'permission_callback' => $perm,
            'callback' => static function ($req) {
                $apply = (bool)($req->get_param('apply') ?? true);
                return rest_ensure_response(self::reconcile_alerts($apply));
            },
        ]);
        register_rest_route(self::REST_NS, '/dependency-matrix/config', [
            'methods' => 'POST',
            'permission_callback' => $perm,
            'callback' => static function ($req) {
                $cfg = self::config();
                $mode = (string)($req->get_param('mode') ?? $cfg['mode']);
                if (in_array($mode, ['auto_reconcile', 'shadow_queue', 'preview_only'], true)) {
                    $cfg['mode'] = $mode;
                }
                if ($req->get_param('enabled') !== null) $cfg['enabled'] = (bool)$req->get_param('enabled');
                if ($req->get_param('auto_refresh_alerts') !== null) $cfg['auto_refresh_alerts'] = (bool)$req->get_param('auto_refresh_alerts');
                if ($req->get_param('auto_resolve_stale_pricing_alerts') !== null) $cfg['auto_resolve_stale_pricing_alerts'] = (bool)$req->get_param('auto_resolve_stale_pricing_alerts');
                $edges = $req->get_param('edges');
                if (is_array($edges)) $cfg['edges'] = $edges;
                update_option(self::CONFIG_OPT, $cfg, false);
                return rest_ensure_response($cfg);
            },
        ]);
    }
}
MAD4B_Component_Dependency_Matrix_V1::boot();
}
