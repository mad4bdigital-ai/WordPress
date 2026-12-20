<?php
// Exercise actual source registration, not a mock implementation.
if (!isset($argv[1])) {
    foreach (['native','legacy-first','bridge-first'] as $case) {
        $process=proc_open([PHP_BINARY,__FILE__,$case],[0=>STDIN,1=>STDOUT,2=>STDERR],$pipes);
        if (!is_resource($process)||proc_close($process)!==0) exit(1);
    }
    exit(0);
}
define('ABSPATH',__DIR__);
$root=dirname(__DIR__,2);define('WP_PLUGIN_DIR',$root.'/wp-content/plugins');
$mode=$argv[1];define('WPMU_PLUGIN_DIR',$mode==='native'?__DIR__.'/missing-mu':$root.'/wp-content/mu-plugins');
$GLOBALS['hooks']=[];
function add_action($hook,$callback,$priority=10,$args=1){$GLOBALS['hooks'][]=[$hook,$callback,$priority,$args];}
function add_filter(...$args){add_action(...$args);}
function check($ok,$why){if(!$ok)throw new RuntimeException($why);}
$bridge=WP_PLUGIN_DIR.'/mad4b-platform/modules/presentation/mad4b-destination-demand-rank-v1.php';
if($mode==='legacy-first')require_once WPMU_PLUGIN_DIR.'/mad4b-destination-demand-rank-v1.php';
require_once $bridge;require_once $bridge;
$c='MAD4B_Destination_Demand_Rank_V1';check(class_exists($c,false),'rank owner missing');
$expected=$mode==='native'?dirname($bridge).'/destination-demand-rank-engine.php':WPMU_PLUGIN_DIR.'/mad4b-destination-demand-rank-v1.php';
check((new ReflectionClass($c))->getFileName()===$expected,'wrong owner');
check($GLOBALS['hooks']===[['jet-engine/modules/dynamic-visibility/conditions/register',[$c,'register_visibility_condition'],10,1],['transition_post_status',[$c,'publication_changed'],25,3],['update_option_service-activation',[$c,'service_activation_changed'],25,0],['wp_head',[$c,'render_multi_badge_css'],115,1],['jet-engine/query-builder/query/items',[$c,'sort_query_items'],2700,2],['jet-engine/listing/grid/terms-query-args',[$c,'sort_nav_query_args'],90,3],['mad4b/destination_demand_rank/eligible_child_ids',[$c,'sort_eligible_child_ids'],10,3]],'hook parity or duplicate');
echo 'PASS '.$mode.PHP_EOL;
