<?php
/** Overlapping database transactions on the disposable fixture only. */
if(!defined('MAD4B_JE_ISOLATED_FIXTURE')||!MAD4B_JE_ISOLATED_FIXTURE||PHP_SAPI!=='cli'||ABSPATH!=='/fixture-wp/'||DB_NAME!=='resource_fixture')throw new RuntimeException('Fixture only');
global $wpdb;
if($wpdb->prefix!=='fixture_'||$wpdb->get_var('SELECT DATABASE()')!=='resource_fixture')throw new RuntimeException('Fixture database required');
if(!defined('MYSQLI_ASYNC')||!function_exists('mysqli_poll'))throw new RuntimeException('Async mysqli unavailable');
$left=new mysqli('localhost','root','','resource_fixture',0,'/fixture-socket/db.sock');
$right=new mysqli('localhost','root','','resource_fixture',0,'/fixture-socket/db.sock');
$exec=static function($db,$sql){$r=$db->query($sql);if($r===false)throw new RuntimeException('Fixture SQL failed');return $r;};
foreach(array($left,$right) as $db){
    check($exec($db,'SELECT DATABASE()')->fetch_row()[0]==='resource_fixture','concurrent connection fixture identity');
    $exec($db,'SET SESSION innodb_lock_wait_timeout=5');
}
$heads='fixture_cache_generation_heads';$receipts='fixture_cache_generation_receipts';
$key=hash('sha256','fixture-concurrent-scope');$payload=hash('sha256',serialize(array($key)));
$receipt=static fn($id)=>"INSERT INTO $receipts (event_sha,payload_sha) VALUES ('".hash('sha256',$id)."','$payload') ON DUPLICATE KEY UPDATE event_sha=event_sha";
$increment="INSERT INTO $heads (scope_sha,generation) VALUES ('$key',1) ON DUPLICATE KEY UPDATE generation=generation+1";
$read=static function()use($wpdb,$heads,$key){return (int)$wpdb->get_var($wpdb->prepare("SELECT generation FROM $heads WHERE scope_sha=%s",$key));};
$blocked=static function($db,$sql){
    if(!$db->query($sql,MYSQLI_ASYNC))throw new RuntimeException('async dispatch failed');
    $r=array($db);$e=array($db);$reject=array($db);
    return mysqli_poll($r,$e,$reject,0,200000)===0;
};
$finish=static function($db){
    $r=array($db);$e=array($db);$reject=array($db);
    if(mysqli_poll($r,$e,$reject,5,0)!==1)throw new RuntimeException('async completion timeout');
    if($db->reap_async_query()===false)throw new RuntimeException('async query failed');
    return $db->affected_rows;
};
try{
    $left->begin_transaction();$right->begin_transaction();
    $exec($left,$receipt('concurrent-a'));$exec($right,$receipt('concurrent-b'));
    $exec($left,$increment);
    check($blocked($right,$increment),'distinct event writer waits on same generation head');
    check($read()===0,'uncommitted generation invisible to independent reader');
    $left->commit();$finish($right);$right->commit();
    check($read()===2,'two overlapping distinct events increment exactly twice');

    $left->begin_transaction();$right->begin_transaction();
    $exec($left,$receipt('concurrent-same'));$exec($left,$increment);
    check($blocked($right,$receipt('concurrent-same')),'duplicate event writer waits on receipt lock');
    $left->commit();$affected=$finish($right);
    check($affected===0,'committed duplicate receipt is a no-op');
    $right->commit();
    check($read()===3,'concurrent duplicate advances generation once');

    $left->begin_transaction();$right->begin_transaction();
    $exec($left,$receipt('concurrent-rollback'));$exec($left,$increment);
    check($blocked($right,$receipt('concurrent-rollback')),'retry waits on uncommitted receipt');
    $left->rollback();$affected=$finish($right);
    check($affected===1,'retry acquires receipt after first writer rollback');
    $exec($right,$increment);$right->commit();
    check($read()===4,'rollback and waiting retry advance only once');
    $count=(int)$wpdb->get_var("SELECT COUNT(*) FROM $receipts WHERE payload_sha='$payload'");
    check($count===4,'four distinct committed receipts match generation');
}finally{
    $left->close();$right->close();
}
