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
// Co-occurrence only nominates templates for review; it cannot prove a runtime binding.
$templates = $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(DISTINCT p.ID) FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} m ON m.post_id=p.ID
     WHERE p.post_status='publish' AND p.post_type IN ('elementor_library','jet-engine')
     AND m.meta_key='_elementor_data' AND m.meta_value LIKE %s AND m.meta_value LIKE %s",
    '%good-for%', '%excerpt%'
));
if ($wpdb->last_error || $templates === null) WP_CLI::error('template_read_failed');
echo wp_json_encode([
    'site_uuid'=>MAD4B_SCP_Site_Profile::site_uuid(), 'origin'=>untrailingslashit(home_url()),
    'environment'=>wp_get_environment_type(), 'taxonomy_registered'=>(bool)$taxonomy,
    'admin_ui'=>$taxonomy ? (bool)$taxonomy->show_ui : null,
    'publicly_queryable'=>$taxonomy ? (bool)$taxonomy->publicly_queryable : null,
    'field_definition_matches'=>count($matches), 'published_template_candidates'=>(int)$templates,
]);
