<?php
declare(strict_types=1);

if (!defined('ABSPATH')) define('ABSPATH', __DIR__ . '/');

$GLOBALS['__los_wp_options'] = [
    'mad4b_cache_query_definition_observation_v1' => serialize(['routes' => 42, 'blob' => str_repeat('x', 512)]),
    'mad4b_content_readiness_issues_v1' => serialize(['issues' => [1, 2, 3]]),
];
$GLOBALS['__los_store'] = [];
$GLOBALS['__los_meta_options'] = [];
$GLOBALS['__los_can_manage'] = true;
$GLOBALS['__los_routes'] = [];
$GLOBALS['__los_abilities'] = [];

$GLOBALS['wpdb'] = new class {
    public string $prefix = 'wp_';
    public string $options = 'wp_options';
    public function prepare(string $q, ...$a): string {
        $i = 0;
        return preg_replace_callback('/%[sd]/', static function ($m) use ($a, &$i) {
            $v = $a[$i++] ?? '';
            return $m[0] === '%d' ? (string)(int)$v : "'" . addslashes((string)$v) . "'";
        }, $q);
    }
    public function get_var(string $q) {
        if (strpos($q, 'GET_LOCK') !== false || strpos($q, 'RELEASE_LOCK') !== false) return '1';
        if (preg_match("/FROM `wp_mad4b_large_option_store` WHERE option_name = '([^']+)'/", $q, $m)) {
            $k = stripslashes($m[1]);
            return isset($GLOBALS['__los_store'][$k]) ? $GLOBALS['__los_store'][$k]['option_value'] : null;
        }
        if (preg_match("/FROM wp_options WHERE option_name = '([^']+)'/", $q, $m)) {
            $k = stripslashes($m[1]);
            return $GLOBALS['__los_wp_options'][$k] ?? null;
        }
        return null;
    }
    public function get_row(string $q) {
        if (preg_match("/FROM wp_options WHERE option_name = '([^']+)'/", $q, $m)) {
            $k = stripslashes($m[1]);
            if (!isset($GLOBALS['__los_wp_options'][$k])) return null;
            $v = $GLOBALS['__los_wp_options'][$k];
            return (object)['bytes' => strlen($v), 'sha' => hash('sha256', $v)];
        }
        if (preg_match("/FROM `wp_mad4b_large_option_store` WHERE option_name = '([^']+)'/", $q, $m)) {
            $k = stripslashes($m[1]);
            if (!isset($GLOBALS['__los_store'][$k])) return null;
            $r = $GLOBALS['__los_store'][$k];
            return (object)['bytes' => $r['payload_bytes'], 'sha' => $r['payload_sha256'], 'updated_at' => $r['updated_at']];
        }
        return null;
    }
    public function query(string $q) {
        if (strpos($q, 'CREATE TABLE IF NOT EXISTS') !== false) return 1;
        if (preg_match("/INSERT INTO `wp_mad4b_large_option_store` .* VALUES \('([^']+)', '((?:\\\\'|[^'])*)', (\d+), '([0-9a-f]{64})', '([^']+)'\)/s", $q, $m)) {
            $k = stripslashes($m[1]);
            $v = stripslashes($m[2]);
            $GLOBALS['__los_store'][$k] = ['option_value' => $v, 'payload_bytes' => (int)$m[3], 'payload_sha256' => $m[4], 'updated_at' => $m[5]];
            return 1;
        }
        if (preg_match("/DELETE FROM wp_options WHERE option_name = '([^']+)'/", $q, $m)) {
            unset($GLOBALS['__los_wp_options'][stripslashes($m[1])]);
            return 1;
        }
        if (preg_match("/DELETE FROM `wp_mad4b_large_option_store` WHERE option_name = '([^']+)'/", $q, $m)) {
            unset($GLOBALS['__los_store'][stripslashes($m[1])]);
            return 1;
        }
        return 0;
    }
};

if (!class_exists('WP_Error')) {
    class WP_Error {
        public string $code; public string $message; public $data;
        public function __construct(string $c = '', string $m = '', $d = null) { $this->code = $c; $this->message = $m; $this->data = $d; }
        public function get_error_code(): string { return $this->code; }
    }
}
if (!function_exists('is_wp_error')) { function is_wp_error($t): bool { return $t instanceof WP_Error; } }
if (!function_exists('get_option')) { function get_option(string $k, $d = false) { return $GLOBALS['__los_meta_options'][$k] ?? $d; } }
if (!function_exists('update_option')) { function update_option(string $k, $v, $a = null): bool { $GLOBALS['__los_meta_options'][$k] = $v; return true; } }
if (!function_exists('maybe_serialize')) { function maybe_serialize($d) { return (is_array($d) || is_object($d)) ? serialize($d) : $d; } }
if (!function_exists('maybe_unserialize')) { function maybe_unserialize($d) { $u = @unserialize((string)$d); return ($u !== false || $d === 'b:0;') ? $u : $d; } }
if (!function_exists('current_user_can')) { function current_user_can(string $c): bool { return $c === 'manage_options' && (bool)$GLOBALS['__los_can_manage']; } }
if (!function_exists('get_current_user_id')) { function get_current_user_id(): int { return 7; } }
if (!function_exists('get_current_blog_id')) { function get_current_blog_id(): int { return 1; } }
if (!function_exists('current_time')) { function current_time(string $t = 'mysql', $g = 0): string { return gmdate('Y-m-d H:i:s'); } }
if (!function_exists('add_action')) { function add_action(string $h, $cb, int $p = 21, int $a = 1): void {} }
if (!function_exists('add_filter')) { function add_filter(string $h, $cb, int $p = 21, int $a = 1): void {} }
if (!function_exists('register_rest_route')) { function register_rest_route(string $ns, string $r, array $a): void { $GLOBALS['__los_routes'][] = $ns . $r; } }
if (!function_exists('wp_register_ability')) { function wp_register_ability(string $n, array $a): void { $GLOBALS['__los_abilities'][] = $n; } }

require_once dirname(__DIR__) . '/includes/class-mad4b-scp-large-option-store-operations.php';

$assert = static function (bool $c, string $m): void { if (!$c) { fwrite(STDERR, "FAIL: $m\n"); exit(1); } };

$st = MAD4B_SCP_Large_Option_Store_Operations::status();
$assert($st['managed_count'] === 22 && $st['migrated_count'] === 0, 'initial status must report 22 managed, 0 migrated');

$bad = MAD4B_SCP_Large_Option_Store_Operations::migrate(['not_managed_opt'], true, true);
$assert(is_wp_error($bad) && $bad->get_error_code() === 'unknown_option', 'unknown option must fail');

$dry = MAD4B_SCP_Large_Option_Store_Operations::migrate([], true, true);
$assert(!is_wp_error($dry) && $dry['dry_run'] === true && $dry['eligible_count'] === 2 && $dry['migrated_count'] === 0, 'dry run must not migrate');
$assert(isset($GLOBALS['__los_wp_options']['mad4b_cache_query_definition_observation_v1']), 'wp_options unchanged after dry run');

$live = MAD4B_SCP_Large_Option_Store_Operations::migrate([], false, true);
$assert(!is_wp_error($live) && $live['migrated_count'] === 2 && $live['reclaimed_wp_options_bytes'] > 500, 'live migrate must move 2 options');
$assert(!isset($GLOBALS['__los_wp_options']['mad4b_cache_query_definition_observation_v1']), 'migrated option removed from wp_options');

MAD4B_SCP_Large_Option_Store_Operations::clear_runtime_cache();
$readBack = MAD4B_SCP_Large_Option_Store_Operations::intercept_get(false, 'mad4b_cache_query_definition_observation_v1');
$assert(is_array($readBack) && ($readBack['routes'] ?? 0) === 42, 'transparent intercept_get must read migrated array');

$retOld = MAD4B_SCP_Large_Option_Store_Operations::intercept_update(['issues' => [9, 21]], ['issues' => [1, 2, 3]], 'mad4b_content_readiness_issues_v1');
$assert($retOld === ['issues' => [1, 2, 3]], 'intercept_update must return oldValue to skip wp_options write');
MAD4B_SCP_Large_Option_Store_Operations::clear_runtime_cache();
$updated = MAD4B_SCP_Large_Option_Store_Operations::intercept_get(false, 'mad4b_content_readiness_issues_v1');
$assert(($updated['issues'] ?? []) === [9, 21], 'updated value must persist in custom store');

MAD4B_SCP_Large_Option_Store_Operations::intercept_delete('mad4b_content_readiness_issues_v1');
$assert(MAD4B_SCP_Large_Option_Store_Operations::intercept_get(false, 'mad4b_content_readiness_issues_v1') === false, 'deleted option must return false');

MAD4B_SCP_Large_Option_Store_Operations::routes();
MAD4B_SCP_Large_Option_Store_Operations::register_abilities();
$assert(count($GLOBALS['__los_routes']) === 2, 'expected 2 REST routes');
foreach (['mad4b/large-option-store-status', 'mad4b/large-option-store-migrate'] as $ab) {
    $assert(in_array($ab, $GLOBALS['__los_abilities'], true), "missing ability: $ab");
}

assert(count(MAD4B_SCP_Large_Option_Store_Operations::MANAGED_OPTIONS) === 22);
assert(in_array("mad4b_live_render_blocking_v1", MAD4B_SCP_Large_Option_Store_Operations::MANAGED_OPTIONS, true));
assert(in_array("mad4b_wpml_frontend_visibility_v1", MAD4B_SCP_Large_Option_Store_Operations::MANAGED_OPTIONS, true));

// Wave 29: native read/write/remove + added_option intercept + 22nd option
assert(in_array('company_media_governance_recovery_history_v1', MAD4B_SCP_Large_Option_Store_Operations::MANAGED_OPTIONS, true));
$wOk = MAD4B_SCP_Large_Option_Store_Operations::write('company_media_governance_recovery_history_v1', ['rev' => 29]);
$assert($wOk === true, 'native write must succeed');
MAD4B_SCP_Large_Option_Store_Operations::clear_runtime_cache('company_media_governance_recovery_history_v1');
$rVal = MAD4B_SCP_Large_Option_Store_Operations::read('company_media_governance_recovery_history_v1', []);
$assert(is_array($rVal) && ($rVal['rev'] ?? 0) === 29, 'native read must return stored payload');
$assert(!isset($GLOBALS['__los_wp_options']['company_media_governance_recovery_history_v1']), 'native write must not leave row in wp_options');
$GLOBALS['__los_wp_options']['mad4b_seo_opportunities_v1'] = serialize(['added' => true]);
MAD4B_SCP_Large_Option_Store_Operations::intercept_added('mad4b_seo_opportunities_v1', ['added' => true]);
$assert(!isset($GLOBALS['__los_wp_options']['mad4b_seo_opportunities_v1']), 'intercept_added must remove row from wp_options');
$assert(isset($GLOBALS['__los_store']['mad4b_seo_opportunities_v1']), 'intercept_added must persist row in store');
MAD4B_SCP_Large_Option_Store_Operations::remove('company_media_governance_recovery_history_v1');
$assert(!isset($GLOBALS['__los_store']['company_media_governance_recovery_history_v1']), 'native remove must delete from store');
echo "PASS: large-option-store-operations-hermetic\n";
