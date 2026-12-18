<?php
declare(strict_types=1);

if (!defined('ABSPATH')) {
    define('ABSPATH', __DIR__ . '/');
}

$GLOBALS['__cc_test_options'] = [];
$GLOBALS['__cc_test_can_manage'] = true;
$GLOBALS['__cc_test_routes'] = [];
$GLOBALS['__cc_test_abilities'] = [];

if (!class_exists('WP_Error')) {
    class WP_Error {
        public string $code;
        public string $message;
        public $data;
        public function __construct(string $code = '', string $message = '', $data = null) {
            $this->code = $code;
            $this->message = $message;
            $this->data = $data;
        }
        public function get_error_code(): string { return $this->code; }
        public function get_error_message(): string { return $this->message; }
    }
}
if (!function_exists('is_wp_error')) {
    function is_wp_error($thing): bool { return $thing instanceof WP_Error; }
}
if (!function_exists('get_option')) {
    function get_option(string $key, $default = false) {
        return array_key_exists($key, $GLOBALS['__cc_test_options']) ? $GLOBALS['__cc_test_options'][$key] : $default;
    }
}
if (!function_exists('update_option')) {
    function update_option(string $key, $value, $autoload = null): bool {
        $GLOBALS['__cc_test_options'][$key] = $value;
        return true;
    }
}
if (!function_exists('absint')) {
    function absint($v): int { return abs((int) $v); }
}
if (!function_exists('current_user_can')) {
    function current_user_can(string $cap): bool { return $cap === 'manage_options' && (bool) $GLOBALS['__cc_test_can_manage']; }
}
if (!function_exists('get_current_user_id')) {
    function get_current_user_id(): int { return 42; }
}
if (!function_exists('wp_json_encode')) {
    function wp_json_encode($v) { return json_encode($v); }
}
if (!function_exists('sanitize_text_field')) {
    function sanitize_text_field($v): string { return trim(strip_tags((string) $v)); }
}
if (!function_exists('sanitize_key')) {
    function sanitize_key($v): string { return preg_replace('/[^a-z0-9_\-]/', '', strtolower((string) $v)); }
}
if (!function_exists('wp_kses_post')) {
    function wp_kses_post($v): string { return (string) $v; }
}
if (!function_exists('add_action')) {
    function add_action(string $hook, $cb, int $p = 10, int $a = 1): void {}
}
if (!function_exists('register_rest_route')) {
    function register_rest_route(string $ns, string $route, array $args): void {
        $GLOBALS['__cc_test_routes'][] = $ns . $route;
    }
}
if (!function_exists('wp_register_ability')) {
    function wp_register_ability(string $name, array $args): void {
        $GLOBALS['__cc_test_abilities'][] = $name;
    }
}

if (!function_exists('get_current_blog_id')) { function get_current_blog_id(): int { return 1; } }
if (!function_exists('do_action')) { function do_action(string $h, ...$a): void {} }
if (!function_exists('home_url')) { function home_url(string $p = ""): string { return "https://example.test" . $p; } }

if (!isset($GLOBALS['wpdb'])) {
    $GLOBALS['wpdb'] = new class {
        public string $postmeta = 'wp_postmeta';
        public function prepare(string $q, ...$a): string { return $q; }
        public function get_var(string $q) { return "1"; }
        public function query(string $q) { return 1; }
    };
}

if (!function_exists('current_time')) { function current_time(string $t = "mysql", $g = 0): string { return gmdate("Y-m-d H:i:s"); } }

require_once dirname(__DIR__) . '/includes/CompanyPolicyLibraryRest.php';

use Commerce\Composition\CompanyPolicyLibraryRest;

$assert = static function (bool $cond, string $msg): void {
    if (!$cond) {
        fwrite(STDERR, "FAIL: {$msg}\n");
        exit(1);
    }
};

$allowed = CompanyPolicyLibraryRest::allowedKeys();
$assert(in_array('booking_en', $allowed, true), 'booking_en must be allowed');
$assert(in_array('commerce_cancellation_standard_bands', $allowed, true), 'standard bands must be allowed');

$assert(CompanyPolicyLibraryRest::canManage() === true, 'admin should manage');
$GLOBALS['__cc_test_can_manage'] = false;
$assert(CompanyPolicyLibraryRest::canManage() === false, 'non-admin must not manage');
$GLOBALS['__cc_test_can_manage'] = true;

$snap0 = CompanyPolicyLibraryRest::snapshot();
$assert(($snap0['contract'] ?? '') === CompanyPolicyLibraryRest::CONTRACT, 'contract mismatch');
$assert((int) ($snap0['revision'] ?? -1) === 0, 'initial revision must be 0');

$badKey = CompanyPolicyLibraryRest::applyPatch(['unknown_secret_key' => 'x'], 0, false);
$assert(is_wp_error($badKey), 'unknown key must return WP_Error');

$badBand = CompanyPolicyLibraryRest::applyPatch(['commerce_cancellation_standard_bands' => 'not-an-array'], 0, false);
$assert(is_wp_error($badBand), 'invalid band must return WP_Error');

$dry = CompanyPolicyLibraryRest::applyPatch(['booking_en' => 'Standard terms'], 0, true);
$assert(!is_wp_error($dry) && !empty($dry['dry_run']), 'dry run must succeed');
$assert((int) CompanyPolicyLibraryRest::snapshot()['revision'] === 0, 'dry run must not bump revision');

$badRev = CompanyPolicyLibraryRest::applyPatch(['booking_en' => 'Standard terms'], 99, false);
$assert(is_wp_error($badRev), 'revision mismatch must fail');

$ok = CompanyPolicyLibraryRest::applyPatch([
    'booking_en' => 'Confirmed booking terms.',
    'commerce_cancellation_standard_bands' => [
        ['min_days' => 14, 'max_days' => 365, 'fee_percent' => 0],
        ['min_days' => 7, 'max_days' => 13, 'fee_percent' => 50],
    ],
], 0, false);
$assert(!is_wp_error($ok), 'valid patch must succeed');
$assert((int) ($ok['revision'] ?? 0) === 1, 'revision must increment to 1');

$snap1 = CompanyPolicyLibraryRest::snapshot();
$assert(($snap1['values']['booking_en'] ?? '') === 'Confirmed booking terms.', 'value must persist');
$audit = get_option(CompanyPolicyLibraryRest::AUDIT_OPTION, []);
$assert(is_array($audit) && count($audit) === 1, 'audit log must record 1 entry');

CompanyPolicyLibraryRest::routes();
CompanyPolicyLibraryRest::registerAbilities();
$assert(count($GLOBALS['__cc_test_routes']) >= 1, 'REST route must register');
$assert(in_array('commerce-composition/company-policy-library-read', $GLOBALS['__cc_test_abilities'], true), 'read ability must register');
$assert(in_array('commerce-composition/company-policy-library-update', $GLOBALS['__cc_test_abilities'], true), 'update ability must register');

echo "PASS: company-policy-library-rest-hermetic\n";
