<?php
/** Hermetic native lifecycle review. No live WordPress or network writes. */
define('ABSPATH', __DIR__);
$GLOBALS['fixture_deactivation'] = [];
$GLOBALS['fixture_deletes'] = [];
$GLOBALS['fixture_schedule_clears'] = [];
$GLOBALS['fixture_options'] = ['rewrite_rules'=>['old'=>'rule'],'dfsb_settings'=>['keep'=>true]];
function plugin_dir_path($file){return dirname($file).DIRECTORY_SEPARATOR;}
function add_action(...$args){}
function add_filter(...$args){}
function register_activation_hook($file,$callback){}
function register_deactivation_hook($file,$callback){$GLOBALS['fixture_deactivation'][$file]=$callback;}
function wp_clear_scheduled_hook($name){$GLOBALS['fixture_schedule_clears'][]=$name;return 0;}
function delete_option($name){
    $GLOBALS['fixture_deletes'][]=$name;
    unset($GLOBALS['fixture_options'][$name]);
    return true;
}
function check($condition,$message){if(!$condition)throw new RuntimeException($message);}
$main=dirname(__DIR__).'/dynamic-filter-seo-bridge.php';
require $main;
check($GLOBALS['fixture_deletes']===[],'plugin load must not delete options');
check($GLOBALS['fixture_schedule_clears']===[],'plugin load must not clear schedules');
check(DFSB_VERSION===DFSB_ASSET_VERSION && ETG_DFSB_VERSION===DFSB_VERSION && ETG_DFSB_ASSET_VERSION===DFSB_ASSET_VERSION,'public and legacy asset versions must match');
check(count($GLOBALS['fixture_deactivation'])===1 && isset($GLOBALS['fixture_deactivation'][$main]),'exact native deactivation callback');
($GLOBALS['fixture_deactivation'][$main])();
check($GLOBALS['fixture_deletes']===['rewrite_rules'],'only derived rewrite cache invalidated');
$owned=['dfsb_automatic_publication_discovery','dfsb_automatic_publication_refresh','dfsb_runtime_topology_scan'];
check($GLOBALS['fixture_schedule_clears']===$owned,'deactivation clears only owned background schedules');
check($GLOBALS['fixture_options']===['dfsb_settings'=>['keep'=>true]],'authored settings preserved');
($GLOBALS['fixture_deactivation'][$main])();
check($GLOBALS['fixture_options']===['dfsb_settings'=>['keep'=>true]],'repeat invalidation preserves authored settings');
check($GLOBALS['fixture_schedule_clears']===array_merge($owned,$owned),'repeat deactivation keeps exact ownership');
echo "DFSB_DEACTIVATION_REWRITE_CACHE: PASS\n";
