<?php
/** Optional native gallery component; preserve the existing registered owner. */
defined('ABSPATH') || exit;
final class MAD4B_Native_Tour_Gallery_Loader_V1 {
    private static array $status = [];
    public static function boot(): void {
        if (!class_exists('MAD4B_JetEngine_Elementor_Frame_Focus_V2',false) && (did_action('elementor/dynamic_tags/register') || did_action('wp_enqueue_scripts'))) {
            self::$status['gallery'] = 'registration_already_completed';
            return;
        }
        $root = dirname(__DIR__) . '/modules/presentation/tour-gallery/';
        $owner = WP_PLUGIN_DIR.'/mad4b-experience/src/presentation/modules/tour-gallery/class-mad4b-experience-tour-gallery-loader.php';
        if (!is_readable($owner)) {self::$status['gallery']='file_missing';return;}
        require_once $owner;
        if (!MAD4B_Experience_Tour_Gallery_Loader_V1::files_ready()) {self::$status['gallery']='file_missing';return;}
        $files = [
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
        self::$status['gallery'] = MAD4B_Experience_Tour_Gallery_Loader_V1::boot();
    }
    public static function status(): array {
        return self::$status + ['layout_controller' => class_exists('MAD4B_Tour_Layout_Control_V1', false)
            ? 'available' : 'dependency_missing'];
    }
}
