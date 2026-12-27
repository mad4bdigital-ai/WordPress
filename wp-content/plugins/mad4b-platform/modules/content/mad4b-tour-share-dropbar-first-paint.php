<?php
/**
 * Plugin Name: MAD4B Tour Share Dropbar First Paint
 * Description: Keep the closed Jet Dropbar from reserving hero space before its JS initializes. Open panels retain native behavior.
 * Version: 1.0.0
 */
if (!defined('ABSPATH')) exit;
add_action('wp_head',static function () {
 if (!is_singular('tours-and-activities')) return;
 echo "\n<style id=\"mad4b-tour-share-first-paint\">\n";
 $sel = class_exists('MAD4B_Site_Runtime_Context') ? (MAD4B_Site_Runtime_Context::selector_map('mad4b_tour_share_dropbar', ['widget'=>''])['widget'] ?? '') : ''; if ($sel !== '') { echo 'body.single-tours-and-activities ' . esc_html($sel) . ' .jet-dropbar:not(.jet-dropbar-open) .jet-dropbar__content-wrapper{display:none!important;visibility:hidden!important}'; }
 echo "\n</style>\n";
},0);
