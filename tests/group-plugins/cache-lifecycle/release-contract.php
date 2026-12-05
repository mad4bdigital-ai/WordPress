<?php
// Source-only fixture, no database or network.
define('ABSPATH', __DIR__);function add_action(...$a){}function add_filter(...$a){}
function get_option($key,$default=false){return $default;}function wp_get_environment_type(){return 'staging';}function wp_using_ext_object_cache(){return false;}function has_action(...$a){return false;}
// Model an unavailable ledger, not a successful or certified database read.
define('ARRAY_A','ARRAY_A');
final class CacheReleaseReadOnlyDB {
 public $last_error='';
 public function get_row($sql,$mode){
  if($sql!=='SELECT CONNECTION_ID() AS cid, @@in_transaction AS tx, @@autocommit AS ac'||$mode!==ARRAY_A)throw new RuntimeException('unexpected fixture query');
  return null;
 }
}
$GLOBALS['wpdb']=new CacheReleaseReadOnlyDB();
$root=dirname(__DIR__,3).'/wp-content/plugins/mad4b-cache-lifecycle';require $root.'/includes/runtime.php';require $root.'/includes/control.php';
function check($ok,$msg){if(!$ok)throw new RuntimeException($msg);}
$v=MAD4B_Cache_Lifecycle_V1::VERSION;$c=MAD4B_Cache_Lifecycle_Control_V1::class;
check(preg_match('/^\s*\* Version: ([^\r\n]+)$/m',file_get_contents($root.'/mad4b-cache-lifecycle.php'),$m)&&$m[1]===$v,'header identity');
$status=$c::status();check($status['version']===$v,'status identity');
check($status['object_recovery']['state']==='LEDGER_UNAVAILABLE'&&$status['object_recovery']['authorizing']===false,'unavailable ledger stays nonauthorizing');
check($c::manifest([])[0]['implementation_version']===$v,'provider identity');
$rules=file_get_contents($root.'/config/private-cache.htaccess');check(str_contains($rules,'# BEGIN MAD4B PRIVATE CACHE CONTEXT')&&str_contains($rules,'# END MAD4B PRIVATE CACHE CONTEXT')&&str_contains($rules,'mad4b_country_selected_v1')&&str_contains($rules,'travel_booking_nationality_preference_v1')&&str_contains($rules,'wcmlc|mad4b_date_(mode|from|to|clear)'),'policy context coverage');
check(count($c::private_rule_lines()??[])>0,'policy readable');check(!str_contains(file_get_contents($root.'/includes/runtime.php'),'Plugin Name:'),'internal header removed');
echo "CACHE_RELEASE_CONTRACT: PASS 7\n";
