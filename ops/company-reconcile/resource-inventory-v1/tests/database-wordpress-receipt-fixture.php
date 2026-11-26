<?php
/** Disposable acceptance only. No live credentials, endpoints or authority. */
if(PHP_SAPI!=='cli'||__DIR__!=='/fixture-wp'||file_exists(__DIR__.'/wp-config.php')||
   !file_exists('/fixture-socket/db.sock')||defined('ABSPATH')||!in_array($argv[1]??'', ['seed','commit','reconcile','readback'],true))
    throw new RuntimeException('ISOLATED_FIXTURE_REQUIRED');
define('ABSPATH',__DIR__.'/');
define('DB_NAME','resource_fixture');define('DB_USER','root');define('DB_PASSWORD','');
define('DB_HOST','localhost:/fixture-socket/db.sock');define('DB_CHARSET','utf8mb4');define('DB_COLLATE','');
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
$job='fixture_database_job';$claim='fixture_database_claim';$pending='fixture_database_pending';$finish='fixture_database_finish';$other='fixture_unrelated';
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
function change_raw($db,$key,$old,$new){
    $st=$db->prepare('UPDATE fixture_options SET option_value=? WHERE option_name=? AND BINARY option_value=BINARY ?');
    $st->bind_param('sss',$new,$key,$old);$st->execute();$n=$st->affected_rows;$st->close();
    if($n!==1)throw new RuntimeException('FIXTURE_CAS_FAILED');
}
function finish_fixture($inject=false){
    global $job,$claim,$pending,$finish,$before,$after,$cl,$p0,$p1,$receipt;
    $db=connection();$db->begin_transaction();
    try{
        $j=read_raw($db,$job,true);$c=read_raw($db,$claim,true);$p=read_raw($db,$pending,true);$f=read_raw($db,$finish,true);
        if($c!==maybe_serialize($cl))throw new RuntimeException('FIXTURE_CLAIM_CHANGED');
        if($j===maybe_serialize($after)&&$p===maybe_serialize($p1)&&$f===maybe_serialize($receipt)){
            $db->commit();return 'ALREADY_MATCHED';
        }
        if($j!==maybe_serialize($before)||$p!==maybe_serialize($p0)||$f!==null)throw new RuntimeException('FIXTURE_PREIMAGE_CHANGED');
        $value=maybe_serialize($receipt);
        $st=$db->prepare("INSERT INTO fixture_options(option_name,option_value,autoload) VALUES (?,?,'off')");
        $st->bind_param('ss',$finish,$value);$st->execute();$st->close();
        change_raw($db,$pending,$p,maybe_serialize($p1));
        if($inject)throw new RuntimeException('FIXTURE_INJECTED_FAILURE');
        change_raw($db,$job,$j,maybe_serialize($after));
        $db->commit();return 'COMMITTED';
    }catch(Throwable $e){$db->rollback();throw $e;}finally{$db->close();}
}
if($argv[1]!=='seed')wp_installing(false);
switch($argv[1]){
case 'seed':
    ck((int)$wpdb->get_var('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()')===0,'empty_database');
    make_db_current_silent('all');
    update_option('siteurl','http://fixture.invalid');
    update_option('home','http://fixture.invalid');
    wp_installing(false);
    ck(add_option($job,$before,'',true)&&add_option($claim,$cl,'',false)&&add_option($pending,$p0,'',false)&&add_option($other,'preserve','',false),'native_option_seed');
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
    ck(get_option($job)===$after&&get_option($pending)===$p1&&get_option($finish)===$receipt,'targeted_cache_invalidation');
    ck(finish_fixture()==='ALREADY_MATCHED','exact_replay_no_second_write');
    break;
case 'readback':
    $db=connection();
    ck(read_raw($db,$job)===maybe_serialize($after)&&read_raw($db,$pending)===maybe_serialize($p1)&&read_raw($db,$finish)===maybe_serialize($receipt),'independent_serialized_postimage');
    ck(get_option($job)===$after&&get_option($pending)===$p1&&get_option($finish)===$receipt,'fresh_php_process_wordpress_postimage');
    ck(get_option($claim)===$cl&&get_option($other)==='preserve','claim_and_unrelated_preserved');
    $db->close();
    echo "RESULT=ISOLATED_WP_PERSISTENT_CACHE_RECEIPT_VERIFIED\n";
    break;
}

echo 'PHASE_COMPLETE='.$argv[1].PHP_EOL;
