<?php
/** Isolated WordPress hook bootstrap contract; no database, network or site writes. */
error_reporting(E_ALL);
define('ABSPATH', '/isolated-wordpress/');
$env = $argv[1] ?? '';
if (!in_array($env, ['staging', 'production'], true)) throw new RuntimeException('invalid environment');
$GLOBALS['test_hooks'] = [];
function wp_get_environment_type() { return $GLOBALS['test_environment']; }
function add_action($hook, $callback, $priority=10, $accepted_args=1) {
    $GLOBALS['test_hooks'][$hook][] = ['callback'=>$callback,'priority'=>$priority];
    return true;
}
function add_filter($hook, $callback, $priority=10, $accepted_args=1) { return add_action($hook,$callback,$priority,$accepted_args); }
function has_test_hook($hook, $class, $method) {
    foreach ($GLOBALS['test_hooks'][$hook] ?? [] as $item) {
        if ($item['callback'] === [$class, $method]) return true;
    }
    return false;
}
$GLOBALS['test_environment'] = $env;
require __DIR__ . '/../../wp-content/plugins/mad4b-content-creation-control/mad4b-content-creation-control.php';
$expected = [
    ['wp_insert_post_data','MAD4B_Editorial_Featured_Image_Gate','before_save'],
    ['plugins_loaded','MAD4B_Content_Creation_Control_Bridge','boot'],
    ['plugins_loaded','MAD4B_SERP_Presentation_Policy','boot'],
    ['plugins_loaded','MAD4B_SERP_Policy_Admin','boot'],
    ['plugins_loaded','MAD4B_SEO_Content_Lifecycle','boot'],
    ['plugins_loaded','MAD4B_SEO_Cycle_Admin','boot'],
    ['plugins_loaded','MAD4B_SEO_Image_Lifecycle','boot'],
    ['plugins_loaded','MAD4B_SEO_Render_Audit','boot'],
];
foreach ($expected as [$hook,$class,$method]) {
    if (!class_exists($class, false) || !has_test_hook($hook,$class,$method)) {
        throw new RuntimeException("Missing {$env} {$hook} {$class}::{$method}");
    }
    echo "PASS {$env} {$class}::{$method}\n";
}
