<?php
/** Real WP core / MariaDB / fixture Redis. Synthetic records only. */
if(PHP_SAPI!=='cli'||__DIR__!=='/fixture-wp'||file_exists(__DIR__.'/wp-config.php')||!file_exists('/fixture-socket/db.sock')||defined('ABSPATH'))throw new RuntimeException('ISOLATED_FIXTURE_REQUIRED');
define('ABSPATH',__DIR__.'/');
define('DB_NAME','resource_fixture');define('DB_USER','root');define('DB_PASSWORD','');
define('DB_HOST','localhost:/fixture-socket/db.sock');define('DB_CHARSET','utf8mb4');define('DB_COLLATE','');
define('WP_INSTALLING',true);define('MAD4B_JE_ISOLATED_FIXTURE',true);define('WP_DEBUG',false);define('DISABLE_WP_CRON',true);
define('WP_HOME','http://fixture.invalid');define('WP_SITEURL','http://fixture.invalid');
$table_prefix='fixture_';$_SERVER['HTTP_HOST']='fixture.invalid';$_SERVER['REQUEST_URI']='/';$_SERVER['REQUEST_METHOD']='GET';$_SERVER['SERVER_PROTOCOL']='HTTP/1.1';
require ABSPATH.'wp-settings.php';require_once ABSPATH.'wp-admin/includes/upgrade.php';
global $wpdb;
function ck($ok,$name){if(!$ok)throw new RuntimeException($name);echo "PASS $name\n";}
ck($wpdb->get_var('SELECT DATABASE()')==='resource_fixture','isolated database');
require_once '/package/includes/class-mad4b-scp-object-cache-diagnostics.php';
require_once ABSPATH.'wp-content/plugins/mad4b-cache-lifecycle/includes/runtime.php';
$d=MAD4B_SCP_Object_Cache_Diagnostics::class;$c=MAD4B_Cache_Lifecycle_V1::class;
$phase=$argv[1]??'';
$unqualified=($argv[2]??'')==='native-absence-unqualified';
$id=101;$url='https://fixture.invalid/tour/';$key=$c::key($url);$object='object:post_meta:101';
if($phase==='seed'){
 make_db_current_silent('all');update_option('siteurl','https://fixture.invalid');update_option('home','https://fixture.invalid');
 wp_installing(false);
 ck(wp_using_ext_object_cache()&&class_exists('LiteSpeed\Object_Cache',false),'native LiteSpeed active');
 ck(wp_cache_set($id,['rate_title'=>['old']],'post_meta',120),'seed native key');
 ck(wp_cache_set(202,['unrelated'=>['warm']],'post_meta',120),'seed unrelated key');
 $rows=$c::build_route_intents([$url],'original_rate_title_cas');
 $rows[$object]=['state'=>'OBJECT_INVALIDATION_PENDING','post_id'=>$id,'revision'=>str_repeat('a',24),'updated'=>time(),'route_keys'=>[$key]];
 add_option($c::OPTION,$rows,'','no');
 return;
}
wp_installing(false);
if($phase==='warm'){
 $out=$d::observe_native_post_meta_absence($id);
 if($unqualified){
  $found=null;$value=wp_cache_get($id,'post_meta',true,$found);
  ck($found===true&&$value===['rate_title'=>['old']],'actual cross-request hit');
  ck($out['state']==='PROVIDER_MISS_SEMANTICS_UNQUALIFIED'&&!$out['backend_absence_observed']&&!empty($out['missing_observation_methods']),'missing provider semantics reported without false absence');
 }else ck($out['state']==='KEY_PRESENT'&&!$out['backend_absence_observed'],'native cross-request hit not absence');
 ck(wp_cache_delete($id,'post_meta')===true,'simulate completed deletion before acknowledgement');
 return;
}
if($phase==='absent'){
 $out=$d::observe_native_post_meta_absence($id);
 if($unqualified){
  $found=null;wp_cache_get($id,'post_meta',true,$found);
  ck($found===false,'actual native key absent');
  ck(!$out['backend_absence_observed']&&!$out['provider_receipt_verified'],'generic miss is not certified absence');
 }else ck($out['backend_absence_observed']&&!$out['provider_receipt_verified'],'native already absent key confirmed');
 // Leave durable event pending, simulating lost acknowledgement.
 return;
}
if($phase==='outage'){
 $out=$d::observe_native_post_meta_absence($id);
 ck(!$out['backend_absence_observed'],'real Redis outage not confirmed absence');
 $out=$c::recover_object_intents();
 ck($out['pending']===1&&$out['observed_absent']===0,'outage retains durable event');
 return;
}
if($phase==='recover'){
 $out=$c::recover_object_intents();
 if($unqualified)ck($out['native_absence_observed']===0&&$out['pending']===1&&$out['unconfirmed_absence']===1,'unqualified restored provider retains pending intent');
 else ck($out['native_absence_observed']===1&&$out['pending']===0,'native recovered absence closes lost acknowledgement');
 $found=null;$v=wp_cache_get(202,'post_meta',true,$found);
 ck($found&&$v===['unrelated'=>['warm']],'unrelated key preserved');
 return;
}
throw new RuntimeException('unexpected phase');
