<?php
/**
 * Module: MAD4B Fleet Termmeta Sync V1
 * Description: Insert-only CLI, REST, MCP/Abilities, and PHP API for FAQ, geo, vehicle, and media termmeta synchronization across sites.
 * Version: 1.1.0
 */
if (!defined('ABSPATH') && !defined('MAD4B_TERMMETA_SYNC_HERMETIC')) { return; }

if (!class_exists('Mad4b_Fleet_Termmeta_Sync_V1')) {
    final class Mad4b_Fleet_Termmeta_Sync_V1
    {
        public const VERSION = '1.1.0';
        public const REST_NS = 'mad4b/v1';

        public static function allowed_groups(): array { return ['faq', 'geo', 'vehicle', 'media']; }

        public static function media_meta_keys(): array { return ['tour_types_image', 'featured_image', 'thumbnail_id']; }

        public static function classify_meta_key(string $k): ?string
        {
            if ($k === 'mad4b_term_faq_items') return 'faq';
            if ($k === 'mad4b_geo_city_source_v1') return 'geo';
            if ($k === 'mad4b_vehicle_dispatch_mode' || strpos($k, 'mad4b_vehicle_cost_') === 0) return 'vehicle';
            if (in_array($k, self::media_meta_keys(), true)) return 'media';
            return null;
        }

        public static function is_excluded_qa_slug(string $slug): bool
        {
            $s = strtolower(trim($slug));
            return $s === '' || strpos($s, 'qa-hybrid-policy-scope-') === 0 || strpos($s, 'qa-') === 0;
        }

        public static function normalize_groups(array $groups): array
        {
            $allowed = self::allowed_groups();
            $out = [];
            foreach ($groups as $g) {
                $c = strtolower(trim((string) $g));
                if (in_array($c, $allowed, true) && !in_array($c, $out, true)) $out[] = $c;
            }
            return $out ?: $allowed;
        }

        public static function extract_media_descriptor(string $url): array
        {
            $path = (string) parse_url(trim($url), PHP_URL_PATH);
            $rel = preg_match('#/wp-content/uploads/(.+)$#', $path, $m) ? rawurldecode($m[1]) : '';
            $base = $path !== '' ? rawurldecode(basename($path)) : '';
            return ['rel' => $rel, 'basename' => $base];
        }

        private static function is_valid_local_attachment(int $att_id): bool
        {
            if ($att_id <= 0 || !function_exists('get_attached_file')) return false;
            $f = get_attached_file($att_id);
            return is_string($f) && $f !== '' && file_exists($f);
        }

        public static function can_manage(): bool
        {
            return function_exists('current_user_can') && current_user_can('manage_options');
        }

        private static function where_sql(array $groups): string
        {
            $c = [];
            foreach ($groups as $g) {
                if ($g === 'faq') $c[] = "tm.meta_key = 'mad4b_term_faq_items'";
                elseif ($g === 'geo') $c[] = "tm.meta_key = 'mad4b_geo_city_source_v1'";
                elseif ($g === 'vehicle') $c[] = "(tm.meta_key = 'mad4b_vehicle_dispatch_mode' OR tm.meta_key LIKE 'mad4b_vehicle_cost_%')";
                elseif ($g === 'media') $c[] = "tm.meta_key IN ('tour_types_image', 'featured_image', 'thumbnail_id')";
            }
            return $c ? '(' . implode(' OR ', $c) . ')' : '1=0';
        }

        public static function audit_counts(): array
        {
            global $wpdb;
            $p = $wpdb->prefix;
            $rows = (array) $wpdb->get_results("SELECT t.slug, tm.meta_key FROM {$p}termmeta tm JOIN {$p}term_taxonomy tt ON tt.term_id=tm.term_id JOIN {$p}terms t ON t.term_id=tm.term_id WHERE " . self::where_sql(self::allowed_groups()), ARRAY_A);
            $counts = ['faq' => 0, 'geo' => 0, 'vehicle' => 0, 'media' => 0];
            $excluded = 0;
            foreach ($rows as $r) {
                if (self::is_excluded_qa_slug((string) ($r['slug'] ?? ''))) { $excluded++; continue; }
                $g = self::classify_meta_key((string) ($r['meta_key'] ?? ''));
                if ($g !== null) $counts[$g]++;
            }
            $pol = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}termmeta WHERE meta_key='mad4b_pricing_policy_ids'");
            return ['ok' => true, 'version' => self::VERSION, 'site' => function_exists('home_url') ? home_url() : '', 'counts' => $counts, 'excluded_qa_rows' => $excluded, 'policy_test_rows' => $pol, 'supported_groups' => self::allowed_groups()];
        }

        public static function export_payload(array $groups = []): array
        {
            global $wpdb;
            $p = $wpdb->prefix;
            $active = self::normalize_groups($groups);
            $rows = (array) $wpdb->get_results("SELECT tt.taxonomy, t.slug, t.name, tt.description, pt.slug AS parent_slug, tr.language_code, tm.meta_key, tm.meta_value FROM {$p}termmeta tm JOIN {$p}term_taxonomy tt ON tt.term_id=tm.term_id JOIN {$p}terms t ON t.term_id=tm.term_id LEFT JOIN {$p}terms pt ON pt.term_id=tt.parent AND tt.parent>0 LEFT JOIN {$p}icl_translations tr ON tr.element_id=tt.term_taxonomy_id AND tr.element_type=CONCAT('tax_', tt.taxonomy) WHERE " . self::where_sql($active) . " ORDER BY tt.taxonomy, t.slug, tm.meta_key", ARRAY_A);
            $terms = []; $metas = []; $excluded = 0;
            foreach ($rows as $r) {
                $slug = (string) ($r['slug'] ?? '');
                if (self::is_excluded_qa_slug($slug)) { $excluded++; continue; }
                $tax = (string) $r['taxonomy'];
                $tk = $tax . '|' . $slug;
                if (!isset($terms[$tk])) {
                    $terms[$tk] = ['taxonomy' => $tax, 'slug' => $slug, 'name' => (string) $r['name'], 'description' => (string) $r['description'], 'parent_slug' => (string) ($r['parent_slug'] ?? ''), 'language_code' => (string) ($r['language_code'] ?? '')];
                }
                $mk = (string) $r['meta_key']; $mv = (string) $r['meta_value'];
                $entry = ['taxonomy' => $tax, 'slug' => $slug, 'meta_key' => $mk, 'meta_value' => $mv];
                if (self::classify_meta_key($mk) === 'media') {
                    $v = trim($mv); $u = '';
                    if ($v !== '' && $v !== '0' && ctype_digit($v)) {
                        if (!self::is_valid_local_attachment((int) $v)) continue;
                        $u = function_exists('wp_get_attachment_url') ? (string) wp_get_attachment_url((int) $v) : '';
                    } elseif (preg_match('#^https?://#i', $v)) { $u = $v; } else { continue; }
                    if ($u === '') continue;
                    $desc = self::extract_media_descriptor($u);
                    $entry['media_url'] = $u; $entry['media_rel_path'] = $desc['rel']; $entry['media_basename'] = $desc['basename'];
                }
                $metas[] = $entry;
            }
            return ['ok' => true, 'version' => self::VERSION, 'source_site' => function_exists('home_url') ? home_url() : '', 'groups' => $active, 'excluded_qa_rows' => $excluded, 'term_count' => count($terms), 'meta_count' => count($metas), 'terms' => array_values($terms), 'metas' => $metas];
        }

        public static function apply_payload(array $payload, array $groups = [], bool $create_terms = false, bool $dry_run = true): array
        {
            global $wpdb;
            $p = $wpdb->prefix;
            $active = self::normalize_groups($groups);
            $term_ids = [];
            $stats = ['terms_created' => 0, 'terms_existing' => 0, 'meta_inserted' => 0, 'meta_skipped' => 0, 'meta_missing' => 0, 'excluded_qa_rows' => 0, 'media_reused' => 0, 'media_imported' => 0, 'media_repaired_broken' => 0, 'media_unresolved' => 0];
            $by_rel = []; $by_base = []; $url_cache = [];
            if (in_array('media', $active, true)) {
                foreach ((array) $wpdb->get_results("SELECT pm.post_id, pm.meta_value FROM {$p}postmeta pm JOIN {$p}posts p ON p.ID=pm.post_id WHERE pm.meta_key='_wp_attached_file' AND p.post_type='attachment' ORDER BY pm.post_id ASC", ARRAY_A) as $ar) {
                    $aid = (int) $ar['post_id']; $rl = (string) $ar['meta_value'];
                    if (!isset($by_rel[$rl])) $by_rel[$rl] = $aid;
                    $bn = basename($rl); if (!isset($by_base[$bn])) $by_base[$bn] = $aid;
                }
                if (!$dry_run && defined('ABSPATH')) {
                    foreach (['file.php', 'media.php', 'image.php'] as $inc) { $fp = ABSPATH . 'wp-admin/includes/' . $inc; if (file_exists($fp)) require_once $fp; }
                }
            }
            foreach ((array) ($payload['terms'] ?? []) as $t) {
                if (!is_array($t)) continue;
                $tax = (string) ($t['taxonomy'] ?? ''); $slug = (string) ($t['slug'] ?? '');
                if ($tax === '' || self::is_excluded_qa_slug($slug)) continue;
                $ex = $wpdb->get_row($wpdb->prepare("SELECT t.term_id FROM {$p}terms t JOIN {$p}term_taxonomy tt ON tt.term_id=t.term_id WHERE tt.taxonomy=%s AND t.slug=%s LIMIT 1", $tax, $slug), ARRAY_A);
                if ($ex) { $term_ids[$tax . '|' . $slug] = (int) $ex['term_id']; $stats['terms_existing']++; continue; }
                if (!$create_terms || !function_exists('wp_insert_term')) continue;
                if ($dry_run) { $term_ids[$tax . '|' . $slug] = -1; $stats['terms_created']++; continue; }
                $pid = 0;
                if (!empty($t['parent_slug'])) {
                    $found_pid = $wpdb->get_var($wpdb->prepare("SELECT t.term_id FROM {$p}terms t JOIN {$p}term_taxonomy tt ON tt.term_id=t.term_id WHERE tt.taxonomy=%s AND t.slug=%s LIMIT 1", $tax, (string) $t['parent_slug']));
                    if ($found_pid) $pid = (int) $found_pid;
                }
                $res = wp_insert_term((string) ($t['name'] ?? $slug), $tax, ['slug' => $slug, 'description' => (string) ($t['description'] ?? ''), 'parent' => $pid]);
                if (!is_wp_error($res)) {
                    $term_ids[$tax . '|' . $slug] = (int) $res['term_id'];
                    $stats['terms_created']++;
                    if (!empty($t['language_code']) && function_exists('has_action') && has_action('wpml_set_element_language_details')) {
                        do_action('wpml_set_element_language_details', ['element_id' => (int) $res['term_taxonomy_id'], 'element_type' => 'tax_' . $tax, 'trid' => null, 'language_code' => (string) $t['language_code'], 'source_language_code' => null]);
                    }
                }
            }
            foreach ((array) ($payload['metas'] ?? []) as $m) {
                if (!is_array($m)) continue;
                $tax = (string) ($m['taxonomy'] ?? ''); $slug = (string) ($m['slug'] ?? ''); $mk = (string) ($m['meta_key'] ?? '');
                if (self::is_excluded_qa_slug($slug)) { $stats['excluded_qa_rows']++; continue; }
                $g = self::classify_meta_key($mk);
                if ($g === null || !in_array($g, $active, true)) continue;
                $tk = $tax . '|' . $slug;
                if (!isset($term_ids[$tk])) { $stats['meta_missing']++; continue; }
                $tid = $term_ids[$tk];
                if ($dry_run && $tid === -1) { $stats['meta_inserted']++; continue; }
                if ($g === 'media') {
                    $row = $wpdb->get_row($wpdb->prepare("SELECT meta_id, meta_value FROM {$p}termmeta WHERE term_id=%d AND meta_key=%s ORDER BY meta_id ASC LIMIT 1", $tid, $mk), ARRAY_A);
                    $cur = $row ? trim((string) $row['meta_value']) : ''; $was_broken = false;
                    if ($cur !== '' && $cur !== '0') {
                        if (ctype_digit($cur) && self::is_valid_local_attachment((int) $cur)) { $stats['meta_skipped']++; continue; }
                        if ($mk !== 'thumbnail_id' && preg_match('#^https?://#i', $cur)) { $stats['meta_skipped']++; continue; }
                        $was_broken = true;
                    }
                    $u = trim((string) ($m['media_url'] ?? '')); $rl = trim((string) ($m['media_rel_path'] ?? '')); $bn = trim((string) ($m['media_basename'] ?? ''));
                    if (($rl === '' || $bn === '') && $u !== '') { $dd = self::extract_media_descriptor($u); $rl = $rl ?: $dd['rel']; $bn = $bn ?: $dd['basename']; }
                    $ck = $u ?: ($rl ?: $bn); $att_id = $ck !== '' && isset($url_cache[$ck]) ? $url_cache[$ck] : 0;
                    if ($att_id === 0) {
                        foreach ([$by_rel[$rl] ?? 0, $by_base[$bn] ?? 0] as $cand) {
                            if ($cand > 0 && self::is_valid_local_attachment($cand)) { $att_id = $cand; $stats['media_reused']++; break; }
                        }
                        if ($att_id === 0 && $dry_run) { $att_id = -1; $stats['media_imported']++; }
                        elseif ($att_id === 0 && $u !== '' && function_exists('download_url') && function_exists('media_handle_sideload')) {
                            $pts = explode('/', $u); $lst = array_pop($pts); $su = implode('/', $pts) . '/' . rawurlencode(rawurldecode((string) $lst));
                            $tmp = download_url($su, 25);
                            if (!is_wp_error($tmp)) {
                                $nm = $bn ?: 'term-image.jpg'; $aid = media_handle_sideload(['name' => $nm, 'tmp_name' => $tmp], 0, (string) preg_replace('/\.[^.]+$/', '', $nm));
                                if (!is_wp_error($aid) && (int) $aid > 0) { $att_id = (int) $aid; if ($bn !== '') $by_base[$bn] = $att_id; $stats['media_imported']++; } else { @unlink($tmp); }
                            }
                        }
                        if ($ck !== '') $url_cache[$ck] = $att_id;
                        if ($att_id === 0) { $stats['media_unresolved']++; continue; }
                    }
                    if (!$dry_run) {
                        if ($row) $wpdb->update($p . 'termmeta', ['meta_value' => (string) $att_id], ['meta_id' => (int) $row['meta_id']], ['%s'], ['%d']);
                        else $wpdb->insert($p . 'termmeta', ['term_id' => $tid, 'meta_key' => $mk, 'meta_value' => (string) $att_id], ['%d', '%s', '%s']);
                    }
                    $stats['meta_inserted']++; if ($was_broken) $stats['media_repaired_broken']++; continue;
                }
                if ($wpdb->get_var($wpdb->prepare("SELECT meta_id FROM {$p}termmeta WHERE term_id=%d AND meta_key=%s LIMIT 1", $tid, $mk))) { $stats['meta_skipped']++; continue; }
                if (!$dry_run) $wpdb->insert($p . 'termmeta', ['term_id' => $tid, 'meta_key' => $mk, 'meta_value' => (string) ($m['meta_value'] ?? '')], ['%d', '%s', '%s']);
                $stats['meta_inserted']++;
            }
            return ['ok' => true, 'version' => self::VERSION, 'site' => function_exists('home_url') ? home_url() : '', 'groups' => $active, 'dry_run' => $dry_run, 'create_missing_terms' => $create_terms, 'stats' => $stats];
        }

        public static function register_rest_routes(): void
        {
            if (!function_exists('register_rest_route')) return;
            register_rest_route(self::REST_NS, '/termmeta-sync/audit', ['methods' => 'GET', 'permission_callback' => [self::class, 'can_manage'], 'callback' => static fn(): array => self::audit_counts()]);
            register_rest_route(self::REST_NS, '/termmeta-sync/export', ['methods' => 'GET', 'permission_callback' => [self::class, 'can_manage'], 'callback' => static function ($req): array {
                $raw = (string) ($req->get_param('groups') ?: '');
                return self::export_payload($raw !== '' ? explode(',', $raw) : []);
            }]);
            register_rest_route(self::REST_NS, '/termmeta-sync/apply', ['methods' => 'POST', 'permission_callback' => [self::class, 'can_manage'], 'callback' => static function ($req): array {
                $b = (array) $req->get_json_params();
                $payload = isset($b['payload']) && is_array($b['payload']) ? $b['payload'] : $b;
                return self::apply_payload($payload, (array) ($b['groups'] ?? []), !empty($b['create_missing_terms']), array_key_exists('dry_run', $b) ? (bool) $b['dry_run'] : true);
            }]);
        }

        public static function register_abilities(): void
        {
            if (!function_exists('wp_register_ability')) return;
            $defs = [
                'mad4b/termmeta-sync-audit' => ['Audit Fleet Termmeta Counts', 'mad4b-read', true, 'read', false, static fn(): array => self::audit_counts()],
                'mad4b/termmeta-sync-export' => ['Export Fleet Termmeta Payload', 'mad4b-read', true, 'read', false, static fn(array $in = []): array => self::export_payload((array) ($in['groups'] ?? []))],
                'mad4b/termmeta-sync-apply' => ['Apply Fleet Termmeta Payload (Insert-Only)', 'mad4b-write', false, 'write', true, static fn(array $in = []): array => self::apply_payload((array) ($in['payload'] ?? []), (array) ($in['groups'] ?? []), !empty($in['create_missing_terms']), array_key_exists('dry_run', $in) ? (bool) $in['dry_run'] : true)],
            ];
            foreach ($defs as $name => [$label, $cat, $ro, $surf, $mut, $cb]) {
                if (function_exists('wp_has_ability') && wp_has_ability($name)) continue;
                wp_register_ability($name, [
                    'label' => $label, 'description' => $label, 'category' => $cat,
                    'permission_callback' => [self::class, 'can_manage'], 'execute_callback' => $cb,
                    'input_schema' => ['type' => 'object', 'additionalProperties' => true],
                    'output_schema' => ['type' => 'object', 'additionalProperties' => true],
                    'meta' => ['public' => false, 'show_in_rest' => true, 'mcp' => ['public' => false, 'type' => 'tool', 'surface' => $surf, 'production_mutation_allowed' => $mut], 'annotations' => ['readonly' => $ro, 'destructive' => false, 'idempotent' => true]],
                ]);
            }
        }

        public static function boot(): void
        {
            if (function_exists('add_action')) {
                add_action('rest_api_init', [self::class, 'register_rest_routes']);
                add_action('wp_abilities_api_init', [self::class, 'register_abilities']);
            }
            if (defined('WP_CLI') && WP_CLI && class_exists('WP_CLI')) {
                WP_CLI::add_command('mad4b termmeta-sync audit', static fn() => WP_CLI::line(json_encode(self::audit_counts(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)));
                WP_CLI::add_command('mad4b termmeta-sync export', static fn(array $a, array $o) => WP_CLI::line(json_encode(self::export_payload(isset($o['groups']) ? explode(',', (string) $o['groups']) : []), JSON_UNESCAPED_SLASHES)));
                WP_CLI::add_command('mad4b termmeta-sync apply', static function (array $a, array $o): void {
                    $f = (string) ($o['file'] ?? '');
                    if ($f === '' || !is_readable($f)) WP_CLI::error('Provide readable --file=<path>.');
                    $p = json_decode((string) file_get_contents($f), true);
                    if (!is_array($p)) WP_CLI::error('Invalid JSON.');
                    WP_CLI::line(json_encode(self::apply_payload($p, isset($o['groups']) ? explode(',', (string) $o['groups']) : [], isset($o['create-terms']), isset($o['dry-run'])), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
                });
            }
        }
    }
    Mad4b_Fleet_Termmeta_Sync_V1::boot();
}
