<?php
/**
 * Plugin Name: Shared Product Core — Native Presentation Providers
 * Description: Load original WordPress, WPML, JetEngine and JetSmartFilters public presentation adapters without enabling financial or supplier actions.
 * Version: 1.0.0
 */
defined('ABSPATH') || exit;

// The normal Shared Product Core loader is the single owner when commerce is
// already operational. Never register a second copy of the original adapters.
if (defined('MAD4B_COMMERCE_RUNTIME_ENABLED') && MAD4B_COMMERCE_RUNTIME_ENABLED) return;

// A host may explicitly suspend this presentation-only runtime. No condition
// on staging, production, brand, environment name, or tenant domain.
if (defined('MAD4B_PRESENTATION_RUNTIME_ENABLED') && !MAD4B_PRESENTATION_RUNTIME_ENABLED) return;
// The legacy router may still establish the historical presentation mode.
// The native lane consumes only explicit presentation configuration, never
// defines a runtime flag or activates an inactive Commerce plugin.
$hasRouter = class_exists('MAD4B_MU_File_Resolver_V1', false);
if (!$hasRouter && (!(defined('MAD4B_PRESENTATION_RUNTIME_ENABLED') && MAD4B_PRESENTATION_RUNTIME_ENABLED === true)
    || !class_exists('MAD4B_Commerce_Modules_V1', false))) return;
if ($hasRouter && !defined('MAD4B_PRESENTATION_RUNTIME_ENABLED')) define('MAD4B_PRESENTATION_RUNTIME_ENABLED', true);

// Resolve the original policy from the active owner, without requiring MU.
$originalPolicy = $hasRouter
    ? MAD4B_MU_File_Resolver_V1::path('098-presentation-policy-context.php')
    : __DIR__ . '/098-presentation-policy-context.php';
$modules = [
    'core.php',
    'adapters/presentation-context-registry-v2.php',
    'adapters/presentation-native-facet-discovery-v1.php',
    'adapters/presentation-native-consumer-policy-v1.php',
    'adapters/presentation-company-destination-facet-v1.php',
    'adapters/presentation-native-filter-policy-v1.php',
    'adapters/presentation-catalog-context-v1.php',
    'adapters/presentation-native-destination-query-guard-v1.php',
    // Source-native read-only quote/projection providers. No cart, order,
    // payment, refund, or supplier executor is loaded by these modules.
    'pricing/currency-provider.php',
    'pricing/rate-locale-policy.php',
    'pricing/jetengine-policy-provider.php',
    'pricing/source-resolution-policy.php',
    'pricing/group-tier-policy.php',
    'pricing/price-presenter.php',
    'pricing/price-resolver.php',
];
// Commerce owns the shared provider tree. Resolve a single complete group,
// including the two source-native nested includes, without changing admission.
$dependencies = ['adapters/company-term-eligibility-v1.php','admin/pricing-policy-readiness.php'];
$group = array_merge($modules, $dependencies);
$contract = WP_PLUGIN_DIR . '/mad4b-commerce/modules/presentation/company-runtime-capability-contract-v1.php';
if (!class_exists('MAD4B_Company_Runtime_Capability_Contract_V1', false) && is_readable($contract)) require_once $contract;
$root = is_callable(['MAD4B_Company_Runtime_Capability_Contract_V1','shared_provider_root'])
    ? MAD4B_Company_Runtime_Capability_Contract_V1::shared_provider_root($group)
    : WPMU_PLUGIN_DIR . '/shared-product-core/';
if ($root === null) return;
$alternate = $root === WPMU_PLUGIN_DIR . '/shared-product-core/'
    ? WP_PLUGIN_DIR . '/mad4b-commerce/legacy-mu-tree/shared-product-core/'
    : WPMU_PLUGIN_DIR . '/shared-product-core/';
$included = array_fill_keys(get_included_files(), true);
foreach ($group as $relative) {
    $other = realpath($alternate . $relative);
    if ($other !== false && $other !== realpath($root . $relative) && isset($included[$other])) return;
}
foreach ($group as $relative) {
    $file = $root . $relative;
    if (!is_file($file) || !is_readable($file)) {
        // Keep the original WordPress site alive if a company bundle is
        // incomplete. Do not attempt any commercial fallback.
        return;
    }
}
if (!class_exists('Presentation_Policy_Context_v1', false)) {
    if (!is_file($originalPolicy) || !is_readable($originalPolicy)) return;
    require_once $originalPolicy;
}
foreach ($modules as $relative) require_once $root . $relative;

// The original WPML archive URL filter may be unregistered by another native
// integration during bootstrap. Reattach WPML itself (never rewrite URLs or
// invent locale slugs), and only when it is currently absent.
add_action('wp_loaded', static function (): void {
    $sitepress = $GLOBALS['sitepress'] ?? null;
    $callback = [$sitepress, 'post_type_archive_link_filter'];
    if (is_object($sitepress) && is_callable($callback)
        && has_filter('post_type_archive_link', $callback) === false) {
        add_filter('post_type_archive_link', $callback, 10, 2);
    }
}, 1000);
