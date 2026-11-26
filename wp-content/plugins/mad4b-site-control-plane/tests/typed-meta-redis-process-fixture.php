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
ck($wpdb->get_var('SELECT DATABASE()')==='resource_fixture'&&wp_using_ext_object_cache()&&defined('MAD4B_CI_REDIS_OBJECT_CACHE'),'isolated database and Redis fixture');
$phase=$argv[1]??''; $key='_fixture_vehicle_reference';
$before=['hiace'=>1400,'luxury_7_seats'=>1600,'limousine'=>1300,'coaster'=>2600,'bus'=>4650];
$after=$before;[$after['hiace'],$after['luxury_7_seats']]=[$after['luxury_7_seats'],$after['hiace']];
register_post_type('fixture_transport',['public'=>false]);
if($phase==='seed'){
 ck((int)$wpdb->get_var('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()')===0,'empty fixture database');
 make_db_current_silent('all');update_option('siteurl','http://fixture.invalid');update_option('home','http://fixture.invalid');
 $id=wp_insert_post(['post_type'=>'fixture_transport','post_status'=>'draft','post_title'=>'Typed fixture','post_name'=>'typed-fixture'],true);
 $other=wp_insert_post(['post_type'=>'fixture_transport','post_status'=>'draft','post_title'=>'Other fixture','post_name'=>'other-fixture'],true);
 ck(is_int($id)&&is_int($other)&&$id!==$other,'fixture posts created');
 ck((bool)add_post_meta($id,$key,$before,true)&&(bool)add_post_meta($other,$key,['unrelated'=>1],true),'fixture metadata created');
 update_option('fixture_typed_ids',[$id,$other]);
 ck(get_post_meta($id,$key,true)===$before&&get_post_meta($other,$key,true)===['unrelated'=>1],'warm two scopes');
 return;
}
[$id,$other]=get_option('fixture_typed_ids');
$mid=(int)$wpdb->get_var($wpdb->prepare("SELECT meta_id FROM {$wpdb->postmeta} WHERE post_id=%d AND meta_key=%s",$id,$key));
$raw=static fn()=>$wpdb->get_var($wpdb->prepare("SELECT meta_value FROM {$wpdb->postmeta} WHERE meta_id=%d",$mid));
$exchange=static function($from,$to)use($wpdb,$mid,$id,$key){
 ck($wpdb->query('START TRANSACTION')!==false,'fixture transaction starts');
 $n=$wpdb->query($wpdb->prepare("UPDATE {$wpdb->postmeta} SET meta_value=%s WHERE meta_id=%d AND post_id=%d AND BINARY meta_key=BINARY %s AND BINARY meta_value=BINARY %s",serialize($to),$mid,$id,$key,serialize($from)));
 if($n!==1){$wpdb->query('ROLLBACK');throw new RuntimeException('fixture mismatch');}
 ck($wpdb->query('COMMIT')!==false,'fixture transaction commits');
};
$found=false;$neighbor=wp_cache_get($other,'post_meta',false,$found);
ck($found&&is_array($neighbor),'unrelated scope remains warm');
switch($phase){
 case 'warm':
  $found=false;$cached=wp_cache_get($id,'post_meta',false,$found);
  ck($found&&$cached[$key][0]===serialize($before)&&get_post_meta($id,$key,true)===$before,'new process sees persisted preimage');break;
 case 'change':
  $exchange($before,$after);
  ck($raw()===serialize($after)&&get_post_meta($id,$key,true)===$before,'commit alone leaves stale Redis');break;
 case 'stale':
  ck($raw()===serialize($after)&&get_post_meta($id,$key,true)===$before,'independent process reproduces stale Redis');break;
 case 'deliver':
  ck($raw()===serialize($after),'verify committed bytes before cache invalidation');
  wp_cache_delete($id,'post_meta');
  ck(get_post_meta($id,$key,true)===$after,'targeted native invalidation reloads committed array');break;
 case 'verify':
  $found=false;$cached=wp_cache_get($id,'post_meta',false,$found);
  ck($found&&$cached[$key][0]===serialize($after)&&get_post_meta($id,$key,true)===$after&&$raw()===serialize($after),'independent warm postimage matches database');break;
 case 'rollback':
  $exchange($after,$before);wp_cache_delete($id,'post_meta');
  ck(get_post_meta($id,$key,true)===$before&&$raw()===serialize($before),'exact inverse and targeted cache invalidation');break;
 case 'rollback-verify':
  ck(get_post_meta($id,$key,true)===$before&&$raw()===serialize($before),'independent rollback postimage matches database');break;
 default: throw new RuntimeException('invalid fixture phase');
}
echo "TYPED_REDIS_PHASE=$phase PASS\n";
