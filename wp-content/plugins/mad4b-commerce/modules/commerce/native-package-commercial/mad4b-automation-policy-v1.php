<?php
if (!defined('ABSPATH')) { exit; }

if (!class_exists('MAD4B_Automation_Policy_V1', false)) {
    final class MAD4B_Automation_Policy_V1 {
        const OPTION = 'mad4b_automation_policy_v1';
        const REST_NS = 'mad4b-pricing/v1';
        const MODES = ['off', 'audit_only', 'dry_run', 'auto_apply_safe', 'full_auto'];

        public static function defaults(): array {
            return [
                'schema' => '20261230.1',
                'kill_switch' => false,
                'max_items_per_run' => 25,
                'domains' => [
                    'gap_scan' => 'audit_only',
                    'wpml_dimension_sync' => 'auto_apply_safe',
                    'rate_prune' => 'dry_run',
                    'start_price_repair' => 'dry_run',
                    'commercial_activation' => 'off',
                ],
                'updated_at' => gmdate('c'),
            ];
        }

        public static function get_policy(): array {
            $saved = get_option(self::OPTION, []);
            $def = self::defaults();
            if (!is_array($saved)) { return $def; }
            $out = array_merge($def, $saved);
            $out['domains'] = array_merge($def['domains'], is_array($saved['domains'] ?? null) ? $saved['domains'] : []);
            return $out;
        }

        public static function mode_for(string $domain): string {
            $p = self::get_policy();
            if (!empty($p['kill_switch'])) { return 'off'; }
            $m = (string) ($p['domains'][$domain] ?? 'off');
            return in_array($m, self::MODES, true) ? $m : 'off';
        }

        public static function update_policy(array $patch): array {
            $cur = self::get_policy();
            if (array_key_exists('kill_switch', $patch)) {
                $cur['kill_switch'] = (bool) filter_var($patch['kill_switch'], FILTER_VALIDATE_BOOLEAN);
            }
            if (isset($patch['max_items_per_run'])) {
                $cur['max_items_per_run'] = max(1, min(100, absint($patch['max_items_per_run'])));
            }
            if (isset($patch['domains']) && is_array($patch['domains'])) {
                foreach ($patch['domains'] as $k => $v) {
                    $dk = sanitize_key((string) $k);
                    $mv = sanitize_key((string) $v);
                    if (array_key_exists($dk, $cur['domains']) && in_array($mv, self::MODES, true)) {
                        $cur['domains'][$dk] = $mv;
                    }
                }
            }
            $cur['updated_at'] = gmdate('c');
            update_option(self::OPTION, $cur, false);
            $l = get_option('mad4b_ops_job_ledger_v1', []);
            $l = is_array($l) ? $l : [];
            $l[] = ['op' => 'update_automation_policy', 'kill_switch' => $cur['kill_switch'], 'domains' => $cur['domains'], 'recorded_at' => $cur['updated_at']];
            update_option('mad4b_ops_job_ledger_v1', array_slice($l, -50), false);
            return ['ok' => true, 'contract' => 'mad4b.automation-policy.v1', 'policy' => $cur];
        }

        public static function sync_dimensions(int $post_id, string $taxonomy, array $term_ids, string $policy = 'replace', bool $dry_run = true, bool $include_translations = true): array {
            if ($post_id <= 0 || !get_post($post_id)) { return ['ok' => false, 'error' => 'invalid_post_id']; }
            if (!taxonomy_exists($taxonomy)) { return ['ok' => false, 'error' => 'invalid_taxonomy', 'taxonomy' => $taxonomy]; }
            $mode = self::mode_for('wpml_dimension_sync');
            if ($mode === 'off') { return ['ok' => false, 'error' => 'blocked_by_automation_policy', 'domain' => 'wpml_dimension_sync', 'mode' => $mode]; }
            $effective_dry = ($mode === 'audit_only' || $mode === 'dry_run') ? true : $dry_run;
            $tids = array_values(array_unique(array_filter(array_map('intval', $term_ids)))); sort($tids);
            $pt = (string) get_post_type($post_id);
            $ids = [$post_id];
            if ($include_translations && function_exists('apply_filters')) {
                $trid = apply_filters('wpml_element_trid', null, $post_id, 'post_' . $pt);
                $trs = $trid ? apply_filters('wpml_get_element_translations', null, $trid, 'post_' . $pt) : null;
                if (is_array($trs)) {
                    foreach ($trs as $tr) { $e = is_object($tr) ? (int) ($tr->element_id ?? 0) : (int) ($tr['element_id'] ?? 0); if ($e > 0) $ids[] = $e; }
                }
            }
            $ids = array_values(array_unique($ids));
            $res = [];
            foreach ($ids as $id) {
                $cur = wp_get_object_terms($id, $taxonomy, ['fields' => 'ids']);
                $cur = is_array($cur) ? array_values(array_unique(array_map('intval', $cur))) : []; sort($cur);
                $tg = ($policy === 'union') ? array_values(array_unique(array_merge($cur, $tids))) : $tids; sort($tg);
                if (!$effective_dry && $cur !== $tg) { wp_set_object_terms($id, $tg, $taxonomy, false); }
                $lbl = static function (array $x) use ($taxonomy): array {
                    $o = []; foreach ($x as $tid) { $t = get_term((int) $tid, $taxonomy); $o[] = ['term_id' => (int) $tid, 'name' => ($t && !is_wp_error($t)) ? (string) $t->name : '']; } return $o;
                };
                $res[] = ['post_id' => $id, 'post_type' => (string) get_post_type($id), 'title' => trim(html_entity_decode((string) get_the_title($id), ENT_QUOTES, 'UTF-8')), 'changed' => $cur !== $tg, 'after_terms' => $lbl($tg)];
            }
            return ['ok' => true, 'contract' => 'mad4b.dimensions-sync.v1', 'policy_mode' => $mode, 'dry_run' => $effective_dry, 'taxonomy' => $taxonomy, 'merge_policy' => $policy, 'results' => $res];
        }

        public static function boot(): void {
            add_action('rest_api_init', [self::class, 'register_routes']);
        }

        public static function register_routes(): void {
            $perm = static fn(): bool => current_user_can('manage_options');
            register_rest_route(self::REST_NS, '/ops/automation-policy', [
                ['methods' => 'GET', 'permission_callback' => $perm, 'callback' => static fn(): WP_REST_Response => new WP_REST_Response(['ok' => true, 'contract' => 'mad4b.automation-policy.v1', 'allowed_modes' => self::MODES, 'policy' => self::get_policy()], 200)],
                ['methods' => 'POST', 'permission_callback' => $perm, 'callback' => static fn(WP_REST_Request $r): WP_REST_Response => new WP_REST_Response(self::update_policy($r->get_json_params() ?: $r->get_params()), 200)],
            ]);
            register_rest_route(self::REST_NS, '/ops/dimensions/sync', ['methods' => 'POST', 'permission_callback' => $perm, 'callback' => static function (WP_REST_Request $r): WP_REST_Response {
                $dry = $r->get_param('dry_run'); $tr = $r->get_param('include_translations');
                $raw = $r->get_param('term_ids');
                return new WP_REST_Response(self::sync_dimensions(absint($r->get_param('post_id')), sanitize_key((string) $r->get_param('taxonomy')), is_array($raw) ? array_map('absint', $raw) : [], sanitize_key((string) ($r->get_param('policy') ?: 'replace')), $dry === null ? true : filter_var($dry, FILTER_VALIDATE_BOOLEAN), $tr === null ? true : filter_var($tr, FILTER_VALIDATE_BOOLEAN)), 200);
            }]);
            register_rest_route(self::REST_NS, '/ops/rates/prune', ['methods' => 'POST', 'permission_callback' => $perm, 'callback' => static function (WP_REST_Request $r): WP_REST_Response {
                if (!class_exists('MAD4B_Cruise_Rate_Generator_Ops_V1')) return new WP_REST_Response(['ok' => false, 'error' => 'ops_unavailable'], 500);
                $dry = $r->get_param('dry_run');
                return new WP_REST_Response(MAD4B_Cruise_Rate_Generator_Ops_V1::prune_stale_rates(absint($r->get_param('tour_id')), sanitize_key((string) ($r->get_param('action') ?: 'trash')), $dry === null ? true : filter_var($dry, FILTER_VALIDATE_BOOLEAN), $r->get_param('limit') !== null ? absint($r->get_param('limit')) : 25, absint($r->get_param('offset'))), 200);
            }]);
            register_rest_route(self::REST_NS, '/ops/rates/restore-batch', ['methods' => 'POST', 'permission_callback' => $perm, 'callback' => static function (WP_REST_Request $r): WP_REST_Response {
                if (!class_exists('MAD4B_Cruise_Rate_Generator_Ops_V1')) return new WP_REST_Response(['ok' => false, 'error' => 'ops_unavailable'], 500);
                $dry = $r->get_param('dry_run');
                return new WP_REST_Response(MAD4B_Cruise_Rate_Generator_Ops_V1::restore_pruned_batch((string) $r->get_param('batch_id'), $dry === null ? true : filter_var($dry, FILTER_VALIDATE_BOOLEAN)), 200);
            }]);
        }
    }
    MAD4B_Automation_Policy_V1::boot();
}
