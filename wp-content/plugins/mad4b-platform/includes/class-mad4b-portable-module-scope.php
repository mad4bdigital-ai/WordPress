<?php
/** Compatibility adapter for existing module activation, not an authority or feature registry. */
defined('ABSPATH') || exit;
final class MAD4B_Portable_Module_Scope_V1 {
    public static function site_uuid(string $module): string {
        // Reuse the already deployed tenant feature owner. Do not infer activation
        // merely from an HTTPS home, module presence or runtime mode.
        if (self::tenant_context()) {
            if (!class_exists('MAD4B_Portable_MU_Context', false)
                || !MAD4B_Portable_MU_Context::enabled($module)) return '';
            if (!class_exists('MAD4B_Experience_Site_Scope_V1', false)) {
                $file = WP_CONTENT_DIR.'/plugins/mad4b-experience/src/shared/class-mad4b-experience-site-scope.php';
                if (!is_file($file) || !is_readable($file)) return '';
                require_once $file;
            }
            if (!MAD4B_Experience_Site_Scope_V1::bound()) return '';
            $uuid = MAD4B_Portable_MU_Context::site_uuid();
            $host = MAD4B_Portable_MU_Context::host();
            if (!empty($_SERVER['HTTP_HOST']) && strtolower((string)preg_replace('/:[0-9]+$/','',(string)$_SERVER['HTTP_HOST'])) !== $host) return '';
            return wp_is_uuid($uuid) ? $uuid : '';
        }
        // Preserve the exact previously deployed central activation during
        // migration; remove this compatibility lane only after native config readback.
        $p = get_option('mad4b_scp_brand_context_profile_v1', []);
        if (wp_get_environment_type() !== 'staging'
            || (string)wp_parse_url(home_url(), PHP_URL_HOST) !== 'tours.dev.mad4b.com'
            || !is_array($p) || ($p['site_uuid'] ?? '') !== 'e5e64bca-ed62-48d2-b2b3-dff693cd702a') return '';
        return (string)$p['site_uuid'];
    }
    public static function tenant_context(): bool {
        return defined('MAD4B_TENANT_COMPANY_CODE') || defined('MAD4B_TENANT_ORIGIN')
            || defined('MAD4B_TENANT_SITE_UUID') || defined('MAD4B_TENANT_ENVIRONMENT');
    }
    // Use the original WPML master and per-post exclusions. Missing owner is
    // not consent to write. No setting is created or changed by this adapter.
    public static function design_sync_allowed(int $source = 0, int $target = 0): bool {
        if (self::tenant_context()) {
            // Only an existing local master setting can admit the migrated
            // tenant writer. The central default remains unchanged.
            if (!defined('ICL_SITEPRESS_VERSION')
                || get_option('mad4b_wpml_design_auto_sync_enabled_v1', false) !== 'yes'
                || (!self::enabled('301-mad4b-elementor-localization')
                    && !self::enabled('305-mad4b-elementor-style-parity'))) return false;
            if (!function_exists('mad4b_wpml_auto_sync_allowed_v1')) {
                $file = __DIR__.'/wpml-design-sync-policy.php';
                if (!is_file($file) || !is_readable($file)) return false;
                require_once $file;
            }
        }
        return function_exists('mad4b_wpml_auto_sync_allowed_v1')
            && mad4b_wpml_auto_sync_allowed_v1($source, $target);
    }
    public static function enabled(string $module): bool {
        return self::site_uuid($module) !== '';
    }
}
