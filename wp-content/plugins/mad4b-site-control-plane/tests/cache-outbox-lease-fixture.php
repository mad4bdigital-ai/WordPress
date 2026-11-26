<?php
/** Disposable coordination experiment; no production worker or cache dispatch. */
if(!defined('MAD4B_JE_ISOLATED_FIXTURE')||!MAD4B_JE_ISOLATED_FIXTURE||PHP_SAPI!=='cli'||ABSPATH!=='/fixture-wp/'||DB_NAME!=='resource_fixture')throw new RuntimeException('Fixture only');
global $wpdb;
if($wpdb->prefix!=='fixture_'||$wpdb->get_var('SELECT DATABASE()')!=='resource_fixture')throw new RuntimeException('Fixture database required');
$table='fixture_atomic_outbox';
check($wpdb->query("ALTER TABLE $table ADD owner VARCHAR(64) NOT NULL DEFAULT '', ADD fence BIGINT UNSIGNED NOT NULL DEFAULT 0, ADD lease_until BIGINT UNSIGNED NOT NULL DEFAULT 0, ADD attempts BIGINT UNSIGNED NOT NULL DEFAULT 0, ADD next_attempt BIGINT UNSIGNED NOT NULL DEFAULT 0")!==false,'fixture delivery coordination schema');
$events=$wpdb->get_col("SELECT event_sha FROM $table ORDER BY generation");
check(count($events)===2,'two committed events available for delivery');
$left=new mysqli('localhost','root','','resource_fixture',0,'/fixture-socket/db.sock');
$right=new mysqli('localhost','root','','resource_fixture',0,'/fixture-socket/db.sock');
$run=static function($db,$sql){$r=$db->query($sql);if($r===false)throw new RuntimeException('Fixture delivery SQL failed');return $r;};
$read=static function($id)use($wpdb,$table){return $wpdb->get_row($wpdb->prepare("SELECT state,owner,fence,lease_until,attempts,next_attempt FROM $table WHERE event_sha=%s",$id),ARRAY_A);};
// Explicit synthetic clock makes lease expiry deterministic; SQL row contention is real.
$claim=static function($id,$worker,$now)use($table){
    if(!preg_match('/^[a-f0-9]{64}$/D',$id)||!in_array($worker,array('worker-a','worker-b'),true))throw new RuntimeException('Invalid fixture identity');
    $now=(int)$now;$until=$now+30;
    return "UPDATE $table SET state='leased',owner='$worker',fence=fence+1,lease_until=$until,attempts=attempts+1 WHERE event_sha='$id' AND ((state='pending' AND next_attempt<=$now) OR (state='leased' AND lease_until<=$now))";
};
$ack=static function($db,$id,$worker,$fence,$now)use($table,$run){
    $sql="UPDATE $table SET state='confirmed',lease_until=0 WHERE event_sha='$id' AND state='leased' AND owner='$worker' AND fence=".(int)$fence." AND lease_until>".(int)$now;
    $run($db,$sql);return $db->affected_rows;
};
$retry=static function($db,$id,$worker,$fence,$now)use($table,$run){
    $sql="UPDATE $table SET state='pending',owner='',lease_until=0,next_attempt=".((int)$now+10)." WHERE event_sha='$id' AND state='leased' AND owner='$worker' AND fence=".(int)$fence." AND lease_until>".(int)$now;
    $run($db,$sql);return $db->affected_rows;
};
try{
    foreach(array($left,$right) as $db){
        check($run($db,'SELECT DATABASE()')->fetch_row()[0]==='resource_fixture','independent fixture worker identity');
        $run($db,'SET SESSION innodb_lock_wait_timeout=5');
    }
    list($one,$two)=$events;
    $left->begin_transaction();$right->begin_transaction();
    $run($left,$claim($one,'worker-a',100));
    check($left->affected_rows===1,'first worker claims pending event');
    check($right->query($claim($one,'worker-b',100),MYSQLI_ASYNC),'second worker dispatches competing claim');
    $r=array($right);$e=array($right);$reject=array($right);
    check(mysqli_poll($r,$e,$reject,0,200000)===0,'competing claim waits on locked event');
    check($read($one)['state']==='pending','uncommitted claim invisible');
    $left->commit();
    $r=array($right);$e=array($right);$reject=array($right);
    check(mysqli_poll($r,$e,$reject,5,0)===1&&$right->reap_async_query()&&$right->affected_rows===0,'competing claim loses after commit');
    $right->commit();
    $first=$read($one);
    check($first['owner']==='worker-a'&&(int)$first['fence']===1&&(int)$first['attempts']===1,'one durable lease recorded');
    $run($right,$claim($two,'worker-b',101));
    check($right->affected_rows===1&&$read($two)['owner']==='worker-b','different event can be claimed');
    check($ack($left,$one,'worker-a',1,130)===0,'expired owner cannot acknowledge');
    $run($right,$claim($one,'worker-b',130));
    check($right->affected_rows===1&&(int)$read($one)['fence']===2,'expired lease reclaimed with advanced fence');
    check($ack($left,$one,'worker-a',1,131)===0,'stale worker cannot confirm reclaimed event');
    check($ack($right,$one,'worker-b',1,131)===0,'stale fence rejected even for current owner');
    check($retry($right,$one,'worker-b',2,131)===1,'current lease releases event for delayed retry');
    $run($left,$claim($one,'worker-a',140));
    check($left->affected_rows===0,'retry delay respected');
    $run($left,$claim($one,'worker-a',141));
    check($left->affected_rows===1&&(int)$read($one)['fence']===3,'eligible retry advances fence');
    check($ack($right,$one,'worker-b',2,142)===0,'old retry owner cannot confirm');
    check($ack($left,$one,'worker-a',3,142)===1,'current fence confirms synthetic delivery');
    $run($right,$claim($one,'worker-b',200));
    check($right->affected_rows===0,'confirmed event cannot be reclaimed');
    check($read($two)['state']==='leased'&&$read($two)['owner']==='worker-b','unrelated lease unchanged');
    check((int)$read($one)['attempts']===3,'attempt counter preserved');
}finally{
    $left->close();$right->close();
}
