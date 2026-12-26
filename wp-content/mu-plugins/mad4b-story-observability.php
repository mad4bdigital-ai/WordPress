<?php
/** Legacy early-loader shim for the native Platform story observability owner. */
defined('ABSPATH') || exit;
$module = WP_PLUGIN_DIR . '/mad4b-platform/modules/operations/mad4b-story-observability.php';
if (is_readable($module)) require_once $module;
unset($module);
