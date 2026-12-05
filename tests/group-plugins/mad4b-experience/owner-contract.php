<?php
// Synthetic canonical path fixtures, never include executable real modules.
$fixture=sys_get_temp_dir().'/experience-owner-'.bin2hex(random_bytes(6));
mkdir($fixture.'/plugins/mad4b-platform/modules/presentation',0700,true);mkdir($fixture.'/plugins/mad4b-commerce/modules/presentation',0700,true);mkdir($fixture.'/plugins/unrelated/modules/presentation',0700,true);
define('ABSPATH',__DIR__);define('WP_CONTENT_DIR',$fixture);
require dirname(__DIR__,3).'/wp-content/plugins/mad4b-experience/src/shared/class-mad4b-experience-module-owner.php';
$c=MAD4B_Experience_Module_Owner_V1::class;$n=0;function ck($v,$msg){global $n;if(!$v)throw new RuntimeException($msg);$n++;}
$name='347-mad4b-tour-inquiry-sidebar-sticky.php';$paths=[];foreach(['mad4b-platform','mad4b-commerce','unrelated'] as $slug){$f=$fixture.'/plugins/'.$slug.'/modules/presentation/'.$name;file_put_contents($f,'<?php /* inert */');$paths[$slug]=$f;}
try{ck(!$c::loaded($name,[]),'file existence not ownership');ck($c::loaded($name,[$paths['mad4b-platform']]),'loaded platform owner');ck($c::loaded($name,[$paths['mad4b-commerce']]),'loaded commerce owner');ck(!$c::loaded($name,[$paths['unrelated']]),'unrelated module ignored');ck(!$c::loaded('../'.$name,[$paths['mad4b-platform']]),'invalid basename rejected');ck(!$c::loaded('other.php',[$paths['mad4b-platform']]),'different module ignored');ck(!$c::loaded($name,[$paths['mad4b-platform'].'.missing']),'nonexistent include ignored');foreach(['presentation','visitor'] as $group){$boot=file_get_contents(dirname(__DIR__,3).'/wp-content/plugins/mad4b-experience/src/'.$group.'/bootstrap.php');ck(strpos($boot,'MAD4B_Experience_Module_Owner_V1::loaded')<strpos($boot,"require_once __DIR__.'/modules/'"),'canonical owner check before module inclusion: '.$group);}}finally{foreach($paths as $path){unlink($path);rmdir(dirname($path));rmdir(dirname($path,2));rmdir(dirname($path,3));}rmdir($fixture.'/plugins');rmdir($fixture);}$src=dirname(__DIR__,3).'/wp-content/plugins/mad4b-experience/src';
$fixture2=sys_get_temp_dir().'/experience-boot-'.bin2hex(random_bytes(6));
mkdir($fixture2.'/src/shared',0700,true);
mkdir($fixture2.'/mu-plugins',0700,true);
define('WPMU_PLUGIN_DIR',$fixture2.'/mu-plugins');
function add_action(...$args){}
function get_option($key,$default=false){return $default;}
function get_site_option($key,$default=false){return $default;}
$GLOBALS['inert_modules']=[];
try{
 copy($src.'/shared/class-mad4b-experience-module-owner.php',$fixture2.'/src/shared/class-mad4b-experience-module-owner.php');
 // Both historical owners are observed in the actual include list.
 $owners=['presentation'=>'347-mad4b-tour-inquiry-sidebar-sticky.php','visitor'=>'348-mad4b-fluent-phone-brand-and-dial.php'];
 // The original helper was already loaded; its require_once path must remain
 // the same to avoid a duplicate class in this synthetic bootstrap fixture.
 foreach($owners as $group=>$owned){
  $owner=WP_CONTENT_DIR.'/plugins/mad4b-platform/modules/'.$group.'/'.$owned;
  mkdir(dirname($owner),0700,true);file_put_contents($owner,'<?php /* inert owner */');require $owner;
  $base=$fixture2.'/src/'.$group;mkdir($base.'/modules',0700,true);
  $boot=file_get_contents($src.'/'.$group.'/bootstrap.php');
  // Bind only the helper import to the already-loaded real class.
  $boot=str_replace("require_once dirname(__DIR__).'/shared/class-mad4b-experience-module-owner.php';","",$boot);
  preg_match('/const MODULES=\[(.*?)\];/s',$boot,$list);
  preg_match_all("/=>\s*'([^']+\.php)'|=>\s*self::CHATBOTX_ELEMENTOR_MODULE/",$list[1],$matches,PREG_SET_ORDER);
  $moduleNames=[];
  foreach($matches as $match){$moduleNames[]=isset($match[1])&&$match[1]!==''?$match[1]:'343'.'-mad4b-chatbotx-elementor-kit.php';}
  ck(count($moduleNames)>1,'module inventory exists: '.$group);
  foreach($moduleNames as $module){
   $file=$base.'/modules/'.$module;if(!is_dir(dirname($file)))mkdir(dirname($file),0700,true);
   file_put_contents($file,'<?php $GLOBALS["inert_modules"][]='.var_export(basename($module),true).';');
  }
  file_put_contents($base.'/bootstrap.php',$boot);
  require $base.'/bootstrap.php';
  ck(!in_array($owned,$GLOBALS['inert_modules'],true),'existing canonical module not duplicated: '.$group);
  ck(count(array_intersect(array_map('basename',$moduleNames),$GLOBALS['inert_modules']))===count($moduleNames)-1,'unowned modules still load: '.$group);
 }
}finally{
 foreach([$fixture2,WP_CONTENT_DIR] as $dir){
  if(!is_dir($dir))continue;
  $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
  foreach($it as $file){if($file->isDir())rmdir($file->getPathname());else unlink($file->getPathname());}
  rmdir($dir);
 }
}
echo "EXPERIENCE_OWNER_CONTRACT: PASS $n\n";
