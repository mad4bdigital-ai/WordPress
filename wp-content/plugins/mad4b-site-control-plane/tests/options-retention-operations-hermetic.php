<?php
declare(strict_types=1);

if (!defined('ABSPATH')) define('ABSPATH', __DIR__ . '/');

$GLOBALS['__or_options'] = [];
$GLOBALS['__or_can_manage'] = true;
$GLOBALS['__or_routes'] = [];
$GLOBALS['__or_abilities'] = [];
$GLOBALS['__or_rows'] = [
    ['option_id' => 1, 'option_name' => 'mad4b_layout_backup_old1', 'option_value' => str_repeat('a', 100), 'autoload' => 'off'],
    ['option_id' => 2, 'option_name' => 'mad4b_layout_backup_old2', 'option_value' => str_repeat('b', 200), 'autoload' => 'off'],
    ['option_id' => 3, 'option_name' => 'mad4b_layout_backup_new1', 'option_value' => str_repeat('c', 300), 'autoload' => 'off'],
    ['option_id' => 4, 'option_name' => '_transient_timeout_exp1', 'option_value' => (string)(time() - 600), 'autoload' => 'off'],
    ['option_id' => 5, 'option_name' => '_transient_exp1', 'option_value' => 'stale', 'autoload' => 'off'],
    ['option_id' => 6, 'option_name' => '_transient_timeout_live1', 'option_value' => (string)(time() + 3600), 'autoload' => 'off'],
    ['option_id' => 7, 'option_name' => '_transient_live1', 'option_value' => 'fresh', 'autoload' => 'off'],
    ['option_id' => 8, 'option_name' => 'mad4b_wpml_design_backup_100_old', 'option_value' => str_repeat('w', 500), 'autoload' => 'off'],
    ['option_id' => 9, 'option_name' => 'mad4b_wpml_design_backup_100_new', 'option_value' => str_repeat('w', 500), 'autoload' => 'off'],
    ['option_id' => 10, 'option_name' => 'mad4b_central_broker_heartbeat_nonce_v1_old', 'option_value' => (string)(time() - 90000), 'autoload' => 'off'],
    ['option_id' => 11, 'option_name' => 'mad4b_central_broker_heartbeat_nonce_v1_fresh', 'option_value' => (string)(time() - 60), 'autoload' => 'off'],
    ['option_id' => 12, 'option_name' => 'mad4b_central_broker_signing_public_v1', 'option_value' => 'ACTIVE_SIGNING_KEY', 'autoload' => 'off'],
];

$GLOBALS['wpdb'] = new class {
    public string $options = 'wp_options';
    public function esc_like(string $s): string { return addcslashes($s, '_%\\'); }
    public function prepare(string $q, ...$a): string {
        $i = 0;
        return preg_replace_callback('/%[sd]/', static function ($m) use ($a, &$i) {
            $v = $a[$i++] ?? '';
            return $m[0] === '%d' ? (string)(int)$v : "'" . addslashes((string)$v) . "'";
        }, $q);
    }
    public function get_var(string $q) { return '1'; }
    public function get_row(string $q) {
        $cnt = count($GLOBALS['__or_rows']); $bytes = 0;
        foreach ($GLOBALS['__or_rows'] as $r) $bytes += strlen($r['option_value']);
        return (object)['cnt' => $cnt, 'bytes' => $bytes];
    }
    public function get_results(string $q): array {
        $out = [];
        if (preg_match("/option_name LIKE '([^']+)'/", $q, $m)) {
            $pat = str_replace(['\\_', '\\%', '%'], ['_', '%', ''], stripslashes($m[1]));
            $expiredOnly = strpos($q, 'CAST(option_value AS UNSIGNED) <') !== false;
            $now = time();
            foreach ($GLOBALS['__or_rows'] as $r) {
                if (strpos($r['option_name'], $pat) !== 0) continue;
                $cutoff = $now;
                if (preg_match('/CAST\(option_value AS UNSIGNED\) < (\d+)/', $q, $cm)) $cutoff = (int)$cm[1];
                if ($expiredOnly && (!preg_match('/^\d+$/', (string)$r['option_value']) || (int)$r['option_value'] <= 0 || (int)$r['option_value'] >= $cutoff)) continue;
                $out[] = (object)['option_id' => $r['option_id'], 'option_name' => $r['option_name'], 'bytes' => strlen($r['option_value'])];
            }
            usort($out, static fn($a, $b) => strpos($q, 'DESC') !== false ? ($b->option_id <=> $a->option_id) : ($a->option_id <=> $b->option_id));
            if (preg_match('/LIMIT (\d+)/', $q, $lm)) $out = array_slice($out, 0, (int)$lm[1]);
        }
        return $out;
    }
    public function query(string $q): int {
        if (preg_match('/option_id IN \(([^)]+)\)/', $q, $m)) {
            $ids = array_map('intval', explode(',', $m[1]));
            $GLOBALS['__or_rows'] = array_values(array_filter($GLOBALS['__or_rows'], static fn($r) => !in_array($r['option_id'], $ids, true)));
            return count($ids);
        }
        if (preg_match("/option_name IN \('([^']+)', '([^']+)'\)/", $q, $m)) {
            $names = [$m[1], $m[2]];
            $GLOBALS['__or_rows'] = array_values(array_filter($GLOBALS['__or_rows'], static fn($r) => !in_array($r['option_name'], $names, true)));
            return 2;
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
if (!function_exists('get_option')) { function get_option(string $k, $d = false) { return $GLOBALS['__or_options'][$k] ?? $d; } }
if (!function_exists('update_option')) { function update_option(string $k, $v, $a = null): bool { $GLOBALS['__or_options'][$k] = $v; return true; } }
if (!function_exists('current_user_can')) { function current_user_can(string $c): bool { return $c === 'manage_options' && (bool)$GLOBALS['__or_can_manage']; } }
if (!function_exists('get_current_user_id')) { function get_current_user_id(): int { return 7; } }
if (!function_exists('get_current_blog_id')) { function get_current_blog_id(): int { return 1; } }
if (!function_exists('current_time')) { function current_time(string $t = 'mysql', $g = 0): string { return gmdate('Y-m-d H:i:s'); } }
if (!function_exists('add_action')) { function add_action(string $h, $cb, int $p = 10, int $a = 1): void {} }
if (!function_exists('register_rest_route')) { function register_rest_route(string $ns, string $r, array $a): void { $GLOBALS['__or_routes'][] = $ns . $r; } }
if (!function_exists('wp_register_ability')) { function wp_register_ability(string $n, array $a): void { $GLOBALS['__or_abilities'][] = $n; } }

require_once dirname(__DIR__) . '/includes/class-mad4b-scp-options-retention-operations.php';

$assert = static function (bool $c, string $m): void { if (!$c) { fwrite(STDERR, "FAIL: $m\n"); exit(1); } };

$st = MAD4B_SCP_Options_Retention_Operations::status(['layout-backups' => 1]);
$assert(count($st['categories']) === 20, 'expected 20 retention categories');
$assert($st['categories']['layout-backups']['prune_count'] === 2, 'expected 2 layout backups eligible');
$assert($st['categories']['expired-transients']['prune_count'] === 1, 'expected 1 expired transient eligible');

$bad = MAD4B_SCP_Options_Retention_Operations::prune(['not-allowed'], [], 10, true);
$assert(is_wp_error($bad) && $bad->get_error_code() === 'unknown_category', 'unknown category must fail');

$dry = MAD4B_SCP_Options_Retention_Operations::prune(['layout-backups', 'expired-transients'], ['layout-backups' => 1], 10, true);
$assert(!is_wp_error($dry) && $dry['dry_run'] === true && $dry['deleted_rows'] === 0 && $dry['eligible_rows'] === 3, 'dry run must not delete');
$assert(count($GLOBALS['__or_rows']) === 12, 'rows unchanged after dry run');

$live = MAD4B_SCP_Options_Retention_Operations::prune(['layout-backups', 'expired-transients'], ['layout-backups' => 1], 10, false);
$assert(!is_wp_error($live) && $live['dry_run'] === false && $live['deleted_rows'] === 3, 'live prune must delete 2 old backups + 1 expired transient');
$remainingNames = array_column($GLOBALS['__or_rows'], 'option_name');
$assert(in_array('mad4b_layout_backup_new1', $remainingNames, true), 'newest backup must be kept');
$assert(!in_array('mad4b_layout_backup_old1', $remainingNames, true), 'oldest backup must be pruned');
$assert(in_array('_transient_live1', $remainingNames, true), 'live transient must be kept');
$assert(!in_array('_transient_exp1', $remainingNames, true), 'expired transient value must be pruned');

$audit = get_option(MAD4B_SCP_Options_Retention_Operations::AUDIT_OPTION, []);
$assert(is_array($audit) && count($audit) === 1 && $audit[0]['deleted_rows'] === 3, 'audit must record prune');

MAD4B_SCP_Options_Retention_Operations::routes();
MAD4B_SCP_Options_Retention_Operations::register_abilities();
$assert(count($GLOBALS['__or_routes']) === 2, 'expected 2 REST routes');
foreach (['mad4b/options-retention-status', 'mad4b/options-retention-prune'] as $ab) {
    $assert(in_array($ab, $GLOBALS['__or_abilities'], true), "missing ability: $ab");
}


$live2 = MAD4B_SCP_Options_Retention_Operations::prune(['wpml-design-backups', 'central-broker-heartbeat-nonces'], ['wpml-design-backups' => 1], 10, false);
$assert(!is_wp_error($live2) && $live2['deleted_rows'] === 2, 'must prune 1 old wpml backup and 1 expired broker nonce');
$rem2 = array_column($GLOBALS['__or_rows'], 'option_name');
$assert(in_array('mad4b_wpml_design_backup_100_new', $rem2, true), 'newest wpml backup must stay');
$assert(!in_array('mad4b_wpml_design_backup_100_old', $rem2, true), 'oldest wpml backup must be pruned');
$assert(in_array('mad4b_central_broker_heartbeat_nonce_v1_fresh', $rem2, true), 'fresh <24h broker nonce must stay');
$assert(!in_array('mad4b_central_broker_heartbeat_nonce_v1_old', $rem2, true), 'expired >24h broker nonce must be pruned');
$assert(in_array('mad4b_central_broker_signing_public_v1', $rem2, true), 'active signing key must NEVER be touched');

$st28 = MAD4B_SCP_Options_Retention_Operations::status();
assert(isset($st28["categories"]["dfsb-before-backups"]) && isset($st28["categories"]["css-reconcile-backups"]));
echo "PASS: options-retention-operations-hermetic\n";
