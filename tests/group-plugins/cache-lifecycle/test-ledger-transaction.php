<?php
define('ABSPATH',__DIR__);define('ARRAY_A','ARRAY_A');define('DAY_IN_SECONDS',86400);define('HOUR_IN_SECONDS',3600);
function add_action(...$a){}function add_filter(...$a){}
$GLOBALS['wp_object_cache']=new stdClass();
function wp_using_ext_object_cache(){return true;}
// Model a reviewed provider which can distinguish a first backend miss from
// subsequent request-local negative hits. This tests ordering, not vendor trust.
final class MAD4B_SCP_Object_Cache_Diagnostics {
 public static function observe_native_post_meta_absence(int $id):array {
  $first=($GLOBALS['fixture_native_reads']??0)===0;
  $found=null;$value=wp_cache_get($id,'post_meta',true,$found);
  return ['backend_absence_observed'=>$first&&$found===false&&$value===false&&!($GLOBALS['cache_miss_outage']??false)];
 }
}

function current_user_can($capability,...$args){return false;}
function get_option($k,$d=false){return $k==='home'?'https://fixture.invalid':$d;}
function wp_parse_url($s,$component=-1){return parse_url($s,$component);}
function wp_generate_uuid4(){static $n=0;return 'fixture-'.++$n;}
function sanitize_key($s){return $s;}
function maybe_serialize($v){return serialize($v);}
function maybe_unserialize($v){return unserialize($v);}
function add_option(...$a){$GLOBALS['events'][]='init';}
function wp_cache_delete(...$a){
 $GLOBALS['events'][]='cache_delete';
 if(($a[1]??null)==='post_meta'&&!($GLOBALS['object_delete_failure']??false)){
  $existed=isset($GLOBALS['object_cache'][$a[0]]);
  unset($GLOBALS['object_cache'][$a[0]]);
  if(isset($GLOBALS['during_object_delete']))($GLOBALS['during_object_delete'])();
  return $existed;
 }
 return false;
}
function wp_cache_get($id,$group,$force,&$found){if($group==='post_meta'&&isset($GLOBALS['fixture_native_reads']))++$GLOBALS['fixture_native_reads'];if($GLOBALS['cache_miss_outage']??false){$found=false;return false;}$found=isset($GLOBALS['object_cache'][$id]);return $found?$GLOBALS['object_cache'][$id]:false;}
function has_action($name){return $GLOBALS['provider']??true;}
function do_action($name,...$a){$GLOBALS['events'][]=$name;if(isset($GLOBALS['during_hook']))($GLOBALS['during_hook'])();}
final class FixtureDB {
 public $options='fixture_options',$last_error='',$tx=false,$ac=true,$cid=1,$fault='',$rows=[],$pending=null;
 public function get_row($sql,$mode){return ['cid'=>$this->cid,'tx'=>(int)$this->tx,'ac'=>(int)$this->ac];}
 public function query($sql){
  $GLOBALS['events'][]=$sql;
  if($sql==='START TRANSACTION'){if($this->fault==='begin')return false;$this->tx=true;return 0;}
  if($sql==='ROLLBACK'){$this->pending=null;$this->tx=false;return 0;}
  if($sql==='COMMIT'){if($this->fault==='commit')return false;$this->rows=$this->pending;$this->pending=null;$this->tx=false;return 0;}
  throw new RuntimeException($sql);
 }
 public function prepare($sql,...$args){return $sql;}
 public function get_var($sql){if(str_contains($sql,'GET_LOCK(')||str_contains($sql,'RELEASE_LOCK('))return '1';if($this->fault==='read')return null;if($this->fault==='reconnect'){$this->cid++;$this->tx=false;}return serialize($this->rows);}
 public function update(...$a){if($this->fault==='write')return false;if($this->fault==='zero')return 0;$this->pending=unserialize($a[1]['option_value']);return 1;}
}
$root=dirname(__DIR__,3).'/wp-content/plugins/mad4b-cache-lifecycle';
require $root.'/includes/runtime.php';require $root.'/includes/control.php';
$c=MAD4B_Cache_Lifecycle_V1::class;$ack=new ReflectionMethod(MAD4B_Cache_Lifecycle_Control_V1::class,'ack');
function ck($v,$name){if(!$v)throw new RuntimeException($name);echo "PASS $name\n";}
function reset_db($fault=''){$GLOBALS['wpdb']=new FixtureDB();$GLOBALS['wpdb']->fault=$fault;$GLOBALS['events']=[];$GLOBALS['provider']=true;unset($GLOBALS['during_hook']);}
$url='https://fixture.invalid/tour/';$key=$c::key($url);
reset_db();$wpdb->tx=true;
ck($c::queue_urls([$url])===[]&&$events===[]&&$wpdb->tx,'caller transaction untouched');
ck(!$ack->invoke(null,$key,'r','VERIFIED',[])&&$events===[]&&$wpdb->tx,'ack respects caller transaction');
reset_db();$wpdb->ac=false;ck($c::queue_urls([$url])===[]&&$events===[],'autocommit disabled rejected');
foreach(['begin','read','write','zero','commit','reconnect'] as $fault){
 reset_db($fault);ck($c::queue_urls([$url])===[]&&!in_array('litespeed_purge_url',$events)&&!in_array('cache_delete',$events)&&$wpdb->rows===[],'enqueue failure '.$fault);
 if($fault==='reconnect')ck(!in_array('ROLLBACK',$events),'no rollback on replacement connection');
}
reset_db();ck($c::queue_urls([$url,$url])===[$url]&&$events===['init','START TRANSACTION','COMMIT','cache_delete','START TRANSACTION','COMMIT','cache_delete','litespeed_purge_url','START TRANSACTION','COMMIT','cache_delete'],'one purge after confirmed commit');
reset_db();
ck($c::queue_urls([$url],'page_dependency_origin')===[$url]&&$wpdb->rows[$key]['delivery_state']==='READY'&&!in_array('litespeed_purge_url',$events),'page dependency intent persists without CLI hook delivery');
$events=[];$out=$c::recover_ready_delivery();
ck($out['entered']===0&&$wpdb->rows[$key]['delivery_state']==='READY'&&!in_array('litespeed_purge_url',$events),'CLI recovery cannot consume web-only intent');
ck($c::deliver_page_dependency_web()['state']==='WEB_DELIVERY_UNAVAILABLE','CLI does not impersonate web request');
reset_db();
$id=str_repeat('a',24);$next=str_repeat('b',24);$other=str_repeat('c',24);
$first=$c::queue_renderer_origin($url,null,$id);
ck($first['state']==='QUEUED'&&$first['route']===$wpdb->rows[$key]&&$first['route']['revision']===$id,'renderer CAS creates caller prepared revision');
$rev=$first['route']['revision'];$events=[];
ck($c::queue_renderer_origin($url,null,$id)['state']==='REPLAYED'&&$wpdb->rows[$key]===$first['route']&&!in_array('litespeed_purge_url',$events),'lost commit response replays same durable intent');
ck($c::queue_renderer_origin($url,null,$next)['state']==='REVISION_CONFLICT'&&$wpdb->rows[$key]['revision']===$rev&&!in_array('litespeed_purge_url',$events),'second absent observation cannot replace first committed revision');
foreach(['READY','ENTERED','UNCERTAIN','UNKNOWN'] as $delivery){
 $wpdb->rows[$key]['delivery_state']=$delivery;$before=$wpdb->rows;
 ck($c::queue_renderer_origin($url,$rev,$next)['state']==='ACTIVE_OR_UNKNOWN_INTENT'&&$wpdb->rows===$before,'renderer cannot overwrite '.$delivery);
 ck($c::queue_renderer_origin($url,null,$id)['state']==='REPLAYED'&&$wpdb->rows===$before,'same intent readback preserves '.$delivery);
}
$wpdb->rows[$key]['delivery_state']='HOOK_RETURNED';
ck($c::queue_renderer_origin($url,null,$id)['state']==='REPLAYED','completed intent replay cannot create next generation');
$second=$c::queue_renderer_origin($url,$rev,$next);
ck($second['state']==='QUEUED'&&$second['route']['revision']===$next&&$wpdb->rows[$key]===$second['route'],'exact returned revision permits new renderer phase');
ck($c::queue_renderer_origin($url,null,$id)['state']==='REVISION_CONFLICT','superseded replay cannot replace next phase');
ck($c::queue_renderer_origin($url,$rev,$other)['state']==='REVISION_CONFLICT','stale completed revision cannot overwrite next phase');
ck($c::queue_renderer_origin('https://foreign.invalid/tour/',null,$id)['state']==='INVALID_INTENT','renderer CAS rejects foreign URL');
ck($c::queue_renderer_origin($url,'bad',$id)['state']==='INVALID_INTENT','renderer CAS rejects malformed expected revision');
ck($c::queue_renderer_origin($url,$id,$id)['state']==='INVALID_INTENT','renderer CAS rejects reuse of predecessor');
reset_db('commit');
ck($c::queue_renderer_origin($url,null,$id)['state']==='LEDGER_UNCONFIRMED'&&$wpdb->rows===[]&&!in_array('litespeed_purge_url',$events),'renderer CAS commit failure never authorizes delivery');
$wpdb->fault='';
ck($c::queue_renderer_origin($url,null,$id)['state']==='QUEUED'&&$wpdb->rows[$key]['revision']===$id,'failed commit can retry exact prepared identity');
reset_db();$wpdb->tx=true;
ck($c::queue_renderer_origin($url,null,$id)['state']==='LEDGER_UNAVAILABLE'&&$events===[],'renderer CAS preserves external transaction');

reset_db();$c::queue_urls([$url]);
$revision=$wpdb->rows[$key]['revision'];
$events=[];ck(!$ack->invoke(null,$key,'stale','VERIFIED',[])&&$events===['START TRANSACTION','ROLLBACK'],'stale ack rolls back without effects');
$events=[];$wpdb->fault='commit';ck(!$ack->invoke(null,$key,$revision,'VERIFIED',[])&&$wpdb->rows[$key]['state']==='PENDING_INVALIDATION'&&!in_array('cache_delete',$events),'failed ack commit not confirmed');
$events=[];$wpdb->fault='';ck($ack->invoke(null,$key,$revision,'VERIFIED',[])&&$wpdb->rows[$key]['state']==='VERIFIED'&&$events===['START TRANSACTION','COMMIT','cache_delete'],'ack uses same transaction owner without purge');
reset_db();$provider=false;
ck($c::queue_urls([$url])===[$url]&&$wpdb->rows[$key]['delivery_state']==='READY'&&!in_array('litespeed_purge_url',$events),'missing provider leaves durable first delivery');
$revision=$wpdb->rows[$key]['revision'];
ck(MAD4B_Cache_Lifecycle_Control_V1::select_due($wpdb->rows,time())===[]&&!$ack->invoke(null,$key,$revision,'VERIFIED',[]),'not entered is not prematurely verified');
$provider=true;$events=[];$out=$c::recover_ready_delivery();
ck($out['returned']===1&&$wpdb->rows[$key]['delivery_state']==='HOOK_RETURNED'&&count(array_keys($events,'litespeed_purge_url',true))===1,'recover first delivery from authoritative ledger');
$events=[];$out=$c::recover_ready_delivery();
ck($out['entered']===0&&!in_array('litespeed_purge_url',$events),'returned hook never repeated');
reset_db();$during_hook=static function(){throw new RuntimeException('fixture hook failure');};
$c::queue_urls([$url]);
ck($wpdb->rows[$key]['delivery_state']==='UNCERTAIN','hook exception recorded without retry');
$events=[];$c::recover_ready_delivery();ck(!in_array('litespeed_purge_url',$events),'uncertain hook never blindly repeated');
reset_db();$during_hook=static function(){$GLOBALS['wpdb']->fault='commit';};
$c::queue_urls([$url]);ck($wpdb->rows[$key]['delivery_state']==='ENTERED','lost completion retains entered state');
$wpdb->fault='';$events=[];$c::recover_ready_delivery();ck(!in_array('litespeed_purge_url',$events),'entered state requires independent observation not replay');
reset_db();$provider=false;$c::queue_urls([$url]);unset($wpdb->rows[$key]['delivery_state']);
$provider=true;$events=[];$c::recover_ready_delivery();ck(!in_array('litespeed_purge_url',$events),'legacy pending not assumed unentered');
reset_db();$provider=false;$urls=[];for($i=0;$i<5;$i++)$urls[]='https://fixture.invalid/tour-'.$i.'/';
$c::queue_urls($urls);$provider=true;$events=[];$out=$c::recover_ready_delivery();
ck($out['returned']===3&&count(array_filter($wpdb->rows,static fn($r)=>$r['delivery_state']==='READY'))===2,'bounded recovery preserves remaining backlog');
reset_db();$during_hook=static function()use($c){
 unset($GLOBALS['during_hook']);
 $out=$c::recover_ready_delivery();
 ck($out['entered']===0,'competing recovery cannot reclaim entered revision');
};
$c::queue_urls([$url]);
ck(count(array_keys($events,'litespeed_purge_url',true))===1,'reentrant delivery does not duplicate provider call');
reset_db();$during_hook=static function()use($c,$url){
 unset($GLOBALS['during_hook']);$GLOBALS['provider']=false;
 $c::queue_urls([$url],'newer_change');
};
$c::queue_urls([$url]);
ck($wpdb->rows[$key]['delivery_state']==='READY'&&$wpdb->rows[$key]['reason']==='newer_change','stale completion cannot overwrite newer revision');
$provider=true;$events=[];$out=$c::recover_ready_delivery();
ck($out['returned']===1&&$wpdb->rows[$key]['reason']==='newer_change','new revision independently delivered');
reset_db();$wpdb->tx=true;
ck(MAD4B_Cache_Lifecycle_Control_V1::drain()['state']==='LEDGER_UNAVAILABLE'&&$events===[],'verification does not enter caller transaction');

reset_db();
$objectKey='object:post_meta:101';
$object=['state'=>'OBJECT_INVALIDATION_PENDING','post_id'=>101,'revision'=>str_repeat('a',24),'updated'=>time()];
$wpdb->rows[$objectKey]=$object;
$GLOBALS['object_cache']=[101=>'old',202=>'unrelated'];
$GLOBALS['object_delete_failure']=true;
$provider=false;
$c::queue_urls([$url],'newer_page');
ck($wpdb->rows[$objectKey]===$object,'new route revision preserves pending object intent');
$provider=true;$events=[];$out=$c::recover_ready_delivery();
ck($out['object_cache_observation']['failed']===1&&$out['object_cache_observation']['pending']===1&&$out['entered']===0&&!in_array('litespeed_purge_url',$events),'failed object eviction retains intent and prevents route delivery');
$GLOBALS['object_delete_failure']=false;
$GLOBALS['during_object_delete']=static function()use($objectKey){$GLOBALS['wpdb']->rows[$objectKey]['revision']=str_repeat('b',24);};
$out=$c::recover_ready_delivery();
ck($out['object_cache_observation']['pending']===1&&$wpdb->rows[$objectKey]['revision']===str_repeat('b',24)&&$out['entered']===0,'stale object acknowledgement preserves newer resource revision');
unset($GLOBALS['during_object_delete']);
$GLOBALS['object_cache'][101]='newer stale';
$out=$c::recover_ready_delivery();
ck($out['object_cache_observation']['observed_absent']===1&&$out['object_cache_observation']['pending']===0&&$out['returned']===1&&$GLOBALS['object_cache'][202]==='unrelated','recovery removes only targeted key and then delivers route');
$out=$c::recover_ready_delivery();
ck($out['object_cache_observation']['observed_absent']===0&&$out['entered']===0,'completed object and route intents not replayed');

reset_db();
$object['route_keys']=[$key];
$wpdb->rows[$objectKey]=$object;
$GLOBALS['object_cache']=[101=>'old',202=>'unrelated'];
$GLOBALS['object_delete_failure']=true;
$other='https://fixture.invalid/unrelated/';
$otherKey=$c::key($other);
$provider=false;$c::queue_urls([$url,$other]);
$provider=true;$out=$c::recover_ready_delivery();
ck($out['returned']===1&&$wpdb->rows[$otherKey]['delivery_state']==='HOOK_RETURNED'&&$wpdb->rows[$key]['delivery_state']==='READY','scoped object hold allows unrelated route delivery');
$GLOBALS['cache_miss_outage']=true;
$out=$c::recover_ready_delivery();
ck($out['object_cache_observation']['unconfirmed_absence']===1&&isset($wpdb->rows[$objectKey])&&$out['entered']===0,'outage-like cache miss cannot acknowledge object intent');
$GLOBALS['cache_miss_outage']=false;$GLOBALS['object_delete_failure']=false;
$out=$c::recover_ready_delivery();
ck($out['returned']===1&&$out['object_cache_observation']['observed_absent']===1&&$GLOBALS['object_cache'][202]==='unrelated','scoped recovery releases affected route only after deletion');
reset_db();$object['route_keys']=['malformed'];$wpdb->rows[$objectKey]=$object;
$GLOBALS['object_cache']=[101=>'present',202=>'unrelated'];
$GLOBALS['object_delete_failure']=true;$provider=false;$c::queue_urls([$url,$other]);$provider=true;
$out=$c::recover_ready_delivery();
ck($out['entered']===0&&$out['object_cache_observation']['pending']===1,'unknown scope preserves conservative site hold');

reset_db();$object['route_keys']=[$key];$wpdb->rows[$objectKey]=$object;
$GLOBALS['object_cache']=[202=>'unrelated'];$GLOBALS['object_delete_failure']=false;
$GLOBALS['fixture_native_reads']=0;$GLOBALS['cache_miss_outage']=false;
$out=$c::recover_object_intents();
ck($GLOBALS['fixture_native_reads']===1&&$out['native_absence_observed']===1&&$out['pending']===0,'qualified observer owns first forced read after prior deletion');
reset_db();$wpdb->rows[$objectKey]=$object;$GLOBALS['fixture_native_reads']=0;
$GLOBALS['cache_miss_outage']=true;
$out=$c::recover_object_intents();
ck($GLOBALS['fixture_native_reads']===1&&$out['native_absence_observed']===0&&$out['pending']===1,'native outage still retains intent');
reset_db();$wpdb->rows[$objectKey]=$object;$GLOBALS['fixture_native_reads']=0;
$GLOBALS['object_cache']=[101=>'present',202=>'unrelated'];
$out=$c::recover_object_intents();
ck($GLOBALS['fixture_native_reads']===1&&$out['pending']===1&&isset($wpdb->rows[$objectKey])&&!isset($GLOBALS['object_cache'][101]),
 'a true delete followed by an unavailable backend still retains the intent');
$GLOBALS['cache_miss_outage']=false;
reset_db();$wpdb->rows[$objectKey]=$object;$GLOBALS['fixture_native_reads']=0;
$GLOBALS['object_cache']=[101=>'present',202=>'unrelated'];$GLOBALS['object_delete_failure']=true;
$out=$c::recover_object_intents();
ck($GLOBALS['fixture_native_reads']===1&&$out['native_absence_observed']===0&&$out['pending']===1&&$GLOBALS['object_cache'][202]==='unrelated','native present key prevents acknowledgement');

/* Actual native drain: deterministic HTTP observations and the existing CAS ledger. */
function update_option($key,$value,...$args){$GLOBALS['fixture_saved_options'][$key]=$value;return true;}
function wp_remote_get($url,$args){$GLOBALS['fixture_http_requests'][]=[$url,$args];return $GLOBALS['fixture_http_response'];}
function is_wp_error($r){return $r instanceof FixtureHttpError;}
final class FixtureHttpError { public function get_error_code(){return 'http_request_failed';} }
function wp_remote_retrieve_response_code($r){return $r['code'];}
function wp_remote_retrieve_header($r,$key){return $r['headers'][$key]??'';}
reset_db();$c::queue_urls([$url]);$events=[];$fixture_http_requests=[];
$fixture_http_response=new FixtureHttpError();
$out=MAD4B_Cache_Lifecycle_Control_V1::drain();
ck($out['transport_retry']===1&&$out['verified']===0&&$wpdb->rows[$key]['state']==='TRANSPORT_RETRY'&&$wpdb->rows[$key]['proof']['http']===0&&$wpdb->rows[$key]['proof']['transport_error_code']==='http_request_failed','actual drain retains transport failure as unverified');
ck($fixture_http_requests[0][1]['timeout']===3&&!in_array('litespeed_purge_url',$events),'first verification preserves bounded timeout and never repurges');
$fixture_http_requests=[];$out=MAD4B_Cache_Lifecycle_Control_V1::drain();
ck($out['checked']===0&&$fixture_http_requests===[],'transport backoff preserved');
$wpdb->rows[$key]['retry_after']=time()-1;
$fixture_http_response=['code'=>200,'headers'=>['x-mad4b-content-revision'=>'incorrect','cache-control'=>'public']];
$out=MAD4B_Cache_Lifecycle_Control_V1::drain();
ck($fixture_http_requests[0][1]['timeout']===6&&$out['failed']===1&&$wpdb->rows[$key]['state']==='VERIFY_FAILED','adaptive retry still rejects wrong revision');
$wpdb->rows[$key]['retry_after']=time()-1;$fixture_http_requests=[];
$fixture_http_response=['code'=>200,'headers'=>['x-mad4b-content-revision'=>$wpdb->rows[$key]['revision'],'cache-control'=>'public']];
$out=MAD4B_Cache_Lifecycle_Control_V1::drain();
ck($out['verified']===1&&$wpdb->rows[$key]['state']==='VERIFIED'&&!in_array('litespeed_purge_url',$events),'only matching response confirms revision');
