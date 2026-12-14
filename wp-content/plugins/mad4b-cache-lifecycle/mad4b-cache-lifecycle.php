<?php
/**
 * Plugin Name: MAD4B Cache Lifecycle
 * Description: Tenant-local targeted invalidation, cache freshness and context isolation, coordinated by the existing Company Manager.
 * Version: 1.0.30
 * Requires PHP: 8.0
 */
defined('ABSPATH')||exit;
require_once __DIR__.'/includes/runtime.php';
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
require_once __DIR__.'/includes/query-definition-observer.php';
require_once __DIR__.'/includes/query-definition-epochs.php';
require_once __DIR__.'/includes/query-definition-delivery.php';
require_once __DIR__.'/includes/control.php';
MAD4B_Cache_Lifecycle_Control_V1::boot();
register_activation_hook(__FILE__,[MAD4B_Cache_Lifecycle_Control_V1::class,'activate']);
