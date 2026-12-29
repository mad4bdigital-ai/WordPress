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
                'pricing' => ['currency' => (string) $cfg['currency'], 'single_price' => $sgl, 'double_price' => $dbl, 'triple_price' => $trp, 'basis' => $basis, 'markup_factor' => $f],
            ];
        }
    }
}
