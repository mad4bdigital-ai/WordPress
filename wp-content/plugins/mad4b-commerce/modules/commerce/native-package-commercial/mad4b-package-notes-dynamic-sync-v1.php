<?php
/**
 * Module: MAD4B Package Notes Dynamic Sync V1 (Native Plugin Module)
 * Description: Dynamically derives package_levels term package_notes (Included vs Optional Add-ons)
 *              from mad4b_package_service_rules_v1 across all sites and WPML languages without hardcoded host restrictions.
 */

defined('ABSPATH') || exit;

if (!class_exists('MAD4B_Package_Notes_Dynamic_Sync_V1', false)) {
    final class MAD4B_Package_Notes_Dynamic_Sync_V1 {
        const TAXONOMY        = 'package_levels';
        const RULES_META_KEY  = 'mad4b_package_service_rules_v1';
        const NOTES_META_KEY  = 'package_notes';
        const BACKUP_OPT      = 'mad4b_pkg_notes_sync_backup_v1';
        const REST_NS         = 'mad4b-scp/v1';

        private static bool $booted  = false;
        private static bool $syncing = false;

        /** Default service labels; extensible via `mad4b_package_notes_service_labels`. */
        private static function service_labels(): array {
            $defaults = [
                'op_arrival_airport'   => ['en' => 'Airport Meet & Assist',       'ar' => 'استقبال ومساعدة في المطار'],
                'op_train_station'     => ['en' => 'Train Station Assistance',    'ar' => 'مساعدة في محطة القطار'],
                'op_cruise_embark'     => ['en' => 'Cruise Embarkation Support',  'ar' => 'دعم الصعود والنزول من الكروز'],
                'op_departure_airport' => ['en' => 'Airport Departure Assistance','ar' => 'مساعدة المغادرة في المطار'],
                'entry_visa'           => ['en' => 'Egypt Entry Visa Assistance', 'ar' => 'مساعدة تأشيرة دخول مصر'],
            ];
            $filtered = apply_filters('mad4b_package_notes_service_labels', $defaults);
            return is_array($filtered) ? $filtered : $defaults;
        }

        /** Default base highlights by canonical slug; extensible via `mad4b_package_notes_base_highlights`. */
        private static function base_highlights(): array {
            $defaults = [
                'silver-package'   => ['en' => 'Core hotel / standard cabin',        'ar' => 'إقامة أساسية / كابينة قياسية'],
                'gold-package'     => ['en' => 'Upgraded hotel / better cabin deck', 'ar' => 'إقامة محسّنة / موقع كابينة أفضل'],
                'platinum-package' => ['en' => '5★ superior / upper deck cabin',     'ar' => 'فندق 5 نجوم سوبيريور / ديك علوي'],
                'diamond-package'  => ['en' => 'Suite / VIP private service',        'ar' => 'جناح فاخر / خدمة VIP خاصة'],
            ];
            $filtered = apply_filters('mad4b_package_notes_base_highlights', $defaults);
            return is_array($filtered) ? $filtered : $defaults;
        }

        public static function boot(): void {
            if (self::$booted) {
                return;
            }
            self::$booted = true;
            add_action('added_term_meta',   [__CLASS__, 'on_rules_changed'], 10, 4);
            add_action('updated_term_meta', [__CLASS__, 'on_rules_changed'], 10, 4);
            add_action('rest_api_init',     [__CLASS__, 'register_rest']);
        }

        public static function default_language(): string {
            $lang = (string)apply_filters('wpml_default_language', 'en');
            return $lang !== '' ? $lang : 'en';
        }

        public static function detect_term_language(int $term_id, string $slug = ''): string {
            $lang = apply_filters('wpml_element_language_code', null, [
                'element_id'   => $term_id,
                'element_type' => self::TAXONOMY,
            ]);
            if (is_string($lang) && $lang !== '') {
                return strtolower($lang);
            }
            if ($slug !== '' && preg_match('/-([a-z]{2})$/', $slug, $m)) {
                return $m[1];
            }
            return self::default_language();
        }

        public static function resolve_canonical_term(int $term_id): ?WP_Term {
            $def = self::default_language();
            $orig_id = (int)apply_filters('wpml_object_id', $term_id, self::TAXONOMY, true, $def);
            $target_id = ($orig_id > 0) ? $orig_id : $term_id;
            $term = get_term($target_id, self::TAXONOMY);
            return ($term instanceof WP_Term) ? $term : null;
        }

        public static function resolve_rules_for_term(int $term_id): array {
            $rules = get_term_meta($term_id, self::RULES_META_KEY, true);
            if (is_array($rules) && !empty($rules)) {
                return $rules;
            }
            $canonical = self::resolve_canonical_term($term_id);
            if ($canonical && (int)$canonical->term_id !== $term_id) {
                $rules = get_term_meta((int)$canonical->term_id, self::RULES_META_KEY, true);
                if (is_array($rules) && !empty($rules)) {
                    return $rules;
                }
            }
            return [];
        }

        private static function label_for_rule(string $key, string $lang, array $labels_map): string {
            if (isset($labels_map[$key])) {
                if (is_array($labels_map[$key])) {
                    if (!empty($labels_map[$key][$lang])) {
                        return (string)$labels_map[$key][$lang];
                    }
                    if (!empty($labels_map[$key]['en'])) {
                        return (string)$labels_map[$key]['en'];
                    }
                } elseif (is_string($labels_map[$key]) && $labels_map[$key] !== '') {
                    return $labels_map[$key];
                }
            }
            // Dynamically humanize any future/custom rule key added to mad4b_package_service_rules_v1
            return ucwords(str_replace(['_', '-'], ' ', $key));
        }

        public static function build_notes_text(int $term_id, ?string $lang_override = null): string {
            $term = get_term($term_id, self::TAXONOMY);
            if (!($term instanceof WP_Term)) {
                return '';
            }
            $rules = self::resolve_rules_for_term($term_id);
            if (empty($rules)) {
                return '';
            }

            $lang = ($lang_override !== null && $lang_override !== '')
                ? strtolower($lang_override)
                : self::detect_term_language($term_id, (string)$term->slug);
            $is_ar = ($lang === 'ar');

            $canonical = self::resolve_canonical_term($term_id);
            $base_slug = $canonical
                ? (string)$canonical->slug
                : (string)preg_replace('/-[a-z]{2}$/', '', (string)$term->slug);

            $highlights = self::base_highlights();
            $labels_map = self::service_labels();
            $lines      = [];

            if (isset($highlights[$base_slug])) {
                $hl = is_array($highlights[$base_slug])
                    ? (string)($highlights[$base_slug][$lang] ?? $highlights[$base_slug]['en'] ?? '')
                    : (string)$highlights[$base_slug];
                if ($hl !== '') {
                    $lines[] = '✓ ' . $hl;
                }
            }

            $lines[] = $is_ar
                ? '✓ الانتقالات البرية المشمولة في البرنامج'
                : '✓ Program road transfers included';

            $incl = [];
            $opts = [];
            foreach ($rules as $key => $raw_mode) {
                if (!is_string($key) || $key === '') {
                    continue;
                }
                $mode = is_array($raw_mode)
                    ? strtolower(trim((string)($raw_mode['mode'] ?? $raw_mode['status'] ?? 'optional')))
                    : strtolower(trim((string)$raw_mode));
                $lbl = self::label_for_rule($key, $lang, $labels_map);
                if ($mode === 'included') {
                    $incl[] = $lbl;
                } elseif ($mode === 'optional') {
                    $opts[] = $lbl;
                }
            }

            foreach ($incl as $lbl) {
                $lines[] = '✓ ' . ($is_ar ? ('مشمول: ' . $lbl) : ('Included: ' . $lbl));
            }
            foreach ($opts as $lbl) {
                $lines[] = '+ ' . ($is_ar ? ('اختياري: ' . $lbl) : ('Optional: ' . $lbl));
            }

            $notes = implode("\n", $lines);
            return (string)apply_filters('mad4b_package_notes_built_text', $notes, $term_id, $lang, $rules);
        }

        public static function sync_all_package_notes(bool $backup_once = true, ?int $only_term_id = null, ?string $only_lang = null): array {
            if (self::$syncing) {
                return [];
            }
            self::$syncing = true;
            try {
                if ($only_term_id !== null && $only_term_id > 0) {
                    $t = get_term($only_term_id, self::TAXONOMY);
                    $terms = ($t instanceof WP_Term) ? [$t] : [];
                } else {
                    $terms = get_terms(['taxonomy' => self::TAXONOMY, 'hide_empty' => false]);
                    if (is_wp_error($terms)) {
                        return [];
                    }
                }

                if ($backup_once) {
                    $existing_backup = get_option(self::BACKUP_OPT, []);
                    if (empty($existing_backup)) {
                        $bk = [];
                        foreach ($terms as $t) {
                            $bk[(string)$t->term_id] = [
                                'slug'               => $t->slug,
                                'prev_package_notes' => get_term_meta((int)$t->term_id, self::NOTES_META_KEY, true),
                            ];
                        }
                        update_option(self::BACKUP_OPT, $bk, false);
                    }
                }

                $report = [];
                foreach ($terms as $t) {
                    $tid  = (int)$t->term_id;
                    $slug = (string)$t->slug;
                    $lang = ($only_lang !== null && $only_lang !== '')
                        ? strtolower($only_lang)
                        : self::detect_term_language($tid, $slug);

                    if ($only_lang !== null && $only_lang !== '' && self::detect_term_language($tid, $slug) !== strtolower($only_lang)) {
                        continue;
                    }

                    $rules = self::resolve_rules_for_term($tid);
                    if (empty($rules)) {
                        continue;
                    }

                    $text = self::build_notes_text($tid, $lang);
                    if ($text === '') {
                        continue;
                    }

                    update_term_meta($tid, self::NOTES_META_KEY, $text);
                    $report[] = [
                        'term_id' => $tid,
                        'slug'    => $slug,
                        'lang'    => $lang,
                        'lines'   => substr_count($text, "\n") + 1,
                        'notes'   => $text,
                    ];
                }
                return $report;
            } finally {
                self::$syncing = false;
            }
        }

        public static function on_rules_changed($meta_id, $object_id, $meta_key, $meta_value): void {
            if ($meta_key !== self::RULES_META_KEY || self::$syncing) {
                return;
            }
            self::sync_all_package_notes(false);
        }

        public static function register_rest(): void {
            register_rest_route(self::REST_NS, '/package-notes/sync', [
                'methods'             => 'POST',
                'permission_callback' => static fn() => current_user_can('manage_options'),
                'callback'            => static function (WP_REST_Request $req) {
                    $term_id = $req->get_param('term_id');
                    $lang    = $req->get_param('lang');
                    $rep = self::sync_all_package_notes(
                        true,
                        is_numeric($term_id) ? (int)$term_id : null,
                        is_string($lang) && $lang !== '' ? sanitize_key($lang) : null
                    );
                    return new WP_REST_Response([
                        'status'       => 'ok',
                        'source'       => 'native_plugin_module',
                        'synced_count' => count($rep),
                        'items'        => $rep,
                    ], 200);
                },
            ]);

            register_rest_route(self::REST_NS, '/package-notes/preview', [
                'methods'             => 'GET',
                'permission_callback' => static fn() => current_user_can('manage_options'),
                'callback'            => static function (WP_REST_Request $req) {
                    $terms = get_terms(['taxonomy' => self::TAXONOMY, 'hide_empty' => false]);
                    if (is_wp_error($terms)) {
                        return new WP_REST_Response(['status' => 'error', 'message' => $terms->get_error_message()], 500);
                    }
                    $items = [];
                    foreach ($terms as $t) {
                        $tid   = (int)$t->term_id;
                        $lang  = self::detect_term_language($tid, (string)$t->slug);
                        $rules = self::resolve_rules_for_term($tid);
                        if (empty($rules)) {
                            continue;
                        }
                        $items[] = [
                            'term_id' => $tid,
                            'slug'    => (string)$t->slug,
                            'lang'    => $lang,
                            'notes'   => self::build_notes_text($tid, $lang),
                        ];
                    }
                    return new WP_REST_Response([
                        'status' => 'ok',
                        'source' => 'native_plugin_module',
                        'count'  => count($items),
                        'items'  => $items,
                    ], 200);
                },
            ]);
        }
    }
}
