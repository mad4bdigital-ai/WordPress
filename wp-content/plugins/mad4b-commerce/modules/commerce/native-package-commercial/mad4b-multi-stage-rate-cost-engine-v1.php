<?php
/**
 * Plugin Name: MAD4B Multi-Stage Rate Cost Engine V1
 * Description: Dynamic component-based (guide, escort, entrance, transport, accommodation, meals/future extras) multi-stage rate cost preview applying all active dimension policies. Single margin owner, read-only preview.
 */
defined('ABSPATH') || exit;

final class MAD4B_Multi_Stage_Rate_Cost_Engine_V1 {
    public const VERSION = '1.0.0';
    public const REST_NS = 'mad4b-pricing/v1';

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
        return [
            'version' => self::VERSION,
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
        $target_cur = strtoupper((string)($ctx['currency'] ?? 'USD'));
        $mappings = class_exists('MAD4B_Cost_Source_Registry_V1', false) ? MAD4B_Cost_Source_Registry_V1::mappings() : [];
        $components = [];
        $missing = [];
        $stages_out = [];
        $cost_total = 0.0;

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
            $picked = null;
            $map_used = null;
            if ($prid > 0 && $prop_rate_map) {
                $picked = self::read_item_cost($prop_rate_map, $prid);
                $map_used = $prop_rate_map;
            } elseif ($pid > 0 && $prop_map) {
                $picked = self::read_item_cost($prop_map, $pid);
                $map_used = $prop_map;
            }
            $stage_sub = 0.0;
            if ($picked && $picked['amount'] !== null && $picked['amount'] > 0) {
                $qty = self::qty_for_basis($picked['basis'], $st_ctx);
                $line_amt = round($picked['amount'] * $qty, 2);
                $stage_sub += $line_amt;
                $cost_total += $line_amt;
                $components[] = [
                    'stage_key' => $skey, 'component_key' => 'accommodation',
                    'object_id' => $prid ?: $pid, 'unit_basis' => $picked['basis'],
                    'unit_cost' => $picked['amount'], 'currency' => $picked['currency'],
                    'quantity' => $qty, 'line_total' => $line_amt, 'status' => 'priced',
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
                if ($e_amt !== null && $e_amt > 0) {
                    $eqty = self::qty_for_basis($e_basis, $st_ctx);
                    $eline = round($e_amt * $eqty, 2);
                    $stage_sub += $eline;
                    $cost_total += $eline;
                    $components[] = [
                        'stage_key' => $skey, 'component_key' => $e_key,
                        'unit_basis' => $e_basis, 'unit_cost' => $e_amt,
                        'currency' => strtoupper((string)($ex['currency'] ?? $target_cur)),
                        'quantity' => $eqty, 'line_total' => $eline, 'status' => 'priced',
                    ];
                } else {
                    $missing[] = ['stage_key' => $skey, 'component_key' => $e_key, 'reason' => 'missing_extra_cost'];
                }
            }
            $stages_out[] = ['stage_key' => $skey, 'property_id' => $pid, 'nights' => $nights, 'stage_cost_total' => round($stage_sub, 2)];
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
                    $cost_total += $line_amt;
                    $components[] = [
                        'stage_key' => 'global', 'component_key' => $ckey,
                        'source_slug' => $slug, 'object_id' => $oid,
                        'unit_basis' => $c['basis'], 'unit_cost' => $c['amount'],
                        'currency' => $c['currency'], 'quantity' => $qty,
                        'line_total' => $line_amt, 'status' => 'priced',
                    ];
                } else {
                    $missing[] = ['stage_key' => 'global', 'component_key' => $ckey, 'object_id' => $oid, 'reason' => 'missing_cost_value'];
                }
            }
        }

        // 3. Single-margin-owner: global profit policy + all active dimensions
        $profit = function_exists('mad4b_tour_profit_policy_resolve_v1') ? mad4b_tour_profit_policy_resolve_v1($tour_id) : null;
        $after_profit = $cost_total;
        if (is_array($profit) && ($profit['percent'] ?? 0) > 0) {
            $pct = (float)$profit['percent'];
            if (($profit['kind'] ?? '') === 'target_margin_percent' && $pct < 100) {
                $after_profit = $cost_total / (1.0 - ($pct / 100.0));
            } else {
                $after_profit = $cost_total * (1.0 + ($pct / 100.0));
            }
        }
        $dims = self::resolve_dimensions($tour_id, $ctx);
        $selling = round($after_profit * (float)$dims['factor'], 2);

        return [
            'status' => 'preview_only',
            'version' => self::VERSION,
            'tour_id' => $tour_id,
            'currency' => $target_cur,
            'checkout_ready' => false,
            'order_created' => false,
            'single_margin_owner' => true,
            'stages' => $stages_out,
            'components' => $components,
            'missing_components' => $missing,
            'cost_total' => round($cost_total, 2),
            'profit_policy' => $profit,
            'dimensions' => $dims,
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
