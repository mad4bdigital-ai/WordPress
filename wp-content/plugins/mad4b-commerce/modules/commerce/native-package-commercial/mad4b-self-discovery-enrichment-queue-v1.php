<?php
/**
 * Plugin Name: MAD4B Self-Discovery Enrichment Queue v1
 * Description: Extensible, self-discovering gap scanner that prioritizes actively referenced properties and transportations and registers idempotent queue_verify_complete tasks in mad4b_scp_enrichment_jobs_v1.
 * Version: 1.0.0
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('MAD4B_Self_Discovery_Enrichment_Queue_V1', false)) {
    final class MAD4B_Self_Discovery_Enrichment_Queue_V1 {
        const VERSION = '1.1.0';
        const JOBS_OPT = 'mad4b_scp_enrichment_jobs_v1';
        const REST_NS  = 'mad4b-scp/v1';

        /**
         * Collect IDs of properties actively referenced by published tours, tour-rates, or property-rates.
         */
        public static function active_property_ids(): array {
            global $wpdb;
            $ids = [];

            // Direct meta on published tours or tour-rates
            $rows = $wpdb->get_col("
                SELECT DISTINCT pm.meta_value
                FROM {$wpdb->postmeta} pm
                INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
                WHERE p.post_status = 'publish'
                  AND p.post_type IN ('tours-and-activities', 'tour-rates')
                  AND pm.meta_key IN ('related_property_id', 'cruise_property_id', '_mad4b_property_id')
                  AND pm.meta_value REGEXP '^[0-9]+$'
            ");
            foreach ((array) $rows as $v) { $ids[(int) $v] = true; }

            // Referenced from published property-rates
            $pr_rows = $wpdb->get_col("
                SELECT DISTINCT pm.meta_value
                FROM {$wpdb->postmeta} pm
                INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
                WHERE p.post_status = 'publish'
                  AND p.post_type = 'property-rates'
                  AND pm.meta_key = 'prop_related_property_id'
                  AND pm.meta_value REGEXP '^[0-9]+$'
            ");
            foreach ((array) $pr_rows as $v) { $ids[(int) $v] = true; }

            // Filter to real published properties
            $valid = [];
            foreach (array_keys($ids) as $pid) {
                if ($pid > 0 && get_post_type($pid) === 'properties' && get_post_status($pid) === 'publish') {
                    $valid[] = $pid;
                }
            }
            sort($valid);
            return $valid;
        }

        /**
         * Collect IDs of transportations actively referenced by published transport-rates or tours.
         */
        public static function active_transportation_ids(): array {
            global $wpdb;
            $ids = [];

            $rows = $wpdb->get_col("
                SELECT DISTINCT pm.meta_value
                FROM {$wpdb->postmeta} pm
                INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
                WHERE p.post_status = 'publish'
                  AND p.post_type = 'transport-rates'
                  AND pm.meta_key = 'source_post_id'
                  AND pm.meta_value REGEXP '^[0-9]+$'
            ");
            foreach ((array) $rows as $v) { $ids[(int) $v] = true; }

            $valid = [];
            foreach (array_keys($ids) as $tid) {
                if ($tid > 0 && get_post_type($tid) === 'transportations' && get_post_status($tid) === 'publish') {
                    $valid[] = $tid;
                }
            }
            sort($valid);
            return $valid;
        }

        /**
         * Lightweight price-parity check across published property-rates and transport-rates.
         */
        public static function parity_audit_secondary_rates(): array {
            global $wpdb;

            // Property-rates: group by property + price_unit + valid_from/valid_to, flag identical prices across distinct units
            $pr_rows = $wpdb->get_results("
                SELECT p.ID,
                    MAX(CASE WHEN pm.meta_key='prop_related_property_id' THEN pm.meta_value END) AS prop_id,
                    MAX(CASE WHEN pm.meta_key='prop_related_unit_id' THEN pm.meta_value END) AS unit_id,
                    MAX(CASE WHEN pm.meta_key='prop_price_unit' THEN pm.meta_value END) AS unit_type,
                    MAX(CASE WHEN pm.meta_key='base_amount' THEN pm.meta_value END) AS amount,
                    MAX(CASE WHEN pm.meta_key='valid_from' THEN pm.meta_value END) AS v_from,
                    MAX(CASE WHEN pm.meta_key='valid_to' THEN pm.meta_value END) AS v_to
                FROM {$wpdb->posts} p
                INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID
                WHERE p.post_type = 'property-rates' AND p.post_status = 'publish'
                GROUP BY p.ID
            ", ARRAY_A);
            $pr_groups = [];
            foreach ((array) $pr_rows as $r) {
                $amt = round((float) ($r['amount'] ?? 0), 2);
                if ($amt <= 0) { continue; }
                $gk = sprintf('%d|%s|%s|%s', (int) $r['prop_id'], (string) $r['unit_type'], (string) $r['v_from'], (string) $r['v_to']);
                $pr_groups[$gk][] = ['rate_id' => (int) $r['ID'], 'unit_id' => (int) $r['unit_id'], 'amount' => $amt];
            }
            $pr_ties = [];
            foreach ($pr_groups as $gk => $items) {
                if (count($items) < 2) { continue; }
                $by_amt = [];
                foreach ($items as $it) { $by_amt[(string) $it['amount']][$it['unit_id']] = $it['rate_id']; }
                foreach ($by_amt as $amt_key => $units) {
                    if (count($units) >= 2) {
                        $pr_ties[] = ['group' => $gk, 'amount' => (float) $amt_key, 'unit_rate_map' => $units];
                    }
                }
            }

            // Transport-rates: group by real tenant service/route taxonomy & scope meta to avoid false positives
            $tr_rows = $wpdb->get_results("
                SELECT p.ID, p.post_title,
                    MAX(CASE WHEN pm.meta_key='source_post_id' THEN pm.meta_value END) AS veh_id,
                    MAX(CASE WHEN pm.meta_key='rate_code' THEN pm.meta_value END) AS rate_code,
                    MAX(CASE WHEN pm.meta_key='pricing_type' THEN pm.meta_value END) AS ptype,
                    MAX(CASE WHEN pm.meta_key='rate_scope' THEN pm.meta_value END) AS rscope,
                    MAX(CASE WHEN pm.meta_key='trans_mode_term_id' THEN pm.meta_value END) AS mode_tid,
                    MAX(CASE WHEN pm.meta_key='trans_type_term_id' THEN pm.meta_value END) AS type_tid,
                    MAX(CASE WHEN pm.meta_key='trans_service_kind' THEN pm.meta_value END) AS svc_kind,
                    MAX(CASE WHEN pm.meta_key='trans_route_pattern' THEN pm.meta_value END) AS route_pat,
                    MAX(CASE WHEN pm.meta_key='trans_service_arrangement' THEN pm.meta_value END) AS svc_arr,
                    MAX(CASE WHEN pm.meta_key='base_amount' THEN pm.meta_value END) AS amount,
                    MAX(CASE WHEN pm.meta_key='valid_from' THEN pm.meta_value END) AS v_from,
                    MAX(CASE WHEN pm.meta_key='valid_to' THEN pm.meta_value END) AS v_to
                FROM {$wpdb->posts} p
                INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID
                WHERE p.post_type = 'transport-rates' AND p.post_status = 'publish'
                GROUP BY p.ID
            ", ARRAY_A);
            $tr_groups = [];
            foreach ((array) $tr_rows as $r) {
                $amt = round((float) ($r['amount'] ?? 0), 2);
                if ($amt <= 0) { continue; }
                $gk = implode('|', [
                    (string) ($r['ptype'] ?? ''),
                    (string) ($r['rscope'] ?? ''),
                    (string) ($r['mode_tid'] ?? ''),
                    (string) ($r['type_tid'] ?? ''),
                    (string) ($r['svc_kind'] ?? ''),
                    (string) ($r['route_pat'] ?? ''),
                    (string) ($r['svc_arr'] ?? ''),
                    (string) ($r['v_from'] ?? ''),
                    (string) ($r['v_to'] ?? ''),
                ]);
                $tr_groups[$gk][] = [
                    'rate_id' => (int) $r['ID'],
                    'veh_id' => (int) $r['veh_id'],
                    'rate_code' => (string) ($r['rate_code'] ?? ''),
                    'title' => (string) ($r['post_title'] ?? ''),
                    'amount' => $amt,
                ];
            }
            $tr_ties = [];
            foreach ($tr_groups as $gk => $items) {
                if (count($items) < 2) { continue; }
                $by_amt = [];
                foreach ($items as $it) { $by_amt[(string) $it['amount']][$it['veh_id']] = $it; }
                foreach ($by_amt as $amt_key => $vehs) {
                    if (count($vehs) >= 2) {
                        $rate_map = [];
                        $details = [];
                        foreach ($vehs as $vid => $it) {
                            $rate_map[$vid] = $it['rate_id'];
                            $details[] = [
                                'veh_id' => (int) $vid,
                                'rate_id' => $it['rate_id'],
                                'rate_code' => $it['rate_code'],
                                'title' => $it['title'],
                            ];
                        }
                        $tr_ties[] = [
                            'group' => $gk,
                            'amount' => (float) $amt_key,
                            'vehicle_rate_map' => $rate_map,
                            'items' => $details,
                        ];
                    }
                }
            }

            return [
                'property_rates_scanned' => count((array) $pr_rows),
                'property_rate_price_ties' => count($pr_ties),
                'property_rate_tie_samples' => array_slice($pr_ties, 0, 5),
                'transport_rates_scanned' => count((array) $tr_rows),
                'transport_rate_price_ties' => count($tr_ties),
                'transport_rate_tie_samples' => array_slice($tr_ties, 0, 5),
            ];
        }

        /**
         * Self-discover enrichment gaps across all active, referenced components.
         * Extensible via `mad4b/self_discovery_enrichment/rules`.
         */
        public static function discover(): array {
            global $wpdb;
            $tasks = [];

            // 1) Active referenced properties
            $prop_ids = self::active_property_ids();
            foreach ($prop_ids as $pid) {
                $gaps = [];
                $am = wp_get_object_terms($pid, 'amenities', ['fields' => 'ids']);
                if (is_wp_error($am) || empty($am)) { $gaps[] = 'missing_amenities'; }
                $pk = wp_get_object_terms($pid, 'package_levels', ['fields' => 'ids']);
                if (is_wp_error($pk) || empty($pk)) { $gaps[] = 'missing_package_levels'; }
                $uc = (int) $wpdb->get_var($wpdb->prepare("
                    SELECT COUNT(DISTINCT p.ID) FROM {$wpdb->posts} p
                    LEFT JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = '_mad4b_parent_property_id'
                    WHERE p.post_type = 'units' AND p.post_status IN ('publish','draft')
                      AND (p.post_parent = %d OR pm.meta_value = %d)
                ", $pid, $pid));
                if ($uc === 0) { $gaps[] = 'missing_units'; }
                if (!empty($gaps)) {
                    $tasks[] = [
                        'job_id' => sprintf('SCP-AUTO-PROP-%d', $pid),
                        'gap_code' => 'GAP-ACTIVE-PROP-READINESS-001',
                        'entity_type' => 'properties',
                        'entity_id' => $pid,
                        'title' => (string) get_the_title($pid),
                        'priority' => in_array('missing_units', $gaps, true) ? 'high' : 'medium',
                        'gaps' => $gaps,
                    ];
                }
            }

            // 2) Active referenced transportations
            $trans_ids = self::active_transportation_ids();
            foreach ($trans_ids as $tid) {
                $gaps = [];
                $cap = (int) (get_post_meta($tid, 'max_passengers', true) ?: get_post_meta($tid, 'capacity', true) ?: get_post_meta($tid, 'vehicle_capacity', true));
                if ($cap <= 0) { $gaps[] = 'missing_capacity'; }
                $am = wp_get_object_terms($tid, 'amenities', ['fields' => 'ids']);
                if (is_wp_error($am) || empty($am)) { $gaps[] = 'missing_amenities'; }
                if (!empty($gaps)) {
                    $tasks[] = [
                        'job_id' => sprintf('SCP-AUTO-TRANS-%d', $tid),
                        'gap_code' => 'GAP-ACTIVE-TRANS-READINESS-001',
                        'entity_type' => 'transportations',
                        'entity_id' => $tid,
                        'title' => (string) get_the_title($tid),
                        'priority' => in_array('missing_capacity', $gaps, true) ? 'high' : 'medium',
                        'gaps' => $gaps,
                    ];
                }
            }

            // 3) Extension point for future CPTs / discovery rules
            $extra_tasks = apply_filters('mad4b/self_discovery_enrichment/rules', []);
            if (is_array($extra_tasks)) {
                foreach ($extra_tasks as $et) {
                    if (is_array($et) && !empty($et['job_id']) && !empty($et['entity_type'])) {
                        $tasks[] = $et;
                    }
                }
            }

            $parity = self::parity_audit_secondary_rates();
            return [
                'contract' => 'mad4b.self-discovery-enrichment.v1',
                'active_properties_scanned' => count($prop_ids),
                'active_transportations_scanned' => count($trans_ids),
                'discovered_tasks_count' => count($tasks),
                'tasks' => $tasks,
                'secondary_rate_parity' => $parity,
                'discovered_at' => gmdate('c'),
            ];
        }

        /**
         * Idempotently sync discovered tasks into mad4b_scp_enrichment_jobs_v1 without overwriting completed jobs.
         */
        public static function sync_to_control_plane(bool $dry_run = false): array {
            $disc = self::discover();
            if ($dry_run) {
                $disc['dry_run'] = true;
                return $disc;
            }
            $scp = get_option(self::JOBS_OPT, []);
            if (!is_array($scp)) { $scp = []; }
            if (!isset($scp['jobs']) || !is_array($scp['jobs'])) { $scp['jobs'] = []; }
            if (!isset($scp['summary']) || !is_array($scp['summary'])) { $scp['summary'] = []; }

            $existing_idx = [];
            foreach ($scp['jobs'] as $idx => $j) {
                if (!empty($j['job_id'])) { $existing_idx[(string) $j['job_id']] = $idx; }
            }

            $now = gmdate('c');
            $added = 0;
            $skipped = 0;
            foreach ($disc['tasks'] as $t) {
                $jid = (string) $t['job_id'];
                if (isset($existing_idx[$jid])) {
                    $skipped++;
                    continue;
                }
                $job = [
                    'job_id' => $jid,
                    'gap_code' => (string) $t['gap_code'],
                    'status' => 'queued',
                    'workflow_mode' => 'queue_verify_complete',
                    'entity_type' => (string) $t['entity_type'],
                    'entity_id' => (int) ($t['entity_id'] ?? 0),
                    'title' => (string) ($t['title'] ?? ''),
                    'priority' => (string) ($t['priority'] ?? 'medium'),
                    'gaps' => array_values((array) ($t['gaps'] ?? [])),
                    'audit_trail' => [
                        ['stage' => 'queued', 'at' => $now, 'note' => 'Auto-discovered by MAD4B_Self_Discovery_Enrichment_Queue_V1.'],
                    ],
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
                $scp['jobs'][] = $job;
                $existing_idx[$jid] = count($scp['jobs']) - 1;
                $added++;
            }
            // Recompute summary strictly from jobs array to prevent counter drift
            $sum_by_gap = [];
            $sum_by_status = [];
            $sum_by_gap_status = [];
            foreach ($scp['jobs'] as $j) {
                if (!is_array($j)) { continue; }
                $gc = (string) ($j['gap_code'] ?? 'unknown');
                $st = (string) ($j['status'] ?? 'unknown');
                $sum_by_gap[$gc] = ($sum_by_gap[$gc] ?? 0) + 1;
                $sum_by_status[$st] = ($sum_by_status[$st] ?? 0) + 1;
                $sum_by_gap_status[$gc . ':' . $st] = ($sum_by_gap_status[$gc . ':' . $st] ?? 0) + 1;
            }
            $scp['summary'] = [
                'total_jobs' => count($scp['jobs']),
                'by_gap' => $sum_by_gap,
                'by_status' => $sum_by_status,
                'by_gap_status' => $sum_by_gap_status,
            ];
            $scp['jobs_count'] = count($scp['jobs']);
            $scp['updated_at'] = $now;
            $scp['enrichment_workflow_policy'] = 'queue_verify_complete';
            $scp['last_self_discovery'] = [
                'at' => $now,
                'active_properties_scanned' => $disc['active_properties_scanned'],
                'active_transportations_scanned' => $disc['active_transportations_scanned'],
                'discovered_tasks' => $disc['discovered_tasks_count'],
                'added' => $added,
                'skipped_existing' => $skipped,
                'secondary_rate_parity' => $disc['secondary_rate_parity'],
            ];
            update_option(self::JOBS_OPT, $scp, false);

            return [
                'contract' => 'mad4b.self-discovery-enrichment-sync.v1',
                'added_jobs' => $added,
                'skipped_existing' => $skipped,
                'total_jobs_now' => (int) ($scp['summary']['total_jobs'] ?? 0),
                'active_properties_scanned' => $disc['active_properties_scanned'],
                'active_transportations_scanned' => $disc['active_transportations_scanned'],
                'secondary_rate_parity' => $disc['secondary_rate_parity'],
                'synced_at' => $now,
            ];
        }

        public static function register_routes(): void {
            $perm = static fn(): bool => current_user_can('manage_options');
            register_rest_route(self::REST_NS, '/enrichment/self-discovery', [
                'methods' => 'GET',
                'permission_callback' => $perm,
                'callback' => static fn(): WP_REST_Response => new WP_REST_Response(self::discover(), 200),
            ]);
            register_rest_route(self::REST_NS, '/enrichment/self-discovery/sync', [
                'methods' => 'POST',
                'permission_callback' => $perm,
                'callback' => static fn(WP_REST_Request $r): WP_REST_Response => new WP_REST_Response(
                    self::sync_to_control_plane(filter_var($r->get_param('dry_run'), FILTER_VALIDATE_BOOLEAN)),
                    200
                ),
            ]);
        }

        public static function cli($args): void {
            $cmd = $args[0] ?? 'preview';
            $res = $cmd === 'sync' ? self::sync_to_control_plane(false) : self::discover();
            WP_CLI::line(wp_json_encode($res, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        }

        public static function boot(): void {
            add_action('rest_api_init', [self::class, 'register_routes']);
            if (defined('WP_CLI') && WP_CLI && class_exists('WP_CLI')) {
                WP_CLI::add_command('mad4b enrichment-discover', [self::class, 'cli']);
            }
        }
    }

    MAD4B_Self_Discovery_Enrichment_Queue_V1::boot();
}
