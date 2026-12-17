<?php
/** Legacy MU entrypoint; the Platform presentation module is the single runtime owner. */
defined('ABSPATH') || exit;
$module = (defined('WP_PLUGIN_DIR') ? WP_PLUGIN_DIR : dirname(__DIR__).'/plugins') . '/mad4b-platform/modules/presentation/mu-batch/mad4b-extra-quick-preview-v1.php';
if (is_readable($module) && !class_exists('MAD4B_Extra_Quick_Preview_V1', false)) require_once $module;
unset($module);
