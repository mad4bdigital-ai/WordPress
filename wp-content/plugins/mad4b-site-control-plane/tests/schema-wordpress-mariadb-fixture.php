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
$base='/package/includes/';
foreach(['database-topology','database-transaction-guard','resource-constraint-set','schema'] as $n)require_once $base.'class-mad4b-scp-'.$n.'.php';
check((int)get_option(MAD4B_SCP_Schema::OPTION,0)===0,'fresh schema preimage');
$x=MAD4B_SCP_Schema::install_or_upgrade();explain($x);
check($x===true,'native WordPress dbDelta install');
MAD4B_SCP_Schema::reset_request_cache();
$status=MAD4B_SCP_Schema::status(true);
check($status['ready']&&$status['physical_integrity']['ready']&&$status['migration']['receipt_valid']&&count($status['tables'])===30,'30 tables physical receipt');
check(MAD4B_SCP_Schema::install_or_upgrade()===true,'idempotent reentry');
$tbl=MAD4B_SCP_Schema::tables()['mutations'];
check($wpdb->query("ALTER TABLE $tbl MODIFY COLUMN agent_id bigint(20) unsigned NOT NULL")!==false,'synthetic v13 column');
update_option(MAD4B_SCP_Schema::OPTION,13);
MAD4B_SCP_Schema::reset_request_cache();
check($wpdb->query('START TRANSACTION')!==false,'external transaction start');
$x=MAD4B_SCP_Schema::install_or_upgrade();
check(is_wp_error($x)&&$x->get_error_code()==='mad4b_database_nested_transaction_denied','external transaction denied before DDL');
$wpdb->query('ROLLBACK');
$x=MAD4B_SCP_Schema::install_or_upgrade();explain($x);
MAD4B_SCP_Schema::reset_request_cache();
$status=MAD4B_SCP_Schema::status(true);
check($x===true&&$status['installed_version']===14&&$status['physical_integrity']['ready']&&$status['migration']['receipt_valid'],'synthetic v13 to v14 repair');
echo 'FIXTURE_ONLY_NO_LIVE_DATA'.PHP_EOL;

// Native WordPress storage observation only; all destructive DDL below targets
// the disposable fixture, never a live database.
$native=MAD4B_SCP_Schema::wordpress_typed_storage_status();
check($native['ready']&&!$native['authorizing']&&count($native['tables'])===2,'native storage contract ready');
check($native['observation_sha256']===MAD4B_SCP_Schema::wordpress_typed_storage_status()['observation_sha256'],'native observation deterministic');
check(!isset(MAD4B_SCP_Schema::tables()['postmeta']),'native tables not enrolled into governance DDL');
$wpdb->query("ALTER TABLE {$wpdb->postmeta} ENGINE=MyISAM");
$x=MAD4B_SCP_Schema::wordpress_typed_storage_status();
check(!$x['ready']&&in_array('native_nontransactional:postmeta',$x['blockers'],true),'native MyISAM rejected');
$wpdb->query("ALTER TABLE {$wpdb->postmeta} ENGINE=InnoDB");
$wpdb->query("ALTER TABLE {$wpdb->postmeta} DROP INDEX post_id");
$x=MAD4B_SCP_Schema::wordpress_typed_storage_status();
check(!$x['ready']&&in_array('native_lookup_contract:postmeta',$x['blockers'],true),'missing native post lookup rejected');
$wpdb->query("ALTER TABLE {$wpdb->postmeta} ADD KEY post_id(post_id)");
$wpdb->query("ALTER TABLE {$wpdb->options} DROP INDEX option_name, ADD KEY option_name(option_name)");
$x=MAD4B_SCP_Schema::wordpress_typed_storage_status();
check(!$x['ready']&&in_array('native_lookup_contract:options',$x['blockers'],true),'nonunique option identity rejected');
$wpdb->query("ALTER TABLE {$wpdb->options} DROP INDEX option_name, ADD UNIQUE KEY option_name(option_name)");
$wpdb->query("ALTER TABLE {$wpdb->postmeta} MODIFY meta_value TEXT");
$x=MAD4B_SCP_Schema::wordpress_typed_storage_status();
check(!$x['ready']&&in_array('native_column_contract:postmeta:meta_value',$x['blockers'],true),'narrow typed storage rejected');
$wpdb->query("ALTER TABLE {$wpdb->postmeta} MODIFY meta_value LONGTEXT");
check(MAD4B_SCP_Schema::wordpress_typed_storage_status()['ready'],'native storage restored and reobserved');

// Extended resource closure; the original narrow contract remains unchanged.
$legacy=MAD4B_SCP_Schema::wordpress_typed_storage_status();
$full=MAD4B_SCP_Schema::wordpress_resource_storage_status();
check($full['ready']&&count($full['tables'])===6&&!$full['authorizing'],'six native resource tables observed');
check($full['observation_sha256']===MAD4B_SCP_Schema::wordpress_resource_storage_status()['observation_sha256'],'extended observation stable');
check($legacy===MAD4B_SCP_Schema::wordpress_typed_storage_status()&&count($legacy['tables'])===2,'narrow contract unaffected');
foreach(['posts','terms','term_taxonomy','term_relationships'] as $key){
 $table=$wpdb->$key;
 check($wpdb->query("ALTER TABLE $table ENGINE=MyISAM")!==false,'fixture nontransactional engine '.$key);
 $x=MAD4B_SCP_Schema::wordpress_resource_storage_status();
 check(!$x['ready']&&in_array('native_nontransactional:'.$key,$x['blockers'],true),'extended nontransactional rejected '.$key);
 check($wpdb->query("ALTER TABLE $table ENGINE=InnoDB")!==false,'fixture engine restored '.$key);
}
check($wpdb->query("ALTER TABLE {$wpdb->term_relationships} DROP PRIMARY KEY, ADD PRIMARY KEY(term_taxonomy_id,object_id)")!==false,'fixture reversed composite key');
$x=MAD4B_SCP_Schema::wordpress_resource_storage_status();
check(!$x['ready']&&in_array('native_primary_contract:term_relationships',$x['blockers'],true)&&in_array('native_lookup_contract:term_relationships',$x['blockers'],true),'reversed relationship key rejected');
check($wpdb->query("ALTER TABLE {$wpdb->term_relationships} DROP PRIMARY KEY, ADD PRIMARY KEY(object_id,term_taxonomy_id)")!==false,'fixture composite key restored');
check($wpdb->query("ALTER TABLE {$wpdb->posts} MODIFY post_content TEXT NOT NULL")!==false,'fixture narrow content');
$x=MAD4B_SCP_Schema::wordpress_resource_storage_status();
check(!$x['ready']&&in_array('native_column_contract:posts:post_content',$x['blockers'],true),'narrow post content rejected');
check($wpdb->query("ALTER TABLE {$wpdb->posts} MODIFY post_content LONGTEXT NOT NULL")!==false,'fixture content type restored');
check(MAD4B_SCP_Schema::wordpress_resource_storage_status()['ready'],'complete resource storage restored');
