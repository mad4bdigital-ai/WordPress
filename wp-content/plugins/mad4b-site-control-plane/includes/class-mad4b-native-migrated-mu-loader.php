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
        'includes/class-mad4b-critical-plugin-health-guard-v1.php',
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
        // Host-bound consoles and credentials require explicit installation intent.
        // Never introduce a default private key path or activate a foreign tenant.
        $local = defined('MAD4B_SCP_LOCAL_MODULES') && is_array(MAD4B_SCP_LOCAL_MODULES)
            ? MAD4B_SCP_LOCAL_MODULES : [];
        $portable = [
            'class-mad4b-critical-plugin-health-guard-v1.php',
            '000-mad4b-chatgpt-root-oauth-compat.php',
            'mad4b-jetsearch-accessible-labels.php',
            'mad4b-company-adaptive-controls.php',
            'mad4b-tour-leader-itinerary-audit-v1.php',
            'mad4b-story-observability.php',
            'mad4b-gtm-consent-governance.php',
            'mad4b-mcp-entity-labels-v1.php',
            '501-mad4b-company-role-reduction-guard.php',
        ];
        $active = [];
        foreach (get_included_files() as $included) {
            $active[basename($included)] = $included;
        }
        $loaded = [];
        foreach ($modules as $rel) {
            $name = basename($rel);
            if (!in_array($name, $portable, true) && !in_array($name, $local, true)) {
                $GLOBALS['mad4b_native_module_status']['mad4b-site-control-plane'][$rel] = 'tenant_only';
                continue;
            }
            $file = rtrim($plugin_dir, '/') . '/' . $rel;
            if (!is_file($file) || !is_readable($file)) {
                $GLOBALS['mad4b_native_module_missing'][] = 'mad4b-site-control-plane/' . $rel;
                continue;
            }
            $real = realpath($file) ?: $file;
            if (isset($active[basename($file)]) && $active[basename($file)] !== $real
                && (strpos($active[basename($file)], '/mu-plugins/') !== false
                    || strpos($active[basename($file)], '/migrated-mu/') !== false)) {
                $GLOBALS['mad4b_native_module_shadowed'][] = 'mad4b-site-control-plane/' . $rel;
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
        $GLOBALS['mad4b_native_module_registry']['mad4b-site-control-plane'] = array_values(array_unique(array_merge(
            $GLOBALS['mad4b_native_module_registry']['mad4b-site-control-plane'] ?? [], $loaded
        )));
        return $loaded;
    }
}
mad4b_boot_native_modules_scp(dirname(__DIR__));
