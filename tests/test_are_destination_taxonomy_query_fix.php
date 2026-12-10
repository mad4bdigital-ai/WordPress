<?php
/* Standalone regression of destination query rewriting without WordPress bootstrap. */
define('ABSPATH', __DIR__);
$filters = [];
function has_filter($name, $cb) { global $filters; return isset($filters[$name][$cb]); }
function add_filter($name, $cb, $priority) { global $filters; $filters[$name][$cb] = $priority; }
function wp_get_environment_type() { return $GLOBALS['env']; }
function taxonomy_exists($name) { return $name === 'destinations'; }
function get_term_by($field, $slug, $taxonomy) { return $slug === 'cairo' ? (object)['term_id'=>2384,'slug'=>'cairo'] : false; }
function sanitize_title($slug) { return $slug; }
function is_wp_error($term) { return false; }
function get_term_parents_list($id) { return ""; }
function get_ancestors($id, $taxonomy, $type) { return []; }
function get_term($id, $taxonomy) { return false; }
// Mock only the read-only taxonomy lookup performed by the production resolver.
class MAD4B_Test_Destination_WPDB {
    public $terms = 'wp_terms';
    public $term_taxonomy = 'wp_term_taxonomy';
    public function prepare($sql, ...$args) { return $sql; }
    public function get_var($sql) { return 1; }
}
$GLOBALS['wpdb'] = new MAD4B_Test_Destination_WPDB();
require __DIR__ . '/../wp-content/plugins/mad4b-platform/modules/presentation/mu-batch/mad4b-localized-destination-route.php';
function assert_same($expected, $actual, $case) { if ($expected !== $actual) { fwrite(STDERR, "FAIL $case\n" . var_export($actual,true) . "\n"); exit(1); } echo "PASS $case\n"; }
$GLOBALS['env']='staging';
assert_same(['tax_query'=>[['taxonomy'=>'destinations','field'=>'term_id','terms'=>[2384],'include_children'=>true]]], mad4b_destination_taxonomy_query_fix(['destination'=>'cairo']), 'staging slug converted');
assert_same(['tax_query'=>[['taxonomy'=>'destinations','field'=>'term_id','terms'=>[2384],'include_children'=>true]]], mad4b_destination_taxonomy_query_fix(['destination'=>'cairo/']), 'trailing slash');
assert_same(['destination'=>'unknown'], mad4b_destination_taxonomy_query_fix(['destination'=>'unknown']), 'unknown preserved');
assert_same(['error'=>'404'], mad4b_destination_taxonomy_query_fix(['destination'=>'other/cairo']), 'incorrect hierarchy rejected');
assert_same(['error'=>'404'], mad4b_destination_taxonomy_query_fix(['destination'=>'wrong/other/cairo']), 'nested incorrect hierarchy rejected');
assert_same(['tax_query'=>[['taxonomy'=>'destinations','field'=>'term_id','terms'=>[2384]]]], mad4b_destination_taxonomy_query_fix(['tax_query'=>[['taxonomy'=>'destinations','field'=>'term_id','terms'=>[2384]]]]), 'term id query unchanged');
$GLOBALS['env']='production';
assert_same(['tax_query'=>[['taxonomy'=>'destinations','field'=>'term_id','terms'=>[2384],'include_children'=>true]]], mad4b_destination_taxonomy_query_fix(['destination'=>'cairo']), 'production uses same rewrite');

/* Verify that all old include paths converge on the same Platform owner. */
define('WP_PLUGIN_DIR', dirname(__DIR__).'/wp-content/plugins');
require dirname(__DIR__).'/wp-content/mu-plugins/061-mad4b-destination-taxonomy-query-fix.php';
require dirname(__DIR__).'/wp-content/mu-plugins/mad4b-localized-destination-route.php';
require WP_PLUGIN_DIR.'/mad4b-site-control-plane/includes/mad4b-destination-taxonomy-query-fix.php';
$owner = new ReflectionFunction('mad4b_destination_taxonomy_query_fix');
assert_same(realpath(WP_PLUGIN_DIR.'/mad4b-platform/modules/presentation/mu-batch/mad4b-localized-destination-route.php'), $owner->getFileName(), 'native Platform owns resolver');
assert_same(['mad4b_destination_taxonomy_query_fix'=>PHP_INT_MAX], $filters['request'], 'single named request hook after legacy loads');
