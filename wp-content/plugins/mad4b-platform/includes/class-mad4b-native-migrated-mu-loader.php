<?php
/**
 * MAD4B Native Migrated-MU Module Loader (mad4b-platform).
 * Ensures all owned modules under migrated-mu/ boot natively with the plugin
 * without requiring wp-content/mu-plugins/ shims.
 */
defined('ABSPATH') || exit;

if (!function_exists('mad4b_boot_native_migrated_mu_platform')) {
    function mad4b_boot_native_migrated_mu_platform(string $plugin_dir): array {
        $loaded = [];
        $dirs = ['modules/infra/migrated-mu', 'modules/content/migrated-mu', 'modules/media/migrated-mu', 'modules/presentation/migrated-mu'];
        if (!isset($GLOBALS['mad4b_native_migrated_mu_registry']) || !is_array($GLOBALS['mad4b_native_migrated_mu_registry'])) {
            $GLOBALS['mad4b_native_migrated_mu_registry'] = [];
        }
        foreach ($dirs as $rel) {
            $abs = rtrim($plugin_dir, '/') . '/' . ltrim($rel, '/');
            if (!is_dir($abs)) {
                continue;
            }
            $files = glob($abs . '/*.php');
            if (!is_array($files)) {
                continue;
            }
            sort($files, SORT_STRING);
            foreach ($files as $file) {
                if (!is_file($file) || !is_readable($file)) {
                    continue;
                }
                $base = basename($file);
                if (class_exists('MAD4B_Platform_Legacy_Owner_V1', false) && method_exists('MAD4B_Platform_Legacy_Owner_V1', 'loaded') && MAD4B_Platform_Legacy_Owner_V1::loaded($base)) {
                    continue;
                }
                $real = realpath($file) ?: $file;
                if (isset($GLOBALS['mad4b_native_migrated_mu_paths'][$real])) {
                    continue;
                }
                $GLOBALS['mad4b_native_migrated_mu_paths'][$real] = 'mad4b-platform';
                require_once $file;
                $loaded[] = $rel . '/' . $base;
            }
        }
        $GLOBALS['mad4b_native_migrated_mu_registry']['mad4b-platform'] = $loaded;
        return $loaded;
    }
}
mad4b_boot_native_migrated_mu_platform(dirname(__DIR__));
