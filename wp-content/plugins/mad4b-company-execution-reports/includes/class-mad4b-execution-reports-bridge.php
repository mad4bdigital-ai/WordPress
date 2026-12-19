<?php
defined('ABSPATH') || exit;

final class MAD4B_Execution_Reports_Bridge {
    public static function boot(): void {
        add_action('wp_abilities_api_categories_init', [__CLASS__, 'register_category']);
        add_action('wp_abilities_api_init', [__CLASS__, 'register_abilities']);
        if (defined('WP_CLI') && WP_CLI) {
            WP_CLI::add_command('mad4b execution-reports live', [__CLASS__, 'cli_live']);
        }
    }
    public static function register_category(): void {
        if (function_exists('wp_register_ability_category') && (!function_exists('wp_has_ability_category') || !wp_has_ability_category('mad4b-operations'))) {
            wp_register_ability_category('mad4b-operations', ['label' => 'MAD4B Operations', 'description' => 'MAD4B operational diagnostics and governance.']);
        }
    }
    public static function read_live(): array {
        if (class_exists('MAD4B_Company_Execution_Reports_V1') && method_exists('MAD4B_Company_Execution_Reports_V1', 'live_data')) {
            $data = MAD4B_Company_Execution_Reports_V1::live_data();
            return is_array($data) ? $data : ['data' => $data];
        }
        return ['status' => 'unavailable'];
    }
    public static function register_abilities(): void {
        if (!function_exists('wp_register_ability')) return;
        wp_register_ability('mad4b/company-execution-reports-live', [
            'label' => 'Company Execution Reports Live',
            'description' => 'Read live local Hub Queue execution report receipts (read-only).',
            'category' => 'mad4b-operations',
            'input_schema' => ['type' => 'object', 'properties' => new stdClass()],
            'output_schema' => ['type' => 'object'],
            'execute_callback' => static fn($input = []) => self::read_live(),
            'permission_callback' => static fn() => current_user_can('manage_options'),
            'meta' => ['show_in_rest' => true, 'annotations' => ['readonly' => true, 'idempotent' => true]],
        ]);
    }
    public static function cli_live(): void {
        WP_CLI::line(wp_json_encode(self::read_live(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    }
}
MAD4B_Execution_Reports_Bridge::boot();
