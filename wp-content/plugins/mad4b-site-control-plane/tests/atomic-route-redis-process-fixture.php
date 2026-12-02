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

$phase=$argv[1]??'';$c=MAD4B_Cache_Lifecycle_V1::class;
$url='https://fixture.invalid/atomic-tour/';$field='_fixture_vehicle_reference';
$before=['hiace'=>1400,'luxury_7_seats'=>1600,'limousine'=>1300,'coaster'=>2600,'bus'=>4650];
$after=$before;[$after['hiace'],$after['luxury_7_seats']]=[$after['luxury_7_seats'],$after['hiace']];
if($phase==='seed'){
 ck((int)$wpdb->get_var('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()')===0,'empty fixture database');
 make_db_current_silent('all');update_option('siteurl','https://fixture.invalid');update_option('home','https://fixture.invalid');
 add_option('mad4b_cache_lifecycle_routes_v1',[],'','no');
 add_option('fixture_delivery_calls',0,'','no');
 register_post_type('fixture_transport',['public'=>false]);
 $id=wp_insert_post(['post_type'=>'fixture_transport','post_status'=>'draft','post_title'=>'Atomic fixture'],true);
 ck(is_int($id)&&$id>0,'synthetic post created');
 $mid=add_post_meta($id,$field,$before,true);ck(is_int($mid)&&$mid>0,'synthetic array created');
 add_option('fixture_atomic_ids',[$id,$mid],'','no');
}
wp_installing(false);
require ABSPATH.'wp-content/plugins/mad4b-cache-lifecycle/includes/runtime.php';
foreach(['database-topology','database-transaction-guard','resource-constraint-set','schema'] as $n)
 require_once '/package/includes/class-mad4b-scp-'.$n.'.php';
$guard=MAD4B_SCP_Database_Transaction_Guard::class;
if($phase==='seed'){
 $installed=MAD4B_SCP_Schema::install_or_upgrade();
 if(is_wp_error($installed))throw new RuntimeException('fixture schema install: '.$installed->get_error_code().': '.$installed->get_error_message());
 ck($installed===true,'original governance schema installed in fixture');
}

[$id,$mid]=get_option('fixture_atomic_ids');
$key=$c::key($url);
$observer=new wpdb(DB_USER,DB_PASSWORD,DB_NAME,DB_HOST);
$headName='mad4b_cache_resource_generation_v1_post_meta_'.$id;
$head=static function($db)use($wpdb,$headName){
 return $db->get_row($db->prepare("SELECT option_name,option_value,autoload FROM {$wpdb->options} WHERE option_name=%s",$headName),ARRAY_A);
};
$state=static function($db)use($wpdb,$c,$mid,$head){
 $v=$db->get_var($db->prepare("SELECT meta_value FROM {$wpdb->postmeta} WHERE meta_id=%d",$mid));
 $r=$db->get_var($db->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name=%s",$c::OPTION));
 return [$v,$r,$head($db)];
};
$read=static fn()=>$c::read_route_ledger();
$hook=static function()use($c,$url,$key){
 add_action('litespeed_purge_url',static function($target)use($c,$url,$key){
  ck($target===$url&&$c::read_route_ledger()[$key]['delivery_state']==='ENTERED'&&$c::ledger_connection(false)!==null,'synthetic provider sees committed intent outside transaction');
  update_option('fixture_delivery_calls',1+(int)get_option('fixture_delivery_calls'),false);
 });
};
$exchange=static function($from,$to,$fault='')use($wpdb,$observer,$state,$c,$id,$mid,$field,$url,$key,$guard,$head){
 // Fixture-only SQL, fixed synthetic row and known fixture database. No runtime write adapter.
 $original=$state($observer);
 $intent=$c::build_route_intents([$url],'original_rate_title_cas');
 ck(count($intent)===1&&$intent[$key]['delivery_state']==='READY'&&$state($observer)===$original,'shared builder has no persistent effect');
 $physical=MAD4B_SCP_Schema::wordpress_typed_storage_status();
 ck($physical['ready']&&!$physical['authorizing']&&count($physical['tables'])===2,'original schema observes exact native storage');
 $lease=$guard::begin('fixture_atomic_route',['outbox'],true);
 if(is_wp_error($lease))throw new RuntimeException($lease->get_error_code().':'.$lease->get_error_message());
 ck(is_array($lease)&&$lease['connection_fingerprint']===$physical['connection_fingerprint'],'original transaction guard owns fixture transaction on observed writer');
 $obs=$guard::observe_owned_transaction($lease);
 ck(is_array($obs)&&$obs['owned_transaction_active']&&!$obs['authorizing'],'original owned transaction observed');
 $wrong=$lease;$wrong['connection_fingerprint']=str_repeat('0',64);
 ck(is_wp_error($guard::observe_owned_transaction($wrong)),'altered lease rejected');

 try{
  $headBefore=$c::capture_owned_resource_generation($lease,$id);
  ck(is_array($headBefore),'locked generation preimage captured before source');
  $n=$wpdb->query($wpdb->prepare("UPDATE {$wpdb->postmeta} SET meta_value=%s WHERE meta_id=%d AND post_id=%d AND BINARY meta_key=BINARY %s AND BINARY meta_value=BINARY %s",serialize($to),$mid,$id,$field,serialize($from)));
  if($n!==1)throw new RuntimeException('fixture exact preimage mismatch');
  if($fault==='content')throw new RuntimeException('injected fixture content failure');
  $rows=maybe_unserialize($original[1]);
  $next=array_replace($rows,$intent);
  ck($c::persist_owned_route_intents($lease,$intent,$id,$headBefore),'original cache participant persists intent');
  $pendingHead=$head($wpdb);
  ck(is_array($pendingHead)&&$pendingHead['autoload']==='no'&&preg_match('/^[a-f0-9]{64}$/D',$pendingHead['option_value'])&&$pendingHead!==$original[2],'indexed resource generation changes inside source transaction');
  ck($c::observe_resource_generation($id)['state']==='HEAD_UNAVAILABLE','advisory head read never consumes caller transaction');
  ck($state($observer)===$original,'independent connection sees neither uncommitted change');
  if($fault==='ledger')throw new RuntimeException('injected fixture ledger failure');
  ck(MAD4B_SCP_Schema::wordpress_typed_storage_status()['observation_sha256']===$physical['observation_sha256'],'native storage evidence remains stable before commit');
  $obs=$guard::observe_owned_transaction($lease);
 ck(is_array($obs)&&$obs['connection_fingerprint']===$lease['connection_fingerprint'],'original writer and transaction still bound');
 ck($guard::commit($lease)===true,'original guard commits both fixture state changes');
 ck(is_wp_error($guard::observe_owned_transaction($lease)),'completed lease cannot be observed as active');
  $actual=$state($observer);$committedRows=maybe_unserialize($actual[1]);
  $object=$committedRows['object:post_meta:'.$id]??[];
  ck($actual[0]===serialize($to)&&$committedRows[$key]===$next[$key]&&($object['state']??null)==='OBJECT_INVALIDATION_PENDING'&&$object['post_id']===$id&&$object['route_keys']===[$key]&&$actual[2]===$pendingHead,'independent connection observes source route object intents and generation');
  $e=$c::observe_resource_generation($id);
  ck($e['generation']===$actual[2]['option_value']&&!$e['authorizing']&&!$e['cache_binding_qualified'],'committed head observation is not authority or binding proof');
 }catch(Throwable $e){
  if((string)$wpdb->get_var('SELECT @@in_transaction')==='1')ck($guard::rollback($lease)===true,'original guard rolls back fixture transaction');
  if($fault===''||$e->getMessage()!=='injected fixture '.$fault.' failure')throw $e;
  ck($state($observer)===$original,'both fixture state changes rolled back '.$fault);
 }
};
switch($phase){
 case 'seed':
  foreach([$wpdb->postmeta,$wpdb->options] as $table)ck($wpdb->get_var($wpdb->prepare('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s',$table))==='InnoDB','transactional fixture table '.$table);
  ck($state($observer)===[serialize($before),serialize([]),null],'initial physical state');
  ck($c::observe_resource_generation($id)['state']==='HEAD_ABSENT','missing head is not a generation');break;
 case 'fault-content':$exchange($before,$after,'content');break;
 case 'fault-ledger':$exchange($before,$after,'ledger');break;
 case 'fault-head':
  ck($wpdb->query($wpdb->prepare("INSERT INTO {$wpdb->options} (option_name,option_value,autoload) VALUES (%s,%s,'no')",$headName,'invalid'))===1,'fixture malformed head inserted');
  $original=$state($observer);
  $lease=$guard::begin('fixture_atomic_route',['outbox'],true);
  ck(is_array($lease),'malformed head test owns transaction');
  $badHead=$c::capture_owned_resource_generation($lease,$id);
  ck($badHead===null,'malformed preimage rejected before mutation');
  ck($wpdb->query($wpdb->prepare("UPDATE {$wpdb->postmeta} SET meta_value=%s WHERE meta_id=%d",serialize($after),$mid))===1,'fixture source changed before head failure');
  ck(!$c::persist_owned_route_intents($lease,$c::build_route_intents([$url],'original_rate_title_cas'),$id,$badHead),'malformed head rejects cache participant');
  ck($guard::rollback($lease)===true&&$state($observer)===$original,'head failure rolls back source and ledger');
  ck($c::observe_resource_generation($id)['state']==='HEAD_UNAVAILABLE','malformed head never supplies generation');
  ck($wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name=%s",$headName))===1,'fixture malformed head removed');
  break;
 case 'commit':
  ck(get_option($c::OPTION)===[],'warm old option before commit');
  ck(get_post_meta($id,$field,true)===$before,'warm old metadata before commit');
  $exchange($before,$after);
  ck(get_option($c::OPTION)===[]&&$read()[$key]['delivery_state']==='READY','simulated process exit before cache invalidation or delivery');break;
 case 'observe':
  ck($state($observer)[0]===serialize($after)&&$read()[$key]['delivery_state']==='READY','fresh process recovers committed source and pending intent');
  ck(get_option($c::OPTION)===[]&&(int)get_option('fixture_delivery_calls')===0,'stale cached ledger and zero dispatch');
  ck(get_post_meta($id,$field,true)===$before,'fresh process sees stale shared metadata before recovery');
  $current=$head($observer);
  wp_cache_set($headName,'stale-fake-head','options',120);
  ck($c::observe_resource_generation($id)['generation']===$current['option_value'],'head observation ignores stale options cache');
  ck($c::observe_resource_generation($id+100000)['state']==='HEAD_ABSENT','unrelated head not created');break;
 case 'supersede':
  $pending=$read()['object:post_meta:'.$id];
  $rev=$read()[$key]['revision'];
  ck($c::queue_urls([$url],'newer_fixture_route')===[$url],'new independent route enqueue');
  ck($read()['object:post_meta:'.$id]===$pending&&$read()[$key]['revision']!==$rev,'newer route does not erase object intent');
  ck(get_post_meta($id,$field,true)===$before,'newer route does not hide stale object value');
  $other='https://fixture.invalid/unrelated/';
  $calls=0;add_action('litespeed_purge_url',static function($u)use($other,&$calls){if($u===$other)++$calls;});
  ck($c::queue_urls([$other])===[$other]&&$calls===1&&$read()[$key]['delivery_state']==='READY','unrelated route delivered despite pending resource intent');
  break;
 case 'deliver':
  $hook();$out=$c::recover_ready_delivery();
  ck($out['object_cache_observation']['observed_absent']===1&&$out['object_cache_observation']['pending']===0,'durable object deletion recovered first');
  ck(get_post_meta($id,$field,true)===$after,'targeted deletion exposes committed metadata');
  ck($out['returned']===1&&$read()[$key]['delivery_state']==='HOOK_RETURNED','original runtime recovers atomic fixture intent');break;
 case 'confirm':
  $hook();$out=$c::recover_ready_delivery();
  ck($out['entered']===0&&(int)get_option('fixture_delivery_calls')===1,'no replay after independent process');
  ck(get_option($c::OPTION)===$read()&&$state($observer)[0]===serialize($after)&&get_post_meta($id,$field,true)===$after,'corrected source and ledger independently observed');break;
 case 'fault-existing-head':
  $existing=$head($observer);
  $exchange($after,$before,'ledger');
  ck($head($observer)===$existing,'rollback preserves existing generation exactly');
  ck($c::observe_resource_generation($id)['generation']===$existing['option_value'],'existing generation remains observable after rollback');
  break;
 case 'fault-owner':
  $original=$state($observer);
  $lease=$guard::begin('fixture_atomic_route',['outbox'],true);
  ck(is_array($lease),'competing owner fixture transaction');
  $prior=$c::capture_owned_resource_generation($lease,$id);
  ck(is_array($prior),'original head captured');
  $observer->suppress_errors(true);
  ck($observer->query('SET SESSION innodb_lock_wait_timeout=1')!==false,'independent lock wait bounded');
  ck($observer->query('START TRANSACTION')!==false,'independent head lock attempt');
  $locked=$observer->get_var($observer->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name=%s FOR UPDATE",$headName));
  ck($locked===null&&stripos($observer->last_error,'Lock wait timeout')!==false,'competing connection cannot acquire locked generation');
  $observer->query('ROLLBACK');
  $observer->suppress_errors(false);
  ck($wpdb->query($wpdb->prepare("UPDATE {$wpdb->postmeta} SET meta_value=%s WHERE meta_id=%d",serialize($before),$mid))===1,'fixture source update');
  ck($wpdb->query($wpdb->prepare("UPDATE {$wpdb->options} SET option_value=%s WHERE option_name=%s",str_repeat('a',64),$headName))===1,'simulate second generation owner in same transaction');
  ck(!$c::persist_owned_route_intents($lease,$c::build_route_intents([$url],'original_rate_title_cas'),$id,$prior),'second owner drift rejected without double rotation');
  ck($guard::rollback($lease)===true&&$state($observer)===$original,'competing owner rollback restores source head ledger');
  break;
 case 'inverse':
  $priorHead=$head($observer);$exchange($after,$before);ck($read()[$key]['delivery_state']==='READY'&&$head($observer)!==$priorHead,'inverse creates distinct ready intent and fresh generation');break;
 case 'inverse-confirm':
  $hook();$out=$c::recover_ready_delivery();
  ck($out['returned']===1&&(int)get_option('fixture_delivery_calls')===2,'inverse intent delivered independently');
  ck($state($observer)[0]===serialize($before)&&get_option($c::OPTION)===$read()&&get_post_meta($id,$field,true)===$before,'inverse exact bytes and current ledger');break;
 default:throw new RuntimeException('invalid phase');
}
$observer->close();echo "ATOMIC_ROUTE_PHASE=$phase PASS\n";
