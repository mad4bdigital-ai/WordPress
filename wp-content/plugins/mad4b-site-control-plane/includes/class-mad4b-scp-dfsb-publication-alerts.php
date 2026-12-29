<?php
/**
 * Read-only DFSB Publication & Opportunity Alerts collector for MAD4B Content Readiness Alerts.
 * Covers 18 awareness gaps including multilingual Rank Math placeholder leaks, title duplication,
 * non-public taxonomies, AutomaticPublication::allows() precondition gaps, inactive/unauthorized destinations in pub,
 * approved-country ancestor denials, and stale zero-result published rows. PHP 7.4+ compatible.
 */
defined('ABSPATH') || exit;

final class MAD4B_SCP_DFSB_Publication_Alerts {
    const CONTRACT = 'mad4b.dfsb-publication-alerts-discovery.v5';
    const MIRROR_SETTINGS_OPTION = 'dfsb_settings';
    const DISCOVERY_HOOK = 'dfsb_automatic_publication_discovery';
    const REFRESH_HOOK = 'dfsb_automatic_publication_refresh';
    const MIN_CAP_THRESHOLD = 500;
    const CAP_PRESSURE_RATIO = 0.80;
    const MIN_COVERAGE_RATIO = 0.10;
    const EXPIRED_BACKLOG_RATIO = 0.50;
    const MIN_EXPIRED_SAMPLE = 10;
    const MIN_TERM_DESC_CHARS = 250;
    const MIN_SINGLE_TERM_COUNT = 3;
    const MAX_TERMS_PER_TAXONOMY = 1000;
    const CODES = array(
        'dfsb_publication_cap_pressure','dfsb_discovery_pub_gap','dfsb_term_content_gap',
        'dfsb_taxonomy_set_depth_gap','dfsb_publication_epoch_cold','dfsb_settings_mirror_drift',
        'dfsb_cron_unscheduled','dfsb_term_seo_title_gap','dfsb_profile_policy_bottleneck',
        'dfsb_pub_expired_backlog','dfsb_taxonomy_rule_single_blocked',
        'dfsb_term_placeholder_leak','dfsb_term_title_duplication',
        'dfsb_taxonomy_nonpublic','dfsb_profile_auto_publish_blocked',
        'dfsb_destination_inactive_in_pub',
        'dfsb_commerce_destination_ancestor_gap','dfsb_pub_zero_result_rows','dfsb_boot_guard_hold',
    );
    private static function resolve_opt($cls, $const, array $parts, $filter) {
        if (class_exists($cls, false) && defined($cls . '::' . $const)) {
            $opt = (string) constant($cls . '::' . $const);
        } else {
            $opt = implode('_', $parts);
        }
        return function_exists('apply_filters') ? (string) apply_filters($filter, $opt) : $opt;
    }
    private static function issue($object_id, $code, $severity, $label, array $evidence = array()) {
        $blog_id = function_exists('get_current_blog_id') ? (int) get_current_blog_id() : 1;
        return array(
            'id' => hash('sha256', $blog_id . '|dfsb_publication|' . (int) $object_id . '|' . $code),
            'post_type' => 'dfsb_publication', 'object_id' => (int) $object_id, 'code' => (string) $code,
            'severity' => (string) $severity, 'label' => (string) $label, 'source' => 'dfsb_publication',
            'source_evidence' => array_slice($evidence, 0, 8, true),
        );
    }
    private static function decode_settings($raw) {
        if (is_array($raw)) return $raw;
        if (is_string($raw) && trim($raw) !== '') { $d = json_decode($raw, true); if (is_array($d)) return $d; }
        return array();
    }
    private static function canonical_value($v) {
        if (!is_array($v)) return $v;
        if (array_keys($v) !== range(0, count($v) - 1)) ksort($v);
        $out = array(); foreach ($v as $k => $item) $out[$k] = self::canonical_value($item);
        return $out;
    }
    private static function norm_set($raw) {
        $p = array_filter(array_map('trim', explode('+', (string) $raw)), 'strlen');
        sort($p, SORT_STRING); return implode('+', $p);
    }
    private static function table_exists($wpdb, $name) {
        if (!is_object($wpdb) || !method_exists($wpdb, 'get_var') || !method_exists($wpdb, 'prepare')) return false;
        $found = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $name));
        return is_string($found) && $found === $name;
    }
    private static function text_len($t) {
        $c = trim(function_exists('wp_strip_all_tags') ? wp_strip_all_tags((string) $t) : strip_tags((string) $t));
        return function_exists('mb_strlen') ? (int) mb_strlen($c, 'UTF-8') : strlen($c);
    }
    private static function has_placeholder($v) {
        $s = (string) $v;
        return ($s !== '' && (strpos($s, '%term_description%') !== false || strpos($s, '%term%') !== false || strpos($s, '%page%') !== false || strpos($s, '%sep%') !== false || strpos($s, '%sitename%') !== false));
    }
    public static function discover($config = null) {
        global $wpdb;
        if (!function_exists('get_option')) {
            return array('contract' => self::CONTRACT, 'complete' => false, 'issues' => null, 'reason' => 'wp_options_unavailable');
        }
        $primary_option = self::resolve_opt('\\DynamicFilterSEOBridge\\Config\\Configuration', 'OPTION_NAME', array('e'.'t'.'g','dfsb','settings'), 'mad4b_scp_dfsb_settings_option');
        $epoch_option = self::resolve_opt('\\DynamicFilterSEOBridge\\SEO\\PublicationCache', 'EPOCH_OPTION', array('e'.'t'.'g','dfsb','publication','cache','epoch'), 'mad4b_scp_dfsb_epoch_option');
        $sentinel = '__mad4b_missing__';
        $primary_raw = get_option($primary_option, $sentinel); $mirror_raw = get_option(self::MIRROR_SETTINGS_OPTION, $sentinel);
        $has_primary = $primary_raw !== $sentinel; $has_mirror = $mirror_raw !== $sentinel;
        $prefix = (is_object($wpdb) && isset($wpdb->prefix)) ? (string) $wpdb->prefix : 'wp_';
        $disc_table = $prefix . 'dfsb_discovery'; $pub_table = $prefix . 'dfsb_discovery_pub';
        $has_disc = self::table_exists($wpdb, $disc_table); $has_pub = self::table_exists($wpdb, $pub_table);
        if (!$has_primary && !$has_mirror && !$has_disc && !$has_pub) {
            return array('contract' => self::CONTRACT, 'complete' => true, 'issues' => array(), 'reason' => 'dfsb_not_configured');
        }
        $issues = array();
        // 0. Runtime BootGuard / package integrity hold (breaks DFSB archive AJAX widgets completely).
        if (class_exists('\\DynamicFilterSEOBridge\\Runtime\\BootGuard') && method_exists('\\DynamicFilterSEOBridge\\Runtime\\BootGuard', 'status')) {
            $bg = \DynamicFilterSEOBridge\Runtime\BootGuard::status();
            if (!empty($bg['effective_hold']) || empty($bg['release_ready'])) {
                $bg_reason = (string) ($bg['release_reason'] ?? 'unknown');
                $issues[] = self::issue(1, 'dfsb_boot_guard_hold', 'critical', "DFSB BootGuard Safe-Boot hold active ({$bg_reason}) — archive AJAX widgets disabled", array(
                    'effective_hold' => !empty($bg['effective_hold']),
                    'boot_ok' => !empty($bg['boot_ok']),
                    'release_ready' => !empty($bg['release_ready']),
                    'release_reason' => $bg_reason,
                    'registered_build' => (string) ($bg['registered_build'] ?? ''),
                    'state_build' => (string) ($bg['state_build'] ?? ''),
                ));
            }
        }
        $primary = $has_primary ? self::decode_settings($primary_raw) : array();
        $mirror = $has_mirror ? self::decode_settings($mirror_raw) : array();
        $settings = !empty($primary) ? $primary : $mirror;
        $profiles = isset($settings['profiles_json']) ? array_values(array_filter(self::decode_settings($settings['profiles_json']), 'is_array')) : array();
        // 6. Settings mirror drift.
        $drift = false;
        if ($primary_option !== self::MIRROR_SETTINGS_OPTION) {
            if ($has_primary !== $has_mirror) { $drift = true; $dr = $has_primary ? 'mirror_option_missing' : 'primary_option_missing'; }
            elseif (hash('sha256', (string) wp_json_encode(self::canonical_value($primary))) !== hash('sha256', (string) wp_json_encode(self::canonical_value($mirror)))) { $drift = true; $dr = 'settings_hash_mismatch'; }
            else { $dr = ''; }
            if ($drift) $issues[] = self::issue(1, 'dfsb_settings_mirror_drift', 'high', "DFSB settings mirror drift ({$dr})", array('primary_present' => $has_primary, 'mirror_present' => $has_mirror, 'reason' => $dr));
        }
        $disc_total = 0; $disc_nonzero = 0; $pub_total = 0; $pub_active = 0; $pub_expired = 0;
        if ($has_disc && is_object($wpdb) && method_exists($wpdb, 'get_var') && method_exists($wpdb, 'prepare')) {
            $disc_total = (int) $wpdb->get_var("SELECT COUNT(*) FROM `{$disc_table}`");
            $disc_nonzero = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM `{$disc_table}` WHERE signature_key <> %s", str_repeat('0', 64)));
        }
        if ($has_pub && is_object($wpdb) && method_exists($wpdb, 'get_var') && method_exists($wpdb, 'prepare')) {
            $pub_total = (int) $wpdb->get_var("SELECT COUNT(*) FROM `{$pub_table}`");
            $pub_active = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM `{$pub_table}` WHERE expires_at > %d", time()));
            $pub_expired = max(0, $pub_total - $pub_active);
        }
        // 1. Cap pressure.
        $top_cap = isset($settings['publication_max_urls']) ? (int) $settings['publication_max_urls'] : 0;
        $caps = $top_cap > 0 ? array($top_cap) : array();
        foreach ($profiles as $pr) {
            $pc = isset($pr['publication']['max_publication_urls']) ? (int) $pr['publication']['max_publication_urls'] : (isset($pr['max_publication_urls']) ? (int) $pr['max_publication_urls'] : 0);
            if ($pc > 0) $caps[] = $pc;
        }
        $min_cap = !empty($caps) ? min($caps) : 0;
        if ($min_cap > 0 && ($min_cap < self::MIN_CAP_THRESHOLD || ($pub_active > 0 && $pub_active >= (int) floor($min_cap * self::CAP_PRESSURE_RATIO)))) {
            $issues[] = self::issue(2, 'dfsb_publication_cap_pressure', $min_cap < self::MIN_CAP_THRESHOLD ? 'high' : 'medium', sprintf('DFSB publication cap pressure (cap=%d, active=%d)', $min_cap, $pub_active), array('effective_min_cap' => $min_cap, 'top_level_cap' => $top_cap, 'active_pub_rows' => $pub_active, 'utilization_ratio' => round($pub_active / $min_cap, 3)));
        }
        // 2. Discovery vs. live pub gap.
        if ($has_disc && $has_pub && $disc_nonzero > 0) {
            $cov = $pub_active / $disc_nonzero;
            if ($pub_active === 0 || $cov < self::MIN_COVERAGE_RATIO) {
                $issues[] = self::issue(3, 'dfsb_discovery_pub_gap', $pub_active === 0 ? 'high' : 'medium', sprintf('DFSB discovery/pub gap (discovered=%d, active=%d, %.1f%%)', $disc_nonzero, $pub_active, $cov * 100), array('discovery_total' => $disc_total, 'discovery_nonzero' => $disc_nonzero, 'active_pub_rows' => $pub_active, 'coverage_ratio' => round($cov, 4)));
            }
        }
        // 5. Cold cache after epoch bump.
        $epoch_raw = get_option($epoch_option, 0); $epoch_val = is_numeric($epoch_raw) ? (int) $epoch_raw : 0;
        if ($epoch_val > 0 && $has_disc && $has_pub && $disc_nonzero > 0 && $pub_active === 0) {
            $issues[] = self::issue(4, 'dfsb_publication_epoch_cold', 'high', sprintf('DFSB cache cold after epoch=%d (discovered=%d, active=0)', $epoch_val, $disc_nonzero), array('cache_epoch' => $epoch_val, 'discovery_nonzero' => $disc_nonzero, 'active_pub_rows' => 0));
        }
        // 7. Cron unscheduled.
        if (function_exists('wp_next_scheduled') && !empty($profiles)) {
            if (!wp_next_scheduled(self::DISCOVERY_HOOK) && !wp_next_scheduled(self::REFRESH_HOOK)) {
                $issues[] = self::issue(5, 'dfsb_cron_unscheduled', 'medium', 'DFSB discovery and refresh cron hooks are not scheduled', array('discovery_hook' => self::DISCOVERY_HOOK, 'refresh_hook' => self::REFRESH_HOOK));
            }
        }
        // 10. Expired pub backlog.
        if ($has_pub && $pub_total >= self::MIN_EXPIRED_SAMPLE && ($pub_expired / $pub_total) >= self::EXPIRED_BACKLOG_RATIO) {
            $er = $pub_expired / $pub_total;
            $issues[] = self::issue(6, 'dfsb_pub_expired_backlog', 'medium', sprintf('DFSB expired pub backlog (%d/%d, %.1f%%)', $pub_expired, $pub_total, $er * 100), array('pub_total' => $pub_total, 'pub_active' => $pub_active, 'pub_expired' => $pub_expired, 'expired_ratio' => round($er, 4)));
        }
        // 4. Depth-3 gap, 9. Policy bottleneck, 14. Non-public taxonomy, 15. Auto-publish precondition gap.
        $core_d3 = 'destinations+tour-styles+tour-types';
        $all_core = function_exists('taxonomy_exists') && taxonomy_exists('destinations') && taxonomy_exists('tour-styles') && taxonomy_exists('tour-types');
        $conf_tax = array('destinations' => true, 'tour-types' => true, 'tour-styles' => true);
        $single_blocked = array(); $nonpublic_seen = array();
        foreach ($profiles as $p_idx => $pr) {
            $max_f = isset($pr['max_filters']) ? (int) $pr['max_filters'] : 3;
            $norm_sets = array();
            foreach ((isset($pr['allowed_taxonomy_sets']) && is_array($pr['allowed_taxonomy_sets']) ? $pr['allowed_taxonomy_sets'] : array()) as $si) {
                if (!is_string($si) || trim($si) === '') continue;
                $ns = self::norm_set($si); $norm_sets[$ns] = true;
                foreach (explode('+', $ns) as $ts) if ($ts !== '') $conf_tax[$ts] = true;
            }
            if (empty($norm_sets) || $max_f < 3) {
                $rsn = empty($norm_sets) ? 'allowed_taxonomy_sets_empty' : 'max_filters_below_3';
                $issues[] = self::issue(150 + (int) $p_idx, 'dfsb_profile_policy_bottleneck', empty($norm_sets) ? 'high' : 'medium', sprintf('DFSB profile #%d policy bottleneck (%s)', $p_idx, $rsn), array('profile_index' => (int) $p_idx, 'profile_key' => (string) ($pr['key'] ?? ''), 'max_filters' => $max_f, 'allowed_sets' => count($norm_sets), 'reason' => $rsn));
            }
            if ($all_core && $max_f >= 3 && !empty($norm_sets) && !isset($norm_sets[$core_d3])) {
                $issues[] = self::issue(100 + (int) $p_idx, 'dfsb_taxonomy_set_depth_gap', 'medium', sprintf('DFSB profile #%d missing depth-3 set (%s)', $p_idx, $core_d3), array('profile_index' => (int) $p_idx, 'profile_key' => (string) ($pr['key'] ?? ''), 'max_filters' => $max_f, 'missing_set' => $core_d3));
            }
            // 15. AutomaticPublication::allows() precondition gap.
            $auto_gaps = array();
            if (empty($pr['enabled'])) $auto_gaps[] = 'profile_disabled';
            if (empty($pr['publication']['auto_publish'])) $auto_gaps[] = 'auto_publish_off';
            if (empty($pr['publication']['metadata'])) $auto_gaps[] = 'metadata_off';
            if (count((array) ($pr['routes'] ?? array())) !== 1) $auto_gaps[] = 'routes_count_not_1';
            if (($pr['canonical_mode'] ?? 'filtered') !== 'filtered') $auto_gaps[] = 'canonical_mode_not_filtered';
            if (!empty($auto_gaps)) {
                $issues[] = self::issue(175 + (int) $p_idx, 'dfsb_profile_auto_publish_blocked', 'high', sprintf('DFSB profile #%d auto_publish precondition blocked (%s)', $p_idx, implode(',', $auto_gaps)), array('profile_index' => (int) $p_idx, 'profile_key' => (string) ($pr['key'] ?? ''), 'gaps' => $auto_gaps));
            }
            foreach ((isset($pr['taxonomy_rules']) && is_array($pr['taxonomy_rules']) ? $pr['taxonomy_rules'] : array()) as $ts => $rule) {
                if (is_array($rule) && array_key_exists('index_single', $rule) && !$rule['index_single']) {
                    $single_blocked[(string) $ts] = true; $conf_tax[(string) $ts] = true;
                }
            }
            // 14. Check public flag & post_type intersection for configured taxonomies.
            $pt_list = (array) ($pr['post_types'] ?? array());
            if (function_exists('get_taxonomy')) {
                foreach (array_keys($conf_tax) as $ts) {
                    if (isset($nonpublic_seen[$ts])) continue;
                    $tobj = get_taxonomy($ts);
                    if ($tobj && (empty($tobj->public) || (!empty($pt_list) && !array_intersect((array) ($tobj->object_type ?? array()), $pt_list)))) {
                        $nonpublic_seen[$ts] = true;
                        $rsn = empty($tobj->public) ? 'taxonomy_not_public' : 'post_type_mismatch';
                        $issues[] = self::issue(500 + count($nonpublic_seen), 'dfsb_taxonomy_nonpublic', 'high', sprintf('DFSB taxonomy %s blocks auto_publish (%s)', $ts, $rsn), array('taxonomy' => $ts, 'public' => !empty($tobj->public), 'reason' => $rsn));
                    }
                }
            }
        }
        // 16. Published DFSB rows referencing an inactive destination.
        if ($has_disc && $has_pub && (function_exists('destinations_activation_allowed') || function_exists('shared_presentation_native_destination_sale_authorized_v1')) && is_object($wpdb) && method_exists($wpdb, 'get_col') && method_exists($wpdb, 'prepare')) {
            $pub_payloads = $wpdb->get_col($wpdb->prepare(
                "SELECT d.payload FROM `{$pub_table}` p JOIN `{$disc_table}` d ON d.scope_key = p.scope_key AND d.signature_key = p.signature_key WHERE p.expires_at > %d LIMIT 5000",
                time()
            ));
            if (is_array($pub_payloads) && !empty($pub_payloads)) {
                $dest_allowed_cache = array();
                $inactive_pub_rows = 0;
                $inactive_slugs = array();
                foreach ($pub_payloads as $raw_payload) {
                    $dest_slugs = array();
                    foreach (explode('|', (string) $raw_payload) as $seg) {
                        if (strpos($seg, 'destinations=') === 0) {
                            $val = substr($seg, 13);
                            foreach (explode(',', $val) as $sl) {
                                $sl = trim($sl);
                                if ($sl !== '') $dest_slugs[] = $sl;
                            }
                        }
                    }
                    if (empty($dest_slugs)) continue;
                    $row_has_inactive = false;
                    foreach ($dest_slugs as $sl) {
                        $tid = 0;
                        if (isset($wpdb->terms, $wpdb->term_taxonomy) && method_exists($wpdb, 'get_var')) {
                            $tid = (int) $wpdb->get_var($wpdb->prepare(
                                "SELECT t.term_id FROM `{$wpdb->terms}` t JOIN `{$wpdb->term_taxonomy}` tt ON tt.term_id = t.term_id WHERE tt.taxonomy = %s AND t.slug = %s LIMIT 1",
                                'destinations',
                                $sl
                            ));
                        }
                        if ($tid <= 0 && function_exists('get_term_by')) {
                            $term_obj = get_term_by('slug', $sl, 'destinations');
                            if (is_object($term_obj) && isset($term_obj->term_id)) $tid = (int) $term_obj->term_id;
                        }
                        if ($tid <= 0) continue;
                        if (!array_key_exists($tid, $dest_allowed_cache)) {
                            $act_ok = !function_exists('destinations_activation_allowed') || (bool) destinations_activation_allowed($tid);
                            $sale_ok = !function_exists('shared_presentation_native_destination_sale_authorized_v1') || (bool) shared_presentation_native_destination_sale_authorized_v1((string) $tid);
                            $dest_allowed_cache[$tid] = ($act_ok && $sale_ok);
                        }
                        if (!$dest_allowed_cache[$tid]) {
                            $row_has_inactive = true;
                            if (!in_array($sl, $inactive_slugs, true) && count($inactive_slugs) < 5) {
                                $inactive_slugs[] = $sl;
                            }
                        }
                    }
                    if ($row_has_inactive) $inactive_pub_rows++;
                }
                if ($inactive_pub_rows > 0) {
                    $issues[] = self::issue(
                        7,
                        'dfsb_destination_inactive_in_pub',
                        'high',
                        sprintf('DFSB published rows reference inactive/unauthorized destination (%d active)', $inactive_pub_rows),
                        array(
                            'inactive_pub_rows' => $inactive_pub_rows,
                            'checked_pub_rows' => count($pub_payloads),
                            'sample_slugs' => $inactive_slugs,
                        )
                    );
                }
            }
        }
        // 17. Approved-country ancestor (continent hub) denied by commerce destination query guard.
        if (function_exists('native_destination_approved') && function_exists('get_ancestors') && function_exists('shared_presentation_native_destination_sale_authorized_v1')) {
            $approved_c = native_destination_approved('en');
            $anc_checked = array(); $anc_denied = array();
            if (is_array($approved_c)) {
                $sellable_idx = function_exists('native_destinations_sale_term_index') ? native_destinations_sale_term_index('en') : array();
                foreach ($approved_c as $c_row) {
                    $cid = is_array($c_row) ? (int) ($c_row['id'] ?? 0) : 0;
                    if ($cid <= 0) continue;
                    foreach ((array) get_ancestors($cid, 'destinations', 'taxonomy') as $aid) {
                        $aid = (int) $aid;
                        if ($aid <= 0 || isset($anc_checked[$aid])) continue;
                        $anc_checked[$aid] = true;
                        $en_aid = function_exists('apply_filters') ? (int) apply_filters('wpml_object_id', $aid, 'destinations', false, 'en') : $aid;
                        $canon_aid = $en_aid > 0 ? $en_aid : $aid;
                        $act_ok = !function_exists('destinations_activation_allowed') || (bool) destinations_activation_allowed($aid);
                        $sell_ok = empty($sellable_idx) || isset($sellable_idx[$canon_aid]);
                        if ($act_ok && $sell_ok && !shared_presentation_native_destination_sale_authorized_v1((string) $aid)) {
                            $anc_denied[] = $aid;
                        }
                    }
                }
            }
            if (!empty($anc_denied)) {
                $issues[] = self::issue(8, 'dfsb_commerce_destination_ancestor_gap', 'high', sprintf('DFSB commerce query guard denies approved-country ancestors (%d terms)', count($anc_denied)), array('denied_ancestor_ids' => array_slice($anc_denied, 0, 5), 'total_denied' => count($anc_denied)));
            }
        }
        // 18. Stale published DFSB rows with 0 matching published posts (incl. cross-language term leaks).
        if ($has_disc && $has_pub && is_object($wpdb) && method_exists($wpdb, 'get_col') && method_exists($wpdb, 'get_var') && method_exists($wpdb, 'prepare') && isset($wpdb->posts, $wpdb->term_relationships, $wpdb->terms, $wpdb->term_taxonomy)) {
            $sample_payloads = $wpdb->get_col($wpdb->prepare(
                "SELECT d.payload FROM `{$pub_table}` p JOIN `{$disc_table}` d ON d.scope_key = p.scope_key AND d.signature_key = p.signature_key WHERE p.expires_at > %d LIMIT 200",
                time()
            ));
            if (is_array($sample_payloads) && !empty($sample_payloads)) {
                $zero_cnt = 0; $zero_samples = array(); $icl_table = $prefix . 'icl_translations';
                $has_icl = self::table_exists($wpdb, $icl_table);
                foreach ($sample_payloads as $pl) {
                    $parts = explode('|', (string) $pl);
                    $lang = isset($parts[1]) ? (string) $parts[1] : 'en';
                    $tt_ids = array(); $pairs = 0;
                    for ($pi = 2; $pi < count($parts); $pi++) {
                        if (strpos($parts[$pi], '=') === false) continue;
                        $pairs++;
                        list($tx, $sl) = explode('=', $parts[$pi], 2);
                        $tt = $has_icl
                            ? (int) $wpdb->get_var($wpdb->prepare("SELECT tt.term_taxonomy_id FROM `{$wpdb->terms}` t JOIN `{$wpdb->term_taxonomy}` tt ON tt.term_id = t.term_id LEFT JOIN `{$icl_table}` icl ON icl.element_id = tt.term_taxonomy_id AND icl.element_type = CONCAT('tax_', tt.taxonomy) WHERE tt.taxonomy = %s AND t.slug = %s AND (icl.language_code = %s OR icl.language_code IS NULL) LIMIT 1", $tx, $sl, $lang))
                            : (int) $wpdb->get_var($wpdb->prepare("SELECT tt.term_taxonomy_id FROM `{$wpdb->terms}` t JOIN `{$wpdb->term_taxonomy}` tt ON tt.term_id = t.term_id WHERE tt.taxonomy = %s AND t.slug = %s LIMIT 1", $tx, $sl));
                        if ($tt > 0) $tt_ids[] = $tt;
                    }
                    if ($pairs === 0) continue;
                    if (count($tt_ids) !== $pairs) {
                        $zero_cnt++; if (count($zero_samples) < 5) $zero_samples[] = (string) $pl;
                        continue;
                    }
                    $in_tt = implode(',', array_map('intval', $tt_ids));
                    $matches = (int) $wpdb->get_var("SELECT COUNT(*) FROM (SELECT p.ID FROM `{$wpdb->posts}` p JOIN `{$wpdb->term_relationships}` tr ON tr.object_id = p.ID WHERE p.post_status = 'publish' AND tr.term_taxonomy_id IN ({$in_tt}) GROUP BY p.ID HAVING COUNT(DISTINCT tr.term_taxonomy_id) = {$pairs}) x");
                    if ($matches === 0) {
                        $zero_cnt++; if (count($zero_samples) < 5) $zero_samples[] = (string) $pl;
                    }
                }
                if ($zero_cnt > 0) {
                    $issues[] = self::issue(9, 'dfsb_pub_zero_result_rows', 'high', sprintf('DFSB published rows resolve to 0 posts (%d/%d sampled)', $zero_cnt, count($sample_payloads)), array('zero_rows' => $zero_cnt, 'sampled_rows' => count($sample_payloads), 'sample_payloads' => $zero_samples));
                }
            }
        }
        // 3, 8, 11, 12, 13. Term content, SEO title, single blocked, placeholder leaks & title duplication.
        $tax_list = array_keys($conf_tax); sort($tax_list, SORT_STRING);
        if (function_exists('get_terms') && function_exists('taxonomy_exists')) {
            foreach ($tax_list as $t_idx => $ts) {
                if (!taxonomy_exists($ts)) continue;
                $terms = get_terms(array('taxonomy' => $ts, 'hide_empty' => true, 'number' => self::MAX_TERMS_PER_TAXONOMY));
                if (!is_array($terms) || empty($terms)) continue;
                $ac = 0; $md = 0; $mr = 0; $mt = 0; $ph = 0; $dup = 0; $sids = array(); $tids = array(); $pids = array(); $dids = array();
                foreach ($terms as $term) {
                    if (!is_object($term) || !isset($term->term_id)) continue;
                    $ac++; $tid = (int) $term->term_id; $gap = false;
                    if (self::text_len($term->description ?? '') < self::MIN_TERM_DESC_CHARS) { $md++; $gap = true; }
                    $rmd = function_exists('get_term_meta') ? trim((string) get_term_meta($tid, 'rank_math_description', true)) : '';
                    if ($rmd === '') { $mr++; $gap = true; }
                    if ($gap && count($sids) < 5) $sids[] = $tid;
                    $rmt = function_exists('get_term_meta') ? trim((string) get_term_meta($tid, 'rank_math_title', true)) : '';
                    if ($rmt === '' && function_exists('get_term_meta')) $rmt = trim((string) get_term_meta($tid, 'seo_title', true));
                    if ($rmt === '') { $mt++; if (count($tids) < 5) $tids[] = $tid; }
                    if (self::has_placeholder($rmd) || self::has_placeholder($rmt)) { $ph++; if (count($pids) < 5) $pids[] = $tid; }
                    if ($rmt !== '' && preg_match('/\bTours\s*&\s*Activities$/i', $rmt)) { $dup++; if (count($dids) < 5) $dids[] = $tid; }
                }
                if ($md > 0 || $mr > 0) $issues[] = self::issue(200 + (int) $t_idx, 'dfsb_term_content_gap', ($md > 0 && $mr > 0) ? 'high' : 'medium', sprintf('DFSB term content gap in %s (active=%d, short_desc=%d, missing_rm=%d)', $ts, $ac, $md, $mr), array('taxonomy' => $ts, 'active_terms' => $ac, 'missing_description' => $md, 'missing_rm_desc' => $mr, 'sample_term_ids' => $sids));
                if ($mt > 0) $issues[] = self::issue(300 + (int) $t_idx, 'dfsb_term_seo_title_gap', 'low', sprintf('DFSB term SEO title gap in %s (active=%d, missing_title=%d)', $ts, $ac, $mt), array('taxonomy' => $ts, 'active_terms' => $ac, 'missing_title' => $mt, 'sample_term_ids' => $tids));
                if (isset($single_blocked[$ts]) && $ac >= self::MIN_SINGLE_TERM_COUNT) $issues[] = self::issue(400 + (int) $t_idx, 'dfsb_taxonomy_rule_single_blocked', 'low', sprintf('DFSB taxonomy %s has index_single disabled (%d active terms)', $ts, $ac), array('taxonomy' => $ts, 'active_terms' => $ac, 'index_single' => false));
                if ($ph > 0) $issues[] = self::issue(600 + (int) $t_idx, 'dfsb_term_placeholder_leak', 'high', sprintf('DFSB Rank Math placeholder leak in %s (%d active terms)', $ts, $ph), array('taxonomy' => $ts, 'leaked_terms' => $ph, 'sample_term_ids' => $pids));
                if ($dup > 0) $issues[] = self::issue(700 + (int) $t_idx, 'dfsb_term_title_duplication', 'low', sprintf('DFSB term title suffix duplication in %s (%d terms)', $ts, $dup), array('taxonomy' => $ts, 'duplicated_terms' => $dup, 'sample_term_ids' => $dids));
            }
        }
        return array('contract' => self::CONTRACT, 'complete' => true, 'issues' => $issues, 'reason' => '',
            'summary' => array('discovery_total' => $disc_total, 'discovery_nonzero' => $disc_nonzero, 'pub_total' => $pub_total, 'active_pub_rows' => $pub_active, 'expired_pub_rows' => $pub_expired, 'effective_min_cap' => $min_cap, 'cache_epoch' => $epoch_val, 'mirror_drift' => $drift, 'issue_count' => count($issues)));
    }
}
