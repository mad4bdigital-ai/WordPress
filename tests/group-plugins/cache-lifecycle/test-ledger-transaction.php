<?php
define('ABSPATH',__DIR__);define('ARRAY_A','ARRAY_A');define('DAY_IN_SECONDS',86400);define('HOUR_IN_SECONDS',3600);
function add_action(...$a){}function add_filter(...$a){}
function get_option($k,$d=false){return $k==='home'?'https://fixture.invalid':$d;}
function wp_parse_url($s,$component=-1){return parse_url($s,$component);}
function wp_generate_uuid4(){static $n=0;return 'fixture-'.++$n;}
function sanitize_key($s){return $s;}
function maybe_serialize($v){return serialize($v);}
function maybe_unserialize($v){return unserialize($v);}
function add_option(...$a){$GLOBALS['events'][]='init';}
function wp_cache_delete(...$a){$GLOBALS['events'][]='cache_delete';}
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
 public function get_var($sql){if($this->fault==='read')return null;if($this->fault==='reconnect'){$this->cid++;$this->tx=false;}return serialize($this->rows);}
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
