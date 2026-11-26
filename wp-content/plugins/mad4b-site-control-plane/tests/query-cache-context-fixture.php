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
function explain($x){if(is_wp_error($x))throw new RuntimeException($x->get_error_code().':'.$x->get_error_message());}
check($wpdb->get_var('SELECT DATABASE()')==='resource_fixture','isolated database identity');
$count=$wpdb->get_var('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()');
if (!in_array($count,[0,'0'],true) || $wpdb->last_error)
    throw new RuntimeException('EMPTY_FIXTURE_DATABASE_REQUIRED');
make_db_current_silent('all');
update_option('siteurl','http://fixture.invalid');
update_option('home','http://fixture.invalid');

populate_roles();
$uid=wp_insert_user(array('user_login'=>'fixture_admin','user_pass'=>wp_generate_password(),'role'=>'administrator'));
explain($uid);wp_set_current_user($uid);
check(current_user_can('manage_options'),'fixture administrator');
require ABSPATH.'wp-content/plugins/jet-engine/jet-engine.php';
$j=jet_engine();
\Jet_Engine\MCP_Tools\Registry::instance()->load();
$j->framework_loader();
$j->framework->store_versions();
$j->framework->include_modules();
require_once ABSPATH.'wp-content/plugins/jet-engine/includes/core/db.php';
Jet_Engine_DB::create_all_tables();
update_option('jet_engine_modules',array('calendar','maps-listings','custom-content-types','data-stores','rest-api-listings'));
$j->init();
$j->components->register_components();
$j->components->init_components();
check(isset($j->cpt->data,$j->taxonomies->data),'native JetEngine providers loaded');


foreach(array('Jet_Engine\Modules\Custom_Content_Types\Module','Jet_Engine\Modules\Rest_API_Listings\Module','Jet_Engine\Modules\Data_Stores\Module') as $module){if(class_exists($module,false))$module::instance()->init();}

// Synthetic content only. A native WP term-query filter models a contextual
// restriction not present in JetEngine's resolved arguments, not WPML itself.
register_taxonomy('fixture_scope','post');
$a=wp_insert_term('Fixture A','fixture_scope');explain($a);
$b=wp_insert_term('Fixture B','fixture_scope');explain($b);
$term_a=(int)$a['term_id'];$term_b=(int)$b['term_id'];
$p1=wp_insert_post(array('post_title'=>'Fixture one','post_status'=>'publish','post_type'=>'post'),true);explain($p1);
$p2=wp_insert_post(array('post_title'=>'Fixture two','post_status'=>'publish','post_type'=>'post'),true);explain($p2);
explain(wp_set_object_terms($p1,array($term_a),'fixture_scope'));
explain(wp_set_object_terms($p2,array($term_b),'fixture_scope'));
\Jet_Engine\Query_Builder\Manager::instance()->include_factory();
$factory=new \Jet_Engine\Query_Builder\Query_Factory(array('id'=>1,'args'=>serialize(array('query_type'=>'terms','terms'=>array('taxonomy'=>array('fixture_scope')),'cache_query'=>false))));
check((bool)$factory->get_query(),'native query factory initialized');
$context='a';
$filter=static function($args,$taxonomies)use(&$context,$term_a,$term_b){
    if($taxonomies===array('fixture_scope'))$args['include']=array($context==='a'?$term_a:$term_b);
    return $args;
};
$hits=0;$watch=static function($q,$cached)use(&$hits){if($cached)$hits++;};
add_action('jet-engine/query-builder/query/before-get-items',$watch,10,2);
add_filter('get_terms_args',$filter,10,2);
$make=static function($cache,$group){
    $q=new \Jet_Engine\Query_Builder\Queries\Terms_Query(array('id'=>'fixture-terms','type'=>'terms','query'=>array('taxonomy'=>array('fixture_scope'),'hide_empty'=>false),'cache_query'=>$cache,'cache_expires'=>60));
    $q->cache_group=$group;return $q;
};
$ids=static function($q){$out=array_map(static fn($t)=>(int)$t->term_id,$q->get_items());sort($out);return $out;};
try{
    $group='fixture-native-context';
    $qa=$make(true,$group);$context='a';
    check($ids($qa)===array($term_a),'context A cold result');
    $context='b';$qb=$make(true,$group);
    check($qa->get_query_hash()===$qb->get_query_hash(),'native key omits external context');
    check($ids($qb)===array($term_a)&&$hits>0,'native warm result reproduces context collision');
    $fresh=$make(false,$group);
    check($ids($fresh)===array($term_b),'uncached result honors context B');
    // Candidate cache grouping is fixture-only and explicitly scoped.
    $context='a';$qa=$make(true,'fixture-context-a');
    check($ids($qa)===array($term_a),'scoped A cold result');
    $context='b';$qb=$make(true,'fixture-context-b');
    check($ids($qb)===array($term_b),'scoped B cold result');
    $h=$hits;check($ids($qb)===array($term_b)&&$hits>$h,'scoped B warm result');
    $context='a';$h=$hits;check($ids($qa)===array($term_a)&&$hits>$h,'scoped A warm result after B');
}finally{
    remove_filter('get_terms_args',$filter,10);
    remove_action('jet-engine/query-builder/query/before-get-items',$watch,10);
}
$make_object=static function($id){
    return new \Jet_Engine\Query_Builder\Queries\Terms_Query(array('id'=>'fixture-object','type'=>'terms','query'=>array('taxonomy'=>array('fixture_scope'),'object_ids'=>array($id),'hide_empty'=>false),'cache_query'=>true,'cache_expires'=>60));
};
$qa=$make_object($p1);$qb=$make_object($p2);
check($qa->get_query_hash()!==$qb->get_query_hash(),'different explicit object arguments separate keys');
check($ids($qa)===array($term_a)&&$ids($qb)===array($term_b),'explicit object results isolated');
check(!wp_using_ext_object_cache(),'fixture uses request-local WP object cache');
// Dependency generation observation: use a new cache namespace on an
// observed taxonomy event; do not flush a cache group or the global cache.
// This policy is scoped to the disposable fixture, not registered in production.
register_taxonomy('fixture_unrelated','post');
$other=wp_insert_term('Unrelated','fixture_unrelated');explain($other);
$other_id=(int)$other['term_id'];
explain(wp_set_object_terms($p2,array($other_id),'fixture_unrelated'));
$native_stale=static function()use($p1){
    return new \Jet_Engine\Query_Builder\Queries\Terms_Query(array('id'=>'fixture-native-stale','type'=>'terms','query'=>array('taxonomy'=>array('fixture_scope'),'object_ids'=>array($p1),'hide_empty'=>false),'cache_query'=>true,'cache_expires'=>60));
};
$generation=array('fixture_scope'=>0,'fixture_unrelated'=>0);
$bump=static function($tax)use(&$generation){if(array_key_exists($tax,$generation))$generation[$tax]++;};
$assignment=static function($id,$terms,$tt,$tax)use($bump){$bump($tax);};
$edited=static function($id,$tt,$tax)use($bump){$bump($tax);};
add_action('set_object_terms',$assignment,10,4);
add_action('edited_term',$edited,10,3);
$make_scoped=static function($tax,$id)use(&$generation){
    $q=new \Jet_Engine\Query_Builder\Queries\Terms_Query(array('id'=>'fixture-generation','type'=>'terms','query'=>array('taxonomy'=>array($tax),'object_ids'=>array($id),'hide_empty'=>false),'cache_query'=>true,'cache_expires'=>60));
    $q->cache_group='fixture-generation-'.$tax.'-'.$generation[$tax];
    return $q;
};
$hits=0;add_action('jet-engine/query-builder/query/before-get-items',$watch,10,2);
try{
    $old=$native_stale();
    check($ids($old)===array($term_a)&&$old->get_items_total_count()===1,'native baseline items and count');
    $scoped=$make_scoped('fixture_scope',$p1);$unrelated=$make_scoped('fixture_unrelated',$p2);
    check($ids($scoped)===array($term_a)&&$scoped->get_items_total_count()===1,'generation zero items and count');
    check($ids($unrelated)===array($other_id),'unrelated cold result');
    $scope_group=$scoped->cache_group;$other_group=$unrelated->cache_group;
    $marker='fixture-unrelated-marker';
    wp_cache_set('marker','preserve',$marker,60);
    explain(wp_set_object_terms($p1,array($term_a,$term_b),'fixture_scope'));
    $old=$native_stale();
    check($ids($old)===array($term_a)&&$old->get_items_total_count()===1,'native items and count remain stale after assignment');
    $new=$make_scoped('fixture_scope',$p1);$unrelated=$make_scoped('fixture_unrelated',$p2);
    $expected=array($term_a,$term_b);sort($expected);
    check($new->cache_group!==$scope_group,'affected generation advanced');
    check($ids($new)===$expected&&$new->get_items_total_count()===2,'affected items and count refreshed');
    $h=$hits;check($ids($new)===$expected&&$hits>$h,'new generation warm result');
    $h=$hits;check($unrelated->cache_group===$other_group&&$ids($unrelated)===array($other_id)&&$hits>$h,'unrelated namespace and cache hit preserved');
    check(wp_cache_get('marker',$marker)==='preserve','unrelated cache marker preserved');
    $group=$new->cache_group;
    explain(wp_update_term($term_b,'fixture_scope',array('name'=>'Fixture B renamed')));
    $renamed=$make_scoped('fixture_scope',$p1);
    check($renamed->cache_group!==$group,'term edit advances affected generation');
    $names=array_column($renamed->get_items(),'name');
    check(in_array('Fixture B renamed',$names,true),'term label refreshed');
    $h=$hits;check($ids($unrelated)===array($other_id)&&$hits>$h,'unrelated hit survives term edit');
}finally{
    remove_action('set_object_terms',$assignment,10);
    remove_action('edited_term',$edited,10);
    remove_action('jet-engine/query-builder/query/before-get-items',$watch,10);
}
echo 'CACHE_FIXTURE=PASS'.PHP_EOL;
