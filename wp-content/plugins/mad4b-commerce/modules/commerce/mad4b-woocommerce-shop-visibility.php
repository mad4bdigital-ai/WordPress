<?php
/**
 * Plugin Name: MAD4B WooCommerce Public Shop Visibility
 * Description: Tenant-local WooCommerce catalog/public-page visibility without disrupting signed order-pay, payment result pages, Woo admin or Stripe webhooks.
 * Version: 1.2.2
 */
defined('ABSPATH') || exit;

if (!function_exists('mad4b_woocommerce_public_experience_v1')) {
    function mad4b_woocommerce_public_experience_v1(): string {
        $mode=(string)get_option('mad4b_woocommerce_public_experience_v1','standard');
        return in_array($mode,['standard','payment_only'],true)?$mode:'standard';
    }
}
if (!function_exists('mad4b_woocommerce_public_checkout_endpoint_v1')) {
    function mad4b_woocommerce_public_checkout_endpoint_v1(): bool {
        // The original Woo URL is /checkout/order-pay/ID/?key=...
        // Keep provider payment and Woo confirmation endpoints under /checkout.
        return function_exists('is_wc_endpoint_url') && (
            is_wc_endpoint_url('order-pay') || is_wc_endpoint_url('order-received')
        );
    }
}
if (!function_exists('mad4b_woocommerce_public_base_page_v1')) {
    function mad4b_woocommerce_public_base_page_v1(): bool {
        if (!function_exists('is_shop')) return false;
        // Preserve WooCommerce order-pay/order-received under Checkout.
        if (mad4b_woocommerce_public_checkout_endpoint_v1())return false;
        $cart=function_exists('is_cart') && is_cart();
        $account=function_exists('is_account_page') && is_account_page();
        $checkout=function_exists('is_checkout') && is_checkout();
        $id=(function_exists('is_page') && is_page()) ? get_queried_object_id():0;
        $post=$id?get_post($id):null;
        $legacy=$post instanceof WP_Post && $post->post_type==='page' &&
          (in_array(strtolower((string)$post->post_name),['shop','cart','checkout','my-account'],true)
           ||has_shortcode((string)$post->post_content,'woocommerce_cart')
           ||has_shortcode((string)$post->post_content,'woocommerce_checkout')
           ||has_shortcode((string)$post->post_content,'woocommerce_my_account'));
        $isPlain=($cart || $account || $checkout || $legacy);
        if($isPlain) {
            // WooCommerce account endpoints can back existing customer
            // order links. Don't disable these to hide the *landing* page.
            if ($checkout && mad4b_woocommerce_public_checkout_endpoint_v1()) return false;
            if ($account && function_exists('is_wc_endpoint_url') && is_wc_endpoint_url()) return false;
            return true;
        }
        // WordPress may resolve a duplicate legacy page instead of
        // the Woo-configured page ID. Protect exact public landing URLs,
        // including localized /es/checkout/ paths, without touching nested
        // /checkout/order-pay or /checkout/order-received endpoints.
        $path=parse_url((string)($_SERVER['REQUEST_URI']??''),PHP_URL_PATH);
        $path=is_string($path)?$path:'';
        return (bool)preg_match('~^/(?:[a-z]{2,5}/)?(?:cart|checkout|my-account)/?$~i',$path);
    }
}
if (!function_exists('mad4b_woocommerce_public_404_v1')) {
    function mad4b_woocommerce_public_404_v1(): void {
        global $wp_query;
        if ($wp_query instanceof WP_Query) $wp_query->set_404();
        status_header(404);
        nocache_headers();
        $template=get_404_template();
        if (is_string($template) && is_readable($template)) include $template;
        else echo 'Page not found';
        exit;
    }
}
// The old site-local shop switch is preserved. In addition,
// payment_only hides generic WooCommerce pages but NOT signed payment.
add_action('template_redirect',static function():void {
    if (is_admin() || wp_doing_ajax() ||
        (defined('REST_REQUEST') && REST_REQUEST)) return;
    if (!function_exists('is_shop'))return;
    // WooCommerce admin/marketing back-office is not a public storefront.
    // Operator testing of classic pages is still allowed when logged in.
    if (is_user_logged_in() && current_user_can('manage_woocommerce')) return;
    $hideShop=(string)get_option('mad4b_woocommerce_shop_public_v1','0')==='0';
    $paymentOnly=mad4b_woocommerce_public_experience_v1()==='payment_only';
    if ($hideShop || $paymentOnly) {
        if (is_shop() || is_post_type_archive('product') ||
            ($paymentOnly && function_exists('is_product') && is_product()) ||
            is_tax(['product_cat','product_tag']))
            mad4b_woocommerce_public_404_v1();
    }
    if ($paymentOnly && mad4b_woocommerce_public_base_page_v1())
        mad4b_woocommerce_public_404_v1();
},0);

// Keep Woo landing pages out of visitor navigation if inserted later,
// without deleting the original menu items or changing Woo page IDs.
add_filter('wp_nav_menu_objects',static function($items) {
    if (mad4b_woocommerce_public_experience_v1()!=='payment_only' ||
        (is_user_logged_in() && current_user_can('manage_woocommerce'))) return $items;
    $woocommerceIds=array_filter(array_map('absint',[
        get_option('woocommerce_shop_page_id'),
        get_option('woocommerce_cart_page_id'),
        get_option('woocommerce_checkout_page_id'),
        get_option('woocommerce_myaccount_page_id')
    ]));
    foreach($items as $key=>$item) {
        $id=(int)($item->object_id??0);
        $url=(string)($item->url??'');
        $path=parse_url($url,PHP_URL_PATH);
        if (in_array($id,$woocommerceIds,true) ||
           (is_string($path)&&preg_match('~^/(?:[a-z]{2,5}/)?(?:shop|cart|checkout|my-account)/?$~i',$path)))
            unset($items[$key]);
    }
    return $items;
},20);

// The pages remain published as internal Woo endpoints; remove their
// generic search/sitemap exposure while payment URLs still work.
add_filter('wp_sitemaps_posts_query_args',static function($args,$postType) {
    if($postType!=='page' ||
       mad4b_woocommerce_public_experience_v1()!=='payment_only') return $args;
    $ids=array_filter(array_map('absint',[
        get_option('woocommerce_shop_page_id'),
        get_option('woocommerce_cart_page_id'),
        get_option('woocommerce_checkout_page_id'),
        get_option('woocommerce_myaccount_page_id')
    ]));
    global $wpdb;
    $duplicates=$wpdb->get_col(
       "SELECT ID FROM {$wpdb->posts} WHERE post_type='page'
        AND post_status='publish' AND post_name IN
        ('shop','cart','checkout','my-account')"
    );
    $args['post__not_in']=array_values(array_unique(array_merge(
        (array)($args['post__not_in']??[]),$ids,array_map('absint',(array)$duplicates)
    )));
    return $args;
},20,2);


/**
 * Woo General > Shipping location(s) is the single shipping policy authority.
 * Keep the existing Woo receipt/order data. This only removes empty shipping
 * controls from legacy/HPOS order admin when the native setting is disabled.
 * Historical shipping data stays inspectable if an old order has any.
 */
function mad4b_woocommerce_order_shipping_admin_css_v1(string $screenId, ?WC_Order $order=null): string {
    if (get_option('woocommerce_ship_to_countries')!=='disabled' ||
        !in_array($screenId,['shop_order','woocommerce_page_wc-orders'],true))
        return '';
    // Never hide historical shipping fulfillment evidence.
    $historical = $order && (
        count($order->get_items('shipping'))>0 ||
        trim((string)$order->get_formatted_shipping_address())!==''
    );
    $styles='#woocommerce-order-items .wc-order-add-item .add-order-shipping{display:none!important}';
    if (!$historical) {
        $styles.='#woocommerce-order-data .order_data_column_shipping{display:none!important}';
        $styles.='@media(min-width:1100px){'.
            '#woocommerce-order-data .order_data_column_general,'.
            '#woocommerce-order-data .order_data_column_billing{width:48%!important}}';
    }
    return $styles;
}
add_action('admin_head',static function():void {
    if (!function_exists('get_current_screen')) return;
    $screen=get_current_screen();
    if (!$screen || !in_array($screen->id,['shop_order','woocommerce_page_wc-orders'],true))
        return;
    $id=absint($_GET['post']??$_GET['id']??0);
    $order=($id && function_exists('wc_get_order'))?wc_get_order($id):null;
    $css=mad4b_woocommerce_order_shipping_admin_css_v1($screen->id,$order instanceof WC_Order?$order:null);
    if ($css!=='')echo '<style id="mad4b-no-shipping-admin-v1">'.$css.'</style>';
},20);
