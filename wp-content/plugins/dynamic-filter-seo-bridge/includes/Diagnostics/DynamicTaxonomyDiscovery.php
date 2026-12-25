<?php
namespace DynamicFilterSEOBridge\Diagnostics;

use DynamicFilterSEOBridge\Config\Configuration;

use DynamicFilterSEOBridge\Config\ProfileRegistry;

defined('ABSPATH') || exit;

/**
 * Dynamic, WPML-aware self-discovery of public taxonomies carrying SEO or
 * descriptive metadata. Automatically feeds AJAX/presentation parser
 * discovery while leaving SEO indexing/sitemap/canonical authority fail-closed.
 */
final class DynamicTaxonomyDiscovery {
    const CACHE_KEY = 'dfsb_discovered_seo_taxonomies_v1';
    const CACHE_TTL = 300;
    const EXCLUDED_TAXONOMIES = array(
        'post_format',
        'nav_menu',
        'link_category',
        'wp_theme',
        'wp_template_part_area',
        'wp_pattern_category',
        'elementor_library_type',
        'elementor_library_category',
        'translation_priority',
    );
    const KNOWN_META_KEYS = array(
        'rank_math_title',
        'rank_math_description',
        'program_description',
        'seo_title',
        'seo_description',
        'meta_description',
        'short_description',
        'archive_description',
        'intro',
        'hero_title',
        'hero_subtitle',
    );

    public function registerHooks(ProfileRegistry $profiles): void {
        if (!function_exists('add_action') || !function_exists('add_filter')) {
            return;
        }
        add_filter('dfsb_filter_seo_allowed_taxonomies', function ($allowed) use ($profiles) {
            $base = is_array($allowed) ? $allowed : array();
            $discovered = self::cachedTaxonomies($profiles->all());
            if (!$discovered) {
                return $base;
            }
            return array_values(array_unique(array_merge($base, $discovered)));
        }, 20);

        add_action('init', static function () use ($profiles): void {
            if (!function_exists('get_transient')) {
                return;
            }
            $cached = get_transient(self::CACHE_KEY);
            if (!is_array($cached)) {
                self::refreshCache($profiles->all());
            }
        }, 99);

        foreach (array('created_term', 'edited_term_taxonomy', 'delete_term', 'updated_option', 'added_option') as $hook) {
            add_action($hook, static function ($first = '') use ($hook): void {
                if (in_array($hook, array('updated_option', 'added_option'), true)) {
                    $option = is_string($first) ? $first : '';
                    if (!in_array($option, array(Configuration::NEUTRAL_OPTION_NAME, Configuration::OPTION_NAME), true)) {
                        return;
                    }
                }
                self::flushCache();
            }, 30);
        }
    }

    public static function flushCache(): void {
        if (function_exists('delete_transient')) {
            delete_transient(self::CACHE_KEY);
        }
    }

    public static function cachedTaxonomies(array $profiles): array {
        if (function_exists('get_transient')) {
            $cached = get_transient(self::CACHE_KEY);
            if (is_array($cached)) {
                return $cached;
            }
        }
        if (function_exists('did_action') && did_action('init')) {
            return self::refreshCache($profiles);
        }
        return array();
    }

    public static function refreshCache(array $profiles): array {
        $found = array();
        foreach ($profiles as $profile) {
            if (!is_array($profile)) {
                continue;
            }
            $inventory = self::discoverForProfile($profile, 30);
            foreach ((array)($inventory['rows'] ?? array()) as $row) {
                if (!empty($row['has_seo_meta']) && !empty($row['taxonomy'])) {
                    $found[] = sanitize_key((string)$row['taxonomy']);
                }
            }
        }
        $found = array_values(array_unique(array_filter($found, 'strlen')));
        sort($found, SORT_STRING);
        if (function_exists('set_transient')) {
            set_transient(self::CACHE_KEY, $found, self::CACHE_TTL);
        }
        return $found;
    }

    public static function activeLanguages(): array {
        if (function_exists('apply_filters')) {
            $langs = apply_filters('wpml_active_languages', null, array('skip_missing' => 0));
            if (is_array($langs) && $langs) {
                $codes = array();
                foreach ($langs as $code => $meta) {
                    $c = sanitize_key((string)$code);
                    if ($c !== '') {
                        $codes[] = $c;
                    }
                }
                if ($codes) {
                    return array_values(array_unique($codes));
                }
            }
        }
        $locale = function_exists('determine_locale') ? (string)determine_locale() : (function_exists('get_locale') ? (string)get_locale() : 'en');
        $short = sanitize_key(substr($locale, 0, 2));
        return array($short !== '' ? $short : 'en');
    }

    public static function currentLanguage(): string {
        if (function_exists('apply_filters')) {
            $lang = apply_filters('wpml_current_language', null);
            if (is_string($lang) && $lang !== '' && $lang !== 'all') {
                return sanitize_key($lang);
            }
        }
        $langs = self::activeLanguages();
        return (string)($langs[0] ?? 'en');
    }

    public static function discoverForProfile(array $profile, int $metaSampleLimit = 100): array {
        $profileId = sanitize_key((string)($profile['id'] ?? 'default'));
        $postTypes = array_values(array_unique(array_filter(array_map('sanitize_key', (array)($profile['post_types'] ?? array())), 'strlen')));
        $rules = is_array($profile['taxonomy_rules'] ?? null) ? $profile['taxonomy_rules'] : array();
        $allowedSets = array_values(array_filter(array_map('strval', (array)($profile['allowed_taxonomy_sets'] ?? array())), 'strlen'));
        $explicitCombos = is_array($profile['indexable_combinations'] ?? null) ? count($profile['indexable_combinations']) : 0;
        $languages = self::activeLanguages();
        $langCount = max(1, count($languages));
        $currentLang = self::currentLanguage();

        $taxObjects = array();
        if ($postTypes && function_exists('get_object_taxonomies')) {
            $rawTax = get_object_taxonomies($postTypes, 'objects');
            if (is_array($rawTax)) {
                $taxObjects = $rawTax;
            }
        }

        $rows = array();
        $totals = array(
            'taxonomies_public' => 0,
            'taxonomies_with_meta' => 0,
            'taxonomies_configured' => 0,
            'taxonomies_discovered_unconfigured' => 0,
            'terms_total' => 0,
            'terms_with_posts' => 0,
            'seo_ready_terms' => 0,
            'index_single_ready' => 0,
            'explicit_indexable_combos' => $explicitCombos,
            'est_multilingual_single_pages' => 0,
        );

        foreach ($taxObjects as $taxSlug => $taxObj) {
            if (!is_object($taxObj) || empty($taxObj->public)) {
                continue;
            }
            $tax = sanitize_key((string)$taxSlug);
            if ($tax === '' || in_array($tax, self::EXCLUDED_TAXONOMIES, true)) {
                continue;
            }

            $totals['taxonomies_public']++;
            $configured = isset($rules[$tax]) && is_array($rules[$tax]);
            $rule = $configured ? (array)$rules[$tax] : array();
            $role = sanitize_key((string)($rule['role'] ?? $tax));
            $indexSingle = $configured && !empty($rule['index_single']);
            $minResults = $configured ? max(1, (int)($rule['min_results'] ?? 3)) : 3;
            $inAllowedSets = in_array($tax, $allowedSets, true);

            $terms = array();
            if (function_exists('get_terms')) {
                $res = get_terms(array(
                    'taxonomy' => $tax,
                    'hide_empty' => false,
                ));
                if (is_array($res)) {
                    $terms = $res;
                }
            }

            $termsTotal = count($terms);
            $termsWithPosts = 0;
            $seoReadyTerms = 0;
            $indexSingleReady = 0;
            $detectedMetaKeys = array();
            $hasSeoMeta = false;
            $sampled = 0;

            foreach ($terms as $term) {
                if (!is_object($term)) {
                    continue;
                }
                $count = isset($term->count) ? (int)$term->count : 0;
                $hasPosts = $count > 0;
                if ($hasPosts) {
                    $termsWithPosts++;
                }

                $termHasMeta = trim((string)($term->description ?? '')) !== '';
                if ($termHasMeta) {
                    $detectedMetaKeys['description'] = true;
                }

                if ($sampled < $metaSampleLimit && function_exists('get_term_meta') && isset($term->term_id)) {
                    $sampled++;
                    $meta = get_term_meta((int)$term->term_id);
                    if (is_array($meta)) {
                        foreach ($meta as $mKey => $mVals) {
                            $k = sanitize_key((string)$mKey);
                            if ($k === '' || $k[0] === '_') {
                                continue;
                            }
                            $firstVal = is_array($mVals) ? reset($mVals) : $mVals;
                            if (!is_scalar($firstVal) || trim((string)$firstVal) === '') {
                                continue;
                            }
                            if (in_array($k, self::KNOWN_META_KEYS, true) || preg_match('/(seo|desc|title|intro|summary|content|heading|faq|editorial)/i', $k)) {
                                $detectedMetaKeys[$k] = true;
                                $termHasMeta = true;
                            }
                        }
                    }
                }

                if ($termHasMeta) {
                    $hasSeoMeta = true;
                }
                if ($hasPosts && $termHasMeta) {
                    $seoReadyTerms++;
                    if ($indexSingle && $count >= $minResults) {
                        $indexSingleReady++;
                    }
                }
            }

            $metaKeys = array_slice(array_keys($detectedMetaKeys), 0, 10);
            sort($metaKeys, SORT_STRING);

            if ($hasSeoMeta) {
                $totals['taxonomies_with_meta']++;
            }
            if ($configured) {
                $totals['taxonomies_configured']++;
            } elseif ($hasSeoMeta) {
                $totals['taxonomies_discovered_unconfigured']++;
            }

            $estMultilingual = $termsWithPosts * $langCount;
            $totals['terms_total'] += $termsTotal;
            $totals['terms_with_posts'] += $termsWithPosts;
            $totals['seo_ready_terms'] += $seoReadyTerms;
            $totals['index_single_ready'] += $indexSingleReady;
            $totals['est_multilingual_single_pages'] += $estMultilingual;

            if ($configured && $indexSingle) {
                $mode = 'indexable';
            } elseif ($configured) {
                $mode = 'ajax_only';
            } elseif ($hasSeoMeta) {
                $mode = 'discovered_ready';
            } else {
                $mode = 'no_meta';
            }

            $rows[] = array(
                'taxonomy' => $tax,
                'label' => isset($taxObj->labels->name) ? (string)$taxObj->labels->name : $tax,
                'role' => $role !== '' ? $role : $tax,
                'configured' => $configured,
                'in_allowed_sets' => $inAllowedSets,
                'index_single' => $indexSingle,
                'min_results' => $minResults,
                'has_seo_meta' => $hasSeoMeta,
                'detected_meta_keys' => $metaKeys,
                'terms_total' => $termsTotal,
                'terms_with_posts' => $termsWithPosts,
                'seo_ready_terms' => $seoReadyTerms,
                'index_single_ready' => $indexSingleReady,
                'est_multilingual_pages' => $estMultilingual,
                'seo_readiness_mode' => $mode,
            );
        }

        usort($rows, static function (array $a, array $b): int {
            $rank = static function (array $r): int {
                if ($r['seo_readiness_mode'] === 'indexable') return 0;
                if ($r['seo_readiness_mode'] === 'ajax_only') return 1;
                if ($r['seo_readiness_mode'] === 'discovered_ready') return 2;
                return 3;
            };
            $cmp = $rank($a) <=> $rank($b);
            if ($cmp !== 0) return $cmp;
            $cmp = $b['terms_with_posts'] <=> $a['terms_with_posts'];
            if ($cmp !== 0) return $cmp;
            return strcmp($a['taxonomy'], $b['taxonomy']);
        });

        return array(
            'profile_id' => $profileId,
            'post_types' => $postTypes,
            'language' => $currentLang,
            'languages' => $languages,
            'languages_count' => $langCount,
            'totals' => $totals,
            'rows' => $rows,
        );
    }

    /**
     * SQL-grounded co-occurrence analyzer for same-taxonomy and cross-taxonomy
     * AND combinations (Depth 2 pairs and Depth 3 triples) scoped to the active
     * WPML language. Strictly read-only.
     */
    public static function discoverCombinationsForProfile(array $profile, array $taxonomies = array(), int $minResults = 3, int $topShapesLimit = 20): array {
        global $wpdb;
        $languages = self::activeLanguages();
        $langCount = max(1, count($languages));
        $currentLang = self::currentLanguage();
        $postTypes = array_values(array_unique(array_filter(array_map('sanitize_key', (array)($profile['post_types'] ?? array())), 'strlen')));
        if (!$taxonomies) {
            $taxonomies = array_values(array_unique(array_filter(array_map('sanitize_key', array_keys((array)($profile['taxonomy_rules'] ?? array()))), 'strlen')));
        }
        $empty = array(
            'language' => $currentLang,
            'languages_count' => $langCount,
            'min_results' => $minResults,
            'posts_count' => 0,
            'same_pairs_populated' => 0,
            'same_pairs_qualifying' => 0,
            'cross_pairs_populated' => 0,
            'cross_pairs_qualifying' => 0,
            'depth3_populated' => 0,
            'depth3_qualifying' => 0,
            'total_d2_d3_populated' => 0,
            'total_d2_d3_qualifying' => 0,
            'est_all_langs_d2' => 0,
            'est_all_langs_d2_qualifying' => 0,
            'shapes' => array(),
        );
        if (!$wpdb || !$postTypes || !$taxonomies) {
            return $empty;
        }

        $ptIn = "'" . implode("','", array_map('esc_sql', $postTypes)) . "'";
        $txIn = "'" . implode("','", array_map('esc_sql', $taxonomies)) . "'";
        $iclTable = $wpdb->prefix . 'icl_translations';
        $hasWpml = ($wpdb->get_var("SHOW TABLES LIKE '{$iclTable}'") === $iclTable) && function_exists('apply_filters') && apply_filters('wpml_current_language', null);
        $wpmlJoin = '';
        if ($hasWpml) {
            $elTypes = array();
            foreach ($postTypes as $pt) {
                $elTypes[] = "'post_" . esc_sql($pt) . "'";
            }
            $wpmlJoin = "INNER JOIN {$iclTable} icl ON icl.element_id = p.ID AND icl.element_type IN (" . implode(',', $elTypes) . ") AND icl.language_code = '" . esc_sql($currentLang) . "'";
        }

        $sql = "
            SELECT p.ID AS post_id, tt.taxonomy, t.slug
            FROM {$wpdb->posts} p
            INNER JOIN {$wpdb->term_relationships} tr ON tr.object_id = p.ID
            INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
            INNER JOIN {$wpdb->terms} t ON t.term_id = tt.term_id
            {$wpmlJoin}
            WHERE p.post_status = 'publish'
              AND p.post_type IN ({$ptIn})
              AND tt.taxonomy IN ({$txIn})
        ";
        $rows = $wpdb->get_results($sql);
        if (!is_array($rows) || !$rows) {
            return $empty;
        }

        $postMap = array();
        foreach ($rows as $r) {
            $pid = (int)($r->post_id ?? 0);
            $tax = (string)($r->taxonomy ?? '');
            $slug = (string)($r->slug ?? '');
            if ($pid <= 0 || $tax === '' || $slug === '') {
                continue;
            }
            $postMap[$pid][$tax . ':' . $slug] = $tax;
        }

        $samePairs = array();
        $crossPairs = array();
        $shapeCounts = array();
        $depth3 = array();
        foreach ($postMap as $tokensMap) {
            $tokens = array_keys($tokensMap);
            sort($tokens, SORT_STRING);
            $n = count($tokens);
            for ($i = 0; $i < $n; $i++) {
                $a = $tokens[$i];
                $ta = $tokensMap[$a];
                for ($j = $i + 1; $j < $n; $j++) {
                    $b = $tokens[$j];
                    $tb = $tokensMap[$b];
                    $pairKey = $a . '+' . $b;
                    if ($ta === $tb) {
                        $samePairs[$pairKey] = ($samePairs[$pairKey] ?? 0) + 1;
                        $shape = $ta . ' + ' . $tb . ' (same)';
                    } else {
                        $crossPairs[$pairKey] = ($crossPairs[$pairKey] ?? 0) + 1;
                        $pairTax = array($ta, $tb);
                        sort($pairTax, SORT_STRING);
                        $shape = $pairTax[0] . ' + ' . $pairTax[1];
                    }
                    $shapeCounts[$shape][$pairKey] = ($shapeCounts[$shape][$pairKey] ?? 0) + 1;
                }
            }
            $lim = min($n, 18);
            for ($i = 0; $i < $lim; $i++) {
                for ($j = $i + 1; $j < $lim; $j++) {
                    for ($k = $j + 1; $k < $lim; $k++) {
                        $tripleKey = $tokens[$i] . '+' . $tokens[$j] . '+' . $tokens[$k];
                        $depth3[$tripleKey] = ($depth3[$tripleKey] ?? 0) + 1;
                    }
                }
            }
        }

        $sameQual = 0;
        foreach ($samePairs as $c) { if ($c >= $minResults) $sameQual++; }
        $crossQual = 0;
        foreach ($crossPairs as $c) { if ($c >= $minResults) $crossQual++; }
        $d3Qual = 0;
        foreach ($depth3 as $c) { if ($c >= $minResults) $d3Qual++; }

        $shapes = array();
        foreach ($shapeCounts as $shape => $pmap) {
            arsort($pmap);
            $topKey = (string)key($pmap);
            $topVal = (int)current($pmap);
            $pop = count($pmap);
            $qual = 0;
            foreach ($pmap as $c) { if ($c >= $minResults) $qual++; }
            $shapes[] = array(
                'shape' => $shape,
                'is_same_taxonomy' => (strpos($shape, '(same)') !== false),
                'populated' => $pop,
                'qualifying' => $qual,
                'est_all_langs' => $pop * $langCount,
                'top_example' => $topKey . ' (' . $topVal . ')',
            );
        }
        usort($shapes, static function (array $a, array $b): int {
            $cmp = $b['populated'] <=> $a['populated'];
            return $cmp !== 0 ? $cmp : strcmp($a['shape'], $b['shape']);
        });

        $samePop = count($samePairs);
        $crossPop = count($crossPairs);
        $d3Pop = count($depth3);

        return array(
            'language' => $currentLang,
            'languages_count' => $langCount,
            'min_results' => $minResults,
            'posts_count' => count($postMap),
            'same_pairs_populated' => $samePop,
            'same_pairs_qualifying' => $sameQual,
            'cross_pairs_populated' => $crossPop,
            'cross_pairs_qualifying' => $crossQual,
            'depth3_populated' => $d3Pop,
            'depth3_qualifying' => $d3Qual,
            'total_d2_d3_populated' => $samePop + $crossPop + $d3Pop,
            'total_d2_d3_qualifying' => $sameQual + $crossQual + $d3Qual,
            'est_all_langs_d2' => ($samePop + $crossPop) * $langCount,
            'est_all_langs_d2_qualifying' => ($sameQual + $crossQual) * $langCount,
            'shapes' => array_slice($shapes, 0, max(1, $topShapesLimit)),
        );
    }
}
