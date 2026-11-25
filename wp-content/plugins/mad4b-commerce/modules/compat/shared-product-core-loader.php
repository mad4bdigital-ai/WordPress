<?php
/** Plugin Name: Shared Product Core Loader (Lab) */
if (!defined('ABSPATH')) exit;
if ((!defined('MAD4B_COMMERCE_RUNTIME_ENABLED') || !MAD4B_COMMERCE_RUNTIME_ENABLED) || !defined('MAD4B_COMMERCE_RUNTIME_ENABLED') || !MAD4B_COMMERCE_RUNTIME_ENABLED) return;
$root=WPMU_PLUGIN_DIR.'/shared-product-core/';
// Admin-only registrar deferral. No change to any price, refund or booking handler.
// WP-CLI and Cron retain the original eager declarations for compatibility.
$mad4b_shared_core_admin_registrars = is_admin()
 || (defined('WP_CLI') && WP_CLI)
 || (function_exists('wp_doing_cron') && wp_doing_cron());
// Source-owned phases: the loader preserves every require_once and its order.
require_once __DIR__ . '/../presentation/company-runtime-capability-contract-v1.php';
$mad4b_phase_root = __DIR__ . '/../../runtime-phases/';
$mad4b_phase_order = MAD4B_Company_Runtime_Capability_Contract_V1::commerce_phase_order();
// Detect missing phase files before booting any phase. Keep the original early admission above.
foreach ($mad4b_phase_order as $mad4b_phase) {
    if (!is_file($mad4b_phase_root . $mad4b_phase) || !is_readable($mad4b_phase_root . $mad4b_phase)) {
        throw new RuntimeException('MAD4B_COMMERCE_PHASE_MISSING:' . $mad4b_phase);
    }
}
foreach ($mad4b_phase_order as $mad4b_phase) {
    require $mad4b_phase_root . $mad4b_phase;
}
unset($mad4b_phase_root, $mad4b_phase_order, $mad4b_phase);
