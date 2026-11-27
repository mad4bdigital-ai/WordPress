<?php
// Fixture only; never load live WordPress configuration.
define('ABSPATH', __DIR__.'/');
define('WP_CONTENT_DIR', sys_get_temp_dir().'/mad4b-source-ui-fixture-'.getmypid());
function add_action(...$args){}
function get_option($key,$default=[]){return $GLOBALS['request'];}
function current_user_can($cap){return $cap==='manage_options' && ($GLOBALS['allowed']??true);}
function register_rest_route($ns,$path,$args){$GLOBALS['route']=[$ns,$path,$args];}
class WP_Error {public $code;public function __construct($code,...$args){$this->code=$code;}}
function is_wp_error($x){return $x instanceof WP_Error;}
class FixtureRequest {
 function __construct(private $method='GET',private $query=[],private $body=''){}
 function get_method(){return $this->method;}function get_query_params(){return $this->query;}
 function get_body(){return $this->body;}
}
class FixtureResponse {public $headers=[];function __construct(public $data){} function header($key,$value){$this->headers[$key]=$value;}}
function rest_ensure_response($data){return new FixtureResponse($data);}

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
require dirname(__DIR__,2).'/wp-content/mu-plugins/532-mad4b-release-source-admission.php';
$sha=str_repeat('a',40);
$req=$GLOBALS['request'];ksort($req,SORT_STRING);
$obs=['contract'=>'mad4b.host-source-observation.v1','request_sha'=>hash('sha256',json_encode($req,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE)."\n"),'source_kind'=>'local_integration','source_reference'=>'fix/fixture','current_head'=>$sha,'report_current'=>true,'observed_at'=>time(),'observation_only'=>true,'authorizing'=>false];
$status=['status'=>'NEEDS_RECONCILIATION','source_sha'=>$sha,'processed_at'=>time(),'conflicts'=>22,'signed'=>false];
function write_fixture($dir,$obs,$status){file_put_contents($dir.'/source-observation.json',json_encode($obs));file_put_contents($dir.'/status.json',json_encode($status));}
try {
 $catalog=['contract'=>'mad4b.local-source-branch-catalog.v1','observation_only'=>true,'authorizing'=>false,'observed_at'=>time(),'branches'=>[['reference'=>'fix/actual','head'=>$sha]]];
 check_fixture(count(MAD4B_Release_Source_Admission::validate_branch_catalog($catalog,time())['branches'])===1,'catalog exact branch');
 $oldCatalog=$catalog;$oldCatalog['observed_at']=time()-700;
 check_fixture(MAD4B_Release_Source_Admission::validate_branch_catalog($oldCatalog,time())['branches']===[],'catalog expired');
 $badCatalog=$catalog;$badCatalog['branches'][0]['reference']='fix/../bad';
 check_fixture(MAD4B_Release_Source_Admission::validate_branch_catalog($badCatalog,time())['branches']===[],'catalog unsafe reference');
 $badCatalog=$catalog;$badCatalog['branches'][]=$badCatalog['branches'][0];
 check_fixture(MAD4B_Release_Source_Admission::validate_branch_catalog($badCatalog,time())['branches']===[],'catalog duplicate rejected');
 $component=['contract'=>'mad4b.source-component-review.v1','observation_only'=>true,'authorizing'=>false,'commit'=>$sha,'request_sha'=>$obs['request_sha'],'observed_at'=>time(),'components'=>['mu'=>2,'plugin/includes'=>3],'total'=>5,'reconciliation_plan_sha256'=>str_repeat('b',64)];
 $validate=function($row,$head=null,$total=5,$plan=null)use($req,$sha){return MAD4B_Release_Source_Admission::validate_component_observation($row,'reconciliation',$req,$head??$sha,time(),$total,$plan??str_repeat('b',64));};
 check_fixture($validate($component)['total']===5,'component counts exact');
 check_fixture($validate($component,str_repeat('c',40))['components']===[],'old component commit rejected');
 check_fixture($validate($component,null,6)['components']===[],'component total mismatch rejected');
 check_fixture($validate($component,null,5,str_repeat('d',64))['components']===[],'component plan mismatch rejected');
 $bad=$component;$bad['components']['mu']=1;
 check_fixture($validate($bad)['components']===[],'component sum mismatch rejected');
 $bad=$component;$bad['observed_at']=time()-1900;
 check_fixture($validate($bad)['components']===[],'expired components rejected');
 $inc=['contract'=>'mad4b.incremental-source-review.v1','observation_only'=>true,'authorizing'=>false,'commit'=>$sha,'request_sha'=>$obs['request_sha'],'observed_at'=>time(),'source_reference'=>'fix/fixture','full_preflight_required'=>true,'affected_components'=>[],'affected_logical_paths'=>0,'blobs_hashed'=>0,'blobs_reused'=>2600,'bytes_hashed'=>0,'cache_state'=>'RESTORED'];
 check_fixture(MAD4B_Release_Source_Admission::validate_component_observation($inc,'incremental',$req,$sha,time())['blobs_reused']===2600,'incremental cache observation');
 write_fixture($dir,$obs,$status);
 $history=$status;$history['authorizing']=false;$history['request_sha']=$obs['request_sha'];
 $history_view=MAD4B_Release_Source_Admission::last_report_observation($history,$GLOBALS['request'],time());
 check_fixture($history_view['conflicts']===22&&$history_view['authorizing']===false,'last report is advisory only');
 $history['request_sha']=str_repeat('0',64);
 check_fixture(MAD4B_Release_Source_Admission::last_report_observation($history,$GLOBALS['request'],time())===null,'wrong request history rejected');
 $history['request_sha']=$obs['request_sha'];$history['authorizing']=true;
 check_fixture(MAD4B_Release_Source_Admission::last_report_observation($history,$GLOBALS['request'],time())===null,'authorizing history rejected');
 $r=MAD4B_Release_Source_Admission::dynamic_source_status();
 check_fixture($r['state']==='CURRENT_SOURCE_REPORT'&&$r['conflicts']===22&&!$r['signed_current_preflight'],'current report shows exact count, no signed qualification');
 MAD4B_Release_Source_Admission::register_read_route();
 check_fixture($GLOBALS['route'][0]==='mad4b-source-preflight/v1'&&$GLOBALS['route'][2]['methods']==='GET','read-only REST registration');
 $response=MAD4B_Release_Source_Admission::rest_status(new FixtureRequest());
 check_fixture($response instanceof FixtureResponse&&$response->data===MAD4B_Release_Source_Admission::presentation_status(),'REST shares presentation contract');
 check_fixture($response->headers['Cache-Control']==='private, no-store, max-age=0','REST response private no store');
 $GLOBALS['allowed']=false;
 check_fixture(MAD4B_Release_Source_Admission::rest_status(new FixtureRequest())->code==='mad4b_source_preflight_admin_required','REST original admin permission enforced');
 $GLOBALS['allowed']=true;
 check_fixture(MAD4B_Release_Source_Admission::rest_status(new FixtureRequest('POST'))->code==='mad4b_source_status_read_only','REST POST rejected');
 check_fixture(MAD4B_Release_Source_Admission::rest_status(new FixtureRequest('GET',['target'=>'other']))->code==='mad4b_source_status_read_only','REST target override rejected');
 check_fixture(MAD4B_Release_Source_Admission::rest_status(new FixtureRequest('GET',[],'{}'))->code==='mad4b_source_status_read_only','REST body rejected');
 check_fixture(MAD4B_Release_Source_Admission::rest_status(new FixtureRequest('GET',['_wpnonce'=>'fixture'])) instanceof FixtureResponse,'REST transport parameter accepted');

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
