<?php
defined('ABSPATH') || exit;

final class MAD4B_SCP_Large_Option_Store_Operations
{
    public const NS = 'mad4b/v1';
    public const READY_OPTION = 'mad4b_scp_large_option_store_ready_v1';
    public const AUDIT_OPTION = 'mad4b_scp_large_option_store_audit_v1';

    public const MANAGED_OPTIONS = [
        'mad4b_cache_query_definition_observation_v1',
        'mad4b_content_readiness_issues_v1',
        'mad4b_content_readiness_resolved_archive_v1',
        'mad4b_adaptive_theme_builder_priority_v1',
        'mad4b_cache_lifecycle_routes_v1',
        'mad4b_media_reference_audit_findings_v1',
        'mad4b_adaptive_presentation_discovery_v1',
        'mad4b_elementor_localization_outbox_v1',
        'mad4b_wpml_section_jobs_outbox_v1',
        'mad4b_nile_source_reference_v1',
        'mad4b_live_render_blocking_v1',
        'mad4b_tour_photo_quality_alerts_v1',
        'mad4b_configuration_alerts_v1',
        'mad4b_content_readiness_events_v1',
        'mad4b_supplier_quote_sheet_reference_v1',
        'mad4b_content_readiness_audit_v1',
        'mad4b_native_page_modes_changes_v1',
        'mad4b_scp_remote_work_queue_v1',
        'mad4b_seo_opportunities_v1',
        'mad4b_scp_context_assets_v1',
        'mad4b_wpml_frontend_visibility_v1',
        'company_media_governance_recovery_history_v1',
    ];

    private static array $cache = [];

    public static function table_name(): string
    {
        global $wpdb;
        return $wpdb->prefix . 'mad4b_large_option_store';
    }

    public static function is_ready(): bool
    {
        return (int)get_option(self::READY_OPTION, 0) === 1;
    }

    public static function boot(): void
    {
        add_action('rest_api_init', [__CLASS__, 'routes'], 34);
        add_action('wp_abilities_api_init', [__CLASS__, 'register_abilities'], 48);
        foreach (self::MANAGED_OPTIONS as $opt) {
            add_filter('pre_option_' . $opt, static fn($pre, $name = null) => self::intercept_get($pre, $opt), 5, 2);
            add_filter('pre_update_option_' . $opt, static fn($val, $old = null, $name = null) => self::intercept_update($val, $old, $opt), 5, 3);
        }
        add_action('added_option', [__CLASS__, 'intercept_added'], 5, 2);
        add_action('delete_option', [__CLASS__, 'intercept_delete'], 5, 1);
    }

    public static function can_manage($input = null): bool
    {
        return current_user_can('mad4b_manage_company_operations') || current_user_can('manage_options');
    }

    public static function ensure_table(): bool
    {
        global $wpdb;
        $table = self::table_name();
        $sql = "CREATE TABLE IF NOT EXISTS `{$table}` (
            `option_name` VARCHAR(191) NOT NULL,
            `option_value` LONGTEXT NOT NULL,
            `payload_bytes` BIGINT UNSIGNED NOT NULL DEFAULT 0,
            `payload_sha256` CHAR(64) NOT NULL DEFAULT '',
            `updated_at` DATETIME NOT NULL,
            PRIMARY KEY (`option_name`),
            KEY `idx_updated_at` (`updated_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci ROW_FORMAT=DYNAMIC";
        $wpdb->query($sql);
        update_option(self::READY_OPTION, 1, false);
        return true;
    }

    public static function clear_runtime_cache(?string $opt = null): void
    {
        if ($opt === null) self::$cache = [];
        else unset(self::$cache[$opt]);
    }

    private static function purge_wp_option_cache(string $opt): void
    {
        if (!function_exists('wp_cache_delete')) return;
        wp_cache_delete($opt, 'options');
        wp_cache_delete('alloptions', 'options');
        wp_cache_delete('notoptions', 'options');
    }

    public static function intercept_get($pre, string $opt)
    {
        if ($pre !== false || !self::is_ready()) return $pre;
        if (array_key_exists($opt, self::$cache)) return self::$cache[$opt];
        global $wpdb;
        $table = self::table_name();
        $prevSup = method_exists($wpdb, 'suppress_errors') ? $wpdb->suppress_errors(true) : null;
        $raw = $wpdb->get_var($wpdb->prepare("SELECT option_value FROM `{$table}` WHERE option_name = %s LIMIT 1", $opt));
        if ($prevSup !== null) $wpdb->suppress_errors($prevSup);
        if ($raw === null || !empty($wpdb->last_error)) return $pre;
        $val = maybe_unserialize($raw);
        self::$cache[$opt] = $val;
        return $val;
    }

    public static function intercept_update($value, $oldValue, string $opt)
    {
        if (!self::is_ready()) return $value;
        global $wpdb;
        $table = self::table_name();
        $raw = maybe_serialize($value);
        $bytes = strlen((string)$raw);
        $sha = hash('sha256', (string)$raw);
        $now = current_time('mysql', true);
        $ok = $wpdb->query($wpdb->prepare(
            "INSERT INTO `{$table}` (option_name, option_value, payload_bytes, payload_sha256, updated_at) VALUES (%s, %s, %d, %s, %s) ON DUPLICATE KEY UPDATE option_value = VALUES(option_value), payload_bytes = VALUES(payload_bytes), payload_sha256 = VALUES(payload_sha256), updated_at = VALUES(updated_at)",
            $opt, (string)$raw, $bytes, $sha, $now
        ));
        if ($ok === false) return $value;
        self::$cache[$opt] = $value;
        $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name = %s", $opt));
        self::purge_wp_option_cache($opt);
        return $oldValue;
    }

    public static function intercept_added(string $opt, $value): void
    {
        if (!in_array($opt, self::MANAGED_OPTIONS, true) || !self::is_ready()) return;
        self::write($opt, $value);
    }

    public static function intercept_delete(string $opt): void
    {
        if (!in_array($opt, self::MANAGED_OPTIONS, true) || !self::is_ready()) return;
        global $wpdb;
        $table = self::table_name();
        $wpdb->query($wpdb->prepare("DELETE FROM `{$table}` WHERE option_name = %s", $opt));
        unset(self::$cache[$opt]);
    }

    public static function read(string $opt, $default = false)
    {
        if (!in_array($opt, self::MANAGED_OPTIONS, true)) return get_option($opt, $default);
        if (self::is_ready()) {
            $hit = self::intercept_get(false, $opt);
            if ($hit !== false) return $hit;
        }
        return get_option($opt, $default);
    }

    public static function write(string $opt, $value): bool
    {
        if (!in_array($opt, self::MANAGED_OPTIONS, true)) return update_option($opt, $value, false);
        if (!self::is_ready()) self::ensure_table();
        global $wpdb;
        $table = self::table_name();
        $raw = maybe_serialize($value);
        $bytes = strlen((string)$raw);
        $sha = hash('sha256', (string)$raw);
        $now = current_time('mysql', true);
        $ok = $wpdb->query($wpdb->prepare(
            "INSERT INTO `{$table}` (option_name, option_value, payload_bytes, payload_sha256, updated_at) VALUES (%s, %s, %d, %s, %s) ON DUPLICATE KEY UPDATE option_value = VALUES(option_value), payload_bytes = VALUES(payload_bytes), payload_sha256 = VALUES(payload_sha256), updated_at = VALUES(updated_at)",
            $opt, (string)$raw, $bytes, $sha, $now
        ));
        if ($ok === false) return false;
        self::$cache[$opt] = $value;
        $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name = %s", $opt));
        self::purge_wp_option_cache($opt);
        return true;
    }

    public static function remove(string $opt): bool
    {
        if (!in_array($opt, self::MANAGED_OPTIONS, true)) return delete_option($opt);
        global $wpdb;
        if (self::is_ready()) {
            $table = self::table_name();
            $wpdb->query($wpdb->prepare("DELETE FROM `{$table}` WHERE option_name = %s", $opt));
        }
        $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name = %s", $opt));
        self::purge_wp_option_cache($opt);
        unset(self::$cache[$opt]);
        return true;
    }

    public static function status(): array
    {
        global $wpdb;
        $table = self::table_name();
        $ready = self::is_ready();
        $items = []; $wpBytesTotal = 0; $storeBytesTotal = 0; $migratedCount = 0;
        foreach (self::MANAGED_OPTIONS as $opt) {
            $wpRow = $wpdb->get_row($wpdb->prepare("SELECT LENGTH(option_value) AS bytes, SHA2(option_value, 256) AS sha FROM {$wpdb->options} WHERE option_name = %s LIMIT 1", $opt));
            $stRow = $ready ? $wpdb->get_row($wpdb->prepare("SELECT payload_bytes AS bytes, payload_sha256 AS sha, updated_at FROM `{$table}` WHERE option_name = %s LIMIT 1", $opt)) : null;
            $wpB = (int)($wpRow->bytes ?? 0); $stB = (int)($stRow->bytes ?? 0);
            $wpBytesTotal += $wpB; $storeBytesTotal += $stB;
            $migrated = ($stRow !== null && $wpRow === null);
            if ($migrated) $migratedCount++;
            $items[$opt] = ['in_wp_options' => $wpRow !== null, 'wp_options_bytes' => $wpB, 'in_store' => $stRow !== null, 'store_bytes' => $stB, 'migrated' => $migrated, 'updated_at' => $stRow->updated_at ?? null];
        }
        return [
            'contract' => 'mad4b.large-option-store.status.v1',
            'table' => $table, 'ready' => $ready,
            'managed_count' => count(self::MANAGED_OPTIONS), 'migrated_count' => $migratedCount,
            'remaining_wp_options_bytes' => $wpBytesTotal, 'store_bytes' => $storeBytesTotal,
            'options' => $items,
        ];
    }

    public static function migrate(array $options = [], bool $dryRun = true, bool $deleteFromWpOptions = true)
    {
        global $wpdb;
        $selected = empty($options) ? self::MANAGED_OPTIONS : array_values(array_unique(array_map('strval', $options)));
        foreach ($selected as $opt) {
            if (!in_array($opt, self::MANAGED_OPTIONS, true)) return new WP_Error('unknown_option', "Option '$opt' is not allowlisted for large option store.", ['status' => 422]);
        }
        $plan = []; $eligible = 0; $eligibleBytes = 0;
        foreach ($selected as $opt) {
            $row = $wpdb->get_row($wpdb->prepare("SELECT LENGTH(option_value) AS bytes FROM {$wpdb->options} WHERE option_name = %s LIMIT 1", $opt));
            $b = (int)($row->bytes ?? 0);
            if ($row !== null) { $eligible++; $eligibleBytes += $b; }
            $plan[$opt] = ['in_wp_options' => $row !== null, 'bytes' => $b];
        }
        if ($dryRun) {
            return ['contract' => 'mad4b.large-option-store.migrate.v1', 'dry_run' => true, 'eligible_count' => $eligible, 'eligible_bytes' => $eligibleBytes, 'migrated_count' => 0, 'reclaimed_wp_options_bytes' => 0, 'options' => $plan];
        }

        $lock = 'mad4b:large-option-store:' . get_current_blog_id();
        if ((int)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 5)', $lock)) !== 1)
            return new WP_Error('busy', 'Concurrent large option migration in progress.', ['status' => 423]);

        try {
            self::ensure_table();
            $table = self::table_name();
            $migrated = 0; $reclaimed = 0; $results = [];
            foreach ($selected as $opt) {
                $raw = $wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1", $opt));
                if ($raw === null) { $results[$opt] = ['status' => 'skipped_not_in_wp_options']; continue; }
                $bytes = strlen((string)$raw);
                $sha = hash('sha256', (string)$raw);
                $now = current_time('mysql', true);
                $wpdb->query($wpdb->prepare(
                    "INSERT INTO `{$table}` (option_name, option_value, payload_bytes, payload_sha256, updated_at) VALUES (%s, %s, %d, %s, %s) ON DUPLICATE KEY UPDATE option_value = VALUES(option_value), payload_bytes = VALUES(payload_bytes), payload_sha256 = VALUES(payload_sha256), updated_at = VALUES(updated_at)",
                    $opt, (string)$raw, $bytes, $sha, $now
                ));
                $verifyRaw = $wpdb->get_var($wpdb->prepare("SELECT option_value FROM `{$table}` WHERE option_name = %s LIMIT 1", $opt));
                if ($verifyRaw === null || hash('sha256', (string)$verifyRaw) !== $sha) {
                    return new WP_Error('readback_mismatch', "SHA-256 readback mismatch migrating $opt.", ['status' => 502]);
                }
                self::$cache[$opt] = maybe_unserialize($verifyRaw);
                if ($deleteFromWpOptions) {
                    $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name = %s", $opt));
        self::purge_wp_option_cache($opt);
                    $reclaimed += $bytes;
                }
                $migrated++;
                $results[$opt] = ['status' => 'migrated', 'bytes' => $bytes, 'sha256' => $sha, 'deleted_from_wp_options' => $deleteFromWpOptions];
            }
            $audit = get_option(self::AUDIT_OPTION, []); if (!is_array($audit)) $audit = [];
            $audit[] = ['at' => current_time('mysql', true), 'actor' => get_current_user_id(), 'migrated_count' => $migrated, 'reclaimed_bytes' => $reclaimed, 'options' => array_keys($results)];
            update_option(self::AUDIT_OPTION, array_slice($audit, -50), false);
            return ['contract' => 'mad4b.large-option-store.migrate.v1', 'dry_run' => false, 'table' => $table, 'migrated_count' => $migrated, 'reclaimed_wp_options_bytes' => $reclaimed, 'options' => $results];
        } finally {
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
        }
    }

    public static function routes(): void
    {
        $perm = [__CLASS__, 'can_manage'];
        $wrap = static function ($out) { if (is_wp_error($out)) return $out; $r = rest_ensure_response($out); $r->header('Cache-Control', 'private, no-store'); return $r; };
        register_rest_route(self::NS, '/admin/large-option-store', ['methods' => 'GET', 'permission_callback' => $perm, 'callback' => static fn() => $wrap(self::status())]);
        register_rest_route(self::NS, '/admin/large-option-store/migrate', ['methods' => 'POST', 'permission_callback' => $perm, 'callback' => static function ($r) use ($wrap) {
            $d = $r->get_json_params(); if (!is_array($d)) $d = [];
            return $wrap(self::migrate(is_array($d['options'] ?? null) ? $d['options'] : [], array_key_exists('dry_run', $d) ? (bool)$d['dry_run'] : true, array_key_exists('delete_from_wp_options', $d) ? (bool)$d['delete_from_wp_options'] : true));
        }]);
    }

    public static function register_abilities(): void
    {
        if (!function_exists('wp_register_ability')) return;
        $metaR = ['public' => false, 'show_in_rest' => true, 'mcp' => ['public' => false, 'type' => 'tool', 'surface' => 'admin'], 'annotations' => ['readonly' => true, 'destructive' => false, 'idempotent' => true]];
        $metaW = ['public' => false, 'show_in_rest' => true, 'mcp' => ['public' => false, 'type' => 'tool', 'surface' => 'admin'], 'annotations' => ['readonly' => false, 'destructive' => false, 'idempotent' => true]];
        wp_register_ability('mad4b/large-option-store-status', [
            'label' => 'Inspect Large Option Store Status', 'description' => 'Audit migration status of allowlisted multi-MB operational options offloaded from wp_options to dedicated InnoDB storage.',
            'category' => 'mad4b-read', 'permission_callback' => [__CLASS__, 'can_manage'], 'meta' => $metaR,
            'input_schema' => ['type' => 'object', 'properties' => [], 'additionalProperties' => false],
            'output_schema' => ['type' => 'object', 'additionalProperties' => true],
            'execute_callback' => static fn() => self::status(),
        ]);
        wp_register_ability('mad4b/large-option-store-migrate', [
            'label' => 'Migrate Large Options to Dedicated Table', 'description' => 'Dry-run or migrate allowlisted multi-MB options from wp_options into wp_mad4b_large_option_store with SHA-256 readback verification.',
            'category' => 'mad4b-write', 'permission_callback' => [__CLASS__, 'can_manage'], 'meta' => $metaW,
            'input_schema' => ['type' => 'object', 'properties' => ['options' => ['type' => 'array', 'items' => ['type' => 'string']], 'dry_run' => ['type' => 'boolean'], 'delete_from_wp_options' => ['type' => 'boolean']], 'additionalProperties' => false],
            'output_schema' => ['type' => 'object', 'additionalProperties' => true],
            'execute_callback' => static fn($i = null) => self::migrate(is_array($i['options'] ?? null) ? $i['options'] : [], array_key_exists('dry_run', (array)$i) ? (bool)$i['dry_run'] : true, array_key_exists('delete_from_wp_options', (array)$i) ? (bool)$i['delete_from_wp_options'] : true),
        ]);
    }
}
MAD4B_SCP_Large_Option_Store_Operations::boot();
