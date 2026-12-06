<?php
define('ABSPATH',__DIR__.'/');
$GLOBALS['settings']=['properties_channel_mode'=>'tour_only'];
$GLOBALS['authorized']=false;
$GLOBALS['writes']=0;
$GLOBALS['throw_on_write']=false;
$GLOBALS['rewrite_on_write']=false;
$GLOBALS['lock_available']=true;
$GLOBALS['lock_held']=false;
$GLOBALS['cache_clears']=[];
class ServicePolicyTestDb {
 public string $prefix='wp_';
 public function prepare($query,...$args){return json_encode([$query,$args]);}
 public function get_var($prepared){
  [$sql,$args]=json_decode($prepared,true);
  if(str_contains($sql,'GET_LOCK')){
   if(!$GLOBALS['lock_available']||$GLOBALS['lock_held'])return '0';
   $GLOBALS['lock_held']=true;return '1';
  }
  if(str_contains($sql,'RELEASE_LOCK')){$GLOBALS['lock_held']=false;return '1';}
  throw new RuntimeException('unexpected sql');
 }
}
$GLOBALS['wpdb']=new ServicePolicyTestDb();
function wp_cache_delete($key,$group){$GLOBALS['cache_clears'][]=$group.':'.$key;return true;}
function current_user_can($cap){return $cap==='manage_options'&&$GLOBALS['authorized'];}
function get_option($key,$default=[]){return $key==='service-activation'?$GLOBALS['settings']:$default;}
function update_option($key,$value){if($GLOBALS['throw_on_write'])throw new RuntimeException('simulated write failure');if($key!=='service-activation')throw new RuntimeException('wrong option');if($GLOBALS['rewrite_on_write'])$value['properties_channel_mode']='tour_only';$GLOBALS['settings']=$value;$GLOBALS['writes']++;return true;}
require dirname(__DIR__).'/wp-content/plugins/mad4b-platform/modules/services/097-service-channel-policy.php';
function check($condition,$label){if(!$condition)throw new RuntimeException($label);}
check(service_policy_apply('properties','disabled','tour_only')['reason']==='forbidden','unauthorized write');
check($GLOBALS['writes']===0,'unauthorized mutation');
$GLOBALS['authorized']=true;
check(service_policy_apply('unknown','disabled','tour_only')['reason']==='unknown_service','unknown service');
check(service_policy_apply('properties','invalid','tour_only')['reason']==='invalid_mode','invalid mode');
check(service_policy_apply('properties','disabled','standalone_and_tour')['reason']==='stale_plan','stale plan');
check($GLOBALS['writes']===0,'precondition mutated');
$GLOBALS['lock_available']=false;
check(service_policy_apply('properties','disabled','tour_only')['reason']==='lock_unavailable','lock failure not closed');
$GLOBALS['lock_available']=true;
check(!$GLOBALS['lock_held']&&$GLOBALS['writes']===0,'lock failure mutated');
$result=service_policy_apply('properties','disabled','tour_only');
check($result['applied']&&$result['verified']&&$result['changed'],'apply readback');
check($GLOBALS['writes']===1&&service_channel_mode('properties')==='disabled','persisted value');
check(count(array_filter($GLOBALS['cache_clears'],static fn($v)=>$v==='options:service-activation'))>=2,'post-write cache not invalidated');

check(in_array('options:service-activation',$GLOBALS['cache_clears'],true)&&in_array('options:alloptions',$GLOBALS['cache_clears'],true)&&in_array('options:notoptions',$GLOBALS['cache_clears'],true),'stale option cache not invalidated');
$result=service_policy_apply('properties','disabled','disabled');
check($result['applied']&&!$result['changed']&&$GLOBALS['writes']===1,'idempotency');
$GLOBALS['throw_on_write']=true;
try{
 service_policy_apply('properties','tour_only','disabled');
 throw new RuntimeException('expected write exception not raised');
}catch(RuntimeException $e){if($e->getMessage()!=='simulated write failure')throw $e;}
check(!$GLOBALS['lock_held'],'lock not released on exception');
check($GLOBALS['writes']===1,'exception caused mutation');
$GLOBALS['throw_on_write']=false;
$GLOBALS['rewrite_on_write']=true;
$conflict=service_policy_apply('properties','disabled','disabled');
check($conflict['applied']&&!$conflict['changed'],'unchanged plan unexpectedly wrote');
$conflict=service_policy_apply('properties','tour_only','disabled');
check($conflict['applied']===false&&$conflict['reason']==='readback_mismatch','post-write rewrite not detected');
check(!$GLOBALS['lock_held'],'readback mismatch leaked lock');
$GLOBALS['rewrite_on_write']=false;
check(!$GLOBALS['lock_held'],'lock leaked');
echo "PASS guarded service apply, authorization, stale-plan rejection and readback\n";
