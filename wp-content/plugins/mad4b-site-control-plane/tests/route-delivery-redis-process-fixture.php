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
ck($wpdb->get_var('SELECT DATABASE()')==='resource_fixture'&&wp_using_ext_object_cache()&&defined('MAD4B_CI_REDIS_OBJECT_CACHE'),'isolated database and Redis fixture');
$phase=$argv[1]??'';
$c=MAD4B_Cache_Lifecycle_V1::class;
$url='https://fixture.invalid/tour/';$other='https://fixture.invalid/other/';
if($phase==='seed'){
 ck((int)$wpdb->get_var('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()')===0,'empty fixture database');
 make_db_current_silent('all');
 update_option('siteurl','https://fixture.invalid');update_option('home','https://fixture.invalid');
 add_option('fixture_neighbor',['keep'=>1],'','no');
 add_option('mad4b_cache_lifecycle_routes_v1',[],'','no');
 add_option('fixture_delivery_calls',0,'','no');
}
wp_installing(false);
require ABSPATH.'wp-content/plugins/mad4b-cache-lifecycle/includes/runtime.php';
require ABSPATH.'wp-content/plugins/mad4b-cache-lifecycle/includes/control.php';
$key=$c::key($url);$otherKey=$c::key($other);
$read=static fn()=>$c::read_route_ledger();
$raw=static fn()=>$wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name=%s",$c::OPTION));
$installHook=static function($throw=false)use($c){
 add_action('litespeed_purge_url',static function($url)use($c,$throw){
  $r=$c::read_route_ledger()[$c::key($url)]??[];
  ck(($r['delivery_state']??null)==='ENTERED'&&$c::ledger_connection(false)!==null,'provider observes durable entry outside transaction');
  update_option('fixture_delivery_calls',1+(int)get_option('fixture_delivery_calls'),false);
  if($throw)throw new RuntimeException('fixture uncertainty');
 });
};
ck(get_option('fixture_neighbor')===['keep'=>1],'unrelated option preserved');
switch($phase){
 case 'seed':
  ck($read()===[]&&get_option($c::OPTION)===[],'empty authoritative and cached ledger');
  break;
 case 'warm':
  $found=false;$v=wp_cache_get($c::OPTION,'options',false,$found);
  ck($found&&$v===serialize([]),'fresh process sees warm empty options cache');
  break;
 case 'enqueue':
  ck($c::queue_urls([$url])===[$url],'durable enqueue absent provider');
  ck($read()[$key]['delivery_state']==='READY'&&(int)get_option('fixture_delivery_calls')===0,'no provider invocation');
  // Simulate stale cached ledger after a missed cache invalidation; DB stays intact.
  wp_cache_set($c::OPTION,serialize([]),'options');
  ck(get_option($c::OPTION)===[]&&count($read())===1,'cached view deliberately stale');
  break;
 case 'first-recover':
  ck(get_option($c::OPTION)===[]&&$read()[$key]['delivery_state']==='READY','fresh process observes authoritative ready despite stale Redis');
  $installHook();$out=$c::recover_ready_delivery();
  ck($out['returned']===1&&$read()[$key]['delivery_state']==='HOOK_RETURNED','first delivery recovered');
  ck((int)get_option('fixture_delivery_calls')===1,'one provider callback');
  break;
 case 'verify':
  $installHook();$out=$c::recover_ready_delivery();
  ck($out['entered']===0&&(int)get_option('fixture_delivery_calls')===1,'completed hook not replayed');
  ck(get_option($c::OPTION)===$read()&&$raw()===serialize($read()),'redis and storage readback match');
  break;
 case 'uncertain':
  $installHook(true);
  ck($c::queue_urls([$other])===[$other]&&$read()[$otherKey]['delivery_state']==='UNCERTAIN','failed provider outcome recorded');
  ck((int)get_option('fixture_delivery_calls')===2,'one uncertain callback');
  break;
 case 'uncertain-verify':
  $installHook();$out=$c::recover_ready_delivery();
  ck($out['entered']===0&&$read()[$otherKey]['delivery_state']==='UNCERTAIN','uncertain revision not blindly replayed');
  ck((int)get_option('fixture_delivery_calls')===2,'no repeat side effect');
  break;
 case 'newer':
  $old=$read()[$otherKey]['revision'];$installHook();
  ck($c::queue_urls([$other],'new_change')===[$other],'independent new revision enqueued');
  ck($read()[$otherKey]['revision']!==$old&&$read()[$otherKey]['delivery_state']==='HOOK_RETURNED','new revision independently delivered');
  break;
 case 'final':
  ck((int)get_option('fixture_delivery_calls')===3&&count($read())===2,'exact callback count and scope');
  ck(get_option($c::OPTION)===$read()&&$raw()===serialize($read()),'independent final ledger match');
  $before=$raw();ck($wpdb->query('START TRANSACTION')!==false,'caller transaction started');
  ck($c::queue_urls([$url])===[]&&(string)$wpdb->get_var('SELECT @@in_transaction')==='1','native guard preserves caller transaction');
  $wpdb->query('ROLLBACK');ck($raw()===$before,'caller rollback preserves ledger');
  break;
 default: throw new RuntimeException('invalid phase');
}
echo "ROUTE_DELIVERY_PHASE=$phase PASS\n";
