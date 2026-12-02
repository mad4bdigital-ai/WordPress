<?php
/**
 * Plugin Name: MAD4B Critical Front Scripts · ChatbotX + Top Cities
 * Description: Site-scoped late ChatbotX bootstrap, immediate native Swiper, and first-paint CSS stability.
 * Version: 0.1.0
 */
defined('ABSPATH')||exit;
require_once dirname(__DIR__,2).'/includes/class-mad4b-portable-module-scope.php';
final class MAD4B_Critical_Front_Scripts_V1 {
 private static $rendered=false;
 public static function scope():bool{
  return MAD4B_Portable_Module_Scope_V1::local_available()
   && (get_option('mad4b_critical_front_scripts_enabled_v1',false)==='yes'
       ||MAD4B_Portable_Module_Scope_V1::enabled('340-mad4b-critical-front-scripts'));
 }
 public static function frontend():bool{
  return self::scope()&&!is_admin()&&!wp_doing_ajax()&&!is_preview();
 }
 public static function chatbot_ready():bool{
  if(!self::frontend()||!class_exists('Customer_Messaging_Bridge',false)||!Customer_Messaging_Bridge::ready())return false;
  // Order/payment flows should never lose synchronous access to support.
  foreach(['is_checkout','is_cart','is_account_page'] as $fn)if(function_exists($fn)&&$fn())return false;
  return true;
 }
 public static function chatbot_bootstrap():void {
  if(!self::chatbot_ready())return;
  // The original WP footer tag is async and requests ChatbotX immediately.
  // Only replace it when our local loader exists; never emit both.
  $asset='mu-plugins/assets/mad4b-chatbotx-delay.js';
  $file=WP_CONTENT_DIR.'/'.$asset;
  if(!is_file($file)||!is_readable($file)){
   $asset='plugins/mad4b-platform/legacy-mu-tree/assets/mad4b-chatbotx-delay.js';
   $file=WP_CONTENT_DIR.'/'.$asset;
   if(!is_file($file)||!is_readable($file))return;
  }
  $s=Customer_Messaging_Bridge::settings();
  $ids=['workspaceId'=>(string)($s['workspace_id']??''),
        'webchatId'=>(string)($s['webchat_id']??''),
        'brandColor'=>(string)($s['brand_color']??'#2563eb')];
  if(!preg_match('/^[0-9]{1,20}$/D',$ids['workspaceId'])||!preg_match('/^[0-9]{1,20}$/D',$ids['webchatId']))return;
  wp_enqueue_script('mad4b-chatbotx-delay',content_url($asset),[],(string)filemtime($file),['in_footer'=>true,'strategy'=>'defer']);
  $ready=wp_add_inline_script('mad4b-chatbotx-delay','window.MAD4B_CHATBOTX_DELAY='.wp_json_encode([
   'origin'=>'https://chatbotx.mad4b.com/chat-widget/plugin.js',
   'settings'=>$ids,
   'desktopMs'=>3200,'mobileMs'=>5000
  ],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT).';','before');
  if(!$ready){wp_dequeue_script('mad4b-chatbotx-delay');return;}
  remove_action('wp_footer',['Customer_Messaging_Bridge','render_footer'],99);
 }
 public static function native_swiper():void {
  if(!self::frontend()||!is_front_page())return;
  global $wp_scripts;
  if(!($wp_scripts instanceof WP_Scripts))return;
  // Ordering-sensitive: Elementor's Swiper plus Jet gallery Swiper both have
  // inline/queue dependents. Keep them parser-ordered on the home page.
  foreach(['swiper','jet-swiper','mad4b-local-swiper-a11y'] as $h){
   if(!isset($wp_scripts->registered[$h]))continue;
   unset($wp_scripts->registered[$h]->extra['strategy']);
  }
 }
 private static function local_asset(string $url):bool {
  if(str_starts_with($url,'/')&&!str_starts_with($url,'//'))return str_starts_with($url,'/wp-content/');
  $p=wp_parse_url($url);$h=wp_parse_url((string)get_option('home',''));
  if(!is_array($p)||!is_array($h)||isset($p['user'])||isset($p['pass']))return false;
  return strtolower((string)($p['scheme']??''))==='https'
   && strtolower((string)($h['scheme']??''))==='https'
   && strtolower((string)($p['host']??''))===strtolower((string)($h['host']??''))
   && (int)($p['port']??443)===(int)($h['port']??443)
   && str_starts_with((string)($p['path']??''),'/wp-content/');
 }
 public static function script_tag(string $tag,string $handle,string $src):string {
  if(!self::frontend()||!is_front_page()||!in_array($handle,['swiper','jet-swiper','mad4b-local-swiper-a11y'],true))return $tag;
  if(!self::local_asset($src))return $tag;
  return (string)preg_replace('/\s(?:defer|async)(?:=(?:"[^"]*"|\x27[^\x27]*\x27|[^\s>]+))?(?=[\s>])/i','',$tag);
 }
 public static function swiper_native_excludes($excludes){
  if(!self::frontend()||!is_front_page()||!is_array($excludes))return $excludes;
  return array_values(array_unique(array_merge($excludes,[
   '/elementor/assets/lib/swiper/v8/swiper.min.js',
   '/jet-woo-product-gallery/assets/lib/swiper/swiper.min.js',
   'swiper.min.js','swiper.js'
  ])));
 }
 public static function critical_css():void {
  if(!self::frontend()||!is_front_page())return;
  if(!MAD4B_Portable_Module_Scope_V1::enabled('340-mad4b-critical-front-scripts'))return; // historical exact selectors only
  // Nested Elementor shortcode templates have visibility:hidden on headings
  // whose entrance animation never receives an init event.
  echo '<style id="mad4b-home-topcities-critical-css">';
  echo '.elementor-25909 .elementor-element-2215bc5.elementor-invisible{visibility:visible!important;opacity:1!important;animation:none!important}';
  echo '.elementor-element-e991bc9[data-mad4b-yt-id]{background-color:#d6c8b1!important;background-position:center!important;background-repeat:no-repeat!important;background-size:cover!important;}';
  echo '</style>'."\n";
 }
 public static function poster_preload():void {
  if(!self::frontend()||!is_front_page()||!class_exists('MAD4B_Delayed_Hero_YT',false)
   ||MAD4B_Delayed_Hero_YT::mode()==='native')return;
  $url=MAD4B_Delayed_Hero_YT::poster();
  if(!$url)return;
  $parts=wp_parse_url($url);
  if(!is_array($parts)||!self::local_asset($url)||isset($parts['query'])||isset($parts['fragment']))return;
  $path=(string)($parts['path']??'');
  if(!preg_match('#^/wp-content/uploads/[A-Za-z0-9/_~.\-]+\.(?:jpg|jpeg|png|webp|avif)$#iD',$path))return;
  if(str_contains($path,'..')||str_contains($path,'//'))return;
  $raw=ABSPATH.ltrim($path,'/');$file=is_file($raw.'.webp')?$raw.'.webp':$raw;
  if(!is_file($file))return;
  $href=rtrim((string)get_option('home',''),'/').'/'.ltrim($path,'/').(str_ends_with($file,'.webp')&& !str_ends_with($path,'.webp')?'.webp':'');
  echo '<link rel="preload" as="image" fetchpriority="high" href="'.esc_url($href).'" data-mad4b-hero-poster="true">'."\n";
 }
 public static function boot():void {
  if(!self::scope())return;
  add_action('wp_enqueue_scripts',[__CLASS__,'chatbot_bootstrap'],90);
  add_action('wp_enqueue_scripts',[__CLASS__,'native_swiper'],99);
  add_filter('script_loader_tag',[__CLASS__,'script_tag'],900,3);
  add_filter('litespeed_optimize_js_excludes',[__CLASS__,'swiper_native_excludes'],100);
  add_action('wp_head',[__CLASS__,'poster_preload'],1);
  add_action('wp_head',[__CLASS__,'critical_css'],3);
 }
}
add_action('init',['MAD4B_Critical_Front_Scripts_V1','boot'],25);
