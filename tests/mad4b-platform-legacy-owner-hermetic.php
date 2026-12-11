<?php
if(!isset($argv[1])){
 foreach(['native','legacy-loaded','legacy-present-unloaded','other-directory'] as $mode){$p=proc_open([PHP_BINARY,__FILE__,$mode],[0=>STDIN,1=>STDOUT,2=>STDERR],$pipes);if(!is_resource($p)||proc_close($p)!==0)exit(1);}exit(0);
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
 echo 'PASS '.$mode.' guarded paths '.count($guards).PHP_EOL;
}finally{foreach([$tmp.'/mu',$tmp.'/other'] as $dir){foreach(glob($dir.'/*') as $file)unlink($file);rmdir($dir);}rmdir($tmp);}
