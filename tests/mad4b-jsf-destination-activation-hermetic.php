<?php
define('ABSPATH', __DIR__ . '/');
$_filters = [];
function add_filter($tag, $cb, $prio = 10, $args = 1) { global $_filters; $_filters[$tag][] = $cb; }
function has_filter($tag) { return $tag === 'wpml_object_id'; }
function apply_filters($tag, $val, ...$args) {
    if ($tag === 'wpml_default_language') { return 'en'; }
    if ($tag === 'wpml_object_id') {
        $map = [901 => 301, 902 => 302]; // translated Luxor -> 301, translated inactive city -> 302
        return $map[(int) $val] ?? (int) $val;
    }
    return $val;
}
function is_admin() { return false; }
function wp_doing_ajax() { return false; }
function get_option($k, $d = false) {
    if ($k === 'destination-activation') {
        return ['active_continents' => [100], 'active_countries' => [200], 'active_governorates' => [301]];
    }
    return $d;
}
function get_ancestors($tid, $tax, $type) {
    $a = [301 => [200, 100], 302 => [200, 100], 200 => [100], 201 => [100], 100 => []];
    return $a[(int) $tid] ?? [];
}
function get_term_meta($tid, $key, $single = false) {
    $m = [100 => 'continent', 200 => 'country', 201 => 'country', 301 => 'state_governorate', 302 => 'state_governorate'];
    return $key === 'destination_type' ? ($m[(int) $tid] ?? '') : '';
}

require_once __DIR__ . '/../wp-content/mu-plugins/mad4b-jsf-destination-activation-v1.php';
assert(!empty($_filters['jet-smart-filters/data/terms-for-options']));
$cb = $_filters['jet-smart-filters/data/terms-for-options'][0];

$opts = [
    ['value' => 200, 'label' => 'Active Country'],
    ['value' => 201, 'label' => 'Inactive Country'],
    ['value' => 901, 'label' => 'Translated Active Gov'],
    ['value' => 902, 'label' => 'Translated Inactive Gov'],
];
$res = $cb($opts, 'destinations', false);
$vals = array_column($res, 'value');
assert($vals === [200, 901], 'Expected [200, 901], got ' . json_encode($vals));

// Non-destinations taxonomy must pass through unchanged
$untouched = $cb($opts, 'tour_categories', false);
assert(count($untouched) === 4);
echo "JSF_DESTINATION_ACTIVATION_HERMETIC_OK\n";
