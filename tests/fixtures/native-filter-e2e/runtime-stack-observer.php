<?php
/** Isolated reviewed native requests only; no public endpoint or raw trace. */
if(!defined('WP_HOME')||WP_HOME!=='https://fixture.example.test'||wp_get_environment_type()!=='local')return;
if(($_SERVER['REQUEST_METHOD']??null)!=='POST'||!is_readable(ABSPATH.'direct-ids.json'))return;
$seed=json_decode(file_get_contents(ABSPATH.'direct-ids.json'),true);
$action=$_POST['action']??null;
$direct=$action==='jet_engine_ajax'&&($_POST['handler']??null)==='listing_load_more'&&
    ($_POST['page_settings']['queried_id']??null)===($seed['direct_page'].'|WP_Post')&&(int)($_POST['page_settings']['page']??0)===2&&
    in_array($_SERVER['REQUEST_URI']??null,['/p1-direct-load-more/','/p1-direct-load-more/?nocache=1'],true);
$filter=$action==='jet_smart_filters'&&($_POST['provider']??null)==='jet-engine/p1-listing'&&
    ($_SERVER['REQUEST_URI']??null)==='/wp-admin/admin-ajax.php';
if(!$direct&&!$filter)return;
require_once ABSPATH.'architecture-runtime-stack.php';
$body=file_get_contents('php://input',false,null,0,65537);
if(!is_string($body)||!$body||strlen($body)>65536)return;
$observer=new MAD4B_Architecture_Runtime_Stack(ABSPATH,['wp-content/plugins/jet-engine','wp-content/plugins/jet-smart-filters']);
$packet=['contract'=>'mad4b.native-runtime-stack-observation.v1','hook'=>'wp_ajax_nopriv_'.$action,
    'site_url'=>WP_HOME,'body_sha256'=>hash('sha256',$body),'observed_epoch'=>time(),'samples'=>[],
    'coverage_complete'=>false,'authorizing'=>false,'read_only_certified'=>false,'truncated'=>false];
$sample=static function(string $event,array $objects=[])use($observer,&$packet){
    if(is_user_logged_in())return;
    if(count($packet['samples'])>=32){$packet['truncated']=true;return;}
    $packet['samples'][]=['event'=>$event]+$observer->capture(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS|DEBUG_BACKTRACE_PROVIDE_OBJECT,64),$objects);
};
add_action('jet-engine/ajax-handlers/before-call-handler',static function($owner)use($sample){$sample('direct_dispatch',['dispatcher'=>$owner]);},PHP_INT_MAX,1);
add_action('jet-smart-filters/render/ajax/before',static function($render,$providerId,$queryId,$provider)use($sample){$sample('filter_provider_selected',['renderer'=>$render,'provider'=>$provider]);},PHP_INT_MAX,4);
add_action('jet-engine/query-builder/listings/on-query',static function($query,$settings,$renderer,$consumer)use($sample){$sample('listing_query_selected',['query'=>$query,'renderer'=>$renderer,'consumer'=>$consumer]);},PHP_INT_MAX,4);
add_action('jet-engine/query-builder/query/before-get-items',static function($query)use($sample){$sample('query_execution',['query'=>$query]);},PHP_INT_MAX,1);
add_filter('jet-engine/query-builder/query/items',static function($items,$query)use($sample){$sample('query_items',['query'=>$query]);return $items;},PHP_INT_MAX,2);
add_filter('jet-engine/listing/query/items',static function($items,$settings,$renderer)use($sample){$sample('listing_items',['renderer'=>$renderer]);return $items;},PHP_INT_MAX,3);
register_shutdown_function(static function()use(&$packet,$direct){
    if(!$packet['samples'])return;
    file_put_contents('/tmp/mad4b-runtime-stack-'.($direct?'direct':'filter').'.json',wp_json_encode($packet,JSON_UNESCAPED_SLASHES),LOCK_EX);
});
