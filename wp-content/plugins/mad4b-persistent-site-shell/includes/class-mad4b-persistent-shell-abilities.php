<?php
defined('ABSPATH') || exit;

final class MAD4B_Persistent_Shell_Abilities {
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
        if (!class_exists('MAD4B_Persistent_Site_Shell')) {
            return ['status' => 'unavailable'];
        }
        return [
            'contract' => 'mad4b.persistent-site-shell.v1',
            'settings' => method_exists('MAD4B_Persistent_Site_Shell', 'settings') ? MAD4B_Persistent_Site_Shell::settings() : [],
            'identity' => method_exists('MAD4B_Persistent_Site_Shell', 'identity') ? MAD4B_Persistent_Site_Shell::identity() : [],
            'cache_epoch' => method_exists('MAD4B_Persistent_Site_Shell', 'cache_epoch') ? MAD4B_Persistent_Site_Shell::cache_epoch() : null,
        ];
    }
    public static function register_abilities(): void {
        if (!function_exists('wp_register_ability')) return;
        wp_register_ability('mad4b/persistent-site-shell-status', [
            'label' => 'Persistent Site Shell Status',
            'description' => 'Read persistent site shell settings, identity, and cache epoch (read-only).',
            'category' => 'mad4b-operations',
            'input_schema' => ['type' => 'object', 'properties' => new stdClass()],
            'output_schema' => ['type' => 'object'],
            'execute_callback' => static fn($input = []) => self::status(),
            'permission_callback' => static fn() => current_user_can('manage_options'),
            'meta' => ['show_in_rest' => true, 'annotations' => ['readonly' => true, 'idempotent' => true]],
        ]);
    }
}
MAD4B_Persistent_Shell_Abilities::boot();
