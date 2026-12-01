<?php
defined('ABSPATH') || exit;

/**
 * Preserve JetEngine term-image dynamic backgrounds inside translated listing items.
 *
 * Elementor resolves the JetEngine tag value, but its dynamic CSS output can be
 * absent for translated WP_Term objects. This bridge writes the resolved URL on
 * the matching element as an inline background-image declaration.
 */
final class MAD4B_JetEngine_Term_Image_CSS_Bridge_V1 {
    private const FILTER = 'jet-engine/listings/frontend/listing-item-content';
    private static array $element_map_cache = [];

    public static function boot(): void {
        // Register unconditionally: JetEngine may finish booting after this module.
        add_filter(self::FILTER, [__CLASS__, 'filter_listing_item_content'], 999, 3);
    }

    public static function filter_listing_item_content($content, $listing_id, $object) {
        if (!class_exists('Jet_Engine_Tools') || !is_string($content) || '' === $content || !($object instanceof WP_Term)) {
            return $content;
        }

        $element_map = self::get_term_image_elements((int) $listing_id, (string) $object->taxonomy);
        if (!$element_map) {
            return $content;
        }

        foreach ($element_map as $element_id => $meta_field) {
            $meta_value = get_term_meta((int) $object->term_id, $meta_field, true);
            if ('' === $meta_value || null === $meta_value || false === $meta_value) {
                continue;
            }

            $image_data = Jet_Engine_Tools::get_attachment_image_data_array($meta_value);
            $image_url = is_array($image_data) ? (string) ($image_data['url'] ?? '') : '';
            if ('' === $image_url && is_numeric($meta_value)) {
                $image_url = (string) wp_get_attachment_url((int) $meta_value);
            }
            if ('' === $image_url && is_string($meta_value) && filter_var($meta_value, FILTER_VALIDATE_URL)) {
                $image_url = $meta_value;
            }
            if ('' === $image_url) {
                continue;
            }

            $content = self::inject_inline_background($content, (string) $element_id, $image_url);
        }

        return $content;
    }

    /** Extract element ID => term meta field from JetEngine term-image CSS tags. */
    public static function extract_term_image_elements(array $data, string $taxonomy): array {
        $out = [];
        self::walk_element_data($data, $taxonomy, $out);
        return $out;
    }

    private static function walk_element_data(array $node, string $taxonomy, array &$out): void {
        if (isset($node['id'], $node['settings']) && is_array($node['settings'])) {
            $dynamic = $node['settings']['__dynamic__'] ?? [];
            $tag = is_array($dynamic) ? (string) ($dynamic['background_image'] ?? '') : '';
            if ('' !== $tag && false !== strpos($tag, 'jet-term-image')
                && preg_match('/name="jet-term-image"[^]]*settings="([^"]+)"/i', $tag, $matches)) {
                $settings_json = rawurldecode(html_entity_decode($matches[1], ENT_QUOTES, 'UTF-8'));
                $settings = json_decode($settings_json, true);
                if (is_array($settings)
                    && (string) ($settings['taxonomy'] ?? '') === $taxonomy
                    && !empty($settings['meta_field'])) {
                    $out[(string) $node['id']] = sanitize_key((string) $settings['meta_field']);
                }
            }
        }

        foreach ($node as $value) {
            if (is_array($value)) {
                self::walk_element_data($value, $taxonomy, $out);
            }
        }
    }

    private static function get_term_image_elements(int $listing_id, string $taxonomy): array {
        $cache_key = $listing_id . ':' . $taxonomy;
        if (array_key_exists($cache_key, self::$element_map_cache)) {
            return self::$element_map_cache[$cache_key];
        }

        $raw = get_post_meta($listing_id, '_elementor_data', true);
        $data = is_string($raw) ? json_decode($raw, true) : null;
        self::$element_map_cache[$cache_key] = is_array($data)
            ? self::extract_term_image_elements($data, $taxonomy)
            : [];

        return self::$element_map_cache[$cache_key];
    }

    /** Add/replace only the background-image declaration on the target element. */
    public static function inject_inline_background(string $html, string $element_id, string $image_url): string {
        $element_id = preg_quote($element_id, '/');
        $pattern = '/(<[a-z][a-z0-9:-]*\b[^>]*\bdata-id=("|\')' . $element_id . '\2[^>]*)(>)/i';
        $safe_url = esc_url($image_url);
        if ('' === $safe_url) {
            return $html;
        }

        $updated = preg_replace_callback($pattern, static function ($matches) use ($safe_url) {
            $opening = $matches[1];
            $background = 'background-image:url("' . $safe_url . '") !important;';

            if (preg_match('/\bstyle=("|\')(.*?)\1/i', $opening, $style_match)) {
                $style = html_entity_decode($style_match[2], ENT_QUOTES, 'UTF-8');
                $style = preg_replace('/(?:^|;)\s*background-image\s*:[^;]*(?:;|$)/i', ';', $style);
                $style = trim((string) $style);
                if ('' !== $style && ';' !== substr($style, -1)) {
                    $style .= ';';
                }
                $replacement = 'style="' . esc_attr($style . $background) . '"';
                $opening = preg_replace('/\bstyle=("|\')(.*?)\1/i', $replacement, $opening, 1);
            } else {
                $opening .= ' style="' . esc_attr($background) . '"';
            }

            if (false === strpos($opening, 'data-mad4b-term-image-css=')) {
                $opening .= ' data-mad4b-term-image-css="1"';
            }

            return $opening . $matches[3];
        }, $html, 1);

        return is_string($updated) ? $updated : $html;
    }
}
