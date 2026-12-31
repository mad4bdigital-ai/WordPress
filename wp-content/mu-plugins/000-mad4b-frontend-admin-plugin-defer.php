<?php
/**
 * Plugin Name: MAD4B Self-Classifying Frontend Admin-Only Plugin Defer
 * Version: 2.0.0
 * Description: Defers strictly admin/import/backup/dev plugins on anonymous frontend GET/HEAD requests.
 *              Combines a verified baseline with automatic fail-closed static classification for any newly
 *              installed plugin (cached on disk by plugins mtime + active_plugins hash). Stored active_plugins
 *              option is NEVER modified.
 */
defined('ABSPATH') || exit;

(static function (): void {
    if (PHP_SAPI === 'cli' || (defined('WP_CLI') && WP_CLI)) {
        return;
    }
    $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    if ($method !== 'GET' && $method !== 'HEAD') {
        return;
    }
    if ((defined('DOING_AJAX') && DOING_AJAX)
        || (defined('DOING_CRON') && DOING_CRON)
        || (defined('REST_REQUEST') && REST_REQUEST)
        || (defined('WP_ADMIN') && WP_ADMIN)
        || (defined('XMLRPC_REQUEST') && XMLRPC_REQUEST)) {
        return;
    }
    $uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
    if (preg_match('#^/(?:[a-z]{2}(?:-[a-z]{2})?/)?(?:wp-admin|wp-login\.php|wp-cron\.php|xmlrpc\.php|wp-json)(?:/|\?|$)#i', $uri)) {
        return;
    }
    if (!empty($_SERVER['HTTP_AUTHORIZATION']) || !empty($_SERVER['HTTP_PHP_AUTH_USER'])) {
        return;
    }
    foreach (array_keys((array) ($_COOKIE ?? [])) as $cname) {
        if (preg_match('/^wordpress_(?:logged_in_|sec_|[a-f0-9]{16,})/iD', (string) $cname)) {
            return;
        }
    }
    if (isset($_GET['elementor-preview']) || isset($_GET['preview'])) {
        return;
    }

    $baseline = [
        'ai-provider-for-google/plugin.php',
        'ai-provider-for-openai/plugin.php',
        'better-search-replace/better-search-replace.php',
        'bulk-taxonomy-editor/bulk-taxonomy-editor.php',
        'duplicate-page/duplicatepage.php',
        'duplicator/duplicator.php',
        'erp/wp-erp.php',
        'fluent-boards/fluent-boards.php',
        'fluent-support/fluent-support.php',
        'folders/folders.php',
        'heic-support/heic-support.php',
        'jet-engine-wp-all-import/wpai-jetengine-automagic.php',
        'query-monitor/query-monitor.php',
        'tinymce-advanced/tinymce-advanced.php',
        'user-role-editor/user-role-editor.php',
        'user-switching/user-switching.php',
        'wordpress-importer/wordpress-importer.php',
        'wp-all-export-pro/wp-all-export-pro.php',
        'wp-all-import-pro/wp-all-import-pro.php',
        'wp-file-manager/file_folder_manager.php',
        'wpml-import/plugin.php',
        'wpml-meta-id-mapper-ui/wpml-meta-id-mapper-ui.php',
        'collaboration-registry/collaboration-registry.php',
        'mad4b-company-execution-reports/mad4b-company-execution-reports.php',
        'mad4b-content-creation-control/mad4b-content-creation-control.php',
        'mad4b-control-plane-notifications/mad4b-control-plane-notifications.php',
        'mad4b-deploy-canary/mad4b-deploy-canary.php',
        'mad4b-distribution-connectors/mad4b-distribution-connectors.php',
        'mad4b-lifecycle-orchestrator/mad4b-lifecycle-orchestrator.php',
        'mad4b-marketplace-sequential-runner/mad4b-marketplace-sequential-runner.php',
        'mad4b-provider-qualification-bridge/mad4b-provider-qualification-bridge.php',
        'mad4b-seo-opportunities/mad4b-seo-opportunities.php',
        'mcp-adapter/mcp-adapter.php',
    ];

    $auto_classify = static function (array $plugins, array $baseline_map): array {
        $pdir = defined('WP_PLUGIN_DIR') ? WP_PLUGIN_DIR : (WP_CONTENT_DIR . '/plugins');
        $mtime = @filemtime($pdir) ?: 0;
        $sig = hash('sha256', 'v2|' . $mtime . '|' . implode('|', $plugins));
        $cache_file = sys_get_temp_dir() . '/mad4b-plugin-defer-cls-' . substr(md5($pdir), 0, 12) . '.json';
        if (is_file($cache_file)) {
            $raw = @file_get_contents($cache_file);
            $data = is_string($raw) ? json_decode($raw, true) : null;
            if (is_array($data) && ($data['sig'] ?? '') === $sig && is_array($data['auto'] ?? null)) {
                return $data['auto'];
            }
        }
        $auto = [];
        $frontend_rx = '/\b(?:wp_enqueue_scripts|template_redirect|the_content|wp_head|wp_footer|add_shortcode|register_post_type|register_taxonomy|wp_ajax_nopriv_|register_rest_route|woocommerce_|elementor\/|jet-engine\/|wpml_|wp_redirect|send_headers|init_site_health)\b/i';
        $admin_rx = '/\b(?:is_admin\s*\(|admin_menu|admin_init|network_admin_menu|manage_options)\b/i';
        $never_rx = '/^(?:mad4b-|woocommerce|elementor|jet-|sitepress|wpml-|wp-super|litespeed|redis|object-cache|wordfence|seo-by-rank|wordpress-seo|advanced-custom|polylang|contact-form|wpforms|gravityforms|fluentform)/i';
        foreach ($plugins as $p) {
            $rel = (string) $p;
            if (isset($baseline_map[$rel]) || preg_match($never_rx, $rel)) {
                continue;
            }
            $fp = $pdir . '/' . $rel;
            if (!is_file($fp) || !is_readable($fp)) {
                continue;
            }
            $sz = @filesize($fp) ?: 0;
            if ($sz === 0 || $sz > 131072) {
                continue;
            }
            $src = @file_get_contents($fp);
            if (!is_string($src) || $src === '') {
                continue;
            }
            if (preg_match($frontend_rx, $src)) {
                continue;
            }
            if (preg_match($admin_rx, $src)) {
                $auto[] = $rel;
            }
        }
        @file_put_contents($cache_file, json_encode(['sig' => $sig, 'auto' => $auto], JSON_UNESCAPED_SLASHES), LOCK_EX);
        return $auto;
    };

    add_filter('option_active_plugins', static function ($plugins) use ($baseline, $auto_classify) {
        static $running = false;
        if ($running || !is_array($plugins)) {
            return $plugins;
        }
        $running = true;
        $extra_raw = function_exists('get_option') ? get_option('mad4b_perf_defer_plugins_extra_v1', []) : [];
        $excl_raw  = function_exists('get_option') ? get_option('mad4b_perf_defer_plugins_exclude_v1', []) : [];
        $eff_base  = array_values(array_unique(array_merge($baseline, is_array($extra_raw) ? array_map('strval', $extra_raw) : [])));
        if (is_array($excl_raw) && $excl_raw) {
            $eff_base = array_values(array_diff($eff_base, array_map('strval', $excl_raw)));
        }
        $skip = array_flip($eff_base);
        $auto = $auto_classify($plugins, $skip);
        if (is_array($excl_raw) && $excl_raw) {
            $auto = array_values(array_diff($auto, array_map('strval', $excl_raw)));
        }
        $auto_map = array_flip($auto);
        $filtered = [];
        $deferred = 0;
        $deferred_auto = 0;
        foreach ($plugins as $p) {
            $rel = (string) $p;
            if (isset($skip[$rel])) {
                $deferred++;
                continue;
            }
            if (isset($auto_map[$rel])) {
                $deferred++;
                $deferred_auto++;
                continue;
            }
            $filtered[] = $p;
        }
        if ($deferred > 0 && !headers_sent()) {
            header('X-MAD4B-Frontend-Plugins-Deferred: ' . $deferred, true);
            header('X-MAD4B-Frontend-Plugins-Auto: ' . $deferred_auto, true);
        }
        $running = false;
        return $filtered;
    }, 1);
})();
