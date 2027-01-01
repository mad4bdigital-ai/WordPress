<?php
/**
 * Reactive Rate Cascade (WooCommerce-like shadow automation)
 * Listens to property-rates / transport-rates changes, identifies affected
 * tour-rates, queues them safely in shadow_queue mode, wakes dynamic cost
 * alerts, and emits `mad4b/rate-cascade/affected` for Control Plane / Bit Flows.
 */
if (!defined('ABSPATH')) {
    exit;
}
require_once __DIR__ . '/mad4b-cruise-rate-generator-v1.php';
require_once __DIR__ . '/mad4b-unit-tier-pricing-bridge-v1.php';
require_once __DIR__ . '/mad4b-self-discovery-enrichment-queue-v1.php';
require_once __DIR__ . '/mad4b-web-enrichment-fetcher-v1.php';
require_once __DIR__ . '/mad4b-cruise-rate-generator-ops-v1.php';
require_once __DIR__ . '/mad4b-ff6-rate-context-bridge-v1.php';
require_once __DIR__ . '/mad4b-season-policy-v1.php';
require_once __DIR__ . '/mad4b-entity-policy-registry-v1.php';
require_once __DIR__ . '/mad4b-tour-rate-field-scoping-v1.php';

if (!class_exists('MAD4B_Reactive_Rate_Cascade_V1', false)) {
    final class MAD4B_Reactive_Rate_Cascade_V1 {
        const QUEUE_OPT  = 'mad4b_reactive_rate_cascade_queue_v1';
        const CONFIG_OPT = 'mad4b_reactive_rate_cascade_config_v1';
        const REST_NS    = 'mad4b-pricing/v1';
        const MAX_QUEUE  = 500;

        public static function boot(): void {
            add_action('save_post_property-rates', [self::class, 'on_rate_saved'], 80, 3);
            add_action('save_post_transport-rates', [self::class, 'on_rate_saved'], 80, 3);
            add_action('transition_post_status', [self::class, 'on_status_transition'], 80, 3);
            add_action('rest_api_init', [self::class, 'register_routes']);
            add_action('mad4b/rate-cascade/affected', static function (): void { self::verification_gate(true, true); }, 90);
            add_action('save_post_tour-rates', [self::class, 'on_tour_rate_saved'], 85, 3);
            foreach (array_keys(self::component_variant_spec()) as $dyn_cpt) {
                add_action('save_post_' . $dyn_cpt, [self::class, 'on_component_variant_saved'], 85, 3);
            }
            add_action('admin_menu', [self::class, 'register_policy_admin_page'], 920);
            add_action('mad4b/rate-cascade/variant-auto-reconcile', static function (int $post_id, string $post_type = ''): void {
                $r = self::auto_reconcile_component_variant($post_id, $post_type);
                if (($r['action'] ?? '') === 'activated' || !empty($r['key_backfilled']) || !empty($r['parent_synced']) || !empty($r['stars_tax_synced'])) {
                    self::verification_gate(true, true);
                }
            }, 10, 2);
            add_action('mad4b/rate-cascade/auto-reconcile', static function (int $tour_rate_id): void {
                $res = self::auto_reconcile_tour_rate($tour_rate_id);
                if (!empty($res['changed'])) {
                    self::verification_gate(true, true);
                }
            }, 10, 1);
            add_action('mad4b/rate-cascade/verification-gate-evaluated', static function (array $receipt): void {
                self::record_bitflows_event('mad4b/rate-cascade/verification-gate-evaluated', $receipt);
            }, 90);
            add_action('mad4b/scp/rate-workflow-awareness', static function (array $alerts_payload): void {
                self::record_bitflows_event('mad4b/scp/rate-workflow-awareness', $alerts_payload);
            }, 90);
            if (function_exists('add_shortcode')) { add_shortcode('mad4b_flow_stages_widget', [self::class, 'render_flow_stages_widget']); }
        }

        public static function config(): array {
            $defaults = [
                'enabled'          => true,
                'mode'             => 'shadow_queue', // shadow_queue | preview_only
                'auto_wake_alerts' => true,
                'emit_hook'                 => true,
                'missing_cost_policy'       => 'continue_non_blocking',
                'missing_cost_resolution'   => 'fallback_chain_or_pending_review',
                'on_missing_cost_emit_hook' => true,
            ];
            $saved = get_option(self::CONFIG_OPT, []);
            return is_array($saved) ? array_merge($defaults, $saved) : $defaults;
        }

        public static function on_status_transition(string $new_status, string $old_status, $post): void {
            if (!$post instanceof WP_Post || $new_status === $old_status) {
                return;
            }
            if (!in_array($post->post_type, ['property-rates', 'transport-rates'], true)) {
                return;
            }
            if (in_array($new_status, ['publish', 'draft'], true)) {
                self::handle_component_change((int) $post->ID, $post->post_type, 'status_' . $old_status . '_to_' . $new_status);
            }
        }

        public static function on_rate_saved(int $post_id, $post, bool $update): void {
            if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
                return;
            }
            if (wp_is_post_revision($post_id) || !$post instanceof WP_Post) {
                return;
            }
            if (!in_array($post->post_type, ['property-rates', 'transport-rates'], true)) {
                return;
            }
            self::handle_component_change($post_id, $post->post_type, $update ? 'updated' : 'created');
        }

        public static function find_affected_tour_rates(int $source_id, string $post_type): array {
            global $wpdb;
            $affected = [];
            if ($post_type === 'property-rates') {
                $prop_id = (int) get_post_meta($source_id, 'property_id', true);
                if ($prop_id <= 0) {
                    $prop_id = (int) get_post_meta($source_id, 'source_post_id', true);
                }
                $like_rate = '%' . $wpdb->esc_like('"' . $source_id . '"') . '%';
                $like_int  = '%' . $wpdb->esc_like('i:' . $source_id . ';') . '%';
                $ids = $wpdb->get_col($wpdb->prepare(
                    "SELECT DISTINCT post_id FROM {$wpdb->postmeta}
                     WHERE meta_key = '_booking_experience_stay_stages_v1'
                       AND (meta_value LIKE %s OR meta_value LIKE %s)",
                    $like_rate, $like_int
                ));
                foreach ((array) $ids as $id) {
                    $affected[(int) $id] = (int) $id;
                }
                if ($prop_id > 0) {
                    $like_prop = '%' . $wpdb->esc_like('i:' . $prop_id . ';') . '%';
                    $like_pstr = '%' . $wpdb->esc_like('"' . $prop_id . '"') . '%';
                    $pids = $wpdb->get_col($wpdb->prepare(
                        "SELECT DISTINCT post_id FROM {$wpdb->postmeta}
                         WHERE meta_key IN ('_booking_experience_stay_stages_v1','rate_properties','related_property_ids')
                           AND (meta_value LIKE %s OR meta_value LIKE %s)",
                        $like_prop, $like_pstr
                    ));
                    foreach ((array) $pids as $id) {
                        $affected[(int) $id] = (int) $id;
                    }
                }
            } elseif ($post_type === 'transport-rates') {
                $trans_id = (int) get_post_meta($source_id, 'source_post_id', true);
                $like_t   = '%' . $wpdb->esc_like((string) ($trans_id > 0 ? $trans_id : $source_id)) . '%';
                $ids      = $wpdb->get_col($wpdb->prepare(
                    "SELECT DISTINCT post_id FROM {$wpdb->postmeta}
                     WHERE meta_key IN ('transport_stages','_mad4b_transport_stages_v1','related_transport_ids')
                       AND meta_value LIKE %s",
                    $like_t
                ));
                foreach ((array) $ids as $id) {
                    if (get_post_type((int) $id) === 'tour-rates') {
                        $affected[(int) $id] = (int) $id;
                    }
                }
            }
            return array_values(array_filter($affected, static fn(int $id): bool => get_post_type($id) === 'tour-rates'));
        }

        public static function handle_component_change(int $source_id, string $post_type, string $reason = 'updated'): array {
            $cfg = self::config();
            if (empty($cfg['enabled'])) {
                return ['status' => 'disabled', 'source_id' => $source_id];
            }
            $affected = self::find_affected_tour_rates($source_id, $post_type);
            $now      = gmdate('c');
            $entry    = [
                'event_key'          => $post_type . ':' . $source_id,
                'source_id'          => $source_id,
                'source_type'        => $post_type,
                'canonical_key'      => (string) (get_post_meta($source_id, $post_type === 'transport-rates' ? 'rate_code' : '_mad4b_canonical_key', true)),
                'reason'             => sanitize_key($reason),
                'mode'               => (string) $cfg['mode'],
                'affected_tour_rates'=> $affected,
                'affected_count'     => count($affected),
                'status'             => 'queued_for_review',
                'queued_at'          => $now,
            ];

            $queue = get_option(self::QUEUE_OPT, []);
            if (!is_array($queue)) {
                $queue = [];
            }
            $queue[$entry['event_key']] = $entry;
            if (count($queue) > self::MAX_QUEUE) {
                $queue = array_slice($queue, -self::MAX_QUEUE, null, true);
            }
            update_option(self::QUEUE_OPT, $queue, false);

            if (!empty($cfg['auto_wake_alerts']) && class_exists('MAD4B_Dynamic_Cost_Alerts_V1', false) && method_exists('MAD4B_Dynamic_Cost_Alerts_V1', 'wake')) {
                try {
                    MAD4B_Dynamic_Cost_Alerts_V1::wake();
                } catch (Throwable $e) {
                    error_log('MAD4B cascade wake deferred: ' . get_class($e));
                }
            }
            if (!empty($cfg['emit_hook'])) {
                do_action('mad4b/rate-cascade/affected', $entry);
            }
            return $entry;
        }

        public static function status(): array {
            $queue = get_option(self::QUEUE_OPT, []);
            $queue = is_array($queue) ? $queue : [];
            return [
                'contract'     => 'mad4b.reactive-rate-cascade.v1',
                'config'       => self::config(),
                'queued_count' => count($queue),
                'recent'       => array_slice(array_values($queue), -10),
            ];
        }

        public static function get_flow_stages(): array {
            $count_pub = static fn(string $cpt): int => post_type_exists($cpt)
                ? (int) (wp_count_posts($cpt)->publish ?? 0)
                : 0;

            $stages = [
                [
                    'key'     => 'component_catalog',
                    'label'   => 'Component Catalog & Canonical Keys',
                    'owner'   => 'mad4b-commerce',
                    'order'   => 10,
                    'status'  => 'ready',
                    'metrics' => [
                        'tours'           => $count_pub('tours-and-activities'),
                        'properties'      => $count_pub('properties'),
                        'transportations' => $count_pub('transportations'),
                    ],
                    'widget_type' => 'stage_card',
                ],
                [
                    'key'     => 'component_rates',
                    'label'   => 'Component Rates (Property & Transport)',
                    'owner'   => 'mad4b-commerce',
                    'order'   => 20,
                    'status'  => 'ready',
                    'metrics' => [
                        'property_rates'  => $count_pub('property-rates'),
                        'transport_rates' => $count_pub('transport-rates'),
                    ],
                    'widget_type' => 'stage_card',
                ],
                [
                    'key'     => 'tour_rate_authoring',
                    'label'   => 'Tour Rates Authoring & Guide Inclusion',
                    'owner'   => 'mad4b-commerce',
                    'order'   => 30,
                    'status'  => 'ready',
                    'metrics' => [
                        'tour_rates_publish' => $count_pub('tour-rates'),
                        'tour_rates_draft'   => post_type_exists('tour-rates') ? (int) (wp_count_posts('tour-rates')->draft ?? 0) : 0,
                    ],
                    'widget_type' => 'stage_card',
                ],
                [
                    'key'     => 'reactive_cascade',
                    'label'   => 'Reactive Cascade (Shadow Queue)',
                    'owner'   => 'mad4b-commerce',
                    'order'   => 40,
                    'status'  => !empty(self::config()['enabled']) ? 'active' : 'paused',
                    'metrics' => [
                        'mode'         => (string) (self::config()['mode'] ?? 'shadow_queue'),
                        'queued_count' => count((array) get_option(self::QUEUE_OPT, [])),
                    ],
                    'widget_type' => 'stage_card',
                ],
                [
                    'key'     => 'control_plane_alerts',
                    'label'   => 'Control Plane Readiness & Ops Alerts',
                    'owner'   => 'mad4b-site-control-plane',
                    'order'   => 50,
                    'status'  => class_exists('MAD4B_SCP_Content_Readiness_Alerts', false) ? 'connected' : 'missing',
                    'metrics' => [
                        'readiness_issues' => class_exists('MAD4B_SCP_Content_Readiness_Alerts', false)
                            ? count((array) get_option(MAD4B_SCP_Content_Readiness_Alerts::STORE, []))
                            : 0,
                    ],
                    'widget_type' => 'stage_card',
                ],
                [
                    'key'     => 'bitflows_automation',
                    'label'   => 'Bit Flows Visual Automation Bridge',
                    'owner'   => 'bit-pi',
                    'order'   => 60,
                    'status'  => class_exists('MAD4B_SCP_BitFlows_Adapter', false) ? 'connected' : 'standby',
                    'metrics' => [
                        'adapter_loaded' => class_exists('MAD4B_SCP_BitFlows_Adapter', false),
                    ],
                    'widget_type' => 'stage_card',
                ],
            ];

            // Dynamically discover any CPT registered in mad4b_sheet_sync_config_v1 (future addons included).
            $dyn_cfg = get_option('mad4b_sheet_sync_config_v1', []);
            if (is_array($dyn_cfg)) {
                $ord = 100;
                foreach ($dyn_cfg as $cpt => $cfg) {
                    if (in_array($cpt, ['transportations', 'transport-rates'], true) || !post_type_exists((string) $cpt)) {
                        continue;
                    }
                    $stages[] = [
                        'key'         => 'addon_cpt_' . sanitize_key((string) $cpt),
                        'label'       => 'Dynamic Addon CPT: ' . (string) $cpt,
                        'owner'       => 'dynamic_sheet_sync',
                        'order'       => $ord++,
                        'status'      => !empty($cfg['sheet_id']) ? 'configured' : 'awaiting_sheet_tab',
                        'metrics'     => ['publish_count' => $count_pub((string) $cpt)],
                        'widget_type' => 'addon_stage_card',
                    ];
                }
            }

            /** Allow any future addon/plugin to register custom Flow Stage widgets dynamically. */
            $stages = (array) apply_filters('mad4b/rate-cascade/flow-stages', $stages);
            usort($stages, static fn($a, $b): int => ((int) ($a['order'] ?? 999)) <=> ((int) ($b['order'] ?? 999)));
            return $stages;
        }

        public static function render_flow_stages_widget($atts = []): string {
            $stages = self::get_flow_stages();
            $out = '<div class="mad4b-flow-stages-widget" style="display:grid;grid-template-columns:repeat(auto-fill,minmax(240px,1fr));gap:12px;">';
            foreach ($stages as $st) {
                $label  = esc_html((string) ($st['label'] ?? $st['key'] ?? 'Stage'));
                $status = esc_html((string) ($st['status'] ?? 'unknown'));
                $owner  = esc_html((string) ($st['owner'] ?? 'core'));
                $meta   = '';
                foreach ((array) ($st['metrics'] ?? []) as $mk => $mv) {
                    $val   = is_bool($mv) ? ($mv ? 'yes' : 'no') : (string) $mv;
                    $meta .= '<div>' . esc_html((string) $mk) . ': <strong>' . esc_html($val) . '</strong></div>';
                }
                $out .= '<div style="border:1px solid #cbd5e1;border-radius:8px;padding:12px;background:#fff;">'
                    . '<div style="font-size:13px;font-weight:700;color:#0f2e4a;">' . $label . '</div>'
                    . '<div style="font-size:11px;color:#475569;margin:4px 0;">owner: <code>' . $owner . '</code> · status: <strong>' . $status . '</strong></div>'
                    . '<div style="font-size:12px;color:#1e293b;">' . $meta . '</div>'
                    . '</div>';
            }
            $out .= '</div>';
            return $out;
        }

        public static function integrity_check(): array {
            $rates = get_posts([
                'post_type'      => 'tour-rates',
                'post_status'    => 'publish',
                'posts_per_page' => -1,
                'fields'         => 'ids',
            ]);
            $issues = [
                'non_property_ref'     => [],
                'missing_canonical_key'=> [],
            ];
            foreach ($rates as $rid) {
                $raw_props = get_post_meta((int) $rid, 'related_properties_id', true);
                $props = is_array($raw_props)
                    ? $raw_props
                    : (is_scalar($raw_props) && trim((string) $raw_props) !== ''
                        ? preg_split('/[,|]/', (string) $raw_props)
                        : []);
                if (!$props) {
                    continue;
                }
                foreach ($props as $raw_pid) {
                    $pid = (int) $raw_pid;
                    if ($pid <= 0) {
                        continue;
                    }
                    $pt = (string) get_post_type($pid);
                    if ($pt !== 'properties') {
                        $issues['non_property_ref'][] = [
                            'rate_id'     => (int) $rid,
                            'object_id'   => $pid,
                            'object_type' => $pt ?: 'missing',
                        ];
                    } elseif ('' === trim((string) get_post_meta($pid, '_mad4b_canonical_key', true))) {
                        $issues['missing_canonical_key'][] = [
                            'rate_id'     => (int) $rid,
                            'property_id' => $pid,
                        ];
                    }
                }
            }
            return [
                'contract' => 'mad4b.rate-integrity-check.v1',
                'scanned_rates' => count($rates),
                'counts' => [
                    'non_property_ref'      => count($issues['non_property_ref']),
                    'missing_canonical_key' => count($issues['missing_canonical_key']),
                ],
                'issues' => $issues,
            ];
        }

        public static function continuity_status(): array {
            $cfg = self::config();
            $pending_props = [];
            $blocked_count = 0;
            $missing_alerts = 0;
            if (class_exists('MAD4B_Package_Ops_Control_V1', false) && method_exists('MAD4B_Package_Ops_Control_V1', 'alerts')) {
                $all = MAD4B_Package_Ops_Control_V1::alerts();
                foreach (($all['alerts'] ?? []) as $a) {
                    if (($a['code'] ?? '') !== 'displayed_item_missing_cost') {
                        continue;
                    }
                    $missing_alerts++;
                    if (!empty($a['blocks_display'])) {
                        $blocked_count++;
                    }
                    $pid = (int) ($a['property_id'] ?? 0);
                    if ($pid <= 0) {
                        continue;
                    }
                    if (!isset($pending_props[$pid])) {
                        $pending_props[$pid] = [
                            'property_id'   => $pid,
                            'canonical_key' => (string) get_post_meta($pid, '_mad4b_canonical_key', true),
                            'title'         => html_entity_decode((string) ($a['title'] ?? get_the_title($pid)), ENT_QUOTES, 'UTF-8'),
                            'status'        => 'pending_supplier_cost',
                            'alerts_count'  => 0,
                        ];
                    }
                    $pending_props[$pid]['alerts_count']++;
                }
            }
            uasort($pending_props, static fn($x, $y): int => $y['alerts_count'] <=> $x['alerts_count']);
            $comp = get_option('mad4b_tour_cost_composition_v1', []);
            $summary = [
                'contract'                 => 'mad4b.continuity-policy.v1',
                'missing_cost_policy'      => (string) ($cfg['missing_cost_policy'] ?? 'continue_non_blocking'),
                'missing_cost_resolution'  => (string) ($cfg['missing_cost_resolution'] ?? 'fallback_chain_or_pending_review'),
                'composition_fallback'     => (string) (is_array($comp) ? ($comp['fallback_policy'] ?? 'next_valid_chain') : 'next_valid_chain'),
                'workflow_halted'          => ($blocked_count > 0 && ($cfg['missing_cost_policy'] ?? '') === 'strict_block'),
                'missing_cost_alerts'      => $missing_alerts,
                'blocking_items'           => $blocked_count,
                'pending_unique_props'     => count($pending_props),
                'procurement_queue'        => array_values($pending_props),
                'checked_at'               => gmdate('c'),
            ];
            if (!empty($cfg['on_missing_cost_emit_hook']) && $missing_alerts > 0) {
                do_action('mad4b/rate-cascade/missing-cost-continuity', $summary);
            }
            return $summary;
        }

        public static function verification_gate(bool $persist = true, bool $sync_scp = true): array {
            static $running = false;
            if ($running) {
                return ['status' => 'skipped_reentrant'];
            }
            $running = true;
            try {
                $integrity = self::integrity_check();
                $int_counts = is_array($integrity['counts'] ?? null) ? $integrity['counts'] : [];
                $non_prop = (int) ($int_counts['non_property_ref'] ?? 0);
                $missing_key = (int) ($int_counts['missing_canonical_key'] ?? 0);

                $continuity = self::continuity_status();
                $missing_cost_alerts = (int) ($continuity['missing_cost_alerts'] ?? 0);
                $blocking_cost_items = (int) ($continuity['blocking_items'] ?? 0);
                $unique_props = (int) ($continuity['pending_unique_props'] ?? 0);

                $alert_counts = [];
                $alert_messages = [];
                if (class_exists('MAD4B_Package_Ops_Control_V1') && method_exists('MAD4B_Package_Ops_Control_V1', 'alerts')) {
                    $a = MAD4B_Package_Ops_Control_V1::alerts();
                    $items = $a['alerts'] ?? ($a['items'] ?? []);
                    foreach ($items as $it) {
                        $t = (string) ($it['type'] ?? ($it['code'] ?? 'unknown'));
                        $alert_counts[$t] = ($alert_counts[$t] ?? 0) + 1;
                        if (!isset($alert_messages[$t])) {
                            $alert_messages[$t] = (string) ($it['message'] ?? ($it['detail'] ?? ''));
                        }
                    }
                }

                $out_of_sync = (int) ($alert_counts['rate_properties_out_of_sync'] ?? 0);
                $cat_mismatch = (int) ($alert_counts['stage_category_mismatch'] ?? 0);
                $unpriced_transport = (int) ($alert_counts['transport_rate_unpriced_pending_review'] ?? 0);
                $wpml_rate_gap = (int) ($alert_counts['wpml_tour_rates_parity_gap'] ?? 0);
                $wpml_tpl_gap = (int) ($alert_counts['wpml_templates_parity_gap'] ?? 0);

                $queue = get_option('mad4b_reactive_rate_cascade_queue_v1', []);
                if (!is_array($queue)) {
                    $queue = [];
                }
                $real_queue = array_filter($queue, static fn($row): bool => is_array($row) && (($row['reason'] ?? '') !== 'smoke_test'));
                $smoke_queue = count($queue) - count($real_queue);

                $checks = [
                    'canonical_keys_and_refs' => [
                        'status' => ($non_prop === 0 && $missing_key === 0) ? 'pass' : 'blocked',
                        'blocking' => true,
                        'non_property_ref' => $non_prop,
                        'missing_canonical_key' => $missing_key,
                        'scanned_rates' => (int) ($integrity['scanned_rates'] ?? 0),
                    ],
                    'rate_properties_sync' => [
                        'status' => ($out_of_sync === 0) ? 'pass' : 'blocked',
                        'blocking' => true,
                        'out_of_sync_count' => $out_of_sync,
                    ],
                    'stage_category_alignment' => [
                        'status' => ($cat_mismatch === 0) ? 'pass' : 'blocked',
                        'blocking' => true,
                        'mismatch_count' => $cat_mismatch,
                    ],
                    'continuity_missing_cost' => [
                        'status' => ($blocking_cost_items > 0) ? 'blocked' : ($missing_cost_alerts > 0 ? 'warning' : 'pass'),
                        'blocking' => ($blocking_cost_items > 0),
                        'policy' => (string) ($continuity['missing_cost_policy'] ?? 'continue_non_blocking'),
                        'missing_cost_alerts' => $missing_cost_alerts,
                        'pending_unique_props' => $unique_props,
                        'workflow_halted' => (bool) ($continuity['workflow_halted'] ?? false),
                    ],
                    'transport_rate_pricing_review' => [
                        'status' => ($unpriced_transport > 0) ? 'warning' : 'pass',
                        'blocking' => false,
                        'policy' => (string) ($continuity['missing_cost_policy'] ?? 'continue_non_blocking'),
                        'workflow_halted' => false,
                        'count' => $unpriced_transport,
                        'message' => $alert_messages['transport_rate_unpriced_pending_review'] ?? '',
                    ],
                    'cascade_queue_clean' => [
                        'status' => (count($real_queue) > 0) ? 'warning' : 'pass',
                        'blocking' => false,
                        'pending_real_items' => count($real_queue),
                        'stale_smoke_items' => $smoke_queue,
                    ],
                    'cruise_tour_rate_coverage' => (class_exists('MAD4B_Cruise_Rate_Generator_Ops_V1') ? (static function (): array {
                        $cov = MAD4B_Cruise_Rate_Generator_Ops_V1::coverage();
                        $miss = (int) ($cov['essential_missing_total'] ?? 0);
                        return [
                            'status' => ($miss > 0) ? 'warning' : 'pass',
                            'blocking' => false,
                            'policy' => 'continue_non_blocking',
                            'workflow_halted' => false,
                            'cruise_tours_en' => (int) $cov['cruise_tours_en'],
                            'essential_expected' => (int) $cov['essential_expected_total'],
                            'essential_existing' => (int) $cov['essential_existing_total'],
                            'essential_missing' => $miss,
                            'advanced_expected' => (int) $cov['advanced_expected_total'],
                            'advanced_existing' => (int) $cov['advanced_existing_total'],
                            'generator_mode' => (string) $cov['mode'],
                        ];
                    })() : ['status' => 'pass', 'blocking' => false]),
                    'wpml_parity' => [
                        'status' => ($wpml_rate_gap > 0 || $wpml_tpl_gap > 0) ? 'warning' : 'pass',
                        'blocking' => false,
                        'tour_rates_gap_alert' => $wpml_rate_gap,
                        'templates_gap_alert' => $wpml_tpl_gap,
                    ],
                ];

                $blockers = [];
                $warnings = [];
                foreach ($checks as $key => $c) {
                    if (($c['status'] ?? '') === 'blocked') {
                        $blockers[] = $key;
                    } elseif (($c['status'] ?? '') === 'warning') {
                        $warnings[] = $key;
                    }
                }

                $verdict = !empty($blockers) ? 'blocked' : (!empty($warnings) ? 'pass_with_warnings' : 'pass');
                $receipt = [
                    'contract' => 'mad4b.rate-verification-gate.v1',
                    'verdict' => $verdict,
                    'can_continue' => ($verdict !== 'blocked'),
                    'blockers_count' => count($blockers),
                    'warnings_count' => count($warnings),
                    'blockers' => $blockers,
                    'warnings' => $warnings,
                    'checks' => $checks,
                    'total_ops_alerts' => array_sum($alert_counts),
                    'alerts_by_type' => $alert_counts,
                    'checked_at' => gmdate('c'),
                ];

                if ($persist) {
                    update_option('mad4b_rate_workflow_last_receipt_v1', $receipt, false);
                }
                if ($sync_scp) {
                    $receipt['control_plane_awareness'] = self::sync_control_plane_awareness($receipt);
                }
                do_action('mad4b/rate-cascade/verification-gate-evaluated', $receipt);
                return $receipt;
            } finally {
                $running = false;
            }
        }

        public static function sync_control_plane_awareness(array $gate_receipt = []): array {
            if (empty($gate_receipt)) {
                $gate_receipt = get_option('mad4b_rate_workflow_last_receipt_v1', []);
                if (!is_array($gate_receipt) || empty($gate_receipt)) {
                    $gate_receipt = self::verification_gate(true, false);
                }
            }

            $alerts_payload = [
                'contract' => 'mad4b.scp-rate-workflow-alerts.v1',
                'source' => 'mad4b-reactive-rate-cascade-v1',
                'verdict' => (string) ($gate_receipt['verdict'] ?? 'unknown'),
                'can_continue' => (bool) ($gate_receipt['can_continue'] ?? true),
                'blockers_count' => (int) ($gate_receipt['blockers_count'] ?? 0),
                'warnings_count' => (int) ($gate_receipt['warnings_count'] ?? 0),
                'blockers' => $gate_receipt['blockers'] ?? [],
                'warnings' => $gate_receipt['warnings'] ?? [],
                'total_ops_alerts' => (int) ($gate_receipt['total_ops_alerts'] ?? 0),
                'alerts_by_type' => $gate_receipt['alerts_by_type'] ?? [],
                'synced_at' => gmdate('c'),
            ];
            update_option('mad4b_scp_rate_workflow_alerts_v1', $alerts_payload, false);

            $jobs_log = get_option('mad4b_scp_rate_workflow_jobs_v1', []);
            if (!is_array($jobs_log)) {
                $jobs_log = [];
            }
            $job_entry = [
                'job_id' => 'rate-gate-' . gmdate('YmdHis'),
                'type' => 'rate_verification_gate',
                'verdict' => $alerts_payload['verdict'],
                'blockers_count' => $alerts_payload['blockers_count'],
                'warnings_count' => $alerts_payload['warnings_count'],
                'can_continue' => $alerts_payload['can_continue'],
                'recorded_at' => $alerts_payload['synced_at'],
            ];
            array_unshift($jobs_log, $job_entry);
            $jobs_log = array_slice($jobs_log, 0, 25);
            update_option('mad4b_scp_rate_workflow_jobs_v1', $jobs_log, false);

            $scp_classes = [
                'content_readiness_alerts' => class_exists('MAD4B_SCP_Content_Readiness_Alerts'),
                'content_jobs' => class_exists('MAD4B_SCP_Content_Jobs'),
                'readiness_event_automation' => class_exists('MAD4B_SCP_Readiness_Event_Automation'),
            ];
            $awareness = [
                'contract' => 'mad4b.scp-awareness-sync.v1',
                'alerts_option' => 'mad4b_scp_rate_workflow_alerts_v1',
                'jobs_option' => 'mad4b_scp_rate_workflow_jobs_v1',
                'jobs_retained' => count($jobs_log),
                'latest_job_id' => $job_entry['job_id'],
                'scp_classes_detected' => $scp_classes,
                'synced_at' => $alerts_payload['synced_at'],
            ];
            do_action('mad4b/scp/rate-workflow-awareness', $alerts_payload, $job_entry);
            return $awareness;
        }

        public static function record_bitflows_event(string $hook_name, array $payload): void {
            $cfg = get_option('mad4b_rate_bitflows_bridge_v1', []);
            if (!is_array($cfg) || empty($cfg['enabled'])) {
                return;
            }
            $max = max(10, min(200, (int) ($cfg['max_events'] ?? 50)));
            $events = get_option('mad4b_rate_bitflows_events_v1', []);
            if (!is_array($events)) {
                $events = [];
            }
            $entry = [
                'event_id'       => 'bf-' . gmdate('YmdHis') . '-' . substr(md5($hook_name . microtime(true)), 0, 6),
                'hook'           => $hook_name,
                'target_flow_id' => (int) ($cfg['target_flow_id'] ?? 3),
                'mode'           => (string) ($cfg['mode'] ?? 'shadow_event_log'),
                'verdict'        => (string) ($payload['verdict'] ?? ''),
                'can_continue'   => isset($payload['can_continue']) ? (bool) $payload['can_continue'] : null,
                'blockers_count' => isset($payload['blockers_count']) ? (int) $payload['blockers_count'] : null,
                'warnings_count' => isset($payload['warnings_count']) ? (int) $payload['warnings_count'] : null,
                'recorded_at'    => gmdate('c'),
            ];
            array_unshift($events, $entry);
            $events = array_slice($events, 0, $max);
            update_option('mad4b_rate_bitflows_events_v1', $events, false);
        }

        public static function bitflows_bridge_status(): array {
            global $wpdb;
            $cfg = get_option('mad4b_rate_bitflows_bridge_v1', []);
            $events = get_option('mad4b_rate_bitflows_events_v1', []);
            $flow_id = (int) ($cfg['target_flow_id'] ?? 3);
            $flow_row = null;
            $table = $wpdb->prefix . 'bit_pi_flows';
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table) {
                $flow_row = $wpdb->get_row($wpdb->prepare("SELECT id, title, is_active FROM `$table` WHERE id = %d", $flow_id), ARRAY_A);
            }
            return [
                'contract'      => 'mad4b.bitflows-rate-bridge.v1',
                'config'        => is_array($cfg) ? $cfg : [],
                'target_flow'   => $flow_row,
                'events_count'  => is_array($events) ? count($events) : 0,
                'recent_events' => is_array($events) ? array_slice($events, 0, 10) : [],
            ];
        }

        public static function auto_reconcile_tour_rate(int $tour_rate_id): array {
            if ($tour_rate_id <= 0 || get_post_type($tour_rate_id) !== 'tour-rates') {
                return ['tour_rate_id' => $tour_rate_id, 'status' => 'skipped_invalid_rate'];
            }
            $changes = ['transport_links' => [], 'hotels_activated' => [], 'skipped_unpriced_components' => []];

            // 1. Auto-link empty sleeper train stages using canonical existing train posts
            $stages = get_post_meta($tour_rate_id, '_booking_experience_stay_stages_v1', true);
            $stages_changed = false;
            if (is_array($stages) && !empty($stages)) {
                $train_map = [
                    'sleeper_train_1' => 54552, // Sleeping Train No.86 (Cairo - Aswan)
                    'sleeper_train_2' => 54553, // Sleeping Train No.87 (Aswan - Cairo)
                ];
                $backup = get_post_meta($tour_rate_id, '_mad4b_stay_stages_backup_20261228', true);
                foreach ($stages as $idx => $st) {
                    if (!is_array($st)) { continue; }
                    $key = (string) ($st['key'] ?? '');
                    if (!isset($train_map[$key])) { continue; }
                    $tids = $st['transport_ids'] ?? [];
                    if (!empty($tids)) { continue; }
                    $tid = (int) $train_map[$key];
                    if (get_post_status($tid) !== 'publish') { continue; }
                    if (empty($backup)) {
                        update_post_meta($tour_rate_id, '_mad4b_stay_stages_backup_20261228', [
                            'stages' => $stages,
                            'saved_at' => gmdate('c'),
                        ]);
                        $backup = true;
                    }
                    $stages[$idx]['transport_ids'] = [$tid];
                    $changes['transport_links'][$key] = $tid;
                    $stages_changed = true;
                }
                if ($stages_changed) {
                    update_post_meta($tour_rate_id, '_booking_experience_stay_stages_v1', $stages);
                }
            }

            // 2. Auto-activate prop_puplic=1 ONLY for linked properties that are BOTH q=1 AND direct_cost_only
            $rp = get_post_meta($tour_rate_id, 'related_properties_id', true);
            $prop_ids = is_array($rp) ? array_map('intval', $rp) : (is_numeric($rp) ? [(int) $rp] : []);
            if (is_array($stages)) {
                foreach ($stages as $st) {
                    foreach ((array) ($st['properties'] ?? []) as $sp) {
                        $prop_ids[] = (int) $sp;
                    }
                }
            }
            $prop_ids = array_values(array_unique(array_filter($prop_ids)));

            if (class_exists('MAD4B_Package_Ops_Control_V1')) {
                foreach ($prop_ids as $pid) {
                    if (get_post_status($pid) !== 'publish') { continue; }
                    $pf = MAD4B_Package_Ops_Control_V1::component_price_cost_profile($pid, 'properties');
                    $mode = (string) ($pf['pricing_presence_mode'] ?? '');
                    $q = (string) get_post_meta($pid, 'prop_use_in_tour_rate_generation', true);
                    $pub = get_post_meta($pid, 'prop_puplic', true);
                    if ($mode === 'direct_cost_only' && $q === '1' && ($pub === '' || $pub === false || $pub === null)) {
                        update_post_meta($pid, '_mad4b_prop_puplic_auto_backup_20261228', [
                            'old_value' => $pub,
                            'reason' => 'event_auto_reconcile_q1_direct_cost',
                            'source_rate_id' => $tour_rate_id,
                            'updated_at' => gmdate('c'),
                        ]);
                        update_post_meta($pid, 'prop_puplic', '1');
                        $changes['hotels_activated'][] = $pid;
                    } elseif ($mode !== 'direct_cost_only') {
                        $changes['skipped_unpriced_components'][] = ['id' => $pid, 'mode' => $mode, 'q' => $q];
                    }
                }
            }

            $receipt = [
                'contract' => 'mad4b.event-auto-reconcile.v1',
                'tour_rate_id' => $tour_rate_id,
                'changed' => ($stages_changed || !empty($changes['hotels_activated'])),
                'changes' => $changes,
                'reconciled_at' => gmdate('c'),
            ];
            do_action('mad4b/rate-cascade/auto-reconciled', $receipt);
            return $receipt;
        }

        public static function on_tour_rate_saved(int $post_id, $post, bool $update): void {
            if (wp_is_post_revision($post_id) || wp_is_post_autosave($post_id)) { return; }
            if (get_post_status($post_id) !== 'publish') { return; }
            static $guard = [];
            if (!empty($guard[$post_id])) { return; }
            $guard[$post_id] = true;
            try {
                $res = self::auto_reconcile_tour_rate($post_id);
                if (!empty($res['changed'])) {
                    self::verification_gate(true, true);
                }
            } finally {
                unset($guard[$post_id]);
            }
        }

        public static function component_variant_spec(): array {
            $specs = [
                'properties' => [
                    'pub_meta'    => 'prop_puplic',
                    'backup_meta' => '_mad4b_prop_puplic_auto_backup_20261228',
                    'key_prefix'  => 'PROP-',
                    'require_q1'  => true,
                    'q_meta'      => 'prop_use_in_tour_rate_generation',
                    'source'      => 'core',
                ],
                'units' => [
                    'pub_meta'    => 'unit_is_public',
                    'backup_meta' => '_mad4b_unit_is_public_auto_backup_20261228',
                    'key_prefix'  => 'UNIT-',
                    'require_q1'  => false,
                    'q_meta'      => '',
                    'source'      => 'core',
                ],
                'transportations' => [
                    'pub_meta'    => 'trans_is_puplic',
                    'backup_meta' => '_mad4b_trans_is_puplic_auto_backup_20261228',
                    'key_prefix'  => 'TRANS-',
                    'require_q1'  => false,
                    'q_meta'      => '',
                    'source'      => 'core',
                ],
            ];

            // Auto-discover dynamic CPTs from DB registry (mad4b_sheet_sync_config_v1).
            $discovered = [];
            $sheet_cfg = get_option('mad4b_sheet_sync_config_v1', []);
            if (is_array($sheet_cfg)) {
                foreach (array_keys($sheet_cfg) as $cpt) {
                    $cpt = sanitize_key((string) $cpt);
                    if ($cpt !== '' && $cpt !== 'transport-rates' && !isset($specs[$cpt])) {
                        $discovered[$cpt] = 'mad4b_sheet_sync_config_v1';
                    }
                }
            }
            foreach (['shared-vehicle-lines', 'guides', 'transport-com'] as $extra_cpt) {
                if (!isset($specs[$extra_cpt]) && !isset($discovered[$extra_cpt]) && function_exists('post_type_exists') && post_type_exists($extra_cpt)) {
                    $discovered[$extra_cpt] = 'auto_discovered_cpt';
                }
            }
            foreach ($discovered as $cpt => $src) {
                $prefix = strtoupper(str_replace('-', '_', $cpt));
                $parts  = explode('_', $prefix);
                $short  = ($parts[0] === 'TRAVEL' && isset($parts[1])) ? $parts[1] : $parts[0];
                $specs[$cpt] = [
                    'pub_meta'    => 'is_public',
                    'backup_meta' => '_mad4b_' . $cpt . '_pub_auto_backup',
                    'key_prefix'  => substr($short, 0, 8) . '-',
                    'require_q1'  => false,
                    'q_meta'      => '',
                    'source'      => $src,
                ];
            }
            return $specs;
        }

        public static function register_policy_admin_page(): void {
            add_submenu_page(
                'mad4b-pricing-workspace',
                'Workflow & Policies',
                'Workflow & Policies',
                'manage_options',
                'mad4b-rate-workflow-policies',
                [self::class, 'render_policy_admin_page']
            );
        }

        public static function render_policy_admin_page(): void {
            if (!current_user_can('manage_options')) { return; }
            $notice = '';
            if (isset($_POST['mad4b_policy_nonce']) && wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['mad4b_policy_nonce'])), 'mad4b_save_rate_policies')) {
                if (!empty($_POST['mad4b_run_gate_now'])) {
                    self::verification_gate(true, true);
                    $notice = 'Verification gate executed and receipt updated.';
                } else {
                    $cfg = self::config();
                    $cfg['enabled']             = !empty($_POST['enabled']);
                    $cfg['mode']                = in_array($_POST['mode'] ?? '', ['shadow_queue', 'preview_only'], true) ? $_POST['mode'] : 'shadow_queue';
                    $cfg['missing_cost_policy'] = in_array($_POST['missing_cost_policy'] ?? '', ['continue_non_blocking', 'strict_block'], true) ? $_POST['missing_cost_policy'] : 'continue_non_blocking';
                    $cfg['auto_wake_alerts']    = !empty($_POST['auto_wake_alerts']);
                    $cfg['emit_hook']           = !empty($_POST['emit_hook']);
                    update_option(self::CONFIG_OPT, $cfg, false);
                    self::verification_gate(true, true);
                    $notice = 'Policy saved and verification gate refreshed.';
                }
            }
            $cfg   = self::config();
            $specs = self::component_variant_spec();
            $gate  = get_option('mad4b_rate_workflow_last_receipt_v1', []);
            echo '<div class="wrap"><h1>Rate Workflow &amp; Continuity Policies</h1>';
            if ($notice !== '') { echo '<div class="notice notice-success is-dismissible"><p>' . esc_html($notice) . '</p></div>'; }
            echo '<form method="post">';
            wp_nonce_field('mad4b_save_rate_policies', 'mad4b_policy_nonce');
            echo '<table class="form-table">';
            echo '<tr><th>Cascade Enabled</th><td><label><input type="checkbox" name="enabled" value="1" ' . checked(!empty($cfg['enabled']), true, false) . '> Active</label></td></tr>';
            echo '<tr><th>Cascade Mode</th><td><select name="mode"><option value="shadow_queue" ' . selected($cfg['mode'], 'shadow_queue', false) . '>shadow_queue</option><option value="preview_only" ' . selected($cfg['mode'], 'preview_only', false) . '>preview_only</option></select></td></tr>';
            echo '<tr><th>Missing Cost Policy</th><td><select name="missing_cost_policy"><option value="continue_non_blocking" ' . selected($cfg['missing_cost_policy'], 'continue_non_blocking', false) . '>continue_non_blocking</option><option value="strict_block" ' . selected($cfg['missing_cost_policy'], 'strict_block', false) . '>strict_block</option></select></td></tr>';
            echo '<tr><th>Auto Wake Alerts</th><td><label><input type="checkbox" name="auto_wake_alerts" value="1" ' . checked(!empty($cfg['auto_wake_alerts']), true, false) . '> Enabled</label></td></tr>';
            echo '<tr><th>Emit Event Hooks</th><td><label><input type="checkbox" name="emit_hook" value="1" ' . checked(!empty($cfg['emit_hook']), true, false) . '> Enabled</label></td></tr>';
            echo '</table>';
            submit_button('Save Policy & Re-verify');
            echo ' <button type="submit" name="mad4b_run_gate_now" value="1" class="button">Run Verification Gate Now</button>';
            echo '</form>';
            echo '<h2>Auto-Discovered Component CPT Registry (' . count($specs) . ')</h2><table class="widefat striped"><thead><tr><th>CPT</th><th>Source</th><th>Key Prefix</th><th>Public Meta</th><th>Published</th></tr></thead><tbody>';
            foreach ($specs as $cpt => $s) {
                $cnt = function_exists('wp_count_posts') && post_type_exists($cpt) ? (int) (wp_count_posts($cpt)->publish ?? 0) : 0;
                echo '<tr><td><code>' . esc_html($cpt) . '</code></td><td>' . esc_html((string) ($s['source'] ?? 'core')) . '</td><td><code>' . esc_html((string) $s['key_prefix']) . '</code></td><td><code>' . esc_html((string) $s['pub_meta']) . '</code></td><td>' . $cnt . '</td></tr>';
            }
            echo '</tbody></table>';
            if (class_exists('MAD4B_Cruise_Rate_Generator_V1') && class_exists('MAD4B_Cruise_Rate_Generator_Ops_V1')) {
                $ccfg = MAD4B_Cruise_Rate_Generator_V1::config();
                $cmsg = '';
                if (isset($_POST['mad4b_cruise_gen_nonce']) && wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['mad4b_cruise_gen_nonce'])), 'mad4b_cruise_rate_gen')) {
                    $nm = in_array($_POST['cruise_gen_mode'] ?? '', ['essential', 'advanced_schedule'], true) ? $_POST['cruise_gen_mode'] : 'essential';
                    $ccfg['enabled'] = !empty($_POST['cruise_gen_enabled']);
                    $ccfg['mode'] = $nm;
                    $ccfg['stop_sale_pending_contract'] = !empty($_POST['cruise_stop_sale_guard']);
                    update_option(MAD4B_Cruise_Rate_Generator_V1::CONFIG_OPT, $ccfg, false);
                    if (!empty($_POST['mad4b_cruise_apply_now'])) {
                        $gr = MAD4B_Cruise_Rate_Generator_Ops_V1::apply(0, $nm, false, true);
                        $cmsg = sprintf('Generated %d new cruise tour-rates (skipped %d existing) in %s mode.', (int) $gr['created_count'], (int) $gr['skipped_existing_count'], $nm);
                    } else {
                        $cmsg = 'Cruise rate generator policy saved.';
                    }
                }
                $cov = MAD4B_Cruise_Rate_Generator_Ops_V1::coverage();
                echo '<hr style="margin:24px 0;"><h2>Cruise Tour Rate Generator (<code>tour_mode = cruise_tour</code>)</h2>';
                if ($cmsg !== '') { echo '<div class="notice notice-info is-dismissible"><p>' . esc_html($cmsg) . '</p></div>'; }
                echo '<form method="post">';
                wp_nonce_field('mad4b_cruise_rate_gen', 'mad4b_cruise_gen_nonce');
                echo '<table class="form-table">';
                echo '<tr><th>Generator Enabled</th><td><label><input type="checkbox" name="cruise_gen_enabled" value="1" ' . checked(!empty($ccfg['enabled']), true, false) . '> Active</label></td></tr>';
                echo '<tr><th>Matrix Mode</th><td><select name="cruise_gen_mode"><option value="essential" ' . selected($ccfg['mode'], 'essential', false) . '>essential (Season x Program x Package)</option><option value="advanced_schedule" ' . selected($ccfg['mode'], 'advanced_schedule', false) . '>advanced_schedule (Season x Program x Package x Day x Time x Origin)</option></select></td></tr>';
                echo '<tr><th>Pending Contract Guard</th><td><label><input type="checkbox" name="cruise_stop_sale_guard" value="1" ' . checked(!empty($ccfg['stop_sale_pending_contract']), true, false) . '> Keep stop_sale=1 until supplier contract rate is approved</label></td></tr>';
                echo '</table>';
                echo '<p><button type="submit" class="button">Save Generator Policy</button> <button type="submit" name="mad4b_cruise_apply_now" value="1" class="button button-primary">Generate Missing Cruise Rates Now</button></p></form>';
                echo '<p><strong>EN Cruise Tours:</strong> ' . (int) $cov['cruise_tours_en'] . ' | <strong>Essential:</strong> ' . (int) $cov['essential_existing_total'] . '/' . (int) $cov['essential_expected_total'] . ' (missing ' . (int) $cov['essential_missing_total'] . ') | <strong>Advanced Schedule:</strong> ' . (int) $cov['advanced_existing_total'] . '/' . (int) $cov['advanced_expected_total'] . '</p>';
            }
            if (class_exists('MAD4B_Season_Policy_V1')) { MAD4B_Season_Policy_V1::render_admin_section(); }
            if (class_exists('MAD4B_Entity_Policy_Registry_V1')) { MAD4B_Entity_Policy_Registry_V1::render_admin_section(); }
            echo '<h2>Latest Verification Gate Receipt</h2><p><strong>Verdict:</strong> <code>' . esc_html((string) ($gate['verdict'] ?? 'none')) . '</code> | <strong>Blockers:</strong> ' . (int) ($gate['blockers_count'] ?? 0) . ' | <strong>Warnings:</strong> ' . (int) ($gate['warnings_count'] ?? 0) . '</p>';
            echo '</div>';
        }

        public static function auto_reconcile_component_variant(int $post_id, string $post_type = ''): array {
            if ($post_type === '') {
                $post_type = (string) get_post_type($post_id);
            }
            $specs = self::component_variant_spec();
            if ($post_id <= 0 || !isset($specs[$post_type]) || get_post_status($post_id) !== 'publish') {
                return ['post_id' => $post_id, 'post_type' => $post_type, 'status' => 'skipped_invalid'];
            }
            $spec = $specs[$post_type];
            $key_backfilled = false;
            $ck = (string) get_post_meta($post_id, '_mad4b_canonical_key', true);
            if ($ck === '') {
                $en_id = (int) apply_filters('wpml_object_id', $post_id, $post_type, true, 'en');
                if ($en_id <= 0) { $en_id = $post_id; }
                $ck = $spec['key_prefix'] . $en_id;
                update_post_meta($post_id, '_mad4b_canonical_key', $ck);
                $key_backfilled = true;
            }

            $action = 'unchanged';
            $mode = 'unknown';
            if (class_exists('MAD4B_Package_Ops_Control_V1')) {
                $pf = MAD4B_Package_Ops_Control_V1::component_price_cost_profile($post_id, $post_type);
                $mode = (string) ($pf['pricing_presence_mode'] ?? 'price_on_request');
                $pub = get_post_meta($post_id, $spec['pub_meta'], true);
                $q_ok = true;
                if (!empty($spec['require_q1']) && $spec['q_meta'] !== '') {
                    $q_ok = ((string) get_post_meta($post_id, $spec['q_meta'], true) === '1');
                }
                if ($pub === '1' || $pub === 'true') {
                    $action = 'already_active';
                } elseif ($mode === 'direct_cost_only' && $q_ok && ($pub === '' || $pub === false || $pub === null)) {
                    update_post_meta($post_id, $spec['backup_meta'], [
                        'old_value'  => $pub,
                        'reason'     => 'variant_auto_reconcile_direct_cost',
                        'post_type'  => $post_type,
                        'updated_at' => gmdate('c'),
                    ]);
                    update_post_meta($post_id, $spec['pub_meta'], '1');
                    $action = 'activated';
                } else {
                    $action = ($mode !== 'direct_cost_only') ? 'skipped_unpriced_or_non_cost' : ($q_ok ? 'skipped_explicit_flag' : 'skipped_not_q1');
                }
            }

            // Sync parent property link on units (uses direct $wpdb->update to avoid recursive save_post hooks).
            $parent_synced = false;
            $parent_property_id = 0;
            if ($post_type === 'units') {
                $rec = get_post_meta($post_id, '_mad4b_room_source_receipt_v1', true);
                $rec = is_array($rec) ? $rec : maybe_unserialize($rec);
                $parent_pid = is_array($rec) ? (int) ($rec['property_id'] ?? 0) : 0;
                if ($parent_pid > 0 && get_post_type($parent_pid) === 'properties') {
                    $parent_property_id = $parent_pid;
                    $cur_parent = (int) get_post_field('post_parent', $post_id);
                    $cur_meta   = (int) get_post_meta($post_id, '_mad4b_parent_property_id', true);
                    if ($cur_meta !== $parent_pid) {
                        update_post_meta($post_id, '_mad4b_parent_property_id', $parent_pid);
                        $parent_synced = true;
                    }
                    if ($cur_parent !== $parent_pid) {
                        global $wpdb;
                        $wpdb->update($wpdb->posts, ['post_parent' => $parent_pid], ['ID' => $post_id], ['%d'], ['%d']);
                        clean_post_cache($post_id);
                        $parent_synced = true;
                    }
                }
            }

            // Sync stars post_meta (3/4/5) -> stars taxonomy on properties.
            $stars_tax_synced = false;
            if ($post_type === 'properties') {
                $sval = (int) get_post_meta($post_id, 'stars', true);
                $star_slug_map = [3 => '3-stars', 4 => '4-stars', 5 => '5-stars'];
                if (isset($star_slug_map[$sval])) {
                    $cur_st = wp_get_object_terms($post_id, 'stars', ['fields' => 'slugs']);
                    if (!is_wp_error($cur_st) && !in_array($star_slug_map[$sval], $cur_st, true)) {
                        $term = get_term_by('slug', $star_slug_map[$sval], 'stars');
                        if ($term && !is_wp_error($term)) {
                            wp_set_object_terms($post_id, [(int) $term->term_id], 'stars', false);
                            $stars_tax_synced = true;
                        }
                    }
                }
            }

            $receipt = [
                'contract'           => 'mad4b.variant-auto-reconcile.v1',
                'post_id'            => $post_id,
                'post_type'          => $post_type,
                'canonical_key'      => $ck,
                'key_backfilled'     => $key_backfilled,
                'parent_property_id' => $parent_property_id,
                'parent_synced'      => $parent_synced,
                'stars_tax_synced'   => $stars_tax_synced,
                'pricing_mode'       => $mode,
                'action'             => $action,
                'reconciled_at'      => gmdate('c'),
            ];
            if ($action === 'activated' || $key_backfilled || $parent_synced || $stars_tax_synced) {
                do_action('mad4b/rate-cascade/variant-auto-reconciled', $receipt);
            }
            return $receipt;
        }

        public static function auto_reconcile_all_variants(bool $run_gate = true): array {
            global $wpdb;
            $specs = self::component_variant_spec();
            $summary = [];
            $total_activated = 0;
            $total_keys = 0;
            foreach (array_keys($specs) as $pt) {
                $ids = array_map('intval', (array) $wpdb->get_col($wpdb->prepare(
                    "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND post_status = 'publish' ORDER BY ID ASC",
                    $pt
                )));
                $counts = [
                    'total'          => count($ids),
                    'activated'      => 0,
                    'already_active' => 0,
                    'key_backfilled' => 0,
                    'skipped'        => [],
                ];
                foreach ($ids as $id) {
                    $r = self::auto_reconcile_component_variant($id, $pt);
                    $act = (string) ($r['action'] ?? 'unchanged');
                    if ($act === 'activated') {
                        $counts['activated']++;
                        $total_activated++;
                    } elseif ($act === 'already_active') {
                        $counts['already_active']++;
                    } else {
                        $counts['skipped'][$act] = ($counts['skipped'][$act] ?? 0) + 1;
                    }
                    if (!empty($r['key_backfilled'])) {
                        $counts['key_backfilled']++;
                        $total_keys++;
                    }
                }
                $summary[$pt] = $counts;
            }
            $out = [
                'contract'        => 'mad4b.variant-auto-reconcile-batch.v1',
                'total_activated' => $total_activated,
                'total_keys'      => $total_keys,
                'by_post_type'    => $summary,
                'reconciled_at'   => gmdate('c'),
            ];
            if ($run_gate && ($total_activated > 0 || $total_keys > 0)) {
                $out['gate'] = self::verification_gate(true, true);
            }
            return $out;
        }

        public static function on_component_variant_saved(int $post_id, $post, bool $update): void {
            if (wp_is_post_revision($post_id) || wp_is_post_autosave($post_id)) { return; }
            $pt = (string) get_post_type($post_id);
            if (!isset(self::component_variant_spec()[$pt])) { return; }
            if (get_post_status($post_id) !== 'publish') { return; }
            static $guard = [];
            if (!empty($guard[$post_id])) { return; }
            $guard[$post_id] = true;
            try {
                $r = self::auto_reconcile_component_variant($post_id, $pt);
                if (($r['action'] ?? '') === 'activated' || !empty($r['key_backfilled']) || !empty($r['parent_synced']) || !empty($r['stars_tax_synced'])) {
                    self::verification_gate(true, true);
                }
            } finally {
                unset($guard[$post_id]);
            }
        }

        public static function register_routes(): void {
            $perm = static fn(): bool => current_user_can('manage_options');
            register_rest_route(self::REST_NS, '/ops/flow-stages', [
                'methods'             => 'GET',
                'permission_callback' => $perm,
                'callback'            => static fn(): WP_REST_Response => new WP_REST_Response([
                    'contract' => 'mad4b.flow-stages-registry.v1',
                    'count'    => count(self::get_flow_stages()),
                    'stages'   => self::get_flow_stages(),
                ], 200),
            ]);
            register_rest_route(self::REST_NS, '/ops/integrity-check', [
                'methods'             => 'GET',
                'permission_callback' => $perm,
                'callback'            => static fn(): WP_REST_Response => new WP_REST_Response(self::integrity_check(), 200),
            ]);
            register_rest_route(self::REST_NS, '/ops/verification-gate', [
                [
                    'methods'             => 'GET',
                    'permission_callback' => $perm,
                    'callback'            => static fn(): WP_REST_Response => new WP_REST_Response(self::verification_gate(true, true), 200),
                ],
                [
                    'methods'             => 'POST',
                    'permission_callback' => $perm,
                    'callback'            => static fn(): WP_REST_Response => new WP_REST_Response(self::verification_gate(true, true), 200),
                ],
            ]);
            register_rest_route(self::REST_NS, '/ops/variant-auto-reconcile', [
                'methods'             => 'POST',
                'permission_callback' => $perm,
                'callback'            => static function (WP_REST_Request $req): WP_REST_Response {
                    if ($req->get_param('batch_all')) {
                        return new WP_REST_Response(self::auto_reconcile_all_variants(true), 200);
                    }
                    $pid = absint($req->get_param('post_id'));
                    $pt  = sanitize_key((string) $req->get_param('post_type'));
                    if ($pid <= 0) {
                        return new WP_REST_Response(['error' => 'invalid_post_id'], 400);
                    }
                    $r = self::auto_reconcile_component_variant($pid, $pt);
                    if (($r['action'] ?? '') === 'activated' || !empty($r['key_backfilled']) || !empty($r['parent_synced']) || !empty($r['stars_tax_synced'])) {
                        $r['gate'] = self::verification_gate(true, true);
                    }
                    return new WP_REST_Response($r, 200);
                },
            ]);
            register_rest_route(self::REST_NS, '/ops/auto-reconcile', [
                'methods'             => 'POST',
                'permission_callback' => $perm,
                'callback'            => static function (WP_REST_Request $req): WP_REST_Response {
                    $rid = absint($req->get_param('tour_rate_id'));
                    if ($rid <= 0) {
                        return new WP_REST_Response(['error' => 'invalid_tour_rate_id'], 400);
                    }
                    $res = self::auto_reconcile_tour_rate($rid);
                    if (!empty($res['changed'])) {
                        $res['gate'] = self::verification_gate(true, true);
                    }
                    return new WP_REST_Response($res, 200);
                },
            ]);
            register_rest_route(self::REST_NS, '/ops/bitflows-bridge', [
                'methods'             => 'GET',
                'permission_callback' => $perm,
                'callback'            => static fn(): WP_REST_Response => new WP_REST_Response(self::bitflows_bridge_status(), 200),
            ]);
            register_rest_route(self::REST_NS, '/ops/control-plane-awareness', [
                'methods'             => 'GET',
                'permission_callback' => $perm,
                'callback'            => static fn(): WP_REST_Response => new WP_REST_Response([
                    'contract'          => 'mad4b.scp-awareness-status.v1',
                    'alerts'            => get_option('mad4b_scp_rate_workflow_alerts_v1', []),
                    'recent_jobs'       => get_option('mad4b_scp_rate_workflow_jobs_v1', []),
                    'last_gate_receipt' => get_option('mad4b_rate_workflow_last_receipt_v1', []),
                ], 200),
            ]);
            register_rest_route(self::REST_NS, '/ops/continuity-status', [
                'methods'             => 'GET',
                'permission_callback' => $perm,
                'callback'            => static fn(): WP_REST_Response => new WP_REST_Response(self::continuity_status(), 200),
            ]);
            register_rest_route(self::REST_NS, '/ops/cascade-status', [
                'methods'             => 'GET',
                'permission_callback' => $perm,
                'callback'            => static fn(): WP_REST_Response => new WP_REST_Response(self::status(), 200),
            ]);
            register_rest_route(self::REST_NS, '/ops/cascade-run', [
                'methods'             => 'POST',
                'permission_callback' => $perm,
                'callback'            => static function (WP_REST_Request $req): WP_REST_Response {
                    $sid = absint($req->get_param('source_id'));
                    $pt  = sanitize_key((string) $req->get_param('post_type'));
                    if ($sid <= 0 || !in_array($pt, ['property-rates', 'transport-rates'], true)) {
                        return new WP_REST_Response(['error' => 'invalid_source_or_post_type'], 400);
                    }
                    return new WP_REST_Response(self::handle_component_change($sid, $pt, 'manual_rest'), 200);
                },
            ]);
        }
    }

    MAD4B_Reactive_Rate_Cascade_V1::boot();
}

require_once __DIR__ . "/mad4b-cruise-runs-resolver-v1.php";

require_once __DIR__ . "/mad4b-completeness-gates-v1.php";

foreach ([
    "mad4b-composite-product-configurator-engine-v1.php",
    "mad4b-composite-product-configurator-widget-v1.php",
    "mad4b-stage-timeline-widget-v1.php",
] as $_mad4b_pres_file) {
    $_mad4b_pres_path = dirname(__DIR__, 2) . "/presentation/" . $_mad4b_pres_file;
    if (file_exists($_mad4b_pres_path)) {
        require_once $_mad4b_pres_path;
    }
}
unset($_mad4b_pres_file, $_mad4b_pres_path);
require_once __DIR__ . "/mad4b-component-rollup-mode-v1.php";
