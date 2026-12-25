<?php
/**
 * First-party, read-only DFSB Publication & Opportunity Alerts collector for MAD4B Content Readiness Alerts.
 * Covers 6 verified awareness gaps linking data completeness to DFSB publication & sitemap coverage:
 * 1. Cap pressure (publication_max_urls / max_publication_urls ceiling blocking eligible combinations).
 * 2. Discovery vs. live publication gap (wp_dfsb_discovery vs. active wp_dfsb_discovery_pub).
 * 3. Field-completion opportunity alerts (active terms missing description or rank_math_description).
 * 4. allowed_taxonomy_sets depth gaps (missing depth-3 combo when max_filters >= 3).
 * 5. Cold/stale publication cache after etg_dfsb_publication_cache_epoch bump.
 * 6. Settings mirror drift (etg_dfsb_settings !== dfsb_settings).
 * Zero writes on GET or bootstrap; PHP 7.4+ compatible.
 */
defined('ABSPATH') || exit;

final class MAD4B_SCP_DFSB_Publication_Alerts {
    const CONTRACT = 'mad4b.dfsb-publication-alerts-discovery.v1';
    const PRIMARY_SETTINGS_OPTION = 'etg_dfsb_settings';
    const MIRROR_SETTINGS_OPTION = 'dfsb_settings';
    const CACHE_EPOCH_OPTION = 'etg_dfsb_publication_cache_epoch';
    const MIN_CAP_THRESHOLD = 500;
    const CAP_PRESSURE_RATIO = 0.80;
    const MIN_COVERAGE_RATIO = 0.10;
    const MIN_TERM_DESC_CHARS = 250;
    const MAX_TERMS_PER_TAXONOMY = 1000;
    const CODES = array(
        'dfsb_publication_cap_pressure',
        'dfsb_discovery_pub_gap',
        'dfsb_term_content_gap',
        'dfsb_taxonomy_set_depth_gap',
        'dfsb_publication_epoch_cold',
        'dfsb_settings_mirror_drift',
    );

    private static function issue($object_id, $code, $severity, $label, array $evidence = array()) {
        $blog_id = function_exists('get_current_blog_id') ? (int) get_current_blog_id() : 1;
        return array(
            'id'              => hash('sha256', $blog_id . '|dfsb_publication|' . (int) $object_id . '|' . $code),
            'post_type'       => 'dfsb_publication',
            'object_id'       => (int) $object_id,
            'code'            => (string) $code,
            'severity'        => (string) $severity,
            'label'           => (string) $label,
            'source'          => 'dfsb_publication',
            'source_evidence' => array_slice($evidence, 0, 8, true),
        );
    }

    private static function decode_settings($raw) {
        if (is_array($raw)) {
            return $raw;
        }
        if (is_string($raw) && trim($raw) !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }
        return array();
    }

    private static function canonical_json($value) {
        if (is_array($value)) {
            $is_assoc = array_keys($value) !== range(0, count($value) - 1);
            if ($is_assoc) {
                ksort($value);
            }
            $out = array();
            foreach ($value as $k => $v) {
                $out[$k] = self::canonical_value($v);
            }
            return wp_json_encode($out);
        }
        return wp_json_encode($value);
    }

    private static function canonical_value($value) {
        if (is_array($value)) {
            $is_assoc = array_keys($value) !== range(0, count($value) - 1);
            if ($is_assoc) {
                ksort($value);
            }
            $out = array();
            foreach ($value as $k => $v) {
                $out[$k] = self::canonical_value($v);
            }
            return $out;
        }
        return $value;
    }

    private static function normalize_taxonomy_set_key($raw) {
        $parts = array_filter(array_map('trim', explode('+', (string) $raw)), 'strlen');
        sort($parts, SORT_STRING);
        return implode('+', $parts);
    }

    private static function table_exists($wpdb, $table_name) {
        if (!is_object($wpdb) || !method_exists($wpdb, 'get_var') || !method_exists($wpdb, 'prepare')) {
            return false;
        }
        $found = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table_name));
        return is_string($found) && $found === $table_name;
    }

    private static function text_length($text) {
        $clean = function_exists('wp_strip_all_tags') ? wp_strip_all_tags((string) $text) : strip_tags((string) $text);
        $trimmed = trim($clean);
        return function_exists('mb_strlen') ? (int) mb_strlen($trimmed, 'UTF-8') : strlen($trimmed);
    }

    private static function extract_profiles(array $settings) {
        if (isset($settings['profiles_json'])) {
            $profiles = self::decode_settings($settings['profiles_json']);
            if (!empty($profiles)) {
                return array_values(array_filter($profiles, 'is_array'));
            }
        }
        return array();
    }

    public static function discover($config = null) {
        global $wpdb;

        if (!function_exists('get_option')) {
            return array(
                'contract' => self::CONTRACT,
                'complete' => false,
                'issues'   => null,
                'reason'   => 'wp_options_unavailable',
            );
        }

        $sentinel = '__mad4b_missing__';
        $primary_raw = get_option(self::PRIMARY_SETTINGS_OPTION, $sentinel);
        $mirror_raw  = get_option(self::MIRROR_SETTINGS_OPTION, $sentinel);
        $has_primary = $primary_raw !== $sentinel;
        $has_mirror  = $mirror_raw !== $sentinel;

        $prefix = (is_object($wpdb) && isset($wpdb->prefix)) ? (string) $wpdb->prefix : 'wp_';
        $disc_table = $prefix . 'dfsb_discovery';
        $pub_table  = $prefix . 'dfsb_discovery_pub';
        $has_disc_table = self::table_exists($wpdb, $disc_table);
        $has_pub_table  = self::table_exists($wpdb, $pub_table);

        if (!$has_primary && !$has_mirror && !$has_disc_table && !$has_pub_table) {
            return array(
                'contract' => self::CONTRACT,
                'complete' => true,
                'issues'   => array(),
                'reason'   => 'dfsb_not_configured',
            );
        }

        $issues = array();
        $primary = $has_primary ? self::decode_settings($primary_raw) : array();
        $mirror  = $has_mirror ? self::decode_settings($mirror_raw) : array();
        $settings = !empty($primary) ? $primary : $mirror;
        $profiles = self::extract_profiles($settings);

        // 6. Settings mirror drift (etg_dfsb_settings !== dfsb_settings).
        $drift = false;
        if ($has_primary !== $has_mirror) {
            $drift = true;
            $drift_reason = $has_primary ? 'mirror_option_missing' : 'primary_option_missing';
        } else {
            $p_hash = hash('sha256', (string) self::canonical_json($primary));
            $m_hash = hash('sha256', (string) self::canonical_json($mirror));
            if ($p_hash !== $m_hash) {
                $drift = true;
                $drift_reason = 'settings_hash_mismatch';
            } else {
                $drift_reason = '';
            }
        }
        if ($drift) {
            $issues[] = self::issue(
                1,
                'dfsb_settings_mirror_drift',
                'high',
                sprintf('DFSB settings mirror drift detected (%s)', $drift_reason),
                array(
                    'primary_present' => $has_primary,
                    'mirror_present'  => $has_mirror,
                    'reason'          => $drift_reason,
                )
            );
        }

        // Gather discovery & publication counts safely.
        $disc_total = 0;
        $disc_nonzero = 0;
        $pub_active = 0;
        $zero_sig = str_repeat('0', 64);
        if ($has_disc_table && is_object($wpdb) && method_exists($wpdb, 'get_var') && method_exists($wpdb, 'prepare')) {
            $disc_total = (int) $wpdb->get_var("SELECT COUNT(*) FROM `{$disc_table}`");
            $disc_nonzero = (int) $wpdb->get_var(
                $wpdb->prepare("SELECT COUNT(*) FROM `{$disc_table}` WHERE signature_key <> %s", $zero_sig)
            );
        }
        if ($has_pub_table && is_object($wpdb) && method_exists($wpdb, 'get_var') && method_exists($wpdb, 'prepare')) {
            $now_ts = time();
            $pub_active = (int) $wpdb->get_var(
                $wpdb->prepare("SELECT COUNT(*) FROM `{$pub_table}` WHERE expires_at > %d", $now_ts)
            );
        }

        // 1. Cap pressure (publication_max_urls / profiles_json[*].publication.max_publication_urls).
        $top_cap = isset($settings['publication_max_urls']) ? (int) $settings['publication_max_urls'] : 0;
        $effective_caps = array();
        if ($top_cap > 0) {
            $effective_caps[] = $top_cap;
        }
        foreach ($profiles as $idx => $profile) {
            $p_cap = 0;
            if (isset($profile['publication']['max_publication_urls'])) {
                $p_cap = (int) $profile['publication']['max_publication_urls'];
            } elseif (isset($profile['max_publication_urls'])) {
                $p_cap = (int) $profile['max_publication_urls'];
            }
            if ($p_cap > 0) {
                $effective_caps[] = $p_cap;
            }
        }
        $min_cap = !empty($effective_caps) ? min($effective_caps) : 0;
        if ($min_cap > 0 && ($min_cap < self::MIN_CAP_THRESHOLD || ($pub_active > 0 && $pub_active >= (int) floor($min_cap * self::CAP_PRESSURE_RATIO)))) {
            $ratio = $min_cap > 0 ? round($pub_active / $min_cap, 3) : 0.0;
            $severity = $min_cap < self::MIN_CAP_THRESHOLD ? 'high' : 'medium';
            $issues[] = self::issue(
                2,
                'dfsb_publication_cap_pressure',
                $severity,
                sprintf('DFSB publication URL cap pressure (cap=%d, active_pub=%d, threshold=%d)', $min_cap, $pub_active, self::MIN_CAP_THRESHOLD),
                array(
                    'effective_min_cap' => $min_cap,
                    'top_level_cap'     => $top_cap,
                    'active_pub_rows'   => $pub_active,
                    'utilization_ratio' => $ratio,
                    'min_threshold'     => self::MIN_CAP_THRESHOLD,
                )
            );
        }

        // 2. Discovery vs. live publication gap.
        if ($has_disc_table && $has_pub_table && $disc_nonzero > 0) {
            $coverage = $pub_active / $disc_nonzero;
            if ($pub_active === 0 || $coverage < self::MIN_COVERAGE_RATIO) {
                $severity = $pub_active === 0 ? 'high' : 'medium';
                $issues[] = self::issue(
                    3,
                    'dfsb_discovery_pub_gap',
                    $severity,
                    sprintf('DFSB discovery vs. publication gap (discovered=%d, active_pub=%d, coverage=%.1f%%)', $disc_nonzero, $pub_active, $coverage * 100),
                    array(
                        'discovery_total'   => $disc_total,
                        'discovery_nonzero' => $disc_nonzero,
                        'active_pub_rows'   => $pub_active,
                        'coverage_ratio'    => round($coverage, 4),
                    )
                );
            }
        }

        // 5. Cold/stale warming after etg_dfsb_publication_cache_epoch bump.
        $epoch_raw = get_option(self::CACHE_EPOCH_OPTION, 0);
        $epoch_val = is_numeric($epoch_raw) ? (int) $epoch_raw : 0;
        if ($epoch_val > 0 && $has_disc_table && $has_pub_table && $disc_nonzero > 0 && $pub_active === 0) {
            $issues[] = self::issue(
                4,
                'dfsb_publication_epoch_cold',
                'high',
                sprintf('DFSB publication cache cold after epoch=%d (discovered=%d, active_pub=0)', $epoch_val, $disc_nonzero),
                array(
                    'cache_epoch'       => $epoch_val,
                    'discovery_nonzero' => $disc_nonzero,
                    'active_pub_rows'   => $pub_active,
                )
            );
        }

        // 4. allowed_taxonomy_sets depth gap (missing destinations+tour-styles+tour-types when max_filters >= 3).
        $core_d3 = 'destinations+tour-styles+tour-types';
        $all_core_registered = function_exists('taxonomy_exists')
            && taxonomy_exists('destinations')
            && taxonomy_exists('tour-styles')
            && taxonomy_exists('tour-types');
        $configured_taxonomies = array();
        foreach ($profiles as $p_idx => $profile) {
            $max_filters = isset($profile['max_filters']) ? (int) $profile['max_filters'] : 3;
            $raw_sets = isset($profile['allowed_taxonomy_sets']) && is_array($profile['allowed_taxonomy_sets'])
                ? $profile['allowed_taxonomy_sets'] : array();
            $norm_sets = array();
            foreach ($raw_sets as $set_item) {
                if (!is_string($set_item) || trim($set_item) === '') {
                    continue;
                }
                $norm = self::normalize_taxonomy_set_key($set_item);
                $norm_sets[$norm] = true;
                foreach (explode('+', $norm) as $tax_slug) {
                    if ($tax_slug !== '') {
                        $configured_taxonomies[$tax_slug] = true;
                    }
                }
            }
            if ($all_core_registered && $max_filters >= 3 && !isset($norm_sets[$core_d3])) {
                $issues[] = self::issue(
                    100 + (int) $p_idx,
                    'dfsb_taxonomy_set_depth_gap',
                    'medium',
                    sprintf('DFSB profile #%d missing depth-3 taxonomy set (%s)', $p_idx, $core_d3),
                    array(
                        'profile_index'   => (int) $p_idx,
                        'profile_key'     => isset($profile['key']) ? (string) $profile['key'] : '',
                        'max_filters'     => $max_filters,
                        'missing_set'     => $core_d3,
                        'existing_sets'   => count($norm_sets),
                    )
                );
            }
        }

        // 3. Field-completion opportunity alerts (active terms missing description or rank_math_description).
        foreach (array('destinations', 'tour-types', 'tour-styles') as $default_tax) {
            $configured_taxonomies[$default_tax] = true;
        }
        $tax_list = array_keys($configured_taxonomies);
        sort($tax_list, SORT_STRING);
        if (function_exists('get_terms') && function_exists('taxonomy_exists')) {
            foreach ($tax_list as $t_idx => $tax_slug) {
                if (!taxonomy_exists($tax_slug)) {
                    continue;
                }
                $terms = get_terms(array(
                    'taxonomy'   => $tax_slug,
                    'hide_empty' => true,
                    'number'     => self::MAX_TERMS_PER_TAXONOMY,
                ));
                if (!is_array($terms) || empty($terms)) {
                    continue;
                }
                $active_count = 0;
                $missing_desc = 0;
                $missing_rm   = 0;
                $sample_ids   = array();
                foreach ($terms as $term) {
                    if (!is_object($term) || !isset($term->term_id)) {
                        continue;
                    }
                    $active_count++;
                    $desc_len = isset($term->description) ? self::text_length($term->description) : 0;
                    $rm_desc  = function_exists('get_term_meta')
                        ? trim((string) get_term_meta((int) $term->term_id, 'rank_math_description', true))
                        : '';
                    $gap = false;
                    if ($desc_len < self::MIN_TERM_DESC_CHARS) {
                        $missing_desc++;
                        $gap = true;
                    }
                    if ($rm_desc === '') {
                        $missing_rm++;
                        $gap = true;
                    }
                    if ($gap && count($sample_ids) < 5) {
                        $sample_ids[] = (int) $term->term_id;
                    }
                }
                if ($missing_desc > 0 || $missing_rm > 0) {
                    $severity = ($missing_desc > 0 && $missing_rm > 0) ? 'high' : 'medium';
                    $issues[] = self::issue(
                        200 + (int) $t_idx,
                        'dfsb_term_content_gap',
                        $severity,
                        sprintf(
                            'DFSB term content gap in %s (active=%d, short_desc=%d, missing_rm_desc=%d)',
                            $tax_slug,
                            $active_count,
                            $missing_desc,
                            $missing_rm
                        ),
                        array(
                            'taxonomy'             => $tax_slug,
                            'active_terms'         => $active_count,
                            'missing_description'  => $missing_desc,
                            'missing_rm_desc'      => $missing_rm,
                            'min_desc_chars'       => self::MIN_TERM_DESC_CHARS,
                            'sample_term_ids'      => $sample_ids,
                        )
                    );
                }
            }
        }

        return array(
            'contract' => self::CONTRACT,
            'complete' => true,
            'issues'   => $issues,
            'reason'   => '',
            'summary'  => array(
                'discovery_total'   => $disc_total,
                'discovery_nonzero' => $disc_nonzero,
                'active_pub_rows'   => $pub_active,
                'effective_min_cap' => $min_cap,
                'cache_epoch'       => $epoch_val,
                'mirror_drift'      => $drift,
                'issue_count'       => count($issues),
            ),
        );
    }
}
