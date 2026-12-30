<?php
/**
 * Module Name: MAD4B Portable Tenant MU Loader
 * Description: Separate per-company UI behavior from the Central WordPress authority.
 * Version: 1.0.0
 */
defined('ABSPATH') || exit;
final class MAD4B_Portable_MU_Context {
    private const MODULES = [
      '301-mad4b-elementor-localization',
      '305-mad4b-elementor-style-parity',
      '311-mad4b-explore-global-contrast',
      '327-mad4b-fluent-passport-locale',
      '347-mad4b-tour-inquiry-sidebar-sticky',
      '350-mad4b-visitor-switchers-locale',
      '336-mad4b-litespeed-local-provider',
      '341-mad4b-tour-query-mega-tree',
      '338-mad4b-js-cpu-intelligence',
      '340-mad4b-critical-front-scripts',
      '342-mad4b-archive-compact-hero-price',
      '343-mad4b-chatbotx-elementor-kit',
      '344-mad4b-mobile-scroll-action',
      '348-mad4b-fluent-phone-brand-and-dial',
    ];
    public static function host(): string {
        return strtolower((string)wp_parse_url((string)(defined('MAD4B_TENANT_ORIGIN') ? MAD4B_TENANT_ORIGIN : ''), PHP_URL_HOST));
    }
    public static function site_uuid(): string {
        return (string)(defined('MAD4B_TENANT_SITE_UUID') ? MAD4B_TENANT_SITE_UUID : '');
    }
    public static function enabled(string $name): bool {
        if (!in_array($name, self::MODULES, true)) return false;
        if (!defined('MAD4B_TENANT_COMPANY_CODE') || !defined('MAD4B_TENANT_ORIGIN') ||
            !defined('MAD4B_TENANT_SITE_UUID') || !defined('MAD4B_TENANT_ENVIRONMENT')) return false;
        if (!preg_match('/^[a-z][a-z0-9-]{2,47}$/D', (string)MAD4B_TENANT_COMPANY_CODE) ||
            !wp_is_uuid(self::site_uuid()) ||
            !in_array(MAD4B_TENANT_ENVIRONMENT, ['staging','production'], true)) return false;
        $expected = rtrim(strtolower((string)MAD4B_TENANT_ORIGIN), '/');
        $current = rtrim(strtolower((string)(class_exists('MAD4B_SCP_Site_Profile', false) ? MAD4B_SCP_Site_Profile::current_origin() : get_option('home',''))), '/');
        if (!str_starts_with($expected,'https://') || $expected !== $current ||
            wp_get_environment_type() !== MAD4B_TENANT_ENVIRONMENT) return false;
        // No cross-company impersonation: a unique native Site Profile is required.
        if (class_exists('MAD4B_SCP_Site_Profile')) {
            return method_exists('MAD4B_SCP_Site_Profile','configured')
                && MAD4B_SCP_Site_Profile::configured()
                && MAD4B_SCP_Site_Profile::site_uuid() === self::site_uuid();
        }
        // Tenant presentation only; wp-config exact origin/site UUID/environment
        // already verified above. Does not grant central or commercial write rights.
        return wp_is_uuid(self::site_uuid()) && (string)MAD4B_TENANT_COMPANY_CODE !== '';

    }
}
// This gate is evaluated before including any shared UI code; company
// identity grants are checked again by enabled() at the point of use.
if (!defined('MAD4B_TENANT_COMPANY_CODE') ||
    !defined('MAD4B_TENANT_ORIGIN') ||
    !defined('MAD4B_TENANT_SITE_UUID') ||
    !defined('MAD4B_TENANT_ENVIRONMENT') ||
    !wp_is_uuid((string)MAD4B_TENANT_SITE_UUID) ||
    rtrim(strtolower((string)get_option('home','')), '/') !== rtrim(strtolower((string)MAD4B_TENANT_ORIGIN), '/') ||
    wp_get_environment_type() !== MAD4B_TENANT_ENVIRONMENT ||
    (!empty($_SERVER['HTTP_HOST']) && strtolower((string)preg_replace('/:[0-9]+$/','',(string)$_SERVER['HTTP_HOST'])) !== strtolower((string)wp_parse_url((string)MAD4B_TENANT_ORIGIN,PHP_URL_HOST)))) return;
// Native read-only date coverage contract; pricing/financial writers stay disabled until separately verified.
$mad4b_core_canonical = (defined('WP_PLUGIN_DIR') ? WP_PLUGIN_DIR : dirname(__DIR__) . '/plugins') . '/mad4b-commerce/legacy-mu-tree/shared-product-core/core.php';
if (!class_exists('Shared_Product_Tour_Rate_Provider', false)) {
    require_once is_readable($mad4b_core_canonical) ? $mad4b_core_canonical : (__DIR__ . '/shared-product-core/core.php');
}
// Published tour date windows only: never writes rates, stock, orders or supplier bookings.
add_filter('shared_product_date_providers', static function ($providers) {
    if (!is_array($providers)) return $providers;
    foreach ($providers as $provider) {
        if ($provider instanceof Shared_Product_Tour_Rate_Provider) return $providers;
    }
    $providers[] = new Shared_Product_Tour_Rate_Provider();
    return $providers;
});
foreach ([
  'frontend-first-paint-styles.php',
  'je-fix-missing-deps.php',
  'astra-elementor-action-compatibility.php',
  'portable-elementor-font-assets.php',
  '301-mad4b-elementor-localization.php',
  '305-mad4b-elementor-style-parity.php',
  '311-mad4b-explore-global-contrast.php',
  '327-mad4b-fluent-passport-locale.php',
  '347-mad4b-tour-inquiry-sidebar-sticky.php',
  '350-mad4b-visitor-switchers-locale.php',
  '336-mad4b-litespeed-local-provider.php',
  '341-mad4b-tour-query-mega-tree.php',
  '338-mad4b-js-cpu-intelligence.php',
  '340-mad4b-critical-front-scripts.php',
  '342-mad4b-archive-compact-hero-price.php',
  '343-mad4b-chatbotx-elementor-kit.php',
  '344-mad4b-mobile-scroll-action.php',
  '348-mad4b-fluent-phone-brand-and-dial.php',
] as $module) {
    $file = __DIR__ . '/portable-modules/' . $module;
    if (is_file($file) && is_readable($file)) require_once $file;
}
