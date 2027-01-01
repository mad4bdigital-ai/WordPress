<?php
/**
 * Dynamic Extras Policy Profiles (metadata-driven, zero slug dependency).
 * Option: mad4b_extras_policy_profiles_v1
 */
if (!defined('ABSPATH')) exit;

if (!class_exists('MAD4B_Extras_Policy_Profiles_V1', false)) {
final class MAD4B_Extras_Policy_Profiles_V1 {
    public const OPTION_KEY = 'mad4b_extras_policy_profiles_v1';
    public const MENU_SLUG  = 'mad4b-extras-policy-profiles';
    public const VERSION    = '1.0.0';
    private static array $canon_cache = [];
    private static array $type_cache  = [];

    public static function default_settings(): array {
        return [
            'schema_version'            => self::VERSION,
            'broad_destination_types'   => ['continent', 'country'],
            'country_destination_types' => ['country'],
            'profiles'                  => [
                'nile_cruise_defaults' => [
                    'label'                        => 'Nile Cruise Default Optional Extras',
                    'enabled'                      => true,
                    'auto_apply_on_save'           => true,
                    'priority'                     => 10,
                    'tour_modes'                   => ['tour', 'cruise_tour'],
                    'tour_type_ids'                => [193,1863,1864,1865,1866,1867,1868,1873,2287],
                    'candidate_tour_modes'         => ['extra_trip', 'activity'],
                    'default_extra_ids'            => [82876,82883,82890,82897,82904,82920],
                    'broad_destination_types'      => ['continent', 'country'],
                    'country_destination_types'    => ['country'],
                    'require_country_fence'        => true,
                    'require_destination_match'    => true,
                    'respect_required_country_ids' => true,
                    'preserve_existing'            => true,
                    'max_extras_per_tour'          => 0,
                ],
                'package_auto_extras' => [
                    'label'                        => 'Packages & Combined Tours Auto Extras',
                    'enabled'                      => true,
                    'auto_apply_on_save'           => true,
                    'priority'                     => 20,
                    'tour_modes'                   => ['tour', 'cruise_tour'],
                    'tour_type_ids'                => [194,625],
                    'candidate_tour_modes'         => ['extra_trip', 'activity'],
                    'default_extra_ids'            => [],
                    'broad_destination_types'      => ['continent', 'country'],
                    'country_destination_types'    => ['country'],
                    'require_country_fence'        => true,
                    'require_destination_match'    => true,
                    'respect_required_country_ids' => true,
                    'preserve_existing'            => true,
                    'max_extras_per_tour'          => 0,
                ],
            ],
            'updated_at' => gmdate('c'),
        ];
    }

    public static function get_settings(): array {
        $raw = get_option(self::OPTION_KEY, null);
        $def = self::default_settings();
        if (!is_array($raw)) {
            update_option(self::OPTION_KEY, $def, false);
            return $def;
        }
        $out = array_merge($def, $raw);
        foreach (['broad_destination_types', 'country_destination_types', 'profiles'] as $k) {
            if (empty($out[$k]) || !is_array($out[$k])) $out[$k] = $def[$k];
        }
        return $out;
    }

    public static function save_settings(array $settings): void {
        $settings['schema_version'] = self::VERSION;
        $settings['updated_at']     = gmdate('c');
        update_option(self::OPTION_KEY, $settings, false);
    }

    public static function get_profiles(): array {
        $p = (array) (self::get_settings()['profiles'] ?? []);
        uasort($p, static fn($a, $b) => ((int)($a['priority'] ?? 100)) <=> ((int)($b['priority'] ?? 100)));
        return $p;
    }

    public static function get_profile(string $key): ?array {
        $all = self::get_profiles();
        return isset($all[$key]) && is_array($all[$key]) ? $all[$key] : null;
    }

    public static function canonical_term_id(int $term_id, string $taxonomy = 'destinations'): int {
        if ($term_id < 1) return 0;
        $ck = $taxonomy . ':' . $term_id;
        if (isset(self::$canon_cache[$ck])) return self::$canon_cache[$ck];
        $mapped = (int) apply_filters('wpml_object_id', $term_id, $taxonomy, true, 'en');
        return self::$canon_cache[$ck] = ($mapped > 0 ? $mapped : $term_id);
    }

    public static function destination_type(int $term_id): string {
        $cid = self::canonical_term_id($term_id, 'destinations');
        if ($cid < 1) return '';
        if (isset(self::$type_cache[$cid])) return self::$type_cache[$cid];
        $meta = strtolower(trim((string) get_term_meta($cid, 'destination_type', true)));
        if ($meta === '') $meta = strtolower(trim((string) get_term_meta($term_id, 'destination_type', true)));
        if ($meta === '') {
            $t = get_term($cid, 'destinations');
            if ($t instanceof WP_Term) {
                $depth = count(get_ancestors($cid, 'destinations', 'taxonomy'));
                $meta  = ($depth === 0) ? 'continent' : (($depth === 1) ? 'country' : '');
            }
        }
        return self::$type_cache[$cid] = $meta;
    }

    public static function is_broad_destination(int $term_id, array $broad_types = []): bool {
        if (empty($broad_types)) {
            $broad_types = (array) (self::get_settings()['broad_destination_types'] ?? ['continent', 'country']);
        }
        $dt = self::destination_type($term_id);
        return ($dt !== '' && in_array($dt, array_map('strtolower', $broad_types), true));
    }

    public static function is_concrete_itinerary_destination(int $term_id): bool {
        $cid = self::canonical_term_id($term_id, 'destinations');
        $t   = $cid ? get_term($cid, 'destinations') : null;
        if (!($t instanceof WP_Term)) return false;
        if (self::is_broad_destination($cid)) return false;
        return ($t->parent > 0 && count(get_ancestors($cid, 'destinations', 'taxonomy')) >= 2);
    }

    public static function resolve_country_term_ids(int $post_id, bool $respect_required_meta = true, array $country_types = []): array {
        $ids = [];
        if ($respect_required_meta) {
            $req = get_post_meta($post_id, '_mad4b_required_country_ids_v1', true);
            if (is_array($req)) {
                foreach ($req as $rid) {
                    $c = self::canonical_term_id((int) $rid, 'destinations');
                    if ($c > 0) $ids[$c] = $c;
                }
            }
        }
        if (empty($ids)) {
            if (empty($country_types)) {
                $country_types = (array) (self::get_settings()['country_destination_types'] ?? ['country']);
            }
            $ct = array_map('strtolower', $country_types);
            $terms = wp_get_post_terms($post_id, 'destinations', ['fields' => 'ids']);
            if (!is_wp_error($terms) && is_array($terms)) {
                foreach ($terms as $tid) {
                    $c = self::canonical_term_id((int) $tid, 'destinations');
                    if ($c > 0 && in_array(self::destination_type($c), $ct, true)) $ids[$c] = $c;
                }
            }
        }
        return array_values($ids);
    }

    public static function non_broad_dest_ids(int $post_id, array $broad_types = []): array {
        $terms = wp_get_post_terms($post_id, 'destinations', ['fields' => 'ids']);
        $out = [];
        if (!is_wp_error($terms) && is_array($terms)) {
            foreach ($terms as $tid) {
                $c = self::canonical_term_id((int) $tid, 'destinations');
                if ($c > 0 && !self::is_broad_destination($c, $broad_types)) $out[$c] = $c;
            }
        }
        return array_values($out);
    }

    public static function tour_type_ids(int $post_id): array {
        $terms = wp_get_post_terms($post_id, 'tour-types', ['fields' => 'ids']);
        $out = [];
        if (!is_wp_error($terms) && is_array($terms)) {
            foreach ($terms as $tid) {
                $c = self::canonical_term_id((int) $tid, 'tour-types');
                if ($c > 0) $out[$c] = $c;
            }
        }
        return array_values($out);
    }

    public static function label_terms(array $ids, string $taxonomy): array {
        $out = [];
        foreach ($ids as $id) {
            $t = get_term((int) $id, $taxonomy);
            $out[] = ['id' => (int) $id, 'name' => ($t instanceof WP_Term ? $t->name : ''), 'type' => ($taxonomy === 'destinations' ? self::destination_type((int)$id) : '')];
        }
        return $out;
    }

    public static function evaluate_tour(int $post_id): array {
        $post = get_post($post_id);
        if (!$post) return ['ok' => false, 'error' => 'post_not_found', 'post_id' => $post_id];
        $mode     = (string) get_post_meta($post_id, 'tour_mode', true);
        $tt_ids   = self::tour_type_ids($post_id);
        $c_ids    = self::resolve_country_term_ids($post_id, true);
        $dest_ids = self::non_broad_dest_ids($post_id);
        $extras   = get_post_meta($post_id, 'tour_optional_extras', true);
        $matched  = [];
        foreach (self::get_profiles() as $key => $prof) {
            if (empty($prof['enabled'])) continue;
            $modes = array_map('strtolower', (array)($prof['tour_modes'] ?? ['tour']));
            if (!in_array(strtolower($mode), $modes, true)) continue;
            $ptts = array_values(array_filter(array_map('intval', (array)($prof['tour_type_ids'] ?? []))));
            $hit  = !empty($ptts) ? array_values(array_intersect($tt_ids, $ptts)) : $tt_ids;
            if (!empty($ptts) && empty($hit)) continue;
            $def_extras = [];
            foreach ((array)($prof['default_extra_ids'] ?? []) as $eid) {
                $ep = get_post((int)$eid);
                $def_extras[] = ['id' => (int)$eid, 'title' => ($ep ? $ep->post_title : '')];
            }
            $matched[] = ['profile_key' => $key, 'label' => $prof['label'] ?? $key, 'priority' => (int)($prof['priority'] ?? 100), 'matched_tour_type_ids' => $hit, 'default_extras' => $def_extras];
        }
        return [
            'ok'                 => true,
            'post_id'            => $post_id,
            'title'              => $post->post_title,
            'tour_mode'          => $mode,
            'tour_types'         => self::label_terms($tt_ids, 'tour-types'),
            'countries'          => self::label_terms($c_ids, 'destinations'),
            'non_broad_dests'    => self::label_terms($dest_ids, 'destinations'),
            'current_extras_cnt' => is_array($extras) ? count($extras) : 0,
            'matched_profiles'   => $matched,
        ];
    }

    public static function boot(): void {
        add_action('admin_menu', [self::class, 'register_menu'], 65);
    }

    public static function register_menu(): void {
        add_submenu_page(
            'edit.php?post_type=tours-and-activities',
            'Extras Policy Profiles',
            'Extras Policy Profiles',
            'manage_options',
            self::MENU_SLUG,
            [self::class, 'render_admin']
        );
    }

    public static function render_admin(): void {
        if (!current_user_can('manage_options')) wp_die('Forbidden');
        $settings = self::get_settings();
        $msg = '';
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['mad4b_epp_nonce']) && wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['mad4b_epp_nonce'])), 'mad4b_epp_save')) {
            $action = sanitize_key($_POST['epp_action'] ?? 'save');
            if ($action === 'save_global') {
                $settings['broad_destination_types']   = array_values(array_filter(array_map('sanitize_key', explode(',', (string) wp_unslash($_POST['broad_types'] ?? 'continent,country')))));
                $settings['country_destination_types'] = array_values(array_filter(array_map('sanitize_key', explode(',', (string) wp_unslash($_POST['country_types'] ?? 'country')))));
                self::save_settings($settings);
                $msg = 'Global destination metadata types saved.';
            } elseif ($action === 'save_profile') {
                $pk = sanitize_key($_POST['profile_key'] ?? '');
                if ($pk !== '') {
                    $tt_raw = (array) ($_POST['tour_type_ids'] ?? []);
                    $settings['profiles'][$pk] = [
                        'label'                        => sanitize_text_field(wp_unslash($_POST['label'] ?? $pk)),
                        'enabled'                      => !empty($_POST['enabled']),
                        'auto_apply_on_save'           => !empty($_POST['auto_apply_on_save']),
                        'priority'                     => max(1, (int) ($_POST['priority'] ?? 50)),
                        'tour_modes'                   => array_values(array_filter(array_map('sanitize_key', explode(',', (string) wp_unslash($_POST['tour_modes'] ?? 'tour'))))),
                        'tour_type_ids'                => array_values(array_unique(array_filter(array_map('intval', $tt_raw)))),
                        'candidate_tour_modes'         => array_values(array_filter(array_map('sanitize_key', explode(',', (string) wp_unslash($_POST['candidate_tour_modes'] ?? 'extra_trip,activity'))))),
                        'default_extra_ids'            => array_values(array_unique(array_filter(array_map('intval', preg_split('/[\s,]+/', (string) wp_unslash($_POST['default_extra_ids'] ?? '')))))),
                        'broad_destination_types'      => array_values(array_filter(array_map('sanitize_key', explode(',', (string) wp_unslash($_POST['broad_destination_types'] ?? 'continent,country'))))),
                        'country_destination_types'    => array_values(array_filter(array_map('sanitize_key', explode(',', (string) wp_unslash($_POST['country_destination_types'] ?? 'country'))))),
                        'require_country_fence'        => !empty($_POST['require_country_fence']),
                        'require_destination_match'    => !empty($_POST['require_destination_match']),
                        'respect_required_country_ids' => !empty($_POST['respect_required_country_ids']),
                        'preserve_existing'            => !empty($_POST['preserve_existing']),
                        'max_extras_per_tour'          => max(0, (int) ($_POST['max_extras_per_tour'] ?? 0)),
                    ];
                    self::save_settings($settings);
                    $msg = 'Profile saved: ' . esc_html($pk);
                }
            } elseif ($action === 'delete_profile') {
                $pk = sanitize_key($_POST['profile_key'] ?? '');
                if ($pk !== '' && isset($settings['profiles'][$pk])) {
                    unset($settings['profiles'][$pk]);
                    self::save_settings($settings);
                    $msg = 'Profile deleted: ' . esc_html($pk);
                }
            }
        }
        $eval_id  = isset($_GET['eval_tour_id']) ? (int) $_GET['eval_tour_id'] : 0;
        $eval_res = $eval_id > 0 ? self::evaluate_tour($eval_id) : null;
        $all_tt   = get_terms(['taxonomy' => 'tour-types', 'hide_empty' => false]);
        echo '<div class="wrap"><h1>Extras Policy Profiles (Dynamic / Zero-Slug)</h1>';
        if ($msg) echo '<div class="notice notice-success"><p>' . esc_html($msg) . '</p></div>';
        echo '<h2>Global Destination Metadata Rules</h2><form method="post">';
        wp_nonce_field('mad4b_epp_save', 'mad4b_epp_nonce');
        echo '<input type="hidden" name="epp_action" value="save_global">';
        echo '<p><label>Broad <code>destination_type</code> values: <input name="broad_types" value="' . esc_attr(implode(',', (array)$settings['broad_destination_types'])) . '" class="regular-text"></label></p>';
        echo '<p><label>Country <code>destination_type</code> values: <input name="country_types" value="' . esc_attr(implode(',', (array)$settings['country_destination_types'])) . '" class="regular-text"></label></p>';
        submit_button('Save Global Rules');
        echo '</form><h2>Dry-Run Tour Evaluator</h2><form method="get">';
        echo '<input type="hidden" name="post_type" value="tours-and-activities"><input type="hidden" name="page" value="' . esc_attr(self::MENU_SLUG) . '">';
        echo '<input type="number" name="eval_tour_id" value="' . esc_attr($eval_id ?: '') . '" placeholder="Tour Post ID"> ';
        submit_button('Evaluate Tour', 'secondary', 'submit', false);
        echo '</form>';
        if ($eval_res) echo '<pre style="background:#fff;padding:12px;border:1px solid #ccd0d4;overflow:auto;">' . esc_html(wp_json_encode($eval_res, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) . '</pre>';
        echo '<h2>Configured Policy Profiles</h2>';
        foreach (self::get_profiles() as $pk => $prof) {
            echo '<div style="background:#fff;padding:14px;border:1px solid #ccd0d4;margin-bottom:14px;"><h3>' . esc_html($prof['label'] ?? $pk) . ' <code>' . esc_html($pk) . '</code></h3><form method="post">';
            wp_nonce_field('mad4b_epp_save', 'mad4b_epp_nonce');
            echo '<input type="hidden" name="epp_action" value="save_profile"><input type="hidden" name="profile_key" value="' . esc_attr($pk) . '">';
            echo '<p><label>Label: <input name="label" value="' . esc_attr($prof['label'] ?? $pk) . '" class="regular-text"></label> ';
            echo '<label>Priority: <input type="number" name="priority" value="' . esc_attr((int)($prof['priority'] ?? 50)) . '" style="width:70px"></label> ';
            echo '<label><input type="checkbox" name="enabled" value="1" ' . checked(!empty($prof['enabled']), true, false) . '> Enabled</label> ';
            echo '<label><input type="checkbox" name="auto_apply_on_save" value="1" ' . checked(!empty($prof['auto_apply_on_save']), true, false) . '> Auto-apply on save</label></p>';
            echo '<p><strong>Canonical EN Tour Types (Term IDs):</strong><br>';
            $sel = array_map('intval', (array)($prof['tour_type_ids'] ?? []));
            if (!is_wp_error($all_tt)) {
                foreach ($all_tt as $t) {
                    $cid = self::canonical_term_id((int)$t->term_id, 'tour-types');
                    if ($cid !== (int)$t->term_id) continue;
                    echo '<label style="display:inline-block;margin-right:12px;"><input type="checkbox" name="tour_type_ids[]" value="' . esc_attr($cid) . '" ' . checked(in_array($cid, $sel, true), true, false) . '> ' . esc_html($t->name . ' (' . $cid . ')') . '</label>';
                }
            }
            echo '</p><p><label>Default Extra IDs (CSV): <input name="default_extra_ids" value="' . esc_attr(implode(',', (array)($prof['default_extra_ids'] ?? []))) . '" class="large-text"></label></p>';
            echo '<p><label>Tour Modes: <input name="tour_modes" value="' . esc_attr(implode(',', (array)($prof['tour_modes'] ?? ['tour']))) . '"></label> ';
            echo '<label>Candidate Modes: <input name="candidate_tour_modes" value="' . esc_attr(implode(',', (array)($prof['candidate_tour_modes'] ?? ['extra_trip','activity']))) . '"></label> ';
            echo '<label>Max Extras (0=unlimited): <input type="number" name="max_extras_per_tour" value="' . esc_attr((int)($prof['max_extras_per_tour'] ?? 0)) . '" style="width:70px"></label></p>';
            echo '<input type="hidden" name="broad_destination_types" value="' . esc_attr(implode(',', (array)($prof['broad_destination_types'] ?? ['continent','country']))) . '">';
            echo '<input type="hidden" name="country_destination_types" value="' . esc_attr(implode(',', (array)($prof['country_destination_types'] ?? ['country']))) . '">';
            echo '<p><label><input type="checkbox" name="require_country_fence" value="1" ' . checked(!empty($prof['require_country_fence']), true, false) . '> Country Fence</label> ';
            echo '<label><input type="checkbox" name="require_destination_match" value="1" ' . checked(!empty($prof['require_destination_match']), true, false) . '> Destination Match</label> ';
            echo '<label><input type="checkbox" name="respect_required_country_ids" value="1" ' . checked(!empty($prof['respect_required_country_ids']), true, false) . '> Respect _mad4b_required_country_ids_v1</label> ';
            echo '<label><input type="checkbox" name="preserve_existing" value="1" ' . checked(!empty($prof['preserve_existing']), true, false) . '> Preserve Existing Extras</label></p>';
            submit_button('Save Profile', 'primary', 'submit', false);
            echo '</form></div>';
        }
        echo '</div>';
    }
}
MAD4B_Extras_Policy_Profiles_V1::boot();
}
