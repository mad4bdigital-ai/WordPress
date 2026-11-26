<?php
/** Connect the disposable ledger to native query cache groups, without live hooks. */
if(!defined('MAD4B_JE_ISOLATED_FIXTURE')||!MAD4B_JE_ISOLATED_FIXTURE||PHP_SAPI!=='cli'||ABSPATH!=='/fixture-wp/'||DB_NAME!=='resource_fixture')throw new RuntimeException('Fixture only');
global $wpdb;
if($wpdb->prefix!=='fixture_'||$wpdb->get_var('SELECT DATABASE()')!=='resource_fixture')throw new RuntimeException('Fixture database required');
$reader=new wpdb(DB_USER,DB_PASSWORD,DB_NAME,DB_HOST);
$tenant='fixture-tenant-binding';
$scope1=$scope($tenant,'query:binding-one','en');
$scope2=$scope($tenant,'query:binding-two','en');
$definition=hash('sha256','fixture-definition-v1');
$generation=static function($key)use($reader){
    $value=$reader->get_var($reader->prepare("SELECT generation FROM fixture_cache_generation_heads WHERE scope_sha=%s",$key));
    if($reader->last_error||!is_string($value)||!preg_match('/^[1-9][0-9]*$/D',$value))return null;
    return $value;
};
$bind=static function($id,$key,$revision)use($generation){
    $gen=$generation($key);
    $q=new \Jet_Engine\Query_Builder\Queries\Terms_Query(array('id'=>'fixture-ledger-binding','type'=>'terms','query'=>array('taxonomy'=>array('fixture_scope'),'object_ids'=>array($id),'hide_empty'=>false),'cache_query'=>$gen!==null,'cache_expires'=>60));
    if($gen!==null)$q->cache_group='fixture-ledger-'.hash('sha256',serialize(array($key,$revision,$gen)));
    return $q;
};
$hits=0;
add_action('jet-engine/query-builder/query/before-get-items',$watch,10,2);
try{
    $missing=$bind($p1,$scope1,$definition);
    check(!$missing->cache_query,'missing persistent head disables fixture query cache');
    check($apply('binding-seed',array($scope1,$scope2))==='applied','persistent binding heads initialized');
    $q1=$bind($p1,$scope1,$definition);$q2=$bind($p2,$scope2,$definition);
    $expected=array($term_a,$term_b);sort($expected);
    check($ids($q1)===$expected&&$q1->get_items_total_count()===2,'persistent generation one native items and count');
    check($ids($q2)===array($term_b),'unrelated generation one native result');
    $old_group=$q1->cache_group;$other_group=$q2->cache_group;
    $old_items=$q1->get_items();
    $h=$hits;check($ids($q1)===$expected&&$hits>$h,'generation one warm native cache hit');
    explain(wp_set_object_terms($p1,array($term_a),'fixture_scope'));
    check($apply('binding-change',array($scope1))==='applied','changed scope generation committed');
    $fresh=$bind($p1,$scope1,$definition);$other=$bind($p2,$scope2,$definition);
    check($fresh->cache_group!==$old_group&&$generation($scope1)==='2','independent reader selects advanced cache group');
    check($ids($fresh)===array($term_a)&&$fresh->get_items_total_count()===1,'advanced generation refreshes native items and count');
    $h=$hits;check($other->cache_group===$other_group&&$ids($other)===array($term_b)&&$hits>$h,'unrelated native cache remains warm');
    // Simulate late cache population by an already bound old-generation reader.
    $q1->update_query_cache($old_items);$q1->update_query_cache(2,'count');
    $h=$hits;check($ids($fresh)===array($term_a)&&$fresh->get_items_total_count()===1&&$hits>$h,'late old-generation cache write cannot contaminate new group');
    check($apply('binding-change',array($scope1))==='replay','persistent event replay recognized');
    $again=$bind($p1,$scope1,$definition);
    check($again->cache_group===$fresh->cache_group,'replay retains current cache group');
    $revised=$bind($p1,$scope1,hash('sha256','fixture-definition-v2'));
    check($revised->cache_group!==$fresh->cache_group,'definition fingerprint separates namespace');
    check($ids($revised)===array($term_a),'new definition namespace reads current data');
}finally{
    remove_action('jet-engine/query-builder/query/before-get-items',$watch,10);
    $reader->close();
}
