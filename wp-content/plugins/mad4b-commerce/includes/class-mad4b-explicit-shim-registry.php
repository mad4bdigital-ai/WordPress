<?php
/**
 * MAD4B Explicit Registered Native Modules (mad4b-commerce) — promoted from legacy MU shims.
 */
defined('ABSPATH') || exit;
if (!function_exists('mad4b_boot_explicit_modules_mad4b_commerce')) {
    function mad4b_boot_explicit_modules_mad4b_commerce(string $plugin_dir): array {
        $modules = [
        'modules/commerce/native-package-commercial/000-mad4b-pricing-page-context.php',
        'modules/commerce/native-package-commercial/mad4b-company-global-profit-v1.php',
        'modules/commerce/native-package-commercial/mad4b-company-policy-registry-v2.php',
        'modules/commerce/native-package-commercial/mad4b-company-pricing-native-selection-v2.php',
        'modules/commerce/native-pricing-admin/004-mad4b-rate-authoring.php',
        'modules/commerce/native-pricing-admin/007-mad4b-stay-price-layers-admin.php',
        'modules/commerce/native-pricing-admin/008-mad4b-stay-pricing-controls-panel.php',
        'modules/commerce/native-pricing-admin/013-mad4b-component-selling-basis-v1.php',
        'modules/commerce/native-pricing-admin/014-mad4b-property-standard-base-v1.php',
        'modules/commerce/native-pricing-admin/020-mad4b-stay-commercial-readiness.php',
        'modules/commerce/native-pricing-admin/484-mad4b-component-shadow.php',
        'modules/commerce/native-pricing-admin/mad4b-accommodation-weight-policies-v1.php',
        'modules/commerce/native-pricing-admin/mad4b-company-policy-broker-bridge.php',
        'modules/commerce/native-pricing-admin/mad4b-company-policy-rest-v2.php',
        'modules/commerce/native-pricing-admin/mad4b-component-cost-contract-v1.php',
        'modules/commerce/native-pricing-admin/mad4b-extra-form6-preferences-v1.php',
        'modules/commerce/native-pricing-admin/mad4b-itinerary-overnight-source-v1.php',
        'modules/commerce/native-pricing-admin/mad4b-itinerary-transport-pricing-inspector-v1.php',
        'modules/commerce/native-pricing-admin/mad4b-jetengine-native-pricing-cas-v1.php',
        'modules/commerce/native-pricing-admin/mad4b-native-pricing-save-proof-v1.php',
        'modules/commerce/native-pricing-admin/mad4b-nile-board-property-inheritance-v1.php',
        'modules/commerce/native-pricing-admin/mad4b-nile-cruise-readiness-native-v1.php',
        'modules/commerce/native-pricing-admin/mad4b-package-hotel-stage-cost-preview-v1.php',
        'modules/commerce/native-pricing-admin/mad4b-pricing-entity-picker-v1.php',
        'modules/commerce/native-pricing-admin/mad4b-pricing-rules-visibility-v1.php',
        'modules/commerce/native-pricing-admin/mad4b-property-unit-quickview-bridge-v1.php',
        'modules/commerce/native-pricing-admin/mad4b-property-units-preview.php',
        'modules/commerce/native-pricing-admin/mad4b-rate-naming-and-note-v1.php',
        'modules/commerce/native-pricing-admin/mad4b-self-rate-supersession-v1.php',
        'modules/commerce/native-pricing-admin/mad4b-smart-itinerary-choices-v1.php',
        'modules/commerce/native-pricing-admin/mad4b-tenant-pricing-options-parity-v1.php',
        'modules/commerce/native-pricing-admin/mad4b-tour-price-distribution-v1.php',
        'modules/commerce/native-pricing-admin/mad4b-unified-pricing-policy-registry-v1.php'
        ];
        $loaded = [];
        foreach ($modules as $rel) {
            $file = rtrim($plugin_dir, '/') . '/' . $rel;
            if (!is_file($file) || !is_readable($file)) continue;
            $real = realpath($file) ?: $file;
            if (isset($GLOBALS['mad4b_explicit_module_paths'][$real])) continue;
            $src = @file_get_contents($file);
            if (is_string($src)) {
                if (preg_match_all('/^\s*(?:final\s+|abstract\s+)?class\s+([A-Za-z_][A-Za-z0-9_]*)\b/m', $src, $cm)) {
                    $dup = false;
                    foreach ($cm[1] as $cn) { if (class_exists($cn, false)) { $dup = true; break; } }
                    if ($dup) continue;
                }
                if (preg_match_all('/^\s*function\s+([A-Za-z_][A-Za-z0-9_]*)\s*\(/m', $src, $fm)) {
                    $dup = false;
                    foreach ($fm[1] as $fnm) { if (function_exists($fnm)) { $dup = true; break; } }
                    if ($dup) continue;
                }
            }
            $GLOBALS['mad4b_explicit_module_paths'][$real] = 'mad4b-commerce';
            require_once $file;
            $loaded[] = $rel;
        }
        $GLOBALS['mad4b_explicit_module_registry']['mad4b-commerce'] = $loaded;
        return $loaded;
    }
}
if (function_exists('add_action') && function_exists('add_filter') && function_exists('add_shortcode')) {
    mad4b_boot_explicit_modules_mad4b_commerce(dirname(__DIR__));
}
