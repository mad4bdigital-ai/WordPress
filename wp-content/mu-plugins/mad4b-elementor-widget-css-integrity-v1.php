<?php
/**
 * Compatibility entrypoint for the Platform-owned native Elementor CSS lifecycle.
 * Install the Platform module before replacing an existing standalone MU owner.
 */
defined('ABSPATH') || exit;
if(class_exists('MAD4B_Elementor_Widget_CSS_Integrity_V1',false))return;
$mad4b_native_css_module=WP_PLUGIN_DIR.'/mad4b-platform/modules/presentation/native-elementor-css-lifecycle.php';
if(is_readable($mad4b_native_css_module))require_once $mad4b_native_css_module;
unset($mad4b_native_css_module);
