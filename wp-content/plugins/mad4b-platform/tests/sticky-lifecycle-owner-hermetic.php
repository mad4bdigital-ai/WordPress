<?php
/** Native Sticky asset selection and legacy registration compatibility. */
define('ABSPATH',__DIR__.'/');
$root=dirname(__DIR__);
$repo=dirname($root,3);
$tmp=sys_get_temp_dir().'/mad4b-sticky-owner-'.bin2hex(random_bytes(8));
$files=[];$dirs=[];
register_shutdown_function(static function()use(&$files,&$dirs){
 foreach(array_reverse($files) as $p)if(is_file($p)||is_link($p))unlink($p);
 foreach(array_reverse($dirs) as $p)if(is_dir($p))rmdir($p);
});
function fixture_write($path,$bytes){
 global $files,$dirs;
 $pending=[];
 for($dir=dirname($path);!is_dir($dir);$dir=dirname($dir))$pending[]=$dir;
 foreach(array_reverse($pending) as $dir){mkdir($dir,0700);$dirs[]=$dir;}
 if(!in_array($path,$files,true))$files[]=$path;
 file_put_contents($path,$bytes);
}
define('WP_PLUGIN_DIR',$tmp.'/plugins');
function add_action(...$args){$GLOBALS['registrations'][]=$args;}
function add_filter(...$args){$GLOBALS['registrations'][]=$args;}
function plugins_url($path,$owner){return 'https://fixture.invalid/plugins/'.basename(dirname($owner)).'/'.$path;}
function is_admin(){return ($GLOBALS['mode']??'')==='admin';}
function is_singular($type){return ($GLOBALS['mode']??'')!=='archive';}
function ck($ok,$label){if(!$ok)throw new RuntimeException($label);echo 'PASS '.$label.PHP_EOL;}
$GLOBALS['mode']=$argv[1]??'native';
$GLOBALS['registrations']=[];
$plugin=WP_PLUGIN_DIR.'/mad4b-platform';
$module=$plugin.'/modules/presentation/elementor-sticky-lifecycle.php';
fixture_write($module,file_get_contents($root.'/modules/presentation/elementor-sticky-lifecycle.php'));
$bridge=$repo.'/wp-content/plugins/mad4b-platform/modules/presentation/407-mad4b-elementor-sticky-lifecycle-guard.php';
if($GLOBALS['mode']==='legacy'){
 require $repo.'/ops/site-runtime/tour-mobile-canonical-source-20261119/archive/407-mad4b-elementor-sticky-lifecycle-guard.php';
 $old=(new ReflectionFunction('mad4b_tour_sticky_guard_asset'))->getFileName();
 require $module;
 ck(count($GLOBALS['registrations'])===4,'legacy hooks registered once');
 ck((new ReflectionFunction('mad4b_tour_sticky_guard_asset'))->getFileName()===$old,'legacy owner preserved');
 ck(!function_exists('mad4b_native_sticky_asset_source'),'no duplicate native owner');
 exit;
}
if($GLOBALS['mode']==='mu-first'){require $bridge;require_once $module;}
elseif($GLOBALS['mode']==='native-first'){require $module;require $bridge;}
else require $module;
ck(count($GLOBALS['registrations'])===4,'native hooks registered once');
ck((new ReflectionFunction('mad4b_tour_sticky_guard_asset'))->getFileName()===$module,'native implementation owns function');
$original=glob($root.'/legacy-mu-tree/assets/mad4b-elementor-sticky-lifecycle-*.js');
ck(count($original)===1,'one packaged source');
$bytes=file_get_contents($original[0]);$name=basename($original[0]);
$asset=$plugin.'/legacy-mu-tree/assets/'.$name;
ck(mad4b_native_sticky_asset_source()===[],'missing asset rejected');
fixture_write($asset,$bytes);
ck(mad4b_native_sticky_asset_source()===['url'=>'https://fixture.invalid/plugins/mad4b-platform/legacy-mu-tree/assets/'.$name,'version'=>substr(hash('sha256',$bytes),0,16)],'native content-addressed URL');
fixture_write(WP_PLUGIN_DIR.'/elementor-pro/assets/lib/sticky/jquery.sticky.js','unknown vendor');
ck(mad4b_tour_sticky_guard_asset()===[],'unverified vendor or excluded page retains upstream');
fixture_write($asset,'corrupt');
ck(mad4b_native_sticky_asset_source()===[],'corrupt asset rejected');
fixture_write($asset,$bytes);
fixture_write(dirname($asset).'/mad4b-elementor-sticky-lifecycle-0000000000000000.js','ambiguous');
ck(mad4b_native_sticky_asset_source()===[],'ambiguous asset rejected');
