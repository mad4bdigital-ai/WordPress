<?php
/** Disposable WordPress + InnoDB concurrency test; no provider or live site. */
if(PHP_SAPI!=='cli'||__DIR__!=='/fixture-wp'||file_exists(__DIR__.'/wp-config.php')||
   !file_exists('/fixture-socket/db.sock')||defined('ABSPATH'))throw new RuntimeException('ISOLATED_FIXTURE_REQUIRED');
define('ABSPATH',__DIR__.'/');define('DB_NAME','resource_fixture');define('DB_USER','root');
define('DB_PASSWORD','');define('DB_HOST','localhost:/fixture-socket/db.sock');
define('DB_CHARSET','utf8mb4');define('DB_COLLATE','');define('WP_INSTALLING',true);
define('WP_DEBUG',false);define('DISABLE_WP_CRON',true);
define('WP_HOME','https://fixture.invalid');define('WP_SITEURL','https://fixture.invalid');
$table_prefix='fixture_';
$_SERVER['HTTP_HOST']='fixture.invalid';$_SERVER['REQUEST_URI']='/';
$_SERVER['REQUEST_METHOD']='GET';$_SERVER['SERVER_PROTOCOL']='HTTP/1.1';
require ABSPATH.'wp-settings.php';
global $wpdb;
if($wpdb->get_var('SELECT DATABASE()')!=='resource_fixture'||$wpdb->prefix!=='fixture_')
 throw new RuntimeException('FIXTURE_DB_REQUIRED');
function check($ok,$label){if(!$ok)throw new RuntimeException($label);echo 'PASS '.$label.PHP_EOL;}
function sql($query){global $wpdb;if($wpdb->query($query)===false)throw new RuntimeException($wpdb->last_error);}
if(($argv[1]??'')==='worker'){
 require '/package/includes/runtime.php';
 $expected=$argv[2]==='none'?null:$argv[2];$revision=$argv[3];
 $cid=$wpdb->get_var('SELECT CONNECTION_ID()');
 echo json_encode(['ready'=>$cid]).PHP_EOL;flush();
 $result=MAD4B_Cache_Lifecycle_V1::queue_renderer_origin('https://fixture.invalid/tour/',$expected,$revision);
 echo json_encode($result).PHP_EOL;exit;
}
require_once ABSPATH.'wp-admin/includes/upgrade.php';
if((int)$wpdb->get_var('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()')!==0)
 throw new RuntimeException('EMPTY_FIXTURE_DATABASE_REQUIRED');
make_db_current_silent('all');
update_option('home','https://fixture.invalid');update_option('siteurl','https://fixture.invalid');
require '/package/includes/runtime.php';
$c=MAD4B_Cache_Lifecycle_V1::class;$url='https://fixture.invalid/tour/';$key=$c::key($url);
add_option($c::OPTION,[],'','no');
check($wpdb->get_var("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='fixture_options'")==='InnoDB','real InnoDB options table');
function worker($expected,$revision){
 $pipes=[];$p=proc_open([PHP_BINARY,__FILE__,'worker',$expected??'none',$revision],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
 if(!is_resource($p))throw new RuntimeException('worker start');
 fclose($pipes[0]);stream_set_timeout($pipes[1],10);
 $ready=json_decode(fgets($pipes[1]),true,512,JSON_THROW_ON_ERROR);
 if(!isset($ready['ready']))throw new RuntimeException('worker not ready');
 return [$p,$pipes,$ready['ready']];
}
function blocked($w){
 $r=[$w[1][1]];$write=null;$except=null;
 return stream_select($r,$write,$except,0,250000)===0&&proc_get_status($w[0])['running'];
}
function finish($w){
 $result=json_decode(fgets($w[1][1]),true,512,JSON_THROW_ON_ERROR);
 fclose($w[1][1]);$err=stream_get_contents($w[1][2]);fclose($w[1][2]);
 $code=proc_close($w[0]);if($code!==0)throw new RuntimeException('worker failed: '.$err);
 return $result;
}
function race($expected,$a,$b){
 global $wpdb;$c=MAD4B_Cache_Lifecycle_V1::class;
 sql('START TRANSACTION');
 try{
  $wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name=%s FOR UPDATE",$c::OPTION));
  if($wpdb->last_error)throw new RuntimeException($wpdb->last_error);
  $left=worker($expected,$a);$right=worker($expected,$b);
  check(count(array_unique([$left[2],$right[2],$wpdb->get_var('SELECT CONNECTION_ID()')]))===3,'three independent database connections');
  check(blocked($left)&&blocked($right),'both native CAS calls wait on existing ledger row lock');
  sql('COMMIT');
 }catch(Throwable $e){sql('ROLLBACK');throw $e;}
 return [finish($left),finish($right)];
}
$a=str_repeat('a',24);$b=str_repeat('b',24);$d=str_repeat('d',24);$e=str_repeat('e',24);
$pair=race(null,$a,$b);$states=array_column($pair,'state');sort($states);
check($states===['QUEUED','REVISION_CONFLICT'],'distinct initial intents yield one commit and one conflict');
$row=$c::read_route_ledger()[$key];$winner=$row['revision'];
check(in_array($winner,[$a,$b],true)&&$row['delivery_state']==='READY','winner persists exact unentered revision');
$pair=race(null,$winner,$winner);
check(array_column($pair,'state')===['REPLAYED','REPLAYED'],'concurrent exact replay returns same committed identity');
check($c::read_route_ledger()[$key]===$row,'replay changes no ledger bytes');
check($c::mutate_route_ledger(static function($rows)use($key){$rows[$key]['delivery_state']='HOOK_RETURNED';return $rows;}),'fixture simulates completed delivery without provider');
$pair=race($winner,$d,$e);$states=array_column($pair,'state');sort($states);
check($states===['QUEUED','REVISION_CONFLICT'],'next phase concurrent CAS permits one winner');
$row=$c::read_route_ledger()[$key];
check(in_array($row['revision'],[$d,$e],true)&&$row['renderer_expected_revision']===$winner,'next phase preserves predecessor identity');
check($c::queue_renderer_origin($url,null,$winner)['state']==='REVISION_CONFLICT','superseded replay cannot change newer revision');
check($c::read_route_ledger()[$key]===$row,'superseded retry leaves newer revision unchanged');
echo json_encode(['state'=>'PASS','database'=>'disposable MariaDB','native_wordpress_wpdb'=>true,'provider_called'=>false,'live_modified'=>false]).PHP_EOL;
