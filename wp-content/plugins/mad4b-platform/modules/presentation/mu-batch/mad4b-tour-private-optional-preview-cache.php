<?php
/**
 * Plugin Name: MAD4B Tour — Protected Editor Preview for Optional Templates
 * Description: Renders related optional-experience and transport templates dynamically for authenticated Draft Tour previews; prevents their private snapshot from entering shared Elementor element cache.
 * Version: 1.0.0
 */
defined('ABSPATH') || exit;
if (!class_exists('MAD4B_Tour_Private_Optional_Preview_Cache_V1',false)) {
final class MAD4B_Tour_Private_Optional_Preview_Cache_V1 {
 private static bool $reading=false;
 private static array $kind=[];
 private static function tour():int {
  if(is_admin()||wp_doing_ajax()||(defined('REST_REQUEST')&&REST_REQUEST)
     ||!is_user_logged_in())return 0;
  global $wp_the_query;
  if(!$wp_the_query instanceof WP_Query||!$wp_the_query->is_preview()
     ||!$wp_the_query->is_singular('tours-and-activities'))return 0;
  $tour=absint($wp_the_query->get_queried_object_id());
  return $tour&&get_post_type($tour)==='tours-and-activities'
     &&get_post_status($tour)==='draft'&&current_user_can('edit_post',$tour)
     ?$tour:0;
 }
 private static function template_kind(int $template):string {
  if(array_key_exists($template,self::$kind))return self::$kind[$template];
  $kind='';
  if($template>0&&get_post_type($template)==='elementor_library'
     &&get_post_status($template)==='publish'){
   $raw=(string)get_post_meta($template,'_elementor_data',true);
   if(str_contains($raw,'booking-component-extras')&&str_contains($raw,'current_tour_extras'))$kind='extras';
   elseif(str_contains($raw,'booking-component-vehicles')
     &&str_contains($raw,'booking-component-train')
     &&str_contains($raw,'booking-component-air'))$kind='transport';
  }
  return self::$kind[$template]=$kind;
 }
 private static function eligible(int $template):bool {
  $tour=self::tour();if(!$tour)return false;
  $kind=self::template_kind($template);
  if($kind==='extras')return (string)get_post_meta($tour,'tour_extras_status',true)==='1'
     &&(bool)array_filter((array)get_post_meta($tour,'tour_optional_extras',true));
  if($kind==='transport'){
   foreach([['tour_vehicles_transport_status','vehicles_transport_services'],
      ['tour_train_transport_status','train_transport_services'],
      ['tour_air_transport_status','air_transport_services']] as [$flag,$field]){
    if((string)get_post_meta($tour,$flag,true)==='1'
       &&(bool)array_filter((array)get_post_meta($tour,$field,true)))return true;
   }
  }
  return false;
 }
 public static function read($value,$id,$key,$single){
  if($value!==null||self::$reading||!$single
     ||$key!=='_elementor_element_cache')return $value;
  self::$reading=true;
  try {$eligible=self::eligible(absint($id));}
  finally {self::$reading=false;}
  // A shared Elementor document cache cannot be reused across different
  // Tour-linked optional items, even when its generic placeholders are valid.
  return $eligible?'':$value;
 }
 public static function prevent_write($value,$id,$key){
  if($value!==null||$key!=='_elementor_element_cache')return $value;
  return self::eligible(absint($id))?true:$value;
 }
}}
add_filter('get_post_metadata',[MAD4B_Tour_Private_Optional_Preview_Cache_V1::class,'read'],97,4);
add_filter('update_post_metadata',[MAD4B_Tour_Private_Optional_Preview_Cache_V1::class,'prevent_write'],97,4);
add_filter('add_post_metadata',[MAD4B_Tour_Private_Optional_Preview_Cache_V1::class,'prevent_write'],97,4);
