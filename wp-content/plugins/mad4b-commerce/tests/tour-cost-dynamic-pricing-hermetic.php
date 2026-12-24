<?php
declare(strict_types=1);

define('ABSPATH', __DIR__ . '/');
define('MAD4B_COMMERCE_RUNTIME_ENABLED', true);

$GLOBALS['_meta'] = [];
$GLOBALS['_opts'] = [];
$GLOBALS['_terms'] = [];
$GLOBALS['_profit_policy'] = ['kind' => 'target_margin_percent', 'percent' => 20, 'rule_id' => 'company-global-profit-v1'];
$GLOBALS['_pkg_factor'] = 110.0;

if (!class_exists('WP_Error')) {
    class WP_Error {
        public $code; public $msg;
        public function __construct($c = '', $m = '') { $this->code = $c; $this->msg = $m; }
        public function get_error_code() { return $this->code; }
    }
}
function is_wp_error($v): bool { return $v instanceof WP_Error; }
function add_action($h, $cb, $p = 10) {}
function do_action($h, ...$a) {}
function apply_filters($h, $v, ...$a) { return $v; }
function get_post_type($id) { return 'tours-and-activities'; }
function get_post_status($id) { return 'publish'; }
function get_post_meta($id, $key, $single = false) { return $GLOBALS['_meta'][$id][$key] ?? ''; }
function get_option($key, $default = false) { return $GLOBALS['_opts'][$key] ?? $default; }
function get_woocommerce_currency(): string { return 'USD'; }
function get_woocommerce_currencies(): array { return ['USD' => 'USD', 'EUR' => 'EUR', 'EGP' => 'EGP']; }
function pricing_display_currency(): string { return 'USD'; }
function pricing_currency_convert($amount, $from, $to) {
    if (!is_numeric($amount)) return null;
    if ($from === $to) return (float)round((float)$amount, 0);
    if ($from === 'EUR' && $to === 'USD') return (float)round((float)$amount * 1.1, 0);
    return null;
}
function current_time($fmt) { return '2026-12-19'; }
function shared_product_package_level_preview($tour, $rate, $level, $base) {
    $pct = (float)$GLOBALS['_pkg_factor'];
    return ['percent' => $pct, 'adjusted_amount' => round($base * ($pct / 100), 2)];
}

class MockWpdb {
    public string $term_relationships = 'wp_term_relationships';
    public string $term_taxonomy = 'wp_term_taxonomy';
    public function prepare($sql, ...$args) { return [$sql, $args]; }
    public function get_col($q) {
        [$sql, $args] = $q;
        $id = (int)$args[0];
        if (strpos($sql, 'tour-types') !== false) return $GLOBALS['_terms'][$id]['tour-types'] ?? [];
        if (strpos($sql, 'package_levels') !== false) return $GLOBALS['_terms'][$id]['package_levels'] ?? [];
        return [];
    }
}
$GLOBALS['wpdb'] = new MockWpdb();

final class MAD4B_Cost_Source_Registry_V1 {
    public static function mappings(): array {
        return [
            'post_type:tours-and-activities:tour_start_cost:testkey' => [
                'kind' => 'post_type',
                'slug' => 'tours-and-activities',
                'amount_field' => 'tour_start_cost',
                'currency_field' => 'tour_cost_currency',
                'basis_field' => 'tour_cost_basis',
                'currency' => 'USD',
                'basis' => 'per_person',
                'component_key' => 'tour_start_cost',
            ],
        ];
    }
}

final class MAD4B_Company_Global_Profit_V1 {
    public static function current() { return $GLOBALS['_profit_policy']; }
    public static function preview(int $minor, string $currency) {
        $p = self::current();
        $pct = (int)$p['percent'];
        $den = $p['kind'] === 'target_margin_percent' ? 100 - $pct : 100;
        $num = $minor * ($p['kind'] === 'target_margin_percent' ? 100 : 100 + $pct);
        return ['indicative_selling_price_minor' => intdiv($num + $den - 1, $den)];
    }
}

final class Travel_Tour_Rate_Display {
    public static function resolve($tour_id, $day) {
        return new WP_Error('etg_price_unavailable');
    }
}

require dirname(__DIR__) . '/modules/commerce/local-tour-public-price-v1.php';

// Case 1: 20% target margin on $100 cost (no dimensions enabled) => $125.00
$GLOBALS['_meta'][10] = ['tour_start_cost' => '100', 'tour_cost_currency' => 'USD', 'tour_cost_basis' => 'per_person'];
$r1 = shared_lab_tour_price_resolve_uncached(10, '2026-12-19');
assert($r1['status'] === 'available' && $r1['source'] === 'dynamic_cost_mapping', 'Case 1 status/source');
assert(abs($r1['best']['final'] - 125.00) < 0.001, 'Case 1 expected 125.00, got ' . $r1['best']['final']);

// Case 2: 25% target margin + tour_type (+20%) + package_level (110%) on EUR 100 => 133.34 * 1.20 = 160.01 * 1.10 = 176.01 => rounded 176 EUR => * 1.1 FX = 193.6 => rounded 194 USD
$GLOBALS['_profit_policy'] = ['kind' => 'target_margin_percent', 'percent' => 25, 'rule_id' => 'wayfa-profit'];
$GLOBALS['_opts']['mad4b_dynamic_dimension_markup_v1'] = [
    'schema' => 'mad4b.dynamic-dimensions.v1',
    'enabled' => true,
    'sequence' => ['tour_type', 'package_level'],
    'type_rules' => [['term_id' => 193, 'increase_percent' => 20, 'label' => 'Nile Cruises', 'enabled' => true]],
];
$GLOBALS['_terms'][11] = ['tour-types' => [193], 'package_levels' => [501]];
$GLOBALS['_meta'][11] = ['tour_start_cost' => '100', 'tour_cost_currency' => 'EUR', 'tour_cost_basis' => 'per_person'];
$r2 = shared_lab_tour_price_resolve_uncached(11, '2026-12-19');
assert($r2['status'] === 'available' && $r2['source'] === 'dynamic_cost_mapping', 'Case 2 status/source');
assert(abs($r2['best']['final'] - 194.00) < 0.001, 'Case 2 expected 194.00, got ' . $r2['best']['final']);

// Case 3: No tour_start_cost => returns unavailable (falls through cleanly to existing authority)
$GLOBALS['_meta'][12] = [];
$r3 = shared_lab_tour_price_resolve_uncached(12, '2026-12-19');
assert($r3['status'] === 'unavailable', 'Case 3 expected unavailable');

// Case 4: Fail-closed when company profit policy is inactive/missing => never expose raw cost
$GLOBALS['_profit_policy'] = new WP_Error('global_profit_requires_exactly_one_active_company_policy');
$GLOBALS['_meta'][13] = ['tour_start_cost' => '100', 'tour_cost_currency' => 'USD', 'tour_cost_basis' => 'per_person'];
$r4 = shared_lab_tour_price_resolve_uncached(13, '2026-12-19');
assert($r4['status'] === 'unavailable', 'Case 4 expected fail-closed unavailable when profit policy missing');

// Case 5: Per-tour profit override (markup 35%) supersedes company policy
$GLOBALS['_opts']['mad4b_dynamic_dimension_markup_v1'] = [];
$GLOBALS['_meta'][14] = [
    'tour_start_cost' => '100', 'tour_cost_currency' => 'USD', 'tour_cost_basis' => 'per_person',
    'tour_profit_override_mode' => 'markup_percent', 'tour_profit_override_percent' => '35',
];
$r5 = shared_lab_tour_price_resolve_uncached(14, '2026-12-19');
assert($r5['status'] === 'available' && $r5['source'] === 'dynamic_cost_mapping', 'Case 5 status/source');
assert(abs($r5['best']['final'] - 135.00) < 0.001, 'Case 5 expected 135.00');
assert(($r5['best']['profit_policy']['scope'] ?? '') === 'tour', 'Case 5 expected tour scope');

echo "TOUR_COST_DYNAMIC_PRICING_HERMETIC_OK\n";
