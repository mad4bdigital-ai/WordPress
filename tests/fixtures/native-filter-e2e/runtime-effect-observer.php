<?php
/** Fixture only. Native driver log observes attempted execution, not commit. */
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
require_once ABSPATH.'architecture-runtime-effects.php';
require_once ABSPATH.'architecture-runtime-channels.php';
require_once ABSPATH.'architecture-filesystem-observation.php';
$body=file_get_contents('php://input',false,null,0,65537);
if(!is_string($body)||!$body||strlen($body)>65536)return;
$stack=new MAD4B_Architecture_Runtime_Stack(ABSPATH,['wp-content/plugins/jet-engine','wp-content/plugins/jet-smart-filters']);
$effects=new MAD4B_Architecture_Runtime_Effects($stack);
$started=false;
$channels=new MAD4B_Architecture_Runtime_Channels();
$filesystem=new MAD4B_Architecture_Filesystem_Observation(ABSPATH,['uploads'=>'wp-content/uploads','cache'=>'wp-content/cache']);
$begin=static function()use($effects,$channels,$filesystem,&$started){
    if($started||is_user_logged_in())return;
    $started=true;
    // Fixture only; native logging retains raw SQL in wpdb memory temporarily.
    if(!defined('SAVEQUERIES'))define('SAVEQUERIES',true);
    $effects->begin((array)$GLOBALS['wp_filter']);
    $channels->begin($GLOBALS['wp_object_cache']??null);
    $filesystem->begin();
};
add_action('jet-engine/ajax-handlers/before-call-handler',$begin,PHP_INT_MAX,0);
add_action('jet-smart-filters/render/ajax/before',$begin,PHP_INT_MAX,0);
add_filter('log_query_custom_data',static function($data,$query)use($effects,&$started){
    if(!$started||!is_string($query))return $data;
    global $wpdb;
    // wpdb result is populated immediately after mysqli_query, before log_query.
    $result=$wpdb->result;
    $state=$result instanceof mysqli_result?'RESULT':($result===true?'SUCCESS_FLAG':($result===false?'FAILURE_FLAG':'UNKNOWN'));
    $effects->observeSQL($query,debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS|DEBUG_BACKTRACE_PROVIDE_OBJECT,64),$state);
    return $data;
},PHP_INT_MAX,2);
add_filter('pre_http_request',static function($pre,$args)use($channels,&$started){
    if($started)$channels->httpPre(is_string($args['method']??null)?$args['method']:'OTHER',$pre!==false);
    return $pre;
},PHP_INT_MAX,2);
add_action('http_api_debug',static function($response,$context,$transport,$args)use($channels,&$started){
    if(!$started||$context!=='response')return;
    $method=is_string($args['method']??null)?$args['method']:'OTHER';
    if(is_wp_error($response))$outcome=$response->get_error_code()==='http_request_not_executed'?'API_BLOCKED':'API_ERROR';
    else{
        $code=(int)wp_remote_retrieve_response_code($response);
        $outcome=$code>=200&&$code<600?'RESPONSE_'.intdiv($code,100).'XX':'OUTCOME_UNRESOLVED';
    }
    $channels->httpOutcome($method,$outcome);
},PHP_INT_MAX,4);
register_shutdown_function(static function()use(&$started,$effects,$channels,$filesystem,$direct,$action,$body){
    if(!$started)return;
    $packet=['contract'=>'mad4b.native-runtime-effect-observation.v1','hook'=>'wp_ajax_nopriv_'.$action,
        'body_sha256'=>hash('sha256',$body),'site_url'=>WP_HOME,'observed_epoch'=>time()]+$effects->finish((array)$GLOBALS['wp_filter'])+$channels->finish($GLOBALS['wp_object_cache']??null)+['filesystem'=>$filesystem->finish()];
    file_put_contents('/tmp/mad4b-runtime-effects-'.($direct?'direct':'filter').'.json',wp_json_encode($packet,JSON_UNESCAPED_SLASHES),LOCK_EX);
});
