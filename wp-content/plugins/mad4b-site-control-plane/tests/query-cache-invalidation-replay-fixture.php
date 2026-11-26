<?php
/** Durable invalidation replay experiment, restricted to disposable fixture. */
if(!defined('MAD4B_JE_ISOLATED_FIXTURE')||!MAD4B_JE_ISOLATED_FIXTURE||PHP_SAPI!=='cli'||ABSPATH!=='/fixture-wp/'||DB_NAME!=='resource_fixture')throw new RuntimeException('Fixture only');
global $wpdb;
if($wpdb->prefix!=='fixture_'||$wpdb->get_var('SELECT DATABASE()')!=='resource_fixture')throw new RuntimeException('Fixture database required');
$journal='fixture_cache_invalidation_journal';
if($phase==='seed'){
    check($wpdb->query("CREATE TABLE $journal (target VARCHAR(100) PRIMARY KEY, state VARCHAR(24) NOT NULL, receipt VARCHAR(100) NOT NULL DEFAULT '') ENGINE=InnoDB")!==false,'durable invalidation journal initialized');
}
$enqueue=static function($target)use($wpdb,$journal){
    $r=$wpdb->query($wpdb->prepare("INSERT INTO $journal (target,state) VALUES (%s,'pending') ON DUPLICATE KEY UPDATE target=target",$target));
    if($r===false)throw new RuntimeException('journal enqueue failed');
    return $r;
};
$replay=static function($target)use($wpdb,$journal,$p2){
    if(!\LiteSpeed\Object_Cache::cls()->usable())return 'backend_unavailable';
    $row=$wpdb->get_row($wpdb->prepare("SELECT state,receipt FROM $journal WHERE target=%s",$target),ARRAY_A);
    if(!$row)throw new RuntimeException('journal target missing');
    if($row['state']==='confirmed')return 'confirmed';
    if($target==='terms:last_changed'||$target==='posts:last_changed'){
        $group=explode(':',$target)[0];
        wp_cache_set_last_changed($group);
        $receipt=wp_cache_get('last_changed',$group,true);
        if(!is_string($receipt)||$receipt==='')throw new RuntimeException('stamp readback failed');
    }elseif($target==='post_meta:'.$p2){
        wp_cache_delete($p2,'post_meta');
        $found=false;wp_cache_get($p2,'post_meta',true,$found);
        if($found)throw new RuntimeException('owner cache still present');
        $receipt='absent';
    }else throw new RuntimeException('unexpected fixture target');
    if($wpdb->query($wpdb->prepare("UPDATE $journal SET state='applied_unverified',receipt=%s WHERE target=%s",$receipt,$target))!==1)throw new RuntimeException('journal update failed');
    return 'applied_unverified';
};
