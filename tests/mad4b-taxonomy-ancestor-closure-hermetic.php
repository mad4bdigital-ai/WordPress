<?php
define('ABSPATH', __DIR__ . '/');
$_actions = []; $_set_calls = [];
function add_action($tag, $cb, $prio = 10, $args = 1) { global $_actions; $_actions[$tag][] = $cb; }
function remove_action($tag, $cb, $prio = 10) {}
function do_action($tag, ...$args) {}
function has_filter($tag) { return false; }
function apply_filters($tag, $val, ...$args) { return $val; }
function sanitize_key($k) { return preg_replace('/[^a-z0-9_\-]/', '', strtolower((string) $k)); }
function get_post_type($id) { return $id === 501 ? 'tours-and-activities' : 'page'; }
function taxonomy_exists($tax) { return in_array($tax, ['destinations', 'location_jet'], true); }
function is_taxonomy_hierarchical($tax) { return in_array($tax, ['destinations', 'location_jet'], true); }
function wp_is_post_revision($id) { return false; }
function wp_is_post_autosave($id) { return false; }
function wp_get_object_terms($id, $tax, $args = []) { return [301]; }
function get_ancestors($tid, $tax, $type) { return $tid === 301 ? [200, 100] : []; }
function wp_set_object_terms($id, $terms, $tax, $append = false) {
    global $_set_calls;
    $_set_calls[] = ['id' => $id, 'terms' => $terms, 'tax' => $tax, 'append' => $append];
    return $terms;
}
function is_wp_error($x) { return false; }

require_once __DIR__ . '/../wp-content/plugins/mad4b-wpml-taxonomy-parity/includes/class-mad4b-taxonomy-ancestor-closure-v1.php';
MAD4B_Taxonomy_Ancestor_Closure_V1::boot();
assert(!empty($_actions['set_object_terms']));

MAD4B_Taxonomy_Ancestor_Closure_V1::on_set_object_terms(501, [301], [301], 'location_jet', false, []);
assert(count($_set_calls) === 0);

MAD4B_Taxonomy_Ancestor_Closure_V1::on_set_object_terms(501, [301], [301], 'destinations', false, []);
assert(count($_set_calls) === 1);
$added = $_set_calls[0]['terms'];
sort($added);
assert($added === [100, 200] || $added === [100, 200, 301], 'Unexpected ancestors: ' . json_encode($added));
echo "TAXONOMY_ANCESTOR_CLOSURE_HERMETIC_OK\n";
