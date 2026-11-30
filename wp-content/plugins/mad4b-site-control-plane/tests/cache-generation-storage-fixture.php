<?php
/** Isolated persistence experiment, not a production storage provider. */
if(!defined('MAD4B_JE_ISOLATED_FIXTURE')||!MAD4B_JE_ISOLATED_FIXTURE||PHP_SAPI!=='cli'||ABSPATH!=='/fixture-wp/'||DB_NAME!=='resource_fixture')throw new RuntimeException('Fixture only');
global $wpdb;
if($wpdb->prefix!=='fixture_'||$wpdb->get_var('SELECT DATABASE()')!=='resource_fixture')throw new RuntimeException('Fixture database required');
$heads='fixture_cache_generation_heads';$receipts='fixture_cache_generation_receipts';
check($wpdb->query("CREATE TABLE $heads (scope_sha CHAR(64) NOT NULL, generation BIGINT UNSIGNED NOT NULL, PRIMARY KEY(scope_sha)) ENGINE=InnoDB")!==false,'fixture generation schema');
check($wpdb->query("CREATE TABLE $receipts (event_sha CHAR(64) NOT NULL, payload_sha CHAR(64) NOT NULL, PRIMARY KEY(event_sha)) ENGINE=InnoDB")!==false,'fixture receipt schema');
$scope=static fn($tenant,$resource,$context)=>hash('sha256',serialize(array($tenant,$resource,$context)));
$a=$scope('fixture-tenant-a','query:1','en');$b=$scope('fixture-tenant-a','query:1','es');$c=$scope('fixture-tenant-b','query:1','en');
$read=static function($db,$key)use($heads){
    $v=$db->get_var($db->prepare("SELECT generation FROM $heads WHERE scope_sha=%s",$key));
    if($db->last_error)throw new RuntimeException('generation read failed');
    return (int)$v;
};
$apply=static function($event,$keys,$fault=false)use($wpdb,$heads,$receipts){
    // The event ID is fixture-issued. No claim that a real provider has attested it.
    $keys=array_values(array_unique($keys));sort($keys,SORT_STRING);
    $event=hash('sha256',$event);$payload=hash('sha256',serialize($keys));
    if($wpdb->get_var('SELECT @@in_transaction')!=='0')throw new RuntimeException('Independent fixture transaction required');
    if($wpdb->query('START TRANSACTION')===false)throw new RuntimeException('begin failed');
    try{
        $seed=$wpdb->query($wpdb->prepare("INSERT INTO $receipts (event_sha,payload_sha) VALUES (%s,%s) ON DUPLICATE KEY UPDATE event_sha=event_sha",$event,$payload));
        if($seed===false)throw new RuntimeException('receipt write failed');
        $stored=$wpdb->get_var($wpdb->prepare("SELECT payload_sha FROM $receipts WHERE event_sha=%s FOR UPDATE",$event));
        if($stored!==$payload)throw new RuntimeException('event payload conflict');
        if($seed===0){if($wpdb->query('COMMIT')===false)throw new RuntimeException('replay commit failed');return 'replay';}
        foreach($keys as $key){
            $n=$wpdb->query($wpdb->prepare("INSERT INTO $heads (scope_sha,generation) VALUES (%s,1) ON DUPLICATE KEY UPDATE generation=generation+1",$key));
            if($n===false)throw new RuntimeException('generation write failed');
            if($fault)throw new RuntimeException('fixture injected failure');
        }
        if($wpdb->query('COMMIT')===false)throw new RuntimeException('commit failed');
        return 'applied';
    }catch(Throwable $e){$wpdb->query('ROLLBACK');throw $e;}
};
check($apply('event-1',array($a,$a,$b))==='applied','one event advances deduplicated scopes');
check($read($wpdb,$a)===1&&$read($wpdb,$b)===1&&$read($wpdb,$c)===0,'tenant and context isolation');
check($apply('event-1',array($b,$a))==='replay'&&$read($wpdb,$a)===1,'reordered event replay does not increment');
$conflict=false;try{$apply('event-1',array($c));}catch(RuntimeException $e){$conflict=$e->getMessage()==='event payload conflict';}
check($conflict&&$read($wpdb,$c)===0,'same event with different payload rejected');
$other=new wpdb(DB_USER,DB_PASSWORD,DB_NAME,DB_HOST);
check($other->get_var('SELECT DATABASE()')==='resource_fixture','independent fixture database connection');
$stale=$read($other,$a);
check($apply('event-2',array($a))==='applied'&&$read($other,$a)===$stale+1,'committed generation visible on independent connection');
check($apply('event-3',array($a))==='applied'&&$read($other,$a)===$stale+2,'atomic increment not based on stale client value');
$failed=false;try{$apply('event-fault',array($a,$b),true);}catch(RuntimeException $e){$failed=$e->getMessage()==='fixture injected failure';}
check($failed&&$read($other,$a)===3&&$read($other,$b)===1,'failure rolls back generation writes');
check($apply('event-fault',array($a,$b))==='applied'&&$read($other,$a)===4&&$read($other,$b)===2,'rolled-back receipt can be retried');
check($apply('event-fault',array($a,$b))==='replay'&&$read($other,$a)===4,'committed retry is idempotent');
check($read($other,$c)===0,'other tenant remains unchanged');
$other->close();
