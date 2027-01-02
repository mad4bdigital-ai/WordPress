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
                    ['term_id' => (int) (($t = get_term_by('slug', 'summer', 'season')) && !is_wp_error($t) ? $t->term_id : 0), 'slug' => 'summer', 'label' => 'Summer', 'start_date' => '2026-05-01', 'end_date' => '2026-09-30'],
                    ['term_id' => (int) (($t = get_term_by('slug', 'winter', 'season')) && !is_wp_error($t) ? $t->term_id : 0), 'slug' => 'winter', 'label' => 'Winter', 'start_date' => '2026-10-01', 'end_date' => '2027-04-30'],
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
                INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = 'tour_mode' AND pm.meta_value IN ('cruise_tour','tour')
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
            $tour_pkgs = wp_get_object_terms($tour_id, 'package_levels', ['fields' => 'ids']);
            $fallback_pkgs = (!is_wp_error($tour_pkgs) && is_array($tour_pkgs)) ? array_map('intval', $tour_pkgs) : [];
            if (empty($fallback_pkgs)) {
                $rate_pkgs = $wpdb->get_col($wpdb->prepare(
                    "SELECT DISTINCT pm_pkg.meta_value FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} pm_t ON pm_t.post_id = p.ID AND pm_t.meta_key = 'related_tour_id' AND pm_t.meta_value = %s INNER JOIN {$wpdb->postmeta} pm_pkg ON pm_pkg.post_id = p.ID AND pm_pkg.meta_key = 'related_package_term_id' WHERE p.post_type = 'tour-rates' AND p.post_status IN ('publish','draft') AND pm_pkg.meta_value <> ''",
                    (string) $tour_id
                ));
                $fallback_pkgs = array_values(array_unique(array_filter(array_map('intval', (array) $rate_pkgs))));
            }
            if (class_exists('MAD4B_Unit_Tier_Pricing_Bridge_V1', false)) {
                $prop_ids = class_exists('MAD4B_Tour_Component_Rate_Engine_V1', false)
                    ? MAD4B_Tour_Component_Rate_Engine_V1::resolve_tour_properties($tour_id)
                    : [$prop_id];
                if (empty($prop_ids)) { $prop_ids = [$prop_id]; }
                $bridged = MAD4B_Unit_Tier_Pricing_Bridge_V1::resolve_by_package($prop_ids, $markup_factor, '', [
                    'fallback_package_term_ids' => $fallback_pkgs,
                ]);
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


// MAD4B_CRUISE_PARITY_SELF_UPGRADE_V1
// Idempotent self-upgrade enforcing:
// 1. tour_mode=cruise_tour always sets has_properties='1' on the tour and all its tour-rates.
// 2. JetEngine itinerary repeater parity between tours-and-activities (itinerary_item) and programs (program_itinerary).
if (!class_exists('MAD4B_Cruise_Parity_Self_Upgrade_V1', false)) {
    final class MAD4B_Cruise_Parity_Self_Upgrade_V1
    {
        public const VERSION = '20261230.8';
        public const OPTION_KEY = 'mad4b_cruise_parity_schema_v1';
        public const VESSEL_OVERRIDE_META = '_mad4b_vessel_property_override';
        public const VESSEL_RESOLVED_META = '_mad4b_vessel_property_id';

        public static function boot(): void
        {
            add_action('init', [self::class, 'maybe_upgrade'], 45);
            add_action('save_post_tours-and-activities', [self::class, 'on_save_tour'], 30, 1);
            add_action('save_post_tour-rates', [self::class, 'on_save_rate'], 30, 1);
        }

        public static function maybe_upgrade(): void
        {
            if (wp_installing()) {
                return;
            }
            if ((string) get_option(self::OPTION_KEY, '') === self::VERSION) {
                return;
            }
            $res = self::run_upgrade();
            if (!empty($res['ok'])) {
                update_option(self::OPTION_KEY, self::VERSION, false);
            }
        }

        public static function on_save_tour(int $post_id): void
        {
            if ($post_id <= 0 || wp_is_post_revision($post_id) || wp_is_post_autosave($post_id)) {
                return;
            }
            $mode = (string) get_post_meta($post_id, 'tour_mode', true);
            if ($mode === 'cruise_tour') {
                if ((string) get_post_meta($post_id, 'has_properties', true) !== '1') {
                    update_post_meta($post_id, 'has_properties', '1');
                }
                self::enforce_rates_for_tour($post_id);
                self::sync_vessel_property_binding($post_id);
                return;
            }
            if (self::is_cruise_classified_tour($post_id)) {
                self::sync_cruise_classified_tour_rates($post_id);
            }
        }

        public static function on_save_rate(int $rate_id): void
        {
            if ($rate_id <= 0 || wp_is_post_revision($rate_id) || wp_is_post_autosave($rate_id)) {
                return;
            }
            $tour_id = (int) get_post_meta($rate_id, 'related_tour_id', true);
            if ($tour_id <= 0) {
                return;
            }
            if ((string) get_post_meta($tour_id, 'tour_mode', true) === 'cruise_tour') {
                if ((string) get_post_meta($rate_id, 'has_properties', true) !== '1') {
                    update_post_meta($rate_id, 'has_properties', '1');
                }
                self::sync_vessel_property_binding($tour_id);
                return;
            }
            if (self::is_cruise_classified_tour($tour_id)) {
                self::sync_cruise_classified_tour_rates($tour_id, [$rate_id]);
            }
        }

        public static function is_cruise_classified_tour(int $tour_id): bool
        {
            if ($tour_id <= 0 || (string) get_post_meta($tour_id, 'tour_mode', true) !== 'tour') {
                return false;
            }
            return has_term([
                'nile-cruises',
                'luxury-nile-cruises',
                'deluxe-nile-cruises',
                'ultra-luxury-nile-cruises',
                'ultra-deluxe-nile-cruises',
                'standard-nile-cruises',
                'dahabiya-nile-cruise',
                'felucca-nile-cruise',
                'lake-nasser-cruises',
            ], 'tour-types', $tour_id) && !has_term([
                'package',
                'packages',
                'tour-packages',
                'egypt-tour-packages',
                'egypt-packages',
            ], 'tour-types', $tour_id);
        }

        public static function vessels_for_package_term(int $package_term_id, int $tour_id = 0): array
        {
            if (function_exists('MAD4B\\CruisePreferences\\dynamic_source') && \MAD4B\CruisePreferences\dynamic_source($tour_id)) {
                return array_map('strval', \MAD4B\CruisePreferences\by_tier($tour_id,$package_term_id));
            }
            if ($package_term_id <= 0) {
                return [];
            }
            $term = get_term($package_term_id, 'package_levels');
            if (!$term || is_wp_error($term)) {
                return [];
            }
            $tax_query = [
                'relation' => 'AND',
                ['taxonomy' => 'property-types', 'field' => 'slug', 'terms' => ['nile-cruise']],
                ['taxonomy' => 'package_levels', 'field' => 'term_id', 'terms' => [$package_term_id]],
            ];
            $sub_types = ['dahabiya-nile-cruise', 'felucca-nile-cruise', 'lake-nasser-cruises'];
            $tour_wants_subtype = $tour_id > 0 && has_term($sub_types, 'tour-types', $tour_id);
            if (!$tour_wants_subtype) {
                $tax_query[] = [
                    'taxonomy' => 'property-types',
                    'field' => 'slug',
                    'terms' => $sub_types,
                    'operator' => 'NOT IN',
                ];
            }
            $ids = get_posts([
                'post_type' => 'properties',
                'post_status' => 'publish',
                'numberposts' => -1,
                'fields' => 'ids',
                'orderby' => 'ID',
                'order' => 'ASC',
                'tax_query' => $tax_query,
            ]);
            return array_values(array_unique(array_map('strval', array_filter(array_map('absint', (array) $ids)))));
        }

        public static function sync_cruise_classified_tour_rates(int $tour_id, array $only_rate_ids = []): array
        {
            if (function_exists('MAD4B\\CruisePreferences\\dynamic_source') && \MAD4B\CruisePreferences\dynamic_source($tour_id)) {
                return ['ok'=>true,'tour_id'=>$tour_id,'source'=>'dynamic','updated'=>[]];
            }
            if (!self::is_cruise_classified_tour($tour_id)) {
                return ['ok' => false, 'tour_id' => $tour_id, 'reason' => 'not_cruise_classified_tour', 'updated' => []];
            }
            if ((string) get_post_meta($tour_id, 'has_properties', true) !== '1') {
                update_post_meta($tour_id, 'has_properties', '1');
            }
            global $wpdb;
            $rate_ids = $only_rate_ids
                ? array_map('absint', $only_rate_ids)
                : array_map('absint', (array) $wpdb->get_col($wpdb->prepare(
                    "SELECT p.ID FROM {$wpdb->posts} p
                     INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = 'related_tour_id' AND pm.meta_value = %s
                     WHERE p.post_type = 'tour-rates'",
                    (string) $tour_id
                )));
            $updated = [];
            foreach ($rate_ids as $rid) {
                if ($rid <= 0) {
                    continue;
                }
                $pkg_term_id = (int) get_post_meta($rid, 'related_package_term_id', true);
                if ($pkg_term_id <= 0) {
                    continue;
                }
                $vessel_ids = self::vessels_for_package_term($pkg_term_id, $tour_id);
                if (!$vessel_ids) {
                    continue;
                }
                update_post_meta($rid, 'has_properties', '1');
                update_post_meta($rid, 'related_properties_id', $vessel_ids);
                update_post_meta($rid, '_mad4b_cruise_stage_property_ids_v1', $vessel_ids);
                $updated[$rid] = ['package_term_id' => $pkg_term_id, 'vessel_count' => count($vessel_ids), 'vessel_ids' => $vessel_ids];
            }
            return ['ok' => true, 'tour_id' => $tour_id, 'updated' => $updated];
        }

        public static function is_valid_property(int $property_id): bool
        {
            return $property_id > 0
                && get_post_type($property_id) === 'properties'
                && get_post_status($property_id) === 'publish';
        }

        public static function normalize_vessel_name(string $title): string
        {
            $s = strtolower($title);
            if (function_exists('remove_accents')) {
                $s = strtolower((string) remove_accents($s));
            }
            // Strip only rating numbers (e.g., "5-Star") and duration numbers (e.g., "4-Nights 5-Day").
            // Preserve distinguishing vessel numbers/numerals (e.g., "King Tut 1" vs "King Tut 3", "Hapi 5").
            $s = (string) preg_replace('/\b[1-5]\s*[-\s]?stars?\b|\b\d+\s*[-\s]?etoiles?\b/i', ' ', $s);
            $s = (string) preg_replace('/\b\d+\s*[-\s]?(nights?|days?|nuits?|jours?)\b/i', ' ', $s);
            $s = (string) preg_replace('/[^a-z0-9\s]+/', ' ', $s);
            $s = (string) preg_replace('/\b(m\s*s|ms|ss|mv|nile|nil|cruise|cruises|croisiere|sur|le|la|de|du|luxor|louxor|aswan|assouan|egypt|egypte|luxury|luxe|deluxe|ultra|tour|package)\b/', ' ', $s);
            $s = trim((string) preg_replace('/\s+/', ' ', $s));
            return $s;
        }

        public static function detect_vessel_property_for_tour(int $tour_id): int
        {
            if ($tour_id <= 0 || (string) get_post_meta($tour_id, 'tour_mode', true) !== 'cruise_tour') {
                return 0;
            }
            $tour_norm = self::normalize_vessel_name((string) get_the_title($tour_id));
            if ($tour_norm === '') {
                return 0;
            }
            global $wpdb;
            $rows = $wpdb->get_results(
                "SELECT ID, post_title FROM {$wpdb->posts} WHERE post_type = 'properties' AND post_status = 'publish'",
                ARRAY_A
            );
            $exact = [];
            $contains = [];
            foreach ((array) $rows as $row) {
                $pid = (int) ($row['ID'] ?? 0);
                $pnorm = self::normalize_vessel_name((string) ($row['post_title'] ?? ''));
                if ($pid <= 0 || $pnorm === '') {
                    continue;
                }
                if ($pnorm === $tour_norm) {
                    $exact[] = $pid;
                } elseif (strlen($pnorm) >= 4 && preg_match('/\b' . preg_quote($pnorm, '/') . '\b/', $tour_norm)) {
                    $contains[] = $pid;
                }
            }
            if (count($exact) === 1) {
                return $exact[0];
            }
            if (empty($exact) && count($contains) === 1) {
                return $contains[0];
            }
            return 0;
        }

        public static function resolve_vessel_property_for_tour(int $tour_id): array
        {
            if ($tour_id <= 0 || (string) get_post_meta($tour_id, 'tour_mode', true) !== 'cruise_tour') {
                return ['property_id' => 0, 'source' => 'not_cruise_tour'];
            }
            $override = (int) get_post_meta($tour_id, self::VESSEL_OVERRIDE_META, true);
            if (self::is_valid_property($override)) {
                return ['property_id' => $override, 'source' => 'override'];
            }
            $existing_rel = (int) get_post_meta($tour_id, 'related_property_id', true);
            if (self::is_valid_property($existing_rel)) {
                return ['property_id' => $existing_rel, 'source' => 'existing'];
            }
            $existing_cruise = (int) get_post_meta($tour_id, 'tour_cruise_property_id', true);
            if (self::is_valid_property($existing_cruise)) {
                return ['property_id' => $existing_cruise, 'source' => 'existing'];
            }
            $detected = self::detect_vessel_property_for_tour($tour_id);
            if ($detected > 0) {
                return ['property_id' => $detected, 'source' => 'auto_detected'];
            }
            if (function_exists('pll_get_post_translations')) {
                $translations = (array) pll_get_post_translations($tour_id);
                $default_lang = function_exists('pll_default_language') ? (string) pll_default_language('slug') : 'en';
                $ordered = [];
                if (!empty($translations[$default_lang])) {
                    $ordered[] = (int) $translations[$default_lang];
                }
                foreach ($translations as $tr_id) {
                    $tr_id = (int) $tr_id;
                    if ($tr_id > 0 && $tr_id !== $tour_id && !in_array($tr_id, $ordered, true)) {
                        $ordered[] = $tr_id;
                    }
                }
                foreach ($ordered as $sibling_id) {
                    if ($sibling_id === $tour_id) {
                        continue;
                    }
                    $sib_ov = (int) get_post_meta($sibling_id, self::VESSEL_OVERRIDE_META, true);
                    if (self::is_valid_property($sib_ov)) {
                        return ['property_id' => $sib_ov, 'source' => 'translation_inherited'];
                    }
                    $sib_rel = (int) get_post_meta($sibling_id, 'related_property_id', true);
                    if (self::is_valid_property($sib_rel)) {
                        return ['property_id' => $sib_rel, 'source' => 'translation_inherited'];
                    }
                    $sib_det = self::detect_vessel_property_for_tour($sibling_id);
                    if ($sib_det > 0) {
                        return ['property_id' => $sib_det, 'source' => 'translation_inherited'];
                    }
                }
            }
            return ['property_id' => 0, 'source' => 'unresolved'];
        }

        public static function sync_vessel_property_binding(int $tour_id, bool $force_override = false): array
        {
            if ($tour_id <= 0 || (string) get_post_meta($tour_id, 'tour_mode', true) !== 'cruise_tour') {
                return ['ok' => false, 'tour_id' => $tour_id, 'property_id' => 0, 'source' => 'not_cruise_tour', 'rates_updated' => 0];
            }
            $resolved = self::resolve_vessel_property_for_tour($tour_id);
            $pid = (int) ($resolved['property_id'] ?? 0);
            $source = (string) ($resolved['source'] ?? 'unresolved');
            if ($pid <= 0 || !self::is_valid_property($pid)) {
                return ['ok' => false, 'tour_id' => $tour_id, 'property_id' => 0, 'source' => $source, 'rates_updated' => 0];
            }
            $write_override = ($source === 'override') || $force_override;
            $cur_rel = (int) get_post_meta($tour_id, 'related_property_id', true);
            if ($write_override || !self::is_valid_property($cur_rel)) {
                update_post_meta($tour_id, 'related_property_id', (string) $pid);
            }
            $cur_cruise = (int) get_post_meta($tour_id, 'tour_cruise_property_id', true);
            if ($write_override || !self::is_valid_property($cur_cruise)) {
                update_post_meta($tour_id, 'tour_cruise_property_id', (string) $pid);
            }
            if ((string) get_post_meta($tour_id, self::VESSEL_RESOLVED_META, true) !== (string) $pid) {
                update_post_meta($tour_id, self::VESSEL_RESOLVED_META, (string) $pid);
            }
            if ((string) get_post_meta($tour_id, '_mad4b_is_specific_vessel_cruise', true) !== '1') {
                update_post_meta($tour_id, '_mad4b_is_specific_vessel_cruise', '1');
            }
            if ((string) get_post_meta($tour_id, 'has_properties', true) !== '1') {
                update_post_meta($tour_id, 'has_properties', '1');
            }
            global $wpdb;
            $rate_ids = $wpdb->get_col($wpdb->prepare(
                "SELECT p.ID FROM {$wpdb->posts} p
                 INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = 'related_tour_id' AND pm.meta_value = %s
                 WHERE p.post_type = 'tour-rates'",
                (string) $tour_id
            ));
            $updated = 0;
            $pid_list = [(string) $pid];
            foreach ((array) $rate_ids as $rid) {
                $rid = (int) $rid;
                if ($rid <= 0) {
                    continue;
                }
                if ((string) get_post_meta($rid, 'has_properties', true) !== '1') {
                    update_post_meta($rid, 'has_properties', '1');
                }
                $cur_rate_props = get_post_meta($rid, 'related_properties_id', true);
                $has_valid_rate_prop = false;
                if (is_array($cur_rate_props)) {
                    foreach ($cur_rate_props as $rp) {
                        if (self::is_valid_property((int) $rp)) {
                            $has_valid_rate_prop = true;
                            break;
                        }
                    }
                }
                if ($write_override || !$has_valid_rate_prop) {
                    update_post_meta($rid, 'related_properties_id', $pid_list);
                    update_post_meta($rid, '_mad4b_cruise_stage_property_ids_v1', $pid_list);
                    $updated++;
                }
            }
            return ['ok' => true, 'tour_id' => $tour_id, 'property_id' => $pid, 'source' => $source, 'rates_updated' => $updated];
        }

        public static function enforce_rates_for_tour(int $tour_id): int
        {
            global $wpdb;
            $rate_ids = $wpdb->get_col($wpdb->prepare(
                "SELECT p.ID FROM {$wpdb->posts} p
                 INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = 'related_tour_id' AND pm.meta_value = %s
                 WHERE p.post_type = 'tour-rates'",
                (string) $tour_id
            ));
            $updated = 0;
            foreach ((array) $rate_ids as $rid) {
                $rid = (int) $rid;
                if ($rid > 0 && (string) get_post_meta($rid, 'has_properties', true) !== '1') {
                    update_post_meta($rid, 'has_properties', '1');
                    $updated++;
                }
            }
            return $updated;
        }

        public static function parity_subfields(bool $include_overnight): array
        {
            $fields = [];
            if ($include_overnight) {
                $fields[] = [
                    'title' => 'Overnight accommodation type · Night after this day',
                    'name' => 'mad4b_overnight_kind',
                    'type' => 'select',
                    'options_source' => 'manual',
                    'options' => [
                        ['key' => '', 'value' => 'Choose accommodation type'],
                        ['key' => 'hotel', 'value' => 'Hotel'],
                        ['key' => 'resort', 'value' => 'Resort'],
                        ['key' => 'cruise', 'value' => 'Nile cruise'],
                        ['key' => 'sleeper_train', 'value' => 'Sleeper train'],
                        ['key' => 'none', 'value' => 'No overnight / Departure day'],
                    ],
                    'id' => 2026123001,
                    'width' => '50%',
                    'description' => 'Authoritative overnight type for this program day (parity with tours-and-activities itinerary_item).',
                ];
                $fields[] = [
                    'title' => 'Overnight destination · Night after this day',
                    'name' => 'mad4b_overnight_destination',
                    'type' => 'select',
                    'options_source' => 'manual',
                    'options' => [
                        ['key' => '', 'value' => 'Choose overnight destination'],
                        ['key' => 'cairo', 'value' => 'Cairo / Giza metro'],
                        ['key' => 'luxor', 'value' => 'Luxor'],
                        ['key' => 'aswan', 'value' => 'Aswan City'],
                        ['key' => 'sharm', 'value' => 'Sharm El Sheikh'],
                        ['key' => 'hurghada', 'value' => 'Hurghada'],
                        ['key' => 'nile_cruise', 'value' => 'Nile cruise sailing'],
                        ['key' => 'train', 'value' => 'Sleeper train'],
                        ['key' => 'none', 'value' => 'None on departure day'],
                    ],
                    'id' => 2026123002,
                    'width' => '50%',
                    'description' => 'Night-time stay destination for this program day (parity with tours-and-activities itinerary_item).',
                    'conditional_logic' => true,
                    'conditional_relation' => 'AND',
                    'conditions' => [
                        ['field' => 'mad4b_overnight_kind', 'operator' => 'not_equal', 'value' => '', 'values' => [], 'id' => 2026123011],
                        ['field' => 'mad4b_overnight_kind', 'operator' => 'not_equal', 'value' => 'none', 'values' => [], 'id' => 2026123012],
                    ],
                ];
            }
            $fields[] = [
                'title' => 'Guide Day Coverage',
                'name' => 'mad4b_guide_day',
                'type' => 'select',
                'options_source' => 'manual',
                'options' => [
                    ['key' => '', 'value' => 'Default / Inherit'],
                    ['key' => 'full_day', 'value' => 'Full Day Guide'],
                    ['key' => 'half_day', 'value' => 'Half Day Guide'],
                    ['key' => 'none', 'value' => 'No Guide'],
                ],
                'id' => $include_overnight ? 2026123003 : 2026123023,
                'width' => '50%',
                'description' => 'Guide assignment for this itinerary day; tour field overrides program term default.',
            ];
            $fields[] = [
                'title' => 'Hotel to Sightseeing Transfer',
                'name' => 'mad4b_hotel_to_sights_transfer',
                'type' => 'select',
                'options_source' => 'manual',
                'options' => [
                    ['key' => '', 'value' => 'Default / Inherit'],
                    ['key' => 'included', 'value' => 'Included (Private/Shared)'],
                    ['key' => 'optional', 'value' => 'Optional Add-on'],
                    ['key' => 'none', 'value' => 'Not Included'],
                ],
                'id' => $include_overnight ? 2026123004 : 2026123024,
                'width' => '50%',
                'description' => 'Local transfers from hotel/vessel to attractions for this itinerary day; tour field overrides program term default.',
            ];
            return $fields;
        }

        private static function merge_repeater_fields(array $meta_fields, string $repeater_name, array $to_add): array
        {
            $added = 0;
            foreach ($meta_fields as $idx => $field) {
                if (!is_array($field) || ($field['name'] ?? '') !== $repeater_name) {
                    continue;
                }
                $subs = isset($field['repeater-fields']) && is_array($field['repeater-fields'])
                    ? $field['repeater-fields']
                    : [];
                $existing = [];
                foreach ($subs as $sub) {
                    if (is_array($sub) && !empty($sub['name'])) {
                        $existing[(string) $sub['name']] = true;
                    }
                }
                foreach ($to_add as $cand) {
                    if (empty($existing[$cand['name']])) {
                        $subs[] = $cand;
                        $existing[$cand['name']] = true;
                        $added++;
                    }
                }
                $meta_fields[$idx]['repeater-fields'] = array_values($subs);
                break;
            }
            return [$meta_fields, $added];
        }

        public static function run_upgrade(): array
        {
            global $wpdb;
            $report = [
                'ok' => true,
                'tours_updated' => 0,
                'rates_updated' => 0,
                'pt_fields_added' => 0,
                'tx_fields_added' => 0,
            ];

            // 1. Backfill has_properties='1' on all tour_mode=cruise_tour posts & linked tour-rates.
            $tour_ids = $wpdb->get_col(
                "SELECT p.ID FROM {$wpdb->posts} p
                 INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = 'tour_mode' AND pm.meta_value IN ('cruise_tour','tour')
                 WHERE p.post_type = 'tours-and-activities'"
            );
            foreach ((array) $tour_ids as $tid) {
                $tid = (int) $tid;
                if ($tid <= 0) {
                    continue;
                }
                if ((string) get_post_meta($tid, 'has_properties', true) !== '1') {
                    update_post_meta($tid, 'has_properties', '1');
                    $report['tours_updated']++;
                }
                $report['rates_updated'] += self::enforce_rates_for_tour($tid);
            }

            // 2. Ensure JetEngine repeater parity on tours-and-activities (itinerary_item).
            $pt_table = $wpdb->prefix . 'jet_post_types';
            $pt_raw = $wpdb->get_var("SELECT meta_fields FROM {$pt_table} WHERE slug = 'tours-and-activities'");
            if (is_string($pt_raw) && $pt_raw !== '') {
                $pt_fields = maybe_unserialize($pt_raw);
                if (is_array($pt_fields)) {
                    [$pt_fields, $added] = self::merge_repeater_fields($pt_fields, 'itinerary_item', self::parity_subfields(false));
                    if ($added > 0) {
                        $wpdb->update($pt_table, ['meta_fields' => maybe_serialize($pt_fields)], ['slug' => 'tours-and-activities']);
                        $report['pt_fields_added'] = $added;
                    }
                }
            }

            // 3. Ensure JetEngine repeater parity on programs taxonomy (program_itinerary).
            $tx_table = $wpdb->prefix . 'jet_taxonomies';
            $tx_raw = $wpdb->get_var("SELECT meta_fields FROM {$tx_table} WHERE slug = 'programs'");
            if (is_string($tx_raw) && $tx_raw !== '') {
                $tx_fields = maybe_unserialize($tx_raw);
                if (is_array($tx_fields)) {
                    [$tx_fields, $added] = self::merge_repeater_fields($tx_fields, 'program_itinerary', self::parity_subfields(true));
                    if ($added > 0) {
                        $wpdb->update($tx_table, ['meta_fields' => maybe_serialize($tx_fields)], ['slug' => 'programs']);
                        $report['tx_fields_added'] = $added;
                    }
                }
            }

            // 4. Migrate guide daily costs from wp_options (mad4b_guide_daily_base_cost_v1) to JetEngine guide-languages term meta.
            $report['guide_meta_box_registered'] = false;
            $report['guide_terms_migrated'] = 0;
            if (class_exists('MAD4B_Guide_Taxonomy_Pricing_V1', false)) {
                $boxes = get_option('jet_engine_meta_boxes', []);
                if (!is_array($boxes)) {
                    $boxes = [];
                }
                if (!MAD4B_Guide_Taxonomy_Pricing_V1::registryIsPresent($boxes)) {
                    $boxes[MAD4B_Guide_Taxonomy_Pricing_V1::META_BOX] = MAD4B_Guide_Taxonomy_Pricing_V1::nativeBox();
                    update_option('jet_engine_meta_boxes', $boxes, false);
                    $report['guide_meta_box_registered'] = true;
                }
            }
            $base_opt = get_option('mad4b_guide_daily_base_cost_v1', []);
            $amounts = is_array($base_opt) && isset($base_opt['amounts']) && is_array($base_opt['amounts']) ? $base_opt['amounts'] : [];
            $currency = is_array($base_opt) && !empty($base_opt['currency']) ? (string) $base_opt['currency'] : 'EGP';
            $unit = is_array($base_opt) && !empty($base_opt['unit']) ? (string) $base_opt['unit'] : 'per_guide_day';
            $supplier = is_array($base_opt) && !empty($base_opt['supplier']) ? (string) $base_opt['supplier'] : 'self';
            if (!empty($amounts) && taxonomy_exists('guide-languages')) {
                $gl_terms = get_terms(['taxonomy' => 'guide-languages', 'hide_empty' => false]);
                if (!is_wp_error($gl_terms) && is_array($gl_terms)) {
                    foreach ($gl_terms as $term) {
                        if (!($term instanceof WP_Term) || str_starts_with((string) $term->slug, 'qa-')) {
                            continue;
                        }
                        $locale = (string) get_term_meta((int) $term->term_id, '_mad4b_guide_locale_code', true);
                        if (!preg_match('/^[a-z]{2}$/D', $locale)) {
                            continue;
                        }
                        $tier = in_array($locale, ['ar', 'en'], true) ? $locale : 'other';
                        $cost = isset($amounts[$tier]) ? (int) $amounts[$tier] : 0;
                        if ($cost <= 0) {
                            continue;
                        }
                        $tid = (int) $term->term_id;
                        // JetEngine guide-languages taxonomy fields
                        if ((string) get_term_meta($tid, 'guide_daily_cost', true) === '') {
                            update_term_meta($tid, 'guide_daily_cost', (string) $cost);
                        }
                        if ((string) get_term_meta($tid, 'guide_cost_currency', true) === '') {
                            update_term_meta($tid, 'guide_cost_currency', $currency);
                        }
                        if ((string) get_term_meta($tid, 'guide_cost_basis', true) === '') {
                            update_term_meta($tid, 'guide_cost_basis', $unit);
                        }
                        if ((string) get_term_meta($tid, 'cost_sync_status', true) === '') {
                            update_term_meta($tid, 'cost_sync_status', 'migrated_from_option');
                        }
                        // MAD4B_Guide_Taxonomy_Pricing_V1 native box fields (keep status draft so commercial_activation stays false)
                        if ((string) get_term_meta($tid, 'mad4b_guide_base_cost', true) === '') {
                            update_term_meta($tid, 'mad4b_guide_cost_mode', 'override');
                            update_term_meta($tid, 'mad4b_guide_base_cost', (string) $cost);
                            update_term_meta($tid, 'mad4b_guide_cost_currency', $currency);
                            update_term_meta($tid, 'mad4b_guide_supplier', $supplier);
                            update_term_meta($tid, 'mad4b_guide_cost_unit', $unit);
                            update_term_meta($tid, 'mad4b_guide_cost_status', 'draft');
                            update_term_meta($tid, 'mad4b_guide_cost_note', 'Migrated from wp_options mad4b_guide_daily_base_cost_v1 (' . $tier . ')');
                        }
                        $report['guide_terms_migrated']++;
                    }
                }
            }

            // 5. Seed editable global/guide profit policy (supports markup_percent & target_margin_percent, default 20%).
            $gp_opt = get_option('mad4b_company_global_profit_policy_v1', null);
            $report['global_profit_seeded'] = false;
            if (!is_array($gp_opt) || !isset($gp_opt['percent'])) {
                $seed = [
                    'schema' => 1,
                    'method' => 'markup_percent',
                    'percent' => 20.0,
                    'supported_methods' => ['markup_percent', 'target_margin_percent'],
                    'component_defaults' => [
                        'guide' => [
                            'method' => 'markup_percent',
                            'percent' => 20.0,
                        ],
                    ],
                    'status' => 'active_editable_default',
                ];
                update_option('mad4b_company_global_profit_policy_v1', $seed, false);
                $report['global_profit_seeded'] = true;
            }
            if (taxonomy_exists('guide-languages')) {
                $gl_terms = get_terms(['taxonomy' => 'guide-languages', 'hide_empty' => false]);
                if (!is_wp_error($gl_terms) && is_array($gl_terms)) {
                    foreach ($gl_terms as $term) {
                        if (!($term instanceof WP_Term) || str_starts_with((string) $term->slug, 'qa-')) {
                            continue;
                        }
                        $tid = (int) $term->term_id;
                        if ((string) get_term_meta($tid, 'profit_override_mode', true) === '') {
                            update_term_meta($tid, 'profit_override_mode', 'inherit');
                        }
                    }
                }
            }

            // 6. Seed editable public FX fallback table (used only if pricing_public_fx_rate is unavailable).
            if (!is_array(get_option('mad4b_fx_reference_rates_v1', null))) {
                update_option('mad4b_fx_reference_rates_v1', [
                    'as_of' => '2026-12-30',
                    'source' => 'google_public_reference',
                    'pairs' => [
                        'USD_EGP' => 53.7889,
                    ],
                ], false);
            }

            // 7. Run permanent itinerary guide/transfer integrity gate audit across Nile programs.
            if (class_exists('MAD4B_Itinerary_Guide_Integrity_Gate_V1', false)) {
                $report['itinerary_integrity'] = MAD4B_Itinerary_Guide_Integrity_Gate_V1::audit_all_programs(true);
            }

            if (function_exists('do_action')) {
                do_action('mad4b/public_html/safe_purge_all', 'cruise_rate_generator');
            }
            return $report;
        }
    }
    MAD4B_Cruise_Parity_Self_Upgrade_V1::boot();
}


// MAD4B_GUIDE_MARKUP_POLICY_V1
// Dynamic guide cost + profit policy helper supporting both:
//   - markup_percent:        sell = cost * (1 + percent / 100)
//   - target_margin_percent: sell = cost / (1 - percent / 100)
if (!class_exists('MAD4B_Guide_Markup_Policy_V1', false)) {
    final class MAD4B_Guide_Markup_Policy_V1
    {
        public const POLICY_OPTION = 'mad4b_company_global_profit_policy_v1';
        public const DEFAULT_METHOD = 'markup_percent';
        public const DEFAULT_PERCENT = 20.0;
        public const SUPPORTED_METHODS = ['markup_percent', 'target_margin_percent'];

        public static function normalize_method(string $method): string
        {
            $m = strtolower(trim($method));
            return in_array($m, self::SUPPORTED_METHODS, true) ? $m : self::DEFAULT_METHOD;
        }

        public static function apply(float $cost, string $method, float $percent): array
        {
            $cost = max(0.0, round($cost, 2));
            $method = self::normalize_method($method);
            $percent = max(0.0, min(80.0, $percent));

            if ($method === 'target_margin_percent') {
                $sell = $percent < 100.0 ? round($cost / (1.0 - ($percent / 100.0)), 2) : $cost;
            } else {
                $sell = round($cost * (1.0 + ($percent / 100.0)), 2);
            }

            return [
                'cost' => $cost,
                'method' => $method,
                'percent' => $percent,
                'markup_amount' => round($sell - $cost, 2),
                'sell_amount' => $sell,
            ];
        }

        public static function resolve_for_term(int $term_id, ?string $method_override = null, ?float $percent_override = null): array
        {
            $locale = (string) get_term_meta($term_id, '_mad4b_guide_locale_code', true);
            $raw_cost = get_term_meta($term_id, 'mad4b_guide_base_cost', true);
            if (!is_numeric($raw_cost) || (float) $raw_cost <= 0) {
                $raw_cost = get_term_meta($term_id, 'guide_daily_cost', true);
            }
            $currency = (string) get_term_meta($term_id, 'guide_cost_currency', true);
            $cost_source = 'term_meta';

            if (!is_numeric($raw_cost) || (float) $raw_cost <= 0) {
                $base = get_option('mad4b_guide_daily_base_cost_v1', []);
                $tier = in_array($locale, ['ar', 'en'], true) ? $locale : 'other';
                $raw_cost = is_array($base) && isset($base['amounts'][$tier]) ? (float) $base['amounts'][$tier] : 0.0;
                $currency = is_array($base) && !empty($base['currency']) ? (string) $base['currency'] : 'EGP';
                $cost_source = 'option_fallback';
            }
            if ($currency === '') {
                $currency = 'EGP';
            }

            $policy = get_option(self::POLICY_OPTION, []);
            $term_mode = sanitize_key((string) get_term_meta($term_id, 'profit_override_mode', true));
            $term_pct = get_term_meta($term_id, 'profit_override_percent', true);

            if ($method_override !== null || $percent_override !== null) {
                $method = self::normalize_method($method_override ?? (string) ($policy['component_defaults']['guide']['method'] ?? $policy['method'] ?? self::DEFAULT_METHOD));
                $percent = $percent_override ?? (float) ($policy['component_defaults']['guide']['percent'] ?? $policy['percent'] ?? self::DEFAULT_PERCENT);
                $policy_source = 'runtime_override';
            } elseif ($term_mode === 'override' && is_numeric($term_pct)) {
                $method = self::normalize_method((string) ($policy['component_defaults']['guide']['method'] ?? $policy['method'] ?? self::DEFAULT_METHOD));
                $percent = (float) $term_pct;
                $policy_source = 'term_override';
            } elseif (is_array($policy) && isset($policy['component_defaults']['guide']['percent'])) {
                $method = self::normalize_method((string) ($policy['component_defaults']['guide']['method'] ?? $policy['method'] ?? self::DEFAULT_METHOD));
                $percent = (float) $policy['component_defaults']['guide']['percent'];
                $policy_source = 'global_policy';
            } elseif (is_array($policy) && isset($policy['percent'])) {
                $method = self::normalize_method((string) ($policy['method'] ?? self::DEFAULT_METHOD));
                $percent = (float) $policy['percent'];
                $policy_source = 'global_policy';
            } else {
                $method = self::DEFAULT_METHOD;
                $percent = self::DEFAULT_PERCENT;
                $policy_source = 'default_fallback';
            }

            $calc = self::apply((float) $raw_cost, $method, $percent);
            return array_merge($calc, [
                'term_id' => $term_id,
                'locale' => $locale,
                'currency' => $currency,
                'cost_source' => $cost_source,
                'policy_source' => $policy_source,
            ]);
        }

        /**
         * Dynamic currency converter for any component whose currency differs from tour-rate base_currency.
         * Precedence: same_currency -> pricing_public_fx_rate() -> editable mad4b_fx_reference_rates_v1 fallback.
         */
        public static function convert_amount(float $amount, string $from, string $to): array
        {
            $from = strtoupper(trim($from));
            $to   = strtoupper(trim($to));
            if ($from === '' || $to === '' || $from === $to) {
                return [
                    'source_amount' => round($amount, 2),
                    'source_currency' => $from ?: $to,
                    'target_currency' => $to ?: $from,
                    'fx_rate' => 1.0,
                    'fx_source' => 'same_currency',
                    'target_amount' => round($amount, 2),
                ];
            }
            $rate = null;
            $source = 'fx_unavailable';
            if (function_exists('pricing_public_fx_rate')) {
                $live = pricing_public_fx_rate($from, $to);
                if (is_numeric($live) && (float) $live > 0) {
                    $rate = (float) $live;
                    $source = 'pricing_public_fx_rate';
                }
            }
            if ($rate === null) {
                $opt = get_option('mad4b_fx_reference_rates_v1', []);
                $pairs = is_array($opt) && isset($opt['pairs']) && is_array($opt['pairs']) ? $opt['pairs'] : [];
                $direct = $from . '_' . $to;
                $inverse = $to . '_' . $from;
                if (isset($pairs[$direct]) && is_numeric($pairs[$direct]) && (float) $pairs[$direct] > 0) {
                    $rate = (float) $pairs[$direct];
                    $source = 'option_fx_reference_direct';
                } elseif (isset($pairs[$inverse]) && is_numeric($pairs[$inverse]) && (float) $pairs[$inverse] > 0) {
                    $rate = 1.0 / (float) $pairs[$inverse];
                    $source = 'option_fx_reference_inverse';
                }
            }
            return [
                'source_amount' => round($amount, 2),
                'source_currency' => $from,
                'target_currency' => $to,
                'fx_rate' => $rate !== null ? round($rate, 6) : null,
                'fx_source' => $source,
                'target_amount' => $rate !== null ? round($amount * $rate, 2) : null,
            ];
        }

        /**
         * Resolve guide sell price for a Fluent Form selected guide_language (term ID or slug)
         * converted dynamically into the target tour-rate base_currency.
         */
        public static function resolve_for_fluent_form(string|int $language, string $target_currency = 'USD', float $effective_days = 1.0, ?string $method_override = null, ?float $percent_override = null): array
        {
            $term_id = 0;
            if (is_int($language) || ctype_digit((string) $language)) {
                $term_id = (int) $language;
            } elseif (taxonomy_exists('guide-languages')) {
                $term = get_term_by('slug', sanitize_title((string) $language), 'guide-languages');
                if ($term instanceof WP_Term) {
                    $term_id = (int) $term->term_id;
                }
            }
            if ($term_id <= 0 && taxonomy_exists('guide-languages')) {
                // Fallback to English term only if Fluent Form supplied no value
                $en = get_term_by('slug', 'english', 'guide-languages');
                if ($en instanceof WP_Term) {
                    $term_id = (int) $en->term_id;
                }
            }
            $base = self::resolve_for_term($term_id, $method_override, $percent_override);
            $effective_days = max(0.0, $effective_days);
            $total_cost = round((float) $base['cost'] * $effective_days, 2);
            $total_sell = round((float) $base['sell_amount'] * $effective_days, 2);
            $fx = self::convert_amount($total_sell, (string) $base['currency'], $target_currency);
            return array_merge($base, [
                'effective_days' => $effective_days,
                'total_cost_source_currency' => $total_cost,
                'total_sell_source_currency' => $total_sell,
                'fx' => $fx,
            ]);
        }
    }
}


// MAD4B_ITINERARY_GUIDE_INTEGRITY_GATE_V1
// Permanent integrity gate validating itinerary days across programs taxonomy:
//   1. guide_requires_included_sightseeing: no full_day/half_day guide on leisure/departure/optional-only days
//   2. transfer_requires_included_sightseeing: no included hotel->sights transfer on leisure/departure/optional-only days
//   3. no_duplicate_checkin: flags repeated check-in across multiple days of the same program
//   4. departure_day_no_overnight: final departure/check-out day must have overnight_kind='none' & destination='none'
if (!class_exists('MAD4B_Itinerary_Guide_Integrity_Gate_V1', false)) {
    final class MAD4B_Itinerary_Guide_Integrity_Gate_V1
    {
        public const REPORT_OPTION = 'mad4b_itinerary_integrity_report_v1';

        private const SIGHTSEEING_RE = '/\b(temple|karnak|luxor temple|philae|kom ombo|edfu|horus|high dam|lake nasser|valley of the kings|hatshepsut|colossi of memnon|west bank|east bank|crocodile museum|avenue of sphinxes|pyramids|sphinx|museum|citadel|saqqara|memphis|sightseeing)\b/i';
        private const DEPARTURE_RE   = '/\b(departure|check-?out|disembark|free time|leisure day)\b/i';

        public static function boot(): void
        {
            add_action('updated_term_meta', [self::class, 'on_term_meta_change'], 30, 4);
            add_action('added_term_meta', [self::class, 'on_term_meta_change'], 30, 4);
        }

        public static function on_term_meta_change($meta_id, $object_id, $meta_key, $meta_value): void
        {
            if ($meta_key !== 'program_itinerary') {
                return;
            }
            $tid = (int) $object_id;
            if ($tid <= 0 || !is_array($meta_value)) {
                return;
            }
            $res = self::audit_rows($meta_value, 'programs', $tid);
            $all = get_option(self::REPORT_OPTION, []);
            if (!is_array($all)) {
                $all = [];
            }
            $all[(string) $tid] = $res;
            update_option(self::REPORT_OPTION, $all, false);
        }

        private static function strip_optional_lines(string $text): string
        {
            $lines = preg_split('/\r?\n/', html_entity_decode(wp_strip_all_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            $kept = [];
            foreach ((array) $lines as $line) {
                $l = trim((string) $line);
                if ($l === '') {
                    continue;
                }
                if (preg_match('/\(optional\)/i', $l) || preg_match('/\bno repeated\b/i', $l)) {
                    continue;
                }
                $kept[] = $l;
            }
            return implode(' ', $kept);
        }

        public static function audit_rows(array $rows, string $scope = 'programs', int $entity_id = 0): array
        {
            $violations = [];
            $check_in_days = [];
            $vals = array_values($rows);
            $total = count($vals);

            foreach ($vals as $idx => $row) {
                if (!is_array($row)) {
                    continue;
                }
                $day = $idx + 1;
                $is_last = ($day === $total);
                $title = html_entity_decode(wp_strip_all_tags((string) ($row['title'] ?? '')), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                $desc_included = self::strip_optional_lines((string) ($row['description'] ?? ''));
                $included_text = trim($title . ' ' . $desc_included);

                $has_included_sightseeing = (bool) preg_match(self::SIGHTSEEING_RE, $included_text);
                $is_departure_or_leisure  = (bool) preg_match(self::DEPARTURE_RE, $title) || (bool) preg_match('/\b(check-?out|disembark)\b/i', $desc_included);
                $has_checkin = (bool) preg_match('/\bcheck-?in\b/i', $desc_included);

                $guide = (string) ($row['mad4b_guide_day'] ?? '');
                $xfer  = (string) ($row['mad4b_hotel_to_sights_transfer'] ?? '');
                $okind = (string) ($row['mad4b_overnight_kind'] ?? '');
                $odest = (string) ($row['mad4b_overnight_destination'] ?? '');

                if (in_array($guide, ['full_day', 'half_day'], true) && !$has_included_sightseeing) {
                    $violations[] = [
                        'rule' => 'guide_requires_included_sightseeing',
                        'day' => $day,
                        'value' => $guide,
                        'title' => $title,
                    ];
                }
                if ($xfer === 'included' && !$has_included_sightseeing) {
                    $violations[] = [
                        'rule' => 'transfer_requires_included_sightseeing',
                        'day' => $day,
                        'value' => $xfer,
                        'title' => $title,
                    ];
                }
                if ($has_checkin) {
                    $check_in_days[] = $day;
                }
                if ($is_last && $is_departure_or_leisure && ($okind !== 'none' || $odest !== 'none')) {
                    $violations[] = [
                        'rule' => 'departure_day_no_overnight',
                        'day' => $day,
                        'value' => $okind . '/' . $odest,
                        'title' => $title,
                    ];
                }
            }

            if (count($check_in_days) > 1) {
                $violations[] = [
                    'rule' => 'no_duplicate_checkin',
                    'days' => $check_in_days,
                    'value' => 'multiple_checkins',
                ];
            }

            return [
                'scope' => $scope,
                'entity_id' => $entity_id,
                'days' => $total,
                'violations_count' => count($violations),
                'status' => count($violations) === 0 ? 'pass' : 'fail',
                'violations' => $violations,
                'checked_at' => gmdate('c'),
            ];
        }

        public static function audit_all_programs(bool $persist = true): array
        {
            $results = [];
            if (!taxonomy_exists('programs')) {
                return $results;
            }
            $terms = get_terms(['taxonomy' => 'programs', 'hide_empty' => false]);
            if (is_wp_error($terms) || !is_array($terms)) {
                return $results;
            }
            foreach ($terms as $t) {
                if (!($t instanceof WP_Term)) {
                    continue;
                }
                $pit = get_term_meta((int) $t->term_id, 'program_itinerary', true);
                if (!is_array($pit) || empty($pit)) {
                    continue;
                }
                $results[(string) $t->term_id] = self::audit_rows($pit, 'programs', (int) $t->term_id);
            }
            if ($persist) {
                update_option(self::REPORT_OPTION, $results, false);
            }
            return $results;
        }
    }
    MAD4B_Itinerary_Guide_Integrity_Gate_V1::boot();
}


if (!class_exists('MAD4B_Cruise_Default_Optional_Extras_V1')) {
    /**
     * Automatically assigns localized optional excursions (extra_trip)
     * to any tours-and-activities post with tour_mode = cruise_tour,
     * using a TWO-LAYER destination fence:
     *   1) Country Fence: extracts canonical `country` ancestors (via destination_type='country'
     *      and get_ancestors()) and requires overlap when both sides specify a country —
     *      preventing ANY cross-country leakage (e.g., Egypt vs Jordan/Turkey/Greece).
     *   2) Sub-Country Tree Match: excludes `continent` & `country` terms from the
     *      matching set (via destination_type) so matches happen strictly at
     *      state_governorate / city / zone_area / place_attraction depth.
     *
     * Editable policy stored in option: mad4b_cruise_default_optional_extras_v1
     * Opt-out per tour via post meta: _mad4b_skip_default_optional_extras = '1'
     */
    final class MAD4B_Cruise_Default_Optional_Extras_V1
    {
        public const OPTION_KEY = 'mad4b_cruise_default_optional_extras_v1';
        public const SCHEMA_OPTION = 'mad4b_cruise_default_optional_extras_schema_v1';
        public const SCHEMA_VERSION = '20261230.8';
        public const OPT_OUT_META = '_mad4b_skip_default_optional_extras';
        public const DEST_TAXONOMY = 'destinations';

        private static bool $running = false;

        public static function default_config(): array
        {
            return [
                'enabled' => true,
                'auto_apply_on_save' => true,
                'mode' => 'merge_if_empty', // merge_if_empty | ensure_defaults
                'require_destination_match' => true,
                'require_country_fence' => true,
                'broad_destination_types' => ['continent', 'country'],
                'excluded_root_slugs' => ['africa-continent', 'africa', 'egypt'],
                'default_en_post_ids' => [82876, 82883, 82890, 82897, 82904, 82920],
                'updated_at' => gmdate('c'),
            ];
        }

        public static function get_config(): array
        {
            $saved = get_option(self::OPTION_KEY, null);
            if (!is_array($saved)) {
                $cfg = self::default_config();
                update_option(self::OPTION_KEY, $cfg, false);
                return $cfg;
            }
            return array_merge(self::default_config(), $saved);
        }

        public static function boot(): void
        {
            add_action('init', [self::class, 'maybe_run_backfill'], 40);
            add_action('save_post_tours-and-activities', [self::class, 'on_save_tour'], 35, 2);
            add_action('added_post_meta', [self::class, 'on_tour_mode_meta'], 35, 4);
            add_action('updated_post_meta', [self::class, 'on_tour_mode_meta'], 35, 4);
        }

        public static function maybe_run_backfill(): void
        {
            $cfg = self::get_config();
            if ((string) get_option(self::SCHEMA_OPTION, '') === self::SCHEMA_VERSION) {
                return;
            }
            $cfg['require_destination_match'] = true;
            $cfg['require_country_fence'] = true;
            $cfg['broad_destination_types'] = ['continent', 'country'];
            $cfg['updated_at'] = gmdate('c');
            update_option(self::OPTION_KEY, $cfg, false);
            self::apply_to_all_cruise_tours();
            update_option(self::SCHEMA_OPTION, self::SCHEMA_VERSION, false);
        }

        public static function on_save_tour(int $post_id, $post = null): void
        {
            if (self::$running || $post_id <= 0 || wp_is_post_revision($post_id) || wp_is_post_autosave($post_id)) {
                return;
            }
            $cfg = self::get_config();
            if (empty($cfg['enabled']) || empty($cfg['auto_apply_on_save'])) {
                return;
            }
            self::apply_to_tour($post_id, $cfg);
        }

        public static function on_tour_mode_meta($meta_id, int $object_id, string $meta_key, $meta_value): void
        {
            if (self::$running || $meta_key !== 'tour_mode' || (string) $meta_value !== 'cruise_tour') {
                return;
            }
            if (get_post_type($object_id) !== 'tours-and-activities') {
                return;
            }
            $cfg = self::get_config();
            if (empty($cfg['enabled']) || empty($cfg['auto_apply_on_save'])) {
                return;
            }
            self::apply_to_tour($object_id, $cfg);
        }

        private static function canonical_en_term_id(int $tid): int
        {
            $tax = self::DEST_TAXONOMY;
            $en_tid = (int) apply_filters('wpml_object_id', $tid, $tax, true, 'en');
            return $en_tid > 0 ? $en_tid : $tid;
        }

        /**
         * Resolves all canonical (EN) `country` term IDs from the given terms and their ancestors.
         */
        public static function extract_country_ids(array $term_ids): array
        {
            $tax = self::DEST_TAXONOMY;
            if (!taxonomy_exists($tax) || empty($term_ids)) {
                return [];
            }
            $countries = [];
            foreach ($term_ids as $tid) {
                $tid = (int) $tid;
                if ($tid <= 0) {
                    continue;
                }
                $en_tid = self::canonical_en_term_id($tid);
                $chain = array_merge([$en_tid], array_map('intval', (array) get_ancestors($en_tid, $tax, 'taxonomy')));
                foreach ($chain as $cid) {
                    if ($cid <= 0) {
                        continue;
                    }
                    $dtype = strtolower(trim((string) get_term_meta($cid, 'destination_type', true)));
                    if ($dtype === 'country') {
                        $countries[$cid] = $cid;
                    }
                }
            }
            return array_values($countries);
        }

        /**
         * Returns canonical (EN) specific destination term IDs (excluding `continent` and `country`
         * via `destination_type` + fallback slugs/parent=0), expanded to include descendants.
         */
        public static function qualifying_destination_tree_ids(array $term_ids, array $excluded_slugs = []): array
        {
            $tax = self::DEST_TAXONOMY;
            if (!taxonomy_exists($tax) || empty($term_ids)) {
                return [];
            }
            $excluded_map = array_fill_keys(array_map('strtolower', $excluded_slugs), true);
            $broad_types = ['continent' => true, 'country' => true];
            $tree = [];
            foreach ($term_ids as $tid) {
                $tid = (int) $tid;
                if ($tid <= 0) {
                    continue;
                }
                $tid = self::canonical_en_term_id($tid);
                $term = get_term($tid, $tax);
                if (!($term instanceof WP_Term)) {
                    continue;
                }
                $dtype = strtolower(trim((string) get_term_meta($tid, 'destination_type', true)));
                if (isset($broad_types[$dtype])) {
                    continue;
                }
                if ($dtype === '' && ((int) $term->parent === 0 || isset($excluded_map[strtolower($term->slug)]))) {
                    continue;
                }
                $tree[$tid] = $tid;
                $children = get_term_children($tid, $tax);
                if (is_array($children)) {
                    foreach ($children as $cid) {
                        $cid = (int) $cid;
                        if ($cid > 0) {
                            $tree[$cid] = $cid;
                        }
                    }
                }
            }
            return array_values($tree);
        }

        public static function post_destination_ids(int $post_id): array
        {
            $tax = self::DEST_TAXONOMY;
            if (!taxonomy_exists($tax)) {
                return [];
            }
            $terms = wp_get_object_terms($post_id, $tax, ['fields' => 'ids']);
            return is_array($terms) ? array_map('intval', $terms) : [];
        }

        /**
         * Filters candidate EN optional excursion IDs against a tour's destination terms
         * using BOTH:
         *   1) Country Fence (rejects any candidate from a different country)
         *   2) Sub-Country Tree Match (state_governorate / city / zone_area / place_attraction)
         */
        public static function filter_candidates_by_destination_tree(
            array $en_ids,
            array $tour_dest_term_ids,
            array $excluded_slugs = [],
            bool $require_country_fence = true
        ): array {
            $tour_tree = self::qualifying_destination_tree_ids($tour_dest_term_ids, $excluded_slugs);
            if (empty($tour_tree)) {
                return [];
            }
            $tour_countries = $require_country_fence ? self::extract_country_ids($tour_dest_term_ids) : [];
            $tour_country_map = array_fill_keys($tour_countries, true);
            $tour_tree_map = array_fill_keys($tour_tree, true);

            $matched = [];
            foreach ($en_ids as $eid) {
                $eid = (int) $eid;
                if ($eid <= 0 || get_post_status($eid) !== 'publish') {
                    continue;
                }
                $cand_raw_dests = self::post_destination_ids($eid);

                // Layer 1: Country Fence — reject immediately if countries don't intersect
                if ($require_country_fence && !empty($tour_country_map)) {
                    $cand_countries = self::extract_country_ids($cand_raw_dests);
                    if (empty($cand_countries)) {
                        continue;
                    }
                    $same_country = false;
                    foreach ($cand_countries as $cc) {
                        if (isset($tour_country_map[$cc])) {
                            $same_country = true;
                            break;
                        }
                    }
                    if (!$same_country) {
                        continue;
                    }
                }

                // Layer 2: Sub-Country Tree Match (state_governorate / city / zone_area / place_attraction)
                $cand_dests = self::qualifying_destination_tree_ids($cand_raw_dests, $excluded_slugs);
                foreach ($cand_dests as $cd) {
                    if (isset($tour_tree_map[$cd])) {
                        $matched[] = $eid;
                        break;
                    }
                }
            }
            return array_values(array_unique($matched));
        }

        public static function resolve_localized_ids(int $post_id, array $en_ids): array
        {
            $lang = '';
            $details = apply_filters('wpml_element_language_details', null, [
                'element_id' => $post_id,
                'element_type' => 'post_tours-and-activities',
            ]);
            if (is_object($details) && !empty($details->language_code)) {
                $lang = (string) $details->language_code;
            }
            $resolved = [];
            foreach ($en_ids as $eid) {
                $eid = (int) $eid;
                if ($eid <= 0) {
                    continue;
                }
                $target_id = $lang !== ''
                    ? (int) apply_filters('wpml_object_id', $eid, 'tours-and-activities', true, $lang)
                    : $eid;
                if ($target_id > 0 && get_post_status($target_id) === 'publish' && !in_array($target_id, $resolved, true)) {
                    $resolved[] = $target_id;
                }
            }
            return $resolved;
        }

        /**
         * Verify whether a tour qualifies for default cruise optional extras:
         * - Direct cruise_tour mode, OR
         * - Package (tour_mode=tour) with verified DB cruise signal
         *   (stage_service_modes cruise stage, vessel cruise flag, cruise tour-types term, or cruise_runs meta).
         */
        public static function cruise_eligibility(int $post_id): array
        {
            $mode = (string) get_post_meta($post_id, 'tour_mode', true);
            if ($mode === 'cruise_tour') {
                return ['eligible' => true, 'tour_mode' => $mode, 'reason' => 'tour_mode_cruise_tour'];
            }
            if ($mode !== 'tour') {
                return ['eligible' => false, 'tour_mode' => $mode, 'reason' => 'mode_not_supported'];
            }
            $signals = [];
            $stages_meta = get_post_meta($post_id, '_mad4b_stage_service_modes_v1', true);
            if (is_array($stages_meta) && !empty($stages_meta['stages']) && is_array($stages_meta['stages'])) {
                foreach (array_keys($stages_meta['stages']) as $stage_key) {
                    if (stripos((string) $stage_key, 'cruise') !== false) {
                        $signals[] = 'stage_service_modes_cruise';
                        break;
                    }
                }
            }
            if ((string) get_post_meta($post_id, '_mad4b_is_specific_vessel_cruise', true) === '1') {
                $signals[] = 'specific_vessel_cruise_flag';
            }
            if (trim((string) get_post_meta($post_id, 'cruise_runs', true)) !== '') {
                $signals[] = 'cruise_runs_meta';
            }
            $terms = wp_get_post_terms($post_id, 'tour-types', ['fields' => 'slugs']);
            if (!is_wp_error($terms) && is_array($terms)) {
                foreach ($terms as $slug) {
                    if (stripos((string) $slug, 'cruise') !== false) {
                        $signals[] = 'tour_types_' . $slug;
                        break;
                    }
                }
            }
            return [
                'eligible' => !empty($signals),
                'tour_mode' => $mode,
                'reason' => !empty($signals) ? implode('+', $signals) : 'no_verified_cruise_signal',
            ];
        }

        public static function is_cruise_eligible_tour(int $post_id): bool
        {
            $elig = self::cruise_eligibility($post_id);
            return !empty($elig['eligible']);
        }

        public static function apply_to_tour(int $post_id, ?array $cfg = null): array
        {
            $cfg = $cfg ?? self::get_config();
            if (empty($cfg['enabled'])) {
                return ['post_id' => $post_id, 'status' => 'skipped_disabled'];
            }
            $elig = self::cruise_eligibility($post_id);
            if (empty($elig['eligible'])) {
                return ['post_id' => $post_id, 'status' => 'skipped_not_cruise_eligible', 'eligibility' => $elig];
            }
            if ((string) get_post_meta($post_id, self::OPT_OUT_META, true) === '1') {
                return ['post_id' => $post_id, 'status' => 'skipped_opt_out'];
            }

            $existing = get_post_meta($post_id, 'tour_optional_extras', true);
            $existing_ids = is_array($existing) ? array_values(array_unique(array_filter(array_map('intval', $existing)))) : [];
            $mode = (string) ($cfg['mode'] ?? 'merge_if_empty');

            if ($mode === 'merge_if_empty' && empty($cfg['merge_existing_for_cruise_packages']) && !empty($existing_ids)) {
                return ['post_id' => $post_id, 'status' => 'preserved_existing', 'ids' => $existing_ids];
            }

            $candidates = (array) ($cfg['default_en_post_ids'] ?? []);
            if (!empty($cfg['require_destination_match'])) {
                $tour_dests = self::post_destination_ids($post_id);
                $excluded = (array) ($cfg['excluded_root_slugs'] ?? ['africa-continent', 'africa', 'egypt']);
                $country_fence = !empty($cfg['require_country_fence']);
                $candidates = self::filter_candidates_by_destination_tree($candidates, $tour_dests, $excluded, $country_fence);
                if (empty($candidates)) {
                    return ['post_id' => $post_id, 'status' => 'skipped_no_destination_match', 'tour_dests' => $tour_dests];
                }
            }

            $localized = self::resolve_localized_ids($post_id, $candidates);
            if (empty($localized)) {
                return ['post_id' => $post_id, 'status' => 'skipped_no_published_defaults'];
            }

            $final_ids = ($mode === 'ensure_defaults' || !empty($cfg['merge_existing_for_cruise_packages']))
                ? array_values(array_unique(array_merge($existing_ids, $localized)))
                : $localized;

            self::$running = true;
            try {
                update_post_meta($post_id, 'tour_optional_extras', $final_ids);
                update_post_meta($post_id, 'tour_extras_status', '1');
            } finally {
                self::$running = false;
            }

            return ['post_id' => $post_id, 'status' => 'applied', 'ids' => $final_ids, 'eligibility' => $elig];
        }

        public static function apply_to_all_cruise_tours(): array
        {
            global $wpdb;
            $cfg = self::get_config();
            $ids = $wpdb->get_col("
                SELECT DISTINCT p.ID
                FROM {$wpdb->posts} p
                JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = 'tour_mode' AND pm.meta_value IN ('cruise_tour','tour')
                WHERE p.post_type = 'tours-and-activities' AND p.post_status IN ('publish','draft')
                ORDER BY p.ID ASC
            ");
            $report = [];
            foreach ($ids as $id) {
                $report[] = self::apply_to_tour((int) $id, $cfg);
            }
            return $report;
        }
    }
    MAD4B_Cruise_Default_Optional_Extras_V1::boot();

    /**
     * Auto-assignment policy for Package & Combined Tours (tour_mode = tour with
     * tour-types in ['packages', 'combined-tours']).
     *
     * Editable policy stored in option: mad4b_package_default_optional_extras_v1
     * - Prioritizes published extra_trip posts, then matching activity posts
     * - Multi-country fence respects _mad4b_required_country_ids_v1 for combined-tours
     * - Sub-country destination tree match excludes continent/country roots
     * - Strictly non-destructive: preserves all existing tour_optional_extras
     * - Caps total additions up to max_extras_per_tour (default 6)
     */
    if (!class_exists('MAD4B_Package_Default_Optional_Extras_V1', false)) {
        final class MAD4B_Package_Default_Optional_Extras_V1
        {
            public const OPTION_KEY = 'mad4b_package_default_optional_extras_v1';
            private static bool $running = false;

            public static function defaults(): array
            {
                return [
                    'enabled' => true,
                    'auto_apply_on_save' => true,
                    'target_tour_types' => ['packages', 'combined-tours'],
                    'candidate_tour_modes' => ['extra_trip', 'activity'],
                    'max_extras_per_tour' => 0, // 0 = unlimited; overflow carried to extra days beyond program
                    'preserve_existing' => true,
                    'require_destination_match' => true,
                    'require_country_fence' => true,
                    'respect_required_country_ids' => true,
                    'excluded_root_slugs' => [
                        'africa-continent', 'africa',
                        'asia-continent', 'asia',
                        'egypt', 'jordan', 'saudi-arabia', 'uae',
                    ],
                    'updated_at' => gmdate('c'),
                ];
            }

            public static function get_config(): array
            {
                $raw = get_option(self::OPTION_KEY, []);
                if (!is_array($raw)) {
                    $raw = [];
                }
                return array_merge(self::defaults(), $raw);
            }

            public static function boot(): void
            {
                add_action('save_post_tours-and-activities', [self::class, 'on_save'], 66, 3);
            }

            public static function on_save(int $post_id, $post, bool $update): void
            {
                if (self::$running || wp_is_post_revision($post_id) || wp_is_post_autosave($post_id)) {
                    return;
                }
                $cfg = self::get_config();
                if (empty($cfg['enabled']) || empty($cfg['auto_apply_on_save'])) {
                    return;
                }
                self::apply_to_tour($post_id, $cfg);
            }

            public static function is_eligible_package(int $post_id, array $cfg): array
            {
                $mode = (string) get_post_meta($post_id, 'tour_mode', true);
                if ($mode !== 'tour') {
                    return ['eligible' => false, 'reason' => 'not_tour_mode'];
                }
                $target_types = array_map('strtolower', (array) ($cfg['target_tour_types'] ?? ['packages', 'combined-tours']));
                $terms = wp_get_post_terms($post_id, 'tour-types', ['fields' => 'slugs']);
                $matched = [];
                if (!is_wp_error($terms) && is_array($terms)) {
                    foreach ($terms as $slug) {
                        $ls = strtolower((string) $slug);
                        if (in_array($ls, $target_types, true)) {
                            $matched[] = $ls;
                        }
                    }
                }
                return [
                    'eligible' => !empty($matched),
                    'matched_types' => $matched,
                    'reason' => !empty($matched) ? 'tour_types_' . implode('+', $matched) : 'not_target_tour_type',
                ];
            }

            private static function allowed_country_term_ids(int $post_id, array $cfg): array
            {
                $ids = [];
                if (!empty($cfg['respect_required_country_ids'])) {
                    $req = get_post_meta($post_id, '_mad4b_required_country_ids_v1', true);
                    if (is_array($req)) {
                        $ids = array_values(array_unique(array_filter(array_map('intval', $req))));
                    }
                }
                if (empty($ids)) {
                    $terms = wp_get_post_terms($post_id, 'destinations', ['fields' => 'all']);
                    if (!is_wp_error($terms) && is_array($terms)) {
                        foreach ($terms as $t) {
                            if (class_exists('MAD4B_Extras_Policy_Profiles_V1', false) ? MAD4B_Extras_Policy_Profiles_V1::destination_type((int)$t->term_id) === 'country' : false) {
                                $ids[] = MAD4B_Extras_Policy_Profiles_V1::canonical_term_id((int)$t->term_id, 'destinations');
                            }
                        }
                    }
                }
                return array_values(array_unique(array_filter($ids)));
            }

            private static function non_root_dest_ids(int $post_id, array $excluded_slugs): array
            {
                $terms = wp_get_post_terms($post_id, 'destinations', ['fields' => 'all']);
                $out = [];
                if (!is_wp_error($terms) && is_array($terms)) {
                    foreach ($terms as $t) {
                        if (class_exists('MAD4B_Extras_Policy_Profiles_V1', false) ? !MAD4B_Extras_Policy_Profiles_V1::is_broad_destination((int)$t->term_id) : !in_array(strtolower((string)$t->slug), $excluded_slugs, true)) {
                            $out[] = (int) $t->term_id;
                        }
                    }
                }
                return array_values(array_unique($out));
            }

            public static function find_matching_candidates(int $post_id, array $cfg): array
            {
                global $wpdb;
                $excluded = array_map('strtolower', (array) ($cfg['excluded_root_slugs'] ?? []));
                $tour_dests = self::non_root_dest_ids($post_id, $excluded);
                if (empty($tour_dests)) {
                    return [];
                }
                $tour_dest_map = array_fill_keys($tour_dests, true);
                $allowed_countries = !empty($cfg['require_country_fence'])
                    ? self::allowed_country_term_ids($post_id, $cfg)
                    : [];
                $country_map = array_fill_keys($allowed_countries, true);

                $modes = (array) ($cfg['candidate_tour_modes'] ?? ['extra_trip', 'activity']);
                $placeholders = implode(',', array_fill(0, count($modes), '%s'));
                $sql = $wpdb->prepare(
                    "SELECT DISTINCT p.ID, pm.meta_value AS tour_mode
                     FROM {$wpdb->posts} p
                     JOIN {$wpdb->prefix}icl_translations t
                       ON t.element_id = p.ID
                      AND t.element_type = 'post_tours-and-activities'
                      AND t.language_code = 'en'
                     JOIN {$wpdb->postmeta} pm
                       ON pm.post_id = p.ID AND pm.meta_key = 'tour_mode'
                     WHERE p.post_type = 'tours-and-activities'
                       AND p.post_status = 'publish'
                       AND p.ID != %d
                       AND pm.meta_value IN ($placeholders)
                     ORDER BY p.ID ASC",
                    array_merge([$post_id], $modes)
                );
                $cands = $wpdb->get_results($sql, ARRAY_A);
                $scored = [];
                foreach ((array) $cands as $c) {
                    $cid = (int) $c['ID'];
                    if (!empty($country_map)) {
                        $all_c_terms = wp_get_post_terms($cid, 'destinations', ['fields' => 'ids']);
                        $country_ok = false;
                        if (!is_wp_error($all_c_terms) && is_array($all_c_terms)) {
                            foreach ($all_c_terms as $tid) {
                                if (isset($country_map[(int) $tid])) {
                                    $country_ok = true;
                                    break;
                                }
                            }
                        }
                        if (!$country_ok) {
                            continue;
                        }
                    }
                    $c_dests = self::non_root_dest_ids($cid, $excluded);
                    $overlap = 0;
                    foreach ($c_dests as $dt) {
                        if (isset($tour_dest_map[$dt])) {
                            $overlap++;
                        }
                    }
                    if ($overlap === 0) {
                        continue;
                    }
                    $prio = ($c['tour_mode'] === 'extra_trip') ? 1 : 0;
                    $scored[] = ['id' => $cid, 'prio' => $prio, 'overlap' => $overlap];
                }
                usort($scored, static function ($a, $b) {
                    if ($a['prio'] !== $b['prio']) return $b['prio'] <=> $a['prio'];
                    if ($a['overlap'] !== $b['overlap']) return $b['overlap'] <=> $a['overlap'];
                    return $a['id'] <=> $b['id'];
                });
                return array_column($scored, 'id');
            }

            public static function apply_to_tour(int $post_id, ?array $cfg = null): array
            {
                $cfg = $cfg ?? self::get_config();
                if (empty($cfg['enabled'])) {
                    return ['post_id' => $post_id, 'status' => 'skipped_disabled'];
                }
                $elig = self::is_eligible_package($post_id, $cfg);
                if (empty($elig['eligible'])) {
                    return ['post_id' => $post_id, 'status' => 'skipped_not_package_eligible'];
                }
                if ((string) get_post_meta($post_id, MAD4B_Cruise_Default_Optional_Extras_V1::OPT_OUT_META, true) === '1') {
                    return ['post_id' => $post_id, 'status' => 'skipped_opt_out'];
                }
                $existing = get_post_meta($post_id, 'tour_optional_extras', true);
                $existing_ids = is_array($existing) ? array_values(array_unique(array_filter(array_map('intval', $existing)))) : [];
                $max = max(0, (int) ($cfg['max_extras_per_tour'] ?? 0)); // 0 = unlimited

                if ($max > 0 && !empty($cfg['preserve_existing']) && count($existing_ids) >= $max) {
                    return ['post_id' => $post_id, 'status' => 'preserved_at_or_above_cap', 'ids' => $existing_ids, 'eligibility' => $elig];
                }

                $cand_en = self::find_matching_candidates($post_id, $cfg);
                if (empty($cand_en)) {
                    return ['post_id' => $post_id, 'status' => 'skipped_no_destination_match', 'eligibility' => $elig];
                }

                $localized = MAD4B_Cruise_Default_Optional_Extras_V1::resolve_localized_ids($post_id, $cand_en);
                if (empty($localized)) {
                    return ['post_id' => $post_id, 'status' => 'skipped_no_published_matches', 'eligibility' => $elig];
                }

                $final_ids = !empty($cfg['preserve_existing']) ? $existing_ids : [];
                $added = [];
                foreach ($localized as $lid) {
                    if ($max > 0 && count($final_ids) >= $max) {
                        break;
                    }
                    if (!in_array($lid, $final_ids, true)) {
                        $final_ids[] = $lid;
                        $added[] = $lid;
                    }
                }
                if (empty($added)) {
                    return ['post_id' => $post_id, 'status' => 'preserved_no_new_matches', 'ids' => $final_ids, 'eligibility' => $elig];
                }

                self::$running = true;
                try {
                    update_post_meta($post_id, 'tour_optional_extras', $final_ids);
                    update_post_meta($post_id, 'tour_extras_status', '1');
                } finally {
                    self::$running = false;
                }
                return ['post_id' => $post_id, 'status' => 'applied', 'added' => $added, 'ids' => $final_ids, 'eligibility' => $elig];
            }

            /**
             * Evaluate itinerary day capacity vs. linked optional extras.
             * Read-only: detects when extras exceed the tour's defined program days
             * so schedulers/UI can offer extra-day extension slots above the program.
             */
            public static function evaluate_overflow_plan(int $post_id, ?array $extra_ids = null): array
            {
                $ids = $extra_ids ?? array_values(array_unique(array_filter(array_map('intval', (array) get_post_meta($post_id, 'tour_optional_extras', true)))));
                $program_days = 0;
                $terms = wp_get_post_terms($post_id, 'duration-options', ['fields' => 'all']);
                if (!is_wp_error($terms) && is_array($terms)) {
                    foreach ($terms as $t) {
                        if (preg_match('/(\d+)\s*day/i', $t->name . ' ' . $t->slug, $m)) {
                            $program_days = max($program_days, (int) $m[1]);
                        }
                    }
                }
                if ($program_days <= 0) {
                    $meta_days = (int) get_post_meta($post_id, 'tour_days', true);
                    $program_days = $meta_days > 0 ? $meta_days : 0;
                }
                $total = count($ids);
                $extra_trip_count = 0;
                $activity_count = 0;
                foreach ($ids as $eid) {
                    $em = (string) get_post_meta((int) $eid, 'tour_mode', true);
                    if ($em === 'extra_trip') $extra_trip_count++;
                    else $activity_count++;
                }
                // Reserve up to program_days for in-program slots; overflow activities spill into extra days (1-2 per extra day)
                $in_program_capacity = $program_days > 0 ? $program_days : $total;
                $overflow_count = max(0, $activity_count - $in_program_capacity);
                $overflow_extra_days = $overflow_count > 0 ? (int) ceil($overflow_count / 2) : 0;
                return [
                    'post_id' => $post_id,
                    'program_days' => $program_days,
                    'total_linked_extras' => $total,
                    'extra_trip_count' => $extra_trip_count,
                    'activity_count' => $activity_count,
                    'in_program_capacity' => $in_program_capacity,
                    'overflow_extras_count' => $overflow_count,
                    'recommended_extra_days' => $overflow_extra_days,
                ];
            }
            public static function apply_to_all_packages(): array
            {
                global $wpdb;
                $cfg = self::get_config();
                $ids = $wpdb->get_col("
                    SELECT DISTINCT p.ID
                    FROM {$wpdb->posts} p
                    JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = 'tour_mode' AND pm.meta_value = 'tour'
                    WHERE p.post_type = 'tours-and-activities' AND p.post_status IN ('publish','draft')
                    ORDER BY p.ID ASC
                ");
                $report = [];
                foreach ($ids as $id) {
                    $report[] = self::apply_to_tour((int) $id, $cfg);
                }
                return $report;
            }
        }
        MAD4B_Package_Default_Optional_Extras_V1::boot();
    }

    /**
     * Comprehensive, read-only Travel Itinerary Extension & Delta Planner
     * (contract: mad4b.itinerary-extension-plan.v1).
     *
     * Evaluates realistic traveler coordination scenarios for any tour or
     * tour_orders record with custom itinerary requests or selected addons:
     *  - in_program: fits inside existing itinerary day slots & destination
     *  - stay_extension: extra hotel night(s) in an existing itinerary city
     *  - pre_or_post_cruise_extension: locked cruise sailing window; route before/after
     *  - new_transfer_and_stay: extra in a destination outside current stops -> transfer + optional night
     *  - accommodation_change: explicit property/tier swap -> check-out/in handoff transfer + night delta
     */
    if (!class_exists('MAD4B_Itinerary_Extension_Planner_V1', false)) {
        final class MAD4B_Itinerary_Extension_Planner_V1
        {
            public const CONTRACT = 'mad4b.itinerary-extension-plan.v1';
            private const EXCLUDED_ROOTS = [
                'africa-continent', 'africa',
                'asia-continent', 'asia',
                'egypt', 'jordan', 'saudi-arabia', 'uae',
            ];

            private static function city_terms(int $post_id): array
            {
                $terms = wp_get_post_terms($post_id, 'destinations', ['fields' => 'all']);
                $out = [];
                if (!is_wp_error($terms) && is_array($terms)) {
                    foreach ($terms as $t) {
                        $slug = strtolower((string) $t->slug);
                        if (class_exists('MAD4B_Extras_Policy_Profiles_V1', false) ? MAD4B_Extras_Policy_Profiles_V1::is_broad_destination((int)$t->term_id) : in_array($slug, self::EXCLUDED_ROOTS, true)) {
                            continue;
                        }
                        $out[(int) $t->term_id] = [
                            'term_id' => (int) $t->term_id,
                            'slug' => $slug,
                            'name' => (string) $t->name,
                        ];
                    }
                }
                return $out;
            }

            private static function db_transport_matches(string $dest_slug): int
            {
                global $wpdb;
                return (int) $wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(DISTINCT p.ID)
                     FROM {$wpdb->posts} p
                     JOIN {$wpdb->term_relationships} tr ON tr.object_id = p.ID
                     JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id AND tt.taxonomy = 'destinations'
                     JOIN {$wpdb->terms} t ON t.term_id = tt.term_id
                     WHERE p.post_type = 'transportations'
                       AND p.post_status = 'publish'
                       AND t.slug = %s",
                    $dest_slug
                ));
            }

            private static function db_property_matches(string $dest_slug): array
            {
                global $wpdb;
                $rows = $wpdb->get_results($wpdb->prepare(
                    "SELECT DISTINCT p.ID, p.post_title
                     FROM {$wpdb->posts} p
                     JOIN {$wpdb->term_relationships} tr ON tr.object_id = p.ID
                     JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id AND tt.taxonomy = 'destinations'
                     JOIN {$wpdb->terms} t ON t.term_id = tt.term_id
                     WHERE p.post_type = 'properties'
                       AND p.post_status = 'publish'
                       AND t.slug = %s
                     ORDER BY p.ID ASC
                     LIMIT 3",
                    $dest_slug
                ), ARRAY_A);
                $out = [];
                foreach ((array) $rows as $r) {
                    $out[] = ['id' => (int) $r['ID'], 'title' => (string) $r['post_title']];
                }
                return $out;
            }

            public static function plan(int $tour_id, array $selected_extra_ids = [], array $overrides = []): array
            {
                $tour_post = get_post($tour_id);
                if (!($tour_post instanceof WP_Post)) {
                    return ['contract' => self::CONTRACT, 'ok' => false, 'error' => 'tour_not_found', 'tour_id' => $tour_id];
                }

                $selected = !empty($selected_extra_ids)
                    ? array_values(array_unique(array_filter(array_map('intval', $selected_extra_ids))))
                    : array_values(array_unique(array_filter(array_map('intval', (array) get_post_meta($tour_id, 'tour_optional_extras', true)))));

                $base_plan = MAD4B_Package_Default_Optional_Extras_V1::evaluate_overflow_plan($tour_id, $selected);
                $program_days = (int) $base_plan['program_days'];
                $tour_mode = (string) get_post_meta($tour_id, 'tour_mode', true);
                $has_cruise_lock = ($tour_mode === 'cruise_tour') || trim((string) get_post_meta($tour_id, 'cruise_runs', true)) !== '';
                $req_countries = get_post_meta($tour_id, '_mad4b_required_country_ids_v1', true);
                $is_multi_country = is_array($req_countries) && count(array_unique(array_filter(array_map('intval', $req_countries)))) > 1;

                $base_cities = self::city_terms($tour_id);
                $remaining_slots = $program_days > 0 ? $program_days : count($selected);

                $actions = [];
                $required_transfers = [];
                $property_options = [];
                $warnings = [];
                $extra_nights = 0;

                if ($has_cruise_lock) {
                    $warnings[] = 'fixed_departure_cruise_lock';
                }
                if ($is_multi_country) {
                    $warnings[] = 'multi_country_border_check_required';
                }

                foreach ($selected as $eid) {
                    $ep = get_post($eid);
                    if (!($ep instanceof WP_Post) || $ep->post_status !== 'publish') {
                        continue;
                    }
                    $ecities = self::city_terms($eid);
                    $shared_ids = array_intersect_key($ecities, $base_cities);
                    $primary_city = !empty($shared_ids) ? reset($shared_ids) : (!empty($ecities) ? reset($ecities) : null);
                    $city_slug = $primary_city ? $primary_city['slug'] : '';
                    $city_name = $primary_city ? $primary_city['name'] : '';
                    $em = (string) get_post_meta($eid, 'tour_mode', true);

                    if (empty($shared_ids) && $primary_city !== null) {
                        // Outside base itinerary stops -> needs new transfer + optional overnight stay
                        $t_count = self::db_transport_matches($city_slug);
                        $props = self::db_property_matches($city_slug);
                        $actions[] = [
                            'extra_id' => $eid,
                            'extra_title' => $ep->post_title,
                            'extra_mode' => $em,
                            'action' => 'new_transfer_and_stay',
                            'placement' => $has_cruise_lock ? 'pre_or_post_cruise' : 'extension_block',
                            'destination' => $city_name,
                            'transport_matches_in_db' => $t_count,
                        ];
                        $required_transfers[] = [
                            'reason' => 'new_destination_addon',
                            'extra_id' => $eid,
                            'destination' => $city_name,
                            'slug' => $city_slug,
                            'transport_matches_in_db' => $t_count,
                        ];
                        if (!empty($props)) {
                            $property_options[$city_slug] = $props;
                        }
                        $extra_nights++;
                    } elseif ($remaining_slots > 0) {
                        $remaining_slots--;
                        $actions[] = [
                            'extra_id' => $eid,
                            'extra_title' => $ep->post_title,
                            'extra_mode' => $em,
                            'action' => 'in_program',
                            'placement' => 'existing_program_slot',
                            'destination' => $city_name,
                        ];
                    } else {
                        // Fits destination, but program day slots are full -> stay extension (pre/post cruise if locked)
                        $placement = $has_cruise_lock ? 'pre_or_post_cruise' : 'post_program_extension';
                        $action_code = $has_cruise_lock ? 'pre_or_post_cruise_extension' : 'stay_extension';
                        $actions[] = [
                            'extra_id' => $eid,
                            'extra_title' => $ep->post_title,
                            'extra_mode' => $em,
                            'action' => $action_code,
                            'placement' => $placement,
                            'destination' => $city_name,
                        ];
                        if ($city_slug !== '' && !isset($property_options[$city_slug])) {
                            $props = self::db_property_matches($city_slug);
                            if (!empty($props)) {
                                $property_options[$city_slug] = $props;
                            }
                        }
                    }
                }

                // Overflow activities beyond base program count convert to extra nights (1-2 per extra day)
                $overflow_stay_items = count(array_filter($actions, static function ($a) {
                    return in_array($a['action'], ['stay_extension', 'pre_or_post_cruise_extension'], true);
                }));
                $extra_nights += $overflow_stay_items > 0 ? (int) ceil($overflow_stay_items / 2) : 0;

                // Explicit accommodation change / hotel swap / upgrade override
                if (!empty($overrides['target_property_id']) && !empty($overrides['base_property_id'])
                    && (int) $overrides['target_property_id'] !== (int) $overrides['base_property_id']) {
                    $bp = get_post((int) $overrides['base_property_id']);
                    $tp = get_post((int) $overrides['target_property_id']);
                    $actions[] = [
                        'action' => 'accommodation_change',
                        'placement' => 'hotel_swap_handoff',
                        'from_property_id' => (int) $overrides['base_property_id'],
                        'from_property_title' => $bp ? $bp->post_title : '',
                        'to_property_id' => (int) $overrides['target_property_id'],
                        'to_property_title' => $tp ? $tp->post_title : '',
                    ];
                    $required_transfers[] = [
                        'reason' => 'hotel_change_handoff',
                        'from_property_id' => (int) $overrides['base_property_id'],
                        'to_property_id' => (int) $overrides['target_property_id'],
                    ];
                }

                $action_counts = [];
                foreach ($actions as $a) {
                    $k = $a['action'];
                    $action_counts[$k] = ($action_counts[$k] ?? 0) + 1;
                }

                return [
                    'contract' => self::CONTRACT,
                    'ok' => true,
                    'tour_id' => $tour_id,
                    'tour_title' => $tour_post->post_title,
                    'tour_mode' => $tour_mode,
                    'program_days' => $program_days,
                    'total_selected_extras' => count($selected),
                    'has_cruise_lock' => $has_cruise_lock,
                    'is_multi_country' => $is_multi_country,
                    'required_extra_nights' => $extra_nights,
                    'action_counts' => $action_counts,
                    'required_transfer_legs' => $required_transfers,
                    'property_options_by_city' => $property_options,
                    'warnings' => $warnings,
                    'actions_sample' => array_slice($actions, 0, 12),
                ];
            }

            /**
             * Register read-only REST endpoint: /wp-json/mad4b-pricing/v1/itinerary-extension-plan
             */
            public static function boot(): void
            {
                add_action('rest_api_init', static function (): void {
                    register_rest_route('mad4b-pricing/v1', '/itinerary-extension-plan', [
                        'methods' => 'GET',
                        'permission_callback' => static function (): bool {
                            return current_user_can('edit_posts');
                        },
                        'callback' => static function (WP_REST_Request $req): WP_REST_Response {
                            $tour_id = (int) $req->get_param('tour_id');
                            $raw_extras = (string) $req->get_param('extra_ids');
                            $extras = $raw_extras !== ''
                                ? array_values(array_filter(array_map('intval', explode(',', $raw_extras))))
                                : [];
                            $overrides = [
                                'base_property_id' => (int) $req->get_param('base_property_id'),
                                'target_property_id' => (int) $req->get_param('target_property_id'),
                            ];
                            return new WP_REST_Response(self::plan($tour_id, $extras, $overrides), 200);
                        },
                    ]);
                });
            }
        }
        MAD4B_Itinerary_Extension_Planner_V1::boot();
    }
}


if (!class_exists('MAD4B_Property_Reference_Fallback_Policy_V1')) {
    /**
     * Default non-blocking policy aligned with `mad4b_scp_direct_price_field_map`:
     *   - Uses `_mad4b_direct_price_currency_v1` (with property fallback -> USD)
     *   - Protects `cost_keys_protected` from `MAD4B_Web_Enrichment_Fetcher_V1::direct_price_field_map()`
     *   - Supports dynamic FX conversion via `MAD4B_Guide_Markup_Policy_V1::convert_amount()`
     *   - Supports explicit occupancy basis & editable conversion factors (single/double/triple)
     *
     * Precedence (strict):
     *   1) contracted_reservations_cost (cost_keys_protected + contracted_net_cost)
     *   2) web_reference_market_prices (_mad4b_reference_market_prices_v1)
     *   3) direct_price_field_map price_keys (e.g. unit_start_price / prop_start_price)
     */
    final class MAD4B_Property_Reference_Fallback_Policy_V1
    {
        public const OPTION_KEY = 'mad4b_property_reference_fallback_policy_v1';
        public const QUEUE_OPTION = 'mad4b_property_fallback_review_queue_v1';
        public const SCHEMA_OPTION = 'mad4b_property_reference_fallback_schema_v1';
        public const SCHEMA_VERSION = '20261230.15';
        public const REF_META_KEY = '_mad4b_reference_market_prices_v1';
        public const DIRECT_CURRENCY_META = '_mad4b_direct_price_currency_v1';
        public const DIRECT_SOURCE_META = '_mad4b_direct_price_source_v1';
        public const DIRECT_IS_COST_META = '_mad4b_direct_price_is_cost_v1';

        public static function default_policy(): array
        {
            return [
                'enabled' => true,
                'default_mode' => 'web_reference_fallback',
                'precedence' => [
                    'contracted_reservations_cost',
                    'web_reference_market_prices',
                    'direct_price_field_map',
                ],
                'field_map_filter' => 'mad4b_scp_direct_price_field_map',
                'currency_key' => self::DIRECT_CURRENCY_META,
                'block_publication_without_contract' => false,
                'emit_review_alert' => true,
                'reference_meta_key' => self::REF_META_KEY,
                'default_occupancy_basis' => 'per_person_trip',
                'occupancy_factors' => [
                    'single_multiplier_from_double_pp' => 1.63, // e.g. $1,745 / $1,070 ≈ 1.63
                    'double_multiplier_from_double_pp' => 1.00,
                    'triple_multiplier_from_double_pp' => 0.98, // e.g. $1,050 / $1,070 ≈ 0.98
                    'source' => 'editable_policy_default_from_esmeralda_winter_ref',
                ],
                'updated_at' => gmdate('c'),
            ];
        }

        public static function get_policy(): array
        {
            $saved = get_option(self::OPTION_KEY, null);
            if (!is_array($saved)) {
                $policy = self::default_policy();
                update_option(self::OPTION_KEY, $policy, false);
                return $policy;
            }
            return array_merge(self::default_policy(), $saved);
        }

        public static function field_map_for_post_type(string $post_type): array
        {
            if (class_exists('MAD4B_Web_Enrichment_Fetcher_V1') && method_exists('MAD4B_Web_Enrichment_Fetcher_V1', 'direct_price_field_map')) {
                $map = MAD4B_Web_Enrichment_Fetcher_V1::direct_price_field_map();
            } else {
                $map = (array) apply_filters('mad4b_scp_direct_price_field_map', [
                    'properties' => [
                        'price_keys' => ['prop_start_price'],
                        'currency_key' => self::DIRECT_CURRENCY_META,
                        'cost_keys_protected' => ['direct_cost', 'supplier_cost', '_mad4b_direct_cost'],
                    ],
                    'transportations' => [
                        'price_keys' => ['trans_start_price', 'trans_start_price_quote'],
                        'currency_key' => self::DIRECT_CURRENCY_META,
                        'cost_keys_protected' => ['trans_cost_amount', 'trans_start_cost', 'direct_cost', 'supplier_cost'],
                    ],
                    'units' => [
                        'price_keys' => ['unit_start_price'],
                        'currency_key' => self::DIRECT_CURRENCY_META,
                        'cost_keys_protected' => ['unit_single_cost', 'unit_double_cost', 'unit_triple_cost', 'direct_cost', 'supplier_cost'],
                    ],
                ]);
            }
            return (array) ($map[$post_type] ?? []);
        }

        public static function boot(): void
        {
            add_action('init', [self::class, 'maybe_seed_policy'], 45);
        }

        public static function maybe_seed_policy(): void
        {
            $policy = self::get_policy();
            if ((string) get_option(self::SCHEMA_OPTION, '') === self::SCHEMA_VERSION) {
                return;
            }
            $policy['default_occupancy_basis'] = $policy['default_occupancy_basis'] ?: 'per_person_trip';
            $policy['field_map_filter'] = 'mad4b_scp_direct_price_field_map';
            $policy['currency_key'] = self::DIRECT_CURRENCY_META;
            $policy['updated_at'] = gmdate('c');
            update_option(self::OPTION_KEY, $policy, false);
            update_option(self::SCHEMA_OPTION, self::SCHEMA_VERSION, false);
        }

        public static function resolve_currency(int $post_id, string $currency_key = self::DIRECT_CURRENCY_META, int $parent_property_id = 0): string
        {
            $candidates = [
                get_post_meta($post_id, $currency_key, true),
                get_post_meta($post_id, 'unit_cost_currency', true),
                get_post_meta($post_id, 'currency', true),
            ];
            if ($parent_property_id > 0) {
                $candidates[] = get_post_meta($parent_property_id, 'property_cost_currency', true);
                $candidates[] = get_post_meta($parent_property_id, 'prop_base_currency', true);
                $candidates[] = get_post_meta($parent_property_id, $currency_key, true);
            }
            foreach ($candidates as $c) {
                $code = strtoupper(trim((string) $c));
                if (preg_match('/^[A-Z]{3}$/', $code)) {
                    return $code;
                }
            }
            return 'USD';
        }

        public static function convert_if_needed(float $amount, string $from_currency, string $target_currency): array
        {
            $from = strtoupper(trim($from_currency)) ?: 'USD';
            $to = strtoupper(trim($target_currency)) ?: $from;
            if ($from === $to) {
                return ['amount' => round($amount, 2), 'currency' => $to, 'fx_rate' => 1.0, 'fx_source' => 'same_currency'];
            }
            if (class_exists('MAD4B_Guide_Markup_Policy_V1') && method_exists('MAD4B_Guide_Markup_Policy_V1', 'convert_amount')) {
                $fx = MAD4B_Guide_Markup_Policy_V1::convert_amount($amount, $from, $to);
                if (is_array($fx) && isset($fx['amount'])) {
                    return [
                        'amount' => round((float) $fx['amount'], 2),
                        'currency' => $to,
                        'fx_rate' => (float) ($fx['rate'] ?? 0),
                        'fx_source' => (string) ($fx['source'] ?? 'guide_fx_helper'),
                    ];
                }
            }
            if (function_exists('pricing_public_fx_rate')) {
                $rate = (float) pricing_public_fx_rate($from, $to);
                if ($rate > 0) {
                    return ['amount' => round($amount * $rate, 2), 'currency' => $to, 'fx_rate' => $rate, 'fx_source' => 'pricing_public_fx_rate'];
                }
            }
            return ['amount' => round($amount, 2), 'currency' => $from, 'fx_rate' => 0.0, 'fx_source' => 'fx_unavailable'];
        }

        public static function resolve_unit_rate(
            int $unit_id,
            string $season = 'winter',
            string $occupancy = 'double',
            string $target_currency = '',
            int $parent_property_id = 0
        ): array {
            $policy = self::get_policy();
            $season = strtolower(trim($season)) === 'summer' ? 'summer' : 'winter';
            $occupancy = in_array(strtolower(trim($occupancy)), ['single', 'double', 'triple'], true)
                ? strtolower(trim($occupancy))
                : 'double';
            $pt = (string) get_post_type($unit_id) ?: 'units';
            $fmap = self::field_map_for_post_type($pt);
            $currency_key = (string) ($fmap['currency_key'] ?? self::DIRECT_CURRENCY_META);
            $protected = array_values(array_unique(array_merge(
                (array) ($fmap['cost_keys_protected'] ?? []),
                ['contracted_net_cost', 'unit_contract_cost', 'reservations_net_cost']
            )));

            // 1. Check contracted / reservations cost keys first (always wins)
            $occ_cost_key = $occupancy === 'single' ? 'unit_single_cost' : ($occupancy === 'triple' ? 'unit_triple_cost' : 'unit_double_cost');
            $ordered_cost_keys = array_values(array_unique(array_merge([$occ_cost_key], $protected)));
            foreach ($ordered_cost_keys as $ck) {
                $cv = get_post_meta($unit_id, (string) $ck, true);
                if (is_numeric($cv) && (float) $cv > 0) {
                    $cur = self::resolve_currency($unit_id, $currency_key, $parent_property_id);
                    $conv = self::convert_if_needed((float) $cv, $cur, $target_currency ?: $cur);
                    return [
                        'unit_id' => $unit_id,
                        'amount' => $conv['amount'],
                        'currency' => $conv['currency'],
                        'source_currency' => $cur,
                        'fx_rate' => $conv['fx_rate'],
                        'fx_source' => $conv['fx_source'],
                        'basis' => 'per_cabin',
                        'cost_key_hit' => $ck,
                        'price_source' => 'contracted_reservations_cost',
                        'is_contracted' => true,
                        'requires_reservations_review' => false,
                        'block_publication' => false,
                    ];
                }
            }

            if (empty($policy['enabled'])) {
                return [
                    'unit_id' => $unit_id,
                    'amount' => 0.0,
                    'currency' => self::resolve_currency($unit_id, $currency_key, $parent_property_id),
                    'price_source' => 'missing_fallback_disabled',
                    'is_contracted' => false,
                    'requires_reservations_review' => true,
                    'block_publication' => !empty($policy['block_publication_without_contract']),
                ];
            }

            // 2. Trusted web reference prices (_mad4b_reference_market_prices_v1)
            $ref = get_post_meta($unit_id, self::REF_META_KEY, true);
            if (is_array($ref)) {
                $bucket_key = $season === 'summer' ? 'summer_3n_cabin' : 'winter_3n_cabin';
                $raw_cabin_amount = isset($ref[$bucket_key][$occupancy]) && is_numeric($ref[$bucket_key][$occupancy])
                    ? (float) $ref[$bucket_key][$occupancy]
                    : 0.0;
                $divisor = ($occupancy === 'triple') ? 3.0 : (($occupancy === 'double') ? 2.0 : 1.0);
                $amount = $raw_cabin_amount > 0 ? round($raw_cabin_amount / $divisor, 2) : 0.0;
                if ($amount > 0) {
                    $cur = strtoupper(trim((string) ($ref['currency'] ?? ''))) ?: self::resolve_currency($unit_id, $currency_key, $parent_property_id);
                    $conv = self::convert_if_needed($amount, $cur, $target_currency ?: $cur);
                    $res = [
                        'unit_id' => $unit_id,
                        'amount' => $conv['amount'],
                        'currency' => $conv['currency'],
                        'source_currency' => $cur,
                        'fx_rate' => $conv['fx_rate'],
                        'fx_source' => $conv['fx_source'],
                        'season' => $season,
                        'occupancy' => $occupancy,
                        'basis' => 'per_person_from_cabin_3n_reference', 'raw_cabin_amount' => $raw_cabin_amount, 'occupancy_divisor' => (int) $divisor,
                        'price_source' => 'web_reference_fallback',
                        'is_contracted' => false,
                        'requires_reservations_review' => true,
                        'block_publication' => false,
                        'sources' => array_values((array) ($ref['sources'] ?? [])),
                        'review_note' => 'Using trusted web reference rate until Reservations confirms contracted cost.',
                    ];
                    if (!empty($policy['emit_review_alert'])) {
                        self::record_review_notice($unit_id, $res);
                    }
                    return $res;
                }
            }

            // 3. Canonical direct_price_field_map price_keys (e.g. unit_start_price / prop_start_price)
            $price_keys = (array) ($fmap['price_keys'] ?? ['unit_start_price']);
            foreach ($price_keys as $pk) {
                $start = get_post_meta($unit_id, (string) $pk, true);
                if (is_numeric($start) && (float) $start > 0) {
                    $cur = self::resolve_currency($unit_id, $currency_key, $parent_property_id);
                    $factors = (array) ($policy['occupancy_factors'] ?? []);
                    $mult_key = $occupancy . '_multiplier_from_double_pp';
                    $mult = isset($factors[$mult_key]) && is_numeric($factors[$mult_key]) ? (float) $factors[$mult_key] : 1.0;
                    $raw_adj = ((float) $start) * $mult;
                    $conv = self::convert_if_needed($raw_adj, $cur, $target_currency ?: $cur);
                    $res = [
                        'unit_id' => $unit_id,
                        'amount' => $conv['amount'],
                        'currency' => $conv['currency'],
                        'source_currency' => $cur,
                        'fx_rate' => $conv['fx_rate'],
                        'fx_source' => $conv['fx_source'],
                        'basis' => (string) ($policy['default_occupancy_basis'] ?? 'per_person_trip'),
                        'occupancy' => $occupancy,
                        'occupancy_factor' => $mult,
                        'field_key_hit' => (string) $pk,
                        'currency_key_used' => $currency_key,
                        'price_source' => 'direct_price_field_map_fallback',
                        'is_contracted' => false,
                        'requires_reservations_review' => true,
                        'block_publication' => false,
                        'review_note' => 'Using canonical direct_price_field_map value & occupancy factor until Reservations confirms contracted cost.',
                    ];
                    if (!empty($policy['emit_review_alert'])) {
                        self::record_review_notice($unit_id, $res);
                    }
                    return $res;
                }
            }

            return [
                'unit_id' => $unit_id,
                'amount' => 0.0,
                'currency' => self::resolve_currency($unit_id, $currency_key, $parent_property_id),
                'price_source' => 'supplement_or_missing',
                'is_contracted' => false,
                'requires_reservations_review' => true,
                'block_publication' => false,
                'review_note' => 'No contracted or reference tariff stored (e.g. Suite supplement on request).',
            ];
        }

        private static function record_review_notice(int $unit_id, array $res): void
        {
            $q = get_option(self::QUEUE_OPTION, []);
            if (!is_array($q)) {
                $q = [];
            }
            $q[(string) $unit_id] = [
                'unit_id' => $unit_id,
                'title' => get_the_title($unit_id),
                'price_source' => $res['price_source'],
                'sample_amount' => $res['amount'],
                'currency' => $res['currency'],
                'sources' => $res['sources'] ?? [],
                'updated_at' => gmdate('c'),
            ];
            update_option(self::QUEUE_OPTION, $q, false);
            if (class_exists('MAD4B_CP_Notifications', false)) {
                $fp = substr(hash('sha256', 'central|unit_web_reference_fallback_active|' . $unit_id), 0, 32);
                MAD4B_CP_Notifications::ingest_batch([
                    'source' => 'mad4b-component-pricing-v1',
                    'observed_at' => gmdate('c'),
                    'overall_ok' => false,
                    'notifications' => [[
                        'fingerprint' => $fp,
                        'source' => 'mad4b-component-pricing-v1',
                        'site' => 'central',
                        'domain' => (string) (wp_parse_url(home_url(), PHP_URL_HOST) ?: ''),
                        'code' => 'unit_web_reference_fallback_active',
                        'severity' => 'medium',
                        'title' => sprintf('[central] Unit #%d (%s) using %s pending Reservations cost (%s %s)', $unit_id, trim(html_entity_decode((string) get_the_title($unit_id), ENT_QUOTES, 'UTF-8')), $res['price_source'], $res['amount'], $res['currency']),
                        'count' => 1,
                        'samples' => [[
                            'unit_id' => $unit_id,
                            'title' => (string) get_the_title($unit_id),
                            'amount' => $res['amount'],
                            'currency' => $res['currency'],
                            'price_source' => $res['price_source'],
                        ]],
                    ]],
                ]);
            }
        }

        public static function audit_property(int $property_id, string $season = 'winter', string $occupancy = 'double', string $target_currency = ''): array
        {
            global $wpdb;
            $rel_tbl = $wpdb->prefix . 'jet_rel_default';
            $unit_ids = $wpdb->get_col($wpdb->prepare(
                "SELECT child_object_id FROM {$rel_tbl} WHERE rel_id = 223 AND parent_object_id = %d ORDER BY child_object_id ASC",
                $property_id
            ));
            $items = [];
            foreach ($unit_ids as $uid) {
                $items[] = self::resolve_unit_rate((int) $uid, $season, $occupancy, $target_currency, $property_id);
            }
            return [
                'property_id' => $property_id,
                'season' => $season,
                'occupancy' => $occupancy,
                'target_currency' => $target_currency ?: 'source_default',
                'policy_mode' => self::get_policy()['default_mode'],
                'units_checked' => count($items),
                'units' => $items,
            ];
        }
    }
    MAD4B_Property_Reference_Fallback_Policy_V1::boot();
}

if (!class_exists('MAD4B_Tour_Component_Rate_Engine_V1', false)) {
    final class MAD4B_Tour_Component_Rate_Engine_V1
    {
        const VERSION = '1.0.0';
        const SUPPORTED_MODES = ['cruise_tour', 'tour'];

        public static function label_post(int $post_id): string
        {
            $t = trim(html_entity_decode((string) get_the_title($post_id), ENT_QUOTES, 'UTF-8'));
            return $t !== '' ? sprintf('#%d (%s)', $post_id, $t) : sprintf('#%d', $post_id);
        }

        public static function label_terms(array $term_ids, string $taxonomy = 'package_levels'): string
        {
            $parts = [];
            foreach ($term_ids as $tid) {
                $tid = (int) $tid;
                $term = get_term($tid, $taxonomy);
                if ($term && !is_wp_error($term)) {
                    $parts[] = sprintf('%d (%s)', $tid, $term->name);
                } else {
                    $parts[] = (string) $tid;
                }
            }
            return implode(', ', $parts);
        }

        public static function normalize_id_list($raw): array
        {
            if (is_array($raw)) {
                return array_values(array_unique(array_filter(array_map('intval', $raw))));
            }
            if (is_numeric($raw) && (int) $raw > 0) {
                return [(int) $raw];
            }
            if (is_string($raw) && trim($raw) !== '') {
                $maybe = @maybe_unserialize($raw);
                if (is_array($maybe)) {
                    return array_values(array_unique(array_filter(array_map('intval', $maybe))));
                }
                if (strpos($raw, ',') !== false) {
                    return array_values(array_unique(array_filter(array_map('intval', explode(',', $raw)))));
                }
            }
            return [];
        }

        public static function resolve_tour_properties(int $tour_id): array
        {
            $ids = [];
            if (class_exists('MAD4B_Nile_Board_Property_Inheritance_V1', false)) {
                $p = (int) MAD4B_Nile_Board_Property_Inheritance_V1::property($tour_id);
                if ($p > 0) { $ids[] = $p; }
            }
            foreach (['related_property_id', 'related_properties', 'tour_properties', '_mad4b_parent_property_id'] as $mk) {
                $ids = array_merge($ids, self::normalize_id_list(get_post_meta($tour_id, $mk, true)));
            }
            return array_values(array_unique(array_filter($ids, static fn($pid) => $pid > 0 && get_post_type($pid) === 'properties')));
        }

        public static function resolve_tour_transports(int $tour_id): array
        {
            $ids = [];
            foreach (['vehicles_transport_services', 'train_transport_services', 'air_transport_services', 'transport_services_options', 'related_transport_id'] as $mk) {
                $ids = array_merge($ids, self::normalize_id_list(get_post_meta($tour_id, $mk, true)));
            }
            return array_values(array_unique(array_filter($ids, static fn($tid) => $tid > 0 && get_post_type($tid) === 'transportations')));
        }

        public static function resolve_tour_package_terms(int $tour_id): array
        {
            global $wpdb;
            $pkgs = wp_get_object_terms($tour_id, 'package_levels', ['fields' => 'ids']);
            if (!is_wp_error($pkgs) && !empty($pkgs)) {
                return array_values(array_unique(array_map('intval', $pkgs)));
            }
            $rate_pkgs = $wpdb->get_col($wpdb->prepare(
                "SELECT DISTINCT pm_pkg.meta_value FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} pm_t ON pm_t.post_id = p.ID AND pm_t.meta_key = 'related_tour_id' AND pm_t.meta_value = %s INNER JOIN {$wpdb->postmeta} pm_pkg ON pm_pkg.post_id = p.ID AND pm_pkg.meta_key = 'related_package_term_id' WHERE p.post_type = 'tour-rates' AND p.post_status IN ('publish','draft') AND pm_pkg.meta_value <> ''",
                (string) $tour_id
            ));
            return array_values(array_unique(array_filter(array_map('intval', (array) $rate_pkgs))));
        }

        public static function resolve_transport_component(int $transport_id, string $target_currency = 'USD'): array
        {
            $fmap = class_exists('MAD4B_Property_Reference_Fallback_Policy_V1', false)
                ? MAD4B_Property_Reference_Fallback_Policy_V1::field_map_for_post_type('transportations')
                : ['price_keys' => ['trans_start_price', 'trans_start_price_quote'], 'currency_key' => '_mad4b_direct_price_currency_v1', 'cost_keys_protected' => []];
            $cur_key = (string) ($fmap['currency_key'] ?? '_mad4b_direct_price_currency_v1');
            $cur = strtoupper(trim((string) get_post_meta($transport_id, $cur_key, true))) ?: 'USD';
            $keys = array_merge((array) ($fmap['cost_keys_protected'] ?? []), (array) ($fmap['price_keys'] ?? ['trans_start_price', 'trans_start_price_quote']));
            foreach (array_unique($keys) as $k) {
                $v = get_post_meta($transport_id, (string) $k, true);
                if (is_numeric($v) && (float) $v > 0) {
                    $conv = class_exists('MAD4B_Property_Reference_Fallback_Policy_V1', false)
                        ? MAD4B_Property_Reference_Fallback_Policy_V1::convert_if_needed((float) $v, $cur, $target_currency)
                        : ['amount' => round((float) $v, 2), 'currency' => $cur];
                    $is_cost = in_array($k, (array) ($fmap['cost_keys_protected'] ?? []), true);
                    return [
                        'transport_id' => $transport_id,
                        'amount' => $conv['amount'],
                        'currency' => $conv['currency'],
                        'field_hit' => (string) $k,
                        'is_contracted' => $is_cost,
                        'requires_reservations_review' => !$is_cost,
                    ];
                }
            }
            return ['transport_id' => $transport_id, 'amount' => 0.0, 'currency' => $target_currency, 'field_hit' => 'missing', 'is_contracted' => false, 'requires_reservations_review' => true];
        }

        public static function resolve_tour_components(int $tour_id, string $season = 'winter', string $target_currency = 'USD'): array
        {
            $tour_mode = strtolower(trim((string) get_post_meta($tour_id, 'tour_mode', true)));
            $prop_ids = self::resolve_tour_properties($tour_id);
            $trans_ids = self::resolve_tour_transports($tour_id);
            $pkg_ids = self::resolve_tour_package_terms($tour_id);
            $policy = get_option('mad4b_company_global_profit_policy_v1', []);
            $markup_pct = isset($policy['markup_percent']) && is_numeric($policy['markup_percent']) ? (float) $policy['markup_percent'] : 20.0;
            $markup_factor = round(1.0 + ($markup_pct / 100.0), 4);

            $units_by_pkg = [];
            $excluded = [];
            if (!empty($prop_ids) && class_exists('MAD4B_Unit_Tier_Pricing_Bridge_V1', false)) {
                $units_by_pkg = MAD4B_Unit_Tier_Pricing_Bridge_V1::resolve_by_package($prop_ids, $markup_factor, '', [
                    'season' => $season,
                    'target_currency' => $target_currency,
                    'fallback_package_term_ids' => $pkg_ids,
                ]);
                foreach ($prop_ids as $pid) {
                    foreach (MAD4B_Unit_Tier_Pricing_Bridge_V1::units_for_property($pid, '', $season, $target_currency, $pkg_ids) as $u) {
                        if ((float) ($u['costs']['double_cost'] ?? 0) <= 0) {
                            $excluded[] = ['unit_id' => (int) $u['unit_id'], 'title' => (string) $u['title'], 'reason' => (string) ($u['costs']['source'] ?? 'on_request')];
                        }
                    }
                }
            }

            $transports = [];
            $trans_total = 0.0;
            foreach ($trans_ids as $tid) {
                $tc = self::resolve_transport_component($tid, $target_currency);
                $transports[] = $tc;
                $trans_total += (float) $tc['amount'];
            }

            $guide_opt = get_option('mad4b_guide_daily_base_cost_v1', []);
            $guide_active = !empty($guide_opt['commercial_activation']);

            return [
                'tour_id' => $tour_id,
                'tour_mode' => $tour_mode,
                'season' => $season,
                'target_currency' => $target_currency,
                'markup_factor' => $markup_factor,
                'property_ids' => $prop_ids,
                'package_term_ids' => $pkg_ids,
                'units_by_package' => $units_by_pkg,
                'excluded_on_request_units' => $excluded,
                'transports' => $transports,
                'transport_total' => round($trans_total, 2),
                'guide_commercial_activation' => $guide_active,
                'guide_status' => $guide_active ? 'active' : 'guide_pending_activation',
                'tour_start_cost' => (float) get_post_meta($tour_id, 'tour_start_cost', true),
                'tour_start_price' => (float) get_post_meta($tour_id, 'start_price', true),
            ];
        }

        public static function preview_rate_generation(int $tour_id, string $season = 'winter', string $target_currency = 'USD'): array
        {
            global $wpdb;
            $comp = self::resolve_tour_components($tour_id, $season, $target_currency);
            $existing = $wpdb->get_results($wpdb->prepare(
                "SELECT p.ID,
                        MAX(CASE WHEN pm.meta_key='related_package_term_id' THEN pm.meta_value END) AS pkg_id,
                        MAX(CASE WHEN pm.meta_key='related_program_term_id' THEN pm.meta_value END) AS prog_id,
                        MAX(CASE WHEN pm.meta_key='double_price' THEN pm.meta_value END) AS double_price
                 FROM {$wpdb->posts} p
                 INNER JOIN {$wpdb->postmeta} pt ON pt.post_id = p.ID AND pt.meta_key = 'related_tour_id' AND pt.meta_value = %s
                 LEFT JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID
                 WHERE p.post_type = 'tour-rates' AND p.post_status = 'publish'
                 GROUP BY p.ID ORDER BY p.ID ASC",
                (string) $tour_id
            ), ARRAY_A);

            $rows = [];
            $would_change = 0;
            foreach ((array) $existing as $ex) {
                $pk = (int) ($ex['pkg_id'] ?? 0);
                $proposed = null;
                $basis = 'no_component_price_resolved';
                if (isset($comp['units_by_package'][$pk])) {
                    $u = $comp['units_by_package'][$pk];
                    $proposed = [
                        'single_price' => (int) round($u['single_price'] + $comp['transport_total']),
                        'double_price' => (int) round($u['double_price'] + $comp['transport_total']),
                        'triple_price' => (int) round($u['triple_price'] + $comp['transport_total']),
                    ];
                    $basis = $u['basis'] . ($comp['transport_total'] > 0 ? '+transport(' . $comp['transport_total'] . ')' : '');
                } elseif ($comp['tour_start_cost'] > 0) {
                    $dbl = (int) round(($comp['tour_start_cost'] * $comp['markup_factor']) + $comp['transport_total']);
                    $proposed = [
                        'single_price' => (int) round($dbl * 1.63),
                        'double_price' => $dbl,
                        'triple_price' => (int) round($dbl * 0.98),
                    ];
                    $basis = 'tour_start_cost(' . $comp['tour_start_cost'] . ')_x_' . $comp['markup_factor'];
                }
                $cur_dbl = (int) round((float) ($ex['double_price'] ?? 0));
                if ($proposed && $proposed['double_price'] !== $cur_dbl) { $would_change++; }
                $rows[] = [
                    'rate_id' => (int) $ex['ID'],
                    'pkg' => $pk,
                    'prog' => (int) ($ex['prog_id'] ?? 0),
                    'current_double' => $cur_dbl,
                    'proposed_double' => $proposed ? $proposed['double_price'] : null,
                    'proposed_single' => $proposed ? $proposed['single_price'] : null,
                    'proposed_triple' => $proposed ? $proposed['triple_price'] : null,
                    'basis' => $basis,
                ];
            }

            return [
                'version' => self::VERSION,
                'tour_id' => $tour_id,
                'tour_mode' => $comp['tour_mode'],
                'season' => $season,
                'currency' => $target_currency,
                'property_ids' => $comp['property_ids'],
                'units_by_package' => $comp['units_by_package'],
                'excluded_on_request_units' => $comp['excluded_on_request_units'],
                'transport_total' => $comp['transport_total'],
                'guide_status' => $comp['guide_status'],
                'published_rates_count' => count($rows),
                'rates_would_change' => $would_change,
                'sample_rows' => array_slice($rows, 0, 4),
            ];
        }

        public static function emit_control_plane_notifications(array $notifications, bool $full_scan = false): array
        {
            if (!class_exists('MAD4B_CP_Notifications', false)) {
                return ['ok' => false, 'reason' => 'MAD4B_CP_Notifications_unavailable'];
            }
            $batch = [
                'source' => 'mad4b-component-pricing-v1',
                'observed_at' => gmdate('c'),
                'overall_ok' => empty($notifications),
                'notifications' => array_values($notifications),
            ];
            if ($full_scan) {
                $batch['sites_evaluated'] = ['central'];
            }
            return MAD4B_CP_Notifications::ingest_batch($batch);
        }

        public static function scan_and_notify_gaps(array $focus_tour_ids = [60617, 60437]): array
        {
            global $wpdb;
            $domain = (string) (wp_parse_url(home_url(), PHP_URL_HOST) ?: '');
            $src = 'mad4b-component-pricing-v1';
            $notifs = [];
            $mk = static function (string $code, string $key, string $severity, string $title, int $count, array $samples = []) use ($domain, $src): array {
                return [
                    'fingerprint' => substr(hash('sha256', "central|{$code}|{$key}"), 0, 32),
                    'source' => $src,
                    'site' => 'central',
                    'domain' => $domain,
                    'code' => $code,
                    'severity' => $severity,
                    'title' => $title,
                    'count' => max(1, $count),
                    'samples' => array_slice($samples, 0, 10),
                ];
            };

            // 1. Units using web reference fallback (from review queue)
            $q = get_option('mad4b_property_fallback_review_queue_v1', []);
            if (is_array($q)) {
                foreach ($q as $uid => $it) {
                    $uid = (int) $uid;
                    if ($uid <= 0) { continue; }
                    $notifs[] = $mk(
                        'unit_web_reference_fallback_active',
                        (string) $uid,
                        'medium',
                        sprintf('[central] Unit %s using %s pending Reservations cost (%s %s)', self::label_post($uid), $it['price_source'] ?? 'web_reference_fallback', $it['sample_amount'] ?? 0, $it['currency'] ?? 'USD'),
                        1,
                        [$it]
                    );
                }
            }

            // 2. Focus tours: package mismatch + on-request units + unpriced child units
            foreach (array_unique(array_map('intval', $focus_tour_ids)) as $tid) {
                $props = self::resolve_tour_properties($tid);
                $tour_pkgs = self::resolve_tour_package_terms($tid);
                if ($tid === 60437 && empty($props)) {
                    $props = [36140, 35943]; // proposed Cairo + Cruise candidate review
                }
                foreach ($props as $pid) {
                    $p_pkgs = wp_get_object_terms($pid, 'package_levels', ['fields' => 'ids']);
                    $p_pkgs = (!is_wp_error($p_pkgs) && is_array($p_pkgs)) ? array_map('intval', $p_pkgs) : [];
                    $tour_mode = (string) get_post_meta($tid, 'tour_mode', true);
                    $t_sorted = $tour_pkgs; sort($t_sorted);
                    $p_sorted = $p_pkgs; sort($p_sorted);
                    $is_mismatch = ($tour_mode === 'cruise_tour')
                        ? (!empty($p_sorted) && $t_sorted !== $p_sorted)
                        : (!empty($t_sorted) && !empty($p_sorted) && empty(array_intersect($t_sorted, $p_sorted)));
                    if ($tour_mode === 'cruise_tour') {
                        $ts = wp_get_object_terms($tid, 'season', ['fields' => 'ids']);
                        if (is_wp_error($ts) || empty($ts)) {
                            $notifs[] = $mk('tour_missing_season_terms', (string)$tid, 'high', sprintf('[central] Missing season terms on cruise tour %s', self::label_post($tid)), 1, [['tour_id'=>$tid,'tour_title'=>trim(html_entity_decode((string)get_the_title($tid),ENT_QUOTES,'UTF-8')),'tour_mode'=>$tour_mode]]);
                        }
                    }
                    if ($is_mismatch) {
                        $notifs[] = $mk(
                            'tour_package_level_mismatch',
                            "{$tid}:{$pid}",
                            'high',
                            sprintf('[central] Package mismatch: tour %s [%s] vs property %s [%s]', self::label_post($tid), self::label_terms($tour_pkgs, 'package_levels'), self::label_post($pid), self::label_terms($p_pkgs, 'package_levels')),
                            1,
                            [['tour_id' => $tid, 'tour_title' => trim(html_entity_decode((string) get_the_title($tid), ENT_QUOTES, 'UTF-8')), 'tour_pkgs' => self::label_terms($tour_pkgs, 'package_levels'), 'property_id' => $pid, 'property_title' => trim(html_entity_decode((string) get_the_title($pid), ENT_QUOTES, 'UTF-8')), 'property_pkgs' => self::label_terms($p_pkgs, 'package_levels')]]
                        );
                    }
                    $p_start = (float) get_post_meta($pid, 'prop_start_price', true);
                    if (class_exists('MAD4B_Unit_Tier_Pricing_Bridge_V1', false)) {
                        $units = MAD4B_Unit_Tier_Pricing_Bridge_V1::units_for_property($pid, '', 'winter', 'USD', $tour_pkgs);
                        $unpriced_units = [];
                        foreach ($units as $u) {
                            if ((float) ($u['costs']['double_cost'] ?? 0) <= 0) {
                                $unpriced_units[] = ['unit_id' => (int) $u['unit_id'], 'title' => (string) $u['title'], 'reason' => (string) ($u['costs']['source'] ?? 'missing')];
                            }
                        }
                        if ($p_start > 0 && count($units) > 0 && count($unpriced_units) === count($units)) {
                            $notifs[] = $mk(
                                'property_units_unpriced_with_start_price',
                                (string) $pid,
                                'medium',
                                sprintf('[central] Property %s has prop_start_price=%s USD but all %d child units are unpriced', self::label_post($pid), $p_start, count($units)),
                                count($units),
                                $unpriced_units
                            );
                        } elseif ($p_start <= 0 && !empty($unpriced_units)) {
                            foreach ($unpriced_units as $uu) {
                                $notifs[] = $mk(
                                    'unit_on_request_missing_price',
                                    (string) $uu['unit_id'],
                                    'low',
                                    sprintf('[central] Unit %s is on-request / missing tariff under property %s', self::label_post((int) $uu['unit_id']), self::label_post($pid)),
                                    1,
                                    [$uu]
                                );
                            }
                        }
                    }
                }
            }

            // 3. Published EN tour_mode=tour packages: unlinked components & start_price < tour_start_cost
            $en_tours = $wpdb->get_results("
                SELECT p.ID, p.post_title,
                       MAX(CASE WHEN pm.meta_key='start_price' THEN CAST(pm.meta_value AS DECIMAL(10,2)) END) AS sp,
                       MAX(CASE WHEN pm.meta_key='tour_start_cost' THEN CAST(pm.meta_value AS DECIMAL(10,2)) END) AS sc,
                       MAX(CASE WHEN pm.meta_key='related_property_id' THEN pm.meta_value END) AS rp
                FROM {$wpdb->posts} p
                INNER JOIN {$wpdb->postmeta} tm ON tm.post_id = p.ID AND tm.meta_key = 'tour_mode' AND tm.meta_value = 'tour'
                INNER JOIN {$wpdb->prefix}icl_translations icl ON icl.element_id = p.ID AND icl.element_type = 'post_tours-and-activities' AND icl.language_code = 'en'
                LEFT JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID
                WHERE p.post_type = 'tours-and-activities' AND p.post_status = 'publish'
                GROUP BY p.ID ORDER BY p.ID ASC
            ");
            $unlinked = [];
            $underpriced = [];
            foreach ((array) $en_tours as $t) {
                if (empty($t->rp) || (int) $t->rp <= 0) {
                    $unlinked[] = ['tour_id' => (int) $t->ID, 'title' => (string) $t->post_title];
                }
                if ((float) $t->sp > 0 && (float) $t->sc > 0 && (float) $t->sp < (float) $t->sc) {
                    $underpriced[] = ['tour_id' => (int) $t->ID, 'title' => (string) $t->post_title, 'start_price' => (float) $t->sp, 'tour_start_cost' => (float) $t->sc];
                }
            }
            if (!empty($unlinked)) {
                $notifs[] = $mk(
                    'tour_unlinked_components',
                    'en_package_tours',
                    'medium',
                    sprintf('[central] %d published EN package tours lack linked properties/transports', count($unlinked)),
                    count($unlinked),
                    $unlinked
                );
            }
            if (!empty($underpriced)) {
                $notifs[] = $mk(
                    'tour_start_price_below_cost',
                    'en_package_tours',
                    'high',
                    sprintf('[central] %d published EN package tours have start_price below tour_start_cost', count($underpriced)),
                    count($underpriced),
                    $underpriced
                );
            }

            $receipt = self::emit_control_plane_notifications($notifs, true);
            return [
                'notifications_prepared' => count($notifs),
                'receipt' => $receipt,
                'codes' => array_count_values(array_column($notifs, 'code')),
            ];
        }
    }
}
add_action('mad4b_component_pricing_gap_scan_cron_v1', static function (): void {
    if (class_exists('MAD4B_Tour_Component_Rate_Engine_V1')) {
        $r = MAD4B_Tour_Component_Rate_Engine_V1::scan_and_notify_gaps([60617, 60437]);
        update_option('_mad4b_component_pricing_last_scan_v1', ['ran_at'=>gmdate('c'),'ok'=>!empty($r['ok']),'open_total'=>$r['open_total']??null], false);
    }
});
add_action('init', static function (): void {
    if (!wp_next_scheduled('mad4b_component_pricing_gap_scan_cron_v1')) { wp_schedule_event(time()+300, 'twicedaily', 'mad4b_component_pricing_gap_scan_cron_v1'); }
}, 20);
add_action('set_object_terms', static function ($oid, $terms, $tt, $tax): void {
    if ($tax !== 'package_levels') return;
    $tid = (int)$oid; if ($tid<=0 || get_post_type($tid)!=='tours-and-activities' || get_post_meta($tid,'tour_mode',true)!=='cruise_tour') return;
    $pid = (int)get_post_meta($tid,'related_property_id',true); if ($pid<=0 || !class_exists('MAD4B_CP_Notifications')) return;
    $a = wp_get_object_terms($tid,'package_levels',['fields'=>'ids']); $b = wp_get_object_terms($pid,'package_levels',['fields'=>'ids']);
    $a = is_array($a)?array_map('intval',$a):[]; $b = is_array($b)?array_map('intval',$b):[]; sort($a); sort($b);
    if ($b && $a !== $b && class_exists('MAD4B_Tour_Component_Rate_Engine_V1')) {
        MAD4B_CP_Notifications::ingest_batch([['fingerprint'=>hash('sha256',"mad4b-component-pricing-v1:tour_package_level_mismatch:$tid:$pid"),'source'=>'mad4b-component-pricing-v1','type'=>'tour_package_level_mismatch','severity'=>'high','title'=>sprintf('[central] Package mismatch: tour %s [%s] vs property %s [%s]',MAD4B_Tour_Component_Rate_Engine_V1::label_post($tid),MAD4B_Tour_Component_Rate_Engine_V1::label_terms($a,'package_levels'),MAD4B_Tour_Component_Rate_Engine_V1::label_post($pid),MAD4B_Tour_Component_Rate_Engine_V1::label_terms($b,'package_levels')),'count'=>1]]);
    }
}, 20, 4);
