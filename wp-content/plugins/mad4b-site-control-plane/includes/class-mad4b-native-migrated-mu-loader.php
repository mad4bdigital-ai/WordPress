<?php
/**
 * MAD4B Explicit Single-Owner Module Registry (mad4b-site-control-plane).
 * Loads all 24 canonical domain modules directly (no migrated-mu/, no glob()).
 */
defined('ABSPATH') || exit;

if (!function_exists('mad4b_boot_native_modules_scp')) {
    function mad4b_boot_native_modules_scp(string $plugin_dir): array {
        if (!defined('WP_CONTENT_DIR') || !function_exists('add_filter') || !function_exists('add_action')) {
            return [];
        }
        $modules = [
        'includes/00-mad4b-oauth-private-key-path.php',
        'includes/000-mad4b-chatgpt-root-oauth-compat.php',
        'includes/322-mad4b-optional-company-authorization-center.php',
        'includes/393-mad4b-host-authority-owner-console.php',
        'includes/396-wayfa-first-paint-controls.php',
        'includes/420-mad4b-host-v3-owner-console.php',
        'includes/423-mad4b-translation-execution-governance.php',
        'includes/501-mad4b-company-role-reduction-guard.php',
        'includes/mad4b-company-adaptive-controls.php',
        'includes/mad4b-company-credential-manager.php',
        'includes/mad4b-company-credential-received.php',
        'includes/mad4b-company-executor-time-cas-v1.php',
        'includes/mad4b-configuration-jobs.php',
        'includes/mad4b-credential-provider-adapters.php',
        'includes/mad4b-gtm-consent-governance.php',
        'includes/mad4b-jetsearch-accessible-labels.php',
        'includes/mad4b-licensed-term-media-apply-v1.php',
        'includes/mad4b-mcp-entity-labels-v1.php',
        'includes/mad4b-plugin-license-provider-adapters.php',
        'includes/mad4b-plugin-native-license-activation.php',
        'includes/mad4b-secure-credential-envelope.php',
        'includes/mad4b-story-observability.php',
        'includes/mad4b-tour-leader-itinerary-audit-v1.php',
        'includes/mad4b-z-company-media-mcp.php'
        ];
        $loaded = [];
        foreach ($modules as $rel) {
            $file = rtrim($plugin_dir, '/') . '/' . $rel;
            if (!is_file($file) || !is_readable($file)) {
                continue;
            }
            $real = realpath($file) ?: $file;
            if (isset($GLOBALS['mad4b_native_module_paths'][$real])) {
                continue;
            }
            $src = @file_get_contents($file);
            if (is_string($src)) {
                if (preg_match_all('/^\s*(?:final\s+|abstract\s+)?class\s+([A-Za-z_][A-Za-z0-9_]*)\b/m', $src, $cm)) {
                    $dup = false;
                    foreach ($cm[1] as $cn) { if (class_exists($cn, false)) { $dup = true; break; } }
                    if ($dup) { $GLOBALS['mad4b_native_module_shadowed'][] = 'mad4b-site-control-plane/' . $rel; continue; }
                }
                if (preg_match_all('/^\s*function\s+([A-Za-z_][A-Za-z0-9_]*)\s*\(/m', $src, $fm)) {
                    $dup = false;
                    foreach ($fm[1] as $fnm) { if (function_exists($fnm)) { $dup = true; break; } }
                    if ($dup) { $GLOBALS['mad4b_native_module_shadowed'][] = 'mad4b-site-control-plane/' . $rel; continue; }
                }
            }
            $GLOBALS['mad4b_native_module_paths'][$real] = 'mad4b-site-control-plane';
            require_once $file;
            $loaded[] = $rel;
        }
        $GLOBALS['mad4b_native_module_registry']['mad4b-site-control-plane'] = $loaded;
        return $loaded;
    }
}
mad4b_boot_native_modules_scp(dirname(__DIR__));
