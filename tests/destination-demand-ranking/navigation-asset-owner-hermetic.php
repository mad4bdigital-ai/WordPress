<?php
/** Native-first immutable navigation URL; isolated files, no WordPress writes. */
define('ABSPATH',__DIR__.'/');
$root=dirname(__DIR__,2);
$fixture=sys_get_temp_dir().'/mad4b-nav-owner-'.bin2hex(random_bytes(8));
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
define('WP_CONTENT_DIR',$fixture);
define('WP_PLUGIN_DIR',$fixture.'/plugins');
function is_admin(){return false;}
function jet_engine(){return null;}
function add_action(...$args){$GLOBALS['registrations'][]=$args;}
function add_filter(...$args){$GLOBALS['registrations'][]=$args;}
function do_action(...$args){$GLOBALS['events'][]=$args;}
function content_url($path){return 'https://fixture.invalid/wp-content/'.ltrim($path,'/');}
function plugins_url($path,$owner){return 'https://fixture.invalid/wp-content/plugins/'.basename(dirname($owner)).'/'.$path;}
function wp_enqueue_script(...$args){$GLOBALS['enqueued'][]=$args;}
function ck($ok,$label){if(!$ok)throw new RuntimeException($label);echo 'PASS '.$label.PHP_EOL;}
$source=$root.'/wp-content/plugins/mad4b-platform/legacy-mu-tree/assets/mad4b-navigation-lazy-listings.js';
$bytes=file_get_contents($source);
$filename='navigation.'.substr(hash('sha256',$bytes),0,12).'.js';
$legacy=$fixture.'/mu-plugins/mad4b-navigation-lazy-listings/'.$filename;
$native=WP_PLUGIN_DIR.'/mad4b-platform/assets/navigation-lazy-listings/'.$filename;
$loader=$fixture.'/plugins/mad4b-platform/modules/presentation/mad4b-navigation-lazy-listings.php';
$mode=$argv[1]??'legacy';
if($mode!=='native-only'){
 $freeze=json_decode(file_get_contents($root.'/ops/destination-demand-ranking/legacy-navigation-freeze.json'),true,512,JSON_THROW_ON_ERROR);
 $frozenAssets=array_filter(array_keys($freeze['files']),static fn($p)=>str_ends_with($p,'.js'));
 ck(count($frozenAssets)===1,'one frozen legacy asset');
 $frozenPath=array_values($frozenAssets)[0];
 $frozenBytes=file_get_contents($root.'/'.$frozenPath);
 ck(hash('sha256',$frozenBytes)===$freeze['files'][$frozenPath],'frozen asset digest');
 fixture_write($loader,file_get_contents($root.'/wp-content/plugins/mad4b-platform/modules/presentation/mad4b-navigation-lazy-listings.php'));
 fixture_write($fixture.'/mu-plugins/mad4b-navigation-lazy-listings/'.basename($frozenPath),$frozenBytes);
 if($mode==='legacy'){
  $bytes=$frozenBytes;$filename=basename($frozenPath);
  $native=WP_PLUGIN_DIR.'/mad4b-platform/assets/navigation-lazy-listings/'.$filename;
 }
}
if($mode!=='legacy'){
 $nativeOwner=WP_PLUGIN_DIR.'/mad4b-platform/modules/presentation/navigation-lazy-listings.php';
 fixture_write($nativeOwner,file_get_contents($root.'/wp-content/plugins/mad4b-platform/modules/presentation/navigation-lazy-listings.php'));
 $packaged=$root.'/wp-content/plugins/mad4b-platform/assets/navigation-lazy-listings/'.$filename;
 ck(is_file($packaged)&&!is_link($packaged)&&file_get_contents($packaged)===$bytes,'actual packaged immutable bytes '.$mode);
 fixture_write($native,file_get_contents($packaged));
 $GLOBALS['registrations']=[];$GLOBALS['enqueued']=[];$GLOBALS['events']=[];
 if($mode==='mu-first'){require $loader;require_once $nativeOwner;}
 elseif($mode==='native-first'){require $nativeOwner;require $loader;}
 elseif($mode==='native-only'){require $nativeOwner;}
 else throw new RuntimeException('unknown fixture mode');
 ck((new ReflectionClass('MAD4B_Navigation_Lazy_Listings_V1'))->getFileName()===$nativeOwner,'native implementation owns class '.$mode);
 ck(count($GLOBALS['registrations'])===3,'hooks registered exactly once '.$mode);
 MAD4B_Navigation_Lazy_Listings_V1::enqueue();
 ck(count($GLOBALS['enqueued'])===1&&str_contains($GLOBALS['enqueued'][0][1],'/plugins/mad4b-platform/'),'native URL '.$mode);
 unlink($native);
 $GLOBALS['enqueued']=[];
 MAD4B_Navigation_Lazy_Listings_V1::enqueue();
 ck($GLOBALS['enqueued']===[],'missing native asset cannot downgrade '.$mode);
 exit(0);
}
require $loader;
$GLOBALS['enqueued']=[];$GLOBALS['events']=[];
MAD4B_Navigation_Lazy_Listings_V1::enqueue();
ck(count($GLOBALS['enqueued'])===1&&str_contains($GLOBALS['enqueued'][0][1],'/mu-plugins/'),'legacy-only compatibility');
fixture_write($native,$bytes);
$GLOBALS['enqueued']=[];
MAD4B_Navigation_Lazy_Listings_V1::enqueue();
ck(count($GLOBALS['enqueued'])===1&&$GLOBALS['enqueued'][0][1]==='https://fixture.invalid/wp-content/plugins/mad4b-platform/assets/navigation-lazy-listings/'.$filename,'native immutable URL wins');
ck($GLOBALS['enqueued'][0][3]===null&&$GLOBALS['enqueued'][0][4]===false,'unchanged enqueue timing and physical cache key');
fixture_write($native,'invalid candidate');
$GLOBALS['enqueued']=[];
MAD4B_Navigation_Lazy_Listings_V1::enqueue();
ck($GLOBALS['enqueued']===[],'invalid native asset does not fall back to legacy');
ck(count($GLOBALS['events'])===1&&$GLOBALS['events'][0][0]==='mad4b/navigation/immutable_asset_missing','invalid native source observable');
