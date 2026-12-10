<?php
/** Native gallery presentation. Media integrity providers are optional capabilities. */
defined('ABSPATH') || exit;
final class MAD4B_Experience_Tour_Gallery_Loader_V1 {
    public static function files_ready(): bool {
        foreach (['mad4b-tour-gallery-popup-layout.php',
            'mad4b-tour-gallery-popup-layout/frame-focus-tag.php',
            'mad4b-tour-gallery-popup-layout/frames.js',
            'class-mad4b-nested-uael-gallery.php', 'mad4b-nested-uael-carousel.js'] as $file) {
            if (!is_file(__DIR__.'/'.$file) || !is_readable(__DIR__.'/'.$file) || is_link(__DIR__.'/'.$file)) return false;
        }
        return true;
    }
    public static function boot(): string {
        if (class_exists('MAD4B_JetEngine_Elementor_Frame_Focus_V2',false)) return 'existing_owner';
        if (did_action('elementor/dynamic_tags/register') || did_action('wp_enqueue_scripts')) return 'registration_already_completed';
        if (!self::files_ready()) return 'file_missing';
        require_once __DIR__.'/mad4b-tour-gallery-popup-layout.php';
        return class_exists('MAD4B_JetEngine_Elementor_Frame_Focus_V2',false) ? 'loaded' : 'symbol_missing_after_load';
    }
    public static function status(): array {
        return [
            'gallery'=>class_exists('MAD4B_JetEngine_Elementor_Frame_Focus_V2',false)?'available':'dependency_missing',
            'layout_controller'=>class_exists('MAD4B_Tour_Layout_Control_V1',false)?'available':'dependency_missing',
            'gallery_resolution'=>class_exists('MAD4B_Gallery_Resolution_Engine_V1',false)?'available':'dependency_missing',
            'visual_lineage'=>class_exists('MAD4B_Media_Visual_Lineage_V1',false)?'available':'dependency_missing',
        ];
    }
}
