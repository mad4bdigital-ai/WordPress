<?php
/**
 * Plugin Name: MAD4B Cache Lifecycle
 * Description: Tenant-local targeted invalidation, cache freshness and context isolation, coordinated by the existing Company Manager.
 * Version: 1.0.39
 * Requires PHP: 8.0
 */
defined('ABSPATH')||exit;
require_once __DIR__.'/includes/runtime.php';
require_once __DIR__.'/includes/litespeed-guest-error-handling.php';
if(!class_exists('MAD4B_Object_Cache_Backend_Compat_V1',false)){
    require_once __DIR__.'/includes/object-cache-backend-compat.php';
}
MAD4B_Object_Cache_Backend_Compat_V1::boot();
// Original conservative cookie policy; preserve an existing early MU owner.
if(!class_exists('MAD4B_Public_Cookie_Cache_Contract_V1',false)){
    require_once __DIR__.'/includes/public-cookie-cache-contract.php';
}
// Existing MU installations retain ownership until their migration is verified.
if(!class_exists('MAD4B_Page_Dependency_Cache',false)){
    require_once __DIR__.'/includes/page-dependency-cache.php';
}
// Retain the existing MU owner until its separate live migration qualifies.
if(!class_exists('MAD4B_Company_Browser_HTML_Policy',false)){
    require_once __DIR__.'/includes/company-browser-html-policy.php';
}
if(!class_exists('MAD4B_Published_Content_Scope_Cache',false)){
    require_once __DIR__.'/includes/published-content-scope-cache.php';
}
if(!class_exists('MAD4B_Pricing_Cache_Inheritance_V1',false)){
    require_once __DIR__.'/includes/pricing-cache-inheritance.php';
}
// Keep an existing query governor (including partial ownership) untouched.
add_action('plugins_loaded',static function():void{
    foreach ([
        'mad4b_render_query_has_untrusted_market_header',
        'mad4b_render_query_private_context',
        'mad4b_render_query_wcml_runtime_ready',
        'mad4b_render_query_market_identity',
        'mad4b_render_query_sensitive_semantics',
        'mad4b_render_query_market_partition_ready',
        'mad4b_render_query_market_canary_context',
        'mad4b_render_query_market_canary_inspect',
        'mad4b_render_query_policy_candidate',
        'mad4b_render_query_policy',
        'mad4b_render_query_scope_option',
        'mad4b_render_query_scope_bump',
        'mad4b_render_query_scope_bump_post',
        'mad4b_render_query_scope_bump_membership_post',
        'mad4b_render_query_scope_bump_term',
        'mad4b_render_query_scope_spec',
        'mad4b_render_query_effective_generation',
        'mad4b_render_query_generation_for_id',
        'mad4b_render_query_bypass_cache',
        'mad4b_render_query_invalidate',
        'mad4b_render_query_changed_post',
        'mad4b_render_query_is_generated_meta_artifact',
        'mad4b_render_query_invalidate_wpml_term_links',
    ] as $symbol)if(function_exists($symbol))return;
    if(class_exists('MAD4B_Render_Query_Public_Fragments',false))return;
    if(class_exists('MAD4B_Adaptive_Render_Profile_V1',false))return;
    require_once __DIR__.'/includes/render-governor/mad4b-render-query-governor.php';
},7);
require_once __DIR__.'/includes/query-definition-observer.php';
require_once __DIR__.'/includes/query-definition-epochs.php';
require_once __DIR__.'/includes/query-definition-delivery.php';
require_once __DIR__.'/includes/control.php';
MAD4B_Cache_Lifecycle_Control_V1::boot();
register_activation_hook(__FILE__,[MAD4B_Cache_Lifecycle_Control_V1::class,'activate']);
