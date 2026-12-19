<?php
defined('ABSPATH') || exit;

final class MAD4B_Unified_Authority_Abilities {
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
        if (class_exists('MAD4B_Unified_Full_Authority') && method_exists('MAD4B_Unified_Full_Authority', 'lifecycle_status')) {
            $data = MAD4B_Unified_Full_Authority::lifecycle_status();
            return is_array($data) ? $data : ['data' => $data];
        }
        return ['status' => 'unavailable'];
    }
    public static function register_abilities(): void {
        if (!function_exists('wp_register_ability')) return;
        wp_register_ability('mad4b/unified-full-authority-lifecycle', [
            'label' => 'Unified Full Authority Lifecycle',
            'description' => 'Read Unified Full Authority lifecycle status (read-only).',
            'category' => 'mad4b-operations',
            'input_schema' => ['type' => 'object', 'properties' => new stdClass()],
            'output_schema' => ['type' => 'object'],
            'execute_callback' => static fn($input = []) => self::status(),
            'permission_callback' => static fn() => current_user_can('manage_options'),
            'meta' => ['show_in_rest' => true, 'annotations' => ['readonly' => true, 'idempotent' => true]],
        ]);
    }
}
MAD4B_Unified_Authority_Abilities::boot();
