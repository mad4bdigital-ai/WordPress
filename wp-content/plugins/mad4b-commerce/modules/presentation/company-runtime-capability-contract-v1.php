<?php
/**
 * Company-scoped, read-only runtime capability inventory.
 *
 * Execution authority belongs to the installed Booking Fulfillment, WooCommerce,
 * Master Admin and signed Host policies. This contract never grants any of it.
 */
defined('ABSPATH') || exit;

if (!class_exists('MAD4B_Company_Runtime_Capability_Contract_V1', false)) {
final class MAD4B_Company_Runtime_Capability_Contract_V1 {
    public const BOOKING_OPTION = 'etg-dynamic-pricing-controls_booking_fulfillment_mode';

    public static function runtime_mode(): string {
        $commerce = defined('MAD4B_COMMERCE_RUNTIME_ENABLED') && MAD4B_COMMERCE_RUNTIME_ENABLED === true;
        $presentation = defined('MAD4B_PRESENTATION_RUNTIME_ENABLED') && MAD4B_PRESENTATION_RUNTIME_ENABLED === true;
        return $commerce && $presentation ? 'conflict_hold' : ($commerce ? 'commerce' : ($presentation ? 'presentation' : 'disabled'));
    }

    /** Fixed read-only provider set. No arbitrary include or operation authority. */
    public static function shared_preview_load_plan(): array {
        if (!in_array(self::runtime_mode(), ['commerce', 'presentation'], true)) return [];
        return [
            ['file' => 'unit-resolver.php', 'symbol' => 'shared_product_resolve_price_unit', 'kind' => 'function'],
            ['file' => 'shared-extra-unit-v1.php', 'symbol' => 'Shared_Extra_Unit_V1', 'kind' => 'class'],
        ];
    }

    /**
     * Resolve the existing selected pricing group without mixing legacy and
     * relocated trees. Path resolution never selects a runtime mode.
     */
    public static function shared_pricing_root(array $files): ?string {
        if (!$files) return null;
        foreach ($files as $file) {
            if (!is_string($file) || !preg_match('/^[a-zA-Z0-9._-]+\.php$/D', $file)) return null;
        }
        $root = self::shared_provider_root(array_map(static fn($file) => 'pricing/' . $file, $files));
        return $root === null ? null : $root . 'pricing/';
    }

    /**
     * Locate a complete, explicitly selected provider group. The caller owns
     * the file plan and admission; this method neither includes files nor
     * selects a runtime mode. An incomplete legacy group is not mixed with
     * the relocated tree.
     */
    public static function shared_provider_root(array $files): ?string {
        if (!$files || !defined('WPMU_PLUGIN_DIR')) return null;
        foreach ($files as $file) {
            if (!is_string($file) || !preg_match('~^[a-zA-Z0-9._-]+(?:/[a-zA-Z0-9._-]+)*\.php$~D', $file)) return null;
            foreach (explode('/', $file) as $part) {
                if ($part === '.' || $part === '..') return null;
            }
        }
        return self::selected_shared_root($files);
    }

    /**
     * Reuse the original Form 6 stay and occupancy providers. No quote or
     * booking authority is granted. Keep stay endpoint registration on the
     * original Commerce boot lane; occupancy is requested lazily by consumers.
     */
    public static function load_form6_stay_provider(bool $withStay = false): bool {
        $commerce = defined('MAD4B_COMMERCE_RUNTIME_ENABLED') && MAD4B_COMMERCE_RUNTIME_ENABLED === true;
        $presentation = defined('MAD4B_PRESENTATION_RUNTIME_ENABLED') && MAD4B_PRESENTATION_RUNTIME_ENABLED === true;
        if ($withStay ? !$commerce : (!$commerce && !$presentation)) return false;
        $plan = [
            'adapters/presentation-form6-occupancy-policy-v1.php' => [
                'shared_form6_verified_rate_parent_v1','shared_form6_stay_ui_contract_v1',
                'shared_form6_accommodation_policy_v1',
            ],
            'adapters/presentation-form6-stay-options-v1.php' => [
                'shared_form6_stay_stage','shared_form6_stay_catalog','shared_form6_review_stays',
            ],
        ];
        $wanted = [$withStay ? array_key_last($plan) : array_key_first($plan)];
        $stayLoaded = count(array_filter($plan[array_key_last($plan)], 'function_exists')) > 0;
        // A presentation-only occupancy consumer does not require the optional
        // stay endpoint file unless that endpoint is already loaded.
        $root = self::shared_provider_root($withStay || $stayLoaded ? array_keys($plan) : $wanted);
        if ($root === null) return false;
        foreach ($plan as $file => $symbols) {
            $count = count(array_filter($symbols, 'function_exists'));
            if ($count !== 0 && $count !== count($symbols)) return false;
            if ($count) {
                $expected = realpath($root . $file);
                foreach ($symbols as $symbol) {
                    $actual = (new ReflectionFunction($symbol))->getFileName();
                    if (!$actual || realpath($actual) !== $expected) return false;
                }
            }
        }
        foreach ($wanted as $file) {
            if (function_exists($plan[$file][0])) continue;
            require_once $root . $file;
            foreach ($plan[$file] as $symbol) if (!function_exists($symbol)) return false;
        }
        return true;
    }

    /** File and URL are resolved from one source; existence is not runtime readiness. */
    public static function shared_asset(string $file): ?array {
        if (!preg_match('/^[a-zA-Z0-9_-][a-zA-Z0-9._-]*\.(?:js|css)$/D', $file)) return null;
        if (!defined('WPMU_PLUGIN_DIR')) return null;
        $relative = 'assets/' . $file;
        $root = self::selected_shared_root([$relative]);
        if ($root === null) return null;
        $path = $root . $relative;
        if ($root === WPMU_PLUGIN_DIR . '/shared-product-core/') {
            $url = defined('WPMU_PLUGIN_URL')
                ? rtrim(WPMU_PLUGIN_URL, '/') . '/shared-product-core/' . $relative
                : content_url('mu-plugins/shared-product-core/' . $relative);
            $source = 'legacy_mu';
        } else {
            $url = plugins_url('legacy-mu-tree/shared-product-core/' . $relative,
                dirname(__DIR__, 2) . '/mad4b-commerce.php');
            $source = 'packaged_commerce';
        }
        $version = filemtime($path);
        if ($version === false) return null;
        return ['path'=>$path,'url'=>$url,'version'=>(string)$version,'source'=>$source];
    }

    /** Distinguish disk presence from request-local registration and enqueue. */
    public static function shared_asset_observation(string $file, string $handle = ''): array {
        $asset = self::shared_asset($file);
        $isStyle = str_ends_with($file, '.css');
        $status = $isStyle ? 'wp_style_is' : 'wp_script_is';
        $observable = $handle !== '' && function_exists($status);
        return [
            'present' => $asset !== null,
            'source' => $asset['source'] ?? null,
            'registered' => $observable ? $status($handle, 'registered') : null,
            'enqueued' => $observable ? $status($handle, 'enqueued') : null,
            'browser_verified' => false,
        ];
    }

    /** Shared physical resolution only; callers retain their own eligibility. */
    private static function selected_shared_root(array $files): ?string {
        $legacy = WPMU_PLUGIN_DIR . '/shared-product-core/';
        $portable = dirname(__DIR__, 2) . '/legacy-mu-tree/shared-product-core/';
        $legacyPresent = false;
        foreach ($files as $file) {
            if (file_exists($legacy . $file) || is_link($legacy . $file)) $legacyPresent = true;
        }
        $root = $legacyPresent ? $legacy : $portable;
        foreach ($files as $file) {
            if (!is_file($root . $file) || !is_readable($root . $file) || is_link($root . $file)) return null;
        }
        return $root;
    }

    /** Original read-only price projection providers, owned by Commerce. */
    public static function presentation_projection_load_plan(): array {
        if (self::runtime_mode() !== 'presentation') return [];
        return [
            ['file'=>'currency-provider.php','symbols'=>['pricing_public_fx_snapshot','pricing_public_fx_rate']],
            ['file'=>'rate-locale-policy.php','symbols'=>['shared_product_rate_locale_decision']],
            ['file'=>'jetengine-policy-provider.php','symbols'=>['shared_product_jet_policy_raw','shared_product_jet_policy_raw_uncached','shared_product_jet_policy_json','shared_product_financial_policies','shared_product_mode_policy_defaults_v1','shared_product_apply_mode_defaults_v1','shared_product_mode_policies','shared_product_mode_policies_uncached','shared_product_structured_policy_rows','shared_product_structured_mode_policies','shared_product_structured_financial_policies','shared_product_validate_policy_contract']],
            ['file'=>'source-resolution-policy.php','symbols'=>['shared_product_price_source_policy','shared_product_price_source_policy_uncached','shared_product_resolve_price_sources']],
            ['file'=>'group-tier-policy.php','symbols'=>['shared_product_group_tier_preview','shared_product_group_tier_from_taxonomy']],
            ['file'=>'price-presenter.php','symbols'=>['pricing_display_currency','pricing_currency_convert','pricing_currency_markup','pricing_post_currency_display']],
            ['file'=>'rate-date-eligibility-readonly-v1.php','symbols'=>['shared_product_booking_v2_rate_iso','shared_product_booking_v2_rate_effective_window','shared_product_booking_v2_rate_covers_date','shared_product_booking_v2_rate_covers_window']],
            ['file'=>'price-resolver.php','symbols'=>['pricing_price_amount','shared_product_card_date_policy','pricing_rate_presentation','pricing_price_html','pricing_tour_price_projection']],
        ];
    }

    public static function load_presentation_projection_group(): string {
        return self::load_function_group(self::presentation_projection_load_plan());
    }

    /** Existing presentation-only preview group. Preserve original include order. */
    public static function presentation_preview_load_plan(): array {
        if (self::runtime_mode() !== 'presentation') return [];
        return [
            ['file' => 'audience-resolver.php', 'symbols' => ['pricing_audience_quote', 'pricing_audience_display']],
            ['file' => 'strategy-registry.php', 'symbols' => ['shared_product_tour_context', 'shared_product_strategy_types', 'shared_product_strategy_policy', 'shared_product_resolve_strategy', 'shared_product_strategy_quote']],
            ['file' => 'quote-snapshot-readonly-v1.php', 'symbols' => ['shared_product_quote_snapshot']],
            ['file' => 'rate-date-eligibility-readonly-v1.php', 'symbols' => ['shared_product_booking_v2_rate_iso', 'shared_product_booking_v2_rate_effective_window', 'shared_product_booking_v2_rate_covers_date', 'shared_product_booking_v2_rate_covers_window']],
            ['file' => 'extra-source-quote.php', 'symbols' => ['shared_product_extra_source_visible', 'shared_product_extra_source_quote']],
        ];
    }

    /** Preflight the whole existing group before including any absent provider. */
    public static function load_presentation_preview_group(): string {
        return self::load_function_group(self::presentation_preview_load_plan());
    }

    private static function load_function_group(array $plan): string {
        if (!$plan) return 'not_applicable';
        $pending = [];
        foreach ($plan as $provider) {
            $count = count(array_filter($provider['symbols'], 'function_exists'));
            if ($count === count($provider['symbols'])) continue;
            if ($count !== 0) return 'partial_provider_conflict';
            $pending[] = $provider;
        }
        if (!$pending) return 'symbols_available';
        $root = self::shared_pricing_root(array_column($pending, 'file'));
        if ($root === null) return 'provider_missing';
        foreach ($pending as $provider) {
            require_once $root . $provider['file'];
            foreach ($provider['symbols'] as $symbol) {
                if (!function_exists($symbol)) return 'provider_unavailable';
            }
        }
        return 'symbols_available';
    }

    /** Register only the original request-local CSS presentation owner. */
    public static function load_tour_css_stability(): string {
        if (!in_array(self::runtime_mode(), ['presentation', 'commerce'], true)) return 'not_applicable';
        if (class_exists('MAD4B_Tour_Single_CSS_Stability_V1', false)) return 'existing_owner';
        if (did_action('wp')) return 'registration_already_completed';
        $file = dirname(__DIR__) . '/commerce/378-mad4b-tour-single-css-stability.php';
        if (!is_file($file) || !is_readable($file)) return 'provider_missing';
        require_once $file;
        return class_exists('MAD4B_Tour_Single_CSS_Stability_V1', false) ? 'loaded' : 'provider_unavailable';
    }

    /** Existing UI-only adapters, fixed paths and original priorities. */
    public static function presentation_ui_load_plan(): array {
        $mode = self::runtime_mode();
        if (!in_array($mode, ['presentation', 'commerce'], true)) return [];
        $plan = [
            ['file' => 'pricing-header-switcher.php', 'priority' => 15, 'symbols' => ['pricing_render_currency_header'], 'shortcode' => 'pricing_header_switcher'],
        ];
        if ($mode === 'presentation') {
            $plan[] = ['file' => 'local-tour-public-price-v1.php', 'priority' => 25, 'symbols' => ['shared_lab_tour_price_resolve', 'shared_lab_tour_price_resolve_uncached'], 'shortcode' => 'etg_dynamic_tour_price'];
        }
        return $plan;
    }

    public static function load_presentation_ui(int $priority): string {
        foreach (self::presentation_ui_load_plan() as $provider) {
            if ($provider['priority'] !== $priority) continue;
            if (shortcode_exists($provider['shortcode'])) return 'existing_shortcode_owner';
            $count = count(array_filter($provider['symbols'], 'function_exists'));
            if ($count === count($provider['symbols'])) return 'existing_symbol_owner';
            if ($count !== 0) return 'partial_provider_conflict';
            $file = dirname(__DIR__) . '/commerce/' . $provider['file'];
            if (!is_file($file) || !is_readable($file)) return 'provider_missing';
            require_once $file;
            foreach ($provider['symbols'] as $symbol) {
                if (!function_exists($symbol)) return 'provider_unavailable';
            }
            return 'symbols_available';
        }
        return 'not_applicable';
    }

    /** Same policy owner in Commerce and Presentation; no new mutation authority. */
    public static function load_adaptive_policy_projection(): string {
        if(!in_array(self::runtime_mode(),['commerce','presentation'],true))return 'not_applicable';
        if(!defined('MAD4B_Company_Adaptive_Controls::OWNER'))return 'legacy_or_missing_owner';
        foreach(['company-adaptive-pricing-bridge-v1.php','company-adaptive-listing-policy-v1.php'] as $file){
            if(!is_readable(__DIR__.'/'.$file))return 'provider_missing';
        }
        require_once __DIR__.'/company-adaptive-pricing-bridge-v1.php';
        require_once __DIR__.'/company-adaptive-listing-policy-v1.php';
        MAD4B_Company_Adaptive_Listing_Policy_V1::boot();
        return function_exists('mad4b_company_adaptive_pricing_resolve')?'symbols_available':'provider_unavailable';
    }

    /** Existing operational fallback eligibility only; not write authorization.
     * A conflicting or disabled runtime must not select fallback providers.
     */
    public static function operational_provider_fallback_enabled(): bool {
        return in_array(self::runtime_mode(), ['commerce', 'presentation'], true);
    }

    /** Existing early Commerce phases. Ordering only, not admission or write authority. */
    public static function commerce_phase_order(): array {
        return [
            '00-foundation.php',
            '10-financial.php',
            '20-pricing.php',
            '30-presentation.php',
            '40-booking-and-filters.php',
        ];
    }

    public static function snapshot(): array {
        $mode = self::runtime_mode();
        $active = in_array($mode, ['commerce', 'presentation'], true);
        // The native booking policy owns fulfillment normalization. Keep
        // the original physical option as a standalone compatibility reader.
        $owner = class_exists('MAD4B_Booking_Fulfillment_Policy_V1', false)
            && is_callable(['MAD4B_Booking_Fulfillment_Policy_V1', 'global_mode']);
        $observation = $owner && is_callable(['MAD4B_Booking_Fulfillment_Policy_V1','global_observation'])
            ? MAD4B_Booking_Fulfillment_Policy_V1::global_observation() : null;
        $policy = $observation !== null ? $observation['mode'] : ($owner
            ? MAD4B_Booking_Fulfillment_Policy_V1::global_mode() : get_option(self::BOOKING_OPTION, 'inquiry_only'));
        if (!is_string($policy) || !in_array($policy, ['inquiry_only', 'request_to_book', 'instant_booking'], true)) {
            $policy = 'inquiry_only';
        }
        $read = $active && function_exists('tour_component_structured_price_value')
            && function_exists('tour_component_price_evidence');
        $preview = $active && function_exists('shared_lab_tour_price_resolve');
        $requestCandidate = $active && in_array($policy, ['request_to_book', 'instant_booking'], true);
        $instantCandidate = $active && $policy === 'instant_booking';

        return [
            'contract' => 'mad4b.company-runtime-capability.readonly.v1',
            'runtime_mode' => $mode,
            'booking_policy_source' => $observation !== null ? $observation['source'] : self::BOOKING_OPTION,
            'booking_policy' => $policy,
            'readiness' => [
                'native_price_display' => $read,
                'public_indicative_quote' => $preview,
                'booking_v2_preview' => $active && function_exists('shared_product_booking_v2_preview'),
                'form6_booking_v2' => $active && function_exists('shared_presentation_form6_price_quote'),
                'pricing_rules_v2' => $active && function_exists('shared_product_pricing_quote_contract_v2'),
                'rate_generation_provider' => $active && class_exists('Shared_Product_Rate_Generation', false),
                'price_cache_recovery' => $active && function_exists('mad4b_commerce_native_card_price_cache_reconcile_v1'),
            ],
            // Global options identify possible intent only. Every actual Tour/Rate
            // still requires native per-product authorization and readiness.
            'intents' => [
                'inquiry_preview' => $preview,
                'quote_preview' => $preview,
                'request_candidate' => $requestCandidate,
                'instant_candidate' => $instantCandidate,
                'request_authorized' => false,
                'instant_authorized' => false,
            ],
            'execution_authority' => [
                'granted_by_this_contract' => false,
                'order_write' => 'delegate_to_native_booking_and_woocommerce',
                'payment' => 'delegate_to_gateway_and_native_readiness',
                'refund' => 'delegate_to_native_financial_authority',
                'production_deployment' => 'delegate_to_original313_release_policy',
            ],
            'price_data_written' => false,
            'booking_created' => false,
        ];
    }
}
}
