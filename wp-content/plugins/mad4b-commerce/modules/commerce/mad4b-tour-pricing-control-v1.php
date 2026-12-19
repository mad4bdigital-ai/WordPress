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

    public static function boot(): void {
        add_action('rest_api_init', [self::class, 'register_rest_routes']);
        add_action('wp_abilities_api_categories_init', [self::class, 'register_ability_category']);
        add_action('wp_abilities_api_init', [self::class, 'register_abilities'], 45);
        add_action('add_meta_boxes', [self::class, 'register_admin_meta_box']);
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
            @wp_cache_flush_group('mad4b_tour_price');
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
            $mode = (string)get_post_meta($tour_id, 'tour_profit_override_mode', true);
            $pct = get_post_meta($tour_id, 'tour_profit_override_percent', true);
            $resolved = function_exists('mad4b_tour_profit_policy_resolve_v1')
                ? mad4b_tour_profit_policy_resolve_v1($tour_id)
                : null;
            $out['tour_id'] = $tour_id;
            $out['tour_override'] = ['mode' => $mode !== '' ? $mode : 'inherit', 'percent' => $pct === '' ? null : (int)$pct];
            $out['effective'] = $resolved;
        }
        return $out;
    }

    public static function set_profit_policy(array $in) {
        $scope = trim((string)($in['scope'] ?? 'company'));
        $dry_run = !empty($in['dry_run']);
        if ($scope === 'tour') {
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
            echo '<p style="padding:6px 8px;background:#f0f6fc;border-left:3px solid #2271b1"><strong>Dynamic Selling Price:</strong> ' . esc_html(number_format((float)$mapped['selling_price'], 2) . ' ' . ($mapped['currency'] ?? $curr)) . '</p>';
        } elseif (is_array($pub) && !empty($pub['price'])) {
            echo '<p><strong>Public Resolved Price:</strong> ' . esc_html($pub['price'] . ' ' . ($pub['currency'] ?? '') . ' (' . ($pub['source'] ?? '') . ')') . '</p>';
        } else {
            echo '<p><em>Price on request (no active selling price).</em></p>';
        }
        echo '<p style="color:#646970;margin-top:8px">Save/Update the tour after changing Cost or Profit Override fields to refresh.</p>';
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
                default:
                    WP_CLI::error('Usage: wp mad4b tour-pricing <set-cost|get-profit|set-profit|preview> [--flags]');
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
