<?php
declare(strict_types=1);
define('ABSPATH', __DIR__ . '/');
require_once __DIR__ . '/../modules/operations/class-mad4b-elementor-template-integrity-v1.php';

// Test 1: Detect broken shortcode + template_id + reviews-section drift
$tree = [
    ['id' => 'hdr', 'elType' => 'container', 'settings' => [], 'elements' => []],
    [
        'id' => 'sec',
        'elType' => 'container',
        'settings' => ['flex_direction' => 'row', 'css_classes' => 'mad4b-role-reviews-section'],
        'elements' => [
            ['id' => 'gal', 'elType' => 'container', 'settings' => ['css_classes' => '', 'jedv_enabled' => 'no'], 'elements' => []],
            [
                'id' => 'tabs',
                'elType' => 'container',
                'settings' => ['jedv_enabled' => 'yes', 'jedv_conditions' => [['jedv_condition' => 'query-has-items']]],
                'elements' => [
                    ['id' => 'w1', 'elType' => 'widget', 'widgetType' => 'shortcode', 'settings' => ['shortcode' => '[elementor-template id="43761"]'], 'elements' => []],
                    ['id' => 'w2', 'elType' => 'widget', 'widgetType' => 'template', 'settings' => ['template_id' => '56114'], 'elements' => []],
                ],
            ],
        ],
    ],
];

$statuses = [46574 => 'publish', 43597 => 'publish'];
$audit = MAD4B_Elementor_Template_Integrity_V1::inspect_tree($tree, static fn(int $id) => $statuses[$id] ?? false);
if (count($audit['broken_refs']) !== 2) {
    fwrite(STDERR, "FAIL: expected 2 broken refs\n");
    exit(1);
}
if (count($audit['reviews_errors']) < 4) {
    fwrite(STDERR, "FAIL: expected reviews drift errors\n");
    exit(1);
}

// Test 2: Remap shortcode_template_id + template_id cleanly
$remapped = MAD4B_Elementor_Template_Integrity_V1::remap_tree($tree, [
    'shortcode_template_id' => ['43761' => '46574'],
    'template_id'           => ['56114' => '43597'],
]);
if (count($remapped['changes']) !== 2) {
    fwrite(STDERR, "FAIL: expected 2 remap changes\n");
    exit(1);
}
$after = MAD4B_Elementor_Template_Integrity_V1::inspect_tree($remapped['tree'], static fn(int $id) => $statuses[$id] ?? false);
if (count($after['broken_refs']) !== 0) {
    fwrite(STDERR, "FAIL: expected 0 broken refs after remap\n");
    exit(1);
}

echo "PASS: elementor-template-integrity-hermetic (broken_refs + reviews_drift + shortcode/template remap)\n";
