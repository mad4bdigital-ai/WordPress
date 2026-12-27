<?php
/**
 * Plugin Name: Site Frontend Presentation Parity
 * Description: Site-isolated Elementor header/featured listing CSS for EN/ES.
 * Version: 1.0.0
 */
defined('ABSPATH') || exit;
add_action('wp_enqueue_scripts', static function (): void {
    if (is_admin() || wp_doing_ajax()
        || wp_get_environment_type() !== 'production'
        || !class_exists('MAD4B_Site_Runtime_Context', false) || !MAD4B_Site_Runtime_Context::matches_option_host('mad4b_presentation_css_hosts', false)
        || (defined('MAD4B_TENANT_SITE_UUID') &&
            MAD4B_TENANT_SITE_UUID !== 'a3a7cc36-db7e-4a14-8456-b41857def05c')) {
        return;
    }
    $lang = (string) apply_filters('wpml_current_language', 'en');
    if (!in_array($lang, ['en', 'es'], true)) return;
    $styles = [
        'wayfa-elementor-layout' => 'wayfa-elementor-layout.css',
    ];
    $front_page_id = (int) get_option('page_on_front', 0);
    $translated_front_page_id = $front_page_id > 0
        ? (int) apply_filters('wpml_object_id', $front_page_id, 'page', false, $lang)
        : 0;
    $is_localized_home = is_front_page()
        || ($translated_front_page_id > 0 && is_page($translated_front_page_id));
    if ($is_localized_home) {
        $styles['wayfa-featured-listing-parity'] = 'wayfa-featured-listing-parity.css';
        $styles['wayfa-hero-background'] = 'wayfa-hero-background.css';
    }
    foreach ($styles as $handle => $name) {
        $local = __DIR__ . '/assets/' . $name;
        $path = is_readable($local) ? $local : ((defined('WPMU_PLUGIN_DIR') ? WPMU_PLUGIN_DIR : WP_CONTENT_DIR . '/mu-plugins') . '/assets/' . $name);
        $url = is_readable($local) ? plugins_url('assets/' . $name, __FILE__) : content_url('mu-plugins/assets/' . $name);
        if (!is_readable($path)) continue;
        wp_enqueue_style($handle, $url,
            [], (string) filemtime($path), 'all');
    }

    $hc_l = __DIR__ . '/assets/wayfa-header-controls.css';
    $hc_p = is_readable($hc_l) ? $hc_l : ((defined('WPMU_PLUGIN_DIR') ? WPMU_PLUGIN_DIR : WP_CONTENT_DIR . '/mu-plugins') . '/assets/wayfa-header-controls.css');
    $hc_u = is_readable($hc_l) ? plugins_url('assets/wayfa-header-controls.css', __FILE__) : content_url('mu-plugins/assets/wayfa-header-controls.css');
    if (is_readable($hc_p)) wp_enqueue_style('wayfa-header-controls', $hc_u, [], (string) filemtime($hc_p), 'all');
    // The native company-header-context-controls handler is the sole owner
    // of Market/Passport toggle events; the legacy click handler reopened
    // and immediately closed the same popover. Retain its CSS only.
    if (function_exists('service_channel_allowed')) {
        $disabled = [];
        foreach (['properties'=>'fa54a97','transportations'=>'8e57009','visas'=>'82dca7f'] as $svc=>$element) {
            if (!service_channel_allowed($svc,'standalone'))
                $__doc_sel = function_exists('get_option') ? trim((string) get_option('mad4b_presentation_css_doc_selector', '')) : '';
                if ($__doc_sel !== '') { $disabled[] = $__doc_sel.' .elementor-element-'.$element.'{display:none!important}'; }
        }
        if ($disabled) wp_add_inline_style('wayfa-header-controls',implode("
",$disabled));
    }
}, 120);
