<?php
/**
 * Plugin Name: MAD4B Context Shell & Hydration
 * Description: Keeps public HTML pages cached across passive geo headers while hydrating country/passport/market context safely on the client.
 * Version: 1.0.0
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('mad4b_ctx_enabled')) {
    function mad4b_ctx_enabled(): bool {
        if (defined('MAD4B_PERF_CONTEXT_HYDRATION_V1') && !MAD4B_PERF_CONTEXT_HYDRATION_V1) {
            return false;
        }
        $opt = get_option('mad4b_perf_context_hydration_v1', true);
        return (bool) apply_filters('mad4b_perf_context_hydration_enabled', $opt !== false && $opt !== '0' && $opt !== 0);
    }
}

if (!function_exists('mad4b_ctx_iso2')) {
    function mad4b_ctx_iso2($raw): string {
        $v = strtoupper(trim((string) $raw));
        if ($v === '' || $v === 'XX' || $v === 'T1') {
            return '';
        }
        return preg_match('/^[A-Z]{2}$/', $v) ? $v : '';
    }
}

if (!function_exists('mad4b_ctx_resolve_bucket')) {
    function mad4b_ctx_resolve_bucket(string $country): string {
        $country = mad4b_ctx_iso2($country);
        if ($country === '') {
            return 'DEFAULT';
        }
        $default_buckets = [
            'EG'  => ['EG'],
            'GCC' => ['SA', 'AE', 'KW', 'QA', 'BH', 'OM'],
            'EU'  => ['AT', 'BE', 'BG', 'HR', 'CY', 'CZ', 'DK', 'EE', 'FI', 'FR', 'DE', 'GR', 'HU', 'IE', 'IT', 'LV', 'LT', 'LU', 'MT', 'NL', 'PL', 'PT', 'RO', 'SK', 'SI', 'ES', 'SE'],
        ];
        $custom = get_option('mad4b_perf_market_buckets_v1', []);
        $buckets = is_array($custom) && !empty($custom) ? $custom : $default_buckets;
        $resolved = 'DEFAULT';
        foreach ($buckets as $bucket_name => $codes) {
            if (is_array($codes) && in_array($country, $codes, true)) {
                $resolved = strtoupper((string) $bucket_name);
                break;
            }
        }
        return (string) apply_filters('mad4b_perf_market_bucket', $resolved, $country);
    }
}

if (!function_exists('mad4b_ctx_collect')) {
    function mad4b_ctx_collect(): array {
        $geo_headers = [
            'HTTP_CF_IPCOUNTRY',
            'HTTP_X_CF_IPCOUNTRY',
            'HTTP_X_COUNTRY_CODE',
            'HTTP_X_GEOIP_COUNTRY',
            'HTTP_X_GEO_COUNTRY',
            'HTTP_X_FORWARDED_GEO_COUNTRY',
        ];
        $country = '';
        $source = 'default';
        foreach ($geo_headers as $h) {
            if (!empty($_SERVER[$h])) {
                $iso = mad4b_ctx_iso2($_SERVER[$h]);
                if ($iso !== '') {
                    $country = $iso;
                    $source = 'edge-headers';
                    break;
                }
            }
        }

        $passport = !empty($_SERVER['HTTP_X_MAD4B_PASSPORT']) ? mad4b_ctx_iso2($_SERVER['HTTP_X_MAD4B_PASSPORT']) : '';
        if ($passport !== '' && $source === 'default') {
            $source = 'edge-headers';
        }

        $market_ctx = '';
        if (!empty($_SERVER['HTTP_X_MAD4B_MARKET_CONTEXT'])) {
            $market_ctx = substr((string) preg_replace('/[^A-Za-z0-9_.:-]/', '', (string) $_SERVER['HTTP_X_MAD4B_MARKET_CONTEXT']), 0, 64);
        }

        $currency = 'USD';
        if (!empty($_COOKIE['wcml_client_currency'])) {
            $c = strtoupper(trim((string) $_COOKIE['wcml_client_currency']));
            if (preg_match('/^[A-Z]{3}$/', $c)) {
                $currency = $c;
            }
        }

        $lang = 'en';
        if (!empty($_COOKIE['wp-wpml_current_language'])) {
            $l = strtolower(trim((string) $_COOKIE['wp-wpml_current_language']));
            if (preg_match('/^[a-z]{2}(?:-[a-z]{2})?$/', $l)) {
                $lang = $l;
            }
        } elseif (function_exists('apply_filters')) {
            $wpml = apply_filters('wpml_current_language', null);
            if (is_string($wpml) && preg_match('/^[a-z]{2}(?:-[a-z]{2})?$/i', $wpml)) {
                $lang = strtolower($wpml);
            }
        }

        $bucket_key = $passport !== '' ? $passport : $country;
        $bucket = mad4b_ctx_resolve_bucket($bucket_key);

        return [
            'country'        => $country,
            'passport'       => $passport,
            'market_context' => $market_ctx,
            'bucket'         => $bucket,
            'currency'       => $currency,
            'lang'           => $lang,
            'source'         => $source,
            'varying_ssr'    => (bool) apply_filters('mad4b_perf_context_varying_ssr', false),
            'ts'             => time(),
        ];
    }
}

add_action('rest_api_init', function () {
    if (!mad4b_ctx_enabled()) {
        return;
    }
    register_rest_route('mad4b-perf/v1', '/context', [
        'methods'             => 'GET',
        'permission_callback' => '__return_true',
        'callback'            => function () {
            $data = mad4b_ctx_collect();
            $res = new WP_REST_Response($data, 200);
            $res->header('Cache-Control', 'private, no-store, max-age=0');
            $res->header('Vary', 'CF-IPCountry, X-CF-IPCountry, X-Country-Code, X-MAD4B-Passport, X-MAD4B-Market-Context, Cookie');
            $res->header('X-MAD4B-Context-Source', $data['source']);
            return $res;
        },
    ]);
});

add_action('send_headers', function () {
    if (!mad4b_ctx_enabled() || is_admin() || wp_doing_ajax() || wp_doing_cron()) {
        return;
    }
    if (defined('REST_REQUEST') && REST_REQUEST) {
        return;
    }
    $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    if ($method !== 'GET' && $method !== 'HEAD') {
        return;
    }
    if (is_user_logged_in()) {
        return;
    }
    if (!headers_sent()) {
        header('X-MAD4B-Context-Shell: hydrated-v1');
    }
}, 20);

add_action('wp_footer', function () {
    if (!mad4b_ctx_enabled() || is_admin() || is_user_logged_in()) {
        return;
    }
    if (function_exists('is_cart') && (is_cart() || is_checkout() || is_account_page())) {
        return;
    }
    $endpoint = esc_url_raw(rest_url('mad4b-perf/v1/context'));
    $json_ep  = wp_json_encode($endpoint);
    echo "\n<script id=\"mad4b-context-hydration\">(function(){if(window.__mad4bCtxInit)return;window.__mad4bCtxInit=1;var ep={$json_ep},k='mad4b_ctx_v1',ttl=300000;function ck(n){var m=document.cookie.match(new RegExp('(?:^|; )'+n+'=([^;]*)'));return m?decodeURIComponent(m[1]):'';}function apply(d){if(!d||typeof d!=='object')return;window.MAD4B_CONTEXT=d;var r=document.documentElement;if(d.country)r.setAttribute('data-mad4b-country',d.country);if(d.passport)r.setAttribute('data-mad4b-passport',d.passport);if(d.bucket)r.setAttribute('data-mad4b-bucket',d.bucket);var s=document.querySelectorAll('[data-mad4b-context-slot]');for(var i=0;i<s.length;i++){var t=s[i].getAttribute('data-mad4b-context-slot');if(t&&d[t]!=null&&d[t]!=='')s[i].textContent=String(d[t]);}try{document.dispatchEvent(new CustomEvent('mad4b:context-ready',{detail:d}));}catch(e){}}try{var raw=sessionStorage.getItem(k);if(raw){var c=JSON.parse(raw);if(c&&c.t&&(Date.now()-c.t)<ttl&&c.d){apply(c.d);return;}}}catch(e){}var needsRemote=!!(window.MAD4B_CONTEXT_FORCE_FETCH||document.querySelector('[data-mad4b-context-remote=\"1\"]')||/(?:^|; )(?:mad4b_market_country|mad4b_passport|mad4b_country)=/.test(document.cookie));if(!needsRemote){apply({country:'',passport:'',market_context:'',bucket:'DEFAULT',currency:(ck('wcml_client_currency')||'USD').toUpperCase(),lang:(document.documentElement.lang||'en').slice(0,2).toLowerCase(),source:'client-default',varying_ssr:false});return;}function load(){fetch(ep,{credentials:'same-origin',headers:{'Accept':'application/json'}}).then(function(r){return r.ok?r.json():null;}).then(function(d){if(!d)return;try{sessionStorage.setItem(k,JSON.stringify({t:Date.now(),d:d}));}catch(e){}apply(d);}).catch(function(){});}if(window.requestIdleCallback){requestIdleCallback(load,{timeout:2500});}else{setTimeout(load,1200);}})();</script>\n";
}, 99);
