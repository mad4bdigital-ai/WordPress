<?php
// Hermetic provider dispatch. No real cache, database or network writes.
define('ABSPATH',__DIR__.'/');
define('WP_CONTENT_DIR',sys_get_temp_dir().'/mad4b-cache-provider-'.bin2hex(random_bytes(8)));
function add_action(...$args){}
function add_filter(...$args){}
// summary() evaluates the actual policy in a CLI fixture.
define('WP_CLI',true);
function is_admin(){return false;}
function wp_doing_ajax(){return false;}
function wp_json_encode($value){return json_encode($value);}
function wp_get_environment_type(){return 'staging';}
function has_action($name){return $name==='litespeed_purge_url';}
function get_option($key,$default=false){return $key==='home'?'https://example.test':($GLOBALS['options'][$key]??$default);}
function wp_parse_url($url,$component=-1){return parse_url($url,$component);}
class MAD4B_Cache_Lifecycle_V1 {
 static array $queued=[];
 static function safe_url($url){return str_starts_with($url,'https://example.test/')&&!str_contains($url,'/wp-admin');}
 static function queue_urls($urls,$reason){self::$queued=[$urls,$reason];return $urls;}
}
require dirname(__DIR__).'/wp-content/plugins/mad4b-cache-lifecycle/includes/page-dependency-cache.php';
function check($v,$name){if(!$v)throw new RuntimeException($name);}
$c=MAD4B_Page_Dependency_Cache::class;
$m=new ReflectionMethod($c,'purge_origin');

check($c::origin_provider()==='unavailable','no provider');
check($c::origin_provider_status()['supported']===['path_generation','native_litespeed_web'],'both supported without installed providers');
$GLOBALS['options']['mad4b_cache_origin_provider_v1']='native_litespeed_web';
check($c::origin_provider_status()['reason']==='configured_provider_unavailable','explicit absent provider holds');
$GLOBALS['options']['mad4b_cache_origin_provider_v1']='auto';
check($m->invoke(null,['/tours-and-activities/'],[])['status']==='unavailable','unavailable receipt');
define('LSCWP_V','fixture');
check($c::origin_provider()==='native_litespeed_web','native provider selected');
check($c::summary()['origin_provider']==='native_litespeed_web'&&!$c::summary()['schema_ready'],'summary reports actual provider without claiming schema readiness');
$r=$m->invoke(null,['/ar/tours-and-activities/%d8%a7/'],[]);
check($r['status']==='queued_native_litespeed'&&$r['queued_paths']===1,'canonical Arabic path queued');
check(MAD4B_Cache_Lifecycle_V1::$queued===[['https://example.test/ar/tours-and-activities/%d8%a7/'],'page_dependency_origin'],'native ledger receives exact URL');
check(!$r['generation_acknowledged']&&!$r['fresh_response_verified'],'queue is not proof');
foreach(['/../x/','/%2e%2e/x/','//other.test/','/x?y=1','/x%00/','/x%zz/','/wp-admin/'] as $path)
 check($m->invoke(null,[$path],[])['status']==='invalid_path','reject unsafe path');
check($m->invoke(null,[],[])['status']==='no_paths','empty path set');
mkdir(WP_CONTENT_DIR.'/.mad4b-purge',0700,true);
$s=stream_socket_server('unix://'.WP_CONTENT_DIR.'/.mad4b-purge/origin.sock',$errno,$err);
try{
 check(is_resource($s)&&$c::origin_provider()==='path_generation','real socket preferred in auto');
 check($c::origin_provider_status()['available']===['path_generation'=>true,'native_litespeed_web'=>true],'both available on same site');
 $GLOBALS['options']['mad4b_cache_origin_provider_v1']='native_litespeed_web';
 check($c::origin_provider()==='native_litespeed_web','explicit LiteSpeed wins even with socket');
 $summary=$c::summary();
 check($summary['origin_provider']==='native_litespeed_web'&&$summary['origin_provider_selection']['configured']==='native_litespeed_web'&&$summary['origin_provider_selection']['available']['path_generation']&&!$summary['origin_provider_selection']['fresh_response_verified'],'summary distinguishes configuration, available providers and evidence');
 check($m->invoke(null,['/fixture/'],[])['status']==='queued_native_litespeed','explicit LiteSpeed actually dispatches');
 $GLOBALS['options']['mad4b_cache_origin_provider_v1']='path_generation';
 check($c::origin_provider()==='path_generation','explicit FastCGI wins with both available');
 $GLOBALS['options']['mad4b_cache_origin_provider_v1']='bad';
 check($c::origin_provider()==='unavailable','unknown preference never dispatches');
 $GLOBALS['options']['mad4b_cache_origin_provider_v1']='auto';
}
finally{if(is_resource($s))fclose($s);unlink(WP_CONTENT_DIR.'/.mad4b-purge/origin.sock');rmdir(WP_CONTENT_DIR.'/.mad4b-purge');rmdir(WP_CONTENT_DIR);}
$GLOBALS['options']['mad4b_cache_origin_provider_v1']='path_generation';
check($c::origin_provider()==='unavailable','explicit absent FastCGI does not silently dispatch to LiteSpeed');
$GLOBALS['options']['mad4b_cache_origin_provider_v1']='auto';
check($c::origin_provider()==='native_litespeed_web','auto selects remaining available provider');
echo "PAGE_DEPENDENCY_PROVIDER_ROUTING: PASS\n";
