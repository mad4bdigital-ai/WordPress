<?php
/**
 * Company Performance Preset: short-lived public, per-term JetEngine card cache.
 * Injected alternate elements (Fluent Forms), pricing and booking remain dynamic.
 */
defined('ABSPATH') || exit;
add_action('wp', static function() {
    if (!is_front_page() || !wp_using_ext_object_cache() || is_user_logged_in()
        || is_preview() || wp_doing_ajax() || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET'
        || ($_SERVER['REQUEST_URI'] ?? '') !== '/' || (!class_exists('MAD4B_Site_Runtime_Context') || !MAD4B_Site_Runtime_Context::matches_option_host('mad4b_home_attraction_cache_hosts', false))
        || !empty($_SERVER['HTTP_COOKIE']) || !empty($_SERVER['HTTP_AUTHORIZATION'])
        || get_option('woocommerce_default_customer_address') !== 'base'
        || get_option('woocommerce_calc_taxes') !== 'no'
        || apply_filters('wpml_current_language', '') !== 'en'
        || ($_SERVER['HTTP_X_MAD4B_CARD_AB'] ?? '') === 'control') return;
    foreach (['HTTP_CF_IPCOUNTRY','HTTP_X_GEO_COUNTRY','HTTP_X_COUNTRY_CODE','HTTP_X_GEOIP_COUNTRY',
              'HTTP_X_FORWARDED_GEO_COUNTRY','HTTP_X_MAD4B_MARKET_CONTEXT','HTTP_X_MAD4B_CURRENCY'] as $header) {
        if (!empty($_SERVER[$header])) return;
    }
    $doc_id = 25927;
    $widget_id = '78d62e0';
    $listing_id = (int) get_option('mad4b_home_attraction_listing_id', 0); if ($listing_id <= 0) return;
    $taxonomy = 'destinations';
    $ttl = 30;
    $read = static fn($key) => wp_cache_get($key, 'wayfa_public_term_cards');
    $write = static fn($key, $html) => wp_cache_set($key, $html, 'wayfa_public_term_cards', $ttl);
        $support = (defined('WPMU_PLUGIN_DIR') ? WPMU_PLUGIN_DIR : WP_CONTENT_DIR . '/mu-plugins') . '/mad4b-shared-render/public-term-cards.php';
        if (!is_readable($support)) {
            $GLOBALS['mad4b_native_module_missing'][] = 'mad4b-shared-render/public-term-cards.php';
            return;
        }
        require_once $support;
    mad4b_register_public_term_cards($doc_id, $widget_id, $listing_id, $taxonomy, $read, $write);
}, 20);
