<?php
/** Isolated cache read/write/delete and native HTTP result readback. */
if(PHP_SAPI!=='cli'||getenv('MAD4B_ISOLATED_NATIVE_FIXTURE')!=='1')exit(2);
require getcwd().'/wp-load.php';
if(!defined('WP_HOME')||WP_HOME!=='https://fixture.example.test'||wp_get_environment_type()!=='local'||!wp_using_ext_object_cache())exit(2);
require_once ABSPATH.'architecture-runtime-channels.php';
$phase=$argv[1]??'';
$key=$argv[2]??'';
if(!preg_match('/^effect-fixture-[a-f0-9]{24}$/D',$key)||!in_array($phase,['seed','verify','delete','absent','http'],true))exit(2);
$ch=new MAD4B_Architecture_Runtime_Channels();
$ch->begin($GLOBALS['wp_object_cache']);
$group='mad4b-fixture';
switch($phase){
case 'seed':
    if(!wp_cache_set($key,'synthetic fixture',$group,300))throw new RuntimeException('cache set failed');
    break;
case 'verify':
    if(wp_cache_get($key,$group,true,$found)!=='synthetic fixture'||!$found)throw new RuntimeException('persistent readback failed');
    break;
case 'delete':
    if(!wp_cache_delete($key,$group))throw new RuntimeException('delete failed');
    break;
case 'absent':
    wp_cache_get($key,$group,true,$found);if($found)throw new RuntimeException('cache retained');
    break;
case 'http':
    add_filter('pre_http_request',static function($pre,$args,$url){
        if($url==='https://fixture.example.test/fixture-short-circuit')return ['response'=>['code'=>200]];
        return $pre;
    },10,3);
    add_filter('pre_http_request',static function($pre,$args)use($ch){$ch->httpPre($args['method'],$pre!==false);return $pre;},PHP_INT_MAX,2);
    add_action('http_api_debug',static function($r,$context,$transport,$args)use($ch){
        if($context!=='response')return;
        $ch->httpOutcome($args['method'],is_wp_error($r)?($r->get_error_code()==='http_request_not_executed'?'API_BLOCKED':'API_ERROR'):('RESPONSE_'.intdiv((int)wp_remote_retrieve_response_code($r),100).'XX'));
    },PHP_INT_MAX,4);
    $r=wp_remote_get('https://fixture.example.test/wp-includes/js/jquery/jquery.min.js',['sslcertificates'=>'/tmp/mad4b-fixture-ca.crt','redirection'=>0,'timeout'=>5]);
    if(is_wp_error($r)||wp_remote_retrieve_response_code($r)!==200)throw new RuntimeException('fixture HTTPS readback failed');
    $r=wp_remote_get('https://fixture.example.test/fixture-short-circuit');
    if(is_wp_error($r)||wp_remote_retrieve_response_code($r)!==200)throw new RuntimeException('short circuit failed');
    // Local WordPress policy blocks an external host before any transmission.
    $r=wp_remote_get('https://blocked.invalid/',['redirection'=>0,'timeout'=>2]);
    if(!is_wp_error($r)||$r->get_error_code()!=='http_request_not_executed')throw new RuntimeException('external HTTP block not proved');
    break;
}
$r=$ch->finish($GLOBALS['wp_object_cache']);
if($r['object_cache']['state']!=='OBSERVED')throw new RuntimeException('cache counters unresolved');
echo wp_json_encode(['phase'=>$phase,'readback'=>true]+$r).PHP_EOL;
