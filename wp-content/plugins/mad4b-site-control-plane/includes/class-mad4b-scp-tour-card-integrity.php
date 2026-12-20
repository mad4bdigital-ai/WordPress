<?php
/**
 * First-party, read-only catalog card data integrity scanner for MAD4B Content Readiness Alerts.
 * Site-neutral: discovers active catalog post types dynamically from registered taxonomies
 * or via the `mad4b_scp_card_integrity_schema` filter (never hardcodes a fixed business model).
 * Detects missing destinations, unpublished destination terms used by published items,
 * missing duration-options, missing start_price, and JetEngine terms-query taxonomy drift.
 * Zero writes on GET or bootstrap; PHP 7.4+ compatible.
 */
defined('ABSPATH') || exit;

final class MAD4B_SCP_Tour_Card_Integrity {
    const CONTRACT = 'mad4b.tour-card-integrity-discovery.v1';
    const MAX_ITEMS = 3000;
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

    private static function resolve_schema(array $cfg) {
        $dest_tax = isset($cfg['destination_taxonomy']) && is_string($cfg['destination_taxonomy'])
            ? $cfg['destination_taxonomy'] : 'destinations';
        $dur_tax = isset($cfg['duration_taxonomy']) && is_string($cfg['duration_taxonomy'])
            ? $cfg['duration_taxonomy'] : 'duration-options';
        $price_meta = isset($cfg['price_meta']) && is_string($cfg['price_meta'])
            ? $cfg['price_meta'] : 'start_price';
        $dest_pub_meta = isset($cfg['destination_public_meta']) && is_string($cfg['destination_public_meta'])
            ? $cfg['destination_public_meta'] : 'destination_public_status';

        $post_types = array();
        if (!empty($cfg['post_types']) && is_array($cfg['post_types'])) {
            foreach ($cfg['post_types'] as $pt) {
                if (is_string($pt) && $pt !== '') {
                    $post_types[] = $pt;
                }
            }
        } elseif (!empty($cfg['post_type']) && is_string($cfg['post_type'])) {
            $post_types[] = $cfg['post_type'];
        }

        $schema = array(
            'post_types'              => $post_types,
            'destination_taxonomy'    => $dest_tax,
            'duration_taxonomy'       => $dur_tax,
            'price_meta'              => $price_meta,
            'destination_public_meta' => $dest_pub_meta,
        );

        if (function_exists('apply_filters')) {
            $filtered = apply_filters('mad4b_scp_card_integrity_schema', $schema, $cfg);
            if (is_array($filtered)) {
                $schema = array_merge($schema, $filtered);
            }
        }

        // Dynamic fallback: discover post types bound to both destination & duration taxonomies.
        if (empty($schema['post_types']) && function_exists('get_taxonomy')) {
            $dur_obj  = get_taxonomy($schema['duration_taxonomy']);
            $dest_obj = get_taxonomy($schema['destination_taxonomy']);
            $dur_pts  = ($dur_obj && !empty($dur_obj->object_type) && is_array($dur_obj->object_type)) ? $dur_obj->object_type : array();
            $dest_pts = ($dest_obj && !empty($dest_obj->object_type) && is_array($dest_obj->object_type)) ? $dest_obj->object_type : array();
            if (!empty($dur_pts) && !empty($dest_pts)) {
                $schema['post_types'] = array_values(array_intersect($dur_pts, $dest_pts));
            } elseif (!empty($dur_pts)) {
                $schema['post_types'] = array_values($dur_pts);
            }
        }

        return $schema;
    }

    public static function discover(array $cfg = array()) {
        $counts = array(
            'scanned_tours'           => 0,
            'destinations_missing'    => 0,
            'destination_unpublished' => 0,
            'duration_missing'        => 0,
            'price_missing'           => 0,
            'query_taxonomy_drift'    => 0,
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

        $schema = self::resolve_schema($cfg);
        $post_types = array();
        foreach ((array) $schema['post_types'] as $pt) {
            if (!is_string($pt) || $pt === '') {
                continue;
            }
            if (!function_exists('post_type_exists') || post_type_exists($pt)) {
                $post_types[] = $pt;
            }
        }
        $post_types = array_values(array_unique($post_types));

        if (empty($post_types)) {
            return array(
                'contract' => self::CONTRACT,
                'complete' => true,
                'issues'   => array(),
                'counts'   => $counts,
                'reason'   => 'catalog_card_post_type_not_registered',
            );
        }

        $dest_tax      = (string) $schema['destination_taxonomy'];
        $dur_tax       = (string) $schema['duration_taxonomy'];
        $price_meta    = (string) $schema['price_meta'];
        $dest_pub_meta = (string) $schema['destination_public_meta'];

        $has_dest_tax = !function_exists('taxonomy_exists') || taxonomy_exists($dest_tax);
        $has_dur_tax  = !function_exists('taxonomy_exists') || taxonomy_exists($dur_tax);
        $issues = array();
        $unpub_term_items = array();
        $term_pub_cache = array();

        foreach ($post_types as $pt) {
            $ids = get_posts(array(
                'post_type'        => $pt,
                'post_status'      => 'publish',
                'posts_per_page'   => self::MAX_ITEMS + 1,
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
                    'reason'   => 'catalog_inventory_wp_error',
                );
            }
            if (!is_array($ids)) {
                return array(
                    'contract' => self::CONTRACT,
                    'complete' => false,
                    'issues'   => array(),
                    'counts'   => $counts,
                    'reason'   => 'catalog_inventory_unavailable',
                );
            }
            if (count($ids) > self::MAX_ITEMS) {
                return array(
                    'contract' => self::CONTRACT,
                    'complete' => false,
                    'issues'   => array(),
                    'counts'   => $counts,
                    'reason'   => 'catalog_inventory_cap_exceeded',
                );
            }

            foreach ($ids as $raw_id) {
                $tid = (int) $raw_id;
                if ($tid < 1) {
                    continue;
                }
                $counts['scanned_tours']++;

                if ($has_dest_tax && function_exists('wp_get_object_terms')) {
                    $dests = wp_get_object_terms($tid, $dest_tax, array('fields' => 'ids'));
                    if (!is_array($dests) || empty($dests)) {
                        $counts['destinations_missing']++;
                        $issues[] = self::issue(
                            $pt,
                            $tid,
                            'tour_card_destinations_missing',
                            'high',
                            'Published catalog item #' . $tid . ' has no ' . $dest_tax . ' terms assigned (card location renders empty).',
                            array('taxonomy' => $dest_tax)
                        );
                    } elseif (function_exists('get_term_meta')) {
                        foreach ($dests as $term_id) {
                            $term_id = (int) $term_id;
                            if ($term_id < 1) {
                                continue;
                            }
                            if (!array_key_exists($term_id, $term_pub_cache)) {
                                $term_pub_cache[$term_id] = (string) get_term_meta($term_id, $dest_pub_meta, true);
                            }
                            if ($term_pub_cache[$term_id] !== '1') {
                                if (!isset($unpub_term_items[$term_id])) {
                                    $unpub_term_items[$term_id] = array();
                                }
                                $unpub_term_items[$term_id][] = $tid;
                            }
                        }
                    }
                }

                if ($has_dur_tax && function_exists('wp_get_object_terms')) {
                    $durs = wp_get_object_terms($tid, $dur_tax, array('fields' => 'ids'));
                    if (!is_array($durs) || empty($durs)) {
                        $counts['duration_missing']++;
                        $issues[] = self::issue(
                            $pt,
                            $tid,
                            'tour_card_duration_missing',
                            'medium',
                            'Published catalog item #' . $tid . ' has no ' . $dur_tax . ' term assigned (card duration renders empty).',
                            array('taxonomy' => $dur_tax)
                        );
                    }
                }

                $price = trim((string) get_post_meta($tid, $price_meta, true));
                if ($price === '' || !is_numeric($price) || (float) $price <= 0.0) {
                    $counts['price_missing']++;
                    $issues[] = self::issue(
                        $pt,
                        $tid,
                        'tour_card_price_missing',
                        'medium',
                        'Published catalog item #' . $tid . ' has no positive ' . $price_meta . ' meta (card falls back to Price on request).',
                        array('meta_key' => $price_meta, 'value' => $price)
                    );
                }
            }
        }

        ksort($unpub_term_items);
        foreach ($unpub_term_items as $term_id => $item_ids) {
            $counts['destination_unpublished']++;
            $issues[] = self::issue(
                $dest_tax,
                $term_id,
                'tour_card_destination_unpublished',
                'high',
                'Destination term #' . $term_id . ' is used by ' . count($item_ids) . ' published item(s) but ' . $dest_pub_meta . ' != 1 (causes "No data was found" on cards).',
                array(
                    'term_id'            => (int) $term_id,
                    'affected_items'     => count($item_ids),
                    'sample_item_ids'    => array_slice($item_ids, 0, 5),
                    'public_status_seen' => isset($term_pub_cache[$term_id]) ? $term_pub_cache[$term_id] : '',
                )
            );
        }

        // JetEngine terms-query taxonomy drift (e.g. stray taxonomy mixed with destinations).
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
                        if (in_array($dest_tax, $taxes, true) && count($taxes) > 1) {
                            $stray = array_values(array_diff($taxes, array($dest_tax)));
                            $counts['query_taxonomy_drift']++;
                            $slug = isset($row->slug) ? (string) $row->slug : '';
                            $issues[] = self::issue(
                                'jet_engine_query',
                                $qid,
                                'tour_card_query_taxonomy_drift',
                                'high',
                                'JetEngine terms query #' . $qid . ($slug !== '' ? ' (' . $slug . ')' : '') . ' mixes stray taxonomy [' . implode(', ', $stray) . '] with ' . $dest_tax . '.',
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
