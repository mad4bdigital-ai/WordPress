<?php
defined('ABSPATH') || exit;
if (!class_exists('MAD4B_Distribution_Control_Bridge_V1', false)):
final class MAD4B_Distribution_Control_Bridge_V1 {
    public static function boot(): void {
        add_action('wp_abilities_api_categories_init', [self::class, 'register_category']);
        add_action('wp_abilities_api_init', [self::class, 'register_abilities'], 45);
        add_action('admin_menu', [self::class, 'register_admin_page']);
        if (defined('WP_CLI') && WP_CLI && class_exists('WP_CLI')) {
            WP_CLI::add_command('mad4b distribution', [self::class, 'cli_dispatch']);
        }
    }
    public static function manageable(): bool { return current_user_can('manage_options'); }
    private static function call_rest(string $method, string $route, array $params = []) {
        $req = new WP_REST_Request($method, $route);
        if ($method !== 'GET') { $req->set_header('Content-Type', 'application/json'); $req->set_body(wp_json_encode($params)); }
        foreach ($params as $k => $v) $req->set_param($k, $v);
        $res = rest_do_request($req);
        return $res->is_error() ? $res->as_error() : $res->get_data();
    }
    public static function register_category(): void {
        if (function_exists('wp_register_ability_category') && (!function_exists('wp_has_ability_category') || !wp_has_ability_category('mad4b-distribution'))) {
            wp_register_ability_category('mad4b-distribution', ['label' => 'MAD4B Distribution Connectors', 'description' => 'Manage distribution channels and catalog profiles.']);
        }
    }
    public static function register_abilities(): void {
        if (!function_exists('wp_register_ability')) return;
        self::register_category();
        $defs = [
            'mad4b/distribution-channels-list' => ['List Distribution Channels', 'List configured distribution channels.', true, static fn($in = []) => self::call_rest('GET', '/mad4b-distribution/v1/channels')],
            'mad4b/distribution-channel-get' => ['Get Distribution Channel', 'Get details for a channel ID.', true, static fn($in = []) => self::call_rest('GET', '/mad4b-distribution/v1/channels/' . sanitize_key((string)($in['id'] ?? '')))],
            'mad4b/distribution-catalog-profiles-list' => ['List Catalog Profiles', 'List configured catalog profiles.', true, static fn($in = []) => self::call_rest('GET', '/mad4b-distribution/v1/catalog-profiles')],
            'mad4b/distribution-catalog-preview' => ['Preview Distribution Catalog', 'Preview catalog payload by slug.', true, static fn($in = []) => self::call_rest('GET', '/mad4b-distribution/v1/catalog-preview/' . sanitize_title((string)($in['slug'] ?? '')))],
            'mad4b/distribution-catalog-provision' => ['Provision Catalog Profile', 'Provision or update a catalog profile.', false, static fn($in = []) => self::call_rest('POST', '/mad4b-distribution/v1/catalog-profiles/provision', is_array($in) ? $in : [])],
        ];
        foreach ($defs as $name => [$label, $desc, $ro, $cb]) {
            if (function_exists('wp_has_ability') && wp_has_ability($name)) continue;
            wp_register_ability($name, [
                'label' => $label, 'description' => $desc, 'category' => 'mad4b-distribution',
                'input_schema' => ['type' => 'object', 'additionalProperties' => true],
                'output_schema' => ['type' => 'object', 'additionalProperties' => true],
                'execute_callback' => $cb, 'permission_callback' => [self::class, 'manageable'],
                'meta' => ['show_in_rest' => true, 'mcp' => ['public' => false, 'type' => 'tool', 'surface' => $ro ? 'read' : 'write'], 'annotations' => ['readonly' => $ro, 'destructive' => false, 'idempotent' => $ro]],
            ]);
        }
    }
    public static function register_admin_page(): void {
        if (!self::manageable()) return;
        add_options_page('MAD4B Distribution', 'MAD4B Distribution', 'manage_options', 'mad4b-distribution-control', [self::class, 'render_admin_page']);
    }
    public static function render_admin_page(): void {
        if (!self::manageable()) wp_die('Insufficient permissions.');
        $ch = self::call_rest('GET', '/mad4b-distribution/v1/channels');
        $pr = self::call_rest('GET', '/mad4b-distribution/v1/catalog-profiles');
        echo '<div class="wrap"><h1>MAD4B Distribution Connectors</h1><h2>Channels</h2><pre>' . esc_html(wp_json_encode(is_wp_error($ch) ? ['error' => $ch->get_error_message()] : $ch, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) . '</pre><h2>Catalog Profiles</h2><pre>' . esc_html(wp_json_encode(is_wp_error($pr) ? ['error' => $pr->get_error_message()] : $pr, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) . '</pre></div>';
    }
    public static function cli_dispatch(array $args, array $assoc): void {
        $sub = $args[0] ?? ''; $prev = get_current_user_id(); $sw = false;
        if ($prev === 0) { $a = get_users(['role' => 'administrator', 'number' => 1, 'fields' => 'ID']); if (!empty($a[0])) { wp_set_current_user((int)$a[0]); $sw = true; } }
        try {
            switch ($sub) {
                case 'channels': $res = self::call_rest('GET', '/mad4b-distribution/v1/channels'); break;
                case 'channel': $res = self::call_rest('GET', '/mad4b-distribution/v1/channels/' . sanitize_key((string)($args[1] ?? ''))); break;
                case 'catalog-profiles': $res = self::call_rest('GET', '/mad4b-distribution/v1/catalog-profiles'); break;
                case 'catalog-preview': $res = self::call_rest('GET', '/mad4b-distribution/v1/catalog-preview/' . sanitize_title((string)($args[1] ?? ''))); break;
                case 'catalog-provision': $res = self::call_rest('POST', '/mad4b-distribution/v1/catalog-profiles/provision', $assoc); break;
                default: $res = new WP_Error('usage', 'Usage: wp mad4b distribution <channels|channel|catalog-profiles|catalog-preview|catalog-provision>'); break;
            }
            if (is_wp_error($res)) { WP_CLI::error($res->get_error_code() . ': ' . $res->get_error_message()); return; }
            WP_CLI::line(wp_json_encode($res, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        } finally { if ($sw) wp_set_current_user($prev); }
    }
}
MAD4B_Distribution_Control_Bridge_V1::boot();
endif;
