<?php
/**
 * Plugin Name: MAD4B Scenic Card Counter & Shape Modes
 * Description: Reads Destination/City card counter layout and Top Cities card shape modes from the JetEngine "look-and-feel" Options Page and emits scoped frontend CSS.
 * Version: 1.0.0
 */
if (!defined('ABSPATH')) exit;

class MAD4B_Scenic_Card_Modes_V1 {
    public static function boot(): void {
        add_action('wp_head', [__CLASS__, 'render_mode_css'], 120);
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

    public static function render_mode_css(): void {
        if (is_admin() || is_feed() || is_preview() || wp_doing_ajax()) return;
        $m = self::get_modes();
        $layout = $m['layout'];
        $shape  = $m['shape'];

        $css = [];
        $city_card = '.elementor-element-95d1c9c';
        if ($shape === 'circle_center') {
            $outer_card = '.elementor-element-da46eb4';
            $css[] = "{$outer_card}{border-radius:50%!important;overflow:hidden!important;position:relative!important;}";
            $css[] = "body.home .elementor-element-b25dbff .jet-listing-grid__item .elementor-element-95d1c9c,body .elementor-element-95d1c9c,body.home .mad4b-role-top-cities-listing .elementor-element-95d1c9c{display:flex!important;flex-direction:column!important;justify-content:center!important;align-items:center!important;text-align:center!important;border-radius:50%!important;padding:20px!important;gap:6px!important;position:relative!important;inset:auto!important;transform:none!important;width:100%!important;height:100%!important;}";
            $css[] = "body.home .elementor-element-b25dbff .jet-listing-grid__item .elementor-element-95d1c9c .elementor-element-3b68b75,body .elementor-element-95d1c9c .elementor-element-3b68b75,body .elementor-element-95d1c9c .elementor-element-a9242c9{order:1!important;width:auto!important;max-width:90%!important;text-align:center!important;position:static!important;inset:auto!important;transform:none!important;margin:0 auto!important;align-self:center!important;z-index:2!important;}";
            $css[] = "body.home .elementor-element-b25dbff .elementor-element-3b68b75 .jet-listing-dynamic-link__link,body .elementor-element-95d1c9c .elementor-element-3b68b75 .jet-listing-dynamic-link__link,body .elementor-element-95d1c9c .elementor-element-a9242c9 .jet-listing-dynamic-field__content{text-align:center!important;justify-content:center!important;line-height:1.25!important;white-space:normal!important;}";
            $css[] = "body .elementor-element-95d1c9c .mad4b-role-scenic-counts-row,body.home .mad4b-role-top-cities-listing .elementor-element-95d1c9c .mad4b-role-scenic-counts-row{order:2!important;display:flex!important;flex-wrap:wrap!important;position:static!important;inset:auto!important;transform:none!important;justify-content:center!important;text-align:center!important;width:auto!important;max-width:90%!important;margin:4px auto 0!important;z-index:2!important;}";
            $css[] = "body .elementor-element-95d1c9c .mad4b-role-scenic-counts-row .jet-listing-dynamic-field__content{display:inline-flex!important;padding:3px 9px!important;border-radius:999px!important;background:rgba(8,30,43,.72)!important;color:#fff!important;line-height:1.2!important;text-shadow:none!important;}";
            $css[] = "@media(max-width:767px){body .elementor-element-95d1c9c{padding:14px!important;gap:4px!important;}}";
        } elseif ($shape === 'rounded_bottom') {
            $css[] = "{$city_card}{display:flex!important;flex-direction:column!important;justify-content:flex-end!important;align-items:center!important;text-align:center!important;border-radius:20px!important;padding:20px 14px 24px!important;gap:6px!important;}";
            $css[] = "{$city_card} .elementor-element-3b68b75,{$city_card} .elementor-element-a9242c9{width:100%!important;text-align:center!important;position:static!important;margin:0!important;}";
            $css[] = "{$city_card} .mad4b-role-scenic-counts-row,body.home .mad4b-role-top-cities-listing {$city_card} .mad4b-role-scenic-counts-row{justify-content:center!important;}";
        } else {
            $css[] = "{$city_card}{display:flex!important;flex-direction:column!important;justify-content:center!important;align-items:center!important;text-align:center!important;border-radius:20px!important;padding:20px!important;gap:6px!important;}";
            $css[] = "{$city_card} .elementor-element-3b68b75,{$city_card} .elementor-element-a9242c9{width:100%!important;text-align:center!important;position:static!important;margin:0!important;}";
            $css[] = "{$city_card} .mad4b-role-scenic-counts-row,body.home .mad4b-role-top-cities-listing {$city_card} .mad4b-role-scenic-counts-row{justify-content:center!important;}";
        }

        $dest_card = '.elementor-element-72ce2a0';
        $counts_sel = "{$dest_card} .mad4b-role-scenic-counts-row, {$dest_card} .elementor-element-f46a2eb, {$dest_card} .elementor-element-a9a6afb";
        if ($layout === 'below_title_center') {
            $css[] = "{$dest_card} .elementor-element-b73df90{order:1!important;position:static!important;margin:0!important;}";
            $css[] = "{$counts_sel}{order:2!important;position:static!important;justify-content:center!important;text-align:center!important;}";
        } elseif ($layout === 'below_title_bottom') {
            $css[] = "{$dest_card}{justify-content:flex-end!important;padding-bottom:24px!important;}";
            $css[] = "{$dest_card} .elementor-element-b73df90{order:1!important;position:static!important;margin:0!important;}";
            $css[] = "{$counts_sel}{order:2!important;position:static!important;justify-content:center!important;text-align:center!important;}";
        } elseif ($layout === 'below_title_start') {
            $css[] = "{$dest_card}{align-items:flex-start!important;text-align:start!important;padding:20px!important;}";
            $css[] = "{$dest_card} .elementor-element-b73df90{order:1!important;position:static!important;margin:0!important;text-align:start!important;}";
            $css[] = "{$counts_sel}{order:2!important;position:static!important;justify-content:flex-start!important;text-align:start!important;}";
        } elseif ($layout === 'top_corner_badge') {
            $css[] = "{$dest_card}{position:relative!important;}";
            $css[] = "{$counts_sel}{position:absolute!important;top:14px!important;inset-inline-end:14px!important;bottom:auto!important;z-index:3!important;justify-content:flex-end!important;}";
            $css[] = "{$city_card}{position:relative!important;}";
            $css[] = "{$city_card} .mad4b-role-scenic-counts-row,{$city_card} .elementor-element-a9242c9{position:absolute!important;top:18px!important;left:50%!important;transform:translateX(-50%)!important;bottom:auto!important;z-index:3!important;}";
        } elseif ($layout === 'hidden') {
            $css[] = "{$counts_sel}, {$city_card} .mad4b-role-scenic-counts-row, {$city_card} .elementor-element-a9242c9{display:none!important;}";
        }

        echo '<style id="mad4b-scenic-card-modes-v1" data-no-optimize="1" data-layout="' . esc_attr($layout) . '" data-shape="' . esc_attr($shape) . '">' . implode('', $css) . '</style>' . "\n";
    }
}
MAD4B_Scenic_Card_Modes_V1::boot();
