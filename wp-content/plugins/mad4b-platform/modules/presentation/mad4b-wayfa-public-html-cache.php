<?php
/**
 * Plugin Name: MAD4B Wayfa Public HTML Cache Policy
 * Description: Marks only anonymous public content for short-lived Nginx FastCGI and browser caches. Transactional content is never opted in.
 * Version: 1.5.0
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

add_action( 'send_headers', static function () {
    if ( headers_sent() || is_admin() || is_user_logged_in() || is_404() || is_search() || is_feed() || is_preview() || is_attachment() || is_trackback() || wp_doing_ajax() ) {
        return;
    }
    if ( function_exists( 'is_customize_preview' ) && is_customize_preview() ) { return; }
    if ( function_exists( 'is_cart' ) && ( is_cart() || is_checkout() || is_account_page() ) ) { return; }
    if ( function_exists( 'is_woocommerce' ) && is_woocommerce() ) { return; }
    // Published tour pages, including their base stored seasonal rates,
    // are ordinary public content and use the same 30-minute origin cache.
    // Quote/booking/market/session-specific requests remain excluded by Nginx.
    if ( is_singular( 'tours-and-activities' ) ) {
        if ( get_post_status( get_queried_object_id() ) === 'publish'
            && ! post_password_required( get_queried_object_id() )
            && ! ( function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url() )
            && ( $_SERVER['REQUEST_METHOD'] ?? '' ) === 'GET'
            && ( empty( $_SERVER['HTTP_COOKIE'] ) || ( class_exists( 'MAD4B_Public_Cookie_Cache_Contract_V1', false ) && MAD4B_Public_Cookie_Cache_Contract_V1::allow( (string) $_SERVER['HTTP_COOKIE'] ) ) )
            && empty( $_SERVER['QUERY_STRING'] )
            && empty( $_SERVER['HTTP_AUTHORIZATION'] )
            && empty( $_SERVER['HTTP_X_MAD4B_CURRENCY'] )
            && empty( $_SERVER['HTTP_X_MAD4B_MARKET_CONTEXT'] )
            && empty( $_SERVER['HTTP_X_MAD4B_PASSPORT'] )
            && empty( $_SERVER['HTTP_X_GEO_COUNTRY'] )
            && empty( $_SERVER['HTTP_CF_IPCOUNTRY'] )
            && empty( $_SERVER['HTTP_X_WP_NONCE'] ) ) {
            header( 'X-Wayfa-Public-Page: T', true );
            header( 'X-Accel-Expires: 1800', true );
        }
        return;
    }
    // Product, quote and rate record pages remain fully dynamic.
    if ( is_singular( array( 'product', 'tour', 'tour-rate', 'tour-rates' ) ) ) { return; }
    // Pages with input/booking/session-dependent logic aren't public cache candidates.
    if ( is_page() ) {
        $id = get_queried_object_id();
        $protected_ids = array_filter( array_map( 'intval', array(
            get_option( 'woocommerce_cart_page_id' ),
            get_option( 'woocommerce_checkout_page_id' ),
            get_option( 'woocommerce_myaccount_page_id' ),
            get_option( 'woocommerce_terms_page_id' ),
        ) ) );
        foreach ( $protected_ids as $protected_id ) {
            if ( $id === $protected_id ) { return; }
            if ( has_filter( 'wpml_object_id' ) && $id === (int) apply_filters( 'wpml_object_id', $protected_id, 'page', true ) ) { return; }
        }
        $slug = strtolower( (string) get_post_field( 'post_name', $id ) );
        if ( preg_match( '/(?:checkout|cart|account|login|register|payment|order|booking|reservation|reserv|enquiry|inquiry|contact|plan-a-trip|planifica|cuenta|pago|registro|privacy-request)/', $slug ) ) { return; }
    }
    // Eligible content types derive from WP's resolved query, not a hard-coded URL list.
    $eligible = is_front_page() || is_home() || is_page() || is_category() || is_tag() || is_tax() || is_post_type_archive() || is_singular( 'post' );
    $eligible = (bool) apply_filters( 'mad4b_wayfa_public_html_cache_eligible', $eligible );
    if ( $eligible ) {
        header( 'X-Wayfa-Public-Page: 1', true );
        // All WP-resolved, approved public catalogue/content pages receive
        // a bounded 30-minute *server* cache, not personalized content.
        // The eligibility gate above excludes Woo/booking/contact/account,
        // while Nginx enforces cookie/auth/geo/currency/query/no-store guards.
        if ( ( $_SERVER['REQUEST_METHOD'] ?? '' ) === 'GET'
            && ( empty( $_SERVER['HTTP_COOKIE'] ) || ( class_exists( 'MAD4B_Public_Cookie_Cache_Contract_V1', false ) && MAD4B_Public_Cookie_Cache_Contract_V1::allow( (string) $_SERVER['HTTP_COOKIE'] ) ) )
            && empty( $_SERVER['QUERY_STRING'] )
            && empty( $_SERVER['HTTP_AUTHORIZATION'] ) ) {
            header( 'X-Accel-Expires: 1800', true );
        }
    }
}, 20 );
