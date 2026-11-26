<?php
/** Disposable acceptance only. No live credentials, endpoints or authority. */
if(PHP_SAPI!=='cli'||__DIR__!=='/fixture-wp'||file_exists(__DIR__.'/wp-config.php')||
   !file_exists('/fixture-socket/db.sock')||defined('ABSPATH')||!in_array($argv[1]??'', ['seed','commit','reconcile','readback','stale_reader','race_readback','repair','outage_reader','history_seed','history_commit','history_holder','history_contender','history_readback','tcp_readback'],true))
    throw new RuntimeException('ISOLATED_FIXTURE_REQUIRED');
define('ABSPATH',__DIR__.'/');
define('DB_NAME','resource_fixture');define('DB_USER','root');define('DB_PASSWORD','');
define('DB_HOST',($argv[1]??'')==='tcp_readback'?'127.0.0.1:3307':'localhost:/fixture-socket/db.sock');define('DB_CHARSET','utf8mb4');define('DB_COLLATE','');
define('WP_INSTALLING',true);define('WP_DEBUG',false);define('DISABLE_WP_CRON',true);
define('WP_HOME','http://fixture.invalid');define('WP_SITEURL','http://fixture.invalid');
$table_prefix='fixture_';
$_SERVER['HTTP_HOST']='fixture.invalid';$_SERVER['REQUEST_URI']='/';$_SERVER['REQUEST_METHOD']='GET';$_SERVER['SERVER_PROTOCOL']='HTTP/1.1';
require ABSPATH.'wp-settings.php';
require_once ABSPATH.'wp-admin/includes/upgrade.php';
global $wpdb;
function ck($ok,$name){if(!$ok)throw new RuntimeException($name);echo 'PASS '.$name.PHP_EOL;}
ck($wpdb->get_var('SELECT DATABASE()')==='resource_fixture' && $wpdb->options==='fixture_options','fixture_database_identity');
ck(defined('MAD4B_CI_REDIS_OBJECT_CACHE') && wp_using_ext_object_cache(),'fixture_persistent_cache');
define('MAD4B_MU_MODULAR_LOADER_BOOTED',true);
require __DIR__.'/broker.php';
require __DIR__.'/class-mad4b-scp-database-transaction-guard.php';
require __DIR__.'/receipt-readback.php';
require __DIR__.'/storage-transition.php';
require __DIR__.'/fixture-native-transaction.php';
require __DIR__.'/storage-adapter.php';
$id=str_repeat('d',32);
$reader=MAD4B_Original313_Database_Receipt_Readback_V1::class;
$job=MAD4B_Central_VPS_Broker_V1::JOB.$id;$claim=MAD4B_Central_VPS_Broker_V1::CLAIM.$id;
$pending=$reader::PENDING.$id;$finish=$reader::FINISH.$id;$other='fixture_unrelated';
$before=['state'=>'claimed','executed'=>false,'plan'=>str_repeat('a',64)];
$after=['state'=>'finished','executed'=>true,'plan'=>str_repeat('a',64)];
$cl=['nonce'=>str_repeat('b',32)];
$p0=['state'=>'pending','handoff'=>str_repeat('c',64)];
$p1=['state'=>'verified','handoff'=>str_repeat('c',64)];
$receipt=['handoff'=>str_repeat('c',64),'fixture_only'=>true];
function invalidate_fixture($keys){
    foreach(array_merge($keys,['alloptions','notoptions']) as $key)wp_cache_delete($key,'options');
}
// Dedicated socket connection, no wpdb auto-reconnect inside transaction.
function connection(){
    $db=new mysqli('localhost','root','','resource_fixture',0,'/fixture-socket/db.sock');
    $db->set_charset('utf8mb4');return $db;
}
function read_raw($db,$key,$lock=false){
    $st=$db->prepare('SELECT option_value FROM fixture_options WHERE option_name=?'.($lock?' FOR UPDATE':''));
    $st->bind_param('s',$key);$st->execute();$st->bind_result($v);$ok=$st->fetch();$st->close();
    return $ok===true?$v:null;
}
function finish_fixture($inject=false){
    global $id,$before,$after,$cl,$p0,$p1,$receipt,$reader;
    $row=static fn($v,$autoload)=>['bytes'=>maybe_serialize($v),'autoload'=>$autoload];
    $old=['job'=>$row($before,'on'),'claim'=>$row($cl,'off'),'pending'=>$row($p0,'off'),'finish'=>null];
    $new=['job'=>$row($after,'on'),'claim'=>$row($cl,'off'),'pending'=>$row($p1,'off'),'finish'=>$row($receipt,'off')];
    return MAD4B_Fixture_Database_Receipt_Storage::finish($id,$old,$new,$inject);
}
function compare_database_option_view(){
    global $job,$claim,$pending,$finish;
    $names=['job'=>$job,'claim'=>$claim,'pending'=>$pending,'finish'=>$finish];
    $raw=MAD4B_Original313_Option_Storage_Readback_V1::observe($names);
    return MAD4B_Original313_Option_Storage_Readback_V1::compare_wordpress_view($names,$raw);
}
function repair_database_cache($wrong=false){
    global $id,$before,$after,$cl,$p0,$p1,$receipt,$reader,$job,$claim,$pending,$finish;
    $row=static fn($v,$autoload)=>['bytes'=>maybe_serialize($v),'autoload'=>$autoload];
    $old=['job'=>$row($before,'on'),'claim'=>$row($cl,'off'),'pending'=>$row($p0,'off'),'finish'=>null];
    $new=['job'=>$row($after,'on'),'claim'=>$row($cl,'off'),'pending'=>$row($p1,'off'),'finish'=>$row($receipt,'off')];
    $review=MAD4B_Original313_Database_Storage_Transition_V1::review($old,$new,$new);
    if($wrong)$review['after']['pending']['value_sha256']=str_repeat('f',64);
    return MAD4B_Fixture_Native_Transaction::repair_cache(['job'=>$job,'claim'=>$claim,'pending'=>$pending,'finish'=>$finish],
        $review,$reader::observe($id)['writer_server_sha256']);
}
function wait_gate($name){
    echo 'GATE_READY='.$name.PHP_EOL;flush();
    $deadline=microtime(true)+25;
    while(!file_exists('/fixture-socket/'.$name)){
        if(microtime(true)>$deadline)throw new RuntimeException('FIXTURE_GATE_TIMEOUT');
        usleep(50000);clearstatcache();
    }
}
function storage_matches(){
    global $reader,$id,$after,$cl,$p1,$receipt;
    $r=$reader::observe($id);
    foreach(['job'=>$after,'claim'=>$cl,'pending'=>$p1,'finish'=>$receipt] as $k=>$v)
        if(($r['rows'][$k]['value_sha256']??null)!==hash('sha256',maybe_serialize($v)))return false;
    return !$r['authorizing']&&!$r['original_313_certified']&&!$r['cache_used']&&$r['writer_topology_verified']===true;
}
if($argv[1]!=='seed')wp_installing(false);
if($argv[1]==='tcp_readback'){
    require __DIR__.'/class-mad4b-original313-dedicated-session-review.php';
    $session=MAD4B_Original313_Dedicated_Session_Review_V1::observe();
    ck($session['transport']==='loopback_tcp_ipv4'&&$session['distinct_session_verified']&&$session['same_observed_server_verified'],'real loopback TCP independent session');
    ck(!$session['operational_transaction_ready']&&!$session['authorizing']&&!$session['mutation_performed'],'TCP readback nonauthorizing');
    ck($session['read_only_transaction_verified']&&$session['same_session_release_verified'],'TCP fixed read-only transaction verified');
    $victim=new mysqli('127.0.0.1','root','','resource_fixture',3307);
    $cid=$victim->thread_id;
    ck($victim->begin_transaction(MYSQLI_TRANS_START_READ_ONLY),'fixture read-only transaction begun');
    $victim->query('SELECT 1 FROM fixture_options LIMIT 1')->free();
    $killer=new mysqli('127.0.0.1','root','','resource_fixture',3307);
    ck($killer->kill($cid),'fixture database terminated transaction connection');
    $killer->close();
    $failed=false;
    try{$failed=$victim->query('SELECT CONNECTION_ID()')===false;}catch(mysqli_sql_exception $e){$failed=true;}
    ck($failed,'native client does not reconnect after connection loss');
    try{$victim->close();}catch(Throwable $ignored){}
    $new=MAD4B_Original313_Dedicated_Session_Review_V1::observe();
    ck($new['read_only_transaction_verified']&&!$new['authorizing'],'explicit new read-only review after interruption');

    echo 'PHASE_COMPLETE=tcp_readback'.PHP_EOL;
    return;
}
if(str_starts_with($argv[1],'history_')){
    require __DIR__.'/receipt-recovery-storage-fixture.php';
    recovery_phase($argv[1]);
    echo 'PHASE_COMPLETE='.$argv[1].PHP_EOL;
    return;
}
switch($argv[1]){
case 'seed':
    ck((int)$wpdb->get_var('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()')===0,'empty_database');
    make_db_current_silent('all');
    update_option('siteurl','http://fixture.invalid');
    update_option('home','http://fixture.invalid');
    wp_installing(false);
    ck(add_option($job,$before,'',true)&&add_option($claim,$cl,'',false)&&add_option($pending,$p0,'',false)&&add_option($other,'preserve','',false),'native_option_seed');
    $obs=$reader::observe($id);
    ck($obs['rows']['job']['autoload']==='on'&&$obs['rows']['claim']['autoload']==='off'&&$obs['rows']['pending']['autoload']==='off','native_autoload_preimages');
    // Core WP caches autoload, individual and missing options.
    ck(get_option($job)===$before&&get_option($pending)===$p0&&get_option($finish,false)===false,'cache_preimages_primed');
    ck(wp_cache_get('alloptions','options')!==false&&wp_cache_get('notoptions','options')!==false,'autoload_and_negative_cache_present');
    break;
case 'commit':
    ck(get_option($job)===$before&&get_option($pending)===$p0&&get_option($finish,false)===false,'cross_process_preimage_visible');
    try{finish_fixture(true);throw new RuntimeException('EXPECTED_FAILURE_MISSING');}
    catch(RuntimeException $e){ck($e->getMessage()==='FIXTURE_INJECTED_FAILURE','late_failure_injected');}
    $db=connection();
    ck(read_raw($db,$job)===maybe_serialize($before)&&read_raw($db,$pending)===maybe_serialize($p0)&&read_raw($db,$finish)===null,'native_serialized_rollback');
    $db->close();
    ck(finish_fixture()==='COMMITTED','atomic_commit');
    ck(get_option($job)===$before&&get_option($pending)===$p0&&get_option($finish,false)===false,'stale_persistent_cache_observed');
    // Simulate process exit after commit but before cache invalidation.
    break;
case 'reconcile':
    ck(get_option($job)===$before&&get_option($pending)===$p0&&get_option($finish,false)===false,'cross_process_stale_cache_after_commit');
    ck(finish_fixture()==='ALREADY_MATCHED','committed_receipt_recognized_without_replaying_write');
    invalidate_fixture([$job,$pending,$finish]);
    ck(storage_matches(),'committed_raw_storage_matches');
    // The paused native reader can publish its old alloptions after this point.
    break;
case 'stale_reader':
    wp_cache_delete('alloptions','options');
    add_filter('pre_cache_alloptions',function($all)use($job,$before){
        ck(($all[$job]??null)===maybe_serialize($before),'native_reader_captured_old_autoload');
        wait_gate('release_stale');
        return $all;
    });
    wp_load_alloptions();
    ck((wp_cache_get('alloptions','options')[$job]??null)===maybe_serialize($before),'native_reader_repopulated_stale_autoload');
    break;
case 'race_readback':
    ck(get_option($job)===$before,'fresh_request_observed_repopulated_stale_job');
    ck(storage_matches(),'storage_readback_ignores_stale_cache');
    $view=compare_database_option_view();
    ck($view['state']==='OPTION_VIEW_MISMATCH_HOLD'&&in_array('job',$view['changed_roles'],true)&&!$view['authorizing'],'stale repopulated option view denied despite exact storage');

    break;
case 'repair':
    wp_cache_set('fixture_unrelated_marker','preserve','fixture_group');
    $deny=repair_database_cache(true);
    ck($deny['state']==='CACHE_POSTIMAGE_NOT_MATCHED_HOLD'&&!$deny['cache_invalidation_attempted']&&get_option($job)===$before,'wrong postimage cannot invalidate stale cache');
    $repair=repair_database_cache();
    ck($repair['state']==='CACHE_READBACK_MATCHED_OBSERVED'&&$repair['option_readback_matched']&&!$repair['global_cache_convergence_verified']&&!$repair['database_retry_allowed'],'source cache reconciliation after stale repopulation');
    ck(wp_cache_get('fixture_unrelated_marker','fixture_group')==='preserve','unrelated cache group preserved');
    ck(get_option($job)===$after&&get_option($pending)===$p1&&get_option($finish)===$receipt,'targeted_cache_invalidation');
    ck(finish_fixture()==='ALREADY_MATCHED','exact_replay_no_second_write');
    $view=compare_database_option_view();
    ck($view['sampled_option_view_matched']&&!$view['evaluator_reads_bound'],'repaired option sample matches without inferring evaluator binding');
    $override=static fn()=>['fixture'=>'filter-override'];
    add_filter('pre_option_'.$claim,$override);
    try{
        $view=compare_database_option_view();
        ck($view['state']==='OPTION_VIEW_MISMATCH_HOLD'&&$view['changed_roles']===['claim'],'filtered authority option view denied');
    }finally{remove_filter('pre_option_'.$claim,$override);}

    break;
case 'outage_reader':
    wait_gate('release_outage');
    $cache_failed=false;
    try{get_option($job);}catch(Throwable $e){$cache_failed=true;}
    ck($cache_failed,'fixture_redis_outage_observed');
    ck(storage_matches(),'raw_readback_survives_redis_outage');
    ck(compare_database_option_view()['state']==='OPTION_VIEW_UNAVAILABLE_HOLD','authority option view unavailable during cache outage');

    $repair=repair_database_cache();
    ck($repair['state']==='CACHE_PROVIDER_UNAVAILABLE_HOLD'&&!$repair['database_retry_allowed']&&storage_matches(),'cache provider outage holds without database retry');

    break;
case 'readback':
    $db=connection();
    ck(read_raw($db,$job)===maybe_serialize($after)&&read_raw($db,$pending)===maybe_serialize($p1)&&read_raw($db,$finish)===maybe_serialize($receipt),'independent_serialized_postimage');
    ck(get_option($job)===$after&&get_option($pending)===$p1&&get_option($finish)===$receipt,'fresh_php_process_wordpress_postimage');
    ck(get_option($claim)===$cl&&get_option($other)==='preserve','claim_and_unrelated_preserved');
    $db->close();
    $missing=$reader::observe(str_repeat('e',32));
    ck($missing['writer_topology_verified'] && $missing['rows']===array_fill_keys(['job','claim','pending','finish'],null),'empty_scope_writer_identity_verified');
    function expect_denial($fn,$expected,$label){
        try{$fn();throw new RuntimeException('EXPECTED_DENIAL_MISSING');}
        catch(RuntimeException $e){ck(in_array($e->getMessage(),(array)$expected,true),$label);}
    }
    $wpdb->query('START TRANSACTION');
    try{
        expect_denial(fn()=>$reader::observe($id),'DATABASE_RECEIPT_EXTERNAL_TRANSACTION_DENIED','existing_transaction_denied');
        ck(MAD4B_SCP_Database_Transaction_Guard::transaction_state()===1,'caller_transaction_preserved');
    }finally{$wpdb->query('ROLLBACK');}
    $wpdb->query('SET SESSION autocommit=0');
    try{expect_denial(fn()=>$reader::observe($id),['DATABASE_RECEIPT_EXTERNAL_TRANSACTION_DENIED','DATABASE_RECEIPT_STATEMENT_WRITER_CHANGED'],'non_autocommit_read_denied');}
    finally{$wpdb->query('ROLLBACK');$wpdb->query('SET SESSION autocommit=1');}
    // Actual server read-only flag, disposable DB only.
    $db=connection();$db->query('SET GLOBAL read_only=1');
    try{expect_denial(fn()=>$reader::observe($id),'DATABASE_RECEIPT_WRITER_NOT_READY','read_only_server_denied');}
    finally{$db->query('SET GLOBAL read_only=0');$db->close();}
    $fault=fn($sql)=>str_contains($sql,' AS receipt_connection_id')?str_replace('CONNECTION_ID() AS receipt_connection_id','(CONNECTION_ID()+1) AS receipt_connection_id',$sql):$sql;
    add_filter('query',$fault);
    try{expect_denial(fn()=>$reader::observe($id),'DATABASE_RECEIPT_STATEMENT_WRITER_CHANGED','statement_identity_mismatch_denied');}
    finally{remove_filter('query',$fault);}
    ck(storage_matches(),'writer_verified_postimage_after_denials');
    echo "RESULT=ISOLATED_WP_PERSISTENT_CACHE_RECEIPT_VERIFIED\n";
    break;
}

echo 'PHASE_COMPLETE='.$argv[1].PHP_EOL;
