<?php
/**
 * Portable header market / passport controls. No mandatory site identity or MU assets.
 * WPML language selection remains owned by WPML on each tenant.
 */
defined('ABSPATH') || exit;
add_action('wp_enqueue_scripts', static function (): void {
    if (!class_exists('\\Elementor\\Plugin')) {
        return;
    }
    $flags = get_option(MAD4B_Presentation_Experience::OPTION, []);
    if (is_array($flags) && array_key_exists('header-context-assets', $flags) && !$flags['header-context-assets']) {
        return;
    }
    $assets = [
        'company-header-context-controls' => ['header-context-controls.css', 'css'],
        'company-native-mobile-navigation' => ['mobile-native-navigation.css', 'css'],
        'company-header-context-controls-js' => ['header-context-controls.js', 'js'],
        'company-header-market-country-search' => ['header-market-country-search.js', 'js'],
    ];
    foreach ($assets as $handle => [$filename, $kind]) {
        $actual = $handle === 'company-header-context-controls-js' ? 'company-header-context-controls' : $handle;
        $file = MAD4B_Presentation_Experience::asset_path($filename);
        if (!is_file($file)) {
            continue;
        }
        $mu_asset = defined('WPMU_PLUGIN_DIR') ? WPMU_PLUGIN_DIR . '/assets/' . $filename : '';
        if ($kind === 'css') {
            if ($mu_asset !== '' && is_file($mu_asset) && wp_style_is($actual, 'enqueued')) {
                continue;
            }
            if (wp_style_is($actual, 'registered') && !is_file($mu_asset)) {
                wp_deregister_style($actual);
            }
            wp_enqueue_style($actual, MAD4B_Presentation_Experience::asset_url($filename), [], (string) filemtime($file));
        } else {
            // A legacy MU may enqueue this handle without delivering its script.
            // Rebind to the portable Native asset; preserve the queued handle.
            if (wp_script_is($actual, 'registered')) {
                wp_deregister_script($actual);
            }
            $dependencies = $filename === 'header-market-country-search.js'
                ? ['company-header-context-controls']
                : (wp_script_is('mad4b-browser-journey-v1', 'registered') ? ['mad4b-browser-journey-v1'] : []);
            wp_enqueue_script($actual, MAD4B_Presentation_Experience::asset_url($filename), $dependencies, (string) filemtime($file), true);
            if ($filename === 'header-context-controls.js' && function_exists('rest_url') && function_exists('wp_add_inline_script')) {
                $routes = ['state'=>rest_url('visitor-preferences/v1/state'), 'apply'=>rest_url('visitor-preferences/v1/apply')];
                wp_add_inline_script($actual, 'window.MAD4BHeaderPreferenceRoutes = ' . wp_json_encode($routes, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';', 'before');
            }
        }
    }
}, 30);
