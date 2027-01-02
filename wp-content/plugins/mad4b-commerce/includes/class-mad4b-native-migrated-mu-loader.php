<?php
/**
 * MAD4B Explicit Single-Owner Module Registry (mad4b-commerce).
 * Loads all 23 canonical domain modules directly (no migrated-mu/, no glob()).
 */
defined('ABSPATH') || exit;

if (!function_exists('mad4b_boot_native_modules_commerce')) {
    function mad4b_boot_native_modules_commerce(string $plugin_dir): array {
        if (!defined('WP_CONTENT_DIR') || !function_exists('add_filter') || !function_exists('add_action')) {
            return [];
        }
        $modules = [
        'modules/commerce/006-wayfa-pricing-product-admin.php',
        'modules/commerce/127-portable-tour-transport-visibility.php',
        'modules/commerce/128-presentation-transport-context.php',
        'modules/commerce/278-mad4b-trip-order-amendments-v1.php',
        'modules/commerce/279-mad4b-trip-order-ui-v1.php',
        'modules/commerce/395-wayfa-js-dependency-order.php',
        'modules/commerce/432-mad4b-rate-price-language-parity-v1.php',
        'modules/commerce/489-mad4b-booking-fulfillment-policy-v1.php',
        'modules/commerce/490-mad4b-unified-booking-fulfillment-v2.php',
        'modules/commerce/mad4b-advance-checkout-ux.php',
        'modules/commerce/mad4b-booking-operations-order-v1.php',
        'modules/commerce/mad4b-booking-operations-source-families-v1.php',
        'modules/commerce/mad4b-cruise-price-source-fallback-v1.php',
        'modules/commerce/mad4b-early-payment-benefits-v1.php',
        'modules/commerce/mad4b-google-transport-routes-v1.php',
        'modules/commerce/mad4b-itinerary-transport-conditional-v1.php',
        'modules/commerce/mad4b-itinerary-transport-sourcing-v1.php',
        'modules/commerce/mad4b-request-woocommerce-email-v1.php',
        'modules/commerce/mad4b-transport-gallery-integrity-v1.php',
        'modules/commerce/mad4b-transport-pdf-central-alerts-v1.php',
        'modules/commerce/mad4b-transport-pdf-route-fallback-v1.php',
        'modules/commerce/mad4b-transport-request-party-context-v1.php',
        'modules/commerce/mad4b-woocommerce-shop-visibility.php'
        ];
        $active = [];
        foreach (get_included_files() as $included) {
            $active[basename($included)] = $included;
        }
        $loaded = [];
        foreach ($modules as $rel) {
            $file = rtrim($plugin_dir, '/') . '/' . $rel;
            if (!is_file($file) || !is_readable($file)) {
                $GLOBALS['mad4b_native_module_missing'][] = 'mad4b-commerce/' . $rel;
                continue;
            }
            $real = realpath($file) ?: $file;
            if (isset($active[basename($file)]) && $active[basename($file)] !== $real
                && (strpos($active[basename($file)], '/mu-plugins/') !== false
                    || strpos($active[basename($file)], '/migrated-mu/') !== false)) {
                $GLOBALS['mad4b_native_module_shadowed'][] = 'mad4b-commerce/' . $rel;
                continue;
            }
            if (isset($GLOBALS['mad4b_native_module_paths'][$real])) {
                continue;
            }
            $src = @file_get_contents($file);
            if (is_string($src)) {
                if (preg_match_all('/^\s*(?:final\s+|abstract\s+)?class\s+([A-Za-z_][A-Za-z0-9_]*)\b/m', $src, $cm)) {
                    $dup = false;
                    foreach ($cm[1] as $cn) { if (class_exists($cn, false)) { $dup = true; break; } }
                    if ($dup) { $GLOBALS['mad4b_native_module_shadowed'][] = 'mad4b-commerce/' . $rel; continue; }
                }
                if (preg_match_all('/^\s*function\s+([A-Za-z_][A-Za-z0-9_]*)\s*\(/m', $src, $fm)) {
                    $dup = false;
                    foreach ($fm[1] as $fnm) { if (function_exists($fnm)) { $dup = true; break; } }
                    if ($dup) { $GLOBALS['mad4b_native_module_shadowed'][] = 'mad4b-commerce/' . $rel; continue; }
                }
            }
            $GLOBALS['mad4b_native_module_paths'][$real] = 'mad4b-commerce';
            require_once $file;
            $loaded[] = $rel;
        }
        $GLOBALS['mad4b_native_module_registry']['mad4b-commerce'] = array_values(array_unique(array_merge(
            $GLOBALS['mad4b_native_module_registry']['mad4b-commerce'] ?? [], $loaded
        )));
        return $loaded;
    }
}
mad4b_boot_native_modules_commerce(dirname(__DIR__));
