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
update_option('jet_engine_modules',array('calendar','maps-listings'));
$j->init();
$j->components->register_components();
$j->components->init_components();
check(isset($j->cpt->data,$j->taxonomies->data),'native JetEngine providers loaded');
$base='/package/includes/adapters/';
foreach(array('schema','plan','executor') as $n)require_once $base.'class-mad4b-scp-jetengine-definition-'.$n.'.php';
rest_get_server();
require_once ABSPATH.'wp-admin/includes/admin.php';
require_once $j->plugin_path('includes/base/base-admin-page.php');
require_once $j->plugin_path('includes/components/meta-boxes/pages/edit.php');
require_once $j->plugin_path('includes/components/meta-boxes/fields-options/option-sources.php');
Jet_Engine_Meta_Boxes_Option_Sources::instance();
foreach(array('post_type','taxonomy') as $kind){
    $endpoint=$kind==='post_type'?'add-post-type':'add-taxonomy';
    $params=array('general_settings'=>array('name'=>'Fixture '. $kind,'slug'=>'fixture_'.$kind,'object_type'=>array('post'),'custom_storage'=>false,'delete_metadata'=>false),'advanced_settings'=>array('public'=>true,'show_ui'=>true,'with_front'=>true,'map_meta_cap'=>true),'meta_fields'=>array());
    $request=new WP_REST_Request('POST',rtrim($j->api->get_route($endpoint),'/'));
    $request->set_body_params($params);
    $res=rest_do_request($request);
    $body=$res->get_data();
    if(empty($body['success']))throw new RuntimeException('native create '.wp_json_encode($body));
    $id=(string)$body['item_id'];
    $data=$kind==='post_type'?$j->cpt->data:$j->taxonomies->data;
    $data->reset_raw_cache();$j->db->query_cache=array();
    $schema=MAD4B_SCP_JetEngine_Definition_Schema::discover();explain($schema);
    $count=0;
    foreach($schema['field_types'] as $type){
        $r=MAD4B_SCP_JetEngine_Definition_Plan::read(array('resource_kind'=>$kind,'resource_id'=>$id));explain($r);
        $input=array('resource_kind'=>$kind,'resource_id'=>$id,'expected_sha256'=>$r['definition_sha256'],'schema_sha256'=>$schema['schema_sha256'],'field_path'=>array('fixture_'.str_replace('-','_',$type['value'])),'settings'=>array('type'=>$type['value'],'title'=>'Fixture '.$type['value']),'include_preflight'=>true);
        $p=MAD4B_SCP_JetEngine_Definition_Plan::plan($input);explain($p);
        $input['plan_sha256']=$p['plan_sha256'];
        $result=MAD4B_SCP_JetEngine_Definition_Executor::execute_fixture($input);
        if(is_wp_error($result))throw new RuntimeException($kind.' '.$type['value'].': '.$result->get_error_message());
        check($result['changed']&&$result['verified'],$kind.' native save '.$type['value']);
        $count++;
    }
    $r=MAD4B_SCP_JetEngine_Definition_Plan::read(array('resource_kind'=>$kind,'resource_id'=>$id));explain($r);
    check(count($r['fields'])===$count,$kind.' all fields persisted');
    $base_input=array('resource_kind'=>$kind,'resource_id'=>$id,'expected_sha256'=>$r['definition_sha256'],'schema_sha256'=>$schema['schema_sha256'],'field_path'=>array('fixture_text'),'settings'=>array('type'=>'text','title'=>'Fixture text'),'include_preflight'=>true);
    $p=MAD4B_SCP_JetEngine_Definition_Plan::plan($base_input);explain($p);
    $base_input['plan_sha256']=$p['plan_sha256'];
    $noop=MAD4B_SCP_JetEngine_Definition_Executor::execute_fixture($base_input);explain($noop);
    check(!$noop['changed']&&$noop['verified'],$kind.' idempotent no-op');
    $input=$base_input;$input['field_path']=array('fixture_repeater','child_number');$input['settings']=array('type'=>'number','title'=>'Child number');
    $p=MAD4B_SCP_JetEngine_Definition_Plan::plan($input);explain($p);$input['plan_sha256']=$p['plan_sha256'];
    $x=MAD4B_SCP_JetEngine_Definition_Executor::execute_fixture($input);explain($x);check($x['changed'],$kind.' nested native save');
    $x=MAD4B_SCP_JetEngine_Definition_Executor::execute_fixture($base_input);check(is_wp_error($x),$kind.' stale definition rejected');
    $r=MAD4B_SCP_JetEngine_Definition_Plan::read($input);explain($r);
    $input['expected_sha256']=$r['definition_sha256'];$input['field_path']=array('fixture_rollback_probe');$input['settings']=array('type'=>'number','title'=>'Rollback probe');
    $p=MAD4B_SCP_JetEngine_Definition_Plan::plan($input);explain($p);$input['plan_sha256']=$p['plan_sha256'];
    $native_saved=false;
    $failure=static function($response,$handler,$request)use($p,&$native_saved){
        if($request->get_route()===$p['native_preflight']['native_route']){
            $native_saved=!is_wp_error($response)&&!empty(rest_ensure_response($response)->get_data()['success']);
            return new WP_Error('fixture_post_dispatch_failure','Fixture induced post-dispatch failure',array('status'=>500));
        }
        return $response;
    };
    add_filter('rest_request_after_callbacks',$failure,100,3);
    try{$x=MAD4B_SCP_JetEngine_Definition_Executor::execute_fixture($input);check(is_wp_error($x),$kind.' injected post-dispatch failure rejected');}finally{remove_filter('rest_request_after_callbacks',$failure,100);}
    check($native_saved,$kind.' native callback succeeded before injected failure');
    $after=MAD4B_SCP_JetEngine_Definition_Plan::read($input);explain($after);check($after['definition_sha256']===$r['definition_sha256'],$kind.' rollback exact preimage');

}
echo 'FIXTURE_ONLY_NO_LIVE_DATA'.PHP_EOL;
