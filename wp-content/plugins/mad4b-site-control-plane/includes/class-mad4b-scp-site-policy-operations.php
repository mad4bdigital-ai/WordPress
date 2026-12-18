<?php
defined('ABSPATH') || exit;

final class MAD4B_SCP_Site_Policy_Operations
{
    public const NS = 'mad4b/v1';
    public const REV_PREFIX = 'mad4b_scp_policy_op_rev_';
    public const AUDIT_OPTION = 'mad4b_scp_site_policy_ops_audit_v1';

    private const SITE_OPTIONS = [
        'look-and-feel' => ['option' => 'look-and-feel', 'clear_elementor' => true],
        'contact-and-help-info' => ['option' => 'contact-and-help-info', 'clear_elementor' => true],
        'service-activation' => ['option' => 'service-activation', 'clear_elementor' => true],
        'booking_experience_global_policy' => ['option' => 'booking_experience_global_policy', 'clear_elementor' => false],
        'abk-date-formats' => ['option' => 'abk-date-formats', 'clear_elementor' => false],
        'abk-selling-options' => ['option' => 'abk-selling-options', 'clear_elementor' => false],
        'global-offers' => ['option' => 'global-offers', 'clear_elementor' => true],
        'company-communication-operations' => ['option' => 'company-communication-operations', 'clear_elementor' => false],
    ];

    private const DOMAIN_POLICIES = [
        'stay-inventory-sales' => 'mad4b_stay_inventory_sales_policy_v1',
        'hotel-meal-base' => 'mad4b_hotel_meal_base_policy_v1',
        'accommodation-weight' => 'mad4b_accommodation_weight_policy_global_v1',
        'age-occupancy-product-types' => 'mad4b_age_occupancy_policy_product_types_v1',
        'brand-surface' => 'mad4b_brand_surface_policy_v1',
        'market-targeting' => 'mad4b_scp_market_targeting_policy_v1',
        'pricing-registry' => 'mad4b_company_policy_registry_v2',
        'commerce-policy-registry' => 'commerce_company_policy_registry_v1',
        'smart-seo-registry' => 'mad4b_smart_seo_policy_registry_v1',
        'readiness-email-policy' => 'mad4b_readiness_email_policy_v1',
        'company-operations-policy' => 'company-operations-policies',
    ];

    public static function boot(): void
    {
        add_action('rest_api_init', [__CLASS__, 'routes'], 32);
        add_action('wp_abilities_api_init', [__CLASS__, 'register_abilities'], 46);
    }

    public static function can_manage($input = null): bool
    {
        return current_user_can('mad4b_manage_company_operations') || current_user_can('manage_options');
    }

    private static function rev_key(string $opt): string { return self::REV_PREFIX . md5($opt); }
    private static function get_rev(string $opt): int { return absint(get_option(self::rev_key($opt), 0)); }

    private static function count_non_empty($val): int
    {
        if (!is_array($val)) return 0;
        $n = 0;
        foreach ($val as $v) if (is_array($v) ? !empty($v) : ($v !== '' && $v !== null)) $n++;
        return $n;
    }

    private static function check_keys(array $patch)
    {
        foreach (array_keys($patch) as $k) {
            if (!is_string($k) || trim($k) === '') return new WP_Error('invalid_key', 'Keys must be non-empty strings.', ['status' => 422]);
            if (preg_match('/(password|passwd|secret|api_key|private_key|oauth_token|access_token|refresh_token)/i', $k))
                return new WP_Error('secret_key_rejected', "Credential key '$k' rejected.", ['status' => 422]);
        }
        return true;
    }

    public static function list_site_options(): array
    {
        $items = [];
        foreach (self::SITE_OPTIONS as $slug => $m) {
            $raw = get_option($m['option'], null);
            $items[$slug] = ['option' => $m['option'], 'exists' => is_array($raw), 'total_keys' => is_array($raw) ? count($raw) : 0, 'non_empty_keys' => self::count_non_empty($raw), 'revision' => self::get_rev($m['option'])];
        }
        return ['contract' => 'mad4b.site-options.index.v1', 'pages' => $items];
    }

    public static function read_site_option(string $page)
    {
        if (!isset(self::SITE_OPTIONS[$page])) return new WP_Error('not_allowed', "Site option '$page' not allowlisted.", ['status' => 404]);
        $opt = self::SITE_OPTIONS[$page]['option'];
        $raw = get_option($opt, []);
        $exists = is_array($raw) && $raw !== [];
        if (!is_array($raw)) $raw = [];
        return ['contract' => 'mad4b.site-options.v1', 'page' => $page, 'option' => $opt, 'exists' => $exists, 'revision' => self::get_rev($opt), 'total_keys' => count($raw), 'non_empty_keys' => self::count_non_empty($raw), 'values' => $raw];
    }

    public static function update_site_option(string $page, array $patch, ?int $rev = null, bool $dry = false)
    {
        if (!isset(self::SITE_OPTIONS[$page])) return new WP_Error('not_allowed', "Site option '$page' not allowlisted.", ['status' => 404]);
        $c = self::check_keys($patch); if (is_wp_error($c)) return $c;
        $m = self::SITE_OPTIONS[$page];
        return self::apply_patch('site-option', $page, $m['option'], $patch, $rev, $dry, (bool)$m['clear_elementor']);
    }

    public static function list_domain_policies(): array
    {
        $items = [];
        foreach (self::DOMAIN_POLICIES as $slug => $opt) {
            $raw = get_option($opt, null);
            $items[$slug] = ['option' => $opt, 'exists' => is_array($raw), 'total_keys' => is_array($raw) ? count($raw) : 0, 'non_empty_keys' => self::count_non_empty($raw), 'revision' => self::get_rev($opt)];
        }
        return ['contract' => 'mad4b.domain-policies.index.v1', 'policies' => $items];
    }

    public static function read_domain_policy(string $slug)
    {
        if (!isset(self::DOMAIN_POLICIES[$slug])) return new WP_Error('not_allowed', "Domain policy '$slug' not allowlisted.", ['status' => 404]);
        $opt = self::DOMAIN_POLICIES[$slug];
        $raw = get_option($opt, []);
        $exists = is_array($raw) && $raw !== [];
        if (!is_array($raw)) $raw = [];
        return ['contract' => 'mad4b.domain-policies.v1', 'policy' => $slug, 'option' => $opt, 'exists' => $exists, 'revision' => self::get_rev($opt), 'total_keys' => count($raw), 'non_empty_keys' => self::count_non_empty($raw), 'values' => $raw];
    }

    public static function update_domain_policy(string $slug, array $patch, ?int $rev = null, bool $dry = false)
    {
        if (!isset(self::DOMAIN_POLICIES[$slug])) return new WP_Error('not_allowed', "Domain policy '$slug' not allowlisted.", ['status' => 404]);
        $c = self::check_keys($patch); if (is_wp_error($c)) return $c;
        return self::apply_patch('domain-policy', $slug, self::DOMAIN_POLICIES[$slug], $patch, $rev, $dry, false);
    }

    private static function apply_patch(string $family, string $slug, string $opt, array $patch, ?int $expRev, bool $dry, bool $clearEl)
    {
        global $wpdb;
        if (empty($patch)) return new WP_Error('empty_patch', 'Provide a non-empty values object.', ['status' => 422]);
        $lock = 'mad4b:policy-op:' . get_current_blog_id() . ':' . md5($opt);
        if ((int)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 5)', $lock)) !== 1)
            return new WP_Error('busy', 'Concurrent policy update in progress.', ['status' => 423]);

        try {
            $rev = self::get_rev($opt);
            if ($expRev !== null && $expRev !== $rev) return new WP_Error('revision_conflict', "Expected $expRev, current $rev.", ['status' => 409]);
            $existing = get_option($opt, []);
            if (!is_array($existing)) $existing = [];
            $changed = [];
            foreach ($patch as $k => $v) if (($existing[$k] ?? null) !== $v) $changed[] = $k;
            if ($dry) return ['family' => $family, 'slug' => $slug, 'option' => $opt, 'dry_run' => true, 'revision' => $rev, 'changed_keys' => $changed, 'changed_count' => count($changed)];

            $merged = array_merge($existing, $patch);
            update_option($opt, $merged, false);
            $after = get_option($opt, []);
            foreach ($patch as $k => $v) if (($after[$k] ?? null) !== $v) return new WP_Error('readback_mismatch', "Readback mismatch for $opt.$k.", ['status' => 502]);

            $newRev = $rev + 1;
            update_option(self::rev_key($opt), $newRev, false);
            $audit = get_option(self::AUDIT_OPTION, []);
            if (!is_array($audit)) $audit = [];
            $audit[] = ['at' => current_time('mysql', true), 'actor' => get_current_user_id(), 'family' => $family, 'slug' => $slug, 'option' => $opt, 'revision' => $newRev, 'changed_keys' => $changed];
            update_option(self::AUDIT_OPTION, array_slice($audit, -200), false);

            if ($clearEl) {
                $wpdb->query("DELETE FROM {$wpdb->postmeta} WHERE meta_key = '_elementor_element_cache'");
                do_action('litespeed_purge_all');
            }
            $out = ($family === 'site-option') ? self::read_site_option($slug) : self::read_domain_policy($slug);
            $out['changed_keys'] = $changed;
            $out['changed_count'] = count($changed);
            return $out;
        } finally {
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
        }
    }

    public static function routes(): void
    {
        $perm = [__CLASS__, 'can_manage'];
        $wrap = static function ($out) { if (is_wp_error($out)) return $out; $r = rest_ensure_response($out); $r->header('Cache-Control', 'private, no-store'); return $r; };
        register_rest_route(self::NS, '/admin/site-options', ['methods' => 'GET', 'permission_callback' => $perm, 'callback' => static fn() => $wrap(self::list_site_options())]);
        register_rest_route(self::NS, '/admin/site-options/(?P<page>[a-z0-9_-]+)', [
            ['methods' => 'GET', 'permission_callback' => $perm, 'callback' => static fn($r) => $wrap(self::read_site_option((string)$r['page']))],
            ['methods' => 'PATCH', 'permission_callback' => $perm, 'callback' => static function ($r) use ($wrap) {
                $d = $r->get_json_params(); if (!is_array($d)) $d = [];
                return $wrap(self::update_site_option((string)$r['page'], is_array($d['values'] ?? null) ? $d['values'] : [], isset($d['expected_revision']) ? (int)$d['expected_revision'] : null, !empty($d['dry_run'])));
            }],
        ]);
        register_rest_route(self::NS, '/admin/domain-policies', ['methods' => 'GET', 'permission_callback' => $perm, 'callback' => static fn() => $wrap(self::list_domain_policies())]);
        register_rest_route(self::NS, '/admin/domain-policies/(?P<policy>[a-z0-9_-]+)', [
            ['methods' => 'GET', 'permission_callback' => $perm, 'callback' => static fn($r) => $wrap(self::read_domain_policy((string)$r['policy']))],
            ['methods' => 'PATCH', 'permission_callback' => $perm, 'callback' => static function ($r) use ($wrap) {
                $d = $r->get_json_params(); if (!is_array($d)) $d = [];
                return $wrap(self::update_domain_policy((string)$r['policy'], is_array($d['values'] ?? null) ? $d['values'] : [], isset($d['expected_revision']) ? (int)$d['expected_revision'] : null, !empty($d['dry_run'])));
            }],
        ]);
    }

    public static function register_abilities(): void
    {
        if (!function_exists('wp_register_ability')) return;
        $metaR = ['public' => false, 'show_in_rest' => true, 'mcp' => ['public' => false, 'type' => 'tool', 'surface' => 'admin'], 'annotations' => ['readonly' => true, 'destructive' => false, 'idempotent' => true]];
        $metaW = ['public' => false, 'show_in_rest' => true, 'mcp' => ['public' => false, 'type' => 'tool', 'surface' => 'admin'], 'annotations' => ['readonly' => false, 'destructive' => false, 'idempotent' => true]];
        wp_register_ability('mad4b/site-options-read', [
            'label' => 'Read Governed Site Options', 'description' => 'List or read allowlisted site options pages.',
            'category' => 'mad4b-read', 'permission_callback' => [__CLASS__, 'can_manage'], 'meta' => $metaR,
            'input_schema' => ['type' => 'object', 'properties' => ['page' => ['type' => 'string']], 'additionalProperties' => false],
            'output_schema' => ['type' => 'object', 'additionalProperties' => true],
            'execute_callback' => static fn($i = null) => !empty($i['page']) ? self::read_site_option((string)$i['page']) : self::list_site_options(),
        ]);
        wp_register_ability('mad4b/site-options-update', [
            'label' => 'Update Governed Site Options', 'description' => 'Apply validated partial updates to an allowlisted site options page.',
            'category' => 'mad4b-write', 'permission_callback' => [__CLASS__, 'can_manage'], 'meta' => $metaW,
            'input_schema' => ['type' => 'object', 'required' => ['page','values'], 'properties' => ['page' => ['type' => 'string'], 'values' => ['type' => 'object', 'additionalProperties' => true], 'expected_revision' => ['type' => 'integer'], 'dry_run' => ['type' => 'boolean']], 'additionalProperties' => false],
            'output_schema' => ['type' => 'object', 'additionalProperties' => true],
            'execute_callback' => static fn($i = null) => self::update_site_option((string)($i['page'] ?? ''), is_array($i['values'] ?? null) ? $i['values'] : [], isset($i['expected_revision']) ? (int)$i['expected_revision'] : null, !empty($i['dry_run'])),
        ]);
        wp_register_ability('mad4b/domain-policies-read', [
            'label' => 'Read Domain Policies', 'description' => 'List or read allowlisted domain policy registries.',
            'category' => 'mad4b-read', 'permission_callback' => [__CLASS__, 'can_manage'], 'meta' => $metaR,
            'input_schema' => ['type' => 'object', 'properties' => ['policy' => ['type' => 'string']], 'additionalProperties' => false],
            'output_schema' => ['type' => 'object', 'additionalProperties' => true],
            'execute_callback' => static fn($i = null) => !empty($i['policy']) ? self::read_domain_policy((string)$i['policy']) : self::list_domain_policies(),
        ]);
        wp_register_ability('mad4b/domain-policies-update', [
            'label' => 'Update Domain Policies', 'description' => 'Apply validated partial updates to an allowlisted domain policy registry.',
            'category' => 'mad4b-write', 'permission_callback' => [__CLASS__, 'can_manage'], 'meta' => $metaW,
            'input_schema' => ['type' => 'object', 'required' => ['policy','values'], 'properties' => ['policy' => ['type' => 'string'], 'values' => ['type' => 'object', 'additionalProperties' => true], 'expected_revision' => ['type' => 'integer'], 'dry_run' => ['type' => 'boolean']], 'additionalProperties' => false],
            'output_schema' => ['type' => 'object', 'additionalProperties' => true],
            'execute_callback' => static fn($i = null) => self::update_domain_policy((string)($i['policy'] ?? ''), is_array($i['values'] ?? null) ? $i['values'] : [], isset($i['expected_revision']) ? (int)$i['expected_revision'] : null, !empty($i['dry_run'])),
        ]);
    }
}
MAD4B_SCP_Site_Policy_Operations::boot();
