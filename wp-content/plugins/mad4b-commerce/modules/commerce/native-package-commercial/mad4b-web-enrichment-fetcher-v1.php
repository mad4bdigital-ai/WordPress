<?php
/**
 * Plugin Name: MAD4B Web Enrichment Fetcher v1
 * Description: Safe HTTPS evidence-staging fetcher for GAP-DATA-001 (extracts JSON-LD, OpenGraph, room_types, amenities keywords, cruise sailing patterns, and image candidates without auto-publishing unverified prices or media).
 * Version: 1.0.0
 */
if (!defined('ABSPATH')) { exit; }
if (!class_exists('MAD4B_Web_Enrichment_Fetcher_V1', false)) {
    final class MAD4B_Web_Enrichment_Fetcher_V1 {
        const VERSION = '1.0.0';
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
                'free-wifi' => ['free wifi', 'free wi-fi', 'complimentary wi-fi', 'complimentary wifi'],
                'outdoor-swimming-pool' => ['outdoor swimming pool', 'outdoor pool', 'heated outdoor pool'],
                'swimming-pool' => ['swimming pool', 'rooftop pool', 'sundeck pool'],
                'rooftop-pool' => ['rooftop pool', 'sky pool'],
                'spa' => ['spa', 'wellness center', 'wellness centre', 'hammam'],
                'sauna' => ['sauna'], 'massage-room' => ['massage'],
                'gym' => ['fitness center', 'fitness centre', 'gym', 'health club'],
                'restaurant' => ['restaurant', 'dining'],
                'bar-lounge' => ['bar', 'lounge bar', 'pool bar'],
                'room-service' => ['room service', '24-hour room service'],
                '24-hour-front-desk' => ['24-hour front desk', '24-hour reception'],
                'concierge-service' => ['concierge'],
                'airport-shuttle' => ['airport shuttle', 'airport transfer'],
                'shuttle-service' => ['shuttle service'],
                'free-parking' => ['free parking', 'free private parking'],
                'private-parking' => ['private parking'], 'valet-parking' => ['valet parking'], 'parking' => ['parking'],
                'family-rooms' => ['family rooms', 'family room'],
                'non-smoking-rooms' => ['non-smoking rooms', 'non-smoking'],
                'air-conditioning' => ['air conditioning', 'air-conditioned'],
                'private-bathroom' => ['private bathroom', 'en-suite'],
                'elevator' => ['elevator', 'lift'],
                'executive-lounge' => ['executive lounge', 'club lounge'],
                'conference-room' => ['conference room', 'meeting room', 'banquet'],
                'business-services' => ['business center', 'business centre'],
                'laundry-service-on-site' => ['laundry'], 'dry-cleaning' => ['dry cleaning'], 'ironing-service' => ['ironing'],
                'luggage-storage' => ['luggage storage'], 'atm' => ['atm', 'cash machine'],
                'gift-shop' => ['gift shop', 'souvenir shop'], 'doctor-on-call' => ['doctor on call'],
                'nile-view' => ['nile view', 'nile river view'], 'river-view' => ['river view'],
                'sundeck' => ['sun deck', 'sundeck'], 'full-board' => ['full board'],
                'accessible-rooms-available' => ['wheelchair accessible', 'accessible rooms'],
                'keycard-entry-system' => ['key card access', 'keycard'], 'smoke-detector' => ['smoke alarm', 'smoke detector'],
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
            return $p['scheme'] . '://' . $p['host'] . '/' . ltrim($rel, '/');
        }

        private static function is_candidate_photo(string $url): bool {
            if ($url === '' || !preg_match('/^https?:\/\//i', $url)) { return false; }
            if (preg_match('/(logo|icon|sprite|avatar|badge|pixel|favicon|placeholder|svg)(\b|[._-])/i', $url)) { return false; }
            return (bool) preg_match('/\.(jpe?g|png|webp)(\?|$)/i', $url);
        }

        public static function fetch_and_extract(string $url): array {
            if (!self::is_safe_url($url)) {
                return ['url' => $url, 'ok' => false, 'error' => 'unsafe_or_invalid_url'];
            }
            $resp = wp_safe_remote_get($url, [
                'timeout' => 15, 'redirection' => 3,
                'user-agent' => 'MAD4B-Enrichment-Bot/1.0 (+https://tours.dev.mad4b.com)',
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
            foreach ($images as $iu => $tag) { $img_list[] = ['url' => $iu, 'source' => $tag, 'status' => 'pending_copyright_review']; }
            return [
                'url' => $url, 'ok' => true, 'http_code' => $code, 'og_title' => $og['title'] ?? '',
                'matched_amenities' => array_values(array_unique($matched_am)),
                'room_type_candidates' => array_values(array_unique($rooms)),
                'image_candidates' => $img_list, 'price_range_hints' => array_values(array_unique($prices)),
                'cruise_schedule_hints' => $cruise, 'fetched_at' => gmdate('c'),
            ];
        }

        public static function stage_for_post(int $post_id, array $urls, bool $apply_amenities = false): array {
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
            $payload = [
                'contract' => 'mad4b.web-fetch-candidates.v1', 'auto_approve_allowed' => false,
                'post_id' => $post_id, 'post_type' => $post->post_type, 'urls' => array_values($urls),
                'matched_amenities' => array_values(array_unique($all_am)),
                'room_type_candidates' => array_values(array_unique($all_rooms)),
                'image_candidates_count' => count($all_imgs),
                'image_candidates' => array_values(array_slice($all_imgs, 0, 30)),
                'results' => $results, 'staged_at' => gmdate('c'),
            ];
            update_post_meta($post_id, '_mad4b_web_fetch_candidates_v1', $payload);
            if ($apply_amenities && !empty($payload['matched_amenities'])) {
                wp_set_object_terms($post_id, $payload['matched_amenities'], 'amenities', true);
            }
            $scp = get_option(self::JOBS_OPT, []);
            if (is_array($scp) && is_array($scp['jobs'] ?? null)) {
                $changed = false; $now = gmdate('c');
                foreach ($scp['jobs'] as $i => $j) {
                    if ((int) ($j['entity_id'] ?? ($j['post_id'] ?? 0)) === $post_id) {
                        $scp['jobs'][$i]['web_fetch_status'] = 'candidates_staged';
                        $scp['jobs'][$i]['web_fetch_at'] = $now;
                        $scp['jobs'][$i]['web_fetch_counts'] = ['amenities' => count($payload['matched_amenities']), 'rooms' => count($payload['room_type_candidates']), 'images' => $payload['image_candidates_count']];
                        $scp['jobs'][$i]['audit_trail'][] = ['stage' => 'web_candidates_staged', 'at' => $now, 'note' => sprintf('Staged %d amenity matches, %d room candidates, %d image candidates (pending review).', count($payload['matched_amenities']), count($payload['room_type_candidates']), $payload['image_candidates_count'])];
                        $changed = true;
                    }
                }
                if ($changed) { $scp['updated_at'] = $now; update_option(self::JOBS_OPT, $scp, false); }
            }
            return $payload;
        }

        public static function queue_manifest(int $limit = 100): array {
            $scp = get_option(self::JOBS_OPT, []);
            $items = []; $by_missing = [];
            foreach ((is_array($scp['jobs'] ?? null) ? $scp['jobs'] : []) as $j) {
                if (!is_array($j) || ($j['status'] ?? '') !== 'queued') { continue; }
                $mf = (array) ($j['missing_fields'] ?? ($j['gaps'] ?? []));
                foreach ($mf as $f) { $by_missing[$f] = ($by_missing[$f] ?? 0) + 1; }
                $items[] = [
                    'post_id' => (int) ($j['post_id'] ?? ($j['entity_id'] ?? 0)),
                    'post_type' => (string) ($j['post_type'] ?? ($j['entity_type'] ?? '')),
                    'title' => (string) ($j['title'] ?? ''),
                    'gap' => (string) ($j['gap_id'] ?? ($j['gap_code'] ?? '')),
                    'missing_fields' => array_values($mf),
                    'web_fetch_status' => (string) ($j['web_fetch_status'] ?? 'not_fetched'),
                ];
            }
            return ['contract' => 'mad4b.web-fetch-queue.v1', 'total_queued' => count($items), 'by_missing_field' => $by_missing, 'items' => array_slice($items, 0, max(1, $limit))];
        }

        public static function register_routes(): void {
            $perm = static fn(): bool => current_user_can('manage_options');
            register_rest_route(self::REST_NS, '/enrichment/web-fetch/queue', ['methods' => 'GET', 'permission_callback' => $perm, 'callback' => static fn(WP_REST_Request $r): WP_REST_Response => new WP_REST_Response(self::queue_manifest((int) ($r->get_param('limit') ?: 100)), 200)]);
            register_rest_route(self::REST_NS, '/enrichment/web-fetch', ['methods' => 'POST', 'permission_callback' => $perm, 'callback' => static fn(WP_REST_Request $r): WP_REST_Response => new WP_REST_Response(self::stage_for_post((int) $r->get_param('post_id'), (array) $r->get_param('urls'), filter_var($r->get_param('apply_amenities'), FILTER_VALIDATE_BOOLEAN)), 200)]);
        }

        public static function cli($args, $assoc_args): void {
            $sub = $args[0] ?? 'queue';
            $res = ($sub === 'url' && count($args) >= 3) ? self::stage_for_post((int) $args[1], array_slice($args, 2), isset($assoc_args['apply-amenities'])) : self::queue_manifest(isset($assoc_args['limit']) ? (int) $assoc_args['limit'] : 20);
            WP_CLI::line(wp_json_encode($res, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        }

        public static function boot(): void {
            add_action('rest_api_init', [self::class, 'register_routes']);
            if (defined('WP_CLI') && WP_CLI && class_exists('WP_CLI')) { WP_CLI::add_command('mad4b enrichment-fetch', [self::class, 'cli']); }
        }
    }
    MAD4B_Web_Enrichment_Fetcher_V1::boot();
}
