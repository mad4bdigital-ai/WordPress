<?php
if(!defined('ABSPATH'))exit;

/** Lab-only scoped compatibility for retired geo post search with native destination term results. */
add_filter('jet-search/ajax-search/query-args', static function ($args, $handler) {
    if ((!defined('MAD4B_COMMERCE_RUNTIME_ENABLED') || !MAD4B_COMMERCE_RUNTIME_ENABLED) || !is_array($args)) return $args;
    $post_types = array_values(array_unique(array_map('strval', (array) ($args['post_type'] ?? []))));
    if ($post_types === ['__etg_geo_terms_only__']) {
        $args['post__in'] = [0];
        return $args;
    }
    sort($post_types);
    $expected = ['attractions', 'cities', 'continents', 'countries'];
    sort($expected);
    if ($post_types !== $expected) return $args;
    // Never allow post results from legacy geo CPTs; JetSearch's independent Terms source remains active.
    $args['post__in'] = [0];
    return $args;
}, 20, 2);

// MAD4B-owned compatibility solution: jetsearch.ajax-search-context.
// Use the public filter rather than editing the vendor compatibility class.
// Runs after ordinary vendor callbacks and preserves their explicit values.
function mad4b_jetsearch_preserve_filter_context($data) {
    if (!is_array($data) || !function_exists('jet_search_ajax_handlers')) return $data;
    $handler=jet_search_ajax_handlers();
    if (!is_object($handler) || !is_callable([$handler,'get_custom_search_query_param'])) return $data;
    $key=$handler->get_custom_search_query_param();
    if (!is_string($key) || !preg_match('/^[A-Za-z0-9_-]{1,64}$/D',$key)
        || !isset($_GET[$key]) || !is_string($_GET[$key]) || strlen($_GET[$key])>8192) return $data;
    $extra=isset($data['extra_props'])?(array)$data['extra_props']:[];
    foreach ([$key,'jet_ajax_search_settings','jet_ajax_search_categories','jet_search_suggestions_settings'] as $param) {
        if (!array_key_exists($param,$extra) && isset($_GET[$param])
            && is_string($_GET[$param]) && strlen($_GET[$param])<=8192) {
            $extra[$param]=wp_unslash($_GET[$param]);
        }
    }
    $data['extra_props']=$extra;
    return $data;
}
add_filter('jet-smart-filters/filters/localized-data','mad4b_jetsearch_preserve_filter_context',20,1);
