<?php
/**
 * Governed REST & WP Abilities facade for Dynamic Pricing Controls
 * (status, dimensions, published tour previews, hybrid policy bindings).
 */
defined('ABSPATH') || exit;

if (!class_exists('MAD4B_Dynamic_Pricing_Control_REST_V1', false)):
final class MAD4B_Dynamic_Pricing_Control_REST_V1 {
    public const NS = 'mad4b-pricing-control/v1';

    public static function boot(): void {
        add_action('rest_api_init', [self::class, 'register_routes']);
        add_action('wp_abilities_api_init', [self::class, 'register_abilities']);
    }

    public static function manageable(): bool {
        return current_user_can('manage_options') || current_user_can('commerce_manage_pricing');
    }

    public static function register_routes(): void {
        foreach ([
            '/status' => 'rest_status',
            '/dimensions' => 'rest_dimensions',
            '/policy-bindings' => 'rest_policy_bindings',
            '/price-sources' => 'rest_price_sources',
        ] as $route => $cb) {
            register_rest_route(self::NS, $route, [
                'methods' => WP_REST_Server::READABLE,
                'callback' => [self::class, $cb],
                'permission_callback' => [self::class, 'manageable'],
            ]);
        }
    }

    public static function register_abilities(): void {
        if (!function_exists('wp_register_ability')) return;
        foreach ([
            'mad4b-pricing-control/status' => ['Dynamic Pricing Control Status', [self::class, 'status']],
            'mad4b-pricing-control/list-dimensions' => ['List Pricing Control Dimensions', [self::class, 'dimensions']],
            'mad4b-pricing-control/get-policy-bindings' => ['Inspect Hybrid Policy Bindings', static fn(array $in) => self::policy_bindings((string)($in['object_type'] ?? 'post'), (int)($in['object_id'] ?? 0))],
            'mad4b-pricing-control/get-price-sources' => ['List Provider Price Sources', [self::class, 'price_sources']],
        ] as $name => [$label, $cb]) {
            wp_register_ability($name, ['label' => $label, 'execute_callback' => $cb, 'permission_callback' => [self::class, 'manageable']]);
        }
    }

    public static function status(): array {
        $slugs = ['dynamic-pricing-controls'];
        if (class_exists('MAD4B_JetEngine_Pricing_Controls_Access_V1', false) && defined('MAD4B_JetEngine_Pricing_Controls_Access_V1::SOURCE_SLUG')) {
            $src = MAD4B_JetEngine_Pricing_Controls_Access_V1::SOURCE_SLUG;
            if (!in_array($src, $slugs, true)) $slugs[] = $src;
        }
        return [
            'status' => 'ok',
            'options_slugs' => $slugs,
            'engines' => [
                'pricing_lab' => class_exists('MAD4B_JetEngine_Pricing_Lab_V1', false),
                'dimensions' => class_exists('MAD4B_JetEngine_Pricing_Dimensions_V1', false),
                'published_tours_preview' => class_exists('MAD4B_JetEngine_Published_Tours_Preview_V1', false),
                'hybrid_policies' => class_exists('MAD4B_Hybrid_Pricing_Policies_V1', false),
                'provider_price_sources' => class_exists('MAD4B_Provider_Price_Sources_V1', false),
            ],
        ];
    }

    public static function dimensions(): array {
        if (!class_exists('MAD4B_JetEngine_Pricing_Dimensions_V1', false) || !method_exists('MAD4B_JetEngine_Pricing_Dimensions_V1', 'catalog')) {
            return ['status' => 'unavailable', 'dimensions' => []];
        }
        return ['status' => 'ok', 'dimensions' => MAD4B_JetEngine_Pricing_Dimensions_V1::catalog()];
    }

    public static function policy_bindings(string $objectType, int $objectId): array {
        if (!class_exists('MAD4B_Hybrid_Pricing_Policies_V1', false)) {
            return ['status' => 'unavailable', 'bindings' => []];
        }
        $policies = method_exists('MAD4B_Hybrid_Pricing_Policies_V1', 'policies') ? MAD4B_Hybrid_Pricing_Policies_V1::policies() : [];
        $refs = ($objectId > 0 && method_exists('MAD4B_Hybrid_Pricing_Policies_V1', 'read_refs'))
            ? MAD4B_Hybrid_Pricing_Policies_V1::read_refs($objectType === 'term' ? 'term' : 'post', $objectId)
            : [];
        return ['status' => 'ok', 'object_type' => $objectType, 'object_id' => $objectId, 'policies' => $policies, 'refs' => $refs];
    }

    public static function price_sources(): array {
        if (!class_exists('MAD4B_Provider_Price_Sources_V1', false) || !method_exists('MAD4B_Provider_Price_Sources_V1', 'state')) {
            return ['status' => 'unavailable', 'state' => []];
        }
        return ['status' => 'ok', 'state' => MAD4B_Provider_Price_Sources_V1::state()];
    }

    public static function rest_status(): WP_REST_Response { return new WP_REST_Response(self::status(), 200); }
    public static function rest_dimensions(): WP_REST_Response { return new WP_REST_Response(self::dimensions(), 200); }
    public static function rest_policy_bindings(WP_REST_Request $req): WP_REST_Response {
        return new WP_REST_Response(self::policy_bindings((string)$req->get_param('object_type'), (int)$req->get_param('object_id')), 200);
    }
    public static function rest_price_sources(): WP_REST_Response { return new WP_REST_Response(self::price_sources(), 200); }
}
endif;
