<?php
/**
 * MAD4B SCP Dynamic Integrity Engine (Waves A / B / C).
 *
 * Site-neutral, policy-driven audit extensions for:
 *  - Wave A: Generic CSS & Blend/Contrast Rule Registry, Data <-> CSS Parity, Cron Heartbeat Guard.
 *  - Wave B: Brand Kit Inheritance Completeness, filemtime-cached owned plugin PHP syntax guard.
 *  - Wave C: Declarative Fleet Policy Manifest & Safe Remediation Registry metadata.
 */
if (!defined('ABSPATH')) {
    exit;
}

class MAD4B_SCP_Dynamic_Integrity_Engine_V1 {
    const POLICY_OPTION = 'mad4b_scp_fleet_policy_manifest_v1';
    const SYNTAX_CACHE_OPTION = 'mad4b_scp_owned_syntax_cache_v1';

    /**
     * Declarative Fleet Policy Manifest (filterable per site without editing core code).
     */
    public static function policy_manifest(): array {
        $defaults = [
            'schema' => 'mad4b.scp.fleet-policy.v1',
            'max_css_files_per_scan' => 400,
            'max_css_file_bytes' => 262144,
            'max_plugin_php_files_per_scan' => 160,
            'heartbeat_hooks' => [
                'mad4b_configuration_jobs_scan' => 3600,
                'mad4b_scp_perf_parity_audit_cron' => 7200,
            ],
            'required_kit_token_groups' => ['radius', 'color'],
            'allowlist_post_ids' => [],
            'wcag_min_ratio_normal' => 4.5,
            'wcag_min_ratio_large' => 3.0,
        ];
        $saved = function_exists('get_option') ? get_option(self::POLICY_OPTION, []) : [];
        $merged = is_array($saved) ? array_merge($defaults, $saved) : $defaults;
        return function_exists('apply_filters')
            ? (array) apply_filters('mad4b_scp_fleet_policy_manifest', $merged)
            : $merged;
    }

    /**
     * Dynamic CSS & Blend/Contrast Rule Registry (covers CTA, containers, overlays, image-box, hero).
     */
    public static function css_rules(): array {
        $rules = [
            [
                'id' => 'generic_overlay_non_normal_blend',
                'pattern' => '/elementor-(?:cta__bg-overlay|widget-call-to-action|background-overlay|widget-image-box|section|e-con)[^{}]*\{[^}]*mix-blend-mode\s*:\s*(?!normal\b)([a-z-]+)/i',
                'severity' => 'high',
                'remediation_job' => 'generic_blend_mode_normalize',
                'description' => 'Non-normal mix-blend-mode detected on overlay/container/card surface.',
            ],
        ];
        return function_exists('apply_filters')
            ? (array) apply_filters('mad4b_scp_css_rules', $rules)
            : $rules;
    }

    /**
     * Safe Remediation Registry mapping issue codes to declarative rollback-safe execution contracts.
     */
    public static function remediation_registry(): array {
        return [
            'generic_blend_mode_normalize' => [
                'staging_auto_eligible' => true,
                'production_requires_owner_approval' => true,
                'backup_required' => true,
                'verify_command' => 'wp mad4b presentation-audit',
            ],
            'cta_scrim_contrast_audit' => [
                'staging_auto_eligible' => true,
                'production_requires_owner_approval' => true,
                'backup_required' => true,
                'verify_command' => 'wp mad4b presentation-audit',
            ],
            'css_data_parity_regenerate' => [
                'staging_auto_eligible' => true,
                'production_requires_owner_approval' => false,
                'backup_required' => false,
                'verify_command' => 'wp mad4b presentation-audit',
            ],
            'brand_kit_radius_token_audit' => [
                'staging_auto_eligible' => false,
                'production_requires_owner_approval' => true,
                'backup_required' => true,
                'verify_command' => 'wp mad4b presentation-audit',
            ],
            'cron_heartbeat_rearm' => [
                'staging_auto_eligible' => true,
                'production_requires_owner_approval' => true,
                'backup_required' => false,
                'verify_command' => 'wp cron event list',
            ],
            'owned_plugin_syntax_quarantine' => [
                'staging_auto_eligible' => false,
                'production_requires_owner_approval' => true,
                'backup_required' => true,
                'verify_command' => 'php -l',
            ],
        ];
    }

    /**
     * Execute Wave A / B / C dynamic checks and append bounded counts + issues.
     */
    public static function run(array &$counts, array &$issues, callable $issue_factory, callable $bounded_reader): void {
        $policy = self::policy_manifest();
        $allow = array_map('intval', (array) ($policy['allowlist_post_ids'] ?? []));

        // Wave A1: Generic CSS Rule Registry across compiled Elementor CSS
        $counts['generic_css_rule_hits'] = 0;
        $counts['css_data_parity_drift'] = 0;
        $counts['scheduled_heartbeat_missing'] = 0;
        $counts['brand_kit_incomplete_groups'] = 0;
        $counts['owned_plugin_syntax_errors'] = 0;

        $uploads = function_exists('wp_upload_dir') ? wp_upload_dir() : [];
        $el_css_dir = (!empty($uploads['basedir']) ? rtrim((string) $uploads['basedir'], '/') : WP_CONTENT_DIR . '/uploads') . '/elementor/css';
        $rules = self::css_rules();
        $rule_hits = [];
        $parity_drifts = [];

        if (is_dir($el_css_dir)) {
            $css_files = glob($el_css_dir . '/post-*.css') ?: [];
            $max_files = max(50, min(1200, (int) ($policy['max_css_files_per_scan'] ?? 400)));
            $max_bytes = max(32768, min(1048576, (int) ($policy['max_css_file_bytes'] ?? 262144)));
            foreach (array_slice($css_files, 0, $max_files) as $cf) {
                $pid = 0;
                if (preg_match('/post-(\d+)\.css$/', $cf, $pm)) {
                    $pid = (int) $pm[1];
                }
                if ($pid > 0 && in_array($pid, $allow, true)) {
                    continue;
                }
                $css = $bounded_reader($cf, $max_bytes);
                if ($css === null) {
                    continue;
                }
                foreach ($rules as $rule) {
                    if (!empty($rule['pattern']) && preg_match((string) $rule['pattern'], $css, $m)) {
                        $rule_hits[] = [
                            'rule_id' => (string) ($rule['id'] ?? 'rule'),
                            'post_id' => $pid,
                            'file' => basename($cf),
                            'match' => strtolower((string) ($m[1] ?? '')),
                            'remediation_job' => (string) ($rule['remediation_job'] ?? 'generic_blend_mode_normalize'),
                        ];
                    }
                }
                // Wave A2: Data <-> Compiled CSS Parity (post modified newer than compiled CSS by > 60s)
                if ($pid > 0) {
                    $post_mod = function_exists('get_post_modified_time') ? (int) get_post_modified_time('U', true, $pid) : 0;
                    $css_mtime = (int) @filemtime($cf);
                    if ($post_mod > 0 && $css_mtime > 0 && ($post_mod - $css_mtime) > 60) {
                        $parity_drifts[] = [
                            'post_id' => $pid,
                            'file' => basename($cf),
                            'post_modified' => $post_mod,
                            'css_mtime' => $css_mtime,
                            'stale_seconds' => $post_mod - $css_mtime,
                        ];
                    }
                }
            }
        }

        $counts['generic_css_rule_hits'] = count($rule_hits);
        if ($rule_hits) {
            $first = $rule_hits[0];
            $issues[] = $issue_factory(
                'elementor_library',
                (int) $first['post_id'],
                'pres_generic_css_rule_violation',
                'high',
                count($rule_hits) . ' compiled CSS surface(s) violated dynamic blend/contrast rules.',
                [
                    'violation_count' => count($rule_hits),
                    'samples' => array_slice($rule_hits, 0, 20),
                    'remediation_job' => $first['remediation_job'],
                    'remediation_contract' => self::remediation_registry()[$first['remediation_job']] ?? null,
                ]
            );
        }

        $counts['css_data_parity_drift'] = count($parity_drifts);
        if ($parity_drifts) {
            $first = $parity_drifts[0];
            $issues[] = $issue_factory(
                'site',
                (int) $first['post_id'],
                'pres_css_data_parity_drift',
                'medium',
                count($parity_drifts) . ' compiled Elementor CSS file(s) are older than their source post modified time.',
                [
                    'drift_count' => count($parity_drifts),
                    'samples' => array_slice($parity_drifts, 0, 20),
                    'remediation_job' => 'css_data_parity_regenerate',
                    'remediation_contract' => self::remediation_registry()['css_data_parity_regenerate'] ?? null,
                ]
            );
        }

        // Wave A3: Cron & Probe Heartbeat Guard
        $missing_hooks = [];
        $now = time();
        foreach ((array) ($policy['heartbeat_hooks'] ?? []) as $hook => $max_interval) {
            $hook = (string) $hook;
            $max_age = max(300, (int) $max_interval);
            $next_wp = function_exists('wp_next_scheduled') ? wp_next_scheduled($hook) : false;
            $next_as = function_exists('as_next_scheduled_action') ? as_next_scheduled_action($hook) : false;
            $next = is_numeric($next_wp) ? (int) $next_wp : (is_numeric($next_as) ? (int) $next_as : 0);
            if ($next <= 0 || ($now - $next) > $max_age) {
                $missing_hooks[] = [
                    'hook' => $hook,
                    'next_scheduled' => $next,
                    'max_allowed_lag_seconds' => $max_age,
                ];
            }
        }
        $counts['scheduled_heartbeat_missing'] = count($missing_hooks);
        if ($missing_hooks) {
            $issues[] = $issue_factory(
                'site',
                0,
                'pres_scheduled_heartbeat_missing',
                'high',
                count($missing_hooks) . ' required monitoring cron hook(s) are unscheduled or overdue.',
                [
                    'hooks' => $missing_hooks,
                    'remediation_job' => 'cron_heartbeat_rearm',
                    'remediation_contract' => self::remediation_registry()['cron_heartbeat_rearm'] ?? null,
                ]
            );
        }

        // Wave B1: Brand Kit Inheritance Graph (required token groups)
        $kit_id = (int) get_option('elementor_active_kit', 0);
        if ($kit_id > 0) {
            $settings = get_post_meta($kit_id, '_elementor_page_settings', true);
            $settings = is_array($settings) ? $settings : [];
            $missing_groups = [];
            foreach ((array) ($policy['required_kit_token_groups'] ?? []) as $group) {
                $group = (string) $group;
                $found = false;
                foreach ($settings as $k => $v) {
                    if (stripos((string) $k, $group) !== false && !empty($v)) {
                        $found = true;
                        break;
                    }
                }
                if (!$found) {
                    $missing_groups[] = $group;
                }
            }
            $counts['brand_kit_incomplete_groups'] = count($missing_groups);
            if ($missing_groups) {
                $kit_title = function_exists('get_the_title') ? (string) get_the_title($kit_id) : '';
                $issues[] = $issue_factory(
                    'elementor_library',
                    $kit_id,
                    'pres_brand_kit_incomplete_inheritance',
                    'medium',
                    'Active Elementor Kit ' . $kit_id . ($kit_title !== '' ? ' ("' . $kit_title . '")' : '') . ' is missing token group(s): ' . implode(', ', $missing_groups),
                    [
                        'kit_id' => $kit_id,
                        'kit_title' => $kit_title,
                        'missing_groups' => $missing_groups,
                        'remediation_job' => 'brand_kit_radius_token_audit',
                    ]
                );
            }
        }

        // Master-Merge Awareness 1 (0dd9db5ade): Brand portability check for Elementor hash tokens inside shared mad4b-* CSS
        $counts['brand_portability_hash_tokens'] = 0;
        $hash_hits = [];
        $owned_css = array_merge(
            glob(WP_CONTENT_DIR . '/plugins/mad4b-*/assets/*.css') ?: [],
            glob(WP_CONTENT_DIR . '/plugins/mad4b-*/modules/*/assets/*.css') ?: [],
            glob(WP_CONTENT_DIR . '/plugins/mad4b-*/legacy-mu-tree/assets/*.css') ?: []
        );
        foreach (array_slice($owned_css, 0, 120) as $ocss) {
            $css_txt = $bounded_reader($ocss, 262144);
            if ($css_txt === null) {
                continue;
            }
            if (preg_match('/(?:--e-global-(?:color|typography)-[a-f0-9]{7}\b|\.elementor-element-[a-f0-9]{7}\b)/i', $css_txt, $hm)) {
                $hash_hits[] = [
                    'file' => str_replace(WP_CONTENT_DIR . '/', '', $ocss),
                    'token' => $hm[0],
                ];
            }
        }
        $counts['brand_portability_hash_tokens'] = count($hash_hits);
        if ($hash_hits) {
            $issues[] = $issue_factory(
                'site',
                0,
                'pres_brand_portability_hash_token_drift',
                'medium',
                count($hash_hits) . ' shared mad4b-* CSS file(s) contain site-specific Elementor hash tokens (portability risk).',
                [
                    'affected_count' => count($hash_hits),
                    'samples' => array_slice($hash_hits, 0, 15),
                    'remediation_job' => 'brand_portability_token_cleanup',
                ]
            );
        }

        // Master-Merge Awareness 2 (1b53ef4e39 / b667b366a6): Empty @media block check in ATF/critical CSS
        $counts['atf_empty_media_blocks'] = 0;
        $atf_hits = [];
        foreach ($owned_css as $ocss) {
            $bn = strtolower(basename($ocss));
            if (strpos($bn, 'atf') === false && strpos($bn, 'critical') === false) {
                continue;
            }
            $css_txt = $bounded_reader($ocss, 262144);
            if ($css_txt !== null && preg_match('/@media[^{]+\{\s*\}/i', $css_txt)) {
                $atf_hits[] = str_replace(WP_CONTENT_DIR . '/', '', $ocss);
            }
        }
        $counts['atf_empty_media_blocks'] = count($atf_hits);
        if ($atf_hits) {
            $issues[] = $issue_factory(
                'site',
                0,
                'pres_atf_empty_media_block',
                'medium',
                count($atf_hits) . ' ATF/critical CSS file(s) contain empty @media blocks.',
                [
                    'files' => array_slice($atf_hits, 0, 10),
                    'remediation_job' => 'atf_media_query_audit',
                ]
            );
        }

        // Master-Merge Awareness 3 (531b8daada): page_for_posts target integrity check
        $counts['page_for_posts_target_drift'] = 0;
        $pfp_id = (int) get_option('page_for_posts', 0);
        if ($pfp_id > 0 && function_exists('get_post_status') && get_post_status($pfp_id) !== 'publish') {
            $counts['page_for_posts_target_drift'] = 1;
            $issues[] = $issue_factory(
                'page',
                $pfp_id,
                'pres_page_for_posts_target_drift',
                'medium',
                'Configured page_for_posts (' . $pfp_id . ') is not published.',
                [
                    'post_id' => $pfp_id,
                    'status' => (string) get_post_status($pfp_id),
                    'remediation_job' => 'cache_lifecycle_page_for_posts_audit',
                ]
            );
        }

        // Master-Merge Awareness 4 (6d6a568efe / 6a10c76c37): Canonical a11y contrast guard presence check
        $counts['a11y_contrast_guard_missing'] = 0;
        $a11y_found = false;
        foreach (array_merge(
            glob(WP_CONTENT_DIR . '/mu-plugins/*a11y*guard*.php') ?: [],
            glob(WP_CONTENT_DIR . '/mu-plugins/*a11y*contrast*.php') ?: [],
            glob(WP_CONTENT_DIR . '/plugins/mad4b-*/includes/mu-compat/*a11y*guard*.php') ?: [],
            glob(WP_CONTENT_DIR . '/plugins/mad4b-*/**/*a11y*contrast*.php') ?: [],
            glob(WP_CONTENT_DIR . '/plugins/mad4b-*/modules/*/*a11y*.php') ?: [],
            glob(WP_CONTENT_DIR . '/plugins/mad4b-*/legacy-mu-tree/*/*a11y*.php') ?: []
        ) as $af) {
            if (is_readable($af)) {
                $a11y_found = true;
                break;
            }
        }
        if (!$a11y_found && is_dir(WP_CONTENT_DIR . '/mu-plugins')) {
            $counts['a11y_contrast_guard_missing'] = 1;
            $issues[] = $issue_factory(
                'site',
                0,
                'pres_a11y_contrast_guard_missing',
                'low',
                'No canonical a11y contrast guard file found under mu-plugins or owned mad4b-* directories.',
                [
                    'remediation_job' => 'a11y_guard_presence_audit',
                ]
            );
        }

        // Wave B2: filemtime-cached pure-PHP TOKEN_PARSE syntax guard for owned mad4b-* plugins
        if (defined('TOKEN_PARSE')) {
            $cache = get_option(self::SYNTAX_CACHE_OPTION, []);
            $cache = is_array($cache) ? $cache : [];
            $new_cache = [];
            $syntax_errs = [];
            $plugin_files = glob(WP_CONTENT_DIR . '/plugins/mad4b-*/*.php') ?: [];
            $max_php = max(20, min(400, (int) ($policy['max_plugin_php_files_per_scan'] ?? 160)));
            foreach (array_slice($plugin_files, 0, $max_php) as $pf) {
                $mt = (int) @filemtime($pf);
                $ck = md5($pf);
                if (isset($cache[$ck]) && (int) ($cache[$ck]['mtime'] ?? 0) === $mt) {
                    $new_cache[$ck] = $cache[$ck];
                    if (!empty($cache[$ck]['error'])) {
                        $syntax_errs[] = $cache[$ck]['error'];
                    }
                    continue;
                }
                $src = $bounded_reader($pf, 524288);
                if ($src === null) {
                    continue;
                }
                $err = null;
                try {
                    token_get_all($src, TOKEN_PARSE);
                } catch (Throwable $e) {
                    $err = [
                        'file' => str_replace(WP_CONTENT_DIR . '/', '', $pf),
                        'line' => (int) $e->getLine(),
                        'error' => substr($e->getMessage(), 0, 160),
                    ];
                    $syntax_errs[] = $err;
                }
                $new_cache[$ck] = ['mtime' => $mt, 'error' => $err];
            }
            if ($new_cache !== $cache && function_exists('update_option')) {
                update_option(self::SYNTAX_CACHE_OPTION, $new_cache, false);
            }
            $counts['owned_plugin_syntax_errors'] = count($syntax_errs);
            if ($syntax_errs) {
                $issues[] = $issue_factory(
                    'site',
                    0,
                    'pres_owned_plugin_syntax_error',
                    'critical',
                    count($syntax_errs) . ' owned mad4b-* plugin entrypoint file(s) failed PHP syntax validation.',
                    [
                        'errors' => array_slice($syntax_errs, 0, 10),
                        'remediation_job' => 'owned_plugin_syntax_quarantine',
                        'remediation_contract' => self::remediation_registry()['owned_plugin_syntax_quarantine'] ?? null,
                    ]
                );
            }
        }
    }
}
