<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/Diagnostics/SiteReadinessChecks.php';

use DynamicFilterSEOBridge\Diagnostics\SiteReadinessChecks;

function assert_same($expected, $actual, string $label): void {
    if ($expected !== $actual) {
        fwrite(STDERR, "FAIL: {$label} (expected=" . var_export($expected, true) . ", actual=" . var_export($actual, true) . ")\n");
        exit(1);
    }
}

$byId = static function (array $report): array {
    $map = array();
    foreach ($report['checks'] as $check) {
        $map[$check['id']] = $check;
    }
    return $map;
};

// 1. Fully ready site
$ok = SiteReadinessChecks::evaluate(array(
    'jsf_version'        => '3.8.3.1',
    'rate_limit_mode'    => 'external_waf_attested',
    'profiles'           => array(
        'tours' => array(
            'enabled'      => true,
            'sitemap'      => true,
            'auto_publish' => true,
            'post_types'   => array('tours'),
            'routes'       => array('/tours/'),
        ),
    ),
    'lsc_active'         => true,
    'lsc_exclude_hooked' => true,
));
assert_same('ok', $ok['overall'], 'all-ok overall');
assert_same('ok', $byId($ok)['jsf_compat']['status'], 'jsf ok');
assert_same('ok', $byId($ok)['rate_limit_backend']['status'], 'rate limit ok');
assert_same('ok', $byId($ok)['sitemap_profiles']['status'], 'sitemap ok');
assert_same('ok', $byId($ok)['litespeed_js_protection']['status'], 'lsc ok');

// 2. Site missing rate-limit attestation & sitemap profile (e.g. new site)
$missing = SiteReadinessChecks::evaluate(array(
    'jsf_version'        => '3.8.4',
    'rate_limit_mode'    => 'unavailable',
    'profiles'           => array(),
    'lsc_active'         => true,
    'lsc_exclude_hooked' => false,
));
assert_same('fail', $missing['overall'], 'missing overall');
assert_same('ok', $byId($missing)['jsf_compat']['status'], 'jsf 3.8.4 ok');
assert_same('fail', $byId($missing)['rate_limit_backend']['status'], 'rate limit fail');
assert_same('fail', $byId($missing)['sitemap_profiles']['status'], 'sitemap fail');
assert_same('warn', $byId($missing)['litespeed_js_protection']['status'], 'lsc warn');

// 3. Incompatible JSF major version
$badJsf = SiteReadinessChecks::evaluate(array(
    'jsf_version'        => '4.0.0',
    'rate_limit_mode'    => 'certified_atomic_cache',
    'profiles'           => array(
        'tours' => array(
            'enabled'      => true,
            'sitemap'      => true,
            'auto_publish' => true,
            'post_types'   => array('tours'),
            'routes'       => array('/tours/'),
        ),
    ),
    'lsc_active'         => false,
    'lsc_exclude_hooked' => false,
));
assert_same('fail', $badJsf['overall'], 'jsf major fail overall');
assert_same('fail', $byId($badJsf)['jsf_compat']['status'], 'jsf major fail');
assert_same('ok', $byId($badJsf)['litespeed_js_protection']['status'], 'lsc inactive ok');

// 4. Unknown JSF version + incomplete profile
$warn = SiteReadinessChecks::evaluate(array(
    'jsf_version'        => 'unknown',
    'rate_limit_mode'    => 'external_waf_attested',
    'profiles'           => array(
        'tours' => array(
            'enabled'      => true,
            'sitemap'      => true,
            'auto_publish' => true,
            'post_types'   => array('tours'),
            'routes'       => array('/tours/'),
        ),
        'draft' => array(
            'enabled'      => true,
            'sitemap'      => false,
            'auto_publish' => false,
            'post_types'   => array('hotels'),
            'routes'       => array(),
        ),
    ),
    'lsc_active'         => false,
    'lsc_exclude_hooked' => false,
));
assert_same('warn', $warn['overall'], 'warn overall');
assert_same('warn', $byId($warn)['jsf_compat']['status'], 'jsf unknown warn');
assert_same('warn', $byId($warn)['sitemap_profiles']['status'], 'sitemap incomplete warn');

echo "SITE_READINESS_CHECKS_SMOKE: PASS\n";
