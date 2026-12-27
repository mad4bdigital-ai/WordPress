<?php
/* Plugin Name: MAD4B Adaptive Listing Media */
defined('ABSPATH') || exit;
$mad4b_adaptive_media_module = (defined('WPMU_PLUGIN_DIR') ? WPMU_PLUGIN_DIR : WP_CONTENT_DIR . '/mu-plugins') . '/mad4b-adaptive-media/module.php';
if (is_file($mad4b_adaptive_media_module)) { require_once $mad4b_adaptive_media_module; }
