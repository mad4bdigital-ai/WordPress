<?php
/** Standalone fixture: mount ONLY copied WordPress core, no wp-config or live wp-content. */
if (PHP_SAPI !== 'cli' || __DIR__ !== '/fixture-wp' || file_exists(__DIR__.'/wp-config.php')
    || !file_exists('/fixture-socket/db.sock') || defined('ABSPATH'))
    throw new RuntimeException('ISOLATED_FIXTURE_REQUIRED');
define('ABSPATH',__DIR__.'/');
define('DB_NAME','resource_fixture');
define('DB_USER','root');
define('DB_PASSWORD','');
define('DB_HOST','localhost:/fixture-socket/db.sock');
define('DB_CHARSET','utf8mb4');
define('DB_COLLATE','');
define('WP_INSTALLING',true);
define('MAD4B_JE_ISOLATED_FIXTURE',true);
define('WP_DEBUG',false);
define('DISABLE_WP_CRON',true);
define('WP_HOME','http://fixture.invalid');
define('WP_SITEURL','http://fixture.invalid');
$table_prefix='fixture_';
$_SERVER['HTTP_HOST']='fixture.invalid';
$_SERVER['REQUEST_URI']='/';
$_SERVER['SERVER_PROTOCOL']='HTTP/1.1';
require ABSPATH.'wp-settings.php';
require_once ABSPATH.'wp-admin/includes/upgrade.php';
global $wpdb;
function check($ok,$name){if(!$ok)throw new RuntimeException($name);echo 'PASS '.$name.PHP_EOL;}
function fixture_native_cache_usable(){
    $native=\LiteSpeed\Object_Cache::cls();
    if(is_callable([$native,'usable']))return $native->usable()===true;
    if(is_callable([$native,'test_connection']))return $native->test_connection()===true;
    throw new RuntimeException('Unsupported native cache connection observation');
}
function fixture_native_cache_configured(){
    $native=\LiteSpeed\Object_Cache::cls();
    if(is_callable([$native,'configured']))return $native->configured()===true;
    $path=WP_CONTENT_DIR.'/.litespeed_conf.dat';
    if(!is_readable($path))return false;
    $config=json_decode(file_get_contents($path),true);
    return is_array($config)&&($config['object-kind']??false)===true&&($config['object-host']??'')==='/fixture-socket/redis.sock';
}
function explain($x){if(is_wp_error($x))throw new RuntimeException($x->get_error_code().':'.$x->get_error_message());}
check($wpdb->get_var('SELECT DATABASE()')==='resource_fixture','isolated database identity');
$phase=$argv[1]??'';
if(!in_array($phase,array('seed','warm','change','verify','outage','recover','recovered-warm','replay-verify','delivery-outage','delivery-apply','delivery-confirm','delivery-warm'),true))throw new RuntimeException('Invalid fixture phase');
$provider=$argv[2]??'ci';
if($provider==='litespeed'){
    check(defined('LSCWP_OBJECT_CACHE')&&class_exists('LiteSpeed\\Object_Cache'),'native LiteSpeed drop-in loaded');
    check(fixture_native_cache_configured(),'native backend configured');
    if(in_array($phase,array('outage','delivery-outage'),true)){
        check(!fixture_native_cache_usable(),'fixture Redis socket unavailable to native provider');
    }else{
        check(wp_using_ext_object_cache()&&!defined('LITESPEED_OC_FAILURE')&&fixture_native_cache_usable(),'native backend usable');
    }
}else{
    check($provider==='ci'&&wp_using_ext_object_cache()&&defined('MAD4B_CI_REDIS_OBJECT_CACHE'),'disposable Redis drop-in loaded');
}
if($phase==='seed'){
    $count=$wpdb->get_var('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()');
    if(!in_array($count,array(0,'0'),true)||$wpdb->last_error)throw new RuntimeException('Empty fixture database required');
    make_db_current_silent('all');
    update_option('siteurl','http://fixture.invalid');update_option('home','http://fixture.invalid');
    populate_roles();
    $uid=wp_insert_user(array('user_login'=>'fixture_admin','user_pass'=>wp_generate_password(),'role'=>'administrator'));explain($uid);
}else{$uid=(int)get_user_by('login','fixture_admin')->ID;}
wp_set_current_user($uid);
check(current_user_can('manage_options'),'fixture administrator');
require ABSPATH.'wp-content/plugins/jet-engine/jet-engine.php';
$j=jet_engine();
\Jet_Engine\MCP_Tools\Registry::instance()->load();
$j->framework_loader();
$j->framework->store_versions();
$j->framework->include_modules();
require_once ABSPATH.'wp-content/plugins/jet-engine/includes/core/db.php';
if($phase==='seed')Jet_Engine_DB::create_all_tables();
update_option('jet_engine_modules',array('calendar','maps-listings','custom-content-types','data-stores','rest-api-listings'));
$j->init();
$j->components->register_components();
$j->components->init_components();
check(isset($j->cpt->data,$j->taxonomies->data),'native JetEngine providers loaded');


foreach(array('Jet_Engine\Modules\Custom_Content_Types\Module','Jet_Engine\Modules\Rest_API_Listings\Module','Jet_Engine\Modules\Data_Stores\Module') as $module){if(class_exists($module,false))$module::instance()->init();}

register_taxonomy('fixture_scope','post');
if($phase==='seed'){
    $a=wp_insert_term('Fixture A','fixture_scope');explain($a);
    $b=wp_insert_term('Fixture B','fixture_scope');explain($b);
    $p1=wp_insert_post(array('post_title'=>'Fixture one','post_name'=>'fixture-one','post_status'=>'publish','post_type'=>'post'),true);explain($p1);
    $p2=wp_insert_post(array('post_title'=>'Fixture two','post_name'=>'fixture-two','post_status'=>'publish','post_type'=>'post'),true);explain($p2);
    explain(wp_set_object_terms($p1,array((int)$a['term_id'],(int)$b['term_id']),'fixture_scope'));
    explain(wp_set_object_terms($p2,array((int)$b['term_id']),'fixture_scope'));
    check($wpdb->query('CREATE TABLE fixture_cache_generation_heads (scope_sha CHAR(64) PRIMARY KEY, generation BIGINT UNSIGNED NOT NULL) ENGINE=InnoDB')!==false,'fixture generation schema');
}else{
    $p1=(int)get_page_by_path('fixture-one',OBJECT,'post')->ID;
    $p2=(int)get_page_by_path('fixture-two',OBJECT,'post')->ID;
}
$ta=(int)get_term_by('slug','fixture-a','fixture_scope')->term_id;
$tb=(int)get_term_by('slug','fixture-b','fixture_scope')->term_id;
check($p1>0&&$p2>0&&$ta>0&&$tb>0,'fixture identities recovered');
$keys=array(hash('sha256','fixture-scope-one'),hash('sha256','fixture-scope-two'));
if($phase==='seed')foreach($keys as $k)check($wpdb->query($wpdb->prepare('INSERT INTO fixture_cache_generation_heads VALUES (%s,1)',$k))===1,'seed generation head');
\Jet_Engine\Query_Builder\Manager::instance()->include_factory();
$factory=new \Jet_Engine\Query_Builder\Query_Factory(array('id'=>1,'args'=>serialize(array('query_type'=>'terms','terms'=>array('taxonomy'=>array('fixture_scope')),'cache_query'=>false))));
check((bool)$factory->get_query(),'native factory initialized');
$make=static function($id,$key,$bypass_wp_term_cache=false)use($wpdb){
    $g=$wpdb->get_var($wpdb->prepare('SELECT generation FROM fixture_cache_generation_heads WHERE scope_sha=%s',$key));
    if(!is_string($g)||!preg_match('/^[1-9][0-9]*$/D',$g)||$wpdb->last_error)throw new RuntimeException('Invalid fixture generation');
    $args=array('taxonomy'=>array('fixture_scope'),'object_ids'=>array($id),'hide_empty'=>false);
    if($bypass_wp_term_cache)$args['cache_results']=false;
    $q=new \Jet_Engine\Query_Builder\Queries\Terms_Query(array('id'=>'fixture-cross-process','type'=>'terms','query'=>$args,'cache_query'=>true,'cache_expires'=>120));
    $q->cache_group='fixture-ledger-'.hash('sha256',serialize(array($key,$g)));
    return $q;
};
$ids=static function($q){$out=array_map(static fn($t)=>(int)$t->term_id,$q->get_items());sort($out);return $out;};
$hits=0;add_action('jet-engine/query-builder/query/before-get-items',static function($q,$cached)use(&$hits){if($cached)$hits++;},10,2);
$q1=$make($p1,$keys[0]);$q2=$make($p2,$keys[1]);
$both=array($ta,$tb);sort($both);
if($provider==='litespeed')require '/package/tests/query-cache-invalidation-replay-fixture.php';
if($phase==='seed'){
    check($ids($q1)===$both&&$q1->get_items_total_count()===2&&$ids($q2)===array($tb)&&$q2->get_items_total_count()===1&&$hits===0,'cold native results stored in Redis');
}elseif($phase==='warm'){
    check($ids($q1)===$both&&$q1->get_items_total_count()===2&&$ids($q2)===array($tb)&&$hits===2,'fresh PHP process reads both warm Redis results');
}elseif($phase==='change'){
    check($ids($q1)===$both&&$hits===1,'writer observes warm old generation');
    explain(wp_set_object_terms($p1,array($ta),'fixture_scope'));
    check($wpdb->query($wpdb->prepare('UPDATE fixture_cache_generation_heads SET generation=generation+1 WHERE scope_sha=%s',$keys[0]))===1,'affected generation advanced');
    $new=$make($p1,$keys[0]);$h=$hits;
    check($new->cache_group!==$q1->cache_group&&$ids($new)===array($ta)&&$new->get_items_total_count()===1&&$hits===$h,'new namespace cold result after change');
    $h=$hits;check($ids($q2)===array($tb)&&$hits===$h+1,'unrelated scope remains warm');
}elseif($phase==='verify'){
    check($ids($q1)===array($ta)&&$q1->get_items_total_count()===1&&$ids($q2)===array($tb)&&$hits===2,'fresh PHP process reads new and unaffected warm results');
    $old_group='fixture-ledger-'.hash('sha256',serialize(array($keys[0],'1')));
    $found=false;$old=wp_cache_get($q1->get_query_hash('count'),$old_group,false,$found);
    check($found&&$old===2,'old Redis namespace isolated from current count');
}elseif($phase==='outage'){
    check($ids($q1)===array($ta)&&$q1->get_items_total_count()===1&&$hits===0,'outage reads current native data without persistent hit');
    explain(wp_set_object_terms($p1,array($tb),'fixture_scope'));
    check($wpdb->query($wpdb->prepare('UPDATE fixture_cache_generation_heads SET generation=generation+1 WHERE scope_sha=%s',$keys[0]))===1,'generation advances while Redis unavailable');
    $new=$make($p1,$keys[0]);$h=$hits;
    check($new->cache_group!==$q1->cache_group&&$ids($new)===array($tb)&&$new->get_items_total_count()===1&&$hits===$h,'outage generation reads changed native data');
    check($ids($q2)===array($tb)&&$q2->get_items_total_count()===1,'unaffected data readable during outage');
    check($enqueue('terms:last_changed')===1,'term stamp invalidation durably queued during outage');
    check($enqueue('terms:last_changed')===0,'duplicate pending term intent coalesced');
    check($replay('terms:last_changed')==='backend_unavailable','unavailable backend leaves intent pending');
}elseif($phase==='recover'){
    $old_group='fixture-ledger-'.hash('sha256',serialize(array($keys[0],'2')));
    $old=$q1->get_query_hash();$found=false;
    $items=wp_cache_get($old,$old_group,false,$found);
    check($found&&is_array($items)&&array_map(static fn($t)=>(int)$t->term_id,$items)===array($ta),'prior generation retained in recovered Redis');
    $native_args=$q1->get_query_args();
    $native=get_terms($native_args);explain($native);
    check(array_map(static fn($t)=>(int)$t->term_id,$native)===array($ta),'native WordPress term query cache reproduces stale membership after outage');
    $db_members=$wpdb->get_col($wpdb->prepare("SELECT tt.term_id FROM {$wpdb->term_relationships} tr JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id=tr.term_taxonomy_id WHERE tr.object_id=%d AND tt.taxonomy=%s",$p1,'fixture_scope'));
    check(array_map('intval',$db_members)===array($tb),'independent database read confirms changed membership');
    $fresh=$make($p1,$keys[0],true);
    check($fresh->get_query_args()['cache_results']===false,'candidate bypasses lower-level term result cache only');
    check($ids($fresh)===array($tb)&&$fresh->get_items_total_count()===1&&$hits===0,'recovered request with scoped bypass reads current generation');
    check($ids($q2)===array($tb)&&$hits===1,'unaffected persistent cache survives outage');
    check($replay('terms:last_changed')==='applied_unverified','term stamp replay applied but awaits independent verification');
}elseif($phase==='recovered-warm'){
    $fresh=$make($p1,$keys[0],true);
    check($ids($fresh)===array($tb)&&$fresh->get_items_total_count()===1&&$ids($q2)===array($tb)&&$hits===2,'fresh request observes warm recovered generation');
}
if($provider==='litespeed')require '/package/tests/query-cache-post-meta-outage-fixture.php';
if($phase==='replay-verify'){
    $pending=$wpdb->get_results("SELECT target,receipt FROM $journal WHERE state='applied_unverified' ORDER BY target",ARRAY_A);
    check(count($pending)===3,'three durable replay receipts recovered in fresh process');
    foreach($pending as $r){
        if($r['target']==='post_meta:'.$p2){
            check(get_post_meta($p2,'fixture_outage_active',true)==='yes','metadata independently verified');
        }else{
            $group=explode(':',$r['target'])[0];
            check(wp_cache_get('last_changed',$group,true)===$r['receipt'],'native stamp independently verified '.$group);
        }
        check($wpdb->query($wpdb->prepare("UPDATE $journal SET state='confirmed' WHERE target=%s AND state='applied_unverified'",$r['target']))===1,'receipt confirmed '.$r['target']);
    }
    $h=$hits;
    check($ids($q1)===array($tb)&&$q1->get_items_total_count()===1,'normal native term query correct without bypass');
    $normal=$posts();
    check($post_ids($normal->get_items())===$expected&&(int)$normal->get_items_total_count()===2,'normal native post query correct without bypass');
    check($ids($q2)===array($tb)&&$hits===$h+1,'unaffected JetEngine cache hit retained');
    check($replay('terms:last_changed')==='confirmed'&&$replay('posts:last_changed')==='confirmed'&&$replay('post_meta:'.$p2)==='confirmed','confirmed replay is no-op');
}
if($provider==='litespeed')require '/package/tests/cache-outbox-native-delivery-fixture.php';
echo 'REDIS_PHASE='.$phase.' PASS'.PHP_EOL;
