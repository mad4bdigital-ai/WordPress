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
// Fixture-only binding. The production provider has no such hook.
function mad4b_fixture_bind_meta_key($key,$group){
 global $wpdb;
 if($group!=='post_meta'||!isset($GLOBALS['fixture_generation_target'])||
    (string)$key!==(string)$GLOBALS['fixture_generation_target'])return $key;
 if(!isset($GLOBALS['fixture_generation_binding'])){
  $v=$wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name=%s",'fixture_meta_generation'));
  if($wpdb->last_error||!is_string($v)||!preg_match('/^[1-9][0-9]*$/D',$v))throw new RuntimeException('fixture generation unavailable');
  $GLOBALS['fixture_generation_binding']=$v;
 }
 return $key.':fixture-generation:'.$GLOBALS['fixture_generation_binding'];
}
$phase=$argv[1]??'';
register_post_type('fixture_transport',['public'=>true]);
if($phase==='seed'){
 make_db_current_silent('all');update_option('siteurl','https://fixture.invalid');update_option('home','https://fixture.invalid');
 wp_installing(false);
 $providerClass=($argv[2]??'')==='memcached-generation-race'?'MAD4B_CI_Memcached_Object_Cache':'LiteSpeed\Object_Cache';
 ck(wp_using_ext_object_cache()&&class_exists($providerClass,false),'selected cache fixture active');
 $id=wp_insert_post(['post_type'=>'fixture_transport','post_status'=>'publish','post_title'=>'Fixture']);
 $other=wp_insert_post(['post_type'=>'fixture_transport','post_status'=>'publish','post_title'=>'Neighbor']);
 ck(is_int($id)&&is_int($other)&&$id!==$other,'synthetic posts');
 add_post_meta($id,'rate_title','old',true);add_post_meta($other,'rate_title','neighbor',true);
 add_option('fixture_meta_ids',[$id,$other],'','no');add_option('fixture_meta_generation','1','','no');
 ck(get_post_meta($id,'rate_title',true)==='old'&&get_post_meta($other,'rate_title',true)==='neighbor','initial native cache warm');
 return;
}
wp_installing(false);
[$id,$other]=get_option('fixture_meta_ids');
$raw=static fn($db)=>$db->get_var($db->prepare("SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id=%d AND meta_key=%s",$id,'rate_title'));
$generation=static fn($db)=>$db->get_var($db->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name=%s",'fixture_meta_generation'));
if($phase==='legacy-race'||$phase==='fenced-race'){
 $fenced=$phase==='fenced-race';
 $old=$fenced?'new':'old';$new=$fenced?'newer':'new';
 $writer=new wpdb(DB_USER,DB_PASSWORD,DB_NAME,DB_HOST);
 ck($wpdb->query('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ')!==false&&$wpdb->query('START TRANSACTION')!==false,'old reader transaction begins');
 try{
  ck($raw($wpdb)===$old,'old reader establishes snapshot');
  if($fenced)$GLOBALS['fixture_generation_target']=$id;
  wp_cache_delete($id,'post_meta');
  if($fenced)ck($GLOBALS['fixture_generation_binding']==='1','old reader bound to generation one before writer commit');
  ck($writer->query('START TRANSACTION')!==false,'independent writer transaction begins');
  ck($writer->query($writer->prepare("UPDATE {$wpdb->postmeta} SET meta_value=%s WHERE post_id=%d AND meta_key=%s AND BINARY meta_value=BINARY %s",$new,$id,'rate_title',$old))===1,'independent writer changes exact fixture row');
  if($fenced)ck($writer->query($writer->prepare("UPDATE {$wpdb->options} SET option_value=%s WHERE option_name=%s AND option_value=%s",'2','fixture_meta_generation','1'))===1,'writer advances generation atomically');
  ck($writer->query('COMMIT')!==false&&$raw($writer)===$new,'independent writer commits current value');
  if($fenced)ck($generation($writer)==='2'&&$generation($wpdb)==='1','generation follows database snapshot');
  // Equivalent to postcommit eviction, before a delayed cache fill.
  wp_cache_delete($id,'post_meta');
  ck(get_post_meta($id,'rate_title',true)===$old,'old core metadata reader fills after writer commit');
  $found=null;$cached=wp_cache_get($id,'post_meta',true,$found);
  ck($found&&$cached['rate_title'][0]===$old,'late old value physically cached');
 }finally{
  $wpdb->query('ROLLBACK');$writer->close();
 }
 return;
}
if($phase==='legacy-observe'){
 ck($raw($wpdb)==='new'&&get_post_meta($id,'rate_title',true)==='old','fresh native reader reproduces stale fill after deletion');
 wp_cache_delete($id,'post_meta');
 ck(get_post_meta($id,'rate_title',true)==='new','restore baseline for generation experiment');
 return;
}
if($phase==='fenced-observe'){
 $GLOBALS['fixture_generation_target']=$id;
 ck($raw($wpdb)==='newer'&&$generation($wpdb)==='2','fresh database value and generation');
 ck(get_post_meta($id,'rate_title',true)==='newer'&&$GLOBALS['fixture_generation_binding']==='2','fresh core reader selects new generation');
 $found=null;$neighbor=wp_cache_get($other,'post_meta',true,$found);
 ck($found&&$neighbor['rate_title'][0]==='neighbor','unrelated scope stays warm');
 // Inspect the old namespace explicitly in this disposable experiment.
 $GLOBALS['fixture_generation_binding']='1';
 ck(wp_cache_get($id,'post_meta',true,$found)['rate_title'][0]==='new'&&$found,'old namespace may retain old fill without contaminating new');
 $GLOBALS['fixture_generation_binding']='2';
 ck(get_post_meta($id,'rate_title',true)==='newer','current namespace remains correct');
 return;
}
// Connect the earlier fixture-only provider seam to the actual runtime
// generation participant. Still no production provider hook is installed.
if(str_starts_with($phase,'actual-')){
 require_once ABSPATH.'wp-content/plugins/mad4b-cache-lifecycle/includes/runtime.php';
 foreach(['database-topology','database-transaction-guard','resource-constraint-set','schema'] as $n)
  require_once '/package/includes/class-mad4b-scp-'.$n.'.php';
 $c=MAD4B_Cache_Lifecycle_V1::class;$guard=MAD4B_SCP_Database_Transaction_Guard::class;
 $bind=static function($head)use($id){
  if(!is_string($head)||!preg_match('/^[a-f0-9]{64}$/D',$head))throw new RuntimeException('invalid actual head');
  $GLOBALS['fixture_generation_target']=$id;
  $GLOBALS['fixture_generation_binding']=$head;
 };
 $read=static function()use($c,$id){return $c::observe_resource_generation($id);};
 $advance=static function($from,$to)use($wpdb,$c,$guard,$id,$read){
  $before=$read();
  $lease=$guard::begin('fixture_actual_generation',['outbox'],true);
  ck(is_array($lease),'actual guard transaction owns synthetic source');
  try{
   $headBefore=$c::capture_owned_resource_generation($lease,$id);
   ck(is_array($headBefore),'actual guarded generation preimage');
   ck($wpdb->query($wpdb->prepare("UPDATE {$wpdb->postmeta} SET meta_value=%s WHERE post_id=%d AND meta_key=%s AND BINARY meta_value=BINARY %s",$to,$id,'rate_title',$from))===1,'exact synthetic source update');
   ck($c::persist_owned_route_intents($lease,$c::build_route_intents(['https://fixture.invalid/actual-tour/'],'original_rate_title_cas'),$id,$headBefore),'actual runtime persists generation and intents');
   ck($guard::commit($lease)===true,'actual guard commits source and generation');
  }catch(Throwable $e){if((string)$wpdb->get_var('SELECT @@in_transaction')==='1')$guard::rollback($lease);throw $e;}
  $after=$read();
  ck($after['state']==='HEAD_OBSERVED'&&($before['generation']??null)!==$after['generation']&&!$after['cache_binding_qualified'],'fresh actual generation observed without certification');
  return $after['generation'];
 };
 if($phase==='actual-seed'){
  ck(MAD4B_SCP_Schema::install_or_upgrade()===true,'original governance schema installed');
  ck(add_option($c::OPTION,[],'','no'),'actual cache ledger created');
  $mid1=add_post_meta($id,'fixture_multi','one');$mid2=add_post_meta($id,'fixture_multi','two');$mid3=add_post_meta($id,'fixture_multi','one');
  ck($mid1&&$mid2&&$mid3&&count(array_unique([$mid1,$mid2,$mid3]))===3,'actual head fixture has three distinct metadata rows');
  add_option('fixture_actual_multi_ids',[$mid1,$mid2,$mid3],'','no');
  $head=$advance('newer','v3');
  add_option('fixture_actual_old_head',$head,'','no');
  $bind($head);
  ck(get_post_meta($id,'rate_title',true)==='v3','actual first head reads correct metadata');
  ck(get_post_meta($id,'fixture_multi',false)===['one','two','one'],'old generation warms complete multi-row value set');
  return;
 }
 if($phase==='actual-advance'){
  $head=$advance('v3','v4');$bind($head);
  ck(get_post_meta($id,'rate_title',true)==='v4','actual second head reads correct metadata');
  ck(get_post_meta($id,'fixture_multi',false)===['one','two','one'],'current generation warms same multi-row set');
  return;
 }
 if($phase==='actual-api'){
  $head=$read()['generation'];$bind($head);
  $v=['rate_title'=>['v4'],'fixture_multi'=>['one','two','one']];$found=null;
  ck(wp_cache_get($id,'post_meta',true,$found)===$v&&$found,'native get uses actual current head');
  ck(wp_cache_delete($id,'post_meta')===true,'native delete addresses bound head');
  ck(wp_cache_add($id,$v,'post_meta',120)===true,'native add addresses bound head');
  ck(wp_cache_set($id,$v,'post_meta',120)===true,'native set addresses bound head');
  ck(wp_cache_replace($id,$v,'post_meta',120)===true,'native replace addresses bound head');
  ck((wp_cache_get_multiple([$id,$other],'post_meta',true)[$id]??null)===$v,'native multi-get addresses bound head');
  $removed=wp_cache_delete_multiple([$id],'post_meta');
  ck(($removed[$id]??false)===true,'native multi-delete addresses bound head');
  $added=wp_cache_add_multiple([$id=>$v],'post_meta',120);
  ck(($added[$id]??false)===true,'native multi-add addresses bound head');
  $set=wp_cache_set_multiple([$id=>$v],'post_meta',120);
  ck(($set[$id]??false)===true,'native multi-set addresses bound head');
  ck(get_post_meta($id,'rate_title',true)==='v4'&&get_post_meta($other,'rate_title',true)==='neighbor','actual current and unrelated metadata correct');
  return;
 }
 if($phase==='actual-old-write'){
  $old=get_option('fixture_actual_old_head');$current=$read()['generation'];$bind($old);
  ck($old!==$read()['generation']&&get_post_meta($id,'rate_title',true)==='v3','old request binding retained');
  ck(update_post_meta($id,'rate_title','ordinary')!==false&&$raw($wpdb)==='ordinary','native WordPress write succeeds from old binding');
  ck($read()['generation']===$current,'native writer has not advanced actual generation');
  $mids=get_option('fixture_actual_multi_ids');
  $rows=static fn()=>$wpdb->get_results($wpdb->prepare("SELECT meta_id,meta_value FROM {$wpdb->postmeta} WHERE post_id=%d AND meta_key=%s ORDER BY meta_id",$id,'fixture_multi'),ARRAY_A);
  $before=$rows();$expected=$before;$expected[1]['meta_value']='three';
  ck(get_post_meta($id,'fixture_multi',false)===['one','two','one'],'old-bound request sees original multi-row values');
  ck(update_metadata_by_mid('post',$mids[1],'three')===true&&$rows()===$expected,'native by-mid writer changes only selected physical row');
  ck(get_post_meta($id,'fixture_multi',false)===['one','three','one']&&$read()['generation']===$current,'old-bound native row update does not advance actual generation');
  return;
 }
 if($phase==='actual-observe'){
  $bind($read()['generation']);
  ck($raw($wpdb)==='ordinary'&&get_post_meta($id,'rate_title',true)==='v4','fresh request proves old-bound native deletion leaves stale current head');
  $physical=$wpdb->get_col($wpdb->prepare("SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id=%d AND meta_key=%s ORDER BY meta_id",$id,'fixture_multi'));
  ck($physical===['one','three','one']&&get_post_meta($id,'fixture_multi',false)===['one','two','one'],'independent current-head request reproduces stale multi-row set after exact-row update');
  return;
 }
 if($phase==='actual-repair'){
  $bind($advance('ordinary','v5'));
  ck(get_post_meta($id,'rate_title',true)==='v5','actual generation advance restores current native read');
  ck(get_post_meta($id,'fixture_multi',false)===['one','three','one'],'fresh generation also observes correct complete row set');
  return;
 }
 if($phase==='actual-final'){
  $bind($read()['generation']);
  ck($raw($wpdb)==='v5'&&get_post_meta($id,'rate_title',true)==='v5','independent request observes correct newest generation');
  ck(get_post_meta($other,'rate_title',true)==='neighbor','unrelated scope preserved');
  ck(get_post_meta($id,'fixture_multi',false)===['one','three','one'],'independent latest generation retains correct multi-row values');
  return;
 }
}
// Storage-level writer-coverage experiment, never installed outside the
// disposable fixture. No DDL is part of any runtime plugin or migration.
if(in_array($phase,['writer-closure','writer-observe'],true)){
 require_once ABSPATH.'wp-content/plugins/mad4b-cache-lifecycle/includes/runtime.php';
 $c=MAD4B_Cache_Lifecycle_V1::class;
 $headName='mad4b_cache_resource_generation_v1_post_meta_'.$id;
 $head=static fn($db,$post)=>$db->get_var($db->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name=%s",'mad4b_cache_resource_generation_v1_post_meta_'.$post));
 if($phase==='writer-observe'){
  $e=$c::observe_resource_generation($id);
  ck($e['state']==='HEAD_OBSERVED','actual head remains readable after native writers');
  $GLOBALS['fixture_generation_target']=$id;$GLOBALS['fixture_generation_binding']=$e['generation'];
  ck($raw($wpdb)==='native-final'&&get_post_meta($id,'rate_title',true)==='native-final','fresh native request sees latest normal writer');
  ck(get_post_meta($other,'rate_title',true)==='neighbor'&&$head($wpdb,$other)===null,'unmanaged resource unchanged');
  $move=get_option('fixture_move_evidence');
  ck(is_array($move)&&count($move)===3,'independent row move evidence available');
  [$peer,$oldLeft,$oldRight]=$move;
  $currentLeft=$c::observe_resource_generation($id);
  $currentRight=$c::observe_resource_generation($peer);
  ck($currentLeft['state']==='HEAD_OBSERVED'&&$currentRight['state']==='HEAD_OBSERVED'&&$currentLeft['generation']!==$oldLeft&&$currentRight['generation']!==$oldRight,'fresh process observes both new generations');
  $GLOBALS['fixture_generation_target']=$id;$GLOBALS['fixture_generation_binding']=$currentLeft['generation'];
  ck(get_post_meta($id,'fixture_move',false)===[],'fresh source generation excludes moved row');
  $GLOBALS['fixture_generation_target']=$peer;$GLOBALS['fixture_generation_binding']=$currentRight['generation'];
  ck(get_post_meta($peer,'fixture_move',false)===['x'],'fresh destination generation includes moved row');
  $GLOBALS['fixture_generation_target']=$id;$GLOBALS['fixture_generation_binding']=$oldLeft;
  $found=null;$oldSource=wp_cache_get($id,'post_meta',true,$found);
  ck($found&&($oldSource['fixture_move']??[])===['x'],'old source namespace retains isolated row');
  $GLOBALS['fixture_generation_target']=$peer;$GLOBALS['fixture_generation_binding']=$oldRight;
  $found=null;$oldDest=wp_cache_get($peer,'post_meta',true,$found);
  ck($found&&!isset($oldDest['fixture_move']),'old destination namespace remains isolated');
  $GLOBALS['fixture_generation_target']=$id;$GLOBALS['fixture_generation_binding']=$currentLeft['generation'];
  ck((int)$wpdb->get_var("SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() AND EVENT_OBJECT_TABLE='fixture_postmeta'")===0,'fixture triggers retired');
  return;
 }
 ck($wpdb->prefix==='fixture_'&&$wpdb->postmeta==='fixture_postmeta'&&$wpdb->options==='fixture_options'&&$wpdb->get_var('SELECT DATABASE()')==='resource_fixture','exact disposable DDL boundary');
 $old=$head($wpdb,$id);
 ck(is_string($old)&&strlen($old)===64&&$head($wpdb,$other)===null,'only existing enrolled fixture head');
 // Test alternative storage ownership: rotate only preexisting valid heads.
 // UUID hash is a test token, not an approved production entropy provider.
 $rotate=static fn($ref)=>"UPDATE fixture_options SET option_value=SHA2(UUID(),256) WHERE option_name=CONCAT('mad4b_cache_resource_generation_v1_post_meta_',".$ref.") AND autoload='no' AND option_value REGEXP '^[a-f0-9]{64}$'";
 $ddl=[
  'fixture_meta_insert'=>"CREATE TRIGGER fixture_meta_insert AFTER INSERT ON fixture_postmeta FOR EACH ROW ".$rotate('NEW.post_id'),
  'fixture_meta_update'=>"CREATE TRIGGER fixture_meta_update AFTER UPDATE ON fixture_postmeta FOR EACH ROW BEGIN IF NOT (OLD.post_id <=> NEW.post_id) THEN ".$rotate('OLD.post_id')."; END IF; IF NOT (OLD.post_id <=> NEW.post_id AND BINARY OLD.meta_key <=> BINARY NEW.meta_key AND BINARY OLD.meta_value <=> BINARY NEW.meta_value) THEN ".$rotate('NEW.post_id')."; END IF; END",
  'fixture_meta_delete'=>"CREATE TRIGGER fixture_meta_delete AFTER DELETE ON fixture_postmeta FOR EACH ROW ".$rotate('OLD.post_id')
 ];
 foreach($ddl as $name=>$sql)ck($wpdb->query($sql)!==false,'fixture trigger installed '.$name);
 $GLOBALS['fixture_generation_target']=$id;$GLOBALS['fixture_generation_binding']=$old;
 $changed=static function($before,$name)use($wpdb,$head,$id){
  $now=$head($wpdb,$id);
  ck(is_string($now)&&preg_match('/^[a-f0-9]{64}$/D',$now)&&$before!==$now,$name);
  return $now;
 };
 try{
  foreach(['database-topology','database-transaction-guard','resource-constraint-set','schema'] as $n)
   require_once '/package/includes/class-mad4b-scp-'.$n.'.php';
  $guard=MAD4B_SCP_Database_Transaction_Guard::class;
  $lease=$guard::begin('fixture_actual_generation',['outbox'],true);
  ck(is_array($lease),'actual owner collision transaction begins');
  $pre=$c::capture_owned_resource_generation($lease,$id);
  ck(is_array($pre),'actual owner captures preimage before trigger');
  ck($wpdb->query($wpdb->prepare("UPDATE {$wpdb->postmeta} SET meta_value=%s WHERE post_id=%d AND meta_key=%s",'collision',$id,'rate_title'))===1,'fixture storage trigger rotates head during update');
  ck($head($wpdb,$id)!==$old,'actual trigger advanced head');
  ck(!$c::persist_owned_route_intents($lease,$c::build_route_intents(['https://fixture.invalid/actual-tour/'],'original_rate_title_cas'),$id,$pre),'actual participant rejects trigger ownership conflict');
  ck($guard::rollback($lease)===true&&$raw($wpdb)==='v5'&&$head($wpdb,$id)===$old,'actual trigger conflict rollback exact');
  ck(get_post_meta($id,'rate_title',true)==='v5','old request starts on previous generation');
  ck(update_post_meta($id,'rate_title','native-update')!==false,'old-bound native update succeeds');
  $g=$changed($old,'native update rotates actual head in statement');
  ck(update_post_meta($id,'rate_title','native-update')===false&&$head($wpdb,$id)===$g,'native no-op keeps head');
  $mid=add_post_meta($id,'fixture_bulk','one');
  ck(is_int($mid)&&$mid>0,'native add succeeds');
  $g=$changed($g,'native add rotates actual head');
  ck(update_metadata_by_mid('post',$mid,'two')===true,'native by-mid update');
  $g=$changed($g,'by-mid update rotates head');
  ck(delete_metadata_by_mid('post',$mid)===true,'native by-mid delete');
  $g=$changed($g,'by-mid delete rotates head');
  ck((bool)add_post_meta($id,'fixture_bulk','x')&&(bool)add_post_meta($other,'fixture_bulk','x'),'bulk fixture rows');
  $g=$head($wpdb,$id);
  ck(delete_metadata('post',0,'fixture_bulk','x',true)===true,'native global key delete');
  $g=$changed($g,'bulk delete rotates enrolled resource');
  ck($head($wpdb,$other)===null,'unenrolled resource never receives head');
  ck((bool)add_post_meta($id,'fixture_delete','x'),'ordinary delete fixture row');
  $g=$head($wpdb,$id);
  ck(delete_post_meta($id,'fixture_delete')===true,'native delete succeeds');
  $g=$changed($g,'native delete rotates head');
  $observer=new wpdb(DB_USER,DB_PASSWORD,DB_NAME,DB_HOST);
  ck($wpdb->query('START TRANSACTION')!==false,'caller transaction starts');
  ck($wpdb->query($wpdb->prepare("UPDATE {$wpdb->postmeta} SET meta_value=%s WHERE post_id=%d AND meta_key=%s",'rolled-back',$id,'rate_title'))===1,'direct SQL inside caller transaction');
  $inside=$changed($g,'direct SQL rotates head inside transaction');
  ck($raw($observer)==='native-update'&&$head($observer,$id)===$g,'uncommitted head and source invisible independently');
  ck($wpdb->query('ROLLBACK')!==false&&$raw($observer)==='native-update'&&$head($observer,$id)===$g,'caller rollback restores both exactly');
  ck($wpdb->query($wpdb->prepare("UPDATE {$wpdb->postmeta} SET meta_value=%s WHERE post_id=%d AND meta_key=%s",'native-final',$id,'rate_title'))===1,'autocommit direct SQL changes row');
  $g=$changed($g,'direct SQL advances committed head');
  ck($raw($observer)==='native-final'&&$head($observer,$id)===$g,'independent source and head visible together');
  // A separate synthetic resource proves both ends of a physical row move.
  $third=wp_insert_post(['post_type'=>'fixture_transport','post_status'=>'publish','post_title'=>'Move peer']);
  ck(is_int($third)&&$third!==$id&&$third!==$other,'separate synthetic move peer');
  $thirdName='mad4b_cache_resource_generation_v1_post_meta_'.$third;
  $thirdStart=bin2hex(random_bytes(32));
  // Match the original physical generation contract (autoload='no').
  ck($wpdb->query($wpdb->prepare("INSERT INTO {$wpdb->options} (option_name,option_value,autoload) VALUES (%s,%s,'no')",$thirdName,$thirdStart))===1,'move peer head enrolled in fixture');
  $mid=add_post_meta($id,'fixture_move','x');
  ck(is_int($mid)&&$mid>0,'movable physical row exists');
  $left=$head($wpdb,$id);$right=$head($wpdb,$third);
  $GLOBALS['fixture_generation_target']=$id;$GLOBALS['fixture_generation_binding']=$left;
  ck(get_post_meta($id,'fixture_move',false)===['x'],'warm source pre-move generation');
  $GLOBALS['fixture_generation_target']=$third;$GLOBALS['fixture_generation_binding']=$right;
  ck(get_post_meta($third,'fixture_move',false)===[],'warm destination pre-move generation');
  $found=null;$peerCache=wp_cache_get($third,'post_meta',true,$found);
  ck($found&&is_array($peerCache)&&!isset($peerCache['fixture_move']),'destination empty metadata cache physically present');
  ck(add_option('fixture_move_evidence',[$third,$left,$right],'','no'),'persist fixture-only move evidence for independent reader');

  ck($wpdb->query('START TRANSACTION')!==false,'row move rollback transaction begins');
  ck($wpdb->query($wpdb->prepare("UPDATE {$wpdb->postmeta} SET post_id=%d WHERE meta_id=%d AND post_id=%d",$third,$mid,$id))===1,'row moves between enrolled resources');
  ck($head($wpdb,$id)!==$left&&$head($wpdb,$third)!==$right,'row move advances both heads');
  ck($head($observer,$id)===$left&&$head($observer,$third)===$right,'independent reader sees neither uncommitted head');
  ck($wpdb->query('ROLLBACK')!==false,'row move rolled back');
  ck($head($wpdb,$id)===$left&&$head($wpdb,$third)===$right,'rollback restores both generation heads');
  ck((int)$wpdb->get_var($wpdb->prepare("SELECT post_id FROM {$wpdb->postmeta} WHERE meta_id=%d",$mid))===$id,'rollback restores exact row owner');
  ck($wpdb->query($wpdb->prepare("UPDATE {$wpdb->postmeta} SET post_id=%d WHERE meta_id=%d AND post_id=%d",$third,$mid,$id))===1,'committed row move');
  ck($head($observer,$id)!==$left&&$head($observer,$third)!==$right,'committed move advances both heads independently');
  ck((int)$observer->get_var($observer->prepare("SELECT post_id FROM {$wpdb->postmeta} WHERE meta_id=%d",$mid))===$third,'independent reader confirms same row and new owner');
  ck($head($observer,$other)===null,'move leaves unrelated resource unmanaged');
  $observer->close();
 }finally{
  foreach(array_keys($ddl) as $name)ck($wpdb->query("DROP TRIGGER $name")!==false,'fixture trigger removed '.$name);
 }
 return;
}
throw new RuntimeException('unexpected phase');
