<?php
/** Plugin Name: Company Settings Navigator */
defined('ABSPATH') || exit;
add_action('admin_enqueue_scripts', static function () {
    $groups = [
        'mad4b-dynamic-pricing-controls' => [
            'Price sources'=>['Direct price weight'=>'shared_price_source_direct_weight','Rate weight'=>'shared_price_source_rate_weight','Equal weights'=>'shared_price_source_tie_break'],
            'Product policies'=>['Tour mode'=>'shared_mode_policy_rows','Group tiers'=>'shared_group_tier_pricing_rows','Package levels'=>'shared_package_pricing_rows'],
            'Sale conditions'=>['Availability'=>'require_availability','Legacy lead time (hours)'=>'minimum_booking_lead_hours','Quote lifetime'=>'quote_ttl_minutes'],
            'Booking & Date Policies'=>[
                'Minimum Booking Lead (Days)'=>'mad4b_booking_date_min_lead_days',
                'Min Flex Gap'=>'mad4b_booking_date_min_flex_gap_days',
                'Max Flex Span'=>'mad4b_booking_date_max_flex_days',
                'Booking Horizon'=>'mad4b_booking_date_max_advance_days',
                'Tour/Activity lead override'=>'mad4b_booking_lead_mode_activity',
                'Cruise lead override'=>'mad4b_booking_lead_mode_cruise_tour',
            ],
        ],
        'service-activation' => [
            'Service availability'=>['Hotel channel'=>'properties_channel_mode','Transport channel'=>'transportations_channel_mode'],
            'Discovery'=>['Enable discovery'=>'discovery_enabled','Display surfaces'=>'discovery_surfaces','Results per type'=>'discovery_default_limit'],
            'Audience'=>['Destination matching'=>'discovery_location_policy','Market'=>'discovery_market_gate','Passport'=>'discovery_nationality_gate'],
        ],
        'destination-activation' => [
            'Destination terms'=>['Continents'=>'active_continents','Countries'=>'active_countries','Governorates'=>'active_governorates'],
        ],
    ];
    $slug=$_GET['page']??'';
    if (!is_string($slug)||!isset($groups[$slug])) return;
    $base=plugin_dir_url(__FILE__).'company-settings-navigator/';
    wp_enqueue_style('company-settings-navigator',$base.'panel.css',[],filemtime(is_file(__DIR__.'/company-settings-navigator/panel.css')?__DIR__.'/company-settings-navigator/panel.css':((defined('WPMU_PLUGIN_DIR') ? WPMU_PLUGIN_DIR : WP_CONTENT_DIR . '/mu-plugins').'/company-settings-navigator/panel.css')));
    wp_enqueue_script('company-settings-navigator',$base.'panel.js',[],filemtime(is_file(__DIR__.'/company-settings-navigator/panel.js')?__DIR__.'/company-settings-navigator/panel.js':((defined('WPMU_PLUGIN_DIR') ? WPMU_PLUGIN_DIR : WP_CONTENT_DIR . '/mu-plugins').'/company-settings-navigator/panel.js')),true);
    wp_add_inline_script('company-settings-navigator','window.companySettingsGroups='.wp_json_encode($groups[$slug]).';','before');
});
