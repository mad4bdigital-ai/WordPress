<?php
/** Official REST, WordPress Abilities (MCP), and WP-CLI operations for Tour Rate <-> Season reconciliation. */
defined('ABSPATH') || exit;

final class MAD4B_JetEngine_Rate_Season_Reconciliation_API_V1 {
    public const CONTRACT_AUDIT = 'mad4b.tour-rate-season-audit.v1';
    public const CONTRACT_RECONCILE = 'mad4b.tour-rate-season-reconcile.v1';
    public const CONTRACT_SYNC_TRANSLATIONS = 'mad4b.tour-rate-translations-sync.v1';
    public const ABILITY_AUDIT = 'mad4b/tour-rate-season-audit';
    public const ABILITY_RECONCILE = 'mad4b/tour-rate-season-reconcile';
    public const ABILITY_SYNC_TRANSLATIONS = 'mad4b/tour-rate-translations-sync';
    public const SYNC_OWNED_META = '_mad4b_rate_translation_sync_owned';

    public static function boot(): void {
        add_action('rest_api_init', [__CLASS__, 'register_rest_routes'], 25);
        add_action('wp_abilities_api_init', [__CLASS__, 'register_abilities'], 62);
        add_filter('mad4b_scp_remote_operation_catalog', [__CLASS__, 'project_abilities'], 31);
        if (defined('WP_CLI') && WP_CLI) {
            WP_CLI::add_command('mad4b tour-rate-seasons', [__CLASS__, 'cli']);
        }
    }

    public static function can_read(): bool {
        return current_user_can('manage_options') || current_user_can('edit_posts');
    }

    public static function can_write(): bool {
        if (!current_user_can('manage_options')) return false;
        $t = get_post_type_object('tour-rates');
        return $t && current_user_can($t->cap->edit_posts) && current_user_can($t->cap->publish_posts);
    }

    public static function register_rest_routes(): void {
        register_rest_route('mad4b/v1', '/tour-rate-seasons/audit', [
            'methods' => 'GET', 'permission_callback' => [__CLASS__, 'can_read'],
            'callback' => static fn(WP_REST_Request $r) => rest_ensure_response(self::audit([
                'tour_id' => $r->get_param('tour_id') !== null ? absint($r->get_param('tour_id')) : 0,
                'include_expired' => $r->get_param('include_expired') === null ? true : rest_sanitize_boolean($r->get_param('include_expired')),
                'limit' => $r->get_param('limit') !== null ? absint($r->get_param('limit')) : 200,
            ])),
        ]);
        register_rest_route('mad4b/v1', '/tour-rate-seasons/reconcile', [
            'methods' => 'POST', 'permission_callback' => [__CLASS__, 'can_write'],
            'callback' => static function (WP_REST_Request $r) {
                $body = $r->get_json_params();
                $res = self::reconcile(is_array($body) ? $body : []);
                return is_wp_error($res) ? $res : rest_ensure_response($res);
            },
        ]);        register_rest_route('mad4b/v1', '/tour-rate-seasons/sync-translations', [
            'methods' => 'POST', 'permission_callback' => [__CLASS__, 'can_write'],
            'callback' => static function (WP_REST_Request $r) {
                $body = $r->get_json_params();
                $res = self::sync_translations(is_array($body) ? $body : []);
                return is_wp_error($res) ? $res : rest_ensure_response($res);
            },
        ]);
    }

    private static function schema(bool $write): array {
        $props = [
            'tour_id' => ['type' => 'integer', 'minimum' => 0],
            'rate_ids' => ['type' => 'array', 'items' => ['type' => 'integer', 'minimum' => 1]],
            'include_expired' => ['type' => 'boolean'],
            'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 500],
        ];
        if ($write) {
            $props['expected_plan_sha256'] = ['type' => 'string', 'pattern' => '^[a-f0-9]{64}$'];
            $props['rollback_owned'] = ['type' => 'boolean'];
        }
        return ['type' => 'object', 'additionalProperties' => false, 'properties' => $props];
    }

    public static function register_abilities(): void {
        if (!function_exists('wp_register_ability')) return;
        foreach ([self::ABILITY_AUDIT => false, self::ABILITY_RECONCILE => true] as $name => $w) {
            if (function_exists('wp_has_ability') && wp_has_ability($name)) continue;
            wp_register_ability($name, [
                'label' => $w ? 'Reconcile Tour Rate Season Bindings' : 'Audit Tour Rate Season Bindings',
                'description' => $w
                    ? 'Bind missing season taxonomy terms on eligible tour-rates using expected_plan_sha256 from audit (or preview if omitted). Preserves manual assignments.'
                    : 'Read-only audit of published tour-rates missing season bindings and tours forced into fallback pricing. Returns compare-and-swap plan_sha256.',
                'category' => $w ? 'mad4b-write' : 'mad4b-read',
                'input_schema' => self::schema($w),
                'output_schema' => ['type' => 'object', 'additionalProperties' => true],
                'permission_callback' => [__CLASS__, $w ? 'can_write' : 'can_read'],
                'execute_callback' => static fn($in) => $w ? self::reconcile(is_array($in) ? $in : []) : self::audit(is_array($in) ? $in : []),
                'meta' => ['show_in_rest' => true, 'mcp' => ['public' => false, 'type' => 'tool', 'surface' => $w ? 'write' : 'read'], 'annotations' => ['readonly' => !$w, 'destructive' => false, 'idempotent' => true]],
            ]);
        }        if (!function_exists('wp_has_ability') || !wp_has_ability(self::ABILITY_SYNC_TRANSLATIONS)) {
            wp_register_ability(self::ABILITY_SYNC_TRANSLATIONS, [
                'label' => 'Sync Missing Translated Tour Rates (WPML)',
                'description' => 'Preview or create missing WPML-linked tour-rates translations for translated tours with tour_rates_status=1 whose source-language tour has active rates, binding translated tour/package/season IDs. Requires expected_plan_sha256 to apply.',
                'category' => 'mad4b-write',
                'input_schema' => ['type' => 'object', 'additionalProperties' => false, 'properties' => [
                    'lang' => ['type' => 'string', 'minLength' => 2, 'maxLength' => 10],
                    'tour_id' => ['type' => 'integer', 'minimum' => 0],
                    'expected_plan_sha256' => ['type' => 'string', 'pattern' => '^[a-f0-9]{64}$'],
                ]],
                'output_schema' => ['type' => 'object', 'additionalProperties' => true],
                'permission_callback' => [__CLASS__, 'can_write'],
                'execute_callback' => static fn($in) => self::sync_translations(is_array($in) ? $in : []),
                'meta' => ['show_in_rest' => true, 'mcp' => ['public' => false, 'type' => 'tool', 'surface' => 'write'], 'annotations' => ['readonly' => false, 'destructive' => false, 'idempotent' => true]],
            ]);
        }
    }

    public static function project_abilities(array $rows): array {
        if (!function_exists('wp_has_ability')) return $rows;
        foreach (['tour-rate-season-audit' => [self::ABILITY_AUDIT, false], 'tour-rate-season-reconcile' => [self::ABILITY_RECONCILE, true]] as $k => [$ab, $w]) {
            if (!wp_has_ability($ab) || isset($rows[$k])) continue;
            $rows[$k] = [
                'feature_id' => 'pricing-management', 'capability_tags' => ['pricing', 'tour-rate', 'season', $w ? 'reconcile' : 'audit', $w ? 'write' : 'read'],
                'provider' => 'mad4b-jetengine', 'status_ability' => self::ABILITY_AUDIT,
                'local_surface' => 'REST:mad4b/v1/tour-rate-seasons/' . ($w ? 'reconcile' : 'audit') . '; WP-CLI:mad4b tour-rate-seasons ' . ($w ? 'reconcile' : 'audit'),
                'remote_ability' => $ab, 'authority_surface' => $w ? 'mad4b-write' : 'mad4b-read', 'executor' => 'wordpress_native',
                'remote_mode' => $w ? 'reviewed_native_season_binding' : 'native_read_only', 'remote_caller_role' => $w ? 'owner' : 'operator',
                'production_policy' => $w ? 'deny' : 'allow', 'human_decision_required' => $w, 'registrar_id' => 'mad4b-jetengine', 'source_plugin' => 'mad4b-jetengine', 'trust_class' => 'informational',
            ];
        }
        if (wp_has_ability(self::ABILITY_SYNC_TRANSLATIONS) && !isset($rows['tour-rate-translations-sync'])) {
            $rows['tour-rate-translations-sync'] = [
                'feature_id' => 'pricing-management', 'capability_tags' => ['pricing', 'tour-rate', 'wpml', 'translations', 'sync', 'write'],
                'provider' => 'mad4b-jetengine', 'status_ability' => self::ABILITY_AUDIT,
                'local_surface' => 'REST:mad4b/v1/tour-rate-seasons/sync-translations; WP-CLI:mad4b tour-rate-seasons sync-translations',
                'remote_ability' => self::ABILITY_SYNC_TRANSLATIONS, 'authority_surface' => 'mad4b-write', 'executor' => 'wordpress_native',
                'remote_mode' => 'reviewed_native_rate_translation_sync', 'remote_caller_role' => 'owner',
                'production_policy' => 'deny', 'human_decision_required' => true, 'registrar_id' => 'mad4b-jetengine', 'source_plugin' => 'mad4b-jetengine', 'trust_class' => 'informational',
            ];
        }
        return $rows;
    }

    private static function collect_rate_ids(array $p): array {
        global $wpdb;
        $limit = max(1, min(500, (int)($p['limit'] ?? 200)));
        if (!empty($p['rate_ids']) && is_array($p['rate_ids'])) {
            $ids = array_values(array_unique(array_filter(array_map('absint', $p['rate_ids']))));
            sort($ids);
            return array_slice($ids, 0, $limit);
        }
        $tid = absint($p['tour_id'] ?? 0);
        if ($tid > 0) {
            return array_map('intval', $wpdb->get_col($wpdb->prepare(
                "SELECT DISTINCT p.ID FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} pm ON pm.post_id=p.ID WHERE p.post_type='tour-rates' AND p.post_status='publish' AND pm.meta_key='related_tour_id' AND pm.meta_value=%s ORDER BY p.ID ASC LIMIT %d",
                (string)$tid, $limit
            )));
        }
        return array_map('intval', $wpdb->get_col($wpdb->prepare(
            "SELECT ID FROM {$wpdb->posts} WHERE post_type='tour-rates' AND post_status='publish' ORDER BY ID ASC LIMIT %d", $limit
        )));
    }

    public static function audit(array $p = []): array {
        $inc_exp = array_key_exists('include_expired', $p) ? (bool)$p['include_expired'] : true;
        $now = time(); $items = []; $pairs = []; $tours = [];
        $sum = ['total_rates' => 0, 'bindable_count' => 0, 'already_linked_count' => 0, 'manual_assigned_count' => 0, 'unmatched_count' => 0, 'tours_in_fallback_count' => 0];
        foreach (self::collect_rate_ids($p) as $rid) {
            if (get_post_type($rid) !== 'tour-rates' || get_post_status($rid) !== 'publish') continue;
            $end = (int)get_post_meta($rid, 'tour_rate_end_date', true);
            $exp = $end > 0 && $end < $now;
            if (!$inc_exp && $exp) continue;
            $sum['total_rates']++;
            $tid = absint(get_post_meta($rid, 'related_tour_id', true));
            $res = MAD4B_JetEngine_Rate_Season_Term_Matcher_V1::resolve($rid);
            $terms = wp_get_object_terms($rid, 'season', ['fields' => 'ids']);
            $has = !is_wp_error($terms) && !empty($terms);
            $auto = get_post_meta($rid, MAD4B_JetEngine_Rate_Season_Term_Matcher_V1::AUTO_META, true);
            $owned = is_array($auto) ? (int)($auto['term_id'] ?? 0) : 0;
            $st = (string)($res['status'] ?? 'unresolved');
            $can = !empty($res['can_bind']) && $st === 'inherited';
            $target = (int)($res['term_id'] ?? 0);
            $needs = $can && (!$has || ($owned > 0 && $owned !== $target));
            if ($st === 'assigned') $sum['manual_assigned_count']++;
            elseif ($can && !$needs) $sum['already_linked_count']++;
            elseif ($needs) { $sum['bindable_count']++; $pairs[] = ['rate_id' => $rid, 'term_id' => $target]; if ($tid > 0) $tours[$tid] = true; }
            else $sum['unmatched_count']++;
            $items[] = ['rate_id' => $rid, 'tour_id' => $tid, 'status' => $st, 'has_season_term' => $has, 'needs_bind' => $needs, 'term_id' => $target ?: null, 'label' => (string)($res['label'] ?? ''), 'rate_start' => $res['rate_start'] ?? null, 'rate_end' => $res['rate_end'] ?? null, 'expired' => $exp];
        }
        $affected = [];
        foreach (array_keys($tours) as $tid) {
            $st_tour = self::resolve_tour_state((int)$tid);
            $sc = $st_tour['scenario_data'];
            $fb = is_array($sc) && (($sc['scenario'] ?? '') !== 'rates');
            if ($fb) $sum['tours_in_fallback_count']++;
            $affected[] = ['tour_id' => (int)$tid, 'lang' => $st_tour['lang'], 'slug' => (string)get_post_field('post_name', (int)$tid), 'scenario' => $sc['scenario'] ?? 'unknown', 'source' => $sc['source'] ?? 'unknown', 'in_fallback' => $fb];
        }
        $gaps = self::collect_health_gaps($items, $p);
        $sum['missing_related_tour_count'] = count($gaps['missing_related_tour_ids']);
        $sum['missing_package_term_count'] = count($gaps['missing_package_term_ids']);
        $sum['tours_missing_rates_in_language_count'] = count($gaps['tours_missing_rates_in_language']);
        return ['contract' => self::CONTRACT_AUDIT, 'plan_sha256' => hash('sha256', wp_json_encode(['origin' => home_url(), 'pairs' => $pairs])), 'summary' => $sum, 'health_gaps' => $gaps, 'affected_tours' => $affected, 'items' => $items];
    }

    private static function resolve_tour_state(int $tid): array {
        $prev = apply_filters('wpml_current_language', null);
        $det = apply_filters('wpml_post_language_details', null, $tid);
        $lang = (is_array($det) && !empty($det['language_code'])) ? (string)$det['language_code'] : '';
        if ($lang !== '' && $prev && $lang !== $prev) do_action('wpml_switch_language', $lang);
        $sc = function_exists('shared_tour_presentation_scenario_v2') ? shared_tour_presentation_scenario_v2($tid) : null;
        $q = function_exists('shared_lab_tour_price_resolve_uncached') ? shared_lab_tour_price_resolve_uncached($tid) : null;
        if ($lang !== '' && $prev && $lang !== $prev) do_action('wpml_switch_language', $prev);
        return ['lang' => $lang, 'scenario_data' => $sc, 'price_data' => $q];
    }

    private static function collect_health_gaps(array $items, array $p): array {
        global $wpdb;
        $miss_tour = []; $miss_pkg = [];
        foreach ($items as $it) {
            $rid = (int)$it['rate_id'];
            $tid = (int)$it['tour_id'];
            if ($tid <= 0 || get_post_status($tid) !== 'publish') $miss_tour[] = $rid;
            if ((int)get_post_meta($rid, 'related_package_term_id', true) <= 0) $miss_pkg[] = $rid;
        }
        $missing_in_lang = [];
        $scope_tid = absint($p['tour_id'] ?? 0);
        if (empty($p['rate_ids'])) {
            $sql = "SELECT DISTINCT p.ID FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} pm ON pm.post_id=p.ID WHERE p.post_type='tours-and-activities' AND p.post_status='publish' AND pm.meta_key='tour_rates_status' AND pm.meta_value='1'";
            $tour_ids = $scope_tid > 0 ? [$scope_tid] : array_map('intval', $wpdb->get_col($sql . " ORDER BY p.ID ASC LIMIT 500"));
            $linked_counts = [];
            $rows = $wpdb->get_results("SELECT pm.meta_value AS tid, COUNT(DISTINCT p.ID) AS cnt FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} pm ON pm.post_id=p.ID WHERE p.post_type='tour-rates' AND p.post_status='publish' AND pm.meta_key='related_tour_id' GROUP BY pm.meta_value", ARRAY_A);
            foreach (is_array($rows) ? $rows : [] as $r) $linked_counts[(int)$r['tid']] = (int)$r['cnt'];
            $def_lang = (string)(apply_filters('wpml_default_language', null) ?: 'en');
            foreach ($tour_ids as $tid) {
                if (($linked_counts[$tid] ?? 0) > 0) continue;
                $det = apply_filters('wpml_post_language_details', null, $tid);
                $lang = (is_array($det) && !empty($det['language_code'])) ? (string)$det['language_code'] : $def_lang;
                $src_id = (int)apply_filters('wpml_object_id', $tid, 'tours-and-activities', false, $def_lang);
                $src_rates = $src_id > 0 ? ($linked_counts[$src_id] ?? 0) : 0;
                if ($src_rates > 0 || (string)get_post_meta($tid, 'start_price', true) === '') {
                    $missing_in_lang[] = ['tour_id' => $tid, 'lang' => $lang, 'slug' => (string)get_post_field('post_name', $tid), 'source_tour_id' => $src_id ?: null, 'source_rate_count' => $src_rates];
                }
            }
        }
        return ['missing_related_tour_ids' => $miss_tour, 'missing_package_term_ids' => $miss_pkg, 'tours_missing_rates_in_language' => $missing_in_lang];
    }

    public static function reconcile(array $p = []) {
        if (!self::can_write()) return new WP_Error('forbidden', 'Insufficient permissions.', ['status' => 403]);
        $rb = !empty($p['rollback_owned']);
        $audit = self::audit($p);
        $exp = isset($p['expected_plan_sha256']) ? (string)$p['expected_plan_sha256'] : '';
        if ($exp === '') return ['contract' => self::CONTRACT_RECONCILE, 'applied' => false, 'preview_only' => true, 'plan_sha256' => $audit['plan_sha256'], 'summary' => $audit['summary'], 'affected_tours' => $audit['affected_tours']];
        if (!hash_equals($audit['plan_sha256'], $exp)) return new WP_Error('plan_changed_reaudit_required', 'Plan digest mismatch; re-audit first.', ['status' => 409, 'current_plan_sha256' => $audit['plan_sha256']]);
        $results = []; $counts = []; $touched = [];
        foreach ($audit['items'] as $it) {
            $rid = (int)$it['rate_id'];
            if (!$rb && empty($it['needs_bind'])) continue;
            $res = $rb ? MAD4B_JetEngine_Rate_Season_Term_Matcher_V1::rollback_owned($rid)
                       : MAD4B_JetEngine_Rate_Season_Term_Matcher_V1::bind_if_safe($rid, MAD4B_JetEngine_Rate_Season_Term_Matcher_V1::resolve($rid));
            $st = (string)($res['status'] ?? 'unknown');
            $counts[$st] = ($counts[$st] ?? 0) + 1;
            $results[] = array_merge(['rate_id' => $rid, 'tour_id' => (int)$it['tour_id']], $res);
            if (!empty($it['tour_id'])) $touched[(int)$it['tour_id']] = true;
        }
        $verified = [];
        foreach (array_keys($touched) as $tid) {
            $st_tour = self::resolve_tour_state((int)$tid);
            $sc = $st_tour['scenario_data']; $q = $st_tour['price_data'];
            $verified[] = ['tour_id' => (int)$tid, 'lang' => $st_tour['lang'], 'slug' => (string)get_post_field('post_name', (int)$tid), 'scenario' => $sc['scenario'] ?? 'unknown', 'source' => $q['source'] ?? ($sc['source'] ?? 'unknown'), 'best_final' => $q['best']['final'] ?? null, 'currency' => $q['currency'] ?? null];
        }
        return ['contract' => self::CONTRACT_RECONCILE, 'applied' => true, 'rollback_owned' => $rb, 'plan_sha256' => $audit['plan_sha256'], 'counts' => $counts, 'results' => $results, 'verified_tours' => $verified];
    }

    private static function plan_missing_translations(array $p): array {
        global $wpdb;
        $filter_lang = !empty($p['lang']) ? sanitize_key((string)$p['lang']) : '';
        $scope_tid = absint($p['tour_id'] ?? 0);
        $def_lang = (string)(apply_filters('wpml_default_language', null) ?: 'en');
        $sql = "SELECT DISTINCT p.ID FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} pm ON pm.post_id=p.ID WHERE p.post_type='tours-and-activities' AND p.post_status='publish' AND pm.meta_key='tour_rates_status' AND pm.meta_value='1'";
        $tour_ids = $scope_tid > 0 ? [$scope_tid] : array_map('intval', $wpdb->get_col($sql . " ORDER BY p.ID ASC LIMIT 500"));
        $planned = [];
        foreach ($tour_ids as $tid) {
            $det = apply_filters('wpml_post_language_details', null, $tid);
            $lang = (is_array($det) && !empty($det['language_code'])) ? (string)$det['language_code'] : '';
            if ($lang === '' || $lang === $def_lang) continue;
            if ($filter_lang !== '' && $lang !== $filter_lang) continue;
            $src_tid = (int)apply_filters('wpml_object_id', $tid, 'tours-and-activities', false, $def_lang);
            if ($src_tid <= 0 || $src_tid === $tid) continue;
            $src_rates = array_map('intval', $wpdb->get_col($wpdb->prepare(
                "SELECT DISTINCT p.ID FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} pm ON pm.post_id=p.ID WHERE p.post_type='tour-rates' AND p.post_status='publish' AND pm.meta_key='related_tour_id' AND pm.meta_value=%s ORDER BY p.ID ASC",
                (string)$src_tid
            )));
            foreach ($src_rates as $src_rid) {
                $existing = (int)apply_filters('wpml_object_id', $src_rid, 'tour-rates', false, $lang);
                if ($existing > 0 && get_post_status($existing) === 'publish') continue;
                $planned[] = ['source_rate_id' => $src_rid, 'source_tour_id' => $src_tid, 'target_tour_id' => $tid, 'lang' => $lang];
            }
        }
        return ['plan_sha256' => hash('sha256', wp_json_encode(['origin' => home_url(), 'planned' => $planned])), 'planned' => $planned];
    }

    public static function sync_translations(array $p = []) {
        if (!self::can_write()) return new WP_Error('forbidden', 'Insufficient permissions.', ['status' => 403]);
        global $sitepress;
        if (!is_object($sitepress) || !method_exists($sitepress, 'make_duplicate')) {
            return new WP_Error('wpml_unavailable', 'WPML make_duplicate is not available.', ['status' => 501]);
        }
        $plan = self::plan_missing_translations($p);
        $exp = isset($p['expected_plan_sha256']) ? (string)$p['expected_plan_sha256'] : '';
        if ($exp === '') {
            return ['contract' => self::CONTRACT_SYNC_TRANSLATIONS, 'applied' => false, 'preview_only' => true, 'plan_sha256' => $plan['plan_sha256'], 'planned_count' => count($plan['planned']), 'planned' => $plan['planned']];
        }
        if (!hash_equals($plan['plan_sha256'], $exp)) {
            return new WP_Error('plan_changed_reaudit_required', 'Plan digest mismatch; preview again first.', ['status' => 409, 'current_plan_sha256' => $plan['plan_sha256']]);
        }
        $created = []; $errors = []; $touched_tours = [];
        foreach ($plan['planned'] as $row) {
            $src_rid = (int)$row['source_rate_id'];
            $target_tid = (int)$row['target_tour_id'];
            $lang = (string)$row['lang'];
            $new_rid = (int)$sitepress->make_duplicate($src_rid, $lang);
            if ($new_rid <= 0 || is_wp_error($new_rid)) {
                $errors[] = ['source_rate_id' => $src_rid, 'target_tour_id' => $target_tid, 'lang' => $lang, 'error' => 'duplicate_failed'];
                continue;
            }
            update_post_meta($new_rid, 'related_tour_id', (string)$target_tid);
            $src_pkg = (int)get_post_meta($src_rid, 'related_package_term_id', true);
            $tr_pkg = $src_pkg > 0 ? (int)apply_filters('wpml_object_id', $src_pkg, 'package_levels', true, $lang) : 0;
            if ($tr_pkg > 0) update_post_meta($new_rid, 'related_package_term_id', (string)$tr_pkg);
            $src_seasons = wp_get_object_terms($src_rid, 'season', ['fields' => 'ids']);
            $tr_seasons = [];
            if (!is_wp_error($src_seasons) && is_array($src_seasons)) {
                foreach ($src_seasons as $st_id) {
                    $mapped = (int)apply_filters('wpml_object_id', (int)$st_id, 'season', true, $lang);
                    if ($mapped > 0) $tr_seasons[] = $mapped;
                }
            }
            if (!empty($tr_seasons)) {
                $prev_l = apply_filters('wpml_current_language', null);
                if ($prev_l && $prev_l !== $lang) do_action('wpml_switch_language', $lang);
                wp_set_object_terms($new_rid, array_values(array_unique($tr_seasons)), 'season', false);
                if ($prev_l && $prev_l !== $lang) do_action('wpml_switch_language', $prev_l);
            }
            update_post_meta($new_rid, self::SYNC_OWNED_META, ['source_rate_id' => $src_rid, 'target_tour_id' => $target_tid, 'lang' => $lang, 'synced_at' => gmdate('c')]);
            clean_post_cache($new_rid);
            $created[] = ['rate_id' => $new_rid, 'source_rate_id' => $src_rid, 'target_tour_id' => $target_tid, 'lang' => $lang, 'package_term_id' => $tr_pkg ?: null, 'season_term_ids' => $tr_seasons];
            $touched_tours[$target_tid] = true;
        }
        $verified = [];
        foreach (array_keys($touched_tours) as $tid) {
            clean_post_cache((int)$tid);
            $st_tour = self::resolve_tour_state((int)$tid);
            $sc = $st_tour['scenario_data']; $q = $st_tour['price_data'];
            $verified[] = ['tour_id' => (int)$tid, 'lang' => $st_tour['lang'], 'slug' => (string)get_post_field('post_name', (int)$tid), 'scenario' => $sc['scenario'] ?? 'unknown', 'source' => $q['source'] ?? ($sc['source'] ?? 'unknown'), 'best_final' => $q['best']['final'] ?? null, 'currency' => $q['currency'] ?? null];
        }
        return ['contract' => self::CONTRACT_SYNC_TRANSLATIONS, 'applied' => true, 'plan_sha256' => $plan['plan_sha256'], 'created_count' => count($created), 'error_count' => count($errors), 'created' => $created, 'errors' => $errors, 'verified_tours' => $verified];
    }

    public static function cli(array $args, array $assoc): void {
        $act = $args[0] ?? 'audit';
        $p = ['tour_id' => isset($assoc['tour_id']) ? absint($assoc['tour_id']) : 0, 'include_expired' => isset($assoc['include_expired']) ? (bool)(int)$assoc['include_expired'] : true, 'limit' => isset($assoc['limit']) ? absint($assoc['limit']) : 200];
        if ($act === 'audit') { WP_CLI::line(wp_json_encode(self::audit($p), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)); return; }
        $admins = get_users(['role' => 'administrator', 'number' => 1, 'fields' => 'ID']);
        if ($admins) wp_set_current_user((int)$admins[0]);
        if ($act === 'reconcile') {
            if (!empty($assoc['expected_plan_sha256'])) $p['expected_plan_sha256'] = (string)$assoc['expected_plan_sha256'];
            elseif (!empty($assoc['apply'])) $p['expected_plan_sha256'] = self::audit($p)['plan_sha256'];
            if (!empty($assoc['rollback_owned'])) $p['rollback_owned'] = true;
            $res = self::reconcile($p);
            if (is_wp_error($res)) WP_CLI::error($res->get_error_message());
            WP_CLI::line(wp_json_encode($res, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
            return;
        }
        if ($act === 'sync-translations') {
            $sp = ['tour_id' => $p['tour_id']];
            if (!empty($assoc['lang'])) $sp['lang'] = sanitize_key((string)$assoc['lang']);
            if (!empty($assoc['expected_plan_sha256'])) $sp['expected_plan_sha256'] = (string)$assoc['expected_plan_sha256'];
            elseif (!empty($assoc['apply'])) { $pre = self::sync_translations($sp); if (is_wp_error($pre)) WP_CLI::error($pre->get_error_message()); $sp['expected_plan_sha256'] = $pre['plan_sha256']; }
            $res = self::sync_translations($sp);
            if (is_wp_error($res)) WP_CLI::error($res->get_error_message());
            WP_CLI::line(wp_json_encode($res, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
            return;
        }
        WP_CLI::error('Usage: wp mad4b tour-rate-seasons <audit|reconcile|sync-translations> [--tour_id=<id>] [--lang=<code>] [--expected_plan_sha256=<sha256>] [--apply]');
    }
}
