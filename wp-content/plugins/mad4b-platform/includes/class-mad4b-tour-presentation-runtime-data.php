<?php
/** Native per-site policy and shared asset ownership for tour presentation. */
defined('ABSPATH') || exit;
final class MAD4B_Tour_Presentation_Runtime_Data {
    public static function policy(string $option, string $legacy): array {
        $value = get_option($option, null);
        // An explicit native policy, including disabled or invalid data, wins.
        // Never reactivate an old policy merely because the new one is invalid.
        if ($value !== null) return is_array($value) ? $value : [];
        if (!defined('WPMU_PLUGIN_DIR')) return [];
        $path = WPMU_PLUGIN_DIR . '/' . $legacy;
        if (!is_file($path) || is_link($path) || !is_readable($path) || filesize($path) > 2048) return [];
        $decoded = json_decode((string)file_get_contents($path), true);
        return is_array($decoded) ? $decoded : [];
    }

    public static function visibility_asset(): array {
        $owner = dirname(__DIR__) . '/mad4b-platform.php';
        $relative = 'legacy-mu-tree/assets/mad4b-tour-visibility-recovery.js';
        $native = dirname($owner) . '/' . $relative;
        // Preserve existing public URLs and site-specific asset versions during
        // migration. Native-only installations need no MU directory or aliases.
        if (defined('WPMU_PLUGIN_DIR')) {
            $legacy = WPMU_PLUGIN_DIR . '/assets/mad4b-tour-visibility-recovery.js';
            if (is_file($legacy) && is_readable($legacy)) {
                return ['url' => content_url('mu-plugins/assets/mad4b-tour-visibility-recovery.js'), 'version' => (string)filemtime($legacy)];
            }
        }
        if (!is_file($native) || !is_readable($native) || is_link($native)) {
            $bundled = dirname(__DIR__) . '/assets/bundled-mu/assets/mad4b-tour-visibility-recovery.js';
            if (is_file($bundled) && is_readable($bundled)) {
                return ['url' => plugins_url('assets/bundled-mu/assets/mad4b-tour-visibility-recovery.js', dirname(__DIR__) . '/mad4b-platform.php'), 'version' => (string)filemtime($bundled)];
            }
            return [];
        }
        $digest = hash_file('sha256', $native);
        if (!is_string($digest)) return [];
        return ['url' => plugins_url($relative, $owner), 'version' => substr($digest, 0, 16)];
    }
}
