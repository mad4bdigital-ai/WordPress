<?php
/** Plugin Name: Shared Product Core Loader (Lab) */
if (!defined('ABSPATH')) exit;
require_once __DIR__ . '/../presentation/company-runtime-capability-contract-v1.php';
// Use the same strict company mode decision as the readiness projection.
if (MAD4B_Company_Runtime_Capability_Contract_V1::runtime_mode() !== 'commerce') return;
// Admin-only registrar deferral. No change to any price, refund or booking handler.
// WP-CLI and Cron retain the original eager declarations for compatibility.
$mad4b_shared_core_admin_registrars = is_admin()
 || (defined('WP_CLI') && WP_CLI)
 || (function_exists('wp_doing_cron') && wp_doing_cron());
// Source-owned phases: the loader preserves every require_once and its order.
$mad4b_phase_root = __DIR__ . '/../../runtime-phases/';
$mad4b_phase_order = MAD4B_Company_Runtime_Capability_Contract_V1::commerce_phase_order();
// Detect missing phase files before booting any phase. Keep the original early admission above.
foreach ($mad4b_phase_order as $mad4b_phase) {
    if (!is_file($mad4b_phase_root . $mad4b_phase) || !is_readable($mad4b_phase_root . $mad4b_phase)) {
        throw new RuntimeException('MAD4B_COMMERCE_PHASE_MISSING:' . $mad4b_phase);
    }
}
// Preflight the source-generated transitive provider group before executing
// the first phase. A partial legacy tree is never mixed with package files.
$mad4b_plan_file = $mad4b_phase_root . 'provider-plan.json';
$mad4b_provider_plan = is_readable($mad4b_plan_file)
    ? json_decode((string) file_get_contents($mad4b_plan_file), true) : null;
if (!is_array($mad4b_provider_plan)
    || ($mad4b_provider_plan['contract'] ?? '') !== 'mad4b.commerce-phase-provider-plan.v1'
    || !is_array($mad4b_provider_plan['files'] ?? null)
    || !is_array($mad4b_provider_plan['phase_sha256'] ?? null)
    || array_keys($mad4b_provider_plan['phase_sha256']) !== $mad4b_phase_order) {
    throw new RuntimeException('MAD4B_COMMERCE_PROVIDER_PLAN_INVALID');
}
foreach ($mad4b_phase_order as $mad4b_phase) {
    if (hash_file('sha256', $mad4b_phase_root . $mad4b_phase) !== $mad4b_provider_plan['phase_sha256'][$mad4b_phase]) {
        throw new RuntimeException('MAD4B_COMMERCE_PHASE_PLAN_DRIFT:' . $mad4b_phase);
    }
}
$root = MAD4B_Company_Runtime_Capability_Contract_V1::shared_provider_root($mad4b_provider_plan['files']);
if ($root === null) {
    throw new RuntimeException('MAD4B_COMMERCE_PROVIDER_GROUP_INCOMPLETE');
}
// Do not load a second physical copy of a provider already included from
// the other tree. require_once is path-based, not symbol-based.
$mad4b_other_root = $root === WPMU_PLUGIN_DIR . '/shared-product-core/'
    ? dirname(__DIR__, 2) . '/legacy-mu-tree/shared-product-core/'
    : WPMU_PLUGIN_DIR . '/shared-product-core/';
$mad4b_included = array_fill_keys(get_included_files(), true);
foreach ($mad4b_provider_plan['files'] as $mad4b_relative) {
    $mad4b_other_file = realpath($mad4b_other_root . $mad4b_relative);
    if ($mad4b_other_file !== false && $mad4b_other_file !== realpath($root . $mad4b_relative)
        && isset($mad4b_included[$mad4b_other_file])) {
        throw new RuntimeException('MAD4B_COMMERCE_PROVIDER_ROOT_CONFLICT:' . $mad4b_relative);
    }
}
foreach ($mad4b_phase_order as $mad4b_phase) {
    require $mad4b_phase_root . $mad4b_phase;
}
unset($mad4b_phase_root, $mad4b_phase_order, $mad4b_phase, $mad4b_provider_plan,
    $mad4b_other_root, $mad4b_included, $mad4b_relative, $mad4b_other_file, $mad4b_plan_file);
