<?php
/** Read-only final migration admission. Execute with WP-CLI eval-file. */
if (!defined('ABSPATH')) { fwrite(STDERR, "WORDPRESS_BOOT_REQUIRED\n"); exit(2); }
$root = WPMU_PLUGIN_DIR;
$map = require WP_CONTENT_DIR . '/plugins/mad4b-platform/config/ordered-mu-map.php';
$files = glob($root . '/*.php') ?: [];
$names = array_fill_keys(array_map('basename', $files), true);
$protected = '003-mad4b-lifecycle-access.php';
$mapped_present = []; $mapped_absent = []; $mapped_different = []; $mapped_identical = [];
foreach ($map as $item) {
    [$name, $relative] = $item;
    $native = WP_CONTENT_DIR . '/plugins/' . $relative;
    if (!is_file($native)) throw new RuntimeException('NATIVE_MAP_TARGET_MISSING:' . $name);
    if (!isset($names[$name])) { $mapped_absent[] = $name; continue; }
    $mapped_present[] = $name;
    if (hash_file('sha256', $root . '/' . $name) === hash_file('sha256', $native))
        $mapped_identical[] = $name;
    else $mapped_different[] = $name;
}
$unmapped = array_values(array_diff(array_keys($names), $mapped_present));
sort($unmapped);
$result = [
    'schema' => 'mad4b-central-mu-final-migration-gate.v1',
    'scope' => 'central-staging', 'mu_files' => count($files),
    'mapped_total' => count($map), 'mapped_original_absent' => count($mapped_absent),
    'mapped_original_present' => count($mapped_present),
    'mapped_identical' => $mapped_identical,
    'mapped_different' => $mapped_different,
    'unmapped_count' => count($unmapped), 'unmapped' => $unmapped,
    'protected_present' => isset($names[$protected]),
    'ready_for_single_batch_removal' => count($unmapped) === 1 && $unmapped === [$protected] && !$mapped_different,
];
echo json_encode($result, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . "\n";
