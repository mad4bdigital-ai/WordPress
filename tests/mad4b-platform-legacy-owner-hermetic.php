<?php
if(!isset($argv[1])){
 foreach(['native','legacy-loaded','legacy-present-unloaded','other-directory'] as $mode){$p=proc_open([PHP_BINARY,__FILE__,$mode],[0=>STDIN,1=>STDOUT,2=>STDERR],$pipes);if(!is_resource($p)||proc_close($p)!==0)exit(1);}
 $p=proc_open([PHP_BINARY,__DIR__.'/mad4b-tour-presentation-runtime-data-hermetic.php'],[0=>STDIN,1=>STDOUT,2=>STDERR],$pipes);exit(is_resource($p)?proc_close($p):1);
}
function check($v,$label){if(!$v)throw new RuntimeException($label);}
define('ABSPATH',__DIR__);
$root=dirname(__DIR__).'/wp-content/plugins/mad4b-platform';$tmp=sys_get_temp_dir().'/mad4b-owner-fixture-'.bin2hex(random_bytes(12));mkdir($tmp,0700);mkdir($tmp.'/mu',0700);mkdir($tmp.'/other',0700);define('WPMU_PLUGIN_DIR',$tmp.'/mu');
$mode=$argv[1];$GLOBALS['hooks']=[];function add_action($hook,$cb,$priority=10,$argc=1){$GLOBALS['hooks'][]=[$hook,$priority,$argc];}function add_filter(...$args){add_action(...$args);}
require $root.'/includes/class-mad4b-platform-legacy-owner.php';
$names=['420-mad4b-favourites-no-autoadd.php','424-mad4b-mobile-header-locale-flow.php'];$native=$root.'/modules/presentation/mu-batch/';
try{
 foreach($names as $name){if($mode!=='native')copy($native.$name,WPMU_PLUGIN_DIR.'/'.$name);if($mode==='legacy-loaded')require WPMU_PLUGIN_DIR.'/'.$name;}
 if($mode==='other-directory'){file_put_contents($tmp.'/other/'.$names[0],"<?php // unrelated file with identical basename\n");require $tmp.'/other/'.$names[0];}
 foreach($names as $name){check(MAD4B_Platform_Legacy_Owner_V1::loaded($name)===($mode==='legacy-loaded'),'actual loaded path');if(!MAD4B_Platform_Legacy_Owner_V1::loaded($name))require_once $native.$name;}
 check(count($GLOBALS['hooks'])===2,'exactly two registrations, no duplicates');
 check($GLOBALS['hooks']===[['jet-engine/data-stores/settings/args-to-save',999,2],['wp_head',60,1]],'original hook priority and args');
 $c='MAD4B_Favourites_OptIn_Policy_V1';check((new ReflectionClass($c))->getFileName()===($mode==='legacy-loaded'?WPMU_PLUGIN_DIR.'/':$native).$names[0],'actual owner');
 $main=file_get_contents($root.'/mad4b-platform.php');preg_match_all("~^require_once __DIR__\\.'(/modules/presentation/mu-batch/[^']+)';~m",$main,$unguarded);check(!$unguarded[0],'no unconditional batch load');
 preg_match_all("~MAD4B_Platform_Legacy_Owner_V1::loaded\\('([^']+)'\\)\\) require_once __DIR__\\.'(/modules/presentation/mu-batch/[^']+)'~",$main,$guards,PREG_SET_ORDER);check(count($guards)>0,'guard discovery');foreach($guards as $g)check($g[1]===basename($g[2])&&is_file($root.$g[2]),'matching source identity');
 // Real callback-only legacy owners (including a nested portable owner).
 $callbacks=[
  ['391-jetengine-carousel-unique-slides.php','modules/presentation/jetengine-carousel-unique-slides.php','wp_print_footer_scripts',1],
  ['mad4b-tour-share-dropbar-first-paint.php','modules/presentation/tour-share-dropbar-first-paint.php','wp_head',0],
  ['portable-modules/311-mad4b-explore-global-contrast.php','modules/services/311-mad4b-explore-global-contrast.php','wp_head',90],
 ];
 mkdir(WPMU_PLUGIN_DIR.'/portable-modules',0700);
 foreach($callbacks as [$legacy,$relative,$hook,$priority]){
  $nested=str_contains($legacy,'/');$method=$nested?'loaded_relative':'loaded';
  $guard="MAD4B_Platform_Legacy_Owner_V1::{$method}('{$legacy}')";
  check(str_contains($main,'!'.$guard),'actual entrypoint owner guard '.$legacy);
  if($mode!=='native'){
   if(!$nested){
    $legacySrc=dirname(__DIR__).'/wp-content/mu-plugins/'.$legacy;
    if(!is_file($legacySrc)){
     foreach(['modules/infra/','modules/content/','modules/presentation/'] as $sub){
      $cand=dirname(__DIR__).'/wp-content/plugins/mad4b-platform/'.$sub.$legacy;
      if(is_file($cand)){$legacySrc=$cand;break;}
     }
    }
    copy($legacySrc,WPMU_PLUGIN_DIR.'/'.$legacy);
   }
   else file_put_contents(WPMU_PLUGIN_DIR.'/'.$legacy,"<?php add_action('wp_head',static function(){},90);");
  }
  if($mode==='legacy-loaded')require WPMU_PLUGIN_DIR.'/'.$legacy;
  if($mode==='other-directory'&&$nested){file_put_contents($tmp.'/other/'.basename($legacy),"<?php // unrelated nested owner\n");require $tmp.'/other/'.basename($legacy);}
  $before=count($GLOBALS['hooks']);$present=MAD4B_Platform_Legacy_Owner_V1::$method($legacy);
  check($present===($mode==='legacy-loaded'),'exact callback owner '.$legacy);
  if(!$present)require_once $root.'/'.$relative;
  check(count($GLOBALS['hooks'])===$before+($present?0:1),'no duplicate callback '.$legacy);
  check(end($GLOBALS['hooks'])===[$hook,$priority,1],'callback timing '.$legacy);
 }
 // The CSS delivery owner must precede Experience's same-priority asset revision
 // independently of which regular plugin WordPress loads first.
 $css='416-mad4b-tour-css-delivery.php';
 $cssNative=$native.$css;
 if($mode==='legacy-loaded'){
  // Legacy installations keep the actual existing owner and its priority.
  file_put_contents(WPMU_PLUGIN_DIR.'/'.$css, <<<'LEGACY'
<?php add_filter('style_loader_src',static function($src){return $src;},9999,1);
LEGACY
  );
  require WPMU_PLUGIN_DIR.'/'.$css;
 }
 $before=count($GLOBALS['hooks']);
 if(!MAD4B_Platform_Legacy_Owner_V1::loaded($css))require_once $cssNative;
 if($mode==='legacy-loaded'){
  check(count($GLOBALS['hooks'])===$before,'CSS legacy owner not duplicated');
 }else{
  check(count($GLOBALS['hooks'])===$before+1,'CSS native owner registered');
  check(end($GLOBALS['hooks'])===['style_loader_src',9998,1],'CSS delivery before Experience asset revision');
 }
 check(str_contains($main,"!MAD4B_Platform_Legacy_Owner_V1::loaded('".$css."')"),'CSS owner entrypoint guard');
 $experience=file_get_contents(dirname(__DIR__).'/wp-content/plugins/mad4b-experience/src/presentation/modules/377-mad4b-elementor-css-revision.php');
 check(str_contains($experience,"add_filter('style_loader_src','mad4b_experience_local_asset_revision',9999,2)"),'Experience downstream revision priority');
 foreach(['../other/311-mad4b-explore-global-contrast.php','portable-modules/../391-jetengine-carousel-unique-slides.php','/391-jetengine-carousel-unique-slides.php','portable-modules\\311-mad4b-explore-global-contrast.php'] as $bad)check(!MAD4B_Platform_Legacy_Owner_V1::loaded_relative($bad),'invalid relative owner path');
 check(!MAD4B_Platform_Legacy_Owner_V1::loaded($callbacks[2][0]),'basename API remains root-only');
 echo 'PASS '.$mode.' guarded paths '.count($guards).' and 3 callback owners'.PHP_EOL;
}finally{if(is_dir($tmp.'/mu/portable-modules')){foreach(glob($tmp.'/mu/portable-modules/*') as $file)unlink($file);rmdir($tmp.'/mu/portable-modules');}foreach([$tmp.'/mu',$tmp.'/other'] as $dir){foreach(glob($dir.'/*') as $file)unlink($file);rmdir($dir);}rmdir($tmp);}
