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
$j->listings->post_type->register_post_type();
require_once '/package/includes/adapters/class-mad4b-scp-listing-executor.php';
$admin=$j->listings->post_type->admin_screen;
$listing=$admin->update_template(array('post_title'=>'Fixture listing','post_type'=>$j->listings->post_type->slug(),'post_status'=>'publish','meta_input'=>array('_entry_type'=>'listing','_listing_type'=>'blocks','_listing_data'=>array('source'=>'posts','post_type'=>'post','tax'=>'category'),'_elementor_page_settings'=>array('listing_source'=>'posts','listing_post_type'=>'post','listing_tax'=>'category','fixture_other'=>'keep'),'fixture_marker'=>'preserve')),'blocks');
check($listing>0,'native listing creation');
$controls=array();
foreach($j->listings->components->get_supported_control_types() as $type=>$label)$controls[]=array('control_name'=>'fixture_'.$type,'control_label'=>$label,'control_type'=>$type,'control_default'=>'');
$component=$admin->update_template(array('post_title'=>'Fixture component','post_type'=>$j->listings->post_type->slug(),'post_status'=>'publish','meta_input'=>array('_entry_type'=>'component','_listing_type'=>'blocks','_component_props'=>$controls,'_component_styles'=>array(array('control_name'=>'fixture_color','control_label'=>'Color','control_type'=>'color','control_default'=>'#123456')),'fixture_marker'=>'preserve')),'blocks');
check($component>0,'native component creation');
$cases=array();
foreach(array_reverse($j->listings->post_type->get_listing_item_sources(),true) as $source=>$label)$cases[]=array('post_id'=>(int)$listing,'mode'=>'source','source'=>$source);
foreach($controls as $control)$cases[]=array('post_id'=>(int)$component,'mode'=>'props','control_name'=>$control['control_name'],'label'=>'Changed '.$control['control_name']);
$cases[]=array('post_id'=>(int)$component,'mode'=>'styles','control_name'=>'fixture_color','label'=>'Changed color');
$http_attempts=0;add_filter('pre_http_request',static function($pre,$args,$url)use(&$http_attempts){++$http_attempts;return new WP_Error('fixture_network_disabled','External network unavailable');},PHP_INT_MAX,3);
$source_count=0;$previous_source='posts';
foreach($cases as $i){
    $r=MAD4B_SCP_Listing_Intelligence::read($i);explain($r);$i['expected_sha256']=$r['definition_sha256'];
    $before_source=$r['source_candidate'];
    $other_id=$i['post_id']===$listing?$component:$listing;
    $other_before=MAD4B_SCP_Listing_Intelligence::read(array('post_id'=>(int)$other_id));explain($other_before);
    $x=MAD4B_SCP_Listing_Executor::execute_fixture($i);explain($x);check($x['changed']&&$x['verified'],'native save '.$i['mode'].' '.($i['source']??$i['control_name']));
    check(is_wp_error(MAD4B_SCP_Listing_Executor::execute_fixture($i)),'stale definition rejected');
    $r=MAD4B_SCP_Listing_Intelligence::read($i);explain($r);$i['expected_sha256']=$r['definition_sha256'];
    $x=MAD4B_SCP_Listing_Executor::execute_fixture($i);explain($x);check(!$x['changed']&&$x['verified'],'no-op verified');
    $fault=$i;
    if($i['mode']==='source'){$source_count++;$fault['source']=$before_source;}
    else $fault['label']='Fault label';
    $hook=$i['mode']==='source'?'jet-engine/templates/created':'jet-engine/listings/components/update-settings';
    $native_saved=false;
    $failure=static function($target)use($i,$fault,&$native_saved){
        $id=is_object($target)?$target->get_id():(int)$target;
        if($id!==$i['post_id'])return;
        if($i['mode']==='source')$native_saved=get_post_meta($id,'_listing_data',true)['source']===$fault['source']&&get_post_meta($id,'_elementor_page_settings',true)['listing_source']===$fault['source'];
        else {
            $key=$i['mode']==='props'?'_component_props':'_component_styles';
            foreach(get_post_meta($id,$key,true) as $control)if($control['control_name']===$fault['control_name']&&$control['control_label']===$fault['label'])$native_saved=true;
        }
        throw new RuntimeException('fixture_fault_after_native_write');
    };
    add_action($hook,$failure,100,1);
    try{$x=MAD4B_SCP_Listing_Executor::execute_fixture($fault);check(is_wp_error($x)&&$native_saved,'native save observed before injected fault');}
    finally{remove_action($hook,$failure,100);}
    $after=MAD4B_SCP_Listing_Intelligence::read($i);explain($after);check($after['definition_sha256']===$r['definition_sha256'],'exact rollback');
    $other_after=MAD4B_SCP_Listing_Intelligence::read(array('post_id'=>(int)$other_id));explain($other_after);check($other_before['definition_sha256']===$other_after['definition_sha256'],'unrelated resource preserved');
}
check($source_count===count($j->listings->post_type->get_listing_item_sources()),'all discovered sources tested');
check($http_attempts===0,'no external HTTP attempts');
echo 'SOURCE_COUNT='.$source_count.PHP_EOL;
echo 'FIXTURE_ONLY_NO_LIVE_DATA'.PHP_EOL;
