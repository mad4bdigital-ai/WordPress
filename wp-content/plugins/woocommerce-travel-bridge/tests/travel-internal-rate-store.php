<?php
// Standalone mock: never load WordPress or connect to a database.
$fixture=sys_get_temp_dir().'/travel-schema-fixture-'.bin2hex(random_bytes(8));
mkdir($fixture,0700);mkdir($fixture.'/wp-admin',0700);mkdir($fixture.'/wp-admin/includes',0700);
file_put_contents($fixture.'/wp-admin/includes/upgrade.php','<?php');
define('ABSPATH',$fixture.'/');
register_shutdown_function(static function()use($fixture){
 unlink($fixture.'/wp-admin/includes/upgrade.php');rmdir($fixture.'/wp-admin/includes');rmdir($fixture.'/wp-admin');rmdir($fixture);
});
class WP_Error {public function __construct(public $code,public $message){}}
class FixtureDB {
 public $prefix='fixture_',$last_error='',$present=[],$read_error=false;
 public function get_charset_collate(){return '';}
 public function prepare($q,$name){return $name;}
 public function get_var($name){$this->last_error=$this->read_error?'fixture_error':'';return in_array($name,$this->present,true)?$name:null;}
}
function get_option($key,$default=false){return $GLOBALS['opts'][$key]??$default;}
function update_option($key,$value,$autoload=false){$GLOBALS['writes']++;if(!$GLOBALS['fail_version'])$GLOBALS['opts'][$key]=$value;}
function dbDelta($sql){
 global $wpdb;
 $GLOBALS['ddl_count']++;
 $wpdb->last_error=$GLOBALS['fail_ddl']?'fixture_error':'';
 if(!$GLOBALS['fail_ddl']&&!$GLOBALS['skip_create']&&preg_match('/CREATE TABLE (fixture_[a-z_]+)/',$sql,$m))$wpdb->present[]=$m[1];
}
function check($ok,$name){if(!$ok){fwrite(STDERR,"FAIL $name\n");exit(1);}echo "PASS $name\n";}
function reset_fixture(){
 $GLOBALS['wpdb']=new FixtureDB();
 foreach(['writes','ddl_count'] as $k)$GLOBALS[$k]=0;
 foreach(['fail_version','fail_ddl','skip_create'] as $k)$GLOBALS[$k]=false;
 $GLOBALS['opts']=[];
}
require dirname(__DIR__).'/includes/class-etg-internal-rate-store.php';
reset_fixture();
check(class_exists('Travel_Internal_Rate_Store')&&is_a('ETG_Internal_Rate_Store','Travel_Internal_Rate_Store',true),'legacy_alias_same_implementation');
check(Travel_Internal_Rate_Store::table_names()===ETG_Internal_Rate_Store::table_names(),'same_storage');
$s=Travel_Internal_Rate_Store::schema_status();
check(count($s['missing_roles'])===4&&!$s['all_base_tables_observed'],'missing_tables');
check($GLOBALS['writes']===0&&$GLOBALS['ddl_count']===0,'read_only_status');
$wpdb->read_error=true;
check(count(Travel_Internal_Rate_Store::schema_status()['unverified_roles'])===4,'read_error_not_absence');
reset_fixture();$GLOBALS['fail_ddl']=true;
check(Travel_Internal_Rate_Store::install() instanceof WP_Error&&$GLOBALS['writes']===0,'ddl_error_no_version_write');
reset_fixture();$GLOBALS['skip_create']=true;
check(Travel_Internal_Rate_Store::install() instanceof WP_Error&&$GLOBALS['writes']===0,'missing_tables_no_version_write');
reset_fixture();$GLOBALS['fail_version']=true;
check(Travel_Internal_Rate_Store::install() instanceof WP_Error,'version_readback_failure');
reset_fixture();
check(Travel_Internal_Rate_Store::install()===true,'presence_verified_install');
$s=Travel_Internal_Rate_Store::schema_status();
check($s['all_base_tables_observed']&&$s['observed_version']==='0.1.0'&&!$s['pricing_ready']&&!$s['full_schema_verified'],'no_false_pricing_certification');
check(count(array_unique($wpdb->present))===4&&$GLOBALS['writes']===1,'one_physical_store');
