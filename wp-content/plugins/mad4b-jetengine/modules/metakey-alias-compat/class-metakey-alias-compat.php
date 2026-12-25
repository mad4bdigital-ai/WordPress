<?php
/**
 * Backward-compatible meta_key read fallback, write normalization,
 * and WP-CLI audit command for canonicalized JetEngine meta keys.
 */
defined('ABSPATH') || exit;

final class MAD4B_JetEngine_Metakey_Alias_Compat_V1 {
    const VERSION = '1.0.0';
    private static bool $booted = false;
    private static ?array $cached_aliases = null;

    public static function boot(): void {
        if (self::$booted) {
            return;
        }
        self::$booted = true;

        add_filter('get_post_metadata', [__CLASS__, 'filter_get_metadata'], 10, 4);
        add_filter('update_post_metadata', [__CLASS__, 'filter_update_metadata'], 10, 5);
        add_filter('add_post_metadata', [__CLASS__, 'filter_add_metadata'], 10, 5);

        if (defined('WP_CLI') && WP_CLI) {
            self::register_cli();
        }
    }

    /**
     * Canonical legacy -> new meta_key alias map (longest-first).
     * Extensible via the `mad4b_metakey_aliases_v1` filter.
     */
    public static function aliases(): array {
        if (self::$cached_aliases !== null) {
            return self::$cached_aliases;
        }
        $defaults = [
            'prop_cancelation_policy_template' => 'prop_cancellation_policy_template',
            'grid_gallary_single_hotel_header' => 'grid_gallery_single_hotel_header',
            'grid_gallary_single_tour_header'  => 'grid_gallery_single_tour_header',
            'accomodation_policy_template'     => 'accommodation_policy_template',
            'cancelation_policy_template'      => 'cancellation_policy_template',
            'prop_cancelation_policy'          => 'prop_cancellation_policy',
            'cancelation_policy'               => 'cancellation_policy',
            'trans_grid_gallary'               => 'trans_grid_gallery',
            'driver_experiance'                => 'driver_experience',
            'guide_experiance'                 => 'guide_experience',
            'accomodation'                     => 'accommodation',
        ];
        $map = apply_filters('mad4b_metakey_aliases_v1', $defaults);
        if (!is_array($map)) {
            $map = $defaults;
        }
        uksort($map, static function ($a, $b) {
            return strlen((string) $b) <=> strlen((string) $a);
        });
        self::$cached_aliases = $map;
        return self::$cached_aliases;
    }

    public static function filter_get_metadata($value, $object_id, $meta_key, $single) {
        if ($value !== null || !is_string($meta_key) || $meta_key === '') {
            return $value;
        }
        $map = self::aliases();
        if (!isset($map[$meta_key])) {
            return $value;
        }
        static $in_guard = [];
        $gkey = $object_id . ':' . $meta_key;
        if (!empty($in_guard[$gkey])) {
            return $value;
        }
        $in_guard[$gkey] = true;
        $resolved = get_post_meta((int) $object_id, $map[$meta_key], (bool) $single);
        unset($in_guard[$gkey]);
        if ($resolved !== '' && $resolved !== [] && $resolved !== null) {
            return $single ? [$resolved] : $resolved;
        }
        return $value;
    }

    public static function filter_update_metadata($check, $object_id, $meta_key, $meta_value, $prev_value) {
        if ($check !== null || !is_string($meta_key)) {
            return $check;
        }
        $map = self::aliases();
        if (!isset($map[$meta_key])) {
            return $check;
        }
        return update_post_meta((int) $object_id, $map[$meta_key], $meta_value, $prev_value);
    }

    public static function filter_add_metadata($check, $object_id, $meta_key, $meta_value, $unique) {
        if ($check !== null || !is_string($meta_key)) {
            return $check;
        }
        $map = self::aliases();
        if (!isset($map[$meta_key])) {
            return $check;
        }
        return add_post_meta((int) $object_id, $map[$meta_key], $meta_value, (bool) $unique);
    }

    private static function register_cli(): void {
        WP_CLI::add_command('mad4b metakey-audit', static function () {
            global $wpdb;
            $map = self::aliases();
            $rows = [];
            foreach ($map as $old => $new) {
                $pm_old = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key=%s", $old));
                $pm_new = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key=%s", $new));
                $jpt = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}jet_post_types WHERE meta_fields LIKE %s", '%' . $old . '%'));
                $rows[] = [
                    'legacy_key'    => $old,
                    'canonical_key' => $new,
                    'pm_old'        => $pm_old,
                    'pm_new'        => $pm_new,
                    'jpt_hits'      => $jpt,
                ];
            }
            WP_CLI\Utils\format_items('table', $rows, ['legacy_key', 'canonical_key', 'pm_old', 'pm_new', 'jpt_hits']);
        });
    }
}

if (!function_exists('mad4b_get_metakey_aliases_v1')) {
    function mad4b_get_metakey_aliases_v1(): array {
        return MAD4B_JetEngine_Metakey_Alias_Compat_V1::aliases();
    }
}
