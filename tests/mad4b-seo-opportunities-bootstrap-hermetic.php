<?php
declare(strict_types=1);
define('ABSPATH', __DIR__ . '/');
$GLOBALS['mad4b_seo_actions'] = array();
$GLOBALS['mad4b_seo_filters'] = array();
$GLOBALS['mad4b_seo_hooks_act'] = array();

if (!function_exists('add_action')) {
    function add_action($hook, $cb, $prio = 10, $args = 1) {
        $GLOBALS['mad4b_seo_actions'][] = array($hook, $cb, $prio, $args);
    }
}
if (!function_exists('add_filter')) {
    function add_filter($hook, $cb, $prio = 10, $args = 1) {
        $GLOBALS['mad4b_seo_filters'][] = array($hook, $cb, $prio, $args);
    }
}
if (!function_exists('register_activation_hook')) {
    function register_activation_hook($file, $cb) {
        $GLOBALS['mad4b_seo_hooks_act'][] = array('activate', $file, $cb);
    }
}
if (!function_exists('register_deactivation_hook')) {
    function register_deactivation_hook($file, $cb) {
        $GLOBALS['mad4b_seo_hooks_act'][] = array('deactivate', $file, $cb);
    }
}
if (!function_exists('plugin_dir_path')) {
    function plugin_dir_path($file) { return dirname($file) . '/'; }
}
if (!function_exists('plugin_dir_url')) {
    function plugin_dir_url($file) { return 'https://example.test/wp-content/plugins/mad4b-seo-opportunities/'; }
}
if (!function_exists('plugin_basename')) {
    function plugin_basename($file) { return 'mad4b-seo-opportunities/mad4b-seo-opportunities.php'; }
}
if (!function_exists('wp_next_scheduled')) {
    function wp_next_scheduled($hook) { return false; }
}
if (!function_exists('is_admin')) {
    function is_admin() { return false; }
}

require_once dirname(__DIR__) . '/wp-content/plugins/mad4b-seo-opportunities/mad4b-seo-opportunities.php';

if (empty($GLOBALS['mad4b_seo_actions'])) {
    fwrite(STDERR, "FAIL: no actions registered by mad4b-seo-opportunities.php\n");
    exit(1);
}
echo "PASS seo-opportunities-bootstrap-hermetic actions=" . count($GLOBALS['mad4b_seo_actions']) . "\n";
