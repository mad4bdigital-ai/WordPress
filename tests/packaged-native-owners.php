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
    if ($suffix === 'commerce') {
        $check(function_exists('mad4b_boot_explicit_modules_mad4b_commerce') === $active, 'Incorrect Commerce shim ownership');
        if ($active) {
            $shims = $GLOBALS['mad4b_explicit_module_registry'][$slug] ?? [];
            $check(count($shims) > 0, 'Commerce shim registry did not run');
            foreach ($shims as $shim) {
                $check(in_array(realpath($root . '/' . $shim), $loaded, true), "Shim not executed: $shim");
            }
            echo "PASS Commerce shims (" . count($shims) . " modules)\n";
        }
    }
    if (!$active) continue;
    $files = $GLOBALS['mad4b_native_module_registry'][$slug] ?? [];
    // Protect the verified clean-site baseline even if the loader drops a row silently.
    $minimum = ['platform'=>190, 'commerce'=>23, 'scp'=>function_exists('mad4b_boot_native_modules_commerce') ? 8 : 9];
    $check(count(array_unique($files)) >= $minimum[$suffix], "Unexpected module loss: $slug");
    $source = file_get_contents($root . '/includes/class-mad4b-native-migrated-mu-loader.php');
    $check(preg_match('/\\$modules\\s*=\\s*\\[(.*?)\\];/s', $source, $block), "Missing module declarations: $slug");
    preg_match_all('~[\'"]([^\'"]+\\.php)[\'"]~', $block[1], $declared);
    $shadowed = $GLOBALS['mad4b_native_module_shadowed'] ?? [];
    foreach (array_diff($declared[1], $files) as $skipped) {
        $tenant = $suffix === 'scp' && ($GLOBALS['mad4b_native_module_status'][$slug][$skipped] ?? '') === 'tenant_only';
        $check($tenant || in_array("$slug/$skipped", $shadowed, true), "Unexplained skip: $slug/$skipped");
    }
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
