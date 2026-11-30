<?php
// Isolated native schema binding fixture. No DDL, WordPress boot or real DB.
define('ABSPATH',__DIR__);
class WP_Error { public $code; public $message; public $data; function __construct($code,$message,$data=null){$this->code=$code;$this->message=$message;$this->data=$data;} }
function is_wp_error($x){return $x instanceof WP_Error;}
function sanitize_key($s){return preg_replace('/[^a-z0-9_\\-]/','',strtolower($s));}
class MAD4B_SCP_Database_Transaction_Guard {
    public static $blocked=false;
    static function assert_no_external_transaction(){return self::$blocked?new WP_Error('nested','nested'):true;}
}
class MAD4B_SCP_Database_Topology {
    public static $blocked=false,$bad=false,$ctx='a';
    static function assert_write_ready($refresh=true){return self::$blocked?new WP_Error('writer','writer'):['server_fingerprint'=>str_repeat('b',64),'connection_fingerprint'=>self::$bad?'invalid':str_repeat(self::$ctx,64)];}
}
require dirname(__DIR__).'/includes/class-mad4b-scp-resource-constraint-set.php';
require dirname(__DIR__).'/includes/class-mad4b-scp-schema.php';
$wpdb=(object)['prefix'=>'wp_'];
$method=new ReflectionMethod(MAD4B_SCP_Schema::class,'migration_execution_binding');
if (PHP_VERSION_ID < 80100) $method->setAccessible(true);
$pre=['contract_sha256'=>str_repeat('c',64),'installed_version'=>13,'target_version'=>14];
function invoke(){global $method,$pre;return $method->invoke(null,$pre);}
function check($ok,$label){if(!$ok)throw new Exception($label);echo 'PASS '.$label.PHP_EOL;}
$a=invoke();
check(is_array($a)&&$a['table_count']===count(MAD4B_SCP_Schema::tables())&&$a['table_count']===30,'actual owned schema tables compiled');
check($a['authorizing']===false,'not authority');
check($a===invoke(),'stable same writer binding');
MAD4B_SCP_Database_Topology::$ctx='d';
check($a['resource_set_sha256']!==invoke()['resource_set_sha256'],'writer drift changes resource digest');
MAD4B_SCP_Database_Topology::$ctx='a';
$pre['installed_version']=12;
check($a['resource_set_sha256']!==invoke()['resource_set_sha256'],'migration generation bound');
$pre['installed_version']=13;
$wpdb->prefix='other_';
check($a['resource_set_sha256']!==invoke()['resource_set_sha256'],'table scope bound');
$wpdb->prefix='wp_';
MAD4B_SCP_Database_Transaction_Guard::$blocked=true;
check(invoke()->code==='nested','external transaction denied');
MAD4B_SCP_Database_Transaction_Guard::$blocked=false;
MAD4B_SCP_Database_Topology::$blocked=true;
check(invoke()->code==='writer','unsafe writer denied');
MAD4B_SCP_Database_Topology::$blocked=false;MAD4B_SCP_Database_Topology::$bad=true;
check(invoke()->code==='mad4b_schema_execution_writer_invalid','malformed writer identity denied');
MAD4B_SCP_Database_Topology::$bad=false;
$wpdb->prefix='invalid prefix';
check(invoke()->code==='mad4b_schema_execution_table_invalid','invalid table prefix denied');
