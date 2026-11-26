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

require ABSPATH.'wp-content/plugins/jet-smart-filters/jet-smart-filters.php';
require ABSPATH.'wp-content/plugins/jet-engine-items-number-filter/jet-engine-items-number-filter.php';
require ABSPATH.'wp-content/plugins/jet-engine/jet-engine.php';
jet_engine_items_number_filter_init();
$j=jet_engine();
\Jet_Engine\MCP_Tools\Registry::instance()->load();
$j->framework_loader();$j->framework->store_versions();$j->framework->include_modules();
require_once ABSPATH.'wp-content/plugins/jet-engine/includes/core/db.php';Jet_Engine_DB::create_all_tables();
update_option('jet_engine_modules',array('calendar','maps-listings','custom-content-types','data-stores','rest-api-listings'));
$j->init();$j->components->register_components();$j->components->init_components();
$f=jet_smart_filters();$f->framework_loader();$f->init();$f->post_type->register_post_type();$f->providers->register_providers();
foreach($GLOBALS['wp_filter']['init']->callbacks[9999]??array() as $cb){
    if($cb['function'] instanceof Closure){$r=new ReflectionFunction($cb['function']);if($r->getClosureThis()===$f->services->filter)$cb['function']();}
}
rest_get_server();
require_once '/package/includes/adapters/class-mad4b-scp-smart-filter-executor.php';
$s=MAD4B_SCP_Smart_Filter_Intelligence::discover();explain($s);
echo 'TYPES='.implode(',',$s['types']).PHP_EOL;
$http_attempts=0;add_filter('pre_http_request',static function($pre,$args,$url)use(&$http_attempts){++$http_attempts;return new WP_Error('fixture_network_disabled','External network unavailable');},PHP_INT_MAX,3);
$route='/'.trim($f->rest_api->get_route('filter'),'/');
$sentinel=wp_insert_post(array('post_title'=>'Sentinel','post_type'=>$f->post_type->slug(),'post_status'=>'draft','meta_input'=>array('_filter_type'=>'select','_filter_label'=>'Preserve')),true);explain($sentinel);
$other=MAD4B_SCP_Smart_Filter_Intelligence::read(array('filter_id'=>$sentinel));explain($other);
foreach($s['types'] as $type){
    $req=new WP_REST_Request('POST',$route);
    $req->set_body_params(array('id'=>'new','data'=>array('title'=>'Fixture '.$type,'_filter_type'=>$type,'_filter_label'=>'Before','_active_label'=>'Preserve')));
    $res=rest_do_request($req);$id=(int)$res->get_data();check(!$res->is_error()&&$id>0,'native create '.$type);
    // Native creation in install-mode can leave GUID empty until the first update.
    check(wp_update_post(array('ID'=>$id,'guid'=>'http://fixture.invalid/?p='.$id),true)===$id,'fixture identity initialized '.$type);
    $r=MAD4B_SCP_Smart_Filter_Intelligence::read(array('filter_id'=>$id));explain($r);
    $i=array('filter_id'=>$id,'expected_sha256'=>$r['definition_sha256'],'schema_sha256'=>$s['schema_sha256'],'key'=>'_filter_label','value'=>'After');
    $p=MAD4B_SCP_Smart_Filter_Intelligence::plan($i);explain($p);$i['plan_sha256']=$p['plan_sha256'];
    $x=MAD4B_SCP_Smart_Filter_Executor::execute_fixture($i);explain($x);check($x['changed']&&$x['verified'],'native save '.$type);
    check(is_wp_error(MAD4B_SCP_Smart_Filter_Executor::execute_fixture($i)),'stale rejected '.$type);
    $r=MAD4B_SCP_Smart_Filter_Intelligence::read($i);explain($r);$i['expected_sha256']=$r['definition_sha256'];
    $p=MAD4B_SCP_Smart_Filter_Intelligence::plan($i);explain($p);$i['plan_sha256']=$p['plan_sha256'];
    $x=MAD4B_SCP_Smart_Filter_Executor::execute_fixture($i);explain($x);check(!$x['changed']&&$x['verified'],'no-op '.$type);
    $i['value']='Fault';$p=MAD4B_SCP_Smart_Filter_Intelligence::plan($i);explain($p);$i['plan_sha256']=$p['plan_sha256'];
    $native_saved=false;
    $fault=static function($response,$handler,$request)use($id,$route,&$native_saved){
        if($request->get_route()===$route&&get_post_meta($id,'_filter_label',true)==='Fault'){$native_saved=true;return new WP_Error('fixture_fault','Injected failure',array('status'=>500));}return $response;
    };
    add_filter('rest_request_after_callbacks',$fault,100,3);
    try{$x=MAD4B_SCP_Smart_Filter_Executor::execute_fixture($i);check(is_wp_error($x)&&$native_saved,'native write before fault '.$type);}finally{remove_filter('rest_request_after_callbacks',$fault,100);}
    $a=MAD4B_SCP_Smart_Filter_Intelligence::read($i);explain($a);check($a['definition_sha256']===$r['definition_sha256'],'rollback '.$type);
    $a=MAD4B_SCP_Smart_Filter_Intelligence::read(array('filter_id'=>$sentinel));check($a['definition_sha256']===$other['definition_sha256'],'unrelated filter preserved '.$type);
}

$cases=array(
    array('checkboxes','manual_input','_source_manual_input',array(array('label'=>'First','value'=>'one'),array('label'=>'Second','value'=>'two')),array(0,'label'),'Changed'),
    array('check-range','','_source_manual_input_range',array(array('min'=>'0','max'=>'50'),array('min'=>'51','max'=>'100')),array(1,'max'),'125'),
    array('select','','_ih_source_map',array(array('label'=>'First','placeholder'=>'Choose','tax'=>'category'),array('label'=>'Second','placeholder'=>'Choose','tax'=>'post_tag')),array(1,'label'),'Changed'),
);
foreach($cases as list($type,$source,$key,$rows,$path,$value)){
    $req=new WP_REST_Request('POST',$route);
    $req->set_body_params(array('id'=>'new','data'=>array('title'=>'Repeater '.$type,'_filter_type'=>$type,'_data_source'=>$source,'_is_hierarchical'=>$type==='select'?'true':'false',$key=>$rows)));
    $res=rest_do_request($req);$id=(int)$res->get_data();check(!$res->is_error()&&$id>0,'native repeater creation '.$key);
    check(wp_update_post(array('ID'=>$id,'guid'=>'http://fixture.invalid/?p='.$id),true)===$id,'fixture repeater identity initialized');
    $r=MAD4B_SCP_Smart_Filter_Intelligence::read(array('filter_id'=>$id));explain($r);
    $i=array('filter_id'=>$id,'expected_sha256'=>$r['definition_sha256'],'schema_sha256'=>$s['schema_sha256'],'key'=>$key,'path'=>$path,'value'=>$value);
    $p=MAD4B_SCP_Smart_Filter_Intelligence::plan($i);explain($p);$i['plan_sha256']=$p['plan_sha256'];
    $x=MAD4B_SCP_Smart_Filter_Executor::execute_fixture($i);explain($x);check($x['changed']&&$x['verified'],'native repeater leaf save '.$key);
    $rows[$path[0]][$path[1]]=$value;check(get_post_meta($id,$key,true)===$rows,'exact repeater sibling preservation');
    $r=MAD4B_SCP_Smart_Filter_Intelligence::read($i);explain($r);$i['expected_sha256']=$r['definition_sha256'];
    $i['value']='fixture_fault';$p=MAD4B_SCP_Smart_Filter_Intelligence::plan($i);explain($p);$i['plan_sha256']=$p['plan_sha256'];
    $native_saved=false;
    $fault=static function($response,$handler,$request)use($id,$route,$key,$path,&$native_saved){
        if($request->get_route()===$route&&get_post_meta($id,$key,true)[$path[0]][$path[1]]==='fixture_fault'){$native_saved=true;return new WP_Error('fixture_fault','Injected failure',array('status'=>500));}return $response;
    };
    add_filter('rest_request_after_callbacks',$fault,100,3);
    try{$x=MAD4B_SCP_Smart_Filter_Executor::execute_fixture($i);check(is_wp_error($x)&&$native_saved,'native repeater write before fault');}finally{remove_filter('rest_request_after_callbacks',$fault,100);}
    $a=MAD4B_SCP_Smart_Filter_Intelligence::read($i);explain($a);check($a['definition_sha256']===$r['definition_sha256'],'repeater rollback');
}
check($http_attempts===0,'no external HTTP attempts across all saves');
echo 'FIXTURE_ONLY_NO_LIVE_DATA'.PHP_EOL;
