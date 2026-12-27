<?php
/**
 * Plugin Name: MAD4B Scenic Card Counter & Shape Modes
 * Description: Reads Destination/City card counter layout and Top Cities card shape modes from the JetEngine "look-and-feel" Options Page and emits scoped frontend CSS using semantic role classes or site-configured selectors.
 * Version: 1.1.0
 */
if (!defined('ABSPATH')) exit;

$mad4b_ctx = dirname(__DIR__, 2) . '/includes/class-mad4b-site-runtime-context.php';
if (is_readable($mad4b_ctx)) {
    require_once $mad4b_ctx;
}

class MAD4B_Scenic_Card_Modes_V1 {
    public static function boot(): void {
        add_action('wp_head', [__CLASS__, 'render_mode_css'], 120);
    }

    public static function get_modes(): array {
        $opt = get_option('look-and-feel', []);
        if (!is_array($opt)) $opt = [];
        $allowed_layout = ['below_title_center', 'below_title_bottom', 'below_title_start', 'top_corner_badge', 'hidden'];
        $allowed_shape  = ['circle_center', 'rounded_bottom', 'rounded_center'];

        $layout = isset($opt['scenic_card_counter_layout']) ? (string) $opt['scenic_card_counter_layout'] : 'below_title_center';
        $shape  = isset($opt['top_cities_card_shape']) ? (string) $opt['top_cities_card_shape'] : 'circle_center';

        if (!in_array($layout, $allowed_layout, true)) $layout = 'below_title_center';
        if (!in_array($shape, $allowed_shape, true)) $shape = 'circle_center';

        return ['layout' => $layout, 'shape' => $shape];
    }

    private static function selectors(): array {
        $defaults = [
            'top_cities_listing' => '.mad4b-role-top-cities-listing',
            'city_outer'         => '.mad4b-role-city-card-outer',
            'city_card'          => '.mad4b-role-city-card',
            'city_title'         => '.mad4b-role-city-card-title',
            'city_meta'          => '.mad4b-role-city-card-meta',
            'dest_card'          => '.mad4b-role-scenic-card',
            'dest_title'         => '.mad4b-role-scenic-card-title',
            'dest_meta'          => '.mad4b-role-scenic-card-meta',
            'counts_row'         => '.mad4b-role-scenic-counts-row',
        ];
        return class_exists('MAD4B_Site_Runtime_Context', false)
            ? MAD4B_Site_Runtime_Context::selector_map('look-and-feel', $defaults)
            : $defaults;
    }

    public static function render_mode_css(): void {
        if (is_admin() || is_feed() || is_preview() || wp_doing_ajax()) return;
        $m = self::get_modes();
        $layout = $m['layout'];
        $shape  = $m['shape'];
        $s = self::selectors();

        $css = [];
        $listing = $s['top_cities_listing'];
        $outer_card = $s['city_outer'];
        $city_card = $s['city_card'];
        $city_title = $s['city_title'];
        $city_meta = $s['city_meta'];
        $dest_card = $s['dest_card'];
        $dest_title = $s['dest_title'];
        $counts_row = $s['counts_row'];

        if ($shape === 'circle_center') {
            $css[] = "{$outer_card}{border-radius:50%!important;overflow:hidden!important;position:relative!important;}";
            $css[] = "body.home {$listing} .jet-listing-grid__item {$city_card},body {$city_card},body.home {$listing} {$city_card}{display:flex!important;flex-direction:column!important;justify-content:center!important;align-items:center!important;text-align:center!important;border-radius:50%!important;padding:20px!important;gap:6px!important;position:relative!important;inset:auto!important;transform:none!important;width:100%!important;height:100%!important;}";
            $css[] = "body.home {$listing} .jet-listing-grid__item {$city_card} {$city_title},body {$city_card} {$city_title},body {$city_card} {$city_meta}{order:1!important;width:auto!important;max-width:90%!important;text-align:center!important;position:static!important;inset:auto!important;transform:none!important;margin:0 auto!important;align-self:center!important;z-index:2!important;}";
            $css[] = "body.home {$listing} {$city_title} .jet-listing-dynamic-link__link,body {$city_card} {$city_title} .jet-listing-dynamic-link__link,body {$city_card} {$city_meta} .jet-listing-dynamic-field__content{text-align:center!important;justify-content:center!important;line-height:1.25!important;white-space:normal!important;}";
            $css[] = "body {$city_card} {$counts_row},body.home {$listing} {$city_card} {$counts_row}{order:2!important;display:flex!important;flex-wrap:wrap!important;position:static!important;inset:auto!important;transform:none!important;justify-content:center!important;text-align:center!important;width:auto!important;max-width:90%!important;margin:4px auto 0!important;z-index:2!important;}";
            $css[] = "body {$city_card} {$counts_row} .jet-listing-dynamic-field__content{display:inline-flex!important;padding:3px 9px!important;border-radius:999px!important;background:rgba(8,30,43,.72)!important;color:#fff!important;line-height:1.2!important;text-shadow:none!important;}";
            $css[] = "@media(max-width:767px){body {$city_card}{padding:14px!important;gap:4px!important;}}";
        } elseif ($shape === 'rounded_bottom') {
            $css[] = "{$city_card}{display:flex!important;flex-direction:column!important;justify-content:flex-end!important;align-items:center!important;text-align:center!important;border-radius:20px!important;padding:20px 14px 24px!important;gap:6px!important;}";
            $css[] = "{$city_card} {$city_title},{$city_card} {$city_meta}{width:100%!important;text-align:center!important;position:static!important;margin:0!important;}";
            $css[] = "{$city_card} {$counts_row},body.home {$listing} {$city_card} {$counts_row}{justify-content:center!important;}";
        } else {
            $css[] = "{$city_card}{display:flex!important;flex-direction:column!important;justify-content:center!important;align-items:center!important;text-align:center!important;border-radius:20px!important;padding:20px!important;gap:6px!important;}";
            $css[] = "{$city_card} {$city_title},{$city_card} {$city_meta}{width:100%!important;text-align:center!important;position:static!important;margin:0!important;}";
            $css[] = "{$city_card} {$counts_row},body.home {$listing} {$city_card} {$counts_row}{justify-content:center!important;}";
        }

        $counts_sel = "{$dest_card} {$counts_row}, {$dest_card} {$s['dest_meta']}";
        if ($layout === 'below_title_center') {
            $css[] = "{$dest_card} {$dest_title}{order:1!important;position:static!important;margin:0!important;}";
            $css[] = "{$counts_sel}{order:2!important;position:static!important;justify-content:center!important;text-align:center!important;}";
        } elseif ($layout === 'below_title_bottom') {
            $css[] = "{$dest_card}{justify-content:flex-end!important;padding-bottom:24px!important;}";
            $css[] = "{$dest_card} {$dest_title}{order:1!important;position:static!important;margin:0!important;}";
            $css[] = "{$counts_sel}{order:2!important;position:static!important;justify-content:center!important;text-align:center!important;}";
        } elseif ($layout === 'below_title_start') {
            $css[] = "{$dest_card}{align-items:flex-start!important;text-align:start!important;padding:20px!important;}";
            $css[] = "{$dest_card} {$dest_title}{order:1!important;position:static!important;margin:0!important;text-align:start!important;}";
            $css[] = "{$counts_sel}{order:2!important;position:static!important;justify-content:flex-start!important;text-align:start!important;}";
        } elseif ($layout === 'top_corner_badge') {
            $css[] = "{$dest_card}{position:relative!important;}";
            $css[] = "{$counts_sel}{position:absolute!important;top:14px!important;inset-inline-end:14px!important;bottom:auto!important;z-index:3!important;justify-content:flex-end!important;}";
            $css[] = "{$city_card}{position:relative!important;}";
            $css[] = "{$city_card} {$counts_row},{$city_card} {$city_meta}{position:absolute!important;top:18px!important;left:50%!important;transform:translateX(-50%)!important;bottom:auto!important;z-index:3!important;}";
        } elseif ($layout === 'hidden') {
            $css[] = "{$counts_sel}, {$city_card} {$counts_row}, {$city_card} {$city_meta}{display:none!important;}";
        }

        echo '<style id="mad4b-scenic-card-modes-v1" data-no-optimize="1" data-layout="' . esc_attr($layout) . '" data-shape="' . esc_attr($shape) . '">' . implode('', $css) . '</style>' . "\n";
    }
}
MAD4B_Scenic_Card_Modes_V1::boot();
