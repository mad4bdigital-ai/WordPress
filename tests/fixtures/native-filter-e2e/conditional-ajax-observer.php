<?php
/** Fixture only: observe actual native dispatch, never invoke target callbacks. */
if(!defined('WP_HOME')||WP_HOME!=='https://fixture.example.test'||wp_get_environment_type()!=='local')return;
if(($_SERVER['REQUEST_METHOD']??null)!=='POST'||!is_readable(ABSPATH.'direct-ids.json'))return;
if(($_POST['action']??null)!=='jet_engine_ajax'||($_POST['handler']??null)!=='listing_load_more')return;
$seed=json_decode(file_get_contents(ABSPATH.'direct-ids.json'),true);
if(($_POST['page_settings']['queried_id']??null)!==($seed['direct_page'].'|WP_Post')||
    (int)($_POST['page_settings']['page']??0)!==2||
    !in_array($_SERVER['REQUEST_URI']??null,['/p1-direct-load-more/','/p1-direct-load-more/?nocache=1'],true))return;
require_once ABSPATH.'runtime-owner-observer.php';
add_action('all',static function($hook){
    static $captured=false;
    if($captured||$hook!=='wp_ajax_nopriv_jet_engine_ajax'||is_user_logged_in())return;
    $captured=true;
    $body=file_get_contents('php://input',false,null,0,65537);
    if(!is_string($body)||!$body||strlen($body)>65536)return;
    $inventory=mad4b_ajax_operation_observe_v1();
    $rows=array_values(array_filter($inventory['operations'],static fn($r)=>$r['hook']===$hook));
    if(count($rows)!==1||!$inventory['complete'])return;
    $receipt=['contract'=>'mad4b.ajax-dispatch-observation.v1','site_url'=>home_url('/'),'observed_epoch'=>time(),
        'lane'=>'native_pre_dispatch','url'=>WP_HOME.$_SERVER['REQUEST_URI'],'body_sha256'=>hash('sha256',$body),
        'operation'=>$rows[0],'authorizing'=>false,'read_only_certified'=>false];
    // Fixture process-local filesystem; never expose evidence in HTTP.
    file_put_contents('/tmp/mad4b-conditional-ajax-receipt.json',wp_json_encode($receipt,JSON_UNESCAPED_SLASHES),LOCK_EX);
},PHP_INT_MIN,1);
