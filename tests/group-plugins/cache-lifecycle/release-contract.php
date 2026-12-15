<?php
// Source-only fixture, no database or network.
define('ABSPATH', __DIR__);function add_action(...$a){}function add_filter(...$a){}
function get_option($key,$default=false){return $default;}function wp_get_environment_type(){return 'staging';}function wp_using_ext_object_cache(){return false;}function has_action(...$a){return false;}
// Model an unavailable ledger, not a successful or certified database read.
define('ARRAY_A','ARRAY_A');
final class CacheReleaseReadOnlyDB {
 public $last_error='';
 public function get_row($sql,$mode){
  if($sql!=='SELECT CONNECTION_ID() AS cid, @@in_transaction AS tx, @@autocommit AS ac'||$mode!==ARRAY_A)throw new RuntimeException('unexpected fixture query');
  return null;
 }
}
$GLOBALS['wpdb']=new CacheReleaseReadOnlyDB();
$root=dirname(__DIR__,3).'/wp-content/plugins/mad4b-cache-lifecycle';require $root.'/includes/runtime.php';require $root.'/includes/control.php';
function check($ok,$msg){if(!$ok)throw new RuntimeException($msg);}
$v=MAD4B_Cache_Lifecycle_V1::VERSION;$c=MAD4B_Cache_Lifecycle_Control_V1::class;
check(preg_match('/^\s*\* Version: ([^\r\n]+)$/m',file_get_contents($root.'/mad4b-cache-lifecycle.php'),$m)&&$m[1]===$v,'header identity');
$status=$c::status();check($status['version']===$v,'status identity');
check($status['object_recovery']['state']==='LEDGER_UNAVAILABLE'&&$status['object_recovery']['authorizing']===false,'unavailable ledger stays nonauthorizing');
check($c::manifest([])[0]['implementation_version']===$v,'provider identity');
$rules=file_get_contents($root.'/config/private-cache.htaccess');check(str_contains($rules,'# BEGIN MAD4B PRIVATE CACHE CONTEXT')&&str_contains($rules,'# END MAD4B PRIVATE CACHE CONTEXT')&&str_contains($rules,'mad4b_country_selected_v1')&&str_contains($rules,'travel_booking_nationality_preference_v1')&&str_contains($rules,'wcmlc|mad4b_date_(mode|from|to|clear)'),'policy context coverage');
check(count($c::private_rule_lines()??[])>0,'policy readable');check(!str_contains(file_get_contents($root.'/includes/runtime.php'),'Plugin Name:'),'internal header removed');
echo "CACHE_RELEASE_CONTRACT: PASS 7\n";

// Actual bundled provider script, independent from the compatibility implementation.
require $root.'/includes/litespeed-guest-error-handling.php';
function wp_parse_url($url,$part){return parse_url($url,$part);}
$original=<<<'JS'
var litespeed_vary=document.cookie.replace(/(?:(?:^|.*;\s*)_lscache_vary\s*\=\s*([^;]*).*$)|^.*$/,"$1");litespeed_vary||(sessionStorage.getItem("litespeed_reloaded")?console.log("LiteSpeed: skipping guest vary reload (already reloaded this session)"):fetch("litespeed_url",{method:"POST",cache:"no-cache",redirect:"follow"}).then(e=>e.json()).then(e=>{console.log(e),e.hasOwnProperty("reload")&&"yes"==e.reload&&(sessionStorage.setItem("litespeed_docref",document.referrer),sessionStorage.setItem("litespeed_reloaded","1"),window.location.reload(!0))}));
JS;
check(hash('sha256',$original)==='64e6b3cd4edac55bde3670cd4f124b27269c3c7201b8f9902853e7d0b24c7b22','reviewed original');
$fn=[MAD4B_LSC_Guest_Error_Handling_V1::class,'transform'];
$path='/staging/wp-content/plugins/litespeed-cache/guest.vary.php';
$old='<script data-no-optimize="1">'.str_replace('litespeed_url',$path,$original).'</script>';
$html='<html><body>native'.$old.'</body></html>';
check($fn($html)===$html,'provider absent');
define('LSCWP_V','7.9.2');define('LSWCP_PLUGIN_URL','https://fixture.test/staging/wp-content/plugins/litespeed-cache/');
$new=$fn($html);
check($new!==$html,'exact script repaired');
check(str_replace('.catch(()=>{console.warn("LiteSpeed: guest vary negotiation failed") })','',$new)===$html,'only rejection handler added');
check($fn($new)===$new,'idempotent');
check($fn($old.$old)===$old.$old,'duplicate scripts left unchanged');
$drift=str_replace('cache:"no-cache"','cache:"reload"',$html);check($fn($drift)===$drift,'provider drift left unchanged');
$unrelated=str_replace('data-no-optimize="1"','type="text/plain"',$html);check($fn($unrelated)===$unrelated,'unrelated wrapper untouched');
check($fn(null)===null,'non-html unchanged');
echo "GUEST_ERROR_HANDLING_CONTRACT: PASS 9\n";
if(($argv[1]??'')==='--guest-js'){preg_match('~<script data-no-optimize="1">(.*?)</script>~s',$new,$m);echo json_encode(['original'=>str_replace('litespeed_url',$path,$original),'candidate'=>$m[1]]).PHP_EOL;}
