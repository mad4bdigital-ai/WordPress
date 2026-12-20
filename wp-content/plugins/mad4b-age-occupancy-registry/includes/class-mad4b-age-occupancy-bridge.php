<?php
defined('ABSPATH') || exit;

final class MAD4B_Age_Occupancy_Bridge {
    public static function boot(): void {
        add_action('wp_abilities_api_categories_init', [__CLASS__, 'register_category']);
        add_action('wp_abilities_api_init', [__CLASS__, 'register_abilities']);
        if (defined('WP_CLI') && WP_CLI) {
            WP_CLI::add_command('mad4b age-occupancy form-policy', [__CLASS__, 'cli_form_policy']);
        }
    }
    public static function register_category(): void {
        if (function_exists('wp_register_ability_category') && (!function_exists('wp_has_ability_category') || !wp_has_ability_category('mad4b-pricing'))) {
            wp_register_ability_category('mad4b-pricing', ['label' => 'MAD4B Pricing', 'description' => 'MAD4B pricing and occupancy controls.']);
        }
    }
    public static function dispatch(array $args) {
        $req = new WP_REST_Request('GET', '/age-occupancy/v1/form-policy');
        foreach (['form_id', 'tour_id', 'rate_id'] as $k) {
            if (isset($args[$k])) { $req->set_param($k, absint($args[$k])); }
        }
        $res = rest_do_request($req);
        return $res->is_error() ? $res->as_error() : $res->get_data();
    }
    public static function register_abilities(): void {
        if (!function_exists('wp_register_ability')) return;
        wp_register_ability('mad4b/age-occupancy-form-policy', [
            'label' => 'Age Occupancy Form Policy',
            'description' => 'Read resolved age-occupancy policy for a Fluent Form, tour, and rate.',
            'category' => 'mad4b-pricing',
            'input_schema' => [
                'type' => 'object',
                'properties' => [
                    'form_id' => ['type' => 'integer'],
                    'tour_id' => ['type' => 'integer'],
                    'rate_id' => ['type' => 'integer'],
                ],
                'required' => ['form_id'],
            ],
            'output_schema' => ['type' => 'object'],
            'execute_callback' => static fn($input = []) => self::dispatch(is_array($input) ? $input : []),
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
    public static function cli_form_policy($args, $assoc): void {
        self::ensure_cli_admin();
        $out = self::dispatch($assoc);
        if (is_wp_error($out)) { WP_CLI::error($out->get_error_message()); }
        WP_CLI::line(wp_json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    }
}
MAD4B_Age_Occupancy_Bridge::boot();
