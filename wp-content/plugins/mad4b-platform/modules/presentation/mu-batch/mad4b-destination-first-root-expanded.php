<?php
/**
 * Plugin Name: MAD4B Destination Filter First Root
 * Description: Preserve native JetSmartFilters hierarchy; keep first root expanded in tour archives.
 */
if (!defined('ABSPATH')) { exit; }
add_action('wp_enqueue_scripts', static function (): void {
    if (is_admin() || !is_post_type_archive('tours-and-activities')) return;
    $l=__DIR__.'/assets/mad4b-destination-first-root-expanded.js';$path=is_file($l)?$l:(WPMU_PLUGIN_DIR.'/assets/mad4b-destination-first-root-expanded.js');$u=is_file($l)?plugins_url('assets/mad4b-destination-first-root-expanded.js',__FILE__):content_url('mu-plugins/assets/mad4b-destination-first-root-expanded.js');if (!is_file($path)) return;wp_enqueue_script('mad4b-destination-first-root-expanded',$u,
       array(), (string)filemtime($path), true
    );
}, 98);
