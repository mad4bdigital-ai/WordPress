<?php
/** Legacy path; shared local media integrity service owns implementation. */
defined('ABSPATH') || exit;
if (class_exists('MAD4B_Media_Visual_Lineage_V1',false)) return;
$mad4b_media_owner=WP_PLUGIN_DIR.'/mad4b-platform/modules/services/media-integrity/mad4b-media-visual-lineage-v1.php';
if (is_readable($mad4b_media_owner)) require_once $mad4b_media_owner;
else do_action('mad4b/media_integrity/hold',['missing_dependency'=>'MAD4B_Media_Visual_Lineage_V1','site_data_mutated'=>false]);
unset($mad4b_media_owner);
