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
echo "elementor-runtime-trace-contract: PASS (nested lifecycle, ordering, bounded claims, URL privacy)\n";
}
