<?php
/**
 * Plugin Name: MAD4B Central Help Center Import Route Guard
 * Description: Preserve the existing published routes of the four repaired Help Center posts on import 92.
 */

namespace Mad4b\Central\HelpCenter;

if (!defined('ABSPATH')) {
    exit;
}

function preserve_imported_help_center_route($article, $import, $matched_post) {
    if (!is_array($article) || !($import instanceof \PMXI_Import_Record) || (int) $import->id !== 92) {
        return $article;
    }

    $post_id = (int) ($article['ID'] ?? 0);
    if (!in_array($post_id, [59883, 59884, 59886, 59887], true)) {
        return $article;
    }

    if ((!class_exists('MAD4B_Site_Runtime_Context') || !MAD4B_Site_Runtime_Context::matches_option_host('mad4b_central_control_hosts', false))) {
        return $article;
    }

    $profile = \get_option('mad4b_scp_site_profile_v2', []);
    $brand = \get_option('mad4b_scp_brand_context_profile_v1', []);
    $site_uuid = is_array($profile) && !empty($profile['site_uuid'])
        ? $profile['site_uuid']
        : (is_array($brand) ? ($brand['site_uuid'] ?? '') : '');
    if ($site_uuid !== 'e5e64bca-ed62-48d2-b2b3-dff693cd702a') {
        throw new \RuntimeException('Invalid site identity for the protected Help Center import.');
    }

    if (!($matched_post instanceof \WP_Post) || (int) $matched_post->ID !== $post_id
        || $matched_post->post_type !== 'help-center' || ($article['post_type'] ?? '') !== 'help-center'
        || $matched_post->post_name === '') {
        throw new \RuntimeException('The Help Center import did not resolve the protected post route.');
    }

    $article['post_name'] = $matched_post->post_name;
    return $article;
}

\add_filter('pmxi_article_data', __NAMESPACE__ . '\preserve_imported_help_center_route', PHP_INT_MAX, 3);

function protect_published_help_center_answers($update, $post_id, $source_record, $import_id) {
    if (!$update || (int) $import_id !== 92) {
        return $update;
    }

    $curated_ids = [59846, 59847, 59848, 59849, 59850, 59851, 59888, 59889, 59890, 59891,
        59892, 59893, 59930, 59931, 59932, 59933, 59934, 59935];
    if (!in_array((int) $post_id, $curated_ids, true)
        || (!class_exists('MAD4B_Site_Runtime_Context') || !MAD4B_Site_Runtime_Context::matches_option_host('mad4b_central_control_hosts', false))) {
        return $update;
    }

    $profile = \get_option('mad4b_scp_site_profile_v2', []);
    $brand = \get_option('mad4b_scp_brand_context_profile_v1', []);
    $site_uuid = is_array($profile) && !empty($profile['site_uuid'])
        ? $profile['site_uuid']
        : (is_array($brand) ? ($brand['site_uuid'] ?? '') : '');
    if ($site_uuid !== 'e5e64bca-ed62-48d2-b2b3-dff693cd702a') {
        throw new \RuntimeException('Invalid site identity for the curated Help Center import.');
    }

    $post = \get_post((int) $post_id);
    if (!($post instanceof \WP_Post) || $post->post_type !== 'help-center') {
        throw new \RuntimeException('The curated Help Center record could not be resolved.');
    }

    return $post->post_status === 'publish' ? false : $update;
}

\add_filter('wp_all_import_is_post_to_update', __NAMESPACE__ . '\protect_published_help_center_answers', PHP_INT_MAX, 4);
