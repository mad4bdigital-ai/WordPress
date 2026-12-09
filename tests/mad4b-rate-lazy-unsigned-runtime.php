<?php
/** Read-only WP-CLI smoke test for native JetEngine rate AJAX admission. */
if (!defined('ABSPATH') || !class_exists('MAD4B_Tour_Rates_Native_Lazy_V1')) {
    throw new RuntimeException('RATE_LAZY_CLASS_MISSING');
}
$class = 'MAD4B_Tour_Rates_Native_Lazy_V1';
$hooks = [
    ['jet-engine/listing/grid/lazy-load/ensure-assets', 'native_asset_ensure', 80],
    ['jet-engine/listing/content/elementor', 'capture_native_asset_receipt', PHP_INT_MAX],
    ['shutdown', 'asset_qa_receipt', PHP_INT_MAX],
    ['jet-engine/listing/grid/is_lazy_load', 'lazy', 50],
    ['jet-engine/listing/grid/lazy-load/options', 'options', 50],
    ['wp_footer', 'qa', 999],
    ['jet-engine/ajax-handlers/before-call-handler', 'verify_signed_rate_ajax', 10],
    ['jet-engine/query-builder/types/posts-query/args', 'maintain_verified_query', 999],
    ['jet-engine/listings/frontend/setup-data', 'capture_rate', 500],
    ['elementor/frontend/builder_content_data', 'restore_elementor_rate', PHP_INT_MAX],
];
foreach ($hooks as [$name, $method, $priority]) {
    if (has_filter($name, [$class, $method]) !== $priority) {
        throw new RuntimeException('RATE_LAZY_HOOK_MISMATCH: ' . $name);
    }
}
if ($class::trusted_ajax_language(0) !== '') {
    throw new RuntimeException('UNSIGNED_LANGUAGE_ACCEPTED');
}
$class::verify_signed_rate_ajax();
if ($class::trusted_ajax_language(123) !== '') {
    throw new RuntimeException('UNSIGNED_REQUEST_ACCEPTED');
}
$nodes = [['id' => 'test']];
if ($class::restore_elementor_rate($nodes, 0) !== $nodes) {
    throw new RuntimeException('UNSIGNED_RENDER_MUTATED');
}
echo "RATE_LAZY_UNSIGNED_RUNTIME_PASS\n";
