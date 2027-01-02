<?php
namespace Commerce\Composition;

defined('ABSPATH') || exit;

final class CompanyPolicyLibraryRest
{
    public const NS = 'commerce-composition/v1';
    public const OPTION = 'mad4b-company-policy-library';
    public const REVISION_OPTION = 'mad4b_company_policy_library_revision_v1';
    public const AUDIT_OPTION = 'mad4b_company_policy_library_audit_v1';
    public const CONTRACT = 'commerce.company-policy-library.v1';

    private const POLICY_TYPES = ['booking','cancellation','children','accommodation','pricing','tipping','force_majeure','general'];
    private const LOCALES = ['en','fr','de','es','it','ar'];
    private const LEGAL_SCALARS = [
        'commerce_advance_mode','commerce_advance_percent','commerce_balance_due_mode','commerce_balance_due_days',
        'commerce_refund_method','commerce_refund_fee_mode','commerce_refund_fee_percent','commerce_supplier_fees',
        'commerce_amendment_mode','commerce_no_show_mode','commerce_no_show_percent','commerce_force_majeure_mode',
        'commerce_short_notice_mode','commerce_cancellation_standard_status','commerce_cancellation_peak_status',
        'commerce_peak_definition','commerce_cancellation_contact','commerce_legal_rules_revision',
    ];
    private const LEGAL_BANDS = ['commerce_cancellation_standard_bands','commerce_cancellation_peak_bands'];

    public static function bootstrap(): void
    {
        add_action('rest_api_init', [self::class, 'routes'], 35);
        add_action('wp_abilities_api_init', [self::class, 'registerAbilities'], 45);
    }

    public static function canManage($input = null): bool
    {
        if (class_exists(LifecycleAccess::class) && LifecycleAccess::can('commerce_manage_policies')) return true;
        return current_user_can('manage_options');
    }

    public static function allowedKeys(): array
    {
        $keys = array_merge(self::LEGAL_SCALARS, self::LEGAL_BANDS);
        foreach (self::POLICY_TYPES as $t) {
            $keys[] = $t . '_approval';
            $keys[] = $t . '_revision';
            foreach (self::LOCALES as $l) $keys[] = $t . '_' . $l;
        }
        return $keys;
    }

    public static function snapshot(): array
    {
        $raw = get_option(self::OPTION, []);
        if (!is_array($raw)) $raw = [];
        $nonEmpty = 0;
        foreach ($raw as $v) if (is_array($v) ? !empty($v) : trim((string)$v) !== '') $nonEmpty++;
        return [
            'contract' => self::CONTRACT, 'option' => self::OPTION,
            'revision' => absint(get_option(self::REVISION_OPTION, 0)),
            'total_keys' => count($raw), 'non_empty_keys' => $nonEmpty,
            'policy_types' => self::POLICY_TYPES, 'locales' => self::LOCALES, 'values' => $raw,
        ];
    }

    private static function validateBands($bands, string $key)
    {
        if (!is_array($bands)) return new \WP_Error('invalid_bands', "$key must be an array.", ['status' => 422]);
        $clean = [];
        foreach ($bands as $i => $row) {
            if (!is_array($row) || !isset($row['min_days'], $row['max_days'], $row['fee_percent']))
                return new \WP_Error('invalid_band_row', "$key[$i] requires min_days, max_days, fee_percent.", ['status' => 422]);
            $min = (int)$row['min_days']; $max = (int)$row['max_days']; $fee = (float)$row['fee_percent'];
            if ($min < 0 || $max < $min || $fee < 0 || $fee > 100)
                return new \WP_Error('invalid_band_bounds', "$key[$i] out of range.", ['status' => 422]);
            $clean[] = ['min_days' => $min, 'max_days' => $max, 'fee_percent' => ($fee == (int)$fee) ? (int)$fee : $fee];
        }
        return $clean;
    }

    public static function applyPatch(array $patch, ?int $expectedRevision = null, bool $dryRun = false)
    {
        global $wpdb;
        if (empty($patch)) return new \WP_Error('empty_patch', 'Provide a non-empty values object.', ['status' => 422]);
        $unknown = array_diff(array_keys($patch), self::allowedKeys());
        if (!empty($unknown)) return new \WP_Error('keys_invalid', 'Unsupported keys: ' . implode(', ', array_slice($unknown, 0, 10)), ['status' => 422]);

        $sanitized = [];
        foreach ($patch as $k => $v) {
            if (in_array($k, self::LEGAL_BANDS, true)) {
                $b = self::validateBands($v, $k);
                if (is_wp_error($b)) return $b;
                $sanitized[$k] = $b;
            } else {
                if (!is_scalar($v) && $v !== null) return new \WP_Error('value_invalid', "$k must be scalar.", ['status' => 422]);
                $s = (string)($v ?? '');
                if (substr($k, -9) === '_approval' && !in_array($s, ['approved','draft','pending',''], true))
                    return new \WP_Error('approval_invalid', "$k must be approved, draft, or pending.", ['status' => 422]);
                $sanitized[$k] = $s;
            }
        }

        $lockKey = 'mad4b:company-policy-library:' . get_current_blog_id();
        if ((int)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 5)', $lockKey)) !== 1)
            return new \WP_Error('busy', 'Concurrent policy library update in progress.', ['status' => 423]);

        try {
            $rev = absint(get_option(self::REVISION_OPTION, 0));
            if ($expectedRevision !== null && $expectedRevision !== $rev)
                return new \WP_Error('revision_conflict', "Expected $expectedRevision, current $rev.", ['status' => 409]);

            $existing = get_option(self::OPTION, []);
            if (!is_array($existing)) $existing = [];
            $changed = [];
            foreach ($sanitized as $k => $v) if (($existing[$k] ?? null) !== $v) $changed[] = $k;

            if ($dryRun) return ['contract' => self::CONTRACT, 'dry_run' => true, 'revision' => $rev, 'changed_keys' => $changed, 'changed_count' => count($changed)];

            $merged = array_merge($existing, $sanitized);
            update_option(self::OPTION, $merged, false);
            $after = get_option(self::OPTION, []);
            foreach ($sanitized as $k => $v) {
                if (($after[$k] ?? null) !== $v) return new \WP_Error('readback_mismatch', "Readback mismatch for $k.", ['status' => 502]);
            }

            $newRev = $rev + 1;
            update_option(self::REVISION_OPTION, $newRev, false);
            $audit = get_option(self::AUDIT_OPTION, []);
            if (!is_array($audit)) $audit = [];
            $audit[] = ['at' => current_time('mysql', true), 'actor' => get_current_user_id(), 'revision' => $newRev, 'changed_keys' => $changed];
            update_option(self::AUDIT_OPTION, array_slice($audit, -100), false);

            $wpdb->query("DELETE FROM {$wpdb->postmeta} WHERE meta_key = '_elementor_element_cache'");
            if (class_exists('MAD4B_Cache_Lifecycle_Controller') && method_exists('MAD4B_Cache_Lifecycle_Controller', 'safe_purge_all')) {
                MAD4B_Cache_Lifecycle_Controller::safe_purge_all('company_policy_library_rest');
            } else {
                do_action('litespeed_purge_all'); // mad4b-ci-allow: fallback_when_lifecycle_controller_absent
            }

            $snap = self::snapshot();
            $snap['changed_keys'] = $changed;
            $snap['changed_count'] = count($changed);
            return $snap;
        } finally {
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lockKey));
        }
    }

    public static function routes(): void
    {
        register_rest_route(self::NS, '/management/company-policy-library', [
            ['methods' => 'GET', 'permission_callback' => [self::class, 'canManage'], 'callback' => static function () {
                $r = rest_ensure_response(self::snapshot()); $r->header('Cache-Control', 'private, no-store'); return $r;
            }],
            ['methods' => 'PATCH', 'permission_callback' => [self::class, 'canManage'], 'callback' => static function ($req) {
                $d = $req->get_json_params(); if (!is_array($d)) $d = [];
                $out = self::applyPatch(isset($d['values']) && is_array($d['values']) ? $d['values'] : [], isset($d['expected_revision']) ? (int)$d['expected_revision'] : null, !empty($d['dry_run']));
                if (is_wp_error($out)) return $out;
                $r = rest_ensure_response($out); $r->header('Cache-Control', 'private, no-store'); return $r;
            }],
        ]);
    }

    public static function registerAbilities(): void
    {
        if (!function_exists('wp_register_ability')) return;
        wp_register_ability('commerce-composition/company-policy-library-read', [
            'label' => 'Read Company Policy Library',
            'description' => 'Read localized customer policies, approvals, controls, and legal cancellation rules.',
            'category' => 'mad4b-read',
            'execute_callback' => static fn($i = null) => self::snapshot(),
            'permission_callback' => [self::class, 'canManage'],
            'input_schema' => ['type' => 'object', 'properties' => (object)[], 'additionalProperties' => false],
            'output_schema' => ['type' => 'object', 'additionalProperties' => true],
            'meta' => ['public' => false, 'show_in_rest' => true, 'mcp' => ['public' => false, 'type' => 'tool', 'surface' => 'admin'], 'annotations' => ['readonly' => true, 'destructive' => false, 'idempotent' => true]],
        ]);
        wp_register_ability('commerce-composition/company-policy-library-update', [
            'label' => 'Update Company Policy Library',
            'description' => 'Apply validated partial updates to customer policies, approvals, and legal cancellation rules.',
            'category' => 'mad4b-write',
            'execute_callback' => static fn($i = null) => self::applyPatch(is_array($i['values'] ?? null) ? $i['values'] : [], isset($i['expected_revision']) ? (int)$i['expected_revision'] : null, !empty($i['dry_run'])),
            'permission_callback' => [self::class, 'canManage'],
            'input_schema' => ['type' => 'object', 'required' => ['values'], 'properties' => ['values' => ['type' => 'object', 'additionalProperties' => true], 'expected_revision' => ['type' => 'integer'], 'dry_run' => ['type' => 'boolean']], 'additionalProperties' => false],
            'output_schema' => ['type' => 'object', 'additionalProperties' => true],
            'meta' => ['public' => false, 'show_in_rest' => true, 'mcp' => ['public' => false, 'type' => 'tool', 'surface' => 'admin'], 'annotations' => ['readonly' => false, 'destructive' => false, 'idempotent' => true]],
        ]);
    }
}
