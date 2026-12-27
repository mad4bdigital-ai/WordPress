<?php
/**
 * Plugin Name: MAD4B Shortcode Presentation Compatibility
 * Description: Never print raw unpublished offer, season, or booking placeholder shortcodes on frontend cards.
 */
defined('ABSPATH') || exit;

add_action('init', static function (): void {
    $presentation_shortcodes = [
        'global_offer_template',
        'global_offer_master_top_bar',
        'global_offer_product_badge',
        'shared_season_dynamic_bar',
        'shared_season_announcement',
        'booking_tour_stay_options',
        'mc4wp_form',
    ];
    foreach ($presentation_shortcodes as $tag) {
        if (!shortcode_exists($tag)) {
            add_shortcode($tag, static fn(): string => '');
        }
    }
}, 50);

// Guarded no-op fallbacks for fleet shortcode parity (never overrides active handlers)
foreach (['contact-form-7', 'etg_nationality_switcher'] as $__mad4b_sc_tag) {
    if (!shortcode_exists($__mad4b_sc_tag)) {
        add_shortcode($__mad4b_sc_tag, static function () {
            return '';
        });
    }
}
