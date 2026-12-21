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

// Local Elementor semantic header slot control replacing hardcoded element IDs
// in header-context-controls.css and mobile-native-navigation.css.
add_action('elementor/element/after_section_end', static function ($element): void {
    static $seen_header;
    if (!is_object($element) || !method_exists($element, 'start_controls_section')) return;
    $seen_header ??= new \WeakMap();
    if (isset($seen_header[$element])) return;
    if (method_exists($element, 'get_controls') && array_key_exists('mad4b_header_slot', (array) $element->get_controls())) return;
    $seen_header[$element] = true;
    $element->start_controls_section('mad4b_header_slot_section', [
        'label' => __('Header semantic slot', 'mad4b-presentation-experience'),
        'tab' => \Elementor\Controls_Manager::TAB_ADVANCED,
    ]);
    $element->add_control('mad4b_header_slot', [
        'label' => __('Header slot role', 'mad4b-presentation-experience'),
        'type' => \Elementor\Controls_Manager::SELECT,
        'default' => '',
        'options' => [
            '' => __('None', 'mad4b-presentation-experience'),
            'topbar' => __('Top bar container', 'mad4b-presentation-experience'),
            'topbar_inner' => __('Top bar inner wrapper', 'mad4b-presentation-experience'),
            'controls_group' => __('Utility controls group', 'mad4b-presentation-experience'),
            'social_icons' => __('Social icon list', 'mad4b-presentation-experience'),
            'currency_switcher' => __('Currency switcher', 'mad4b-presentation-experience'),
            'language_switcher' => __('Language switcher (WPML)', 'mad4b-presentation-experience'),
            'primary_nav' => __('Primary / mobile navigation', 'mad4b-presentation-experience'),
            'main_row' => __('Main header row', 'mad4b-presentation-experience'),
        ],
        'description' => __('Bind header layout and mobile navigation styles semantically without relying on Elementor element IDs.', 'mad4b-presentation-experience'),
    ]);
    $element->end_controls_section();
}, 27);

add_action('elementor/frontend/before_render', static function ($element): void {
    if (!method_exists($element, 'get_settings') || !method_exists($element, 'add_render_attribute')) return;
    if (method_exists($element, 'get_data')) {
        $raw = $element->get_data();
        if (is_array($raw) && isset($raw['settings']) && is_array($raw['settings'])
            && !array_key_exists('mad4b_header_slot', $raw['settings'])) return;
    }
    $allowed = ['topbar', 'topbar_inner', 'controls_group', 'social_icons', 'currency_switcher', 'language_switcher', 'primary_nav', 'main_row'];
    $slot = (string) $element->get_settings('mad4b_header_slot');
    if (in_array($slot, $allowed, true)) {
        $element->add_render_attribute('_wrapper', 'data-mad4b-header-slot', $slot);
    }
}, 105);
