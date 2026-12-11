<?php
declare(strict_types=1);
namespace Commerce\Composition;
/** No local grant or fallback: the native lifecycle provider remains authoritative. */
final class LifecycleAccess {
 /** WordPress menu admission must match the already-authorized domain owner. */
 public static function menuCapability(string $cap):string {
  if(!self::can($cap))return 'do_not_allow';
  if(current_user_can($cap))return $cap;
  return current_user_can('manage_options')?'manage_options':'do_not_allow';
 }
 public static function available():bool {return class_exists('MAD4B_Lifecycle_Access')&&is_callable(['MAD4B_Lifecycle_Access','can']);}
 public static function can(string $cap,?int $actor=null):bool {
  return self::available()&&($actor===null||$actor>0)&&\MAD4B_Lifecycle_Access::can($cap,$actor);
 }
}
