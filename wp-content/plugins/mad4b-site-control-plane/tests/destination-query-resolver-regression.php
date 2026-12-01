<?php
/** Standalone regression for environment-neutral destination query resolution. */
define('ABSPATH', '/');
$GLOBALS['mad4b_test_hooks'] = array();
function has_filter($hook, $callback) { return false; }
function add_filter($hook, $callback, $priority) { $GLOBALS['mad4b_test_hooks'][$hook] = array($callback, $priority); }
function taxonomy_exists($taxonomy) { return 'destinations' === $taxonomy; }
function is_wp_error($value) { return false; }
function get_term_by($field, $slug, $taxonomy) {
    if ('slug' !== $field || 'destinations' !== $taxonomy || 'aswan-gov' !== $slug) return false;
    return (object) array('term_id' => 122, 'slug' => $slug);
}
function get_ancestors($term_id, $taxonomy, $type) { return array(10, 20); }
function get_term($id, $taxonomy) { return (object) array('slug' => $id === 10 ? 'egypt' : 'africa'); }
function get_term_parents_list() { return ''; }
require dirname(__DIR__) . '/includes/mad4b-destination-taxonomy-query-fix.php';
function check($condition, $message) { if (!$condition) { fwrite(STDERR, "FAIL: $message\n"); exit(1); } }
check(isset($GLOBALS['mad4b_test_hooks']['request']), 'request hook missing');
check($GLOBALS['mad4b_test_hooks']['request'][1] === PHP_INT_MAX, 'request hook priority');
$converted = mad4b_destination_taxonomy_query_fix(array('destination' => 'aswan-gov'));
check(!isset($converted['destination']), 'slug query var still present');
check(($converted['tax_query'][0]['terms'][0] ?? null) === 122, 'term ID not resolved');
check(($converted['tax_query'][0]['include_children'] ?? null) === true, 'children not included');
check(($x = mad4b_destination_taxonomy_query_fix(array('destination' => 'egypt/aswan-gov'))) && ($x['tax_query'][0]['terms'][0] ?? null) === 122, 'valid trailing ancestor path rejected');
check(($x = mad4b_destination_taxonomy_query_fix(array('destination' => 'other/aswan-gov'))) && ($x['error'] ?? null) === '404', 'mismatched ancestry not rejected');
check(mad4b_destination_taxonomy_query_fix(array('destination' => '../aswan-gov')) === array('destination' => '../aswan-gov'), 'unsafe path accepted');
check(mad4b_destination_taxonomy_query_fix(array('destination' => 'unknown')) === array('destination' => 'unknown'), 'unknown term changed');
echo "PASS destination resolver: registration, term_id, descendants, invalid paths\n";
