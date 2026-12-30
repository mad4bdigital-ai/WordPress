<?php
if (!defined('ABSPATH')) { exit; }
require_once __DIR__ . '/mad4b-automation-policy-v1.php';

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
            $season_pricing_cache = [];
            foreach ($dims['seasons'] as $s) {
                $s_slug = strtolower(trim((string) ($s['slug'] ?? 'winter')));
                if (!isset($season_pricing_cache[$s_slug])) {
                    $s_key = (strpos($s_slug, 'summer') !== false) ? 'summer' : 'winter';
                    if (class_exists('MAD4B_Tour_Component_Rate_Engine_V1')) {
                        $comp = MAD4B_Tour_Component_Rate_Engine_V1::resolve_tour_components((int) $dims['tour_id'], $s_key, (string) ($dims['pricing']['currency'] ?? 'USD'));
                        $season_pricing_cache[$s_slug] = is_array($comp['units_by_package'] ?? null) && !empty($comp['units_by_package'])
                            ? $comp['units_by_package']
                            : (array) ($dims['unit_pricing_by_package'] ?? []);
                    } else {
                        $season_pricing_cache[$s_slug] = (array) ($dims['unit_pricing_by_package'] ?? []);
                    }
                }
                $s_unit_pricing = $season_pricing_cache[$s_slug];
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
                                        'pricing' => (isset($s_unit_pricing[(int) $pk['term_id']]) && (int) ($s_unit_pricing[(int) $pk['term_id']]['double_price'] ?? 0) > 0) ? array_merge($dims['pricing'], $s_unit_pricing[(int) $pk['term_id']]) : $dims['pricing'], 'program_source' => $dims['program_source'], 'mode' => $mode,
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
                    'expected_rates' => count($rows), 'existing_rates' => $t_ex, 'missing_rates' => $t_m, 'blockers' => array_values(array_filter([count($dims['seasons'])===0?'missing_season_terms':null, count($dims['programs'])===0?'missing_program_terms':null, count($dims['packages'])===0?'missing_package_terms':null])),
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
                    $sgl_chk = (int) $r['pricing']['single_price'];
                    $trp_chk = (int) $r['pricing']['triple_price'];
                    if ($dbl > 0 && (($sgl_chk > 0 && $sgl_chk < $dbl) || ($trp_chk > 0 && $trp_chk > $dbl))) {
                        $stop = '1';
                        $guard = 'occupancy_monotonicity_violation';
                    }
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
                        'related_properties_id' => ((int) ($tp['property_id'] ?? get_post_meta((int) $r['tour_id'], 'related_property_id', true)) > 0) ? [(string) ((int) ($tp['property_id'] ?? get_post_meta((int) $r['tour_id'], 'related_property_id', true)))] : '',
                        '_mad4b_cruise_stage_property_ids_v1' => ((int) ($tp['property_id'] ?? get_post_meta((int) $r['tour_id'], 'related_property_id', true)) > 0) ? [(string) ((int) ($tp['property_id'] ?? get_post_meta((int) $r['tour_id'], 'related_property_id', true)))] : '',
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

        private static function record_job(string $op, array $sum): void {
            $l = get_option('mad4b_ops_job_ledger_v1', []); $l = is_array($l)?$l:[];
            $l[] = array_merge(['op'=>$op,'recorded_at'=>gmdate('c')], $sum);
            if (count($l)>50) $l = array_slice($l,-50);
            update_option('mad4b_ops_job_ledger_v1', $l, false);
        }
        private static function expand_tr(int $pid, bool $inc): array {
            $ids = [$pid];
            if ($inc && function_exists('apply_filters')) {
                $trid = apply_filters('wpml_element_trid', null, $pid, 'post_'.get_post_type($pid));
                $trs = $trid ? apply_filters('wpml_get_element_translations', null, $trid, 'post_'.get_post_type($pid)) : null;
                if (is_array($trs)) foreach ($trs as $tr) { $e = is_object($tr)?(int)($tr->element_id??0):(int)($tr['element_id']??0); if ($e>0) $ids[]=$e; }
            }
            return array_values(array_unique(array_filter($ids)));
        }
        private static function lbl_t(array $ids, string $tax): array {
            $o=[]; foreach ($ids as $id) { $t=get_term((int)$id,$tax); $o[]=['term_id'=>(int)$id,'name'=>($t&&!is_wp_error($t))?(string)$t->name:'']; } return $o;
        }
        public static function sync_package_levels(int $tid, string $mode='replace', bool $dry=true, bool $inc=true): array {
            if ($tid<=0||get_post_type($tid)!=='tours-and-activities') return ['ok'=>false,'error'=>'invalid_tour_id','tour_id'=>$tid];
            $pid=(int)get_post_meta($tid,'related_property_id',true); if ($pid<=0) return ['ok'=>false,'error'=>'missing_related_property_id','tour_id'=>$tid];
            $p_ids=wp_get_object_terms($pid,'package_levels',['fields'=>'ids']); $p_ids=is_array($p_ids)?array_values(array_unique(array_map('intval',$p_ids))):[]; sort($p_ids);
            if (!$p_ids) return ['ok'=>false,'error'=>'property_has_no_package_levels','property_id'=>$pid];
            $em=(get_post_meta($tid,'tour_mode',true)==='cruise_tour'||$mode!=='append')?'replace':'append';
            $res=[]; foreach (self::expand_tr($tid,$inc) as $id) {
                $c=wp_get_object_terms($id,'package_levels',['fields'=>'ids']); $c=is_array($c)?array_values(array_unique(array_map('intval',$c))):[]; sort($c);
                $tg=$em==='append'?array_values(array_unique(array_merge($c,$p_ids))):$p_ids; sort($tg);
                if (!$dry && $c!==$tg) wp_set_object_terms($id,$tg,'package_levels',false);
                $res[]=['tour_id'=>$id,'tour_title'=>trim(html_entity_decode((string)get_the_title($id),ENT_QUOTES,'UTF-8')),'changed'=>$c!==$tg,'after_terms'=>self::lbl_t($tg,'package_levels')];
            }
            if (!$dry) self::record_job('sync_package_levels',['tour_id'=>$tid,'posts'=>count($res)]);
            return ['ok'=>true,'dry_run'=>$dry,'effective_mode'=>$em,'include_translations'=>$inc,'property_id'=>$pid,'property_title'=>trim(html_entity_decode((string)get_the_title($pid),ENT_QUOTES,'UTF-8')),'results'=>$res];
        }
        public static function sync_seasons(int $tid, array $sids, string $mode='replace', bool $dry=true, bool $inc=true, bool $sp=true): array {
            if ($tid<=0||get_post_type($tid)!=='tours-and-activities') return ['ok'=>false,'error'=>'invalid_tour_id'];
            $sids=array_values(array_unique(array_filter(array_map('intval',$sids)))); sort($sids);
            if (!$sids) return ['ok'=>false,'error'=>'empty_season_term_ids'];
            $mode=($mode==='append')?'append':'replace'; $targets=self::expand_tr($tid,$inc);
            $pid=(int)get_post_meta($tid,'related_property_id',true);
            if ($sp && $pid>0 && get_post_type($pid)==='properties') $targets[]=$pid;
            $res=[]; foreach (array_unique($targets) as $id) {
                $c=wp_get_object_terms($id,'season',['fields'=>'ids']); $c=is_array($c)?array_values(array_unique(array_map('intval',$c))):[]; sort($c);
                $tg=$mode==='append'?array_values(array_unique(array_merge($c,$sids))):$sids; sort($tg);
                if (!$dry && $c!==$tg) wp_set_object_terms($id,$tg,'season',false);
                $res[]=['post_id'=>$id,'post_type'=>get_post_type($id),'title'=>trim(html_entity_decode((string)get_the_title($id),ENT_QUOTES,'UTF-8')),'changed'=>$c!==$tg,'after_terms'=>self::lbl_t($tg,'season')];
            }
            if (!$dry) self::record_job('sync_seasons',['tour_id'=>$tid,'season_term_ids'=>$sids,'posts'=>count($res)]);
            return ['ok'=>true,'dry_run'=>$dry,'mode'=>$mode,'include_translations'=>$inc,'sync_property'=>$sp,'results'=>$res];
        }
        public static function prune_stale_rates(int $tid, string $action='trash', bool $dry=true, int $limit=25, int $offset=0): array {
            global $wpdb; if ($tid<=0) return ['ok'=>false,'error'=>'invalid_tour_id'];
            $action=in_array($action,['trash','draft'],true)?$action:'trash'; $limit=max(1,min(100,$limit)); $offset=max(0,$offset);
            $vt=wp_get_object_terms($tid,'package_levels',['fields'=>'ids']); $vt=is_array($vt)?array_values(array_unique(array_map('intval',$vt))):[];
            $rids=$wpdb->get_col($wpdb->prepare("SELECT DISTINCT p.ID FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} r ON r.post_id=p.ID WHERE p.post_type='tour-rates' AND p.post_status IN ('publish','draft','pending','private') AND r.meta_key IN ('tour_id','related_tour_id','parent_tour_id') AND r.meta_value=%s ORDER BY p.ID ASC",(string)$tid));
            $st=[]; $kept=0; foreach (array_map('intval',$rids) as $rid) { $rt=wp_get_object_terms($rid,'package_levels',['fields'=>'ids']); $rt=is_array($rt)?array_map('intval',$rt):[]; if ($vt && (!$rt||!array_intersect($rt,$vt))) $st[]=['rid'=>$rid,'rt'=>$rt]; else $kept++; }
            $sl=array_slice($st,$offset,$limit); $bid='prune_'.$tid.'_'.gmdate('YmdHis'); $m=[];
            foreach ($sl as $it) { $rid=$it['rid']; $os=(string)get_post_status($rid); if (!$dry) { update_post_meta($rid,'_mad4b_pruned_batch_id',$bid); update_post_meta($rid,'_mad4b_pruned_prev_status',$os); $action==='trash'?wp_trash_post($rid):wp_update_post(['ID'=>$rid,'post_status'=>'draft']); } $m[]=['rate_id'=>$rid,'old_status'=>$os,'new_status'=>$dry?$os:$action,'terms'=>self::lbl_t($it['rt'],'package_levels')]; }
            $rem=max(0,count($st)-($offset+count($sl))); if (!$dry && $m) self::record_job('prune_stale_rates',['batch_id'=>$bid,'tour_id'=>$tid,'processed'=>count($m),'remaining'=>$rem]);
            return ['ok'=>true,'dry_run'=>$dry,'batch_id'=>$dry?null:$bid,'action'=>$action,'total_checked'=>count($rids),'kept_count'=>$kept,'stale_total'=>count($st),'processed_count'=>count($m),'remaining_count'=>$rem,'has_more'=>$rem>0,'stale_rates'=>$m];
        }
        public static function restore_pruned_batch(string $bid, bool $dry=true): array {
            global $wpdb; $bid=sanitize_text_field($bid); if ($bid==='') return ['ok'=>false,'error'=>'missing_batch_id'];
            $ids=$wpdb->get_col($wpdb->prepare("SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key='_mad4b_pruned_batch_id' AND meta_value=%s",$bid));
            $out=[]; foreach (array_map('intval',$ids) as $rid) { $pv=(string)(get_post_meta($rid,'_mad4b_pruned_prev_status',true)?:'draft'); if (!$dry) { wp_untrash_post($rid); wp_update_post(['ID'=>$rid,'post_status'=>$pv]); } $out[]=['rate_id'=>$rid,'status'=>$pv]; }
            if (!$dry && $out) self::record_job('restore_pruned_batch',['batch_id'=>$bid,'count'=>count($out)]);
            return ['ok'=>true,'dry_run'=>$dry,'batch_id'=>$bid,'count'=>count($out),'restored'=>array_slice($out,0,50)];
        }
        public static function register_routes(): void {
            $perm = static fn(): bool => current_user_can('manage_options');
            register_rest_route(self::REST_NS,'/ops/cruise-rate-generator/status',['methods'=>'GET','permission_callback'=>$perm,'callback'=>static fn():WP_REST_Response=>new WP_REST_Response(self::coverage(),200)]);
            register_rest_route(self::REST_NS,'/ops/cruise-rate-generator/plan',['methods'=>'POST','permission_callback'=>$perm,'callback'=>static fn(WP_REST_Request $r):WP_REST_Response=>new WP_REST_Response(self::plan(absint($r->get_param('tour_id')),sanitize_key((string)$r->get_param('mode'))),200)]);
            register_rest_route(self::REST_NS,'/ops/cruise-rate-generator/apply',['methods'=>'POST','permission_callback'=>$perm,'callback'=>static fn(WP_REST_Request $r):WP_REST_Response=>new WP_REST_Response(self::apply(absint($r->get_param('tour_id')),sanitize_key((string)$r->get_param('mode')),filter_var($r->get_param('dry_run'),FILTER_VALIDATE_BOOLEAN),true),200)]);
            register_rest_route(self::REST_NS,'/ops/cruise-rate-generator/sync-package-levels',['methods'=>'POST','permission_callback'=>$perm,'callback'=>static fn(WP_REST_Request $r):WP_REST_Response=>new WP_REST_Response(self::sync_package_levels(absint($r->get_param('tour_id')),sanitize_key((string)($r->get_param('mode')?:'replace')),$r->get_param('dry_run')===null?true:filter_var($r->get_param('dry_run'),FILTER_VALIDATE_BOOLEAN),$r->get_param('include_translations')===null?true:filter_var($r->get_param('include_translations'),FILTER_VALIDATE_BOOLEAN)),200)]);
            register_rest_route(self::REST_NS,'/ops/cruise-rate-generator/sync-seasons',['methods'=>'POST','permission_callback'=>$perm,'callback'=>static fn(WP_REST_Request $r):WP_REST_Response=>new WP_REST_Response(self::sync_seasons(absint($r->get_param('tour_id')),is_array($r->get_param('season_term_ids'))?array_map('absint',$r->get_param('season_term_ids')):[],sanitize_key((string)($r->get_param('mode')?:'replace')),$r->get_param('dry_run')===null?true:filter_var($r->get_param('dry_run'),FILTER_VALIDATE_BOOLEAN),$r->get_param('include_translations')===null?true:filter_var($r->get_param('include_translations'),FILTER_VALIDATE_BOOLEAN),$r->get_param('sync_property')===null?true:filter_var($r->get_param('sync_property'),FILTER_VALIDATE_BOOLEAN)),200)]);
            register_rest_route(self::REST_NS,'/ops/cruise-rate-generator/prune-stale-rates',['methods'=>'POST','permission_callback'=>$perm,'callback'=>static fn(WP_REST_Request $r):WP_REST_Response=>new WP_REST_Response(self::prune_stale_rates(absint($r->get_param('tour_id')),sanitize_key((string)($r->get_param('action')?:'trash')),$r->get_param('dry_run')===null?true:filter_var($r->get_param('dry_run'),FILTER_VALIDATE_BOOLEAN),$r->get_param('limit')!==null?absint($r->get_param('limit')):25,absint($r->get_param('offset'))),200)]);
            register_rest_route(self::REST_NS,'/ops/cruise-rate-generator/restore-batch',['methods'=>'POST','permission_callback'=>$perm,'callback'=>static fn(WP_REST_Request $r):WP_REST_Response=>new WP_REST_Response(self::restore_pruned_batch((string)$r->get_param('batch_id'),$r->get_param('dry_run')===null?true:filter_var($r->get_param('dry_run'),FILTER_VALIDATE_BOOLEAN)),200)]);
            register_rest_route(self::REST_NS,'/ops/component-rate-engine/preview',['methods'=>['GET','POST'],'permission_callback'=>$perm,'callback'=>static fn(WP_REST_Request $r):WP_REST_Response=>new WP_REST_Response(MAD4B_Tour_Component_Rate_Engine_V1::preview_rate_generation(absint($r->get_param('tour_id')),sanitize_key((string)($r->get_param('season')?:'winter')),strtoupper(sanitize_text_field((string)($r->get_param('currency')?:'USD')))),200)]);
            register_rest_route(self::REST_NS,'/ops/component-rate-engine/scan-and-notify',['methods'=>'POST','permission_callback'=>$perm,'callback'=>static fn(WP_REST_Request $r):WP_REST_Response=>new WP_REST_Response(MAD4B_Tour_Component_Rate_Engine_V1::scan_and_notify_gaps(is_array($r->get_param('tour_ids'))?array_map('absint',$r->get_param('tour_ids')):[60617,60437]),200)]);
            register_rest_route(self::REST_NS,'/ops/component-rate-engine/jobs',['methods'=>'GET','permission_callback'=>$perm,'callback'=>static function():WP_REST_Response{ $nx=wp_next_scheduled('mad4b_component_pricing_gap_scan_cron_v1'); return new WP_REST_Response(['ok'=>true,'gap_scan_cron_next_utc'=>$nx?gmdate('c',$nx):null,'last_gap_scan'=>get_option('_mad4b_component_pricing_last_scan_v1',null),'recent_jobs'=>array_reverse((array)get_option('mad4b_ops_job_ledger_v1',[]))],200); }]);
        }
    }
    MAD4B_Cruise_Rate_Generator_Ops_V1::boot();
}
