<?php
defined('ABSPATH') || exit;
if (!class_exists('MAD4B_Smart_SEO_Control_Bridge_V1', false)):
final class MAD4B_Smart_SEO_Control_Bridge_V1 {
    public static function boot(): void {
        add_action('wp_abilities_api_categories_init', [self::class, 'register_category']);
        add_action('wp_abilities_api_init', [self::class, 'register_abilities'], 45);
        if (defined('WP_CLI') && WP_CLI && class_exists('WP_CLI')) {
            WP_CLI::add_command('mad4b seo-intelligence', [self::class, 'cli_dispatch']);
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
        if (function_exists('wp_register_ability_category') && (!function_exists('wp_has_ability_category') || !wp_has_ability_category('mad4b-seo-intelligence'))) {
            wp_register_ability_category('mad4b-seo-intelligence', ['label' => 'MAD4B SEO Intelligence', 'description' => 'Discover, govern, generate, reconcile, and stage DFSB SEO proposals.']);
        }
    }
    public static function register_abilities(): void {
        if (!function_exists('wp_register_ability')) return;
        self::register_category();
        $defs = [
            'mad4b/seo-intelligence-status' => ['SEO Intelligence Status', 'Read SEO intelligence status.', true, static fn($in = []) => self::call_rest('GET', '/mad4b/v1/seo-intelligence/status', is_array($in) ? $in : [])],
            'mad4b/seo-intelligence-discover' => ['SEO Intelligence Discover', 'Discover indexable filter combinations.', true, static fn($in = []) => self::call_rest('GET', '/mad4b/v1/seo-intelligence/discover', is_array($in) ? $in : [])],
            'mad4b/seo-intelligence-registry' => ['SEO Intelligence Registry', 'Read SEO intelligence registry.', true, static fn($in = []) => self::call_rest('GET', '/mad4b/v1/seo-intelligence/registry', is_array($in) ? $in : [])],
            'mad4b/seo-intelligence-policies' => ['SEO Intelligence Policies', 'Read SEO intelligence policies.', true, static fn($in = []) => self::call_rest('GET', '/mad4b/v1/seo-intelligence/policies', is_array($in) ? $in : [])],
            'mad4b/seo-intelligence-proposals' => ['SEO Intelligence Proposals', 'List SEO intelligence proposals.', true, static fn($in = []) => self::call_rest('GET', '/mad4b/v1/seo-intelligence/proposals', is_array($in) ? $in : [])],
            'mad4b/seo-intelligence-proposals-generate' => ['Generate SEO Proposals', 'Generate new SEO proposals.', false, static fn($in = []) => self::call_rest('POST', '/mad4b/v1/seo-intelligence/proposals/generate', is_array($in) ? $in : [])],
            'mad4b/seo-intelligence-proposal-reconcile' => ['Reconcile SEO Proposal', 'Reconcile a 40-hex proposal ID.', false, static fn($in = []) => self::call_rest('POST', '/mad4b/v1/seo-intelligence/proposals/' . preg_replace('/[^0-9a-f]/', '', (string)($in['id'] ?? '')) . '/reconcile', is_array($in) ? $in : [])],
            'mad4b/seo-intelligence-proposal-stage' => ['Stage SEO Proposal', 'Stage a 40-hex proposal ID.', false, static fn($in = []) => self::call_rest('POST', '/mad4b/v1/seo-intelligence/proposals/' . preg_replace('/[^0-9a-f]/', '', (string)($in['id'] ?? '')) . '/stage', is_array($in) ? $in : [])],
        ];
        foreach ($defs as $name => [$label, $desc, $ro, $cb]) {
            if (function_exists('wp_has_ability') && wp_has_ability($name)) continue;
            wp_register_ability($name, [
                'label' => $label, 'description' => $desc, 'category' => 'mad4b-seo-intelligence',
                'input_schema' => ['type' => 'object', 'additionalProperties' => true],
                'output_schema' => ['type' => 'object', 'additionalProperties' => true],
                'execute_callback' => $cb, 'permission_callback' => [self::class, 'manageable'],
                'meta' => ['show_in_rest' => true, 'mcp' => ['public' => false, 'type' => 'tool', 'surface' => $ro ? 'read' : 'write'], 'annotations' => ['readonly' => $ro, 'destructive' => false, 'idempotent' => $ro]],
            ]);
        }
    }
    public static function cli_dispatch(array $args, array $assoc): void {
        $sub = $args[0] ?? ''; $prev = get_current_user_id(); $sw = false;
        if ($prev === 0) { $a = get_users(['role' => 'administrator', 'number' => 1, 'fields' => 'ID']); if (!empty($a[0])) { wp_set_current_user((int)$a[0]); $sw = true; } }
        try {
            $id = preg_replace('/[^0-9a-f]/', '', (string)($args[1] ?? ''));
            switch ($sub) {
                case 'status': $res = self::call_rest('GET', '/mad4b/v1/seo-intelligence/status', $assoc); break;
                case 'discover': $res = self::call_rest('GET', '/mad4b/v1/seo-intelligence/discover', $assoc); break;
                case 'registry': $res = self::call_rest('GET', '/mad4b/v1/seo-intelligence/registry', $assoc); break;
                case 'policies': $res = self::call_rest('GET', '/mad4b/v1/seo-intelligence/policies', $assoc); break;
                case 'proposals': $res = self::call_rest('GET', '/mad4b/v1/seo-intelligence/proposals', $assoc); break;
                case 'generate': $res = self::call_rest('POST', '/mad4b/v1/seo-intelligence/proposals/generate', $assoc); break;
                case 'reconcile': $res = self::call_rest('POST', '/mad4b/v1/seo-intelligence/proposals/' . $id . '/reconcile', $assoc); break;
                case 'stage': $res = self::call_rest('POST', '/mad4b/v1/seo-intelligence/proposals/' . $id . '/stage', $assoc); break;
                default: $res = new WP_Error('usage', 'Usage: wp mad4b seo-intelligence <status|discover|registry|policies|proposals|generate|reconcile|stage>'); break;
            }
            if (is_wp_error($res)) { WP_CLI::error($res->get_error_code() . ': ' . $res->get_error_message()); return; }
            WP_CLI::line(wp_json_encode($res, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        } finally { if ($sw) wp_set_current_user($prev); }
    }
}
MAD4B_Smart_SEO_Control_Bridge_V1::boot();
endif;
