<?php
/** Optional native gallery component; preserve the existing registered owner. */
defined('ABSPATH') || exit;
final class MAD4B_Native_Tour_Gallery_Loader_V1 {
    private static array $status = [];
    public static function boot(): void {
        if (class_exists('MAD4B_JetEngine_Elementor_Frame_Focus_V2', false)) {
            self::$status['gallery'] = 'existing_owner';
            return;
        }
        if (did_action('elementor/dynamic_tags/register') || did_action('wp_enqueue_scripts')) {
            self::$status['gallery'] = 'registration_already_completed';
            return;
        }
        $root = dirname(__DIR__) . '/modules/presentation/tour-gallery/';
        $files = [
            'mad4b-tour-gallery-popup-layout.php',
            'mad4b-tour-gallery-popup-layout/frame-focus-tag.php',
            'mad4b-tour-gallery-popup-layout/frames.js',
            'mad4b-gallery-resolution-engine.php',
            'mad4b-media-visual-lineage-v1.php',
        ];
        foreach ($files as $file) {
            if (!is_file($root . $file) || !is_readable($root . $file)) {
                self::$status['gallery'] = 'file_missing';
                return;
            }
        }
        foreach ([
            'MAD4B_Gallery_Resolution_Engine_V1' => 'mad4b-gallery-resolution-engine.php',
            'MAD4B_Media_Visual_Lineage_V1' => 'mad4b-media-visual-lineage-v1.php',
        ] as $owner => $file) {
            $existing = class_exists($owner, false);
            if (!$existing) require_once $root . $file;
            self::$status[$owner] = class_exists($owner, false)
                ? ($existing ? 'existing_owner' : 'loaded') : 'symbol_missing_after_load';
            if (self::$status[$owner] === 'symbol_missing_after_load') {
                self::$status['gallery'] = 'dependency_missing';
                return;
            }
        }
        require_once $root . 'mad4b-tour-gallery-popup-layout.php';
        self::$status['gallery'] = class_exists('MAD4B_JetEngine_Elementor_Frame_Focus_V2', false)
            ? 'loaded' : 'symbol_missing_after_load';
    }
    public static function status(): array {
        return self::$status + ['layout_controller' => class_exists('MAD4B_Tour_Layout_Control_V1', false)
            ? 'available' : 'dependency_missing'];
    }
}
