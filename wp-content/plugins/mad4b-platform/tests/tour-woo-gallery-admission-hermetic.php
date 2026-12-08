<?php

define('ABSPATH', __DIR__);
$GLOBALS['gallery_admission_test'] = [
    'admin' => false,
    'ajax' => false,
    'preview' => false,
    'method' => 'GET',
    'post_type' => 'tours-and-activities',
    'tour_id' => 501,
    'tour' => (object)['post_status' => 'publish', 'post_content' => 'Tour content'],
    'meta' => [501 => ['_elementor_data' => '{}']],
    'templates' => [24784 => '[]', 48366 => '[]', 48317 => '[]'],
    'exception' => false,
    'dequeued' => [],
    'callbacks' => [],
];

function add_action(string $hook, $callback, int $priority = 10, int $accepted_args = 1): void {
    $GLOBALS['gallery_admission_test']['callbacks'][$hook][] = $callback;
}
function is_admin(): bool { return $GLOBALS['gallery_admission_test']['admin']; }
function wp_doing_ajax(): bool { return $GLOBALS['gallery_admission_test']['ajax']; }
function is_preview(): bool { return $GLOBALS['gallery_admission_test']['preview']; }
function is_singular(string $type): bool { return $GLOBALS['gallery_admission_test']['post_type'] === $type; }
function absint($value): int { return abs((int)$value); }
function get_queried_object_id(): int { return $GLOBALS['gallery_admission_test']['tour_id']; }
function get_post(int $post_id) {
    return $post_id === $GLOBALS['gallery_admission_test']['tour_id']
        ? $GLOBALS['gallery_admission_test']['tour']
        : null;
}
function get_post_meta(int $post_id, string $key, bool $single = false) {
    if (isset($GLOBALS['gallery_admission_test']['meta'][$post_id])
        && array_key_exists($key, $GLOBALS['gallery_admission_test']['meta'][$post_id])) {
        return $GLOBALS['gallery_admission_test']['meta'][$post_id][$key];
    }
    return $GLOBALS['gallery_admission_test']['templates'][$post_id] ?? '';
}
function apply_filters(string $tag, $value, ...$args) {
    if ($tag === 'mad4b/tour/needs_woocommerce_product_gallery') {
        return $GLOBALS['gallery_admission_test']['exception'];
    }
    return $value;
}
function wp_dequeue_script(string $handle): void {
    $GLOBALS['gallery_admission_test']['dequeued'][] = $handle;
}

require dirname(__DIR__).'/modules/presentation/mu-batch/440-mad4b-tour-woo-gallery-js-admission.php';

function gallery_admission_expect(bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
}
function gallery_admission_run(array $overrides = []): array {
    $GLOBALS['gallery_admission_test'] = array_replace($GLOBALS['gallery_admission_test'], $overrides);
    $GLOBALS['gallery_admission_test']['dequeued'] = [];
    $_SERVER['REQUEST_METHOD'] = $GLOBALS['gallery_admission_test']['method'];
    $callbacks = $GLOBALS['gallery_admission_test']['callbacks']['wp_enqueue_scripts'] ?? [];
    gallery_admission_expect(count($callbacks) === 1, 'expected one gallery admission callback');
    $callbacks[0]();
    return $GLOBALS['gallery_admission_test']['dequeued'];
}

$expected = ['wc-single-product', 'wc-zoom', 'wc-flexslider', 'wc-photoswipe', 'wc-photoswipe-ui-default'];
gallery_admission_expect(gallery_admission_run() === $expected, 'eligible published Tour did not dequeue exactly the gallery handles');

gallery_admission_expect(gallery_admission_run(['admin' => true]) === [], 'admin request changed scripts');
gallery_admission_expect(gallery_admission_run(['admin' => false, 'ajax' => true]) === [], 'AJAX request changed scripts');
gallery_admission_expect(gallery_admission_run(['ajax' => false, 'preview' => true]) === [], 'preview request changed scripts');
gallery_admission_expect(gallery_admission_run(['preview' => false, 'method' => 'POST']) === [], 'non-GET request changed scripts');
gallery_admission_expect(gallery_admission_run(['method' => 'GET', 'post_type' => 'product']) === [], 'non-Tour page changed scripts');
gallery_admission_expect(gallery_admission_run(['post_type' => 'tours-and-activities', 'tour' => (object)['post_status' => 'draft', 'post_content' => 'Tour content']]) === [], 'unpublished Tour changed scripts');
gallery_admission_expect(gallery_admission_run(['tour' => (object)['post_status' => 'publish', 'post_content' => '[product_page id="1"]']]) === [], 'authored product gallery was suppressed');
gallery_admission_expect(gallery_admission_run(['tour' => (object)['post_status' => 'publish', 'post_content' => 'Tour content'], 'exception' => true]) === [], 'explicit gallery exception was ignored');
gallery_admission_expect(gallery_admission_run(['exception' => false, 'templates' => [24784 => '', 48366 => '[]', 48317 => '[]']]) === [], 'missing template data did not fail safe');
gallery_admission_expect(gallery_admission_run(['templates' => [24784 => '[]', 48366 => 'woocommerce-product-gallery', 48317 => '[]']]) === [], 'template gallery was suppressed');

echo "tour Woo gallery admission request/data/handle contract PASS\n";
