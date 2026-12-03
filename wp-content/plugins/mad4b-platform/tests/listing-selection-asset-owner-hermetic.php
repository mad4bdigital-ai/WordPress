<?php
/** Isolated source and enqueue parity; no WordPress or site mutation. */
define('ABSPATH',__DIR__.'/');
$fixture=sys_get_temp_dir().'/mad4b-selection-fixture-'.bin2hex(random_bytes(8));
$created=[];$dirs=[];
register_shutdown_function(static function()use(&$created,&$dirs){
    foreach(array_reverse($created) as $p)if(is_file($p)||is_link($p))unlink($p);
    foreach(array_reverse($dirs) as $p)if(is_dir($p))rmdir($p);
});
function putFixture($path,$bytes){
    global $created,$dirs;
    $pending=[];
    for($dir=dirname($path);!is_dir($dir);$dir=dirname($dir))$pending[]=$dir;
    foreach(array_reverse($pending) as $dir){mkdir($dir,0700);$dirs[]=$dir;}
    file_put_contents($path,$bytes);$created[]=$path;
}
define('WP_PLUGIN_DIR',$fixture.'/plugins');
define('WPMU_PLUGIN_DIR',$fixture.'/mu');
function plugins_url($path,$owner){return 'https://fixture.invalid/plugins/'.basename(dirname($owner)).'/'.$path;}
function content_url($path){return 'https://fixture.invalid/'.$path;}
function add_action($name,$callback,...$args){$GLOBALS['hooks'][$name][]=$callback;}
function add_filter(...$args){}
function is_singular(...$args){return true;}
function wp_enqueue_style(...$args){$GLOBALS['styles'][]=$args;}
function wp_enqueue_script(...$args){$GLOBALS['scripts'][]=$args;}
function apply_filters($name,$value,...$args){return $value;}
function wp_json_encode($value,$flags=0){return json_encode($value,$flags);}
function wp_add_inline_script(...$args){$GLOBALS['inline'][]=$args;}
function ck($ok,$label){if(!$ok)throw new RuntimeException($label);echo 'PASS '.$label.PHP_EOL;}
$root=dirname(__DIR__);
require $root.'/modules/compat/listing-option-selection.php';
require $root.'/modules/compat/native-component-selection.php';
$relative='listing-option-selection-assets/';
$native=WP_PLUGIN_DIR.'/mad4b-commerce/legacy-mu-tree/'.$relative;
$mu=WPMU_PLUGIN_DIR.'/'.$relative;
$files=['options.js','options.css','components.lifecycle-2.0.0-20261111.js','components.css'];
$mode=$argv[1]??'transition';
if(!in_array($mode,['transition','native-only'],true))throw new RuntimeException('unknown fixture mode');
if($mode==='transition'){
    foreach($files as $f)putFixture($mu.$f,'legacy '.$f);
    ck(str_contains(mad4b_listing_selection_assets('listing')['js']['url'],'/mu-plugins/'),'complete legacy-only compatibility');
    putFixture($native.$files[0],'native '.$files[0]);
    ck(mad4b_listing_selection_assets('listing')===[],'partial native pair never mixes MU CSS');
    foreach(array_slice($files,1) as $f)putFixture($native.$f,'native '.$f);
}else{
    $packaged=dirname($root).'/mad4b-commerce/legacy-mu-tree/'.$relative;
    foreach($files as $f){
        ck(is_file($packaged.$f)&&!is_link($packaged.$f),'actual Commerce source '.$f);
        putFixture($native.$f,file_get_contents($packaged.$f));
    }
    ck(!file_exists(WPMU_PLUGIN_DIR),'no MU asset tree');
}
$GLOBALS['scripts']=[];$GLOBALS['styles']=[];$GLOBALS['inline']=[];
foreach($GLOBALS['hooks']['wp_enqueue_scripts'] as $callback)$callback();
ck(count($GLOBALS['scripts'])===2&&count($GLOBALS['styles'])===2,'both consumers enqueue exact pairs');
foreach(array_merge($GLOBALS['scripts'],$GLOBALS['styles']) as $row){
    $f=basename($row[1]);
    ck($row[1]==='https://fixture.invalid/plugins/mad4b-commerce/legacy-mu-tree/'.$relative.$f,'native URL '.$f);
    ck($row[3]===hash_file('sha256',$native.$f),'content version '.$f);
}
ck(count($GLOBALS['inline'])===1&&$GLOBALS['inline'][0][0]==='native-component-selection','localized labels preserved');
ck(mad4b_listing_selection_assets('unknown')===[],'unknown cohort refused');
