<?php
/** Plugin Name: MAD4B Native Rate Authoring */
defined('ABSPATH')||exit;
final class MAD4B_Native_Rate_Authoring {
 private static function policy_ready():bool {
  $policy=WPMU_PLUGIN_DIR.'/shared-product-core/pricing/rate-authoring-policy.php';
  if(!is_readable($policy))return false;
  require_once $policy;
  return function_exists('mad4b_rate_authoring_enabled');
 }
 private static function modules():array {
  $modules=['adapters/tour-program-source-contract-v1.php','pricing/accommodation-assignment.php','pricing/rate-generation.php','pricing/rate-source-batch.php','adapters/tour-rate-seed-bridge-v1.php'];
  // The pricing editor is needed by its seed workflow in admin/CLI, not a reason to change public source selection.
  if(is_admin()||(defined('WP_CLI')&&WP_CLI))$modules[]='adapters/presentation-tour-pricing-entry-v1.php';
  $modules[]='admin/rate-generation.php';
  $modules[]='pricing/rate-planner.php';
  return $modules;
 }
 public static function readiness():array {
  if(!self::policy_ready())return ['ready'=>false,'enabled'=>null,'missing'=>['pricing/rate-authoring-policy.php']];
  $enabled=mad4b_rate_authoring_enabled();
  if(!$enabled)return ['ready'=>false,'enabled'=>false,'missing'=>[]];
  $root=WPMU_PLUGIN_DIR.'/shared-product-core/';
  $missing=[];
  foreach(self::modules() as $module)if(!is_readable($root.$module))$missing[]=$module;
  return ['ready'=>!$missing,'enabled'=>true,'missing'=>$missing];
 }
 public static function load():void {
  if(!self::readiness()['ready'])return;
  $root=WPMU_PLUGIN_DIR.'/shared-product-core/';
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
add_action('plugins_loaded',[MAD4B_Native_Rate_Authoring::class,'load'],35);
add_action('admin_menu',[MAD4B_Native_Rate_Authoring::class,'menu'],95);
add_action('admin_notices',[MAD4B_Native_Rate_Authoring::class,'notice']);
