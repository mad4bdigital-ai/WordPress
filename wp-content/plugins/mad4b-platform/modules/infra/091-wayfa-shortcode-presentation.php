<?php
/**
 * Plugin Name: Wayfa Presentation Shortcode Compatibility
 * Description: Never print unpublished global-offer tokens or currency/provider placeholders.
 */
defined('ABSPATH') || exit;
if (!class_exists('MAD4B_Site_Runtime_Context') || !MAD4B_Site_Runtime_Context::matches_option_host('mad4b_shortcode_presentation_hosts', false)) return;
add_action('init',static function(): void {
    // A campaign is not authorized for Wayfa by a source-site offer template.
    foreach (['global_offer_master_top_bar','global_offer_template'] as $name) {
        if (!shortcode_exists($name)) add_shortcode($name, static fn(): string => '');
    }
    if (!shortcode_exists('pricing_header_switcher')) {
        add_shortcode('pricing_header_switcher',static function ():string {
            if (!function_exists('get_woocommerce_currency')) return '';
            $current=(string)get_woocommerce_currency();
            return '<span class="wayfa-native-currency-label" aria-label="'.
                esc_attr__('Display currency','woocommerce').'">'.
                esc_html($current).'</span>';
        });
    }
},50);
add_action('wp_enqueue_scripts',static function():void {
    wp_register_style('wayfa-shortcode-header',false,[], '1.0.1');
    wp_enqueue_style('wayfa-shortcode-header');
    wp_add_inline_style('wayfa-shortcode-header',
        '.wayfa-native-currency-label{display:inline-flex;align-items:center;justify-content:center;min-height:36px;padding:6px 14px;border:1px solid #dee1df;border-radius:8px;font-size:13px;line-height:1.2;color:#1c3146;background:#fff}');
});
