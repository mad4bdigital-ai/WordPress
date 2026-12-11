<?php
/** Compatibility for ordinary plugin installation on existing MU deployments. */
defined('ABSPATH') || exit;
final class MAD4B_Platform_Legacy_Owner_V1 {
    /** WordPress executes MU files first. Presence alone is not proof of loading. */
    public static function loaded(string $filename): bool {
        if (!defined('WPMU_PLUGIN_DIR') || basename($filename) !== $filename || !str_ends_with($filename, '.php')) return false;
        $legacy = realpath(WPMU_PLUGIN_DIR . '/' . $filename);
        if ($legacy === false) return false;
        foreach (get_included_files() as $file) {
            if ($file === $legacy || realpath($file) === $legacy) return true;
        }
        return false;
    }
}
