<?php
declare(strict_types=1);

define('ABSPATH', __DIR__ . '/../');
define('WP_PLUGIN_DIR', '/virtual/wp-content/plugins');

$GLOBALS['__mad4b_test_filters'] = [];
$GLOBALS['__mad4b_test_active_plugins'] = [];

function get_option(string $name, $default = [])
{
    if ($name === 'active_plugins') {
        return $GLOBALS['__mad4b_test_active_plugins'];
    }
    return $default;
}
function is_multisite(): bool { return false; }
function home_url(string $path = '/'): string { return 'https://example.test' . $path; }
function add_filter(string $hook, callable $cb, int $priority = 10, int $args = 1): void
{
    $GLOBALS['__mad4b_test_filters'][$hook][] = $cb;
}
function add_action(string $hook, callable $cb, int $priority = 10, int $args = 1): void {}
function apply_filters(string $hook, $value)
{
    return $value;
}
function esc_html(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }

require_once __DIR__ . '/../wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-critical-plugin-health-guard-v1.php';

function assert_same($expected, $actual, string $msg): void
{
    if ($expected !== $actual) {
        fwrite(STDERR, "FAIL: {$msg}\nExpected: " . json_encode($expected) . "\nActual:   " . json_encode($actual) . "\n");
        exit(1);
    }
}

$all_required = array_keys(Mad4b_Critical_Plugin_Health_Guard_V1::required_plugins());

// 1. All required active => zero alerts
$alerts = Mad4b_Critical_Plugin_Health_Guard_V1::collect_alerts(
    $all_required,
    static fn(string $s): bool => true
);
assert_same(0, count($alerts), 'All critical plugins active must emit 0 alerts');

// 2. Only JetSmartFilters deactivated => 1 critical alert
$without_jsf = array_values(array_diff($all_required, ['jet-smart-filters/jet-smart-filters.php']));
$alerts = Mad4b_Critical_Plugin_Health_Guard_V1::collect_alerts(
    $without_jsf,
    static fn(string $s): bool => true
);
assert_same(1, count($alerts), 'Deactivated JSF must emit exactly 1 alert');
assert_same('critical_plugin_deactivated', $alerts[0]['code'], 'Alert code must be critical_plugin_deactivated');
assert_same('critical', $alerts[0]['severity'], 'Alert severity must be critical');
assert_same('jet-smart-filters/jet-smart-filters.php', $alerts[0]['plugin_slug'], 'Plugin slug must match JSF');
assert_same(true, $alerts[0]['file_present'], 'file_present must be true');

// 3. Missing plugin file => critical_plugin_file_missing
$without_dfsb = array_values(array_diff($all_required, ['dynamic-filter-seo-bridge/dynamic-filter-seo-bridge.php']));
$alerts = Mad4b_Critical_Plugin_Health_Guard_V1::collect_alerts(
    $without_dfsb,
    static fn(string $s): bool => false
);
assert_same(1, count($alerts), 'Missing DFSB file must emit 1 alert');
assert_same('critical_plugin_file_missing', $alerts[0]['code'], 'Alert code must be critical_plugin_file_missing');
assert_same(false, $alerts[0]['file_present'], 'file_present must be false');

// 4. Control Plane filter preserves existing alerts and appends new ones
$GLOBALS['__mad4b_test_active_plugins'] = [];
$merged = Mad4b_Critical_Plugin_Health_Guard_V1::merge_control_plane_alerts([
    ['source' => 'existing', 'code' => 'existing_notice', 'severity' => 'warning'],
]);
assert_same(1 + count($all_required) + 2, count($merged), 'merge_control_plane_alerts must preserve existing alert and append all critical plugin alerts plus css_unification and runtime policy alerts');
assert_same('existing_notice', $merged[0]['code'], 'Existing alert must remain intact');

echo "PASS: mad4b-critical-plugin-health-guard-hermetic (4/4 assertions passed)\n";
