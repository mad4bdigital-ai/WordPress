<?php
declare(strict_types=1);
define('ABSPATH', __DIR__ . '/');
$GLOBALS['mad4b_test_actions'] = array();
$GLOBALS['mad4b_test_filters'] = array();
$GLOBALS['mad4b_test_options'] = array();

if (!function_exists('add_action')) {
    function add_action($hook, $cb, $prio = 10, $args = 1) {
        $GLOBALS['mad4b_test_actions'][] = array($hook, $cb, $prio, $args);
    }
}
if (!function_exists('add_filter')) {
    function add_filter($hook, $cb, $prio = 10, $args = 1) {
        $GLOBALS['mad4b_test_filters'][] = array($hook, $cb, $prio, $args);
    }
}
if (!function_exists('get_option')) {
    function get_option($key, $default = false) {
        return array_key_exists($key, $GLOBALS['mad4b_test_options']) ? $GLOBALS['mad4b_test_options'][$key] : $default;
    }
}
if (!function_exists('update_option')) {
    function update_option($key, $val, $autoload = null) {
        $GLOBALS['mad4b_test_options'][$key] = $val;
        return true;
    }
}
if (!function_exists('wp_cache_delete')) {
    function wp_cache_delete($key, $group = '') { return true; }
}
if (!function_exists('delete_transient')) {
    function delete_transient($key) { return true; }
}
if (!function_exists('is_admin')) {
    function is_admin() { return false; }
}

require_once dirname(__DIR__) . '/wp-content/mu-plugins/394-mad4b-uael-home-selective.php';

if (!class_exists('MAD4B_UAEL_Home_Select_V1', false)) {
    fwrite(STDERR, "FAIL: MAD4B_UAEL_Home_Select_V1 not loaded\n");
    exit(1);
}
if (!method_exists('MAD4B_UAEL_Home_Select_V1', 'mark_tree_changed')) {
    fwrite(STDERR, "FAIL: mark_tree_changed missing\n");
    exit(1);
}
MAD4B_UAEL_Home_Select_V1::mark_tree_changed();
echo "PASS uael-home-selective-hermetic\n";
