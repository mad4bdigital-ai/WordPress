<?php
/**
 * Plugin Name: MAD4B Dual Admin Notification Recipients
 * Description: Site-scoped second WordPress administrator notification recipient, without modifying SMTP sender, personal account recovery, or business mail.
 * Version: 1.0.0
 */
defined('ABSPATH') || exit;
final class MAD4B_Wayfa_Admin_Notification_Recipients {
 const OPTION = 'mad4b_admin_secondary_notification_email_v1';
 public static function scoped():bool {
  return wp_get_environment_type()==='production' && class_exists('MAD4B_Site_Runtime_Context')&&MAD4B_Site_Runtime_Context::matches_option_host('mad4b_admin_notify_hosts');
 }
 public static function extra():string {
  if(!self::scoped())return '';
  $email=sanitize_email((string)get_option(self::OPTION,''));
  return is_email($email) && strcasecmp($email,(string)get_option('admin_email'))!==0?$email:'';
 }
 public static function sanitize($value):string {
  $value=sanitize_email(is_scalar($value)?(string)$value:'');
  if($value!=='' && !is_email($value))add_settings_error(self::OPTION,'invalid_secondary_admin_email','Enter a valid email address.');
  return is_email($value)?$value:'';
 }
 public static function render_settings():void {
  printf('<input type="email" name="%s" id="%s" class="regular-text" value="%s" autocomplete="email" />',esc_attr(self::OPTION),esc_attr(self::OPTION),esc_attr((string)get_option(self::OPTION,'')));
  echo '<p class="description">Receives selected WordPress administrative alerts alongside Administration Email Address. Does not change Gmail/SMTP sender, WooCommerce, Fluent Forms, password resets, or company customer messages.</p>';
 }
 public static function register_settings():void {
  if(!self::scoped())return;
  register_setting('general',self::OPTION,['type'=>'string','sanitize_callback'=>[__CLASS__,'sanitize'],'default'=>'']);
  add_settings_field(self::OPTION,'Additional admin notification email',[__CLASS__,'render_settings'],'general','default');
 }
 private static function append_bcc(array $mail):array {
  $extra=self::extra();if(!$extra)return $mail;
  $primary=strtolower(trim((string)get_option('admin_email')));
  $to=$mail['to']??'';$to_list=is_array($to)?$to:explode(',',(string)$to);
  $recipients=array_values(array_filter(array_map(static fn($v)=>strtolower(trim((string)$v)), $to_list)));
  if(!in_array($primary,$recipients,true))return $mail;
  if(in_array(strtolower($extra),$recipients,true))return $mail;
  $headers=$mail['headers']??'';
  if(is_array($headers)){
   if(preg_match('/(^|\W)'.preg_quote($extra,'/').'($|\W)/i',implode("\n",$headers)))return $mail;
   $headers[]='Bcc: '.$extra;
  }else{
   if(stripos((string)$headers,$extra)!==false)return $mail;
   $headers=trim((string)$headers);$headers.=($headers!==''?"\r\n":'').'Bcc: '.$extra;
  }
  $mail['headers']=$headers;return $mail;
 }
 public static function new_user_registration(array $mail):array {return self::append_bcc($mail);}
 public static function core_update(array $mail):array {return self::append_bcc($mail);}
 public static function comment_moderation(array $recipients):array {
  $extra=self::extra();if(!$extra)return $recipients;
  if(!in_array(strtolower((string)get_option('admin_email')),array_map('strtolower',$recipients),true))return $recipients;
  if(!in_array(strtolower($extra),array_map('strtolower',$recipients),true))$recipients[]=$extra;
  return $recipients;
 }
 public static function status():array {
  return ['contract'=>'mad4b.dual-admin-notification-recipients.v1','site'=>home_url('/'),
   'primary_admin_email'=>(string)get_option('admin_email'),'secondary_admin_email'=>self::extra(),
   'two_distinct_recipients'=>self::extra()!=='' && is_email((string)get_option('admin_email'))!==false,
   'channels'=>['new_user_registration_admin','comment_moderation_admin','core_update_admin'],
   'excluded'=>['password_reset','site_recovery_mode','customer_contact_form','sales_and_woocommerce','unspecified_plugin_mail'],
   'sender_changed'=>false,'fluent_smtp_connections_modified'=>false,'sending_test_performed'=>false];
 }
 public static function cli($args):void {
  if(($args[0]??'status')!=='status')WP_CLI::error('Read-only status command');
  WP_CLI::line(wp_json_encode(self::status(),JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
 }
 public static function boot():void {
  if(!self::scoped())return;
  add_action('admin_init',[__CLASS__,'register_settings']);
  add_filter('wp_new_user_notification_email_admin',[__CLASS__,'new_user_registration'],25,1);
  add_filter('auto_core_update_email',[__CLASS__,'core_update'],25,1);
  add_filter('comment_moderation_recipients',[__CLASS__,'comment_moderation'],25,1);
  if(defined('WP_CLI')&&WP_CLI)WP_CLI::add_command('mad4b dual-admin-notifications',[__CLASS__,'cli']);
 }
}
add_action('init',[MAD4B_Wayfa_Admin_Notification_Recipients::class,'boot'],20);
