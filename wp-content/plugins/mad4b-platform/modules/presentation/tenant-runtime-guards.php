<?php
/**
 * MAD4B Platform — Domain-Neutral Tenant Runtime Guards.
 *
 * Replaces tenant-named MU plugins (speculation disable, JS dependency order,
 * above-fold brand logo lazy-load excludes) with option- and logo-driven
 * package behavior that works across all MAD4B sites without host checks.
 */
defined('ABSPATH') || exit;

// 1. Optional document speculation disable (replaces 000-mad4b-*-disable-document-speculation.php).
// Controlled via option `mad4b_disable_document_speculation` ('1'/'0'); defaults on when
// MAD4B_COMMERCE_RUNTIME_ENABLED is active to avoid expensive WPML/Elementor speculative fetches.
add_filter('wp_speculation_rules_configuration', static function ($configuration) {
    $opt = get_option('mad4b_disable_document_speculation', null);
    if ($opt === null) {
        $enabled = defined('MAD4B_COMMERCE_RUNTIME_ENABLED') && MAD4B_COMMERCE_RUNTIME_ENABLED;
    } else {
        $enabled = in_array((string) $opt, ['1', 'yes', 'true'], true);
    }
    return $enabled ? null : $configuration;
}, PHP_INT_MAX);

// 2. Ensure core WordPress JS hooks and i18n load before Elementor frontend init
// (replaces *-js-dependency-order.php).
add_action('wp_enqueue_scripts', static function (): void {
    if (is_admin() || wp_doing_ajax()) return;
    wp_enqueue_script('wp-hooks');
    wp_enqueue_script('wp-i18n');
}, 1);

// 3. Keep site logo and WPML language flags eager above the fold when LiteSpeed
// lazy-load is active (replaces *-above-fold-images.php without hardcoded brand paths).
add_filter('litespeed_media_lazy_img_excludes', static function ($patterns) {
    $patterns = is_array($patterns) ? $patterns : (array) $patterns;
    $patterns[] = '/sitepress-multilingual-cms/res/flags/';
    $logo_id = (int) get_theme_mod('custom_logo', 0);
    if ($logo_id > 0) {
        $logo_file = get_attached_file($logo_id);
        if (is_string($logo_file) && $logo_file !== '') {
            $patterns[] = '/' . pathinfo($logo_file, PATHINFO_FILENAME);
        }
    }
    return array_values(array_unique(array_filter($patterns, 'is_string')));
}, 50);
