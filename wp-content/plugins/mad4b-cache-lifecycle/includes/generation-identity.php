<?php
/** Early-loadable identity codec; no WordPress hooks, DB or cache effects. */
if(!defined('ABSPATH'))exit;
final class MAD4B_Cache_Generation_Identity_V1 {
 public static function option_name(int|string $id,string $group='post_meta'):?string {
  if($group==='options'){
   if(!is_string($id)||!preg_match('/^[A-Za-z0-9_.:-]{1,191}$/D',$id)||$id==='mad4b_cache_lifecycle_routes_v1'||
      str_starts_with($id,'mad4b_cache_resource_generation_'))return null;
   return 'mad4b_cache_resource_generation_v1_options_'.hash('sha256',$id);
  }
  // Exact native table/object key, not an arbitrary cache group.
  // Syntax alone is not evidence of an installed native storage owner.
  if($group==='jet_engine_custom_tables'){
   if(!is_string($id)||!preg_match('/^[A-Za-z0-9_]{1,64}_([1-9][0-9]{0,18})$/D',$id,$parts)||
      (string)(int)$parts[1]!==$parts[1])return null;
   return 'mad4b_cache_resource_generation_v1_custom_'.hash('sha256',$id);
  }
  if(!is_int($id)||$id<1||!in_array($group,['post_meta','term_meta'],true))return null;
  return 'mad4b_cache_resource_generation_v1_'.$group.'_'.$id;
 }
 /** The provider keeps its own site/group prefix and wire encoding.
  * Null means no qualified namespace; never silently route to a new epoch.
  */
 public static function key(int|string $id,string $group,string $generation):?string {
  if(self::option_name($id,$group)===null||!preg_match('/^[a-f0-9]{64}$/D',$generation))return null;
  return 'mad4b:g1:'.hash('sha256',serialize([$group,(string)$id,$generation]));
 }
}
