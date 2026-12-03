<?php
/** Hermetic native lifecycle review. No live WordPress or network writes. */
define('ABSPATH', __DIR__);
$GLOBALS['fixture_deactivation'] = [];
$GLOBALS['fixture_deletes'] = [];
$GLOBALS['fixture_options'] = ['rewrite_rules'=>['old'=>'rule'],'dfsb_settings'=>['keep'=>true]];
function plugin_dir_path($file){return dirname($file).DIRECTORY_SEPARATOR;}
function add_action(...$args){}
function add_filter(...$args){}
function register_activation_hook($file,$callback){}
function register_deactivation_hook($file,$callback){$GLOBALS['fixture_deactivation'][$file]=$callback;}
function delete_option($name){
    $GLOBALS['fixture_deletes'][]=$name;
    unset($GLOBALS['fixture_options'][$name]);
    return true;
}
function check($condition,$message){if(!$condition)throw new RuntimeException($message);}
$main=dirname(__DIR__).'/dynamic-filter-seo-bridge.php';
require $main;
check($GLOBALS['fixture_deletes']===[],'plugin load must not delete options');
check(count($GLOBALS['fixture_deactivation'])===1 && isset($GLOBALS['fixture_deactivation'][$main]),'exact native deactivation callback');
($GLOBALS['fixture_deactivation'][$main])();
check($GLOBALS['fixture_deletes']===['rewrite_rules'],'only derived rewrite cache invalidated');
check($GLOBALS['fixture_options']===['dfsb_settings'=>['keep'=>true]],'authored settings preserved');
($GLOBALS['fixture_deactivation'][$main])();
check($GLOBALS['fixture_options']===['dfsb_settings'=>['keep'=>true]],'repeat invalidation preserves authored settings');
echo "DFSB_DEACTIVATION_REWRITE_CACHE: PASS\n";
