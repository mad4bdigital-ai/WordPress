<?php
namespace DynamicFilterSEOBridge\SEO;

/**
 * Native-first SEO ownership, not a publishing permission.
 * A loaded filtering plugin need not own SEO output. The vendor's initialized
 * settings and actual registered frontend hook decide whether its SEO feature
 * is active. Unknown or contradictory state remains native-owned.
 */
final class NativeFeaturePriority {
    public const CONTRACT = 'dfsb.seo-native-feature-priority.v1';

    public static function jetSmartFiltersAvailable(): bool {
        return function_exists('jet_smart_filters');
    }

    public static function nativeSeoState(): string {
        if (!self::jetSmartFiltersAvailable()) return 'absent';
        try {
            $vendor=jet_smart_filters();
            if (!is_object($vendor) || !isset($vendor->settings,$vendor->seo)
                || !is_object($vendor->settings) || !is_object($vendor->seo)
                || !isset($vendor->seo->frontend,$vendor->seo->sitemap)
                || !is_object($vendor->seo->frontend) || !is_object($vendor->seo->sitemap)
                || !isset($vendor->settings->is_seo_enabled)
                || !is_bool($vendor->settings->is_seo_enabled)
                || !is_callable([$vendor->settings,'get'])
                || !function_exists('has_action')) return 'unknown';
            $raw=$vendor->settings->get('use_seo_sitemap',false);
            if (!is_scalar($raw)) return 'unknown';
            $setting=filter_var($raw,FILTER_VALIDATE_BOOLEAN,FILTER_NULL_ON_FAILURE);
            if ($setting===null || $setting!==$vendor->settings->is_seo_enabled) return 'unknown';
            $registered=has_action('parse_request',[$vendor->seo->frontend,'init_SEO_rules'])!==false;
            if ($setting || $registered) return 'active';
            return 'disabled';
        } catch (\Throwable $error) {
            return 'unknown';
        }
    }

    public static function bridgeSeoFallbackAllowed(): bool {
        return in_array(self::nativeSeoState(),['absent','disabled'],true);
    }

    /** Legacy availability-only callers have no feature evidence. */
    public static function fallbackForAvailability(bool $jetSmartFiltersAvailable): bool {
        return !$jetSmartFiltersAvailable;
    }

    /** Read-only diagnostic projection. No settings or vendor hooks modified. */
    public static function inspect(): array {
        $state=self::nativeSeoState();
        $allowed=in_array($state,['absent','disabled'],true);
        return array(
            'contract'=>self::CONTRACT,
            'native_filter_plugin_available'=>self::jetSmartFiltersAvailable(),
            'native_seo_state'=>$state,
            'overlapping_seo_owner'=>$allowed?'dfsb_fallback_via_rank_math':'jet_smart_filters',
            'overlapping_seo_fallback_allowed'=>$allowed,
            'metadata_publisher'=>$allowed?'rank_math':'jet_smart_filters',
            'sitemap_publisher'=>$allowed?'rank_math':'jet_smart_filters',
            'unique_context_and_presentation_preserved'=>true,
            'authorizing'=>false,
            'mutation_exposed'=>false,
        );
    }
}
