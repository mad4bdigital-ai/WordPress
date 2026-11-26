<?php
/** Atomic content/generation/outbox experiment. Never installed in a live site. */
if(!defined('MAD4B_JE_ISOLATED_FIXTURE')||!MAD4B_JE_ISOLATED_FIXTURE||PHP_SAPI!=='cli'||ABSPATH!=='/fixture-wp/'||DB_NAME!=='resource_fixture')throw new RuntimeException('Fixture only');
global $wpdb;
if($wpdb->prefix!=='fixture_'||$wpdb->get_var('SELECT DATABASE()')!=='resource_fixture'||wp_using_ext_object_cache())throw new RuntimeException('Isolated request-local cache required');
$head='fixture_cache_generation_heads';$outbox='fixture_atomic_outbox';
$key=hash('sha256','fixture-atomic-post-meta');
$field='fixture_atomic_flag';
check($wpdb->query("CREATE TABLE $outbox (event_sha CHAR(64) PRIMARY KEY,payload_sha CHAR(64) NOT NULL,scope_sha CHAR(64) NOT NULL,generation BIGINT UNSIGNED NOT NULL,state VARCHAR(24) NOT NULL) ENGINE=InnoDB")!==false,'atomic outbox schema');
foreach(array($wpdb->postmeta,$head,$outbox) as $table){
    check($wpdb->get_var($wpdb->prepare('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s',$table))==='InnoDB','transactional table '.$table);
}
check((bool)add_post_meta($p1,$field,'a',true),'atomic fixture metadata seeded');
check($wpdb->query($wpdb->prepare("INSERT INTO $head VALUES (%s,1)",$key))===1,'atomic fixture generation seeded');
$observer=new wpdb(DB_USER,DB_PASSWORD,DB_NAME,DB_HOST);
$state=static function($db)use($p1,$field,$key,$head,$outbox){
    $v=$db->get_var($db->prepare("SELECT meta_value FROM {$GLOBALS['wpdb']->postmeta} WHERE post_id=%d AND meta_key=%s",$p1,$field));
    $g=$db->get_var($db->prepare("SELECT generation FROM $head WHERE scope_sha=%s",$key));
    $n=$db->get_var($db->prepare("SELECT COUNT(*) FROM $outbox WHERE scope_sha=%s",$key));
    if($db->last_error)throw new RuntimeException('state read failed');
    return array($v,(int)$g,(int)$n);
};
$mutate=static function($event,$expected,$next,$fault='')use($wpdb,$head,$outbox,$key,$field,$p1,$observer,$state){
    $id=hash('sha256',$event);$payload=hash('sha256',serialize(array($key,$expected,$next)));
    if((string)$wpdb->get_var('SELECT @@in_transaction')!=='0')throw new RuntimeException('external transaction');
    if($wpdb->query('START TRANSACTION')===false)throw new RuntimeException('begin failed');
    try{
        $generation=$wpdb->get_var($wpdb->prepare("SELECT generation FROM $head WHERE scope_sha=%s FOR UPDATE",$key));
        if(!is_string($generation)||!ctype_digit($generation))throw new RuntimeException('head missing');
        $prior=$wpdb->get_row($wpdb->prepare("SELECT payload_sha,generation FROM $outbox WHERE event_sha=%s FOR UPDATE",$id),ARRAY_A);
        if($prior){
            if($prior['payload_sha']!==$payload)throw new RuntimeException('event conflict');
            if($wpdb->query('COMMIT')===false)throw new RuntimeException('replay commit failed');
            return 'replay';
        }
        $rows=$wpdb->get_col($wpdb->prepare("SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id=%d AND meta_key=%s FOR UPDATE",$p1,$field));
        if($rows!==array($expected)||$next===$expected)throw new RuntimeException('preimage mismatch or no-op');
        wp_cache_delete($p1,'post_meta');
        if(!update_post_meta($p1,$field,$next,$expected))throw new RuntimeException('native update failed');
        if($fault==='after_content')throw new RuntimeException('injected after content');
        if($wpdb->query($wpdb->prepare("UPDATE $head SET generation=generation+1 WHERE scope_sha=%s",$key))!==1)throw new RuntimeException('head advance failed');
        if($fault==='after_generation')throw new RuntimeException('injected after generation');
        if($wpdb->query($wpdb->prepare("INSERT INTO $outbox VALUES (%s,%s,%s,%d,'pending')",$id,$payload,$key,(int)$generation+1))!==1)throw new RuntimeException('outbox insert failed');
        if($fault==='after_outbox')throw new RuntimeException('injected after outbox');
        if($state($observer)!==array($expected,(int)$generation,(int)$generation-1))throw new RuntimeException('uncommitted state leaked');
        if((string)$wpdb->get_var('SELECT @@in_transaction')!=='1')throw new RuntimeException('transaction lost');
        if($wpdb->query('COMMIT')===false)throw new RuntimeException('commit uncertain');
    }catch(Throwable $e){
        if((string)$wpdb->get_var('SELECT @@in_transaction')==='1')$wpdb->query('ROLLBACK');
        wp_cache_delete($p1,'post_meta');
        throw $e;
    }
    if($fault==='after_commit')throw new RuntimeException('simulated response loss after commit');
    return 'applied';
};
try{
    foreach(array('after_content','after_generation','after_outbox') as $fault){
        $failed=false;try{$mutate('event-fault-'.$fault,'a','b',$fault);}catch(RuntimeException $e){$failed=str_starts_with($e->getMessage(),'injected');}
        check($failed&&$state($observer)===array('a',1,0),'rollback all three state layers '.$fault);
    }
    check($mutate('event-one','a','b')==='applied'&&$state($observer)===array('b',2,1),'atomic commit visible across independent connection');
    check($mutate('event-one','a','b')==='replay'&&$state($observer)===array('b',2,1),'exact retry does not repeat mutation or increment');
    $conflict=false;try{$mutate('event-one','a','c');}catch(RuntimeException $e){$conflict=$e->getMessage()==='event conflict';}
    check($conflict&&$state($observer)===array('b',2,1),'event payload conflict rejected');
    $stale=false;try{$mutate('event-stale','a','c');}catch(RuntimeException $e){$stale=$e->getMessage()==='preimage mismatch or no-op';}
    check($stale&&$state($observer)===array('b',2,1),'stale preimage rejected without outbox');
    $lost=false;try{$mutate('event-two','b','c','after_commit');}catch(RuntimeException $e){$lost=$e->getMessage()==='simulated response loss after commit';}
    check($lost&&$state($observer)===array('c',3,2),'postcommit response loss leaves durable pending event');
    check($mutate('event-two','b','c')==='replay'&&$state($observer)===array('c',3,2),'retry reconciles committed event after response loss');
    $pending=$observer->get_col("SELECT generation FROM $outbox WHERE state='pending' ORDER BY generation");
    check(array_map('intval',$pending)===array(2,3),'independent reader recovers ordered pending generations');
    check($wpdb->query('START TRANSACTION')!==false,'caller transaction starts');
    $nested=false;try{$mutate('event-nested','c','d');}catch(RuntimeException $e){$nested=$e->getMessage()==='external transaction';}
    check($nested&&(string)$wpdb->get_var('SELECT @@in_transaction')==='1','caller transaction preserved');
    $wpdb->query('ROLLBACK');
    check($state($observer)===array('c',3,2),'nested rejection leaves durable state unchanged');
}finally{
    if((string)$wpdb->get_var('SELECT @@in_transaction')==='1')$wpdb->query('ROLLBACK');
    $observer->close();
}
