<?php
/**
 * Plugin Name: MAD4B Platform
 * Description: Shared platform services and tenant presentation components; central administration remains separately scoped.
 * Version: 0.2.167
 * Requires PHP: 8.0
 */
defined('ABSPATH')||exit;
// Runtime modules are loaded early from the one MU bootstrap, in original
// order, to preserve authority and inter-module dependencies. This plugin
// supplies the inventory/Settings surface and the native presentation owners below.
final class MAD4B_Platform_Modules_V1 {
 public const VERSION='0.2.167';
 public static function installed():bool {return true;}
}

require_once __DIR__.'/includes/class-mad4b-platform-legacy-owner.php';

require_once __DIR__.'/modules/events/class-mad4b-platform-events-v1.php';

// Central, read-only WordPress / JetEngine field schema service. Other MAD4B
// plugins consume this public contract; ownership and lifecycle stay here.
require_once __DIR__.'/includes/class-mad4b-field-mapping-discovery-v1.php';
require_once __DIR__.'/includes/class-mad4b-cost-source-qualification-v1.php';
require_once __DIR__.'/includes/class-mad4b-private-supplier-evidence-vault-v1.php';
require_once __DIR__.'/includes/class-mad4b-supplier-document-trust-registry-v1.php';
MAD4B_Cost_Source_Qualification_V1::boot();
require_once __DIR__.'/includes/class-mad4b-jetengine-cct-field-discovery-adapter-v1.php';
MAD4B_JetEngine_CCT_Field_Discovery_Adapter_V1::boot();
require_once __DIR__.'/modules/services/service-fulfillment-authority-v1.php';

// Read-only operational inventory, no write or module-disable endpoints.
require_once __DIR__ . '/includes/class-mad4b-module-registry-admin.php';

// Transitional native owner of the original local lifecycle protection.
// Existing MU deployments retain the early owner and its original order.
add_action('plugins_loaded', static function (): void {
    if (class_exists('MAD4B_Lifecycle_Access', false) || did_action('init')) return;
    if (!class_exists('MAD4B_Commerce_Modules_V1', false)
        || !class_exists('MAD4B_Company_Runtime_Capability_Contract_V1', false)
        || MAD4B_Company_Runtime_Capability_Contract_V1::runtime_mode() !== 'commerce') return;
    if (class_exists('MAD4B_MU_File_Resolver_V1', false)) return;
    $file = __DIR__.'/modules/authority/003-mad4b-lifecycle-access.php';
    if (is_file($file) && is_readable($file)) require_once $file;
}, 6);

require_once __DIR__.'/includes/class-mad4b-native-presentation-loader.php';
require_once __DIR__.'/modules/presentation/native-elementor-css-lifecycle.php';
require_once __DIR__.'/modules/presentation/destination-continent-expansion.php';
require_once __DIR__.'/modules/presentation/mad4b-destination-demand-rank-v1.php';
require_once __DIR__.'/modules/presentation/secondary-listing-delivery-guard.php';
require_once __DIR__.'/modules/presentation/navigation-lazy-listings.php';
require_once __DIR__.'/modules/presentation/elementor-sticky-lifecycle.php';
require_once __DIR__.'/modules/presentation/tenant-runtime-guards.php';
// Preserve the existing early MU owner, but cover ordinary plugin deployments.
add_action('plugins_loaded', static function (): void {
    if (!function_exists('jet_engine') || function_exists('mad4b_secondary_grid_lazy_eligible')) return;
    require_once __DIR__.'/modules/presentation/secondary-listing-lazy.php';
}, 9);

require_once __DIR__.'/modules/compat/destination-url-aliases.php';
add_action('plugins_loaded', [MAD4B_Native_Presentation_Loader_V1::class, 'boot'], 8);
add_action('plugins_loaded', [MAD4B_Native_Presentation_Loader_V1::class, 'boot_compatibility_helpers'], 8);
add_action('plugins_loaded', [MAD4B_Native_Presentation_Loader_V1::class, 'boot_compatibility_tags'], 8);
add_action('plugins_loaded', [MAD4B_Native_Presentation_Loader_V1::class, 'boot_compatibility_services'], 8);
add_action('plugins_loaded', [MAD4B_Native_Presentation_Loader_V1::class, 'boot_compatibility_diagnostics'], 8);
add_action('plugins_loaded', [MAD4B_Native_Presentation_Loader_V1::class, 'boot_compatibility_admin'], 8);
add_action('plugins_loaded', [MAD4B_Native_Presentation_Loader_V1::class, 'boot_shared_providers'], 8);
add_action('plugins_loaded', [MAD4B_Native_Presentation_Loader_V1::class, 'boot_destination_hierarchy_tags'], 9);
add_action('plugins_loaded', [MAD4B_Native_Presentation_Loader_V1::class, 'boot_destination_presentation_ui'], 9);
add_action('plugins_loaded', [MAD4B_Native_Presentation_Loader_V1::class, 'boot_general_search'], 9);
add_action('plugins_loaded', [MAD4B_Native_Presentation_Loader_V1::class, 'boot_taxonomy_archive_tag'], 9);
add_action('plugins_loaded', [MAD4B_Native_Presentation_Loader_V1::class, 'boot_brand_tags'], 111);
// The original Commerce selection view owner is not a checkout grant.
add_action('plugins_loaded', static function (): void {
    if (!class_exists('MAD4B_Commerce_Modules_V1', false)
        || !class_exists('MAD4B_Company_Runtime_Capability_Contract_V1', false)
        || MAD4B_Company_Runtime_Capability_Contract_V1::runtime_mode() !== 'commerce'
        || class_exists('MAD4B_MU_File_Resolver_V1', false)
        || did_action('wp_enqueue_scripts')) return;
    $file = __DIR__.'/modules/compat/local-presentation-selection-registry-v1.php';
    if (is_readable($file)) require_once $file;
}, 8);

// Load the original WPML reconciliation owner before its plugins_loaded boot.
// Retain a pre-existing MU owner; discovery is independent of write opt-in.
add_action('plugins_loaded', static function (): void {
    if (!defined('ICL_SITEPRESS_VERSION') || class_exists('MAD4B_WPML_Design_Reconciliation_V1', false)
        || did_action('init')) return;
    $file=__DIR__.'/modules/presentation/349-mad4b-wpml-design-reconciliation.php';
    if (is_readable($file)) require_once $file;
}, 60);

add_action('plugins_loaded', static function (): void {
    if (!defined('ICL_SITEPRESS_VERSION') || did_action('init')) return;
    foreach ([
        'MAD4B_Elementor_Localization_V1'=>'301-mad4b-elementor-localization.php',
        'MAD4B_Elementor_Style_Parity_V1'=>'305-mad4b-elementor-style-parity.php',
        'MAD4B_WPML_ContentJob_Adapter'=>'350-wpml-job-adapter.php',
        'MAD4B_WPML_Translation_Need_V1'=>'351-mad4b-wpml-translation-need.php',
        'MAD4B_WPML_Technical_Copy_V1'=>'352-mad4b-wpml-technical-copy.php',
        'MAD4B_WPML_Section_Content_Jobs'=>'355-mad4b-wpml-section-content-jobs.php',
    ] as $owner=>$relative) {
        $file=__DIR__.'/modules/presentation/'.$relative;
        if (!class_exists($owner,false)&&is_readable($file))require_once $file;
    }
}, 15);

// Brand schema discovery is independent of commercial and translation activation.
add_action('plugins_loaded', static function (): void {
    if (did_action('init')) return;
    if (!function_exists('company_brand_option_fields_v1')) require_once __DIR__.'/modules/operations/company-brand-options.php';
    if (!class_exists('MAD4B_Brand_Experience_Core', false)) require_once __DIR__.'/modules/services/353-mad4b-brand-experience-core.php';
}, 15);

// Local UI owners do not require a portable tenant MU bootstrap.
add_action('plugins_loaded',[MAD4B_Native_Presentation_Loader_V1::class,'boot_local_asset_owners'],15);
add_action('plugins_loaded',[MAD4B_Native_Presentation_Loader_V1::class,'boot_stable_listing_css_owners'],16);
add_action('plugins_loaded',[MAD4B_Native_Presentation_Loader_V1::class,'boot_critical_css_owners'],16);
add_action('plugins_loaded',static function():void {
    if(did_action('init'))return;
    foreach([
        'MAD4B_Fluent_Passport_Locale_V1'=>'presentation/327-mad4b-fluent-passport-locale.php',
        'MAD4B_JS_CPU_Intelligence'=>'compat/338-mad4b-js-cpu-intelligence.php',
        'MAD4B_Critical_Front_Scripts_V1'=>'compat/340-mad4b-critical-front-scripts.php',
        'MAD4B_Archive_Hero_Price_V1'=>'compat/342-mad4b-archive-compact-hero-price.php',
    ] as $owner=>$relative){
        $file=__DIR__.'/modules/'.$relative;
        if(!class_exists($owner,false)&&is_readable($file))require_once $file;
    }
    $file=__DIR__.'/modules/services/311-mad4b-explore-global-contrast.php';
    if(!MAD4B_Platform_Legacy_Owner_V1::loaded_relative('portable-modules/311-mad4b-explore-global-contrast.php') && is_readable($file))require_once $file;
},15);

require_once __DIR__.'/includes/class-mad4b-native-tour-navigation-loader.php';
if (class_exists('MAD4B_Native_Tour_Navigation_Loader_V1', false))
    add_action('plugins_loaded', [MAD4B_Native_Tour_Navigation_Loader_V1::class, 'boot'], 8);

// Retain any existing media owner; native provider uses local Elementor data.
if (!class_exists('MAD4B_Adaptive_Listing_Media',false) && !class_exists('MAD4B_Listing_Media_Diagnostics',false)) {
    require_once __DIR__.'/modules/presentation/listing-media/module.php';
}

// Media integrity is a shared service, not a gallery rendering dependency.
add_action('plugins_loaded',static function():void{
    $loader=__DIR__.'/modules/services/media-integrity/class-mad4b-local-media-integrity-loader.php';
    if(is_readable($loader)){require_once $loader;MAD4B_Local_Media_Integrity_Loader_V1::boot();}
},7);

// Optional separately catalogued gallery component.
add_action('plugins_loaded', static function (): void {
    $loader = __DIR__.'/includes/class-mad4b-native-tour-gallery-loader.php';
    if (!is_readable($loader)) return;
    require_once $loader;
    MAD4B_Native_Tour_Gallery_Loader_V1::boot();
}, 30);

add_action('plugins_loaded', static function (): void {
    $loader=__DIR__.'/includes/class-mad4b-native-destination-activity-loader.php';
    if(!is_readable($loader))return;
    require_once $loader;
    MAD4B_Native_Destination_Activity_Loader_V1::boot();
}, 31);

add_action('plugins_loaded',static function():void{
    $loader=__DIR__.'/includes/class-mad4b-native-contact-presentation-loader.php';
    if(!is_readable($loader))return;
    require_once $loader;
    MAD4B_Native_Contact_Presentation_Loader_V1::boot();
},32);

add_action('plugins_loaded',static function():void{
    $loader=__DIR__.'/includes/class-mad4b-native-contact-delivery-loader.php';
    if(!is_readable($loader))return;
    require_once $loader;
    MAD4B_Native_Contact_Delivery_Loader_V1::boot();
},33);

// Public contact details are independent of the operational mail owner.
add_action('plugins_loaded',static function():void{
    $module=__DIR__.'/modules/presentation/contact/public-details.php';
    if(is_readable($module)&&!class_exists('MAD4B_Native_Contact_Details_V1',false))
        require_once $module;
},34);

// Native owner for the former JetEngine carousel MU presentation hook.
if (!MAD4B_Platform_Legacy_Owner_V1::loaded('391-jetengine-carousel-unique-slides.php')) require_once __DIR__.'/modules/presentation/jetengine-carousel-unique-slides.php';

// Native tour share first-paint presentation owner.
if (!MAD4B_Platform_Legacy_Owner_V1::loaded('mad4b-tour-share-dropbar-first-paint.php')) require_once __DIR__.'/modules/presentation/tour-share-dropbar-first-paint.php';

// Batch-owned native presentation hooks; original MU sources quarantined after parity check.
if (!MAD4B_Platform_Legacy_Owner_V1::loaded('mad4b-tour-shared-icon-styles.php')) require_once __DIR__.'/modules/presentation/mu-batch/mad4b-tour-shared-icon-styles.php';
if (!MAD4B_Platform_Legacy_Owner_V1::loaded('mad4b-tour-hero-critical-css.php')) require_once __DIR__.'/modules/presentation/mu-batch/mad4b-tour-hero-critical-css.php';
if (!MAD4B_Platform_Legacy_Owner_V1::loaded('mad4b-home-atf-critical-css.php')) require_once __DIR__.'/modules/presentation/mad4b-atf-elementor-css-v1.php';
if (!MAD4B_Platform_Legacy_Owner_V1::loaded('mad4b-head-lcp-and-render-optimizer-v1.php')) require_once __DIR__.'/modules/presentation/mad4b-head-lcp-and-render-optimizer-v1.php';
if (!MAD4B_Platform_Legacy_Owner_V1::loaded('mad4b-home-heading-final-render.php')) require_once __DIR__.'/modules/presentation/mu-batch/mad4b-home-heading-final-render.php';

// Automated batch: native-owned public presentation hooks.
if (!MAD4B_Platform_Legacy_Owner_V1::loaded('424-mad4b-mobile-header-locale-flow.php')) require_once __DIR__.'/modules/presentation/mu-batch/424-mad4b-mobile-header-locale-flow.php';
if (!MAD4B_Platform_Legacy_Owner_V1::loaded('428-mad4b-mobile-bottom-action-nav-visibility.php')) require_once __DIR__.'/modules/presentation/mu-batch/428-mad4b-mobile-bottom-action-nav-visibility.php';
if (!MAD4B_Platform_Legacy_Owner_V1::loaded('mad4b-company-astra-assets-policy.php')) require_once __DIR__.'/modules/presentation/mu-batch/mad4b-company-astra-assets-policy.php';

// Hash-qualified native presentation migration batch.
if (!MAD4B_Platform_Legacy_Owner_V1::loaded('411-mad4b-direct-menu-link-contract.php')) require_once __DIR__.'/modules/presentation/mu-batch/411-mad4b-direct-menu-link-contract.php';
if (!MAD4B_Platform_Legacy_Owner_V1::loaded('417-mad4b-destination-empty-guards.php')) require_once __DIR__.'/modules/presentation/mu-batch/417-mad4b-destination-empty-guards.php';
if (!MAD4B_Platform_Legacy_Owner_V1::loaded('420-mad4b-favourites-no-autoadd.php')) require_once __DIR__.'/modules/presentation/mu-batch/420-mad4b-favourites-no-autoadd.php';
if (!MAD4B_Platform_Legacy_Owner_V1::loaded('421-mad4b-favourites-element-cache-isolation.php')) require_once __DIR__.'/modules/presentation/mu-batch/421-mad4b-favourites-element-cache-isolation.php';
if (!MAD4B_Platform_Legacy_Owner_V1::loaded('439-mad4b-elementor-anchor-observer-coalesce.php')) require_once __DIR__.'/modules/presentation/mu-batch/439-mad4b-elementor-anchor-observer-coalesce.php';
if (!MAD4B_Platform_Legacy_Owner_V1::loaded('mad4b-country-aware-home-headings.php')) require_once __DIR__.'/modules/presentation/mu-batch/mad4b-country-aware-home-headings.php';
if (!MAD4B_Platform_Legacy_Owner_V1::loaded('mad4b-destination-context-cache-isolation.php')) require_once __DIR__.'/modules/presentation/mu-batch/mad4b-destination-context-cache-isolation.php';
if (!MAD4B_Platform_Legacy_Owner_V1::loaded('mad4b-public-legal-pages.php')) require_once __DIR__.'/modules/presentation/mu-batch/mad4b-public-legal-pages.php';

// Hash-qualified native presentation migration batch.
if (!MAD4B_Platform_Legacy_Owner_V1::loaded('mad4b-home-hero-font-preload.php')) require_once __DIR__.'/modules/presentation/mu-batch/mad4b-home-hero-font-preload.php';
if (!MAD4B_Platform_Legacy_Owner_V1::loaded('mad4b-listing-background-repair.php')) require_once __DIR__.'/modules/presentation/mu-batch/mad4b-listing-background-repair.php';
if (!MAD4B_Platform_Legacy_Owner_V1::loaded('mad4b-reviews-gallery-layout-v1.php')) require_once __DIR__.'/modules/presentation/mu-batch/mad4b-reviews-gallery-layout-v1.php';
if (!MAD4B_Platform_Legacy_Owner_V1::loaded('mad4b-tour-secondary-paint.php')) require_once __DIR__.'/modules/presentation/mu-batch/mad4b-tour-secondary-paint.php';
if (!MAD4B_Platform_Legacy_Owner_V1::loaded('mad4b-tour-card-wpml-conversion.php')) require_once __DIR__.'/modules/presentation/mu-batch/mad4b-tour-card-wpml-conversion.php';

// Hash-qualified native presentation migration batch.
if (!MAD4B_Platform_Legacy_Owner_V1::loaded('418-mad4b-destination-card-interaction.php')) require_once __DIR__.'/modules/presentation/mu-batch/418-mad4b-destination-card-interaction.php';
if (!MAD4B_Platform_Legacy_Owner_V1::loaded('440-mad4b-tour-woo-gallery-js-admission.php')) require_once __DIR__.'/modules/presentation/mu-batch/440-mad4b-tour-woo-gallery-js-admission.php';

// Hash-qualified native presentation migration batch.
if (!MAD4B_Platform_Legacy_Owner_V1::loaded('mad4b-localized-commerce-pages.php')) require_once __DIR__.'/modules/presentation/mu-batch/mad4b-localized-commerce-pages.php';
if (!MAD4B_Platform_Legacy_Owner_V1::loaded('mad4b-nile-program-cache-guard.php')) require_once __DIR__.'/modules/presentation/mu-batch/mad4b-nile-program-cache-guard.php';
if (!MAD4B_Platform_Legacy_Owner_V1::loaded('mad4b-rates-elementor-dynamic-cache.php')) require_once __DIR__.'/modules/presentation/mu-batch/mad4b-rates-elementor-dynamic-cache.php';

// Hash-qualified native presentation migration batch.
if (!MAD4B_Platform_Legacy_Owner_V1::loaded('389-mad4b-archive-async-asset-epoch.php')) require_once __DIR__.'/modules/presentation/mu-batch/389-mad4b-archive-async-asset-epoch.php';
if (!MAD4B_Platform_Legacy_Owner_V1::loaded('mad4b-elementor-copy-readiness-producer.php')) require_once __DIR__.'/modules/presentation/mu-batch/mad4b-elementor-copy-readiness-producer.php';

// Hash-qualified native presentation migration batch.
if (!MAD4B_Platform_Legacy_Owner_V1::loaded('mad4b-feature009-mobile-filters.php')) require_once __DIR__.'/modules/presentation/mu-batch/mad4b-feature009-mobile-filters.php';

// Hash-qualified native presentation migration batch.
if (!MAD4B_Platform_Legacy_Owner_V1::loaded('mad4b-destination-permalink-invalidation.php')) require_once __DIR__.'/modules/presentation/mu-batch/mad4b-destination-permalink-invalidation.php';

// Hash-qualified native presentation migration batch.
if (!MAD4B_Platform_Legacy_Owner_V1::loaded('mad4b-destination-parent-redirect.php')) require_once __DIR__.'/modules/presentation/mu-batch/mad4b-destination-parent-redirect.php';

// Hash-qualified native presentation migration batch.
if (!MAD4B_Platform_Legacy_Owner_V1::loaded('mad4b-company-neutral-admin-links.php')) require_once __DIR__.'/modules/presentation/mu-batch/mad4b-company-neutral-admin-links.php';

// Native asset hooks; asset files remain in MU assets directory.
if (!MAD4B_Platform_Legacy_Owner_V1::loaded('mad4b-destination-first-root-expanded.php')) require_once __DIR__.'/modules/presentation/mu-batch/mad4b-destination-first-root-expanded.php';
if (!MAD4B_Platform_Legacy_Owner_V1::loaded('385-mad4b-scrolltop-hero-parity.php')) require_once __DIR__.'/modules/presentation/mu-batch/385-mad4b-scrolltop-hero-parity.php';

if (!MAD4B_Platform_Legacy_Owner_V1::loaded('mad4b-faq-brand-kit-style.php')) require_once __DIR__.'/modules/presentation/mu-batch/mad4b-faq-brand-kit-style.php';

if (!MAD4B_Platform_Legacy_Owner_V1::loaded('mad4b-mobile-destination-toc.php')) require_once __DIR__.'/modules/presentation/mu-batch/mad4b-mobile-destination-toc.php';

if (!MAD4B_Platform_Legacy_Owner_V1::loaded('mad4b-dynamic-empty-sections.php')) require_once __DIR__.'/modules/presentation/mu-batch/mad4b-dynamic-empty-sections.php';

if (!MAD4B_Platform_Legacy_Owner_V1::loaded('mad4b-header-css-cache-contract.php')) require_once __DIR__.'/modules/presentation/mu-batch/mad4b-header-css-cache-contract.php';

// Hash-qualified native presentation migration batch.
if (!MAD4B_Platform_Legacy_Owner_V1::loaded('mad4b-governorate-scenic-card-v1.php')) require_once __DIR__.'/modules/presentation/mu-batch/mad4b-governorate-scenic-card-v1.php';

// Hash-qualified native presentation migration batch.
if (!MAD4B_Platform_Legacy_Owner_V1::loaded('mad4b-tour-card-dynamic-css.php')) require_once __DIR__.'/modules/presentation/mu-batch/mad4b-tour-card-dynamic-css.php';

// Hash-qualified native presentation migration batch.
if (!MAD4B_Platform_Legacy_Owner_V1::loaded('416-mad4b-responsive-viewport-integrity.php')) require_once __DIR__.'/modules/presentation/mu-batch/416-mad4b-responsive-viewport-integrity.php';
if (!MAD4B_Platform_Legacy_Owner_V1::loaded('mad4b-form6-guide-locale-default-v1.php')) require_once __DIR__.'/modules/presentation/mu-batch/mad4b-form6-guide-locale-default-v1.php';
if (!MAD4B_Platform_Legacy_Owner_V1::loaded('mad4b-taxonomy-faq-readiness.php')) require_once __DIR__.'/modules/presentation/mu-batch/mad4b-taxonomy-faq-readiness.php';

// Hash-qualified native presentation migration batch.
if (!MAD4B_Platform_Legacy_Owner_V1::loaded('mad4b-service-inquiry-cta-v1.php')) require_once __DIR__.'/modules/presentation/mu-batch/mad4b-service-inquiry-cta-v1.php';
if (!MAD4B_Platform_Legacy_Owner_V1::loaded('451-mad4b-offscreen-uael-gallery-admission.php')) require_once __DIR__.'/modules/presentation/mu-batch/451-mad4b-offscreen-uael-gallery-admission.php';

// Hash-qualified native presentation migration batch.
if (!MAD4B_Platform_Legacy_Owner_V1::loaded('mad4b-jet-static-dynamic-css-bypass.php')) require_once __DIR__.'/modules/presentation/mu-batch/mad4b-jet-static-dynamic-css-bypass.php';
if (!MAD4B_Platform_Legacy_Owner_V1::loaded('445-mad4b-header-select-lazy.php')) require_once __DIR__.'/modules/presentation/mu-batch/445-mad4b-header-select-lazy.php';

if (!MAD4B_Platform_Legacy_Owner_V1::loaded('mad4b-tour-mobile-popup-native.php')) require_once __DIR__.'/modules/presentation/mu-batch/mad4b-tour-mobile-popup-native.php';

if (!MAD4B_Platform_Legacy_Owner_V1::loaded('mad4b-extra-cards-carousel-support-v1.php')) require_once __DIR__.'/modules/presentation/mu-batch/mad4b-extra-cards-carousel-support-v1.php';

// Isolated parity-qualified MU batch; load only after MU retirement.
if (!MAD4B_Platform_Legacy_Owner_V1::loaded('402-wayfa-safe-elementor-css-segments.php')) require_once __DIR__.'/modules/presentation/mu-batch/402-wayfa-safe-elementor-css-segments.php';
if (!MAD4B_Platform_Legacy_Owner_V1::loaded('409-mad4b-tour-visibility-recovery.php')) require_once __DIR__.'/modules/presentation/mu-batch/409-mad4b-tour-visibility-recovery.php';
if (!MAD4B_Platform_Legacy_Owner_V1::loaded('410-mad4b-tour-rate-lazy-footprint.php')) require_once __DIR__.'/modules/presentation/mu-batch/410-mad4b-tour-rate-lazy-footprint.php';
if (!MAD4B_Platform_Legacy_Owner_V1::loaded('412-mad4b-lazy-jet-backgrounds.php')) require_once __DIR__.'/modules/presentation/mu-batch/412-mad4b-lazy-jet-backgrounds.php';
if (!MAD4B_Platform_Legacy_Owner_V1::loaded('416-mad4b-tour-css-delivery.php')) require_once __DIR__.'/modules/presentation/mu-batch/416-mad4b-tour-css-delivery.php';

// Qualified rate-policy bridges: preserve a pre-existing MU owner.
if (!class_exists('MAD4B_Tour_Rate_Cache_Lifecycle_V1', false)) require_once __DIR__.'/modules/presentation/mu-batch/147-mad4b-tour-rate-cache-lifecycle.php';
if (!class_exists('MAD4B_Rate_Plan_Company_Policy_Recheck_V1', false)) require_once __DIR__.'/modules/presentation/mu-batch/mad4b-rate-plan-company-policy-recheck-v1.php';

// Native listing and tour-viewpoint owners, preserving legacy MU compatibility.
if (!class_exists('MAD4B_Listing_Content_Context', false)) require_once __DIR__.'/modules/presentation/mu-batch/mad4b-listing-content-context.php';
if (!class_exists('MAD4B_Tour_Viewpoint_Coverage_V1', false)) require_once __DIR__.'/modules/presentation/mu-batch/mad4b-tour-viewpoint-coverage-v1.php';

// Native listing and tour-viewpoint owners, preserving legacy MU compatibility.
if (!class_exists('MAD4B_Destination_Locale_Fallback', false)) require_once __DIR__.'/modules/presentation/mu-batch/mad4b-destination-locale-fallback.php';
if (!class_exists('MAD4B_Transport_Facts_Visibility_V1', false)) require_once __DIR__.'/modules/presentation/mu-batch/mad4b-transport-facts-visibility-v1.php';
if (!class_exists('MAD4B_UAEL_Server_Defer_V1', false)) require_once __DIR__.'/modules/presentation/mu-batch/mad4b-uael-server-defer-v1.php';

// Native listing and tour-viewpoint owners, preserving legacy MU compatibility.
if (!class_exists('MAD4B_Need_Help_Visibility_V1', false)) require_once __DIR__.'/modules/presentation/mu-batch/mad4b-need-help-native-visibility.php';
if (!class_exists('MAD4B_Universal_Reviews_Visibility_V2', false)) require_once __DIR__.'/modules/presentation/mu-batch/mad4b-single-reviews-native-visibility.php';

// Native listing and tour-viewpoint owners, preserving legacy MU compatibility.
if (!class_exists('MAD4B_Taxonomy_FAQ_Source', false)) require_once __DIR__.'/modules/presentation/mu-batch/mad4b-taxonomy-faq-source.php';
// Native runtime owns the FAQ shortcode, REST route and cache opt-out only
// when the existing MU owner is absent. Never register a second renderer.
if (!class_exists('MAD4B_Taxonomy_FAQ_Runtime', false)) require_once __DIR__.'/modules/presentation/mu-batch/mad4b-taxonomy-faq-runtime.php';

// Native listing and tour-viewpoint owners, preserving legacy MU compatibility.
if (!class_exists('MAD4B_Elementor_Copy_Coverage', false)) require_once __DIR__.'/modules/presentation/mu-batch/mad4b-elementor-copy-coverage.php';

// Taxonomy FAQ settings registration; native source loaded earlier in this plugin.
if (!MAD4B_Platform_Legacy_Owner_V1::loaded('mad4b-taxonomy-faq-settings.php')) require_once __DIR__.'/modules/presentation/mu-batch/mad4b-taxonomy-faq-settings.php';

// Hash-qualified native presentation migration batch.
if (!MAD4B_Platform_Legacy_Owner_V1::loaded('mad4b-dfsb-qa-panel-visibility-v1.php')) require_once __DIR__.'/modules/presentation/mu-batch/mad4b-dfsb-qa-panel-visibility-v1.php';
if (!MAD4B_Platform_Legacy_Owner_V1::loaded('mad4b-request-pay-token-visibility-v1.php')) require_once __DIR__.'/modules/presentation/mu-batch/mad4b-request-pay-token-visibility-v1.php';

// Hash-qualified native presentation migration batch.
if (!MAD4B_Platform_Legacy_Owner_V1::loaded('mad4b-navigation-cache-consistency.php')) require_once __DIR__.'/modules/presentation/mu-batch/mad4b-navigation-cache-consistency.php';

// Hash-qualified native presentation migration batch.
if (!MAD4B_Platform_Legacy_Owner_V1::loaded('mad4b-localized-destination-route.php')) require_once __DIR__.'/modules/presentation/mu-batch/mad4b-localized-destination-route.php';
if (!MAD4B_Platform_Legacy_Owner_V1::loaded('mad4b-media-gallery-identity-v1.php')) require_once __DIR__.'/modules/presentation/mu-batch/mad4b-media-gallery-identity-v1.php';

// Hash-qualified native presentation migration batch.
if (!MAD4B_Platform_Legacy_Owner_V1::loaded('mad4b-frontend-contract-monitor.php')) require_once __DIR__.'/modules/presentation/mu-batch/mad4b-frontend-contract-monitor.php';
if (!MAD4B_Platform_Legacy_Owner_V1::loaded('mad4b-visitor-state-batch.php')) require_once __DIR__.'/modules/presentation/mu-batch/mad4b-visitor-state-batch.php';

// Hash-qualified native presentation migration batch.
if (!MAD4B_Platform_Legacy_Owner_V1::loaded('mad4b-home-top-cities-tour-rank-v1.php')) require_once __DIR__.'/modules/presentation/mu-batch/mad4b-home-top-cities-tour-rank-v1.php';
if (!MAD4B_Platform_Legacy_Owner_V1::loaded('mad4b-gallery-stage-policy-v1.php')) require_once __DIR__.'/modules/presentation/mu-batch/mad4b-gallery-stage-policy-v1.php';

// Hash-qualified native presentation migration batch.
if (!MAD4B_Platform_Legacy_Owner_V1::loaded('mad4b-rate-facet-visibility-v1.php')) require_once __DIR__.'/modules/presentation/mu-batch/mad4b-rate-facet-visibility-v1.php';
if (!MAD4B_Platform_Legacy_Owner_V1::loaded('mad4b-itinerary-transport-shared-query-v1.php')) require_once __DIR__.'/modules/presentation/mu-batch/mad4b-itinerary-transport-shared-query-v1.php';

// Hash-qualified native presentation migration batch.
if (!MAD4B_Platform_Legacy_Owner_V1::loaded('mad4b-itinerary-transport-day-live-v1.php')) require_once __DIR__.'/modules/presentation/mu-batch/mad4b-itinerary-transport-day-live-v1.php';
if (!MAD4B_Platform_Legacy_Owner_V1::loaded('mad4b-guide-daily-base-cost-v1.php')) require_once __DIR__.'/modules/presentation/mu-batch/mad4b-guide-daily-base-cost-v1.php';



// Hash-qualified native presentation migration batch.
if (!MAD4B_Platform_Legacy_Owner_V1::loaded('395-mad4b-static-delivery.php')) require_once __DIR__.'/modules/presentation/mu-batch/395-mad4b-static-delivery.php';
if (!MAD4B_Platform_Legacy_Owner_V1::loaded('425-mad4b-contact-page-dynamic.php')) require_once __DIR__.'/modules/presentation/mu-batch/425-mad4b-contact-page-dynamic.php';

// Hash-qualified native presentation migration batch.
if (!MAD4B_Platform_Legacy_Owner_V1::loaded('mad4b-cp4-cost-readiness-alerts-v1.php')) require_once __DIR__.'/modules/presentation/mu-batch/mad4b-cp4-cost-readiness-alerts-v1.php';
if (!MAD4B_Platform_Legacy_Owner_V1::loaded('mad4b-policy-registry-admin-bridge-v1.php')) require_once __DIR__.'/modules/presentation/mu-batch/mad4b-policy-registry-admin-bridge-v1.php';
if (!MAD4B_Platform_Legacy_Owner_V1::loaded('mad4b-wpml-translation-batch.php')) require_once __DIR__.'/modules/presentation/mu-batch/mad4b-wpml-translation-batch.php';

// Hash-qualified native presentation migration batch.
if (!MAD4B_Platform_Legacy_Owner_V1::loaded('mad4b-media-composite-integrity.php')) require_once __DIR__.'/modules/presentation/mu-batch/mad4b-media-composite-integrity.php';
if (!MAD4B_Platform_Legacy_Owner_V1::loaded('mad4b-media-rights-content-job-bridge.php')) require_once __DIR__.'/modules/presentation/mu-batch/mad4b-media-rights-content-job-bridge.php';

// Hash-qualified native presentation migration batch.
if (!MAD4B_Platform_Legacy_Owner_V1::loaded('mad4b-tour-gallery-presentation.php')) require_once __DIR__.'/modules/presentation/mu-batch/mad4b-tour-gallery-presentation.php';
if (!MAD4B_Platform_Legacy_Owner_V1::loaded('mad4b-tour-private-optional-preview-cache.php')) require_once __DIR__.'/modules/presentation/mu-batch/mad4b-tour-private-optional-preview-cache.php';

// Hash-qualified native presentation migration batch.
if (!MAD4B_Platform_Legacy_Owner_V1::loaded('mad4b-elementor-wpml-schema-guard.php')) require_once __DIR__.'/modules/presentation/mu-batch/mad4b-elementor-wpml-schema-guard.php';

// Hash-qualified native presentation migration batch.
if (!MAD4B_Platform_Legacy_Owner_V1::loaded('mad4b-tour-rates-native-lazy.php')) require_once __DIR__.'/modules/presentation/mu-batch/mad4b-tour-rates-native-lazy.php';

// Self-contained UI parity modules (guarded against legacy MU owners).
if (!MAD4B_Platform_Legacy_Owner_V1::loaded('mad4b-optional-excursion-schedule-v1.php') && !class_exists('MAD4B_Optional_Excursion_Schedule_V1', false)) require_once __DIR__.'/modules/presentation/mu-batch/mad4b-optional-excursion-schedule-v1.php';
if (!MAD4B_Platform_Legacy_Owner_V1::loaded('422-mad4b-destination-card-integrity.php') && !function_exists('mad4b_card_integrity_locale')) require_once __DIR__.'/modules/presentation/mu-batch/422-mad4b-destination-card-integrity.php';
if (!MAD4B_Platform_Legacy_Owner_V1::loaded('mad4b-tour-ui-source-parity-20261106.php')) require_once __DIR__.'/modules/presentation/mu-batch/mad4b-tour-ui-source-parity-20261106.php';
if (!MAD4B_Platform_Legacy_Owner_V1::loaded('mad4b-responsive-presentation.php')) require_once __DIR__.'/modules/services/mad4b-responsive-presentation.php';
if (!MAD4B_Platform_Legacy_Owner_V1::loaded('199-mad4b-client-header-and-tour-toc.php')) require_once __DIR__.'/modules/compat/199-mad4b-client-header-and-tour-toc.php';
if (!MAD4B_Platform_Legacy_Owner_V1::loaded('header-control-appearance.php')) require_once __DIR__.'/modules/compat/header-control-appearance.php';
if (!MAD4B_Platform_Legacy_Owner_V1::loaded('mad4b-tour-form6-submission-mode-v1.php') && !class_exists('MAD4B_Tour_Form6_Submission_Mode_V1', false)) require_once __DIR__.'/modules/presentation/mu-batch/mad4b-tour-form6-submission-mode-v1.php';

// Native tour presentation controls inherit the tenant's Elementor kit.
require_once __DIR__.'/modules/presentation/tour-brand-controls.php';

// Preserve the configured portable Gallery and Itinerary presentation owners.
require_once __DIR__.'/modules/presentation/tour-sections/loader.php';

// Native Elementor template integrity & cross-language drift audit/reconcile.
require_once __DIR__.'/modules/operations/class-mad4b-elementor-template-integrity-v1.php';
MAD4B_Elementor_Template_Integrity_V1::boot();

// Native personalized Recommended Tours glue for JetEngine Data Stores, search intent & service-activation.
require_once __DIR__.'/modules/presentation/recommended-tours-personalization.php';

// Native owner for dynamic homepage section visibility (replaces 393-wayfa-dynamic-visibility.php).
if (!MAD4B_Platform_Legacy_Owner_V1::loaded('393-wayfa-dynamic-visibility.php')) require_once __DIR__.'/modules/presentation/dynamic-home-visibility.php';

if (file_exists(__DIR__ . '/modules/presentation/mad4b-adaptive-media-optimizer-v1.php')) {
    require_once __DIR__ . '/modules/presentation/mad4b-adaptive-media-optimizer-v1.php';
}
if (file_exists(__DIR__ . '/modules/presentation/mad4b-device-aware-render-guard-v1.php')) {
    require_once __DIR__ . '/modules/presentation/mad4b-device-aware-render-guard-v1.php';
}

// Native infrastructure-aware cache coherence (LiteSpeed / FastCGI+Redis).
require_once __DIR__ . '/modules/cache/000-mad4b-elementor-device-mode-cache.php';
if (!class_exists('MAD4B_Cache_Control_V1', false) && is_readable(__DIR__ . '/modules/cache/mad4b-cache-control-v1.php')) require_once __DIR__ . '/modules/cache/mad4b-cache-control-v1.php';
require_once __DIR__ . '/modules/cache/mad4b-adaptive-cache-parity-v1.php';
if (!defined('MAD4B_CACHE_WARM_PROOF_VERSION')) require_once __DIR__ . '/modules/cache/000-mad4b-cache-warm-proof.php';

// Wave 5: Native migrated cache & cookie contracts (guarded against legacy MU owners and duplicate classes).
if (is_readable(__DIR__ . '/modules/infra/migrated-mu/000-mad4b-redis-flush-provenance.php') && !MAD4B_Platform_Legacy_Owner_V1::loaded('000-mad4b-redis-flush-provenance.php') && !defined('MAD4B_REDIS_FLUSH_SITE')) require_once __DIR__ . '/modules/infra/migrated-mu/000-mad4b-redis-flush-provenance.php';
if (is_readable(__DIR__ . '/modules/presentation/migrated-mu/429-mad4b-signed-home-destination-card-cache-v1.php') && !MAD4B_Platform_Legacy_Owner_V1::loaded('429-mad4b-signed-home-destination-card-cache-v1.php') && !class_exists('MAD4B_Signed_Home_Card_Cache_V1', false)) require_once __DIR__ . '/modules/presentation/migrated-mu/429-mad4b-signed-home-destination-card-cache-v1.php';
if (is_readable(__DIR__ . '/modules/infra/migrated-mu/431-mad4b-wayfa-private-signed-home-fastcgi.php') && !MAD4B_Platform_Legacy_Owner_V1::loaded('431-mad4b-wayfa-private-signed-home-fastcgi.php') && !class_exists('MAD4B_Wayfa_Signed_Home_FastCGI_V1', false)) require_once __DIR__ . '/modules/infra/migrated-mu/431-mad4b-wayfa-private-signed-home-fastcgi.php';
if (is_readable(__DIR__ . '/modules/presentation/migrated-mu/434-mad4b-jet-query-market-cache-v1.php') && !MAD4B_Platform_Legacy_Owner_V1::loaded('434-mad4b-jet-query-market-cache-v1.php') && !class_exists('MAD4B_Wayfa_Jet_Query_Market_Cache_V1', false)) require_once __DIR__ . '/modules/presentation/migrated-mu/434-mad4b-jet-query-market-cache-v1.php';
if (is_readable(__DIR__ . '/modules/presentation/migrated-mu/435-mad4b-wayfa-public-jet-term-response-cache.php') && !MAD4B_Platform_Legacy_Owner_V1::loaded('435-mad4b-wayfa-public-jet-term-response-cache.php') && !class_exists('MAD4B_Wayfa_Verified_Term_Response_Cache_V1', false)) require_once __DIR__ . '/modules/presentation/migrated-mu/435-mad4b-wayfa-public-jet-term-response-cache.php';
if (is_readable(__DIR__ . '/modules/presentation/migrated-mu/449-mad4b-native-nav-fragment-cache.php') && !MAD4B_Platform_Legacy_Owner_V1::loaded('449-mad4b-native-nav-fragment-cache.php') && !class_exists('MAD4B_Self_Classifying_Fragment_Cache_V3', false)) require_once __DIR__ . '/modules/presentation/migrated-mu/449-mad4b-native-nav-fragment-cache.php';
if (is_readable(__DIR__ . '/modules/presentation/migrated-mu/mad4b-general-public-page-origin-cache.php') && !MAD4B_Platform_Legacy_Owner_V1::loaded('mad4b-general-public-page-origin-cache.php') && !class_exists('MAD4B_General_Public_Page_Origin_Cache', false)) require_once __DIR__ . '/modules/presentation/migrated-mu/mad4b-general-public-page-origin-cache.php';
if (is_readable(__DIR__ . '/modules/infra/migrated-mu/mad4b-safe-public-html-purge-v1.php') && !MAD4B_Platform_Legacy_Owner_V1::loaded('mad4b-safe-public-html-purge-v1.php') && !class_exists('MAD4B_Safe_Public_HTML_Purge_V1', false)) require_once __DIR__ . '/modules/infra/migrated-mu/mad4b-safe-public-html-purge-v1.php';
if (is_readable(__DIR__ . '/modules/infra/migrated-mu/mad4b-wayfa-public-cookie-vary.php') && !MAD4B_Platform_Legacy_Owner_V1::loaded('mad4b-wayfa-public-cookie-vary.php') && !class_exists('MAD4B_Wayfa_Public_Cookie_Vary', false)) require_once __DIR__ . '/modules/infra/migrated-mu/mad4b-wayfa-public-cookie-vary.php';
if (is_readable(__DIR__ . '/modules/presentation/migrated-mu/mad4b-wayfa-public-html-cache.php') && !MAD4B_Platform_Legacy_Owner_V1::loaded('mad4b-wayfa-public-html-cache.php')) require_once __DIR__ . '/modules/presentation/migrated-mu/mad4b-wayfa-public-html-cache.php';
if (is_readable(__DIR__ . '/modules/presentation/migrated-mu/mad4b-extra-feature-carousel-contract-v1.php') && !class_exists('MAD4B_Extra_Feature_Carousel_Contract_V1', false)) require_once __DIR__ . '/modules/presentation/migrated-mu/mad4b-extra-feature-carousel-contract-v1.php';
if (is_readable(__DIR__ . '/modules/infra/migrated-mu/mad4b-extra-quick-preview-v1.php') && !class_exists('MAD4B_Extra_Quick_Preview_V1', false)) require_once __DIR__ . '/modules/infra/migrated-mu/mad4b-extra-quick-preview-v1.php';
if (is_readable(__DIR__ . '/modules/presentation/migrated-mu/wayfa-home-attraction-card-cache.php') && !MAD4B_Platform_Legacy_Owner_V1::loaded('wayfa-home-attraction-card-cache.php')) require_once __DIR__ . '/modules/presentation/migrated-mu/wayfa-home-attraction-card-cache.php';

/* MAD4B_NATIVE_MIGRATED_MU_LOADER */
if (is_readable(__DIR__ . '/includes/class-mad4b-native-migrated-mu-loader.php')) { require_once __DIR__ . '/includes/class-mad4b-native-migrated-mu-loader.php'; }
