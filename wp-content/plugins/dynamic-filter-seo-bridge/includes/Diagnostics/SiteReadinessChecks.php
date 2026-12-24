<?php
namespace DynamicFilterSEOBridge\Diagnostics;

/**
 * Site-neutral self-readiness checks for any WordPress installation running DFSB.
 * Pure helper: accepts explicit runtime inputs so it stays deterministic and testable.
 */
final class SiteReadinessChecks {
    public const DEFAULT_MIN_JSF_VERSION = '3.8.3.1';
    public const DEFAULT_MAX_JSF_MAJOR   = 3;

    /**
     * Evaluate overall readiness across JetSmartFilters compatibility,
     * rate-limit backend attestation, active sitemap profiles, and
     * LiteSpeed JS protection.
     *
     * @param array<string,mixed> $input
     * @return array{overall:string,checks:array<int,array<string,string>>}
     */
    public static function evaluate(array $input): array {
        $checks = array(
            self::checkJetSmartFilters($input),
            self::checkRateLimitBackend($input),
            self::checkSitemapProfiles($input),
            self::checkLiteSpeedProtection($input),
        );

        $overall = 'ok';
        foreach ($checks as $check) {
            if ($check['status'] === 'fail') {
                $overall = 'fail';
                break;
            }
            if ($check['status'] === 'warn') {
                $overall = 'warn';
            }
        }

        return array(
            'overall' => $overall,
            'checks'  => $checks,
        );
    }

    /**
     * Collect live runtime inputs from WordPress safely (read-only).
     *
     * @param array<string,mixed> $config
     * @param array<string,array<string,mixed>> $profiles
     * @return array<string,mixed>
     */
    public static function fromEnvironment(array $config, array $profiles): array {
        $jsfVersion = 'unknown';
        foreach (array('JET_SMART_FILTERS_VERSION', 'JET_SMART_FILTERS_VER') as $constant) {
            if (defined($constant)) {
                $value = trim((string) constant($constant));
                if ($value !== '') {
                    $jsfVersion = $value;
                    break;
                }
            }
        }
        if ($jsfVersion === 'unknown' && defined('WP_PLUGIN_DIR') && function_exists('get_file_data')) {
            $file = rtrim((string) WP_PLUGIN_DIR, '/\\') . '/jet-smart-filters/jet-smart-filters.php';
            if (is_file($file)) {
                $data = get_file_data($file, array('Version' => 'Version'), 'plugin');
                $value = is_array($data) ? trim((string) ($data['Version'] ?? '')) : '';
                if ($value !== '') {
                    $jsfVersion = $value;
                }
            }
        }

        $rateLimitMode = 'unavailable';
        if (defined('DFSB_EXTERNAL_WAF_RATE_LIMIT_ATTESTED') && constant('DFSB_EXTERNAL_WAF_RATE_LIMIT_ATTESTED')) {
            $rateLimitMode = 'external_waf_attested';
        } elseif (function_exists('apply_filters')) {
            $proof = apply_filters('dfsb_atomic_rate_limit_backend_proof', null);
            if (!empty($proof)) {
                $rateLimitMode = 'certified_atomic_cache';
            }
        }

        $lscActive = defined('LSCWP_V') || class_exists('\LiteSpeed\Core');
        $lscExcludeHooked = function_exists('has_filter') && (
            has_filter('litespeed_optimize_js_excludes') !== false ||
            has_filter('litespeed_optm_js_defer_exc') !== false
        );

        return array(
            'global_enabled'      => !empty($config['enabled']),
            'jsf_version'         => $jsfVersion,
            'min_jsf_version'     => self::DEFAULT_MIN_JSF_VERSION,
            'max_jsf_major'       => self::DEFAULT_MAX_JSF_MAJOR,
            'rate_limit_mode'     => $rateLimitMode,
            'profiles'            => $profiles,
            'lsc_active'          => $lscActive,
            'lsc_exclude_hooked'  => $lscExcludeHooked,
        );
    }

    /**
     * @param array<string,mixed> $input
     * @return array<string,string>
     */
    private static function checkJetSmartFilters(array $input): array {
        $version  = trim((string) ($input['jsf_version'] ?? 'unknown'));
        $minVer   = trim((string) ($input['min_jsf_version'] ?? self::DEFAULT_MIN_JSF_VERSION));
        $maxMajor = (int) ($input['max_jsf_major'] ?? self::DEFAULT_MAX_JSF_MAJOR);

        if ($version === '' || $version === 'unknown') {
            return array(
                'id'      => 'jsf_compat',
                'label'   => 'JetSmartFilters compatibility',
                'status'  => 'warn',
                'summary' => 'Version unknown or plugin not detected.',
                'action'  => 'Verify JetSmartFilters 3.x (>= ' . $minVer . ') is installed and active.',
            );
        }

        $major = (int) strtok($version, '.');
        if ($major !== $maxMajor) {
            return array(
                'id'      => 'jsf_compat',
                'label'   => 'JetSmartFilters compatibility',
                'status'  => 'fail',
                'summary' => 'Detected ' . $version . '; expected major version ' . $maxMajor . '.x.',
                'action'  => 'Update compatibility matrix before enabling live AJAX filters.',
            );
        }

        if (version_compare($version, $minVer, '<')) {
            return array(
                'id'      => 'jsf_compat',
                'label'   => 'JetSmartFilters compatibility',
                'status'  => 'fail',
                'summary' => 'Detected ' . $version . '; minimum supported is ' . $minVer . '.',
                'action'  => 'Upgrade JetSmartFilters to >= ' . $minVer . '.',
            );
        }

        return array(
            'id'      => 'jsf_compat',
            'label'   => 'JetSmartFilters compatibility',
            'status'  => 'ok',
            'summary' => 'Compatible (' . $version . ', >= ' . $minVer . ', major ' . $maxMajor . '.x).',
            'action'  => 'None required.',
        );
    }

    /**
     * @param array<string,mixed> $input
     * @return array<string,string>
     */
    private static function checkRateLimitBackend(array $input): array {
        $mode = trim((string) ($input['rate_limit_mode'] ?? 'unavailable'));
        if ($mode === 'external_waf_attested' || $mode === 'certified_atomic_cache') {
            return array(
                'id'      => 'rate_limit_backend',
                'label'   => 'AJAX rate-limit backend',
                'status'  => 'ok',
                'summary' => 'Ready (' . $mode . ').',
                'action'  => 'None required.',
            );
        }

        return array(
            'id'      => 'rate_limit_backend',
            'label'   => 'AJAX rate-limit backend',
            'status'  => 'fail',
            'summary' => 'Unavailable (rate_limit_backend_unavailable → AJAX endpoint returns HTTP 503).',
            'action'  => 'Attest edge/WAF rate limiting via DFSB_EXTERNAL_WAF_RATE_LIMIT_ATTESTED = true or provide an atomic cache proof.',
        );
    }

    /**
     * @param array<string,mixed> $input
     * @return array<string,string>
     */
    private static function checkSitemapProfiles(array $input): array {
        $profiles = isset($input['profiles']) && is_array($input['profiles']) ? $input['profiles'] : array();
        if (empty($profiles)) {
            return array(
                'id'      => 'sitemap_profiles',
                'label'   => 'Active sitemap profiles',
                'status'  => 'fail',
                'summary' => 'No profiles configured; sitemap will return empty/404.',
                'action'  => 'Create an enabled profile with post_types, routes, sitemap=true, and auto_publish=true.',
            );
        }

        $ready = array();
        $incomplete = array();
        foreach ($profiles as $id => $profile) {
            if (!is_array($profile) || empty($profile['enabled'])) {
                continue;
            }
            $hasSitemap     = !empty($profile['sitemap']);
            $hasAutoPublish = !empty($profile['auto_publish']);
            $hasPostTypes   = !empty($profile['post_types']) && is_array($profile['post_types']);
            $hasRoutes      = !empty($profile['routes']) && is_array($profile['routes']);
            if ($hasSitemap && $hasAutoPublish && $hasPostTypes && $hasRoutes) {
                $ready[] = (string) $id;
            } else {
                $missing = array();
                if (!$hasSitemap) { $missing[] = 'sitemap'; }
                if (!$hasAutoPublish) { $missing[] = 'auto_publish'; }
                if (!$hasPostTypes) { $missing[] = 'post_types'; }
                if (!$hasRoutes) { $missing[] = 'routes'; }
                $incomplete[] = (string) $id . ' (missing: ' . implode(', ', $missing) . ')';
            }
        }

        if (!empty($ready)) {
            $summary = count($ready) . ' ready (' . implode(', ', $ready) . ').';
            if (!empty($incomplete)) {
                return array(
                    'id'      => 'sitemap_profiles',
                    'label'   => 'Active sitemap profiles',
                    'status'  => 'warn',
                    'summary' => $summary . ' Incomplete: ' . implode('; ', $incomplete) . '.',
                    'action'  => 'Review incomplete enabled profiles before publishing.',
                );
            }
            return array(
                'id'      => 'sitemap_profiles',
                'label'   => 'Active sitemap profiles',
                'status'  => 'ok',
                'summary' => $summary,
                'action'  => 'None required.',
            );
        }

        return array(
            'id'      => 'sitemap_profiles',
            'label'   => 'Active sitemap profiles',
            'status'  => 'fail',
            'summary' => !empty($incomplete)
                ? 'No complete sitemap profile. Incomplete: ' . implode('; ', $incomplete) . '.'
                : 'No enabled profiles configured for sitemap publication.',
            'action'  => 'Enable a profile with post_types, routes, sitemap=true, and auto_publish=true, then flush Rank Math sitemap cache.',
        );
    }

    /**
     * @param array<string,mixed> $input
     * @return array<string,string>
     */
    private static function checkLiteSpeedProtection(array $input): array {
        $lscActive = !empty($input['lsc_active']);
        $hooked    = !empty($input['lsc_exclude_hooked']);

        if (!$lscActive) {
            return array(
                'id'      => 'litespeed_js_protection',
                'label'   => 'LiteSpeed JS protection',
                'status'  => 'ok',
                'summary' => 'LiteSpeed Cache not detected; JS defer/combine exclusions not needed.',
                'action'  => 'None required.',
            );
        }

        if ($hooked) {
            return array(
                'id'      => 'litespeed_js_protection',
                'label'   => 'LiteSpeed JS protection',
                'status'  => 'ok',
                'summary' => 'LiteSpeed active with JS exclude/defer filters registered.',
                'action'  => 'None required.',
            );
        }

        return array(
            'id'      => 'litespeed_js_protection',
            'label'   => 'LiteSpeed JS protection',
            'status'  => 'warn',
            'summary' => 'LiteSpeed active but JS exclude/defer filters not detected.',
            'action'  => 'Ensure DFSB runtime scripts are excluded from JS combine/defer.',
        );
    }
}
