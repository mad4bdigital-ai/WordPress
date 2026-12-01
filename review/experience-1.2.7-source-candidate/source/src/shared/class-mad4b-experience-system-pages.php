<?php
/**
 * WordPress system surfaces for MAD4B Experience.
 * Intentionally opt-in: existing Central/Wayfa admin styling remains authoritative.
 */
defined('ABSPATH') || exit;

final class MAD4B_Experience_System_Pages {
    private const OPTION = 'mad4b_experience_system_pages';

    public static function boot(): void {
        add_action('admin_enqueue_scripts', [__CLASS__, 'admin_styles']);
        add_action('login_enqueue_scripts', [__CLASS__, 'login_styles']);
        add_filter('wp_die_handler', [__CLASS__, 'die_handler']);
    }

    private static function enabled(string $surface): bool {
        $settings = get_option(self::OPTION, []);
        return is_array($settings) && !empty($settings[$surface]);
    }

    private static function palette(): array {
        $primary = get_theme_mod('accent_color', '#2563eb');
        if (!is_string($primary) || !preg_match('/^#[0-9a-fA-F]{6}$/', $primary)) {
            $primary = '#2563eb';
        }
        return ['primary' => $primary];
    }

    public static function admin_styles(): void {
        if (!self::enabled('admin')) return;
        $color = self::palette()['primary'];
        wp_register_style('mad4b-experience-system-admin', false, [], MAD4B_Experience::VERSION);
        wp_enqueue_style('mad4b-experience-system-admin');
        wp_add_inline_style('mad4b-experience-system-admin',
            ':root{--mad4b-system-accent:'.$color.'}' .
            'body.wp-admin .wrap .button-primary{background:var(--mad4b-system-accent);border-color:var(--mad4b-system-accent)}'
        );
    }

    public static function login_styles(): void {
        if (!self::enabled('login')) return;
        $color = self::palette()['primary'];
        wp_register_style('mad4b-experience-system-login', false, [], MAD4B_Experience::VERSION);
        wp_enqueue_style('mad4b-experience-system-login');
        wp_add_inline_style('mad4b-experience-system-login',
            ':root{--mad4b-system-accent:'.$color.'}' .
            'body.login #wp-submit{background:var(--mad4b-system-accent);border-color:var(--mad4b-system-accent)}'
        );
    }

    public static function die_handler($handler) {
        // Do not replace WordPress fatal/database recovery or existing site-owned handlers.
        return $handler;
    }
}
MAD4B_Experience_System_Pages::boot();
