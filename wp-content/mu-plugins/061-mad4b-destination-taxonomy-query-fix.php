<?php
/** Early-loader for canonical destination query fix in Control Plane. */
defined('ABSPATH') || exit;
$module = WP_PLUGIN_DIR . '/mad4b-site-control-plane/includes/mad4b-destination-taxonomy-query-fix.php';
if (is_readable($module)) require_once $module;
