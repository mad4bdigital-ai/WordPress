<?php
defined('ABSPATH') || exit;

final class MAD4B_SCP_Site_Policy_Operations
{
    public const NS = 'mad4b/v1';
    public const REV_PREFIX = 'mad4b_scp_policy_op_rev_';
    public const AUDIT_OPTION = 'mad4b_scp_site_policy_ops_audit_v1';

    private const ETG_DYNAMIC_PRICING_KEYS = [
        'allow_manual_overrides','booking_enabled','booking_fulfillment_mode','default_currency',
        'minimum_booking_lead_hours','price_formula_version','pricing_engine_enabled','property_formula',
        'property_standard_rate_mode','quote_ttl_minutes','require_availability','service_fee_percent',
        'shared_financial_rules_json','shared_gateway_availability_rows','shared_group_tier_pricing_rows',
        'shared_mode_policies_json','shared_mode_policy_rows','shared_package_pricing_rows',
        'shared_payment_fee_rows','shared_payment_policies_tab','shared_price_card_date_mode',
        'shared_price_source_direct_weight','shared_price_source_fallback','shared_price_source_mode_rows',
        'shared_price_source_rate_weight','shared_price_source_tie_break','shared_price_source_visibility',
        'shared_promotion_rows','shared_tour_pricing_tab','shared_tour_pricing_tab_tab',
        'shared_visa_policies_tab','shared_visa_policy_notes','stop_sale_global','tax_percent',
        'tour_formula','transport_formula',
    ];

    private const SITE_OPTIONS = [
        'look-and-feel' => ['option' => 'look-and-feel', 'clear_elementor' => true],
        'contact-and-help-info' => ['option' => 'contact-and-help-info', 'clear_elementor' => true],
        'service-activation' => ['option' => 'service-activation', 'clear_elementor' => true],
        'booking_experience_global_policy' => ['option' => 'booking_experience_global_policy', 'clear_elementor' => false],
        'abk-date-formats' => ['option' => 'abk-date-formats', 'clear_elementor' => false],
        'abk-selling-options' => ['option' => 'abk-selling-options', 'clear_elementor' => false],
        'global-offers' => ['option' => 'global-offers', 'clear_elementor' => true],
        'company-communication-operations' => ['option' => 'company-communication-operations', 'clear_elementor' => false],
        'destination-activation' => ['option' => 'destination-activation', 'clear_elementor' => true],
        'etg-dynamic-pricing-controls' => ['option' => 'etg-dynamic-pricing-controls', 'storage' => 'flat_prefix', 'prefix' => 'etg-dynamic-pricing-controls_', 'clear_elementor' => true],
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
        'booking-experience-market-defaults' => 'booking_experience_market_default_profiles_v1',
        'booking-experience-market-price-rules' => 'booking_experience_market_price_rules_v1',
        'booking-experience-additional-post-types' => 'booking_experience_additional_post_types',
        'age-collection-policy' => 'mad4b_age_collection_policy_v1',
        'age-occupancy-fluent-forms' => 'mad4b_age_occupancy_fluent_forms_v1',
        'component-pricing-defaults' => 'mad4b_company_component_pricing_defaults_v1',
        'cost-source-registry' => 'mad4b_cost_source_registry_v1',
        'sheet-sync-config' => 'mad4b_sheet_sync_config_v1',
        'pricing-source-mode' => 'mad4b_pricing_source_mode_v1',
        'dynamic-dimension-markup' => 'mad4b_dynamic_dimension_markup_v1',
        'tour-cost-composition' => 'mad4b_tour_cost_composition_v1',
        'completeness-gate-rules' => 'mad4b_completeness_gate_rules_v1',
        'completeness-gate-snapshot' => 'mad4b_completeness_gate_snapshot_v1',
        'cruise-runs-resolver-config' => 'mad4b_cruise_runs_resolver_config_v1',
        'fleet-sizing-policy' => 'mad4b_fleet_sizing_policy_v1',
        'package-tier-parity-policy' => 'mad4b_package_tier_parity_policy_v1',
        'pricing-source-audit-snapshot' => 'mad4b_pricing_source_audit_snapshot_v1',
        'property-fallback-review-queue' => 'mad4b_property_fallback_review_queue_v1',
        'rate-bitflows-bridge' => 'mad4b_rate_bitflows_bridge_v1',
        'rate-mode-policy' => 'mad4b_rate_mode_policy_v1',
        'reactive-rate-cascade-queue' => 'mad4b_reactive_rate_cascade_queue_v1',
        'scp-priority-backlog' => 'mad4b_scp_priority_backlog_v1',
        'scp-sheet-outbox' => 'mad4b_scp_sheet_outbox_v1',
        'tl-property-card-listing-id' => 'mad4b_tl_property_card_listing_id',
        'tl-query-registry' => 'mad4b_tl_query_registry_v1',
        'tour-architecture-policy' => 'mad4b_tour_architecture_policy_v1',
        'tour-rate-field-scoping-map' => 'mad4b_tour_rate_field_scoping_map_v1',
        'tour-rate-pricing-mode-config' => 'mad4b_tour_rate_pricing_mode_config_v1',
        'revised-cruise-aswan-hotel-id' => 'mad4b_revised_cruise_aswan_hotel_id',
        'guide-daily-base-cost' => 'mad4b_guide_daily_base_cost_v1',
        'ground-provider-profiles' => 'mad4b_ground_provider_profiles_v1',
        'stay-supplier-precedence' => 'mad4b_stay_supplier_precedence_v1',
        'transport-self-pricing-controls' => 'mad4b_transport_self_pricing_controls_v1',
        'unified-date-policy' => 'mad4b_unified_date_policy',
        'commerce-advance-accounting' => 'commerce_advance_accounting_v1',
        'commerce-intake-routing' => 'commerce_intake_routing_policy_v1',
        'commerce-request-lifecycle' => 'commerce_request_lifecycle_v1',
        'commerce-request-review-board' => 'commerce_request_review_board',
        'commerce-management-companies' => 'commerce_management_company_definitions_v1',
        'commerce-contact-bridge-sources' => 'commerce_contact_bridge_sources_v1',
        'commerce-crm-metadata-projection' => 'commerce_crm_metadata_projection_v1',
        'commerce-event-bridge' => 'commerce_event_bridge_v2',
        'commerce-composition-rate-relations' => 'commerce_composition_rate_relations',
        'brand-asset-bundles' => 'company_brand_asset_bundles',
        'destination-path-aliases' => 'company_destination_path_aliases',
        'media-governance-policy' => 'company_media_governance_policy_v1',
        'term-media-quarantine' => 'company_term_media_quarantine_v1',
        'company-legal-pages' => 'mad4b_company_legal_pages_v1',
        'legal-reference-sources' => 'mad4b_legal_reference_sources_v1',
        'licensed-media-credits' => 'mad4b_licensed_media_credits_v1',
        'hero-lcp-preload' => 'mad4b_hero_lcp_preload_v1',
        'device-render-prune' => 'mad4b_perf_device_render_prune_v1',
        'head-defer-handles' => 'mad4b_head_defer_handles_v1',
        'head-defer-css-handles' => 'mad4b_head_defer_css_handles_v1',
        'perf-inline-bg-webp' => 'mad4b_perf_inline_bg_webp_v1',
        'perf-atf-media-ccss' => 'mad4b_perf_atf_media_ccss_v1',
        'perf-defer-below-fold-post-css' => 'mad4b_perf_defer_below_fold_post_css_v1',
        'perf-defer-jet-search-css' => 'mad4b_perf_defer_jet_search_css_v1',
        'perf-lcp-probe' => 'mad4b_perf_lcp_probe_v1',
        'atf-css-policy' => 'mad4b_atf_css_policy_v1',
        'media-payload-guard' => 'mad4b_media_payload_guard_v1',
        'perf-js-keep-sync' => 'mad4b_perf_js_keep_sync_v1',
        'perf-css-keep-sync' => 'mad4b_perf_css_keep_sync_v1',
        'perf-js-force-defer' => 'mad4b_perf_js_force_defer_v1',
        'perf-header-lazy-classes' => 'mad4b_perf_header_lazy_classes_v1',
        'perf-dedupe-heavy-selects' => 'mad4b_perf_dedupe_heavy_selects_v1',
        'perf-cold-render-memo' => 'mad4b_perf_cold_render_memo_v1',
        'perf-style-containment' => 'mad4b_perf_style_containment_v1',
        'perf-a11y-contrast-guard' => 'mad4b_a11y_contrast_guard_v1',
        'perf-a11y-guard' => 'mad4b_a11y_guard_v1',
        'perf-css-coalesce' => 'mad4b_perf_css_coalesce_v1',
        'perf-css-defer-head' => 'mad4b_perf_css_defer_head_v1',
        'perf-css-desktop-atf-sync' => 'mad4b_perf_css_desktop_atf_sync_v1',
        'perf-css-externalize-static' => 'mad4b_perf_css_externalize_static_v1',
        'perf-css-hoist-body' => 'mad4b_perf_css_hoist_body_v1',
        'perf-css-layout-opt' => 'mad4b_perf_css_layout_opt_v1',
        'perf-css-state-hide-guard' => 'mad4b_perf_css_state_hide_guard_v1',
        'perf-js-auto-defer' => 'mad4b_perf_js_auto_defer_v1',
        'perf-js-desktop-atf-sync' => 'mad4b_perf_js_desktop_atf_sync_v1',
        'perf-js-inline-dep-guard' => 'mad4b_perf_js_inline_dep_guard_v1',
        'perf-single-lcp' => 'mad4b_perf_single_lcp_v1',
        'perf-psi-hygiene-guard' => 'mad4b_psi_hygiene_guard_v1',
        'media-review-central-default' => 'mad4b_media_review_central_default_v1',
        'content-completeness-rules' => 'mad4b_content_completeness_rules_v1',
        'content-readiness-rules' => 'mad4b_content_readiness_rules_v1',
        'content-readiness-workflow' => 'mad4b_content_readiness_workflow_v1',
        'content-experience-profiles' => 'mad4b_content_experience_profiles_v1',
        'translation-execution-policy' => 'mad4b_translation_execution_policy_v1',
        'translation-governance-activation' => 'mad4b_translation_governance_activation_v1',
        'wpml-auto-qualification-policy' => 'mad4b_wpml_auto_qualification_policy_v1',
        'serp-presentation-policy' => 'mad4b_serp_presentation_policy_v1',
        'tour-visibility-recovery-policy' => 'mad4b_tour_visibility_recovery_policy_v1',
        'dfsb-settings' => 'etg_dfsb_settings',
        'dfsb-environment-modes' => 'mad4b_scp_dfsb_environment_modes',
        'distribution-channels' => 'mad4b_distribution_channels_v1',
        'hub-auto-distribute' => 'mad4b_hub_auto_distribute_v1',
        'hub-nile-publication' => 'mad4b_hub_nile_publication_v1',
        'hub-workflow-triggers' => 'mad4b_hub_workflow_triggers_v1',
        'hub-execution-router' => 'mad4b_hub_execution_router_v1',
        'hub-adaptive-budget' => 'mad4b_hub_adaptive_budget_v1',
        'jetengine-field-modes' => 'mad4b_jetengine_field_modes_v1',
        'jetengine-module-flags' => 'mad4b_jetengine_module_flags_v1',
        'contact-builder' => 'mad4b_contact_builder_v1',
        'tour-css-delivery-policy' => 'mad4b_tour_css_delivery_policy_v1',
        'tour-css-segments-policy' => 'mad4b_tour_css_segments_policy_v2',
        'cwv-settings' => 'mad4b_scp_cwv_settings_v1',
        'unit-qv-bridge-enabled' => 'mad4b_unit_qv_bridge_enabled',
        'unit-qv-frame-extra-css' => 'mad4b_unit_qv_frame_extra_css_v1',
    ];

    public const GOVERNED_POSTMETA_KEYS = [
        '_mad4b_manual_rate_reason_v1' => 'mad4b-component-rollup-mode-v1',
        '_mad4b_merged_into_property_id' => 'mad4b-tour-architecture-policy-v1',
        '_mad4b_package_stage_reconciled_structure_v1' => 'mad4b-accommodation-transport-integrity-alerts-v1',
        '_mad4b_pricing_mode_v1' => 'mad4b-component-rollup-mode-v1',
        '_mad4b_rate_matrix_key' => 'mad4b-ff6-rate-context-bridge-v1',
        '_mad4b_stage_service_modes_v1' => 'mad4b-cruise-rate-generator-v1',
        '_mad4b_vehicle_tier_prices_egp_v1' => 'mad4b-web-enrichment-fetcher-v1',
    ];

    public const GOVERNED_TERMMETA_KEYS = [
        '_mad4b_guide_locale_code' => 'mad4b-cruise-rate-generator-v1',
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
        foreach ($val as $v) if (is_array($v) ? !empty($v) : ($v !== '' && $v !== null && $v !== false)) $n++;
        return $n;
    }

    private static function flat_keys_for(string $page): array
    {
        return $page === 'etg-dynamic-pricing-controls' ? self::ETG_DYNAMIC_PRICING_KEYS : [];
    }

    private static function read_flat_values(string $page, string $prefix): array
    {
        $out = [];
        foreach (self::flat_keys_for($page) as $k) {
            $v = get_option($prefix . $k, '');
            $out[$k] = ($v === false) ? '' : $v;
        }
        return $out;
    }

    private static function check_keys(array $patch, ?array $allowed = null)
    {
        foreach (array_keys($patch) as $k) {
            if (!is_string($k) || trim($k) === '') return new WP_Error('invalid_key', 'Keys must be non-empty strings.', ['status' => 422]);
            if (preg_match('/(password|passwd|secret|api_key|private_key|oauth_token|access_token|refresh_token)/i', $k))
                return new WP_Error('secret_key_rejected', "Credential key '$k' rejected.", ['status' => 422]);
            if ($allowed !== null && !in_array($k, $allowed, true))
                return new WP_Error('unknown_key', "Key '$k' is not allowlisted.", ['status' => 422]);
        }
        return true;
    }

    public static function list_site_options(): array
    {
        $items = [];
        foreach (self::SITE_OPTIONS as $slug => $m) {
            if (($m['storage'] ?? '') === 'flat_prefix') {
                $raw = self::read_flat_values($slug, (string)$m['prefix']);
                $ne = self::count_non_empty($raw);
                $items[$slug] = ['option' => $m['option'], 'storage' => 'flat_prefix', 'exists' => $ne > 0, 'total_keys' => count($raw), 'non_empty_keys' => $ne, 'revision' => self::get_rev($m['option'])];
                continue;
            }
            $raw = get_option($m['option'], null);
            $items[$slug] = ['option' => $m['option'], 'exists' => is_array($raw), 'total_keys' => is_array($raw) ? count($raw) : 0, 'non_empty_keys' => self::count_non_empty($raw), 'revision' => self::get_rev($m['option'])];
        }
        return ['contract' => 'mad4b.site-options.index.v1', 'pages' => $items];
    }

    public static function read_site_option(string $page)
    {
        if (!isset(self::SITE_OPTIONS[$page])) return new WP_Error('not_allowed', "Site option '$page' not allowlisted.", ['status' => 404]);
        $m = self::SITE_OPTIONS[$page]; $opt = $m['option'];
        if (($m['storage'] ?? '') === 'flat_prefix') {
            $raw = self::read_flat_values($page, (string)$m['prefix']);
            $ne = self::count_non_empty($raw);
            return ['contract' => 'mad4b.site-options.v1', 'page' => $page, 'option' => $opt, 'storage' => 'flat_prefix', 'exists' => $ne > 0, 'revision' => self::get_rev($opt), 'total_keys' => count($raw), 'non_empty_keys' => $ne, 'values' => $raw];
        }
        $raw = get_option($opt, []);
        $exists = is_array($raw) && $raw !== [];
        if (!is_array($raw)) $raw = [];
        return ['contract' => 'mad4b.site-options.v1', 'page' => $page, 'option' => $opt, 'exists' => $exists, 'revision' => self::get_rev($opt), 'total_keys' => count($raw), 'non_empty_keys' => self::count_non_empty($raw), 'values' => $raw];
    }

    public static function update_site_option(string $page, array $patch, ?int $rev = null, bool $dry = false)
    {
        if (!isset(self::SITE_OPTIONS[$page])) return new WP_Error('not_allowed', "Site option '$page' not allowlisted.", ['status' => 404]);
        $m = self::SITE_OPTIONS[$page];
        $allowed = (($m['storage'] ?? '') === 'flat_prefix') ? self::flat_keys_for($page) : null;
        $c = self::check_keys($patch, $allowed); if (is_wp_error($c)) return $c;
        if (($m['storage'] ?? '') === 'flat_prefix')
            return self::apply_flat_patch($page, $m['option'], (string)$m['prefix'], $patch, $rev, $dry, (bool)$m['clear_elementor']);
        return self::apply_patch('site-option', $page, $m['option'], $patch, $rev, $dry, (bool)$m['clear_elementor']);
    }

    private static function apply_flat_patch(string $slug, string $opt, string $prefix, array $patch, ?int $expRev, bool $dry, bool $clearEl)
    {
        global $wpdb;
        if (empty($patch)) return new WP_Error('empty_patch', 'Provide a non-empty values object.', ['status' => 422]);
        $lock = 'mad4b:policy-op:' . get_current_blog_id() . ':' . md5($opt);
        if ((int)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 5)', $lock)) !== 1)
            return new WP_Error('busy', 'Concurrent policy update in progress.', ['status' => 423]);
        try {
            $rev = self::get_rev($opt);
            if ($expRev !== null && $expRev !== $rev) return new WP_Error('revision_conflict', "Expected $expRev, current $rev.", ['status' => 409]);
            $existing = self::read_flat_values($slug, $prefix);
            $changed = [];
            foreach ($patch as $k => $v) if (($existing[$k] ?? null) !== $v) $changed[] = $k;
            if ($dry) return ['family' => 'site-option', 'slug' => $slug, 'option' => $opt, 'storage' => 'flat_prefix', 'dry_run' => true, 'revision' => $rev, 'changed_keys' => $changed, 'changed_count' => count($changed)];
            foreach ($patch as $k => $v) {
                update_option($prefix . $k, $v, false);
                if (get_option($prefix . $k, null) !== $v) return new WP_Error('readback_mismatch', "Readback mismatch for {$prefix}{$k}.", ['status' => 502]);
            }
            $newRev = $rev + 1;
            update_option(self::rev_key($opt), $newRev, false);
            $audit = get_option(self::AUDIT_OPTION, []); if (!is_array($audit)) $audit = [];
            $audit[] = ['at' => current_time('mysql', true), 'actor' => get_current_user_id(), 'family' => 'site-option', 'slug' => $slug, 'option' => $opt, 'revision' => $newRev, 'changed_keys' => $changed];
            update_option(self::AUDIT_OPTION, array_slice($audit, -200), false);
            if ($clearEl) { $wpdb->query("DELETE FROM {$wpdb->postmeta} WHERE meta_key = '_elementor_element_cache'"); do_action('mad4b/public_html/safe_purge_all', 'site_policy_operations'); }
            $out = self::read_site_option($slug);
            $out['changed_keys'] = $changed; $out['changed_count'] = count($changed);
            return $out;
        } finally {
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
        }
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
                do_action('mad4b/public_html/safe_purge_all', 'site_policy_operations');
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
