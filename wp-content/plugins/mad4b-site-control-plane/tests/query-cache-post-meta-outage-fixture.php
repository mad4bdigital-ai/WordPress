<?php
/** Additional native cache layer evidence in the disposable Redis fixture. */
if(!defined('MAD4B_JE_ISOLATED_FIXTURE')||!MAD4B_JE_ISOLATED_FIXTURE||PHP_SAPI!=='cli'||ABSPATH!=='/fixture-wp/'||DB_NAME!=='resource_fixture')throw new RuntimeException('Fixture only');
global $wpdb;
if($wpdb->prefix!=='fixture_'||$wpdb->get_var('SELECT DATABASE()')!=='resource_fixture')throw new RuntimeException('Fixture database required');
$post_args=array('post_type'=>'post','post_status'=>'publish','post__in'=>array($p1,$p2),'posts_per_page'=>-1,'meta_query'=>array(array('key'=>'fixture_outage_active','value'=>'yes','compare'=>'=')));
$pk=hash('sha256','fixture-post-meta-scope');
if($phase==='seed'){
    update_post_meta($p1,'fixture_outage_active','yes');
    update_post_meta($p2,'fixture_outage_active','no');
    check($wpdb->query($wpdb->prepare('INSERT INTO fixture_cache_generation_heads VALUES (%s,1)',$pk))===1,'post generation initialized');
}
$posts=static function($bypass=false)use($post_args,$wpdb,$pk){
    $g=$wpdb->get_var($wpdb->prepare('SELECT generation FROM fixture_cache_generation_heads WHERE scope_sha=%s',$pk));
    if(!is_string($g)||!preg_match('/^[1-9][0-9]*$/D',$g)||$wpdb->last_error)throw new RuntimeException('Invalid post generation');
    $args=$post_args;if($bypass)$args['cache_results']=false;
    $q=new \Jet_Engine\Query_Builder\Queries\Posts_Query(array('id'=>'fixture-outage-posts','type'=>'posts','query'=>$args,'cache_query'=>true,'cache_expires'=>120));
    $q->cache_group='fixture-ledger-'.hash('sha256',serialize(array($pk,$g)));
    return $q;
};
$post_ids=static function($rows){$out=array_map(static fn($p)=>(int)$p->ID,$rows);sort($out);return $out;};
$expected=array($p1,$p2);sort($expected);
$h=$hits;
if($phase==='seed'||$phase==='warm'){
    $q=$posts();
    check($post_ids($q->get_items())===array($p1)&&(int)$q->get_items_total_count()===1,'native post predicate baseline '.$phase);
    check(get_post_meta($p2,'fixture_outage_active',true)==='no','metadata baseline '.$phase);
    check($hits===$h+($phase==='warm'?1:0),'post cache hit state '.$phase);
}elseif($phase==='outage'){
    check(get_post_meta($p2,'fixture_outage_active',true)==='no','outage metadata reads DB');
    check((bool)update_post_meta($p2,'fixture_outage_active','yes'),'outage metadata write');
    check($wpdb->query($wpdb->prepare('UPDATE fixture_cache_generation_heads SET generation=generation+1 WHERE scope_sha=%s',$pk))===1,'outage advances post generation');
    $q=$posts();
    check($post_ids($q->get_items())===$expected&&(int)$q->get_items_total_count()===2,'outage post predicate current');
    check($enqueue('posts:last_changed')===1&&$enqueue('post_meta:'.$p2)===1,'post and metadata invalidations durably queued');
}elseif($phase==='recover'){
    $q=$posts();
    $native=new WP_Query($q->get_query_args());
    $db=$wpdb->get_col($wpdb->prepare("SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key=%s AND meta_value=%s ORDER BY post_id",'fixture_outage_active','yes'));
    check(array_map('intval',$db)===$expected,'database confirms updated post predicate');
    check($post_ids($native->posts)===array($p1)&&(int)$native->found_posts===1,'native WP post query retains stale membership');
    check(get_post_meta($p2,'fixture_outage_active',true)==='no','native metadata cache retains stale owner value');
    $fresh=$posts(true);
    check($fresh->get_query_args()['cache_results']===false,'scoped post result cache bypass');
    check($post_ids($fresh->get_items())===$expected&&(int)$fresh->get_items_total_count()===2,'post bypass reads current membership and count');
    check(get_post_meta($p2,'fixture_outage_active',true)==='no','result cache bypass alone does not repair metadata');
    wp_cache_set($p1,array('sentinel'=>true),'fixture-unrelated-owner',120);
    check($replay('post_meta:'.$p2)==='applied_unverified','owner metadata replay awaits confirmation');
    check($replay('posts:last_changed')==='applied_unverified','post stamp replay awaits confirmation');
    check(get_post_meta($p2,'fixture_outage_active',true)==='yes','exact owner metadata cache deletion refreshes value');
    check(wp_cache_get($p1,'fixture-unrelated-owner')===array('sentinel'=>true),'unrelated cache marker preserved');
}elseif($phase==='recovered-warm'){
    $fresh=$posts(true);
    check($post_ids($fresh->get_items())===$expected&&(int)$fresh->get_items_total_count()===2&&$hits===$h+1,'independent request warm refreshed post query');
    check(get_post_meta($p2,'fixture_outage_active',true)==='yes','independent request refreshed metadata');
}
