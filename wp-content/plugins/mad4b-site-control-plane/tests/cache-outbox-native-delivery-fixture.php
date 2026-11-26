<?php
/** Real native cache effects with durable lease reconciliation, disposable fixture only. */
if(!defined('MAD4B_JE_ISOLATED_FIXTURE')||!MAD4B_JE_ISOLATED_FIXTURE||PHP_SAPI!=='cli'||ABSPATH!=='/fixture-wp/'||DB_NAME!=='resource_fixture')throw new RuntimeException('Fixture only');
global $wpdb;
if($wpdb->prefix!=='fixture_'||$wpdb->get_var('SELECT DATABASE()')!=='resource_fixture')throw new RuntimeException('Fixture database required');
$table='fixture_native_delivery_outbox';
$event=hash('sha256','fixture-second-outage-event');
$state=static fn()=>$wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE event_sha=%s",$event),ARRAY_A);
if($phase==='seed'){
    check($wpdb->query("CREATE TABLE $table (event_sha CHAR(64) PRIMARY KEY, owner VARCHAR(64) NOT NULL DEFAULT '', fence BIGINT UNSIGNED NOT NULL DEFAULT 0, lease_until BIGINT UNSIGNED NOT NULL DEFAULT 0, state VARCHAR(32) NOT NULL, pre_stamp VARCHAR(100) NOT NULL DEFAULT '', generation BIGINT UNSIGNED NOT NULL) ENGINE=InnoDB")!==false,'native delivery outbox schema');
    return;
}
if(!in_array($phase,array('delivery-outage','delivery-apply','delivery-confirm','delivery-warm'),true))return;
if($phase==='delivery-outage'){
    // All DB effects commit together while the disposable persistent cache is unavailable.
    check(!\LiteSpeed\Object_Cache::cls()->usable(),'second outage backend unavailable');
    check($wpdb->query('START TRANSACTION')!==false,'native delivery atomic transaction begins');
    try{
        $g=$wpdb->get_var($wpdb->prepare('SELECT generation FROM fixture_cache_generation_heads WHERE scope_sha=%s FOR UPDATE',$pk));
        if($g!=='2'||get_post_meta($p2,'fixture_outage_active',true)!=='yes')throw new RuntimeException('unexpected fixture preimage');
        if(!update_post_meta($p2,'fixture_outage_active','no','yes'))throw new RuntimeException('fixture metadata update failed');
        if($wpdb->query($wpdb->prepare('UPDATE fixture_cache_generation_heads SET generation=generation+1 WHERE scope_sha=%s',$pk))!==1)throw new RuntimeException('generation update failed');
        if($wpdb->query($wpdb->prepare("INSERT INTO $table (event_sha,state,generation) VALUES (%s,'pending',3)",$event))!==1)throw new RuntimeException('outbox insert failed');
        if((string)$wpdb->get_var('SELECT @@in_transaction')!=='1'||$wpdb->query('COMMIT')===false)throw new RuntimeException('fixture commit failed');
    }catch(Throwable $e){$wpdb->query('ROLLBACK');throw $e;}
    check($state()['state']==='pending'&&$state()['generation']==='3','atomic pending delivery survives outage');
    return;
}
if($phase==='delivery-apply'){
    check(get_post_meta($p2,'fixture_outage_active',true)==='yes','second outage reproduces stale metadata');
    $stamp=wp_cache_get('last_changed','posts',true);
    check(is_string($stamp)&&$stamp!=='','native stamp preimage available');
    check($wpdb->query($wpdb->prepare("UPDATE $table SET owner='worker-a',fence=1,lease_until=130,state='entered',pre_stamp=%s WHERE event_sha=%s AND state='pending'",$stamp,$event))===1,'worker A records entry before provider effect');
    wp_cache_delete($p2,'post_meta');
    wp_cache_set_last_changed('posts');
    check(get_post_meta($p2,'fixture_outage_active',true)==='no','worker A native owner invalidation effective');
    check(wp_cache_get('last_changed','posts',true)!==$stamp,'worker A native stamp rotation effective');
    // Deliberately do not record completion, simulating response loss after the provider effect.
    check($state()['state']==='entered','provider effect without durable confirmation');
    return;
}
if($phase==='delivery-confirm'){
    $r=$state();
    check($r['state']==='entered'&&$r['owner']==='worker-a','uncertain provider entry recovered independently');
    check($wpdb->query($wpdb->prepare("UPDATE $table SET owner='worker-b',fence=fence+1,lease_until=160,state='reconciling' WHERE event_sha=%s AND state='entered' AND fence=1 AND lease_until<=130",$event))===1,'expired entered event moves to reconciliation');
    $stamp=wp_cache_get('last_changed','posts',true);
    $db=$wpdb->get_var($wpdb->prepare("SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id=%d AND meta_key=%s",$p2,'fixture_outage_active'));
    check($db==='no'&&get_post_meta($p2,'fixture_outage_active',true)===$db,'independent owner readback matches database');
    check(is_string($stamp)&&$stamp!==''&&$stamp!==$r['pre_stamp'],'independent native stamp differs from preimage');
    $normal=$posts();
    check($post_ids($normal->get_items())===array($p1)&&(int)$normal->get_items_total_count()===1,'normal native query postcondition verified without bypass');
    check($wpdb->query($wpdb->prepare("UPDATE $table SET state='confirmed' WHERE event_sha=%s AND owner='worker-a' AND fence=1 AND state='reconciling'",$event))===0,'expired worker cannot confirm');
    check($wpdb->query($wpdb->prepare("UPDATE $table SET state='confirmed',lease_until=0 WHERE event_sha=%s AND owner='worker-b' AND fence=2 AND state='reconciling' AND lease_until>131",$event))===1,'reconciler confirms observed provider effect');
    check(wp_cache_get('last_changed','posts',true)===$stamp,'reconciliation did not repeat native stamp rotation');
    return;
}
$normal=$posts();$h=$hits;
check($state()['state']==='confirmed'&&$state()['fence']==='2','confirmed delivery persists across processes');
check($post_ids($normal->get_items())===array($p1)&&(int)$normal->get_items_total_count()===1&&$hits===$h+1,'fresh request warm correct post generation');
check(get_post_meta($p2,'fixture_outage_active',true)==='no','fresh request correct metadata');
