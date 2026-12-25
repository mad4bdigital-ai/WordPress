<?php
namespace DynamicFilterSEOBridge\REST;

use DynamicFilterSEOBridge\Config\Configuration;
use DynamicFilterSEOBridge\Config\ProfileRegistry;
use DynamicFilterSEOBridge\Diagnostics\DynamicTaxonomyDiscovery;

defined('ABSPATH') || exit;

/**
 * Governed, admin-only REST control plane for reading and safely updating
 * dynamic filter SEO settings and inspecting integration alignment without
 * code edits or direct database access.
 */
final class SettingsControlController {
    const NAMESPACE = 'dfsb-admin/v1';

    private $config;
    private $profiles;

    public function __construct(Configuration $config, ProfileRegistry $profiles) {
        $this->config = $config;
        $this->profiles = $profiles;
    }

    public function register(): void {
        if (!function_exists('add_action')) {
            return;
        }
        add_action('rest_api_init', array($this, 'routes'));
    }

    public static function permit(): bool {
        return function_exists('current_user_can') && current_user_can('manage_options');
    }

    public function routes(): void {
        if (!function_exists('register_rest_route')) {
            return;
        }

        register_rest_route(self::NAMESPACE, '/settings', array(
            'methods' => \WP_REST_Server::READABLE,
            'callback' => array($this, 'getSettings'),
            'permission_callback' => array(__CLASS__, 'permit'),
        ));

        register_rest_route(self::NAMESPACE, '/settings/taxonomy-rule', array(
            'methods' => \WP_REST_Server::CREATABLE,
            'callback' => array($this, 'updateTaxonomyRule'),
            'permission_callback' => array(__CLASS__, 'permit'),
            'args' => array(
                'taxonomy' => array('type' => 'string', 'required' => true, 'maxLength' => 64),
                'profile_id' => array('type' => 'string', 'required' => false, 'default' => 'tours', 'maxLength' => 64),
                'index_single' => array('type' => 'boolean', 'required' => false),
                'auto_qualified' => array('type' => 'boolean', 'required' => false),
            ),
        ));

        register_rest_route(self::NAMESPACE, '/integrations/audit', array(
            'methods' => \WP_REST_Server::READABLE,
            'callback' => array($this, 'integrationsAudit'),
            'permission_callback' => array(__CLASS__, 'permit'),
        ));

        register_rest_route(self::NAMESPACE, '/integrations/sync', array(
            'methods' => \WP_REST_Server::CREATABLE,
            'callback' => array($this, 'integrationsSync'),
            'permission_callback' => array(__CLASS__, 'permit'),
            'args' => array(
                'action' => array(
                    'type' => 'string',
                    'required' => true,
                    'enum' => array('flush_discovery_cache', 'flush_rewrites', 'sync_mirror'),
                ),
            ),
        ));
    }

    private function response(array $data, int $status = 200): \WP_REST_Response {
        $resp = new \WP_REST_Response($data, $status);
        $resp->header('Cache-Control', 'private, no-store, max-age=0');
        return $resp;
    }

    private function decodeProfiles(array $auth): array {
        if (!isset($auth['profiles_json']) || !is_string($auth['profiles_json'])) {
            return array();
        }
        $decoded = json_decode($auth['profiles_json'], true);
        return is_array($decoded) ? $decoded : array();
    }

    public function getSettings(\WP_REST_Request $request): \WP_REST_Response {
        $auth = get_option(Configuration::OPTION_NAME, array());
        $mirror = get_option(Configuration::NEUTRAL_OPTION_NAME, array());
        if (!is_array($auth)) {
            $auth = array();
        }
        if (!is_array($mirror)) {
            $mirror = array();
        }

        $parity = ($auth === $mirror);
        $profilesOut = array();
        foreach ($this->decodeProfiles($auth) as $prof) {
            if (!is_array($prof)) {
                continue;
            }
            $pid = (string) ($prof['id'] ?? ($prof['profile_id'] ?? ''));
            if ($pid === '') {
                continue;
            }
            $taxSummary = array();
            if (isset($prof['taxonomy_rules']) && is_array($prof['taxonomy_rules'])) {
                foreach ($prof['taxonomy_rules'] as $slug => $rules) {
                    if (!is_array($rules)) {
                        continue;
                    }
                    $taxSummary[(string) $slug] = array(
                        'index_single' => !empty($rules['index_single']),
                        'auto_qualified' => !empty($rules['auto_qualified']),
                    );
                }
            }
            $pub = isset($prof['publication']) && is_array($prof['publication']) ? $prof['publication'] : array();
            $allowedSets = isset($prof['allowed_taxonomy_sets']) && is_array($prof['allowed_taxonomy_sets'])
                ? count($prof['allowed_taxonomy_sets'])
                : 0;
            $profilesOut[$pid] = array(
                'enabled' => !empty($prof['enabled']),
                'auto_publish' => !empty($pub['auto_publish']),
                'require_exact_combination_approval' => !empty($prof['require_exact_combination_approval']),
                'max_filters' => isset($prof['max_filters']) ? (int) $prof['max_filters'] : 0,
                'allowed_taxonomy_sets_count' => $allowedSets,
                'taxonomy_rules' => $taxSummary,
            );
        }

        $cacheVal = function_exists('get_transient') ? get_transient(DynamicTaxonomyDiscovery::CACHE_KEY) : false;

        return $this->response(array(
            'contract' => 'dfsb.admin.settings.v1',
            'version' => defined('DFSB_VERSION') ? DFSB_VERSION : 'unknown',
            'mirror_parity' => $parity,
            'require_exact_combination_approval' => !empty($auth['require_exact_combination_approval']),
            'max_filters' => isset($auth['max_filters']) ? (int) $auth['max_filters'] : 0,
            'discovery_cache_present' => is_array($cacheVal),
            'profiles' => $profilesOut,
        ));
    }

    public function updateTaxonomyRule(\WP_REST_Request $request) {
        $taxonomy = sanitize_key((string) $request->get_param('taxonomy'));
        $profileId = sanitize_key((string) ($request->get_param('profile_id') ?: 'tours'));
        if ($taxonomy === '' || !function_exists('taxonomy_exists') || !taxonomy_exists($taxonomy)) {
            return new \WP_Error('dfsb_unknown_taxonomy', 'Taxonomy is not registered on this site.', array('status' => 400));
        }

        $hasIndex = $request->has_param('index_single');
        $hasAuto = $request->has_param('auto_qualified');
        if (!$hasIndex && !$hasAuto) {
            return new \WP_Error('dfsb_no_changes', 'Provide index_single and/or auto_qualified.', array('status' => 400));
        }

        $auth = get_option(Configuration::OPTION_NAME, array());
        if (!is_array($auth)) {
            return new \WP_Error('dfsb_unknown_profile', 'Configured profile not found.', array('status' => 404));
        }

        $profiles = $this->decodeProfiles($auth);
        $targetIndex = null;
        foreach ($profiles as $idx => $prof) {
            if (is_array($prof) && (string) ($prof['id'] ?? ($prof['profile_id'] ?? '')) === $profileId) {
                $targetIndex = $idx;
                break;
            }
        }
        if ($targetIndex === null) {
            return new \WP_Error('dfsb_unknown_profile', 'Configured profile not found.', array('status' => 404));
        }

        if (!isset($profiles[$targetIndex]['taxonomy_rules']) || !is_array($profiles[$targetIndex]['taxonomy_rules'])) {
            $profiles[$targetIndex]['taxonomy_rules'] = array();
        }
        if (!isset($profiles[$targetIndex]['taxonomy_rules'][$taxonomy]) || !is_array($profiles[$targetIndex]['taxonomy_rules'][$taxonomy])) {
            $profiles[$targetIndex]['taxonomy_rules'][$taxonomy] = array();
        }

        $before = $profiles[$targetIndex]['taxonomy_rules'][$taxonomy];
        if ($hasIndex) {
            $profiles[$targetIndex]['taxonomy_rules'][$taxonomy]['index_single'] = (bool) $request->get_param('index_single');
        }
        if ($hasAuto) {
            $profiles[$targetIndex]['taxonomy_rules'][$taxonomy]['auto_qualified'] = (bool) $request->get_param('auto_qualified');
        }

        $encoded = function_exists('wp_json_encode') ? wp_json_encode($profiles) : json_encode($profiles);
        if (!is_string($encoded)) {
            return new \WP_Error('dfsb_encode_error', 'Failed to serialize profiles configuration.', array('status' => 500));
        }

        $auth['profiles_json'] = $encoded;
        update_option(Configuration::OPTION_NAME, $auth);
        update_option(Configuration::NEUTRAL_OPTION_NAME, $auth);
        DynamicTaxonomyDiscovery::flushCache();

        $afterAuth = get_option(Configuration::OPTION_NAME, array());
        $afterMirror = get_option(Configuration::NEUTRAL_OPTION_NAME, array());
        $afterProfiles = is_array($afterAuth) ? $this->decodeProfiles($afterAuth) : array();
        $afterRule = $afterProfiles[$targetIndex]['taxonomy_rules'][$taxonomy] ?? array();

        return $this->response(array(
            'contract' => 'dfsb.admin.taxonomy_rule_update.v1',
            'profile_id' => $profileId,
            'taxonomy' => $taxonomy,
            'before' => array(
                'index_single' => !empty($before['index_single']),
                'auto_qualified' => !empty($before['auto_qualified']),
            ),
            'after' => array(
                'index_single' => !empty($afterRule['index_single']),
                'auto_qualified' => !empty($afterRule['auto_qualified']),
            ),
            'mirror_parity' => ($afterAuth === $afterMirror),
            'discovery_cache_flushed' => true,
        ));
    }

    public function integrationsAudit(\WP_REST_Request $request): \WP_REST_Response {
        $jsf = get_option('jet-smart-filters-settings', array());
        if (!is_array($jsf)) {
            $jsf = array();
        }
        $rmTitles = get_option('rank-math-options-titles', array());
        $rmSitemap = get_option('rank-math-options-sitemap', array());
        if (!is_array($rmTitles)) {
            $rmTitles = array();
        }
        if (!is_array($rmSitemap)) {
            $rmSitemap = array();
        }

        $discovered = DynamicTaxonomyDiscovery::cachedTaxonomies($this->profiles->all());
        $sitemapFlags = array();
        foreach ($discovered as $slug) {
            $key = 'tax_' . $slug . '_sitemap';
            $sitemapFlags[$slug] = (string) ($rmSitemap[$key] ?? 'unset');
        }

        $archiveDesc = (string) ($rmTitles['pt_tours-and-activities_archive_description'] ?? '');
        $brokenToken = strpos($archiveDesc, '%customterm_desc(taxonomy-name)%') !== false;

        $rewriteRules = get_option('rewrite_rules', array());
        $hasSitemapRule = false;
        if (is_array($rewriteRules)) {
            foreach ($rewriteRules as $pattern => $target) {
                if (is_string($pattern) && (strpos($pattern, 'filter-seo-sitemap') !== false || strpos($pattern, '-sitemap([0-9]+)?') !== false)) {
                    $hasSitemapRule = true;
                    break;
                }
            }
        }

        $useSeoSitemap = (string) ($jsf['use_seo_sitemap'] ?? 'false');
        $checks = array(
            'jsf_use_seo_sitemap_disabled' => ($useSeoSitemap !== 'true' && $useSeoSitemap !== '1'),
            'jsf_use_indexed_filters' => (string) ($jsf['use_indexed_filters'] ?? '') === 'true',
            'jsf_url_structure_permalink' => (string) ($jsf['url_structure_type'] ?? '') === 'permalink',
            'jsf_url_term_name_slug' => (string) ($jsf['url_taxonomy_term_name'] ?? '') === 'slug',
            'rankmath_archive_desc_clean' => !$brokenToken,
            'sitemap_rewrite_rule_present' => $hasSitemapRule,
            'blog_public' => (int) get_option('blog_public', 0) === 1,
        );

        return $this->response(array(
            'contract' => 'dfsb.admin.integrations_audit.v1',
            'checks' => $checks,
            'rankmath_tax_sitemaps' => $sitemapFlags,
            'discovered_taxonomies_count' => count($discovered),
            'discovered_taxonomies' => $discovered,
        ));
    }

    public function integrationsSync(\WP_REST_Request $request): \WP_REST_Response {
        $action = (string) $request->get_param('action');
        $result = array(
            'contract' => 'dfsb.admin.integrations_sync.v1',
            'action' => $action,
            'executed' => false,
        );

        if ($action === 'flush_discovery_cache') {
            DynamicTaxonomyDiscovery::flushCache();
            $refreshed = DynamicTaxonomyDiscovery::refreshCache($this->profiles->all());
            $result['executed'] = true;
            $result['discovered_count'] = count($refreshed);
        } elseif ($action === 'flush_rewrites') {
            if (function_exists('flush_rewrite_rules')) {
                flush_rewrite_rules(false);
                $result['executed'] = true;
            }
        } elseif ($action === 'sync_mirror') {
            $auth = get_option(Configuration::OPTION_NAME, array());
            if (is_array($auth)) {
                update_option(Configuration::NEUTRAL_OPTION_NAME, $auth);
                $afterMirror = get_option(Configuration::NEUTRAL_OPTION_NAME, array());
                $result['executed'] = true;
                $result['mirror_parity'] = ($auth === $afterMirror);
            }
        }

        return $this->response($result);
    }
}
