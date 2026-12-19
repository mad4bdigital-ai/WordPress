<?php
defined('ABSPATH') || exit;

final class MAD4B_Lifecycle_CLI_Bridge {
    public static function boot(): void {
        if (defined('WP_CLI') && WP_CLI) {
            WP_CLI::add_command('mad4b lifecycle native-receipt', [__CLASS__, 'cli_native_receipt']);
        }
    }
    private static function ensure_cli_admin(): void {
        if (defined('WP_CLI') && WP_CLI && !current_user_can('manage_options')) {
            $admins = get_users(['role' => 'administrator', 'number' => 1, 'fields' => 'ID']);
            if (!empty($admins)) { wp_set_current_user((int) $admins[0]); }
        }
    }
    public static function cli_native_receipt(): void {
        self::ensure_cli_admin();
        $res = rest_do_request(new WP_REST_Request('GET', '/mad4b/lifecycle/v1/native-receipt'));
        if ($res->is_error()) { WP_CLI::error($res->as_error()->get_error_message()); }
        WP_CLI::line(wp_json_encode($res->get_data(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    }
}
MAD4B_Lifecycle_CLI_Bridge::boot();
