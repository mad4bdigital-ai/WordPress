<?php
/**
 * First-party, read-only tour card data integrity scanner for MAD4B Content Readiness Alerts.
 * Detects missing destinations, unpublished destination terms used by published tours,
 * missing duration-options, missing start_price, and JetEngine terms-query taxonomy drift.
 * Zero writes on GET or bootstrap; site-neutral and PHP 7.4+ compatible.
 */
defined('ABSPATH') || exit;

final class MAD4B_SCP_Tour_Card_Integrity {
    const CONTRACT = 'mad4b.tour-card-integrity-discovery.v1';
    const MAX_TOURS = 3000;
    const CODES = array(
        'tour_card_destinations_missing',
        'tour_card_destination_unpublished',
        'tour_card_duration_missing',
        'tour_card_price_missing',
        'tour_card_query_taxonomy_drift',
    );

    private static function issue($type, $id, $code, $severity, $label, array $evidence = array()) {
        $blog_id = function_exists('get_current_blog_id') ? (int) get_current_blog_id() : 1;
        return array(
            'id'              => hash('sha256', $blog_id . '|' . $type . '|' . (int) $id . '|' . $code),
            'post_type'       => (string) $type,
            'object_id'       => (int) $id,
            'code'            => (string) $code,
            'severity'        => (string) $severity,
            'label'           => (string) $label,
            'source_evidence' => array_slice($evidence, 0, 8, true),
        );
    }

    private static function decode_query_args($raw) {
        if (is_array($raw)) {
            return $raw;
        }
        if (!is_string($raw) || trim($raw) === '') {
            return array();
        }
        $json = json_decode($raw, true);
        if (is_array($json)) {
            return $json;
        }
        if (function_exists('maybe_unserialize')) {
            $unser = @maybe_unserialize($raw);
            if (is_array($unser)) {
                return $unser;
            }
        }
        return array();
    }

    public static function discover(array $cfg = array()) {
        $counts = array(
            'scanned_tours'               => 0,
            'destinations_missing'        => 0,
            'destination_unpublished'     => 0,
            'duration_missing'            => 0,
            'price_missing'               => 0,
            'query_taxonomy_drift'        => 0,
        );
        if (!function_exists('get_posts') || !function_exists('get_post_meta')) {
            return array(
                'contract' => self::CONTRACT,
                'complete' => false,
                'issues'   => array(),
                'counts'   => $counts,
                'reason'   => 'wordpress_post_api_unavailable',
            );
        }
        if (function_exists('post_type_exists') && !post_type_exists('tours-and-activities')) {
            return array(
                'contract' => self::CONTRACT,
                'complete' => true,
                'issues'   => array(),
                'counts'   => $counts,
                'reason'   => 'tours_post_type_not_registered',
            );
        }

        $ids = get_posts(array(
            'post_type'        => 'tours-and-activities',
            'post_status'      => 'publish',
            'posts_per_page'   => self::MAX_TOURS + 1,
            'fields'           => 'ids',
            'no_found_rows'    => true,
            'orderby'          => 'ID',
            'order'            => 'ASC',
            'suppress_filters' => true,
        ));
        if (function_exists('is_wp_error') && is_wp_error($ids)) {
            return array(
                'contract' => self::CONTRACT,
                'complete' => false,
                'issues'   => array(),
                'counts'   => $counts,
                'reason'   => 'tour_inventory_wp_error',
            );
        }
        if (!is_array($ids)) {
            return array(
                'contract' => self::CONTRACT,
                'complete' => false,
                'issues'   => array(),
                'counts'   => $counts,
                'reason'   => 'tour_inventory_unavailable',
            );
        }
        if (count($ids) > self::MAX_TOURS) {
            return array(
                'contract' => self::CONTRACT,
                'complete' => false,
                'issues'   => array(),
                'counts'   => $counts,
                'reason'   => 'tour_inventory_cap_exceeded',
            );
        }

        $has_dest_tax = !function_exists('taxonomy_exists') || taxonomy_exists('destinations');
        $has_dur_tax  = !function_exists('taxonomy_exists') || taxonomy_exists('duration-options');
        $issues = array();
        $unpub_term_tours = array();
        $term_pub_cache = array();

        foreach ($ids as $raw_id) {
            $tid = (int) $raw_id;
            if ($tid < 1) {
                continue;
            }
            $counts['scanned_tours']++;

            if ($has_dest_tax && function_exists('wp_get_object_terms')) {
                $dests = wp_get_object_terms($tid, 'destinations', array('fields' => 'ids'));
                if (!is_array($dests) || empty($dests)) {
                    $counts['destinations_missing']++;
                    $issues[] = self::issue(
                        'tours-and-activities',
                        $tid,
                        'tour_card_destinations_missing',
                        'high',
                        'Published tour #' . $tid . ' has no destinations terms assigned (tour card location renders empty).',
                        array('taxonomy' => 'destinations')
                    );
                } elseif (function_exists('get_term_meta')) {
                    foreach ($dests as $term_id) {
                        $term_id = (int) $term_id;
                        if ($term_id < 1) {
                            continue;
                        }
                        if (!array_key_exists($term_id, $term_pub_cache)) {
                            $term_pub_cache[$term_id] = (string) get_term_meta($term_id, 'destination_public_status', true);
                        }
                        if ($term_pub_cache[$term_id] !== '1') {
                            if (!isset($unpub_term_tours[$term_id])) {
                                $unpub_term_tours[$term_id] = array();
                            }
                            $unpub_term_tours[$term_id][] = $tid;
                        }
                    }
                }
            }

            if ($has_dur_tax && function_exists('wp_get_object_terms')) {
                $durs = wp_get_object_terms($tid, 'duration-options', array('fields' => 'ids'));
                if (!is_array($durs) || empty($durs)) {
                    $counts['duration_missing']++;
                    $issues[] = self::issue(
                        'tours-and-activities',
                        $tid,
                        'tour_card_duration_missing',
                        'medium',
                        'Published tour #' . $tid . ' has no duration-options term assigned (tour card duration renders empty).',
                        array('taxonomy' => 'duration-options')
                    );
                }
            }

            $price = trim((string) get_post_meta($tid, 'start_price', true));
            if ($price === '' || !is_numeric($price) || (float) $price <= 0.0) {
                $counts['price_missing']++;
                $issues[] = self::issue(
                    'tours-and-activities',
                    $tid,
                    'tour_card_price_missing',
                    'medium',
                    'Published tour #' . $tid . ' has no positive start_price meta (tour card falls back to Price on request).',
                    array('meta_key' => 'start_price', 'value' => $price)
                );
            }
        }

        ksort($unpub_term_tours);
        foreach ($unpub_term_tours as $term_id => $tour_ids) {
            $counts['destination_unpublished']++;
            $issues[] = self::issue(
                'destinations',
                $term_id,
                'tour_card_destination_unpublished',
                'high',
                'Destination term #' . $term_id . ' is used by ' . count($tour_ids) . ' published tour(s) but destination_public_status != 1 (causes "No data was found" on cards).',
                array(
                    'term_id'            => (int) $term_id,
                    'affected_tours'     => count($tour_ids),
                    'sample_tour_ids'    => array_slice($tour_ids, 0, 5),
                    'public_status_seen' => isset($term_pub_cache[$term_id]) ? $term_pub_cache[$term_id] : '',
                )
            );
        }

        // JetEngine terms-query taxonomy drift (e.g. stray durations taxonomy in tour_related_gov).
        global $wpdb;
        if (isset($wpdb) && is_object($wpdb) && !empty($wpdb->prefix) && method_exists($wpdb, 'get_results')) {
            $tbl = $wpdb->prefix . 'jet_post_types';
            $exists = method_exists($wpdb, 'get_var') ? $wpdb->get_var("SHOW TABLES LIKE '" . esc_sql($tbl) . "'") : $tbl;
            if ($exists === $tbl) {
                $rows = $wpdb->get_results("SELECT id, slug, args FROM {$tbl} WHERE status = 'query'");
                if (is_array($rows)) {
                    foreach ($rows as $row) {
                        $qid = isset($row->id) ? (int) $row->id : 0;
                        if ($qid < 1) {
                            continue;
                        }
                        $args = self::decode_query_args(isset($row->args) ? $row->args : '');
                        $qtype = isset($args['query_type']) ? (string) $args['query_type'] : '';
                        if ($qtype !== 'terms') {
                            continue;
                        }
                        $taxes = array();
                        if (isset($args['terms']['taxonomy']) && is_array($args['terms']['taxonomy'])) {
                            $taxes = array_values(array_filter(array_map('strval', $args['terms']['taxonomy'])));
                        } elseif (isset($args['taxonomy']) && is_array($args['taxonomy'])) {
                            $taxes = array_values(array_filter(array_map('strval', $args['taxonomy'])));
                        }
                        if (in_array('destinations', $taxes, true) && count($taxes) > 1) {
                            $stray = array_values(array_diff($taxes, array('destinations')));
                            $counts['query_taxonomy_drift']++;
                            $slug = isset($row->slug) ? (string) $row->slug : '';
                            $issues[] = self::issue(
                                'jet_engine_query',
                                $qid,
                                'tour_card_query_taxonomy_drift',
                                'high',
                                'JetEngine terms query #' . $qid . ($slug !== '' ? ' (' . $slug . ')' : '') . ' mixes stray taxonomy [' . implode(', ', $stray) . '] with destinations.',
                                array('query_id' => $qid, 'slug' => $slug, 'taxonomies' => $taxes, 'stray' => $stray)
                            );
                        }
                    }
                }
            }
        }

        return array(
            'contract' => self::CONTRACT,
            'complete' => true,
            'issues'   => $issues,
            'counts'   => $counts,
            'reason'   => '',
        );
    }
}
