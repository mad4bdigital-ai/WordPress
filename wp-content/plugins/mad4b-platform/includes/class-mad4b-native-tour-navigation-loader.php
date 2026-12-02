<?php
/** Native tour-navigation ownership. Existing MU owners are retained. */
defined('ABSPATH') || exit;
final class MAD4B_Native_Tour_Navigation_Loader_V1 {
    private static array $results = [];
    private static function available(string $relative): bool {
        $file = dirname(__DIR__) . '/' . $relative;
        return is_file($file) && is_readable($file);
    }
    private static function widget(string $owner, string $module, array $dependencies): string {
        if (class_exists($owner, false)) return 'existing_owner';
        if (did_action('elementor/widgets/register') || did_action('wp_enqueue_scripts'))
            return 'registration_already_completed';
        if (!function_exists('mad4b_native_navigation_asset_v1') ||
            !function_exists('mad4b_is_main_tour_singular')) return 'dependency_missing';
        foreach (array_merge([$module], $dependencies) as $file)
            if (!self::available($file)) return 'file_missing';
        require_once dirname(__DIR__) . '/' . $module;
        return class_exists($owner, false) ? 'loaded' : 'symbol_missing_after_load';
    }
    public static function boot(): void {
        $context = ['mad4b_is_main_tour_singular','mad4b_native_asset_v1','mad4b_native_navigation_asset_v1'];
        $count = count(array_filter($context, 'function_exists'));
        if ($count === count($context)) self::$results['context'] = 'existing_owner';
        elseif ($count !== 0) self::$results['context'] = 'partial_existing_owner';
        elseif (!self::available('modules/presentation/tour-navigation/mad4b-safe-tour-context.php'))
            self::$results['context'] = 'file_missing';
        else {
            require_once dirname(__DIR__) . '/modules/presentation/tour-navigation/mad4b-safe-tour-context.php';
            self::$results['context'] = count(array_filter($context, 'function_exists')) === count($context)
                ? 'loaded' : 'symbol_missing_after_load';
        }
        if (!in_array(self::$results['context'], ['loaded','existing_owner'], true)) {
            self::$results['itinerary'] = 'dependency_missing';
            self::$results['contents'] = 'dependency_missing';
            return;
        }
        self::$results['itinerary'] = self::widget('MAD4B_Itinerary_Route_Navigator_V1',
            'modules/presentation/tour-navigation/mad4b-itinerary-route-navigator-v1.php', [
            'modules/presentation/tour-navigation/mad4b-itinerary-route-elementor-widget-v1.php',
            'legacy-mu-tree/assets/mad4b-itinerary-route-v1-2-20261112.css',
            'legacy-mu-tree/assets/mad4b-itinerary-route-v1-3-20261112.js',
        ]);
        self::$results['contents'] = self::widget('MAD4B_Tour_Contents_Widget_Loader',
            'modules/presentation/tour-navigation/mad4b-tour-contents-widget.php', [
            'legacy-mu-tree/assets/class-mad4b-tour-contents-widget.php',
            'legacy-mu-tree/assets/mad4b-tour-toc-native-20261118-mobile-layout.css',
            'legacy-mu-tree/assets/mad4b-tour-toc-native-20261118-mobile-layout.js',
        ]);
    }
    public static function status(): array { return self::$results; }
}
