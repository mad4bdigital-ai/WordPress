<?php
/** Plugin Name: MAD4B Accommodation Policy Presentation */
defined('ABSPATH')||exit;
add_action('plugins_loaded',static function(){
 $root=(is_dir(dirname(__DIR__,3).'/legacy-mu-tree/shared-product-core')?dirname(__DIR__,3).'/legacy-mu-tree/shared-product-core/':(defined('WPMU_PLUGIN_DIR')?WPMU_PLUGIN_DIR.'/shared-product-core/':''));
 if(!function_exists('shared_product_tour_context') && is_readable($root.'pricing/strategy-registry.php'))require_once $root.'pricing/strategy-registry.php';
 if(!function_exists('shared_product_rate_related_options') && is_readable($root.'adapters/tour-rate-related-options.php'))require_once $root.'adapters/tour-rate-related-options.php';
 $component=WP_PLUGIN_DIR.'/commerce-composition/includes/AccommodationPolicyComponent.php';
 if(is_readable($component))require_once $component;
},25);
