<?php
namespace Elementor { class Plugin {} }
namespace {
define('ABSPATH', __DIR__);
$GLOBALS['hooks'] = array();
$GLOBALS['post_types'] = array(10 => 'page', 20 => 'elementor_library');
$GLOBALS['template_types'] = array(20 => 'section');
function add_action($hook, $callback, $priority = 10, $accepted_args = 1) { $GLOBALS['hooks'][$hook][] = array($callback, $accepted_args); }
function did_action($hook) { return $hook === 'wp' ? 1 : 0; }
function is_admin() { return false; }
function is_preview() { return false; }
function is_user_logged_in() { return false; }
function wp_doing_ajax() { return false; }
function get_current_blog_id() { return 1; }
function wp_generate_uuid4() { return 'trace-test-request'; }
function get_post_type($id) { return $GLOBALS['post_types'][$id] ?? null; }
function get_post_meta($id, $key, $single = false) { return $GLOBALS['template_types'][$id] ?? ''; }
function get_locale() { return 'en_US'; }
function has_filter($hook) { return false; }
function wp_parse_url($url, $component = -1) { return parse_url($url, $component); }
function wp_json_encode($value, $flags = 0) { return json_encode($value, $flags); }
class TraceDocument {
    private $id;
    public function __construct($id) { $this->id = $id; }
    public function get_id() { return $this->id; }
}
require __DIR__ . '/../includes/class-mad4b-scp-elementor-runtime-trace.php';
$class = 'MAD4B_SCP_Elementor_Runtime_Trace';
$_SERVER['REQUEST_URI'] = '/en/tours/example/?secret=not-stored';
$class::register();
if (empty($GLOBALS['hooks']['elementor/frontend/before_get_builder_content']) ||
    empty($GLOBALS['hooks']['elementor/frontend/get_builder_content'])) {
    throw new RuntimeException('native Elementor lifecycle hooks not registered');
}
$parent = new TraceDocument(10);
$child = new TraceDocument(20);
$class::begin_document($parent, false);
$class::begin_document($child, false);
$class::end_document($child, false, true);
$class::end_document($parent, false, false);
$snapshot = $class::snapshot();
if ($snapshot['event_count'] !== 2 || !$snapshot['trace_complete']) {
    throw new RuntimeException('nested trace did not close cleanly');
}
if ($snapshot['events'][1]['parent_document_id'] !== 10 ||
    $snapshot['events'][1]['invocation_kind'] !== 'nested_document_render') {
    throw new RuntimeException('nested parent identity missing');
}
if ($snapshot['rendered_documents'] !== array(10, 20)) {
    throw new RuntimeException('completed document projection mismatch');
}
if ($snapshot['php_callsite_verified'] || $snapshot['dom_correlation_verified'] ||
    $snapshot['coverage_complete'] || $snapshot['absence_proven'] || $snapshot['authorizing']) {
    throw new RuntimeException('diagnostic trace overstated evidence');
}
if (strpos(json_encode($snapshot), 'secret=not-stored') !== false) {
    throw new RuntimeException('request query data leaked');
}
require __DIR__ . '/../includes/class-mad4b-scp-presentation-browser-evidence.php';
$correlator = new ReflectionMethod('MAD4B_SCP_Presentation_Browser_Evidence_V1', 'runtime_document_trace_evidence');
if (PHP_VERSION_ID < 80100) $correlator->setAccessible(true);
$traceEvidence = array(
    'contract' => 'mad4b.elementor-runtime-document-trace.v1',
    'request_id_sha256' => str_repeat('c', 64),
    'route_sha256' => hash('sha256', '/en/tours/example/'),
    'language' => 'en',
    'event_count' => 1,
    'unclosed_sequences' => array(),
    'stack_depth' => 0,
    'overflow' => false,
    'trace_complete' => true,
    'rendered_documents' => array(12),
    'php_callsite_verified' => false,
    'dom_correlation_verified' => false,
    'coverage_complete' => false,
    'absence_proven' => false,
    'authorizing' => false,
    'events' => array(array(
        'sequence' => 1, 'document_id' => 12, 'document_post_type' => 'page', 'template_type' => null,
        'parent_sequence' => null, 'parent_document_id' => null, 'depth' => 0,
        'invocation_kind' => 'root_document_render', 'excerpt' => false, 'language' => 'en',
        'route_sha256' => hash('sha256', '/en/tours/example/'),
        'state' => 'builder_content_pipeline_completed',
        'builder_content_pipeline_completed' => true, 'dom_match' => 'not_observed',
        'php_callsite' => 'not_exposed_by_native_hook', 'authorizing' => false,
        'started_at' => '2026-12-04T20:00:00Z', 'completed_at' => '2026-12-04T20:00:01Z', 'with_css' => false,
        'runtime_method' => 'elementor/frontend/before_get_builder_content',
        'completion_hook' => 'elementor/frontend/get_builder_content'
    ))
);
$normalizer = new ReflectionMethod('MAD4B_SCP_Presentation_Browser_Evidence_V1', 'normalize_runtime_trace_marker');
if (PHP_VERSION_ID < 80100) $normalizer->setAccessible(true);
$normalizedTrace = $normalizer->invoke(null, array('state' => 'present', 'evidence' => $traceEvidence));
if (!is_array($normalizedTrace) || ($normalizedTrace['state'] ?? null) !== 'present') {
    throw new RuntimeException('runtime trace marker normalization failed');
}
$invalidTrace = $traceEvidence;
$invalidTrace['events'][0]['route_sha256'] = str_repeat('e', 64);
if ($normalizer->invoke(null, array('state' => 'present', 'evidence' => $invalidTrace)) !== null) {
    throw new RuntimeException('runtime trace accepted a mismatched route digest');
}
$browserRow = array('raw_html' => array(
    'available' => true,
    'runtime_trace_alignment' => array('status' => 'request_bound_complete', 'receipt_bound' => true, 'trace_complete' => true),
    'runtime_trace_source' => $normalizedTrace,
    'runtime_trace_dom' => $normalizedTrace
));
$bound = $correlator->invoke(null, $browserRow, 12, 'https://fixture.example.test/en/tours/example/', 'en');
if (!$bound['verified'] || count($bound['events']) !== 1 || $bound['events'][0]['sequence'] !== 1) {
    throw new RuntimeException('runtime trace did not bind to the exact route and language');
}
$wrongRoute = $correlator->invoke(null, $browserRow, 12, 'https://fixture.example.test/fr/tours/example/', 'en');
if ($wrongRoute['verified']) throw new RuntimeException('runtime trace accepted a different route');
$wrongLanguage = $correlator->invoke(null, $browserRow, 12, 'https://fixture.example.test/en/tours/example/', 'fr');
if ($wrongLanguage['verified']) throw new RuntimeException('runtime trace accepted a different language');
$incompleteRow = $browserRow;
$incompleteRow['raw_html']['runtime_trace_alignment']['status'] = 'request_bound_incomplete';
if ($correlator->invoke(null, $incompleteRow, 12, 'https://fixture.example.test/en/tours/example/', 'en')['verified']) {
    throw new RuntimeException('incomplete trace authorized a runtime correlation');
}
echo "elementor-runtime-trace-contract: PASS (nested lifecycle, ordering, bounded claims, URL privacy)\n";
}
