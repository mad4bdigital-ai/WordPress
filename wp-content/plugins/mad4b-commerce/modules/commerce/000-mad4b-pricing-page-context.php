<?php
defined('ABSPATH') || exit;
/** Presentation-only page context for independently loaded MU modules.
 * No option reads, route changes, access grants or save dispatch.
 */
if (!class_exists('MAD4B_Pricing_Page_Context_V1', false)) {
final class MAD4B_Pricing_Page_Context_V1 {
    // Physical identity stays unchanged until native namespace migration.
    public const LEGACY_STORAGE_SLUG='etg-dynamic-pricing-controls';
    public const BOOKING_FULFILLMENT_OPTION=self::LEGACY_STORAGE_SLUG.'_booking_fulfillment_mode';
    public const COMPATIBILITY_SLUGS=['dynamic-pricing-controls',self::LEGACY_STORAGE_SLUG];
    public static function matches($page): bool {
        if(!is_string($page))return false;
        if(class_exists('MAD4B_Pricing_Page_Navigation_V1',false)
            && class_exists('MAD4B_JetEngine_Pricing_Controls_Access_V1',false))
            return MAD4B_Pricing_Page_Navigation_V1::matches($page);
        return in_array($page,self::COMPATIBILITY_SLUGS,true);
    }
}
}
