<?php
defined('ABSPATH') || exit;

final class MAD4B_SCP_Options_Retention_Operations
{
    public const NS = 'mad4b/v1';
    public const AUDIT_OPTION = 'mad4b_scp_options_retention_audit_v1';
    public const DEFAULT_MAX_DELETE = 500;
    public const HARD_MAX_DELETE = 5000;

    private const CATEGORIES = [
        'layout-backups' => ['prefix' => 'mad4b_layout_backup_', 'keep_latest' => 10, 'mode' => 'prefix'],
        'dynamic-binding-backups' => ['prefix' => 'mad4b_dynamic_binding_backup_', 'keep_latest' => 5, 'mode' => 'prefix'],
        'lifecycle-events' => ['prefix' => 'mad4b_lifecycle_event_', 'keep_latest' => 50, 'mode' => 'prefix'],
        'origin-native-nonces' => ['prefix' => 'mad4b_origin_native_nonce_', 'keep_latest' => 50, 'mode' => 'prefix'],
        'asi-events' => ['prefix' => 'mad4b_asi_', 'keep_latest' => 50, 'mode' => 'prefix'],
        'wpallimport-sessions' => ['prefix' => '_wpallimport_session_', 'keep_latest' => 2, 'mode' => 'prefix'],
        'expired-transients' => ['prefix' => '_transient_timeout_', 'keep_latest' => 0, 'mode' => 'expired_transients'],
        'wpml-design-backups' => ['prefix' => 'mad4b_wpml_design_backup_', 'keep_latest' => 10, 'mode' => 'prefix'],
        'broker-registry-ssh-nonces' => ['prefix' => 'mad4b_broker_registry_ssh_status_nonce_v1_', 'keep_latest' => 0, 'mode' => 'expired_unix_ts', 'ttl_seconds' => 86400],
        'central-broker-heartbeat-nonces' => ['prefix' => 'mad4b_central_broker_heartbeat_nonce_v1_', 'keep_latest' => 0, 'mode' => 'expired_unix_ts', 'ttl_seconds' => 86400],
        'broker-exact-preflight-nonces' => ['prefix' => 'mad4b_broker_exact_ssh_preflight_nonce_v1_', 'keep_latest' => 0, 'mode' => 'expired_unix_ts', 'ttl_seconds' => 86400],
        'vps-broker-journal-nonces' => ['prefix' => 'mad4b_vps_broker_host_journal_nonce_v1_', 'keep_latest' => 0, 'mode' => 'expired_unix_ts', 'ttl_seconds' => 86400],
        'dfsb-before-backups' => ['prefix' => 'mad4b_dfsb_', 'contains' => 'before', 'keep_latest' => 0, 'mode' => 'prefix'],
        'css-reconcile-backups' => ['prefix' => 'mad4b_css_reconcile_backup_', 'keep_latest' => 2, 'mode' => 'prefix'],
        'css-dedupe-backups' => ['prefix' => 'mad4b_css_dedupe_backup_', 'keep_latest' => 0, 'mode' => 'prefix'],
        'css-dedupe-pilots' => ['prefix' => 'mad4b_css_dedupe_pilot_', 'keep_latest' => 0, 'mode' => 'prefix'],
        'media-apply-backups' => ['prefix' => 'mad4b_media_apply_backup_', 'keep_latest' => 2, 'mode' => 'prefix'],
        'style-parity-backups' => ['prefix' => 'mad4b_style_parity_backup_', 'keep_latest' => 2, 'mode' => 'prefix'],
        'wpml-neutral-backups' => ['prefix' => 'mad4b_wpml_neutral_backup_', 'keep_latest' => 2, 'mode' => 'prefix'],
        'localization-publish-backups' => ['prefix' => 'mad4b_localization_publish_backup_', 'keep_latest' => 2, 'mode' => 'prefix'],
    ];

    public static function boot(): void
    {
        add_action('rest_api_init', [__CLASS__, 'routes'], 33);
        add_action('wp_abilities_api_init', [__CLASS__, 'register_abilities'], 47);
    }

    public static function can_manage($input = null): bool
    {
        return current_user_can('mad4b_manage_company_operations') || current_user_can('manage_options');
    }

    private static function purge_wp_option_cache(array $names): void
    {
        if (!function_exists('wp_cache_delete') || empty($names)) return;
        foreach ($names as $n) wp_cache_delete((string)$n, 'options');
        wp_cache_delete('alloptions', 'options');
        wp_cache_delete('notoptions', 'options');
    }

    private static function like_prefix(string $prefix): string
    {
        global $wpdb;
        return (method_exists($wpdb, 'esc_like') ? $wpdb->esc_like($prefix) : addcslashes($prefix, '_%\\')) . '%';
    }

    private static function inspect_category(string $slug, ?int $keepOverride = null): array
    {
        global $wpdb;
        $cfg = self::CATEGORIES[$slug];
        $keep = $keepOverride !== null ? max(0, min(10000, $keepOverride)) : (int)$cfg['keep_latest'];
        if ($cfg['mode'] === 'expired_transients') {
            $now = time();
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT option_id, option_name, LENGTH(option_value) AS bytes FROM {$wpdb->options} WHERE option_name LIKE %s AND CAST(option_value AS UNSIGNED) > 0 AND CAST(option_value AS UNSIGNED) < %d ORDER BY option_id ASC",
                self::like_prefix('_transient_timeout_'), $now
            ));
            $rows = is_array($rows) ? $rows : [];
            $bytes = 0; $names = [];
            foreach ($rows as $r) { $bytes += (int)$r->bytes; if (count($names) < 5) $names[] = (string)$r->option_name; }
            return ['category' => $slug, 'mode' => 'expired_transients', 'keep_latest' => 0, 'total_rows' => count($rows), 'prune_count' => count($rows), 'prune_bytes' => $bytes, 'sample_names' => $names];
        }
        if ($cfg['mode'] === 'expired_unix_ts') {
            $cutoff = time() - (int)($cfg['ttl_seconds'] ?? 86400);
            $like = self::like_prefix($cfg['prefix']);
            $total = (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE %s", $like));
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT option_id, option_name, LENGTH(option_value) AS bytes FROM {$wpdb->options} WHERE option_name LIKE %s AND option_value REGEXP '^[0-9]{10}$' AND CAST(option_value AS UNSIGNED) > 0 AND CAST(option_value AS UNSIGNED) < %d ORDER BY option_id ASC",
                $like, $cutoff
            ));
            $rows = is_array($rows) ? $rows : [];
            $bytes = 0; $names = [];
            foreach ($rows as $r) { $bytes += (int)$r->bytes; if (count($names) < 5) $names[] = (string)$r->option_name; }
            return ['category' => $slug, 'mode' => 'expired_unix_ts', 'prefix' => $cfg['prefix'], 'keep_latest' => 0, 'ttl_seconds' => (int)($cfg['ttl_seconds'] ?? 86400), 'total_rows' => $total, 'prune_count' => count($rows), 'prune_bytes' => $bytes, 'sample_names' => $names];
        }
        $like = self::like_prefix($cfg['prefix']);
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT option_id, option_name, LENGTH(option_value) AS bytes FROM {$wpdb->options} WHERE option_name LIKE %s ORDER BY option_id DESC",
            $like
        ));
        $rows = is_array($rows) ? $rows : [];
        if (!empty($cfg['contains'])) {
            $needle = (string)$cfg['contains'];
            $rows = array_values(array_filter($rows, static fn($row) => strpos((string)$row->option_name, $needle) !== false));
        }
        $total = count($rows); $totalBytes = 0; $pruneBytes = 0; $pruneCount = 0; $samples = [];
        foreach ($rows as $idx => $r) {
            $b = (int)$r->bytes; $totalBytes += $b;
            if ($idx >= $keep) {
                $pruneCount++; $pruneBytes += $b;
                if (count($samples) < 5) $samples[] = (string)$r->option_name;
            }
        }
        return ['category' => $slug, 'mode' => 'prefix', 'prefix' => $cfg['prefix'], 'keep_latest' => $keep, 'total_rows' => $total, 'total_bytes' => $totalBytes, 'prune_count' => $pruneCount, 'prune_bytes' => $pruneBytes, 'sample_names' => $samples];
    }

    public static function status(array $keepOverrides = []): array
    {
        global $wpdb;
        $cats = []; $totalPruneRows = 0; $totalPruneBytes = 0;
        foreach (array_keys(self::CATEGORIES) as $slug) {
            $ov = isset($keepOverrides[$slug]) ? (int)$keepOverrides[$slug] : null;
            $info = self::inspect_category($slug, $ov);
            $cats[$slug] = $info;
            $totalPruneRows += $info['prune_count'];
            $totalPruneBytes += $info['prune_bytes'];
        }
        $tot = $wpdb->get_row("SELECT COUNT(*) AS cnt, COALESCE(SUM(LENGTH(option_value)),0) AS bytes FROM {$wpdb->options}");
        $auto = $wpdb->get_row("SELECT COUNT(*) AS cnt, COALESCE(SUM(LENGTH(option_value)),0) AS bytes FROM {$wpdb->options} WHERE autoload IN ('yes','on','auto','auto-on')");
        return [
            'contract' => 'mad4b.options-retention.status.v1',
            'options_table' => ['total_rows' => (int)($tot->cnt ?? 0), 'total_bytes' => (int)($tot->bytes ?? 0), 'autoload_rows' => (int)($auto->cnt ?? 0), 'autoload_bytes' => (int)($auto->bytes ?? 0)],
            'eligible_prune_rows' => $totalPruneRows,
            'eligible_prune_bytes' => $totalPruneBytes,
            'categories' => $cats,
        ];
    }

    public static function prune(array $categories = [], array $keepOverrides = [], int $maxDelete = self::DEFAULT_MAX_DELETE, bool $dryRun = true)
    {
        global $wpdb;
        $selected = empty($categories) ? array_keys(self::CATEGORIES) : array_values(array_unique(array_map('strval', $categories)));
        foreach ($selected as $slug) {
            if (!isset(self::CATEGORIES[$slug])) return new WP_Error('unknown_category', "Retention category '$slug' is not allowlisted.", ['status' => 422]);
        }
        $limit = max(1, min(self::HARD_MAX_DELETE, $maxDelete));
        $plan = []; $plannedRows = 0; $plannedBytes = 0;
        foreach ($selected as $slug) {
            $ov = isset($keepOverrides[$slug]) ? (int)$keepOverrides[$slug] : null;
            $info = self::inspect_category($slug, $ov);
            $plan[$slug] = $info;
            $plannedRows += $info['prune_count'];
            $plannedBytes += $info['prune_bytes'];
        }
        if ($dryRun) {
            return ['contract' => 'mad4b.options-retention.prune.v1', 'dry_run' => true, 'max_delete' => $limit, 'eligible_rows' => $plannedRows, 'eligible_bytes' => $plannedBytes, 'deleted_rows' => 0, 'reclaimed_bytes' => 0, 'categories' => $plan];
        }

        $lock = 'mad4b:options-retention:' . get_current_blog_id();
        if ((int)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 5)', $lock)) !== 1)
            return new WP_Error('busy', 'Concurrent options retention prune in progress.', ['status' => 423]);

        try {
            $remaining = $limit; $deletedTotal = 0; $reclaimedTotal = 0; $perCat = [];
            foreach ($selected as $slug) {
                if ($remaining <= 0) { $perCat[$slug] = ['deleted_rows' => 0, 'reclaimed_bytes' => 0, 'capped' => true]; continue; }
                $cfg = self::CATEGORIES[$slug];
                $keep = isset($keepOverrides[$slug]) ? max(0, min(10000, (int)$keepOverrides[$slug])) : (int)$cfg['keep_latest'];
                $del = 0; $rec = 0;
                if ($cfg['mode'] === 'expired_transients') {
                    $now = time();
                    $rows = $wpdb->get_results($wpdb->prepare(
                        "SELECT option_id, option_name, LENGTH(option_value) AS bytes FROM {$wpdb->options} WHERE option_name LIKE %s AND CAST(option_value AS UNSIGNED) > 0 AND CAST(option_value AS UNSIGNED) < %d ORDER BY option_id ASC LIMIT %d",
                        self::like_prefix('_transient_timeout_'), $now, $remaining
                    ));
                    foreach (is_array($rows) ? $rows : [] as $r) {
                        $tName = (string)$r->option_name;
                        $vName = '_transient_' . substr($tName, strlen('_transient_timeout_'));
                        $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name IN (%s, %s)", $tName, $vName));
                        self::purge_wp_option_cache([$tName, $vName]);
                        $del++; $rec += (int)$r->bytes; $remaining--;
                    }
                } elseif ($cfg['mode'] === 'expired_unix_ts') {
                    $cutoff = time() - (int)($cfg['ttl_seconds'] ?? 86400);
                    $rows = $wpdb->get_results($wpdb->prepare(
                        "SELECT option_id, option_name, LENGTH(option_value) AS bytes FROM {$wpdb->options} WHERE option_name LIKE %s AND option_value REGEXP '^[0-9]{10}$' AND CAST(option_value AS UNSIGNED) > 0 AND CAST(option_value AS UNSIGNED) < %d ORDER BY option_id ASC LIMIT %d",
                        self::like_prefix($cfg['prefix']), $cutoff, $remaining
                    ));
                    $victims = is_array($rows) ? $rows : [];
                    if (!empty($victims)) {
                        $ids = []; $vNames = [];
                        foreach ($victims as $v) { $ids[] = (int)$v->option_id; $vNames[] = (string)$v->option_name; $rec += (int)$v->bytes; }
                        $idSql = implode(',', $ids);
                        $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_id IN ($idSql)");
                        self::purge_wp_option_cache($vNames);
                        $del = count($ids); $remaining -= $del;
                    }
                } else {
                    $rows = $wpdb->get_results($wpdb->prepare(
                        "SELECT option_id, option_name, LENGTH(option_value) AS bytes FROM {$wpdb->options} WHERE option_name LIKE %s ORDER BY option_id DESC",
                        self::like_prefix($cfg['prefix'])
                    ));
                    $rows = is_array($rows) ? $rows : [];
                    if (!empty($cfg['contains'])) {
                        $needle = (string)$cfg['contains'];
                        $rows = array_values(array_filter($rows, static fn($row) => strpos((string)$row->option_name, $needle) !== false));
                    }
                    $victims = array_slice($rows, $keep, $remaining);
                    if (!empty($victims)) {
                        $ids = []; $vNames = [];
                        foreach ($victims as $v) { $ids[] = (int)$v->option_id; $vNames[] = (string)$v->option_name; $rec += (int)$v->bytes; }
                        $idSql = implode(',', $ids);
                        $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_id IN ($idSql)");
                        self::purge_wp_option_cache($vNames);
                        $del = count($ids); $remaining -= $del;
                    }
                }
                $deletedTotal += $del; $reclaimedTotal += $rec;
                $perCat[$slug] = ['deleted_rows' => $del, 'reclaimed_bytes' => $rec, 'keep_latest' => $keep];
            }
            $audit = get_option(self::AUDIT_OPTION, []); if (!is_array($audit)) $audit = [];
            $audit[] = ['at' => current_time('mysql', true), 'actor' => get_current_user_id(), 'categories' => $selected, 'deleted_rows' => $deletedTotal, 'reclaimed_bytes' => $reclaimedTotal, 'max_delete' => $limit];
            update_option(self::AUDIT_OPTION, array_slice($audit, -100), false);
            return ['contract' => 'mad4b.options-retention.prune.v1', 'dry_run' => false, 'max_delete' => $limit, 'deleted_rows' => $deletedTotal, 'reclaimed_bytes' => $reclaimedTotal, 'categories' => $perCat];
        } finally {
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
        }
    }

    public static function routes(): void
    {
        $perm = [__CLASS__, 'can_manage'];
        $wrap = static function ($out) { if (is_wp_error($out)) return $out; $r = rest_ensure_response($out); $r->header('Cache-Control', 'private, no-store'); return $r; };
        register_rest_route(self::NS, '/admin/options-retention', ['methods' => 'GET', 'permission_callback' => $perm, 'callback' => static fn() => $wrap(self::status())]);
        register_rest_route(self::NS, '/admin/options-retention/prune', ['methods' => 'POST', 'permission_callback' => $perm, 'callback' => static function ($r) use ($wrap) {
            $d = $r->get_json_params(); if (!is_array($d)) $d = [];
            return $wrap(self::prune(is_array($d['categories'] ?? null) ? $d['categories'] : [], is_array($d['keep_latest'] ?? null) ? $d['keep_latest'] : [], isset($d['max_delete']) ? (int)$d['max_delete'] : self::DEFAULT_MAX_DELETE, array_key_exists('dry_run', $d) ? (bool)$d['dry_run'] : true));
        }]);
    }

    public static function register_abilities(): void
    {
        if (!function_exists('wp_register_ability')) return;
        $metaR = ['public' => false, 'show_in_rest' => true, 'mcp' => ['public' => false, 'type' => 'tool', 'surface' => 'admin'], 'annotations' => ['readonly' => true, 'destructive' => false, 'idempotent' => true]];
        $metaW = ['public' => false, 'show_in_rest' => true, 'mcp' => ['public' => false, 'type' => 'tool', 'surface' => 'admin'], 'annotations' => ['readonly' => false, 'destructive' => true, 'idempotent' => true]];
        wp_register_ability('mad4b/options-retention-status', [
            'label' => 'Inspect WP Options Retention Status', 'description' => 'Audit allowlisted wp_options bloat categories and eligible retention savings.',
            'category' => 'mad4b-read', 'permission_callback' => [__CLASS__, 'can_manage'], 'meta' => $metaR,
            'input_schema' => ['type' => 'object', 'properties' => ['keep_latest' => ['type' => 'object', 'additionalProperties' => ['type' => 'integer']]], 'additionalProperties' => false],
            'output_schema' => ['type' => 'object', 'additionalProperties' => true],
            'execute_callback' => static fn($i = null) => self::status(is_array($i['keep_latest'] ?? null) ? $i['keep_latest'] : []),
        ]);
        wp_register_ability('mad4b/options-retention-prune', [
            'label' => 'Prune Governed WP Options Bloat', 'description' => 'Dry-run or prune allowlisted wp_options retention categories with keep_latest and bounded batch limits.',
            'category' => 'mad4b-write', 'permission_callback' => [__CLASS__, 'can_manage'], 'meta' => $metaW,
            'input_schema' => ['type' => 'object', 'properties' => ['categories' => ['type' => 'array', 'items' => ['type' => 'string']], 'keep_latest' => ['type' => 'object', 'additionalProperties' => ['type' => 'integer']], 'max_delete' => ['type' => 'integer'], 'dry_run' => ['type' => 'boolean']], 'additionalProperties' => false],
            'output_schema' => ['type' => 'object', 'additionalProperties' => true],
            'execute_callback' => static fn($i = null) => self::prune(is_array($i['categories'] ?? null) ? $i['categories'] : [], is_array($i['keep_latest'] ?? null) ? $i['keep_latest'] : [], isset($i['max_delete']) ? (int)$i['max_delete'] : self::DEFAULT_MAX_DELETE, array_key_exists('dry_run', (array)$i) ? (bool)$i['dry_run'] : true),
        ]);
    }
}
MAD4B_SCP_Options_Retention_Operations::boot();
