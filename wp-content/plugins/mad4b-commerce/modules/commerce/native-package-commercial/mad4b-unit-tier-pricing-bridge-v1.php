<?php
/**
 * Plugin Name: MAD4B Universal Unit Tier Pricing Bridge v1
 * Description: Generalizes unit-level pricing and package-tier differentiation across ALL `units` CPT posts (cabins, hotel rooms, suites) without modifying cruise-specific customizations.
 * Version: 1.0.0
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('MAD4B_Unit_Tier_Pricing_Bridge_V1', false)) {
    final class MAD4B_Unit_Tier_Pricing_Bridge_V1 {
        const VERSION = '1.0.0';

        /**
         * Resolve canonical unit classification from unit_kind, room_type, and unit-type taxonomy.
         */
        public static function classify_unit(int $unit_id): array {
            $unit_kind = strtolower(trim((string) get_post_meta($unit_id, 'unit_kind', true)));
            $room_type = strtolower(trim((string) get_post_meta($unit_id, 'room_type', true)));
            $tax_terms = wp_get_object_terms($unit_id, 'unit-type', ['fields' => 'slugs']);
            $unit_type_slugs = (!is_wp_error($tax_terms) && is_array($tax_terms)) ? array_values($tax_terms) : [];
            if ($unit_kind === '') {
                if (strpos($room_type, 'cabin') !== false) {
                    $unit_kind = 'cabin';
                } elseif (!empty($unit_type_slugs)) {
                    $unit_kind = (string) $unit_type_slugs[0];
                } else {
                    $unit_kind = 'unspecified';
                }
            }
            return [
                'unit_kind' => $unit_kind,
                'room_type' => $room_type,
                'unit_type_taxonomy' => $unit_type_slugs,
            ];
        }

        /**
         * Resolve parent property ID supporting all tenant linking conventions:
         * _mad4b_parent_property_id, post_parent, and legacy related_property_id.
         */
        public static function parent_property_id(int $unit_id): int {
            $pid = absint(get_post_meta($unit_id, '_mad4b_parent_property_id', true));
            if ($pid <= 0) {
                $pid = absint(wp_get_post_parent_id($unit_id));
            }
            if ($pid <= 0) {
                $pid = absint(get_post_meta($unit_id, 'related_property_id', true));
            }
            return ($pid > 0 && get_post_type($pid) === 'properties') ? $pid : 0;
        }

        /**
         * Read unit cost/price fields supporting both actual tenant meta
         * (unit_single_cost/unit_double_cost/unit_triple_cost) and legacy aliases.
         */
        public static function unit_costs(int $unit_id): array {
            $dbl = (float) (get_post_meta($unit_id, 'unit_double_cost', true)
                ?: get_post_meta($unit_id, 'double_price', true)
                ?: get_post_meta($unit_id, 'unit_price', true)
                ?: get_post_meta($unit_id, 'base_price', true));
            $sgl = (float) (get_post_meta($unit_id, 'unit_single_cost', true)
                ?: get_post_meta($unit_id, 'single_price', true));
            $trp = (float) (get_post_meta($unit_id, 'unit_triple_cost', true)
                ?: get_post_meta($unit_id, 'triple_price', true));
            if ($dbl <= 0 && $sgl > 0) {
                $dbl = $sgl;
            }
            return [
                'single_cost' => $sgl > 0 ? round($sgl, 2) : 0.0,
                'double_cost' => $dbl > 0 ? round($dbl, 2) : 0.0,
                'triple_cost' => $trp > 0 ? round($trp, 2) : 0.0,
                'source' => get_post_meta($unit_id, 'unit_double_cost', true) ? 'unit_cost_meta' : ($dbl > 0 ? 'legacy_price_meta' : 'missing'),
            ];
        }

        /**
         * Resolve package_levels term IDs from the unit itself, or inherit from its parent property.
         */
        public static function package_term_ids(int $unit_id, int $property_id = 0): array {
            $pkgs = wp_get_object_terms($unit_id, 'package_levels', ['fields' => 'ids']);
            if (!is_wp_error($pkgs) && !empty($pkgs)) {
                return ['term_ids' => array_map('intval', $pkgs), 'source' => 'unit'];
            }
            if ($property_id <= 0) {
                $property_id = self::parent_property_id($unit_id);
            }
            if ($property_id > 0) {
                $p_pkgs = wp_get_object_terms($property_id, 'package_levels', ['fields' => 'ids']);
                if (!is_wp_error($p_pkgs) && !empty($p_pkgs)) {
                    return ['term_ids' => array_map('intval', $p_pkgs), 'source' => 'parent_property'];
                }
            }
            return ['term_ids' => [], 'source' => 'missing'];
        }

        /**
         * Resolve `amenities` taxonomy slugs from unit and merge parent property amenities.
         */
        public static function unit_amenities(int $unit_id, int $property_id = 0): array {
            $slugs = [];
            $u_terms = wp_get_object_terms($unit_id, 'amenities', ['fields' => 'slugs']);
            if (!is_wp_error($u_terms) && is_array($u_terms)) {
                $slugs = array_merge($slugs, $u_terms);
            }
            if ($property_id <= 0) {
                $property_id = self::parent_property_id($unit_id);
            }
            if ($property_id > 0) {
                $p_terms = wp_get_object_terms($property_id, 'amenities', ['fields' => 'slugs']);
                if (!is_wp_error($p_terms) && is_array($p_terms)) {
                    $slugs = array_merge($slugs, $p_terms);
                }
            }
            $slugs = array_values(array_unique(array_filter(array_map('strval', $slugs))));
            sort($slugs);
            return $slugs;
        }

        /**
         * List all published `units` linked to a property (optionally filtered by unit_kind).
         */
        public static function units_for_property(int $property_id, string $unit_kind = ''): array {
            global $wpdb;
            if ($property_id <= 0) {
                return [];
            }
            $ids = array_map('intval', (array) $wpdb->get_col($wpdb->prepare("
                SELECT DISTINCT p.ID
                FROM {$wpdb->posts} p
                LEFT JOIN {$wpdb->postmeta} pm1 ON pm1.post_id = p.ID AND pm1.meta_key = '_mad4b_parent_property_id'
                LEFT JOIN {$wpdb->postmeta} pm2 ON pm2.post_id = p.ID AND pm2.meta_key = 'related_property_id'
                WHERE p.post_type = 'units' AND p.post_status = 'publish'
                  AND (p.post_parent = %d OR pm1.meta_value = %d OR pm2.meta_value = %d)
                ORDER BY p.ID ASC
            ", $property_id, $property_id, $property_id)));

            $filter = strtolower(trim($unit_kind));
            $out = [];
            foreach ($ids as $uid) {
                $cls = self::classify_unit($uid);
                if ($filter !== '' && $cls['unit_kind'] !== $filter) {
                    continue;
                }
                $costs = self::unit_costs($uid);
                $pkg = self::package_term_ids($uid, $property_id);
                $ams = self::unit_amenities($uid, $property_id);
                $out[] = [
                    'unit_id' => $uid,
                    'title' => (string) get_the_title($uid),
                    'property_id' => $property_id,
                    'unit_kind' => $cls['unit_kind'],
                    'room_type' => $cls['room_type'],
                    'unit_type_taxonomy' => $cls['unit_type_taxonomy'],
                    'package_term_ids' => $pkg['term_ids'],
                    'package_source' => $pkg['source'],
                    'amenities' => $ams,
                    'amenities_count' => count($ams),
                    'costs' => $costs,
                ];
            }
            return $out;
        }

        /**
         * Resolve lowest real unit price grouped by package_levels term_id across one or more properties.
         */
        public static function resolve_by_package(array $property_ids, float $markup_factor = 1.20, string $unit_kind = ''): array {
            $out = [];
            foreach (array_unique(array_map('intval', $property_ids)) as $pid) {
                if ($pid <= 0) {
                    continue;
                }
                foreach (self::units_for_property($pid, $unit_kind) as $u) {
                    $dbl = (float) ($u['costs']['double_cost'] ?? 0);
                    if ($dbl <= 0 || empty($u['package_term_ids'])) {
                        continue;
                    }
                    $sgl = (float) ($u['costs']['single_cost'] ?? 0);
                    $trp = (float) ($u['costs']['triple_cost'] ?? 0);
                    $dbl_m = (int) round($dbl * $markup_factor);
                    $sgl_m = $sgl > 0 ? (int) round($sgl * $markup_factor) : (int) round($dbl_m * 1.60);
                    $trp_m = $trp > 0 ? (int) round($trp * $markup_factor) : (int) max(0, $dbl_m - 40);
                    foreach ($u['package_term_ids'] as $pk_tid) {
                        $pk_tid = (int) $pk_tid;
                        if (!isset($out[$pk_tid]) || $dbl_m < $out[$pk_tid]['double_price']) {
                            $out[$pk_tid] = [
                                'unit_id' => (int) $u['unit_id'],
                                'property_id' => $pid,
                                'unit_kind' => $u['unit_kind'],
                                'room_type' => $u['room_type'],
                                'package_source' => $u['package_source'],
                                'single_price' => $sgl_m,
                                'double_price' => $dbl_m,
                                'triple_price' => $trp_m,
                                'has_property_units' => true,
                                'amenities' => $u['amenities'] ?? [],
                                'amenities_count' => (int) ($u['amenities_count'] ?? 0),
                                'basis' => sprintf('unit:%d:%s_x_%s', (int) $u['unit_id'], $u['unit_kind'], $markup_factor),
                            ];
                        }
                    }
                }
            }
            return $out;
        }

        /**
         * Read-only site-wide audit across all published `units` CPT posts.
         */
        public static function audit_all_units(): array {
            $ids = get_posts([
                'post_type' => 'units',
                'post_status' => 'publish',
                'posts_per_page' => -1,
                'fields' => 'ids',
                'suppress_filters' => true,
            ]);
            $by_kind = [];
            $by_room_type = [];
            $linked = 0;
            $priced = 0;
            $with_pkg = 0;
            $with_amenities = 0;
            $properties_with_units = [];
            foreach ((array) $ids as $uid) {
                $uid = (int) $uid;
                $cls = self::classify_unit($uid);
                $pid = self::parent_property_id($uid);
                $costs = self::unit_costs($uid);
                $pkg = self::package_term_ids($uid, $pid);
                $ams = self::unit_amenities($uid, $pid);
                $by_kind[$cls['unit_kind']] = ($by_kind[$cls['unit_kind']] ?? 0) + 1;
                $rt = $cls['room_type'] ?: '(empty)';
                $by_room_type[$rt] = ($by_room_type[$rt] ?? 0) + 1;
                if ($pid > 0) {
                    $linked++;
                    $properties_with_units[$pid] = true;
                }
                if (($costs['double_cost'] ?? 0) > 0) {
                    $priced++;
                }
                if (!empty($pkg['term_ids'])) {
                    $with_pkg++;
                }
                if (!empty($ams)) {
                    $with_amenities++;
                }
            }
            return [
                'contract' => 'mad4b.unit-tier-pricing-audit.v1',
                'total_units' => count((array) $ids),
                'linked_to_property' => $linked,
                'unique_properties' => count($properties_with_units),
                'with_cost_or_price' => $priced,
                'with_package_levels' => $with_pkg,
                'with_amenities' => $with_amenities,
                'by_unit_kind' => $by_kind,
                'by_room_type' => $by_room_type,
            ];
        }

        public static function boot(): void {
            add_filter('mad4b/unit_tier_pricing/by_package', [self::class, 'filter_by_package'], 10, 3);
        }

        public static function filter_by_package(array $default, array $property_ids, array $args = []): array {
            $markup = isset($args['markup_factor']) ? (float) $args['markup_factor'] : 1.20;
            $kind = isset($args['unit_kind']) ? (string) $args['unit_kind'] : '';
            $resolved = self::resolve_by_package($property_ids, $markup, $kind);
            return !empty($resolved) ? $resolved : $default;
        }
    }

    MAD4B_Unit_Tier_Pricing_Bridge_V1::boot();
}
