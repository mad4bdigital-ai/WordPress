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


require_once '/package/includes/adapters/class-mad4b-scp-jetengine-settings-executor.php';
$j->misc_settings->update_option(array('slider_library'=>'swiper','enable_mcp_server'=>false,'enable_features_api'=>false,'fixture_extension'=>array('keep'=>true)));
$initial_modules=get_option($j->modules->option_name);$initial_settings=get_option('jet-engine-misc-settings');
$s=MAD4B_SCP_JetEngine_Settings_Intelligence::discover();explain($s);
$cases=array();$internal=0;
foreach($s['controls'] as $k=>$d){if($d['protected'])continue;$cases[]=array('family'=>'settings','key'=>$k,'value'=>$d['boolean']?true:'slick');}
foreach($s['modules'] as $k=>$d){if($d['kind']!=='internal')continue;++$internal;$cases[]=array('family'=>'modules','key'=>$k,'value'=>!$d['configured']);}
foreach($cases as $i){
    $s=MAD4B_SCP_JetEngine_Settings_Intelligence::discover();explain($s);
    $i['schema_sha256']=$s['schema_sha256'];$i['expected_sha256']=$s[$i['family'].'_sha256'];
    $p=MAD4B_SCP_JetEngine_Settings_Intelligence::plan($i);explain($p);$i['plan_sha256']=$p['plan_sha256'];
    $x=MAD4B_SCP_JetEngine_Settings_Executor::execute_fixture($i);explain($x);check($x['changed']&&$x['verified']&&!$x['runtime_verified'],'native config save '.$i['key']);
    check(is_wp_error(MAD4B_SCP_JetEngine_Settings_Executor::execute_fixture($i)),'stale rejected');
    $s=MAD4B_SCP_JetEngine_Settings_Intelligence::discover();$i['expected_sha256']=$s[$i['family'].'_sha256'];
    $p=MAD4B_SCP_JetEngine_Settings_Intelligence::plan($i);explain($p);$i['plan_sha256']=$p['plan_sha256'];
    $x=MAD4B_SCP_JetEngine_Settings_Executor::execute_fixture($i);explain($x);check(!$x['changed']&&$x['verified'],'no-op verified');
    $i['value']=is_bool($i['value'])?!$i['value']:'swiper';
    $p=MAD4B_SCP_JetEngine_Settings_Intelligence::plan($i);explain($p);$i['plan_sha256']=$p['plan_sha256'];
    $seen=false;$fault=static function()use(&$seen){$seen=true;throw new RuntimeException('fixture fault');};
    add_action('mad4b_scp_fixture_settings_after_readback',$fault);
    try{$x=MAD4B_SCP_JetEngine_Settings_Executor::execute_fixture($i);check(is_wp_error($x)&&$seen,'native readback before fault');}finally{remove_action('mad4b_scp_fixture_settings_after_readback',$fault);}
    $after=MAD4B_SCP_JetEngine_Settings_Intelligence::discover();check($after[$i['family'].'_sha256']===$i['expected_sha256'],'exact rollback');
    check(get_option('jet-engine-misc-settings')['fixture_extension']===array('keep'=>true),'extension preserved');
}
$s=MAD4B_SCP_JetEngine_Settings_Intelligence::discover();
foreach(array('enable_mcp_server','enable_features_api') as $k)check(is_wp_error(MAD4B_SCP_JetEngine_Settings_Intelligence::plan(array('family'=>'settings','key'=>$k,'value'=>true,'schema_sha256'=>$s['schema_sha256'],'expected_sha256'=>$s['settings_sha256']))),'protected setting denied '.$k);
echo 'INTERNAL='.$internal.' CASES='.count($cases).PHP_EOL;
