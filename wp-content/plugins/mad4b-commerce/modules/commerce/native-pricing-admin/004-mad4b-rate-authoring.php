<?php
/** Native Plugin Component: MAD4B Native Rate Authoring */
defined('ABSPATH')||exit;
if(!class_exists('MAD4B_Native_Rate_Authoring',false)):
final class MAD4B_Native_Rate_Authoring {
 private static function core_root():string {
  $native=dirname(__DIR__,3).'/legacy-mu-tree/shared-product-core/';
  if(is_dir($native))return $native;
  return defined('WPMU_PLUGIN_DIR')?WPMU_PLUGIN_DIR.'/shared-product-core/':'';
 }
 private static function policy_ready():bool {
  $root=self::core_root();
  if($root==='')return false;
  $policy=$root.'pricing/rate-authoring-policy.php';
  if(!is_file($policy)||!is_readable($policy))return false;
  require_once $policy;
  return function_exists('mad4b_rate_authoring_enabled');
 }
 public static function boot():void {
  self::policy_ready();
  add_action('plugins_loaded',[self::class,'load'],35);
  add_action('admin_menu',[self::class,'menu'],95);
  add_action('admin_notices',[self::class,'notice']);
 }
 private static function modules():array {
  $modules=['adapters/tour-program-source-contract-v1.php','pricing/accommodation-assignment.php','pricing/rate-generation.php','pricing/rate-source-batch.php','adapters/tour-rate-seed-bridge-v1.php'];
  if(is_admin()||(defined('WP_CLI')&&WP_CLI))$modules[]='adapters/presentation-tour-pricing-entry-v1.php';
  $modules[]='admin/rate-generation.php';
  $modules[]='pricing/rate-planner.php';
  return $modules;
 }
 public static function readiness():array {
  if(!self::policy_ready())return ['ready'=>false,'enabled'=>null,'missing'=>['pricing/rate-authoring-policy.php']];
  $enabled=mad4b_rate_authoring_enabled();
  if(!$enabled)return ['ready'=>false,'enabled'=>false,'missing'=>[]];
  $root=self::core_root();
  $missing=[];
  foreach(self::modules() as $module)if(!is_readable($root.$module))$missing[]=$module;
  return ['ready'=>!$missing,'enabled'=>true,'missing'=>$missing];
 }
 public static function load():void {
  if(!self::readiness()['ready'])return;
  $root=self::core_root();
  foreach(self::modules() as $module)require_once $root.$module;
 }
 public static function notice():void {
  if(!current_user_can('manage_options'))return;
  $status=self::readiness();
  if(!$status['missing'])return;
  echo '<div class="notice notice-error"><p>'.esc_html('MAD4B Native Rate Authoring: required source not materialized: '.implode(', ',$status['missing'])).'</p></div>';
 }
 public static function menu():void {
  if(!self::readiness()['ready'])return;
  add_submenu_page('edit.php?post_type=tour-rates','Rate Generation','Generate Rates','commerce_manage_pricing','mad4b-rate-generation',static function(){
   if(!MAD4B_Lifecycle_Access::can('commerce_manage_pricing'))wp_die('Forbidden',403);
   echo '<div class="wrap"><form method="post" action="'.esc_url(admin_url('admin.php?page=mad4b-rate-generation')).'">';
   do_action('woocommerce_settings_tabs_rate_generation');
   echo '</form></div>';
  });
 }
}
MAD4B_Native_Rate_Authoring::boot();
endif;
