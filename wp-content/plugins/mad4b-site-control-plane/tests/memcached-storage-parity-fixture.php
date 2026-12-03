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
  if(($GLOBALS['argv'][2]??'')==='litespeed-option-generation'){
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
throw new RuntimeException('UNKNOWN_STORAGE_PARITY_PHASE');
