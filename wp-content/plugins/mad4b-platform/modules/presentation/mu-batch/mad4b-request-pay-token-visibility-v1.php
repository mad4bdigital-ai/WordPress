<?php
/**
 * Plugin Name: MAD4B Advance Pay — Token-Scoped Coming Soon Exclusion
 * Description: Exclude only a verified Woo advance order-pay URL from store Coming Soon; never expose other store routes.
 * Version: 1.0.0
 */
defined('ABSPATH') || exit;

final class MAD4B_Request_Pay_Token_Visibility_V1 {
    public static function allow($already):bool {
        if($already)return true;
        if(!function_exists('is_wc_endpoint_url') || !is_wc_endpoint_url('order-pay')
            || !class_exists('\\Commerce\\Composition\\RequestAdvancePayments'))
            return false;
        $id=absint(get_query_var('order-pay'));
        $key=$_GET['key']??null;
        if($id<1||!is_string($key)||strlen($key)>256)return false;
        $o=wc_get_order($id);
        if(!$o ||
            !\Commerce\Composition\RequestAdvancePayments::isAdvance($o) ||
            !$o->needs_payment())return false;
        $provided=(string)wp_unslash($key);
        $secret=(string)$o->get_order_key();
        if($secret===''||!hash_equals($secret,$provided))return false;
        // Order-pay keys are bearer credentials. Only the holder of the exact
        // original key can bypass the Woo storefront teaser for this order.
        nocache_headers();
        return true;
    }
}
add_filter('woocommerce_coming_soon_exclude',
    ['MAD4B_Request_Pay_Token_Visibility_V1','allow'],15,1);
