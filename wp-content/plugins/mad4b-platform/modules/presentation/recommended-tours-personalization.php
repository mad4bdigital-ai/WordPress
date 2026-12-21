<?php
/**
 * Minimal native-first personalization glue for JetEngine Data Stores
 * (`recently_viewed_tours`, `favourites`), visitor search intent,
 * and Query `recommended_tours_for_you`.
 * Enforces `service-activation` policy per tenant. No raw IPs stored.
 */
if (!defined('ABSPATH')) {
    return;
}

if (!function_exists('mad4b_visitor_ip_hash')) {
    function mad4b_visitor_ip_hash(): string {
        $ip = '';
        if (!empty($_SERVER['HTTP_CF_CONNECTING_IP'])) {
            $ip = (string) $_SERVER['HTTP_CF_CONNECTING_IP'];
        } elseif (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            $parts = explode(',', (string) $_SERVER['HTTP_X_FORWARDED_FOR']);
            $ip = trim($parts[0]);
        } elseif (!empty($_SERVER['REMOTE_ADDR'])) {
            $ip = (string) $_SERVER['REMOTE_ADDR'];
        }
        $ip = filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '';
        if ($ip === '') {
            return '';
        }
        return substr(hash_hmac('sha256', $ip, wp_salt('auth')), 0, 16);
    }
}

if (!function_exists('mad4b_rv_ip_transient_key')) {
    function mad4b_rv_ip_transient_key(): string {
        $h = mad4b_visitor_ip_hash();
        return $h !== '' ? 'mad4b_rv_ip_' . $h : '';
    }
}

if (!function_exists('mad4b_rs_ip_transient_key')) {
    function mad4b_rs_ip_transient_key(): string {
        $h = mad4b_visitor_ip_hash();
        return $h !== '' ? 'mad4b_rs_ip_' . $h : '';
    }
}

if (!function_exists('mad4b_read_recent_searches')) {
    function mad4b_read_recent_searches(): array {
        $terms = [];
        if (!empty($_COOKIE['mad4b_rv_search'])) {
            $decoded = json_decode(wp_unslash((string) $_COOKIE['mad4b_rv_search']), true);
            if (is_array($decoded)) {
                $terms = $decoded;
            }
        }
        if (!$terms) {
            $key = mad4b_rs_ip_transient_key();
            $cached = $key !== '' ? get_transient($key) : [];
            if (is_array($cached)) {
                $terms = $cached;
            }
        }
        $clean = [];
        foreach ($terms as $t) {
            $t = trim(sanitize_text_field((string) $t));
            if (mb_strlen($t) >= 2 && mb_strlen($t) <= 60 && !in_array(mb_strtolower($t), array_map('mb_strtolower', $clean), true)) {
                $clean[] = $t;
            }
            if (count($clean) >= 5) {
                break;
            }
        }
        return $clean;
    }
}

if (!function_exists('mad4b_extract_search_term')) {
    function mad4b_extract_search_term(): string {
        $candidates = [];
        if (isset($_GET['s'])) {
            $candidates[] = (string) wp_unslash($_GET['s']);
        }
        if (isset($_GET['_s'])) {
            $candidates[] = (string) wp_unslash($_GET['_s']);
        }
        if (isset($_GET['search'])) {
            $candidates[] = (string) wp_unslash($_GET['search']);
        }
        // JetSmartFilters search parameter format: `_s` or `settings[query]`
        if (!empty($_REQUEST['query']) && is_array($_REQUEST['query']) && !empty($_REQUEST['query']['s'])) {
            $candidates[] = (string) wp_unslash($_REQUEST['query']['s']);
        }
        foreach ($candidates as $raw) {
            $t = trim(sanitize_text_field($raw));
            $t = preg_replace('/\s+/', ' ', $t);
            if (is_string($t) && mb_strlen($t) >= 2 && mb_strlen($t) <= 60) {
                return $t;
            }
        }
        return '';
    }
}

if (!function_exists('mad4b_record_search_term')) {
    function mad4b_record_search_term(string $term): void {
        $term = trim(sanitize_text_field($term));
        if (mb_strlen($term) < 2 || mb_strlen($term) > 60) {
            return;
        }
        $existing = mad4b_read_recent_searches();
        $lower = mb_strtolower($term);
        $list = array_values(array_filter($existing, static fn($x) => mb_strtolower($x) !== $lower));
        array_unshift($list, $term);
        $list = array_slice($list, 0, 5);

        $key = mad4b_rs_ip_transient_key();
        if ($key !== '') {
            set_transient($key, $list, 6 * HOUR_IN_SECONDS);
        }
        if (!headers_sent()) {
            setcookie('mad4b_rv_search', wp_json_encode($list, JSON_UNESCAPED_UNICODE), [
                'expires'  => time() + 7 * DAY_IN_SECONDS,
                'path'     => '/',
                'secure'   => is_ssl(),
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }
    }
}

if (!function_exists('mad4b_je_read_store_ids')) {
    function mad4b_je_read_store_ids(string $slug): array {
        if (!function_exists('jet_engine') || !jet_engine()->modules->is_module_active('data-stores')) {
            return [];
        }
        $mod = jet_engine()->modules->get_module('data-stores');
        if (!$mod || empty($mod->instance->stores)) {
            return [];
        }
        $store = $mod->instance->stores->get_store($slug);
        if (!$store || !method_exists($store, 'get_store')) {
            return [];
        }
        $raw = $store->get_store();
        if (!is_array($raw)) {
            return [];
        }
        $ids = [];
        foreach ($raw as $id) {
            $id = (int) $id;
            if ($id > 0 && !in_array($id, $ids, true)) {
                $ids[] = $id;
            }
        }
        return $ids;
    }
}

if (!function_exists('mad4b_tour_service_allowed_ids')) {
    function mad4b_tour_service_allowed_ids(array $ids): array {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (!$ids) {
            return [];
        }
        $args = [
            'post_type'              => 'tours-and-activities',
            'post_status'            => 'publish',
            'post__in'               => $ids,
            'orderby'                => 'post__in',
            'posts_per_page'         => count($ids),
            'fields'                 => 'ids',
            'no_found_rows'          => true,
            'update_post_term_cache' => false,
            'meta_query'             => [
                'relation' => 'AND',
                [
                    'key'     => 'tour_public_status',
                    'value'   => '0',
                    'compare' => '!=',
                    'type'    => 'NUMERIC',
                ],
                [
                    'key'     => 'tour_mode',
                    'value'   => 'extra_trip',
                    'compare' => '!=',
                    'type'    => 'CHAR',
                ],
            ],
        ];
        $opts = get_option('service-activation', []);
        if (is_array($opts) && !empty($opts['operating_country_ids']) && is_array($opts['operating_country_ids'])) {
            $country_ids = array_values(array_filter(array_map('intval', $opts['operating_country_ids'])));
            if ($country_ids) {
                $args['tax_query'] = [[
                    'taxonomy'         => 'destinations',
                    'field'            => 'term_id',
                    'terms'            => $country_ids,
                    'operator'         => 'IN',
                    'include_children' => true,
                ]];
            }
        }
        $q = new WP_Query($args);
        return array_map('intval', (array) $q->posts);
    }
}

if (!function_exists('mad4b_search_matched_tour_ids')) {
    function mad4b_search_matched_tour_ids(array $terms, array $exclude_ids, int $need): array {
        if ($need <= 0 || !$terms) {
            return [];
        }
        $found = [];
        foreach ($terms as $kw) {
            $left = $need - count($found);
            if ($left <= 0) {
                break;
            }
            $q = new WP_Query([
                'post_type'      => 'tours-and-activities',
                'post_status'    => 'publish',
                's'              => $kw,
                'post__not_in'   => array_values(array_unique(array_merge($exclude_ids, $found))),
                'posts_per_page' => $left,
                'fields'         => 'ids',
                'no_found_rows'  => true,
                'meta_query'     => [
                    'relation' => 'AND',
                    ['key' => 'tour_public_status', 'value' => '0', 'compare' => '!=', 'type' => 'NUMERIC'],
                    ['key' => 'tour_mode', 'value' => 'extra_trip', 'compare' => '!=', 'type' => 'CHAR'],
                ],
            ]);
            foreach (mad4b_tour_service_allowed_ids((array) $q->posts) as $id) {
                if (!in_array($id, $found, true)) {
                    $found[] = $id;
                }
                if (count($found) >= $need) {
                    break;
                }
            }
        }
        return $found;
    }
}

// Record hashed-IP recently-viewed fallback on single tour view + search intent on page/filter requests.
add_action('template_redirect', static function () {
    if (is_admin() || wp_doing_cron()) {
        return;
    }
    $term = mad4b_extract_search_term();
    if ($term !== '') {
        mad4b_record_search_term($term);
    }
    if (wp_doing_ajax() || !is_singular('tours-and-activities')) {
        return;
    }
    $post_id = (int) get_queried_object_id();
    if ($post_id <= 0) {
        return;
    }
    $key = mad4b_rv_ip_transient_key();
    if ($key === '') {
        return;
    }
    $list = get_transient($key);
    $list = is_array($list) ? array_map('intval', $list) : [];
    $list = array_values(array_diff($list, [$post_id]));
    array_unshift($list, $post_id);
    $list = array_slice($list, 0, 12);
    set_transient($key, $list, 6 * HOUR_IN_SECONDS);
}, 20);

// Capture JetSmartFilters AJAX search queries too.
add_action('init', static function () {
    if (!wp_doing_ajax()) {
        return;
    }
    $action = isset($_REQUEST['action']) ? (string) $_REQUEST['action'] : '';
    if (strpos($action, 'jet_smart_filters') === false) {
        return;
    }
    $term = mad4b_extract_search_term();
    if ($term !== '') {
        mad4b_record_search_term($term);
    }
}, 25);

add_filter('jet-engine/query-builder/query/items', static function ($items, $query) {
    if (!is_object($query) || (is_admin() && !wp_doing_ajax())) {
        return $items;
    }
    $slug = (string) ($query->query_id ?? '');
    if ($slug !== 'recommended_tours_for_you') {
        return $items;
    }
    if (function_exists('service_visible_in_current_page') && !service_visible_in_current_page('tours')) {
        return [];
    }

    $limit = 8;
    $ordered = [];

    // 1. Recently Viewed: native JetEngine store first, hashed-IP transient fallback.
    $recent = array_reverse(mad4b_je_read_store_ids('recently_viewed_tours'));
    if (!$recent) {
        $key = mad4b_rv_ip_transient_key();
        $ip_list = $key !== '' ? get_transient($key) : [];
        if (is_array($ip_list)) {
            $recent = array_map('intval', $ip_list);
        }
    }
    foreach (mad4b_tour_service_allowed_ids($recent) as $id) {
        if (!in_array($id, $ordered, true)) {
            $ordered[] = $id;
        }
        if (count($ordered) >= $limit) {
            break;
        }
    }

    // 2. Favorite-based recommendations (same destination / tour-type).
    $favs = mad4b_je_read_store_ids('favourites');
    if (count($ordered) < $limit && $favs) {
        $dest_terms = [];
        $type_terms = [];
        foreach (array_slice($favs, 0, 6) as $fid) {
            if (get_post_type($fid) !== 'tours-and-activities') {
                continue;
            }
            $dt = wp_get_post_terms($fid, 'destinations', ['fields' => 'ids']);
            if (is_array($dt)) {
                $dest_terms = array_merge($dest_terms, $dt);
            }
            $tt = wp_get_post_terms($fid, 'tour-types', ['fields' => 'ids']);
            if (is_array($tt)) {
                $type_terms = array_merge($type_terms, $tt);
            }
        }
        $tax_query = ['relation' => 'OR'];
        if ($dest_terms) {
            $tax_query[] = ['taxonomy' => 'destinations', 'field' => 'term_id', 'terms' => array_unique(array_map('intval', $dest_terms))];
        }
        if ($type_terms) {
            $tax_query[] = ['taxonomy' => 'tour-types', 'field' => 'term_id', 'terms' => array_unique(array_map('intval', $type_terms))];
        }
        if (count($tax_query) > 1) {
            $sim_q = new WP_Query([
                'post_type'      => 'tours-and-activities',
                'post_status'    => 'publish',
                'post__not_in'   => array_values(array_unique(array_merge($ordered, $favs))),
                'posts_per_page' => $limit - count($ordered),
                'fields'         => 'ids',
                'no_found_rows'  => true,
                'tax_query'      => $tax_query,
                'meta_query'     => [
                    'relation' => 'AND',
                    ['key' => 'tour_public_status', 'value' => '0', 'compare' => '!=', 'type' => 'NUMERIC'],
                    ['key' => 'tour_mode', 'value' => 'extra_trip', 'compare' => '!=', 'type' => 'CHAR'],
                ],
            ]);
            foreach (mad4b_tour_service_allowed_ids((array) $sim_q->posts) as $id) {
                if (!in_array($id, $ordered, true)) {
                    $ordered[] = $id;
                }
                if (count($ordered) >= $limit) {
                    break;
                }
            }
        }
    }

    // 3. Search-matched tours from visitor's recent searches (cookie or hashed-IP fallback).
    if (count($ordered) < $limit) {
        $searches = mad4b_read_recent_searches();
        if ($searches) {
            $matched = mad4b_search_matched_tour_ids($searches, array_merge($ordered, $favs), $limit - count($ordered));
            foreach ($matched as $id) {
                if (!in_array($id, $ordered, true)) {
                    $ordered[] = $id;
                }
                if (count($ordered) >= $limit) {
                    break;
                }
            }
        }
    }

    // 4. Fallback: active featured tours (keeps section useful for brand-new visitors).
    if (count($ordered) < $limit && is_array($items)) {
        foreach ($items as $item) {
            $id = $item instanceof WP_Post ? (int) $item->ID : (is_object($item) && isset($item->ID) ? (int) $item->ID : 0);
            if ($id > 0 && !in_array($id, $ordered, true)) {
                $ordered[] = $id;
            }
            if (count($ordered) >= $limit) {
                break;
            }
        }
    }

    if (!$ordered) {
        return [];
    }

    return get_posts([
        'post_type'      => 'tours-and-activities',
        'post_status'    => 'publish',
        'post__in'       => array_slice($ordered, 0, $limit),
        'orderby'        => 'post__in',
        'posts_per_page' => $limit,
    ]);
}, 1400, 2);
