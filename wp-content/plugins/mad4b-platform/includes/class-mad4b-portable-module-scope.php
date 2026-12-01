<?php
/** Compatibility adapter for existing module activation, not an authority or feature registry. */
defined('ABSPATH') || exit;
final class MAD4B_Portable_Module_Scope_V1 {
    /** Local presentation needs a valid WordPress origin, not enrollment. */
    public static function local_origin(): string {
        $home=get_option('home','');
        if(!is_string($home)||$home==='')return '';
        $parts=wp_parse_url($home);
        if(!is_array($parts)||empty($parts['host'])||!in_array($parts['scheme']??'',['http','https'],true)
            ||isset($parts['user'])||isset($parts['pass'])||isset($parts['query'])||isset($parts['fragment']))return '';
        return rtrim($home,'/');
    }
    public static function local_available():bool {return self::local_origin()!=='';}
    /** Imported evidence must match a real existing site identity; never invent one. */
    public static function evidence_site_uuid(string $module):string {
        if(!self::local_available())return '';
        if(class_exists('MAD4B_SCP_Site_Profile',false)&&MAD4B_SCP_Site_Profile::configured()){
            $uuid=MAD4B_SCP_Site_Profile::site_uuid();
            if(wp_is_uuid($uuid)&&rtrim(MAD4B_SCP_Site_Profile::current_origin(),'/')===self::local_origin()){
                if(defined('MAD4B_TENANT_SITE_UUID')&&(string)MAD4B_TENANT_SITE_UUID!==$uuid)return '';
                if(defined('MAD4B_TENANT_ORIGIN')&&rtrim((string)MAD4B_TENANT_ORIGIN,'/')!==self::local_origin())return '';
                return $uuid;
            }
            return '';
        }
        return self::site_uuid($module);
    }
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
        require_once __DIR__.'/wpml-design-sync-policy.php';
        return mad4b_wpml_native_auto_sync_v1($source,$target);
    }
    public static function enabled(string $module): bool {
        return self::site_uuid($module) !== '';
    }
}
