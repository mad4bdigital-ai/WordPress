<?php
/**
 * Plugin Name: MAD4B Web Enrichment Fetcher v1
 * Description: Safe HTTPS non-blocking enrichment fetcher for GAP-DATA-001 (publishes matched amenities and sideloaded images directly without copyright-review blocking; prices remain hints only).
 * Version: 1.11.0
 */
if (!defined('ABSPATH')) { exit; }
if (!class_exists('MAD4B_Web_Enrichment_Fetcher_V1', false)) {
    final class MAD4B_Web_Enrichment_Fetcher_V1 {
        const VERSION = '1.11.0';
        const TTL_OPT = 'mad4b_scp_direct_price_ttl_days_v1';
        const DEFAULT_PRICE_TTL_DAYS = 7;
        const SOURCE_OVERRIDE_META = '_mad4b_direct_price_source_override_v1';
        const EXPIRES_META = '_mad4b_direct_price_expires_at_v1';
        const LIFECYCLE_META = '_mad4b_direct_price_lifecycle_v1';
        const PRICE_MAP_FILTER = 'mad4b_scp_direct_price_field_map';
        const RESOLVERS_FILTER = 'mad4b_scp_live_field_resolvers';
        const AUTO_RESEARCH_HOOK = 'mad4b_scp_missing_data_detected';
        const VEH_CAP_META = '_mad4b_vehicle_capacities_web_ref_v1';
        const MAPS_META = '_mad4b_maps_disambiguation_v1';
        const JOBS_OPT = 'mad4b_scp_enrichment_jobs_v1';
        const REST_NS  = 'mad4b-scp/v1';

        private static function is_safe_url(string $url): bool {
            $p = wp_parse_url($url);
            if (!is_array($p)) { return false; }
            $scheme = strtolower((string) ($p['scheme'] ?? ''));
            if ($scheme !== 'https' && $scheme !== 'http') { return false; }
            $host = strtolower((string) ($p['host'] ?? ''));
            if ($host === '' || $host === 'localhost' || substr($host, -6) === '.local') { return false; }
            if (filter_var($host, FILTER_VALIDATE_IP)) {
                return (bool) filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
            }
            return true;
        }

        private static function amenity_keyword_map(): array {
            return [
                'free-wifi' => ['free wifi', 'free wi-fi', 'complimentary wi-fi', 'complimentary wifi', 'wi-fi', 'wifi', 'wireless internet'],
                'outdoor-swimming-pool' => ['outdoor swimming pool', 'outdoor pool', 'heated outdoor pool'],
                'swimming-pool' => ['swimming pool', 'rooftop pool', 'sundeck pool', 'pool'],
                'rooftop-pool' => ['rooftop pool', 'sky pool'],
                'spa' => ['spa', 'wellness center', 'wellness centre', 'hammam'],
                'sauna' => ['sauna'], 'massage-room' => ['massage'],
                'gym' => ['fitness center', 'fitness centre', 'gym', 'health club', 'fitness equipment'],
                'restaurant' => ['restaurant', 'dining room', 'fine dining'],
                'bar-lounge' => ['lounge bar', 'pool bar', 'sun deck bar', 'lounge', 'cocktail'],
                'room-service' => ['room service', '24-hour room service', 'in-suite dining'],
                '24-hour-front-desk' => ['24-hour front desk', '24-hour reception', 'front office available 24', '24/7 front office'],
                'concierge-service' => ['concierge'],
                'airport-shuttle' => ['airport shuttle', 'airport transfer'],
                'shuttle-service' => ['shuttle service'],
                'free-parking' => ['free parking', 'free private parking'],
                'private-parking' => ['private parking'], 'valet-parking' => ['valet parking'], 'parking' => ['parking'],
                'family-rooms' => ['family rooms', 'family room'],
                'non-smoking-rooms' => ['non-smoking rooms', 'non-smoking'],
                'air-conditioning' => ['air conditioning', 'air-conditioned', 'climate control'],
                'private-bathroom' => ['private bathroom', 'en-suite', 'private bath', 'private w/c'],
                'elevator' => ['elevator', 'lift'],
                'executive-lounge' => ['executive lounge', 'club lounge'],
                'conference-room' => ['conference room', 'meeting room', 'meeting space', 'banquet'],
                'business-services' => ['business center', 'business centre'],
                'laundry-service-on-site' => ['laundry'], 'dry-cleaning' => ['dry cleaning'], 'ironing-service' => ['ironing'],
                'luggage-storage' => ['luggage storage'], 'atm' => ['atm', 'cash machine'],
                'gift-shop' => ['gift shop', 'souvenir shop', 'bazaar', 'jewelry shop'], 'doctor-on-call' => ['doctor on call', 'doctor available'],
                'nile-view' => ['nile view', 'nile river view'], 'river-view' => ['river view'],
                'sundeck' => ['sun deck', 'sundeck'], 'full-board' => ['full board', 'fb basis'],
                'accessible-rooms-available' => ['wheelchair accessible', 'accessible rooms'],
                'keycard-entry-system' => ['key card access', 'keycard', 'electronic door locks'], 'smoke-detector' => ['smoke alarm', 'smoke detector'],
                'fire-extinguisher' => ['fire extinguisher'], 'cctv-in-public-areas' => ['cctv'], 'security-personnel' => ['24-hour security'],
            ];
        }

        private static function resolve_url(string $base, string $rel): string {
            $rel = trim($rel);
            if ($rel === '' || strpos($rel, 'data:') === 0) { return ''; }
            if (preg_match('/^https?:\/\//i', $rel)) { return $rel; }
            if (strpos($rel, '//') === 0) { return 'https:' . $rel; }
            $p = wp_parse_url($base);
            if (empty($p['scheme']) || empty($p['host'])) { return ''; }
            if (strpos($rel, '/') === 0) { return $p['scheme'] . '://' . $p['host'] . $rel; } $dir = isset($p['path']) ? rtrim(dirname($p['path']), '/') : ''; return $p['scheme'] . '://' . $p['host'] . ($dir !== '' && $dir !== '.' ? $dir : '') . '/' . ltrim($rel, '/');
        }

        private static function is_candidate_photo(string $url): bool {
            if ($url === '' || !preg_match('/^https?:\/\//i', $url)) { return false; }
            if (preg_match('/(logo|icon|sprite|avatar|badge|pixel|favicon|placeholder|svg|flag)(\b|[._-])/i', $url)) { return false; }
            return (bool) preg_match('/\.(jpe?g|png|webp)(\?|$)/i', $url);
        }

        public static function fetch_and_extract(string $url): array {
            if (!self::is_safe_url($url)) { return ['url' => $url, 'ok' => false, 'error' => 'unsafe_or_invalid_url']; }
            $resp = wp_safe_remote_get($url, [
                'timeout' => 15, 'redirection' => 3,
                'user-agent' => 'MAD4B-Enrichment-Bot/1.1 (+' . (function_exists('home_url') ? home_url('/') : 'https://localhost/') . ')',
                'headers' => ['Accept' => 'text/html,application/xhtml+xml'],
            ]);
            if (is_wp_error($resp)) { return ['url' => $url, 'ok' => false, 'error' => $resp->get_error_message()]; }
            $code = (int) wp_remote_retrieve_response_code($resp);
            $html = (string) wp_remote_retrieve_body($resp);
            if ($code < 200 || $code >= 400 || $html === '') {
                return ['url' => $url, 'ok' => false, 'http_code' => $code, 'error' => 'empty_or_error_response'];
            }
            $og = [];
            if (preg_match_all('/<meta[^>]+property=["\']og:([^"\']+)["\'][^>]+content=["\']([^"\']*)["\']/i', $html, $mm, PREG_SET_ORDER)) {
                foreach ($mm as $row) { $og[strtolower($row[1])] = html_entity_decode($row[2], ENT_QUOTES | ENT_HTML5, 'UTF-8'); }
            }
            $images = []; $rooms = []; $am_texts = []; $prices = [];
            if (!empty($og['image'])) {
                $u = self::resolve_url($url, $og['image']);
                if (self::is_candidate_photo($u)) { $images[$u] = 'og:image'; }
            }
            if (preg_match_all('/<script[^>]*type=["\']application\/ld\+json["\'][^>]*>(.*?)<\/script>/is', $html, $lm)) {
                foreach ($lm[1] as $raw) {
                    $dec = json_decode(trim(html_entity_decode($raw, ENT_QUOTES | ENT_HTML5, 'UTF-8')), true);
                    if (!is_array($dec)) { continue; }
                    $nodes = isset($dec['@graph']) && is_array($dec['@graph']) ? $dec['@graph'] : [$dec];
                    foreach ($nodes as $n) {
                        if (!is_array($n)) { continue; }
                        if (!empty($n['priceRange'])) { $prices[] = (string) $n['priceRange']; }
                        foreach ((is_array($n['image'] ?? null) ? $n['image'] : (isset($n['image']) ? [$n['image']] : [])) as $im) {
                            $iu = self::resolve_url($url, is_array($im) ? (string) ($im['url'] ?? '') : (string) $im);
                            if (self::is_candidate_photo($iu)) { $images[$iu] = 'jsonld:image'; }
                        }
                        foreach ((array) ($n['amenityFeature'] ?? []) as $af) {
                            if (is_array($af) && !empty($af['name'])) { $am_texts[] = (string) $af['name']; }
                            elseif (is_string($af)) { $am_texts[] = $af; }
                        }
                        foreach ((array) ($n['containsPlace'] ?? []) as $cp) {
                            if (is_array($cp) && !empty($cp['name'])) { $rooms[] = (string) $cp['name']; }
                        }
                    }
                }
            }
            if (count($images) < 25 && preg_match_all('/<img[^>]+(?:data-src|src)=["\']([^"\']+)["\']/i', $html, $imatch)) {
                foreach ($imatch[1] as $src) {
                    if (count($images) >= 25) { break; }
                    $u = self::resolve_url($url, $src);
                    if (self::is_candidate_photo($u) && !isset($images[$u])) { $images[$u] = 'img_tag'; }
                }
            }
            $text = strtolower(preg_replace('/\s+/', ' ', wp_strip_all_tags($html . ' ' . implode(' ', $am_texts))));
            $matched_am = [];
            foreach (self::amenity_keyword_map() as $slug => $phrases) {
                if (!term_exists($slug, 'amenities')) { continue; }
                foreach ($phrases as $ph) {
                    if (strpos($text, $ph) !== false) { $matched_am[] = $slug; break; }
                }
            }
            $cruise = [];
            if (preg_match_all('/\b(3|4|7)\s*(?:nights?|n\s*\/\s*\d+d)\b/i', $text, $cm)) { $cruise['durations'] = array_values(array_unique($cm[0])); }
            if (preg_match_all('/\b(monday|tuesday|wednesday|thursday|friday|saturday|sunday)\b/i', $text, $dm)) { $cruise['days'] = array_values(array_unique(array_map('strtolower', $dm[1]))); }
            $img_list = [];
            foreach ($images as $iu => $tag) { $img_list[] = ['url' => $iu, 'source' => $tag, 'status' => 'auto_published_ready']; }
            return [
                'url' => $url, 'ok' => true, 'http_code' => $code, 'og_title' => $og['title'] ?? '',
                'matched_amenities' => array_values(array_unique($matched_am)),
                'room_type_candidates' => array_values(array_unique($rooms)),
                'image_candidates' => $img_list, 'price_range_hints' => array_values(array_unique($prices)),
                'cruise_schedule_hints' => $cruise, 'fetched_at' => gmdate('c'),
            ];
        }

        private static function sideload_images(int $post_id, array $img_list, int $max_images = 6): array {
            if (empty($img_list)) { return ['attached_ids' => [], 'errors' => []]; }
            require_once ABSPATH . 'wp-admin/includes/media.php';
            require_once ABSPATH . 'wp-admin/includes/file.php';
            require_once ABSPATH . 'wp-admin/includes/image.php';
            $attached = []; $errors = []; $post_title = get_the_title($post_id);
            foreach (array_slice($img_list, 0, $max_images) as $idx => $im) {
                $url = (string) ($im['url'] ?? '');
                if (!self::is_safe_url($url)) { continue; }
                $existing = get_posts([
                    'post_type' => 'attachment', 'post_status' => 'any', 'numberposts' => 1, 'fields' => 'ids',
                    'meta_query' => [['key' => '_mad4b_media_source_url', 'value' => $url]],
                ]);
                if (!empty($existing)) { $attached[] = (int) $existing[0]; continue; }
                $tmp = download_url($url, 15);
                if (is_wp_error($tmp)) { $errors[] = $url . ': ' . $tmp->get_error_message(); continue; }
                $path = (string) wp_parse_url($url, PHP_URL_PATH);
                $fname = sanitize_file_name(basename($path));
                if ($fname === '' || !preg_match('/\.(jpe?g|png|webp)$/i', $fname)) { $fname = 'mad4b-' . $post_id . '-' . ($idx + 1) . '.jpg'; }
                $aid = media_handle_sideload(['name' => $fname, 'tmp_name' => $tmp], $post_id, $post_title . ' - ' . ($idx + 1));
                if (is_wp_error($aid)) { @unlink($tmp); $errors[] = $url . ': ' . $aid->get_error_message(); continue; }
                update_post_meta($aid, '_mad4b_media_source_url', $url);
                update_post_meta($aid, '_mad4b_media_publish_mode', 'auto_published_no_review_block');
                $attached[] = (int) $aid;
            }
            $attached = array_values(array_unique($attached));
            if (!empty($attached)) {
                if ((int) get_post_meta($post_id, '_thumbnail_id', true) <= 0) { set_post_thumbnail($post_id, $attached[0]); }
                $cur_gal = get_post_meta($post_id, 'gallery', true);
                $gal_arr = is_array($cur_gal) ? array_map('strval', $cur_gal) : (is_string($cur_gal) && trim($cur_gal) !== '' ? array_filter(array_map('trim', explode(',', $cur_gal))) : []);
                foreach ($attached as $aid) { if (!in_array((string) $aid, $gal_arr, true)) { $gal_arr[] = (string) $aid; } }
                update_post_meta($post_id, 'gallery', implode(',', $gal_arr));
            }
            return ['attached_ids' => $attached, 'errors' => $errors];
        }







        public static function direct_price_field_map(): array {
            $map = [
                'properties' => [
                    'price_keys' => ['prop_start_price'],
                    'currency_key' => 'property_cost_currency',
                    'currency_case' => 'upper',
                    'default_basis' => 'per_room_or_cabin',
                    'cost_keys_protected' => ['property_start_cost', 'property_double_cost', 'property_single_cost', 'property_triple_cost', 'direct_cost', 'supplier_cost', '_mad4b_direct_cost'],
                ],
                'transportations' => [
                    'price_keys' => ['trans_start_price', 'trans_start_price_quote'],
                    'currency_key' => 'trans_base_currency',
                    'currency_case' => 'lower',
                    'default_basis' => 'per_person',
                    'cost_keys_protected' => ['trans_cost_amount', 'trans_start_cost', 'direct_cost', 'supplier_cost'],
                ],
                'units' => [
                    'price_keys' => ['unit_start_price'],
                    'currency_key' => '_mad4b_direct_price_currency_v1',
                    'currency_case' => 'upper',
                    'default_basis' => 'per_unit',
                    'cost_keys_protected' => ['unit_single_cost', 'unit_double_cost', 'unit_triple_cost', 'direct_cost', 'supplier_cost'],
                ],
            ];
            return (array) apply_filters(self::PRICE_MAP_FILTER, $map);
        }

        public static function apply_direct_price_dynamic_mapping(int $post_id, array $candidate = []): array {
            $post = get_post($post_id);
            if (!$post) { return ['ok' => false, 'post_id' => $post_id, 'reason' => 'post_not_found']; }
            $pt = (string) $post->post_type;
            $map = self::direct_price_field_map();
            if (empty($map[$pt])) {
                return ['ok' => false, 'post_id' => $post_id, 'reason' => 'post_type_not_mapped', 'post_type' => $pt];
            }
            $cfg = $map[$pt];
            // Never override if a real confirmed supplier cost exists
            foreach ((array) ($cfg['cost_keys_protected'] ?? []) as $ck) {
                $cv = get_post_meta($post_id, (string) $ck, true);
                if ($cv !== '' && $cv !== null && (float) $cv > 0) {
                    return ['ok' => false, 'post_id' => $post_id, 'reason' => 'protected_cost_already_present', 'cost_key' => $ck];
                }
            }
            // Match weight-policy precedence: linked units with contracted/cost fields take priority over property Direct Price fallback
            if ($pt === 'properties') {
                global $wpdb;
                $unit_cost_keys = ['unit_double_cost', 'unit_single_cost', 'unit_triple_cost', 'contracted_net_cost', 'unit_contract_cost', 'reservations_net_cost', 'direct_cost', 'supplier_cost'];
                $uk_in = "'" . implode("','", array_map('esc_sql', $unit_cost_keys)) . "'";
                $unit_hit = $wpdb->get_row($wpdb->prepare(
                    "SELECT u.ID AS unit_id, m.meta_key AS cost_key
                     FROM {$wpdb->postmeta} pm
                     INNER JOIN {$wpdb->posts} u ON u.ID = pm.post_id AND u.post_type = 'units' AND u.post_status = 'publish'
                     INNER JOIN {$wpdb->postmeta} m ON m.post_id = u.ID AND m.meta_key IN ({$uk_in}) AND m.meta_value != '' AND CAST(m.meta_value AS DECIMAL(12,2)) > 0
                     WHERE pm.meta_key IN ('_mad4b_parent_property_id', '_mad4b_wayfa_cruise_parity_parent_property_id_v1')
                       AND pm.meta_value = %s
                     LIMIT 1",
                    (string) $post_id
                ), ARRAY_A);
                if (is_array($unit_hit) && !empty($unit_hit['unit_id'])) {
                    return ['ok' => false, 'post_id' => $post_id, 'reason' => 'protected_linked_unit_cost_present', 'unit_id' => (int) $unit_hit['unit_id'], 'cost_key' => (string) $unit_hit['cost_key']];
                }
            }
            $cands = (array) ($candidate['candidates'] ?? []);
            $prices = [];
            $numeric_keys = ['double', 'triple', 'single', 'first_class', 'second_class', 'price', 'amount', 'start_price'];
            foreach ($cands as $c) {
                if (!is_array($c)) { continue; }
                foreach ($numeric_keys as $nk) {
                    if (isset($c[$nk]) && is_numeric($c[$nk]) && (float) $c[$nk] > 0) {
                        $prices[] = (float) $c[$nk];
                    }
                }
            }
            if (empty($prices)) {
                return ['ok' => false, 'post_id' => $post_id, 'reason' => 'no_numeric_retail_price'];
            }
            $min_price = min($prices);
            $price_str = (floor($min_price) == $min_price) ? (string) (int) $min_price : number_format($min_price, 2, '.', '');
            $currency = strtoupper(trim((string) ($candidate['currency'] ?? 'USD')));
            $written_keys = [];
            foreach ((array) ($cfg['price_keys'] ?? []) as $pk) {
                update_post_meta($post_id, (string) $pk, $price_str);
                $written_keys[] = (string) $pk;
            }
            $native_ck = (string) ($cfg['currency_key'] ?? '_mad4b_direct_price_currency_v1');
            $native_cv = (($cfg['currency_case'] ?? 'upper') === 'lower') ? strtolower($currency) : strtoupper($currency);
            update_post_meta($post_id, $native_ck, $native_cv);
            update_post_meta($post_id, '_mad4b_direct_price_source_v1', 'web_retail_direct_price_default');
            update_post_meta($post_id, '_mad4b_direct_price_currency_v1', $currency);
            update_post_meta($post_id, '_mad4b_direct_price_is_cost_v1', '0');
            update_post_meta($post_id, '_mad4b_direct_price_web_ref_v1', $candidate);
            update_post_meta($post_id, '_mad4b_direct_price_mapped_at_v1', gmdate('c'));
            $occ_tiers = [];
            foreach ($cands as $c) {
                if (!is_array($c)) { continue; }
                $tier = ['source' => (string) ($c['source'] ?? ''), 'basis' => (string) ($c['basis'] ?? '')];
                foreach (['single', 'double', 'triple', 'first_class', 'second_class'] as $ok) {
                    if (isset($c[$ok]) && is_numeric($c[$ok])) { $tier[$ok] = (float) $c[$ok]; }
                }
                if (count($tier) > 2) { $occ_tiers[] = $tier; }
            }
            $basis = (string) get_post_meta($post_id, 'trans_cost_basis', true);
            if ($basis === '') { $basis = (string) ($cfg['default_basis'] ?? 'per_unit'); }
            $max_occ = get_post_meta($post_id, 'unit_max_occupancy', true);
            $occ_policy = [
                'contract' => 'mad4b.direct-price-occupancy-policy.v1',
                'post_id' => $post_id,
                'basis' => $basis,
                'unit_max_occupancy' => ($max_occ !== '' && $max_occ !== null) ? (int) $max_occ : null,
                'tiers' => $occ_tiers,
                'updated_at' => gmdate('c'),
            ];
            $fx_policy = [
                'contract' => 'mad4b.direct-price-fx-policy.v1',
                'display_currency' => $currency,
                'native_currency_key' => $native_ck,
                'native_currency_value' => $native_cv,
                'conversion_factor' => 1.0,
                'fx_applied' => false,
                'markup_applied' => false,
                'note' => 'No FX or markup rate fabricated; ready for approved rate override.',
                'updated_at' => gmdate('c'),
            ];
            update_post_meta($post_id, '_mad4b_direct_price_occupancy_policy_v1', $occ_policy);
            update_post_meta($post_id, '_mad4b_direct_price_fx_policy_v1', $fx_policy);
            $ov = get_post_meta($post_id, self::SOURCE_OVERRIDE_META, true);
            $ov = is_array($ov) ? $ov : [];
            $ttl_days = (int) ($ov['ttl_days'] ?? 0);
            if ($ttl_days <= 0) {
                $ttl_days = max(1, (int) get_option(self::TTL_OPT, self::DEFAULT_PRICE_TTL_DAYS));
            }
            $now_ts = time();
            $fetched_at = gmdate('c', $now_ts);
            $expires_at = gmdate('c', $now_ts + ($ttl_days * 86400));
            $primary_url = (string) ($ov['source_url'] ?? ($cands[0]['source_url'] ?? ($cands[0]['url'] ?? ($candidate['source_url'] ?? ($candidate['url'] ?? '')))));
            $primary_name = (string) ($ov['source_name'] ?? ($cands[0]['source_name'] ?? ($cands[0]['source'] ?? ($candidate['source_name'] ?? ($candidate['source'] ?? '')))));
            if ($primary_name === '' && $primary_url !== '') {
                $host = parse_url($primary_url, PHP_URL_HOST);
                if (is_string($host) && $host !== '') { $primary_name = preg_replace('/^www\./i', '', $host); }
            }
            $prev_lc = get_post_meta($post_id, self::LIFECYCLE_META, true);
            $hist = (is_array($prev_lc) && is_array($prev_lc['recheck_history'] ?? null)) ? $prev_lc['recheck_history'] : [];
            $hist[] = ['at' => $fetched_at, 'event' => 'price_synced', 'price' => $price_str, 'currency' => $currency, 'source_url' => $primary_url];
            $hist = array_slice($hist, -10);
            $lifecycle = [
                'contract' => 'mad4b.direct-price-lifecycle.v1',
                'post_id' => $post_id,
                'post_type' => $pt,
                'ttl_days' => $ttl_days,
                'fetched_at' => $fetched_at,
                'last_rechecked_at' => $fetched_at,
                'expires_at' => $expires_at,
                'source_url' => $primary_url,
                'source_name' => $primary_name,
                'source_overridden' => !empty($ov['source_url']),
                'source_locked' => !empty($ov['locked']),
                'recheck_status' => 'fresh',
                'recheck_history' => $hist,
            ];
            update_post_meta($post_id, self::EXPIRES_META, $expires_at);
            update_post_meta($post_id, self::LIFECYCLE_META, $lifecycle);
            return [
                'ok' => true,
                'post_id' => $post_id,
                'post_type' => $pt,
                'min_direct_price' => $price_str,
                'currency' => $currency,
                'written_keys' => $written_keys,
                'currency_key' => $native_ck,
                'currency_value' => $native_cv,
                'fx_applied' => false,
                'markup_applied' => false,
                'is_cost' => false,
                'source_kind' => 'web_retail_direct_price_default',
            ];
        }


        public static function set_direct_price_source_override(int $post_id, string $new_url, string $source_name = '', int $ttl_days = 0, bool $lock = false, bool $recheck_now = false): array {
            $post = get_post($post_id);
            if (!$post) { return ['ok' => false, 'post_id' => $post_id, 'reason' => 'post_not_found']; }
            if ($new_url !== '' && !self::is_safe_url($new_url)) {
                return ['ok' => false, 'post_id' => $post_id, 'reason' => 'unsafe_or_invalid_url'];
            }
            $now = gmdate('c');
            $eff_ttl = $ttl_days > 0 ? $ttl_days : max(1, (int) get_option(self::TTL_OPT, self::DEFAULT_PRICE_TTL_DAYS));
            $user_id = function_exists('get_current_user_id') ? (int) get_current_user_id() : 0;
            $ov = [
                'source_url' => $new_url,
                'source_name' => trim($source_name),
                'ttl_days' => $eff_ttl,
                'locked' => $lock,
                'updated_by' => $user_id,
                'updated_at' => $now,
            ];
            update_post_meta($post_id, self::SOURCE_OVERRIDE_META, $ov);
            $lc = get_post_meta($post_id, self::LIFECYCLE_META, true);
            $lc = is_array($lc) ? $lc : ['contract' => 'mad4b.direct-price-lifecycle.v1', 'post_id' => $post_id, 'post_type' => (string) $post->post_type, 'recheck_history' => []];
            $lc['source_url'] = $new_url;
            if ($source_name !== '') { $lc['source_name'] = trim($source_name); }
            $lc['ttl_days'] = $eff_ttl;
            $lc['source_overridden'] = true;
            $lc['source_locked'] = $lock;
            $lc['recheck_status'] = $lock ? 'source_locked' : 'due_for_recheck';
            $lc['recheck_history'][] = ['at' => $now, 'event' => 'ops_source_override', 'source_url' => $new_url, 'ttl_days' => $eff_ttl, 'locked' => $lock, 'by' => $user_id];
            $lc['recheck_history'] = array_slice($lc['recheck_history'], -10);
            update_post_meta($post_id, self::LIFECYCLE_META, $lc);
            if (!$lock) { update_post_meta($post_id, self::EXPIRES_META, $now); }
            $recheck = ($recheck_now && !$lock && $new_url !== '') ? self::recheck_direct_price_for_post($post_id) : null;
            return ['ok' => true, 'post_id' => $post_id, 'override' => $ov, 'recheck' => $recheck];
        }

        public static function recheck_direct_price_for_post(int $post_id): array {
            $lc = get_post_meta($post_id, self::LIFECYCLE_META, true);
            if (!is_array($lc)) { return ['ok' => false, 'post_id' => $post_id, 'reason' => 'no_lifecycle_meta']; }
            if (!empty($lc['source_locked'])) { return ['ok' => false, 'post_id' => $post_id, 'reason' => 'source_locked_by_ops']; }
            $url = (string) ($lc['source_url'] ?? '');
            if ($url === '') {
                $wr = get_post_meta($post_id, '_mad4b_direct_price_web_ref_v1', true);
                if (is_array($wr)) {
                    $url = (string) ($wr['source_url'] ?? ($wr['url'] ?? ($wr['candidates'][0]['source_url'] ?? ($wr['candidates'][0]['url'] ?? ''))));
                }
            }
            if ($url === '' || !self::is_safe_url($url)) {
                return ['ok' => false, 'post_id' => $post_id, 'reason' => 'missing_or_unsafe_source_url'];
            }
            $now_ts = time();
            $now = gmdate('c', $now_ts);
            $ttl_days = max(1, (int) ($lc['ttl_days'] ?? get_option(self::TTL_OPT, self::DEFAULT_PRICE_TTL_DAYS)));
            $r = self::fetch_and_extract($url);
            $ok = !empty($r['ok']);
            $hints = (array) ($r['price_range_hints'] ?? []);
            $lc['last_rechecked_at'] = $now;
            $lc['recheck_status'] = $ok ? 'fresh' : 'recheck_failed';
            if ($ok) {
                $new_exp = gmdate('c', $now_ts + ($ttl_days * 86400));
                $lc['expires_at'] = $new_exp;
                update_post_meta($post_id, self::EXPIRES_META, $new_exp);
            }
            $lc['recheck_history'][] = [
                'at' => $now,
                'event' => $ok ? 'auto_recheck_ok' : 'auto_recheck_failed',
                'http_code' => (int) ($r['http_code'] ?? 0),
                'source_url' => $url,
                'price_hints_count' => count($hints),
            ];
            $lc['recheck_history'] = array_slice($lc['recheck_history'], -10);
            update_post_meta($post_id, self::LIFECYCLE_META, $lc);
            return ['ok' => $ok, 'post_id' => $post_id, 'http_code' => (int) ($r['http_code'] ?? 0), 'expires_at' => $lc['expires_at'] ?? '', 'price_hints' => array_slice($hints, 0, 5)];
        }

        public static function recheck_expired_direct_prices(int $limit = 20): array {
            $now = gmdate('c');
            $q = get_posts([
                'post_type' => array_keys(self::direct_price_field_map()),
                'post_status' => 'any',
                'posts_per_page' => max(1, $limit),
                'fields' => 'ids',
                'meta_query' => [
                    ['key' => '_mad4b_direct_price_source_v1', 'value' => 'web_retail_direct_price_default', 'compare' => '='],
                    ['key' => self::EXPIRES_META, 'value' => $now, 'compare' => '<=', 'type' => 'CHAR'],
                ],
            ]);
            $checked = [];
            foreach ($q as $pid) { $checked[] = self::recheck_direct_price_for_post((int) $pid); }
            return ['ok' => true, 'due_found' => count($q), 'checked' => $checked, 'at' => $now];
        }

        public static function direct_price_status_report(): array {
            $now = gmdate('c');
            $ids = get_posts([
                'post_type' => array_keys(self::direct_price_field_map()),
                'post_status' => 'any',
                'posts_per_page' => 200,
                'fields' => 'ids',
                'meta_key' => '_mad4b_direct_price_source_v1',
                'meta_value' => 'web_retail_direct_price_default',
            ]);
            $items = []; $due = 0; $locked = 0; $fresh = 0;
            foreach ($ids as $pid) {
                $lc = get_post_meta((int) $pid, self::LIFECYCLE_META, true);
                $lc = is_array($lc) ? $lc : [];
                $exp = (string) ($lc['expires_at'] ?? get_post_meta((int) $pid, self::EXPIRES_META, true));
                $is_locked = !empty($lc['source_locked']);
                $is_due = (!$is_locked && $exp !== '' && $exp <= $now);
                if ($is_locked) { $locked++; } elseif ($is_due) { $due++; } else { $fresh++; }
                $items[] = [
                    'post_id' => (int) $pid,
                    'post_type' => (string) get_post_type((int) $pid),
                    'ttl_days' => (int) ($lc['ttl_days'] ?? self::DEFAULT_PRICE_TTL_DAYS),
                    'expires_at' => $exp,
                    'source_url' => (string) ($lc['source_url'] ?? ''),
                    'source_overridden' => !empty($lc['source_overridden']),
                    'source_locked' => $is_locked,
                    'recheck_status' => (string) ($lc['recheck_status'] ?? 'unknown'),
                ];
            }
            return [
                'ok' => true,
                'default_ttl_days' => max(1, (int) get_option(self::TTL_OPT, self::DEFAULT_PRICE_TTL_DAYS)),
                'total_managed' => count($items),
                'fresh' => $fresh, 'due_for_recheck' => $due, 'locked' => $locked,
                'items' => $items,
            ];
        }

        public static function apply_all_candidate_ready_direct_prices(): array {
            $scp = get_option(self::JOBS_OPT, []);
            if (!is_array($scp) || !is_array($scp['jobs'] ?? null)) {
                return ['ok' => false, 'reason' => 'no_jobs_option'];
            }
            $now = gmdate('c'); $applied = []; $skipped = [];
            foreach ($scp['jobs'] as $i => $j) {
                if (!is_array($j) || !in_array(($j['status'] ?? ''), ['candidate_ready', 'published_direct_price_pending_cost'], true)) { continue; }
                $pid = (int) ($j['post_id'] ?? ($j['entity_id'] ?? 0));
                $cand = (array) ($j['web_offer_candidate'] ?? []);
                if ($pid <= 0 || empty($cand)) { $skipped[] = ['post_id' => $pid, 'reason' => 'missing_candidate']; continue; }
                $res = self::apply_direct_price_dynamic_mapping($pid, $cand);
                if (!empty($res['ok'])) {
                    $scp['jobs'][$i]['status'] = 'published_direct_price_pending_cost';
                    $scp['jobs'][$i]['auto_approve_allowed'] = true;
                    $scp['jobs'][$i]['direct_price_applied'] = $res;
                    $scp['jobs'][$i]['updated_at'] = $now;
                    $scp['jobs'][$i]['audit_trail'][] = [
                        'stage' => 'published_direct_price_pending_cost',
                        'at' => $now,
                        'note' => sprintf('Mapped trusted web retail price (%s %s) into Direct Price keys [%s]; NOT recorded as cost.', $res['min_direct_price'], $res['currency'], implode(', ', $res['written_keys'])),
                    ];
                    $applied[] = $res;
                } else {
                    $skipped[] = $res;
                }
            }
            if (!empty($applied)) {
                $scp['updated_at'] = $now;
                $scp['direct_price_default_policy'] = 'web_retail_non_blocking_direct_price_only_never_cost';
                update_option(self::JOBS_OPT, $scp, false);
            }
            return ['ok' => true, 'applied_count' => count($applied), 'applied' => $applied, 'skipped' => $skipped, 'at' => $now];
        }

        public static function live_field_resolvers(): array {
            $non_empty_meta = static fn(string $key): callable => static function (int $pid) use ($key): bool {
                $v = get_post_meta($pid, $key, true);
                return is_array($v) ? !empty($v) : (is_string($v) ? trim($v) !== '' : !empty($v));
            };
            $resolvers = [
                'featured_image_thumbnail' => static fn(int $pid): bool => ((int) get_post_thumbnail_id($pid)) > 0,
                'thumbnail' => static fn(int $pid): bool => ((int) get_post_thumbnail_id($pid)) > 0,
                'missing_media' => static fn(int $pid): bool => ((int) get_post_thumbnail_id($pid)) > 0,
                'unit_room_specific_thumbnail' => static function (int $pid): bool {
                    $tid = (int) get_post_thumbnail_id($pid);
                    if ($tid <= 0) { return false; }
                    $parent = (int) wp_get_post_parent_id($pid);
                    return $parent <= 0 || $tid !== (int) get_post_thumbnail_id($parent);
                },
                'gallery' => $non_empty_meta('gallery'),
                'unit_room_specific_gallery' => static function (int $pid): bool {
                    $g = get_post_meta($pid, 'gallery', true);
                    $arr = is_array($g) ? array_filter(array_map('strval', $g)) : (is_string($g) && trim($g) !== '' ? array_filter(array_map('trim', explode(',', $g))) : []);
                    if (empty($arr)) { return false; }
                    $parent = (int) wp_get_post_parent_id($pid);
                    if ($parent <= 0) { return true; }
                    $pt = (string) get_post_thumbnail_id($parent);
                    foreach ($arr as $id) { if ($id !== '' && $id !== $pt) { return true; } }
                    return false;
                },
                'amenities' => static function (int $pid, string $pt): bool {
                    $am = wp_get_object_terms($pid, 'amenities', ['fields' => 'ids']);
                    if (is_array($am) && !empty($am)) { return true; }
                    if ($pt === 'units') {
                        $parent = (int) wp_get_post_parent_id($pid);
                        if ($parent > 0) {
                            $pam = wp_get_object_terms($parent, 'amenities', ['fields' => 'ids']);
                            return is_array($pam) && !empty($pam);
                        }
                    }
                    return false;
                },
                'missing_amenities' => static function (int $pid, string $pt): bool {
                    $am = wp_get_object_terms($pid, 'amenities', ['fields' => 'ids']);
                    return is_array($am) && !empty($am);
                },
                'missing_capacity' => static function (int $pid): bool {
                    $cap = get_post_meta($pid, self::VEH_CAP_META, true);
                    if (is_array($cap) && !empty($cap['vehicles'])) { return true; }
                    return trim((string) get_post_meta($pid, 'trans_capacity', true)) !== '';
                },
                'vehicle_capacity' => static function (int $pid): bool {
                    $cap = get_post_meta($pid, self::VEH_CAP_META, true);
                    if (is_array($cap) && !empty($cap['vehicles'])) { return true; }
                    return trim((string) get_post_meta($pid, 'trans_capacity', true)) !== '';
                },
                'direct_cost' => static function (int $pid): bool {
                    foreach (['trans_cost_amount', 'trans_start_cost', 'direct_cost', '_mad4b_direct_cost'] as $mk) {
                        $v = get_post_meta($pid, $mk, true);
                        if ($v !== '' && $v !== null && (float) $v > 0) { return true; }
                    }
                    return false;
                },
                'supplier_cost' => static function (int $pid): bool {
                    foreach (['trans_cost_amount', 'trans_start_cost', 'direct_cost', '_mad4b_direct_cost'] as $mk) {
                        $v = get_post_meta($pid, $mk, true);
                        if ($v !== '' && $v !== null && (float) $v > 0) { return true; }
                    }
                    return false;
                },
                'cost_or_web_offer' => static function (int $pid): bool {
                    foreach (['trans_cost_amount', 'trans_start_cost', 'direct_cost', '_mad4b_direct_cost'] as $mk) {
                        $v = get_post_meta($pid, $mk, true);
                        if ($v !== '' && $v !== null && (float) $v > 0) { return true; }
                    }
                    return false;
                },
                'web_offer_reference' => static function (int $pid): bool {
                    $wf = get_post_meta($pid, '_mad4b_web_fetch_candidates_v1', true);
                    return is_array($wf) && !empty($wf['urls']);
                },
                'missing_identity' => static function (int $pid): bool {
                    $m = get_post_meta($pid, self::MAPS_META, true);
                    return is_array($m) && !empty($m['city_verified']);
                },
                'room_types' => static function (int $pid): bool {
                    $rt = get_post_meta($pid, 'room_types', true);
                    if (is_array($rt) ? !empty($rt) : trim((string) $rt) !== '') { return true; }
                    $children = get_posts(['post_type' => 'units', 'post_parent' => $pid, 'fields' => 'ids', 'posts_per_page' => 1, 'post_status' => 'any']);
                    return !empty($children);
                },
                'mad4b_property_cruise_runs_v1' => $non_empty_meta('mad4b_property_cruise_runs_v1'),
            ];
            return (array) apply_filters(self::RESOLVERS_FILTER, $resolvers);
        }

        public static function reconcile_queue_against_live_state(array $statuses = []): array {
            $scp = get_option(self::JOBS_OPT, []);
            if (!is_array($scp) || !is_array($scp['jobs'] ?? null)) {
                return ['ok' => false, 'reason' => 'no_jobs_option'];
            }
            $resolvers = self::live_field_resolvers();
            $commercial_only = ['cost_or_web_offer', 'direct_cost', 'web_offer_reference', 'supplier_cost', 'room_types', 'mad4b_property_cruise_runs_v1'];
            $now = gmdate('c');
            $checked = 0; $pruned_fields = 0; $moved_resolved = 0; $moved_pending_commercial = 0;
            $by_status_checked = []; $by_field_pruned = [];
            foreach ($scp['jobs'] as $i => $j) {
                if (!is_array($j)) { continue; }
                $st = (string) ($j['status'] ?? '');
                if ($st === 'resolved') { continue; }
                if (!empty($statuses) && !in_array($st, $statuses, true)) { continue; }
                $pid = (int) ($j['entity_id'] ?? ($j['post_id'] ?? 0));
                if ($pid <= 0) { continue; }
                $checked++;
                $by_status_checked[$st] = ($by_status_checked[$st] ?? 0) + 1;
                $pt = (string) get_post_type($pid);
                $mf_key = isset($j['missing_fields']) ? 'missing_fields' : (isset($j['gaps']) ? 'gaps' : 'missing_fields');
                $orig_mf = array_values(array_unique(array_map('strval', (array) ($j[$mf_key] ?? []))));
                $new_mf = []; $verified_now = [];
                foreach ($orig_mf as $f) {
                    $fl = strtolower(trim($f));
                    $fn = $resolvers[$fl] ?? null;
                    if (is_callable($fn) && (bool) $fn($pid, $pt)) {
                        $pruned_fields++;
                        $by_field_pruned[$fl] = ($by_field_pruned[$fl] ?? 0) + 1;
                        $verified_now[] = $f;
                        continue;
                    }
                    // Fallback generic non-empty meta check for arbitrary custom field keys
                    if ($fn === null && preg_match('/^[a-z0-9_]+$/', $fl)) {
                        $mv = get_post_meta($pid, $fl, true);
                        if (is_array($mv) ? !empty($mv) : (is_string($mv) ? trim($mv) !== '' : !empty($mv))) {
                            $pruned_fields++;
                            $by_field_pruned[$fl] = ($by_field_pruned[$fl] ?? 0) + 1;
                            $verified_now[] = $f;
                            continue;
                        }
                    }
                    $new_mf[] = $f;
                }
                if (count($new_mf) !== count($orig_mf)) {
                    $scp['jobs'][$i][$mf_key] = $new_mf;
                    $scp['jobs'][$i]['self_check_verified_fields'] = array_values(array_unique(array_merge((array) ($j['self_check_verified_fields'] ?? []), $verified_now)));
                    $scp['jobs'][$i]['self_check_at'] = $now;
                }
                if ($st === 'queued' && empty($new_mf) && !empty($orig_mf)) {
                    $scp['jobs'][$i]['status'] = 'resolved';
                    $scp['jobs'][$i]['resolved_at'] = $now;
                    $scp['jobs'][$i]['updated_at'] = $now;
                    $scp['jobs'][$i]['audit_trail'][] = [
                        'stage' => 'self_reconciled_resolved',
                        'at' => $now,
                        'note' => 'Generalized self-check verified all missing fields live.',
                    ];
                    $moved_resolved++;
                } elseif ($st === 'queued' && !empty($new_mf)) {
                    $only_commercial = true;
                    foreach ($new_mf as $f) {
                        if (!in_array(strtolower(trim($f)), $commercial_only, true)) { $only_commercial = false; break; }
                    }
                    if ($only_commercial) {
                        $scp['jobs'][$i]['status'] = 'completed_media_amenities_pending_commercial';
                        $scp['jobs'][$i]['updated_at'] = $now;
                        $scp['jobs'][$i]['audit_trail'][] = [
                            'stage' => 'self_reconciled_pending_commercial',
                            'at' => $now,
                            'note' => 'Generalized self-check verified non-commercial fields; remaining: ' . implode(', ', $new_mf),
                        ];
                        $moved_pending_commercial++;
                    }
                } elseif (count($new_mf) !== count($orig_mf)) {
                    $scp['jobs'][$i]['updated_at'] = $now;
                    $scp['jobs'][$i]['audit_trail'][] = [
                        'stage' => 'self_reconciled_fields_pruned',
                        'at' => $now,
                        'note' => sprintf('Generalized self-check pruned [%s]; remaining: [%s].', implode(', ', $verified_now), implode(', ', $new_mf)),
                    ];
                }
            }
            $summary = [
                'version' => self::VERSION,
                'checked_jobs' => $checked,
                'by_status_checked' => $by_status_checked,
                'pruned_fields' => $pruned_fields,
                'by_field_pruned' => $by_field_pruned,
                'moved_resolved' => $moved_resolved,
                'moved_pending_commercial' => $moved_pending_commercial,
                'resolvers_count' => count($resolvers),
                'at' => $now,
            ];
            $scp['last_self_reconcile'] = $summary;
            $scp['updated_at'] = $now;
            update_option(self::JOBS_OPT, $scp, false);
            return array_merge(['ok' => true], $summary);
        }

        public static function build_auto_research_plan(int $post_id, array $gaps = []): array {
            $post = get_post($post_id);
            $title = $post ? (string) $post->post_title : '';
            $ptype = $post ? (string) $post->post_type : '';
            $norm_gaps = [];
            foreach ($gaps as $g) {
                $k = strtolower(trim((string) $g));
                if ($k !== '') { $norm_gaps[$k] = true; }
            }
            if ($post) {
                if ((int) get_post_thumbnail_id($post_id) <= 0) { $norm_gaps['missing_media'] = true; }
                if ($ptype === 'properties') {
                    $am = wp_get_object_terms($post_id, 'amenities', ['fields' => 'ids']);
                    if (!is_array($am) || empty($am)) { $norm_gaps['missing_amenities'] = true; }
                }
                if ($ptype === 'transportations') {
                    $cap = get_post_meta($post_id, self::VEH_CAP_META, true);
                    if (!is_array($cap) || empty($cap['vehicles'])) { $norm_gaps['missing_vehicle_capacity'] = true; }
                }
                $maps = get_post_meta($post_id, self::MAPS_META, true);
                if (!is_array($maps) || empty($maps['city_verified'])) {
                    if ($ptype === 'properties') { $norm_gaps['missing_identity'] = true; }
                }
            }
            $gap_list = array_keys($norm_gaps);
            $routes = [];
            foreach ($gap_list as $g) {
                if (strpos($g, 'cost') !== false || strpos($g, 'price') !== false) {
                    $routes[$g] = [
                        'tool' => 'web_offer_reference_search',
                        'mode' => 'hint_only_human_confirm',
                        'query' => trim($title . ' Egypt price rate'),
                        'search_url' => 'https://www.google.com/search?q=' . rawurlencode(trim($title . ' Egypt price rate')),
                    ];
                } elseif (strpos($g, 'media') !== false || strpos($g, 'thumb') !== false || strpos($g, 'gallery') !== false) {
                    $routes[$g] = [
                        'tool' => 'google_images_and_web_fetcher',
                        'mode' => 'non_blocking_direct_publish',
                        'query' => trim($title . ' Egypt photos'),
                        'search_url' => 'https://www.google.com/search?tbm=isch&q=' . rawurlencode(trim($title . ' Egypt photos')),
                    ];
                } elseif (strpos($g, 'capacity') !== false || strpos($g, 'vehicle') !== false) {
                    $routes[$g] = [
                        'tool' => 'vehicle_capacity_web_defaults',
                        'mode' => 'web_verified_reference',
                        'query' => trim($title . ' Egypt vehicle seating capacity'),
                        'search_url' => 'https://www.google.com/search?q=' . rawurlencode(trim($title . ' Egypt vehicle seating capacity')),
                    ];
                } elseif (strpos($g, 'identity') !== false || strpos($g, 'address') !== false || strpos($g, 'city') !== false) {
                    $routes[$g] = [
                        'tool' => 'google_maps_disambiguation',
                        'mode' => 'require_city_address_match_before_ingest',
                        'query' => trim($title . ' Egypt'),
                        'search_url' => 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode(trim($title . ' Egypt')),
                    ];
                } else {
                    $routes[$g] = [
                        'tool' => 'general_web_search',
                        'mode' => 'auto_discover',
                        'query' => trim($title . ' ' . str_replace('_', ' ', $g) . ' Egypt'),
                        'search_url' => 'https://www.google.com/search?q=' . rawurlencode(trim($title . ' ' . str_replace('_', ' ', $g) . ' Egypt')),
                    ];
                }
            }
            return [
                'contract' => 'mad4b.auto-research-trigger.v1',
                'post_id' => $post_id,
                'post_type' => $ptype,
                'title' => $title,
                'gaps_detected' => $gap_list,
                'routes' => $routes,
                'price_policy' => 'hint_only_never_fabricate',
                'generated_at' => gmdate('c'),
            ];
        }

        public static function run_auto_research_trigger(int $target_post_id = 0): array {
            if ($target_post_id === 0) { self::reconcile_queue_against_live_state(); }
            $scp = get_option(self::JOBS_OPT, []);
            if (!is_array($scp) || !is_array($scp['jobs'] ?? null)) {
                return ['ok' => false, 'reason' => 'no_jobs_option'];
            }
            $now = gmdate('c'); $triggered = 0; $auto_resolved = 0; $by_tool = [];
            foreach ($scp['jobs'] as $i => $j) {
                if (!is_array($j)) { continue; }
                $status = (string) ($j['status'] ?? '');
                if ($status === 'resolved') { continue; }
                $pid = (int) ($j['entity_id'] ?? ($j['post_id'] ?? 0));
                if ($pid <= 0) { continue; }
                if ($target_post_id > 0 && $pid !== $target_post_id) { continue; }
                $raw_gaps = (array) ($j['gaps'] ?? ($j['missing_fields'] ?? []));
                $plan = self::build_auto_research_plan($pid, $raw_gaps);
                if (empty($plan['gaps_detected'])) { continue; }
                foreach ($plan['routes'] as $rt) {
                    $tn = (string) ($rt['tool'] ?? 'general_web_search');
                    $by_tool[$tn] = ($by_tool[$tn] ?? 0) + 1;
                }
                if (isset($plan['routes']['missing_vehicle_capacity']) || in_array('missing_capacity', $plan['gaps_detected'], true)) {
                    $vr = self::enrich_vehicle_capacities_for_post($pid);
                    if (!empty($vr['ok'])) {
                        $scp['jobs'][$i]['status'] = 'completed_web_capacity_enriched';
                        $scp['jobs'][$i]['capacity_source'] = 'web_verified_reference';
                        $auto_resolved++;
                    }
                }
                $scp['jobs'][$i]['auto_research_status'] = 'trigger_dispatched';
                $scp['jobs'][$i]['auto_research_plan'] = $plan;
                $scp['jobs'][$i]['auto_research_at'] = $now;
                update_post_meta($pid, '_mad4b_auto_research_plan_v1', $plan);
                do_action(self::AUTO_RESEARCH_HOOK, $pid, $plan['gaps_detected'], $plan);
                $triggered++;
            }
            if ($triggered > 0) {
                $scp['updated_at'] = $now;
                $scp['last_auto_research_trigger'] = [
                    'at' => $now, 'triggered_jobs' => $triggered,
                    'auto_resolved' => $auto_resolved, 'by_tool' => $by_tool,
                ];
                update_option(self::JOBS_OPT, $scp, false);
            }
            return [
                'ok' => true, 'triggered_jobs' => $triggered,
                'auto_resolved' => $auto_resolved, 'by_tool' => $by_tool, 'at' => $now,
            ];
        }

        public static function vehicle_capacity_web_defaults(): array {
            return [
                'limousine' => [
                    'label' => 'Standard/Executive Sedan (Limousine)',
                    'min_pax' => 1, 'max_pax' => 4, 'typical_pax' => 3,
                    'source_kind' => 'web_verified_reference',
                    'source_urls' => ['https://egypt-car.com/fleet/coaches'],
                ],
                'luxury_7_seats' => [
                    'label' => 'Luxury 7-Seater / SUV / H1',
                    'min_pax' => 1, 'max_pax' => 7, 'typical_pax' => 6,
                    'source_kind' => 'web_verified_reference',
                    'source_urls' => ['https://egypt-car.com/fleet/coaches'],
                ],
                'hiace' => [
                    'label' => 'Toyota HiAce Tourist Minibus',
                    'min_pax' => 8, 'max_pax' => 14, 'typical_pax' => 13,
                    'source_kind' => 'web_verified_reference',
                    'source_urls' => [
                        'https://alouftransport.com/vehicle/toyota-hiace/',
                        'https://www.madar-transport.com/en/fleet/mcv-600-classic',
                        'https://traventira.com/hiace-minibus-rental-egypt/',
                    ],
                ],
                'coaster' => [
                    'label' => 'Toyota Coaster Minibus',
                    'min_pax' => 15, 'max_pax' => 28, 'typical_pax' => 22,
                    'source_kind' => 'web_verified_reference',
                    'source_urls' => [
                        'https://toyota.com.eg/en/models/toyota-coaster',
                        'https://www.madar-transport.com/en/fleet/mcv-600-classic',
                        'https://traventira.com/coaster-bus-rental-egypt/',
                    ],
                ],
                'bus' => [
                    'label' => 'Full-Size Tourist Coach (MCV 600)',
                    'min_pax' => 30, 'max_pax' => 50, 'typical_pax' => 49,
                    'source_kind' => 'web_verified_reference',
                    'source_urls' => [
                        'https://www.madar-transport.com/en/fleet/mcv-600-classic',
                        'https://www.emotoursegypt.com/en/activity/317302/hire-a-50-seat-coach-bus-in-cairo-group-transportation-service',
                        'https://egypt-car.com/fleet/coaches',
                    ],
                ],
            ];
        }

        public static function enrich_vehicle_capacities_for_post(int $post_id): array {
            $raw = get_post_meta($post_id, '_mad4b_transfer_pdf_2026_raw_vehicles', true);
            if (!is_array($raw) || empty($raw)) {
                $raw = get_post_meta($post_id, '_mad4b_vehicle_tier_prices_egp_v1', true);
            }
            if (!is_array($raw) || empty($raw)) {
                return ['ok' => false, 'post_id' => $post_id, 'reason' => 'no_vehicle_tiers_meta'];
            }
            $defaults = self::vehicle_capacity_web_defaults();
            $mapped = [];
            foreach (array_keys($raw) as $tier) {
                $k = strtolower(trim((string) $tier));
                if (isset($defaults[$k])) {
                    $mapped[$k] = $defaults[$k];
                }
            }
            if (empty($mapped)) {
                return ['ok' => false, 'post_id' => $post_id, 'reason' => 'no_matching_vehicle_class'];
            }
            $rec = [
                'contract' => 'mad4b.vehicle-capacity-web-ref.v1',
                'post_id' => $post_id,
                'source_kind' => 'web_verified_reference',
                'vehicles' => $mapped,
                'updated_at' => gmdate('c'),
            ];
            update_post_meta($post_id, self::VEH_CAP_META, $rec);
            return ['ok' => true, 'post_id' => $post_id, 'tiers_count' => count($mapped), 'tiers' => array_keys($mapped)];
        }

        public static function enrich_all_pending_vehicle_jobs(): array {
            $scp = get_option(self::JOBS_OPT, []);
            if (!is_array($scp) || !is_array($scp['jobs'] ?? null)) {
                return ['ok' => false, 'updated' => 0, 'reason' => 'no_jobs_option'];
            }
            $updated = 0; $skipped = 0; $now = gmdate('c');
            foreach ($scp['jobs'] as $i => $j) {
                if (!is_array($j) || ($j['status'] ?? '') !== 'completed_pending_vehicle_assignment') { continue; }
                $pid = (int) ($j['entity_id'] ?? ($j['post_id'] ?? 0));
                if ($pid <= 0) { $skipped++; continue; }
                $r = self::enrich_vehicle_capacities_for_post($pid);
                if (!empty($r['ok'])) {
                    $scp['jobs'][$i]['status'] = 'completed_web_capacity_enriched';
                    $scp['jobs'][$i]['capacity_source'] = 'web_verified_reference';
                    $scp['jobs'][$i]['vehicle_tiers_mapped'] = $r['tiers'];
                    if (is_array($scp['jobs'][$i]['gaps'] ?? null)) {
                        $scp['jobs'][$i]['gaps'] = array_values(array_filter(
                            $scp['jobs'][$i]['gaps'],
                            static fn($g): bool => $g !== 'missing_capacity'
                        ));
                    }
                    $scp['jobs'][$i]['updated_at'] = $now;
                    $scp['jobs'][$i]['audit_trail'][] = [
                        'stage' => 'completed_web_capacity_enriched',
                        'at' => $now,
                        'note' => sprintf('Applied web-verified standard seating capacities for %d vehicle tiers (%s).', $r['tiers_count'], implode(', ', $r['tiers'])),
                    ];
                    $updated++;
                } else {
                    $skipped++;
                }
            }
            if ($updated > 0) {
                $scp['updated_at'] = $now;
                update_option(self::JOBS_OPT, $scp, false);
            }
            return ['ok' => true, 'updated' => $updated, 'skipped' => $skipped, 'updated_at' => $now];
        }

        public static function build_maps_disambiguation(int $post_id, string $title = '', array $meta = []): array {
            if ($title === '') { $title = (string) get_the_title($post_id); }
            $prev = get_post_meta($post_id, self::MAPS_META, true);
            $prev = is_array($prev) ? $prev : [];
            $city = trim((string) ($meta['city'] ?? ($prev['city'] ?? '')));
            if ($city === '') {
                $taxes = get_object_taxonomies((string) get_post_type($post_id));
                foreach ($taxes as $tx) {
                    if ($tx === 'amenities' || strpos($tx, 'lang') !== false) { continue; }
                    $terms = wp_get_object_terms($post_id, $tx, ['fields' => 'names']);
                    if (!is_array($terms)) { continue; }
                    foreach ($terms as $tn) {
                        $t = trim((string) $tn);
                        if ($t === '' || preg_match('/^(?:\d+\s*star|hotel|resort|africa|egypt|cruise|villa|apartment|hostel)$/i', $t)) { continue; }
                        $city = $t;
                        break 2;
                    }
                }
            }
            $query = trim($title . ($city !== '' ? ' ' . $city : '') . ' Egypt');
            $maps_search_url = 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode($query);
            $official_url = (string) ($meta['official_url'] ?? ($prev['official_url'] ?? ''));
            if ($official_url !== '' && !self::is_safe_url($official_url)) { $official_url = ''; }
            $place_id = trim((string) ($meta['place_id'] ?? ($prev['place_id'] ?? '')));
            $address  = trim((string) ($meta['address'] ?? ($prev['address'] ?? '')));
            $phone    = trim((string) ($meta['phone'] ?? ($prev['phone'] ?? '')));
            $note     = trim((string) ($meta['rating_note'] ?? ($prev['rating_note'] ?? '')));
            $verified = !empty($meta['city_verified']) || ($place_id !== '' && $address !== '');
            $rec = [
                'contract' => 'mad4b.maps-disambiguation.v1',
                'disambiguation_rule' => 'require_city_address_match_before_ingest',
                'post_id' => $post_id,
                'title' => $title,
                'city' => $city,
                'query' => $query,
                'google_maps_search_url' => $maps_search_url,
                'place_id' => $place_id,
                'address' => $address,
                'phone' => $phone,
                'official_url' => $official_url,
                'rating_note' => $note,
                'city_verified' => $verified,
                'updated_at' => gmdate('c'),
            ];
            if (!empty($meta) || empty($prev)) {
                update_post_meta($post_id, self::MAPS_META, $rec);
            }
            if (!empty($meta)) {
                $scp = get_option(self::JOBS_OPT, []);
                if (is_array($scp) && is_array($scp['jobs'] ?? null)) {
                    $changed = false; $now = gmdate('c');
                    foreach ($scp['jobs'] as $i => $j) {
                        if ((int) ($j['entity_id'] ?? ($j['post_id'] ?? 0)) === $post_id) {
                            $scp['jobs'][$i]['maps_disambiguation'] = $rec;
                            $scp['jobs'][$i]['audit_trail'][] = [
                                'stage' => 'maps_disambiguation_recorded',
                                'at' => $now,
                                'note' => sprintf('Maps identity pinned: city=%s verified=%s place_id=%s url=%s', $city, $verified ? 'yes' : 'no', $place_id, $official_url),
                            ];
                            $changed = true;
                        }
                    }
                    if ($changed) { $scp['updated_at'] = $now; update_option(self::JOBS_OPT, $scp, false); }
                }
            }
            return $rec;
        }

        public static function build_visual_fallback(int $post_id, string $title = '', string $seed_image_url = ''): array {
            if ($title === '') { $title = (string) get_the_title($post_id); }
            $query = trim($title . ' Egypt hotel photos');
            $images_url = 'https://www.google.com/search?tbm=isch&q=' . rawurlencode($query);
            $source_page_url = '';
            $prev = get_post_meta($post_id, '_mad4b_web_fetch_candidates_v1', true);
            if (is_array($prev) && !empty($prev['urls'][0]) && self::is_safe_url((string) $prev['urls'][0])) {
                $source_page_url = (string) $prev['urls'][0];
            }
            $seed_type = 'none';
            $is_img = static fn(string $u): bool => ($u !== '' && self::is_safe_url($u) && (bool) preg_match('/\.(jpe?g|png|webp|gif)(\?|$)/i', $u));
            if ($is_img($seed_image_url)) {
                $seed_type = 'explicit_image_url';
            } else {
                $seed_image_url = '';
                $thumb_id = (int) get_post_meta($post_id, '_thumbnail_id', true);
                if ($thumb_id > 0) {
                    $tu = (string) wp_get_attachment_url($thumb_id);
                    if ($is_img($tu)) { $seed_image_url = $tu; $seed_type = 'attachment_thumbnail'; }
                }
            }
            if ($seed_image_url === '' && is_array($prev) && !empty($prev['image_candidates'][0]['url'])) {
                $cu = (string) $prev['image_candidates'][0]['url'];
                if ($is_img($cu)) { $seed_image_url = $cu; $seed_type = 'previous_candidate_image'; }
            }
            $lens_url = ($seed_image_url !== '') ? 'https://lens.google.com/uploadbyurl?url=' . rawurlencode($seed_image_url) : '';
            $site_images_url = '';
            if ($source_page_url !== '') {
                $host = (string) wp_parse_url($source_page_url, PHP_URL_HOST);
                $host = preg_replace('/^www\./i', '', $host);
                if ($host !== '') {
                    $site_images_url = 'https://www.google.com/search?tbm=isch&q=' . rawurlencode('site:' . $host . ' ' . trim($title));
                }
            }
            return [
                'triggered' => true,
                'reason' => 'primary_source_blocked_403_or_js_rendered',
                'google_images_search_url' => $images_url,
                'google_site_images_url' => $site_images_url,
                'source_page_url' => $source_page_url,
                'google_lens_url' => $lens_url,
                'seed_image_url' => $seed_image_url,
                'lens_seed_type' => ($lens_url !== '') ? $seed_type : 'none_webpage_only_use_images_search',
                'query' => $query,
                'maps_disambiguation' => self::build_maps_disambiguation($post_id, $title),
                'generated_at' => gmdate('c'),
            ];
        }

        public static function stage_for_post(int $post_id, array $urls, bool $apply_amenities = true, bool $apply_media = true, int $max_images = 6): array {
            $post = get_post($post_id);
            if (!$post) { return ['ok' => false, 'error' => 'post_not_found', 'post_id' => $post_id]; }
            $results = []; $all_am = []; $all_imgs = []; $all_rooms = [];
            foreach ($urls as $u) {
                $r = self::fetch_and_extract((string) $u);
                $results[] = $r;
                if (!empty($r['ok'])) {
                    $all_am = array_merge($all_am, $r['matched_amenities'] ?? []);
                    $all_rooms = array_merge($all_rooms, $r['room_type_candidates'] ?? []);
                    foreach (($r['image_candidates'] ?? []) as $im) { $all_imgs[$im['url']] = $im; }
                }
            }
            $img_slice = array_values(array_slice($all_imgs, 0, 30));
            $media_result = ($apply_media && !empty($img_slice)) ? self::sideload_images($post_id, $img_slice, $max_images) : ['attached_ids' => [], 'errors' => []];
            foreach ($img_slice as $k => $im) { $img_slice[$k]['status'] = !empty($media_result['attached_ids']) ? 'auto_published' : 'auto_publish_attempted'; }
            $payload = [
                'contract' => 'mad4b.web-fetch-candidates.v1', 'auto_approve_allowed' => true,
                'publish_mode' => 'non_blocking_direct_publish',
                'post_id' => $post_id, 'post_type' => $post->post_type, 'urls' => array_values($urls),
                'matched_amenities' => array_values(array_unique($all_am)),
                'room_type_candidates' => array_values(array_unique($all_rooms)),
                'image_candidates_count' => count($all_imgs), 'image_candidates' => $img_slice,
                'media_applied' => $media_result, 'amenities_applied' => false, 'visual_fallback' => null,
                'results' => $results, 'staged_at' => gmdate('c'),
            ];
            if ($apply_amenities && !empty($payload['matched_amenities'])) {
                wp_set_object_terms($post_id, $payload['matched_amenities'], 'amenities', true);
                $payload['amenities_applied'] = true;
            }
            $has_block = false;
            foreach ($results as $rr) { if (empty($rr['ok']) || (int) ($rr['http_code'] ?? 0) === 403 || empty($rr['image_candidates'])) { $has_block = true; break; } }
            if (empty($media_result['attached_ids']) && ($has_block || count($all_imgs) === 0)) {
                $payload['visual_fallback'] = self::build_visual_fallback($post_id, (string) $post->post_title);
            }
            update_post_meta($post_id, '_mad4b_web_fetch_candidates_v1', $payload);
            $scp = get_option(self::JOBS_OPT, []);
            if (is_array($scp) && is_array($scp['jobs'] ?? null)) {
                $changed = false; $now = gmdate('c');
                foreach ($scp['jobs'] as $i => $j) {
                    if ((int) ($j['entity_id'] ?? ($j['post_id'] ?? 0)) === $post_id) {
                        $scp['jobs'][$i]['web_fetch_status'] = !empty($payload['visual_fallback']) ? 'fallback_google_lens_ready' : 'published_non_blocking'; if (!empty($payload['visual_fallback'])) { $scp['jobs'][$i]['visual_fallback'] = $payload['visual_fallback']; }
                        $scp['jobs'][$i]['web_fetch_at'] = $now;
                        $scp['jobs'][$i]['web_fetch_counts'] = ['amenities' => count($payload['matched_amenities']), 'rooms' => count($payload['room_type_candidates']), 'images_found' => $payload['image_candidates_count'], 'images_attached' => count($media_result['attached_ids'])];
                        $scp['jobs'][$i]['audit_trail'][] = ['stage' => 'web_published_non_blocking', 'at' => $now, 'note' => sprintf('Published non-blocking: %d amenities (applied=%s), %d/%d images attached, %d room candidates.', count($payload['matched_amenities']), $payload['amenities_applied'] ? 'yes' : 'no', count($media_result['attached_ids']), $payload['image_candidates_count'], count($payload['room_type_candidates']))];
                        $changed = true;
                    }
                }
                if ($changed) { $scp['updated_at'] = $now; update_option(self::JOBS_OPT, $scp, false); }
            }
            return $payload;
        }

        public static function queue_manifest(int $limit = 100): array {
            $scp = get_option(self::JOBS_OPT, []); $items = []; $by_missing = [];
            foreach ((is_array($scp['jobs'] ?? null) ? $scp['jobs'] : []) as $j) {
                if (!is_array($j) || ($j['status'] ?? '') !== 'queued') { continue; }
                $mf = (array) ($j['missing_fields'] ?? ($j['gaps'] ?? []));
                foreach ($mf as $f) { $by_missing[$f] = ($by_missing[$f] ?? 0) + 1; }
                $items[] = ['post_id' => (int) ($j['post_id'] ?? ($j['entity_id'] ?? 0)), 'post_type' => (string) ($j['post_type'] ?? ($j['entity_type'] ?? '')), 'title' => (string) ($j['title'] ?? ''), 'gap' => (string) ($j['gap_id'] ?? ($j['gap_code'] ?? '')), 'missing_fields' => array_values($mf), 'web_fetch_status' => (string) ($j['web_fetch_status'] ?? 'not_fetched')];
            }
            return ['contract' => 'mad4b.web-fetch-queue.v1', 'publish_mode' => 'non_blocking_direct_publish', 'total_queued' => count($items), 'by_missing_field' => $by_missing, 'items' => array_slice($items, 0, max(1, $limit))];
        }

        public static function register_routes(): void {
            $perm = static fn(): bool => current_user_can('manage_options');
            register_rest_route(self::REST_NS, '/enrichment/web-fetch/queue', ['methods' => 'GET', 'permission_callback' => $perm, 'callback' => static fn(WP_REST_Request $r): WP_REST_Response => new WP_REST_Response(self::queue_manifest((int) ($r->get_param('limit') ?: 100)), 200)]);
            register_rest_route(self::REST_NS, '/enrichment/direct-price-status', ['methods' => 'GET', 'permission_callback' => $perm, 'callback' => static fn(): WP_REST_Response => new WP_REST_Response(self::direct_price_status_report(), 200)]);
            register_rest_route(self::REST_NS, '/enrichment/direct-price-source', ['methods' => 'POST', 'permission_callback' => $perm, 'callback' => static fn(WP_REST_Request $r): WP_REST_Response => new WP_REST_Response(self::set_direct_price_source_override((int) $r->get_param('post_id'), (string) $r->get_param('source_url'), (string) ($r->get_param('source_name') ?: ''), (int) ($r->get_param('ttl_days') ?: 0), filter_var($r->get_param('locked'), FILTER_VALIDATE_BOOLEAN), filter_var($r->get_param('recheck_now'), FILTER_VALIDATE_BOOLEAN)), 200)]);
            register_rest_route(self::REST_NS, '/enrichment/direct-price-recheck', ['methods' => 'POST', 'permission_callback' => $perm, 'callback' => static fn(WP_REST_Request $r): WP_REST_Response => new WP_REST_Response(((int) $r->get_param('post_id') > 0) ? self::recheck_direct_price_for_post((int) $r->get_param('post_id')) : self::recheck_expired_direct_prices($r->get_param('limit') ? (int) $r->get_param('limit') : 20), 200)]);
            register_rest_route(self::REST_NS, '/enrichment/direct-price-map', ['methods' => 'POST', 'permission_callback' => $perm, 'callback' => static fn(WP_REST_Request $r): WP_REST_Response => new WP_REST_Response(((int) $r->get_param('post_id') > 0) ? self::apply_direct_price_dynamic_mapping((int) $r->get_param('post_id'), (array) $r->get_param('candidate')) : self::apply_all_candidate_ready_direct_prices(), 200)]);
            register_rest_route(self::REST_NS, '/enrichment/reconcile', ['methods' => 'POST', 'permission_callback' => $perm, 'callback' => static fn(): WP_REST_Response => new WP_REST_Response(self::reconcile_queue_against_live_state(), 200)]);
            register_rest_route(self::REST_NS, '/enrichment/auto-research-trigger', ['methods' => 'POST', 'permission_callback' => $perm, 'callback' => static fn(WP_REST_Request $r): WP_REST_Response => new WP_REST_Response(self::run_auto_research_trigger((int) $r->get_param('post_id')), 200)]);
            register_rest_route(self::REST_NS, '/enrichment/vehicle-capacities', ['methods' => 'POST', 'permission_callback' => $perm, 'callback' => static fn(WP_REST_Request $r): WP_REST_Response => new WP_REST_Response(((int) $r->get_param('post_id') > 0) ? self::enrich_vehicle_capacities_for_post((int) $r->get_param('post_id')) : self::enrich_all_pending_vehicle_jobs(), 200)]);
            register_rest_route(self::REST_NS, '/enrichment/maps-disambiguate', ['methods' => 'POST', 'permission_callback' => $perm, 'callback' => static fn(WP_REST_Request $r): WP_REST_Response => new WP_REST_Response(self::build_maps_disambiguation((int) $r->get_param('post_id'), (string) ($r->get_param('title') ?: ''), ['city' => (string) $r->get_param('city'), 'place_id' => (string) $r->get_param('place_id'), 'address' => (string) $r->get_param('address'), 'phone' => (string) $r->get_param('phone'), 'official_url' => (string) $r->get_param('official_url'), 'rating_note' => (string) $r->get_param('rating_note'), 'city_verified' => filter_var($r->get_param('city_verified'), FILTER_VALIDATE_BOOLEAN)]), 200)]);
            register_rest_route(self::REST_NS, '/enrichment/web-fetch', ['methods' => 'POST', 'permission_callback' => $perm, 'callback' => static fn(WP_REST_Request $r): WP_REST_Response => new WP_REST_Response(self::stage_for_post((int) $r->get_param('post_id'), (array) $r->get_param('urls'), $r->get_param('apply_amenities') === null ? true : filter_var($r->get_param('apply_amenities'), FILTER_VALIDATE_BOOLEAN), $r->get_param('apply_media') === null ? true : filter_var($r->get_param('apply_media'), FILTER_VALIDATE_BOOLEAN), $r->get_param('max_images') ? (int) $r->get_param('max_images') : 6), 200)]);
        }

        public static function cli($args, $assoc_args): void {
            $sub = $args[0] ?? 'queue';
            if ($sub === 'direct-price-status') {
                WP_CLI::line(wp_json_encode(self::direct_price_status_report(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
                return;
            }
            if ($sub === 'direct-price-recheck') {
                $target = $args[1] ?? 'all';
                $res = ($target !== 'all' && ctype_digit((string) $target)) ? self::recheck_direct_price_for_post((int) $target) : self::recheck_expired_direct_prices(isset($assoc_args['limit']) ? (int) $assoc_args['limit'] : 20);
                WP_CLI::line(wp_json_encode($res, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
                return;
            }
            if ($sub === 'direct-price-source' && count($args) >= 3) {
                $res = self::set_direct_price_source_override((int) $args[1], (string) $args[2], (string) ($assoc_args['name'] ?? ''), isset($assoc_args['ttl']) ? (int) $assoc_args['ttl'] : 0, isset($assoc_args['lock']), isset($assoc_args['recheck']));
                WP_CLI::line(wp_json_encode($res, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
                return;
            }
            if ($sub === 'direct-price') {
                WP_CLI::line(wp_json_encode(self::apply_all_candidate_ready_direct_prices(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
                return;
            }
            if ($sub === 'reconcile') {
                WP_CLI::line(wp_json_encode(self::reconcile_queue_against_live_state(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
                return;
            }
            if ($sub === 'trigger') {
                $target = $args[1] ?? 'all';
                $pid = ($target !== 'all' && ctype_digit((string) $target)) ? (int) $target : 0;
                $res = self::run_auto_research_trigger($pid);
                WP_CLI::line(wp_json_encode($res, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
                return;
            }
            if ($sub === 'vehicles') {
                $target = $args[1] ?? 'all';
                $res = ($target !== 'all' && ctype_digit((string) $target)) ? self::enrich_vehicle_capacities_for_post((int) $target) : self::enrich_all_pending_vehicle_jobs();
                WP_CLI::line(wp_json_encode($res, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
                return;
            }
            if ($sub === 'maps' && count($args) >= 2) {
                $res = self::build_maps_disambiguation((int) $args[1], '', [
                    'city' => (string) ($assoc_args['city'] ?? ''),
                    'place_id' => (string) ($assoc_args['place-id'] ?? ''),
                    'address' => (string) ($assoc_args['address'] ?? ''),
                    'phone' => (string) ($assoc_args['phone'] ?? ''),
                    'official_url' => (string) ($assoc_args['url'] ?? ''),
                    'rating_note' => (string) ($assoc_args['note'] ?? ''),
                    'city_verified' => isset($assoc_args['verified']),
                ]);
                WP_CLI::line(wp_json_encode($res, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
                return;
            }
            $res = ($sub === 'url' && count($args) >= 3) ? self::stage_for_post((int) $args[1], array_slice($args, 2), !isset($assoc_args['no-apply-amenities']), !isset($assoc_args['no-apply-media']), isset($assoc_args['max-images']) ? max(1, (int) $assoc_args['max-images']) : 6) : self::queue_manifest(isset($assoc_args['limit']) ? (int) $assoc_args['limit'] : 20);
            WP_CLI::line(wp_json_encode($res, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        }

        public static function boot(): void {
            add_action('rest_api_init', [self::class, 'register_routes']);
            add_action('mad4b_scp_enrichment_sweep', [self::class, 'run_auto_research_trigger']);
            add_action('mad4b_scp_enrichment_sweep', [self::class, 'recheck_expired_direct_prices']);
            if (defined('WP_CLI') && WP_CLI && class_exists('WP_CLI')) { WP_CLI::add_command('mad4b enrichment-fetch', [self::class, 'cli']); }
        }
    }
    MAD4B_Web_Enrichment_Fetcher_V1::boot();
}
