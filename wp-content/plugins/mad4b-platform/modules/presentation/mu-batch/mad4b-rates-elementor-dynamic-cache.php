<?php
/**
 * Plugin Name: MAD4B Rates — Context-Aware Elementor Render Cache
 * Description: Never reuse an Elementor document cache prepared in another tour/rate context.
 * Version: 1.2.0
 *
 * The Elementor documents here contain JetEngine's live Query 310/313,
 * company-level visibility and per-tour Accordion/Grid Listing policy.
 * Cached document trees can be written while the query has no items, which
 * silently strips the 17 children of rate container 8ab1e90 for other tours.
 * Keep Element Cache enabled everywhere else.
 */
defined('ABSPATH') || exit;

/**
 * Derive sensitive Elementor cache eligibility from the actual native
 * document metadata, not a template ID or WPML-language allowlist.
 * The lookup is request-memoized; WordPress keeps post meta in its object
 * cache and changes are re-read on the next request/editor save.
 *
 * An unknown document remains governed by Elementor's own cache rules.
 * A document referencing tour_rates must never share element HTML across
 * tours, occupants, markets, currencies or rate-selection contexts.
 */
function mad4b_rate_elementor_sensitive_document($document_id): bool {
    static $memo = [];
    $id = absint($document_id);
    if (!$id) return false;
    if (array_key_exists($id, $memo)) return $memo[$id];
    if (!get_post_type($id)) return $memo[$id] = false;
    $raw = get_post_meta($id, '_elementor_data', true);
    return $memo[$id] = is_string($raw) && stripos($raw, 'tour_rates') !== false;
}

add_filter('pre_option_elementor_element_cache_ttl', static function ($pre) {
    if (!class_exists('\Elementor\Plugin')
        || !isset(\Elementor\Plugin::$instance)
        || !is_object(\Elementor\Plugin::$instance->documents)) {
        return $pre;
    }
    $document = \Elementor\Plugin::$instance->documents->get_current();
    if (!is_object($document) || !method_exists($document, 'get_id')) {
        return $pre;
    }

    return mad4b_rate_elementor_sensitive_document((int)$document->get_id())
        ? 'disable' : $pre;
}, 30);

/**
 * Bust only Elementor rate-template CSS whenever Elementor regenerates it.
 * Browser caches otherwise retain the old incomplete rate-card rules under
 * the unchanged post-*.css URL.
 */
add_filter('style_loader_src', static function ($src, $handle) {
    if (!is_string($src)
        || !preg_match('/^elementor-post-([1-9][0-9]{0,11})$/D', (string)$handle, $match)) {
        return $src;
    }
    $id = (int)$match[1];
    if (!mad4b_rate_elementor_sensitive_document($id)) {
        return $src;
    }
    $file = WP_CONTENT_DIR . '/uploads/elementor/css/post-' . $id . '.css';
    if (!is_file($file)) {
        return $src;
    }
    $modified = filemtime($file);
    return $modified ? add_query_arg('mad4b_rate_css', (string) $modified, $src) : $src;
}, 2002, 2);
