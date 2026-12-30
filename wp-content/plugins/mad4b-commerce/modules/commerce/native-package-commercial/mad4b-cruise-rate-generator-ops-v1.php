<?php
if (!defined('ABSPATH')) { exit; }

if (!class_exists('MAD4B_Cruise_Rate_Generator_Ops_V1', false)) {
    final class MAD4B_Cruise_Rate_Generator_Ops_V1 {
        const REST_NS = 'mad4b-pricing/v1';

        public static function boot(): void {
            add_action('rest_api_init', [self::class, 'register_routes']);
        }

        private static function existing_map(): array {
            global $wpdb;
            $rows = $wpdb->get_results("
                SELECT pm.meta_value AS mkey, p.ID FROM {$wpdb->postmeta} pm
                INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
                WHERE p.post_type = 'tour-rates' AND p.post_status IN ('publish','draft','pending','private')
                  AND pm.meta_key = '_mad4b_rate_matrix_key'
            ", ARRAY_A);
            $map = [];
            foreach ($rows as $r) { $map[(string) $r['mkey']] = (int) $r['ID']; }
            return $map;
        }

        public static function build_rows(array $dims, string $mode): array {
            $is_adv = ($mode === 'advanced_schedule');
            $days    = ($is_adv && !empty($dims['days'])) ? $dims['days'] : [['term_id' => 0, 'slug' => '', 'name' => '']];
            $times   = ($is_adv && !empty($dims['day_times'])) ? $dims['day_times'] : [['term_id' => 0, 'slug' => '', 'name' => '']];
            $origins = ($is_adv && !empty($dims['origins'])) ? $dims['origins'] : [['term_id' => 0, 'slug' => '', 'name' => '']];
            $rows = [];
            foreach ($dims['seasons'] as $s) {
                foreach ($dims['programs'] as $pr) {
                    foreach ($dims['packages'] as $pk) {
                        foreach ($days as $d) {
                            foreach ($times as $t) {
                                foreach ($origins as $o) {
                                    $key = sprintf('CRUISE:%d:%d:%d:%d', (int) $dims['tour_id'], (int) $s['term_id'], (int) $pr['term_id'], (int) $pk['term_id']);
                                    $parts = [$dims['title'], $s['label'], $pr['name'], $pk['name']];
                                    if ($is_adv) {
                                        $key .= sprintf(':%d:%d:%d', (int) $d['term_id'], (int) $t['term_id'], (int) $o['term_id']);
                                        if ($d['name'] !== '') { $parts[] = $d['name']; }
                                        if ($t['name'] !== '') { $parts[] = $t['name']; }
                                        if ($o['name'] !== '') { $parts[] = 'From ' . $o['name']; }
                                    }
                                    $rows[] = [
                                        'matrix_key' => $key, 'title' => implode(' · ', $parts),
                                        'tour_id' => (int) $dims['tour_id'], 'season' => $s, 'program' => $pr,
                                        'package' => $pk, 'day' => $d, 'day_time' => $t, 'origin' => $o,
                                        'pricing' => (isset($dims['unit_pricing_by_package'][(int) $pk['term_id']]) && (int) ($dims['unit_pricing_by_package'][(int) $pk['term_id']]['double_price'] ?? 0) > 0) ? array_merge($dims['pricing'], $dims['unit_pricing_by_package'][(int) $pk['term_id']]) : $dims['pricing'], 'program_source' => $dims['program_source'], 'mode' => $mode,
                                    ];
                                }
                            }
                        }
                    }
                }
            }
            return $rows;
        }

        public static function plan(int $tour_id = 0, string $mode = ''): array {
            $cfg = MAD4B_Cruise_Rate_Generator_V1::config();
            $mode = in_array($mode, ['essential', 'advanced_schedule'], true) ? $mode : (string) ($cfg['mode'] ?? 'essential');
            $tids = MAD4B_Cruise_Rate_Generator_V1::get_en_cruise_tour_ids($tour_id);
            $ex_map = self::existing_map();
            $tours = []; $exp = 0; $ex = 0; $miss = 0; $warn_total = 0;
            foreach ($tids as $tid) {
                $dims = MAD4B_Cruise_Rate_Generator_V1::resolve_dimensions($tid, $cfg);
                $gate = MAD4B_Cruise_Rate_Generator_V1::validate_package_tier_differentiation($dims);
                $rows = self::build_rows($dims, $mode);
                $t_ex = 0; $t_m = 0;
                foreach ($rows as $r) { if (isset($ex_map[$r['matrix_key']])) { $t_ex++; } else { $t_m++; } }
                $exp += count($rows); $ex += $t_ex; $miss += $t_m; $warn_total += count((array) ($gate['warnings'] ?? []));
                $tours[] = [
                    'tour_id' => $tid, 'title' => $dims['title'], 'program_source' => $dims['program_source'],
                    'seasons_count' => count($dims['seasons']), 'programs_count' => count($dims['programs']),
                    'packages_count' => count($dims['packages']), 'days_count' => count($dims['days']),
                    'day_times_count' => count($dims['day_times']), 'origins_count' => count($dims['origins']),
                    'expected_rates' => count($rows), 'existing_rates' => $t_ex, 'missing_rates' => $t_m,
                    'pricing' => $dims['pricing'], 'unit_pricing_by_package' => $dims['unit_pricing_by_package'], 'differentiation_gate' => $gate, 'rows' => $rows,
                ];
            }
            return [
                'contract' => 'mad4b.cruise-rate-generator-plan.v1', 'mode' => $mode,
                'tours_count' => count($tids), 'expected_total' => $exp,
                'existing_total' => $ex, 'missing_total' => $miss, 'differentiation_warnings_total' => $warn_total,
                'tours' => $tours, 'generated_at' => gmdate('c'),
            ];
        }

        public static function apply(int $tour_id = 0, string $mode = '', bool $dry_run = false, bool $run_gate = true): array {
            $cfg = MAD4B_Cruise_Rate_Generator_V1::config();
            $plan = self::plan($tour_id, $mode);
            if ($dry_run) { return $plan; }
            $ex_map = self::existing_map();
            $today = gmmktime(0, 0, 0, (int) gmdate('n'), (int) gmdate('j'), (int) gmdate('Y'));
            $created = []; $skipped = 0; $held_tie = 0;
            foreach ($plan['tours'] as $tp) {
                $diff_gate = (array) ($tp['differentiation_gate'] ?? []);
                $suppressed_pkgs = array_map('intval', (array) ($diff_gate['suppressed_package_term_ids'] ?? []));
                $tier_sig_map = [];
                foreach ((array) ($diff_gate['tiers'] ?? []) as $gt) { $tier_sig_map[(int) ($gt['term_id'] ?? 0)] = (string) ($gt['service_signature'] ?? ''); }
                foreach ($tp['rows'] as $r) {
                    $mk = (string) $r['matrix_key'];
                    if (isset($ex_map[$mk])) { $skipped++; continue; }
                    $pk_tid_check = (int) ($r['package']['term_id'] ?? 0);
                    $is_suppressed_tie = ($pk_tid_check > 0 && in_array($pk_tid_check, $suppressed_pkgs, true));
                    $target_status = $is_suppressed_tie ? 'draft' : 'publish';
                    if ($is_suppressed_tie) { $held_tie++; }
                    $nid = wp_insert_post(['post_type' => 'tour-rates', 'post_status' => $target_status, 'post_title' => $r['title']], true);
                    if (is_wp_error($nid) || (int) $nid <= 0) { continue; }
                    $nid = (int) $nid;
                    if (!empty($r['season']['term_id'])) { wp_set_object_terms($nid, [(int) $r['season']['term_id']], 'season', false); }
                    if (!empty($r['package']['term_id'])) { wp_set_object_terms($nid, [(int) $r['package']['term_id']], 'package_levels', false); }
                    $sts = strtotime((string) $r['season']['start_date'] . ' 00:00:00 UTC');
                    $ets = strtotime((string) $r['season']['end_date'] . ' 00:00:00 UTC');
                    $expired = ($ets !== false && $ets < $today);
                    $pkg_tid = (int) ($r['package']['term_id'] ?? 0);
                    $unit_map = (array) ($tp['unit_pricing_by_package'] ?? []);
                    if ($pkg_tid > 0 && isset($unit_map[$pkg_tid]) && (int) ($unit_map[$pkg_tid]['double_price'] ?? 0) > 0) {
                        $r['pricing'] = array_merge($r['pricing'], $unit_map[$pkg_tid]);
                    }
                    $dbl = (int) $r['pricing']['double_price'];
                    $stop = '0'; $guard = '';
                    if ($dbl <= 0) { $stop = '1'; $guard = 'missing_supplier_cost'; }
                    elseif ($expired) { $stop = '1'; $guard = 'expired_season_window'; }
                    elseif (!empty($cfg['stop_sale_pending_contract'])) { $stop = '1'; $guard = 'pending_cruise_contract_pricing'; }
                    $meta = [
                        'related_tour_id' => (int) $r['tour_id'],
                        'related_package_term_id' => (int) $r['package']['term_id'],
                        'related_program_term_id' => (int) $r['program']['term_id'],
                        'tour_rate_start_date' => $sts !== false ? (string) $sts : '',
                        'tour_rate_end_date' => $ets !== false ? (string) $ets : '',
                        'base_currency' => (string) $r['pricing']['currency'],
                        'single_price' => (int) $r['pricing']['single_price'],
                        'double_price' => $dbl,
                        'triple_price' => (int) $r['pricing']['triple_price'],
                        'unit_type' => 'per_person',
                        'avilabile_status' => $dbl > 0 ? '1' : '0',
                        'stop_sale' => $stop,
                        'has_properties' => '1', // Always 1 for tour_mode=cruise_tour (depends on cruise property).
                        'has_allotment_inevntory' => '0',
                        'has_egyptians_price' => '0',
                        'is_on_sale' => '0',
                        'rate_title' => $r['title'],
                        '_mad4b_canonical_key' => 'TRATE-' . $nid,
                        '_mad4b_rate_matrix_key' => $mk,
                        '_mad4b_rate_generator_v1' => 'cruise_matrix_v1',
                        '_mad4b_rate_generation_mode' => (string) $r['mode'],
                        '_mad4b_program_source' => (string) $r['program_source'],
                        '_mad4b_pricing_basis' => (string) $r['pricing']['basis'],
                        '_mad4b_pricing_review_required' => '1',
                        '_mad4b_booking_guard' => $is_suppressed_tie ? 'package_tier_price_tie_no_service_diff' : $guard,
                        '_mad4b_tier_parity_warning' => $is_suppressed_tie ? '1' : (!empty($diff_gate['warnings']) ? 'advisory' : '0'),
                        '_mad4b_included_services_signature' => (string) ($tier_sig_map[$pkg_tid] ?? ''),
                    ];
                    if (!empty($r['day']['term_id'])) { $meta['related_day_of_week_term_id'] = (int) $r['day']['term_id']; }
                    if (!empty($r['day_time']['term_id'])) { $meta['related_day_time_term_id'] = (int) $r['day_time']['term_id']; }
                    if (!empty($r['origin']['term_id'])) { $meta['related_origin_destination_term_id'] = (int) $r['origin']['term_id']; }
                    foreach ($meta as $k => $v) { update_post_meta($nid, $k, $v); }
                    if (defined('ICL_SITEPRESS_VERSION')) {
                        do_action('wpml_set_element_language_details', ['element_id' => $nid, 'element_type' => 'post_tour-rates', 'trid' => false, 'language_code' => 'en', 'source_language_code' => null]);
                    }
                    $ex_map[$mk] = $nid;
                    $created[] = $nid;
                }
            }
            $out = ['contract' => 'mad4b.cruise-rate-generator-result.v1', 'mode' => $plan['mode'], 'created_count' => count($created), 'skipped_existing_count' => $skipped, 'held_tie_draft_count' => $held_tie, 'created_ids' => $created, 'generated_at' => gmdate('c')];
            if ($run_gate && count($created) > 0 && class_exists('MAD4B_Reactive_Rate_Cascade_V1')) {
                $out['gate'] = MAD4B_Reactive_Rate_Cascade_V1::verification_gate(true, true);
            }
            return $out;
        }

        public static function coverage(): array {
            $cfg = MAD4B_Cruise_Rate_Generator_V1::config();
            $ess = self::plan(0, 'essential');
            $adv = self::plan(0, 'advanced_schedule');
            return [
                'contract' => 'mad4b.cruise-rate-coverage.v1', 'mode' => (string) ($cfg['mode'] ?? 'essential'),
                'cruise_tours_en' => (int) $ess['tours_count'],
                'essential_expected_total' => (int) $ess['expected_total'], 'essential_existing_total' => (int) $ess['existing_total'], 'essential_missing_total' => (int) $ess['missing_total'],
                'advanced_expected_total' => (int) $adv['expected_total'], 'advanced_existing_total' => (int) $adv['existing_total'], 'advanced_missing_total' => (int) $adv['missing_total'],
                'checked_at' => gmdate('c'),
            ];
        }

        public static function sync_package_levels(int $tour_id, string $mode = 'replace', bool $dry_run = true): array {
            if ($tour_id <= 0 || get_post_type($tour_id) !== 'tours-and-activities') {
                return ['ok' => false, 'error' => 'invalid_tour_id', 'tour_id' => $tour_id];
            }
            $tour_mode = (string) get_post_meta($tour_id, 'tour_mode', true);
            $prop_id = (int) get_post_meta($tour_id, 'related_property_id', true);
            if ($prop_id <= 0) {
                return ['ok' => false, 'error' => 'missing_related_property_id', 'tour_id' => $tour_id, 'tour_title' => get_the_title($tour_id)];
            }
            $prop_terms = wp_get_object_terms($prop_id, 'package_levels', ['fields' => 'ids']);
            $prop_ids = (!is_wp_error($prop_terms) && is_array($prop_terms)) ? array_values(array_unique(array_map('intval', $prop_terms))) : [];
            sort($prop_ids);
            if (empty($prop_ids)) {
                return ['ok' => false, 'error' => 'property_has_no_package_levels', 'tour_id' => $tour_id, 'property_id' => $prop_id, 'property_title' => get_the_title($prop_id)];
            }
            $cur_terms = wp_get_object_terms($tour_id, 'package_levels', ['fields' => 'ids']);
            $cur_ids = (!is_wp_error($cur_terms) && is_array($cur_terms)) ? array_values(array_unique(array_map('intval', $cur_terms))) : [];
            sort($cur_ids);

            // For cruise_tour, strict equality is enforced (replace mode).
            $effective_mode = ($tour_mode === 'cruise_tour' || $mode !== 'append') ? 'replace' : 'append';
            $target_ids = ($effective_mode === 'append') ? array_values(array_unique(array_merge($cur_ids, $prop_ids))) : $prop_ids;
            sort($target_ids);
            $removed_ids = array_values(array_diff($cur_ids, $target_ids));
            $added_ids = array_values(array_diff($target_ids, $cur_ids));
            $label_terms = static function (array $ids): array {
                $out = [];
                foreach ($ids as $id) {
                    $t = get_term((int) $id, 'package_levels');
                    $out[] = ['term_id' => (int) $id, 'name' => (!is_wp_error($t) && $t) ? (string) $t->name : ''];
                }
                return $out;
            };
            if (!$dry_run && ($cur_ids !== $target_ids)) {
                wp_set_object_terms($tour_id, $target_ids, 'package_levels', false);
            }
            return [
                'ok' => true,
                'contract' => 'mad4b.cruise-package-sync.v1',
                'dry_run' => $dry_run,
                'tour_id' => $tour_id,
                'tour_title' => trim(html_entity_decode((string) get_the_title($tour_id), ENT_QUOTES, 'UTF-8')),
                'tour_mode' => $tour_mode,
                'property_id' => $prop_id,
                'property_title' => trim(html_entity_decode((string) get_the_title($prop_id), ENT_QUOTES, 'UTF-8')),
                'effective_mode' => $effective_mode,
                'changed' => ($cur_ids !== $target_ids),
                'before_terms' => $label_terms($cur_ids),
                'after_terms' => $label_terms($target_ids),
                'added_terms' => $label_terms($added_ids),
                'removed_terms' => $label_terms($removed_ids),
            ];
        }

        public static function prune_stale_rates(int $tour_id, string $action = 'trash', bool $dry_run = true): array {
            global $wpdb;
            if ($tour_id <= 0 || get_post_type($tour_id) !== 'tours-and-activities') {
                return ['ok' => false, 'error' => 'invalid_tour_id', 'tour_id' => $tour_id];
            }
            $action = in_array($action, ['trash', 'draft'], true) ? $action : 'trash';
            $valid_terms = wp_get_object_terms($tour_id, 'package_levels', ['fields' => 'ids']);
            $valid_ids = (!is_wp_error($valid_terms) && is_array($valid_terms)) ? array_values(array_unique(array_map('intval', $valid_terms))) : [];
            $rate_ids = $wpdb->get_col($wpdb->prepare(
                "SELECT DISTINCT p.ID FROM {$wpdb->posts} p
                 INNER JOIN {$wpdb->postmeta} r ON r.post_id = p.ID
                 WHERE p.post_type = 'tour-rates'
                   AND p.post_status IN ('publish','draft','pending','private')
                   AND r.meta_key IN ('tour_id','related_tour_id','parent_tour_id')
                   AND r.meta_value = %s
                 ORDER BY p.ID ASC",
                (string) $tour_id
            ));
            $matched = [];
            $kept = 0;
            foreach (array_map('intval', $rate_ids) as $rid) {
                $rterms = wp_get_object_terms($rid, 'package_levels', ['fields' => 'ids']);
                $rids = (!is_wp_error($rterms) && is_array($rterms)) ? array_values(array_unique(array_map('intval', $rterms))) : [];
                $is_stale = !empty($valid_ids) && (empty($rids) || empty(array_intersect($rids, $valid_ids)));
                if (!$is_stale) {
                    $kept++;
                    continue;
                }
                $old_status = (string) get_post_status($rid);
                $term_names = [];
                foreach ($rids as $tid) {
                    $t = get_term($tid, 'package_levels');
                    $term_names[] = ['term_id' => $tid, 'name' => (!is_wp_error($t) && $t) ? (string) $t->name : ''];
                }
                if (!$dry_run) {
                    if ($action === 'trash') {
                        wp_trash_post($rid);
                    } else {
                        wp_update_post(['ID' => $rid, 'post_status' => 'draft']);
                    }
                }
                $matched[] = [
                    'rate_id' => $rid,
                    'rate_title' => trim(html_entity_decode((string) get_the_title($rid), ENT_QUOTES, 'UTF-8')),
                    'old_status' => $old_status,
                    'new_status' => $dry_run ? $old_status : $action,
                    'package_terms' => $term_names,
                ];
            }
            return [
                'ok' => true,
                'contract' => 'mad4b.cruise-stale-rates-prune.v1',
                'dry_run' => $dry_run,
                'action' => $action,
                'tour_id' => $tour_id,
                'tour_title' => trim(html_entity_decode((string) get_the_title($tour_id), ENT_QUOTES, 'UTF-8')),
                'valid_package_term_ids' => $valid_ids,
                'total_checked' => count($rate_ids),
                'kept_count' => $kept,
                'stale_count' => count($matched),
                'stale_rates' => array_slice($matched, 0, 100),
            ];
        }

        public static function register_routes(): void {
            $perm = static fn(): bool => current_user_can('manage_options');
            register_rest_route(self::REST_NS, '/ops/cruise-rate-generator/status', ['methods' => 'GET', 'permission_callback' => $perm, 'callback' => static fn(): WP_REST_Response => new WP_REST_Response(self::coverage(), 200)]);
            register_rest_route(self::REST_NS, '/ops/cruise-rate-generator/plan', ['methods' => 'POST', 'permission_callback' => $perm, 'callback' => static fn(WP_REST_Request $r): WP_REST_Response => new WP_REST_Response(self::plan(absint($r->get_param('tour_id')), sanitize_key((string) $r->get_param('mode'))), 200)]);
            register_rest_route(self::REST_NS, '/ops/cruise-rate-generator/apply', ['methods' => 'POST', 'permission_callback' => $perm, 'callback' => static fn(WP_REST_Request $r): WP_REST_Response => new WP_REST_Response(self::apply(absint($r->get_param('tour_id')), sanitize_key((string) $r->get_param('mode')), filter_var($r->get_param('dry_run'), FILTER_VALIDATE_BOOLEAN), true), 200)]);
            register_rest_route(self::REST_NS, '/ops/cruise-rate-generator/sync-package-levels', ['methods' => 'POST', 'permission_callback' => $perm, 'callback' => static function (WP_REST_Request $r): WP_REST_Response {
                $dry = $r->get_param('dry_run');
                $dry_run = ($dry === null) ? true : filter_var($dry, FILTER_VALIDATE_BOOLEAN);
                return new WP_REST_Response(self::sync_package_levels(absint($r->get_param('tour_id')), sanitize_key((string) ($r->get_param('mode') ?: 'replace')), $dry_run), 200);
            }]);
            register_rest_route(self::REST_NS, '/ops/cruise-rate-generator/prune-stale-rates', ['methods' => 'POST', 'permission_callback' => $perm, 'callback' => static function (WP_REST_Request $r): WP_REST_Response {
                $dry = $r->get_param('dry_run');
                $dry_run = ($dry === null) ? true : filter_var($dry, FILTER_VALIDATE_BOOLEAN);
                return new WP_REST_Response(self::prune_stale_rates(absint($r->get_param('tour_id')), sanitize_key((string) ($r->get_param('action') ?: 'trash')), $dry_run), 200);
            }]);
            register_rest_route(self::REST_NS, '/ops/component-rate-engine/preview', ['methods' => ['GET', 'POST'], 'permission_callback' => $perm, 'callback' => static function (WP_REST_Request $r): WP_REST_Response {
                if (!class_exists('MAD4B_Tour_Component_Rate_Engine_V1')) {
                    return new WP_REST_Response(['ok' => false, 'error' => 'engine_unavailable'], 500);
                }
                $tid = absint($r->get_param('tour_id'));
                $season = sanitize_key((string) ($r->get_param('season') ?: 'winter'));
                $curr = strtoupper(sanitize_text_field((string) ($r->get_param('currency') ?: 'USD')));
                return new WP_REST_Response(MAD4B_Tour_Component_Rate_Engine_V1::preview_rate_generation($tid, $season, $curr), 200);
            }]);
            register_rest_route(self::REST_NS, '/ops/component-rate-engine/scan-and-notify', ['methods' => 'POST', 'permission_callback' => $perm, 'callback' => static function (WP_REST_Request $r): WP_REST_Response {
                if (!class_exists('MAD4B_Tour_Component_Rate_Engine_V1')) {
                    return new WP_REST_Response(['ok' => false, 'error' => 'engine_unavailable'], 500);
                }
                $raw = $r->get_param('tour_ids');
                $ids = is_array($raw) ? array_values(array_filter(array_map('absint', $raw))) : [60617, 60437];
                return new WP_REST_Response(MAD4B_Tour_Component_Rate_Engine_V1::scan_and_notify_gaps($ids), 200);
            }]);
        }
    }
    MAD4B_Cruise_Rate_Generator_Ops_V1::boot();
}
