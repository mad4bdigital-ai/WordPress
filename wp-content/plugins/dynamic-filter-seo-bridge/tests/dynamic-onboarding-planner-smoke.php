<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/Diagnostics/DynamicOnboardingPlanner.php';

use DynamicFilterSEOBridge\Diagnostics\DynamicOnboardingPlanner;

function assert_eq($expected, $actual, string $label): void {
    if ($expected !== $actual) {
        fwrite(STDERR, "FAIL: {$label} (expected=" . var_export($expected, true) . ", actual=" . var_export($actual, true) . ")\n");
        exit(1);
    }
}

// 1. New site with zero profiles discovers CPT + archive route + taxonomies + WPML languages
$proposals = DynamicOnboardingPlanner::buildProposals(array(
    'post_types' => array(
        array('slug' => 'tours', 'route' => 'tours', 'taxonomies' => array('destination', 'tour_type')),
        array('slug' => 'reviews', 'route' => '', 'taxonomies' => array('rating')),
        array('slug' => 'faq', 'route' => '/faq/', 'taxonomies' => array()),
    ),
    'languages' => array('en', 'es', 'ar'),
));
assert_eq(array('auto_tours'), array_keys($proposals), 'only CPT with route & taxonomy proposed');
assert_eq(true, $proposals['auto_tours']['enabled'], 'enabled true');
assert_eq(true, $proposals['auto_tours']['sitemap'], 'sitemap true');
assert_eq(true, $proposals['auto_tours']['auto_publish'], 'auto_publish true');
assert_eq(array('/tours/'), $proposals['auto_tours']['routes'], 'route normalized');
assert_eq(array('en', 'es', 'ar'), $proposals['auto_tours']['languages'], 'languages preserved');
assert_eq(array('destination', 'tour_type'), array_keys($proposals['auto_tours']['taxonomy_rules']), 'taxonomy rules built');

// 2. Idempotent merge never overwrites existing operator profile covering the same CPT
$merge = DynamicOnboardingPlanner::mergeMissing(
    array(
        'operator_tours' => array(
            'enabled'    => true,
            'post_types' => array('tours'),
            'routes'     => array('/custom-tours/'),
        ),
    ),
    $proposals
);
assert_eq(array(), $merge['added'], 'existing CPT skipped');
assert_eq(array('auto_tours'), $merge['skipped'], 'skipped reported');
assert_eq(array('/custom-tours/'), $merge['merged']['operator_tours']['routes'], 'operator profile untouched');

// 3. Merge adds missing CPT profile cleanly
$mergeNew = DynamicOnboardingPlanner::mergeMissing(array(), $proposals);
assert_eq(array('auto_tours'), $mergeNew['added'], 'missing profile added');
assert_eq(array(), $mergeNew['skipped'], 'nothing skipped');

echo "DYNAMIC_ONBOARDING_PLANNER_SMOKE: PASS\n";
