<?php
defined('ABSPATH') || exit;

// Prefer the tracked plugin owners. The legacy MU tree is an optional fallback
// for older installations; it is not present in a clean repository fixture.
$mad4b_destination_operations = __DIR__ . '/../operations/';
$mad4b_destination_mu_root = (defined('WPMU_PLUGIN_DIR') ? WPMU_PLUGIN_DIR : WP_CONTENT_DIR . '/mu-plugins') . '/mad4b-destination-cards/';

foreach ([
    'registry-extra-trip-visibility.php' => 'registry_extra_trip_child_active',
    'registry-destination-activity.php' => 'registry_destination_activity_ids',
    'registry-destination-card-style.php' => 'registry_destination_card_style',
    'registry-destination-facets.php' => 'registry_destination_activity_visible_count',
    'company-destination-ajax-bridge.php' => 'company_ajax_destination_term',
] as $file => $symbol) {
    if (function_exists($symbol)) {
        continue;
    }

    $plugin_module = $mad4b_destination_operations . $file;
    if (is_file($plugin_module) && is_readable($plugin_module)) {
        require_once $plugin_module;
        continue;
    }

    $legacy_module = $mad4b_destination_mu_root . $file;
    if (is_file($legacy_module) && is_readable($legacy_module)) {
        require_once $legacy_module;
    }
}
