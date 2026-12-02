<?php
/** Historical path; MAD4B Experience owns gallery presentation. */
defined('ABSPATH') || exit;
$mad4b_gallery_owner = WP_PLUGIN_DIR . '/mad4b-experience/src/presentation/modules/tour-gallery/mad4b-tour-gallery-popup-layout/frame-focus-tag.php';
if (is_readable($mad4b_gallery_owner)) require_once $mad4b_gallery_owner;
else do_action('mad4b/tour_gallery/hold', ['missing_dependency'=>'mad4b-experience:mad4b-tour-gallery-popup-layout/frame-focus-tag.php','site_data_mutated'=>false]);
unset($mad4b_gallery_owner);
