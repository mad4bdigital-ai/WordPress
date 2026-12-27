<?php
/**
 * Plugin Name: MAD4B Multi-Stage Rate Cost Engine V1
 * Description: Dynamic component-based (guide, escort, entrance, transport, accommodation, meals/future extras) multi-stage rate cost preview applying all active dimension policies. Single margin owner, read-only preview.
 */
defined('ABSPATH') || exit;

final class MAD4B_Multi_Stage_Rate_Cost_Engine_V1 {
    public const VERSION = '1.3.0';
    public const OCCUPANCY_POLICY_OPTION = 'mad4b_accommodation_occupancy_policy_v1';
    public const REST_NS = 'mad4b-pricing/v1';
    private const NIGHT_BASES = ['per_person_night', 'per_room_night'];

    public static function boot(): void {
        add_action('rest_api_init', [self::class, 'register_routes']);
        add_filter('mad4b/multi_stage_rate_cost_preview', [self::class, 'filter_preview'], 10, 2);
    }

    public static function register_routes(): void {
        register_rest_route(self::REST_NS, '/multi-stage-rate-cost/preview', [
            'methods' => WP_REST_Server::CREATABLE,
            'permission_callback' => static function (): bool {
                return current_user_can('manage_options');
            },
            'callback' => [self::class, 'rest_preview'],
        ]);
        register_rest_route(self::REST_NS, '/multi-stage-rate-cost/hotel-delta', [
            'methods' => WP_REST_Server::CREATABLE,
            'permission_callback' => '__return_true',
            'callback' => [self::class, 'rest_hotel_delta'],
        ]);
        register_rest_route(self::REST_NS, '/multi-stage-rate-cost/occupancy-policy', [
            ['methods' => WP_REST_Server::READABLE, 'permission_callback' => static fn(): bool => current_user_can('manage_options'), 'callback' => static fn() => new WP_REST_Response(self::occupancy_policy(), 200)],
            ['methods' => WP_REST_Server::CREATABLE, 'permission_callback' => static fn(): bool => current_user_can('manage_options'), 'callback' => [self::class, 'rest_save_occupancy_policy']],
        ]);
        register_rest_route(self::REST_NS, '/multi-stage-rate-cost/units', [
            'methods' => WP_REST_Server::READABLE,
            'permission_callback' => static function (): bool {
                return current_user_can('manage_options');
            },
            'callback' => [self::class, 'rest_units'],
        ]);
    }

    public static function rest_preview(WP_REST_Request $req): WP_REST_Response {
        $params = $req->get_json_params();
        if (!is_array($params)) {
            $params = $req->get_params();
        }
        return new WP_REST_Response(self::preview($params), 200);
    }

    public static function rest_units(WP_REST_Request $req): WP_REST_Response {
        $tour_id = absint($req->get_param('tour_id') ?: 0);
        return new WP_REST_Response(self::workspace_units_summary($tour_id), 200);
    }



    public static function rest_hotel_delta(WP_REST_Request $req): WP_REST_Response {
        $pol = self::occupancy_policy();
        if (empty($pol['live_hotel_delta_preview'])) {
            return new WP_REST_Response(['status'=>'disabled_by_policy','delta_selling'=>null,'checkout_ready'=>false], 200);
        }
        $in = $req->get_json_params();
        if (!is_array($in)) $in = $req->get_params();
        $tour_id = absint($in['tour_id'] ?? 0);
        $base_pid = absint($in['base_property_id'] ?? 0);
        $sel_pid = absint($in['selected_property_id'] ?? 0);
        $nights = max(1, min(30, (int)($in['nights'] ?? 1)));
        $adults = max(1, min(30, (int)($in['adults'] ?? 2)));
        $children = max(0, min(30, (int)($in['children'] ?? 0)));
        $occ = strtolower(trim((string)($in['occupancy'] ?? $pol['preferred_occupancy'])));
        if (!in_array($occ, $pol['allowed_occupancies'], true)) $occ = $pol['preferred_occupancy'];
        $season = strtolower(trim(sanitize_key((string)($in['season_key'] ?? ''))));
        $cur = strtoupper(trim(sanitize_text_field((string)($in['currency'] ?? 'USD'))));
        if (!preg_match('/^[A-Z]{3}$/', $cur)) $cur = 'USD';
        if ($sel_pid < 1 || $base_pid < 1) {
            return new WP_REST_Response(['status'=>'missing_property_ids','delta_selling'=>null,'currency'=>$cur,'checkout_ready'=>false], 200);
        }
        if ($sel_pid === $base_pid) {
            return new WP_REST_Response(['status'=>'included_base','version'=>self::VERSION,'tour_id'=>$tour_id,'base_property_id'=>$base_pid,'selected_property_id'=>$sel_pid,'selected_occupancy'=>$occ,'nights'=>$nights,'currency'=>$cur,'base_selling_total'=>null,'selected_selling_total'=>null,'delta_selling'=>0.0,'checkout_ready'=>false], 200);
        }
        $common = ['tour_id'=>$tour_id,'currency'=>$cur,'adults'=>$adults,'children'=>$children,'occupancy'=>$occ,'season_key'=>$season];
        $base = self::preview($common + ['stay_stages'=>[['stage_key'=>'hotel_compare','property_id'=>$base_pid,'nights'=>$nights]]]);
        $sel = self::preview($common + ['stay_stages'=>[['stage_key'=>'hotel_compare','property_id'=>$sel_pid,'nights'=>$nights]]]);
        $bs = $base['estimated_selling_total'] ?? null;
        $ss = $sel['estimated_selling_total'] ?? null;
        if (!empty($base['missing_components']) || !empty($sel['missing_components']) || !is_numeric($bs) || !is_numeric($ss)) {
            return new WP_REST_Response([
                'status'=>'missing_cost','version'=>self::VERSION,'tour_id'=>$tour_id,
                'base_property_id'=>$base_pid,'selected_property_id'=>$sel_pid,'selected_occupancy'=>$occ,
                'nights'=>$nights,'currency'=>$cur,'delta_selling'=>null,
                'base_missing'=>$base['missing_components']??[],'selected_missing'=>$sel['missing_components']??[],
                'checkout_ready'=>false,
            ], 200);
        }
        $delta = round((float)$ss - (float)$bs, 2);
        return new WP_REST_Response([
            'status'=>'estimate_preview_only','version'=>self::VERSION,'tour_id'=>$tour_id,
            'base_property_id'=>$base_pid,'selected_property_id'=>$sel_pid,
            'selected_occupancy'=>$sel['stages'][0]['selected_occupancy'] ?? $occ,
            'available_occupancies'=>$sel['stages'][0]['available_occupancies'] ?? [],
            'nights'=>$nights,'currency'=>$cur,
            'base_selling_total'=>round((float)$bs, 2),
            'selected_selling_total'=>round((float)$ss, 2),
            'delta_selling'=>$delta,
            'warnings'=>array_merge($base['warnings']??[], $sel['warnings']??[]),
            'disclaimer'=>'Estimated hotel adjustment · subject to availability confirmation',
            'checkout_ready'=>false,'order_created'=>false,
        ], 200);
    }

    public static function occupancy_policy(): array {
        $defaults = [
            'enabled' => true,
            'preferred_occupancy' => 'double',
            'show_available_occupancies' => true,
            'live_hotel_delta_preview' => true,
            'allowed_occupancies' => ['single', 'double', 'triple'],
            'fallback_order' => ['double', 'triple', 'single'],
            'field_map' => [
                'single' => 'property_single_cost',
                'double' => 'property_double_cost',
                'triple' => 'property_triple_cost',
            ],
            'seasonal_field' => 'property_seasonal_costs',
            'property_rate_occupancy_field' => '_mad4b_supplier_sheet_occupancy_v1',
        ];
        $saved = get_option(self::OCCUPANCY_POLICY_OPTION, []);
        if (!is_array($saved)) return $defaults;
        $allowed_valid = ['single', 'double', 'triple', 'quad'];
        $allowed = array_values(array_intersect(array_map('strtolower', (array)($saved['allowed_occupancies'] ?? $defaults['allowed_occupancies'])), $allowed_valid));
        if (!$allowed) $allowed = $defaults['allowed_occupancies'];
        $pref = strtolower(trim((string)($saved['preferred_occupancy'] ?? $defaults['preferred_occupancy'])));
        if (!in_array($pref, $allowed, true)) $pref = $allowed[0];
        $fb = array_values(array_intersect(array_map('strtolower', (array)($saved['fallback_order'] ?? $defaults['fallback_order'])), $allowed));
        foreach ($allowed as $a) { if (!in_array($a, $fb, true)) $fb[] = $a; }
        $fmap = is_array($saved['field_map'] ?? null) ? array_merge($defaults['field_map'], $saved['field_map']) : $defaults['field_map'];
        return [
            'enabled' => !isset($saved['enabled']) || !empty($saved['enabled']),
            'preferred_occupancy' => $pref,
            'show_available_occupancies' => !isset($saved['show_available_occupancies']) || !empty($saved['show_available_occupancies']),
            'live_hotel_delta_preview' => !isset($saved['live_hotel_delta_preview']) || !empty($saved['live_hotel_delta_preview']),
            'allowed_occupancies' => $allowed,
            'fallback_order' => $fb,
            'field_map' => $fmap,
            'seasonal_field' => is_string($saved['seasonal_field'] ?? null) && $saved['seasonal_field'] !== '' ? $saved['seasonal_field'] : $defaults['seasonal_field'],
            'property_rate_occupancy_field' => is_string($saved['property_rate_occupancy_field'] ?? null) && $saved['property_rate_occupancy_field'] !== '' ? $saved['property_rate_occupancy_field'] : $defaults['property_rate_occupancy_field'],
        ];
    }

    public static function rest_save_occupancy_policy(WP_REST_Request $req): WP_REST_Response {
        $in = $req->get_json_params();
        if (!is_array($in)) $in = $req->get_params();
        $cur = self::occupancy_policy();
        $next = array_merge($cur, array_intersect_key($in, $cur));
        update_option(self::OCCUPANCY_POLICY_OPTION, $next, false);
        return new WP_REST_Response(self::occupancy_policy(), 200);
    }

    private static function read_property_occupancy_tiers(int $property_id, array $prop_map, array $policy, string $season_key = ''): array {
        $base = self::read_item_cost($prop_map, $property_id);
        $tiers = [];
        $allowed = $policy['allowed_occupancies'];
        $season_norm = strtolower(trim($season_key));
        if ($season_norm !== '' && !empty($policy['seasonal_field'])) {
            $rows = get_post_meta($property_id, $policy['seasonal_field'], true);
            if (is_array($rows)) {
                foreach ($rows as $row) {
                    if (!is_array($row)) continue;
                    $rk = strtolower(trim((string)($row['season_key'] ?? '')));
                    if ($rk !== $season_norm) continue;
                    $rcur = strtoupper(trim((string)($row['currency'] ?? $base['currency'])));
                    $rboard = (string)($row['board_type'] ?? '');
                    foreach ($allowed as $occ) {
                        $rk_col = $occ . '_cost';
                        if (isset($row[$rk_col]) && is_numeric($row[$rk_col]) && (float)$row[$rk_col] > 0) {
                            $tiers[$occ] = [
                                'occupancy' => $occ, 'amount' => (float)$row[$rk_col],
                                'currency' => $rcur ?: $base['currency'], 'basis' => $base['basis'],
                                'source_field' => $policy['seasonal_field'] . '.' . $rk_col,
                                'season_key' => $rk, 'board_type' => $rboard, 'cost_source_quality' => 'seasonal_occupancy_cost',
                            ];
                        }
                    }
                    break;
                }
            }
        }
        foreach ($allowed as $occ) {
            if (isset($tiers[$occ])) continue;
            $mf = (string)($policy['field_map'][$occ] ?? ('property_' . $occ . '_cost'));
            $raw = get_post_meta($property_id, $mf, true);
            if (is_numeric($raw) && (float)$raw > 0) {
                $tiers[$occ] = [
                    'occupancy' => $occ, 'amount' => (float)$raw,
                    'currency' => $base['currency'], 'basis' => $base['basis'],
                    'source_field' => $mf, 'season_key' => null, 'board_type' => null,
                    'cost_source_quality' => 'property_occupancy_cost',
                ];
            }
        }
        if (!$tiers && $base['amount'] !== null && $base['amount'] > 0) {
            $tiers[$policy['preferred_occupancy']] = [
                'occupancy' => $policy['preferred_occupancy'], 'amount' => $base['amount'],
                'currency' => $base['currency'], 'basis' => $base['basis'],
                'source_field' => (string)($prop_map['amount_field'] ?? 'property_start_cost'),
                'season_key' => null, 'board_type' => null, 'cost_source_quality' => 'fallback_property_start_cost',
            ];
        }
        return $tiers;
    }

    private static function load_fx_snapshot(): ?array {
        if (class_exists('MAD4B_Generic_Cost_Composition_V1', false) && method_exists('MAD4B_Generic_Cost_Composition_V1', 'fxSnapshot')) {
            $snap = MAD4B_Generic_Cost_Composition_V1::fxSnapshot();
            if (is_array($snap)) return $snap;
        }
        if (function_exists('pricing_public_fx_snapshot')) {
            $snap = pricing_public_fx_snapshot();
            if (is_array($snap)) return $snap;
        }
        return null;
    }

    private static function resolve_fx_rate(string $from, string $to, ?array $fx): ?float {
        $from = strtoupper(trim($from)); $to = strtoupper(trim($to));
        if ($from === '' || $to === '') return null;
        if ($from === $to) return 1.0;
        if (class_exists('MAD4B_Generic_Cost_Composition_V1', false) && method_exists('MAD4B_Generic_Cost_Composition_V1', 'conversion')) {
            $r = MAD4B_Generic_Cost_Composition_V1::conversion($from, $to, $fx);
            if (is_numeric($r) && is_finite((float)$r) && (float)$r > 0) return (float)$r;
        }
        if (function_exists('pricing_public_fx_rate')) {
            $r = pricing_public_fx_rate($from, $to);
            if (is_numeric($r) && is_finite((float)$r) && (float)$r > 0) return (float)$r;
        }
        return null;
    }

    private static function convert_line_amount(string $source_cur, string $target_cur, float $source_total, ?array $fx): array {
        $sc = strtoupper(trim($source_cur ?: $target_cur));
        $tc = strtoupper(trim($target_cur ?: 'USD'));
        if ($sc === $tc) {
            return ['source_currency'=>$sc,'target_currency'=>$tc,'fx_rate'=>1.0,'fx_status'=>'same_currency','target_line_total'=>round($source_total,2)];
        }
        $r = self::resolve_fx_rate($sc, $tc, $fx);
        if ($r !== null) {
            return ['source_currency'=>$sc,'target_currency'=>$tc,'fx_rate'=>round($r,6),'fx_status'=>'public_reference_only','target_line_total'=>round($source_total*$r,2)];
        }
        return ['source_currency'=>$sc,'target_currency'=>$tc,'fx_rate'=>null,'fx_status'=>'fx_unavailable','target_line_total'=>null];
    }


    public static function workspace_units_summary(int $tour_id = 0): array {
        $raw = get_option('mad4b_cost_source_registry_v1', []);
        $sources = [];
        if (is_array($raw)) {
            foreach ($raw as $k => $entry) {
                if (!is_array($entry)) continue;
                $v = class_exists('MAD4B_Cost_Source_Registry_V1', false)
                    ? MAD4B_Cost_Source_Registry_V1::validate($entry) : $entry;
                $sources[] = [
                    'key' => (string)$k,
                    'kind' => (string)($entry['kind'] ?? ''),
                    'slug' => (string)($entry['slug'] ?? ''),
                    'component_key' => (string)($entry['component_key'] ?? ''),
                    'amount_field' => (string)($entry['amount_field'] ?? ''),
                    'basis' => (string)($entry['basis'] ?? ''),
                    'currency' => (string)($entry['currency'] ?? ''),
                    'status' => is_wp_error($v) ? ('error:' . $v->get_error_code()) : 'ok',
                ];
            }
        }
        $fx = self::load_fx_snapshot();
        return [
            'version' => self::VERSION,
            'fx_ready' => is_array($fx) && !empty($fx['rates']),
            'fx_base' => is_array($fx) ? (string)($fx['base'] ?? '') : '',
            'fx_snapshot_fetched_at' => is_array($fx) ? ($fx['fetched_at'] ?? null) : null,
            'occupancy_policy' => self::occupancy_policy(),
            'supported_bases' => ['per_person','per_person_trip','per_person_night','per_room_night','per_room','per_day','per_vehicle','per_trip','per_group','per_pax_all','per_cabin_trip'],
            'sources' => $sources,
            'dimensions' => self::resolve_dimensions($tour_id, []),
            'alerts' => self::audit_registry_alerts(false),
        ];
    }

    public static function filter_preview($prev, array $ctx): array {
        return self::preview($ctx);
    }

    private static function qty_for_basis(string $basis, array $ctx): float {
        $adults = max(1, (int)($ctx['adults'] ?? 2));
        $children = max(0, (int)($ctx['children'] ?? 0));
        $pax = max(1, $adults + $children);
        $days = max(1, (int)($ctx['days'] ?? 1));
        $nights = max(1, (int)($ctx['nights'] ?? max(1, $days - 1)));
        $rooms = max(1, (int)($ctx['rooms'] ?? (int)ceil($adults / 2)));
        $vehicles = max(1, (int)($ctx['vehicles'] ?? 1));
        $guides = max(1, (int)($ctx['guides'] ?? 1));
        return match ($basis) {
            'per_person' => (float)$adults,
            'per_person_trip' => (float)$adults,
            'per_person_night' => (float)($adults * $nights),
            'per_room_night' => (float)($rooms * $nights),
            'per_room' => (float)$rooms,
            'per_day' => (float)($days * $guides),
            'per_vehicle' => (float)($vehicles * $days),
            'per_trip', 'per_group' => 1.0,
            'per_pax_all' => (float)$pax,
            'per_cabin_trip' => (float)$rooms,
            default => 1.0,
        };
    }

    private static function resolve_dimensions(int $tour_id, array $ctx): array {
        $opt = get_option('mad4b_dynamic_dimension_markup_v1', []);
        if (!is_array($opt) || empty($opt['enabled']) || empty($opt['commercial_active'])) {
            return ['enabled' => false, 'rules' => [], 'total_percent' => 0.0, 'factor' => 1.0];
        }
        $seq = is_array($opt['sequence'] ?? null) ? $opt['sequence'] : ['tour_type', 'package_level', 'tour_mode'];
        $tax_map = [
            'tour_type' => ['rule_key' => 'type_rules', 'taxonomy' => 'tour-types'],
            'package_level' => ['rule_key' => 'package_rules', 'taxonomy' => 'package_levels'],
            'tour_mode' => ['rule_key' => 'mode_rules', 'taxonomy' => 'tour-modes'],
        ];
        // Discover only genuinely new custom <dim>_rules keys (skip aliases already mapped in $tax_map).
        $known_rule_keys = array_column($tax_map, 'rule_key');
        foreach ($opt as $k => $val) {
            if (is_array($val) && str_ends_with((string)$k, '_rules')) {
                if (in_array((string)$k, $known_rule_keys, true)) {
                    continue;
                }
                $dim = substr((string)$k, 0, -6);
                if (!isset($tax_map[$dim])) {
                    $tax_map[$dim] = ['rule_key' => (string)$k, 'taxonomy' => str_replace('_', '-', $dim)];
                    if (!in_array($dim, $seq, true)) {
                        $seq[] = $dim;
                    }
                }
            }
        }
        $applied = [];
        $factor = 1.0;
        foreach ($seq as $dim) {
            $meta = $tax_map[$dim] ?? ['rule_key' => $dim . '_rules', 'taxonomy' => str_replace('_', '-', $dim)];
            $rules = $opt[$meta['rule_key']] ?? [];
            if (!is_array($rules) || !$rules) {
                continue;
            }
            $override_tid = (int)($ctx['dimension_terms'][$dim] ?? $ctx[$dim . '_term_id'] ?? 0);
            $term_ids = $override_tid > 0
                ? [$override_tid]
                : (taxonomy_exists($meta['taxonomy']) ? wp_get_post_terms($tour_id, $meta['taxonomy'], ['fields' => 'ids']) : []);
            if (is_wp_error($term_ids) || !is_array($term_ids) || !$term_ids) {
                continue;
            }
            $best = null;
            foreach ($rules as $r) {
                if (!is_array($r) || empty($r['enabled'])) {
                    continue;
                }
                if (in_array((int)($r['term_id'] ?? 0), $term_ids, true)) {
                    $prio = (int)($r['priority'] ?? 0);
                    $pct = (float)($r['increase_percent'] ?? 0);
                    if ($best === null || $prio > (int)($best['priority'] ?? 0) || ($prio === (int)($best['priority'] ?? 0) && $pct > (float)($best['increase_percent'] ?? 0))) {
                        $best = $r;
                    }
                }
            }
            if ($best !== null) {
                $pct = (float)($best['increase_percent'] ?? 0);
                $applied[] = [
                    'dimension' => $dim,
                    'taxonomy' => $meta['taxonomy'],
                    'term_id' => (int)($best['term_id'] ?? 0),
                    'label' => (string)($best['label'] ?? ''),
                    'increase_percent' => $pct,
                    'priority' => (int)($best['priority'] ?? 0),
                ];
                if ($pct > 0) {
                    $factor *= (1.0 + ($pct / 100.0));
                }
            }
        }
        return [
            'enabled' => true,
            'conflict_mode' => (string)($opt['conflict_mode'] ?? 'priority_then_max'),
            'sequence' => $seq,
            'rules' => $applied,
            'factor' => round($factor, 6),
        ];
    }

    private static function read_item_cost(array $mapping, int $object_id): array {
        $kind = (string)($mapping['kind'] ?? '');
        $af = (string)($mapping['amount_field'] ?? '');
        $cf = (string)($mapping['currency_field'] ?? '');
        $bf = (string)($mapping['basis_field'] ?? '');
        $raw = $kind === 'taxonomy' ? get_term_meta($object_id, $af, true) : get_post_meta($object_id, $af, true);
        $cur = $cf !== '' ? ($kind === 'taxonomy' ? get_term_meta($object_id, $cf, true) : get_post_meta($object_id, $cf, true)) : '';
        $bas = $bf !== '' ? ($kind === 'taxonomy' ? get_term_meta($object_id, $bf, true) : get_post_meta($object_id, $bf, true)) : '';
        return [
            'amount' => is_numeric($raw) ? (float)$raw : null,
            'currency' => is_string($cur) && $cur !== '' ? strtoupper($cur) : (string)($mapping['currency'] ?? 'USD'),
            'basis' => is_string($bas) && $bas !== '' ? $bas : (string)($mapping['basis'] ?? 'per_person'),
        ];
    }

    public static function preview(array $ctx): array {
        $tour_id = absint($ctx['tour_id'] ?? 0);
        $target_cur = strtoupper(trim((string)($ctx['currency'] ?? 'USD'))) ?: 'USD';
        $fx_snapshot = self::load_fx_snapshot();
        $occ_policy = self::occupancy_policy();
        $req_occ_global = strtolower(trim((string)($ctx['occupancy'] ?? $occ_policy['preferred_occupancy'])));
        $season_global = strtolower(trim((string)($ctx['season_key'] ?? '')));
        $mappings = class_exists('MAD4B_Cost_Source_Registry_V1', false) ? MAD4B_Cost_Source_Registry_V1::mappings() : [];
        $components = []; $missing = []; $warnings = []; $blockers = [];
        $stages_out = []; $currency_subtotals = []; $cost_total = 0.0; $has_fx_failure = false;
        $add_sub = static function(array &$b, string $c, float $a): void { $c = strtoupper(trim($c)); $b[$c] = round(($b[$c] ?? 0.0) + $a, 2); };

        // 1. Multi-stage accommodation + linked meals/extras
        $stay_stages = is_array($ctx['stay_stages'] ?? null) ? $ctx['stay_stages'] : [];
        if (!$stay_stages && !empty($ctx['rate_id'])) {
            $saved = get_post_meta(absint($ctx['rate_id']), '_booking_experience_stay_stages_v1', true);
            if (is_array($saved)) {
                $stay_stages = $saved;
            }
        }
        $prop_map = null;
        $prop_rate_map = null;
        foreach ($mappings as $m) {
            if (($m['slug'] ?? '') === 'properties') $prop_map = $m;
            if (($m['slug'] ?? '') === 'property-rates') $prop_rate_map = $m;
        }
        foreach ($stay_stages as $i => $st) {
            if (!is_array($st)) continue;
            $skey = (string)($st['stage_key'] ?? ('stage_' . ($i + 1)));
            $pid = absint($st['property_id'] ?? 0);
            $prid = absint($st['property_rate_id'] ?? 0);
            $nights = max(1, (int)($st['nights'] ?? 1));
            $st_ctx = array_merge($ctx, ['nights' => $nights]);
            $picked = null; $map_used = null; $used_fallback_prop = false;
            $stage_req_occ = strtolower(trim((string)($st['occupancy'] ?? $req_occ_global)));
            $stage_season = strtolower(trim((string)($st['season_key'] ?? $season_global)));
            $stage_selected_occ = $stage_req_occ;
            $stage_occ_options = [];
            $stage_occ_used_fallback = false;
            if ($prid > 0 && $prop_rate_map) {
                $picked = self::read_item_cost($prop_rate_map, $prid);
                $pr_occ = strtolower(trim((string)get_post_meta($prid, $occ_policy['property_rate_occupancy_field'], true)));
                if ($pr_occ !== '') $stage_selected_occ = $pr_occ;
                $map_used = $prop_rate_map;
                if ($picked && $picked['amount'] !== null && $picked['amount'] > 0) {
                    $q_pr = self::qty_for_basis($picked['basis'], $st_ctx);
                    $l_pr = round($picked['amount'] * $q_pr, 2);
                    $fx_pr = self::convert_line_amount($picked['currency'], $target_cur, $l_pr, $fx_snapshot);
                    $stage_occ_options[$stage_selected_occ] = [
                        'occupancy' => $stage_selected_occ, 'unit_cost' => $picked['amount'],
                        'currency' => $picked['currency'], 'quantity' => $q_pr, 'line_total' => $l_pr,
                        'target_currency' => $target_cur, 'target_line_total' => $fx_pr['target_line_total'],
                        'fx_rate' => $fx_pr['fx_rate'], 'fx_status' => $fx_pr['fx_status'],
                        'source_field' => (string)($prop_rate_map['amount_field'] ?? 'base_amount'),
                        'season_key' => $stage_season ?: null, 'cost_source_quality' => 'exact_property_rate',
                    ];
                }
            } elseif ($pid > 0 && $prop_map) {
                $map_used = $prop_map;
                $used_fallback_prop = true;
                $tiers = self::read_property_occupancy_tiers($pid, $prop_map, $occ_policy, $stage_season);
                foreach ($tiers as $tk => $tv) {
                    $q_t = self::qty_for_basis($tv['basis'], $st_ctx);
                    $l_t = round($tv['amount'] * $q_t, 2);
                    $fx_t = self::convert_line_amount($tv['currency'], $target_cur, $l_t, $fx_snapshot);
                    $stage_occ_options[$tk] = [
                        'occupancy' => $tk, 'unit_cost' => $tv['amount'], 'currency' => $tv['currency'],
                        'quantity' => $q_t, 'line_total' => $l_t, 'target_currency' => $target_cur,
                        'target_line_total' => $fx_t['target_line_total'], 'fx_rate' => $fx_t['fx_rate'],
                        'fx_status' => $fx_t['fx_status'], 'source_field' => $tv['source_field'],
                        'season_key' => $tv['season_key'], 'board_type' => $tv['board_type'],
                        'cost_source_quality' => $tv['cost_source_quality'],
                    ];
                }
                if (isset($tiers[$stage_req_occ])) {
                    $picked = $tiers[$stage_req_occ];
                    $stage_selected_occ = $stage_req_occ;
                } else {
                    foreach ($occ_policy['fallback_order'] as $fb_occ) {
                        if (isset($tiers[$fb_occ])) {
                            $picked = $tiers[$fb_occ];
                            $stage_selected_occ = $fb_occ;
                            $stage_occ_used_fallback = true;
                            $warnings[] = [
                                'code' => 'stage_occupancy_fallback_used', 'severity' => 'warning',
                                'stage_key' => $skey, 'property_id' => $pid,
                                'requested_occupancy' => $stage_req_occ, 'selected_occupancy' => $fb_occ,
                            ];
                            break;
                        }
                    }
                }
            }
            $stage_sub = 0.0; $stage_sub_cur = []; $stage_fx_ok = true;
            if ($picked && $picked['amount'] !== null && $picked['amount'] > 0) {
                $qty = self::qty_for_basis($picked['basis'], $st_ctx);
                $line_amt = round($picked['amount'] * $qty, 2);
                $fx_l = self::convert_line_amount($picked['currency'], $target_cur, $line_amt, $fx_snapshot);
                $add_sub($currency_subtotals, $picked['currency'], $line_amt);
                $add_sub($stage_sub_cur, $picked['currency'], $line_amt);
                $quality = 'exact_property_rate';
                if ($used_fallback_prop) {
                    $is_night = in_array($picked['basis'], self::NIGHT_BASES, true);
                    $quality = ($nights > 1 && !$is_night) ? 'fallback_non_night_basis' : 'fallback_property_start_cost';
                    if ($nights > 1 && !$is_night) {
                        $warnings[] = [
                            'code' => 'stage_property_start_cost_fallback_basis_mismatch',
                            'severity' => 'warning', 'stage_key' => $skey, 'property_id' => $pid,
                            'nights' => $nights, 'unit_basis' => $picked['basis'],
                            'preferred_source' => 'property-rates',
                        ];
                    }
                }
                if ($fx_l['target_line_total'] !== null) {
                    $stage_sub += $fx_l['target_line_total'];
                    $cost_total += $fx_l['target_line_total'];
                } else {
                    $stage_fx_ok = false; $has_fx_failure = true;
                    $blockers[] = ['code'=>'mixed_currency_fx_unavailable','severity'=>'blocker','stage_key'=>$skey,'component_key'=>'accommodation','from_currency'=>$picked['currency'],'to_currency'=>$target_cur];
                }
                $components[] = [
                    'stage_key' => $skey, 'component_key' => 'accommodation',
                    'object_id' => $prid ?: $pid, 'unit_basis' => $picked['basis'],
                    'unit_cost' => $picked['amount'], 'currency' => $picked['currency'],
                    'quantity' => $qty, 'line_total' => $line_amt,
                    'target_currency' => $target_cur, 'target_line_total' => $fx_l['target_line_total'],
                    'fx_rate' => $fx_l['fx_rate'], 'fx_status' => $fx_l['fx_status'],
                    'selected_occupancy' => $stage_selected_occ,
                    'requested_occupancy' => $stage_req_occ,
                    'source_field' => (string)($picked['source_field'] ?? ($map_used['amount_field'] ?? '')),
                    'season_key' => $picked['season_key'] ?? ($stage_season ?: null),
                    'cost_source_quality' => $quality,
                    'status' => $fx_l['target_line_total'] !== null ? 'priced' : 'fx_unavailable',
                    'source_slug' => (string)($map_used['slug'] ?? ''),
                ];
            } else {
                $missing[] = ['stage_key' => $skey, 'component_key' => 'accommodation', 'object_id' => $prid ?: $pid, 'reason' => 'missing_cost_value'];
            }
            // Linked stage extras (meals, upgrades, future dynamic extras)
            foreach ((array)($st['extras'] ?? []) as $ex) {
                if (!is_array($ex)) continue;
                $e_amt = isset($ex['unit_cost']) && is_numeric($ex['unit_cost']) ? (float)$ex['unit_cost'] : null;
                $e_basis = (string)($ex['basis'] ?? 'per_person_night');
                $e_key = (string)($ex['key'] ?? 'stage_extra');
                $e_cur = strtoupper((string)($ex['currency'] ?? $target_cur));
                if ($e_amt !== null && $e_amt > 0) {
                    $eqty = self::qty_for_basis($e_basis, $st_ctx);
                    $eline = round($e_amt * $eqty, 2);
                    $efx = self::convert_line_amount($e_cur, $target_cur, $eline, $fx_snapshot);
                    $add_sub($currency_subtotals, $e_cur, $eline);
                    $add_sub($stage_sub_cur, $e_cur, $eline);
                    if ($efx['target_line_total'] !== null) {
                        $stage_sub += $efx['target_line_total'];
                        $cost_total += $efx['target_line_total'];
                    } else {
                        $stage_fx_ok = false; $has_fx_failure = true;
                        $blockers[] = ['code'=>'mixed_currency_fx_unavailable','severity'=>'blocker','stage_key'=>$skey,'component_key'=>$e_key,'from_currency'=>$e_cur,'to_currency'=>$target_cur];
                    }
                    $components[] = [
                        'stage_key' => $skey, 'component_key' => $e_key,
                        'unit_basis' => $e_basis, 'unit_cost' => $e_amt,
                        'currency' => $e_cur, 'quantity' => $eqty, 'line_total' => $eline,
                        'target_currency' => $target_cur, 'target_line_total' => $efx['target_line_total'],
                        'fx_rate' => $efx['fx_rate'], 'fx_status' => $efx['fx_status'],
                        'status' => $efx['target_line_total'] !== null ? 'priced' : 'fx_unavailable',
                    ];
                } else {
                    $missing[] = ['stage_key' => $skey, 'component_key' => $e_key, 'reason' => 'missing_extra_cost'];
                }
            }
            $stages_out[] = ['stage_key' => $skey, 'property_id' => $pid, 'property_rate_id' => $prid ?: null, 'nights' => $nights, 'season_key' => $stage_season ?: null, 'requested_occupancy' => $stage_req_occ, 'selected_occupancy' => $stage_selected_occ, 'occupancy_fallback_used' => $stage_occ_used_fallback, 'show_available_occupancies' => $occ_policy['show_available_occupancies'], 'available_occupancies' => $occ_policy['show_available_occupancies'] ? $stage_occ_options : (isset($stage_occ_options[$stage_selected_occ]) ? [$stage_selected_occ => $stage_occ_options[$stage_selected_occ]] : []), 'stage_currency_subtotals' => $stage_sub_cur, 'stage_cost_total' => $stage_fx_ok ? round($stage_sub, 2) : null];
        }

        // 2. Dynamic registered components (guide, escort, entrance, transport, or any future registered slug)
        $req_components = is_array($ctx['components'] ?? null) ? $ctx['components'] : [];
        foreach ($mappings as $mkey => $m) {
            $slug = (string)($m['slug'] ?? '');
            $ckey = (string)($m['component_key'] ?? $slug);
            if (in_array($slug, ['properties', 'property-rates', 'tours-and-activities'], true)) {
                continue;
            }
            $ids = $req_components[$ckey] ?? $req_components[$slug] ?? [];
            if (is_numeric($ids)) $ids = [(int)$ids];
            if (!is_array($ids)) $ids = [];
            foreach ($ids as $oid) {
                $oid = absint($oid);
                if (!$oid) continue;
                $c = self::read_item_cost($m, $oid);
                if ($c['amount'] !== null && $c['amount'] > 0) {
                    $qty = self::qty_for_basis($c['basis'], $ctx);
                    $line_amt = round($c['amount'] * $qty, 2);
                    $cfx = self::convert_line_amount($c['currency'], $target_cur, $line_amt, $fx_snapshot);
                    $add_sub($currency_subtotals, $c['currency'], $line_amt);
                    if ($cfx['target_line_total'] !== null) {
                        $cost_total += $cfx['target_line_total'];
                    } else {
                        $has_fx_failure = true;
                        $blockers[] = ['code'=>'mixed_currency_fx_unavailable','severity'=>'blocker','stage_key'=>'global','component_key'=>$ckey,'object_id'=>$oid,'from_currency'=>$c['currency'],'to_currency'=>$target_cur];
                    }
                    $components[] = [
                        'stage_key' => 'global', 'component_key' => $ckey,
                        'source_slug' => $slug, 'object_id' => $oid,
                        'unit_basis' => $c['basis'], 'unit_cost' => $c['amount'],
                        'currency' => $c['currency'], 'quantity' => $qty, 'line_total' => $line_amt,
                        'target_currency' => $target_cur, 'target_line_total' => $cfx['target_line_total'],
                        'fx_rate' => $cfx['fx_rate'], 'fx_status' => $cfx['fx_status'],
                        'status' => $cfx['target_line_total'] !== null ? 'priced' : 'fx_unavailable',
                    ];
                } else {
                    $missing[] = ['stage_key' => 'global', 'component_key' => $ckey, 'object_id' => $oid, 'reason' => 'missing_cost_value'];
                }
            }
        }

        $has_mixed_currency = count($currency_subtotals) > 1;
        if ($has_mixed_currency && !$has_fx_failure) {
            $warnings[] = [
                'code' => 'mixed_currency_converted_public_fx', 'severity' => 'info',
                'target_currency' => $target_cur, 'source_currencies' => array_keys($currency_subtotals),
            ];
        }
        // 3. Single-margin-owner: global profit policy + all active dimensions
        $profit = function_exists('mad4b_tour_profit_policy_resolve_v1') ? mad4b_tour_profit_policy_resolve_v1($tour_id) : null;
        $dims = self::resolve_dimensions($tour_id, $ctx);
        $final_cost = $has_fx_failure ? null : round($cost_total, 2);
        $selling = null;
        if (!$has_fx_failure) {
            $after_profit = $cost_total;
            if (is_array($profit) && ($profit['percent'] ?? 0) > 0) {
                $pct = (float)$profit['percent'];
                $after_profit = (($profit['kind'] ?? '') === 'target_margin_percent' && $pct < 100)
                    ? ($cost_total / (1.0 - ($pct / 100.0)))
                    : ($cost_total * (1.0 + ($pct / 100.0)));
            }
            $selling = round($after_profit * (float)$dims['factor'], 2);
        }

        $calc_sell = static function(float $c) use ($profit, $dims): float {
            $ap = $c;
            if (is_array($profit) && ($profit['percent'] ?? 0) > 0) {
                $pct = (float)$profit['percent'];
                $ap = (($profit['kind'] ?? '') === 'target_margin_percent' && $pct < 100) ? ($c / (1.0 - ($pct / 100.0))) : ($c * (1.0 + ($pct / 100.0)));
            }
            return round($ap * (float)$dims['factor'], 2);
        };
        $occ_matrix = [];
        if ($occ_policy['show_available_occupancies'] && $stages_out) {
            foreach ($occ_policy['allowed_occupancies'] as $opt_occ) {
                $sum_t = 0.0; $all_exact = true; $all_fx = true; $sb = [];
                foreach ($stages_out as $so) {
                    $opts = $so['available_occupancies'] ?? [];
                    $pick_o = $opts[$opt_occ] ?? null;
                    $fb_flag = false;
                    if ($pick_o === null) {
                        $all_exact = false;
                        foreach ($occ_policy['fallback_order'] as $fb_k) {
                            if (isset($opts[$fb_k])) { $pick_o = $opts[$fb_k]; $fb_flag = true; break; }
                        }
                    }
                    if ($pick_o === null || $pick_o['target_line_total'] === null) { $all_fx = false; continue; }
                    $sum_t += (float)$pick_o['target_line_total'];
                    $sb[] = ['stage_key'=>$so['stage_key'],'occupancy_used'=>$pick_o['occupancy'],'fallback'=>$fb_flag,'target_line_total'=>$pick_o['target_line_total']];
                }
                $occ_matrix[$opt_occ] = [
                    'occupancy' => $opt_occ, 'available_for_all_stages' => $all_exact,
                    'has_fallback' => !$all_exact, 'currency' => $target_cur,
                    'accommodation_cost_total' => $all_fx ? round($sum_t, 2) : null,
                    'estimated_selling_accommodation' => $all_fx ? $calc_sell($sum_t) : null,
                    'stages' => $sb,
                ];
            }
        }
        return [
            'status' => $has_fx_failure ? 'fx_conversion_required' : 'preview_only',
            'occupancy_policy' => ['preferred_occupancy' => $occ_policy['preferred_occupancy'], 'show_available_occupancies' => $occ_policy['show_available_occupancies'], 'allowed_occupancies' => $occ_policy['allowed_occupancies'], 'fallback_order' => $occ_policy['fallback_order']],
            'occupancy_options' => $occ_matrix,
            'version' => self::VERSION, 'tour_id' => $tour_id, 'currency' => $target_cur,
            'has_mixed_currency' => $has_mixed_currency, 'currency_subtotals' => $currency_subtotals,
            'fx_snapshot' => is_array($fx_snapshot) ? [
                'source' => $fx_snapshot['source'] ?? null, 'base' => $fx_snapshot['base'] ?? null,
                'fetched_at' => $fx_snapshot['fetched_at'] ?? null,
                'sha256' => hash('sha256', wp_json_encode($fx_snapshot)), 'commercially_approved' => false,
            ] : null,
            'checkout_ready' => false, 'order_created' => false, 'single_margin_owner' => true,
            'stages' => $stages_out, 'components' => $components, 'missing_components' => $missing,
            'warnings' => $warnings, 'blockers' => $blockers,
            'cost_total' => $final_cost, 'profit_policy' => $profit, 'dimensions' => $dims,
            'estimated_selling_total' => $selling,
        ];
    }
    public static function audit_registry_alerts(bool $sync_cp = true): array {
        $issues = [];
        $raw_reg = get_option('mad4b_cost_source_registry_v1', []);
        if (class_exists('MAD4B_Cost_Source_Registry_V1', false) && is_array($raw_reg)) {
            foreach ($raw_reg as $k => $raw) {
                if (!is_array($raw)) continue;
                $v = MAD4B_Cost_Source_Registry_V1::validate($raw);
                if (is_wp_error($v)) {
                    $issues[] = [
                        'code' => 'cost_registry_invalid',
                        'severity' => 'critical',
                        'source' => 'MAD4B_Multi_Stage_Rate_Cost_Engine_V1',
                        'key' => (string)$k,
                        'error' => $v->get_error_code(),
                    ];
                }
            }
        }
        if ($sync_cp) {
            $cp = get_option('mad4b_content_readiness_issues_v1', []);
            if (!is_array($cp)) $cp = [];
            $cp = array_values(array_filter($cp, static fn($row) => is_array($row) && ($row['code'] ?? '') !== 'cost_registry_invalid'));
            foreach ($issues as $it) $cp[] = $it;
            update_option('mad4b_content_readiness_issues_v1', $cp, false);
        }
        return ['errors' => count($issues), 'issues' => $issues, 'synced_to_cp' => $sync_cp];
    }
}

MAD4B_Multi_Stage_Rate_Cost_Engine_V1::boot();
