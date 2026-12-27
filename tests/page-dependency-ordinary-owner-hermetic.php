<?php
/** Transitional packaging contract: legacy and ordinary owners must not diverge. */
define('ABSPATH',__DIR__.'/');
$root=dirname(__DIR__);
$legacy=$root.'/wp-content/plugins/mad4b-platform/modules/presentation/mad4b-page-dependency-cache.php';
$ordinary=$root.'/wp-content/plugins/mad4b-cache-lifecycle/includes/page-dependency-cache.php';
$bootstrap=$root.'/wp-content/plugins/mad4b-cache-lifecycle/mad4b-cache-lifecycle.php';
function pd_check($ok,$message){if(!$ok)throw new RuntimeException($message);}
if (in_array($argv[1]??'', ['native','legacy'], true)) {
    $case=$argv[1];
    define('WPMU_PLUGIN_DIR', $case==='legacy'?dirname($legacy):__DIR__.'/fixture-no-mu');
    function register_activation_hook(...$args){}
    if($case==='legacy')require $legacy;
    require $bootstrap;
    $r=MAD4B_Cache_Lifecycle_Control_V1::page_dependency_owner();
    pd_check($r['state']===($case==='native'?'native':'legacy_mu'),'runtime ownership');
    pd_check($r['source_matches_native']===true,'byte parity');
    pd_check($r['legacy_file_present']===($case==='legacy'),'legacy path observation');
    pd_check($r['retirement_authorized']===false && $r['functional_parity_verified']===false,'no automatic retirement');
    $source=(new ReflectionClass('MAD4B_Page_Dependency_Cache'))->getFileName();
    pd_check(realpath($source)===realpath($case==='native'?$ordinary:$legacy),'reflection owner');
    pd_check(count(array_keys($GLOBALS['pd_hooks'],'wp',true))===1,'one collector');
    pd_check(count(array_keys($GLOBALS['pd_hooks'],'mad4b/page_dependency/prune',true))===1,'one prune hook');
    pd_check(count(array_keys($GLOBALS['pd_hooks'],'mad4b/page_dependency/refresh',true))===1,'one refresh hook');
    $hooks=$GLOBALS['pd_hook_contracts'];sort($hooks);
    echo json_encode(['owner'=>$r,'hooks'=>$hooks,'version'=>MAD4B_Cache_Lifecycle_V1::VERSION]).PHP_EOL;
    exit(0);
}

function pd_register($kind,$args){
    $GLOBALS['pd_hooks'][]=$args[0];
    $cb=$args[1];
    $identity=is_array($cb)?implode('::',$cb):($cb instanceof Closure?'closure:'.(new ReflectionFunction($cb))->getStartLine():(string)$cb);
    $GLOBALS['pd_hook_contracts'][]=json_encode([$kind,$args[0],$args[2]??10,$args[3]??1,$identity]);
}
function add_action(...$args){pd_register('action',$args);}
function add_filter(...$args){pd_register('filter',$args);}
pd_check(is_file($legacy)&&is_file($ordinary),'both transition packages available');
pd_check(hash_file('sha256',$legacy)===hash_file('sha256',$ordinary),'legacy and ordinary source parity');
pd_check(str_contains(file_get_contents($bootstrap),"if(!class_exists('MAD4B_Page_Dependency_Cache',false))"),'ordinary ownership guard');
require $ordinary;
pd_check(class_exists('MAD4B_Page_Dependency_Cache',false),'ordinary runtime loaded');
pd_check(count(array_keys($GLOBALS['pd_hooks'],'wp',true))===1,'one collector hook');
$hooks=$GLOBALS['pd_hooks'];
if(!class_exists('MAD4B_Page_Dependency_Cache',false))require $legacy;
pd_check($GLOBALS['pd_hooks']===$hooks,'legacy not loaded twice');
// Exercise the actual ordinary plugin bootstrap in independent PHP processes.
$results=[];
foreach(['native','legacy'] as $mode){
    $proc=proc_open([PHP_BINARY,__FILE__,$mode],[1=>['pipe','w'],2=>['pipe','w']],$pipes);
    pd_check(is_resource($proc),'fixture process');
    $out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);
    fclose($pipes[1]);fclose($pipes[2]);
    pd_check(proc_close($proc)===0,'fixture '.$mode.': '.$err);
    $results[$mode]=json_decode($out,true,512,JSON_THROW_ON_ERROR);
}
pd_check($results['native']['hooks']===$results['legacy']['hooks'],'full plugin hook contract parity');
pd_check($results['native']['version']===$results['legacy']['version'],'release identity parity');
echo "PAGE_DEPENDENCY_BOOTSTRAP_HOOKS: ".count($results['native']['hooks'])." PASS\n";
echo "PAGE_DEPENDENCY_ORDINARY_OWNER: PASS\n";
