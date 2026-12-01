<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
/** Read-only source language evidence, independent of site enrollment. */
final class MAD4B_SCP_Language_Authority {
    public static function resolve_default_language(): array {
        $wpml = function_exists('apply_filters') ? apply_filters('wpml_default_language', null) : null;
        $pll = function_exists('pll_default_language') ? pll_default_language('slug') : null;
        $locale = function_exists('get_option') ? get_option('WPLANG', '') : null;
        if ($locale === '' && function_exists('get_locale')) $locale = get_locale();
        return self::select($wpml, $pll, $locale);
    }
    public static function select($wpml, $pll, $locale): array {
        $valid = static fn($value) => is_string($value) && preg_match('/^[a-zA-Z]{2,8}(?:[-_][a-zA-Z0-9]{2,8})*$/D', $value);
        if ($valid($wpml) && $valid($pll) && strcasecmp($wpml,$pll)!==0) return array('language'=>null,'provider'=>'conflict','state'=>'unresolved');
        foreach (array('wpml'=>$wpml,'polylang'=>$pll,'wordpress'=>$locale) as $provider=>$value) {
            if ($valid($value)) return array('language'=>$value,'provider'=>$provider,'state'=>'resolved');
        }
        return array('language'=>null,'provider'=>null,'state'=>'unresolved');
    }
}
