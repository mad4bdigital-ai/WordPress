<?php
if (!defined('ABSPATH')) { exit; }

if (!class_exists('MAD4B_Cruise_Rate_Generator_V1', false)) {
    final class MAD4B_Cruise_Rate_Generator_V1 {
        const CONFIG_OPT = 'mad4b_cruise_rate_generator_config_v1';

        public static function config(): array {
            $defaults = [
                'enabled' => true,
                'mode' => 'essential',
                'currency' => 'USD',
                'markup_factor' => 1.20,
                'excluded_program_term_ids' => [2351],
                'stop_sale_pending_contract' => false,
                'strict_assigned_dimensions_only' => true,
                'allow_default_season_fallback' => false,
                'duration_to_program_map' => [168 => 2348, 169 => 2349, 444 => 2350],
                'seasons' => [
                    ['term_id' => 2731, 'slug' => 'summer', 'label' => 'Summer', 'start_date' => '2026-05-01', 'end_date' => '2026-09-30'],
                    ['term_id' => 2736, 'slug' => 'winter', 'label' => 'Winter', 'start_date' => '2026-10-01', 'end_date' => '2027-04-30'],
                ],
            ];
            $saved = get_option(self::CONFIG_OPT, []);
            $cfg = array_merge($defaults, is_array($saved) ? $saved : []);
            $dyn = get_option('mad4b_dynamic_dimension_markup_v1', []);
            if (is_array($dyn) && !empty($dyn['type_rules'])) {
                foreach ((array) $dyn['type_rules'] as $r) {
                    if ((int) ($r['term_id'] ?? 0) === 193 && !empty($r['enabled']) && !empty($r['factor_percent'])) {
                        $cfg['markup_factor'] = round(((float) $r['factor_percent']) / 100.0, 4);
                        break;
                    }
                }
            }
            return $cfg;
        }

        public static function get_en_cruise_tour_ids(int $tour_id = 0): array {
            global $wpdb;
            if ($tour_id > 0) {
                return (get_post_meta($tour_id, 'tour_mode', true) === 'cruise_tour' && get_post_status($tour_id) === 'publish') ? [$tour_id] : [];
            }
            $ids = array_map('intval', (array) $wpdb->get_col("
                SELECT DISTINCT p.ID FROM {$wpdb->posts} p
                INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = 'tour_mode' AND pm.meta_value = 'cruise_tour'
                WHERE p.post_type = 'tours-and-activities' AND p.post_status = 'publish' ORDER BY p.ID ASC
            "));
            $en = [];
            foreach ($ids as $id) {
                $lang = apply_filters('wpml_post_language_details', null, $id);
                $lc = is_array($lang) ? (string) ($lang['language_code'] ?? '') : 'en';
                $is_vessel = (get_post_meta($id, '_mad4b_is_specific_vessel_cruise', true) === '1' || trim((string) get_post_meta($id, 'cruise_runs', true)) !== '');
                if (($lc === '' || $lc === 'en') && $is_vessel) { $en[] = $id; }
            }
            return $en;
        }


        /** Read real cabin `units` prices grouped by `package_levels` term_id (no fabrication). */
        public static function resolve_unit_pricing_by_package(int $tour_id, float $markup_factor = 1.20): array {
            global $wpdb;
            $prop_id = 0;
            if (class_exists('MAD4B_Nile_Board_Property_Inheritance_V1', false)) {
                $prop_id = (int) MAD4B_Nile_Board_Property_Inheritance_V1::property($tour_id);
            }
            if ($prop_id <= 0) {
                $prop_id = absint(get_post_meta($tour_id, 'related_property_id', true));
            }
            if ($prop_id <= 0) { return []; }
            if (class_exists('MAD4B_Unit_Tier_Pricing_Bridge_V1', false)) {
                $bridged = MAD4B_Unit_Tier_Pricing_Bridge_V1::resolve_by_package([$prop_id], $markup_factor);
                if (!empty($bridged)) { return $bridged; }
            }
            $unit_ids = array_map('intval', (array) $wpdb->get_col($wpdb->prepare("
                SELECT DISTINCT p.ID FROM {$wpdb->posts} p
                LEFT JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = 'related_property_id'
                WHERE p.post_type = 'units' AND p.post_status = 'publish'
                  AND (p.post_parent = %d OR pm.meta_value = %d)
            ", $prop_id, $prop_id)));
            if (empty($unit_ids)) { return []; }
            $out = [];
            foreach ($unit_ids as $uid) {
                $pkgs = wp_get_object_terms($uid, 'package_levels', ['fields' => 'ids']);
                if (is_wp_error($pkgs) || empty($pkgs)) { continue; }
                $dbl = (float) (get_post_meta($uid, 'double_price', true) ?: get_post_meta($uid, 'unit_price', true) ?: get_post_meta($uid, 'base_price', true));
                if ($dbl <= 0) { continue; }
                $sgl = (float) get_post_meta($uid, 'single_price', true);
                $trp = (float) get_post_meta($uid, 'triple_price', true);
                $dbl_m = (int) round($dbl * $markup_factor);
                $sgl_m = $sgl > 0 ? (int) round($sgl * $markup_factor) : (int) round($dbl_m * 1.60);
                $trp_m = $trp > 0 ? (int) round($trp * $markup_factor) : (int) max(0, $dbl_m - 40);
                foreach ($pkgs as $pk_tid) {
                    $pk_tid = (int) $pk_tid;
                    if (!isset($out[$pk_tid]) || $dbl_m < $out[$pk_tid]['double_price']) {
                        $out[$pk_tid] = [
                            'unit_id' => $uid,
                            'property_id' => $prop_id,
                            'single_price' => $sgl_m,
                            'double_price' => $dbl_m,
                            'triple_price' => $trp_m,
                            'has_property_units' => true,
                            'basis' => 'property_unit:' . $uid . '_x_' . $markup_factor,
                        ];
                    }
                }
            }
            return $out;
        }

        /** Validation gate: inspect real price, cabin-unit, and included-service differences across package tiers. */
        public static function validate_package_tier_differentiation(array $dims): array {
            $policy = get_option('mad4b_package_tier_parity_policy_v1', []);
            if (!is_array($policy)) { $policy = []; }
            $rank_map = is_array($policy['rank_order'] ?? null) ? $policy['rank_order'] : ['silver' => 10, 'gold' => 20, 'platinum' => 30, 'diamond' => 40];
            $suppress_on_tie = !empty($policy['suppress_higher_on_tie']);

            $packages = (array) ($dims['packages'] ?? []);
            $unit_map = (array) ($dims['unit_pricing_by_package'] ?? []);
            $fallback_dbl = (int) ($dims['pricing']['double_price'] ?? 0);

            $tiers = [];
            foreach ($packages as $pk) {
                $tid = (int) ($pk['term_id'] ?? 0);
                $slug = strtolower((string) ($pk['slug'] ?? ''));
                $tier_key = '';
                $rank = 999;
                foreach ($rank_map as $rk => $rv) {
                    if (strpos($slug, (string) $rk) !== false) {
                        $tier_key = (string) $rk;
                        $rank = (int) $rv;
                        break;
                    }
                }
                if ($tier_key === '') { $tier_key = $slug; }
                $rules = get_term_meta($tid, 'mad4b_package_service_rules_v1', true);
                if (!is_array($rules)) { $rules = []; }
                $included = [];
                foreach ($rules as $sk => $sv) {
                    if (strtolower((string) $sv) === 'included') { $included[] = (string) $sk; }
                }
                sort($included);
                $has_unit = ($tid > 0 && isset($unit_map[$tid]) && (int) ($unit_map[$tid]['double_price'] ?? 0) > 0);
                $eff_dbl = $has_unit ? (int) $unit_map[$tid]['double_price'] : $fallback_dbl;
                $tiers[] = [
                    'term_id' => $tid,
                    'slug' => $slug,
                    'name' => (string) ($pk['name'] ?? ''),
                    'tier' => $tier_key,
                    'rank' => $rank,
                    'double_price' => $eff_dbl,
                    'has_unit_pricing' => $has_unit,
                    'included_services' => $included,
                    'service_signature' => implode(',', $included),
                ];
            }
            usort($tiers, static fn($a, $b) => $a['rank'] <=> $b['rank']);

            $warnings = [];
            $suppressed_term_ids = [];
            $has_any_unit_pricing = false;
            foreach ($tiers as $t) {
                if (!empty($t['has_unit_pricing'])) { $has_any_unit_pricing = true; break; }
            }
            if (!$has_any_unit_pricing && count($tiers) >= 2) {
                $warnings[] = [
                    'code' => 'cruise_property_units_missing',
                    'severity' => 'medium',
                    'message' => 'No linked cabin units with package-level pricing found; rates fall back to flat tour_start_cost.',
                ];
            }
            $prop_id = 0;
            $tour_id_chk = (int) ($dims['tour_id'] ?? 0);
            if ($tour_id_chk > 0) {
                if (class_exists('MAD4B_Nile_Board_Property_Inheritance_V1', false)) {
                    $prop_id = (int) MAD4B_Nile_Board_Property_Inheritance_V1::property($tour_id_chk);
                }
                if ($prop_id <= 0) {
                    $prop_id = absint(get_post_meta($tour_id_chk, 'related_property_id', true));
                }
            }
            $prop_amenities = [];
            if ($prop_id > 0) {
                $pa = wp_get_object_terms($prop_id, 'amenities', ['fields' => 'slugs']);
                if (!is_wp_error($pa) && is_array($pa)) {
                    $prop_amenities = array_values($pa);
                }
            }
            if ($prop_id > 0 && empty($prop_amenities)) {
                $warnings[] = [
                    'code' => 'cruise_property_amenities_missing',
                    'severity' => 'medium',
                    'property_id' => $prop_id,
                    'message' => 'Linked property has no amenities taxonomy terms assigned.',
                ];
            }

            $n = count($tiers);
            for ($i = 0; $i < $n; $i++) {
                for ($j = $i + 1; $j < $n; $j++) {
                    $lo = $tiers[$i];
                    $hi = $tiers[$j];
                    if ($lo['double_price'] <= 0 || $hi['double_price'] <= 0) { continue; }
                    if ($lo['double_price'] === $hi['double_price']) {
                        $same_services = ($lo['service_signature'] === $hi['service_signature']);
                        if ($same_services) {
                            $warnings[] = [
                                'code' => 'package_tier_price_tie_no_service_diff',
                                'severity' => 'high',
                                'lower_tier' => $lo['tier'],
                                'higher_tier' => $hi['tier'],
                                'lower_term_id' => $lo['term_id'],
                                'higher_term_id' => $hi['term_id'],
                                'double_price' => $lo['double_price'],
                                'suppressed' => $suppress_on_tie,
                            ];
                            if ($suppress_on_tie && $hi['term_id'] > 0) {
                                $suppressed_term_ids[$hi['term_id']] = true;
                            }
                        } else {
                            $added = array_values(array_diff($hi['included_services'], $lo['included_services']));
                            $warnings[] = [
                                'code' => 'package_tier_price_tie_with_service_diff',
                                'severity' => 'medium',
                                'lower_tier' => $lo['tier'],
                                'higher_tier' => $hi['tier'],
                                'lower_term_id' => $lo['term_id'],
                                'higher_term_id' => $hi['term_id'],
                                'double_price' => $lo['double_price'],
                                'added_services' => $added,
                            ];
                        }
                    }
                }
            }

            return [
                'contract' => 'mad4b.rate-gen-differentiation-gate.v1',
                'has_unit_pricing' => $has_any_unit_pricing,
                'property_id' => $prop_id,
                'property_amenities_count' => count($prop_amenities),
                'tiers' => $tiers,
                'warnings' => $warnings,
                'suppressed_package_term_ids' => array_map('intval', array_keys($suppressed_term_ids)),
                'has_high_severity_warning' => count(array_filter($warnings, static fn($w) => ($w['severity'] ?? '') === 'high')) > 0,
            ];
        }

        public static function resolve_dimensions(int $tour_id, array $cfg = []): array {
            $cfg = !empty($cfg) ? $cfg : self::config();
            $excl = array_map('intval', (array) ($cfg['excluded_program_term_ids'] ?? [2351]));

            $seasons = [];
            $t_seasons = wp_get_object_terms($tour_id, 'season');
            if (!is_wp_error($t_seasons) && !empty($t_seasons)) {
                $by_tid = [];
                foreach ((array) $cfg['seasons'] as $sd) { $by_tid[(int) $sd['term_id']] = $sd; }
                foreach ($t_seasons as $st) {
                    $tid = (int) $st->term_id;
                    $seasons[] = $by_tid[$tid] ?? ['term_id' => $tid, 'slug' => $st->slug, 'label' => $st->name, 'start_date' => '2026-10-01', 'end_date' => '2027-04-30'];
                }
            } elseif (!empty($cfg['allow_default_season_fallback'])) {
                $seasons = (array) $cfg['seasons'];
            } else {
                $seasons = [];
            }

            $programs = [];
            $prog_src = 'taxonomy:programs';
            $p_terms = wp_get_object_terms($tour_id, 'programs');
            if (!is_wp_error($p_terms)) {
                foreach ($p_terms as $pt) {
                    if (!in_array((int) $pt->term_id, $excl, true)) {
                        $programs[] = ['term_id' => (int) $pt->term_id, 'slug' => $pt->slug, 'name' => $pt->name];
                    }
                }
            }
            if (empty($programs)) {
                $dmap = (array) ($cfg['duration_to_program_map'] ?? []);
                $d_terms = wp_get_object_terms($tour_id, 'duration-options');
                $seen = [];
                if (!is_wp_error($d_terms)) {
                    foreach ($d_terms as $dt) {
                        $mp = (int) ($dmap[(int) $dt->term_id] ?? 0);
                        if ($mp > 0 && !isset($seen[$mp])) {
                            $mt = get_term($mp, 'programs');
                            if ($mt && !is_wp_error($mt)) {
                                $seen[$mp] = true;
                                $programs[] = ['term_id' => (int) $mt->term_id, 'slug' => $mt->slug, 'name' => $mt->name];
                            }
                        }
                    }
                }
                if (!empty($programs)) { $prog_src = 'fallback:duration-options'; }
            }

            $packages = [];
            $pk_terms = wp_get_object_terms($tour_id, 'package_levels');
            if (!is_wp_error($pk_terms)) {
                foreach ($pk_terms as $pk) { $packages[] = ['term_id' => (int) $pk->term_id, 'slug' => $pk->slug, 'name' => $pk->name]; }
            }

            $days = [];
            $dw = wp_get_object_terms($tour_id, 'schudle-days-of-weak');
            if (!is_wp_error($dw)) { foreach ($dw as $d) { $days[] = ['term_id' => (int) $d->term_id, 'slug' => $d->slug, 'name' => $d->name]; } }

            $times = [];
            $tm = wp_get_object_terms($tour_id, 'day-times');
            if (!is_wp_error($tm)) { foreach ($tm as $t) { $times[] = ['term_id' => (int) $t->term_id, 'slug' => $t->slug, 'name' => $t->name]; } }

            $origins = [];
            $ds = wp_get_object_terms($tour_id, 'destinations');
            if (!is_wp_error($ds)) {
                foreach ($ds as $d) {
                    if (!in_array((int) $d->term_id, [2306, 665], true)) {
                        $origins[] = ['term_id' => (int) $d->term_id, 'slug' => $d->slug, 'name' => $d->name];
                    }
                }
            }
            if (empty($origins)) {
                $om = (int) get_post_meta($tour_id, 'tour_origin_location_term', true);
                if ($om > 0 && ($ot = get_term($om, 'destinations')) && !is_wp_error($ot)) {
                    $origins[] = ['term_id' => (int) $ot->term_id, 'slug' => $ot->slug, 'name' => $ot->name];
                }
            }

            $sc = (float) get_post_meta($tour_id, 'tour_start_cost', true);
            $sp = (float) get_post_meta($tour_id, 'start_price', true);
            $f  = (float) ($cfg['markup_factor'] ?? 1.20);
            if ($sc > 0) {
                $dbl = (int) round($sc * $f);
                $sgl = (int) round($dbl * 1.60);
                $trp = (int) max(0, $dbl - 40);
                $basis = sprintf('tour_start_cost(%s)_x_%s_pending_contract', $sc, $f);
            } elseif ($sp > 0) {
                $dbl = (int) round($sp);
                $sgl = (int) round($dbl * 1.60);
                $trp = (int) max(0, $dbl - 40);
                $basis = sprintf('tour_start_price(%s)_pending_contract', $sp);
            } else {
                $dbl = $sgl = $trp = 0;
                $basis = 'pending_supplier_cost';
            }

            return [
                'tour_id' => $tour_id,
                'title' => (string) get_the_title($tour_id),
                'seasons' => $seasons,
                'programs' => $programs,
                'program_source' => $prog_src,
                'packages' => $packages,
                'days' => $days,
                'day_times' => $times,
                'origins' => $origins,
                'missing_required_dimensions' => array_values(array_filter([
                    empty($seasons) ? 'season' : '',
                    empty($programs) ? 'programs' : '',
                    empty($packages) ? 'package_levels' : '',
                ])),
                'unit_pricing_by_package' => self::resolve_unit_pricing_by_package($tour_id, $f),
                'pricing' => ['currency' => (string) $cfg['currency'], 'single_price' => $sgl, 'double_price' => $dbl, 'triple_price' => $trp, 'basis' => $basis, 'markup_factor' => $f],
            ];
        }
    }
}
