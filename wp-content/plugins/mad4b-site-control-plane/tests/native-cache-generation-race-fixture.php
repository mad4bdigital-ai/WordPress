<?php
/** Real WP core / MariaDB / fixture Redis. Synthetic records only. */
if(PHP_SAPI!=='cli'||__DIR__!=='/fixture-wp'||file_exists(__DIR__.'/wp-config.php')||!file_exists('/fixture-socket/db.sock')||defined('ABSPATH'))throw new RuntimeException('ISOLATED_FIXTURE_REQUIRED');
define('ABSPATH',__DIR__.'/');
define('DB_NAME','resource_fixture');define('DB_USER','root');define('DB_PASSWORD','');
define('DB_HOST','localhost:/fixture-socket/db.sock');define('DB_CHARSET','utf8mb4');define('DB_COLLATE','');
define('WP_INSTALLING',true);define('MAD4B_JE_ISOLATED_FIXTURE',true);define('WP_DEBUG',false);define('DISABLE_WP_CRON',true);
define('WP_HOME','http://fixture.invalid');define('WP_SITEURL','http://fixture.invalid');
$table_prefix='fixture_';$_SERVER['HTTP_HOST']='fixture.invalid';$_SERVER['REQUEST_URI']='/';$_SERVER['REQUEST_METHOD']='GET';$_SERVER['SERVER_PROTOCOL']='HTTP/1.1';
require ABSPATH.'wp-settings.php';require_once ABSPATH.'wp-admin/includes/upgrade.php';
global $wpdb;
function ck($ok,$name){if(!$ok)throw new RuntimeException($name);echo "PASS $name\n";}
ck($wpdb->get_var('SELECT DATABASE()')==='resource_fixture','isolated database');
// Fixture-only binding. The production provider has no such hook.
function mad4b_fixture_bind_meta_key($key,$group){
 global $wpdb;
 if($group!=='post_meta'||!isset($GLOBALS['fixture_generation_target'])||
    (string)$key!==(string)$GLOBALS['fixture_generation_target'])return $key;
 if(!isset($GLOBALS['fixture_generation_binding'])){
  $v=$wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name=%s",'fixture_meta_generation'));
  if($wpdb->last_error||!is_string($v)||!preg_match('/^[1-9][0-9]*$/D',$v))throw new RuntimeException('fixture generation unavailable');
  $GLOBALS['fixture_generation_binding']=$v;
 }
 return $key.':fixture-generation:'.$GLOBALS['fixture_generation_binding'];
}
$phase=$argv[1]??'';
register_post_type('fixture_transport',['public'=>true]);
if($phase==='seed'){
 make_db_current_silent('all');update_option('siteurl','https://fixture.invalid');update_option('home','https://fixture.invalid');
 wp_installing(false);
 ck(wp_using_ext_object_cache()&&class_exists('LiteSpeed\Object_Cache',false),'native LiteSpeed fixture active');
 $id=wp_insert_post(['post_type'=>'fixture_transport','post_status'=>'publish','post_title'=>'Fixture']);
 $other=wp_insert_post(['post_type'=>'fixture_transport','post_status'=>'publish','post_title'=>'Neighbor']);
 ck(is_int($id)&&is_int($other)&&$id!==$other,'synthetic posts');
 add_post_meta($id,'rate_title','old',true);add_post_meta($other,'rate_title','neighbor',true);
 add_option('fixture_meta_ids',[$id,$other],'','no');add_option('fixture_meta_generation','1','','no');
 ck(get_post_meta($id,'rate_title',true)==='old'&&get_post_meta($other,'rate_title',true)==='neighbor','initial native cache warm');
 return;
}
wp_installing(false);
[$id,$other]=get_option('fixture_meta_ids');
$raw=static fn($db)=>$db->get_var($db->prepare("SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id=%d AND meta_key=%s",$id,'rate_title'));
$generation=static fn($db)=>$db->get_var($db->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name=%s",'fixture_meta_generation'));
if($phase==='legacy-race'||$phase==='fenced-race'){
 $fenced=$phase==='fenced-race';
 $old=$fenced?'new':'old';$new=$fenced?'newer':'new';
 $writer=new wpdb(DB_USER,DB_PASSWORD,DB_NAME,DB_HOST);
 ck($wpdb->query('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ')!==false&&$wpdb->query('START TRANSACTION')!==false,'old reader transaction begins');
 try{
  ck($raw($wpdb)===$old,'old reader establishes snapshot');
  if($fenced)$GLOBALS['fixture_generation_target']=$id;
  wp_cache_delete($id,'post_meta');
  if($fenced)ck($GLOBALS['fixture_generation_binding']==='1','old reader bound to generation one before writer commit');
  ck($writer->query('START TRANSACTION')!==false,'independent writer transaction begins');
  ck($writer->query($writer->prepare("UPDATE {$wpdb->postmeta} SET meta_value=%s WHERE post_id=%d AND meta_key=%s AND BINARY meta_value=BINARY %s",$new,$id,'rate_title',$old))===1,'independent writer changes exact fixture row');
  if($fenced)ck($writer->query($writer->prepare("UPDATE {$wpdb->options} SET option_value=%s WHERE option_name=%s AND option_value=%s",'2','fixture_meta_generation','1'))===1,'writer advances generation atomically');
  ck($writer->query('COMMIT')!==false&&$raw($writer)===$new,'independent writer commits current value');
  if($fenced)ck($generation($writer)==='2'&&$generation($wpdb)==='1','generation follows database snapshot');
  // Equivalent to postcommit eviction, before a delayed cache fill.
  wp_cache_delete($id,'post_meta');
  ck(get_post_meta($id,'rate_title',true)===$old,'old core metadata reader fills after writer commit');
  $found=null;$cached=wp_cache_get($id,'post_meta',true,$found);
  ck($found&&$cached['rate_title'][0]===$old,'late old value physically cached');
 }finally{
  $wpdb->query('ROLLBACK');$writer->close();
 }
 return;
}
if($phase==='legacy-observe'){
 ck($raw($wpdb)==='new'&&get_post_meta($id,'rate_title',true)==='old','fresh native reader reproduces stale fill after deletion');
 wp_cache_delete($id,'post_meta');
 ck(get_post_meta($id,'rate_title',true)==='new','restore baseline for generation experiment');
 return;
}
if($phase==='fenced-observe'){
 $GLOBALS['fixture_generation_target']=$id;
 ck($raw($wpdb)==='newer'&&$generation($wpdb)==='2','fresh database value and generation');
 ck(get_post_meta($id,'rate_title',true)==='newer'&&$GLOBALS['fixture_generation_binding']==='2','fresh core reader selects new generation');
 $found=null;$neighbor=wp_cache_get($other,'post_meta',true,$found);
 ck($found&&$neighbor['rate_title'][0]==='neighbor','unrelated scope stays warm');
 // Inspect the old namespace explicitly in this disposable experiment.
 $GLOBALS['fixture_generation_binding']='1';
 ck(wp_cache_get($id,'post_meta',true,$found)['rate_title'][0]==='new'&&$found,'old namespace may retain old fill without contaminating new');
 $GLOBALS['fixture_generation_binding']='2';
 ck(get_post_meta($id,'rate_title',true)==='newer','current namespace remains correct');
 return;
}
throw new RuntimeException('unexpected phase');
