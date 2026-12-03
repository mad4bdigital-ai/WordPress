<?php
/** Real WP core / MariaDB / fixture Redis. Synthetic records only. */
if(PHP_SAPI!=='cli'||__DIR__!=='/fixture-wp'||file_exists(__DIR__.'/wp-config.php')||!file_exists('/fixture-socket/db.sock')||defined('ABSPATH'))throw new RuntimeException('ISOLATED_FIXTURE_REQUIRED');
define('ABSPATH',__DIR__.'/');
define('DB_NAME','resource_fixture');define('DB_USER','root');define('DB_PASSWORD','');
define('DB_HOST','localhost:/fixture-socket/db.sock');define('DB_CHARSET','utf8mb4');define('DB_COLLATE','');
define('WP_INSTALLING',true);define('MAD4B_FIXTURE_MULTI_STORAGE',true);define('MAD4B_JE_ISOLATED_FIXTURE',true);define('WP_DEBUG',false);define('DISABLE_WP_CRON',true);
define('WP_HOME','http://fixture.invalid');define('WP_SITEURL','http://fixture.invalid');
$table_prefix='fixture_';$_SERVER['HTTP_HOST']='fixture.invalid';$_SERVER['REQUEST_URI']='/';$_SERVER['REQUEST_METHOD']='GET';$_SERVER['SERVER_PROTOCOL']='HTTP/1.1';
require_once ABSPATH.'wp-content/plugins/mad4b-cache-lifecycle/includes/generation-identity.php';
$earlyCodecLoaded=!class_exists('MAD4B_Cache_Lifecycle_V1',false)&&!function_exists('wp_cache_get');
require ABSPATH.'wp-settings.php';require_once ABSPATH.'wp-admin/includes/upgrade.php';
global $wpdb;
function ck($ok,$name){if(!$ok)throw new RuntimeException($name);echo "PASS $name\n";}
ck($wpdb->get_var('SELECT DATABASE()')==='resource_fixture','isolated database');
// Fixture-only namespace seam; no production drop-in integration.
function mad4b_fixture_bind_meta_key($key,$group){
 if($group==='term_meta'&&isset($GLOBALS['fixture_term_target'],$GLOBALS['fixture_term_head'])&&(string)$key===(string)$GLOBALS['fixture_term_target'])
  return $key.':fixture-generation:'.$GLOBALS['fixture_term_head'];
 if($group==='options'&&isset($GLOBALS['fixture_scoped_resolver'])){
  $result=$GLOBALS['fixture_scoped_resolver']->invoke(null,(string)$key);
  if($result['state']==='SCOPE_INVALID')throw new RuntimeException('fixture read scope invalid');
  if($result['state']==='BOUND')return ['generation_key'=>$result['key']];
 }
 if($group==='options'&&isset($GLOBALS['fixture_option_heads'][$key])){
  if(in_array($GLOBALS['argv'][2]??'',['litespeed-option-generation','memcached-option-writer','memcached-option-reader'],true)){
   $encoded=MAD4B_Cache_Generation_Identity_V1::key((string)$key,$group,$GLOBALS['fixture_option_heads'][$key]);
   if($encoded===null)throw new RuntimeException('fixture namespace invalid');
   return ['generation_key'=>$encoded];
  }
  return $key.':fixture-generation:'.$GLOBALS['fixture_option_heads'][$key];
 }
 return $key;
}
$phase=$argv[1]??'';
register_taxonomy('fixture_location',['post']);
$auto='fixture_storage_auto';$single='fixture_storage_single';$missing='fixture_storage_missing';
if($phase==='seed'){
 make_db_current_silent('all');
 ck(update_option('db_version',(int)$GLOBALS['wp_db_version']),'fixture schema version recorded after native schema creation');
 update_option('siteurl','https://fixture.invalid');update_option('home','https://fixture.invalid');wp_installing(false);
 ck(wp_using_ext_object_cache()&&(class_exists('MAD4B_CI_Memcached_Object_Cache',false)||(($argv[2]??'')==='litespeed-option-generation'&&class_exists('LiteSpeed\\Object_Cache',false)&&\LiteSpeed\Object_Cache::cls()->usable())),'native Memcached fixture active');
 $term=wp_insert_term('Fixture location','fixture_location');
 ck(!is_wp_error($term),'synthetic term created');$id=$term['term_id'];
 $mids=[add_term_meta($id,'fixture_multi','one'),add_term_meta($id,'fixture_multi','two'),add_term_meta($id,'fixture_multi','one')];
 ck(count(array_unique($mids))===3&&min($mids)>0,'three distinct term meta rows');
 ck(add_option('fixture_storage_ids',[$id,$mids],'','no'),'fixture IDs saved');
 ck(add_option($auto,'old-auto','','yes')&&add_option($single,'old-single','','no'),'autoload and nonautoload options seeded');
 return;
}
wp_installing(false);
[$id,$mids]=get_option('fixture_storage_ids');
$rows=static fn()=> $wpdb->get_results($wpdb->prepare("SELECT meta_id,meta_value FROM {$wpdb->termmeta} WHERE term_id=%d AND meta_key=%s ORDER BY meta_id",$id,'fixture_multi'),ARRAY_A);
$values=static fn()=>array_column($rows(),'meta_value');
$ids=static fn()=>array_map('intval',array_column($rows(),'meta_id'));
$raw=static fn($key)=>$wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name=%s",$key));
$check=static function($term,$a,$b,$m)use($id,$auto,$single,$missing){
 ck(get_term_meta($id,'fixture_multi',false)===$term,'native term metadata values');
 ck(get_option($auto)===$a,'native autoload option value');
 ck(get_option($single)===$b,'native individual option value');
 ck(get_option($missing,'absent')===$m,'native negative option cache value');
};
if($phase==='warm'){
 $check(['one','two','one'],'old-auto','old-single','absent');
 $found=null;$x=wp_cache_get($id,'term_meta',true,$found);ck($found&&$x['fixture_multi']===['one','two','one'],'term_meta key physically warm');
 $x=wp_cache_get('alloptions','options',true,$found);ck($found&&$x[$auto]==='old-auto','alloptions physically warm');
 $x=wp_cache_get($single,'options',true,$found);ck($found&&$x==='old-single','individual option key physically warm');
 $x=wp_cache_get('notoptions','options',true,$found);ck($found&&!empty($x[$missing]),'notoptions negative entry physically warm');
 return;
}
if($phase==='native-write'){
 ck(update_metadata_by_mid('term',$mids[1],'three')===true,'native term exact-row update');
 ck($ids()===$mids&&$values()===['one','three','one'],'native term row identity preserved');
 ck(update_option($auto,'new-auto')&&update_option($single,'new-single')&&add_option($missing,'created','','no'),'native option mutations');
 return;
}
if($phase==='native-verify'){
 $check(['one','three','one'],'new-auto','new-single','created');
 ck($ids()===$mids,'independent term row identity preserved');
 return;
}
if($phase==='sql-write'){
 ck(delete_option($missing),'native removal prepares negative cache');
 ck(get_option($missing,'absent')==='absent','negative cache warmed');
 ck($wpdb->query('START TRANSACTION')!==false,'isolated physical transaction starts');
 ck($wpdb->query($wpdb->prepare("UPDATE {$wpdb->termmeta} SET meta_value=%s WHERE meta_id=%d AND term_id=%d",'four',$mids[1],$id))===1,'physical term row updated');
 foreach([$auto=>'sql-auto',$single=>'sql-single'] as $k=>$v)ck($wpdb->query($wpdb->prepare("UPDATE {$wpdb->options} SET option_value=%s WHERE option_name=%s",$v,$k))===1,'physical option updated '.$k);
 ck($wpdb->query($wpdb->prepare("INSERT INTO {$wpdb->options} (option_name,option_value,autoload) VALUES (%s,%s,'no')",$missing,'sql-created'))===1,'physical option inserted');
 ck($wpdb->query('COMMIT')!==false,'isolated physical transaction committed');
 return;
}
if($phase==='stale-verify'){
 ck($ids()===$mids&&$values()===['one','four','one'],'physical term postimage exact');
 ck($raw($auto)==='sql-auto'&&$raw($single)==='sql-single'&&$raw($missing)==='sql-created','physical options postimage exact');
 $check(['one','three','one'],'new-auto','new-single','absent');
 return;
}
if($phase==='evict'){
 require_once '/package/includes/class-mad4b-scp-cache-event-contract.php';
 $c=MAD4B_SCP_Cache_Event_Contract::class;
 $events=[$c::observe('updated_term_meta',[$mids[1],$id,'fixture_multi'],['owner_slug'=>'fixture_location']),
          $c::observe('updated_option',[$auto]),$c::observe('updated_option',[$single]),$c::observe('added_option',[$missing])];
 require_once ABSPATH.'wp-content/plugins/mad4b-cache-lifecycle/includes/runtime.php';
 $lifecycle=MAD4B_Cache_Lifecycle_V1::class;
 $candidates=[];
 $keys=[];
 foreach($events as $event){
  ck(!is_wp_error($event),'normalized storage event');
  $p=$c::object_cache_preview($event);
  ck(!$p['authorizing']&&!$p['commit_verified']&&!$p['coverage_complete']&&!$p['mutation_performed'],'storage dependency remains advisory');
  foreach($p['object_key_candidates'] as $k)$keys[$k['group'].':'.$k['key']]=true;
  $candidates=array_merge($candidates,$p['object_key_candidates']);
 }
 $plan=$lifecycle::preview_object_dependencies($candidates);
 ck(count($plan['objects'])===6&&$plan['rejected']===0&&!$plan['truncated'],'unified plan deduplicates shared option buckets');
 ck(isset($plan['objects']['object:term_meta:'.$id],$plan['objects']['object:options:'.hash('sha256','alloptions')]),'typed object ledger identities');
 ck(!$plan['persist_qualified']&&!$plan['authorizing']&&$plan['state']==='DEPENDENCY_REVIEW_REQUIRED','plan not a pending ledger or grant');
 ck($lifecycle::preview_object_dependencies(array_reverse($candidates))===$plan,'object identity plan stable across event order');
 ck(isset($keys['term_meta:'.$id],$keys['options:alloptions'],$keys['options:notoptions'],$keys['options:'.$single]),'native cache dependency candidates cover observed stale keys');
 ck(get_term_meta($id,'fixture_multi',false)===['one','three','one']&&get_option($single)==='new-single','preview does not mutate cache');

 ck(wp_cache_delete($id,'term_meta'),'targeted term metadata invalidation');
 ck(wp_cache_delete('alloptions','options'),'autoload bucket invalidation');
 ck(wp_cache_delete($single,'options'),'individual option invalidation');
 ck(wp_cache_delete('notoptions','options'),'negative option bucket invalidation');
 return;
}
if($phase==='verify'){
 $check(['one','four','one'],'sql-auto','sql-single','sql-created');
 ck($ids()===$mids,'independent physical rows unchanged');
 return;
}
if($phase==='restore'){
 ck(update_metadata_by_mid('term',$mids[1],'two')===true,'native term restoration');
 ck(update_option($auto,'old-auto')&&update_option($single,'old-single')&&delete_option($missing),'native option restoration');
 return;
}
if($phase==='final'){
 $check(['one','two','one'],'old-auto','old-single','absent');
 ck($ids()===$mids&&$values()===['one','two','one'],'original physical term rows restored');
 ck($raw($auto)==='old-auto'&&$raw($single)==='old-single'&&$raw($missing)===null,'original physical option state restored');
 return;
}
if(str_starts_with($phase,'term-gen-')){
 require_once ABSPATH.'wp-content/plugins/mad4b-cache-lifecycle/includes/runtime.php';
 foreach(['database-topology','database-transaction-guard','resource-constraint-set','schema'] as $n)
  require_once '/package/includes/class-mad4b-scp-'.$n.'.php';
 $c=MAD4B_Cache_Lifecycle_V1::class;$guard=MAD4B_SCP_Database_Transaction_Guard::class;
 // Private internal participant is exercised only in this isolated test.
 $capture=new ReflectionMethod($c,'capture_owned_metadata_generation');
 $advance=new ReflectionMethod($c,'advance_owned_generation');
 $bind=static function($head)use($id){$GLOBALS['fixture_term_target']=$id;$GLOBALS['fixture_term_head']=$head;};
 $observer=new wpdb(DB_USER,DB_PASSWORD,DB_NAME,DB_HOST);
 $state=static function()use($observer,$wpdb,$id,$mids){
  return [$observer->get_var($observer->prepare("SELECT meta_value FROM {$wpdb->termmeta} WHERE meta_id=%d",$mids[1])),
    $observer->get_var($observer->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name=%s",'mad4b_cache_resource_generation_v1_term_meta_'.$id))];
 };
 if($phase==='term-gen-seed'){
  ck(MAD4B_SCP_Schema::install_or_upgrade()===true,'original governance schema available');
  ck($c::observe_term_generation($id)['state']==='HEAD_ABSENT','absent term generation distinguished');
  ck($wpdb->query($wpdb->prepare("INSERT INTO {$wpdb->options} (option_name,option_value,autoload) VALUES (%s,%s,'no')",'mad4b_cache_resource_generation_v1_post_meta_'.$id,str_repeat('a',64)))===1,'same numeric post identity seeded separately with exact generation storage contract');
 }
 if(in_array($phase,['term-gen-seed','term-gen-rollback','term-gen-commit'],true)){
  $original=$state();
  $physical=MAD4B_SCP_Schema::wordpress_term_resource_storage_status();
  ck($physical['ready']&&!$physical['authorizing'],'original term physical storage contract ready');
  $lease=$guard::begin('fixture_term_generation',['outbox'],true);
  ck(is_array($lease),'original transaction guard owns term fixture');
  try{
   $locked=$wpdb->get_row($wpdb->prepare("SELECT meta_id,meta_value FROM {$wpdb->termmeta} WHERE term_id=%d AND meta_id=%d FOR UPDATE",$id,$mids[1]),ARRAY_A);
   ck((int)$locked['meta_id']===$mids[1]&&$locked['meta_value']===$original[0],'exact term row locked');
   $before=$capture->invoke(null,$lease,$id,'term_meta');
   ck(is_array($before)&&$before['term_id']===$id,'typed term generation preimage');
   $post=$c::capture_owned_resource_generation($lease,$id);
   ck($post['head']['generation']===str_repeat('a',64),'same numeric post head separate');
   ck(!$advance->invoke(null,$lease,$id,$before['connection_id'],$post,'term_meta'),'cross-type generation preimage rejected');
   if($phase!=='term-gen-seed')ck($wpdb->query($wpdb->prepare("UPDATE {$wpdb->termmeta} SET meta_value=%s WHERE meta_id=%d AND term_id=%d AND BINARY meta_value=BINARY %s",'five',$mids[1],$id,$original[0]))===1,'exact term source updated');
   ck($advance->invoke(null,$lease,$id,$before['connection_id'],$before,'term_meta'),'shared private participant rotates term head');
   ck(!$advance->invoke(null,$lease,$id,$before['connection_id'],$before,'term_meta'),'old preimage cannot rotate twice');
   ck($state()===$original,'independent connection sees neither uncommitted term effect');
   ck($c::observe_term_generation($id)['state']==='HEAD_UNAVAILABLE','advisory read does not enter caller transaction');
   if($phase==='term-gen-rollback'){
    ck($guard::rollback($lease)===true&&$state()===$original,'rollback restores exact term row and head');
   }else{
    ck($guard::commit($lease)===true,'original guard commits term fixture');
    $now=$state();ck($now[1]!==$original[1]&&preg_match('/^[a-f0-9]{64}$/D',$now[1]),'independent committed term head observed');
    ck($now[0]===($phase==='term-gen-seed'?'two':'five'),'independent committed term value observed');
    $bind($now[1]);
    ck(get_term_meta($id,'fixture_multi',false)===['one',$now[0],'one'],'fixture generation namespace reads exact native values');
    if($phase==='term-gen-seed')ck(add_option('fixture_term_old_head',$now[1],'','no'),'old namespace evidence saved');
   }
  }catch(Throwable $e){if((string)$wpdb->get_var('SELECT @@in_transaction')==='1')$guard::rollback($lease);throw $e;}
  ck($c::observe_resource_generation($id)['generation']===str_repeat('a',64),'post generation untouched by term transaction');
 }elseif($phase==='term-gen-observe'){
  $head=$c::observe_term_generation($id);
  ck($head['state']==='HEAD_OBSERVED'&&!$head['cache_binding_qualified']&&!$head['authorizing'],'fresh term head observation remains nonauthorizing');
  $bind($head['generation']);
  ck(get_term_meta($id,'fixture_multi',false)===['one','five','one']&&$ids()===$mids,'fresh term namespace matches exact physical row identities');
  $bind(get_option('fixture_term_old_head'));
  $found=null;$cached=wp_cache_get($id,'term_meta',true,$found);
  ck($found&&$cached['fixture_multi']===['one','two','one'],'old term namespace remains isolated');
  $bind($head['generation']);
  ck(get_term_meta($id,'fixture_multi',false)===['one','five','one'],'new namespace unaffected by old cache');
  ck($c::observe_resource_generation($id)['generation']===str_repeat('a',64),'fresh post head independent');
 }else throw new RuntimeException('Unknown term phase');
 $observer->close();return;
}
if(str_starts_with($phase,'option-gen-')){
 require_once ABSPATH.'wp-content/plugins/mad4b-cache-lifecycle/includes/runtime.php';
 foreach(['database-topology','database-transaction-guard','resource-constraint-set','schema'] as $n)
  require_once '/package/includes/class-mad4b-scp-'.$n.'.php';
 $c=MAD4B_Cache_Lifecycle_V1::class;$guard=MAD4B_SCP_Database_Transaction_Guard::class;
 $capture=new ReflectionMethod($c,'capture_owned_option_generations');
 $advance=new ReflectionMethod($c,'advance_owned_option_generations');
 $name=new ReflectionMethod($c,'resource_generation_option');
 $observer=new wpdb(DB_USER,DB_PASSWORD,DB_NAME,DB_HOST);
 $scopes=['alloptions','notoptions',$single];
 $state=static function()use($observer,$wpdb,$name,$scopes,$single){
  $out=['value'=>$observer->get_var($observer->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name=%s",$single)),'heads'=>[]];
  foreach($scopes as $key)$out['heads'][$key]=$observer->get_var($observer->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name=%s",$name->invoke(null,$key,'options')));
  return $out;
 };
 $bind=static function($heads){$GLOBALS['fixture_option_heads']=$heads;};
 if(in_array($phase,['option-gen-seed','option-gen-rollback','option-gen-commit'],true)){
  $original=$state();
  $lease=$guard::begin('fixture_option_generation',['outbox'],true);
  ck(is_array($lease),'original guard owns option generation fixture');
  try{
   $locked=$wpdb->get_row($wpdb->prepare("SELECT option_id,option_value FROM {$wpdb->options} WHERE option_name=%s FOR UPDATE",$single),ARRAY_A);
   ck((int)$locked['option_id']>0&&$locked['option_value']===$original['value'],'exact option source row locked');
   ck($capture->invoke(null,$lease,'alloptions')===null&&$capture->invoke(null,$lease,$c::OPTION)===null,'shared buckets and internal ledger not accepted as source options');
   $before=$capture->invoke(null,$lease,$single);
   ck(is_array($before)&&count($before)===3,'three option generation preimages');
   $keys=array_map(static fn($k)=>$name->invoke(null,$k,'options'),array_keys($before));
   $sorted=$keys;sort($sorted,SORT_STRING);
   ck($keys===$sorted&&count(array_unique($keys))===3,'stable physical lock ordering');
   $bad=$before;array_pop($bad);
   ck(!$advance->invoke(null,$lease,$single,$bad),'incomplete multi-scope preimage rejected');
   ck($capture->invoke(null,$lease,$single)===$before,'failed batch validation changes no heads');
   if($phase!=='option-gen-seed')ck($wpdb->query($wpdb->prepare("UPDATE {$wpdb->options} SET option_value=%s WHERE option_id=%d AND BINARY option_value=BINARY %s",'next-single',$locked['option_id'],$original['value']))===1,'exact option source updated');
   ck($advance->invoke(null,$lease,$single,$before),'all three option generations advance');
   ck(!$advance->invoke(null,$lease,$single,$before),'stale batch cannot rotate twice');
   ck($state()===$original,'independent connection sees no uncommitted option or heads');
   if($phase==='option-gen-rollback'){
    ck($guard::rollback($lease)===true&&$state()===$original,'rollback restores option and all three heads');
   }else{
    ck($guard::commit($lease)===true,'option transaction committed');
    $now=$state();
    foreach($scopes as $key)ck(is_string($now['heads'][$key])&&preg_match('/^[a-f0-9]{64}$/D',$now['heads'][$key])&&$now['heads'][$key]!==$original['heads'][$key],'fresh committed head '.$key);
    ck(count(array_unique($now['heads']))===3,'distinct opaque generations');
    $bind($now['heads']);
    ck(get_option($single)===$now['value'],'native individual option reads current generation');
    ck(get_option($auto)==='old-auto'&&get_option($missing,'absent')==='absent','native positive and negative buckets consistent');
    if($phase==='option-gen-seed')ck(add_option('fixture_option_old_heads',$now['heads'],'','no'),'old option scope evidence saved');
   }
  }catch(Throwable $e){if((string)$wpdb->get_var('SELECT @@in_transaction')==='1')$guard::rollback($lease);throw $e;}
 }elseif($phase==='option-gen-observe'){
  $now=$state();$bind($now['heads']);
  ck($now['value']==='next-single'&&get_option($single)==='next-single','fresh option reader matches physical value');
  $bind(get_option('fixture_option_old_heads'));
  $found=null;ck(wp_cache_get($single,'options',true,$found)==='old-single'&&$found,'old individual option namespace isolated');
  $bind($now['heads']);
  ck(get_option($single)==='next-single','old namespace cannot contaminate current reader');
  ck($c::observe_term_generation($id)['state']==='HEAD_OBSERVED'&&$c::observe_resource_generation($id)['generation']===str_repeat('a',64),'term and post generation identities remain independent');
 }else throw new RuntimeException('Unknown option phase');
 $observer->close();return;
}
if(str_starts_with($phase,'option-outbox-')){
 require_once ABSPATH.'wp-content/plugins/mad4b-cache-lifecycle/includes/runtime.php';
 foreach(['database-topology','database-transaction-guard','resource-constraint-set','schema'] as $n)
  require_once '/package/includes/class-mad4b-scp-'.$n.'.php';
 $c=MAD4B_Cache_Lifecycle_V1::class;$guard=MAD4B_SCP_Database_Transaction_Guard::class;
 $capture=new ReflectionMethod($c,'capture_owned_option_generations');
 $persist=new ReflectionMethod($c,'persist_owned_option_intents');
 $name=new ReflectionMethod($c,'resource_generation_option');
 $observer=new wpdb(DB_USER,DB_PASSWORD,DB_NAME,DB_HOST);
 $url='https://fixture.invalid/option-dependent/';$route=$c::key($url);
 $url2='https://fixture.invalid/option-dependent-two/';$route2=$c::key($url2);
 $scopes=['alloptions','notoptions',$single];
 $state=static function()use($observer,$wpdb,$name,$scopes,$single,$c){
  $out=['value'=>$observer->get_var($observer->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name=%s",$single)),'heads'=>[]];
  foreach($scopes as $key)$out['heads'][$key]=$observer->get_var($observer->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name=%s",$name->invoke(null,$key,'options')));
  $out['ledger']=$observer->get_var($observer->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name=%s",$c::OPTION));
  return $out;
 };
 $recover=new ReflectionMethod($c,'recover_supported_object_intents');
 $readback=new ReflectionMethod($c,'observe_option_intent_readback');
 if($phase==='option-outbox-seed'){
  ck(add_option($c::OPTION,[],'','no'),'original ledger initialized');
  foreach($scopes as $key)wp_cache_delete($key,'options');
  ck(get_option($single)==='next-single'&&get_option($auto)==='old-auto'&&get_option($missing,'absent')==='absent','native unbound option scopes warmed before outbox writes');
  $found=null;
  foreach($scopes as $key){wp_cache_get($key,'options',true,$found);ck($found,'persistent scope warm '.$key);}
  ck(wp_cache_set('fixture_outbox_control','unrelated','options',120),'unrelated cache control warmed');
 }
 if(in_array($phase,['option-outbox-seed','option-outbox-rollback','option-outbox-commit','option-outbox-supersede'],true)){
  $original=$state();
  $intent=$c::build_route_intents([in_array($phase,['option-outbox-commit','option-outbox-supersede'],true)?$url2:$url],'native_option_change');
  $lease=$guard::begin('fixture_option_outbox',['outbox'],true);
  ck(is_array($lease),'original guard owns option outbox fixture');
  try{
   $locked=$wpdb->get_row($wpdb->prepare("SELECT option_id,option_value FROM {$wpdb->options} WHERE option_name=%s FOR UPDATE",$single),ARRAY_A);
   ck((int)$locked['option_id']>0&&$locked['option_value']===$original['value'],'exact option source locked');
   $before=$capture->invoke(null,$lease,$single);
   ck(is_array($before)&&count($before)===3,'complete generation preimage captured');
   $bad=$intent; $bad[array_key_first($bad)]['reason']='unqualified';
   ck(!$persist->invoke(null,$lease,$bad,$single,$before)&&$capture->invoke(null,$lease,$single)===$before,'invalid route plan refused before generation changes');
   $next=$phase==='option-outbox-seed'?'outbox-one':($phase==='option-outbox-supersede'?'outbox-three':'outbox-two');
   ck($wpdb->query($wpdb->prepare("UPDATE {$wpdb->options} SET option_value=%s WHERE option_id=%d AND BINARY option_value=BINARY %s",$next,$locked['option_id'],$original['value']))===1,'exact fixture option updated');
   ck($persist->invoke(null,$lease,$intent,$single,$before),'shared ledger participant persists all three object intents');
   ck($state()===$original,'independent connection sees neither source heads nor ledger before commit');
   if($phase==='option-outbox-rollback'){
    ck($guard::rollback($lease)===true&&$state()===$original,'rollback restores source all heads and ledger bytes');
   }else{
    ck($guard::commit($lease)===true,'source heads and ledger committed together');
    $now=$state();$ledger=unserialize($now['ledger'],['allowed_classes'=>false]);
    ck($now['value']===$next,'independent committed source value');
    foreach($scopes as $key){
     $object='object:options:'.hash('sha256',$key);$r=$ledger[$object]??[];
     ck($now['heads'][$key]!==$original['heads'][$key]&&($r['group']??null)==='options'&&($r['key']??null)===$key&&$r['state']==='OBJECT_INVALIDATION_PENDING'&&$r['generation']===$now['heads'][$key],'committed typed object intent and head '.$key);
     if(in_array($phase,['option-outbox-commit','option-outbox-supersede'],true)){
      $routes=[$route,$route2];sort($routes,SORT_STRING);
      $old=unserialize($original['ledger'],['allowed_classes'=>false])[$object];
      ck($r['route_keys']===$routes&&$r['revision']!==$old['revision'],'superseded object retains both route fences '.$key);
      if($phase==='option-outbox-supersede')ck($old['state']==='OBJECT_READBACK_PENDING'&&!isset($r['deletion_observation'],$r['readback_observation'])&&$old['generation']!==$r['generation'],'new generation discards old deletion evidence '.$key);

     }
    }
   }
  }catch(Throwable $e){if((string)$wpdb->get_var('SELECT @@in_transaction')==='1')$guard::rollback($lease);throw $e;}
 }elseif($phase==='option-outbox-observe'){
  $now=$state();$ledger=$c::read_route_ledger();
  ck($now['value']==='outbox-two'&&count($ledger)===5,'fresh process recovers three object and two route intents');
  $calls=[];add_action('litespeed_purge_url',static function($u)use(&$calls){$calls[]=$u;});
  $out=$c::recover_ready_delivery();
  ck($out['object_cache_observation']['deferred_typed']===3&&$out['object_cache_observation']['pending']===3,'legacy worker holds unqualified option objects');
  ck($out['returned']===0&&$calls===[]&&$c::read_route_ledger()===$ledger,'both dependent routes remain fenced without cache dispatch');
  $other='https://fixture.invalid/option-unrelated/';
  ck($c::queue_urls([$other])===[$other]&&$calls===[$other],'unrelated route remains deliverable');
 }elseif($phase==='option-outbox-outage'){
  $prior=$c::read_route_ledger();
  ck(!file_exists('/fixture-socket/memcached.sock'),'option recovery backend socket unavailable');
  $result=$recover->invoke(null,3,true);
  ck($result['unconfirmed_absence']===3&&$result['pending']===3&&$c::read_route_ledger()===$prior,'outage retains all exact typed object revisions');
  ck($state()['value']==='outbox-two','outage does not replay committed option mutation');
 }elseif($phase==='option-outbox-recover'){
  $calls=[];add_action('litespeed_purge_url',static function($u)use(&$calls){$calls[]=$u;});
  ck(get_option($single)==='next-single','restored backend retains stale preimage');
  $result=$recover->invoke(null,1,true);
  ck($result['observed_absent']===1&&$result['pending']===3&&!$result['provider_receipt_verified'],'bounded candidate deletion confirms one observation');
  $out=$c::recover_ready_delivery();
  ck($out['returned']===0&&$calls===[],'remaining object intents fence dependent routes');
  $result=$recover->invoke(null,3,true);
  ck($result['observed_absent']===2&&$result['pending']===3&&!$result['provider_receipt_verified'],'remaining typed cache keys removed but verification fences retained');
  ck($calls===[],'candidate object recovery does not dispatch route hooks');
  $ledger=$c::read_route_ledger();$now=$state();
  foreach($scopes as $key){
   $row=$ledger['object:options:'.hash('sha256',$key)];
   $observation=$row['deletion_observation'];
   ck($row['state']==='OBJECT_READBACK_PENDING'&&$observation['generation']===$now['heads'][$key]&&$observation['revision']===$row['revision']&&!$observation['independent_readback_verified']&&!$observation['provider_receipt_verified'],'durable exact deletion evidence '.$key);
  }
  ck($recover->invoke(null,3,true)['observed_absent']===0&&$c::read_route_ledger()===$ledger,'observed deletion is not repeated');
  ck($readback->invoke(null,'object:options:'.hash('sha256',$single))['state']==='READBACK_UNQUALIFIED'&&$c::read_route_ledger()===$ledger,'same request cannot attest independent observation');


  $found=null;ck(wp_cache_get('fixture_outbox_control','options',true,$found)==='unrelated'&&$found,'unrelated option cache key preserved');
 }elseif($phase==='option-outbox-verify'){
  $now=$state();
  $object='object:options:'.hash('sha256',$single);
  ck(wp_cache_set($single,'delayed-stale-fill','options',120),'delayed stale cache fill injected');
  $result=$readback->invoke(null,$object);
  ck($result['state']==='READBACK_DRIFT_OBSERVED'&&$result['mutation_performed']&&!$result['release_qualified'],'independent stale fill detected and held');
  ck($c::read_route_ledger()[$object]['readback_observation']['state']==='READBACK_DRIFT_OBSERVED','drift evidence durable');
  ck(wp_cache_delete($single,'options'),'fixture removes stale fill for parity observation');
  ck($now['value']==='outbox-two'&&get_option($single)===$now['value'],'independent native readback matches physical option');
  ck(get_option($auto)==='old-auto'&&get_option($missing,'absent')==='absent','positive and negative option buckets read correctly');
  foreach($scopes as $key){
   $objectKey='object:options:'.hash('sha256',$key);
   $result=$readback->invoke(null,$objectKey);
   $r=$c::read_route_ledger()[$objectKey];
   $obs=$r['readback_observation']??[];
   ck($result['state']==='READBACK_MATCH_OBSERVED'&&$result['mutation_performed']&&!$result['release_qualified'],'independent physical cache parity '.$key);
   ck(($obs['generation']??null)===$r['generation']&&($obs['revision']??null)===$r['revision']&&$obs['request']!==$r['deletion_observation']['request']&&$obs['connection']!==$r['deletion_observation']['connection']&&!$obs['delayed_fill_excluded'],'readback evidence bound to distinct request and revision '.$key);
  }

  $calls=[];add_action('litespeed_purge_url',static function($u)use(&$calls){$calls[]=$u;});
  $out=$c::recover_ready_delivery();sort($calls);
  $expected=[$url,$url2];sort($expected);
  ck($out['returned']===0&&$calls===[],'independent fixture readback does not silently release unverified durable barrier');
  $ledger=$c::read_route_ledger();
  foreach($scopes as $key)ck($ledger['object:options:'.hash('sha256',$key)]['state']==='OBJECT_READBACK_PENDING','fresh process retains verification fence '.$key);
  $other='https://fixture.invalid/option-unrelated-after-observation/';
  ck($c::queue_urls([$other])===[$other]&&$calls===[$other],'verification barrier remains scoped to dependent routes');
 }elseif($phase==='option-outbox-reject'){
  $prior=$c::read_route_ledger();
  $object='object:options:'.hash('sha256',$single);
  $bucket='object:options:'.hash('sha256','notoptions');
  // Disposable fault injection: head changed without the normal ledger participant.
  ck($wpdb->query($wpdb->prepare("UPDATE {$wpdb->options} SET option_value=%s WHERE option_name=%s",str_repeat('f',64),$name->invoke(null,$single,'options')))===1,'fixture head drift injected');
  ck(wp_cache_set($single,'fixture-stale-control','options',120),'stale generation control warmed');
  wp_cache_delete('notoptions','options');
  $found=null;wp_cache_get('notoptions','options',true,$found);
  ck($found===false,'negative bucket already absent before recovery');
  $result=$recover->invoke(null,3,true);
  $current=$c::read_route_ledger();
  ck($result['failed']>=2&&$result['unconfirmed_absence']>=1&&$current[$object]===$prior[$object]&&$current[$bucket]===$prior[$bucket],'head drift and prior absence retain exact pending revisions');
  ck(wp_cache_get($single,'options',true,$found)==='fixture-stale-control'&&$found,'drifted generation is not deleted');
  $calls=[];add_action('litespeed_purge_url',static function($u)use(&$calls){$calls[]=$u;});
  ck($c::recover_ready_delivery()['returned']===0&&$calls===[],'unconfirmed observations cannot release dependent routes');
 }else throw new RuntimeException('Unknown option outbox phase');
 $observer->close();return;
}
if(str_starts_with($phase,'option-race-')){
 require_once ABSPATH.'wp-content/plugins/mad4b-cache-lifecycle/includes/runtime.php';
 $c=MAD4B_Cache_Lifecycle_V1::class;
 $snapshot=new ReflectionMethod($c,'observe_option_namespace');
 $nativeScope=($argv[2]??'')==='memcached-option-reader';
 if($nativeScope)foreach(['database-topology','database-transaction-guard','resource-constraint-set','schema'] as $n)
  require_once '/package/includes/class-mad4b-scp-'.$n.'.php';
 $guard=MAD4B_SCP_Database_Transaction_Guard::class;
 $openScope=new ReflectionMethod($c,'open_option_read_scope');
 $closeScope=new ReflectionMethod($c,'close_option_read_scope');
 $resolveScope=new ReflectionMethod($c,'resolve_option_read_scope_key');

 $name=new ReflectionMethod($c,'resource_generation_option');
 $bind=static function($heads){$GLOBALS['fixture_option_heads']=$heads;};
 if($phase==='option-race-native-seed'){
  ck($earlyCodecLoaded,'shared identity codec loaded before WordPress cache bootstrap');
  ck(MAD4B_SCP_Schema::install_or_upgrade()===true,'original transaction guard schema installed in fixture');
  $codec=MAD4B_Cache_Generation_Identity_V1::class;$g=str_repeat('a',64);
  ck($codec::key(101,'post_meta',$g)!==$codec::key(101,'term_meta',$g),'typed metadata key separation');
  ck($codec::key($single,'options',$g)!==$codec::key($single,'options',str_repeat('b',64)),'generation keys distinct');
  ck($codec::key($c::OPTION,'options',$g)===null&&$codec::key($single,'options','invalid')===null,'reserved and malformed namespaces rejected');
  ck(strlen($codec::key($single,'options',$g))<100,'bounded provider key input');
  $custom='fixture_jet_meta_101';
  $customName=$codec::option_name($custom,'jet_engine_custom_tables');
  ck(is_string($customName)&&$customName!==$codec::option_name($custom,'options'),'custom native key has separate physical head namespace');
  ck($codec::key($custom,'jet_engine_custom_tables',$g)!==$codec::key($custom,'options',$g)&&$codec::key($custom,'jet_engine_custom_tables',$g)!==$codec::key('fixture_other_101','jet_engine_custom_tables',$g),'custom typed cache identity separates group and table');
  ck($codec::key($custom,'jet_engine_custom_tables',$g)!==$codec::key($custom,'jet_engine_custom_tables',str_repeat('b',64)),'custom cache epochs are distinct');
  ck($codec::option_name('fixture_jet_meta_0101','jet_engine_custom_tables')===null&&$codec::option_name('fixture.bad_101','jet_engine_custom_tables')===null&&$codec::option_name(101,'jet_engine_custom_tables')===null,'malformed native custom identity rejected');
  $captureCustom=new ReflectionMethod($c,'capture_owned_metadata_generation');
  $advanceCustom=new ReflectionMethod($c,'advance_owned_generation');
  $independent=new wpdb(DB_USER,DB_PASSWORD,DB_NAME,DB_HOST);
  $readHead=static fn()=>$independent->get_var($independent->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name=%s",$customName));
  try {
   $lease=$guard::begin('fixture_custom_generation_rollback',['outbox'],true,'REPEATABLE READ');
   ck(is_array($lease),'original guard owns custom generation fixture');
   $prior=$captureCustom->invoke(null,$lease,$custom,'jet_engine_custom_tables');
   ck(is_array($prior)&&$prior['custom_key']===$custom&&$prior['head']['state']==='HEAD_ABSENT','typed custom generation preimage captured');
   ck(!$advanceCustom->invoke(null,$lease,$custom,$prior['connection_id'],$prior,'options'),'custom generation preimage rejected in option scope');
   ck($advanceCustom->invoke(null,$lease,$custom,$prior['connection_id'],$prior,'jet_engine_custom_tables')&&$readHead()===null,'uncommitted custom generation invisible independently');
   ck($guard::rollback($lease)===true&&$readHead()===null,'custom generation rollback restores absent head');
   $lease=$guard::begin('fixture_custom_generation_commit',['outbox'],true,'REPEATABLE READ');
   ck(is_array($lease),'fresh custom generation lease');
   $prior=$captureCustom->invoke(null,$lease,$custom,'jet_engine_custom_tables');
   ck($advanceCustom->invoke(null,$lease,$custom,$prior['connection_id'],$prior,'jet_engine_custom_tables'),'shared original head participant advances custom scope');
   $next=$captureCustom->invoke(null,$lease,$custom,'jet_engine_custom_tables');
   ck($guard::commit($lease)===true&&$readHead()===$next['head']['generation'],'custom generation commit independently observed');
  } finally {$independent->close();}

  ck(($argv[2]??'')==='memcached-option-reader'&&extension_loaded('memcached')&&class_exists('MAD4B_CI_Memcached_Object_Cache',false)&&wp_using_ext_object_cache(),'isolated Memcached fixture driver usable');
  ck(update_option($single,'outbox-three',false),'synthetic race source prepared');
  foreach(['alloptions','notoptions',$single] as $key)
   ck($wpdb->query($wpdb->prepare("INSERT INTO {$wpdb->options} (option_name,option_value,autoload) VALUES (%s,%s,'no')",$name->invoke(null,$key,'options'),bin2hex(random_bytes(32))))===1,'native race head seeded '.$key);
  ck(is_array($snapshot->invoke(null,$single)),'complete physical namespace observed');
 }elseif($phase==='option-race-overlap'){
  ck($snapshot->invoke(null,'alloptions')===null&&$snapshot->invoke(null,$c::OPTION)===null,'invalid source namespace rejected');
  ck($wpdb->query('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ')!==false,'reader isolation configured');
  $readerLease=$nativeScope?$guard::begin('fixture_option_reader',['outbox'],true,'REPEATABLE READ'):null;
  ck($nativeScope?is_array($readerLease):$wpdb->query('START TRANSACTION')!==false,'old option reader begins repeatable read');
  $writer=new wpdb(DB_USER,DB_PASSWORD,DB_NAME,DB_HOST);
  try{
   $old=$snapshot->invoke(null,$single);
   ck(is_array($old)&&$old['transaction_active']&&count($old['heads'])===3&&!$old['cache_binding_qualified'],'old reader observes three heads in one snapshot');
   if(($argv[2]??'')==='memcached-option-reader'){
    ck($openScope->invoke(null,$single,$readerLease),'actual reader transaction opens bounded generation scope');
    ck(!$openScope->invoke(null,$single,$readerLease),'nested scope cannot replace captured heads');
    $GLOBALS['fixture_scoped_resolver']=$resolveScope;
    ck($resolveScope->invoke(null,$single)['state']==='BOUND'&&$resolveScope->invoke(null,'fixture_unrelated')['state']==='UNBOUND','bound and unrelated keys distinguished');
    $reader=$wpdb;
    try{
     $wpdb=$writer;
     ck($resolveScope->invoke(null,$single)['state']==='SCOPE_INVALID','replacement database connection invalidates scope');
    }finally{$wpdb=$reader;}
    ck($resolveScope->invoke(null,$single)['state']==='BOUND','original reader remains bound');
    $queries=[];
    $trace=static function($sql)use(&$queries){$queries[]=$sql;return $sql;};
    $q=$wpdb->num_queries;
    add_filter('query',$trace);
    try{$result=$resolveScope->invoke(null,$single);}
    finally{remove_filter('query',$trace);}
    $count=$wpdb->num_queries-$q;
    ck($result['state']==='BOUND'&&$count>0&&$count<=32,'bound resolution uses bounded continuity checks: '.$count);
    foreach($queries as $sql){
     ck(!preg_match('/\b(?:INSERT|UPDATE|DELETE|REPLACE|ALTER|DROP|CREATE)\b/i',$sql)&&stripos($sql,$wpdb->options)===false,'continuity check neither rereads option heads nor mutates source');
    }

   }else $bind($old['heads']);
   ck($raw($single)==='outbox-three','old snapshot source preimage');
   foreach(array_keys($old['heads']) as $key)wp_cache_delete($key,'options');
   ck($writer->query('START TRANSACTION')!==false,'independent option writer begins');
   ck($writer->query($writer->prepare("UPDATE {$wpdb->options} SET option_value=%s,autoload='yes' WHERE option_name=%s AND BINARY option_value=BINARY %s",'race-current',$single,'outbox-three'))===1,'fixture writer changes option and autoload membership');
   foreach($old['heads'] as $key=>$head){
    $new=bin2hex(random_bytes(32));
    ck($writer->query($writer->prepare("UPDATE {$wpdb->options} SET option_value=%s WHERE option_name=%s AND BINARY option_value=BINARY %s",$new,$name->invoke(null,$key,'options'),$head))===1,'fixture writer rotates exact head '.$key);
   }
   ck($writer->query('COMMIT')!==false,'fixture source and three heads commit together');
   ck($snapshot->invoke(null,$single)===$old,'old reader snapshot retains all three prior heads');
   ck(get_option($single)==='outbox-three','late old native option read after writer commit');
   ck(get_option($missing,'absent')==='absent','late negative bucket read in old namespace');
   $found=null;$cached=wp_cache_get($single,'options',true,$found);
   ck($found&&$cached==='outbox-three','old individual key populated after commit');
   $bucket=wp_cache_get('alloptions','options',true,$found);
   ck($found&&!isset($bucket[$single]),'old autoload membership populated after commit');
   ck($nativeScope?$guard::rollback($readerLease)===true:$wpdb->query('ROLLBACK')!==false,'old reader snapshot ends');
   if(($argv[2]??'')==='memcached-option-reader'){
    // Keep the provider seam active through the next native preflight.
    $newLease=$guard::begin('fixture_option_reader_next',['outbox'],true);
    ck(is_array($newLease),'next owner preflight succeeds without manual scope closure');
    ck($resolveScope->invoke(null,$single)['state']==='UNBOUND','closed owner automatically retires old namespace');
    ck($guard::rollback($newLease)===true,'new reader transaction closed');
    ck(!$openScope->invoke(null,$single,$readerLease),'autocommit cannot open bounded reader scope');
    ck($wpdb->query('SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED')!==false,'fixture configures read committed');
    $newLease=$guard::begin('fixture_option_reader_rc',['outbox'],true);
    ck(is_array($newLease),'fixture opens read committed transaction');
    ck(!$openScope->invoke(null,$single,$newLease),'read committed cannot establish repeatable snapshot binding');
    ck($guard::rollback($newLease)===true,'unqualified read transaction closed');
    ck($wpdb->query('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ')!==false,'restore repeatable read for identical-head test');
    // A next-transaction READ COMMITTED override can coexist with an
    // apparently repeatable-read session default. No default-based grant.
    ck($wpdb->query('SET TRANSACTION ISOLATION LEVEL READ COMMITTED')!==false,'fixture sets one-shot read committed override');
    $implicit=$guard::begin('fixture_implicit_isolation',['outbox'],true);
    ck(is_array($implicit)&&!$openScope->invoke(null,$single,$implicit),'implicit transaction rejected despite repeatable-read session default');
    ck($guard::rollback($implicit)===true,'implicit transaction ends');
    ck($wpdb->query('SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED')!==false,'fixture session default read committed');
    $leaseA=$guard::begin('fixture_scope_a',['outbox'],true,'REPEATABLE READ');
    ck(is_array($leaseA)&&$openScope->invoke(null,$single,$leaseA),'new owner opens scope on current heads');
    $wrongIsolation=$leaseA;$wrongIsolation['requested_isolation']=null;
    ck(!$guard::lease_is_current($wrongIsolation),'changed isolation identity rejected by guard');

    $same=$snapshot->invoke(null,$single);
    $badLease=$leaseA;$badLease['token']=str_repeat('0',32);
    ck(is_wp_error($guard::rollback($badLease))&&$resolveScope->invoke(null,$single)['state']==='BOUND','invalid owner cannot close active binding');
    ck($guard::commit($leaseA)===true,'first owner commits');
    ck($guard::lease_termination_state($leaseA)==='COMMIT_VERIFIED'&&$guard::lease_termination_state($wrongIsolation)==='UNKNOWN','retired lease identity includes explicit isolation');

    $q=$wpdb->num_queries;
    ck($resolveScope->invoke(null,$single)['state']==='UNBOUND'&&$wpdb->num_queries===$q,'commit retires scope without extra SQL');
    $leaseB=$guard::begin('fixture_scope_b',['outbox'],true,'REPEATABLE READ');
    ck(is_array($leaseB)&&$snapshot->invoke(null,$single)===$same,'second owner has identical connection and heads');
    ck($openScope->invoke(null,$single,$leaseB),'second owner opens new scope without explicit close');
    // Isolated fault: remove the continuity marker while lease is still current.
    $marker=(new ReflectionProperty($guard,'owned_marker'))->getValue();
    ck($wpdb->query('RELEASE SAVEPOINT '.$marker)!==false,'fixture continuity marker removed');
    ck($resolveScope->invoke(null,$single)['state']==='SCOPE_INVALID'&&$resolveScope->invoke(null,$single)['state']==='SCOPE_INVALID','lost marker stays held under current owner');
    ck(is_wp_error($guard::rollback($leaseB)),'lost owner marker prevents rollback of unknown transaction');
    ck($resolveScope->invoke(null,$single)['state']==='SCOPE_INVALID','unknown termination retains invalidated scope');
    ck($wpdb->query('ROLLBACK')!==false,'fixture explicitly ends its own test transaction');
    // Fixture cleanup only; no production path to release an uncertain scope.
    $closeScope->invoke(null);

   }
   unset($GLOBALS['fixture_option_heads']);
   ck(add_option('fixture_option_race_old_heads',$old['heads'],'','no'),'fixture prior namespace retained for independent inspection');
  }finally{
   if((string)$wpdb->get_var('SELECT @@in_transaction')==='1')$wpdb->query('ROLLBACK');
   if((string)$writer->get_var('SELECT @@in_transaction')==='1')$writer->query('ROLLBACK');
   $closeScope->invoke(null);
   unset($GLOBALS['fixture_scoped_resolver']);
   $writer->close();
  }
 }elseif($phase==='option-race-observe'){
  $old=get_option('fixture_option_race_old_heads');
  $new=$snapshot->invoke(null,$single);
  ck(is_array($new)&&!$new['transaction_active']&&$new['heads']!==$old,'fresh request observes current namespace');
  foreach($old as $key=>$head)ck($new['heads'][$key]!==$head,'fresh namespace distinct '.$key);
  $bind($new['heads']);
  ck(get_option($single)==='race-current'&&$raw($single)==='race-current','fresh native reader matches committed autoload option');
  $found=null;$bucket=wp_cache_get('alloptions','options',true,$found);
  ck($found&&$bucket[$single]==='race-current','fresh positive bucket contains current membership');
  $bind($old);
  ck(wp_cache_get($single,'options',true,$found)==='outbox-three'&&$found,'late old fill remains in obsolete individual namespace');
  $bucket=wp_cache_get('alloptions','options',true,$found);
  ck($found&&!isset($bucket[$single]),'obsolete positive bucket remains isolated');
  $bind($new['heads']);
  ck(get_option($single)==='race-current','obsolete namespace does not contaminate current native read');
 }elseif($phase==='option-race-native-api'){
  $current=$snapshot->invoke(null,$single);$bind($current['heads']);
  $key=$single;$found=null;
  ck(wp_cache_set($key,'v1','options',120)&&wp_cache_get($key,'options',true,$found)==='v1'&&$found,'native set and get share namespace');
  ck(wp_cache_replace($key,'v2','options',120)&&wp_cache_get($key,'options',true,$found)==='v2','native replace shares namespace');
  ck(wp_cache_delete($key,'options')&&wp_cache_add($key,'v3','options',120),'native delete and add share namespace');
  ck((wp_cache_get_multiple([$key],'options',true)[$key]??null)==='v3','native multi-get shares namespace');
  ck((wp_cache_set_multiple([$key=>'v4'],'options',120)[$key]??false)===true,'native multi-set shares namespace');
  ck((wp_cache_delete_multiple([$key],'options')[$key]??false)===true,'native multi-delete shares namespace');
  ck((wp_cache_add_multiple([$key=>'v5'],'options',120)[$key]??false)===true,'native multi-add shares namespace');
  $bind(get_option('fixture_option_race_old_heads'));
  ck(wp_cache_get($key,'options',true,$found)==='outbox-three'&&$found,'native API operations leave obsolete namespace intact');
  $bind($current['heads']);
  ck(wp_cache_get($key,'options',true,$found)==='v5'&&$found,'native API operations address only current namespace');
  $encoded=MAD4B_Cache_Generation_Identity_V1::key($key,'options',$current['heads'][$key]);
  ck(wp_cache_get($encoded,'options',true,$found)===false&&!$found,'unbound encoded-looking key cannot read bound data');
  ck(wp_cache_set($encoded,'unbound-sentinel','options',120),'unbound encoded-looking key writes independent value');
  ck(wp_cache_get($key,'options',true,$found)==='v5'&&$found,'unbound write cannot overwrite bound data');
  ck(wp_cache_delete($encoded,'options'),'unbound encoded-looking key deleted');
  ck(wp_cache_get($key,'options',true,$found)==='v5'&&$found,'unbound delete cannot remove bound data');

 }else throw new RuntimeException('Unknown option race phase');
 return;
}
if(str_starts_with($phase,'option-writer-')){
 require_once ABSPATH.'wp-content/plugins/mad4b-cache-lifecycle/includes/runtime.php';
 foreach(['database-topology','database-transaction-guard','resource-constraint-set','schema'] as $n)
  require_once '/package/includes/class-mad4b-scp-'.$n.'.php';
 $c=MAD4B_Cache_Lifecycle_V1::class;$guard=MAD4B_SCP_Database_Transaction_Guard::class;
 $capture=new ReflectionMethod($c,'capture_owned_option_generations');
 $persist=new ReflectionMethod($c,'persist_owned_option_intents');
 $snapshot=new ReflectionMethod($c,'observe_option_namespace');
 $name=new ReflectionMethod($c,'resource_generation_option');
 $openWriter=new ReflectionMethod($c,'open_option_write_scope');
 $openReader=new ReflectionMethod($c,'open_option_read_scope');
 $resolve=new ReflectionMethod($c,'resolve_option_read_scope_key');
 $property=new ReflectionProperty($c,'option_read_scope');
 $sample=new ReflectionMethod($c,'option_outcome_sample');
 $outcome=new ReflectionMethod($c,'observe_option_outcome');
 require_once '/package/includes/class-mad4b-scp-durable-execution.php';
 define('MAD4B_SCP_RESTORE_EPOCH_PATH','/fixture-epoch/owned/restore.json');
 require_once '/package/includes/class-mad4b-scp-site-profile.php';
 require_once '/package/includes/class-mad4b-scp-restore-epoch.php';
 $epochClass=MAD4B_SCP_Restore_Epoch::class;
 $epochBound=new ReflectionMethod($c,'observe_epoch_bound_option_outcome');
 if(!defined('MAD4B_SCP_DIR'))define('MAD4B_SCP_DIR','/package/');
 require_once '/package/includes/class-mad4b-scp-audit.php';
 require_once '/package/includes/class-mad4b-scp-authorization.php';
 $checkpointBound=new ReflectionMethod($c,'observe_checkpoint_bound_option_outcome');
 $ability='mad4b/fixture-native-option-delete';


 $claimBound=new ReflectionMethod($c,'observe_claim_bound_option_outcome');
 $durable=MAD4B_SCP_Durable_Execution::class;
 $claim=['scope_key'=>hash('sha256','fixture:option:fixture_writer_membership'),'idempotency_key'=>'fixture-native-delete',
  'request_sha256'=>hash('sha256','fixture:delete:fixture_writer_membership'),'claim_epoch'=>1];
 $claimTable=MAD4B_SCP_Schema::tables()['idempotency'];
 $readClaim=static fn()=>$durable::observe_pending_claim($claim['scope_key'],$claim['idempotency_key'],$claim['request_sha256'],$claim['claim_epoch']);



 // Fault injection at the wpdb response boundary, after a real SQL
 // COMMIT has succeeded. Do not change the original guard or DB server.
 class Fixture_Lost_Commit_WPDB extends wpdb {
  public bool $loseCommitResponse=false;
  public int $commitsSent=0;
  public function query($query){
   if($this->loseCommitResponse&&$query==='COMMIT'){
    $this->loseCommitResponse=false;
    ++$this->commitsSent;
    $result=parent::query($query);
    if($result===false)throw new RuntimeException('fixture SQL COMMIT failed before injection');
    $this->last_error='fixture: lost response after successful server commit';
    return false;
   }
   return parent::query($query);
  }
 }
 if($phase==='option-writer-delete'){
  $owner=$wpdb;
  $wpdb=new Fixture_Lost_Commit_WPDB(DB_USER,DB_PASSWORD,DB_NAME,DB_HOST);
  $wpdb->set_prefix($owner->prefix);
 }
 $key='fixture_writer_membership';
 $scopes=['alloptions','notoptions',$key];
 $bind=static function($heads){$GLOBALS['fixture_option_heads']=$heads;};
 $observer=new wpdb(DB_USER,DB_PASSWORD,DB_NAME,DB_HOST);
 $observer->set_prefix($wpdb->prefix);
 $independent=static function($pre,$post)use($observer,$outcome){
  global $wpdb;$owner=$wpdb;
  try{$wpdb=$observer;return $outcome->invoke(null,$pre,$post);}
  finally{$wpdb=$owner;}
 };

 $state=static function($db)use($wpdb,$key,$scopes,$name,$c){
  $row=$db->get_row($db->prepare("SELECT option_id,option_name,option_value,autoload FROM {$wpdb->options} WHERE option_name=%s",$key),ARRAY_A);
  $heads=[];
  foreach($scopes as $k)$heads[$k]=$db->get_var($db->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name=%s",$name->invoke(null,$k,'options')));
  $ledger=$db->get_var($db->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name=%s",$c::OPTION));
  return ['row'=>$row,'heads'=>$heads,'ledger'=>$ledger];
 };
 if($phase==='option-writer-seed'){
  ck(add_option($c::OPTION,[],'','no'),'native writer original ledger initialized');
  populate_roles();
  $uid=wp_insert_user(['user_login'=>'fixture_outcome_admin','user_pass'=>wp_generate_password(),'role'=>'administrator']);
  ck(!is_wp_error($uid)&&$uid>0,'isolated claim review administrator created');
  wp_set_current_user($uid);
  ck($epochClass::observe_existing_material()===null&&!file_exists(MAD4B_SCP_RESTORE_EPOCH_PATH),'read-only review does not initialize missing epoch');
  $site=MAD4B_SCP_Site_Profile::class;$environment=$site::current_environment();$origin=$site::current_origin();
  $profile=['contract'=>$site::CONTRACT,'version'=>$site::VERSION,'site_uuid'=>wp_generate_uuid4(),'revision'=>1,
   'environment'=>$environment,'canonical_origin'=>$origin,'display_name'=>'Isolated cache epoch fixture','chatgpt_app_id'=>'',
   'oauth_user_ids'=>[$uid],'related_origins'=>[$environment=>$origin],
   'features'=>['oauth'=>false,'skills'=>false,'write'=>false,'production_write_confirmed'=>false,'provider_isolation'=>false,'managed_runtime'=>false,'acceptance'=>false],
   'legacy_agent_slug'=>'','legacy_zero_touch'=>false,'created_at'=>gmdate('c'),'updated_at'=>gmdate('c')];
  ck(update_option($site::OPTION,$profile,false),'isolated non-write site profile stored');
  $site::reset_cache();
  ck($site::origin_enrolled(),'isolated origin identity matches');
  $epoch=$epochClass::material();
  ck(is_array($epoch)&&$epoch['epoch']===1&&$epochClass::observe_existing_material()===$epoch,'original external epoch and physical binding match');


  ck($wpdb->query($wpdb->prepare("INSERT INTO {$wpdb->options} (option_name,option_value,autoload) VALUES (%s,%s,'no')",$name->invoke(null,$key,'options'),bin2hex(random_bytes(32))))===1,'native writer individual generation initialized');
  $head=$snapshot->invoke(null,$key);ck(is_array($head),'native writer scope heads exist');
  $bind($head['heads']);
  ck(get_option($key,'missing')==='missing','original negative membership warmed');
  $found=null;$negative=wp_cache_get('notoptions','options',true,$found);
  ck($found&&($negative[$key]??false)===true,'negative bucket holds missing option');
  unset($GLOBALS['fixture_option_heads']);
 }elseif($phase==='option-writer-verify'){
  $now=$state($observer);$current=$snapshot->invoke(null,$key);
  ck($now['row']===null&&is_array($current),'independent final source absent with current heads');
  $bind($current['heads']);
  ck(get_option($key,'missing')==='missing','fresh native read after deletion returns missing');
  $found=null;$bucket=wp_cache_get('notoptions','options',true,$found);
  ck($found&&($bucket[$key]??false)===true,'current negative membership is correct');
  $ledger=$c::read_route_ledger();
  foreach($scopes as $k){
   $row=$ledger['object:options:'.hash('sha256',$k)]??[];
   ck(($row['generation']??null)===$now['heads'][$k]&&$row['state']==='OBJECT_INVALIDATION_PENDING','final typed intent matches current head '.$k);
  }
  unset($GLOBALS['fixture_option_heads']);
  [$pre,$post]=get_option('fixture_writer_outcome_witness');
  ck($readClaim()['state']==='PENDING_CLAIM_UNAVAILABLE','unauthenticated pending claim review denied');
  $admin=get_user_by('login','fixture_outcome_admin');
  ck($admin instanceof WP_User,'fixture claim administrator recovered');
  wp_set_current_user($admin->ID);
  ck(current_user_can('manage_options'),'native administrator capability verified');
  $row=$readClaim();
  ck($row['state']==='PENDING_CLAIM_OBSERVED'&&!$row['authorizing']&&!$row['execution_ready'],'original durable pending claim recovered');
  $review=$claimBound->invoke(null,$claim,$pre,$post);
  ck($review['state']==='POSTIMAGE_OBSERVED'&&$review['claim_row_sha256']===$row['claim_row_sha256']&&!$review['provider_postcondition_certified']&&!$review['replay_allowed']&&!$review['release_qualified'],'physical witness associated with stable pending claim without certification');
  $bad=$claim;$bad['claim_epoch']=2;
  ck($claimBound->invoke(null,$bad,$pre,$post)['state']==='CLAIM_OUTCOME_UNRESOLVED','wrong claim epoch rejected');
  $bad=$claim;$bad['request_sha256']=str_repeat('f',64);
  ck($claimBound->invoke(null,$bad,$pre,$post)['state']==='CLAIM_OUTCOME_UNRESOLVED','wrong request identity rejected');
  ck($row===$readClaim(),'review leaves original durable pending claim unchanged');
  $epoch=get_option('fixture_writer_epoch_witness');
  ck(is_array($epoch)&&$epochClass::observe_existing_material()===$epoch,'fresh process observes captured external and physical epoch');
  $review=$epochBound->invoke(null,$claim,$pre,$post,$epoch);
  ck($review['state']==='POSTIMAGE_OBSERVED'&&!$review['operation_provenance_verified']&&!$review['release_qualified'],'epoch bound review retains non-authorizing state');
  $wrongEpoch=$epoch;$wrongEpoch['epoch']++;
  ck($epochBound->invoke(null,$claim,$pre,$post,$wrongEpoch)['state']==='EPOCH_OUTCOME_UNRESOLVED','different epoch rejected');
  $raw=$wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name=%s",$epochClass::OPTION));
  $badBinding=unserialize($raw,['allowed_classes'=>false]);$badBinding['epoch']++;
  ck($wpdb->update($wpdb->options,['option_value'=>serialize($badBinding)],['option_name'=>$epochClass::OPTION])===1,'fixture physical epoch drift injected without cache eviction');
  ck($epochClass::observe_existing_material()===null&&$epochBound->invoke(null,$claim,$pre,$post,$epoch)['state']==='EPOCH_OUTCOME_UNRESOLVED','physical epoch drift rejected despite cached native binding');
  ck($wpdb->update($wpdb->options,['option_value'=>$raw],['option_name'=>$epochClass::OPTION])===1,'exact isolated epoch bytes restored');
  ck($epochClass::observe_existing_material()===$epoch,'restored physical epoch corroborated');
  $attempt=get_option('fixture_writer_attempt_witness');
  $review=$checkpointBound->invoke(null,$attempt,$ability,$claim,$pre,$post,$epoch);
  ck($review['state']==='POSTIMAGE_OBSERVED'&&$review['local_checkpoint_matched']&&!$review['operation_provenance_verified']&&!$review['external_anchor_verified'],'original local checkpoint matches exact outcome material');
  ck($checkpointBound->invoke(null,str_repeat('0',64),$ability,$claim,$pre,$post,$epoch)['state']==='CHECKPOINT_OUTCOME_UNRESOLVED','unknown attempt denied');
  $wrong=$pre;$wrong['sha256']=str_repeat('a',64);
  ck($checkpointBound->invoke(null,$attempt,$ability,$claim,$wrong,$post,$epoch)['state']==='CHECKPOINT_OUTCOME_UNRESOLVED','substituted preimage denied by checkpoint digest');
  ck($checkpointBound->invoke(null,$attempt,'mad4b/other',$claim,$pre,$post,$epoch)['state']==='CHECKPOINT_OUTCOME_UNRESOLVED','different ability denied');
  $events=MAD4B_SCP_Audit::execution_checkpoint_events($attempt,50);
  $entry=$events['events'][0];$table=MAD4B_SCP_Schema::tables()['audit_events'];
  $rawAudit=$wpdb->get_var($wpdb->prepare("SELECT summary_json FROM {$table} WHERE event_id=%s",$entry['event_id']));
  $changedAudit=json_decode($rawAudit,true);$changedAudit['native_outcome_material_sha256']=str_repeat('f',64);
  ck($wpdb->update($table,['summary_json'=>wp_json_encode($changedAudit,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE)],['event_id'=>$entry['event_id']])===1,'isolated checkpoint material tampering injected');
  ck($checkpointBound->invoke(null,$attempt,$ability,$claim,$pre,$post,$epoch)['state']==='CHECKPOINT_OUTCOME_UNRESOLVED','tampered local audit chain denies outcome review');
  ck($wpdb->update($table,['summary_json'=>$rawAudit],['event_id'=>$entry['event_id']])===1,'original checkpoint restored');
  ck($checkpointBound->invoke(null,$attempt,$ability,$claim,$pre,$post,$epoch)===$review,'local checkpoint review restored exactly');


  $profiles=MAD4B_SCP_Provider_Postcondition_Profile::class;
  $profile=$profiles::profile('mad4b/fixture-native-option-delete');
  ck(!$profile['reader_certified'],'unregistered native writer profile remains uncertified');
  foreach([$pre['sha256'],$post['sha256']] as $hash){
   $observation=$profiles::decision_from_hashes($profile,$pre['sha256'],$post['sha256'],$hash);
   ck($observation['postcondition_state']==='unknown'&&!$observation['retry_reclaim_eligible']&&!$observation['blind_retry_allowed'],'uncertified matching hash cannot authorize recovery');
   ck(is_wp_error($profiles::assert_reconciliation_transition($observation,'idempotency_completion'))&&is_wp_error($profiles::assert_reconciliation_transition($observation,'idempotency_observation')),'original profile rejects completion and no-effect transition');
  }


  $result=$outcome->invoke(null,$pre,$post);
  ck($result['state']==='POSTIMAGE_OBSERVED'&&!$result['replay_allowed'],'fresh process independently observes prior committed delete');
  $other='https://fixture.invalid/outcome-unrelated/';
  ck($c::queue_urls([$other])===[$other],'unrelated route advances original ledger');
  $result=$outcome->invoke(null,$pre,$post);
  ck($result['state']==='POSTIMAGE_OBSERVED'&&!$result['replay_allowed'],'unrelated route does not change scoped outcome');
  $wrong=$post;$wrong['route_keys']=[hash('sha256','wrong')];
  ck($outcome->invoke(null,$pre,$wrong)['state']==='OUTCOME_UNRESOLVED','mismatched route scope cannot classify outcome');
  $route=$post['route_keys'][0];
  ck($c::mutate_route_ledger(static function($rows)use($route){
   $rows[$route]['revision']=str_repeat('b',24);return $rows;
  }),'fixture changes exact relevant route revision');
  $result=$outcome->invoke(null,$pre,$post);
  ck($result['state']==='DIVERGED_OBSERVED'&&!$result['replay_allowed']&&!$result['release_qualified'],'relevant ledger change requires reconciliation not replay');
 }else{
  $action=substr($phase,strlen('option-writer-'));
  $admin=get_user_by('login','fixture_outcome_admin');
  ck($admin instanceof WP_User,'fixture writer administrator recovered');
  wp_set_current_user($admin->ID);
  ck(current_user_can('manage_options'),'native administrator capability for outcome observation');
  if($action==='delete'){
   $epoch=$epochClass::observe_existing_material();
   ck(is_array($epoch)&&add_option('fixture_writer_epoch_witness',$epoch,'','no'),'existing epoch captured before uncertain mutation');
   // Synthetic pending claim in the original durable table. This is
   // fixture data, not a governed production admission.
   $now=gmdate('Y-m-d H:i:s');
   ck($wpdb->insert($claimTable,array_merge($claim,['status'=>'pending','result_json'=>null,'result_sha256'=>'','reconciliation_ref'=>'','expires_at'=>gmdate('Y-m-d H:i:s',time()+3600),'created_at'=>$now,'updated_at'=>$now]))===1,'synthetic original durable claim seeded before mutation');
  }
  $original=$state($observer);
  $lease=$guard::begin('fixture_native_option_writer',['outbox'],true);
  ck(is_array($lease),'original guard owns native writer '.$action);
  try{
   $locked=$wpdb->get_results($wpdb->prepare("SELECT option_id,option_name,option_value,autoload FROM {$wpdb->options} WHERE option_name=%s FOR UPDATE",$key),ARRAY_A);
   ck(is_array($locked)&&$locked===($original['row']===null?[]:[$original['row']]),'exact source preimage locked');
   $before=$capture->invoke(null,$lease,$key);
   ck(is_array($before)&&count($before)===3,'three original generation heads captured');
   $intent=$c::build_route_intents(['https://fixture.invalid/native-option-writer/'],'native_option_change');
   $pre=$sample->invoke(null,$key,true,array_keys($intent));
   ck($sample->invoke(null,$key,true,[])===null,'empty route scope rejected');
   ck(is_array($pre),'exact physical transaction preimage sampled');

   // A disposable writer-only namespace prevents native precommit cache
   // writes from publishing to either committed generation. No live binding.
   $bad=$before;array_pop($bad);
   ck(!$openWriter->invoke(null,$key,$lease,$bad),'incomplete locked preimage cannot open writer binding');
   ck($openWriter->invoke(null,$key,$lease,$before),'shared writer scope opens with exact owned preimage');
   $scratch=$property->getValue()['snapshot']['heads'];
   ck(count($scratch)===3&&count(array_unique($scratch))===3,'distinct scratch identities derived internally');
   ck(!$openWriter->invoke(null,$key,$lease,$before)&&!$openReader->invoke(null,$key,$lease),'active writer excludes nested reader and writer');
   $GLOBALS['fixture_scoped_resolver']=$resolve;
   ck($resolve->invoke(null,$key)['state']==='BOUND','native writer resolves owned scratch key');
   // Keep the native API fixture parseable on the repository's PHP 7.4 floor.
   switch($action){
    case 'add': $ok=add_option($key,'native-one','',false); break;
    case 'update':
    case 'rollback': $ok=update_option($key,$action==='rollback'?'never-committed':'native-two'); break;
    case 'autoload': $ok=wp_set_option_autoload($key,true); break;
    case 'delete': $ok=delete_option($key); break;
    default: $ok=false;
   }
   ck($ok===true,'original WordPress option API succeeds '.$action);
   $local=$state($wpdb);$expectedValues=['add'=>'native-one','update'=>'native-two','autoload'=>'native-two','rollback'=>'never-committed','delete'=>null];
   ck(array_key_exists($action,$expectedValues),'recognized native option action');
   $expected=$expectedValues[$action];
   ck(($local['row']['option_value']??null)===$expected,'native SQL postimage observed');
   if($action==='autoload')ck(in_array($local['row']['autoload'],wp_autoload_values_to_autoload(),true),'native autoload-only transition changes membership');
   if(in_array($action,['update','autoload','rollback'],true))ck($local['row']['option_id']===$original['row']['option_id'],'existing physical option identity preserved');
   ck(get_option($key,'missing')===($expected??'missing'),'native writer reads own scratch namespace');
   ck($persist->invoke(null,$lease,$intent,$key,$before),'original ledger persists generation rotation');
   ck($state($observer)===$original,'independent DB sees unchanged source heads and ledger');
   $post=$sample->invoke(null,$key,true,array_keys($intent));
   ck(is_array($post)&&$pre['sha256']!==$post['sha256'],'exact source heads and ledger postimage sampled');
   $observed=$independent($pre,$post);
   ck($observed['state']==='OUTCOME_UNRESOLVED'&&!$observed['replay_allowed']&&!$observed['release_qualified'],'current guard refuses outcome review while process owns active transaction');

   $prior=$original['row']['option_value']??'missing';
   $codec=MAD4B_Cache_Generation_Identity_V1::class;
   // Do not cause a DB fallback inside the writer snapshot: inspect only
   // already populated persistent cache buckets using the prior binding.
   // Explicit fixture-only selection of the old generation. A public raw
   // key equal to its encoded identity must never address that namespace.
   unset($GLOBALS['fixture_scoped_resolver']);
   $bind($original['heads']);
   try{
    $found=null;$oldBucket=wp_cache_get('alloptions','options',true,$found);
    ck(!$found||!isset($oldBucket[$key])||$oldBucket[$key]===$prior,'prior positive cache does not expose pending write');
    $oldValue=wp_cache_get($key,'options',true,$found);
    ck(!$found||$oldValue===$prior,'prior individual cache does not expose pending write');
   }finally{
    unset($GLOBALS['fixture_option_heads']);
    $GLOBALS['fixture_scoped_resolver']=$resolve;
   }
   if($action==='rollback'){
    ck($guard::rollback($lease)===true&&$state($observer)===$original,'rollback preserves exact original source heads and ledger');
   }else{
    if($action==='delete'){
     $wpdb->loseCommitResponse=true;
     $result=$guard::commit($lease);
     ck(is_wp_error($result)&&$result->get_error_code()==='mad4b_database_transaction_commit_uncertain','original guard reports uncertain commit after lost wpdb response');
     $data=$result->get_error_data();
     ck(($data['reconciliation_required']??null)===true&&($data['persistence_state']??null)==='unknown','original uncertainty semantics retained');
     ck(!$guard::lease_is_current($lease)&&$wpdb->commitsSent===1,'expired owner and exactly one commit attempt');
     ck(is_wp_error($guard::commit($lease))&&$wpdb->commitsSent===1,'old lease cannot repeat commit');
     $q=$wpdb->num_queries;
     ck($guard::lease_termination_state($lease)==='UNKNOWN','lost commit response is not verified owner termination');
     foreach($scopes as $scopeKey)ck($resolve->invoke(null,$scopeKey)['state']==='SCOPE_INVALID','uncertain termination keeps scoped key fenced '.$scopeKey);
     ck($wpdb->num_queries===$q,'uncertain scope rejects without additional SQL');
     $blocked=false;
     try{wp_cache_set($key,'must-not-publish','options',120);}catch(RuntimeException $e){$blocked=$e->getMessage()==='fixture read scope invalid';}
     ck($blocked,'native cache write rejected after uncertain commit');
     ck(!$openWriter->invoke(null,$key,$lease,$before),'uncertain scope cannot be replaced');
     // Detach the fixture adapter for independent observation and fixture
     // bookkeeping only. The original held scope remains latched.
     unset($GLOBALS['fixture_scoped_resolver']);

    }else ck($guard::commit($lease)===true,'native source generations and ledger commit together');
    $now=$state($observer);ck(($now['row']['option_value']??null)===$expected,'independent committed postimage');
    foreach($scopes as $k)ck($now['heads'][$k]!==$original['heads'][$k]&&$now['heads'][$k]!==$scratch[$k],'committed namespace excludes prior and writer scratch '.$k);
   }
   // The delete phase receives an actual WP_Error from the original
   // guard after a successful SQL COMMIT. Classify independently.
   $observed=$independent($pre,$post);
   ck($observed['state']===($action==='rollback'?'PREIMAGE_OBSERVED':'POSTIMAGE_OBSERVED')&&!$observed['replay_allowed']&&!$observed['release_qualified'],'independent outcome matches exact physical image without replay');
   ck($outcome->invoke(null,$pre,$post)['state']==='OUTCOME_UNRESOLVED','original connection cannot attest outcome independently');
   if($action==='delete'){
    ck(add_option('fixture_writer_outcome_witness',[$pre,$post],'','no'),'fixture witness retained for fresh process');
    // Synthetic attempt only; exercise the original checkpoint writer,
    // without claiming the authorization wrapper admitted this operation.
    $fixtureAttempt=['ability'=>$ability,'provider'=>'core','request_id'=>'fixture-native-delete',
      'target_fingerprint'=>hash('sha256',$key),'policy_decision_sha256'=>hash('sha256','fixture-only')];
    $checkpoint=MAD4B_SCP_Authorization::execution_checkpoint($fixtureAttempt,'provider_returned',
      ['native_outcome_material_sha256'=>hash('sha256',serialize([$claim,$pre,$post,$epoch]))]);
    ck(is_array($checkpoint)&&add_option('fixture_writer_attempt_witness',$checkpoint['execution_attempt_sha256'],'','no'),'original checkpoint writer persists synthetic attempt material');
   }
   $q=$wpdb->num_queries;
   if($action==='delete'){
    ck($resolve->invoke(null,$key)['state']==='SCOPE_INVALID'&&$wpdb->num_queries===$q,'local observation cannot release uncertain scope');
    ck(($property->getValue()['termination_unknown']??false)===true,'uncertain binding retained until process termination');
   }else{
    ck($guard::lease_termination_state($lease)===($action==='rollback'?'ROLLBACK_VERIFIED':'COMMIT_VERIFIED'),'original guard records verified termination');
    ck($resolve->invoke(null,$key)['state']==='UNBOUND'&&$wpdb->num_queries===$q,'owner termination retires scratch without extra SQL');
    ck($property->getValue()===null,'no retained scratch binding after owner closes');
   }
  }finally{
   unset($GLOBALS['fixture_option_heads']);
   if((string)$wpdb->get_var('SELECT @@in_transaction')==='1')$guard::rollback($lease);
   unset($GLOBALS['fixture_scoped_resolver']);
  }
  $current=$snapshot->invoke(null,$key);$bind($current['heads']);
  $committed=$state($observer)['row']['option_value']??'missing';
  ck(get_option($key,'missing')===$committed,'current committed namespace read matches independent DB');
  unset($GLOBALS['fixture_option_heads']);
 }
 $observer->close();
 if(isset($owner)){$wpdb->close();$wpdb=$owner;}
 return;
}
throw new RuntimeException('UNKNOWN_STORAGE_PARITY_PHASE');
