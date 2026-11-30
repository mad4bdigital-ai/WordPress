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


require ABSPATH.'wp-content/plugins/mad4b-site-control-plane/mad4b-site-control-plane.php';
check(defined('MAD4B_SCP_VERSION'),'Core bootstrap reached');
require ABSPATH.'wp-content/plugins/mad4b-company-portfolio-manager/mad4b-company-portfolio-manager.php';
check(class_exists('MAD4B_Company_Portfolio_Manager_V1',false),'Company Manager bootstrap reached');
require ABSPATH.'wp-content/plugins/mad4b-content-creation-control/mad4b-content-creation-control.php';
check(in_array(wp_get_environment_type(),['staging','production'],true),'actual WordPress target environment');
check(class_exists('MAD4B_Editorial_Featured_Image_Gate',false),'editorial module loaded');
check(has_filter('wp_insert_post_data',array('MAD4B_Editorial_Featured_Image_Gate','before_save'))!==false,'editorial WordPress filter registered');
check(class_exists('MAD4B_Content_Creation_Control_Bridge',false),'content bridge class loaded');
check(has_action('plugins_loaded',array('MAD4B_Content_Creation_Control_Bridge','boot'))!==false,'bridge boot hook registered');
check(class_exists('MAD4B_SEO_Cycle_Admin',false),'SEO cycle module loaded');
check(class_exists('MAD4B_SEO_Render_Audit',false),'SEO render audit module loaded');

// Trigger the real WordPress lifecycle after the three plugin entrypoints.
do_action('plugins_loaded');
check(did_action('plugins_loaded')>0,'plugins_loaded lifecycle dispatched');
do_action('rest_api_init',rest_get_server());
check(did_action('rest_api_init')>0,'REST lifecycle dispatched');

$routes=rest_get_server()->get_routes();
check(is_array($routes)&&count($routes)>0,'real WordPress REST registry available');
$native=0;
foreach(array_keys($routes) as $path){if(str_contains($path,'mad4b'))$native++;}
echo 'INFO mad4b routes registered: '.$native.PHP_EOL;

// This fixture has no enrolled central-host identity: company mutations must not register.
$protected=[];
foreach(array_keys($routes) as $path){if(str_contains($path,'company-managers')||str_contains($path,'company-activation/commit'))$protected[]=$path;}
check(count($protected)===0,'unenrolled fixture does not expose company mutation routes');

foreach(['/mad4b/v1/adaptive-interaction/resolve','/mad4b/v1/adaptive-interaction/resume','/mad4b/v1/adaptive-interaction/native-owner'] as $path){
 check(isset($routes[$path]),'sensitive native REST route exists '.$path);
 $response=rest_do_request(new WP_REST_Request('POST',$path));
 check(in_array($response->get_status(),[401,403],true),'anonymous REST POST forbidden '.$path);
}
