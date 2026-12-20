<?php
declare(strict_types=1);
$mode = $argv[1] ?? 'commerce';
define('ABSPATH', __DIR__);
define('ARRAY_A', 'ARRAY_A');
define('WPMU_PLUGIN_DIR', __DIR__ . '/missing-mu-fixture');
define('WP_CONTENT_DIR', __DIR__ . '/missing-content-fixture');
if ($mode === 'commerce') {
    define('MAD4B_COMMERCE_RUNTIME_ENABLED', true);
} elseif ($mode === 'presentation') {
    define('MAD4B_PRESENTATION_RUNTIME_ENABLED', true);
}

$GLOBALS['hooks'] = [];
function add_action($h, $c, $p = 10, $a = 1) { $GLOBALS['hooks'][] = [$h, $p]; }
function add_shortcode($t, $c) {}
function is_wp_error($v) { return false; }
function add_filter($h, $c, $p = 10, $a = 1) { $GLOBALS['hooks'][] = [$h, $p]; }
function did_action($h) { return 0; }
function is_admin() { return true; }
function get_option($k, $d = false) { return $k === 'mad4b_rate_authoring_enabled' ? true : $d; }
function apply_filters($h, $v, ...$args) { return $v; }
function sanitize_key($k) { return preg_replace('/[^a-z0-9_\-]/', '', strtolower((string)$k)); }

require dirname(__DIR__) . '/modules/presentation/company-runtime-capability-contract-v1.php';
require dirname(__DIR__) . '/modules/commerce/native-pricing-admin-loader-v1.php';

$res = MAD4B_Native_Pricing_Admin_Loader_V1::boot();
if ($mode !== 'commerce') {
    if (($res['state'] ?? '') !== 'commerce_not_selected') {
        fwrite(STDERR, "FAIL expected commerce_not_selected in mode=$mode\n");
        exit(1);
    }
    echo "PASS native-pricing-admin mode=$mode blocked cleanly\n";
    exit(0);
}

foreach (MAD4B_Native_Pricing_Admin_Loader_V1::manifest() as $class => $file) {
    if (($res[$class] ?? '') !== 'loaded') {
        fwrite(STDERR, "FAIL $class ($file) status=" . ($res[$class] ?? 'missing') . "\n");
        exit(1);
    }
}
if (($res['002-mad4b-accommodation-policy.php'] ?? '') !== 'loaded') {
    fwrite(STDERR, "FAIL 002-mad4b-accommodation-policy.php not loaded\n");
    exit(1);
}

// Verify native 004-mad4b-rate-authoring resolves shared-product-core natively without WPMU_PLUGIN_DIR
$readiness = MAD4B_Native_Rate_Authoring::readiness();
if (empty($readiness['ready']) || !empty($readiness['missing'])) {
    fwrite(STDERR, "FAIL MAD4B_Native_Rate_Authoring::readiness()=" . json_encode($readiness) . "\n");
    exit(1);
}

// Verify 020-mad4b-stay-commercial-readiness links() paginates cleanly past 3000 rows
function abk_entity_map() { return ['relation_id' => 7, 'relation_table_suffix' => 'jet_rel_default']; }
$GLOBALS['wpdb'] = new class {
    public string $prefix = 'wp_';
    public function prepare($sql, ...$args) { return [$sql, $args]; }
    public function get_results($prepared, $output = ARRAY_A) {
        [$sql, $args] = $prepared;
        $limit = (int)$args[1];
        $offset = (int)$args[2];
        $total = 3500;
        if ($offset >= $total) return [];
        $end = min($total, $offset + $limit);
        $rows = [];
        for ($i = $offset + 1; $i <= $end; $i++) {
            $rows[] = ['property_id' => 100 + ($i % 50), 'unit_id' => 10000 + $i];
        }
        return $rows;
    }
};
$rf = new ReflectionMethod('MAD4B_Stay_Commercial_Readiness_V1', 'links');
$links = $rf->invoke(null);
if (count($links) !== 3500) {
    fwrite(STDERR, "FAIL 020 links() pagination expected 3500, got " . count($links) . "\n");
    exit(1);
}

echo "PASS native-pricing-admin mode=commerce loaded=" . count(MAD4B_Native_Pricing_Admin_Loader_V1::manifest()) . " rate_authoring_ready=true links_paginated=3500\n";
