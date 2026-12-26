<?php
/**
 * Plugin Name: Wayfa Tours English + Spanish WPML Policy
 * Description: Explicit WPML-native language reconciliation for this isolated Wayfa site.
 * Version: 1.0.0
 */
defined('ABSPATH') || exit;

final class Wayfa_WPML_Language_Policy {
    const LANGUAGES = array('en','es');
    const DOMAIN = 'https://wayfatours.com';

    public static function scoped(): bool {
        return defined('MAD4B_TENANT_COMPANY_CODE')
            && MAD4B_TENANT_COMPANY_CODE === 'wayfatours'
            && defined('MAD4B_TENANT_ORIGIN')
            && rtrim((string) MAD4B_TENANT_ORIGIN, '/') === self::DOMAIN
            && defined('MAD4B_TENANT_ENVIRONMENT')
            && MAD4B_TENANT_ENVIRONMENT === 'production'
            && rtrim((string) home_url('/'), '/') === self::DOMAIN
            && wp_get_environment_type() === 'production';
    }

    public static function status(): array {
        if (!self::scoped()) return array('state' => 'SCOPE_MISMATCH');
        $settings = get_option('icl_sitepress_settings', array());
        if (!is_array($settings) || empty($settings)) {
            return array('state' => 'WPML_NOT_CONFIGURED');
        }
        global $wpdb;
        $languages_table = $wpdb->prefix . 'icl_languages';
        if (!$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $languages_table))) {
            return array('state' => 'WPML_TABLE_MISSING');
        }
        $current = $wpdb->get_col("SELECT code FROM `{$languages_table}` WHERE active=1 ORDER BY code");
        $wanted = self::LANGUAGES; sort($wanted);
        $default = (string)($settings['default_language'] ?? '');
        return array(
            'state' => $current === $wanted && $default === 'en' ? 'EN_ES_ONLY' : 'RECONCILIATION_REQUIRED',
            'default_language' => $default,
            'active_languages' => $current,
            'expected_languages' => self::LANGUAGES
        );
    }

    public static function apply(): array {
        if (!self::scoped()) {
            throw new RuntimeException('WAYFA_SITE_SCOPE_MISMATCH');
        }
        if (!class_exists('SitePress') || !function_exists('wpml_get_setup_instance')) {
            throw new RuntimeException('WPML_PLUGIN_NOT_ACTIVE');
        }
        $before = self::status();
        if ($before['state'] === 'EN_ES_ONLY') return $before;
        if ($before['state'] === 'WPML_TABLE_MISSING' ||
            $before['state'] === 'WPML_NOT_CONFIGURED') {
            throw new RuntimeException('WPML_SCHEMA_OR_SETTINGS_NOT_READY');
        }
        $setup = wpml_get_setup_instance();
        if (!is_object($setup) || !method_exists($setup,'set_active_languages') ||
            !$setup->set_active_languages(self::LANGUAGES)) {
            throw new RuntimeException('WPML_NATIVE_LANGUAGE_ACTIVATION_FAILED');
        }
        global $sitepress;
        if (!is_object($sitepress) || !method_exists($sitepress,'set_default_language')) {
            throw new RuntimeException('WPML_SITEPRESS_NOT_READY');
        }
        if ($sitepress->get_default_language() !== 'en') {
            $result = $sitepress->set_default_language('en');
            if ($result === false) throw new RuntimeException('WPML_DEFAULT_LANGUAGE_FAILED');
        }
        if (function_exists('icl_set_setting')) {
            icl_set_setting('admin_default_language','en',true);
        }
        $after = self::status();
        if ($after['state'] !== 'EN_ES_ONLY') throw new RuntimeException('WPML_LANGUAGE_READBACK_MISMATCH');
        update_option('wayfa_wpml_language_policy_version', '1.0.0', false);
        return $after;
    }
}
if (defined('WP_CLI') && WP_CLI && class_exists('WP_CLI')) {
    WP_CLI::add_command('wayfa languages', function($args, $assoc) {
        $action = $args[0] ?? 'status';
        if (!in_array($action, array('status','apply'), true)) {
            WP_CLI::error('Only status and apply are supported');
            return;
        }
        try {
            $result = $action === 'apply'
                ? Wayfa_WPML_Language_Policy::apply()
                : Wayfa_WPML_Language_Policy::status();
            WP_CLI::log(wp_json_encode($result));
            if ($action === 'apply' && $result['state'] !== 'EN_ES_ONLY') {
                WP_CLI::error('Expected en/es only');
            }
        } catch (Throwable $e) {
            WP_CLI::error($e->getMessage());
        }
    });
}
