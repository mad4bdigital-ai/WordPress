<?php
defined('ABSPATH') || exit;

final class MAD4B_Experience_Abilities {
    public static function boot(): void {
        add_action('wp_abilities_api_categories_init', [__CLASS__, 'register_category']);
        add_action('wp_abilities_api_init', [__CLASS__, 'register_abilities']);
    }
    public static function register_category(): void {
        if (function_exists('wp_register_ability_category') && (!function_exists('wp_has_ability_category') || !wp_has_ability_category('mad4b-operations'))) {
            wp_register_ability_category('mad4b-operations', ['label' => 'MAD4B Operations', 'description' => 'MAD4B operational diagnostics and governance.']);
        }
    }
    public static function status(): array {
        return [
            'contract' => 'mad4b.experience.status.v1',
            'active' => class_exists('MAD4B_Experience'),
            'site_url' => home_url('/'),
            'modules_dir' => is_dir(dirname(__DIR__) . '/src'),
        ];
    }
    public static function register_abilities(): void {
        if (!function_exists('wp_register_ability')) return;
        wp_register_ability('mad4b/experience-status', [
            'label' => 'MAD4B Experience Status',
            'description' => 'Read active MAD4B Experience runtime status (read-only).',
            'category' => 'mad4b-operations',
            'input_schema' => ['type' => 'object', 'properties' => new stdClass()],
            'output_schema' => ['type' => 'object'],
            'execute_callback' => static fn($input = []) => self::status(),
            'permission_callback' => static fn() => current_user_can('manage_options'),
            'meta' => ['show_in_rest' => true, 'annotations' => ['readonly' => true, 'idempotent' => true]],
        ]);
    }
}
MAD4B_Experience_Abilities::boot();
