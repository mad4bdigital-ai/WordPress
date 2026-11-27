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
$id=(int)($argv[1]??0);$expected=$argv[2]??'';$mode=$argv[3]??'';
check($id>0&&in_array($mode,['warm','verify','stale'],true),'cache child fixture arguments');
check(wp_using_ext_object_cache()&&class_exists('LiteSpeed\\Object_Cache')&&\LiteSpeed\Object_Cache::cls()->usable(),'cache child native backend usable');
require ABSPATH.'wp-content/plugins/jet-engine/jet-engine.php';
$j=jet_engine();$j->framework_loader();$j->framework->store_versions();$j->framework->include_modules();
$j->init();$j->components->register_components();$j->components->init_components();
register_post_type('fixture_tours',['public'=>true]);
require_once $j->cpt->component_path('custom-tables/db.php');
require_once $j->cpt->component_path('custom-tables/meta-storage.php');
$db=new \Jet_Engine\CPT\Custom_Tables\DB('fixture_custom_meta',['meta_ID'=>'bigint(20) NOT NULL AUTO_INCREMENT','object_ID'=>'bigint(20)','fixture_custom'=>'TEXT']);
$storage=new \Jet_Engine\CPT\Custom_Tables\Meta_Storage($db,'post','fixture_tours',['fixture_custom']);
$key=$storage->get_cache_key($id);$found=false;$cached=wp_cache_get($key,'jet_engine_custom_tables',false,$found);
if(in_array($mode,['warm','stale'],true))check($found&&($cached['fixture_custom']??null)===$expected,'independent child observes preexisting warm custom cache');
else check(!$found||($cached['fixture_custom']??null)===$expected,'independent child observes no obsolete custom cache after commit');
check(get_post_meta($id,'fixture_custom',true)===$expected,'independent child native metadata read matches expected');
$physical=$wpdb->get_var($wpdb->prepare('SELECT fixture_custom FROM `'.$db->table().'` WHERE object_ID=%d',$id));
if($mode==='stale')check($physical==='fixture transactional writer'&&$physical!==$expected,'independent child detects persisted stale cache after committed write');
else check($physical===$expected,'independent child physical database matches expected');
check(wp_cache_get($key,'jet_engine_custom_tables')['fixture_custom']===$expected,'independent child cache matches expected cached value');
