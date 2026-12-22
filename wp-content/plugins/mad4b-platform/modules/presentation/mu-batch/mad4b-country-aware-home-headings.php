<?php
/**
 * Render country-aware Elementor homepage headings and hide the Featured Destinations
 * header template (24271 / 8b75aa1 / e4eac5b) when fewer than two featured countries are active.
 */
if (!function_exists('mad4b_active_featured_countries')) {
    function mad4b_active_featured_countries(): array {
        static $cache = [];
        $lang = (string)apply_filters('wpml_current_language', '');
        $key = (string)get_current_blog_id() . ':' . $lang;
        if (array_key_exists($key, $cache)) return $cache[$key];
        $terms = get_terms([
            'taxonomy' => 'destinations',
            'hide_empty' => false,
            'meta_query' => [
                'relation' => 'AND',
                ['key' => 'destination_type', 'value' => 'country'],
                ['key' => 'destination_public_status', 'value' => '1'],
            ],
        ]);
        if (is_wp_error($terms)) return $cache[$key] = [];
        return $cache[$key] = array_values(array_filter($terms, static function ($term): bool {
            return in_array((string)get_term_meta($term->term_id, 'is_featured', true), ['1', 'true'], true)
                && (string)get_term_meta($term->term_id, 'featured_image', true) !== '';
        }));
    }
}

add_filter('elementor/frontend/container/should_render', static function ($should_render, $element) {
    if (!$should_render || !is_front_page()) return $should_render;
    if ($element->get_id() !== '8b75aa1') return $should_render;
    return count(mad4b_active_featured_countries()) >= 2;
}, 20, 2);

add_filter('elementor/frontend/widget/should_render', static function ($should_render, $element) {
    if (!$should_render || !is_front_page()) return $should_render;
    if ($element->get_id() !== 'e4eac5b') return $should_render;
    return count(mad4b_active_featured_countries()) >= 2;
}, 20, 2);

add_filter('elementor/widget/render_content', static function ($html, $widget) {
    if (!is_front_page() || $widget->get_name() !== 'heading') return $html;
    $id = $widget->get_id();
    if (!in_array($id, ['2215bc5', '1bafca1', 'c9c6162'], true)) return $html;
    $active = mad4b_active_featured_countries();
    $country = count($active) === 1 ? $active[0]->name : '';
    $titles = [
        '2215bc5' => $country ? 'Top Cities to Visit in ' . $country : 'Top Cities to Visit',
        '1bafca1' => $country ? 'Top Attractions in ' . $country : 'Top Attractions',
        'c9c6162' => $country ? 'Wonderful Locations in ' . $country : 'Wonderful Locations Across Our Destinations',
    ];
    $title = esc_html($titles[$id]);
    return preg_replace('~(<h[1-6]\b[^>]*class="[^"]*elementor-heading-title[^"]*"[^>]*>).*?(</h[1-6]>)~is', '$1' . $title . '$2', $html, 1);
}, 30, 2);

add_filter('elementor/frontend/the_content', static function ($content) {
    if (!is_front_page()) return $content;
    $active = mad4b_active_featured_countries();
    $country = count($active) === 1 ? $active[0]->name : '';
    $titles = [
        '2215bc5' => $country ? 'Top Cities to Visit in ' . $country : 'Top Cities to Visit',
        '1bafca1' => $country ? 'Top Attractions in ' . $country : 'Top Attractions',
        'c9c6162' => $country ? 'Wonderful Locations in ' . $country : 'Wonderful Locations Across Our Destinations',
    ];
    foreach ($titles as $id => $title) {
        $pattern = '~(\bdata-id="' . preg_quote($id, '~') . '"[^>]*>\s*<h[1-6]\b[^>]*>).*?(</h[1-6]>)~is';
        $content = preg_replace($pattern, '$1' . esc_html($title) . '$2', $content, 1);
    }
    return $content;
}, 99);
