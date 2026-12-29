<?php
if (!defined('ABSPATH')) { exit; }

if (!class_exists('MAD4B_Season_Policy_V1', false)) {
    final class MAD4B_Season_Policy_V1 {
        const CONFIG_OPT = 'mad4b_season_markup_policy_v1';
        const REST_NS    = 'mad4b-pricing/v1';

        const META_START    = '_mad4b_season_start_date';
        const META_END      = '_mad4b_season_end_date';
        const META_MARKUP   = '_mad4b_season_markup_percent';
        const META_PRIORITY = '_mad4b_season_priority';
        const META_MODE     = '_mad4b_season_policy_mode';
        const META_ENABLED  = '_mad4b_season_policy_enabled';

        public static function boot(): void {
            add_action('rest_api_init', [self::class, 'register_routes']);
            add_action('season_add_form_fields', [self::class, 'render_term_add_fields']);
            add_action('season_edit_form_fields', [self::class, 'render_term_edit_fields'], 10, 1);
            add_action('created_season', [self::class, 'save_term_fields'], 10, 1);
            add_action('edited_season', [self::class, 'save_term_fields'], 10, 1);
            add_action('add_meta_boxes_tour-rates', [self::class, 'register_rate_metabox']);
        }

        public static function config(): array {
            $defaults = [
                'enabled' => true,
                'overlap_mode' => 'highest_priority',
                'default_markup_percent' => 0.0,
            ];
            $saved = get_option(self::CONFIG_OPT, []);
            return array_merge($defaults, is_array($saved) ? $saved : []);
        }

        public static function get_term_policy(int $term_id): array {
            $t = get_term($term_id, 'season');
            if (!$t || is_wp_error($t)) { return []; }
            $markup = (float) get_term_meta($term_id, self::META_MARKUP, true);
            $prio   = (int) get_term_meta($term_id, self::META_PRIORITY, true);
            $mode   = (string) get_term_meta($term_id, self::META_MODE, true);
            $en     = get_term_meta($term_id, self::META_ENABLED, true);
            return [
                'term_id'        => $term_id,
                'slug'           => (string) $t->slug,
                'name'           => (string) $t->name,
                'start_date'     => (string) get_term_meta($term_id, self::META_START, true),
                'end_date'       => (string) get_term_meta($term_id, self::META_END, true),
                'markup_percent' => $markup,
                'factor'         => round(1.0 + ($markup / 100.0), 4),
                'priority'       => $prio > 0 ? $prio : 100,
                'policy_mode'    => in_array($mode, ['inherit_base', 'additive_on_base', 'override_markup'], true) ? $mode : 'inherit_base',
                'enabled'        => ($en === '' || $en === '1' || $en === true),
            ];
        }

        public static function list_seasons(): array {
            $terms = get_terms(['taxonomy' => 'season', 'hide_empty' => false]);
            if (is_wp_error($terms)) { return []; }
            $out = [];
            foreach ($terms as $t) {
                $out[] = self::get_term_policy((int) $t->term_id);
            }
            usort($out, static fn($a, $b) => ($b['priority'] <=> $a['priority']) ?: strcmp($a['start_date'], $b['start_date']));
            return $out;
        }

        public static function resolve_season_for_period(string $start_date, string $end_date = ''): array {
            $s_ts = strtotime($start_date . ' 00:00:00 UTC');
            $e_ts = strtotime(($end_date !== '' ? $end_date : $start_date) . ' 00:00:00 UTC');
            if ($s_ts === false || $e_ts === false) {
                return ['ok' => false, 'error' => 'invalid_date_range'];
            }
            $matches = [];
            foreach (self::list_seasons() as $p) {
                if (empty($p['enabled']) || $p['start_date'] === '' || $p['end_date'] === '') { continue; }
                $ps = strtotime($p['start_date'] . ' 00:00:00 UTC');
                $pe = strtotime($p['end_date'] . ' 00:00:00 UTC');
                if ($ps !== false && $pe !== false && $s_ts <= $pe && $e_ts >= $ps) {
                    $matches[] = $p;
                }
            }
            if (empty($matches)) {
                return ['ok' => true, 'matched' => false, 'start_date' => $start_date, 'end_date' => $end_date, 'season' => null, 'effective_markup_percent' => 0.0, 'effective_factor' => 1.0, 'candidates' => []];
            }
            usort($matches, static fn($a, $b) => ($b['priority'] <=> $a['priority']) ?: ($b['markup_percent'] <=> $a['markup_percent']));
            $winner = $matches[0];
            return [
                'ok' => true,
                'matched' => true,
                'start_date' => $start_date,
                'end_date' => $end_date !== '' ? $end_date : $start_date,
                'season' => $winner,
                'effective_markup_percent' => (float) $winner['markup_percent'],
                'effective_factor' => (float) $winner['factor'],
                'candidates_count' => count($matches),
                'candidates' => $matches,
            ];
        }

        public static function render_term_add_fields(): void {
            echo '<div class="form-field"><label>Period Start (YYYY-MM-DD)</label><input type="date" name="mad4b_season_start_date"></div>';
            echo '<div class="form-field"><label>Period End (YYYY-MM-DD)</label><input type="date" name="mad4b_season_end_date"></div>';
            echo '<div class="form-field"><label>Season Markup %</label><input type="number" step="0.1" name="mad4b_season_markup_percent" value="0"></div>';
            echo '<div class="form-field"><label>Overlap Priority</label><input type="number" name="mad4b_season_priority" value="100"></div>';
            echo '<div class="form-field"><label>Policy Mode</label><select name="mad4b_season_policy_mode"><option value="inherit_base">inherit_base</option><option value="additive_on_base">additive_on_base</option><option value="override_markup">override_markup</option></select></div>';
            echo '<div class="form-field"><label><input type="checkbox" name="mad4b_season_policy_enabled" value="1" checked> Policy Enabled</label></div>';
        }

        public static function render_term_edit_fields($term): void {
            $p = self::get_term_policy((int) $term->term_id);
            wp_nonce_field('mad4b_save_season_policy', 'mad4b_season_policy_nonce');
            echo '<tr class="form-field"><th>Season Policy Start</th><td><input type="date" name="mad4b_season_start_date" value="' . esc_attr($p['start_date']) . '"></td></tr>';
            echo '<tr class="form-field"><th>Season Policy End</th><td><input type="date" name="mad4b_season_end_date" value="' . esc_attr($p['end_date']) . '"></td></tr>';
            echo '<tr class="form-field"><th>Season Markup %</th><td><input type="number" step="0.1" name="mad4b_season_markup_percent" value="' . esc_attr((string) $p['markup_percent']) . '"> <span class="description">Factor: ' . esc_html((string) $p['factor']) . 'x</span></td></tr>';
            echo '<tr class="form-field"><th>Overlap Priority</th><td><input type="number" name="mad4b_season_priority" value="' . esc_attr((string) $p['priority']) . '"> <span class="description">Base seasons: 100 | Peak/New Year: 500</span></td></tr>';
            echo '<tr class="form-field"><th>Policy Mode</th><td><select name="mad4b_season_policy_mode"><option value="inherit_base" ' . selected($p['policy_mode'], 'inherit_base', false) . '>inherit_base</option><option value="additive_on_base" ' . selected($p['policy_mode'], 'additive_on_base', false) . '>additive_on_base</option><option value="override_markup" ' . selected($p['policy_mode'], 'override_markup', false) . '>override_markup</option></select></td></tr>';
            echo '<tr class="form-field"><th>Enabled</th><td><label><input type="checkbox" name="mad4b_season_policy_enabled" value="1" ' . checked(!empty($p['enabled']), true, false) . '> Active in Pricing Policy</label></td></tr>';
        }

        public static function save_term_fields(int $term_id): void {
            if (!current_user_can('manage_categories')) { return; }
            if (isset($_POST['mad4b_season_policy_nonce']) && !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['mad4b_season_policy_nonce'])), 'mad4b_save_season_policy')) { return; }
            if (isset($_POST['mad4b_season_start_date'])) { update_term_meta($term_id, self::META_START, sanitize_text_field(wp_unslash($_POST['mad4b_season_start_date']))); }
            if (isset($_POST['mad4b_season_end_date'])) { update_term_meta($term_id, self::META_END, sanitize_text_field(wp_unslash($_POST['mad4b_season_end_date']))); }
            if (isset($_POST['mad4b_season_markup_percent'])) { update_term_meta($term_id, self::META_MARKUP, (float) $_POST['mad4b_season_markup_percent']); }
            if (isset($_POST['mad4b_season_priority'])) { update_term_meta($term_id, self::META_PRIORITY, (int) $_POST['mad4b_season_priority']); }
            if (isset($_POST['mad4b_season_policy_mode'])) {
                $m = sanitize_key(wp_unslash($_POST['mad4b_season_policy_mode']));
                if (in_array($m, ['inherit_base', 'additive_on_base', 'override_markup'], true)) { update_term_meta($term_id, self::META_MODE, $m); }
            }
            if (isset($_POST['mad4b_season_policy_nonce']) || isset($_POST['mad4b_season_start_date'])) {
                update_term_meta($term_id, self::META_ENABLED, !empty($_POST['mad4b_season_policy_enabled']) ? '1' : '0');
            }
        }

        public static function register_rate_metabox(): void {
            add_meta_box('mad4b_season_policy_box', 'Season Markup Policy (Auto-Resolved)', [self::class, 'render_rate_metabox'], 'tour-rates', 'side', 'default');
        }

        public static function render_rate_metabox($post): void {
            $sts = (int) get_post_meta($post->ID, 'tour_rate_start_date', true);
            $ets = (int) get_post_meta($post->ID, 'tour_rate_end_date', true);
            $sd = $sts > 0 ? gmdate('Y-m-d', $sts) : '';
            $ed = $ets > 0 ? gmdate('Y-m-d', $ets) : '';
            echo '<p><strong>Period:</strong> ' . esc_html($sd ?: '-') . ' → ' . esc_html($ed ?: '-') . '</p>';
            if ($sd !== '') {
                $res = self::resolve_season_for_period($sd, $ed);
                if (!empty($res['matched']) && !empty($res['season'])) {
                    $s = $res['season'];
                    echo '<p><strong>Resolved Season:</strong> ' . esc_html($s['name']) . ' (#' . (int) $s['term_id'] . ')</p>';
                    echo '<p><strong>Markup:</strong> ' . esc_html((string) $s['markup_percent']) . '% (' . esc_html((string) $s['factor']) . 'x)</p>';
                    echo '<p><strong>Priority:</strong> ' . (int) $s['priority'] . ' | <strong>Mode:</strong> <code>' . esc_html($s['policy_mode']) . '</code></p>';
                } else {
                    echo '<p><em>No matching season period.</em></p>';
                }
            }
            echo '<p><a href="' . esc_url(admin_url('admin.php?page=mad4b-rate-workflow-policies')) . '">Manage Policies →</a></p>';
        }

        public static function render_admin_section(): void {
            $rows = self::list_seasons();
            echo '<hr style="margin:24px 0;"><h2>Season Markup Policies (Term Meta &amp; Custom Date Resolution)</h2>';
            echo '<table class="widefat striped"><thead><tr><th>ID</th><th>Season</th><th>Start</th><th>End</th><th>Markup %</th><th>Factor</th><th>Priority</th><th>Mode</th><th>Enabled</th><th>Edit</th></tr></thead><tbody>';
            foreach ($rows as $r) {
                $url = admin_url('term.php?taxonomy=season&tag_ID=' . (int) $r['term_id'] . '&post_type=tour-rates');
                echo '<tr><td>' . (int) $r['term_id'] . '</td><td><strong>' . esc_html($r['name']) . '</strong> (<code>' . esc_html($r['slug']) . '</code>)</td><td>' . esc_html($r['start_date'] ?: '-') . '</td><td>' . esc_html($r['end_date'] ?: '-') . '</td><td>' . esc_html((string) $r['markup_percent']) . '%</td><td>' . esc_html((string) $r['factor']) . 'x</td><td>' . (int) $r['priority'] . '</td><td><code>' . esc_html($r['policy_mode']) . '</code></td><td>' . (!empty($r['enabled']) ? 'YES' : 'NO') . '</td><td><a href="' . esc_url($url) . '">Edit</a></td></tr>';
            }
            echo '</tbody></table>';
        }

        public static function register_routes(): void {
            $perm = static fn(): bool => current_user_can('manage_options');
            register_rest_route(self::REST_NS, '/ops/season-policy', [
                'methods' => 'GET', 'permission_callback' => $perm,
                'callback' => static fn(): WP_REST_Response => new WP_REST_Response(['contract' => 'mad4b.season-markup-policy.v1', 'config' => self::config(), 'seasons' => self::list_seasons()], 200),
            ]);
            register_rest_route(self::REST_NS, '/ops/season-policy/resolve', [
                'methods' => 'POST', 'permission_callback' => $perm,
                'callback' => static function (WP_REST_Request $r): WP_REST_Response {
                    $sd = sanitize_text_field((string) $r->get_param('start_date'));
                    $ed = sanitize_text_field((string) $r->get_param('end_date'));
                    return new WP_REST_Response(self::resolve_season_for_period($sd, $ed), 200);
                },
            ]);
            register_rest_route(self::REST_NS, '/ops/season-policy/update-term', [
                'methods' => 'POST', 'permission_callback' => $perm,
                'callback' => static function (WP_REST_Request $r): WP_REST_Response {
                    $tid = absint($r->get_param('term_id'));
                    if ($tid <= 0 || !term_exists($tid, 'season')) { return new WP_REST_Response(['error' => 'invalid_season_term_id'], 400); }
                    foreach (['start_date' => self::META_START, 'end_date' => self::META_END] as $p => $mk) {
                        if ($r->get_param($p) !== null) { update_term_meta($tid, $mk, sanitize_text_field((string) $r->get_param($p))); }
                    }
                    if ($r->get_param('markup_percent') !== null) { update_term_meta($tid, self::META_MARKUP, (float) $r->get_param('markup_percent')); }
                    if ($r->get_param('priority') !== null) { update_term_meta($tid, self::META_PRIORITY, (int) $r->get_param('priority')); }
                    if ($r->get_param('policy_mode') !== null) {
                        $m = sanitize_key((string) $r->get_param('policy_mode'));
                        if (in_array($m, ['inherit_base', 'additive_on_base', 'override_markup'], true)) { update_term_meta($tid, self::META_MODE, $m); }
                    }
                    if ($r->get_param('enabled') !== null) { update_term_meta($tid, self::META_ENABLED, filter_var($r->get_param('enabled'), FILTER_VALIDATE_BOOLEAN) ? '1' : '0'); }
                    return new WP_REST_Response(['ok' => true, 'season' => self::get_term_policy($tid)], 200);
                },
            ]);
        }
    }
    MAD4B_Season_Policy_V1::boot();
}
