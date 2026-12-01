<?php
/**
 * Plugin Name: MAD4B Native Tour CSS Stability
 * Description: Source-owned native CSS safety for tour singles in locally enabled presentation and commerce runtimes.
 * Version: 1.0.0
 */
defined('ABSPATH') || exit;

final class MAD4B_Tour_Single_CSS_Stability_V1 {
    /** Only a request-local CSS optimization override; no company data or authority. */
    public static function local_presentation_ready(): bool {
        $presentation = defined('MAD4B_PRESENTATION_RUNTIME_ENABLED') && MAD4B_PRESENTATION_RUNTIME_ENABLED === true;
        $commerce = defined('MAD4B_COMMERCE_RUNTIME_ENABLED') && MAD4B_COMMERCE_RUNTIME_ENABLED === true;
        return $presentation !== $commerce;
    }
    public static function site_ready(): bool {
        return self::local_presentation_ready();
    }
    public static function eligible(): bool {
        return !is_admin() && !wp_doing_ajax()
            && is_singular('tours-and-activities')
            && get_post_status(get_queried_object_id()) === 'publish'
            && !post_password_required(get_queried_object_id())
            && defined('LSCWP_V')
            && self::site_ready();
    }
    public static function install(): void {
        if (!self::eligible()) return;
        // Tour pages can have volatile Elementor/JetEngine/Fluent Forms inline CSS.
        // Keep their native source order regardless of globally enabled LiteSpeed
        // CSS combine/minify, without changing tenant-wide performance options.
        add_filter('litespeed_conf_load_option_optm-css_comb', [self::class, 'disable_combine'], PHP_INT_MAX);
        add_filter('litespeed_conf_load_option_optm-css_min', [self::class, 'disable_combine'], PHP_INT_MAX);
    }
    public static function disable_combine($value): string { return '0'; }
    public static function readback(): array {
        return [
            'contract' => 'mad4b.native-tour-css-stability.v1',
            'site_ready' => self::site_ready(),
            'litespeed_loaded' => defined('LSCWP_V'),
            'native_single_route_enabled' => self::local_presentation_ready(),
            'site_identity_required_for_css' => false,
            'request_local_only' => true,
            'safety_hooks' => ['litespeed_conf_load_option_optm-css_comb','litespeed_conf_load_option_optm-css_min'],
            'global_options_mutated' => false,
        ];
    }
}
add_action('wp', ['MAD4B_Tour_Single_CSS_Stability_V1','install'], 110);
