<?php
define('ABSPATH',__DIR__);
class WP_Error {public $code; public $message; public $data; function __construct($code,$message,$data=null){$this->code=$code;$this->message=$message;$this->data=$data;}}
function is_wp_error($x){return $x instanceof WP_Error;}
function sanitize_key($s){return preg_replace('/[^a-z0-9_\\-]/','',strtolower($s));}
function wp_json_encode($v,$flags=0){return json_encode($v,$flags);}
class WP_CLI {static $output;static function line($s){self::$output=json_decode($s,true);}}
class MAD4B_SCP_Database_Topology {
  static $context='a',$ready=true;
  static function status($refresh=false){return ['ready'=>self::$ready,'read_your_writes'=>self::$ready,'server_fingerprint'=>str_repeat('b',64),'connection_fingerprint'=>str_repeat(self::$context,64)];}
}
class MAD4B_SCP_Schema {
  static $drift=false,$tables=['wp_fixture','wp_fixture2'];
  static function tables(){return self::$tables;}
  static function status($deep){if(self::$drift)MAD4B_SCP_Database_Topology::$context='c';return ['ready'=>true];}
}
require dirname(__DIR__).'/includes/class-mad4b-scp-resource-constraint-set.php';
require dirname(__DIR__).'/includes/class-mad4b-scp-cli.php';
function check($ok,$label){if(!$ok)throw new Exception($label);echo 'PASS '.$label.PHP_EOL;}
function evidence(){MAD4B_SCP_CLI::diagnostics_schema();return WP_CLI::$output['execution_resource_evidence'];}
$a=evidence();
check($a['state']==='MATCHED_NATIVE_READ_CONTEXT'&&$a['table_count']===2,'actual diagnostic route binds table resources');
check($a['authorizing']===false&&WP_CLI::$output['mutation_performed']===false,'read only no authority');
MAD4B_SCP_Schema::$drift=true;
check(evidence()['state']==='CONTEXT_UNVERIFIED_OR_CHANGED','mid-read connection drift');
MAD4B_SCP_Schema::$drift=false;
MAD4B_SCP_Database_Topology::$ready=false;
check(evidence()['resource_set_sha256']==='','unsafe writer not credited');
MAD4B_SCP_Database_Topology::$ready=true;
MAD4B_SCP_Schema::$tables=['wp_fixture','wp_fixture'];
check(evidence()['state']==='CONTEXT_UNVERIFIED_OR_CHANGED','duplicate table denied');
check(WP_CLI::$output['diagnostic']['ready']===true,'original diagnostic retained');
