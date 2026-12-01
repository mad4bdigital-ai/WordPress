<?php
/** Presentation-only compatibility entrypoint for the canonical selection view. */
defined('ABSPATH') || exit;
require_once __DIR__.'/shared-selection-view-owner-v1.php';
add_action('wp_enqueue_scripts',static function():void {
 MAD4B_Shared_Selection_View_Owner_V1::enqueue('presentation');
},25);
