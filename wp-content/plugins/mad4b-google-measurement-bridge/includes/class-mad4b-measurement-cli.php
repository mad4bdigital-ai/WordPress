<?php
defined('ABSPATH') || exit;

final class MAD4B_Measurement_CLI_Bridge {
    public static function boot(): void {
        if (defined('WP_CLI') && WP_CLI) {
            WP_CLI::add_command('mad4b measurement status', [__CLASS__, 'cli_status']);
        }
    }
    public static function cli_status(): void {
        $data = (class_exists('MAD4B_Google_Measurement_Bridge') && method_exists('MAD4B_Google_Measurement_Bridge', 'connection_status'))
            ? MAD4B_Google_Measurement_Bridge::connection_status()
            : ['status' => 'unavailable'];
        WP_CLI::line(wp_json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    }
}
MAD4B_Measurement_CLI_Bridge::boot();
