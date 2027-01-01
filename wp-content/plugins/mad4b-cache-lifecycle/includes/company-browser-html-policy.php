<?php
/**
 * Plugin Name: MAD4B Company Public HTML Browser Cache Policy v1 (Company Scoped)
 * Description: Company-default public catalogue HTML caching, isolated from commerce/session state; original WordPress/WCML remains authoritative.
 * Version: 1.3.2
 */
defined('ABSPATH') || exit;

final class MAD4B_Company_Browser_HTML_Policy {
    public const POLICY='browser.html.cache';

    // Weekly content-change cadence. Browser lifetime stays bounded because
    // existing server purge cannot invalidate an already-cached browser copy.
    private const MAX_TTL=1800;
    private const DEFAULTS=[
        'home_ttl_seconds'=>1800,          // 30 min
        'archive_ttl_seconds'=>1800,       // 30 min
        'destination_ttl_seconds'=>1800,   // 30 min
        'tour_ttl_seconds'=>1800,          // 30 min
        'page_ttl_seconds'=>1800,          // 30 min
    ];
    public static function company_bound(): bool {
        return class_exists('MAD4B_Experience_Site_Scope_V1',false)
            && MAD4B_Experience_Site_Scope_V1::bound()
            && in_array(wp_get_environment_type(),
                ['local','development','staging','production'],true);
    }
    public static function enabled(): bool {
        // Default to safe-on ONLY where the installed origin explicitly
        // advertises private per-client-IP market isolation. Production with
        // no trusted FastCGI isolation stays disabled unless independently
        // enabled by its company profile and validated by the same guards.
        $edge_isolated=(string)($_SERVER['MAD4B_IP_MARKET_CACHE_GATE']??'')==='v1';
        $default=$edge_isolated || wp_get_environment_type()==='staging'
            ? 'on' : 'off';
        return self::company_bound() &&
            get_option('mad4b_browser_html_public_v1',$default)==='on';
    }
    // Backward compatible method name; the runtime is no longer site/staging
    // hardcoded. Call company_bound() in new integrations.
    public static function staging(): bool {
        return wp_get_environment_type()==='staging' && self::company_bound();
    }
    private static function canonical_host(): string {
        $home=get_option('home','');
        return is_string($home)?strtolower((string)wp_parse_url($home,PHP_URL_HOST)):'';
    }
    private static function wpml_languages(): array {
        $active=apply_filters('wpml_active_languages',null,['skip_missing'=>0]);
        if(!is_array($active) || !$active)return [];
        return array_values(array_filter(array_map('strval',array_keys($active)),
            static fn($v)=>preg_match('/^[a-z]{2}(?:-[a-z]{2})?$/iD',$v)));
    }
    public static function provider($providers): array {
        if (!is_array($providers)) $providers=[];
        $providers['browser-html-public']=[
            'label'=>'Browser HTML Cache — Public Pages',
            'policy_id'=>self::POLICY,
            'fields'=>[
                'mode'=>['type'=>'enum','options'=>[
                    'public_safe_default'=>'Cache eligible public HTML by default',
                    'off'=>'Disable public HTML browser caching',
                ]],
                'home_ttl_seconds'=>['type'=>'int','min'=>0,'max'=>self::MAX_TTL],
                'archive_ttl_seconds'=>['type'=>'int','min'=>0,'max'=>self::MAX_TTL],
                'destination_ttl_seconds'=>['type'=>'int','min'=>0,'max'=>self::MAX_TTL],
                'tour_ttl_seconds'=>['type'=>'int','min'=>0,'max'=>self::MAX_TTL],
                'page_ttl_seconds'=>['type'=>'int','min'=>0,'max'=>self::MAX_TTL],
                // Backward compatibility: older company-wide TTL rule.
                'ttl_seconds'=>['type'=>'int','min'=>0,'max'=>self::MAX_TTL],
            ],
            'allowed_scopes'=>['company'],
        ];
        return $providers;
    }
    private static function route_kind(): string {
        if (is_front_page())return 'home';
        if (is_home() || is_post_type_archive() || is_category() || is_tag())return 'archive';
        if (is_tax('destinations'))return 'destination';
        if (is_tax())return 'archive';
        if (is_singular('tours-and-activities'))return 'tour';
        return 'page';
    }
    public static function config(): array {
        $defaults=array_merge(['mode'=>'public_safe_default'],self::DEFAULTS);
        $values=[];
        if (class_exists('MAD4B_Company_Policy_Registry_V2',false)) {
            $decision=MAD4B_Company_Policy_Registry_V2::resolve(self::POLICY,[],$defaults);
            $values=is_array($decision)?($decision['values']??[]):[];
        }
        if (!is_array($values))$values=[];
        // Preserve explicit existing company-wide TTL unless granular rules
        // override. Do not reinterpret the old 90-second default as an override.
        if (isset($values['ttl_seconds'])) {
            foreach (self::DEFAULTS as $key=>$value)
                if (!isset($values[$key]))$defaults[$key]=$values['ttl_seconds'];
        }
        $defaults=array_replace($defaults,$values);
        $times=[];
        foreach (self::DEFAULTS as $key=>$fallback)
            $times[$key]=max(0,min(self::MAX_TTL,(int)$defaults[$key]));
        $kind=self::route_kind();
        return [
            'contract'=>'mad4b.company.browser-html-cache-policy.v1',
            'mode'=>$defaults['mode']==='off'?'off':'public_safe_default',
            'route_kind'=>$kind,
            'ttl_seconds'=>$times[$kind.'_ttl_seconds'],
            'route_ttls'=>$times,
            'max_ttl_seconds'=>self::MAX_TTL,
            'default_on'=>self::enabled(),
            'private_content_cached'=>false,
            'market_specific_html_cached'=>false,
            'production_mutation'=>false,
        ];
    }
    private static function canonical_public_path(): bool {
        $path=(string)wp_parse_url((string)($_SERVER['REQUEST_URI']??''),PHP_URL_PATH);
        if ($path==='' || !str_starts_with($path,'/') || str_contains($path,'//')
            || preg_match('~/(?:cart|checkout|account|my-account|booking|reserve|order|order-pay|wp-json|wp-admin|wp-login|feed)(?:/|$)~i',$path))
            return false;
        $locale=(string)apply_filters('wpml_current_language','');
        $languages=self::wpml_languages();
        if (!in_array($locale,$languages,true)) return false;
        $host=self::canonical_host();
        if ($host==='')return false;
        $link='';
        if (is_front_page()) $link=(string)get_permalink((int)get_queried_object_id());
        elseif (is_home()) {
            $pfp=(int)get_option('page_for_posts',0);
            if ($pfp>0) {
                $p=get_queried_object();
                if (!$p instanceof WP_Post) $p=get_post($pfp);
                if (!$p instanceof WP_Post || $p->post_status!=='publish'
                    || post_password_required($p) || !is_post_publicly_viewable($p)) return false;
                $link=(string)get_permalink($p);
            } else {
                $link=(string)home_url('/');
            }
        } elseif (is_post_type_archive()) {
            $pt_obj=get_queried_object();
            $excluded_pts=(array)apply_filters('mad4b_public_cache_excluded_post_types',[
                'product','product_variation','shop_order','shop_coupon','attachment',
                'elementor_library','jet-form-builder','wpcf7_contact_form','wpforms','fluentform',
            ]);
            if (!$pt_obj instanceof WP_Post_Type || !$pt_obj->public || empty($pt_obj->has_archive)
                || in_array($pt_obj->name,$excluded_pts,true)
                || preg_match('~(?:order|booking|reservation|inquiry|enquiry|quote|account|member|payment|cart|checkout)~i',$pt_obj->name)) return false;
            $link=(string)get_post_type_archive_link($pt_obj->name);
        } elseif (is_singular()) {
            $p=get_queried_object();
            $excluded_pts=(array)apply_filters('mad4b_public_cache_excluded_post_types',[
                'product','product_variation','shop_order','shop_coupon','attachment',
                'elementor_library','jet-form-builder','wpcf7_contact_form','wpforms','fluentform',
            ]);
            if (!$p instanceof WP_Post || $p->post_status!=='publish'
                || post_password_required($p) || !is_post_publicly_viewable($p)
                || in_array($p->post_type,$excluded_pts,true)
                || preg_match('~(?:order|booking|reservation|inquiry|enquiry|quote|account|member|payment|cart|checkout)~i',$p->post_type)) return false;
            $slug=strtolower((string)$p->post_name);
            if ($slug!=='' && preg_match('~^(?:cart|checkout|account|my-account|login|register|payment|order|booking|reservation|reserve|enquiry|inquiry|contact|plan-a-trip|planifica|cuenta|pago|registro|customer|privacy-request|thank-you|confirmation)$~i',$slug)) return false;
            $link=(string)get_permalink($p);
        } elseif (is_category() || is_tag() || is_tax()) {
            $term=get_queried_object();
            if (!$term instanceof WP_Term) return false;
            $excluded_tax=(array)apply_filters('mad4b_public_cache_excluded_taxonomies',[]);
            $tax_obj=get_taxonomy($term->taxonomy);
            if (!$tax_obj || !$tax_obj->public || !$tax_obj->publicly_queryable
                || in_array($term->taxonomy,$excluded_tax,true)
                || str_starts_with($term->taxonomy,'product_')
                || str_starts_with($term->taxonomy,'pa_')) return false;
            $url=get_term_link($term);
            $link=is_wp_error($url)?'':(string)$url;
        } else return false;
        if (!$link || strtolower((string)wp_parse_url($link,PHP_URL_HOST))!==$host
            || wp_parse_url($link,PHP_URL_QUERY)!==null) return false;
        $canonical=(string)wp_parse_url($link,PHP_URL_PATH);
        if ($canonical!==$path) return false;
        // The site's own WPML active/default languages are authoritative.
        // No hardcoded EN/AR/FR/... assumptions and no foreign locale cache.
        $default=(string)apply_filters('wpml_default_language','en');
        if (!in_array($default,$languages,true))return false;
        if ($locale!==$default)return str_starts_with($path,'/'.$locale.'/');
        foreach($languages as $language) {
            if ($language===$default)continue;
            if ($path==='/'.$language || str_starts_with($path,'/'.$language.'/'))
                return false;
        }
        return true;
    }

    /**
     * Market-scoped anonymous HTML: the installed WCML geo provider is the
     * source of truth, never a locale table or caller-supplied country header.
     * The non-base market requires a trusted Nginx FastCGI parameter that is
     * present ONLY when the origin cache key isolates the actual client IP.
     * Browser/CDN HTML remains private/no-store in that mode.
     */
    public static function market_scope_verified(): bool {
        if(get_option('woocommerce_default_customer_address','')!=='base'
            || !function_exists('get_woocommerce_currency')
            || !function_exists('mad4b_render_query_market_identity'))return false;
        $base=(string)get_option('woocommerce_currency','');
        $current=(string)get_woocommerce_currency();
        if(!preg_match('/^[A-Z]{3}$/D',$base)
            || !preg_match('/^[A-Z]{3}$/D',$current))return false;
        $market=mad4b_render_query_market_identity();
        if(!is_array($market) || (string)($market['currency']??'')!==$current)return false;
        $country=(string)($market['country']??'');
        if($country==='base'){
            return $current===$base
                && !(function_exists('wcml_is_multi_currency_on')&&wcml_is_multi_currency_on());
        }
        if(!preg_match('/^[A-Z]{2}$/D',$country))return false;
        // Not a user header: this explicit FastCGI parameter is owned by the
        // site-origin Nginx and never by a browser, WordPress cookie or URL.
        return (string)($_SERVER['MAD4B_IP_MARKET_CACHE_GATE']??'')==='v1';
    }

    public static function eligible(): bool {
        if (!self::enabled() || PHP_SAPI==='cli'
            || is_admin() || is_user_logged_in() || is_preview() || is_feed()
            || is_search() || is_404() || wp_doing_ajax()
            || (defined('REST_REQUEST')&&REST_REQUEST)
            || ($_SERVER['REQUEST_METHOD']??'')!=='GET') return false;
        // Strict first-visit anonymous shell. Presence of ANY cookie prevents
        // browser HTML cache; a later visitor-market cookie creates a new state.
        foreach (['HTTP_COOKIE','HTTP_AUTHORIZATION','PHP_AUTH_USER','HTTP_X_WP_NONCE',
            'HTTP_X_MAD4B_BYPASS_CACHE','HTTP_X_MAD4B_CURRENCY',
            'HTTP_X_GEO_COUNTRY','HTTP_X_FORWARDED_GEO_COUNTRY',
            'HTTP_X_REQUESTED_WITH','HTTP_X_MAD4B_DYNAMIC_CSS',
            'HTTP_X_MAD4B_CSS_PRIORITY','HTTP_CF_IPCOUNTRY'] as $field) {
            if ($field==='HTTP_COOKIE'
                && class_exists('MAD4B_Public_Cookie_Cache_Contract_V1', false)
                && MAD4B_Public_Cookie_Cache_Contract_V1::allow((string)($_SERVER[$field]??''))) continue;
            if (!empty($_SERVER[$field])) return false;
        }
        if (!empty($_SERVER['QUERY_STRING']))return false;
        if (defined('DONOTCACHEPAGE')&&DONOTCACHEPAGE)return false;
        if (function_exists('is_cart') && is_cart())return false;
        if (function_exists('is_checkout') && is_checkout())return false;
        if (function_exists('is_account_page') && is_account_page())return false;
        if (!self::market_scope_verified())return false;
        return self::canonical_public_path();
    }
    public static function apply_headers(): void {
        if (headers_sent() || !self::eligible()) return;
        $cfg=self::config();
        if ($cfg['mode']!=='public_safe_default' || $cfg['ttl_seconds']<1) return;
        $headers=headers_list();
        $vary=[];
        $declaredPublic=false;
        foreach ($headers as $header) {
            if (preg_match('/^Set-Cookie:/i',$header))return;
            // Never replace explicit private/no-cache decisions. Other
            // WordPress plugins retain authority over their response.
            if (preg_match('/^Cache-Control:\s*(.*)$/i',$header,$parts)
                && preg_match('/(?:^|,)\s*(?:private|no-store|no-cache|max-age\s*=\s*0)(?:\b|,)/i',$parts[1]))return;
            if (preg_match('/^X-MAD4B-Cache-Policy:\s*(?:private-context|private-commerce)/i',$header))return;
            if (preg_match('/^X-MAD4B-Cache-Eligibility:\s*public-static-v1\s*$/i',$header))$declaredPublic=true;
            if (preg_match('/^Vary:\s*(.*)$/i',$header,$parts))
                foreach(explode(',',$parts[1]) as $v)$vary[strtolower(trim($v))]=true;
        }
        // Existing signed/validated public route owner has a more restrictive
        // front-page/archive eligibility gate; do not expand public cache to
        // routes with unverified Elementor/WCML/market dependencies yet.
        if (!$declaredPublic)return;
        // Cache lifecycle purges server URLs on content edits, while browser
        // copies remain TTL bounded; no live client purge is claimed.
        $is_litespeed=defined('LSCWP_V')
            || str_contains(strtolower((string)($_SERVER['SERVER_SOFTWARE']??'')),'litespeed');
        if ($is_litespeed) {
            // LiteSpeed manages device/guest/currency varies natively via _lscache_vary.
            // Never emit raw Vary: User-Agent on LSCache origins or touch cache-mobile.
            header('X-LiteSpeed-Cache-Control: public,max-age='.$cfg['ttl_seconds'],true);
        } else {
            if (!isset($vary['cookie']))header('Vary: Cookie',false);
            if (!isset($vary['user-agent']))header('Vary: User-Agent',false);
        }
        header('Cache-Control: public, max-age='.$cfg['ttl_seconds'].', stale-while-revalidate=300, stale-if-error=86400',true);
        header('X-MAD4B-Browser-HTML: public-default-v1',true);
        header('X-MAD4B-Browser-HTML-TTL: '.$cfg['ttl_seconds'],true);
    }
    public static function boot(): void {
        add_filter('mad4b/policy_registry/providers',[self::class,'provider'],20);
        add_action('template_redirect',[self::class,'apply_headers'],9999);
    }
}
MAD4B_Company_Browser_HTML_Policy::boot();
