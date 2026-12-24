<?php
namespace DynamicFilterSEOBridge\Diagnostics;

/**
 * Site-neutral dynamic onboarding planner.
 * Discovers public archive CPTs, attached taxonomies, and active languages
 * to generate safe, idempotent DFSB profile proposals for any new site.
 * Never overwrites existing operator-configured profiles.
 */
final class DynamicOnboardingPlanner {
    /**
     * Collect live discovery context from WordPress (read-only).
     *
     * @return array{post_types:array<int,array<string,mixed>>,languages:array<int,string>}
     */
    public static function collectContext(): array {
        $postTypes = array();
        if (function_exists('get_post_types')) {
            $objects = get_post_types(array('public' => true, '_builtin' => false), 'objects');
            foreach ((array) $objects as $slug => $obj) {
                if (!is_object($obj) || empty($obj->has_archive)) {
                    continue;
                }
                $route = '';
                if (function_exists('get_post_type_archive_link')) {
                    $link = get_post_type_archive_link((string) $slug);
                    if (is_string($link) && $link !== '') {
                        $path = (string) wp_parse_url($link, PHP_URL_PATH);
                        $route = '/' . trim($path, '/') . '/';
                        if ($route === '//') {
                            $route = '/';
                        }
                    }
                }
                $taxonomies = array();
                if (function_exists('get_object_taxonomies')) {
                    $taxObjects = get_object_taxonomies((string) $slug, 'objects');
                    foreach ((array) $taxObjects as $taxSlug => $taxObj) {
                        if (!is_object($taxObj) || empty($taxObj->public)) {
                            continue;
                        }
                        $taxonomies[] = (string) $taxSlug;
                    }
                }
                $postTypes[] = array(
                    'slug'       => (string) $slug,
                    'route'      => $route,
                    'taxonomies' => array_values(array_unique($taxonomies)),
                );
            }
        }

        $languages = array();
        if (function_exists('apply_filters')) {
            $wpmlLangs = apply_filters('wpml_active_languages', null, array('skip_missing' => 0));
            if (is_array($wpmlLangs) && !empty($wpmlLangs)) {
                foreach ($wpmlLangs as $code => $meta) {
                    $langCode = is_string($code) && $code !== '' ? $code : (string) ($meta['code'] ?? '');
                    if ($langCode !== '') {
                        $languages[] = strtolower($langCode);
                    }
                }
            }
        }
        if (empty($languages) && function_exists('get_locale')) {
            $locale = (string) get_locale();
            $primary = strtolower((string) strtok($locale, '_-'));
            if ($primary !== '') {
                $languages[] = $primary;
            }
        }

        return array(
            'post_types' => $postTypes,
            'languages'  => array_values(array_unique($languages)),
        );
    }

    /**
     * Build neutral default profile proposals strictly from discovered CPTs
     * that expose both a normalized archive route and at least one public taxonomy.
     *
     * @param array<string,mixed> $context
     * @return array<string,array<string,mixed>>
     */
    public static function buildProposals(array $context): array {
        $postTypes = isset($context['post_types']) && is_array($context['post_types']) ? $context['post_types'] : array();
        $languages = isset($context['languages']) && is_array($context['languages']) ? array_values(array_unique($context['languages'])) : array();
        $proposals = array();

        foreach ($postTypes as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $slug = strtolower(trim((string) ($entry['slug'] ?? '')));
            $route = self::normalizeRoute((string) ($entry['route'] ?? ''));
            $taxonomies = array();
            foreach ((array) ($entry['taxonomies'] ?? array()) as $tax) {
                $tax = strtolower(trim((string) $tax));
                if ($tax !== '') {
                    $taxonomies[] = $tax;
                }
            }
            $taxonomies = array_values(array_unique($taxonomies));

            // Fail-closed: skip CPTs without an archive route or public taxonomies
            if ($slug === '' || $route === '' || empty($taxonomies)) {
                continue;
            }

            $taxonomyRules = array();
            foreach ($taxonomies as $tax) {
                $taxonomyRules[$tax] = array(
                    'enabled'  => true,
                    'indexable' => true,
                    'role'     => $tax,
                );
            }

            $profileId = 'auto_' . preg_replace('/[^a-z0-9_]+/', '_', $slug);
            $proposals[$profileId] = array(
                'enabled'        => true,
                'sitemap'        => true,
                'auto_publish'   => true,
                'origin'         => 'auto_onboarding',
                'post_types'     => array($slug),
                'routes'         => array($route),
                'languages'      => $languages,
                'taxonomy_rules' => $taxonomyRules,
            );
        }

        return $proposals;
    }

    /**
     * Idempotent merge: adds only missing profiles whose post_type is not already
     * covered by any existing profile. Never overwrites operator-authored profiles.
     *
     * @param array<string,array<string,mixed>> $existing
     * @param array<string,array<string,mixed>> $proposals
     * @return array{merged:array<string,array<string,mixed>>,added:array<int,string>,skipped:array<int,string>}
     */
    public static function mergeMissing(array $existing, array $proposals): array {
        $coveredPostTypes = array();
        foreach ($existing as $profile) {
            if (!is_array($profile)) {
                continue;
            }
            foreach ((array) ($profile['post_types'] ?? array()) as $pt) {
                $pt = strtolower(trim((string) $pt));
                if ($pt !== '') {
                    $coveredPostTypes[$pt] = true;
                }
            }
        }

        $merged = $existing;
        $added = array();
        $skipped = array();
        foreach ($proposals as $id => $proposal) {
            $proposalPostTypes = (array) ($proposal['post_types'] ?? array());
            $alreadyCovered = false;
            foreach ($proposalPostTypes as $pt) {
                if (isset($coveredPostTypes[strtolower(trim((string) $pt))])) {
                    $alreadyCovered = true;
                    break;
                }
            }
            if (isset($merged[$id]) || $alreadyCovered) {
                $skipped[] = (string) $id;
                continue;
            }
            $merged[$id] = $proposal;
            $added[] = (string) $id;
        }

        return array(
            'merged'  => $merged,
            'added'   => $added,
            'skipped' => $skipped,
        );
    }

    private static function normalizeRoute(string $route): string {
        $trimmed = trim($route);
        if ($trimmed === '') {
            return '';
        }
        $normalized = '/' . trim($trimmed, '/') . '/';
        return $normalized === '//' ? '/' : $normalized;
    }
}
