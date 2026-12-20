<?php
defined('ABSPATH') || exit;

final class MAD4B_Sequential_Runner_CLI_Bridge {
    public static function boot(): void {
        if (defined('WP_CLI') && WP_CLI) {
            WP_CLI::add_command('mad4b sequential-runner status', [__CLASS__, 'cli_status']);
        }
    }
    public static function cli_status(): void {
        $data = (class_exists('MAD4B_Marketplace_Sequential_Runner') && method_exists('MAD4B_Marketplace_Sequential_Runner', 'status'))
            ? MAD4B_Marketplace_Sequential_Runner::status()
            : ['status' => 'unavailable'];
        WP_CLI::line(wp_json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    }
}
MAD4B_Sequential_Runner_CLI_Bridge::boot();
