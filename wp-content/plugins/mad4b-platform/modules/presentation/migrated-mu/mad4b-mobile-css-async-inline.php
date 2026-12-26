<?php
/**
 * Plugin Name: MAD4B Mobile CSS Async Inline Contract
 * Version: 1.0.0
 * Description: One mobile first-paint owner: verified critical CSS, one async rest stylesheet, inline fallback loader.
 */
defined('ABSPATH') || exit;

final class MAD4B_Mobile_CSS_Inline_Contract_V1 {
    private const POLICY = 'mad4b-mobile-css-delivery-policy.json';
    private static array $policies = [];

    public static function policy(): array {
        $host = strtolower((string) wp_parse_url((string) get_option('home', ''), PHP_URL_HOST));
        $key = (int) get_current_blog_id() . '|' . $host;
        if (isset(self::$policies[$key])) return self::$policies[$key];
        $path = is_file(__DIR__ . '/' . self::POLICY) ? __DIR__ . '/' . self::POLICY : (WPMU_PLUGIN_DIR . '/' . self::POLICY);
        if ($host === '' || is_link($path) || !is_file($path)
            || @filesize($path) > 4096) return self::$policies[$key] = [];
        $config = json_decode((string) @file_get_contents($path), true);
        if (!is_array($config)
            || ($config['contract'] ?? '') !== 'mad4b.mobile-css-delivery.v1'
            || strtolower((string)($config['site_host'] ?? '')) !== $host
            || ($config['enabled'] ?? false) !== true
            || ($config['mode'] ?? '') !== 'critical_first_inline_async'
            || ($config['scope'] ?? '') !== 'verified_mobile_css_manifest'
            || ($config['single_css_owner'] ?? false) !== true) {
            return self::$policies[$key] = [];
        }
        return self::$policies[$key] = $config;
    }

    public static function active(): bool {
        // The CSS verifier owns ALL route, language, manifest and Elementor
        // evidence. This helper only supplies a loader after that verification.
        return self::policy() !== []
            && (string) ($_SERVER['MAD4B_TRUSTED_DEVICE_CLASS'] ?? '') === 'mobile'
            && (string) get_option('mad4b_perf_critical_css_v1', 'off') === 'on'
            && (!defined('LSCWP_V') || (
                (string) get_option('litespeed.conf.optm-css_async', '0') !== '1'
                && (string) get_option('litespeed.conf.optm-ucss', '0') !== '1'
            ));
    }

    public static function inline_loader(string $id): string {
        if ($id !== 'mad4b-css-rest-v1' || !self::active()) return '';
        // Inline utility, not another CSS fetcher: one existing media=print
        // stylesheet is promoted to all on load/timeout. Never invoke
        // loadCSS(), append duplicate link elements, or rewrite source CSS.
        // The verified critical <style> is already rendered before this link.
        $script = '(function(w,d){var e=d.getElementById("mad4b-css-rest-v1");'
            . 'if(!e)return;var done=function(){if(e.media!=="all")e.media="all";};'
            . 'if(e.media==="all")return;'
            . 'if(e.addEventListener)e.addEventListener("load",done,{once:true});'
            . 'if(d.readyState==="complete")done();'
            . 'else if(w.addEventListener)w.addEventListener("load",done,{once:true});'
            . 'w.setTimeout(done,6500);})(window,document)';
        return '<script data-no-optimize="1" data-mad4b-css-async-lib="inline-v1">'
            . $script . '</script>';
    }

    public static function status(): array {
        $config = self::policy();
        return [
            'contract' => 'mad4b.mobile-css-delivery.v1',
            'site' => strtolower((string) wp_parse_url((string) get_option('home',''), PHP_URL_HOST)),
            'policy_enabled' => $config !== [],
            'critical_css_option' => (string) get_option('mad4b_perf_critical_css_v1','off'),
            'global_litespeed_css_async' => (string) get_option('litespeed.conf.optm-css_async','0'),
            'mode' => $config['mode'] ?? 'native_fallback',
            'trusted_device' => (string) ($_SERVER['MAD4B_TRUSTED_DEVICE_CLASS'] ?? ''),
            'current_request_inline_eligible' => self::active(),
        ];
    }
}
