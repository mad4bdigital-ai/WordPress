<?php
/** Standalone fixture: mount ONLY copied WordPress core, no wp-config or live wp-content. */
if (PHP_SAPI !== 'cli' || __DIR__ !== '/fixture-wp' || file_exists(__DIR__.'/wp-config.php')
    || !file_exists('/fixture-socket/db.sock') || defined('ABSPATH'))
    throw new RuntimeException('ISOLATED_FIXTURE_REQUIRED');
define('ABSPATH',__DIR__.'/');
define('DB_NAME','resource_fixture');
define('DB_USER','root');
define('DB_PASSWORD','');
define('DB_HOST','localhost:/fixture-socket/db.sock');
define('DB_CHARSET','utf8mb4');
define('DB_COLLATE','');
define('WP_INSTALLING',true);
define('MAD4B_JE_ISOLATED_FIXTURE',true);
define('WP_DEBUG',false);
define('DISABLE_WP_CRON',true);
define('WP_HOME','http://fixture.invalid');
define('WP_SITEURL','http://fixture.invalid');
$table_prefix='fixture_';
$_SERVER['HTTP_HOST']='fixture.invalid';
$_SERVER['REQUEST_URI']='/';
$_SERVER['SERVER_PROTOCOL']='HTTP/1.1';
require ABSPATH.'wp-settings.php';
require_once ABSPATH.'wp-admin/includes/upgrade.php';
global $wpdb;
function check($ok,$name){if(!$ok)throw new RuntimeException($name);echo 'PASS '.$name.PHP_EOL;}
function explain($x){if(is_wp_error($x))throw new RuntimeException($x->get_error_code().':'.$x->get_error_message());}
check($wpdb->get_var('SELECT DATABASE()')==='resource_fixture','isolated database identity');
$id=(int)($argv[1]??0);$expected=$argv[2]??'';$mode=$argv[3]??'';
check($id>0&&in_array($mode,['warm','verify','stale','interrupt-before-ack','interrupt-after-ack','interrupt-before-source-commit','interrupt-after-source-commit','late-fill','late-fill-local','local-recovery'],true),'cache child fixture arguments');
check(wp_using_ext_object_cache()&&class_exists('LiteSpeed\\Object_Cache')&&\LiteSpeed\Object_Cache::cls()->usable(),'cache child native backend usable');
$sourceCrash=in_array($mode,['interrupt-before-source-commit','interrupt-after-source-commit'],true);
if($sourceCrash){
 require_once '/package/includes/class-mad4b-scp-policy.php';
 require_once '/package/includes/adapters/class-mad4b-scp-adapter-base.php';
 require_once '/package/includes/adapters/class-mad4b-scp-jetengine-adapter.php';
 add_action('wp_abilities_api_categories_init',static function(){(new MAD4B_SCP_JetEngine_Adapter())->register_category();});
 add_action('wp_abilities_api_init',static function(){(new MAD4B_SCP_JetEngine_Adapter())->register_abilities();});
}
require ABSPATH.'wp-content/plugins/jet-engine/jet-engine.php';
$j=jet_engine();$j->framework_loader();$j->framework->store_versions();$j->framework->include_modules();
$j->init();$j->components->register_components();$j->components->init_components();
register_post_type('fixture_tours',['public'=>true]);
require_once $j->cpt->component_path('custom-tables/db.php');
require_once $j->cpt->component_path('custom-tables/meta-storage.php');
$db=new \Jet_Engine\CPT\Custom_Tables\DB('fixture_custom_meta',['meta_ID'=>'bigint(20) NOT NULL AUTO_INCREMENT','object_ID'=>'bigint(20)','fixture_custom'=>'TEXT']);
$storage=new \Jet_Engine\CPT\Custom_Tables\Meta_Storage($db,'post','fixture_tours',['fixture_custom']);
if($sourceCrash){
 $actor=get_user_by('login','fixture_admin');check($actor instanceof WP_User,'source crash child uses existing fixture operator');wp_set_current_user($actor->ID);
 foreach(['schema','database-topology','database-transaction-guard','resource-registry','object-cache-diagnostics','reversible-adapter-mutations'] as $n)require_once '/package/includes/class-mad4b-scp-'.$n.'.php';
 require ABSPATH.'cache-lifecycle-runtime.php';
 check(get_post_type($id)==='fixture_tours'&&$expected==='original custom value'&&get_post_meta($id,'fixture_custom',true)===$expected,'source crash child exact synthetic target');
 $adapter=new MAD4B_SCP_JetEngine_Adapter();$ability='jetengine/update-post-meta';
 $input=['post_id'=>$id,'field'=>'fixture_custom','value'=>'fixture transactional writer','expected_sha256'=>hash('sha256',wp_json_encode($expected))];
 // Explicit synthetic field policy, identical to the parent fixture. No live
 // grant, execution context, or provider dispatch is created by this test.
 add_filter('mad4b_scp_jetengine_field_write_allowed',static fn($allow,$key,$pid)=>$allow||($key==='fixture_custom'&&$pid===$id),10,3);
 $saved=$adapter->capture_reversible_state($ability,$input);explain($saved);
 $preimage=MAD4B_SCP_Reversible_Adapter_Mutations::observe_scalar_storage_preimage($ability,$saved);
 check(is_array($preimage)&&$preimage['storage']==='jetengine_custom_post_meta','source crash child obtains native preimage');
 $barrier=static function(){echo 'FIXTURE_CRASH_BARRIER'.PHP_EOL;fflush(STDOUT);for($i=0;$i<20;$i++)sleep(1);throw new RuntimeException('fixture parent did not terminate child');};
 $ledgerWrite=false;$commitSent=false;
 add_filter('query',static function($sql)use(&$ledgerWrite,&$commitSent,$barrier,$wpdb,$mode){
  if($commitSent&&$mode==='interrupt-after-source-commit')$barrier();
  if(str_starts_with($sql,'UPDATE '.$wpdb->options.' SET option_value=')&&str_contains($sql,MAD4B_Cache_Lifecycle_V1::OPTION)&&str_contains($sql,'AND BINARY option_value=BINARY '))$ledgerWrite=true;
  if($ledgerWrite&&trim($sql)==='COMMIT'){
   if($mode==='interrupt-before-source-commit')$barrier();
   $commitSent=true;
  }
  return $sql;
 });
 $primitive=new ReflectionMethod($adapter,'write_locked_custom_scalar');
 $result=$primitive->invoke($adapter,$id,'fixture_custom',$expected,$input,$preimage);explain($result);
 throw new RuntimeException('expected source crash barrier not reached');
}
if(in_array($mode,['interrupt-before-ack','interrupt-after-ack'],true)){
 $actor=get_user_by('login','fixture_admin');check($actor instanceof WP_User,'crash child uses existing fixture operator');wp_set_current_user($actor->ID);
 foreach(['policy','schema','database-topology','database-transaction-guard','resource-registry','object-cache-diagnostics'] as $n)require_once '/package/includes/class-mad4b-scp-'.$n.'.php';
 require ABSPATH.'cache-lifecycle-runtime.php';
 $lifecycle='MAD4B_Cache_Lifecycle_V1';$intent=$lifecycle::read_route_ledger()['object:jet_engine_custom_tables:'.$id]??null;
 check(is_array($intent)&&($intent['state']??null)==='OBJECT_INVALIDATION_PENDING'&&($intent['journal_binding']['mutation_id']??null)===$expected,'crash child observes exact fixture pending intent');
 // Parent terminates only this disposable child at a bounded barrier.
 $barrier=static function(){echo 'FIXTURE_CRASH_BARRIER'.PHP_EOL;fflush(STDOUT);for($i=0;$i<20;$i++)sleep(1);throw new RuntimeException('fixture parent did not terminate child');};
 if($mode==='interrupt-before-ack'){
  $ledgerWrite=false;
  add_filter('query',static function($sql)use(&$ledgerWrite,$barrier,$wpdb,$lifecycle){
   if(str_starts_with($sql,'UPDATE `'.$wpdb->options.'` SET `option_value`')&&str_contains($sql,$lifecycle::OPTION))$ledgerWrite=true;
   if($ledgerWrite&&trim($sql)==='COMMIT')$barrier();
   return $sql;
  });
 }
 $result=$lifecycle::recover_object_intents(1,$intent);
 if(($result['failed']??0)!==0)echo 'FIXTURE_RECOVERY_RESULT '.json_encode($result).PHP_EOL;
 check($result['observed_absent']===1&&$result['failed']===0,'crash child completes original recovery worker');
 if($mode==='interrupt-after-ack')$barrier();
 throw new RuntimeException('expected crash barrier not reached');
}
if($mode==='local-recovery'){
 $actor=get_user_by('login','fixture_admin');check($actor instanceof WP_User,'local recovery existing fixture operator');wp_set_current_user($actor->ID);
 foreach(['policy','schema','database-topology','database-transaction-guard','resource-registry','object-cache-diagnostics'] as $n)require_once '/package/includes/class-mad4b-scp-'.$n.'.php';
 require ABSPATH.'cache-lifecycle-runtime.php';
 check(get_post_type($id)==='fixture_tours'&&$expected==='original custom value','local recovery exact synthetic target');
 $lifecycle='MAD4B_Cache_Lifecycle_V1';$key='object:jet_engine_custom_tables:'.$id;
 $intent=$lifecycle::read_route_ledger()[$key]??null;
 check(is_array($intent)&&$intent['state']==='OBJECT_INVALIDATION_PENDING'&&$intent['field']==='fixture_custom','local recovery sees committed exact intent');
 $found=null;$cached=wp_cache_get($storage->get_cache_key($id),'jet_engine_custom_tables',true,$found);
 check($found&&$cached['fixture_custom']===$expected,'local recovery starts with old shared value');
 wp_cache_add_non_persistent_groups(['jet_engine_custom_tables']);
 $delivery=$lifecycle::recover_object_intents(1,$intent);
 $absence=MAD4B_SCP_Object_Cache_Diagnostics::observe_native_custom_post_meta_absence($id,$storage);
 check($absence['state']==='REQUEST_LOCAL_GROUP'&&!$absence['backend_absence_observed'],'isolated group does not claim backend absence');
 check($delivery['failed']===1&&$delivery['unconfirmed_absence']===1&&$lifecycle::read_route_ledger()[$key]===$intent,'local recovery retains intent rather than falsely acknowledging shared deletion');
 return;
}
if(in_array($mode,['late-fill','late-fill-local'],true)){
 check($expected==='original custom value'&&get_post_type($id)==='fixture_tours','late fill exact synthetic target');
 if($mode==='late-fill-local')wp_cache_add_non_persistent_groups(['jet_engine_custom_tables']);
 check($wpdb->query('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ')!==false&&$wpdb->query('START TRANSACTION')!==false,'late fill reader transaction begins');
 try{
  $physical=$wpdb->get_var($wpdb->prepare('SELECT fixture_custom FROM `'.$db->table().'` WHERE object_ID=%d',$id));
  check($physical===$expected,'late fill reader establishes old physical snapshot');
  echo 'FIXTURE_READER_READY'.PHP_EOL;fflush(STDOUT);
  stream_set_timeout(STDIN,15);
  check(trim((string)fgets(STDIN))==='continue','late fill reader resumes after independent commit');
  check(get_post_meta($id,'fixture_custom',true)===$expected,'native JetEngine reader fills from old snapshot');
 }finally{$wpdb->query('ROLLBACK');}
 return;
}
$key=$storage->get_cache_key($id);$found=false;$cached=wp_cache_get($key,'jet_engine_custom_tables',false,$found);
if(in_array($mode,['warm','stale'],true))check($found&&($cached['fixture_custom']??null)===$expected,'independent child observes preexisting warm custom cache');
else check(!$found||($cached['fixture_custom']??null)===$expected,'independent child observes no obsolete custom cache after commit');
check(get_post_meta($id,'fixture_custom',true)===$expected,'independent child native metadata read matches expected');
$physical=$wpdb->get_var($wpdb->prepare('SELECT fixture_custom FROM `'.$db->table().'` WHERE object_ID=%d',$id));
if($mode==='stale')check($physical==='fixture transactional writer'&&$physical!==$expected,'independent child detects persisted stale cache after committed write');
else check($physical===$expected,'independent child physical database matches expected');
check(wp_cache_get($key,'jet_engine_custom_tables')['fixture_custom']===$expected,'independent child cache matches expected cached value');
