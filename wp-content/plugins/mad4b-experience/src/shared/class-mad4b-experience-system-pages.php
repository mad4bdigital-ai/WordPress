<?php
/**
 * WordPress system surfaces for MAD4B Experience.
 * Intentionally opt-in: existing Central/Wayfa admin styling remains authoritative.
 */
defined('ABSPATH') || exit;

final class MAD4B_Experience_System_Pages {
    private const OPTION = 'mad4b_experience_system_pages';

    public static function boot(): void {
        add_filter('admin_body_class', [__CLASS__, 'admin_body_class'], 50);
        add_action('admin_enqueue_scripts', [__CLASS__, 'admin_styles'], 90);
        add_action('login_enqueue_scripts', [__CLASS__, 'login_styles']);
        add_action('admin_init', [__CLASS__, 'register_settings']);
        add_action('admin_menu', [__CLASS__, 'settings_menu']);
    }

    public static function register_settings(): void {
        register_setting('mad4b_experience_system', self::OPTION, [
            'type' => 'array',
            'default' => [],
            'sanitize_callback' => [__CLASS__, 'sanitize_settings'],
        ]);
    }

    public static function sanitize_settings($input): array {
        if (!is_array($input)) return ['admin' => 0, 'login' => 0];
        return [
            'admin' => empty($input['admin']) ? 0 : 1,
            'login' => empty($input['login']) ? 0 : 1,
        ];
    }

    public static function settings_menu(): void {
        add_options_page(
            __('Experience System Pages', 'mad4b-experience'),
            __('Experience System Pages', 'mad4b-experience'),
            'manage_options',
            'mad4b-experience-system',
            [__CLASS__, 'render_settings']
        );
    }

    public static function render_settings(): void {
        if (!current_user_can('manage_options')) return;
        $settings = get_option(self::OPTION, []);
        if (!is_array($settings)) $settings = [];
        echo '<div class="wrap"><h1>' . esc_html__('Experience System Pages', 'mad4b-experience') . '</h1>';
        echo '<p>' . esc_html__('Optional accent integration. Existing site admin and login designs remain unchanged until enabled.', 'mad4b-experience') . '</p>';
        echo '<form method="post" action="options.php">';
        settings_fields('mad4b_experience_system');
        foreach (['admin' => 'WordPress admin accent', 'login' => 'WordPress login accent'] as $key => $label) {
            echo '<p><label><input type="checkbox" name="' . esc_attr(self::OPTION) . '[' . esc_attr($key) . ']" value="1" ' . checked(!empty($settings[$key]), true, false) . '> ' . esc_html($label) . '</label></p>';
        }
        submit_button();
        echo '</form></div>';
    }

    private static function enabled(string $surface): bool {
        if (!MAD4B_Experience_Site_Scope_V1::bound()) return false;
        $settings = get_option(self::OPTION, []);
        return is_array($settings) && !empty($settings[$surface]);
    }

    private static function palette(): array {
        $primary = apply_filters('mad4b_experience_system_accent_color', get_theme_mod('accent_color', '#2563eb'));
        if (!is_string($primary) || !preg_match('/^#[0-9a-fA-F]{6}$/', $primary)) {
            $primary = '#2563eb';
        }
        return ['primary' => $primary];
    }

    public static function admin_body_class($classes) {
        if (!self::owns_admin_design()) return $classes;
        return $classes . ' mad4b-design-v2-page';
    }

    public static function owns_admin_design(): bool {
        return self::enabled('admin') && self::admin_design_allowed()
            && is_readable(__DIR__ . '/assets/admin-design.css')
            && is_readable(__DIR__ . '/assets/admin-design.js');
    }

    private static function admin_design_allowed(): bool {
        if (!is_admin() || wp_doing_ajax() || !current_user_can('manage_options')) return false;
        // Preserve the original design's restricted admin workspace surface;
        // let the canonical workspace determine its pages without a fixed slug list.
        $raw = $_GET['page'] ?? '';
        if (!is_string($raw) || strlen($raw) > 128) return false;
        $page = sanitize_key(wp_unslash($raw));
        if ($page === '') return false;
        $workspace = class_exists('MAD4B_SCP_Admin_Workspace', false)
            && method_exists('MAD4B_SCP_Admin_Workspace', 'current_page')
            && MAD4B_SCP_Admin_Workspace::current_page() === $page;
        // Extend the design to other company admin pages through a site-owned
        // allow decision, never through a global wildcard or fixed host list.
        return (bool) apply_filters('mad4b_experience_admin_design_page_allowed', $workspace, $page);
    }

    public static function admin_styles(): void {
        if (!self::enabled('admin')) return;
        if (self::owns_admin_design()) {
            $root = __DIR__ . '/assets/';
            $base = plugin_dir_url(dirname(__DIR__, 2) . '/mad4b-experience.php') . 'src/shared/assets/';
            foreach (['css', 'js'] as $extension) {
                $file = 'admin-design.' . $extension;
                if (!is_readable($root . $file)) continue;
                $url = $base . $file;
                if ($extension === 'css') {
                    wp_enqueue_style('mad4b-experience-admin-design-v2', $url, [], MAD4B_Experience::VERSION);
                } else {
                    wp_enqueue_script('mad4b-experience-admin-design-v2', $url, [], MAD4B_Experience::VERSION, true);
                }
            }
        }
        $color = self::palette()['primary'];
        // Use a separate handle and opt-in CSS; never dequeue a site-owned stylesheet.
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

}
MAD4B_Experience_System_Pages::boot();
