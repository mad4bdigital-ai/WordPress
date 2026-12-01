<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
/** Read-only source language evidence, independent of site enrollment. */
final class MAD4B_SCP_Language_Authority {
    public static function resolve_default_language(): array {
        $wpml = function_exists('apply_filters') ? apply_filters('wpml_default_language', null) : null;
        $pll = function_exists('pll_default_language') ? pll_default_language('slug') : null;
        // A switched request locale is not site language authority.
        $locale = function_exists('get_option') ? get_option('WPLANG', '') : null;
        if ($locale === '' || $locale === false) {
            $locale = defined('WPLANG') && WPLANG !== '' ? WPLANG : 'en_US';
        }
        $wpml_active = defined('ICL_SITEPRESS_VERSION') || (function_exists('has_filter') && has_filter('wpml_default_language') !== false);
        $pll_active = function_exists('pll_default_language');
        $authority = self::select($wpml, $pll, ($wpml_active || $pll_active) ? null : $locale);
        return $authority;
    }
    /** Compare locale spellings without equating distinct regional languages. */
    public static function language_key($value): ?string {
        if (!is_string($value) || !preg_match('/^[a-zA-Z]{2,8}(?:[-_][a-zA-Z0-9]{2,8})*$/D', $value)) return null;
        return strtolower(str_replace('_', '-', $value));
    }
    /** Resolve the actual document language, never the requesting user's locale. */
    public static function document_context(int $post_id, array $authority): array {
        $language = null;
        if (($authority['state'] ?? '') === 'resolved') {
            if ($authority['provider'] === 'wpml' && function_exists('apply_filters')) {
                $details = apply_filters('wpml_post_language_details', null, $post_id);
                if (is_array($details)) $language = $details['language_code'] ?? null;
            } elseif ($authority['provider'] === 'polylang' && function_exists('pll_get_post_language')) {
                $language = pll_get_post_language($post_id, 'slug');
            } elseif ($authority['provider'] === 'wordpress') {
                $language = $authority['language'];
            }
        }
        $key = self::language_key($language);
        return array('language'=>$key === null ? null : $language,
            'state'=>$key === null ? 'unresolved' : 'resolved',
            'is_default_language'=>$key === null ? null : $key === self::language_key($authority['language'] ?? null));
    }
    public static function select($wpml, $pll, $locale): array {
        $valid = static fn($value) => is_string($value) && preg_match('/^[a-zA-Z]{2,8}(?:[-_][a-zA-Z0-9]{2,8})*$/D', $value);
        if ($valid($wpml) && $valid($pll) && self::language_key($wpml)!==self::language_key($pll)) return array('language'=>null,'provider'=>'conflict','state'=>'unresolved');
        foreach (array('wpml'=>$wpml,'polylang'=>$pll,'wordpress'=>$locale) as $provider=>$value) {
            if ($valid($value)) return array('language'=>$value,'provider'=>$provider,'state'=>'resolved');
        }
        return array('language'=>null,'provider'=>null,'state'=>'unresolved');
    }
}
