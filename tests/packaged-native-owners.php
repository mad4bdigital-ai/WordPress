<?php
/** WP-CLI eval-file, disposable CI installation only. */
defined('ABSPATH') || exit;
$check = static function ($ok, $message) {
    if (!$ok) throw new RuntimeException($message);
};
$check(!glob(WPMU_PLUGIN_DIR . '/*.php'), 'Local MU files mask missing package dependencies');
$slugs = ['mad4b-site-control-plane'=>'scp', 'mad4b-platform'=>'platform', 'mad4b-commerce'=>'commerce'];
$loaded = get_included_files();
foreach ($slugs as $slug => $suffix) {
    $root = WP_PLUGIN_DIR . '/' . $slug;
    $active = in_array($slug . '/' . $slug . '.php', get_option('active_plugins'), true);
    $owner = 'mad4b_boot_native_modules_' . $suffix;
    $check(function_exists($owner) === $active, "Incorrect ownership: $slug");
    if (!$active) continue;
    $files = $GLOBALS['mad4b_native_module_registry'][$slug] ?? [];
    $check(count($files) > 0, "Empty registry: $slug");
    foreach ($files as $file) {
        $check(in_array(realpath($root . '/' . $file), $loaded, true), "Not executed: $slug/$file");
    }
    $check($owner($root) === [], "Duplicate execution: $slug");
    $check($files === $GLOBALS['mad4b_native_module_registry'][$slug], "Repeated boot changed registry: $slug");
    if ($suffix === 'platform') {
        $check(has_filter('request','mad4b_destination_taxonomy_query_fix') !== false, 'Destination route missing');
        foreach (['MAD4B_CCSS_WPCron_Dispatch_V1','MAD4B_Adaptive_CSS_RUM_V1'] as $class) {
            $check(has_action('init', [$class,'boot']) !== false, "$class not registered");
        }
    } elseif ($suffix === 'commerce') {
        $check(class_exists('MAD4B_Company_Email_Brand_V1', false), 'Email renderer missing');
    } else {
        $check(has_filter('mad4b_scp_discovered_alerts', ['Mad4b_Critical_Plugin_Health_Guard_V1','merge_control_plane_alerts']) === 20, 'No health alerts');
        $check(has_action('wp_abilities_api_init', ['MAD4B_MCP_Entity_Labels_V1','register']) === 26, 'No entity labels');
        $path = '/mad4b-scp/v1/shell-mcp-health';
        $routes = rest_get_server()->get_routes();
        $check(isset($routes[$path]), 'Missing health receiver');
        $review = new ReflectionMethod('MAD4B_SCP_MCP_Peer_Governance','reviewed_mad4b_rest_control');
        $ok = static fn($definition) => $review->invoke(null, $path, $definition);
        $check($ok($routes[$path]), 'Health receiver misclassified as a transport');
        $check(!$ok([$routes[$path][0],$routes[$path][0]]), 'Duplicate route accepted');
        foreach (['methods'=>['GET'=>true], 'callback'=>'__return_true','permission_callback'=>'__return_true'] as $k=>$v) {
            $changed = $routes[$path];
            $changed[0][$k] = $v;
            $check(!$ok($changed), "Untrusted $k accepted");
        }
        $check(!call_user_func($routes[$path][0]['permission_callback']), 'Anonymous health write allowed');
    }
    echo "PASS $slug (" . count($files) . " modules)\n";
}
$check(empty($GLOBALS['mad4b_native_module_missing']), 'Unresolved module: ' . json_encode($GLOBALS['mad4b_native_module_missing'] ?? []));
