<?php
declare(strict_types=1);

if (!defined('ABSPATH')) {
    define('ABSPATH', __DIR__ . '/');
}

$GLOBALS['__scp_test_options'] = [];
$GLOBALS['__scp_test_can_manage'] = true;
$GLOBALS['__scp_test_routes'] = [];
$GLOBALS['__scp_test_abilities'] = [];
$GLOBALS['wpdb'] = new class {
    public string $postmeta = 'wp_postmeta';
    public function prepare(string $q, ...$a): string { return $q; }
    public function get_var(string $q) { return '1'; }
    public function query(string $q) { return 1; }
};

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
if (!function_exists('is_wp_error')) { function is_wp_error($t): bool { return $t instanceof WP_Error; } }
if (!function_exists('get_option')) {
    function get_option(string $k, $d = false) { return array_key_exists($k, $GLOBALS['__scp_test_options']) ? $GLOBALS['__scp_test_options'][$k] : $d; }
}
if (!function_exists('update_option')) {
    function update_option(string $k, $v, $a = null): bool { $GLOBALS['__scp_test_options'][$k] = $v; return true; }
}
if (!function_exists('absint')) { function absint($v): int { return abs((int) $v); } }
if (!function_exists('current_user_can')) { function current_user_can(string $c): bool { return $c === 'manage_options' && (bool) $GLOBALS['__scp_test_can_manage']; } }
if (!function_exists('get_current_user_id')) { function get_current_user_id(): int { return 7; } }
if (!function_exists('get_current_blog_id')) { function get_current_blog_id(): int { return 1; } }
if (!function_exists('current_time')) { function current_time(string $t = 'mysql', $g = 0): string { return gmdate('Y-m-d H:i:s'); } }
if (!function_exists('do_action')) { function do_action(string $h, ...$a): void {} }
if (!function_exists('home_url')) { function home_url(string $p = ''): string { return 'https://example.test' . $p; } }
if (!function_exists('wp_json_encode')) { function wp_json_encode($v) { return json_encode($v); } }
if (!function_exists('sanitize_text_field')) { function sanitize_text_field($v): string { return trim(strip_tags((string) $v)); } }
if (!function_exists('sanitize_key')) { function sanitize_key($v): string { return preg_replace('/[^a-z0-9_\-]/', '', strtolower((string) $v)); } }
if (!function_exists('add_action')) { function add_action(string $h, $cb, int $p = 10, int $a = 1): void {} }
if (!function_exists('register_rest_route')) { function register_rest_route(string $ns, string $r, array $a): void { $GLOBALS['__scp_test_routes'][] = $ns . $r; } }
if (!function_exists('wp_register_ability')) { function wp_register_ability(string $n, array $a): void { $GLOBALS['__scp_test_abilities'][] = $n; } }

require_once dirname(__DIR__) . '/includes/class-mad4b-scp-site-policy-operations.php';

$assert = static function (bool $cond, string $msg): void {
    if (!$cond) { fwrite(STDERR, "FAIL: {$msg}\n"); exit(1); }
};

$opts = MAD4B_SCP_Site_Policy_Operations::list_site_options();
$optPages = array_keys($opts['pages'] ?? []);
$assert(count($optPages) === 10, 'expected 10 site option pages');
foreach (['destination-activation', 'etg-dynamic-pricing-controls'] as $reqPage) {
    $assert(in_array($reqPage, $optPages, true), "missing site option page: {$reqPage}");
}

$etgRead = MAD4B_SCP_Site_Policy_Operations::read_site_option('etg-dynamic-pricing-controls');
$assert(!is_wp_error($etgRead) && ($etgRead['storage'] ?? '') === 'flat_prefix' && (int) ($etgRead['total_keys'] ?? 0) === 36, 'etg flat_prefix must expose 36 keys');
$etgBadKey = MAD4B_SCP_Site_Policy_Operations::update_site_option('etg-dynamic-pricing-controls', ['unlisted_key' => 'x'], 0, false);
$assert(is_wp_error($etgBadKey) && $etgBadKey->get_error_code() === 'unknown_key', 'flat_prefix must reject unknown keys');
$etgDry = MAD4B_SCP_Site_Policy_Operations::update_site_option('etg-dynamic-pricing-controls', ['default_currency' => 'USD'], 0, true);
$assert(!is_wp_error($etgDry) && !empty($etgDry['dry_run']) && ($etgDry['changed_count'] ?? 0) === 1, 'flat_prefix dry run must succeed');
$etgWrite = MAD4B_SCP_Site_Policy_Operations::update_site_option('etg-dynamic-pricing-controls', ['default_currency' => 'USD', 'tax_percent' => '14'], 0, false);
$assert(!is_wp_error($etgWrite) && (int) ($etgWrite['revision'] ?? 0) === 1, 'flat_prefix write must bump revision');
$assert(get_option('etg-dynamic-pricing-controls_default_currency') === 'USD', 'flat_prefix must persist prefixed option');
$etgConflict = MAD4B_SCP_Site_Policy_Operations::update_site_option('etg-dynamic-pricing-controls', ['tax_percent' => '15'], 0, false);
$assert(is_wp_error($etgConflict) && $etgConflict->get_error_code() === 'revision_conflict', 'flat_prefix must enforce CAS revision');

$pols = MAD4B_SCP_Site_Policy_Operations::list_domain_policies();
$polSlugs = array_keys($pols['policies'] ?? []);
$assert(count($polSlugs) === 67, 'expected 67 domain policies');
foreach ([
    'pricing-registry', 'commerce-policy-registry', 'smart-seo-registry', 'readiness-email-policy', 'company-operations-policy',
    'booking-experience-market-defaults', 'booking-experience-market-price-rules', 'booking-experience-additional-post-types',
    'age-collection-policy', 'age-occupancy-fluent-forms', 'component-pricing-defaults', 'cost-source-registry',
    'guide-daily-base-cost', 'ground-provider-profiles', 'stay-supplier-precedence', 'transport-self-pricing-controls', 'unified-date-policy',
    'commerce-advance-accounting', 'commerce-intake-routing', 'commerce-request-lifecycle', 'commerce-request-review-board',
    'commerce-management-companies', 'commerce-contact-bridge-sources', 'commerce-crm-metadata-projection', 'commerce-event-bridge', 'commerce-composition-rate-relations',
    'brand-asset-bundles', 'destination-path-aliases', 'media-governance-policy', 'term-media-quarantine',
    'company-legal-pages', 'legal-reference-sources', 'licensed-media-credits', 'media-review-central-default',
    'content-completeness-rules', 'content-readiness-rules', 'content-readiness-workflow', 'content-experience-profiles',
    'translation-execution-policy', 'translation-governance-activation', 'wpml-auto-qualification-policy',
    'serp-presentation-policy', 'tour-visibility-recovery-policy', 'dfsb-settings', 'dfsb-environment-modes',
    'distribution-channels', 'hub-auto-distribute', 'hub-nile-publication', 'hub-workflow-triggers',
    'hub-execution-router', 'hub-adaptive-budget', 'jetengine-field-modes', 'jetengine-module-flags',
    'contact-builder', 'tour-css-delivery-policy', 'tour-css-segments-policy', 'cwv-settings',
] as $extra) {
    $assert(in_array($extra, $polSlugs, true), "missing expanded registry: {$extra}");
}
$commOk = MAD4B_SCP_Site_Policy_Operations::update_domain_policy('commerce-intake-routing', ['default_queue' => 'sales'], 0, false);
$assert(!is_wp_error($commOk) && (int) ($commOk['revision'] ?? 0) === 1 && ($commOk['values']['default_queue'] ?? '') === 'sales', 'commerce-intake-routing update must persist');
$seoOk = MAD4B_SCP_Site_Policy_Operations::update_domain_policy('dfsb-settings', ['canonical_mode' => 'strict'], 0, false);
$assert(!is_wp_error($seoOk) && (int) ($seoOk['revision'] ?? 0) === 1 && ($seoOk['values']['canonical_mode'] ?? '') === 'strict', 'dfsb-settings update must persist');

$assert(MAD4B_SCP_Site_Policy_Operations::can_manage() === true, 'admin should manage');
$GLOBALS['__scp_test_can_manage'] = false;
$assert(MAD4B_SCP_Site_Policy_Operations::can_manage() === false, 'non-admin must be denied');
$GLOBALS['__scp_test_can_manage'] = true;

$assert(is_wp_error(MAD4B_SCP_Site_Policy_Operations::read_site_option('nonexistent')), 'unknown site option must fail');
$assert(is_wp_error(MAD4B_SCP_Site_Policy_Operations::read_domain_policy('nonexistent')), 'unknown domain policy must fail');

$badSecret = MAD4B_SCP_Site_Policy_Operations::update_site_option('company-info', ['stripe_api_key' => 'sk_live_x'], 0, false);
$assert(is_wp_error($badSecret), 'secret-like keys must be rejected');

$dry = MAD4B_SCP_Site_Policy_Operations::update_domain_policy('market-targeting', ['excluded_countries' => []], 0, true);
$assert(!is_wp_error($dry) && !empty($dry['dry_run']), 'dry run must succeed');
$assert((int) MAD4B_SCP_Site_Policy_Operations::read_domain_policy('market-targeting')['revision'] === 0, 'dry run must not bump revision');

$badRev = MAD4B_SCP_Site_Policy_Operations::update_domain_policy('market-targeting', ['excluded_countries' => []], 5, false);
$assert(is_wp_error($badRev), 'revision mismatch must fail');

$ok = MAD4B_SCP_Site_Policy_Operations::update_domain_policy('pricing-registry', ['currency' => 'USD'], 0, false);
$assert(!is_wp_error($ok) && (int) ($ok['revision'] ?? 0) === 1, 'pricing-registry patch must increment revision');
$read = MAD4B_SCP_Site_Policy_Operations::read_domain_policy('pricing-registry');
$assert(($read['values']['currency'] ?? '') === 'USD', 'pricing-registry value must persist');
$audit = get_option(MAD4B_SCP_Site_Policy_Operations::AUDIT_OPTION, []);
$assert(is_array($audit) && count($audit) === 4, 'audit log must record 1 entry');

MAD4B_SCP_Site_Policy_Operations::routes();
MAD4B_SCP_Site_Policy_Operations::register_abilities();
$assert(count($GLOBALS['__scp_test_routes']) >= 4, 'expected >=4 REST routes');
foreach (['mad4b/site-options-read', 'mad4b/site-options-update', 'mad4b/domain-policies-read', 'mad4b/domain-policies-update'] as $ab) {
    $assert(in_array($ab, $GLOBALS['__scp_test_abilities'], true), "missing ability: {$ab}");
}

echo "PASS: site-policy-operations-hermetic\n";
