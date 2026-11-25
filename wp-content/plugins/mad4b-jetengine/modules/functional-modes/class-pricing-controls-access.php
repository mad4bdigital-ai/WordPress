<?php
/**
 * MAD4B native pricing options-page scoped capability/route adapter.
 *
 * Changes ONLY the runtime JetEngine Options Page Factory for the existing
 * etg-dynamic-pricing-controls page, retaining all native options, metadata,
 * save handlers, nonces, fields and aliases. It does not grant or map WordPress
 * manage_options, and changes no company or rate configuration.
 */
defined('ABSPATH') || exit;
final class MAD4B_JetEngine_Pricing_Controls_Access_V1 {
    public const SOURCE_SLUG='etg-dynamic-pricing-controls';
    public const PUBLIC_ALIAS='dynamic-pricing-controls';
    public const CAPABILITY='commerce_manage_pricing';

    public const SAVE_ACTION='mad4b_native_pricing_controls_save_v1';
    public static function authorized(): bool {
        $uid=get_current_user_id();
        if($uid<1 || get_user_meta($uid,'mad4b_company_suspension_v1',true))return false;
        return current_user_can(self::CAPABILITY) &&
            (current_user_can('manage_woocommerce') ||
             (current_user_can('mad4b_manage_company_operations') &&
              current_user_can('mad4b_work_company_tasks')));
    }
    public static function boot(): void {
        if (!is_admin()) return;
        // JetEngine registers the actual page on admin_menu:99. Set its
        // scoped capability & company parent before its own callback runs.
        add_action('admin_menu',[__CLASS__,'bind_native'],85);
        add_action('admin_init',[__CLASS__,'redirect_legacy_settings_url'],1);
        // Vendor native save runs at admin_init:40, before admin_menu.
        add_action('admin_init',[__CLASS__,'before_native_save'],39);
    }
    private static function company_parent(): string {
        // Single registered company pricing workspace. No Settings-level
        // permission or WooCommerce-specific navigation is required.
        return class_exists('MAD4B_Pricing_Workspace_V1')
            && MAD4B_Pricing_Workspace_V1::permitted()
              ? MAD4B_Pricing_Workspace_V1::SLUG
              : 'woocommerce';
    }
    public static function bind_native(): void {
        $native=self::native();
        if(!$native)return;
        $native->page['capability']=self::authorized()?self::CAPABILITY:'do_not_allow';
        if(self::authorized())$native->page['parent']=self::company_parent();
    }
    private static function native(): ?Jet_Engine_Options_Page_Factory {
        if(!function_exists('jet_engine') || !isset(jet_engine()->options_pages))return null;
        $pages=jet_engine()->options_pages->registered_pages ?? [];
        $native=$pages[self::SOURCE_SLUG]??null;
        if(!($native instanceof Jet_Engine_Options_Page_Factory)
            || $native->slug!==self::SOURCE_SLUG
            || !isset($native->page['fields'])
            || !is_array($native->page['fields']))return null;
        return $native;
    }
    public static function before_native_save(): void {
        self::bind_native();
        if(($_GET['page']??null)!==self::SOURCE_SLUG ||
           ($_REQUEST['action']??null)!=='jet-engine-op-save-settings')return;
        $native=self::native();
        if(!$native || !self::authorized())wp_die('Pricing permission required','Forbidden',['response'=>403]);
        $nonce=$_POST['mad4b_native_pricing_controls_nonce']??null;
        if(($_SERVER['REQUEST_METHOD']??'')!=='POST' || !is_string($nonce) ||
           !wp_verify_nonce(wp_unslash($nonce),self::SAVE_ACTION))
            wp_die('Pricing save verification failed','Forbidden',['response'=>403]);
    }
    public static function canonical_url(): string {
        return admin_url('admin.php?page='.self::PUBLIC_ALIAS);
    }
    public static function legacy_redirect_target(): ?string {
        $page=sanitize_key((string)($_GET['page']??''));
        $method=strtoupper((string)($_SERVER['REQUEST_METHOD']??'GET'));
        $script=basename((string)($_SERVER['SCRIPT_NAME']??''));
        if(!self::authorized()||$method!=='GET'
            ||$page!==self::PUBLIC_ALIAS
            ||$script!=='options-general.php')return null;
        return self::canonical_url();
    }
    public static function redirect_legacy_settings_url(): void {
        $to=self::legacy_redirect_target();
        if(!$to)return;
        wp_safe_redirect($to,302,'MAD4B Pricing Workspace');
        exit;
    }
}
