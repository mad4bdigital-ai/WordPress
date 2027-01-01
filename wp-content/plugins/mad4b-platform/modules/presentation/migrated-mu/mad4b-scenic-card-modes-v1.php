<?php
/**
 * Plugin Name: MAD4B Scenic Card Counter & Shape Modes
 * Description: Reads Destination/City card counter layout and Top Cities card shape modes from the JetEngine "look-and-feel" Options Page and exposes data-scenic-shape/data-scenic-layout with a static stylesheet (zero !important).
 * Version: 1.2.0
 */
if (!defined('ABSPATH')) exit;

class MAD4B_Scenic_Card_Modes_V1 {
    public static function boot(): void {
        add_filter('language_attributes', [__CLASS__, 'add_html_data_attributes'], 20, 1);
        add_action('wp_enqueue_scripts', [__CLASS__, 'enqueue_mode_css'], 20);
    }

    public static function get_modes(): array {
        $opt = get_option('look-and-feel', []);
        if (!is_array($opt)) $opt = [];
        $allowed_layout = ['below_title_center', 'below_title_bottom', 'below_title_start', 'top_corner_badge', 'hidden'];
        $allowed_shape  = ['circle_center', 'rounded_bottom', 'rounded_center'];

        $layout = isset($opt['scenic_card_counter_layout']) ? (string)$opt['scenic_card_counter_layout'] : 'below_title_center';
        $shape  = isset($opt['top_cities_card_shape']) ? (string)$opt['top_cities_card_shape'] : 'circle_center';

        if (!in_array($layout, $allowed_layout, true)) $layout = 'below_title_center';
        if (!in_array($shape, $allowed_shape, true)) $shape = 'circle_center';

        return ['layout' => $layout, 'shape' => $shape];
    }

    public static function add_html_data_attributes(string $output): string {
        if (is_admin() || is_feed() || wp_doing_ajax()) {
            return $output;
        }
        $m = self::get_modes();
        return trim($output)
            . ' data-scenic-layout="' . esc_attr($m['layout']) . '"'
            . ' data-scenic-shape="' . esc_attr($m['shape']) . '"';
    }

    public static function enqueue_mode_css(): void {
        if (is_admin() || is_feed() || is_preview() || wp_doing_ajax()) {
            return;
        }
        $css_path = dirname(__DIR__) . '/assets/mad4b-scenic-card-modes-v1.css';
        if (!is_readable($css_path)) {
            return;
        }
        $css_url = plugins_url('assets/mad4b-scenic-card-modes-v1.css', dirname(__DIR__) . '/mad4b-scenic-card-modes-v1.css');
        wp_enqueue_style(
            'mad4b-scenic-card-modes-v1',
            $css_url,
            [],
            (string) filemtime($css_path)
        );
    }
}
MAD4B_Scenic_Card_Modes_V1::boot();
