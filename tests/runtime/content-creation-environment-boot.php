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
// Run the registered plugin callbacks and validate environment-independent REST registration.
function register_rest_route($namespace,$route,$args) {
    $GLOBALS['test_rest_routes'][$namespace . $route] = $args;
}
function current_user_can($capability) { return !empty($GLOBALS['test_permission']); }
function getenv_fixture($name) { return null; }
function run_test_hook($hook) {
    foreach ($GLOBALS['test_hooks'][$hook] ?? [] as $entry) {
        ($entry['callback'])();
    }
}
foreach ($expected as [$hook,$class,$method]) {
    if (!class_exists($class, false) || !has_test_hook($hook,$class,$method)) {
        throw new RuntimeException("Missing {$env} {$hook} {$class}::{$method}");
    }
    echo "PASS {$env} {$class}::{$method}\n";
}

$GLOBALS['test_permission'] = false;
run_test_hook('plugins_loaded');
run_test_hook('rest_api_init');
foreach (['/serp-policy','/serp-observation','/serp-appearance','/serp-policy/override',
          '/seo-cycle-plan','/seo-cycle-generate','/seo-cycle-apply','/seo-cycle-verify','/seo-cycle-evaluate',
          '/seo-image-plan','/seo-image-generate','/seo-image-apply','/seo-image-verify',
          '/seo-render-audit'] as $path) {
    $key = 'mad4b/content-creation/v1' . $path;
    if (!isset($GLOBALS['test_rest_routes'][$key])) throw new RuntimeException("Missing {$env} REST {$key}");
    $route = $GLOBALS['test_rest_routes'][$key];
    if (!isset($route['permission_callback']) || ($route['permission_callback'])() !== false)
        throw new RuntimeException("Unauthorized REST route {$env} {$key}");
    echo "PASS {$env} unauthorized REST {$path}
";
}
