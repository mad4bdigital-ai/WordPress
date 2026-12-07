<?php
define('ABSPATH',__DIR__.'/');
$GLOBALS['settings']=['properties_channel_mode'=>'tour_only','visas_channel_mode'=>'disabled','custom_provider_setting'=>['enabled'=>true]];
$GLOBALS['authorized']=false;
$GLOBALS['writes']=0;
$GLOBALS['throw_on_write']=false;
$GLOBALS['fail_write']=false;
$GLOBALS['rewrite_on_write']=false;
$GLOBALS['lock_available']=true;
$GLOBALS['lock_held']=false;
$GLOBALS['cache_clears']=[];
$GLOBALS['option_cache']=null;
$GLOBALS['on_lock_acquired']=null;
$GLOBALS['lock_names']=[];
$GLOBALS['blog_id']=1;
class ServicePolicyTestDb {
 public string $prefix='wp_';
 public function prepare($query,...$args){return json_encode([$query,$args]);}
 public function get_var($prepared){
  [$sql,$args]=json_decode($prepared,true);
  if(str_contains($sql,'GET_LOCK')){
   $GLOBALS['lock_names'][]=$args[0];
   if(!$GLOBALS['lock_available']||$GLOBALS['lock_held'])return '0';
   $GLOBALS['lock_held']=true;
   if(is_callable($GLOBALS['on_lock_acquired']))($GLOBALS['on_lock_acquired'])();
   return '1';
  }
  if(str_contains($sql,'RELEASE_LOCK')){$GLOBALS['lock_held']=false;return '1';}
  throw new RuntimeException('unexpected sql');
 }
}
$GLOBALS['wpdb']=new ServicePolicyTestDb();
function wp_cache_delete($key,$group){$GLOBALS['cache_clears'][]=$group.':'.$key;if($group==='options')$GLOBALS['option_cache']=null;return true;}
function get_current_blog_id(){return $GLOBALS['blog_id'];}
function current_user_can($cap){return $cap==='manage_options'&&$GLOBALS['authorized'];}
function get_option($key,$default=[]){if($key!=='service-activation')return $default;if($GLOBALS['option_cache']===null)$GLOBALS['option_cache']=$GLOBALS['settings'];return $GLOBALS['option_cache'];}
function update_option($key,$value){if($GLOBALS['throw_on_write'])throw new RuntimeException('simulated write failure');if($GLOBALS['fail_write'])return false;if($key!=='service-activation')throw new RuntimeException('wrong option');if($GLOBALS['rewrite_on_write'])$value['properties_channel_mode']='disabled';$GLOBALS['settings']=$value;$GLOBALS['option_cache']=$value;$GLOBALS['writes']++;return true;}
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
check(($GLOBALS['settings']['visas_channel_mode']??null)==='disabled' && ($GLOBALS['settings']['custom_provider_setting']['enabled']??null)===true,'unrelated settings overwritten');

check(count(array_filter($GLOBALS['cache_clears'],static fn($v)=>$v==='options:service-activation'))>=2,'post-write cache not invalidated');

check(in_array('options:service-activation',$GLOBALS['cache_clears'],true)&&in_array('options:alloptions',$GLOBALS['cache_clears'],true)&&in_array('options:notoptions',$GLOBALS['cache_clears'],true),'stale option cache not invalidated');
$result=service_policy_apply('properties','disabled','disabled');
check($result['applied']&&!$result['changed']&&$GLOBALS['writes']===1,'idempotency');
$GLOBALS['fail_write']=true;
$failed=service_policy_apply('properties','tour_only','disabled');
check($failed['applied']===false&&$failed['reason']==='write_failed','false update_option result accepted');
check(!$GLOBALS['lock_held']&&$GLOBALS['writes']===1,'failed update_option leaked lock or wrote');
$GLOBALS['fail_write']=false;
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
// Emulate a second writer changing storage while this request waits for its lock.
$GLOBALS['settings']['properties_channel_mode']='tour_only';
$GLOBALS['option_cache']=['properties_channel_mode'=>'disabled'];
$GLOBALS['on_lock_acquired']=static function(){
 $GLOBALS['settings']['properties_channel_mode']='standalone_and_tour';
};
$stale=service_policy_apply('properties','disabled','tour_only');
check($stale['reason']==='stale_plan','stale cached precondition accepted');
check($GLOBALS['writes']===2,'stale cached precondition wrote');
check(!$GLOBALS['lock_held'],'stale-plan leaked lock');
$GLOBALS['on_lock_acquired']=null;
// An invalid JetEngine option payload must never be silently replaced.
$GLOBALS['settings']='malformed_option_payload';
$GLOBALS['option_cache']=null;
$invalid=service_policy_apply('properties','tour_only','disabled');
check($invalid['reason']==='invalid_storage','malformed option payload accepted');
$invalidNoop=service_policy_apply('properties','disabled','disabled');
check($invalidNoop['reason']==='invalid_storage','malformed option accepted as idempotent success');
check($GLOBALS['settings']==='malformed_option_payload','malformed option overwritten');
check(!$GLOBALS['lock_held'],'invalid storage leaked lock');
// The advisory lock must be scoped by blog and table prefix, not service name.
$GLOBALS['settings']=['properties_channel_mode'=>'disabled'];
$GLOBALS['option_cache']=null;
$GLOBALS['blog_id']=1;
$GLOBALS['wpdb']->prefix='wp_';
check(service_policy_apply('properties','disabled','disabled')['applied'],'baseline lock');
$baseLock=end($GLOBALS['lock_names']);
$GLOBALS['blog_id']=2;
check(service_policy_apply('properties','disabled','disabled')['applied'],'second blog lock');
$blogLock=end($GLOBALS['lock_names']);
$GLOBALS['blog_id']=1;
$GLOBALS['wpdb']->prefix='other_';
check(service_policy_apply('properties','disabled','disabled')['applied'],'alternate prefix lock');
$prefixLock=end($GLOBALS['lock_names']);
check(count(array_unique([$baseLock,$blogLock,$prefixLock]))===3,'lock identity collided across sites');
check(!$GLOBALS['lock_held'],'scoped lock leaked');
check(!$GLOBALS['lock_held'],'lock leaked');
echo "PASS guarded service apply, authorization, stale-plan rejection and readback\n";
