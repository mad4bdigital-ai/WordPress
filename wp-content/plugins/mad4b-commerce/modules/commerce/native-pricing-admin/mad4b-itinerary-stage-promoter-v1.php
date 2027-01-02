<?php
/**
 * Plugin Name: MAD4B Itinerary Stage Promoter
 * Description: Safe dry-run/apply promotion tool bridging structured itinerary_item overnight stages to tour-rates _booking_experience_stay_stages_v1 with WPML trid sync and fail-closed rollback.
 * Version: 1.0.0
 */
defined('ABSPATH') || exit;

if (!class_exists('MAD4B_Itinerary_Stage_Promoter_V1', false)) {
final class MAD4B_Itinerary_Stage_Promoter_V1 {
    public const CONTRACT = 'mad4b.itinerary-stage-promoter.v1';

    public static function boot(): void {
        add_action('rest_api_init', [self::class, 'register_rest']);
    }

    public static function register_rest(): void {
        register_rest_route('mad4b-pricing/v1', '/ops/itinerary-stage-promoter/preview', [
            'methods' => 'POST',
            'permission_callback' => static fn() => current_user_can('manage_options'),
            'callback' => static function (\WP_REST_Request $req) {
                $tour_id = absint($req->get_param('tour_id'));
                $res = self::promote($tour_id, 'dry-run');
                return is_wp_error($res) ? $res : rest_ensure_response($res);
            },
        ]);
        register_rest_route('mad4b-pricing/v1', '/ops/itinerary-stage-promoter/apply', [
            'methods' => 'POST',
            'permission_callback' => static fn() => current_user_can('manage_options'),
            'callback' => static function (\WP_REST_Request $req) {
                $tour_id = absint($req->get_param('tour_id'));
                $res = self::promote($tour_id, 'apply');
                return is_wp_error($res) ? $res : rest_ensure_response($res);
            },
        ]);
    }

    public static function promote(int $tour_id, string $mode = 'dry-run') {
        if (!in_array($mode, ['dry-run', 'apply'], true)) {
            return new \WP_Error('promoter_invalid_mode', 'Mode must be dry-run or apply');
        }
        if ($tour_id < 1 || get_post_type($tour_id) !== 'tours-and-activities') {
            return new \WP_Error('promoter_invalid_tour', 'Invalid tour ID');
        }
        if (!class_exists('MAD4B_Itinerary_Overnight_Source_V1', false)) {
            return new \WP_Error('promoter_source_missing', 'MAD4B_Itinerary_Overnight_Source_V1 unavailable');
        }

        $canonical = MAD4B_Itinerary_Overnight_Source_V1::canonical($tour_id);
        $rec = MAD4B_Itinerary_Overnight_Source_V1::reconcile($canonical, 'read');
        if (is_wp_error($rec)) {
            return $rec;
        }
        $proj = $rec['projection'] ?? [];
        $spans = (array)($proj['stages'] ?? []);
        if (count($spans) < 2) {
            return [
                'contract' => self::CONTRACT,
                'tour_id' => $canonical,
                'mode' => $mode,
                'recommended_layout' => count($spans) === 1
                    ? (($spans[0]['lodging_kind'] ?? '') === 'cruise' ? 'single_cruise' : 'single_hotel')
                    : 'unknown',
                'eligible_for_multi_stage' => false,
                'stage_count' => count($spans),
                'blockers' => ['less_than_two_stages'],
                'applied' => false,
            ];
        }

        $plan = get_post_meta($canonical, MAD4B_Itinerary_Overnight_Source_V1::PLAN, true);
        $plan_stages = [];
        if (is_array($plan) && !empty($plan['stages'])) {
            foreach ((array)$plan['stages'] as $ps) {
                if (is_array($ps) && !empty($ps['stage_key'])) {
                    $plan_stages[(string)$ps['stage_key']] = $ps;
                }
            }
        }

        $rate_ids = array_map('intval', get_posts([
            'post_type' => 'tour-rates',
            'post_status' => 'publish',
            'posts_per_page' => 100,
            'fields' => 'ids',
            'orderby' => 'ID',
            'order' => 'ASC',
            'suppress_filters' => true,
            'meta_query' => [['key' => 'related_tour_id', 'value' => (string)$canonical]],
        ]));

        if (!$rate_ids) {
            return [
                'contract' => self::CONTRACT,
                'tour_id' => $canonical,
                'mode' => $mode,
                'eligible_for_multi_stage' => false,
                'blockers' => ['no_published_tour_rates'],
                'applied' => false,
            ];
        }

        $rate_reports = [];
        $global_blockers = [];
        $snapshots = [];

        foreach ($rate_ids as $rid) {
            $tier = (int)get_post_meta($rid, 'related_package_term_id', true);
            $cruise_ids = array_values(array_unique(array_filter(array_map('intval', (array)get_post_meta($rid, '_mad4b_cruise_stage_property_ids_v1', true)))));
            $rel_props = array_values(array_unique(array_filter(array_map('intval', (array)get_post_meta($rid, 'related_properties_id', true)))));
            $existing_stages_raw = get_post_meta($rid, '_booking_experience_stay_stages_v1', true);
            $existing_stages = is_array($existing_stages_raw) ? $existing_stages_raw : [];
            $existing_by_key = [];
            $existing_by_offset = [];
            foreach ($existing_stages as $es) {
                if (!is_array($es)) { continue; }
                $ek = (string)($es['key'] ?? '');
                if ($ek !== '') { $existing_by_key[$ek] = $es; }
                $eo = (int)($es['day_offset'] ?? -1);
                if ($eo >= 0) { $existing_by_offset[$eo] = $es; }
            }
            $built = [];
            $rate_blockers = [];

            foreach ($spans as $span) {
                $skey = (string)$span['stage_key'];
                $kind = (string)$span['lodging_kind'];
                $dest = (string)$span['destination_key'];
                $nights = (int)$span['nights'];
                $offset = (int)$span['day_offset'];
                $ps = $plan_stages[$skey] ?? [];
                $board = strtoupper((string)($span['board'] ?? ($ps['board'] ?? ($kind === 'cruise' ? 'FB' : ($kind === 'sleeper_train' ? 'HB' : 'BB')))));
                $label = sprintf('%s · %dN%s', ucwords(str_replace('_', ' ', $dest)), $nights, $board !== '' ? " ($board)" : '');

                $props = [];
                $transports = [];
                if ($kind === 'sleeper_train') {
                    $tid = (int)($span['transport_id'] ?? 0);
                    if ($tid > 0 && get_post_type($tid) === 'transportations' && get_post_status($tid) === 'publish') {
                        $transports = [$tid];
                    } else {
                        $es = $existing_by_key[$skey] ?? ($existing_by_offset[$offset] ?? null);
                        if (is_array($es) && !empty($es['transport_ids'])) {
                            foreach (array_unique(array_filter(array_map('intval', (array)$es['transport_ids']))) as $etid) {
                                if ($etid > 0 && get_post_type($etid) === 'transportations' && get_post_status($etid) === 'publish') {
                                    $transports[] = $etid;
                                }
                            }
                        }
                        if (!$transports) {
                            $rate_blockers[] = "missing_transport_id:$skey";
                        }
                    }
                } elseif ($kind === 'cruise') {
                    $props = $cruise_ids;
                    if (!$props && isset($ps['hotel_alternatives_or_by_tier'][$tier])) {
                        $props = array_values(array_filter(array_map('intval', (array)$ps['hotel_alternatives_or_by_tier'][$tier])));
                    }
                    if (!$props) {
                        $rate_blockers[] = "missing_cruise_candidates:$skey";
                    }
                } else {
                    if (isset($ps['hotel_alternatives_or_by_tier'][$tier]) && !empty($ps['hotel_alternatives_or_by_tier'][$tier])) {
                        $props = array_values(array_filter(array_map('intval', (array)$ps['hotel_alternatives_or_by_tier'][$tier])));
                    } elseif (!empty($rel_props) && !empty($ps['candidate_property_ids_confirmed'])) {
                        $props = $rel_props;
                    } else {
                        $es = $existing_by_key[$skey] ?? ($existing_by_offset[$offset] ?? null);
                        if (is_array($es) && !empty($es['properties'])) {
                            foreach (array_unique(array_filter(array_map('intval', (array)$es['properties']))) as $epid) {
                                if ($epid > 0 && get_post_type($epid) === 'properties' && get_post_status($epid) === 'publish') {
                                    $props[] = $epid;
                                }
                            }
                        }
                    }
                    if (!$props) {
                        $rate_blockers[] = "missing_hotel_candidates:$skey";
                    }
                }

                $built[] = [
                    'key' => $skey,
                    'label' => $label,
                    'day_offset' => $offset,
                    'nights' => $nights,
                    'traveler_group' => 'all',
                    'destination_term_id' => absint($ps['destination_term_id'] ?? 0),
                    'properties' => $props,
                    'price_policy' => 'included',
                    'transport_ids' => $transports,
                ];
            }

            if ($rate_blockers) {
                $global_blockers[$rid] = $rate_blockers;
            }
            $rate_reports[$rid] = [
                'rate_id' => $rid,
                'tier_id' => $tier,
                'stage_count' => count($built),
                'blockers' => $rate_blockers,
                'stages' => $built,
            ];
        }

        $ready = empty($global_blockers);
        $applied = false;
        $synced_translations = [];

        if ($mode === 'apply' && $ready) {
            foreach ($rate_reports as $rid => $rep) {
                $snapshots[$rid] = [
                    'flag' => get_post_meta($rid, 'has_multiple_accommodation_stages', true),
                    'stages' => get_post_meta($rid, '_booking_experience_stay_stages_v1', true),
                ];
                update_post_meta($rid, 'has_multiple_accommodation_stages', '1');
                update_post_meta($rid, '_booking_experience_stay_stages_v1', $rep['stages']);

                if (function_exists('BookingExperience\\tour_stay_rate_plan')) {
                    $chk = \BookingExperience\tour_stay_rate_plan($rid);
                    if (is_wp_error($chk) || ($chk['mode'] ?? '') !== 'multi_stage') {
                        // Fail-closed rollback for all modified rates
                        foreach ($snapshots as $sRid => $snap) {
                            update_post_meta($sRid, 'has_multiple_accommodation_stages', $snap['flag']);
                            update_post_meta($sRid, '_booking_experience_stay_stages_v1', $snap['stages']);
                        }
                        return new \WP_Error(
                            'promoter_validation_failed_rolled_back',
                            sprintf('Rate %d failed validation (%s); rolled back.', $rid, is_wp_error($chk) ? $chk->get_error_code() : ($chk['mode'] ?? 'unknown'))
                        );
                    }
                }

                // Sync WPML translations for this rate
                $trid = apply_filters('wpml_element_trid', null, $rid, 'post_tour-rates');
                $translations = $trid ? apply_filters('wpml_get_element_translations', null, $trid, 'post_tour-rates') : [];
                foreach ((array)$translations as $lang => $tObj) {
                    $trRid = (int)($tObj->element_id ?? 0);
                    if (!$trRid || $trRid === $rid) continue;
                    update_post_meta($trRid, 'has_multiple_accommodation_stages', '1');
                    update_post_meta($trRid, '_booking_experience_stay_stages_v1', $rep['stages']);
                    $synced_translations[] = ['lang' => $lang, 'rate_id' => $trRid, 'from_rate_id' => $rid];
                }
            }
            $applied = true;
        }

        return [
            'contract' => self::CONTRACT,
            'tour_id' => $canonical,
            'tour_title' => get_the_title($canonical),
            'mode' => $mode,
            'recommended_layout' => 'multi_stage',
            'eligible_for_multi_stage' => $ready,
            'stage_count' => count($spans),
            'rate_count' => count($rate_reports),
            'blockers' => $global_blockers,
            'applied' => $applied,
            'synced_translations_count' => count($synced_translations),
            'rates' => $mode === 'dry-run' ? array_values($rate_reports) : [],
        ];
    }
}
add_action('plugins_loaded', [MAD4B_Itinerary_Stage_Promoter_V1::class, 'boot'], 30);
}
