<?php
/**
 * Hermetic CI regression contract for PR #1354 semantic admin-bar,
 * unit media parity audit, defer module, and policy-option registration.
 * Non-authorizing; no live runtime or Production claim.
 */
declare(strict_types=1);

$root = dirname(__DIR__, 4);
$checks = 0;

$assert = static function (bool $cond, string $msg) use (&$checks): void {
    $checks++;
    if (!$cond) {
        fwrite(STDERR, "FAIL: {$msg}\n");
        exit(1);
    }
};

$adminBar = file_get_contents($root . '/wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-admin-bar-page-context.php');
$assert(is_string($adminBar), 'admin-bar source readable');
$assert(str_contains($adminBar, 'final class MAD4B_SCP_Admin_Bar_Page_Context'), 'admin-bar class defined');
$assert(str_contains($adminBar, "register_rest_route( 'mad4b-scp/v1', '/page-context'"), 'page-context route registered');
$assert(str_contains($adminBar, "register_rest_route( 'mad4b-scp/v1', '/staff-notes-index'"), 'staff-notes-index route registered');
$assert(str_contains($adminBar, "is_user_logged_in() && ( current_user_can( 'manage_options' ) || current_user_can( 'edit_others_posts' ) )"), 'admin-bar routes enforce logged-in capability check');

$unitMedia = file_get_contents($root . '/wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-unit-media-parity-audit.php');
$assert(is_string($unitMedia), 'unit-media source readable');
$assert(str_contains($unitMedia, 'final class MAD4B_SCP_Unit_Media_Parity_Audit'), 'unit-media class defined');
$assert(str_contains($unitMedia, "register_rest_route( 'mad4b-scp/v1', '/unit-media-parity-audit'"), 'unit-media-parity-audit route registered');
$assert(str_contains($unitMedia, "register_rest_route( 'mad4b-scp/v1', '/unit-media-parity-remediate'"), 'unit-media-parity-remediate route registered');
$assert(str_contains($unitMedia, "current_user_can( 'manage_options' )"), 'unit-media routes enforce manage_options');

$defer = file_get_contents($root . '/wp-content/plugins/mad4b-site-control-plane/includes/000-mad4b-frontend-admin-plugin-defer.php');
$assert(is_string($defer), 'defer module readable');
$assert(str_contains($defer, "ABSPATH"), 'defer module guards ABSPATH');

$policyOps = file_get_contents($root . '/wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-site-policy-operations.php');
$assert(is_string($policyOps), 'policy-ops source readable');
$assert(str_contains($policyOps, "'unit-qv-bridge-enabled' => 'mad4b_unit_qv_bridge_enabled'"), 'unit-qv-bridge-enabled option allowlisted');
$assert(str_contains($policyOps, "'unit-qv-frame-extra-css' => 'mad4b_unit_qv_frame_extra_css_v1'"), 'unit-qv-frame-extra-css option allowlisted');

$scpMain = file_get_contents($root . '/wp-content/plugins/mad4b-site-control-plane/mad4b-site-control-plane.php');
$assert(is_string($scpMain), 'SCP main plugin file readable');
$assert(str_contains($scpMain, 'Version: 0.4.248'), 'SCP version header matches 0.4.248');

echo "PASS: pr1354-semantic-adminbar-unit-media-contract ({$checks} checks)\n";
