<?php
/**
 * Plugin Name: MAD4B Dynamic ATF Elementor CSS Engine
 * Description: Dynamically discovers above-the-fold Elementor templates and JetEngine listings on the localized front page (zero hardcoded IDs), promotes their native Elementor CSS into <head>, and suppresses duplicate late <body> stylesheet links.
 * Version: 1.3.3
 */
defined('ABSPATH') || exit;

if (!class_exists('MAD4B_ATF_Elementor_CSS_V1', false)) {
    final class MAD4B_ATF_Elementor_CSS_V1 {
        public const VERSION = '1.3.2';
        public const POLICY_OPTION = 'mad4b_atf_css_policy_v1';

        /** @var int[] */
        private static array $inlined_ids = [];

        /** @return int[] */
        public static function inlined_ids(): array {
            return self::$inlined_ids;
        }

        /** @return array<string, mixed> */
        public static function policy(): array {
            $raw = function_exists('get_option') ? get_option(self::POLICY_OPTION, []) : [];
            $raw = is_array($raw) ? $raw : [];
            // 0 = dynamic / unbounded (no arbitrary ceiling); positive values remain optional overrides.
            return [
                'enabled'         => array_key_exists('enabled', $raw) ? (bool) $raw['enabled'] : true,
                'top_sections'    => isset($raw['top_sections']) ? max(0, (int) $raw['top_sections']) : 2,
                'max_file_bytes'  => isset($raw['max_file_bytes']) ? max(0, (int) $raw['max_file_bytes']) : 0,
                'max_total_bytes' => isset($raw['max_total_bytes']) ? max(0, (int) $raw['max_total_bytes']) : 0,
                'max_templates'   => isset($raw['max_templates']) ? max(0, (int) $raw['max_templates']) : 0,
            ];
        }

        private static function localized_front_page_id(): int {
            if (is_admin() || is_feed() || is_preview() || (function_exists('wp_doing_ajax') && wp_doing_ajax())) {
                return 0;
            }
            $front = (int) get_option('page_on_front');
            if ($front <= 0) {
                return 0;
            }
            if (is_front_page()) {
                return (int) get_queried_object_id() ?: $front;
            }
            if (is_page()) {
                $lang = (string) apply_filters('wpml_current_language', 'en');
                $localized = (int) apply_filters('wpml_object_id', $front, 'page', false, $lang);
                if ($localized > 0 && (int) get_queried_object_id() === $localized) {
                    return $localized;
                }
            }
            return 0;
        }

        /**
         * Recursively extract embedded template_id and jet-listing-grid listing IDs from Elementor data.
         *
         * @param array<int, mixed> $elements
         * @param array<int, array{id:int,type:string}> $found
         * @param int $depth
         */
        private static function extract_refs(array $elements, array &$found, int $depth = 0): void {
            if ($depth > 8) {
                return;
            }
            foreach ($elements as $el) {
                if (!is_array($el)) {
                    continue;
                }
                $wt = (string) ($el['widgetType'] ?? '');
                $s  = isset($el['settings']) && is_array($el['settings']) ? $el['settings'] : [];

                if ($wt === 'template' && !empty($s['template_id']) && is_numeric($s['template_id'])) {
                    $tid = (int) $s['template_id'];
                    if ($tid > 0) {
                        $found[] = ['id' => $tid, 'type' => 'elementor_library'];
                    }
                } elseif ($wt === 'shortcode' && !empty($s['shortcode']) && is_string($s['shortcode'])) {
                    if (preg_match_all('/\[elementor-template\s+id=["\']?(\d+)["\']?\]/i', $s['shortcode'], $m)) {
                        foreach ($m[1] as $raw_tid) {
                            $tid = (int) $raw_tid;
                            if ($tid > 0) {
                                $found[] = ['id' => $tid, 'type' => 'elementor_library'];
                            }
                        }
                    }
                } elseif ($wt === 'jet-listing-grid') {
                    // JetEngine historically stores this key as "lisitng_id"
                    $raw_lid = $s['lisitng_id'] ?? ($s['listing_id'] ?? 0);
                    if (is_numeric($raw_lid) && (int) $raw_lid > 0) {
                        $found[] = ['id' => (int) $raw_lid, 'type' => 'jet-engine'];
                    }
                }

                if (!empty($el['elements']) && is_array($el['elements'])) {
                    // For nested-tabs widgets, only the initially active (first) tab is visible above the fold;
                    // inactive tab templates keep their normal deferred/body CSS without bloating <head>.
                    $children = ($wt === 'nested-tabs') ? array_slice($el['elements'], 0, 1) : $el['elements'];
                    self::extract_refs($children, $found, $depth + 1);
                }
            }
        }

        /**
         * Dynamically discover above-the-fold Elementor/JetEngine template IDs for the given front page.
         *
         * @return int[]
         */
        public static function discover_atf_template_ids(int $front_id): array {
            $policy = self::policy();
            if ($front_id <= 0 || !$policy['enabled']) {
                return [];
            }
            $lang = (string) apply_filters('wpml_current_language', 'en');
            $raw  = (string) get_post_meta($front_id, '_elementor_data', true);
            if ($raw === '') {
                return [];
            }
            $hash = substr(hash('sha256', $raw . '|' . $policy['top_sections'] . '|' . $policy['max_templates']), 0, 16);
            $cache_key = 'mad4b_atf_css_map_v4_' . $front_id . '_' . preg_replace('/[^a-zA-Z0-9_-]/', '', $lang);
            $cached = get_transient($cache_key);
            if (is_array($cached) && ($cached['hash'] ?? '') === $hash && isset($cached['ids']) && is_array($cached['ids'])) {
                return array_map('intval', $cached['ids']);
            }

            $data = json_decode($raw, true);
            if (!is_array($data)) {
                return [];
            }

            // 0 = inspect all top-level sections dynamically; >0 = slice first N above-the-fold sections.
            // When an Elementor Flexbox page wraps all sections inside a single root container,
            // unwrap its direct children so below-the-fold containers are not all inlined into <head>.
            $sections = $data;
            $slice_limit = (int) $policy['top_sections'];
            if ($slice_limit > 0 && count($sections) === 1 && !empty($sections[0]['elements']) && is_array($sections[0]['elements']) && count($sections[0]['elements']) > 1) {
                $sections = $sections[0]['elements'];
                if ($slice_limit < 3) {
                    $slice_limit = 3;
                }
            }
            $slice = $slice_limit > 0 ? array_slice($sections, 0, $slice_limit) : $sections;
            $queue = [];
            self::extract_refs($slice, $queue, 0);

            $seen = [$front_id => true];
            $ordered = [];

            // DFS depth-1 expansion in strict DOM order so Hero -> Top Cities section -> Listing card stay prioritized above the fold
            $visit = function (array $ref) use (&$visit, &$seen, &$ordered, $lang, $policy): void {
                if ($policy['max_templates'] > 0 && count($ordered) >= $policy['max_templates']) {
                    return;
                }
                $mapped = (int) apply_filters('wpml_object_id', $ref['id'], $ref['type'], true, $lang);
                $tid = $mapped > 0 ? $mapped : (int) $ref['id'];
                if ($tid <= 0 || isset($seen[$tid])) {
                    return;
                }
                $seen[$tid] = true;
                $ordered[] = $tid;

                if ($ref['type'] === 'elementor_library' && ($policy['max_templates'] === 0 || count($ordered) < $policy['max_templates'])) {
                    $sub_raw = (string) get_post_meta($tid, '_elementor_data', true);
                    if ($sub_raw !== '') {
                        $sub_data = json_decode($sub_raw, true);
                        if (is_array($sub_data)) {
                            $sub_refs = [];
                            self::extract_refs($sub_data, $sub_refs, 0);
                            foreach ($sub_refs as $sref) {
                                $visit($sref);
                                if ($policy['max_templates'] > 0 && count($ordered) >= $policy['max_templates']) {
                                    break;
                                }
                            }
                        }
                    }
                }
            };
            foreach ($queue as $qref) {
                $visit($qref);
                if ($policy['max_templates'] > 0 && count($ordered) >= $policy['max_templates']) {
                    break;
                }
            }

            set_transient($cache_key, ['hash' => $hash, 'ids' => $ordered], 6 * HOUR_IN_SECONDS);
            return $ordered;
        }

        /**
         * Lossless, scope-aware deduplicator for concatenated Elementor ATF CSS.
         * Drops exact duplicate selector{declarations} rules only within the
         * same @media/@supports/@container scope, preserving @keyframes/@font-face.
         */
        public static function deduplicate_same_scope_css(string $css): string {
            if ($css === '' || strpos($css, '{') === false) {
                return $css;
            }
            $css = (string) preg_replace('!/\*.*?\*/!s', '', $css);
            $len = strlen($css);
            $stack = [];
            $seen = [];
            $out = '';
            $buf = '';
            $in_quote = '';
            $skip_depth = 0;
            for ($i = 0; $i < $len; $i++) {
                $ch = $css[$i];
                if ($in_quote !== '') {
                    $buf .= $ch;
                    if ($ch === $in_quote && ($i === 0 || $css[$i - 1] !== '\\')) {
                        $in_quote = '';
                    }
                    continue;
                }
                if ($ch === '"' || $ch === "'") {
                    $in_quote = $ch;
                    $buf .= $ch;
                    continue;
                }
                if ($ch === '{') {
                    $hdr = trim((string) preg_replace('/\s+/', ' ', $buf));
                    $buf = '';
                    $is_at = ($hdr !== '' && $hdr[0] === '@');
                    if ($skip_depth > 0 || ($is_at && preg_match('/^@(?:keyframes|-webkit-keyframes|font-face)/i', $hdr))) {
                        $skip_depth++;
                        $out .= $hdr . '{';
                        $stack[] = ['hdr' => $hdr, 'at' => true, 'skip' => true];
                        continue;
                    }
                    if ($is_at) {
                        $out .= $hdr . '{';
                        $stack[] = ['hdr' => $hdr, 'at' => true, 'skip' => false];
                    } else {
                        $stack[] = ['hdr' => $hdr, 'at' => false, 'skip' => false];
                    }
                } elseif ($ch === '}') {
                    $body = trim((string) preg_replace('/\s+/', ' ', $buf));
                    $buf = '';
                    $top = array_pop($stack);
                    if ($top === null) {
                        continue;
                    }
                    if ($top['skip']) {
                        $skip_depth = max(0, $skip_depth - 1);
                        $out .= $body . '}';
                        continue;
                    }
                    if ($top['at']) {
                        $out .= '}';
                        continue;
                    }
                    $scope_parts = [];
                    foreach ($stack as $frame) {
                        if ($frame['at']) {
                            $scope_parts[] = $frame['hdr'];
                        }
                    }
                    $hdr = $top['hdr'];
                    if ($body === '' || $hdr === '') {
                        continue;
                    }
                    $key = implode('|', $scope_parts) . '||' . $hdr . '||' . $body;
                    if (isset($seen[$key])) {
                        continue;
                    }
                    $seen[$key] = true;
                    $out .= $hdr . '{' . $body . '}';
                } else {
                    $buf .= $ch;
                }
            }
            $out = (string) preg_replace('/\s*([{};:,])\s*/', '$1', $out);
            $out = str_replace(';}', '}', trim($out));
            // Drop empty @media/@supports wrappers left after deduplicating children.
            $prev = '';
            $g = 0;
            while ($out !== $prev && $g < 4) {
                $prev = $out;
                $out = (string) preg_replace('/@[a-z-]+[^{]*\{\}/i', '', $out);
                $g++;
            }
            return $out;
        }

        public static function print_atf_head_css(): void {
            if (class_exists('MAD4B_Home_ATF_Elementor_CSS_V1', false)) {
                return;
            }
            $policy = self::policy();
            if (!$policy['enabled']) {
                return;
            }
            $front_id = self::localized_front_page_id();
            if ($front_id <= 0 && !is_admin() && !is_feed() && !is_preview() && !(function_exists('wp_doing_ajax') && wp_doing_ajax()) && function_exists('is_singular') && is_singular()) {
                $cand = (int) get_queried_object_id();
                if ($cand > 0 && (string) get_post_meta($cand, '_elementor_data', true) !== '') {
                    $front_id = $cand;
                } elseif (class_exists('\ElementorPro\Modules\ThemeBuilder\Module')) {
                    try {
                        $tb = \ElementorPro\Modules\ThemeBuilder\Module::instance();
                        $cm = $tb ? $tb->get_conditions_manager() : null;
                        $docs = $cm ? $cm->get_documents_for_location('single') : [];
                        if (is_array($docs)) {
                            foreach ($docs as $doc) {
                                $did = is_object($doc) && method_exists($doc, 'get_main_id') ? (int) $doc->get_main_id() : 0;
                                if ($did > 0 && (string) get_post_meta($did, '_elementor_data', true) !== '') {
                                    $front_id = $did;
                                    break;
                                }
                            }
                        }
                    } catch (\Throwable $e) {
                        $front_id = 0;
                    }
                }
            }
            if ($front_id <= 0) {
                return;
            }

            $buf = [];
            $total_bytes = 0;
            self::$inlined_ids = [];
            $base_dir = rtrim((string) WP_CONTENT_DIR, '/') . '/uploads/elementor/css';

            foreach (self::discover_atf_template_ids($front_id) as $id) {
                $path = $base_dir . '/post-' . $id . '.css';
                if (is_link($path) || !is_file($path) || !is_readable($path)) {
                    continue;
                }
                $size = (int) @filesize($path);
                if ($size <= 0 || ($policy['max_file_bytes'] > 0 && $size > $policy['max_file_bytes'])) {
                    continue;
                }
                if ($policy['max_total_bytes'] > 0 && ($total_bytes + $size) > $policy['max_total_bytes']) {
                    continue;
                }
                $css = @file_get_contents($path);
                if (!is_string($css) || trim($css) === '') {
                    continue;
                }
                $buf[] = $css;
                $total_bytes += $size;
                self::$inlined_ids[] = $id;
            }

            if (!$buf) {
                return;
            }

            $ids_attr = implode(',', self::$inlined_ids);
            $combined_css = self::deduplicate_same_scope_css(implode("\n", $buf));
            echo '<style id="mad4b-atf-elementor-css-v1" data-no-optimize="1" data-source="dynamic" data-post-ids="' . esc_attr($ids_attr) . '">' . $combined_css . "</style>\n";

            // Native non-LiteSpeed (VPS Nginx) mobile homepage CSS-ready proof:
            // When LSCWP buffer hooks do not run, certify directly after emitting >=4KB verified ATF CSS.
            if (!defined('LSCWP_V')
                && !headers_sent()
                && $total_bytes >= 4096
                && get_option('mad4b_perf_native_css_cache_v1', 'off') === 'on'
                && (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET'
                && (string) ($_SERVER['QUERY_STRING'] ?? '') === ''
                && !is_user_logged_in()
                && !class_exists('MAD4B_Verified_Critical_CSS_V1_Disabled', false)
                && (
                    (string) ($_SERVER['MAD4B_TRUSTED_DEVICE_CLASS'] ?? '') === 'mobile'
                    || (function_exists('wp_is_mobile') && wp_is_mobile())
                )
            ) {
                header('X-MAD4B-Mobile-CSS-Native-Complete: 1', true);
            }
        }

        public static function filter_duplicate_body_links(string $tag, string $handle): string {
            if (!self::$inlined_ids) {
                return $tag;
            }
            foreach (self::$inlined_ids as $id) {
                if ($handle === 'elementor-post-' . $id) {
                    return '';
                }
            }
            return $tag;
        }

        public static function invalidate_cache(): void {
            global $wpdb;
            if (!isset($wpdb) || !is_object($wpdb) || empty($wpdb->options)) {
                return;
            }
            $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_mad4b_atf_css_map_v2_%' OR option_name LIKE '_transient_timeout_mad4b_atf_css_map_v2_%'");
        }

        public static function boot(): void {
            add_action('wp_head', [__CLASS__, 'print_atf_head_css'], 7);
            add_filter('style_loader_tag', [__CLASS__, 'filter_duplicate_body_links'], 999, 2);
            add_action('save_post', [__CLASS__, 'invalidate_cache'], 50);
            add_action('elementor/editor/after_save', [__CLASS__, 'invalidate_cache'], 50);
        }
    }

    MAD4B_ATF_Elementor_CSS_V1::boot();
}
