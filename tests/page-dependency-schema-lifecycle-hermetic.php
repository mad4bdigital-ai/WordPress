<?php
// Isolated lifecycle fixture, no WordPress DB or filesystem changes.
define('ABSPATH',sys_get_temp_dir().'/mad4b-schema-fixture-absent/');
$GLOBALS['allowed']=false;$GLOBALS['options']=[];
function current_user_can($cap){return $cap==='manage_options'&&$GLOBALS['allowed'];}
function get_option($k,$d=false){return $GLOBALS['options'][$k]??$d;}
function update_option($k,$v,$autoload=null){$GLOBALS['options'][$k]=$v;return true;}
final class MAD4B_Page_Dependency_Cache {
 public static bool $ready=false,$fail=false;
 public static int $calls=0;
 public static function ready():bool{return self::$ready;}
 public static function install():array{++self::$calls;self::$ready=!self::$fail;return ['installed'=>self::$ready];}
}
require dirname(__DIR__).'/wp-content/plugins/mad4b-cache-lifecycle/includes/control.php';
function verify($v,$name){if(!$v)throw new RuntimeException($name);}
$c=MAD4B_Cache_Lifecycle_Control_V1::class;$p=MAD4B_Page_Dependency_Cache::class;
verify($c::ensure_dependency_schema()['state']==='OPERATOR_CONTEXT_REQUIRED'&&$p::$calls===0,'unauthorized cannot install');
$GLOBALS['allowed']=true;$p::$fail=true;
verify($c::ensure_dependency_schema()['state']==='INSTALL_FAILED'&&$p::$calls===1&&!$p::$ready,'native installer failure not certified');
$p::$fail=false;
$r=$c::activate();
verify($r['page_dependency_schema']['state']==='READY'&&$p::$ready&&$p::$calls===2,'activation delegates to installer');
verify(get_option('mad4b_cache_lifecycle_configuration_v1')['page_dependency_schema']['state']==='READY','activation persists actual result');
verify($c::ensure_dependency_schema()['state']==='READY'&&$p::$calls===2,'ready schema not reinstalled');
echo "PAGE_DEPENDENCY_SCHEMA_LIFECYCLE: PASS\n";
