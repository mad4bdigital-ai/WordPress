<?php
defined('ABSPATH') || exit;

final class MAD4B_SEO_Opportunities_Abilities {
    public static function boot(): void {
        add_action('wp_abilities_api_categories_init', [__CLASS__, 'register_category']);
        add_action('wp_abilities_api_init', [__CLASS__, 'register_abilities']);
    }
    public static function register_category(): void {
        if (function_exists('wp_register_ability_category') && (!function_exists('wp_has_ability_category') || !wp_has_ability_category('mad4b-seo-intelligence'))) {
            wp_register_ability_category('mad4b-seo-intelligence', ['label' => 'MAD4B SEO Intelligence', 'description' => 'MAD4B SEO discovery and opportunities.']);
        }
    }
    public static function dispatch(array $args) {
        $req = new WP_REST_Request('GET', '/mad4b-seo/v1/opportunities');
        if (isset($args['page'])) { $req->set_param('page', max(1, absint($args['page']))); }
        if (isset($args['limit'])) { $req->set_param('limit', max(1, min(100, absint($args['limit'])))); }
        $res = rest_do_request($req);
        return $res->is_error() ? $res->as_error() : $res->get_data();
    }
    public static function register_abilities(): void {
        if (!function_exists('wp_register_ability')) return;
        wp_register_ability('mad4b/seo-opportunities-list', [
            'label' => 'SEO Opportunities List',
            'description' => 'List paginated SEO opportunities from mad4b-seo/v1/opportunities.',
            'category' => 'mad4b-seo-intelligence',
            'input_schema' => [
                'type' => 'object',
                'properties' => [
                    'page' => ['type' => 'integer', 'default' => 1],
                    'limit' => ['type' => 'integer', 'default' => 20],
                ],
            ],
            'output_schema' => ['type' => 'object'],
            'execute_callback' => static fn($input = []) => self::dispatch(is_array($input) ? $input : []),
            'permission_callback' => static fn() => current_user_can('manage_options'),
            'meta' => ['show_in_rest' => true, 'annotations' => ['readonly' => true, 'idempotent' => true]],
        ]);
    }
}
MAD4B_SEO_Opportunities_Abilities::boot();
