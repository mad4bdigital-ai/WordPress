<?php
/** Native tour-navigation ownership. Existing MU owners are retained. */
defined('ABSPATH') || exit;
if (!class_exists('MAD4B_Native_Tour_Navigation_Loader_V1',false)) {
final class MAD4B_Native_Tour_Navigation_Loader_V1 {
    private static array $results = [];
    private static function available(string $relative): bool {
        $file = __DIR__ . '/' . $relative;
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
        require_once __DIR__ . '/' . $module;
        return class_exists($owner, false) ? 'loaded' : 'symbol_missing_after_load';
    }
    public static function boot(): void {
        $context = ['mad4b_is_main_tour_singular','mad4b_native_asset_v1','mad4b_native_navigation_asset_v1'];
        $count = count(array_filter($context, 'function_exists'));
        if ($count === count($context)) {
            // Older complete compatibility owners may predate the post-returning
            // context accessor. Load only its missing guarded declaration.
            if (!function_exists('mad4b_main_tour_post_v1') && self::available('mad4b-safe-tour-context.php'))
                require_once __DIR__ . '/mad4b-safe-tour-context.php';
            self::$results['context'] = 'existing_owner';
        }
        elseif ($count !== 0) self::$results['context'] = 'partial_existing_owner';
        elseif (!self::available('mad4b-safe-tour-context.php'))
            self::$results['context'] = 'file_missing';
        else {
            require_once __DIR__ . '/mad4b-safe-tour-context.php';
            self::$results['context'] = count(array_filter($context, 'function_exists')) === count($context)
                ? 'loaded' : 'symbol_missing_after_load';
        }
        if (!in_array(self::$results['context'], ['loaded','existing_owner'], true)) {
            self::$results['itinerary'] = 'dependency_missing';
            self::$results['contents'] = 'dependency_missing';
            return;
        }
        self::$results['itinerary'] = self::widget('MAD4B_Itinerary_Route_Navigator_V1',
            'mad4b-itinerary-route-navigator-v1.php', [
            'mad4b-itinerary-route-elementor-widget-v1.php',
            'assets/mad4b-itinerary-route-v1-2-20261112.css',
            'assets/mad4b-itinerary-route-v1-3-20261112.js',
        ]);
        self::$results['contents'] = self::widget('MAD4B_Tour_Contents_Widget_Loader',
            'mad4b-tour-contents-widget.php', [
            'assets/class-mad4b-tour-contents-widget.php',
            'assets/mad4b-tour-toc-native-20261118-mobile-layout.css',
            'assets/mad4b-tour-toc-native-20261118-mobile-layout.js',
        ]);
    }
    public static function status(): array { return self::$results; }
}
}
