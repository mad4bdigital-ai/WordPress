<?php
/**
 * Plugin Name: MAD4B Universal Unit Tier Pricing Bridge v1
 * Description: Generalizes unit-level pricing and package-tier differentiation across ALL `units` CPT posts (cabins, hotel rooms, suites) without modifying cruise-specific customizations.
 * Version: 1.1.0
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('MAD4B_Unit_Tier_Pricing_Bridge_V1', false)) {
    final class MAD4B_Unit_Tier_Pricing_Bridge_V1 {
        const VERSION = '1.1.0';
        const JET_REL_PROPERTY_UNITS = 223;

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
            if ($pid <= 0) {
                global $wpdb;
                $rel_tbl = $wpdb->prefix . 'jet_rel_default';
                if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $rel_tbl)) === $rel_tbl) {
                    $pid = absint($wpdb->get_var($wpdb->prepare(
                        "SELECT parent_object_id FROM {$rel_tbl} WHERE rel_id = %d AND child_object_id = %d ORDER BY _ID ASC LIMIT 1",
                        self::JET_REL_PROPERTY_UNITS,
                        $unit_id
                    )));
                }
            }
            return ($pid > 0 && get_post_type($pid) === 'properties') ? $pid : 0;
        }

        /**
         * Read unit cost/price fields supporting both actual tenant meta
         * (unit_single_cost/unit_double_cost/unit_triple_cost) and legacy aliases.
         */
        public static function unit_costs(int $unit_id, string $season = 'winter', string $target_currency = '', int $parent_property_id = 0): array {
            $dbl = (float) (get_post_meta($unit_id, 'unit_double_cost', true)
                ?: get_post_meta($unit_id, 'double_price', true)
                ?: get_post_meta($unit_id, 'unit_price', true)
                ?: get_post_meta($unit_id, 'base_price', true));
            $sgl = (float) (get_post_meta($unit_id, 'unit_single_cost', true)
                ?: get_post_meta($unit_id, 'single_price', true));
            $trp = (float) (get_post_meta($unit_id, 'unit_triple_cost', true)
                ?: get_post_meta($unit_id, 'triple_price', true));
            if ($dbl > 0 || $sgl > 0) {
                if ($dbl <= 0 && $sgl > 0) { $dbl = $sgl; }
                $cur = strtoupper(trim((string) get_post_meta($unit_id, '_mad4b_direct_price_currency_v1', true))) ?: 'USD';
                return [
                    'single_cost' => $sgl > 0 ? round($sgl, 2) : 0.0,
                    'double_cost' => $dbl > 0 ? round($dbl, 2) : 0.0,
                    'triple_cost' => $trp > 0 ? round($trp, 2) : 0.0,
                    'currency' => $cur,
                    'source' => get_post_meta($unit_id, 'unit_double_cost', true) ? 'unit_cost_meta' : 'legacy_price_meta',
                    'is_contracted' => true,
                    'requires_reservations_review' => false,
                ];
            }
            if (class_exists('MAD4B_Property_Reference_Fallback_Policy_V1', false)) {
                $r_dbl = MAD4B_Property_Reference_Fallback_Policy_V1::resolve_unit_rate($unit_id, $season, 'double', $target_currency, $parent_property_id);
                $r_sgl = MAD4B_Property_Reference_Fallback_Policy_V1::resolve_unit_rate($unit_id, $season, 'single', $target_currency, $parent_property_id);
                $r_trp = MAD4B_Property_Reference_Fallback_Policy_V1::resolve_unit_rate($unit_id, $season, 'triple', $target_currency, $parent_property_id);
                $dbl_fb = (float) ($r_dbl['amount'] ?? 0);
                $sgl_fb = (float) ($r_sgl['amount'] ?? 0);
                $trp_fb = (float) ($r_trp['amount'] ?? 0);
                if ($dbl_fb > 0 || $sgl_fb > 0) {
                    return [
                        'single_cost' => $sgl_fb > 0 ? round($sgl_fb, 2) : 0.0,
                        'double_cost' => $dbl_fb > 0 ? round($dbl_fb, 2) : round($sgl_fb, 2),
                        'triple_cost' => $trp_fb > 0 ? round($trp_fb, 2) : 0.0,
                        'currency' => (string) ($r_dbl['currency'] ?? $target_currency ?: 'USD'),
                        'source' => (string) ($r_dbl['price_source'] ?? 'web_reference_fallback'),
                        'is_contracted' => !empty($r_dbl['is_contracted']),
                        'requires_reservations_review' => !empty($r_dbl['requires_reservations_review']),
                    ];
                }
            }
            return [
                'single_cost' => 0.0, 'double_cost' => 0.0, 'triple_cost' => 0.0,
                'currency' => 'USD', 'source' => 'missing', 'is_contracted' => false, 'requires_reservations_review' => true,
            ];
        }

        /**
         * Resolve package_levels term IDs from the unit itself, or inherit from its parent property.
         */
        public static function package_term_ids(int $unit_id, int $property_id = 0, array $fallback_term_ids = []): array {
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
            $fb = array_values(array_unique(array_filter(array_map('intval', $fallback_term_ids))));
            if (!empty($fb)) {
                return ['term_ids' => $fb, 'source' => 'tour_inherited'];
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
        public static function units_for_property(int $property_id, string $unit_kind = '', string $season = 'winter', string $target_currency = '', array $fallback_package_term_ids = []): array {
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
            $rel_tbl = $wpdb->prefix . 'jet_rel_default';
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $rel_tbl)) === $rel_tbl) {
                $rel_ids = array_map('intval', (array) $wpdb->get_col($wpdb->prepare(
                    "SELECT DISTINCT r.child_object_id FROM {$rel_tbl} r INNER JOIN {$wpdb->posts} p ON p.ID = r.child_object_id WHERE r.rel_id = %d AND r.parent_object_id = %d AND p.post_type = 'units' AND p.post_status = 'publish' ORDER BY r.child_object_id ASC",
                    self::JET_REL_PROPERTY_UNITS, $property_id
                )));
                $ids = array_values(array_unique(array_merge($ids, $rel_ids)));
                sort($ids);
            }

            $filter = strtolower(trim($unit_kind));
            $out = [];
            foreach ($ids as $uid) {
                $cls = self::classify_unit($uid);
                if ($filter !== '' && $cls['unit_kind'] !== $filter) {
                    continue;
                }
                $costs = self::unit_costs($uid, $season, $target_currency, $property_id);
                $pkg = self::package_term_ids($uid, $property_id, $fallback_package_term_ids);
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
        public static function resolve_by_package(array $property_ids, float $markup_factor = 1.20, string $unit_kind = '', array $options = []): array {
            $season = isset($options['season']) ? (string) $options['season'] : 'winter';
            $target_currency = isset($options['target_currency']) ? (string) $options['target_currency'] : '';
            $fallback_pkgs = isset($options['fallback_package_term_ids']) && is_array($options['fallback_package_term_ids']) ? $options['fallback_package_term_ids'] : [];
            $sgl_f = 1.63; $trp_f = 0.98;
            if (class_exists('MAD4B_Property_Reference_Fallback_Policy_V1', false)) {
                $pf = (array) (MAD4B_Property_Reference_Fallback_Policy_V1::get_policy()['occupancy_factors'] ?? []);
                if (isset($pf['single_multiplier_from_double_pp']) && is_numeric($pf['single_multiplier_from_double_pp'])) { $sgl_f = (float) $pf['single_multiplier_from_double_pp']; }
                if (isset($pf['triple_multiplier_from_double_pp']) && is_numeric($pf['triple_multiplier_from_double_pp'])) { $trp_f = (float) $pf['triple_multiplier_from_double_pp']; }
            }
            $out = [];
            foreach (array_unique(array_map('intval', $property_ids)) as $pid) {
                if ($pid <= 0) { continue; }
                foreach (self::units_for_property($pid, $unit_kind, $season, $target_currency, $fallback_pkgs) as $u) {
                    $dbl = (float) ($u['costs']['double_cost'] ?? 0);
                    if ($dbl <= 0 || empty($u['package_term_ids'])) { continue; }
                    $sgl = (float) ($u['costs']['single_cost'] ?? 0);
                    $trp = (float) ($u['costs']['triple_cost'] ?? 0);
                    $is_c = !empty($u['costs']['is_contracted']);
                    $eff = $is_c ? $markup_factor : 1.0;
                    $dbl_m = (int) round($dbl * $eff);
                    $sgl_m = $sgl > 0 ? (int) round($sgl * $eff) : (int) round($dbl_m * $sgl_f);
                    $trp_m = $trp > 0 ? (int) round($trp * $eff) : (int) round($dbl_m * $trp_f);
                    $src = (string) ($u['costs']['source'] ?? 'unknown');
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
                                'currency' => (string) ($u['costs']['currency'] ?? 'USD'),
                                'has_property_units' => true,
                                'is_contracted' => $is_c,
                                'price_source' => $src,
                                'requires_reservations_review' => !empty($u['costs']['requires_reservations_review']),
                                'markup_applied' => $eff,
                                'season' => $season,
                                'amenities' => $u['amenities'] ?? [],
                                'amenities_count' => (int) ($u['amenities_count'] ?? 0),
                                'basis' => sprintf('unit:%d:%s:%s_x_%s', (int) $u['unit_id'], $u['unit_kind'], $src, $eff),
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
            $resolved = self::resolve_by_package($property_ids, $markup, $kind, $args);
            return !empty($resolved) ? $resolved : $default;
        }
    }

    MAD4B_Unit_Tier_Pricing_Bridge_V1::boot();
}
