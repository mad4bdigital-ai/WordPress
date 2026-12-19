<?php
/**
 * Plugin Name: MAD4B Dynamic Empty Section Visibility
 * Description: Hide selected destination-related sections only after JetEngine reports a settled zero-result grid; restore when results return.
 * Version: 1.0.0
 */
defined('ABSPATH') || exit;
add_action('wp_enqueue_scripts', static function (): void {
    if (is_admin() || (!is_tax('destinations') && !is_singular('tours-and-activities'))) return;
    $mu_root = defined('WPMU_PLUGIN_DIR') ? WPMU_PLUGIN_DIR . '/assets/' : '';
    $mu_base = content_url('mu-plugins/assets/');
    $bundled_root = dirname(__DIR__, 3) . '/assets/bundled-mu/assets/';
    $bundled_base = plugins_url('assets/bundled-mu/assets/', dirname(__DIR__, 3) . '/mad4b-platform.php');
    foreach (['css' => 'style', 'js' => 'script'] as $ext => $kind) {
        $name = 'mad4b-dynamic-empty-sections.' . $ext;
        if ($mu_root !== '' && is_readable($mu_root . $name)) {
            $file = $mu_root . $name;
            $url = $mu_base . $name;
        } elseif (is_readable($bundled_root . $name)) {
            $file = $bundled_root . $name;
            $url = $bundled_base . $name;
        } else {
            continue;
        }
        if ($kind === 'style') wp_enqueue_style('mad4b-dynamic-empty-sections', $url, [], (string)filemtime($file));
        else wp_enqueue_script('mad4b-dynamic-empty-sections', $url, [], (string)filemtime($file), true);
    }
}, 100);
