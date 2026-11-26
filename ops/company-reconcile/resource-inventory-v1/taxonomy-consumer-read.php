<?php
/** Read-only evidence for the good-for.excerpt staging acceptance case. */
global $wpdb;
$taxonomy = get_taxonomy('good-for');
$definitions = $wpdb->get_col($wpdb->prepare(
    "SELECT meta_fields FROM {$wpdb->prefix}jet_taxonomies WHERE slug=%s", 'good-for'
));
if ($wpdb->last_error || count($definitions) !== 1) WP_CLI::error('taxonomy_definition_unresolved');
$fields = maybe_unserialize($definitions[0]);
if (is_string($fields)) $fields = json_decode($fields, true);
if (!is_array($fields)) WP_CLI::error('taxonomy_fields_unresolved');
$matches = array_filter($fields, static function ($field) {
    return ($field['name'] ?? null) === 'excerpt';
});
// Preserve relative order and every stored attribute of the sibling definitions.
$siblings = array_values(array_diff_key($fields, $matches));
$value_rows = $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$wpdb->termmeta} m
     WHERE m.meta_key = %s AND EXISTS (
        SELECT 1 FROM {$wpdb->term_taxonomy} t
        WHERE t.term_id = m.term_id AND t.taxonomy = %s)",
    'excerpt', 'good-for'
));
if ($wpdb->last_error || $value_rows === null) WP_CLI::error('term_value_read_failed');
// Co-occurrence only nominates templates for review; it cannot prove a runtime binding.
$templates = $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(DISTINCT p.ID) FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} m ON m.post_id=p.ID
     WHERE p.post_status='publish' AND p.post_type IN ('elementor_library','jet-engine')
     AND m.meta_key='_elementor_data' AND m.meta_value LIKE %s AND m.meta_value LIKE %s",
    '%good-for%', '%excerpt%'
));
if ($wpdb->last_error || $templates === null) WP_CLI::error('template_read_failed');
$query_count = null;
$query_candidates = null;
if (class_exists('Jet_Engine\Query_Builder\Manager')) {
    $manager = \Jet_Engine\Query_Builder\Manager::instance();
    if (isset($manager->data) && is_callable([$manager->data,'get_items'])) {
        $items = $manager->data->get_items();
        if (is_array($items)) {
            $query_count = count($items);
            $query_candidates = 0;
            foreach ($items as $item) {
                $args = $item['args'] ?? null;
                if (!is_string($args) && !is_array($args)) {
                    $query_candidates = null;
                    break;
                }
                $text = is_array($args) ? wp_json_encode($args) : $args;
                if (stripos($text,'good-for') !== false && stripos($text,'excerpt') !== false) ++$query_candidates;
            }
        }
    }
}
$terms = get_terms(['taxonomy'=>'good-for','hide_empty'=>true,'number'=>1,'orderby'=>'term_id']);
$link = !is_wp_error($terms) && $terms ? get_term_link($terms[0]) : null;
// Compare the loaded implementation, including overrides on the taxonomy subclass.
$data = jet_engine()->taxonomies->data;
$methods = [];
foreach (['set_request', 'get_item_for_edit', 'edit_item', 'sanitize_item_request',
          'sanitize_item_from_request', 'before_item_update', 'update_item_in_db',
          'after_item_update'] as $method) {
    $reflection = new ReflectionMethod($data, $method);
    $lines = file($reflection->getFileName());
    if ($lines === false) WP_CLI::error('taxonomy_provider_source_unreadable');
    $methods[$method] = hash('sha256', implode('', array_slice($lines,
        $reflection->getStartLine() - 1, $reflection->getEndLine() - $reflection->getStartLine() + 1)));
}
echo wp_json_encode([
    'provider_version'=>get_file_data(WP_PLUGIN_DIR.'/jet-engine/jet-engine.php',['version'=>'Version'])['version'],
    'taxonomy_method_sha256'=>$methods,
    'sibling_count'=>count($siblings),
    'sibling_definition_sha256'=>hash('sha256', serialize($siblings)),
    'stored_value_rows'=>(int)$value_rows,
    'nonempty_term_url'=>is_string($link) ? $link : null,
    'query_count'=>$query_count, 'query_argument_candidates'=>$query_candidates,
    'site_uuid'=>MAD4B_SCP_Site_Profile::site_uuid(), 'origin'=>untrailingslashit(home_url()),
    'environment'=>wp_get_environment_type(), 'taxonomy_registered'=>(bool)$taxonomy,
    'admin_ui'=>$taxonomy ? (bool)$taxonomy->show_ui : null,
    'publicly_queryable'=>$taxonomy ? (bool)$taxonomy->publicly_queryable : null,
    'field_definition_matches'=>count($matches), 'published_template_candidates'=>(int)$templates,
]);
