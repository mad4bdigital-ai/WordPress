<?php
/** Historical path; MAD4B Experience owns gallery presentation. */
defined('ABSPATH') || exit;
$mad4b_gallery_owner = WP_PLUGIN_DIR . '/mad4b-experience/src/presentation/modules/tour-gallery/class-mad4b-experience-tour-gallery-loader.php';
$mad4b_gallery_status = 'file_missing';
if (is_file($mad4b_gallery_owner) && is_readable($mad4b_gallery_owner) && !is_link($mad4b_gallery_owner)) {
    require_once $mad4b_gallery_owner;
    $mad4b_gallery_status = MAD4B_Experience_Tour_Gallery_Loader_V1::boot();
}
if (!in_array($mad4b_gallery_status, ['loaded','existing_owner'], true))
    do_action('mad4b/tour_gallery/hold', ['missing_dependency'=>'mad4b-experience:mad4b-tour-gallery-popup-layout.php','status'=>$mad4b_gallery_status,'site_data_mutated'=>false]);
unset($mad4b_gallery_owner,$mad4b_gallery_status);

if (function_exists('add_filter')) add_filter('script_loader_tag', static function (string $tag, string $handle): string {
    if ($handle !== 'mad4b-tour-gallery-frame-opener') return $tag;
    if (strpos($tag, 'data-no-optimize=') !== false) return $tag;
    return (string) preg_replace('/<script\b/i', '<script data-no-optimize="1" data-no-defer="1"', $tag, 1);
}, 50, 2);
