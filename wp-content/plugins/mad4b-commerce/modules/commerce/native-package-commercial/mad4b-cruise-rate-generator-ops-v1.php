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
                                        'pricing' => $dims['pricing'], 'program_source' => $dims['program_source'], 'mode' => $mode,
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
            $tours = []; $exp = 0; $ex = 0; $miss = 0;
            foreach ($tids as $tid) {
                $dims = MAD4B_Cruise_Rate_Generator_V1::resolve_dimensions($tid, $cfg);
                $rows = self::build_rows($dims, $mode);
                $t_ex = 0; $t_m = 0;
                foreach ($rows as $r) { if (isset($ex_map[$r['matrix_key']])) { $t_ex++; } else { $t_m++; } }
                $exp += count($rows); $ex += $t_ex; $miss += $t_m;
                $tours[] = [
                    'tour_id' => $tid, 'title' => $dims['title'], 'program_source' => $dims['program_source'],
                    'seasons_count' => count($dims['seasons']), 'programs_count' => count($dims['programs']),
                    'packages_count' => count($dims['packages']), 'days_count' => count($dims['days']),
                    'day_times_count' => count($dims['day_times']), 'origins_count' => count($dims['origins']),
                    'expected_rates' => count($rows), 'existing_rates' => $t_ex, 'missing_rates' => $t_m,
                    'pricing' => $dims['pricing'], 'rows' => $rows,
                ];
            }
            return [
                'contract' => 'mad4b.cruise-rate-generator-plan.v1', 'mode' => $mode,
                'tours_count' => count($tids), 'expected_total' => $exp,
                'existing_total' => $ex, 'missing_total' => $miss,
                'tours' => $tours, 'generated_at' => gmdate('c'),
            ];
        }

        public static function apply(int $tour_id = 0, string $mode = '', bool $dry_run = false, bool $run_gate = true): array {
            $cfg = MAD4B_Cruise_Rate_Generator_V1::config();
            $plan = self::plan($tour_id, $mode);
            if ($dry_run) { return $plan; }
            $ex_map = self::existing_map();
            $today = gmmktime(0, 0, 0, (int) gmdate('n'), (int) gmdate('j'), (int) gmdate('Y'));
            $created = []; $skipped = 0;
            foreach ($plan['tours'] as $tp) {
                foreach ($tp['rows'] as $r) {
                    $mk = (string) $r['matrix_key'];
                    if (isset($ex_map[$mk])) { $skipped++; continue; }
                    $nid = wp_insert_post(['post_type' => 'tour-rates', 'post_status' => 'publish', 'post_title' => $r['title']], true);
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
                        'has_properties' => !empty($r['pricing']['has_property_units']) ? '1' : '0',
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
                        '_mad4b_booking_guard' => $guard,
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
            $out = ['contract' => 'mad4b.cruise-rate-generator-result.v1', 'mode' => $plan['mode'], 'created_count' => count($created), 'skipped_existing_count' => $skipped, 'created_ids' => $created, 'generated_at' => gmdate('c')];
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

        public static function register_routes(): void {
            $perm = static fn(): bool => current_user_can('manage_options');
            register_rest_route(self::REST_NS, '/ops/cruise-rate-generator/status', ['methods' => 'GET', 'permission_callback' => $perm, 'callback' => static fn(): WP_REST_Response => new WP_REST_Response(self::coverage(), 200)]);
            register_rest_route(self::REST_NS, '/ops/cruise-rate-generator/plan', ['methods' => 'POST', 'permission_callback' => $perm, 'callback' => static fn(WP_REST_Request $r): WP_REST_Response => new WP_REST_Response(self::plan(absint($r->get_param('tour_id')), sanitize_key((string) $r->get_param('mode'))), 200)]);
            register_rest_route(self::REST_NS, '/ops/cruise-rate-generator/apply', ['methods' => 'POST', 'permission_callback' => $perm, 'callback' => static fn(WP_REST_Request $r): WP_REST_Response => new WP_REST_Response(self::apply(absint($r->get_param('tour_id')), sanitize_key((string) $r->get_param('mode')), filter_var($r->get_param('dry_run'), FILTER_VALIDATE_BOOLEAN), true), 200)]);
        }
    }
    MAD4B_Cruise_Rate_Generator_Ops_V1::boot();
}
