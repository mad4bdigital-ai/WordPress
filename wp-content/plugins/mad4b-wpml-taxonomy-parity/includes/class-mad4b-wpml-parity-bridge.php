<?php
defined('ABSPATH') || exit;

final class MAD4B_WPML_Parity_Bridge {
    public static function boot(): void {
        add_action('wp_abilities_api_categories_init', [__CLASS__, 'register_category']);
        add_action('wp_abilities_api_init', [__CLASS__, 'register_abilities']);
        if (defined('WP_CLI') && WP_CLI) {
            WP_CLI::add_command('mad4b wpml-taxonomy-parity audit', [__CLASS__, 'cli_audit']);
        }
    }
    public static function register_category(): void {
        if (function_exists('wp_register_ability_category') && (!function_exists('wp_has_ability_category') || !wp_has_ability_category('mad4b-operations'))) {
            wp_register_ability_category('mad4b-operations', ['label' => 'MAD4B Operations', 'description' => 'MAD4B operational diagnostics and governance.']);
        }
    }
    public static function dispatch() {
        $req = new WP_REST_Request('GET', '/mad4b/v1/wpml-taxonomy-parity');
        $res = rest_do_request($req);
        return $res->is_error() ? $res->as_error() : $res->get_data();
    }
    public static function register_abilities(): void {
        if (!function_exists('wp_register_ability')) return;
        wp_register_ability('mad4b/wpml-taxonomy-parity-audit', [
            'label' => 'WPML Taxonomy Parity Audit',
            'description' => 'Run read-only WPML taxonomy parity audit from mad4b/v1/wpml-taxonomy-parity.',
            'category' => 'mad4b-operations',
            'input_schema' => ['type' => 'object', 'properties' => new stdClass()],
            'output_schema' => ['type' => 'object'],
            'execute_callback' => static fn($input = []) => self::dispatch(),
            'permission_callback' => static fn() => current_user_can('manage_options'),
            'meta' => ['show_in_rest' => true, 'annotations' => ['readonly' => true, 'idempotent' => true]],
        ]);
    }
    private static function ensure_cli_admin(): void {
        if (defined('WP_CLI') && WP_CLI && !current_user_can('manage_options')) {
            $admins = get_users(['role' => 'administrator', 'number' => 1, 'fields' => 'ID']);
            if (!empty($admins)) { wp_set_current_user((int) $admins[0]); }
        }
    }
    public static function cli_audit(): void {
        self::ensure_cli_admin();
        $out = self::dispatch();
        if (is_wp_error($out)) { WP_CLI::error($out->get_error_message()); }
        WP_CLI::line(wp_json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    }
}
MAD4B_WPML_Parity_Bridge::boot();
