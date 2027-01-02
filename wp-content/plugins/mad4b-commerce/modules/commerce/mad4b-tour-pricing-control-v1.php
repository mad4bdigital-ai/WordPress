<?php
/**
 * Unified Tour Cost & Profit Policy Control (WP-CLI, REST API, WP Abilities/MCP, Admin UI).
 */
defined('ABSPATH') || exit;

if (!class_exists('MAD4B_Tour_Pricing_Control_V1', false)):
final class MAD4B_Tour_Pricing_Control_V1 {
    public const NS = 'mad4b-commerce/v1';
    public const ALLOWED_BASIS = ['per_person', 'per_booking', 'per_group'];
    public const ALLOWED_METHODS = ['target_margin_percent', 'markup_percent'];
    public const PRODUCT_COST_META = [
        'tours-and-activities' => ['cost' => 'tour_start_cost', 'currency' => 'tour_cost_currency', 'basis' => 'tour_cost_basis'],
        'properties'           => ['cost' => 'property_start_cost', 'currency' => 'property_cost_currency', 'basis' => 'property_cost_basis'],
        'units'                => ['cost' => 'unit_start_cost', 'currency' => 'unit_cost_currency', 'basis' => 'unit_cost_basis'],
        'transportations'      => ['cost' => 'transport_start_cost', 'currency' => 'transport_cost_currency', 'basis' => 'transport_cost_basis'],
    ];

    public static function boot(): void {
        add_action('rest_api_init', [self::class, 'register_rest_routes']);
        add_action('wp_abilities_api_categories_init', [self::class, 'register_ability_category']);
        add_action('wp_abilities_api_init', [self::class, 'register_abilities'], 45);
        add_action('add_meta_boxes', [self::class, 'register_admin_meta_box']);
        add_action('admin_menu', [self::class, 'register_admin_page']);
        add_action('admin_notices', [self::class, 'render_workspace_bridge_card']);
        if (defined('WP_CLI') && WP_CLI && class_exists('WP_CLI')) {
            WP_CLI::add_command('mad4b tour-pricing', [self::class, 'cli_dispatch']);
        }
    }

    public static function manageable(): bool {
        return current_user_can('commerce_manage_pricing')
            || current_user_can('manage_woocommerce')
            || current_user_can('manage_options');
    }

    private static function invalidate_tour_caches(int $tour_id = 0): void {
        if ($tour_id > 0) {
            clean_post_cache($tour_id);
            wp_cache_delete($tour_id, 'post_meta');
        }
        if (function_exists('wp_cache_flush_group')) {
            @wp_cache_flush_group('mad4b_tour_price'); // mad4b-ci-allow: scoped_group_flush
        }
        do_action('mad4b/tour_pricing/updated', $tour_id);
    }

    public static function set_tour_cost(array $in) {
        $tour_id = (int)($in['tour_id'] ?? 0);
        if ($tour_id <= 0 || get_post_type($tour_id) !== 'tours-and-activities') {
            return new WP_Error('invalid_tour_id', 'Valid tours-and-activities post ID required.', ['status' => 400]);
        }
        if (!isset($in['cost']) || !is_numeric($in['cost']) || (float)$in['cost'] <= 0) {
            return new WP_Error('invalid_cost', 'Cost must be a positive number.', ['status' => 400]);
        }
        $cost = round((float)$in['cost'], 2);
        $currency = strtoupper(trim((string)($in['currency'] ?? 'USD')));
        if (!preg_match('/^[A-Z]{3}$/', $currency)) {
            return new WP_Error('invalid_currency', 'Currency must be a 3-letter ISO code.', ['status' => 400]);
        }
        $basis = trim((string)($in['basis'] ?? 'per_person'));
        if (!in_array($basis, self::ALLOWED_BASIS, true)) {
            return new WP_Error('invalid_basis', 'Basis must be per_person, per_booking, or per_group.', ['status' => 400]);
        }
        $dry_run = !empty($in['dry_run']);
        $before = [
            'tour_start_cost' => get_post_meta($tour_id, 'tour_start_cost', true),
            'tour_cost_currency' => get_post_meta($tour_id, 'tour_cost_currency', true),
            'tour_cost_basis' => get_post_meta($tour_id, 'tour_cost_basis', true),
        ];
        $after = [
            'tour_start_cost' => (string)$cost,
            'tour_cost_currency' => $currency,
            'tour_cost_basis' => $basis,
        ];
        if (!$dry_run) {
            foreach ($after as $k => $v) update_post_meta($tour_id, $k, $v);
            self::invalidate_tour_caches($tour_id);
        }
        $preview = self::preview_tour_price($tour_id);
        return [
            'ok' => true,
            'dry_run' => $dry_run,
            'tour_id' => $tour_id,
            'before' => $before,
            'after' => $after,
            'preview' => is_wp_error($preview) ? null : $preview,
        ];
    }

    public static function get_profit_policy(int $tour_id = 0): array {
        $company = class_exists('MAD4B_Company_Global_Profit_V1', false)
            ? MAD4B_Company_Global_Profit_V1::current()
            : new WP_Error('global_profit_unavailable');
        $company_out = is_wp_error($company)
            ? ['active' => false, 'error' => $company->get_error_code()]
            : ['active' => true, 'method' => $company['kind'], 'percent' => (int)$company['percent'], 'rule_id' => $company['rule_id'] ?? null];
        $out = ['company' => $company_out];
        if ($tour_id > 0) {
            $is_prop = get_post_type($tour_id) === 'properties';
            $mode_key = $is_prop ? 'property_profit_override_mode' : 'tour_profit_override_mode';
            $pct_key  = $is_prop ? 'property_profit_override_percent' : 'tour_profit_override_percent';
            $mode = (string)get_post_meta($tour_id, $mode_key, true);
            $pct = get_post_meta($tour_id, $pct_key, true);
            $norm_mode = in_array($mode, self::ALLOWED_METHODS, true) ? $mode : 'inherit';
            $resolved = $is_prop
                ? ($norm_mode !== 'inherit' && $pct !== ''
                    ? ['source' => 'property_override', 'method' => $norm_mode, 'percent' => (int)$pct]
                    : ($company_out['active'] ? ['source' => 'company_default', 'method' => $company_out['method'], 'percent' => $company_out['percent']] : null))
                : (function_exists('mad4b_tour_profit_policy_resolve_v1') ? mad4b_tour_profit_policy_resolve_v1($tour_id) : null);
            $out[$is_prop ? 'property_id' : 'tour_id'] = $tour_id;
            $out[$is_prop ? 'property_override' : 'tour_override'] = ['mode' => $norm_mode, 'percent' => $pct === '' ? null : (int)$pct];
            $out['effective'] = $resolved;
        }
        return $out;
    }

    public static function set_profit_policy(array $in) {
        $scope = trim((string)($in['scope'] ?? 'company'));
        $dry_run = !empty($in['dry_run']);
        if ($scope === 'tour' || $scope === 'property') {
            $is_prop = ($scope === 'property');
            $target_cpt = $is_prop ? 'properties' : 'tours-and-activities';
            $id_field = $is_prop ? 'property_id' : 'tour_id';
            $mode_key = $is_prop ? 'property_profit_override_mode' : 'tour_profit_override_mode';
            $pct_key = $is_prop ? 'property_profit_override_percent' : 'tour_profit_override_percent';
            $post_id = (int)($in[$id_field] ?? ($in['post_id'] ?? 0));
            if ($post_id <= 0 || get_post_type($post_id) !== $target_cpt) {
                return new WP_Error('invalid_' . $id_field, 'Valid ' . $target_cpt . ' post ID required.', ['status' => 400]);
            }
            $method = trim((string)($in['method'] ?? 'inherit'));
            if ($method === 'inherit') {
                if (!$dry_run) {
                    update_post_meta($post_id, $mode_key, 'inherit');
                    delete_post_meta($post_id, $pct_key);
                    if (!$is_prop) self::invalidate_tour_caches($post_id);
                }
                return ['ok' => true, 'dry_run' => $dry_run, 'scope' => $scope, $id_field => $post_id, 'policy' => self::get_profit_policy($post_id)];
            }
            if (!in_array($method, self::ALLOWED_METHODS, true)) {
                return new WP_Error('invalid_method', 'Method must be inherit, target_margin_percent, or markup_percent.', ['status' => 400]);
            }
            if (!isset($in['percent']) || !is_numeric($in['percent'])) {
                return new WP_Error('invalid_percent', 'Percent (0..80) required.', ['status' => 400]);
            }
            $pct = (int)round((float)$in['percent']);
            if ($pct < 0 || $pct > 80) {
                return new WP_Error('invalid_percent', 'Percent must be between 0 and 80.', ['status' => 400]);
            }
            if (!$dry_run) {
                update_post_meta($post_id, $mode_key, $method);
                update_post_meta($post_id, $pct_key, (string)$pct);
                if (!$is_prop) self::invalidate_tour_caches($post_id);
            }
            return ['ok' => true, 'dry_run' => $dry_run, 'scope' => $scope, $id_field => $post_id, 'policy' => self::get_profit_policy($post_id)];
        }
        if (false) {
            $tour_id = (int)($in['tour_id'] ?? 0);
            if ($tour_id <= 0 || get_post_type($tour_id) !== 'tours-and-activities') {
                return new WP_Error('invalid_tour_id', 'Valid tours-and-activities post ID required.', ['status' => 400]);
            }
            $method = trim((string)($in['method'] ?? 'inherit'));
            if ($method === 'inherit') {
                if (!$dry_run) {
                    update_post_meta($tour_id, 'tour_profit_override_mode', 'inherit');
                    delete_post_meta($tour_id, 'tour_profit_override_percent');
                    self::invalidate_tour_caches($tour_id);
                }
                return ['ok' => true, 'dry_run' => $dry_run, 'scope' => 'tour', 'tour_id' => $tour_id, 'policy' => self::get_profit_policy($tour_id)];
            }
            if (!in_array($method, self::ALLOWED_METHODS, true)) {
                return new WP_Error('invalid_method', 'Method must be inherit, target_margin_percent, or markup_percent.', ['status' => 400]);
            }
            if (!isset($in['percent']) || !is_numeric($in['percent'])) {
                return new WP_Error('invalid_percent', 'Percent (0..80) required.', ['status' => 400]);
            }
            $pct = (int)round((float)$in['percent']);
            if ($pct < 0 || $pct > 80) {
                return new WP_Error('invalid_percent', 'Percent must be between 0 and 80.', ['status' => 400]);
            }
            if (!$dry_run) {
                update_post_meta($tour_id, 'tour_profit_override_mode', $method);
                update_post_meta($tour_id, 'tour_profit_override_percent', (string)$pct);
                self::invalidate_tour_caches($tour_id);
            }
            return ['ok' => true, 'dry_run' => $dry_run, 'scope' => 'tour', 'tour_id' => $tour_id, 'policy' => self::get_profit_policy($tour_id)];
        }
        if ($scope !== 'company') {
            return new WP_Error('invalid_scope', 'Scope must be company or tour.', ['status' => 400]);
        }
        $method = trim((string)($in['method'] ?? ''));
        if (!in_array($method, self::ALLOWED_METHODS, true)) {
            return new WP_Error('invalid_method', 'Method must be target_margin_percent or markup_percent.', ['status' => 400]);
        }
        if (!isset($in['percent']) || !is_numeric($in['percent'])) {
            return new WP_Error('invalid_percent', 'Percent (0..80) required.', ['status' => 400]);
        }
        $pct = (int)round((float)$in['percent']);
        if ($pct < 0 || $pct > 80) {
            return new WP_Error('invalid_percent', 'Percent must be between 0 and 80.', ['status' => 400]);
        }
        if (!class_exists('MAD4B_Company_Policy_Registry_V2', false) || !class_exists('MAD4B_Company_Global_Profit_V1', false)) {
            return new WP_Error('policy_registry_unavailable', 'Company policy registry is unavailable.', ['status' => 500]);
        }
        $cur = MAD4B_Company_Global_Profit_V1::current();
        $rule_id = (!is_wp_error($cur) && !empty($cur['rule_id'])) ? (string)$cur['rule_id'] : 'company_global_profit';
        if ($dry_run) {
            return ['ok' => true, 'dry_run' => true, 'scope' => 'company', 'rule_id' => $rule_id, 'proposed' => ['method' => $method, 'percent' => $pct], 'current' => self::get_profit_policy()];
        }
        $saved = MAD4B_Company_Policy_Registry_V2::save([
            'id' => $rule_id,
            'policy_id' => MAD4B_Company_Global_Profit_V1::POLICY,
            'scope' => 'company',
            'scope_id' => 0,
            'state' => 'active',
            'values' => ['method' => $method, 'percent' => $pct],
        ]);
        if (is_wp_error($saved)) return $saved;
        self::invalidate_tour_caches(0);
        return ['ok' => true, 'dry_run' => false, 'scope' => 'company', 'saved' => $saved, 'policy' => self::get_profit_policy()];
    }

    public static function preview_tour_price(int $tour_id) {
        if ($tour_id <= 0 || get_post_type($tour_id) !== 'tours-and-activities') {
            return new WP_Error('invalid_tour_id', 'Valid tours-and-activities post ID required.', ['status' => 400]);
        }
        $mapped = function_exists('mad4b_tour_cost_mapped_selling_price_v1')
            ? mad4b_tour_cost_mapped_selling_price_v1($tour_id)
            : null;
        $public = function_exists('shared_lab_tour_price_resolve_uncached')
            ? shared_lab_tour_price_resolve_uncached($tour_id)
            : null;
        return [
            'tour_id' => $tour_id,
            'cost_input' => [
                'tour_start_cost' => get_post_meta($tour_id, 'tour_start_cost', true),
                'tour_cost_currency' => get_post_meta($tour_id, 'tour_cost_currency', true),
                'tour_cost_basis' => get_post_meta($tour_id, 'tour_cost_basis', true),
            ],
            'profit_policy' => self::get_profit_policy($tour_id),
            'mapped_selling_price' => $mapped,
            'public_resolved' => $public,
        ];
    }

    public static function clear_profit_override(int $tour_id, bool $dry_run = false) {
        return self::set_profit_policy([
            'scope' => 'tour',
            'tour_id' => $tour_id,
            'method' => 'inherit',
            'dry_run' => $dry_run,
        ]);
    }

    public static function bulk_set_cost(array $in) {
        $raw_ids = $in['tour_ids'] ?? ($in['ids'] ?? []);
        if (is_string($raw_ids)) {
            $raw_ids = array_filter(array_map('trim', explode(',', $raw_ids)), static fn($v) => $v !== '');
        }
        if (!is_array($raw_ids) || empty($raw_ids)) {
            return new WP_Error('invalid_tour_ids', 'Non-empty tour_ids list required.', ['status' => 400]);
        }
        $ids = array_values(array_unique(array_filter(array_map('intval', $raw_ids), static fn($v) => $v > 0)));
        if (empty($ids)) {
            return new WP_Error('invalid_tour_ids', 'Valid positive tour IDs required.', ['status' => 400]);
        }
        if (count($ids) > 100) {
            return new WP_Error('batch_too_large', 'Maximum 100 tour IDs per bulk request.', ['status' => 400]);
        }
        $has_cost = isset($in['cost']) && $in['cost'] !== '' && is_numeric($in['cost']);
        $has_delta = isset($in['percent_delta']) && $in['percent_delta'] !== '' && is_numeric($in['percent_delta']);
        if (!$has_cost && !$has_delta) {
            return new WP_Error('missing_cost_or_delta', 'Provide either cost or percent_delta.', ['status' => 400]);
        }
        $dry_run = !empty($in['dry_run']);
        $currency_in = isset($in['currency']) && trim((string)$in['currency']) !== '' ? strtoupper(trim((string)$in['currency'])) : '';
        $basis_in = isset($in['basis']) && trim((string)$in['basis']) !== '' ? trim((string)$in['basis']) : '';
        $updated = 0; $skipped = 0; $errors = 0; $items = [];
        foreach ($ids as $tid) {
            if (get_post_type($tid) !== 'tours-and-activities') {
                $errors++;
                $items[] = ['tour_id' => $tid, 'ok' => false, 'error' => 'invalid_tour_id'];
                continue;
            }
            $cur_cost = get_post_meta($tid, 'tour_start_cost', true);
            $cur_curr = (string)get_post_meta($tid, 'tour_cost_currency', true);
            $cur_basis = (string)get_post_meta($tid, 'tour_cost_basis', true);
            if ($has_cost) {
                $new_cost = round((float)$in['cost'], 2);
            } else {
                if (!is_numeric($cur_cost) || (float)$cur_cost <= 0) {
                    $skipped++;
                    $items[] = ['tour_id' => $tid, 'ok' => false, 'skipped' => true, 'reason' => 'missing_existing_cost'];
                    continue;
                }
                $new_cost = round((float)$cur_cost * (1.0 + ((float)$in['percent_delta'] / 100.0)), 2);
            }
            $res = self::set_tour_cost([
                'tour_id' => $tid,
                'cost' => $new_cost,
                'currency' => $currency_in !== '' ? $currency_in : ($cur_curr !== '' ? $cur_curr : 'USD'),
                'basis' => $basis_in !== '' ? $basis_in : ($cur_basis !== '' ? $cur_basis : 'per_person'),
                'dry_run' => $dry_run,
            ]);
            if (is_wp_error($res)) {
                $errors++;
                $items[] = ['tour_id' => $tid, 'ok' => false, 'error' => $res->get_error_code(), 'message' => $res->get_error_message()];
            } else {
                $updated++;
                $items[] = [
                    'tour_id' => $tid,
                    'ok' => true,
                    'before_cost' => $res['before']['tour_start_cost'] ?? '',
                    'after_cost' => $res['after']['tour_start_cost'] ?? '',
                    'currency' => $res['after']['tour_cost_currency'] ?? 'USD',
                    'selling_price' => $res['preview']['mapped_selling_price']['selling_price'] ?? null,
                ];
            }
        }
        return [
            'ok' => $errors === 0,
            'dry_run' => $dry_run,
            'summary' => ['processed' => count($ids), 'updated' => $updated, 'skipped' => $skipped, 'errors' => $errors],
            'items' => $items,
        ];
    }

    public static function set_product_cost(array $in) {
        $post_id = (int)($in['post_id'] ?? ($in['tour_id'] ?? 0));
        $pt = $post_id > 0 ? (string)get_post_type($post_id) : '';
        if ($post_id <= 0 || !isset(self::PRODUCT_COST_META[$pt])) {
            return new WP_Error('invalid_product_id', 'Valid post ID of tours-and-activities, properties, units, or transportations required.', ['status' => 400]);
        }
        if ($pt === 'tours-and-activities') {
            $in['tour_id'] = $post_id;
            return self::set_tour_cost($in);
        }
        if (!isset($in['cost']) || !is_numeric($in['cost']) || (float)$in['cost'] <= 0) {
            return new WP_Error('invalid_cost', 'Cost must be a positive number.', ['status' => 400]);
        }
        $cost = round((float)$in['cost'], 2);
        $currency = strtoupper(trim((string)($in['currency'] ?? 'USD')));
        if (!preg_match('/^[A-Z]{3}$/', $currency)) {
            return new WP_Error('invalid_currency', 'Currency must be a 3-letter ISO code.', ['status' => 400]);
        }
        $basis = trim((string)($in['basis'] ?? 'per_unit'));
        $dry_run = !empty($in['dry_run']);
        $keys = self::PRODUCT_COST_META[$pt];
        $before = [
            $keys['cost'] => get_post_meta($post_id, $keys['cost'], true),
            $keys['currency'] => get_post_meta($post_id, $keys['currency'], true),
            $keys['basis'] => get_post_meta($post_id, $keys['basis'], true),
        ];
        $after = [
            $keys['cost'] => (string)$cost,
            $keys['currency'] => $currency,
            $keys['basis'] => $basis,
        ];
        if (!$dry_run) {
            foreach ($after as $k => $v) update_post_meta($post_id, $k, $v);
            self::invalidate_tour_caches($post_id);
        }
        return [
            'ok' => true,
            'dry_run' => $dry_run,
            'post_id' => $post_id,
            'post_type' => $pt,
            'before' => $before,
            'after' => $after,
            'company_policy' => self::get_profit_policy()['company'] ?? null,
        ];
    }

    public static function bulk_set_product_cost(array $in) {
        $raw_ids = $in['post_ids'] ?? ($in['ids'] ?? ($in['tour_ids'] ?? []));
        if (is_string($raw_ids)) {
            $raw_ids = array_filter(array_map('trim', explode(',', $raw_ids)), static fn($v) => $v !== '');
        }
        if (!is_array($raw_ids) || empty($raw_ids)) {
            return new WP_Error('invalid_product_ids', 'Non-empty ids list required.', ['status' => 400]);
        }
        $ids = array_values(array_unique(array_filter(array_map('intval', $raw_ids), static fn($v) => $v > 0)));
        if (empty($ids) || count($ids) > 100) {
            return new WP_Error('invalid_product_ids', 'Provide between 1 and 100 valid positive IDs.', ['status' => 400]);
        }
        $has_cost = isset($in['cost']) && $in['cost'] !== '' && is_numeric($in['cost']);
        $has_delta = isset($in['percent_delta']) && $in['percent_delta'] !== '' && is_numeric($in['percent_delta']);
        if (!$has_cost && !$has_delta) {
            return new WP_Error('missing_cost_or_delta', 'Provide either cost or percent_delta.', ['status' => 400]);
        }
        $dry_run = !empty($in['dry_run']);
        $currency_in = isset($in['currency']) && trim((string)$in['currency']) !== '' ? strtoupper(trim((string)$in['currency'])) : '';
        $basis_in = isset($in['basis']) && trim((string)$in['basis']) !== '' ? trim((string)$in['basis']) : '';
        $updated = 0; $skipped = 0; $errors = 0; $items = [];
        foreach ($ids as $pid) {
            $pt = (string)get_post_type($pid);
            if (!isset(self::PRODUCT_COST_META[$pt])) {
                $errors++;
                $items[] = ['post_id' => $pid, 'ok' => false, 'error' => 'invalid_product_id'];
                continue;
            }
            $keys = self::PRODUCT_COST_META[$pt];
            $cur_cost = get_post_meta($pid, $keys['cost'], true);
            $cur_curr = (string)get_post_meta($pid, $keys['currency'], true);
            $cur_basis = (string)get_post_meta($pid, $keys['basis'], true);
            if ($has_cost) {
                $new_cost = round((float)$in['cost'], 2);
            } else {
                if (!is_numeric($cur_cost) || (float)$cur_cost <= 0) {
                    $skipped++;
                    $items[] = ['post_id' => $pid, 'post_type' => $pt, 'ok' => false, 'skipped' => true, 'reason' => 'missing_existing_cost'];
                    continue;
                }
                $new_cost = round((float)$cur_cost * (1.0 + ((float)$in['percent_delta'] / 100.0)), 2);
            }
            $res = self::set_product_cost([
                'post_id' => $pid,
                'cost' => $new_cost,
                'currency' => $currency_in !== '' ? $currency_in : ($cur_curr !== '' ? $cur_curr : 'USD'),
                'basis' => $basis_in !== '' ? $basis_in : ($cur_basis !== '' ? $cur_basis : ($pt === 'tours-and-activities' ? 'per_person' : 'per_unit')),
                'dry_run' => $dry_run,
            ]);
            if (is_wp_error($res)) {
                $errors++;
                $items[] = ['post_id' => $pid, 'post_type' => $pt, 'ok' => false, 'error' => $res->get_error_code()];
            } else {
                $updated++;
                $items[] = [
                    'post_id' => $pid,
                    'post_type' => $pt,
                    'ok' => true,
                    'before_cost' => $res['before'][$keys['cost']] ?? '',
                    'after_cost' => $res['after'][$keys['cost']] ?? '',
                    'currency' => $res['after'][$keys['currency']] ?? 'USD',
                ];
            }
        }
        return [
            'ok' => $errors === 0,
            'dry_run' => $dry_run,
            'summary' => ['processed' => count($ids), 'updated' => $updated, 'skipped' => $skipped, 'errors' => $errors],
            'items' => $items,
        ];
    }

    public static function audit_pricing_gaps(array $in = []): array {
        $allowed_cpts = ['tours-and-activities', 'properties', 'units', 'transportations'];
        $raw_types = $in['post_types'] ?? $allowed_cpts;
        if (is_string($raw_types)) {
            $raw_types = array_filter(array_map('trim', explode(',', $raw_types)));
        }
        $types = array_values(array_intersect($allowed_cpts, is_array($raw_types) ? $raw_types : $allowed_cpts));
        if (empty($types)) $types = $allowed_cpts;
        $only_missing = !empty($in['only_missing']);
        $only_overrides = !empty($in['only_overrides']);
        $limit = max(1, min(200, (int)($in['limit'] ?? 50)));

        $price_keys_by_cpt = [
            'tours-and-activities' => ['tour_start_cost', 'start_price', '_start_price', 'starting_price', 'base_price'],
            'properties' => ['property_start_cost', 'start_price', '_start_price', 'property_start_price', 'nightly_rate', 'base_price', 'price'],
            'units' => ['unit_start_cost', 'unit_base_price', 'start_price', '_start_price', 'nightly_rate', 'base_price', 'price'],
            'transportations' => ['transport_start_cost', 'transport_start_price', 'start_price', '_start_price', 'base_price', 'price'],
        ];

        $by_cpt = [];
        $items = [];
        foreach ($types as $cpt) {
            if (!post_type_exists($cpt)) continue;
            $ids = get_posts([
                'post_type' => $cpt,
                'post_status' => 'publish',
                'posts_per_page' => -1,
                'fields' => 'ids',
                'no_found_rows' => true,
                'suppress_filters' => false,
            ]);
            $total = count($ids);
            $priced = 0; $missing = 0; $overrides = 0;
            $keys = $price_keys_by_cpt[$cpt] ?? ['start_price', 'base_price', 'price'];
            foreach ($ids as $pid) {
                $pid = (int)$pid;
                $found_val = null;
                $found_key = null;
                foreach ($keys as $k) {
                    $v = get_post_meta($pid, $k, true);
                    if (is_numeric($v) && (float)$v > 0) {
                        $found_val = (float)$v;
                        $found_key = $k;
                        break;
                    }
                }
                $ov_mode = $cpt === 'tours-and-activities' ? (string)get_post_meta($pid, 'tour_profit_override_mode', true) : ($cpt === 'properties' ? (string)get_post_meta($pid, 'property_profit_override_mode', true) : '');
                $has_ov = ($ov_mode !== '' && $ov_mode !== 'inherit');
                if ($found_val !== null) $priced++; else $missing++;
                if ($has_ov) $overrides++;

                $match = true;
                if ($only_missing && $found_val !== null) $match = false;
                if ($only_overrides && !$has_ov) $match = false;
                if ($match && count($items) < $limit) {
                    $items[] = [
                        'id' => $pid,
                        'post_type' => $cpt,
                        'title' => get_the_title($pid),
                        'price_key' => $found_key,
                        'price_value' => $found_val,
                        'missing_price' => $found_val === null,
                        'override_mode' => $has_ov ? $ov_mode : 'inherit',
                        'override_percent' => $has_ov ? (int)get_post_meta($pid, 'tour_profit_override_percent', true) : null,
                    ];
                }
            }
            $by_cpt[$cpt] = [
                'total' => $total,
                'priced' => $priced,
                'missing_price' => $missing,
                'custom_overrides' => $overrides,
            ];
        }
        return [
            'ok' => true,
            'company_policy' => self::get_profit_policy()['company'] ?? null,
            'summary_by_cpt' => $by_cpt,
            'returned_items' => count($items),
            'items' => $items,
        ];
    }

    public static function register_rest_routes(): void {
        register_rest_route(self::NS, '/tours/(?P<id>\d+)/cost', [
            'methods' => WP_REST_Server::CREATABLE,
            'permission_callback' => [self::class, 'manageable'],
            'callback' => static function(WP_REST_Request $req) {
                $body = $req->get_json_params();
                if (!is_array($body)) $body = $req->get_params();
                $body['tour_id'] = (int)$req['id'];
                $res = self::set_tour_cost($body);
                return is_wp_error($res) ? $res : rest_ensure_response($res);
            },
        ]);
        register_rest_route(self::NS, '/tours/(?P<id>\d+)/pricing-preview', [
            'methods' => WP_REST_Server::READABLE,
            'permission_callback' => [self::class, 'manageable'],
            'callback' => static function(WP_REST_Request $req) {
                $res = self::preview_tour_price((int)$req['id']);
                return is_wp_error($res) ? $res : rest_ensure_response($res);
            },
        ]);
        register_rest_route(self::NS, '/profit-policy', [
            [
                'methods' => WP_REST_Server::READABLE,
                'permission_callback' => [self::class, 'manageable'],
                'callback' => static function(WP_REST_Request $req) {
                    return rest_ensure_response(self::get_profit_policy((int)$req->get_param('tour_id')));
                },
            ],
            [
                'methods' => WP_REST_Server::CREATABLE,
                'permission_callback' => [self::class, 'manageable'],
                'callback' => static function(WP_REST_Request $req) {
                    $body = $req->get_json_params();
                    if (!is_array($body)) $body = $req->get_params();
                    $res = self::set_profit_policy($body);
                    return is_wp_error($res) ? $res : rest_ensure_response($res);
                },
            ],
        ]);
        register_rest_route(self::NS, '/tours/(?P<id>\d+)/profit-override', [
            'methods' => WP_REST_Server::DELETABLE,
            'permission_callback' => [self::class, 'manageable'],
            'callback' => static function(WP_REST_Request $req) {
                $dry = !empty($req->get_param('dry_run'));
                $res = self::clear_profit_override((int)$req['id'], $dry);
                return is_wp_error($res) ? $res : rest_ensure_response($res);
            },
        ]);
        register_rest_route(self::NS, '/tours/bulk-cost', [
            'methods' => WP_REST_Server::CREATABLE,
            'permission_callback' => [self::class, 'manageable'],
            'callback' => static function(WP_REST_Request $req) {
                $body = $req->get_json_params();
                if (!is_array($body)) $body = $req->get_params();
                $res = self::bulk_set_cost($body);
                return is_wp_error($res) ? $res : rest_ensure_response($res);
            },
        ]);
        register_rest_route(self::NS, '/products/(?P<id>\d+)/cost', [
            'methods' => WP_REST_Server::CREATABLE,
            'permission_callback' => [self::class, 'manageable'],
            'callback' => static function(WP_REST_Request $req) {
                $body = $req->get_json_params();
                if (!is_array($body)) $body = $req->get_params();
                $body['post_id'] = (int)$req['id'];
                $res = self::set_product_cost($body);
                return is_wp_error($res) ? $res : rest_ensure_response($res);
            },
        ]);
        register_rest_route(self::NS, '/products/bulk-cost', [
            'methods' => WP_REST_Server::CREATABLE,
            'permission_callback' => [self::class, 'manageable'],
            'callback' => static function(WP_REST_Request $req) {
                $body = $req->get_json_params();
                if (!is_array($body)) $body = $req->get_params();
                $res = self::bulk_set_product_cost($body);
                return is_wp_error($res) ? $res : rest_ensure_response($res);
            },
        ]);
        register_rest_route(self::NS, '/pricing-audit', [
            'methods' => WP_REST_Server::READABLE,
            'permission_callback' => [self::class, 'manageable'],
            'callback' => static function(WP_REST_Request $req) {
                return rest_ensure_response(self::audit_pricing_gaps([
                    'post_types' => $req->get_param('post_types') ?? '',
                    'only_missing' => !empty($req->get_param('only_missing')),
                    'only_overrides' => !empty($req->get_param('only_overrides')),
                    'limit' => (int)($req->get_param('limit') ?? 50),
                ]));
            },
        ]);
    }

    public static function register_ability_category(): void {
        if (function_exists('wp_register_ability_category')) {
            if (!function_exists('wp_has_ability_category') || !wp_has_ability_category('mad4b-pricing')) {
                wp_register_ability_category('mad4b-pricing', [
                    'label' => 'MAD4B Pricing Control',
                    'description' => 'Tour cost input and company/tour profit policy controls.',
                ]);
            }
        }
    }

    public static function register_abilities(): void {
        if (!function_exists('wp_register_ability')) return;
        self::register_ability_category();
        $defs = [
            'mad4b/set-tour-cost' => ['Set Tour Start Cost', 'Set private tour start cost, currency, and basis with optional dry_run preview.', false, static fn($in = []) => self::set_tour_cost(is_array($in) ? $in : [])],
            'mad4b/preview-tour-price' => ['Preview Tour Dynamic Selling Price', 'Preview computed selling price, active profit policy, and dynamic dimensions for a tour.', true, static fn($in = []) => self::preview_tour_price((int)((is_array($in) ? $in['tour_id'] ?? 0 : 0)))],
            'mad4b/get-profit-policy' => ['Get Company or Tour Profit Policy', 'Read active company global profit policy and optional per-tour override.', true, static fn($in = []) => self::get_profit_policy((int)((is_array($in) ? $in['tour_id'] ?? 0 : 0)))],
            'mad4b/set-profit-policy' => ['Set Company or Tour Profit Policy', 'Update company global profit policy or per-tour profit override with optional dry_run.', false, static fn($in = []) => self::set_profit_policy(is_array($in) ? $in : [])],
            'mad4b/clear-tour-profit-override' => ['Clear Tour Profit Override', 'Reset a tour profit override back to the company global profit policy with optional dry_run.', false, static fn($in = []) => self::clear_profit_override((int)(is_array($in) ? ($in['tour_id'] ?? 0) : 0), !empty(is_array($in) ? ($in['dry_run'] ?? false) : false))],
            'mad4b/bulk-set-tour-cost' => ['Bulk Set Tour Start Cost', 'Batch update tour_start_cost by fixed value or percent_delta with dry_run preview.', false, static fn($in = []) => self::bulk_set_cost(is_array($in) ? $in : [])],
            'mad4b/audit-pricing-gaps' => ['Audit Product Pricing Gaps & Overrides', 'Audit missing cost/start prices and custom profit overrides across tours, properties, units, and transportations.', true, static fn($in = []) => self::audit_pricing_gaps(is_array($in) ? $in : [])],
            'mad4b/set-product-cost' => ['Set Product Start Cost (Multi-CPT)', 'Set start cost and currency for tours-and-activities, properties, units, or transportations with optional dry_run.', false, static fn($in = []) => self::set_product_cost(is_array($in) ? $in : [])],
            'mad4b/bulk-set-product-cost' => ['Bulk Set Product Start Cost (Multi-CPT)', 'Batch update start cost across tours, properties, units, and transportations by fixed value or percent_delta with dry_run.', false, static fn($in = []) => self::bulk_set_product_cost(is_array($in) ? $in : [])],
        ];
        foreach ($defs as $name => [$label, $desc, $ro, $cb]) {
            if (function_exists('wp_has_ability') && wp_has_ability($name)) continue;
            wp_register_ability($name, [
                'label' => $label,
                'description' => $desc,
                'category' => 'mad4b-pricing',
                'input_schema' => ['type' => 'object', 'additionalProperties' => true],
                'output_schema' => ['type' => 'object', 'additionalProperties' => true],
                'execute_callback' => $cb,
                'permission_callback' => [self::class, 'manageable'],
                'meta' => [
                    'show_in_rest' => true,
                    'mcp' => ['public' => false, 'type' => 'tool', 'surface' => $ro ? 'read' : 'write'],
                    'annotations' => ['readonly' => $ro, 'destructive' => false, 'idempotent' => $ro],
                ],
            ]);
        }
    }

    public static function register_admin_meta_box(): void {
        if (!self::manageable()) return;
        add_meta_box(
            'mad4b_tour_selling_price_preview',
            'Dynamic Selling Price Preview',
            [self::class, 'render_admin_meta_box'],
            'tours-and-activities',
            'side',
            'high'
        );
    }

    public static function render_admin_meta_box(WP_Post $post): void {
        $data = self::preview_tour_price((int)$post->ID);
        if (is_wp_error($data)) {
            echo '<p>Preview unavailable.</p>';
            return;
        }
        $cost = $data['cost_input']['tour_start_cost'] ?? '';
        $curr = $data['cost_input']['tour_cost_currency'] ?: 'USD';
        $eff = $data['profit_policy']['effective'] ?? null;
        $mapped = $data['mapped_selling_price'] ?? null;
        $pub = $data['public_resolved'] ?? null;
        echo '<div style="font-size:12px;line-height:1.5">';
        echo '<p><strong>Cost Input:</strong> ' . ($cost !== '' ? esc_html($cost . ' ' . $curr) : '<em>Not set</em>') . '</p>';
        if (is_array($eff)) {
            $scope_lbl = ($eff['scope'] ?? 'company') === 'tour' ? 'Tour Override' : 'Company Global';
            echo '<p><strong>Active Profit Policy:</strong> ' . esc_html($scope_lbl . ' · ' . ($eff['kind'] ?? '') . ' ' . ($eff['percent'] ?? 0) . '%') . '</p>';
        } else {
            echo '<p style="color:#b32d2e"><strong>Active Profit Policy:</strong> None (Fail-Closed)</p>';
        }
        if (is_array($mapped) && isset($mapped['selling_price'])) {
            echo '<p style="padding:6px 8px;background:#f0f6fc;border-left:3px solid #2271b1"><strong>Dynamic Selling Price:</strong> ' . esc_html(number_format((float)round((float)$mapped['selling_price'], 0), 0) . ' ' . ($mapped['currency'] ?? $curr)) . '</p>';
        } elseif (is_array($pub) && !empty($pub['price'])) {
            echo '<p><strong>Public Resolved Price:</strong> ' . esc_html($pub['price'] . ' ' . ($pub['currency'] ?? '') . ' (' . ($pub['source'] ?? '') . ')') . '</p>';
        } else {
            echo '<p><em>Price on request (no active selling price).</em></p>';
        }
        echo '<p style="color:#646970;margin-top:8px">Save/Update the tour after changing Cost or Profit Override fields to refresh.</p>';
        echo '</div>';
    }

    private static function render_sheet_sync_bindings_html(): string {
        global $wpdb;
        $groups = [
            'tours-and-activities' => [
                'label' => 'Tours & Activities',
                'sheet_meta' => 'tour_cost_source_sheet_id',
                'gid_meta' => 'tour_cost_source_gid',
                'tab_meta' => 'tour_cost_source_tab_name',
                'fields' => 'Col C → tour_start_cost · Col D → tour_cost_currency · Col E → tour_cost_basis',
                'cron_opt' => 'mad4b_tour_cost_sheet_sync_cron_enabled',
                'interval_opt' => 'mad4b_tour_cost_sheet_sync_cron_interval',
                'webhook_opt' => 'mad4b_tour_cost_sheet_sync_webhook_enabled',
                'page_url' => admin_url('edit.php?post_type=tours-and-activities&page=mad4b-tour-cost-sync'),
                'sync_action' => 'mad4b_tour_cost_sync_now',
                'sync_nonce' => 'mad4b_tour_cost_sync_now',
            ],
            'properties' => [
                'label' => 'Properties',
                'sheet_meta' => 'property_cost_source_sheet_id',
                'gid_meta' => 'property_cost_source_gid',
                'tab_meta' => 'property_cost_source_tab_name',
                'fields' => 'Season blocks → property_start_cost, single/double/triple, property_seasonal_costs',
                'cron_opt' => 'mad4b_property_cost_sheet_sync_cron_enabled',
                'interval_opt' => 'mad4b_property_cost_sheet_sync_cron_interval',
                'webhook_opt' => 'mad4b_property_cost_sheet_sync_webhook_enabled',
                'page_url' => admin_url('edit.php?post_type=properties&page=mad4b-property-cost-sync'),
                'sync_action' => 'mad4b_property_cost_sync_now',
                'sync_nonce' => 'mad4b_property_cost_sync_now',
            ],
        ];
        $saved_registry = get_option('mad4b_sheet_sync_config_v1', []);
        if (is_array($saved_registry)) {
            foreach ($saved_registry as $rcpt => $rcfg) {
                $rcpt = sanitize_key((string)$rcpt);
                if (isset($groups[$rcpt]) || !is_array($rcfg) || !post_type_exists($rcpt)) continue;
                $pm = (string)($rcfg['price_meta'] ?? ($rcpt . '_start_cost'));
                $pc = (string)($rcfg['price_col'] ?? 'C');
                $cc = (string)($rcfg['currency_col'] ?? 'D');
                $bc = (string)($rcfg['basis_col'] ?? 'E');
                $groups[$rcpt] = [
                    'label' => $rcpt,
                    'sheet_meta' => (string)($rcfg['sheet_meta'] ?? ($rcpt . '_cost_source_sheet_id')),
                    'gid_meta' => (string)($rcfg['gid_meta'] ?? ($rcpt . '_cost_source_gid')),
                    'tab_meta' => (string)($rcfg['tab_meta'] ?? ($rcpt . '_cost_source_tab_name')),
                    'fields' => 'Col ' . $pc . ' → ' . $pm . ' · Col ' . $cc . ' → currency · Col ' . $bc . ' → basis',
                    'cron_opt' => 'mad4b_' . $rcpt . '_cost_sync_cron_enabled',
                    'interval_opt' => 'mad4b_' . $rcpt . '_cost_sync_cron_interval',
                    'webhook_opt' => 'mad4b_' . $rcpt . '_cost_sync_webhook_enabled',
                    'page_url' => '',
                    'sync_action' => '',
                    'sync_nonce' => '',
                    'dynamic' => true,
                ];
            }
        }
        $out = '<h2>Google Sheets Cost Sync Bindings (Sheet ID · Tab / GID · Field Map)</h2>';
        $out .= '<table class="widefat striped" style="max-width:1100px;margin-bottom:20px"><thead><tr>';
        $out .= '<th>Post Type</th><th>Sheet ID</th><th>Tabs (gid · rows)</th><th>Field Mapping</th><th>Automation</th><th>Actions</th>';
        $out .= '</tr></thead><tbody>';
        foreach ($groups as $cpt => $cfg) {
            $sheets = $wpdb->get_results($wpdb->prepare(
                "SELECT pm.meta_value AS val, COUNT(*) AS c FROM {$wpdb->postmeta} pm JOIN {$wpdb->posts} p ON p.ID=pm.post_id WHERE p.post_type=%s AND p.post_status='publish' AND pm.meta_key=%s AND pm.meta_value<>'' GROUP BY pm.meta_value ORDER BY c DESC LIMIT 5",
                $cpt, $cfg['sheet_meta']
            ), ARRAY_A);
            $tabs = $wpdb->get_results($wpdb->prepare(
                "SELECT t.meta_value AS tab, g.meta_value AS gid, COUNT(*) AS c FROM {$wpdb->postmeta} t JOIN {$wpdb->posts} p ON p.ID=t.post_id LEFT JOIN {$wpdb->postmeta} g ON g.post_id=t.post_id AND g.meta_key=%s WHERE p.post_type=%s AND p.post_status='publish' AND t.meta_key=%s AND t.meta_value<>'' GROUP BY t.meta_value, g.meta_value ORDER BY c DESC LIMIT 10",
                $cfg['gid_meta'], $cpt, $cfg['tab_meta']
            ), ARRAY_A);
            $sheet_html = '<em>Not bound</em>';
            if (!empty($sheets)) {
                $parts = [];
                foreach ($sheets as $s) {
                    $id = (string)$s['val'];
                    $url = 'https://docs.google.com/spreadsheets/d/' . rawurlencode($id) . '/edit';
                    $parts[] = '<a href="' . esc_url($url) . '" target="_blank" rel="noopener"><code>' . esc_html(substr($id, 0, 14) . '…') . '</code></a> (' . (int)$s['c'] . ')';
                }
                $sheet_html = implode('<br>', $parts);
            }
            $tab_html = '<em>—</em>';
            if (!empty($tabs)) {
                $tparts = [];
                foreach ($tabs as $t) {
                    $gid_str = $t['gid'] !== null && $t['gid'] !== '' ? 'gid ' . (string)$t['gid'] : 'no gid';
                    $tparts[] = esc_html((string)$t['tab']) . ' <small>(' . esc_html($gid_str) . ' · ' . (int)$t['c'] . ')</small>';
                }
                $tab_html = implode('<br>', $tparts);
            }
            $cron_on = (bool)get_option($cfg['cron_opt'], false);
            $interval = (string)get_option($cfg['interval_opt'], 'hourly');
            $wh_on = (bool)get_option($cfg['webhook_opt'], false);
            $auto_html = 'Cron: <strong>' . ($cron_on ? 'ON (' . esc_html($interval) . ')' : 'OFF') . '</strong><br>Webhook: <strong>' . ($wh_on ? 'ON' : 'OFF') . '</strong>';
            if (!empty($cfg['dynamic'])) {
                $actions = '<form method="post" style="display:inline-block">';
                $actions .= wp_nonce_field('mad4b_sheet_sync_rm', 'mad4b_sheet_sync_rm_nonce', true, false);
                $actions .= '<input type="hidden" name="rm_cpt" value="' . esc_attr($cpt) . '" />';
                $actions .= '<button type="submit" class="button button-small">Remove</button></form>';
            } else {
                $actions = '<a class="button button-small" href="' . esc_url($cfg['page_url']) . '">Configure / Bindings</a> ';
                $actions .= '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" style="display:inline-block;margin-top:4px">';
                $actions .= '<input type="hidden" name="action" value="' . esc_attr($cfg['sync_action']) . '" />';
                $actions .= wp_nonce_field($cfg['sync_nonce'], '_wpnonce', true, false);
                $actions .= '<button type="submit" class="button button-small button-primary">Sync Now</button></form>';
            }
            $saved_all = get_option('mad4b_sheet_sync_config_v1', []);
            $sc = (is_array($saved_all) && isset($saved_all[$cpt]) && is_array($saved_all[$cpt])) ? $saved_all[$cpt] : [];
            $cur_sid = (string)($sc['sheet_id'] ?? ($sheets[0]['val'] ?? ''));
            $cur_tab = (string)($sc['tab_name'] ?? ($tabs[0]['tab'] ?? ''));
            $cur_gid = (string)($sc['gid'] ?? ($tabs[0]['gid'] ?? ''));
            $cur_pc  = (string)($sc['price_col'] ?? 'C');
            $cur_cc  = (string)($sc['currency_col'] ?? 'D');
            $cur_bc  = (string)($sc['basis_col'] ?? 'E');
            $edit_form = '<details style="margin-top:6px;"><summary style="cursor:pointer;color:#2271b1;font-weight:600;">&#9998; Edit Config (Sheet / Tab / GID / Fields)</summary>';
            $edit_form .= '<form method="post" style="background:#f6f7f7;border:1px solid #c3c4c7;padding:10px 12px;margin-top:6px;display:flex;flex-wrap:wrap;gap:10px;align-items:flex-end;">';
            $edit_form .= wp_nonce_field('mad4b_sheet_sync_cfg_save', 'mad4b_sheet_sync_cfg_nonce', true, false);
            $edit_form .= '<input type="hidden" name="cfg_cpt" value="' . esc_attr($cpt) . '" />';
            $edit_form .= '<label style="font-size:12px;"><strong>Sheet ID</strong><br><input type="text" name="cfg_sheet_id" value="' . esc_attr($cur_sid) . '" style="width:270px;font-family:monospace;" required /></label>';
            $edit_form .= '<label style="font-size:12px;"><strong>Tab Name</strong><br><input type="text" name="cfg_tab_name" value="' . esc_attr($cur_tab) . '" style="width:150px;" placeholder="e.g. Tours_Master_Costs" /></label>';
            $edit_form .= '<label style="font-size:12px;"><strong>Grid ID (gid)</strong><br><input type="text" name="cfg_gid" value="' . esc_attr($cur_gid) . '" style="width:110px;font-family:monospace;" placeholder="e.g. 1444558934" /></label>';
            if ($cpt === 'tours-and-activities') {
                $edit_form .= '<label style="font-size:12px;"><strong>Price Col</strong><br><input type="text" name="cfg_price_col" maxlength="3" value="' . esc_attr($cur_pc) . '" style="width:60px;" /></label>';
                $edit_form .= '<label style="font-size:12px;"><strong>Currency Col</strong><br><input type="text" name="cfg_currency_col" maxlength="3" value="' . esc_attr($cur_cc) . '" style="width:70px;" /></label>';
                $edit_form .= '<label style="font-size:12px;"><strong>Basis Col</strong><br><input type="text" name="cfg_basis_col" maxlength="3" value="' . esc_attr($cur_bc) . '" style="width:60px;" /></label>';
            }
            $edit_form .= '<div style="width:100%;font-size:12px;display:flex;gap:14px;align-items:center;margin-top:4px;">';
            $edit_form .= '<label><input type="checkbox" name="cfg_apply_posts" value="1" /> Apply these values to all currently bound <code>' . esc_html($cpt) . '</code> posts</label>';
            $edit_form .= '<button type="submit" class="button button-primary button-small">Save Binding Config</button></div>';
            $edit_form .= '</form></details>';
            $out .= '<tr><td><code>' . esc_html($cpt) . '</code></td><td>' . $sheet_html . '</td><td>' . $tab_html . '</td><td><small>' . esc_html($cfg['fields']) . '</small></td><td><small>' . $auto_html . '</small></td><td>' . $actions . '</td></tr>';
            $out .= '<tr><td colspan="6" style="padding:4px 10px 10px;">' . $edit_form . '</td></tr>';
        }
        $out .= '</tbody></table>';
        $all_cpts = get_post_types(['public' => true], 'objects');
        $add_opts = '';
        foreach ($all_cpts as $pt_slug => $pt_obj) {
            if (in_array($pt_slug, ['attachment', 'page', 'post'], true) || isset($groups[$pt_slug])) continue;
            $add_opts .= '<option value="' . esc_attr($pt_slug) . '">' . esc_html($pt_obj->labels->name . ' (' . $pt_slug . ')') . '</option>';
        }
        $out .= '<details style="max-width:1100px;margin:-10px 0 22px;"><summary style="cursor:pointer;color:#2271b1;font-weight:600;">&#43; Add / Enable New Post Type Binding</summary>';
        if ($add_opts === '') {
            $out .= '<p class="description" style="margin:8px 0;">All public custom post types are already registered above.</p>';
        } else {
            $out .= '<form method="post" style="background:#fff;border:1px solid #c3c4c7;padding:12px 14px;margin-top:6px;display:flex;flex-wrap:wrap;gap:10px;align-items:flex-end;">';
            $out .= wp_nonce_field('mad4b_sheet_sync_cfg_save', 'mad4b_sheet_sync_cfg_nonce', true, false);
            $out .= '<label style="font-size:12px;"><strong>Post Type</strong><br><select name="cfg_cpt">' . $add_opts . '</select></label>';
            $out .= '<label style="font-size:12px;"><strong>Sheet ID</strong><br><input type="text" name="cfg_sheet_id" required style="width:260px;font-family:monospace;" placeholder="Google Sheet ID" /></label>';
            $out .= '<label style="font-size:12px;"><strong>Tab Name</strong><br><input type="text" name="cfg_tab_name" style="width:140px;" placeholder="e.g. Units_Costs" /></label>';
            $out .= '<label style="font-size:12px;"><strong>Grid ID (gid)</strong><br><input type="text" name="cfg_gid" style="width:100px;font-family:monospace;" placeholder="gid" /></label>';
            $out .= '<label style="font-size:12px;"><strong>Target Price Field</strong><br><input type="text" name="cfg_price_meta" style="width:150px;font-family:monospace;" placeholder="e.g. unit_start_cost" /></label>';
            $out .= '<label style="font-size:12px;"><strong>Price / Cur / Basis Cols</strong><br><input type="text" name="cfg_price_col" maxlength="3" value="C" style="width:45px;" /> <input type="text" name="cfg_currency_col" maxlength="3" value="D" style="width:45px;" /> <input type="text" name="cfg_basis_col" maxlength="3" value="E" style="width:45px;" /></label>';
            $out .= '<button type="submit" class="button button-primary">Add Post Type Binding</button></form>';
        }
        $out .= '</details>';
        return $out;
    }

    public static function render_workspace_bridge_card(): void {
        if (!is_admin() || !self::manageable()) return;
        $page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';
        if ($page !== 'mad4b-pricing-workspace') return;
        global $wpdb;
        $links = [
            ['Pricing Control (Global Policy & Sheet Config)', admin_url('edit.php?post_type=tours-and-activities&page=mad4b-pricing-control'), true],
            ['Tour Cost Composition', admin_url('edit.php?post_type=tours-and-activities&page=mad4b-tour-cost-composition'), false],
            ['Tour Cost Sheet Sync', admin_url('edit.php?post_type=tours-and-activities&page=mad4b-tour-cost-sync'), false],
            ['Property Cost Sync', admin_url('edit.php?post_type=properties&page=mad4b-property-cost-sync'), false],
        ];
        $saved = get_option('mad4b_sheet_sync_config_v1', []);
        if (!is_array($saved)) $saved = [];
        $cpts = [
            'tours-and-activities' => ['sheet_meta' => 'tour_cost_source_sheet_id', 'tab_meta' => 'tour_cost_source_tab_name', 'gid_meta' => 'tour_cost_source_gid', 'cron_opt' => 'mad4b_tour_cost_sheet_sync_cron_enabled', 'wh_opt' => 'mad4b_tour_cost_sheet_sync_webhook_enabled'],
            'properties' => ['sheet_meta' => 'property_cost_source_sheet_id', 'tab_meta' => 'property_cost_source_tab_name', 'gid_meta' => 'property_cost_source_gid', 'cron_opt' => 'mad4b_property_cost_sheet_sync_cron_enabled', 'wh_opt' => 'mad4b_property_cost_sheet_sync_webhook_enabled'],
        ];
        foreach ($saved as $rcpt => $rcfg) {
            $rcpt = sanitize_key((string)$rcpt);
            if (isset($cpts[$rcpt]) || !is_array($rcfg) || !post_type_exists($rcpt)) continue;
            $cpts[$rcpt] = [
                'sheet_meta' => (string)($rcfg['sheet_meta'] ?? ($rcpt . '_cost_source_sheet_id')),
                'tab_meta'   => (string)($rcfg['tab_meta'] ?? ($rcpt . '_cost_source_tab_name')),
                'gid_meta'   => (string)($rcfg['gid_meta'] ?? ($rcpt . '_cost_source_gid')),
                'cron_opt'   => 'mad4b_' . $rcpt . '_cost_sync_cron_enabled',
                'wh_opt'     => 'mad4b_' . $rcpt . '_cost_sync_webhook_enabled',
                'dynamic'    => true,
            ];
        }
        echo '<div style="background:#fff;border:1px solid #c3c4c7;border-left:4px solid #2271b1;padding:12px 16px;margin:14px 20px 14px 2px;">';
        echo '<h2 style="margin:0 0 8px;font-size:15px;">CPT Pricing &amp; Sheet Sync Registry (<code>mad4b_sheet_sync_config_v1</code>)</h2>';
        echo '<p style="margin:0 0 10px;">';
        foreach ($links as $lk) {
            $cls = $lk[2] ? 'button button-primary' : 'button';
            echo '<a class="' . $cls . '" href="' . esc_url($lk[1]) . '" style="margin-right:6px;margin-bottom:4px;">' . esc_html($lk[0]) . '</a>';
        }
        echo '</p>';
        echo '<table class="widefat striped" style="max-width:1050px;"><thead><tr><th>Post Type</th><th>Source</th><th>Sheet ID</th><th>Tab / GID</th><th>Bound Posts</th><th>Automation</th></tr></thead><tbody>';
        foreach ($cpts as $cpt => $meta) {
            $sc = (isset($saved[$cpt]) && is_array($saved[$cpt])) ? $saved[$cpt] : [];
            $bound = (int)$wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(DISTINCT p.ID) FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} pm ON pm.post_id=p.ID WHERE p.post_type=%s AND p.post_status='publish' AND pm.meta_key=%s AND pm.meta_value<>''",
                $cpt, $meta['sheet_meta']
            ));
            $sid = (string)($sc['sheet_id'] ?? $wpdb->get_var($wpdb->prepare(
                "SELECT pm.meta_value FROM {$wpdb->postmeta} pm JOIN {$wpdb->posts} p ON p.ID=pm.post_id WHERE p.post_type=%s AND p.post_status='publish' AND pm.meta_key=%s AND pm.meta_value<>'' LIMIT 1",
                $cpt, $meta['sheet_meta']
            )));
            $tab = (string)($sc['tab_name'] ?? $wpdb->get_var($wpdb->prepare(
                "SELECT pm.meta_value FROM {$wpdb->postmeta} pm JOIN {$wpdb->posts} p ON p.ID=pm.post_id WHERE p.post_type=%s AND p.post_status='publish' AND pm.meta_key=%s AND pm.meta_value<>'' LIMIT 1",
                $cpt, $meta['tab_meta']
            )));
            $gid = (string)($sc['gid'] ?? '');
            $src_lbl = !empty($sc) ? (!empty($meta['dynamic']) ? 'Dynamic Registry' : 'Registry Override') : 'Live Postmeta Default';
            $sid_html = $sid !== '' ? '<a href="' . esc_url('https://docs.google.com/spreadsheets/d/' . rawurlencode($sid) . '/edit') . '" target="_blank" rel="noopener"><code>' . esc_html(substr($sid, 0, 14) . '…') . '</code></a>' : '<em>—</em>';
            $tab_html = $tab !== '' ? esc_html($tab) . ($gid !== '' ? ' <small>(gid ' . esc_html($gid) . ')</small>' : '') : '<em>—</em>';
            $cron_on = (bool)get_option($meta['cron_opt'], false);
            $wh_on = (bool)get_option($meta['wh_opt'], false);
            $auto_html = !empty($meta['dynamic']) ? '<em>Config only (no runner)</em>' : ('Cron: <strong>' . ($cron_on ? 'ON' : 'OFF') . '</strong> · Webhook: <strong>' . ($wh_on ? 'ON' : 'OFF') . '</strong>');
            echo '<tr><td><code>' . esc_html($cpt) . '</code></td><td><small>' . esc_html($src_lbl) . '</small></td><td>' . $sid_html . '</td><td>' . $tab_html . '</td><td>' . $bound . '</td><td><small>' . $auto_html . '</small></td></tr>';
        }
        echo '</tbody></table>';
        if (class_exists('MAD4B_Tour_Cost_Composition_V1', false)) {
            MAD4B_Tour_Cost_Composition_V1::render_governance_banner(0, false);
        }
        echo '</div>';
    }

    public static function register_admin_page(): void {
        if (!self::manageable()) return;
        add_submenu_page(
            'edit.php?post_type=tours-and-activities',
            'Pricing Control',
            'Pricing Control',
            'manage_options',
            'mad4b-pricing-control',
            [self::class, 'render_admin_page']
        );
    }

    public static function render_admin_page(): void {
        if (!self::manageable()) {
            wp_die('Insufficient permissions.');
        }
        $notice = '';
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['mad4b_pricing_control_nonce'])
            && wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['mad4b_pricing_control_nonce'])), 'mad4b_pricing_control_save')) {
            $res = self::set_profit_policy([
                'scope' => 'company',
                'method' => sanitize_text_field(wp_unslash($_POST['method'] ?? '')),
                'percent' => isset($_POST['percent']) ? (float)$_POST['percent'] : null,
                'dry_run' => false,
            ]);
            if (is_wp_error($res)) {
                $notice = '<div class="notice notice-error"><p>' . esc_html($res->get_error_message()) . '</p></div>';
            } else {
                $notice = '<div class="notice notice-success"><p>Company global profit policy updated.</p></div>';
            }
        }
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['mad4b_sheet_sync_cfg_nonce'])
            && wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['mad4b_sheet_sync_cfg_nonce'])), 'mad4b_sheet_sync_cfg_save')) {
            $cpt = sanitize_key(wp_unslash($_POST['cfg_cpt'] ?? ''));
            $sheet_id = preg_replace('/[^A-Za-z0-9_-]/', '', (string)wp_unslash($_POST['cfg_sheet_id'] ?? ''));
            $tab_name = sanitize_text_field(wp_unslash($_POST['cfg_tab_name'] ?? ''));
            $gid = preg_replace('/[^0-9]/', '', (string)wp_unslash($_POST['cfg_gid'] ?? ''));
            $price_col = strtoupper(preg_replace('/[^A-Za-z]/', '', (string)wp_unslash($_POST['cfg_price_col'] ?? '')));
            $curr_col = strtoupper(preg_replace('/[^A-Za-z]/', '', (string)wp_unslash($_POST['cfg_currency_col'] ?? '')));
            $basis_col = strtoupper(preg_replace('/[^A-Za-z]/', '', (string)wp_unslash($_POST['cfg_basis_col'] ?? '')));
            $apply_posts = !empty($_POST['cfg_apply_posts']);
            if ($cpt === '' || !post_type_exists($cpt)) {
                $notice = '<div class="notice notice-error"><p>Invalid post type.</p></div>';
            } elseif ($sheet_id === '') {
                $notice = '<div class="notice notice-error"><p>Sheet ID cannot be empty.</p></div>';
            } else {
                $all_cfg = get_option('mad4b_sheet_sync_config_v1', []);
                if (!is_array($all_cfg)) $all_cfg = [];
                $sheet_meta = sanitize_key(wp_unslash($_POST['cfg_sheet_meta'] ?? ''));
                $tab_meta   = sanitize_key(wp_unslash($_POST['cfg_tab_meta'] ?? ''));
                $gid_meta   = sanitize_key(wp_unslash($_POST['cfg_gid_meta'] ?? ''));
                $price_meta = sanitize_key(wp_unslash($_POST['cfg_price_meta'] ?? ''));
                $prev = isset($all_cfg[$cpt]) && is_array($all_cfg[$cpt]) ? $all_cfg[$cpt] : [];
                $all_cfg[$cpt] = [
                    'sheet_id' => $sheet_id,
                    'tab_name' => $tab_name,
                    'gid' => $gid,
                    'price_col' => $price_col ?: ($prev['price_col'] ?? 'C'),
                    'currency_col' => $curr_col ?: ($prev['currency_col'] ?? 'D'),
                    'basis_col' => $basis_col ?: ($prev['basis_col'] ?? 'E'),
                    'sheet_meta' => $sheet_meta ?: ($prev['sheet_meta'] ?? ($cpt === 'tours-and-activities' ? 'tour_cost_source_sheet_id' : ($cpt === 'properties' ? 'property_cost_source_sheet_id' : $cpt . '_cost_source_sheet_id'))),
                    'tab_meta' => $tab_meta ?: ($prev['tab_meta'] ?? ($cpt === 'tours-and-activities' ? 'tour_cost_source_tab_name' : ($cpt === 'properties' ? 'property_cost_source_tab_name' : $cpt . '_cost_source_tab_name'))),
                    'gid_meta' => $gid_meta ?: ($prev['gid_meta'] ?? ($cpt === 'tours-and-activities' ? 'tour_cost_source_gid' : ($cpt === 'properties' ? 'property_cost_source_gid' : $cpt . '_cost_source_gid'))),
                    'price_meta' => $price_meta ?: ($prev['price_meta'] ?? ($cpt === 'tours-and-activities' ? 'tour_start_cost' : ($cpt === 'properties' ? 'property_start_cost' : $cpt . '_start_cost'))),
                    'updated_at' => gmdate('Y-m-d H:i:s') . ' UTC',
                ];
                update_option('mad4b_sheet_sync_config_v1', $all_cfg, false);
                $updated = 0;
                if ($apply_posts) {
                    global $wpdb;
                    $is_tour = ($cpt === 'tours-and-activities');
                    $m_sheet = $is_tour ? 'tour_cost_source_sheet_id' : 'property_cost_source_sheet_id';
                    $m_tab   = $is_tour ? 'tour_cost_source_tab_name' : 'property_cost_source_tab_name';
                    $m_gid   = $is_tour ? 'tour_cost_source_gid' : 'property_cost_source_gid';
                    $ids = $wpdb->get_col($wpdb->prepare(
                        "SELECT DISTINCT p.ID FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} pm ON pm.post_id=p.ID WHERE p.post_type=%s AND p.post_status='publish' AND pm.meta_key=%s AND pm.meta_value<>''",
                        $cpt, $m_sheet
                    ));
                    foreach ($ids as $pid) {
                        $pid = (int)$pid;
                        update_post_meta($pid, $m_sheet, $sheet_id);
                        if ($tab_name !== '') update_post_meta($pid, $m_tab, $tab_name);
                        if ($gid !== '') update_post_meta($pid, $m_gid, $gid);
                        if ($is_tour) {
                            if ($price_col !== '') update_post_meta($pid, 'tour_cost_source_price_col', $price_col);
                            if ($curr_col !== '')  update_post_meta($pid, 'tour_cost_source_currency_col', $curr_col);
                            if ($basis_col !== '') update_post_meta($pid, 'tour_cost_source_basis_col', $basis_col);
                        }
                        $updated++;
                    }
                }
                $extra = $apply_posts ? ' Applied to <strong>' . $updated . '</strong> bound post(s).' : ' Saved as default config (no posts modified).';
                $notice = '<div class="notice notice-success"><p>Saved sheet sync config for <code>' . esc_html($cpt) . '</code>.' . $extra . '</p></div>';
            }
        }
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['mad4b_sheet_sync_rm_nonce'])
            && wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['mad4b_sheet_sync_rm_nonce'])), 'mad4b_sheet_sync_rm')) {
            $rm_cpt = sanitize_key(wp_unslash($_POST['rm_cpt'] ?? ''));
            $all_cfg = get_option('mad4b_sheet_sync_config_v1', []);
            if (is_array($all_cfg) && isset($all_cfg[$rm_cpt]) && !in_array($rm_cpt, ['tours-and-activities', 'properties'], true)) {
                unset($all_cfg[$rm_cpt]);
                update_option('mad4b_sheet_sync_config_v1', $all_cfg, false);
                $notice = '<div class="notice notice-success"><p>Removed sheet sync binding config for <code>' . esc_html($rm_cpt) . '</code> (no posts deleted).</p></div>';
            }
        }
        $audit = self::audit_pricing_gaps(['only_missing' => true, 'limit' => 25]);
        $comp = $audit['company_policy'] ?? [];
        $cur_method = (string)($comp['method'] ?? 'target_margin_percent');
        $cur_pct = (int)($comp['percent'] ?? 20);
        echo '<div class="wrap"><h1>MAD4B Pricing & Profit Control</h1>' . $notice;
        if (class_exists('MAD4B_Tour_Cost_Composition_V1', false)) { MAD4B_Tour_Cost_Composition_V1::render_governance_banner(0, false); }
        echo '<h2>Company Global Profit Policy</h2>';
        echo '<form method="post" style="max-width:520px;background:#fff;padding:16px;border:1px solid #ccd0d4;margin-bottom:20px">';
        wp_nonce_field('mad4b_pricing_control_save', 'mad4b_pricing_control_nonce');
        echo '<p><label><strong>Method:</strong> <select name="method">';
        foreach (self::ALLOWED_METHODS as $m) {
            echo '<option value="' . esc_attr($m) . '"' . selected($cur_method, $m, false) . '>' . esc_html($m) . '</option>';
        }
        echo '</select></label></p>';
        echo '<p><label><strong>Percent (0-80):</strong> <input type="number" name="percent" min="0" max="80" value="' . esc_attr((string)$cur_pct) . '" style="width:90px" /> %</label></p>';
        submit_button('Save Global Profit Policy', 'primary', 'submit', false);
        echo '</form>';
        echo self::render_sheet_sync_bindings_html();
        echo '<h2>Product Pricing Coverage Audit</h2>';
        echo '<table class="widefat striped" style="max-width:760px;margin-bottom:20px"><thead><tr><th>Post Type</th><th>Published</th><th>Priced</th><th>Missing Price</th><th>Custom Overrides</th></tr></thead><tbody>';
        foreach (($audit['summary_by_cpt'] ?? []) as $cpt => $row) {
            echo '<tr><td><code>' . esc_html($cpt) . '</code></td><td>' . (int)$row['total'] . '</td><td>' . (int)$row['priced'] . '</td><td>' . (int)$row['missing_price'] . '</td><td>' . (int)$row['custom_overrides'] . '</td></tr>';
        }
        echo '</tbody></table>';
        if (!empty($audit['items'])) {
            echo '<h2>Sample Items Missing Cost / Start Price</h2><table class="widefat striped" style="max-width:760px"><thead><tr><th>ID</th><th>Type</th><th>Title</th><th>Action</th></tr></thead><tbody>';
            foreach ($audit['items'] as $it) {
                $edit = get_edit_post_link((int)$it['id']);
                echo '<tr><td>' . (int)$it['id'] . '</td><td><code>' . esc_html($it['post_type']) . '</code></td><td>' . esc_html($it['title']) . '</td><td>' . ($edit ? '<a href="' . esc_url($edit) . '">Edit</a>' : '') . '</td></tr>';
            }
            echo '</tbody></table>';
        }
        echo '</div>';
    }

    public static function cli_dispatch(array $args, array $assoc): void {
        $sub = $args[0] ?? '';
        $prev_user = get_current_user_id();
        $switched = false;
        if ($prev_user === 0) {
            $admins = get_users(['role' => 'administrator', 'number' => 1, 'fields' => 'ID']);
            if (!empty($admins[0])) {
                wp_set_current_user((int)$admins[0]);
                $switched = true;
            }
        }
        try {
            switch ($sub) {
                case 'set-cost':
                    $res = self::set_tour_cost([
                        'tour_id' => (int)($args[1] ?? ($assoc['tour-id'] ?? 0)),
                        'cost' => $assoc['cost'] ?? null,
                        'currency' => $assoc['currency'] ?? 'USD',
                        'basis' => $assoc['basis'] ?? 'per_person',
                        'dry_run' => isset($assoc['dry-run']),
                    ]);
                    break;
                case 'get-profit':
                    $res = self::get_profit_policy((int)($assoc['tour-id'] ?? ($args[1] ?? 0)));
                    break;
                case 'set-profit':
                    $res = self::set_profit_policy([
                        'scope' => $assoc['scope'] ?? 'company',
                        'tour_id' => (int)($assoc['tour-id'] ?? ($args[1] ?? 0)),
                        'method' => $assoc['method'] ?? '',
                        'percent' => $assoc['percent'] ?? null,
                        'dry_run' => isset($assoc['dry-run']),
                    ]);
                    break;
                case 'preview':
                    $res = self::preview_tour_price((int)($args[1] ?? ($assoc['tour-id'] ?? 0)));
                    break;
                case 'clear-override':
                    $res = self::clear_profit_override((int)($args[1] ?? ($assoc['tour-id'] ?? 0)), isset($assoc['dry-run']));
                    break;
                case 'bulk-set-cost':
                    $res = self::bulk_set_cost([
                        'ids' => $assoc['ids'] ?? '',
                        'cost' => $assoc['cost'] ?? null,
                        'percent_delta' => $assoc['percent-delta'] ?? null,
                        'currency' => $assoc['currency'] ?? '',
                        'basis' => $assoc['basis'] ?? '',
                        'dry_run' => isset($assoc['dry-run']),
                    ]);
                    break;
                case 'set-product-cost':
                    $res = self::set_product_cost([
                        'post_id' => (int)($args[1] ?? ($assoc['post-id'] ?? 0)),
                        'cost' => $assoc['cost'] ?? null,
                        'currency' => $assoc['currency'] ?? 'USD',
                        'basis' => $assoc['basis'] ?? 'per_unit',
                        'dry_run' => isset($assoc['dry-run']),
                    ]);
                    break;
                case 'bulk-set-product-cost':
                    $res = self::bulk_set_product_cost([
                        'ids' => $assoc['ids'] ?? '',
                        'cost' => $assoc['cost'] ?? null,
                        'percent_delta' => $assoc['percent-delta'] ?? null,
                        'currency' => $assoc['currency'] ?? '',
                        'basis' => $assoc['basis'] ?? '',
                        'dry_run' => isset($assoc['dry-run']),
                    ]);
                    break;
                case 'audit':
                    $res = self::audit_pricing_gaps([
                        'post_types' => $assoc['post-types'] ?? '',
                        'only_missing' => isset($assoc['only-missing']),
                        'only_overrides' => isset($assoc['only-overrides']),
                        'limit' => (int)($assoc['limit'] ?? 50),
                    ]);
                    break;
                default:
                    WP_CLI::error('Usage: wp mad4b tour-pricing <set-cost|get-profit|set-profit|clear-override|bulk-set-cost|preview|audit> [--flags]');
                    return;
            }
            if (is_wp_error($res)) {
                WP_CLI::error($res->get_error_code() . ': ' . $res->get_error_message());
                return;
            }
            WP_CLI::line(wp_json_encode($res, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        } finally {
            if ($switched) wp_set_current_user($prev_user);
        }
    }
}
MAD4B_Tour_Pricing_Control_V1::boot();
endif;
