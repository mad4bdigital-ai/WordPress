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
        $owner = WP_PLUGIN_DIR.'/mad4b-experience/src/presentation/modules/tour-gallery/class-mad4b-experience-tour-gallery-loader.php';
        if (!is_file($owner) || !is_readable($owner) || is_link($owner)) {self::$status['gallery']='file_missing';return;}
        require_once $owner;
        if (!MAD4B_Experience_Tour_Gallery_Loader_V1::files_ready()) {self::$status['gallery']='file_missing';return;}
        $mediaLoader=dirname(__DIR__).'/modules/services/media-integrity/class-mad4b-local-media-integrity-loader.php';
        if (is_readable($mediaLoader)) {
            require_once $mediaLoader;
            foreach (MAD4B_Local_Media_Integrity_Loader_V1::boot() as $symbol=>$status) self::$status[$symbol]=$status;
        }
        self::$status['gallery'] = MAD4B_Experience_Tour_Gallery_Loader_V1::boot();
    }
    public static function status(): array {
        return self::$status + ['layout_controller' => class_exists('MAD4B_Tour_Layout_Control_V1', false)
            ? 'available' : 'dependency_missing'];
    }
}
