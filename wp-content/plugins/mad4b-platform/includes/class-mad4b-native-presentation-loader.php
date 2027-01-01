<?php
/** Plugin-owned presentation modules; never selects a service or commercial runtime mode. */
defined('ABSPATH') || exit;
final class MAD4B_Native_Presentation_Loader_V1 {
    private static array $results = [];
    private static function group(array $modules, array $functions = [], array $classes = [], bool $registrationSensitive = true): string {
        foreach ($functions as $symbol) if (!function_exists($symbol)) return 'dependency_missing';
        foreach ($classes as $symbol) if (!class_exists($symbol, false)) return 'dependency_missing';
        $pending = [];
        foreach ($modules as [$relative, $symbols, $kind]) {
            $exists = $kind === 'class' ? static fn($s) => class_exists($s, false) : 'function_exists';
            $count = count(array_filter($symbols, $exists));
            if ($count === count($symbols)) continue;
            if ($count !== 0) return 'partial_existing_owner';
            $path = dirname(__DIR__) . '/' . $relative;
            if (!is_file($path) || !is_readable($path)) return 'file_missing';
            $pending[] = [$path, $symbols, $exists];
        }
        if (!$pending) return 'existing_owner';
        if ($registrationSensitive && did_action('elementor/dynamic_tags/register')) return 'registration_already_completed';
        foreach ($pending as [$path, $symbols, $exists]) {
            require_once $path;
            foreach ($symbols as $symbol) if (!$exists($symbol)) return 'symbol_missing_after_load';
        }
        return 'loaded';
    }
    /** Each module declares every top-level function it owns, not just sentinels. */
    private static function navigation_modules(): array {
        return [
            ['modules/compat/product-navigation.php',
             ['product_navigation_registry','product_navigation_sections','product_navigation_build_native_node',
              'product_navigation_canonical_key','product_navigation_native_node'], 'function'],
            ['modules/presentation/product-navigation-listings.php',
             ['product_navigation_source','product_navigation_eligible_post_ids','product_navigation_term_args',
              'product_navigation_term_visible','product_navigation_custom_query_items'], 'function'],
            ['modules/presentation/product-navigation-tags.php',
             ['product_navigation_tag_value','product_navigation_tag_markup'], 'function'],
        ];
    }
    /** Read-only evidence for migration; never unregister a competing owner. */
    public static function navigation_ownership(): array {
        $rows = [];
        $root = realpath(dirname(__DIR__));
        foreach (self::navigation_modules() as [$relative, $symbols]) {
            $native = realpath($root . '/' . $relative);
            $present = $owned = 0;
            $sources = [];
            foreach ($symbols as $symbol) {
                $source = function_exists($symbol) ? (new ReflectionFunction($symbol))->getFileName() : false;
                if (function_exists($symbol)) ++$present;
                $isNative = $source && $native && realpath($source) === $native;
                if ($isNative) ++$owned;
                $sources[$symbol] = ['registered'=>function_exists($symbol), 'native_owner'=>(bool)$isNative,
                    'source'=>$source ? (str_starts_with($source, ABSPATH) ? substr($source, strlen(ABSPATH)) : basename($source)) : null];
            }
            $state = !$present ? 'absent' : ($present !== count($symbols) ? 'partial' :
                ($owned === $present ? 'native' : ($owned ? 'mixed' : 'external')));
            $rows[$relative] = ['state'=>$state, 'symbols'=>$sources];
        }
        return $rows;
    }
    /** Independent compatibility owners, without changing runtime mode or
     * invoking the ordered MU router. Leave any existing owner untouched. */
    private static function compatibility_module(string $relative,array $symbols,string $event,bool $filter=false): string {
        $present=count(array_filter($symbols,'function_exists'));
        if($present===count($symbols))return 'existing_owner';
        if($present!==0)return 'partial_existing_owner';
        if(did_action($event)||($filter&&function_exists('did_filter')&&did_filter($event)))return 'registration_already_completed';
        $path=dirname(__DIR__).'/'.$relative;
        if(!is_file($path)||!is_readable($path))return 'file_missing';
        require_once $path;
        return count(array_filter($symbols,'function_exists'))===count($symbols)?'loaded':'symbol_missing_after_load';
    }
    /** Asset owners must be loaded before the provider's plugins_loaded:30 boot.
     * Existing MU/native ownership is retained; no optimizer settings are changed. */
    public static function boot_local_asset_owners(): void {
        if(did_action('init')) {
            self::$results['local_asset_owners']='registration_already_completed';
            return;
        }
        self::$results['local_asset_owners']=self::group([
            ['modules/compat/335-mad4b-self-governing-css.php',['MAD4B_Autonomous_CSS_V1'],'class'],
            ['modules/integrations/336-mad4b-litespeed-local-provider.php',['MAD4B_LSC_Local_Provider_V1'],'class'],
            ['modules/compat/337-mad4b-device-js-combine-policy.php',['MAD4B_Device_JS_Combine_V1'],'class'],
        ],[],[],false);
    }
    /** Restore original Critical CSS hooks before init; retain any legacy owner.
     * Never enable optimization options or promote an unverified certificate. */
    public static function boot_stable_listing_css_owners(): void {
        if(did_action('init')){
            self::$results['stable_listing_css_owners']='registration_already_completed';
            return;
        }
        self::$results['stable_listing_css_owners']=self::group([
            ['modules/presentation/406-mad4b-shared-performance-parity.php',['MAD4B_Shared_First_Paint_Performance'],'class'],
            ['modules/presentation/414-mad4b-stable-listing-css-identity.php',['MAD4B_Stable_Listing_CSS_Identity'],'class'],
        ],[],[],false);
    }
    public static function boot_critical_css_owners(): void {
        if(did_action('init')){
            self::$results['critical_css_owners']='registration_already_completed';
            return;
        }
        self::$results['critical_css_owners']=self::group([
            ['modules/critical-css/415-mad4b-critical-css-orchestrator.php',['MAD4B_Verified_Critical_CSS_V1','MAD4B_Predictive_CSS_Plan_V2'],'class'],
            ['modules/critical-css/421-mad4b-public-critical-css-coverage.php',['MAD4B_Public_Critical_CSS_Coverage_V1'],'class'],
            ['modules/critical-css/422-mad4b-public-critical-css-runtime.php',['MAD4B_Public_Critical_CSS_Runtime_V1'],'class'],
            ['modules/critical-css/422-mad4b-public-critical-css-v2-consumer.php',['MAD4B_Public_Critical_CSS_Consumer_V2'],'class'],
        ],[],[],false);
    }
    public static function boot_compatibility_helpers(): void {
        self::$results['admin_jquery_dependencies']=self::compatibility_module(
            'modules/services/fix-jquery-ui-core-admin.php',
            ['tk_fix_jquery_ui_core_admin_enqueue'],'admin_enqueue_scripts');
        self::$results['term_tree_macros']=function_exists('jet_engine')?self::compatibility_module(
            'modules/presentation/jetengine-term-tree-macros.php',
            ['term_tree_get_queried_term','term_tree_get_ancestors','queried_term_parent_id_cb',
             'queried_term_ancestors_ids_cb','queried_term_ancestors_names_cb','queried_term_root_id_cb'],
            'jet-engine/listings/macros-list',true):'dependency_missing';
    }
    /** Preserve the original JetEngine service callbacks and their timing.
     * Never replace a loaded owner or register a service after its first use. */
    public static function boot_compatibility_services(): void {
        if(!function_exists('jet_engine')){
            self::$results['jetengine_missing_dependencies']='dependency_missing';
            self::$results['flight_scope_helper']='dependency_missing';
            return;
        }
        self::$results['jetengine_missing_dependencies']=self::compatibility_module(
            'modules/services/je-fix-missing-deps.php',
            ['je_register_missing_blocks_views_handle'],'init');
        if(did_action('save_post')){
            self::$results['flight_scope_helper']='registration_already_completed';
        }else{
            self::$results['flight_scope_helper']=self::compatibility_module(
                'modules/services/flight-scope-helper.php',
                ['tk_flight_scope_normalize_manual_value','tk_flight_scope_maybe_translate_term_id',
                 'tk_flight_scope_term_is_country','tk_flight_scope_find_country_from_term',
                 'tk_flight_scope_find_station_country','tk_get_flight_scope'],
                'jet-engine/elementor-views/dynamic-tags/register');
        }
    }
    /** Tags declare classes inside their registration callbacks. A class
     * check alone cannot discover a legacy callback waiting on the event. */
    private static function compatibility_tag(string $relative,string $class,string $event): string {
        $path=dirname(__DIR__).'/'.$relative;
        $included=array_filter(array_map('realpath',get_included_files()));
        $native=realpath($path);
        $legacy=defined('WPMU_PLUGIN_DIR')?realpath(WPMU_PLUGIN_DIR.'/'.basename($relative)):false;
        if(($native&&in_array($native,$included,true))||($legacy&&in_array($legacy,$included,true))||class_exists($class,false))return 'existing_owner';
        if(did_action($event))return 'registration_already_completed';
        if(!$native||!is_file($native)||!is_readable($native))return 'file_missing';
        require_once $native;
        return 'loaded';
    }
    public static function boot_compatibility_tags(): void {
        $ready=function_exists('jet_engine')&&(defined('ELEMENTOR_VERSION')||class_exists('Elementor\\Core\\DynamicTags\\Tag',false));
        foreach([
            'meta_id_label_tag'=>['je-meta-id-label-tag.php','JE_Meta_Id_Label_Tag','jet-engine/elementor-views/dynamic-tags/register'],
            'query_id_label_tag'=>['je-query-id-label-tag.php','JE_Query_Field_Id_Label_Tag','jet-engine/elementor-views/dynamic-tags/register'],
            'term_select_label_tag'=>['je-term-select-label-dtag.php','JE_Term_Select_Label_Tag','elementor/dynamic_tags/register'],
        ] as $key=>[$file,$class,$event]) {
            self::$results[$key]=$ready?self::compatibility_tag('modules/diagnostics/'.$file,$class,$event):'dependency_missing';
        }
        self::$results['wpml_object_id_sanitizer']=defined('ICL_SITEPRESS_VERSION')?self::compatibility_module(
            'modules/presentation/wpml-object-id-sanitize.php',
            ['tk_wpml_object_id_pick_first_id','tk_wpml_object_id_sanitize_log'],'wpml_object_id',true):'dependency_missing';
    }
    /** The probe is diagnostic opt-in, never an automatic logging switch. */
    public static function boot_compatibility_diagnostics(): void {
        $key='elementor_dtag_probe';
        if (!defined('TK_ELEMENTOR_DTAG_PROBE') || !TK_ELEMENTOR_DTAG_PROBE) {
            self::$results[$key]='module_disabled'; return;
        }
        if (function_exists('tk_elementor_dtag_probe_encode_for_log')) {
            self::$results[$key]='existing_owner'; return;
        }
        if (class_exists('MAD4B_MU_File_Resolver_V1',false)) {
            self::$results[$key]='legacy_router_present'; return;
        }
        if (!(defined('ELEMENTOR_VERSION') || class_exists('Elementor\\Plugin',false))) {
            self::$results[$key]='dependency_missing'; return;
        }
        foreach (['elementor/frontend/widget/before_render','elementor/dynamic_tags/parse','elementor_pro/dynamic_tags/parse'] as $event) {
            if (did_action($event) || (function_exists('did_filter') && did_filter($event))) {
                self::$results[$key]='registration_already_completed'; return;
            }
        }
        $path=dirname(__DIR__).'/modules/diagnostics/elementor-dtag-probe.php';
        $included=array_filter(array_map('realpath',get_included_files()));
        $native=realpath($path);
        $legacy=defined('WPMU_PLUGIN_DIR')?realpath(WPMU_PLUGIN_DIR.'/elementor-dtag-probe.php'):false;
        if (($native&&in_array($native,$included,true))||($legacy&&in_array($legacy,$included,true))) {
            self::$results[$key]='included_owner_unavailable'; return;
        }
        if (!$native || !is_readable($native)) {self::$results[$key]='file_missing';return;}
        require_once $native;
        self::$results[$key]=function_exists('tk_elementor_dtag_probe_encode_for_log')?'loaded':'symbol_missing_after_load';
    }
    /** Native admin registration; preserve existing capability and nonce checks. */
    public static function boot_compatibility_admin(): void {
        $key='meta_admin_toolkit';
        if (defined('TK_META_ADMIN_TOOLKIT_ENABLED') && !TK_META_ADMIN_TOOLKIT_ENABLED) {
            self::$results[$key]='module_disabled'; return;
        }
        if (!is_admin()) {self::$results[$key]='not_admin';return;}
        if (class_exists('TripKlik_MU_Meta_Admin_Toolkit_Safe',false)) {
            self::$results[$key]='existing_owner';return;
        }
        if (class_exists('MAD4B_MU_File_Resolver_V1',false)) {
            self::$results[$key]='legacy_router_present';return;
        }
        if (did_action('admin_menu') || did_action('admin_post_tk_mu_meta_admin_run')) {
            self::$results[$key]='registration_already_completed';return;
        }
        if (has_action('admin_post_tk_mu_meta_admin_run') !== false) {
            self::$results[$key]='existing_owner_hook_mismatch';return;
        }
        $path=dirname(__DIR__).'/modules/services/tripklik-mu-meta-admin-toolkit.php';
        $included=array_filter(array_map('realpath',get_included_files()));
        $native=realpath($path);
        $legacy=defined('WPMU_PLUGIN_DIR')?realpath(WPMU_PLUGIN_DIR.'/tripklik-mu-meta-admin-toolkit.php'):false;
        if (($native&&in_array($native,$included,true))||($legacy&&in_array($legacy,$included,true))) {
            self::$results[$key]='included_owner_unavailable';return;
        }
        if (!$native||!is_readable($native)) {self::$results[$key]='file_missing';return;}
        require_once $native;
        self::$results[$key]=class_exists('TripKlik_MU_Meta_Admin_Toolkit_Safe',false)
            && has_action('admin_post_tk_mu_meta_admin_run')!==false?'loaded':'registration_incomplete';
    }
    private static function social_rail(): string {
        // A legacy MU owner may already have registered this same class.
        if (class_exists('MAD4B_Shared_Social_Rail', false)) return 'existing_owner';
        if (did_action('init')) return 'registration_already_completed';
        $path = dirname(__DIR__) . '/modules/compat/345-mad4b-shared-social-rail.php';
        if (!is_file($path) || !is_readable($path)) return 'file_missing';
        require_once $path;
        return class_exists('MAD4B_Shared_Social_Rail', false) ? 'loaded' : 'symbol_missing_after_load';
    }
    public static function boot(): void {
        self::$results['social_rail'] = self::social_rail();
        // These original modules are independent of the financial runtime.
        self::$results['company_text'] = self::group([
            ['modules/operations/company-presentation-dynamic-tags.php',
             ['company_presentation_text_fields','company_presentation_text'], 'function'],
        ]);
        self::$results['brand_options'] = self::group([
            ['modules/compat/354-mad4b-jetengine-brand-dynamic-tags.php',
             ['MAD4B_JetEngine_Brand_Dynamic_Tag_Bridge'], 'class'],
        ], ['jet_engine']);
        // Policy registration follows symbols, not environment or commercial mode.
        {
            self::$results['service_policy']=self::group([
                ['modules/services/097-service-channel-policy.php',
                 ['service_channel_owner','service_channel_mode','service_channel_allowed','service_visible_in_current_page'],'function'],
            ], [], [], false);
            self::$results['policy_context']=self::group([
                ['modules/compat/098-presentation-policy-context.php',
                 ['Presentation_Policy_Context_v1'],'class'],
            ], ['service_channel_owner','service_channel_mode','service_channel_allowed'], [], false);
        }
        if (defined('MAD4B_COMMERCE_RUNTIME_ENABLED') && MAD4B_COMMERCE_RUNTIME_ENABLED
            && !(defined('MAD4B_PRESENTATION_RUNTIME_ENABLED') && MAD4B_PRESENTATION_RUNTIME_ENABLED)) {
            self::$results['service_visibility']=self::group([
                ['modules/presentation/098-service-visibility-elementor.php',
                 ['service_visibility_choices','service_visibility_active'],'function'],
            ], ['service_channel_allowed','service_visible_in_current_page']);
        }
        // Navigation retains the existing policy owner and runtime decisions.
        self::$results['navigation'] = self::group(self::navigation_modules(),
            ['service_channel_allowed'], ['Presentation_Policy_Context_v1']);
        // The native menu can read explicit local activation settings without
        // installing legacy archive/write hooks. Existing providers still veto.
        self::$results['native_destinations'] = self::group([
            ['modules/presentation/product-navigation-native-destinations.php',
             ['native_destination_service_enabled', 'native_destination_activation_visible',
              'native_destination_source_language', 'native_destination_language', 'native_destination_translation_id',
              'native_destination_title', 'native_destination_configured', 'native_destination_approved',
              'native_destination_detail', 'native_destination_clone_ids', 'native_destination_tag',
              'native_destination_tabs_panel', 'native_destination_project', 'native_destination_read_panel',
              'native_destination_source_id', 'native_destination_saved_panel', 'native_destination_country_id_from_panel',
              'native_destination_country_content', 'native_destination_saved_tabs', 'native_destination_is_menu',
              'native_destination_authorized_menu', 'native_destinations_term_has_featured_image', 'native_destinations_sale_term_index',
              'native_destinations_sale_term_enabled', 'native_destinations_eligible_children', 'native_destinations_deep_subtabs',
              'native_destination_listing_ids', 'native_destinations_general_archive_url'], 'function'],
        ], ['jet_engine','product_navigation_tag_markup','service_channel_allowed']);

    }
    /** Explicit native presentation lane; the historical router keeps its own order. */
    public static function boot_shared_providers(): void {
        if (class_exists('MAD4B_MU_File_Resolver_V1', false)) return;
        if (!(defined('MAD4B_PRESENTATION_RUNTIME_ENABLED') && MAD4B_PRESENTATION_RUNTIME_ENABLED === true)
            || (defined('MAD4B_COMMERCE_RUNTIME_ENABLED') && MAD4B_COMMERCE_RUNTIME_ENABLED)
            || !class_exists('MAD4B_Commerce_Modules_V1', false)) return;
        if (did_action('elementor/dynamic_tags/register') || did_action('init')) return;
        if (!class_exists('Presentation_Policy_Context_v1', false)
            || !function_exists('service_channel_allowed')) return;
        $file = dirname(__DIR__) . '/modules/compat/001-mad4b-shared-presentation-provider.php';
        if (is_readable($file)) require_once $file;
    }
    /** Experience resolves its brand context at plugins_loaded priority 110. */
    public static function boot_brand_tags(): void {
        if (function_exists('company_brand_presentation_context')) return;
        $presentation=defined('MAD4B_PRESENTATION_RUNTIME_ENABLED') && MAD4B_PRESENTATION_RUNTIME_ENABLED === true;
        $commerce=defined('MAD4B_COMMERCE_RUNTIME_ENABLED') && MAD4B_COMMERCE_RUNTIME_ENABLED === true;
        if ($presentation===$commerce
            || !function_exists('company_brand_context') || did_action('elementor/dynamic_tags/register')
            || did_action('init')) return;
        $file = dirname(__DIR__).'/modules/presentation/company-brand-dynamic-tags.php';
        if (is_readable($file)) require_once $file;
    }
    public static function boot_destination_hierarchy_tags(): void {
        if (function_exists('shared_destination_tag_current') || class_exists('MAD4B_MU_File_Resolver_V1',false)
            || class_exists('Shared_Destination_Ancestor_Dynamic_Tag',false)
            || class_exists('Shared_Destination_Hierarchy_Heading_Tag',false)) return;
        // Hierarchy tags depend on destination eligibility, not commercial runtime mode.
        if (!function_exists('native_destination_activation_visible') || did_action('elementor/dynamic_tags/register')
            || did_action('init')) return;
        $file=dirname(__DIR__).'/modules/presentation/destination-hierarchy-dynamic-tags.php';
        if (is_readable($file)) require_once $file;
    }
    public static function boot_destination_presentation_ui(): void {
        if (function_exists('shared_destination_presentation_context') || class_exists('MAD4B_MU_File_Resolver_V1',false)
            || did_action('init')) return;
        if (!defined('MAD4B_COMMERCE_RUNTIME_ENABLED') || !MAD4B_COMMERCE_RUNTIME_ENABLED
            || !class_exists('Shared_Product_Destination_Term_Presentation_v1',false)) return;
        $file=dirname(__DIR__).'/modules/operations/registry-destination-presentation-ui.php';
        if (is_readable($file)) require_once $file;
    }
    public static function boot_general_search(): void {
        if (function_exists('registry_search_public_types') || class_exists('MAD4B_MU_File_Resolver_V1',false)
            || did_action('init')) return;
        if (!defined('MAD4B_COMMERCE_RUNTIME_ENABLED') || !MAD4B_COMMERCE_RUNTIME_ENABLED
            || !class_exists('Shared_Product_Discovery_Search_Presentation_v1',false)) return;
        $file=dirname(__DIR__).'/modules/operations/registry-general-search.php';
        if (is_readable($file)) require_once $file;
    }
    public static function boot_taxonomy_archive_tag(): void {
        if (function_exists('shared_archive_presentation_current') || class_exists('Shared_Taxonomy_Archive_Dynamic_Tag',false)
            || class_exists('MAD4B_MU_File_Resolver_V1',false)) return;
        $presentation=defined('MAD4B_PRESENTATION_RUNTIME_ENABLED') && MAD4B_PRESENTATION_RUNTIME_ENABLED === true;
        $commerce=defined('MAD4B_COMMERCE_RUNTIME_ENABLED') && MAD4B_COMMERCE_RUNTIME_ENABLED === true;
        if ($presentation===$commerce
            || !class_exists('MAD4B_Commerce_Modules_V1',false)
            || !class_exists('MAD4B_Company_Runtime_Capability_Contract_V1',false)
            || !function_exists('service_channel_allowed') || did_action('elementor/dynamic_tags/register')
            || did_action('init')) return;
        $file=dirname(__DIR__).'/modules/presentation/taxonomy-archive-dynamic-tag.php';
        if (!is_readable($file)) return;
        if (!class_exists('Shared_Product_Taxonomy_Archive_Presentation_v1',false)) {
            $relative='adapters/presentation-taxonomy-archive-v1.php';
            $root=MAD4B_Company_Runtime_Capability_Contract_V1::shared_provider_root([$relative]);
            if ($root===null) return;
            require_once $root.$relative;
        }
        if (class_exists('Shared_Product_Taxonomy_Archive_Presentation_v1',false)) require_once $file;
    }
    public static function status(): array { return self::$results; }
}
