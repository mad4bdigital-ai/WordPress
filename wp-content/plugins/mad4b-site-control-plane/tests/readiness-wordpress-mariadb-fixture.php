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

define('MAD4B_READINESS_SCHEDULED_RUN',true);
require '/package/includes/class-mad4b-scp-content-readiness-alerts.php';
$c=MAD4B_SCP_Content_Readiness_Alerts::class;
check(method_exists($c,'scheduled_window'),'canonical scoped traits loaded with native WordPress');
update_option($c::POLICY,['scheduled_scan_enabled'=>true,'scheduled_scan_interval_minutes'=>60,'check_cron'=>true,'post_types'=>[]],false);
function issue_fixture($code,$source=''){
 $row=['id'=>hash('sha256',get_current_blog_id().'|site|0|'.$code),'post_type'=>'site','object_id'=>0,'code'=>$code,'severity'=>'medium','label'=>'fixture','status'=>'open','last_seen'=>'prior'];
 if($source!=='')$row['source']=$source;
 return $row;
}
$old=issue_fixture('cron_overdue');
$unknown=issue_fixture('dfsb_archive_meta_missing','dynamic-filter-seo-bridge');
update_option($c::STORE,array_column([$old,$unknown],null,'id'),false);
add_filter('mad4b/content_readiness/external_issues',static fn()=>new WP_Error('fixture_external_unavailable'));
$scan=$c::discover();
check(!$scan['complete']&&$scan['scope_status']['external']['reason']==='fixture_external_unavailable','native discovery reports isolated provider failure');
check($scan['scope_status']['native']['complete']===true,'native scope survives external error');
$before=get_option($c::STORE);
check(is_wp_error($c::reconcile($scan,true))&&get_option($c::STORE)===$before,'public partial admission rejected without storage write');
$result=$c::run_scheduled();
check(!is_wp_error($result)&&($result['status']??'')==='partial','native scheduled partial reconciliation persists');
wp_cache_delete($c::STORE,'options');wp_cache_delete('alloptions','options');
$after=get_option($c::STORE);
check($after[$old['id']]['status']==='resolved','verified native absence closes original issue');
check($after[$unknown['id']]===$unknown,'failed external provider retains exact preimage');
$history=get_option($c::AUDIT,[]);
check(end($history)['event']==='scan_partial','durable partial audit not full success');
check(($c::run_scheduled()['status']??'')==='not_due','original interval prevents repeat loop');
update_option($c::POLICY,['scheduled_scan_enabled'=>false],false);
check(is_wp_error($c::run_scheduled())&&get_option($c::STORE)===$after,'site opt-out preserves ledger');
echo 'RESULT=ISOLATED_READINESS_NATIVE_STORAGE_VERIFIED'.PHP_EOL;
