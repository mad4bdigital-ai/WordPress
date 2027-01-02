<?php
/**
 * Plugin Name: MAD4B Accommodation & Transport Integrity Alerts
 * Description: Read-only Control Plane readiness checks for Nile Cruise taxonomy qualification, Tour Rate accommodation assignment status, Transportation capacity fields, and WPML stage parity.
 * Version: 1.1.0
 */
defined('ABSPATH') || exit;

if (!class_exists('MAD4B_Accommodation_Transport_Integrity_Alerts_V1', false)) {
final class MAD4B_Accommodation_Transport_Integrity_Alerts_V1 {
    public const SOURCE = 'mad4b-accommodation-transport-integrity';
    public const CONTRACT = 'mad4b.accommodation-transport-integrity-alert.v1';

    private const CODES = [
        'integrity_cruise_destinations_missing',
        'integrity_cruise_package_level_missing',
        'integrity_tour_rate_accommodation_not_ready',
        'integrity_transport_capacity_missing',
        'integrity_tour_rate_stages_parity_mismatch',
        'integrity_tour_rate_stay_stages_meta_parity_mismatch',
        'integrity_tour_category_mixed_stage_mismatch',
        'integrity_tour_package_missing_stage_service_modes',
        'integrity_occupancy_priority_policy_missing',
        'integrity_transport_preflight_incomplete',
        'integrity_tour_rate_package_level_missing',
        'integrity_tour_rate_mode_mixed',
        'integrity_tour_rate_package_price_tie',
        'integrity_cruise_property_units_missing',
    ];

    private static array $issued = [];
    private static bool $complete = false;

    public static function boot(): void {
        add_filter('mad4b/content_readiness/external_issues', [self::class, 'external_issues'], 46, 2);
        add_action('wp_head', [self::class, 'emit_frontend_policies'], 5);
        add_action('rest_api_init', [self::class, 'register_ops_rest_routes']);
        add_action('wp_dashboard_setup', [self::class, 'register_ops_dashboard_widget']);
        add_action('admin_menu', [self::class, 'register_ops_policy_page']);
        add_action('add_meta_boxes', [self::class, 'register_ops_booking_metabox']);
        add_action('mad4b_ops_readiness_hourly_check', [self::class, 'run_hourly_alert_check']);
        add_action('init', static function (): void {
            if (!wp_next_scheduled('mad4b_ops_readiness_hourly_check')) {
                wp_schedule_event(time() + 300, 'hourly', 'mad4b_ops_readiness_hourly_check');
            }
        }, 20);
    }

    public static function emit_frontend_policies(): void {
        if (is_admin()) return;
        $occ = get_option('mad4b_occupancy_priority_policy_v1', null);
        $fleet = get_option('mad4b_fleet_sizing_policy_v1', null);
        $rmode = get_option('mad4b_rate_mode_policy_v1', null);
        if (!is_array($occ) && !is_array($fleet) && !is_array($rmode)) return;
        echo "<script>";
        if (is_array($occ)) {
            echo "window.MAD4B_OCC_POLICY_FROM_DB=" . wp_json_encode($occ) . ";";
        }
        if (is_array($fleet)) {
            echo "window.MAD4B_FLEET_POLICY_FROM_DB=" . wp_json_encode($fleet) . ";";
        }
        if (is_array($rmode)) {
            echo "window.MAD4B_RATE_MODE_POLICY_FROM_DB=" . wp_json_encode($rmode) . ";";
        }
        echo "</script>\n";
    }

    public static function ops_readiness_digest(): array {
        $scan = self::scan();
        $queues = [];
        foreach ($scan['issues'] as $iss) {
            $code = (string)($iss['code'] ?? '');
            $ev = (array)($iss['source_evidence'] ?? []);
            $queues[$code] = [
                'severity' => (string)($iss['severity'] ?? 'medium'),
                'label' => (string)($iss['label'] ?? $code),
                'count' => (int)($ev['count'] ?? 0),
                'sample_ids' => (array)($ev['sample_ids'] ?? []),
            ];
        }
        return [
            'contract' => 'mad4b.ops-readiness-digest.v1',
            'generated_at' => gmdate('c'),
            'summary' => $scan['summary'],
            'policies' => [
                'occupancy' => get_option('mad4b_occupancy_priority_policy_v1', null),
                'fleet' => get_option('mad4b_fleet_sizing_policy_v1', null),
                'rate_mode' => get_option('mad4b_rate_mode_policy_v1', null),
                'package_tier_parity' => get_option('mad4b_package_tier_parity_policy_v1', null),
            ],
            'actionable_queues' => $queues,
        ];
    }

    public static function register_ops_rest_routes(): void {
        register_rest_route('mad4b-pricing/v1', '/ops-readiness-summary', [
            'methods' => 'GET',
            'permission_callback' => static function (): bool {
                return current_user_can('manage_options') || current_user_can('edit_others_posts');
            },
            'callback' => static function () {
                return rest_ensure_response(self::ops_readiness_digest());
            },
        ]);
        register_rest_route('mad4b-pricing/v1', '/ops-booking-card', [
            'methods' => 'GET',
            'permission_callback' => static function (): bool {
                return current_user_can('manage_options') || current_user_can('edit_others_posts');
            },
            'callback' => static function (\WP_REST_Request $req) {
                $tour_id = absint($req->get_param('tour_id'));
                $rate_id = absint($req->get_param('rate_id'));
                return rest_ensure_response(self::build_ops_booking_card($tour_id, $rate_id));
            },
        ]);
        register_rest_route('mad4b-pricing/v1', '/ops-readiness-export', [
            'methods' => 'GET',
            'permission_callback' => static function (): bool {
                return current_user_can('manage_options') || current_user_can('edit_others_posts');
            },
            'callback' => static function (\WP_REST_Request $req) {
                $code = sanitize_key((string)$req->get_param('code'));
                return self::export_issue_csv_response($code);
            },
        ]);
    }

    public static function register_ops_dashboard_widget(): void {
        if (!current_user_can('manage_options') && !current_user_can('edit_others_posts')) return;
        wp_add_dashboard_widget(
            'mad4b_ops_readiness_widget',
            'MAD4B Ops Readiness (Packages, Occupancy & Fleet)',
            [self::class, 'render_ops_dashboard_widget']
        );
    }

    public static function build_ops_booking_card(int $tour_id, int $rate_id = 0): array {
        $modes = $tour_id > 0 ? get_post_meta($tour_id, '_mad4b_stage_service_modes_v1', true) : null;
        $pkg_slugs = $rate_id > 0 ? wp_get_object_terms($rate_id, 'package_levels', ['fields' => 'slugs']) : [];
        if (is_wp_error($pkg_slugs)) $pkg_slugs = [];
        $fleet = get_option('mad4b_fleet_sizing_policy_v1', []);
        $occ = get_option('mad4b_occupancy_priority_policy_v1', []);
        $order = (is_array($fleet) && !empty($fleet['fallback_order'])) ? $fleet['fallback_order'] : ['hiace','coaster','bus','limousine','luxury-7-seats'];
        foreach ((array)$pkg_slugs as $ps) {
            if (isset($fleet['package_vehicle_order'][$ps]) && is_array($fleet['package_vehicle_order'][$ps])) {
                $order = $fleet['package_vehicle_order'][$ps];
                break;
            }
        }
        return [
            'contract' => 'mad4b.ops-booking-card.v1',
            'tour_id' => $tour_id,
            'rate_id' => $rate_id,
            'package_levels' => array_values((array)$pkg_slugs),
            'package_level_source' => !empty($pkg_slugs) ? 'taxonomy' : 'fallback',
            'recommended_vehicle_order' => array_values($order),
            'stage_service_modes' => is_array($modes) ? $modes : null,
            'occupancy_policy' => is_array($occ) ? [
                'tie_breaker' => $occ['tie_breaker'] ?? 'double',
                'shared_triple_requires_lower_price' => !empty($occ['shared_triple_requires_lower_price']),
                'weights' => $occ['weights'] ?? [],
                'bonuses' => $occ['bonuses'] ?? [],
            ] : null,
        ];
    }

    public static function export_issue_csv_response(string $code) {
        $ids = self::full_issue_ids($code);
        $rows = ["post_id,post_type,post_title,issue_code,edit_url"];
        foreach ($ids as $id) {
            $id = (int)$id;
            $p = get_post($id);
            $pt = $p ? $p->post_type : '';
            $title = $p ? str_replace(['"', "
", "
"], ['""', ' ', ' '], $p->post_title) : '';
            $url = admin_url('post.php?post=' . $id . '&action=edit');
            $rows[] = sprintf('%d,"%s","%s","%s","%s"', $id, $pt, $title, $code, $url);
        }
        $csv = implode("
", $rows) . "
";
        return new \WP_REST_Response($csv, 200, [
            'Content-Type' => 'text/csv; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="mad4b-ops-' . ($code ?: 'all') . '.csv"',
        ]);
    }

    public static function full_issue_ids(string $code): array {
        global $wpdb;
        if ($code === 'integrity_cruise_package_level_missing') {
            $cruise_term_id = (int) apply_filters('mad4b_integrity_alerts_cruise_term_id', (int) get_option('mad4b_nile_cruises_term_id', 0));
            if ($cruise_term_id <= 0 && function_exists('get_term_by')) {
                $cruise_term = get_term_by('slug', 'nile-cruises', 'property-types');
                if ($cruise_term && !is_wp_error($cruise_term)) {
                    $cruise_term_id = (int) $cruise_term->term_id;
                }
            }
            $cruise_ids = $cruise_term_id <= 0 ? [] : $wpdb->get_col("
                SELECT DISTINCT p.ID FROM {$wpdb->posts} p
                INNER JOIN {$wpdb->prefix}icl_translations t
                    ON t.element_id = p.ID AND t.element_type = 'post_properties' AND t.language_code = 'en'
                INNER JOIN {$wpdb->term_relationships} tr ON tr.object_id = p.ID
                INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
                WHERE p.post_type = 'properties' AND p.post_status = 'publish'
                  AND tt.taxonomy = 'property-types' AND tt.term_id = " . (int) $cruise_term_id . "
            ");
            $out = [];
            foreach ($cruise_ids as $cid) {
                $pk = wp_get_object_terms((int)$cid, 'package_levels', ['fields' => 'ids']);
                if (empty($pk) || is_wp_error($pk)) $out[] = (int)$cid;
            }
            return $out;
        }
        if ($code === 'integrity_tour_rate_accommodation_not_ready') {
            return array_map('intval', $wpdb->get_col("
                SELECT DISTINCT p.ID FROM {$wpdb->posts} p
                INNER JOIN {$wpdb->prefix}icl_translations t
                    ON t.element_id = p.ID AND t.element_type = 'post_tour-rates' AND t.language_code = 'en'
                LEFT JOIN {$wpdb->postmeta} pm
                    ON pm.post_id = p.ID AND pm.meta_key = '_accommodation_assignment_status'
                WHERE p.post_type = 'tour-rates' AND p.post_status = 'publish'
                  AND (pm.meta_value IS NULL OR pm.meta_value != 'ready')
                ORDER BY p.ID ASC
            "));
        }
        if ($code === 'integrity_transport_capacity_missing' || $code === 'integrity_transport_preflight_incomplete') {
            $trans_ids = $wpdb->get_col("SELECT ID FROM {$wpdb->posts} WHERE post_type = 'transportations' AND post_status = 'publish' ORDER BY ID ASC");
            $out = [];
            foreach ($trans_ids as $tid) {
                $tid = (int)$tid;
                if ($code === 'integrity_transport_capacity_missing') {
                    $s = get_post_meta($tid, 'mad4b_seat_capacity', true);
                    $l = get_post_meta($tid, 'trans_luggage', true);
                    if ($s === '' || $s === false || $l === '' || $l === false) $out[] = $tid;
                } else {
                    $vts = wp_get_object_terms($tid, 'transport-vehicle-types', ['fields' => 'ids']);
                    $pks = wp_get_object_terms($tid, 'package_levels', ['fields' => 'ids']);
                    $dsts = wp_get_object_terms($tid, 'destinations', ['fields' => 'ids']);
                    if (empty($vts) || is_wp_error($vts) || empty($pks) || is_wp_error($pks) || empty($dsts) || is_wp_error($dsts)) $out[] = $tid;
                }
            }
            return $out;
        }
        if ($code === 'integrity_tour_rate_package_level_missing') {
            return array_map('intval', $wpdb->get_col("
                SELECT DISTINCT p.ID FROM {$wpdb->posts} p
                INNER JOIN {$wpdb->prefix}icl_translations t
                    ON t.element_id = p.ID AND t.element_type = 'post_tour-rates' AND t.language_code = 'en'
                WHERE p.post_type = 'tour-rates' AND p.post_status = 'publish'
                  AND NOT EXISTS (
                      SELECT 1
                      FROM {$wpdb->term_relationships} tr
                      INNER JOIN {$wpdb->term_taxonomy} tt
                          ON tt.term_taxonomy_id = tr.term_taxonomy_id
                         AND tt.taxonomy = 'package_levels'
                      WHERE tr.object_id = p.ID
                  )
                ORDER BY p.ID ASC
            "));
        }
        return [];
    }

    public static function register_ops_policy_page(): void {
        add_options_page(
            'MAD4B Ops Policies',
            'MAD4B Ops Policies',
            'manage_options',
            'mad4b-ops-policies',
            [self::class, 'render_ops_policy_page']
        );
    }

    public static function render_ops_policy_page(): void {
        if (!current_user_can('manage_options')) return;
        $occ = (array)get_option('mad4b_occupancy_priority_policy_v1', []);
        $saved = false;
        if (isset($_POST['mad4b_ops_policies_submit'])) {
            check_admin_referer('mad4b_ops_policies_save');
            $prev = $occ;
            $occ['tie_breaker'] = in_array($_POST['tie_breaker'] ?? 'double', ['double', 'triple'], true) ? $_POST['tie_breaker'] : 'double';
            $occ['shared_triple_requires_lower_price'] = !empty($_POST['shared_triple_requires_lower_price']);
            $occ['weights'] = [
                'double' => (int)($_POST['w_double'] ?? 100),
                'triple' => (int)($_POST['w_triple'] ?? 100),
                'single' => (int)($_POST['w_single'] ?? 10),
            ];
            $occ['bonuses'] = [
                'triple_lower_than_double' => (int)($_POST['b_triple_lower'] ?? 25),
                'triple_higher_than_double' => (int)($_POST['b_triple_higher'] ?? -25),
                'unit_backed_bonus' => (int)($_POST['b_unit_backed'] ?? 15),
                'explicit_single_pref_boost' => (int)($_POST['b_single_boost'] ?? 200),
            ];
            $occ['updated_at'] = gmdate('c');
            update_option('mad4b_occupancy_priority_policy_v1', $occ, false);
            $log = (array)get_option('mad4b_ops_policy_audit_log_v1', []);
            array_unshift($log, ['at' => gmdate('c'), 'user_id' => get_current_user_id(), 'prev_tie' => $prev['tie_breaker'] ?? null, 'new_tie' => $occ['tie_breaker'], 'weights' => $occ['weights']]);
            update_option('mad4b_ops_policy_audit_log_v1', array_slice($log, 0, 20), false);
            $saved = true;
        }
        $w = (array)($occ['weights'] ?? ['double' => 100, 'triple' => 100, 'single' => 10]);
        $b = (array)($occ['bonuses'] ?? ['triple_lower_than_double' => 25, 'triple_higher_than_double' => -25, 'unit_backed_bonus' => 15, 'explicit_single_pref_boost' => 200]);
        echo '<div class="wrap"><h1>MAD4B Ops Policies (Occupancy Weights & Audit)</h1>';
        if ($saved) echo '<div class="notice notice-success"><p>Policies saved and audited.</p></div>';
        echo '<form method="post">';
        wp_nonce_field('mad4b_ops_policies_save');
        echo '<table class="form-table">';
        echo '<tr><th>Tie-Breaker</th><td><select name="tie_breaker"><option value="double"' . selected($occ['tie_breaker'] ?? 'double', 'double', false) . '>double</option><option value="triple"' . selected($occ['tie_breaker'] ?? 'double', 'triple', false) . '>triple</option></select></td></tr>';
        echo '<tr><th>Triple Requires Lower Price</th><td><input type="checkbox" name="shared_triple_requires_lower_price" value="1"' . checked(!empty($occ['shared_triple_requires_lower_price']), true, false) . '></td></tr>';
        echo '<tr><th>Weights (Double / Triple / Single)</th><td><input type="number" name="w_double" value="' . (int)($w['double'] ?? 100) . '" style="width:80px"> <input type="number" name="w_triple" value="' . (int)($w['triple'] ?? 100) . '" style="width:80px"> <input type="number" name="w_single" value="' . (int)($w['single'] ?? 10) . '" style="width:80px"></td></tr>';
        echo '<tr><th>Bonuses (Triple&lt;Dbl / Triple&gt;Dbl / UnitBacked / SingleBoost)</th><td><input type="number" name="b_triple_lower" value="' . (int)($b['triple_lower_than_double'] ?? 25) . '" style="width:80px"> <input type="number" name="b_triple_higher" value="' . (int)($b['triple_higher_than_double'] ?? -25) . '" style="width:80px"> <input type="number" name="b_unit_backed" value="' . (int)($b['unit_backed_bonus'] ?? 15) . '" style="width:80px"> <input type="number" name="b_single_boost" value="' . (int)($b['explicit_single_pref_boost'] ?? 200) . '" style="width:80px"></td></tr>';
        echo '</table>';
        submit_button('Save Occupancy Policy', 'primary', 'mad4b_ops_policies_submit');
        echo '</form>';
        echo '<h2>CSV Data Queue Exports</h2><p>';
        foreach (['integrity_cruise_package_level_missing' => 'Cruises Missing Package Levels', 'integrity_tour_rate_accommodation_not_ready' => 'Tour Rates Not Ready', 'integrity_transport_capacity_missing' => 'Transport Missing Capacity', 'integrity_transport_preflight_incomplete' => 'Transport Preflight Incomplete'] as $c => $lbl) {
            echo '<a class="button" style="margin-right:6px" href="' . esc_url(rest_url('mad4b-pricing/v1/ops-readiness-export?code=' . $c)) . '">' . esc_html($lbl) . '</a>';
        }
        echo '</p></div>';
    }

    public static function register_ops_booking_metabox(): void {
        if (!current_user_can('manage_options') && !current_user_can('edit_others_posts')) return;
        add_meta_box(
            'mad4b_ops_booking_card',
            'MAD4B Ops Card (Stages, Occupancy & Fleet)',
            static function (\WP_Post $post): void {
                $card = self::build_ops_booking_card((int)$post->ID, 0);
                echo '<pre style="font-size:11px;white-space:pre-wrap;max-height:220px;overflow:auto">' . esc_html(wp_json_encode($card, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) . '</pre>';
            },
            'tours-and-activities',
            'side',
            'default'
        );
    }

    public static function run_hourly_alert_check(): array {
        $scan = self::scan();
        $high = [];
        foreach ($scan['issues'] as $iss) {
            if (($iss['severity'] ?? '') === 'high') {
                $high[(string)$iss['code']] = (int)($iss['source_evidence']['count'] ?? 0);
            }
        }
        $prev = (array)get_option('mad4b_ops_last_alert_snapshot_v1', []);
        $prev_high = (array)($prev['high'] ?? []);
        $new_high = [];
        foreach ($high as $code => $cnt) {
            if (!isset($prev_high[$code]) || $cnt > (int)$prev_high[$code]) {
                $new_high[$code] = ['prev' => (int)($prev_high[$code] ?? 0), 'now' => $cnt];
            }
        }
        $snap = ['at' => gmdate('c'), 'high' => $high, 'new_high' => $new_high];
        update_option('mad4b_ops_last_alert_snapshot_v1', $snap, false);
        if (!empty($new_high)) {
            do_action('mad4b/ops_readiness/high_alert_detected', $new_high, $scan['summary']);
        }
        return $snap;
    }

    public static function render_ops_dashboard_widget(): void {
        $d = self::ops_readiness_digest();
        $s = $d['summary'];
        $occ_tie = esc_html((string)($d['policies']['occupancy']['tie_breaker'] ?? 'missing'));
        echo '<div style="font-size:12.5px;line-height:1.6">';
        echo '<p><strong>Packages (tours-and-activities):</strong> ' . (int)$s['tours_with_stage_service_modes'] . '/' . (int)$s['tours_package_total'] . ' mapped | Category mismatches: <strong>' . (int)$s['tour_category_mixed_stage_mismatches'] . '</strong></p>';
        echo '<p><strong>Occupancy Policy:</strong> Valid=' . ((int)$s['occupancy_policy_valid'] ? 'YES' : 'NO') . ' | Tie-breaker: <code>' . $occ_tie . '</code> | Triple requires lower price</p>';
        echo '<p><strong>Fleet Policy:</strong> Valid=' . ((int)$s['fleet_policy_valid'] ? 'YES' : 'NO') . ' | Preflight incomplete: <strong>' . (int)$s['transport_preflight_incomplete'] . '</strong> | Missing seats: <strong>' . (int)$s['transport_missing_seat_capacity'] . '</strong></p>';
        echo '<p><strong>Data Queues:</strong> Cruises missing package_levels: <strong>' . (int)$s['cruise_missing_package_levels'] . '</strong> | Tour Rates EN not ready: <strong>' . (int)$s['tour_rates_en_not_ready'] . '</strong></p>';
        echo '<p style="margin-top:8px;color:#475569">REST API: <code>/wp-json/mad4b-pricing/v1/ops-readiness-summary</code></p>';
        echo '</div>';
    }

    private static function make_issue(string $code, string $severity, string $label, int $count, array $sample_ids, array $extra = []): array {
        $blog_id = get_current_blog_id();
        $id = hash('sha256', $blog_id . '|site|0|' . $code);
        return [
            'id' => $id,
            'post_type' => 'site',
            'object_id' => 0,
            'code' => $code,
            'severity' => $severity,
            'label' => substr($label, 0, 240),
            'source' => self::SOURCE,
            'source_evidence' => array_merge([
                'contract' => self::CONTRACT,
                'count' => $count,
                'sample_ids' => array_values(array_slice($sample_ids, 0, 20)),
                'read_only_scan' => true,
            ], $extra),
        ];
    }

    public static function scan(): array {
        global $wpdb;
        self::$issued = [];
        self::$complete = false;

        $issues = [];
        $summary = [
            'contract' => self::CONTRACT,
            'source' => self::SOURCE,
            'cruise_total_en' => 0,
            'cruise_missing_destinations' => 0,
            'cruise_missing_package_levels' => 0,
            'tour_rates_en_not_ready' => 0,
            'transport_missing_seat_capacity' => 0,
            'transport_missing_luggage' => 0,
            'tour_rate_stages_parity_mismatches' => 0,
            'tour_category_mixed_stage_mismatches' => 0,
            'tour_packages_missing_stage_service_modes' => 0,
            'tours_package_total' => 0,
            'tours_with_stage_service_modes' => 0,
            'tour_rates_not_ready_breakdown' => [],
            'transport_preflight_incomplete' => 0,
            'occupancy_policy_valid' => 0,
            'fleet_policy_valid' => 0,
            'tour_rates_missing_package_levels' => 0,
        ];

        // 1. EN published Nile Cruises (resolved dynamically by semantic slug/option)
        $cruise_term_id = (int) apply_filters('mad4b_integrity_alerts_cruise_term_id', (int) get_option('mad4b_nile_cruises_term_id', 0));
        if ($cruise_term_id <= 0 && function_exists('get_term_by')) {
            $cruise_term = get_term_by('slug', 'nile-cruises', 'property-types');
            if ($cruise_term && !is_wp_error($cruise_term)) {
                $cruise_term_id = (int) $cruise_term->term_id;
            }
        }
        $cruise_ids = $cruise_term_id <= 0 ? [] : $wpdb->get_col("
            SELECT DISTINCT p.ID FROM {$wpdb->posts} p
            INNER JOIN {$wpdb->prefix}icl_translations t
                ON t.element_id = p.ID AND t.element_type = 'post_properties' AND t.language_code = 'en'
            INNER JOIN {$wpdb->term_relationships} tr ON tr.object_id = p.ID
            INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
            WHERE p.post_type = 'properties' AND p.post_status = 'publish'
              AND tt.taxonomy = 'property-types' AND tt.term_id = " . (int) $cruise_term_id . "
            ORDER BY p.ID ASC
        ");
        $summary['cruise_total_en'] = count($cruise_ids);

        $no_dest = [];
        $no_pkg = [];
        foreach ($cruise_ids as $cid) {
            $cid = (int)$cid;
            $d = wp_get_object_terms($cid, 'destinations', ['fields' => 'ids']);
            $pk = wp_get_object_terms($cid, 'package_levels', ['fields' => 'ids']);
            if (empty($d) || is_wp_error($d)) {
                $no_dest[] = $cid;
            }
            if (empty($pk) || is_wp_error($pk)) {
                $no_pkg[] = $cid;
            }
        }
        $summary['cruise_missing_destinations'] = count($no_dest);
        $summary['cruise_missing_package_levels'] = count($no_pkg);

        if ($no_dest) {
            $issues[] = self::make_issue(
                'integrity_cruise_destinations_missing',
                'high',
                sprintf('Nile Cruises missing destinations taxonomy: %d of %d EN published', count($no_dest), count($cruise_ids)),
                count($no_dest),
                $no_dest
            );
        }
        if ($no_pkg) {
            $issues[] = self::make_issue(
                'integrity_cruise_package_level_missing',
                'high',
                sprintf('Nile Cruises missing package_levels taxonomy: %d of %d EN published', count($no_pkg), count($cruise_ids)),
                count($no_pkg),
                $no_pkg
            );
        }

        // 2. EN published tour-rates without _accommodation_assignment_status = ready
        $not_ready_ids = array_map('intval', $wpdb->get_col("
            SELECT DISTINCT p.ID FROM {$wpdb->posts} p
            INNER JOIN {$wpdb->prefix}icl_translations t
                ON t.element_id = p.ID AND t.element_type = 'post_tour-rates' AND t.language_code = 'en'
            LEFT JOIN {$wpdb->postmeta} pm
                ON pm.post_id = p.ID AND pm.meta_key = '_accommodation_assignment_status'
            WHERE p.post_type = 'tour-rates' AND p.post_status = 'publish'
              AND (pm.meta_value IS NULL OR pm.meta_value != 'ready')
            ORDER BY p.ID ASC
        "));
        $summary['tour_rates_en_not_ready'] = count($not_ready_ids);
        if ($not_ready_ids) {
            $issues[] = self::make_issue(
                'integrity_tour_rate_accommodation_not_ready',
                'high',
                sprintf('Tour Rates without ready accommodation assignment status: %d EN published', count($not_ready_ids)),
                count($not_ready_ids),
                $not_ready_ids
            );
        }

        // 3. Published transportations missing mad4b_seat_capacity or trans_luggage
        $trans_ids = $wpdb->get_col("
            SELECT ID FROM {$wpdb->posts}
            WHERE post_type = 'transportations' AND post_status = 'publish'
            ORDER BY ID ASC
        ");
        $no_seat = [];
        $no_lug = [];
        foreach ($trans_ids as $tid) {
            $tid = (int)$tid;
            $s = get_post_meta($tid, 'mad4b_seat_capacity', true);
            $l = get_post_meta($tid, 'trans_luggage', true);
            if ($s === '' || $s === false) {
                $no_seat[] = $tid;
            }
            if ($l === '' || $l === false) {
                $no_lug[] = $tid;
            }
        }
        $summary['transport_missing_seat_capacity'] = count($no_seat);
        $summary['transport_missing_luggage'] = count($no_lug);
        $cap_union = array_values(array_unique(array_merge($no_seat, $no_lug)));
        if ($cap_union) {
            $issues[] = self::make_issue(
                'integrity_transport_capacity_missing',
                'medium',
                sprintf('Transportations missing capacity meta (seats: %d, luggage: %d of %d)', count($no_seat), count($no_lug), count($trans_ids)),
                count($cap_union),
                $cap_union,
                ['missing_seat_count' => count($no_seat), 'missing_luggage_count' => count($no_lug)]
            );
        }

        // 4. Translated tour-rates has_multiple_accommodation_stages parity vs EN source
        $mismatch_rows = $wpdb->get_results("
            SELECT tr_p.ID AS tr_id
            FROM {$wpdb->posts} en_p
            INNER JOIN {$wpdb->prefix}icl_translations en_t
                ON en_t.element_id = en_p.ID AND en_t.element_type = 'post_tour-rates' AND en_t.language_code = 'en'
            INNER JOIN {$wpdb->prefix}icl_translations tr_t
                ON tr_t.trid = en_t.trid AND tr_t.element_type = 'post_tour-rates' AND tr_t.language_code != 'en'
            INNER JOIN {$wpdb->posts} tr_p
                ON tr_p.ID = tr_t.element_id AND tr_p.post_status = 'publish'
            LEFT JOIN {$wpdb->postmeta} en_pm
                ON en_pm.post_id = en_p.ID AND en_pm.meta_key = 'has_multiple_accommodation_stages'
            LEFT JOIN {$wpdb->postmeta} tr_pm
                ON tr_pm.post_id = tr_p.ID AND tr_pm.meta_key = 'has_multiple_accommodation_stages'
            WHERE en_p.post_type = 'tour-rates' AND en_p.post_status = 'publish'
              AND COALESCE(en_pm.meta_value, '') != COALESCE(tr_pm.meta_value, '')
            ORDER BY tr_p.ID ASC
        ", ARRAY_A);
        $mismatch_ids = array_map(static fn($r) => (int)$r['tr_id'], (array)$mismatch_rows);
        $summary['tour_rate_stages_parity_mismatches'] = count($mismatch_ids);
        if ($mismatch_ids) {
            $issues[] = self::make_issue(
                'integrity_tour_rate_stages_parity_mismatch',
                'high',
                sprintf('Translated Tour Rates with has_multiple_accommodation_stages parity drift: %d', count($mismatch_ids)),
                count($mismatch_ids),
                $mismatch_ids
            );
        }

        // 4b. Translated tour-rates _booking_experience_stay_stages_v1 presence & payload parity vs EN source
        $stages_meta_rows = $wpdb->get_results("
            SELECT tr_p.ID AS tr_id, en_p.ID AS en_id,
                   COALESCE(en_s.meta_value, '') AS en_stages,
                   COALESCE(tr_s.meta_value, '') AS tr_stages
            FROM {$wpdb->posts} en_p
            INNER JOIN {$wpdb->prefix}icl_translations en_t
                ON en_t.element_id = en_p.ID AND en_t.element_type = 'post_tour-rates' AND en_t.language_code = 'en'
            INNER JOIN {$wpdb->prefix}icl_translations tr_t
                ON tr_t.trid = en_t.trid AND tr_t.element_type = 'post_tour-rates' AND tr_t.language_code != 'en'
            INNER JOIN {$wpdb->posts} tr_p
                ON tr_p.ID = tr_t.element_id AND tr_p.post_status = 'publish'
            LEFT JOIN {$wpdb->postmeta} en_flag
                ON en_flag.post_id = en_p.ID AND en_flag.meta_key = 'has_multiple_accommodation_stages'
            LEFT JOIN {$wpdb->postmeta} tr_flag
                ON tr_flag.post_id = tr_p.ID AND tr_flag.meta_key = 'has_multiple_accommodation_stages'
            LEFT JOIN {$wpdb->postmeta} en_s
                ON en_s.post_id = en_p.ID AND en_s.meta_key = '_booking_experience_stay_stages_v1'
            LEFT JOIN {$wpdb->postmeta} tr_s
                ON tr_s.post_id = tr_p.ID AND tr_s.meta_key = '_booking_experience_stay_stages_v1'
            WHERE en_p.post_type = 'tour-rates' AND en_p.post_status = 'publish'
              AND (COALESCE(en_flag.meta_value, '') = '1' OR COALESCE(tr_flag.meta_value, '') = '1' OR COALESCE(en_s.meta_value, '') != '')
            ORDER BY tr_p.ID ASC
        ", ARRAY_A);
        $stages_meta_mismatch = [];
        foreach ((array)$stages_meta_rows as $sr) {
            if ((string)$sr['tr_stages'] === '' || (string)$sr['en_stages'] !== (string)$sr['tr_stages']) {
                $stages_meta_mismatch[] = (int)$sr['tr_id'];
            }
        }
        $summary['tour_rate_stay_stages_meta_parity_mismatches'] = count($stages_meta_mismatch);
        if ($stages_meta_mismatch) {
            $issues[] = self::make_issue(
                'integrity_tour_rate_stay_stages_meta_parity_mismatch',
                'high',
                sprintf('Translated Tour Rates missing or mismatched _booking_experience_stay_stages_v1 vs EN: %d', count($stages_meta_mismatch)),
                count($stages_meta_mismatch),
                $stages_meta_mismatch
            );
        }

        // 5. Package tours with reconciled stages: category mismatch & missing stage service modes
        $pkg_ids = array_map('intval', $wpdb->get_col("
            SELECT DISTINCT p.ID FROM {$wpdb->posts} p
            INNER JOIN {$wpdb->postmeta} pm
                ON pm.post_id = p.ID AND pm.meta_key = '_mad4b_package_stage_reconciled_structure_v1'
            WHERE p.post_type = 'tours-and-activities' AND p.post_status = 'publish'
            ORDER BY p.ID ASC
        "));
        $cat_mismatch = [];
        $missing_modes = [];
        $summary['tours_package_total'] = count($pkg_ids);
        foreach ($pkg_ids as $tid) {
            $slugs = wp_get_object_terms($tid, 'tour_categories', ['fields' => 'slugs']);
            if (is_wp_error($slugs)) {
                $slugs = [];
            }
            $modes = get_post_meta($tid, '_mad4b_stage_service_modes_v1', true);
            $has_group_stage = false;
            if (is_array($modes) && !empty($modes['stages']) && is_array($modes['stages'])) {
                foreach ($modes['stages'] as $s_key => $s_mode) {
                    if ($s_mode === 'group' || preg_match('/cruise|sleeper_train|train|flight/i', (string)$s_key)) {
                        $has_group_stage = true;
                        break;
                    }
                }
            } else {
                $missing_modes[] = $tid;
                $raw_struct = get_post_meta($tid, '_mad4b_package_stage_reconciled_structure_v1', true);
                if (is_string($raw_struct) && preg_match('/cruise|sleeper_train|train|flight/i', $raw_struct)) {
                    $has_group_stage = true;
                } elseif (is_array($raw_struct) && preg_match('/cruise|sleeper_train|train|flight/i', wp_json_encode($raw_struct))) {
                    $has_group_stage = true;
                }
            }
            if ($has_group_stage && in_array('private-tour', $slugs, true) && !in_array('mixed', $slugs, true)) {
                $cat_mismatch[] = $tid;
            }
        }
        $summary['tour_category_mixed_stage_mismatches'] = count($cat_mismatch);
        $summary['tour_packages_missing_stage_service_modes'] = count($missing_modes);
        $summary['tours_with_stage_service_modes'] = count($pkg_ids) - count($missing_modes);

        if ($cat_mismatch) {
            $issues[] = self::make_issue(
                'integrity_tour_category_mixed_stage_mismatch',
                'high',
                sprintf('Private-tagged package tours with group stages missing mixed category: %d of %d', count($cat_mismatch), count($pkg_ids)),
                count($cat_mismatch),
                $cat_mismatch
            );
        }
        if ($missing_modes) {
            $issues[] = self::make_issue(
                'integrity_tour_package_missing_stage_service_modes',
                'medium',
                sprintf('Package tours missing _mad4b_stage_service_modes_v1: %d of %d', count($missing_modes), count($pkg_ids)),
                count($missing_modes),
                $missing_modes
            );
        }

        // 6. Verify DB-driven weighted occupancy priority policy (tie_breaker=double, triple requires lower price)
        $occ_policy = get_option('mad4b_occupancy_priority_policy_v1', null);
        $occ_valid = is_array($occ_policy)
            && ($occ_policy['tie_breaker'] ?? '') === 'double'
            && !empty($occ_policy['shared_triple_requires_lower_price']);
        $summary['occupancy_policy_valid'] = $occ_valid ? 1 : 0;

        // P1: verify fleet sizing policy option exists
        $fleet_policy = get_option('mad4b_fleet_sizing_policy_v1', null);
        $summary['fleet_policy_valid'] = (is_array($fleet_policy) && !empty($fleet_policy['package_vehicle_order'])) ? 1 : 0;

        // P3: root-cause status breakdown for not-ready EN tour-rates
        if ($not_ready_ids) {
            $bd_rows = $wpdb->get_results("
                SELECT COALESCE(NULLIF(pm.meta_value, ''), '(empty)') AS st, COUNT(DISTINCT p.ID) AS cnt
                FROM {$wpdb->posts} p
                INNER JOIN {$wpdb->prefix}icl_translations t
                    ON t.element_id = p.ID AND t.element_type = 'post_tour-rates' AND t.language_code = 'en'
                LEFT JOIN {$wpdb->postmeta} pm
                    ON pm.post_id = p.ID AND pm.meta_key = '_accommodation_assignment_status'
                WHERE p.post_type = 'tour-rates' AND p.post_status = 'publish'
                  AND (pm.meta_value IS NULL OR pm.meta_value != 'ready')
                GROUP BY st
            ", ARRAY_A);
            $bd = [];
            foreach ((array)$bd_rows as $br) {
                $bd[(string)$br['st']] = (int)$br['cnt'];
            }
            $summary['tour_rates_not_ready_breakdown'] = $bd;
        }

        // P4: transportations preflight gate (missing vehicle_types, package_levels, or destinations)
        $tr_preflight_incomplete = [];
        foreach ($trans_ids as $tid) {
            $tid = (int)$tid;
            $vts = wp_get_object_terms($tid, 'transport-vehicle-types', ['fields' => 'ids']);
            $pks = wp_get_object_terms($tid, 'package_levels', ['fields' => 'ids']);
            $dsts = wp_get_object_terms($tid, 'destinations', ['fields' => 'ids']);
            if (empty($vts) || is_wp_error($vts) || empty($pks) || is_wp_error($pks) || empty($dsts) || is_wp_error($dsts)) {
                $tr_preflight_incomplete[] = $tid;
            }
        }
        $summary['transport_preflight_incomplete'] = count($tr_preflight_incomplete);
        if ($tr_preflight_incomplete) {
            $issues[] = self::make_issue(
                'integrity_transport_preflight_incomplete',
                'medium',
                sprintf('Published transportations missing core taxonomy bindings (vehicle_types/package_levels/destinations): %d of %d', count($tr_preflight_incomplete), count($trans_ids)),
                count($tr_preflight_incomplete),
                $tr_preflight_incomplete
            );
        }
        if (!$occ_valid) {
            $issues[] = self::make_issue(
                'integrity_occupancy_priority_policy_missing',
                'medium',
                'Weighted occupancy priority policy missing or invalid (expected tie_breaker=double, shared_triple_requires_lower_price=true)',
                1,
                []
            );
        }

        // P5: EN published tour-rates missing package_levels taxonomy
        $tr_no_pkg_ids = array_map('intval', $wpdb->get_col("
            SELECT p.ID FROM {$wpdb->posts} p
            INNER JOIN {$wpdb->prefix}icl_translations t
                ON t.element_id = p.ID AND t.element_type = 'post_tour-rates' AND t.language_code = 'en'
            WHERE p.post_type = 'tour-rates' AND p.post_status = 'publish'
              AND NOT EXISTS (
                  SELECT 1 FROM {$wpdb->term_relationships} tr
                  INNER JOIN {$wpdb->term_taxonomy} tt
                      ON tt.term_taxonomy_id = tr.term_taxonomy_id AND tt.taxonomy = 'package_levels'
                  WHERE tr.object_id = p.ID
              )
            ORDER BY p.ID ASC
        "));
        $summary['tour_rates_missing_package_levels'] = count($tr_no_pkg_ids);
        if ($tr_no_pkg_ids) {
            $issues[] = self::make_issue(
                'integrity_tour_rate_package_level_missing',
                'medium',
                sprintf('EN published Tour Rates missing package_levels taxonomy: %d', count($tr_no_pkg_ids)),
                count($tr_no_pkg_ids),
                $tr_no_pkg_ids
            );
        }

        // P6: enforce mutually exclusive rate generation mode (essential XOR advanced_schedule)
        $mixed_mode_tours = array_map('intval', $wpdb->get_col("
            SELECT CAST(pm_t.meta_value AS UNSIGNED) AS tour_id
            FROM {$wpdb->posts} p
            INNER JOIN {$wpdb->postmeta} pm_t ON pm_t.post_id = p.ID AND pm_t.meta_key = 'related_tour_id'
            INNER JOIN {$wpdb->postmeta} pm_m ON pm_m.post_id = p.ID AND pm_m.meta_key = '_mad4b_rate_generation_mode'
            WHERE p.post_type = 'tour-rates' AND p.post_status = 'publish'
              AND pm_m.meta_value IN ('essential', 'advanced_schedule')
            GROUP BY tour_id
            HAVING COUNT(DISTINCT pm_m.meta_value) > 1
            ORDER BY tour_id ASC
        "));
        $rm_policy = get_option('mad4b_rate_mode_policy_v1', null);
        $summary['rate_mode_policy_valid'] = (is_array($rm_policy) && !empty($rm_policy['enforce_mutually_exclusive'])) ? 1 : 0;
        $summary['mixed_rate_mode_tours'] = count($mixed_mode_tours);
        if ($mixed_mode_tours) {
            $issues[] = self::make_issue(
                'integrity_tour_rate_mode_mixed',
                'high',
                sprintf('Published tours mixing essential and advanced_schedule rates simultaneously: %d', count($mixed_mode_tours)),
                count($mixed_mode_tours),
                $mixed_mode_tours
            );
        }

        // P7: Universal package_levels price-tie detection (not cruise-only) — uses season taxonomy + program + price + has_properties
        $parity_pol = get_option('mad4b_package_tier_parity_policy_v1', []);
        $tier_ranks = (is_array($parity_pol) && !empty($parity_pol['tier_rank']) && is_array($parity_pol['tier_rank']))
            ? $parity_pol['tier_rank']
            : ['silver-package' => 10, 'gold-package' => 20, 'platinum-package' => 30, 'diamond-package' => 40];
        $tr_all = $wpdb->get_results("
            SELECT p.ID,
                   pm_t.meta_value AS tour_id,
                   COALESCE(pm_p.meta_value, '') AS prog_id,
                   COALESCE(pm_pk.meta_value, '') AS pkg_meta,
                   COALESCE(pm_sgl.meta_value, '0') AS sgl,
                   COALESCE(pm_dbl.meta_value, '0') AS dbl,
                   COALESCE(pm_trp.meta_value, '0') AS trp,
                   COALESCE(pm_hp.meta_value, '0') AS has_props
            FROM {$wpdb->posts} p
            INNER JOIN {$wpdb->postmeta} pm_t ON pm_t.post_id = p.ID AND pm_t.meta_key = 'related_tour_id'
            LEFT JOIN {$wpdb->postmeta} pm_p ON pm_p.post_id = p.ID AND pm_p.meta_key = 'related_program_term_id'
            LEFT JOIN {$wpdb->postmeta} pm_pk ON pm_pk.post_id = p.ID AND pm_pk.meta_key = 'related_package_term_id'
            LEFT JOIN {$wpdb->postmeta} pm_sgl ON pm_sgl.post_id = p.ID AND pm_sgl.meta_key = 'single_price'
            LEFT JOIN {$wpdb->postmeta} pm_dbl ON pm_dbl.post_id = p.ID AND pm_dbl.meta_key = 'double_price'
            LEFT JOIN {$wpdb->postmeta} pm_trp ON pm_trp.post_id = p.ID AND pm_trp.meta_key = 'triple_price'
            LEFT JOIN {$wpdb->postmeta} pm_hp ON pm_hp.post_id = p.ID AND pm_hp.meta_key = 'has_properties'
            WHERE p.post_type = 'tour-rates' AND p.post_status = 'publish'
            ORDER BY CAST(pm_t.meta_value AS UNSIGNED), p.ID
        ", ARRAY_A);
        $tie_groups = [];
        foreach ((array) $tr_all as $r) {
            $rid = (int) $r['ID'];
            $s_terms = wp_get_object_terms($rid, 'season', ['fields' => 'slugs']);
            $season_key = (!is_wp_error($s_terms) && !empty($s_terms)) ? implode(',', $s_terms) : 'none';
            $p_terms = wp_get_object_terms($rid, 'package_levels', ['fields' => 'slugs']);
            $pkg_slug = (!is_wp_error($p_terms) && !empty($p_terms)) ? (string) $p_terms[0] : '';
            if ($pkg_slug === '' && $r['pkg_meta'] !== '') {
                $tk = get_term((int) $r['pkg_meta'], 'package_levels');
                if ($tk && !is_wp_error($tk)) { $pkg_slug = (string) $tk->slug; }
            }
            if ($pkg_slug === '') { continue; }
            $rk = (int) ($tier_ranks[$pkg_slug] ?? 99);
            $rp_raw = get_post_meta($rid, 'related_properties_id', true);
            $rp_ids = [];
            if (is_array($rp_raw)) {
                $rp_ids = array_values(array_unique(array_filter(array_map('intval', $rp_raw), static fn($v) => $v > 0)));
            } elseif (is_numeric($rp_raw) && (int) $rp_raw > 0) {
                $rp_ids = [(int) $rp_raw];
            }
            sort($rp_ids, SORT_NUMERIC);
            $props_sig = !empty($rp_ids) ? implode(',', $rp_ids) : ('has:' . $r['has_props']);
            $gkey = $r['tour_id'] . '|' . $season_key . '|' . $r['prog_id'] . '|' . $r['sgl'] . '|' . $r['dbl'] . '|' . $r['trp'] . '|' . $props_sig;
            $tie_groups[$gkey][] = ['id' => $rid, 'tour_id' => (int) $r['tour_id'], 'pkg' => $pkg_slug, 'rank' => $rk];
        }
        $suppressed_higher_tier_ids = [];
        foreach ($tie_groups as $items) {
            $unique_pkgs = array_unique(array_column($items, 'pkg'));
            if (count($unique_pkgs) < 2) { continue; }
            usort($items, static fn($a, $b) => $a['rank'] <=> $b['rank']);
            $min_rank = $items[0]['rank'];
            foreach ($items as $it) {
                if ($it['rank'] > $min_rank) {
                    $suppressed_higher_tier_ids[] = (int) $it['id'];
                }
            }
        }
        $suppressed_higher_tier_ids = array_values(array_unique($suppressed_higher_tier_ids));
        $summary['package_tier_price_tie_suppressed_ids'] = count($suppressed_higher_tier_ids);
        if ($suppressed_higher_tier_ids) {
            $issues[] = self::make_issue(
                'integrity_tour_rate_package_price_tie',
                'high',
                sprintf('Published Tour Rates where higher package_levels tier matches lower tier price with no property/service diff (enrichment task required): %d', count($suppressed_higher_tier_ids)),
                count($suppressed_higher_tier_ids),
                $suppressed_higher_tier_ids
            );
        }

        // P8: Web-research & enrichment task queue for published cruise_tour posts missing cabin `units`
        $cruise_tour_ids = array_map('intval', (array) $wpdb->get_col("
            SELECT DISTINCT p.ID FROM {$wpdb->posts} p
            INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = 'tour_mode' AND pm.meta_value = 'cruise_tour'
            WHERE p.post_type = 'tours-and-activities' AND p.post_status = 'publish'
            ORDER BY p.ID ASC
        "));
        $cruises_missing_units = [];
        foreach ($cruise_tour_ids as $cid) {
            $prop_id = class_exists('MAD4B_Nile_Board_Property_Inheritance_V1', false)
                ? (int) MAD4B_Nile_Board_Property_Inheritance_V1::property($cid)
                : absint(get_post_meta($cid, 'related_property_id', true));
            if ($prop_id <= 0) {
                $cruises_missing_units[] = $cid;
                continue;
            }
            $u_cnt = (int) $wpdb->get_var($wpdb->prepare("
                SELECT COUNT(DISTINCT p.ID) FROM {$wpdb->posts} p
                LEFT JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = 'related_property_id'
                WHERE p.post_type = 'units' AND p.post_status = 'publish'
                  AND (p.post_parent = %d OR pm.meta_value = %d)
            ", $prop_id, $prop_id));
            if ($u_cnt === 0) {
                $cruises_missing_units[] = $cid;
            }
        }
        $summary['cruises_missing_cabin_units_enrichment'] = count($cruises_missing_units);
        if ($cruises_missing_units) {
            $issues[] = self::make_issue(
                'integrity_cruise_property_units_missing',
                'medium',
                sprintf('Published cruise_tour posts missing linked vessel property cabin units (queued for web research & enrichment): %d', count($cruises_missing_units)),
                count($cruises_missing_units),
                $cruises_missing_units
            );
        }

                foreach ($issues as $row) {
            self::$issued[$row['id']] = $row;
        }
        self::$complete = true;

        return [
            'complete' => true,
            'summary' => $summary,
            'issues' => $issues,
        ];
    }

    public static function external_issues($previous, $cfg = null) {
        if (!is_array($previous)) {
            return $previous;
        }
        $scan = self::scan();
        if (empty($scan['complete'])) {
            return $previous;
        }
        return array_merge($previous, $scan['issues']);
    }

    public static function admissible(array $row): bool {
        if (!self::$complete) {
            return false;
        }
        $key = (string)($row['id'] ?? '');
        if (!isset(self::$issued[$key])) {
            return false;
        }
        return $row === self::$issued[$key]
            && in_array((string)($row['code'] ?? ''), self::CODES, true);
    }
}
MAD4B_Accommodation_Transport_Integrity_Alerts_V1::boot();
}
