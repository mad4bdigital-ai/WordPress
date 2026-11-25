<?php
// Fixture only; never load live WordPress configuration.
define('ABSPATH', __DIR__.'/');
define('WP_CONTENT_DIR', sys_get_temp_dir().'/mad4b-source-ui-fixture-'.getmypid());
function add_action(...$args){}
function get_option($key,$default=[]){return $GLOBALS['request'];}
function wp_json_encode($v,$flags=0){return json_encode($v,$flags);}
function check_fixture($ok,$msg){if(!$ok)throw new RuntimeException($msg);echo "PASS ".$msg.PHP_EOL;}
class MAD4B_SCP_Site_Profile {
 static function origin_enrolled(){return true;}
 static function site_urls_match_enrollment(){return true;}
 static function site_uuid(){return 'fixture';}
 static function profile_digest(){return 'fixture-profile';}
}
$GLOBALS['request']=['contract'=>'mad4b.release-source-request.v1','type'=>'local_integration','reference'=>'fix/fixture','site_uuid'=>'fixture','profile_digest'=>'fixture-profile','requested_at'=>time()-10,'requested_by'=>1,'authorizing'=>false];
$dir=WP_CONTENT_DIR.'/mu-plugins/mad4b-source-preflight';
mkdir($dir,0700,true);
require __DIR__.'/532-mad4b-release-source-admission.php';
$sha=str_repeat('a',40);
$req=$GLOBALS['request'];ksort($req,SORT_STRING);
$obs=['contract'=>'mad4b.host-source-observation.v1','request_sha'=>hash('sha256',json_encode($req,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE)."\n"),'source_kind'=>'local_integration','source_reference'=>'fix/fixture','current_head'=>$sha,'report_current'=>true,'observed_at'=>time(),'observation_only'=>true,'authorizing'=>false];
$status=['status'=>'NEEDS_RECONCILIATION','source_sha'=>$sha,'processed_at'=>time(),'conflicts'=>22,'signed'=>false];
function write_fixture($dir,$obs,$status){file_put_contents($dir.'/source-observation.json',json_encode($obs));file_put_contents($dir.'/status.json',json_encode($status));}
try {
 write_fixture($dir,$obs,$status);
 $r=MAD4B_Release_Source_Admission::dynamic_source_status();
 check_fixture($r['state']==='CURRENT_SOURCE_REPORT'&&$r['conflicts']===22&&!$r['signed_current_preflight'],'current report shows exact count, no signed qualification');
 $old=$status;$old['source_sha']=str_repeat('b',40);write_fixture($dir,$obs,$old);
 $r=MAD4B_Release_Source_Admission::dynamic_source_status();
 check_fixture($r['state']==='SOURCE_PREFLIGHT_REFRESH_REQUIRED'&&$r['conflicts']===null,'old report count suppressed');
 $bad=$obs;$bad['observed_at']=time()-700;write_fixture($dir,$bad,$status);
 check_fixture(MAD4B_Release_Source_Admission::dynamic_source_status()['state']==='AWAITING_CURRENT_SOURCE_OBSERVATION','expired observation rejected');
 $bad=$obs;$bad['request_sha']=str_repeat('0',64);write_fixture($dir,$bad,$status);
 check_fixture(MAD4B_Release_Source_Admission::dynamic_source_status()['state']==='AWAITING_CURRENT_SOURCE_OBSERVATION','wrong request rejected');
 $bad=$obs;$bad['authorizing']=true;write_fixture($dir,$bad,$status);
 check_fixture(MAD4B_Release_Source_Admission::dynamic_source_status()['state']==='AWAITING_CURRENT_SOURCE_OBSERVATION','authorizing observation rejected');
 unlink($dir.'/source-observation.json');
 check_fixture(MAD4B_Release_Source_Admission::dynamic_source_status()['state']==='AWAITING_CURRENT_SOURCE_OBSERVATION','missing observation rejected');
} finally {
 foreach(glob($dir.'/*.json') as $f)unlink($f);
 rmdir($dir);rmdir(dirname($dir));rmdir(WP_CONTENT_DIR);
}
