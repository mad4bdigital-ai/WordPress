<?php
/** Compatibility read bridge; no second pricing or rate engine. */
defined('ABSPATH') || exit;
if (!function_exists('mad4b_company_adaptive_pricing_resolve') && class_exists('MAD4B_Company_Adaptive_Controls',false)
    && defined('MAD4B_Company_Adaptive_Controls::OWNER')) {
    function mad4b_company_adaptive_pricing_resolve(int $tour_id=0,int $property_id=0,int $rate_id=0,int $program_term_id=0): array {
        return MAD4B_Company_Adaptive_Controls::pricing($tour_id,$property_id,$rate_id,$program_term_id);
    }
}
