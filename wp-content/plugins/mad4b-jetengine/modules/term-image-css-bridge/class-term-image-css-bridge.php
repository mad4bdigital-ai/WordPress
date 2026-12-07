<?php
defined('ABSPATH') || exit;

/**
 * Resolve the configured native Term Image tag during an actual term listing
 * container render. No saved settings, vendor overrides, or post-render HTML
 * rewriting. Keep the existing module ID and site-owned enablement option.
 */
final class MAD4B_JetEngine_Term_Image_CSS_Bridge_V1 {
    private static bool $booted = false;

    public static function boot(): void {
        if (self::$booted) return;
        self::$booted = true;
        add_action('elementor/frontend/container/before_render', [__CLASS__, 'render'], 90);
    }

    public static function render($element): void {
        if (!function_exists('jet_engine') || !class_exists('Elementor\\Plugin')) return;
        $plugin = \Elementor\Plugin::instance();
        if ($plugin->editor->is_edit_mode()) return;
        $document = $plugin->documents->get_current();
        if (!$document || !is_callable([$document, 'get_main_id'])
            || get_post_type($document->get_main_id()) !== 'jet-engine') return;
        $data = jet_engine()->listings->data ?? null;
        if (!$data || !is_callable([$data, 'get_current_object'])) return;
        $term = $data->get_current_object();
        if (!($term instanceof WP_Term)) return;
        $settings = $element->get_data('settings');
        if (!is_array($settings)) return;
        $tag = $settings['__dynamic__']['background_image'] ?? null;
        if (!is_string($tag) || !str_contains($tag, 'name="jet-term-image"')) return;
        $manager = $plugin->dynamic_tags;
        if (!is_callable([$manager, 'tag_text_to_tag_data']) || !is_callable([$manager, 'get_tag_data_content'])) return;
        $parsed = $manager->tag_text_to_tag_data($tag);
        $config = $parsed['settings'] ?? null;
        if (($parsed['name'] ?? '') !== 'jet-term-image' || !is_array($config)
            || ($config['taxonomy'] ?? '') !== $term->taxonomy
            || !is_string($config['meta_field'] ?? null) || $config['meta_field'] === ''
            || !is_string($parsed['id'] ?? null)) return;
        // Leave missing term media and configured fallback handling to Elementor.
        if (!get_term_meta($term->term_id, $config['meta_field'], true)) return;
        $image = $manager->get_tag_data_content($parsed['id'], $parsed['name'], $config);
        if (!is_array($image) || !is_string($image['url'] ?? null)) return;
        $url = esc_url_raw($image['url'], ['http','https']);
        if (!$url || !in_array(wp_parse_url($url, PHP_URL_SCHEME), ['http','https'], true)
            || !wp_parse_url($url, PHP_URL_HOST) || preg_match('/[\x00-\x20\x22\x27\x5c\x7f]/', $url)) return;
        // Elementor escapes the render attributes. Other styles are preserved.
        $element->add_render_attribute('_wrapper', 'style', 'background-image:url("'.$url.'");');
    }
}
