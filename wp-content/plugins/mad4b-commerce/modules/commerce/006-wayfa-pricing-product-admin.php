<?php
/**
 * Plugin Name: Wayfa Pricing & Product Admin
 * Description: Tenant-scoped commercial readiness and navigation, without checkout/price mutation.
 * Version: 1.0.0
 */
if (!defined('ABSPATH') || !defined('MAD4B_TENANT_ORIGIN') ||
    MAD4B_TENANT_ORIGIN !== 'https://wayfatours.com' ||
    wp_get_environment_type() !== 'production') return;

add_action('admin_menu',static function():void {
    add_menu_page('Pricing & Products','Pricing & Products','manage_woocommerce',
        'wayfa-pricing-products','wayfa_pricing_products_page','dashicons-chart-line',56);
},65);

// The optional Financial Preset screen needs a shared provider that is not deployed.
// Redirect to the tenant-local readiness index instead of allowing a PHP fatal.
add_action('admin_init',static function():void {
    if (function_exists('shared_product_financial_override')) return;
    if (($_GET['page']??'')!=='booking-experience-pricing-presets') return;
    if (!current_user_can('manage_woocommerce')) return;
    wp_safe_redirect(add_query_arg('missing_provider','financial-preset',admin_url('admin.php?page=wayfa-pricing-products')));
    exit;
},5);

function wayfa_pricing_products_page():void {
    if (!current_user_can('manage_woocommerce')) wp_die('Insufficient permissions');
    global $wpdb;
    $types=[
        'tours-and-activities'=>'Tours & Activities','tour-rates'=>'Tour Rates',
        'properties'=>'Properties','property-rates'=>'Property Rates',
        'units'=>'Units / Cabins','transportations'=>'Transportations',
        'transport-rates'=>'Transport Rates','product'=>'WooCommerce Products',
    ];
    $snapshot=class_exists('MAD4B_Pricing_Source_Registry')
        ? MAD4B_Pricing_Source_Registry::snapshot() : ['sources'=>[]];
    $sources=is_array($snapshot['sources']??null)?$snapshot['sources']:[];
    $service=get_option('service-activation',[]);
    $dest=get_option('destination-activation',[]);
    echo '<div class="wrap"><h1>Pricing &amp; Products — Wayfa</h1>';
    echo '<p>Tenant-local management index. Pricing sources below report runtime availability; they are not evidence of an authorized checkout price.</p>';
    echo '<h2>Product and rate inventory</h2><table class="widefat striped"><thead><tr><th>Source type</th><th>Published</th><th>Draft/Pending</th><th>Manage</th></tr></thead><tbody>';
    foreach($types as $type=>$label){
        $pub=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type=%s AND post_status='publish'",$type));
        $draft=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type=%s AND post_status IN ('draft','pending')",$type));
        $url=admin_url('edit.php?post_type='.$type);
        echo '<tr><td>'.esc_html($label).'</td><td>'.esc_html((string)$pub).'</td><td>'.esc_html((string)$draft).'</td><td>';
        if(post_type_exists($type)) echo '<a href="'.esc_url($url).'">Open records</a>';
        else echo 'CPT provider not registered';
        echo '</td></tr>';
    }
    echo '</tbody></table>';
    echo '<h2>Pricing providers</h2><table class="widefat striped"><thead><tr><th>Source</th><th>Domain</th><th>Runtime</th><th>Required provider</th></tr></thead><tbody>';
    foreach($sources as $key=>$entry){
        echo '<tr><td><code>'.esc_html($key).'</code></td><td>'.esc_html($entry['domain']??'').'</td><td><strong>'.(!empty($entry['available'])?'Available':'Missing dependency').'</strong></td><td><code>'.esc_html($entry['dependency']??'').'</code></td></tr>';
    }
    if(!$sources) echo '<tr><td colspan="4">Pricing registry is unavailable.</td></tr>';
    echo '</tbody></table>';
    echo '<h2>Management screens</h2><ul style="list-style:disc;margin-left:22px">';
    $links=[
        'Booking experience and forms'=>'booking-experience',
        'Market pricing and targeting rules'=>'booking-experience-market-pricing',
        'Commercial tier presets'=>'booking-commercial-tier-presets',
        'Age and occupancy policies'=>'mad4b-age-occupancy',
    ];
    foreach($links as $label=>$slug) echo '<li><a href="'.esc_url(admin_url('admin.php?page='.$slug)).'">'.esc_html($label).'</a></li>';
    if (!function_exists('shared_product_financial_override')) {
        echo '<li>Pricing strategy presets — unavailable until the shared financial-inheritance provider is connected.</li>';
    } else {
        echo '<li><a href="'.esc_url(admin_url('admin.php?page=booking-experience-pricing-presets')).'">Pricing strategy presets</a></li>';
    }
    echo '</ul><h2>Service and destination targeting</h2>';
    if(!is_array($service))$service=[];
    if(!is_array($dest))$dest=[];
    foreach(['tours','properties','transportations','visas'] as $key){
        $mode=function_exists('service_channel_mode')?service_channel_mode($key):'unavailable';
        echo '<p><strong>'.esc_html(ucfirst($key)).':</strong> '.esc_html($mode).'</p>';
    }
    foreach(['active_continents'=>'Continents','active_countries'=>'Countries','active_governorates'=>'Governorates'] as $key=>$label){
        echo '<p><strong>'.esc_html($label).':</strong> '.esc_html((string)count((array)($dest[$key]??[]))).' selected.</p>';
    }
    if(!class_exists('MAD4B_SCP_Market_Profiles')){
        echo '<div class="notice notice-warning inline"><p>Approved Market Profiles are not connected to this tenant. Market-specific price adjustments cannot be certified here. The central company authority is intentionally not copied.</p></div>';
    }
    if(!function_exists('shared_product_resolve_price_unit')){
        echo '<div class="notice notice-warning inline"><p>The shared unit-price resolver is not available. Product rates may exist, but commercial price resolution requires a qualified provider before checkout.</p></div>';
    }
    if(!class_exists('Commerce\\Composition\\Integration')) {
        echo '<div class="notice notice-warning inline"><p>Product composition and channel-targeting workflows are not loaded. Commerce Composition remains disabled until company-specific commercial integration is qualified.</p></div>';
    }
    if(!function_exists('cptwooint')) {
        echo '<div class="notice notice-warning inline"><p>CPT-to-WooCommerce integration is not active. Tour and Property CPTs remain available for editing, but they are not automatically WooCommerce sale products.</p></div>';
    }
    echo '<p><strong>Execution boundary:</strong> this dashboard does not create Woo products, publish rates, alter prices, enable payments, or bypass company approvals.</p></div>';
}
