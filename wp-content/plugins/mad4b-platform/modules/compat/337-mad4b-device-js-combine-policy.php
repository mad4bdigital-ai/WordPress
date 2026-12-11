<?php
/**
 * Plugin Name: MAD4B Dynamic JS Combine Authority
 * Description: Device/locale/route-scoped LiteSpeed JS Combine selection with native fallback; no independent JS optimizer.
 * Version: 0.1.3
 */
defined('ABSPATH') || exit;
// Nginx provides this server-owned FastCGI parameter from its cache device map.
// LiteSpeed non-LSWS Mobile Cache requires the same 'ismobile' vary token.
// An untrusted client header, even if supplied, is overwritten for this host.
if (($_SERVER['HTTP_HOST']??'')==='tours.dev.mad4b.com'
    && function_exists('wp_get_environment_type')
    && wp_get_environment_type()==='staging'
    && in_array(($_SERVER['MAD4B_TRUSTED_DEVICE_CLASS']??''),['desktop','mobile'],true)) {
 $_SERVER['HTTP_X_LSCACHE_VARY_VALUE'] =
  $_SERVER['MAD4B_TRUSTED_DEVICE_CLASS']==='mobile' ? 'ismobile' : '';
}
final class MAD4B_Device_JS_Combine_V1 {
 const HOST='tours.dev.mad4b.com';
 const UUID='e5e64bca-ed62-48d2-b2b3-dff693cd702a';
 const POLICY=WP_CONTENT_DIR.'/mu-plugins/mad4b-js-autonomous-policy.json';
 private static $choice=null;
 private static function identity():array {
  if(!is_callable(['MAD4B_LSC_Local_Provider_V1','identity'])||!defined('LSCWP_V')||!defined('ELEMENTOR_VERSION'))return [];
  $identity=MAD4B_LSC_Local_Provider_V1::identity();
  return is_array($identity)?$identity:[];
 }
 public static function scope():bool {return self::identity()!==[];}
 // The historical FastCGI trial protocol is not a portable cache-partition proof.
 private static function legacy_scope(array $identity):bool {
  return ($identity['environment']??'')==='staging'&&($identity['host']??'')===self::HOST
   &&($identity['site_uuid']??'')===self::UUID&&LSCWP_V==='7.9.2'&&ELEMENTOR_VERSION==='4.3.5';
 }
 private static function read_policy():array {
  if(is_link(self::POLICY)||!is_readable(self::POLICY)||($bytes=@filesize(self::POLICY))===false||$bytes>90000)return [];
  $data=json_decode((string)@file_get_contents(self::POLICY),true);
  return is_array($data)?$data:[];
 }
 public static function policy_matches(array $data,array $identity):bool {
  if(empty($identity['site_uuid'])||empty($identity['host'])||!in_array($identity['environment']??'',['staging','production'],true)
   ||($data['site_uuid']??'')!==($identity['site_uuid']??null)
   ||($data['site_host']??'')!==($identity['host']??null)||!is_array($data['routes']??null))return false;
  if(($data['contract']??'')==='mad4b.js.route-policy.v1')return self::legacy_scope($identity);
  return ($data['contract']??'')==='mad4b.js.route-policy.v2'
   &&($data['environment']??'')===($identity['environment']??null);
 }
 // A portable certificate is bound to the actual route, device, provider and
 // installed source versions. A V1 certificate is never promoted cross-site.
 public static function certified_mode(array $data,array $identity,array $context,int $now):string {
  if(!self::policy_matches($data,$identity))return 'native';
  $lang=$context['locale']??'';$path=$context['path']??'';$device=$context['device']??'';
  if(!is_string($lang)||!is_string($path)||!in_array($device,['desktop','mobile'],true))return 'native';
  $route=$data['routes'][hash('sha256',$lang.'|'.$path)]??null;
  $item=is_array($route)?($route['devices'][$device]??null):null;
  if(!is_array($item)||($item['status']??'')!=='certified'
   ||!in_array($item['mode']??'',['files','full'],true)
   ||(int)($item['expires']??0)<=$now
   ||(int)($item['epoch']??0)!==($context['epoch']??null)
   ||(string)($item['guest_mode']??'')!==($context['guest_mode']??null)
   ||($item['litespeed']??null)!==($context['litespeed']??null)
   ||($item['elementor']??null)!==($context['elementor']??null))return 'native';
  if(($data['contract']??'')==='mad4b.js.route-policy.v2'){
   $provider=$context['cache_provider']??'';
   if(($route['path']??null)!==$path||($route['locale']??null)!==$lang
    ||!in_array($provider,['path_generation','native_litespeed_web'],true)
    ||($item['cache_provider']??'')!==$provider||($item['device']??'')!==$device
    ||($item['device_partition_verified']??false)!==true
    ||($context['device_partition_available']??false)!==true)return 'native';
  }
  return $item['mode'];
 }
 public static function device(string $ua):string {
  return preg_match('~Mobile|Android|Silk/|Kindle|BlackBerry|Opera Mini|Opera Mobi~i',$ua)?'mobile':'desktop';
 }
 public static function decision():string {
  if(self::$choice!==null)return self::$choice;
  if(!did_action('wp'))return 'native'; // Do not memoize a pre-query decision.
  self::$choice='native';
  if(!self::scope()||is_admin()||is_user_logged_in()||wp_doing_ajax()||is_preview()
   ||($_SERVER['REQUEST_METHOD']??'')!=='GET'||!empty($_SERVER['QUERY_STRING'])
   ||!empty($_SERVER['HTTP_COOKIE'])||!empty($_SERVER['HTTP_AUTHORIZATION'])
   ||(string)get_option('litespeed.conf.optm-js_defer','0')!=='0'
   ||(string)get_option('litespeed.conf.guest_optm','0')==='1'
   ||(string)get_option('litespeed.conf.optm-js_min','0')!=='1')return self::$choice;
  $path=(string)wp_parse_url((string)($_SERVER['REQUEST_URI']??''),PHP_URL_PATH);
  $ua=(string)($_SERVER['HTTP_USER_AGENT']??'');
  $lang=(string)apply_filters('wpml_current_language',null);
  if(!$ua||strlen($ua)>1024||(!empty($_SERVER['MAD4B_TRUSTED_DEVICE_CLASS'])
   && self::device($ua)!==$_SERVER['MAD4B_TRUSTED_DEVICE_CLASS'])
   ||!preg_match('#^/[a-zA-Z0-9/_~.\-]*$#D',$path)
   ||strlen($path)>250||strpos($path,'..')!==false||strpos($path,'//')!==false
   ||!preg_match('/^[a-zA-Z0-9_-]{1,40}$/D',$lang))return self::$choice;
  $identity=self::identity();
  $active=apply_filters('wpml_active_languages',null,'skip_missing=0');
  if(is_array($active)&&!isset($active[$lang]))return self::$choice;
  if(strtolower((string)wp_parse_url('http://'.($_SERVER['HTTP_HOST']??''),PHP_URL_HOST))!==($identity['host']??''))return self::$choice;
  // Explicit, isolated A/B only. Nginx bypass + no-store is mandatory.
  $manual=(string)($_SERVER['HTTP_X_MAD4B_JS_POLICY']??'');
  if($manual!==''){
   if(!self::legacy_scope($identity)||($_SERVER['HTTP_X_MAD4B_BYPASS_CACHE']??'')!=='1'
    ||($_SERVER['HTTP_X_MAD4B_DYNAMIC_CSS']??'')!=='native-v1')return self::$choice;
   if(in_array($manual,['native-v1','files-v1','full-v1'],true)){
    self::$choice=$manual==='files-v1'?'files':($manual==='full-v1'?'full':'native');
   }
   return self::$choice;
  }
  $provider=is_callable(['MAD4B_Page_Dependency_Cache','origin_provider'])?MAD4B_Page_Dependency_Cache::origin_provider():'';
  $device=self::device($ua);
  $partition=(string)get_option('litespeed.conf.cache-mobile','0')==='1'
   &&($provider==='native_litespeed_web'||($provider==='path_generation'&&($_SERVER['MAD4B_TRUSTED_DEVICE_CLASS']??'')===$device));
  self::$choice=self::certified_mode(self::read_policy(),$identity,[
   'locale'=>$lang,'path'=>$path,'device'=>$device,'epoch'=>(int)get_option('mad4b_css_ai_epoch_v1',1),
   'guest_mode'=>(string)get_option('litespeed.conf.guest','0'),'litespeed'=>LSCWP_V,'elementor'=>ELEMENTOR_VERSION,
   'cache_provider'=>$provider,'device_partition_available'=>$partition],time());
  return self::$choice;
 }
 public static function overview():array {
  $data=self::read_policy();
  if(!self::policy_matches($data,self::identity()))return [];
  $out=[];
  foreach($data['routes']??[] as $r){
   if(!is_array($r))continue;
   foreach(['desktop','mobile'] as $device){
    $p=$r['devices'][$device]??null;if(!is_array($p))continue;
    $trials=$p['trials']??[];
    $out[]=['path'=>$r['path']??'','locale'=>$r['locale']??'','device'=>$device,
      'status'=>$p['status']??'native','mode'=>$p['mode']??'native',
      'trials'=>is_array($trials)?count($trials):0,
      'reason'=>$p['decision']??implode(', ',array_slice($p['issues']??[],0,2))];
   }
  }
  return array_slice($out,0,200);
 }
 public static function combine($current){
  $d=self::decision();return $d==='native'?$current:'1';
 }
 public static function external_inline($current){
  $d=self::decision();return $d==='full'?'1':($d==='files'?'0':$current);
 }
 public static function combining():bool{return in_array(self::decision(),['files','full'],true);}
 public static function boot():void {
  add_filter('litespeed_conf_load_option_optm-js_comb',[__CLASS__,'combine'],99);
  add_filter('litespeed_conf_load_option_optm-js_comb_ext_inl',[__CLASS__,'external_inline'],99);
  add_action('rest_api_init',static function(){register_rest_route('mad4b/v1','/js-policy',[
   'methods'=>'GET','permission_callback'=>static function(){return current_user_can('manage_options');},
   'callback'=>static function(){return rest_ensure_response([
    'contract'=>'mad4b.js.route-policy.v2','scope'=>self::scope(),
    'global_defer'=>get_option('litespeed.conf.optm-js_defer'),
    'global_combine'=>get_option('litespeed.conf.optm-js_comb'),
    'global_external_inline'=>get_option('litespeed.conf.optm-js_comb_ext_inl'),
    'certification_required'=>true,'devices'=>self::overview()]);}]);});
 }
}
MAD4B_Device_JS_Combine_V1::boot();
