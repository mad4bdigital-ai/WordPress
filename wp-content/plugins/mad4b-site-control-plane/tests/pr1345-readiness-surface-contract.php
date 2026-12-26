<?php
declare(strict_types=1);

/**
 * Hermetic contract test for PR #1345 readiness surface files and context REST routes.
 * Non-authorizing CI-only verification; does not certify live runtime or grant Production.
 */

$plugin_root = dirname(__DIR__);

$assert = static function (bool $cond, string $msg): void {
    if (!$cond) {
        fwrite(STDERR, "FAIL: {$msg}\n");
        exit(1);
    }
};

// 1. Validate CSS assets: non-empty, balanced braces, no embedded HTML/script tags.
$css_files = [
    'assets/admin-workspace.css',
    'assets/operational-remediation-ui.css',
];
foreach ($css_files as $rel) {
    $path = $plugin_root . '/' . $rel;
    $assert(is_file($path), "Missing CSS file: {$rel}");
    $css = (string) file_get_contents($path);
    $assert(strlen(trim($css)) > 100, "CSS file unexpectedly small: {$rel}");
    $stripped = (string) preg_replace('#/\*.*?\*/#s', '', $css);
    $assert(substr_count($stripped, '{') === substr_count($stripped, '}'), "Unbalanced braces in {$rel}");
    $assert(!preg_match('/<\s*(?:script|\/style)\b/i', $stripped), "Unsafe HTML tag inside {$rel}");
}

// 2. Validate PHP classes: ABSPATH/declaration presence and absence of unsafe patterns.
$php_classes = [
    'includes/adapters/class-mad4b-scp-context-adapter.php' => 'MAD4B_SCP_Context_Adapter',
    'includes/class-mad4b-scp-admin-experience.php' => 'MAD4B_SCP_Admin_Experience',
    'includes/class-mad4b-scp-browser-acceptance-admin-ui.php' => 'MAD4B_SCP_Browser_Acceptance_Admin_UI',
    'includes/class-mad4b-scp-context-admin-ui.php' => 'MAD4B_SCP_Context_Admin_UI',
    'includes/class-mad4b-scp-context-authority.php' => 'MAD4B_SCP_Context_Authority',
    'includes/class-mad4b-scp-elementor-runtime-trace.php' => 'MAD4B_SCP_Elementor_Runtime_Trace',
    'includes/class-mad4b-scp-native-render-binding.php' => 'MAD4B_SCP_Native_Render_Binding',
    'includes/class-mad4b-scp-provider-opt-in.php' => 'MAD4B_SCP_Provider_Opt_In',
    'includes/class-mad4b-scp-site-profile-admin.php' => 'MAD4B_SCP_Site_Profile_Admin',
];
foreach ($php_classes as $rel => $expected_class) {
    $path = $plugin_root . '/' . $rel;
    $assert(is_file($path), "Missing PHP file: {$rel}");
    $src = (string) file_get_contents($path);
    $assert(
        (bool) preg_match('/^\s*(?:final\s+|abstract\s+)?class\s+' . preg_quote($expected_class, '/') . '\b/m', $src),
        "Missing class {$expected_class} in {$rel}"
    );
    $assert(!preg_match('/permission_callback["\']?\s*=>\s*["\']__return_true["\']/', $src), "Unsafe __return_true permission_callback in {$rel}");
    $assert(!preg_match('/\beval\s*\(/i', $src), "Unsafe eval() call in {$rel}");
}

// 3. Validate all 10 context REST routes are present in MAD4B_SCP_Context_Authority.
$auth_src = (string) file_get_contents($plugin_root . '/includes/class-mad4b-scp-context-authority.php');
$expected_routes = [
    '/context/foreign-recycle/apply',
    '/context/foreign-recycle/plan',
    '/context/foreign-recycle/status',
    '/context/profile',
    '/context/review-policy',
    '/context/review-queue',
    '/context/sources',
    '/context/sources/policy',
    '/context/sources/remove',
    '/context/status',
];
foreach ($expected_routes as $route) {
    $assert(strpos($auth_src, "'{$route}'") !== false, "Missing REST route {$route} in context authority");
}

// 4. Validate main plugin bootstrap headers.
$main_path = $plugin_root . '/mad4b-site-control-plane.php';
$assert(is_file($main_path), 'Missing main plugin file mad4b-site-control-plane.php');
$main_src = (string) file_get_contents($main_path);
$assert(strpos($main_src, 'Plugin Name:') !== false, 'Missing Plugin Name header');
$assert((bool) preg_match('/^\s*\*\s*Version:\s*\d+\.\d+\.\d+/m', $main_src), 'Missing semantic Version header');

echo "PASS: pr1345-readiness-surface-contract (2 CSS, 9 PHP classes, 10 context REST routes, plugin bootstrap)\n";
