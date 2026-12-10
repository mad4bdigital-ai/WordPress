<?php
/** Legacy early-loader for the native Platform destination route owner. */
defined('ABSPATH') || exit;
$module = WP_PLUGIN_DIR . '/mad4b-platform/modules/presentation/mu-batch/mad4b-localized-destination-route.php';
if (is_readable($module)) require_once $module;
unset($module);
