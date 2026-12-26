<?php
/** Require a real local image before destination term queries paginate homepage listings. */
if (!function_exists('mad4b_home_image_eligible_ids')) {
function mad4b_home_image_eligible_ids() {
    $cached = wp_cache_get('destination_image_ids_v2', 'mad4b_home');
    if (is_array($cached)) return $cached;
    global $wpdb;
    $rows = $wpdb->get_results($wpdb->prepare("SELECT term_id, meta_value FROM {$wpdb->termmeta} WHERE meta_key = %s AND meta_value <> ''", 'featured_image'));
    $upload = wp_get_upload_dir();
    $baseurl = rtrim($upload['baseurl'], '/');
    $basedir = rtrim($upload['basedir'], '/');
    $ids = array();
    foreach ($rows as $row) {
        $v = trim((string) $row->meta_value);
        $file = '';
        if (ctype_digit($v) && (int) $v > 0) {
            if (get_post_type((int) $v) !== 'attachment' || !wp_attachment_is_image((int) $v)) continue;
            $file = get_attached_file((int) $v);
        } elseif (filter_var($v, FILTER_VALIDATE_URL)) {
            $parts = wp_parse_url($v);
            $baseparts = wp_parse_url($baseurl);
            if (empty($parts['host']) || strcasecmp($parts['host'], $baseparts['host'] ?? '') !== 0) continue;
            $path = rawurldecode($parts['path'] ?? '');
            $basepath = rtrim(rawurldecode($baseparts['path'] ?? ''), '/');
            if (strpos($path, $basepath . '/') !== 0) continue;
            $relative = substr($path, strlen($basepath) + 1);
            if (strpos($relative, '..') !== false || !preg_match('/\.(?:jpe?g|png|webp|avif|gif)$/i', $relative)) continue;
            $file = $basedir . '/' . $relative;
        }
        if ($file && is_file($file) && filesize($file) > 0) $ids[] = (int) $row->term_id;
    }
    $ids = array_values(array_unique($ids));
    wp_cache_set('destination_image_ids_v2', $ids, 'mad4b_home', 300);
    return $ids;
}}
add_action('pre_get_terms', static function ($query) {
    // Do not call the global is_tax() conditional from pre_get_terms: it resolves
    // the queried term through get_term_by() -> get_terms(), recursively firing
    // this same hook until PHP exhausts memory on destination archives.
    $main_query = $GLOBALS['wp_the_query'] ?? null;
    $is_front_page = $main_query instanceof WP_Query && !empty($main_query->is_front_page);
    $main_taxonomies = $main_query instanceof WP_Query
        ? (array) ($main_query->query_vars['taxonomy'] ?? [])
        : [];
    $is_destination_archive = $main_query instanceof WP_Query
        && !empty($main_query->is_tax)
        && in_array('destinations', $main_taxonomies, true);
    $is_ajax = function_exists('wp_doing_ajax') ? wp_doing_ajax() : (defined('DOING_AJAX') && DOING_AJAX);
    if (is_admin() || !($is_front_page || $is_destination_archive || $is_ajax)) return;
    if (!in_array('destinations', (array) ($query->query_vars['taxonomy'] ?? []), true)) return;
    $mq = (array) ($query->query_vars['meta_query'] ?? []);
    foreach ($mq as $clause) if (is_array($clause) && ($clause['key'] ?? '') === 'featured_image') return;
    $ids = mad4b_home_image_eligible_ids();
    $existing = $query->query_vars['include'] ?? array();
    if ($existing) $ids = array_values(array_intersect($ids, array_map('intval', (array) $existing)));
    $query->query_vars['include'] = $ids ?: array(0);
}, 30);
