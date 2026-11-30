<?php
/** WP-CLI: wp eval-file enable-existing-accommodation-types.php [--apply=1] */
if (!defined('ABSPATH') || !defined('WP_CLI') || !WP_CLI) { return; }
$apply = isset($args[0]) && $args[0] === '--apply=1';
$taxonomy = 'property-types';
if (!taxonomy_exists($taxonomy)) { WP_CLI::warning('property-types taxonomy unavailable'); return; }
$slugs = ['hotel', 'hotels', 'resort', 'resorts', 'cruise', 'cruises', 'nile-cruise', 'nile-cruises'];
$terms = get_terms(['taxonomy'=>$taxonomy,'hide_empty'=>false]);
if (is_wp_error($terms)) { WP_CLI::error($terms->get_error_message()); return; }
$matched = 0;
foreach ($terms as $term) {
    if (!in_array($term->slug, $slugs, true)) continue;
    $matched++;
    $old = get_term_meta($term->term_id, 'mad4b_is_accommodation_v1', true);
    WP_CLI::log(sprintf('%s (%d): %s => true%s', $term->slug, $term->term_id, var_export($old, true), $apply ? ' [apply]' : ' [dry-run]'));
    if ($apply && (string)$old !== 'true') update_term_meta($term->term_id, 'mad4b_is_accommodation_v1', 'true');
}
WP_CLI::success(sprintf('Matched %d existing terms; mode=%s. No terms created.', $matched, $apply ? 'apply' : 'dry-run'));
