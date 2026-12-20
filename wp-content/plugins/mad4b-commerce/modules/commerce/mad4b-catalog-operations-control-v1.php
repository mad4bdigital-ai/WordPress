<?php
/**
 * MAD4B Unified Catalog & Operations Control Plane V1 (PHP 7.4+ compatible).
 * Covers: destination-activation, service-activation, tour_public_status,
 * featured-image readiness, JetSmartFilters destinations alignment, and
 * hierarchical taxonomy ancestor closure across CLI, REST, WP Abilities, and Admin UI.
 */
defined('ABSPATH') || exit;
if (class_exists('MAD4B_Catalog_Operations_Control_V1', false)) { return; }

final class MAD4B_Catalog_Operations_Control_V1 {
    public const NS = 'mad4b/v1';
    public const OPT_DEST_ACTIVATION = 'destination-activation';
    public const OPT_SERVICE_ACTIVATION = 'service-activation';
    public const META_PUBLIC_STATUS = 'tour_public_status';

    private const ALLOWED_SERVICES = ['tours', 'properties', 'transportations', 'packages', 'cruises'];
    private const ALLOWED_CHANNEL_MODES = ['standalone_and_tour', 'standalone_only', 'tour_only', 'disabled'];
    private const ALLOWED_CPTS = ['tours-and-activities', 'properties', 'transportations', 'attractions'];
    private const ALLOWED_JSF_TAX = 'destinations';

    public static function boot(): void {
        add_action('rest_api_init', [self::class, 'register_rest_routes']);
        add_action('wp_abilities_api_categories_init', [self::class, 'register_ability_category']);
        add_action('wp_abilities_api_init', [self::class, 'register_abilities']);
        add_action('admin_menu', [self::class, 'register_admin_page']);
        if (defined('WP_CLI') && WP_CLI && class_exists('WP_CLI')) {
            WP_CLI::add_command('mad4b catalog-ops', [self::class, 'cli_dispatch']);
        }
    }

    public static function manageable(): bool {
        return function_exists('current_user_can') && current_user_can('manage_options');
    }

    private static function invalidate_caches(): void {
        if (function_exists('wp_cache_flush')) { wp_cache_flush(); }
        if (function_exists('do_action')) {
            do_action('litespeed_purge_all');
            do_action('mad4b/catalog_ops/caches_invalidated');
        }
    }

    private static function int_list($raw): array {
        if (!is_array($raw)) {
            $raw = (is_string($raw) && trim($raw) !== '') ? explode(',', $raw) : [];
        }
        $out = [];
        foreach ($raw as $v) {
            $id = (int) $v;
            if ($id > 0) { $out[$id] = $id; }
        }
        return array_values($out);
    }

    public static function get_destination_activation(): array {
        $opt = get_option(self::OPT_DEST_ACTIVATION, []);
        if (!is_array($opt)) { $opt = []; }
        return [
            'option'              => self::OPT_DEST_ACTIVATION,
            'active_continents'   => self::int_list($opt['active_continents'] ?? []),
            'active_countries'    => self::int_list($opt['active_countries'] ?? []),
            'active_governorates' => self::int_list($opt['active_governorates'] ?? []),
        ];
    }

    public static function set_destination_activation(array $in): array {
        $dry = !empty($in['dry_run']);
        $cur = get_option(self::OPT_DEST_ACTIVATION, []);
        if (!is_array($cur)) { $cur = []; }
        $before = self::get_destination_activation();
        $next = $cur;
        foreach (['active_continents', 'active_countries', 'active_governorates'] as $k) {
            if (array_key_exists($k, $in) && $in[$k] !== null) {
                $next[$k] = self::int_list($in[$k]);
            }
        }
        $changed = ($next !== $cur);
        if (!$dry && $changed) {
            update_option(self::OPT_DEST_ACTIVATION, $next, false);
            self::invalidate_caches();
        }
        return [
            'ok' => true, 'dry_run' => $dry, 'changed' => $changed, 'before' => $before,
            'after' => [
                'option'              => self::OPT_DEST_ACTIVATION,
                'active_continents'   => self::int_list($next['active_continents'] ?? []),
                'active_countries'    => self::int_list($next['active_countries'] ?? []),
                'active_governorates' => self::int_list($next['active_governorates'] ?? []),
            ],
        ];
    }

    public static function get_service_activation(): array {
        $opt = get_option(self::OPT_SERVICE_ACTIVATION, []);
        if (!is_array($opt)) { $opt = []; }
        return [
            'option'                       => self::OPT_SERVICE_ACTIVATION,
            'active_services'              => array_values(array_intersect(self::ALLOWED_SERVICES, array_map('strval', (array) ($opt['active_services'] ?? [])))),
            'properties_channel_mode'      => (string) ($opt['properties_channel_mode'] ?? ''),
            'transportations_channel_mode' => (string) ($opt['transportations_channel_mode'] ?? ''),
            'discovery_enabled'            => (string) ($opt['discovery_enabled'] ?? ''),
            'operating_country_ids'        => self::int_list($opt['operating_country_ids'] ?? []),
        ];
    }

    public static function set_service_activation(array $in) {
        $dry = !empty($in['dry_run']);
        $cur = get_option(self::OPT_SERVICE_ACTIVATION, []);
        if (!is_array($cur)) { $cur = []; }
        $next = $cur;
        if (array_key_exists('active_services', $in)) {
            $raw = is_array($in['active_services']) ? $in['active_services'] : array_filter(array_map('trim', explode(',', (string) $in['active_services'])));
            $valid = [];
            foreach ($raw as $svc) {
                $svc = sanitize_key((string) $svc);
                if (!in_array($svc, self::ALLOWED_SERVICES, true)) {
                    return new WP_Error('invalid_service', 'Unsupported service: ' . $svc, ['status' => 400]);
                }
                $valid[$svc] = $svc;
            }
            $next['active_services'] = array_values($valid);
        }
        foreach (['properties_channel_mode', 'transportations_channel_mode'] as $mk) {
            if (array_key_exists($mk, $in)) {
                $mode = sanitize_key((string) $in[$mk]);
                if (!in_array($mode, self::ALLOWED_CHANNEL_MODES, true)) {
                    return new WP_Error('invalid_channel_mode', 'Unsupported mode: ' . $mode, ['status' => 400]);
                }
                $next[$mk] = $mode;
            }
        }
        if (array_key_exists('discovery_enabled', $in)) {
            $val = sanitize_key((string) $in['discovery_enabled']);
            if (!in_array($val, ['enabled', 'disabled'], true)) {
                return new WP_Error('invalid_discovery_mode', 'discovery_enabled must be enabled or disabled', ['status' => 400]);
            }
            $next['discovery_enabled'] = $val;
        }
        if (array_key_exists('operating_country_ids', $in)) {
            $next['operating_country_ids'] = self::int_list($in['operating_country_ids']);
        }
        $changed = ($next !== $cur);
        if (!$dry && $changed) {
            update_option(self::OPT_SERVICE_ACTIVATION, $next, false);
            self::invalidate_caches();
        }
        return ['ok' => true, 'dry_run' => $dry, 'changed' => $changed, 'after' => self::get_service_activation()];
    }

    public static function audit_tour_visibility(array $in = []): array {
        $pt = sanitize_key((string) ($in['post_type'] ?? 'tours-and-activities'));
        if (!in_array($pt, self::ALLOWED_CPTS, true)) { $pt = 'tours-and-activities'; }
        $limit = max(1, min(500, (int) ($in['limit'] ?? 200)));
        $ids = get_posts(['post_type' => $pt, 'post_status' => ['publish'], 'posts_per_page' => $limit, 'fields' => 'ids', 'suppress_filters' => true, 'no_found_rows' => true]);
        $counts = ['public_1' => 0, 'hidden_0' => 0, 'unset' => 0, 'other' => 0];
        $unset = [];
        foreach ($ids as $pid) {
            $v = get_post_meta((int) $pid, self::META_PUBLIC_STATUS, true);
            if ($v === '1' || $v === 1 || $v === 'true') { $counts['public_1']++; }
            elseif ($v === '0' || $v === 0 || $v === 'false') { $counts['hidden_0']++; }
            elseif ($v === '' || $v === null) { $counts['unset']++; $unset[] = (int) $pid; }
            else { $counts['other']++; }
        }
        return ['ok' => true, 'post_type' => $pt, 'scanned' => count($ids), 'counts' => $counts, 'unset_ids' => array_slice($unset, 0, 50)];
    }

    public static function bulk_set_tour_visibility(array $in) {
        $dry = !empty($in['dry_run']);
        $ids = self::int_list($in['post_ids'] ?? []);
        if (empty($ids)) { return new WP_Error('missing_post_ids', 'Provide non-empty post_ids', ['status' => 400]); }
        $status = isset($in['public_status']) ? (string) $in['public_status'] : '';
        if (!in_array($status, ['0', '1'], true)) { return new WP_Error('invalid_public_status', 'public_status must be "0" or "1"', ['status' => 400]); }
        $updated = []; $skipped = [];
        foreach ($ids as $pid) {
            $post = get_post($pid);
            if (!$post || !in_array($post->post_type, self::ALLOWED_CPTS, true)) { $skipped[] = $pid; continue; }
            $prev = (string) get_post_meta($pid, self::META_PUBLIC_STATUS, true);
            if ($prev === $status) { $skipped[] = $pid; continue; }
            if (!$dry) { update_post_meta($pid, self::META_PUBLIC_STATUS, $status); }
            $updated[] = ['id' => $pid, 'from' => $prev, 'to' => $status];
        }
        if (!$dry && !empty($updated)) { self::invalidate_caches(); }
        return ['ok' => true, 'dry_run' => $dry, 'updated_count' => count($updated), 'skipped_count' => count($skipped), 'updated' => $updated];
    }

    public static function audit_featured_images(array $in = []): array {
        $cpts = !empty($in['post_types']) ? array_values(array_intersect(self::ALLOWED_CPTS, array_map('sanitize_key', (array) $in['post_types']))) : ['tours-and-activities'];
        if (empty($cpts)) { $cpts = ['tours-and-activities']; }
        $limit = max(1, min(500, (int) ($in['limit'] ?? 300)));
        $missing = []; $broken = []; $scanned = 0;
        foreach ($cpts as $cpt) {
            $ids = get_posts(['post_type' => $cpt, 'post_status' => ['publish'], 'posts_per_page' => $limit, 'fields' => 'ids', 'suppress_filters' => true, 'no_found_rows' => true]);
            $scanned += count($ids);
            foreach ($ids as $pid) {
                $tid = (int) get_post_meta((int) $pid, '_thumbnail_id', true);
                if ($tid <= 0) { $missing[] = ['id' => (int) $pid, 'post_type' => $cpt]; continue; }
                $file = function_exists('get_attached_file') ? get_attached_file($tid) : '';
                if ($file && !file_exists($file)) { $broken[] = ['id' => (int) $pid, 'post_type' => $cpt, 'thumbnail_id' => $tid]; }
            }
        }
        return ['ok' => empty($missing) && empty($broken), 'post_types' => $cpts, 'scanned' => $scanned, 'missing_count' => count($missing), 'broken_count' => count($broken), 'missing' => array_slice($missing, 0, 50), 'broken' => array_slice($broken, 0, 50)];
    }

    public static function audit_jsf_destination_filters(bool $repair = false, bool $dry = true): array {
        $ids = get_posts(['post_type' => 'jet-smart-filters', 'post_status' => ['publish', 'draft'], 'posts_per_page' => 200, 'fields' => 'ids', 'suppress_filters' => true, 'no_found_rows' => true]);
        $drifts = []; $repaired = [];
        foreach ($ids as $fid) {
            $fid = (int) $fid;
            $src = (string) get_post_meta($fid, '_data_source', true);
            $tax = (string) get_post_meta($fid, '_source_taxonomy', true);
            $qv  = (string) get_post_meta($fid, '_query_var', true);
            if ($src === 'taxonomies' && $tax === self::ALLOWED_JSF_TAX && $qv !== self::ALLOWED_JSF_TAX) {
                $row = ['filter_id' => $fid, 'old_query_var' => $qv, 'expected_query_var' => self::ALLOWED_JSF_TAX];
                $drifts[] = $row;
                if ($repair && !$dry) {
                    update_post_meta($fid, '_query_var', self::ALLOWED_JSF_TAX);
                    $repaired[] = $row;
                }
            }
        }
        if ($repair && !$dry && !empty($repaired)) { self::invalidate_caches(); }
        return ['ok' => empty($drifts) || ($repair && !$dry && count($repaired) === count($drifts)), 'dry_run' => $dry, 'repair' => $repair, 'scanned' => count($ids), 'drift_count' => count($drifts), 'repaired_count' => count($repaired), 'drifts' => $drifts];
    }

    public static function audit_taxonomy_ancestor_closure(array $in = []): array {
        $repair = !empty($in['repair']);
        $dry = array_key_exists('dry_run', $in) ? !empty($in['dry_run']) : true;
        $tax = sanitize_key((string) ($in['taxonomy'] ?? self::ALLOWED_JSF_TAX));
        $pt = sanitize_key((string) ($in['post_type'] ?? 'tours-and-activities'));
        if (!in_array($pt, self::ALLOWED_CPTS, true)) { $pt = 'tours-and-activities'; }
        $limit = max(1, min(500, (int) ($in['limit'] ?? 300)));
        $ids = get_posts(['post_type' => $pt, 'post_status' => ['publish'], 'posts_per_page' => $limit, 'fields' => 'ids', 'suppress_filters' => true, 'no_found_rows' => true]);
        $gaps = []; $repaired = 0;
        foreach ($ids as $pid) {
            $pid = (int) $pid;
            $assigned = wp_get_object_terms($pid, $tax, ['fields' => 'ids']);
            if (!is_array($assigned) || empty($assigned)) { continue; }
            $map = array_fill_keys(array_map('intval', $assigned), true);
            $missing = [];
            foreach (array_keys($map) as $tid) {
                $anc = get_ancestors($tid, $tax, 'taxonomy');
                if (is_array($anc)) {
                    foreach ($anc as $aid) {
                        $aid = (int) $aid;
                        if ($aid > 0 && !isset($map[$aid])) { $missing[$aid] = $aid; }
                    }
                }
            }
            if (!empty($missing)) {
                $gaps[] = ['post_id' => $pid, 'missing_ancestors' => array_values($missing)];
                if ($repair && !$dry) {
                    wp_set_object_terms($pid, array_values(array_unique(array_merge(array_keys($map), array_values($missing)))), $tax, false);
                    $repaired++;
                }
            }
        }
        if ($repair && !$dry && $repaired > 0) { self::invalidate_caches(); }
        return ['ok' => empty($gaps) || ($repair && !$dry && $repaired === count($gaps)), 'dry_run' => $dry, 'repair' => $repair, 'post_type' => $pt, 'taxonomy' => $tax, 'scanned' => count($ids), 'gap_count' => count($gaps), 'repaired_count' => $repaired, 'gaps' => array_slice($gaps, 0, 50)];
    }

    public static function audit_tour_card_integrity(array $in = []): array {
        $pt = sanitize_key($in['post_type'] ?? 'tours-and-activities');
        $repair = !empty($in['repair']);
        $dry = array_key_exists('dry_run', $in) ? !empty($in['dry_run']) : true;

        $ids = get_posts([
            'post_type'        => $pt,
            'post_status'      => 'publish',
            'posts_per_page'   => -1,
            'fields'           => 'ids',
            'no_found_rows'    => true,
            'suppress_filters' => true,
        ]);
        if (!is_array($ids)) {
            $ids = [];
        }

        $has_dest = !function_exists('taxonomy_exists') || taxonomy_exists('destinations');
        $has_dur  = !function_exists('taxonomy_exists') || taxonomy_exists('duration-options');
        $missing_dest = [];
        $missing_dur  = [];
        $missing_price = [];
        $unpub_terms = [];
        $term_pub_cache = [];
        $repaired = [
            'destinations_synced'      => 0,
            'durations_synced'         => 0,
            'destinations_activated'   => 0,
            'queries_cleaned'          => 0,
        ];

        foreach ($ids as $tid) {
            $tid = (int) $tid;
            if ($tid < 1) { continue; }

            if ($has_dest && function_exists('wp_get_object_terms')) {
                $dests = wp_get_object_terms($tid, 'destinations', ['fields' => 'ids']);
                if (!is_array($dests) || empty($dests)) {
                    $synced = [];
                    if ($repair && !$dry && class_exists('MAD4B_Tour_Card_Integrity_Guard_V1', false)) {
                        $synced = MAD4B_Tour_Card_Integrity_Guard_V1::inherit_missing_terms_from_wpml_source($tid, 'destinations');
                        if (!empty($synced)) {
                            $repaired['destinations_synced']++;
                            $dests = $synced;
                        }
                    }
                    if (empty($synced)) {
                        $missing_dest[] = $tid;
                    }
                }
                if (is_array($dests) && !empty($dests) && function_exists('get_term_meta')) {
                    foreach ($dests as $term_id) {
                        $term_id = (int) $term_id;
                        if ($term_id < 1) { continue; }
                        if (!array_key_exists($term_id, $term_pub_cache)) {
                            $term_pub_cache[$term_id] = (string) get_term_meta($term_id, 'destination_public_status', true);
                        }
                        if ($term_pub_cache[$term_id] !== '1') {
                            $unpub_terms[$term_id] = ($unpub_terms[$term_id] ?? 0) + 1;
                        }
                    }
                }
            }

            if ($has_dur && function_exists('wp_get_object_terms')) {
                $durs = wp_get_object_terms($tid, 'duration-options', ['fields' => 'ids']);
                if (!is_array($durs) || empty($durs)) {
                    $synced = [];
                    if ($repair && !$dry && class_exists('MAD4B_Tour_Card_Integrity_Guard_V1', false)) {
                        $synced = MAD4B_Tour_Card_Integrity_Guard_V1::inherit_missing_terms_from_wpml_source($tid, 'duration-options');
                        if (!empty($synced)) {
                            $repaired['durations_synced']++;
                        }
                    }
                    if (empty($synced)) {
                        $missing_dur[] = $tid;
                    }
                }
            }

            $price = trim((string) get_post_meta($tid, 'start_price', true));
            if ($price === '' || !is_numeric($price) || (float) $price <= 0.0) {
                $missing_price[] = $tid;
            }
        }

        ksort($unpub_terms);
        $unpub_ids = array_keys($unpub_terms);
        if ($repair && !$dry && !empty($unpub_ids)) {
            if (class_exists('MAD4B_Tour_Card_Integrity_Guard_V1', false)) {
                $act = MAD4B_Tour_Card_Integrity_Guard_V1::ensure_destination_terms_published($unpub_ids);
                $repaired['destinations_activated'] = count($act);
            } elseif (function_exists('update_term_meta')) {
                foreach ($unpub_ids as $utid) {
                    update_term_meta($utid, 'destination_public_status', '1');
                    $repaired['destinations_activated']++;
                }
            }
            $unpub_ids = [];
        }

        // JetEngine terms-query taxonomy drift (e.g. stray durations in tour_related_gov)
        $query_drift = [];
        global $wpdb;
        if (isset($wpdb) && is_object($wpdb) && !empty($wpdb->prefix) && method_exists($wpdb, 'get_results')) {
            $tbl = $wpdb->prefix . 'jet_post_types';
            $exists = method_exists($wpdb, 'get_var') ? $wpdb->get_var("SHOW TABLES LIKE '" . (function_exists('esc_sql') ? esc_sql($tbl) : addslashes($tbl)) . "'") : $tbl;
            if ($exists === $tbl) {
                $rows = $wpdb->get_results("SELECT id, slug, args FROM {$tbl} WHERE status = 'query'");
                if (is_array($rows)) {
                    foreach ($rows as $row) {
                        $qid = isset($row->id) ? (int) $row->id : 0;
                        if ($qid < 1) { continue; }
                        $raw = isset($row->args) ? $row->args : '';
                        $args = is_string($raw) ? json_decode($raw, true) : (is_array($raw) ? $raw : null);
                        $is_json = is_array($args);
                        if (!$is_json && is_string($raw) && function_exists('maybe_unserialize')) {
                            $args = @maybe_unserialize($raw);
                        }
                        if (!is_array($args) || (($args['query_type'] ?? '') !== 'terms')) { continue; }
                        $key_path = isset($args['terms']['taxonomy']) && is_array($args['terms']['taxonomy']) ? 'nested' : ((isset($args['taxonomy']) && is_array($args['taxonomy'])) ? 'top' : '');
                        if ($key_path === '') { continue; }
                        $taxes = $key_path === 'nested' ? $args['terms']['taxonomy'] : $args['taxonomy'];
                        $taxes = array_values(array_filter(array_map('strval', $taxes)));
                        if (in_array('destinations', $taxes, true) && count($taxes) > 1) {
                            $stray = array_values(array_diff($taxes, ['destinations']));
                            if ($repair && !$dry && method_exists($wpdb, 'update')) {
                                if ($key_path === 'nested') {
                                    $args['terms']['taxonomy'] = ['destinations'];
                                } else {
                                    $args['taxonomy'] = ['destinations'];
                                }
                                $encoded = $is_json ? json_encode($args) : serialize($args);
                                $wpdb->update($tbl, ['args' => $encoded], ['id' => $qid], ['%s'], ['%d']);
                                $repaired['queries_cleaned']++;
                            } else {
                                $query_drift[] = ['query_id' => $qid, 'slug' => (string) ($row->slug ?? ''), 'stray' => $stray];
                            }
                        }
                    }
                }
            }
        }

        $total_repaired = array_sum($repaired);
        if ($repair && !$dry && $total_repaired > 0) {
            self::invalidate_caches();
        }

        $structural_gaps = count($missing_dest) + count($unpub_ids) + count($missing_dur) + count($query_drift);
        return [
            'ok'       => $structural_gaps === 0,
            'dry_run'  => $dry,
            'repair'   => $repair,
            'post_type'=> $pt,
            'scanned'  => count($ids),
            'counts'   => [
                'missing_destinations'         => count($missing_dest),
                'unpublished_used_destinations'=> count($unpub_ids),
                'missing_durations'            => count($missing_dur),
                'missing_prices'               => count($missing_price),
                'query_taxonomy_drift'         => count($query_drift),
            ],
            'repaired' => $repaired,
            'samples'  => [
                'missing_destinations'          => array_slice($missing_dest, 0, 50),
                'unpublished_used_destinations' => array_slice($unpub_ids, 0, 50),
                'missing_durations'             => array_slice($missing_dur, 0, 50),
                'missing_prices'                => array_slice($missing_price, 0, 50),
                'query_taxonomy_drift'          => array_slice($query_drift, 0, 20),
            ],
        ];
    }

    public static function register_rest_routes(): void {
        if (!function_exists('register_rest_route')) { return; }
        $perm = [self::class, 'manageable'];
        register_rest_route(self::NS, '/catalog-ops/destination-activation', [
            ['methods' => 'GET',  'callback' => static fn() => rest_ensure_response(self::get_destination_activation()), 'permission_callback' => $perm],
            ['methods' => 'POST', 'callback' => static fn($r) => rest_ensure_response(self::set_destination_activation((array) $r->get_json_params())), 'permission_callback' => $perm],
        ]);
        register_rest_route(self::NS, '/catalog-ops/service-activation', [
            ['methods' => 'GET',  'callback' => static fn() => rest_ensure_response(self::get_service_activation()), 'permission_callback' => $perm],
            ['methods' => 'POST', 'callback' => static fn($r) => rest_ensure_response(self::set_service_activation((array) $r->get_json_params())), 'permission_callback' => $perm],
        ]);
        register_rest_route(self::NS, '/catalog-ops/tour-visibility', [
            ['methods' => 'GET',  'callback' => static fn($r) => rest_ensure_response(self::audit_tour_visibility((array) $r->get_params())), 'permission_callback' => $perm],
            ['methods' => 'POST', 'callback' => static fn($r) => rest_ensure_response(self::bulk_set_tour_visibility((array) $r->get_json_params())), 'permission_callback' => $perm],
        ]);
        register_rest_route(self::NS, '/catalog-ops/featured-images', [
            ['methods' => 'GET',  'callback' => static fn($r) => rest_ensure_response(self::audit_featured_images((array) $r->get_params())), 'permission_callback' => $perm],
        ]);
        register_rest_route(self::NS, '/catalog-ops/jsf-filters', [
            ['methods' => 'GET',  'callback' => static fn() => rest_ensure_response(self::audit_jsf_destination_filters(false, true)), 'permission_callback' => $perm],
            ['methods' => 'POST', 'callback' => static function ($r) { $p = (array) $r->get_json_params(); return rest_ensure_response(self::audit_jsf_destination_filters(true, array_key_exists('dry_run', $p) ? !empty($p['dry_run']) : true)); }, 'permission_callback' => $perm],
        ]);
        register_rest_route(self::NS, '/catalog-ops/ancestor-closure', [
            ['methods' => 'GET',  'callback' => static fn($r) => rest_ensure_response(self::audit_taxonomy_ancestor_closure((array) $r->get_params())), 'permission_callback' => $perm],
            ['methods' => 'POST', 'callback' => static function ($r) { $p = (array) $r->get_json_params(); $p['repair'] = true; return rest_ensure_response(self::audit_taxonomy_ancestor_closure($p)); }, 'permission_callback' => $perm],
        ]);
        register_rest_route(self::NS, '/catalog-ops/tour-card-integrity', [
            ['methods' => 'GET',  'callback' => static fn($r) => rest_ensure_response(self::audit_tour_card_integrity((array) $r->get_params())), 'permission_callback' => $perm],
            ['methods' => 'POST', 'callback' => static function ($r) { $p = (array) $r->get_json_params(); $p['repair'] = true; return rest_ensure_response(self::audit_tour_card_integrity($p)); }, 'permission_callback' => $perm],
        ]);
    }

    public static function register_ability_category(): void {
        if (function_exists('wp_register_ability_category')) {
            wp_register_ability_category('mad4b-catalog-ops', [
                'label'       => 'MAD4B Catalog & Operations Control',
                'description' => 'Unified governance for destination activation, service activation, tour visibility, featured images, JSF filters, and taxonomy ancestor closure.',
            ]);
        }
    }

    public static function register_abilities(): void {
        if (!function_exists('wp_register_ability')) { return; }
        $abilities = [
            'mad4b/get-destination-activation'       => ['Get Destination Activation', static fn() => self::get_destination_activation()],
            'mad4b/set-destination-activation'       => ['Set Destination Activation', static fn($in = []) => self::set_destination_activation((array) $in)],
            'mad4b/get-service-activation'           => ['Get Service Activation', static fn() => self::get_service_activation()],
            'mad4b/set-service-activation'           => ['Set Service Activation', static fn($in = []) => self::set_service_activation((array) $in)],
            'mad4b/audit-tour-visibility'            => ['Audit Tour Visibility', static fn($in = []) => self::audit_tour_visibility((array) $in)],
            'mad4b/bulk-set-tour-visibility'         => ['Bulk Set Tour Visibility', static fn($in = []) => self::bulk_set_tour_visibility((array) $in)],
            'mad4b/audit-featured-images'            => ['Audit Featured Images', static fn($in = []) => self::audit_featured_images((array) $in)],
            'mad4b/audit-jsf-destination-filters'    => ['Audit JSF Destination Filters', static fn() => self::audit_jsf_destination_filters(false, true)],
            'mad4b/repair-jsf-destination-filters'   => ['Repair JSF Destination Filters', static fn($in = []) => self::audit_jsf_destination_filters(true, array_key_exists('dry_run', (array) $in) ? !empty($in['dry_run']) : true)],
            'mad4b/audit-taxonomy-ancestor-closure'  => ['Audit Taxonomy Ancestor Closure', static fn($in = []) => self::audit_taxonomy_ancestor_closure((array) $in)],
            'mad4b/repair-taxonomy-ancestor-closure' => ['Repair Taxonomy Ancestor Closure', static fn($in = []) => self::audit_taxonomy_ancestor_closure(array_merge((array) $in, ['repair' => true]))],
            'mad4b/audit-tour-card-integrity'        => ['Audit Tour Card Integrity', static fn($in = []) => self::audit_tour_card_integrity((array) $in)],
            'mad4b/repair-tour-card-integrity'       => ['Repair Tour Card Integrity', static fn($in = []) => self::audit_tour_card_integrity(array_merge((array) $in, ['repair' => true]))],
        ];
        foreach ($abilities as $name => $spec) {
            wp_register_ability($name, ['label' => $spec[0], 'category' => 'mad4b-catalog-ops', 'execute_callback' => $spec[1], 'permission_callback' => [self::class, 'manageable']]);
        }
    }

    public static function register_admin_page(): void {
        if (!function_exists('add_management_page')) { return; }
        add_management_page('MAD4B Catalog & Ops', 'MAD4B Catalog & Ops', 'manage_options', 'mad4b-catalog-ops', [self::class, 'render_admin_page']);
    }

    public static function render_admin_page(): void {
        if (!self::manageable()) { return; }
        $d = self::get_destination_activation();
        $s = self::get_service_activation();
        $j = self::audit_jsf_destination_filters(false, true);
        $i = self::audit_featured_images(['post_types' => ['tours-and-activities']]);
        $c = self::audit_tour_card_integrity(['repair' => false, 'dry_run' => true]);
        echo '<div class="wrap"><h1>MAD4B Catalog &amp; Operations Control</h1><table class="widefat striped"><thead><tr><th>Subsystem</th><th>Status</th><th>Details</th></tr></thead><tbody>';
        echo '<tr><td>Destination Activation</td><td>Active</td><td>Continents: ' . count($d['active_continents']) . ', Countries: ' . count($d['active_countries']) . ', Governorates: ' . count($d['active_governorates']) . '</td></tr>';
        echo '<tr><td>Service Activation</td><td>Active</td><td>Services: ' . esc_html(implode(', ', $s['active_services'])) . '</td></tr>';
        echo '<tr><td>JSF Destinations Filters</td><td>' . ($j['ok'] ? 'OK' : 'Drift (' . (int) $j['drift_count'] . ')') . '</td><td>Scanned: ' . (int) $j['scanned'] . '</td></tr>';
        echo '<tr><td>Tour Featured Images</td><td>' . ($i['ok'] ? 'OK' : 'Gaps (' . (int) $i['missing_count'] . ' missing, ' . (int) $i['broken_count'] . ' broken)') . '</td><td>Scanned: ' . (int) $i['scanned'] . '</td></tr>';
        echo '</tbody></table></div>';
    }

    public static function cli_dispatch(array $args, array $assoc): void {
        $sub = $args[0] ?? 'status';
        $dry = !isset($assoc['apply']);
        if ($sub === 'destination-activation') {
            $res = (isset($assoc['continents']) || isset($assoc['countries']) || isset($assoc['governorates']))
                ? self::set_destination_activation(['active_continents' => $assoc['continents'] ?? null, 'active_countries' => $assoc['countries'] ?? null, 'active_governorates' => $assoc['governorates'] ?? null, 'dry_run' => $dry])
                : self::get_destination_activation();
        } elseif ($sub === 'service-activation') {
            $res = (isset($assoc['services']) || isset($assoc['properties-mode']) || isset($assoc['transportations-mode']))
                ? self::set_service_activation(array_filter(['active_services' => $assoc['services'] ?? null, 'properties_channel_mode' => $assoc['properties-mode'] ?? null, 'transportations_channel_mode' => $assoc['transportations-mode'] ?? null, 'dry_run' => $dry], static fn($v) => $v !== null))
                : self::get_service_activation();
        } elseif ($sub === 'tour-visibility') {
            $res = (isset($assoc['post-ids']) && isset($assoc['status']))
                ? self::bulk_set_tour_visibility(['post_ids' => $assoc['post-ids'], 'public_status' => $assoc['status'], 'dry_run' => $dry])
                : self::audit_tour_visibility(['post_type' => $assoc['post-type'] ?? 'tours-and-activities']);
        } elseif ($sub === 'featured-images') {
            $res = self::audit_featured_images(['post_types' => isset($assoc['post-type']) ? [$assoc['post-type']] : ['tours-and-activities']]);
        } elseif ($sub === 'jsf-filters') {
            $res = self::audit_jsf_destination_filters(isset($assoc['repair']), $dry);
        } elseif ($sub === 'ancestor-closure') {
            $res = self::audit_taxonomy_ancestor_closure(['post_type' => $assoc['post-type'] ?? 'tours-and-activities', 'taxonomy' => $assoc['taxonomy'] ?? self::ALLOWED_JSF_TAX, 'repair' => isset($assoc['repair']), 'dry_run' => $dry]);
        } elseif ($sub === 'tour-card-integrity') {
            $res = self::audit_tour_card_integrity(['post_type' => $assoc['post-type'] ?? 'tours-and-activities', 'repair' => isset($assoc['repair']), 'dry_run' => $dry]);
        } else {
            $res = ['destination_activation' => self::get_destination_activation(), 'service_activation' => self::get_service_activation(), 'jsf_filters' => self::audit_jsf_destination_filters(false, true), 'featured_images' => self::audit_featured_images(['post_types' => ['tours-and-activities']]), 'tour_card_integrity' => self::audit_tour_card_integrity(['repair' => false, 'dry_run' => true])];
        }
        if (is_wp_error($res)) { WP_CLI::error($res->get_error_message()); }
        WP_CLI::line(wp_json_encode($res, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    }
}

add_action('plugins_loaded', [MAD4B_Catalog_Operations_Control_V1::class, 'boot'], 45);
