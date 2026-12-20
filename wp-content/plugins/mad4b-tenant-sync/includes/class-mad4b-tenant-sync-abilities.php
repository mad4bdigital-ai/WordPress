<?php
defined('ABSPATH') || exit;
if (!class_exists('MAD4B_Tenant_Sync_Abilities_V1', false)):
final class MAD4B_Tenant_Sync_Abilities_V1 {
    public static function boot(): void {
        add_action('wp_abilities_api_categories_init', [self::class, 'register_category']);
        add_action('wp_abilities_api_init', [self::class, 'register_abilities'], 45);
    }
    public static function manageable(): bool { return current_user_can('manage_options'); }
    private static function call_get(string $route, array $params = []) {
        $req = new WP_REST_Request('GET', $route);
        foreach ($params as $k => $v) $req->set_param($k, $v);
        $res = rest_do_request($req);
        return $res->is_error() ? $res->as_error() : $res->get_data();
    }
    public static function register_category(): void {
        if (function_exists('wp_register_ability_category') && (!function_exists('wp_has_ability_category') || !wp_has_ability_category('mad4b-tenant-sync'))) {
            wp_register_ability_category('mad4b-tenant-sync', ['label' => 'MAD4B Tenant Sync', 'description' => 'Read tenant sync status, effective overrides, handover inventory, and rejoin previews.']);
        }
    }
    public static function register_abilities(): void {
        if (!function_exists('wp_register_ability')) return;
        self::register_category();
        $defs = [
            'mad4b/tenant-sync-status' => ['Tenant Sync Status', 'Read tenant sync status.', '/mad4b-tenant/v1/status'],
            'mad4b/tenant-sync-effective' => ['Tenant Sync Effective State', 'Read effective resolved tenant state.', '/mad4b-tenant/v1/effective'],
            'mad4b/tenant-sync-handover-inventory' => ['Tenant Handover Inventory', 'Read tenant handover inventory.', '/mad4b-tenant/v1/handover-inventory'],
            'mad4b/tenant-sync-rejoin-preview' => ['Tenant Rejoin Diff Preview', 'Preview rejoin differences.', '/mad4b-tenant/v1/rejoin-diff-preview'],
        ];
        foreach ($defs as $name => [$label, $desc, $route]) {
            if (function_exists('wp_has_ability') && wp_has_ability($name)) continue;
            wp_register_ability($name, [
                'label' => $label, 'description' => $desc, 'category' => 'mad4b-tenant-sync',
                'input_schema' => ['type' => 'object', 'additionalProperties' => true],
                'output_schema' => ['type' => 'object', 'additionalProperties' => true],
                'execute_callback' => static fn($in = []) => self::call_get($route, is_array($in) ? $in : []),
                'permission_callback' => [self::class, 'manageable'],
                'meta' => ['show_in_rest' => true, 'mcp' => ['public' => false, 'type' => 'tool', 'surface' => 'read'], 'annotations' => ['readonly' => true, 'destructive' => false, 'idempotent' => true]],
            ]);
        }
    }
}
MAD4B_Tenant_Sync_Abilities_V1::boot();
endif;
