<?php
/** Observe existing canonical runtime includes; no module activation or permission decision. */
defined('ABSPATH') || exit;
final class MAD4B_Experience_Module_Owner_V1 {
 public static function loaded(string $filename, array $included):bool {
  if (!preg_match('/^[a-zA-Z0-9._-]+\.php$/D',$filename))return false;
  $roots=[];
  if(defined('WP_CONTENT_DIR'))foreach(['mad4b-platform','mad4b-commerce'] as $family){
   $root=realpath(WP_CONTENT_DIR.'/plugins/'.$family.'/modules');
   if(is_string($root))$roots[]=rtrim($root,DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR;
  }
  foreach($included as $path){
   if(!is_string($path)||basename($path)!==$filename)continue;
   $actual=realpath($path);if(!is_string($actual))continue;
   foreach($roots as $root)if(str_starts_with($actual,$root))return true;
  }
  return false;
 }
}
