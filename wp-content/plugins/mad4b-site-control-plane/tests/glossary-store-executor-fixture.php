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

require_once '/package/includes/adapters/class-mad4b-scp-glossary-store-executor.php';
$g=$j->glossaries->data;
$g->set_request(array('name'=>'Fixture glossary','source'=>'manual','fields'=>array(array('value'=>'one','label'=>'One','is_checked'=>false),array('value'=>'two','label'=>'Two','is_checked'=>false))));
$gid=(string)$g->create_item(false);check(ctype_digit($gid),'native glossary create');
$mod=\Jet_Engine\Modules\Data_Stores\Module::instance();$d=$mod->data;
$cases=array(array('family'=>'glossary','id'=>$gid,'mode'=>'option_label','option_value'=>'one','value'=>'First'),array('family'=>'glossary','id'=>$gid,'mode'=>'option_checked','option_value'=>'two','value'=>true),array('family'=>'glossary','id'=>$gid,'mode'=>'name','value'=>'Renamed glossary'));
foreach($mod->stores->get_store_types() as $type){
    $slug='fixture_'.$type->type_id();
    $sid=(string)$d->update_item_in_db(array('slug'=>$slug,'labels'=>array('name'=>'Fixture '.$slug),'args'=>array('type'=>$type->type_id(),'size'=>0,'count_posts'=>false,'is_user'=>false,'store_on_view'=>false,'on_post_type'=>'','is_cct'=>false,'related_cct'=>''),'meta_fields'=>null));
    check(ctype_digit($sid),'native store definition create '.$type->type_id());
    $cases[]=array('family'=>'data_store','id'=>$sid,'mode'=>'name','value'=>'Renamed '.$slug);
}
$schema=MAD4B_SCP_Glossary_Store_Intelligence::discover();explain($schema);echo 'STORE_TYPES='.count($schema['store_types']).PHP_EOL;
update_user_meta($uid,'fixture_preserved_store',array(10,20));
$table=Jet_Engine_DB::tables($g->table,'name');
foreach($cases as $i){
    $r=MAD4B_SCP_Glossary_Store_Intelligence::read($i);explain($r);$i['expected_sha256']=$r['definition_sha256'];
    $p=MAD4B_SCP_Glossary_Store_Intelligence::plan($i);explain($p);$i['plan_sha256']=$p['plan_sha256'];
    $other=$wpdb->get_results($wpdb->prepare("SELECT * FROM $table WHERE id<>%d ORDER BY id",$i['id']),ARRAY_A);
    $x=MAD4B_SCP_Glossary_Store_Executor::execute_fixture($i);explain($x);check($x['changed']&&$x['verified'],'native save '.$i['family'].' '.$i['mode']);
    check(is_wp_error(MAD4B_SCP_Glossary_Store_Executor::execute_fixture($i)),'stale plan rejected');
    $r=MAD4B_SCP_Glossary_Store_Intelligence::read($i);explain($r);$i['expected_sha256']=$r['definition_sha256'];
    $p=MAD4B_SCP_Glossary_Store_Intelligence::plan($i);explain($p);$i['plan_sha256']=$p['plan_sha256'];
    $x=MAD4B_SCP_Glossary_Store_Executor::execute_fixture($i);explain($x);check(!$x['changed']&&$x['verified'],'no-op verified');
    $i['value']=is_bool($i['value'])?!$i['value']:'Fault';
    $p=MAD4B_SCP_Glossary_Store_Intelligence::plan($i);explain($p);$i['plan_sha256']=$p['plan_sha256'];
    $seen=false;$fault=static function($id)use(&$seen,$i){if($id===$i['id']){$seen=true;throw new RuntimeException('fixture injected failure');}};
    add_action('mad4b_scp_fixture_definition_after_readback',$fault);
    try{$x=MAD4B_SCP_Glossary_Store_Executor::execute_fixture($i);check(is_wp_error($x)&&$seen,'fault after exact native readback');}finally{remove_action('mad4b_scp_fixture_definition_after_readback',$fault);}
    $after=MAD4B_SCP_Glossary_Store_Intelligence::read($i);explain($after);check($after['definition_sha256']===$r['definition_sha256'],'exact rollback');
    check($other===$wpdb->get_results($wpdb->prepare("SELECT * FROM $table WHERE id<>%d ORDER BY id",$i['id']),ARRAY_A),'other definitions preserved');
    check(get_user_meta($uid,'fixture_preserved_store',true)===array(10,20),'sentinel user metadata preserved');
}
echo 'FIXTURE_ONLY_NO_LIVE_DATA'.PHP_EOL;
