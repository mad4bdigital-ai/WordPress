<?php
/**
 * Plugin Name: MAD4B Wayfatours — Anonymous Safe-Cookie Vary Normalizer
 * Description: Prevents per-tracking-value FastCGI cache fragmentation on explicitly public anonymous pages.
 * Version: 1.0.1
 */
defined('ABSPATH') || exit;

final class MAD4B_Wayfa_Public_Cookie_Vary {
    public static function eligible_request():bool {
        if (PHP_SAPI==='cli' || ($_SERVER['REQUEST_METHOD']??'')!=='GET'
            || !empty($_SERVER['QUERY_STRING']) || is_admin() || wp_doing_ajax()
            || is_user_logged_in() || is_preview() || is_404()
            || (defined('REST_REQUEST') && REST_REQUEST))return false;
        foreach (['HTTP_AUTHORIZATION','HTTP_X_WP_NONCE','HTTP_X_REQUESTED_WITH',
            'HTTP_X_MAD4B_CURRENCY','HTTP_X_MAD4B_MARKET_CONTEXT',
            'HTTP_X_MAD4B_PASSPORT','HTTP_X_MAD4B_BYPASS_CACHE',
            'HTTP_X_GEO_COUNTRY','HTTP_CF_IPCOUNTRY'] as $header) {
            if (!empty($_SERVER[$header]))return false;
        }
        $cookie=(string)($_SERVER['HTTP_COOKIE']??'');
        if ($cookie==='' || strlen($cookie)>4096)return false;
        // Exact same allowlist/limits as the Wayfatours Nginx anonymous cookie map.
        $tracking='(?:_ga(?:_[A-Za-z0-9]+)?|_gid|_gat(?:_[A-Za-z0-9]+)?|_gcl_(?:au|aw|dc|gb)|_fbp|_fbc|_clck|_clsk|sbjs_(?:migrations|current_add|first_add|current|first|udata|session))';
        $pattern='~^(?:(?:'.$tracking.'=[^;\r\n]{0,256}|wp-wpml_current_language=(?:en|es)|mad4b_locale_seen=1)(?:;[ \t]*|$))+$~iD';
        if (!preg_match($pattern,$cookie))return false;
        if (preg_match('/wp-wpml_current_language=[^;]*(?:;[^;]*)*;[ \t]*wp-wpml_current_language=/i',$cookie))return false;
        $path=(string)wp_parse_url((string)($_SERVER['REQUEST_URI']??''),PHP_URL_PATH);
        $path_locale=preg_match('~^/es(?:/|$)~',$path)?'es':'en';
        if (preg_match('/(?:^|;[ \t]*)wp-wpml_current_language=(en|es)(?:;|$)/i',$cookie,$m)
            && !hash_equals($path_locale,$m[1]))return false;
        return true;
    }

    public static function normalize_public_headers():void {
        $all=headers_list();
        $public=false;$vary=[];
        foreach($all as $line) {
            if (preg_match('/^X-Wayfa-Public-Page:\s*(?:1|T)\s*$/i',$line))$public=true;
            if (preg_match('/^Set-Cookie:/i',$line))return;
            if (preg_match('/^Cache-Control:\s*.*(?:private|no-cache|no-store)/i',$line))return;
            if (preg_match('/^X-MAD4B-Cache-Policy:\s*(?:private-context|private-commerce)/i',$line))return;
            if (preg_match('/^Vary:\s*(.*)$/i',$line,$m)) {
                foreach(explode(',',$m[1]) as $part) {
                    $name=trim($part);
                    if($name!=='')$vary[strtolower($name)]=$name;
                }
            }
        }
        if (!$public || empty($vary['cookie']) || isset($vary['*']))return;
        // Nginx cache key already separates WPML locale and safe-cookie class.
        // Removing only the upstream Cookie token avoids unbounded variations by
        // analytics value. Preserve every other Vary token (including User-Agent).
        unset($vary['cookie']);
        header_remove('Vary');
        if ($vary)header('Vary: '.implode(', ',array_values($vary)),true);
    }

    public static function boot():void {
        add_action('template_redirect',static function():void {
            if (!self::eligible_request())return;
            header_register_callback([self::class,'normalize_public_headers']);
        },PHP_INT_MAX);
    }
}
MAD4B_Wayfa_Public_Cookie_Vary::boot();
