<?php
/** Load the original indicative price tags only when their existing runtime is ready. */
defined('ABSPATH') || exit;
final class MAD4B_Native_Component_Price_Loader_V1 {
    private static string $status = 'not_observed';
    public static function boot(): void {
        if (!in_array(MAD4B_Company_Runtime_Capability_Contract_V1::runtime_mode(), ['presentation','commerce'], true)) {
            self::$status = 'runtime_not_selected'; return;
        }
        foreach (['pricing_tour_price_projection','pricing_currency_convert','pricing_display_currency','shared_product_resolve_price_sources','wc_price'] as $symbol) {
            if (!function_exists($symbol)) { self::$status='dependency_missing:'.$symbol; return; }
        }
        $groups=[
            ['extra-tour-price-tags.php',['tour_component_price_current_id','tour_component_price_date_scope','tour_component_price_unit','tour_component_company_price_auto_audience','tour_component_price_evidence','tour_component_price_html']],
            ['tour-component-structured-price-tags.php',['tour_component_price_display_label','tour_component_structured_price_value']],
        ];
        // Transport display uses the existing read-only quote providers.
        if (count(array_filter(['BookingExperience\\unified_transport_preview','BookingExperience\\transport_rate_candidates','BookingExperience\\transport_rate_eligible','pricing_display_currency','pricing_currency_convert'],'function_exists'))===5) {
            $groups[]=['transport-component-price-tags.php',['transport_component_price_current_id','transport_component_price_evidence','transport_component_price_part','transport_component_price_tag_context']];
        }
        $pending=[];
        foreach ($groups as [$file,$symbols]) {
            $count=count(array_filter($symbols,'function_exists'));
            if ($count===count($symbols)) continue;
            if ($count!==0) { self::$status='partial_existing_owner'; return; }
            $path=dirname(__DIR__).'/commerce/'.$file;
            if (!is_file($path)||!is_readable($path)) { self::$status='file_missing'; return; }
            $pending[]=[$path,$symbols];
        }
        if (!$pending) { self::$status='existing_owner'; return; }
        if (did_action('elementor/dynamic_tags/register')) { self::$status='registration_already_completed'; return; }
        foreach ($pending as [$path,$symbols]) {
            require_once $path;
            foreach ($symbols as $symbol) if (!function_exists($symbol)) { self::$status='symbol_missing_after_load'; return; }
        }
        self::$status='loaded';
    }
    public static function status(): string { return self::$status; }
}
