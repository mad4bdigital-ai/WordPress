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
require ABSPATH.'native-post-meta.php';
require '/package/core/class-reactive-row-options.php';
$c=MAD4B_JetEngine_Reactive_Row_Options_V1::class;
$writer=MAD4B_JetEngine_Repeater_Projection_Save_V1::class;
$provider=(new ReflectionClass('Cherry_X_Post_Meta'))->newInstanceWithoutConstructor();
$post=wp_insert_post(['post_title'=>'Projection fixture','post_type'=>'post','post_status'=>'draft'],true);
explain($post);
$field=['type'=>'repeater','save_separate'=>true,'fields'=>['name'=>['type'=>'select'],'type'=>['type'=>'select'],'note'=>['type'=>'text']]];
$contract=['owner_type'=>'post','group'=>'rows','field'=>'type','selector'=>'name','storage'=>'native_repeater_array','validate_save'=>true,'resolver'=>static fn($owner,$row)=>['state'=>'RESOLVED','options'=>[['key'=>$row['name']]]]];
add_filter('mad4b/jetengine/reactive_row_contracts',static function($rows,$type){return [$GLOBALS['contract']];},10,2);
$c::boot();
$first=[['name'=>'31','type'=>'31','note'=>'one'],['name'=>'92','type'=>'92','note'=>'two']];
$second=[['name'=>'92','type'=>'92','note'=>'updated']];
check($writer::execute($post,'rows',$field,$first,$provider,['rows'])===true,'native provider first save');
check(get_post_meta($post,'rows',true)===$first,'parent exactly matches');
check(get_post_meta($post,'rows_name',false)===['31','92'],'native separate selector projection');
check(get_post_meta($post,'rows_type',false)===['31','92'],'native separate target projection');
update_post_meta($post,'unrelated','keep');
$bad=[['name'=>'31','type'=>'92']];
$r=$writer::execute($post,'rows',$field,$bad,$provider,['rows']);
check(is_wp_error($r)&&$r->get_error_code()==='row_context_save_choice_invalid','invalid dependency rejected before projection');
check(get_post_meta($post,'rows',true)===$first&&get_post_meta($post,'rows_type',false)===['31','92'],'invalid save leaves both representations unchanged');
$fail=static fn($check,$id,$key)=>$key==='rows_type'?false:$check;
add_filter('add_post_metadata',$fail,20,3);
$r=$writer::execute($post,'rows',$field,$second,$provider,['rows']);
remove_filter('add_post_metadata',$fail,20);
check(is_wp_error($r)&&$r->get_error_code()==='row_projection_readback_mismatch','silent child write failure detected');
check(get_post_meta($post,'rows',true)===$first&&get_post_meta($post,'rows_type',false)===['31','92'],'transaction rollback restores parent and children');
check($writer::execute($post,'rows',$field,$second,$provider,['rows'])===true,'valid replacement committed');
check(get_post_meta($post,'rows',true)===$second&&get_post_meta($post,'rows_type',false)===['92'],'replacement removes obsolete projection');
check($writer::execute($post,'rows',$field,false,$provider,['rows'])===true,'explicit clear committed');
check(get_post_meta($post,'rows',true)===''&&get_post_meta($post,'rows_type',false)===[],'clear removes projection and clears parent');
check(get_post_meta($post,'unrelated',true)==='keep','unrelated metadata preserved');
check(is_wp_error($writer::plan('rows',$field,$first,$provider,['rows','rows_type'])),'projection collision denied');
$wpdb->query('START TRANSACTION');
$r=$writer::execute($post,'rows',$field,$first,$provider,['rows']);
check(is_wp_error($r)&&$r->get_error_code()==='row_projection_transaction_unavailable'&&(string)$wpdb->get_var('SELECT @@in_transaction')==='1','existing transaction not taken over');
$wpdb->query('ROLLBACK');
// Exercise the actual native CX save loop, not merely the executor.
$native_registry=new class {public function get_meta_fields_for_object($type){return [['name'=>'rows','type'=>'repeater']];}};
function jet_engine(){return (object)['meta_boxes'=>$GLOBALS['native_registry']];}
$contract['transactional_projection']=true;
$provider->args=['fields'=>['rows'=>$field]];
$c::attach_native_preflight($post,get_post($post),$provider);
$_POST=['rows'=>$first];
$provider->save_meta_option($post);
check(get_post_meta($post,'rows',true)===$first&&get_post_meta($post,'rows_type',false)===['31','92'],'native pre-process hook handles complete group');
$_POST=[];
$provider->save_meta_option($post);
check(get_post_meta($post,'rows',true)===$first&&get_post_meta($post,'rows_type',false)===['31','92'],'missing input does not clear existing group');
$_POST=['rows'=>''];
$provider->save_meta_option($post);
check(get_post_meta($post,'rows',true)===''&&get_post_meta($post,'rows_type',false)===[],'native explicit clear synchronized');
