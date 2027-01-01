<?php
/**
 * Hermetic CI regression contract for PR #1353 readiness coverage:
 * 18 newly-mapped abilities/services, 10 context-authority REST routes,
 * and 3 SCP behavior files. Non-authorizing; no live runtime claim.
 */
declare(strict_types=1);

$root = dirname(__DIR__, 4);
$checks = 0;

$assert = static function (bool $cond, string $msg) use (&$checks): void {
    $checks++;
    if (!$cond) {
        fwrite(STDERR, "FAIL: {$msg}\n");
        exit(1);
    }
};

$files = [
    'wp-content/plugins/mad4b-site-control-plane/includes/000-mad4b-frontend-admin-plugin-defer.php',
    'wp-content/plugins/mad4b-site-control-plane/includes/000-mad4b-host-v3-root-trust.php',
    'wp-content/plugins/mad4b-site-control-plane/includes/000-mad4b-portable-tenant-loader.php',
    'wp-content/plugins/mad4b-site-control-plane/includes/425-mad4b-original305-remote-handoff.php',
    'wp-content/plugins/mad4b-site-control-plane/includes/430-mad4b-host-authority-human-ui.php',
    'wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-content-completeness.php',
    'wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-context-authority.php',
    'wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-dynamic-enrichment-gate-policies.php',
    'wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-dynamic-enrichment-rules.php',
    'wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-entity-label-enricher-v1.php',
    'wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-grid-policy.php',
    'wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-locale-experience-alerts.php',
    'wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-operational-remediation.php',
    'wp-content/plugins/mad4b-site-control-plane/includes/mad4b-jsf-css-guarantee.php',
    'wp-content/plugins/mad4b-site-control-plane/includes/mad4b-language-consistency-guard.php',
    'wp-content/plugins/mad4b-site-control-plane/includes/trait-mad4b-scp-dynamic-enrichment-gate-policies-admin.php',
    'wp-content/plugins/mad4b-site-control-plane/includes/trait-mad4b-scp-dynamic-enrichment-rules-admin.php',
];

foreach ($files as $rel) {
    $path = $root . '/' . $rel;
    $assert(is_file($path), "file exists: {$rel}");
    $src = file_get_contents($path);
    $assert(is_string($src) && str_contains($src, 'ABSPATH'), "ABSPATH guard present: {$rel}");
}

$rules = file_get_contents($root . '/wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-dynamic-enrichment-rules.php');
foreach (['mad4b/dynamic-enrichment-list', 'mad4b/dynamic-enrichment-queue', 'mad4b/dynamic-enrichment-submit-evidence'] as $ab) {
    $assert(is_string($rules) && str_contains($rules, $ab), "ability registered: {$ab}");
}

$gates = file_get_contents($root . '/wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-dynamic-enrichment-gate-policies.php');
foreach (['mad4b/enrichment-gate-audit-existing', 'mad4b/enrichment-gate-policy-get'] as $ab) {
    $assert(is_string($gates) && str_contains($gates, $ab), "ability registered: {$ab}");
}

$ctx = file_get_contents($root . '/wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-context-authority.php');
foreach ([
    '/context/foreign-recycle/apply',
    '/context/foreign-recycle/plan',
    '/context/foreign-recycle/status',
    '/context/profile',
    '/context/review-policy',
    '/context/review-queue',
    '/context/sources',
    '/context/sources/policy',
    '/context/sources/remove',
    '/context/status',
] as $route) {
    $assert(is_string($ctx) && str_contains($ctx, $route), "context route present: {$route}");
}
$assert(is_string($ctx) && str_contains($ctx, 'permission_callback'), 'context authority defines permission_callback');

echo "PASS: pr1353-readiness-surface-contract ({$checks} checks)\n";
