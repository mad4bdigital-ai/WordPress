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

$m=\Jet_Engine\Query_Builder\Manager::instance();
foreach(array('Jet_Engine\\Modules\\Custom_Content_Types\\Module','Jet_Engine\\Modules\\Rest_API_Listings\\Module','Jet_Engine\\Modules\\Data_Stores\\Module') as $module){if(class_exists($module,false))$module::instance()->init();}
require_once ABSPATH.'wp-content/plugins/woocommerce/woocommerce.php';
require_once ABSPATH.'wp-content/plugins/jetformbuilder/jet-form-builder.php';
require_once ABSPATH.'wp-content/plugins/jet-engine-sub-query-main/jet-engine-sub-query.php';
jet_engine_sub_query_init();
\Jet_Engine_Sub_Query\Plugin::instance()->on_init();
$j->compatibility->load_compat_packages();
$m->register_instances();
rest_get_server();
if(!$m->editor->get_types())$m->editor->register_query_types();
require_once '/package/includes/adapters/class-mad4b-scp-query-executor.php';
$s=MAD4B_SCP_Query_Intelligence::discover();explain($s);
echo 'TYPES='.implode(',',array_keys($s['types'])).PHP_EOL;
$http_attempts=0;
add_filter('pre_http_request',static function($pre,$args,$url)use(&$http_attempts){++$http_attempts;return new WP_Error('fixture_network_disabled','External network not available in fixture');},PHP_INT_MAX,3);
$tested=array();
foreach($s['types'] as $type=>$descriptor){
    $cases=array(
        'comments'=>array('number',5,10), 'posts'=>array('posts_per_page',5,10), 'terms'=>array('number',5,10), 'users'=>array('number',5,10),
        'repeater'=>array('per_page',5,10), 'merged-query'=>array('exclude_duplicates',false,true), 'sql'=>array('limit',5,10),
        'current-wp-query'=>array('posts_per_page',array(array('_id'=>'qa1','page'=>'home','posts_number'=>5)),10),
        'wc-product-query'=>array('limit',5,10), 'jet-form-builder-query'=>array('limit_per_page',5,10), 'sub-query'=>array('prop','items','children'), 'rest-api'=>array('args',array(array('_id'=>'qa1','field'=>'limit','value'=>'5')), '10'),
        'data-stores-query'=>array('max_items',5,10), 'relations-query'=>array('max_items',5,10), 'custom-content-type'=>array('number',5,10),
    );
    if(!isset($cases[$type]))throw new RuntimeException('UNQUALIFIED_NO_VALID_FIXTURE '.$type);
    list($binding,$initial,$changed)=$cases[$type];$settings=array($binding=>$initial);$path=array('query',$binding);
    if($type==='current-wp-query')$path=array('query','posts_per_page',0,'posts_number');
    if($type==='rest-api')$path=array('query','args',0,'value');
    if($type==='sql')$settings=array_merge($settings,array('advanced_mode'=>false,'table'=>'posts','manual_query'=>''));
    $request=new WP_REST_Request('POST',rtrim($j->api->get_route('add-query'),'/'));
    $request->set_body_params(array('general_settings'=>array('name'=>'Fixture '.$type,'query_type'=>$type,$type=>$settings,'__dynamic_'.$type=>array(),'api_endpoint'=>false,'cache_query'=>false)));
    $res=rest_do_request($request);$body=$res->get_data();
    if(empty($body['success']))throw new RuntimeException('create '.$type.' '.wp_json_encode($body));
    $id=(string)$body['item_id'];$m->data->reset_raw_cache();$j->db->query_cache=array();
    $r=MAD4B_SCP_Query_Intelligence::read(array('query_id'=>$id));explain($r);
    $i=array('query_id'=>$id,'expected_sha256'=>$r['definition_sha256'],'schema_sha256'=>$s['schema_sha256'],'path'=>$path,'value'=>$changed);
    $p=MAD4B_SCP_Query_Intelligence::plan($i);explain($p);$i['plan_sha256']=$p['plan_sha256'];
    $other_before=$wpdb->get_results($wpdb->prepare('SELECT * FROM '.Jet_Engine_DB::tables($m->data->table,'name').' WHERE id<>%d ORDER BY id',$id),ARRAY_A);
    $x=MAD4B_SCP_Query_Executor::execute_fixture($i);
    if(is_wp_error($x))throw new RuntimeException($type.' '.$x->get_error_message());
    check($x['changed']&&$x['verified'],$type.' native definition save');
    $tested[]=$type;
    $after=MAD4B_SCP_Query_Intelligence::read($i);explain($after);
    check(is_wp_error(MAD4B_SCP_Query_Executor::execute_fixture($i)),$type.' stale definition rejected');
    $i['expected_sha256']=$after['definition_sha256'];$p=MAD4B_SCP_Query_Intelligence::plan($i);explain($p);$i['plan_sha256']=$p['plan_sha256'];
    $x=MAD4B_SCP_Query_Executor::execute_fixture($i);explain($x);check(!$x['changed']&&$x['verified'],$type.' no-op verified');
    $i['value']=$type==='current-wp-query'?5:($type==='rest-api'?'5':$initial);$p=MAD4B_SCP_Query_Intelligence::plan($i);explain($p);$i['plan_sha256']=$p['plan_sha256'];
    $native_saved=false;$route=$j->api->get_route('edit-query').$id;
    $failure=static function($response,$handler,$request)use($route,&$native_saved){
        if($request->get_route()===$route){$native_saved=!is_wp_error($response)&&!empty(rest_ensure_response($response)->get_data()['success']);return new WP_Error('fixture_induced_failure','Post-save fixture fault',array('status'=>500));}return $response;
    };
    add_filter('rest_request_after_callbacks',$failure,100,3);
    try{$x=MAD4B_SCP_Query_Executor::execute_fixture($i);check(is_wp_error($x)&&$native_saved,$type.' native success before injected fault');}finally{remove_filter('rest_request_after_callbacks',$failure,100);}
    $read=MAD4B_SCP_Query_Intelligence::read($i);explain($read);check($read['definition_sha256']===$after['definition_sha256'],$type.' exact rollback');
    $other_after=$wpdb->get_results($wpdb->prepare('SELECT * FROM '.Jet_Engine_DB::tables($m->data->table,'name').' WHERE id<>%d ORDER BY id',$id),ARRAY_A);
    check($other_before===$other_after,$type.' unrelated definitions unchanged');

}
check($tested===array_keys($s['types'])&&count($tested)===count($cases),'all expected native types covered');
check($http_attempts===0,'no external HTTP attempts during query saves');
echo 'FIXTURE_ONLY_NO_LIVE_DATA'.PHP_EOL;
