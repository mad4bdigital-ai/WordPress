<?php
/** Shared accessibility contracts — ETG isolated Local Lab. */
defined('ABSPATH') || exit;
// Accessible frontend contract for every enrolled tenant, independent of the demo runtime.

// Each WPML instance needs its own ARIA target, even when a slot is rendered
// more than once in Elementor headers, sticky headers or popups.
add_filter('wpml_ls_html', static function ($html) {
    if (!is_string($html) || $html === '') return $html;
    static $seen = [];
    if (!preg_match_all('/\bid="(wpml-ls-submenu-[A-Za-z0-9_-]+)"/', $html, $matches)) return $html;
    foreach (array_unique($matches[1]) as $id) {
        $seen[$id] = ($seen[$id] ?? 0) + 1;
        if ($seen[$id] === 1) continue;
        $new_id = $id . '-instance-' . $seen[$id];
        $html = str_replace('id="' . $id . '"', 'id="' . $new_id . '"', $html);
        $html = str_replace('aria-controls="' . $id . '"', 'aria-controls="' . $new_id . '"', $html);
    }
    return $html;
}, 200, 1);

// Use the owning site's canonical Address field, not a branded domain.
// Older WPML widgets may serialize an HTTP asset URL on HTTPS origins.
$local_public_asset_scheme = static function ($url) {
    if (!is_string($url) || $url === '') return $url;
    $origin = wp_parse_url(home_url('/'));
    $resource = wp_parse_url($url);
    if (!is_array($origin) || !is_array($resource)
        || ($origin['scheme'] ?? '') !== 'https'
        || ($resource['scheme'] ?? '') !== 'http'
        || strtolower((string)($resource['host'] ?? '')) !== strtolower((string)($origin['host'] ?? ''))
        || isset($resource['port'])) return $url;
    return 'https://' . substr($url, strlen('http://'));
};
add_filter('script_loader_src', $local_public_asset_scheme, 999);
add_filter('style_loader_src', $local_public_asset_scheme, 999);

add_action('wp_enqueue_scripts', static function () {
    if (is_admin()) return;
    $l = __DIR__ . '/assets/'; $base = is_dir($l) ? plugins_url('assets/', __FILE__) : content_url('/mu-plugins/assets/'); $cf = is_file($l . 'accessibility-contract.css') ? ($l . 'accessibility-contract.css') : ((defined('WPMU_PLUGIN_DIR') ? WPMU_PLUGIN_DIR : WP_CONTENT_DIR . '/mu-plugins') . '/assets/accessibility-contract.css');
    wp_enqueue_style('mad4b-local-a11y', $base . 'accessibility-contract.css', [], is_file($cf) ? (string) filemtime($cf) : '1.0.0');
    wp_enqueue_script('mad4b-local-gallery-a11y', $base . 'accessibility-gallery.js', [], '20261028-a11y-12', true);
    wp_enqueue_script('mad4b-local-listing-a11y', $base . 'accessibility-listing.js', [], '20261031-a11y-layout-14', true);
    wp_enqueue_script('mad4b-local-swiper-a11y', $base . 'accessibility-swiper.js', [], '20261031-a11y-layout-14', true);
    wp_enqueue_script('mad4b-local-archive-a11y', $base . 'accessibility-archive.js', [], '20261101-tour-archive-no-extra-heading', true);
}, 100);
