<?php
/** Plugin-owned presentation modules; never selects a service or commercial runtime mode. */
defined('ABSPATH') || exit;
final class MAD4B_Native_Presentation_Loader_V1 {
    private static array $results = [];
    private static function group(array $modules, array $functions = [], array $classes = []): string {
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
        if (did_action('elementor/dynamic_tags/register')) return 'registration_already_completed';
        foreach ($pending as [$path, $symbols, $exists]) {
            require_once $path;
            foreach ($symbols as $symbol) if (!$exists($symbol)) return 'symbol_missing_after_load';
        }
        return 'loaded';
    }
    public static function boot(): void {
        // These original modules are independent of the financial runtime.
        self::$results['company_text'] = self::group([
            ['modules/operations/company-presentation-dynamic-tags.php',
             ['company_presentation_text_fields','company_presentation_text'], 'function'],
        ]);
        self::$results['brand_options'] = self::group([
            ['modules/compat/354-mad4b-jetengine-brand-dynamic-tags.php',
             ['MAD4B_JetEngine_Brand_Dynamic_Tag_Bridge'], 'class'],
        ], ['jet_engine']);
        // A selected presentation runtime needs the original service policy,
        // not a second policy or a copy of another company's local options.
        $presentation=defined('MAD4B_PRESENTATION_RUNTIME_ENABLED') && MAD4B_PRESENTATION_RUNTIME_ENABLED===true;
        $commerce=defined('MAD4B_COMMERCE_RUNTIME_ENABLED') && MAD4B_COMMERCE_RUNTIME_ENABLED===true;
        self::$results['service_policy']='not_applicable';
        self::$results['policy_context']='not_applicable';
        if($presentation && !$commerce) {
            self::$results['service_policy']=self::group([
                ['modules/services/097-service-channel-policy.php',
                 ['service_channel_owner','service_channel_mode','service_channel_allowed','service_visible_in_current_page'],'function'],
            ]);
            self::$results['policy_context']=self::group([
                ['modules/compat/098-presentation-policy-context.php',
                 ['Presentation_Policy_Context_v1'],'class'],
            ], ['service_channel_owner','service_channel_mode','service_channel_allowed']);
        }
        // Navigation retains the existing policy owner and runtime decisions.
        self::$results['navigation'] = self::group([
            ['modules/compat/product-navigation.php',
             ['product_navigation_registry','product_navigation_sections'], 'function'],
            ['modules/presentation/product-navigation-listings.php',
             ['product_navigation_source','product_navigation_eligible_post_ids','product_navigation_term_args','product_navigation_term_visible'], 'function'],
            ['modules/presentation/product-navigation-tags.php',
             ['product_navigation_tag_value','product_navigation_tag_markup'], 'function'],
        ], ['service_channel_allowed'], ['Presentation_Policy_Context_v1']);
    }
    public static function status(): array { return self::$results; }
}
