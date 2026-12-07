<?php
defined('ABSPATH')||exit;
/** Read-only WordPress Ability; no commercial mutation or checkout grant. */
final class MAD4B_Commerce_Commercial_Ability_V1 {
 public static function project(array $rows):array {
  $name='mad4b/commercial-pilot-status';
  if(!function_exists('wp_has_ability')||!wp_has_ability($name)||!function_exists('wp_get_ability'))return $rows;
  $ability=wp_get_ability($name);
  if(!is_object($ability)||!is_callable([$ability,'get_meta']))return $rows;
  $meta=$ability->get_meta();
  if(($meta['mcp']['surface']??null)!=='read'||($meta['mcp']['public']??null)!==false)return $rows;
  $key='commercial-pilot-status';
  if(isset($rows[$key]))return $rows;
  $rows[$key]=[
   'feature_id'=>'pricing-management',
   'capability_tags'=>['commerce','pricing','policy','pilot','read','status'],
   'provider'=>'mad4b-commerce','status_ability'=>$name,
   'local_surface'=>'wp-admin:Commercial Pilot; REST:mad4b-commerce/v1/commercial/pilot',
   'remote_ability'=>$name,'authority_surface'=>'mad4b-read',
   'executor'=>'wordpress_native','remote_mode'=>'native_read_only',
   'remote_caller_role'=>'operator','production_policy'=>'deny',
   'human_decision_required'=>false,'registrar_id'=>'mad4b-commerce',
   'source_plugin'=>'mad4b-commerce','trust_class'=>'informational'
  ];
  return $rows;
 }
 public static function register():void {
  if(!function_exists('wp_register_ability'))return;
  $name='mad4b/commercial-pilot-status';
  if(function_exists('wp_has_ability')&&wp_has_ability($name))return;
  wp_register_ability($name,[
   'label'=>'Commercial pilot status',
   'description'=>'Read native company policy and commercial pilot state, without publishing, pricing mutations or checkout.',
   'category'=>'mad4b-read',
   'input_schema'=>['type'=>'object','properties'=>[],'additionalProperties'=>false],
   'output_schema'=>['type'=>'object','additionalProperties'=>true],
   'permission_callback'=>static fn()=>current_user_can('commerce_manage_pricing'),
   'execute_callback'=>static fn($input)=>MAD4B_Commerce_Commercial_Admin_REST_V1::read(),
   'meta'=>['show_in_rest'=>false,'mcp'=>['public'=>false,'type'=>'tool','surface'=>'read'],
    'annotations'=>['readonly'=>true,'destructive'=>false,'idempotent'=>true]]
  ]);
 }
}
add_action('wp_abilities_api_init',[MAD4B_Commerce_Commercial_Ability_V1::class,'register'],43);
add_filter('mad4b_scp_remote_operation_catalog',[MAD4B_Commerce_Commercial_Ability_V1::class,'project'],31);
