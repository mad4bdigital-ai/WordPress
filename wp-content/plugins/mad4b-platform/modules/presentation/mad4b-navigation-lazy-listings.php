<?php
/**
 * Plugin Name: MAD4B Navigation Lazy Listings
 * Description: Brand-neutral JetEngine signed navigation and Elementor Nested Tabs on-demand loading.
 * Version: 1.2.1
 */
defined('ABSPATH') || exit;
// Transitional standalone MU release: delegate to the shipped Platform owner
// before declaring any compatibility implementation.
$mad4b_navigation_owner=WP_PLUGIN_DIR.'/mad4b-platform/modules/presentation/navigation-lazy-listings.php';
if(file_exists($mad4b_navigation_owner)||is_link($mad4b_navigation_owner)){
 if(is_file($mad4b_navigation_owner)&&is_readable($mad4b_navigation_owner)&&!is_link($mad4b_navigation_owner))require_once $mad4b_navigation_owner;
 unset($mad4b_navigation_owner);
 return;
}
unset($mad4b_navigation_owner);
if (defined('MAD4B_NAVIGATION_LAZY_BOOTSTRAPPED') || class_exists('MAD4B_Navigation_Lazy_Listings_V1', false)) return;
define('MAD4B_NAVIGATION_LAZY_BOOTSTRAPPED',true);
if (!class_exists('MAD4B_Navigation_Lazy_Listings_V1', false)) {
final class MAD4B_Navigation_Lazy_Listings_V1 {
 // Pinned to the immutable artifact by the source build step. A company
 // release consists only of this loader + its exact JS, no hidden MU assets.
 private const ASSET_SHA256 = 'ea09566dff9a2a5bf9dbf2449cfdafd5023548f70ce6e4d0b4b8ee0736946654';
 public static function signed_options($options,$settings) {
  if (!is_array($settings) || !is_array($options) || !function_exists('jet_engine')) return $options;
  $classes=preg_split('/\s+/',trim((string)($settings['_css_classes']??'')));
  if (!in_array('navigation-editor-grid',$classes,true)) return $options;
  $handler=jet_engine()->listings->ajax_handlers??null;
  if (!$handler || !method_exists($handler,'maybe_add_settings_signature')) return $options;
  $signed=$handler->maybe_add_settings_signature($settings);
  if (!is_array($signed) || empty($signed['_jet_engine_settings_signature'])) return $options;
  if (!hash_equals((string)($options['settings_signature']??''),(string)$signed['_jet_engine_settings_signature'])) return $options;
  $strip=static function(array $data) use (&$strip):array {
   foreach($data as $key=>$value){
    if (!is_array($value))continue;
    $value=$strip($value);
    if($value===[])unset($data[$key]);else $data[$key]=$value;
   }
   return $data;
  };
  $compact=$strip($signed);
  $resigned=$handler->maybe_add_settings_signature($compact);
  if (is_array($resigned) && hash_equals((string)$signed['_jet_engine_settings_signature'],(string)($resigned['_jet_engine_settings_signature']??''))) $signed=$compact;
  $options['signed_widget_settings']=$signed;
  return $options;
 }
 public static function enqueue():void {
  if(is_admin() || !function_exists('jet_engine'))return;
  // Browsers and edge caches can retain public JS for 30 days. The site
  // removes query-based version parameters, so use a hash in the physical URL.
  // SHA is pinned at build/release time and the exact file is part of the
  // same release component. No original JS file is required in new tenants.
  $digest=self::ASSET_SHA256;
  $short=substr($digest,0,12);
  $filename='navigation.'.$short.'.js';
  // Native package asset wins; preserve the reviewed legacy release lane
  // for companies where Platform has not yet shipped the immutable artifact.
  $owner=WP_PLUGIN_DIR.'/mad4b-platform/mad4b-platform.php';
  $relative='assets/navigation-lazy-listings/'.$filename;
  $native=dirname($owner).'/'.$relative;
  $immutable=(defined('WPMU_PLUGIN_DIR') ? WPMU_PLUGIN_DIR : WP_CONTENT_DIR . '/mu-plugins').'/mad4b-navigation-lazy-listings/'.$filename;
  if(__DIR__===dirname($owner).'/modules/presentation'||file_exists($native)||is_link($native)) {
   if(!is_file($native)||!is_readable($native)||is_link($native)||
       !hash_equals($digest,(string)hash_file('sha256',$native))) {
    do_action('mad4b/navigation/immutable_asset_missing',$short);
    return;
   }
   $src=plugins_url($relative,$owner);
  } elseif(is_readable($immutable) && hash_equals($digest,(string)hash_file('sha256',$immutable))) {
   $src=content_url('/mu-plugins/mad4b-navigation-lazy-listings/'.$filename);
  } else {
   // Explicit compatibility fallback on older tenants. Release certification
   // rejects it, so a missing immutable file cannot silently pass readiness.
   $legacy=__DIR__.'/assets/mad4b-navigation-lazy-listings.js';
   do_action('mad4b/navigation/immutable_asset_missing',$short);
   if(!is_readable($legacy))return;
   $src=plugin_dir_url(__FILE__).'assets/mad4b-navigation-lazy-listings.js';
  }
  wp_enqueue_script('mad4b-navigation-lazy-listings',$src,[],null,false);
 }
 public static function script_tag($tag,$handle) {
  return $handle==='mad4b-navigation-lazy-listings'
   ? preg_replace('/<script\b/i','<script data-no-optimize="1" data-no-defer="1"',$tag,1):$tag;
 }
}
add_filter('jet-engine/listing/grid/lazy-load/options',[MAD4B_Navigation_Lazy_Listings_V1::class,'signed_options'],20,2);
add_action('wp_enqueue_scripts',[MAD4B_Navigation_Lazy_Listings_V1::class,'enqueue'],15);
add_filter('script_loader_tag',[MAD4B_Navigation_Lazy_Listings_V1::class,'script_tag'],50,2);
}
