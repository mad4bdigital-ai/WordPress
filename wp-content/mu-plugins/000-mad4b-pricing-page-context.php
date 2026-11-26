<?php
defined('ABSPATH') || exit;
/** Presentation-only page context for independently loaded MU modules.
 * No option reads, route changes, access grants or save dispatch.
 */
final class MAD4B_Pricing_Page_Context_V1 {
    public const COMPATIBILITY_SLUGS=['dynamic-pricing-controls','etg-dynamic-pricing-controls'];
    public static function matches($page): bool {
        if(!is_string($page))return false;
        if(class_exists('MAD4B_Pricing_Page_Navigation_V1',false)
            && class_exists('MAD4B_JetEngine_Pricing_Controls_Access_V1',false))
            return MAD4B_Pricing_Page_Navigation_V1::matches($page);
        return in_array($page,self::COMPATIBILITY_SLUGS,true);
    }
}
