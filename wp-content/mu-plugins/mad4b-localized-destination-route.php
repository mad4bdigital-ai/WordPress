<?php
/** Legacy MU entrypoint; the Platform presentation module owns the resolver. */
defined('ABSPATH') || exit;
$module = WP_PLUGIN_DIR . '/mad4b-platform/modules/presentation/mu-batch/mad4b-localized-destination-route.php';
if (is_readable($module)) require_once $module;
unset($module);
