<?php
/**
 * Plugin Name: MAD4B Adaptive Media Payload Guard (Compatibility)
 * Description: Thin delegating loader; MAD4B Adaptive Asset Intelligence owns the canonical module.
 * Version: 1.0.0
 */
defined('ABSPATH') || exit;
$mad4b_shim_006_mad4b_media_payload_guard = (defined('WP_PLUGIN_DIR') ? WP_PLUGIN_DIR : dirname(__DIR__) . '/plugins')
    . '/mad4b-adaptive-asset-intelligence/includes/mu-compat/006-mad4b-media-payload-guard.php';
if (is_readable($mad4b_shim_006_mad4b_media_payload_guard)) {
    require_once $mad4b_shim_006_mad4b_media_payload_guard;
}
unset($mad4b_shim_006_mad4b_media_payload_guard);
