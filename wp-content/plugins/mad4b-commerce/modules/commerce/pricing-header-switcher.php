<?php
/**
 * Plugin Name: Responsive Currency Header Switcher (Lab)
 * Version: 1.1.0
 */
if (!defined('ABSPATH') || !((defined('MAD4B_COMMERCE_RUNTIME_ENABLED') && MAD4B_COMMERCE_RUNTIME_ENABLED===true) || (defined('MAD4B_PRESENTATION_RUNTIME_ENABLED') && MAD4B_PRESENTATION_RUNTIME_ENABLED===true))) {
    return;
}
function pricing_render_currency_header($force_ready = null) {
    $settings = get_option('_wcml_settings', []);
    $enabled = ($settings['enable_multi_currency'] ?? 0) == 2;
    $codes = array_values(array_intersect(['USD', 'EUR', 'EGP', 'GBP'], array_keys($settings['currency_options'] ?? [])));
    if (!$enabled || count($codes) < 2) {
        return '';
    }
    $ready = is_bool($force_ready) ? $force_ready
        : (function_exists('pricing_public_fx_snapshot') && (bool) pricing_public_fx_snapshot());
    $selected = function_exists('pricing_display_currency') ? pricing_display_currency() : 'USD';
    if (!in_array($selected, $codes, true)) {
        $selected = 'USD';
    }
    // Currency symbols remain in the actual native <option> text: both selected
    // value and open dropdown show a truthful ISO code + monetary symbol.
    // The value attribute stays ISO-only for WCML and the existing change handler.
    $labels = ['USD' => '$ USD', 'EUR' => '€ EUR', 'EGP' => 'E£ EGP', 'GBP' => '£ GBP'];
    $id = wp_unique_id('pricing-currency-select-');
    $html = '<div class="pricing-currency-switcher clean-wpml' . (!$ready ? ' is-degraded' : '') . '">';
    $html .= '<label class="screen-reader-text" for="' . esc_attr($id) . '">' . esc_html__('Currency', 'woocommerce') . '</label>';
    $html .= '<select id="' . esc_attr($id) . '" class="pricing-currency-select" aria-label="Currency"' . (!$ready ? ' data-fx-degraded="1"' : '') . '>';
    foreach ($codes as $code) {
        $disabled = !$ready && $code !== 'USD';
        $html .= '<option value="' . esc_attr($code) . '"' . selected($ready ? $selected : 'USD', $code, false)
            . ($disabled ? ' disabled="disabled"' : '') . '>' . esc_html($labels[$code] ?? $code) . '</option>';
    }
    $html .= '</select>';
    // FX readiness is an internal health signal, never a public marketing/status label.
    // When FX is unavailable the selector keeps non-USD choices disabled.
    return $html . '</div>';
}
add_shortcode('pricing_header_switcher', 'pricing_render_currency_header');
add_action('wp_enqueue_scripts', static function () {
    wp_register_script('pricing-header-currency-js', false, [], null, true);
    wp_enqueue_script('pricing-header-currency-js');
    $js = <<<'JS'
(function () {
    function syncCurrencyFromCookie() {
        var match = document.cookie.match(/(?:^|;\s*)wcml_client_currency=([A-Z]{3})(?:;|$)/);
        if (!match) return;
        var code = match[1];
        document.querySelectorAll('.pricing-currency-select').forEach(function (select) {
            if (select.dataset.fxDegraded === '1') return;
            for (var i = 0; i < select.options.length; i++) {
                if (select.options[i].value === code && !select.options[i].disabled) {
                    if (select.value !== code) {
                        select.value = code;
                        select.setAttribute('data-mad4b-hydrated', 'cookie');
                    }
                    break;
                }
            }
        });
    }
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', syncCurrencyFromCookie, { once: true });
    } else {
        syncCurrencyFromCookie();
    }
    document.addEventListener('change', function (event) {
        var select = event.target.closest('.pricing-currency-select');
        if (!select || select.dataset.fxDegraded === '1') return;
        var currency = select.value;
        if (!/^[A-Z]{3}$/.test(currency)) return;
        var url = new URL(window.location.href);
        url.searchParams.set('wcmlc', currency);
        window.location.assign(url.toString());
    });
})();
JS;
    wp_add_inline_script('pricing-header-currency-js', $js);
    wp_register_style('pricing-header-currency', false, [], null);
    wp_enqueue_style('pricing-header-currency');
    wp_add_inline_style('pricing-header-currency',
        '.pricing-currency-switcher{display:inline-flex;align-items:center;gap:5px;max-width:100%;min-width:72px;direction:ltr;flex-wrap:wrap}'
        . '.pricing-currency-select{appearance:auto;-webkit-appearance:menulist;min-height:36px;width:100%;max-width:105px;font:inherit;font-size:13px;line-height:1.4;padding:5px 7px;border:1px solid currentColor;border-radius:7px;background:transparent;color:inherit;cursor:pointer}'
        . '.pricing-currency-select:focus-visible{outline:2px solid currentColor;outline-offset:2px}'
        . '.pricing-currency-select option{color:#222;background:#fff}'
        . '@media(max-width:1024px){.pricing-currency-select{min-height:34px;max-width:90px;font-size:12px;padding:4px 5px}}'
        . '@media(max-width:767px){.pricing-currency-select{min-height:32px;max-width:80px;font-size:12px;padding:3px 4px}}'
    );
});
