<?php
define('ABSPATH',__DIR__.'/');
define('MAD4B_SCP_DIR',dirname(__DIR__).'/');
function ck($ok,$label){if(!$ok)throw new RuntimeException($label);echo "PASS $label
";}
function add_action($hook,$callback,$priority=10){$GLOBALS['hooks'][$hook][]=$callback;}
function wp_has_ability($name){return isset($GLOBALS['abilities'][$name]);}
function wp_get_ability($name){return $GLOBALS['abilities'][$name]??null;}
function wp_get_abilities(){return $GLOBALS['abilities']??[];}
function wp_register_ability($name,$data){return $GLOBALS['abilities'][$name]=(object)$data;}
function get_option($key,$default=[]){return $default;}
function sanitize_key($s){return preg_replace('/[^a-z0-9_-]/','',strtolower($s));}
function wp_get_environment_type(){return 'production';}
function is_wp_error($v){return $v instanceof WP_Error;}
class WP_Error{public $code;public $message;public function __construct($code,$message=''){$this->code=$code;$this->message=$message;}}
class MAD4B_SCP_Policy{public static function can_read(){return false;}}
class MAD4B_SCP_Admin_Remote_Parity{const ABILITY='fixture/parity';}
class MAD4B_SCP_Capability_Descriptor_Registry{
 public static function binding($n,$c){return ['ability_name'=>$n,'execution_lane'=>'read','authorizing'=>false];}
}
require dirname(__DIR__).'/includes/class-mad4b-scp-mcp-provider-readiness-matrix.php';
require dirname(__DIR__).'/includes/class-mad4b-scp-server-core-catalog.php';
class FixtureCatalog{use MAD4B_SCP_Server_Core_Catalog;public static function names($s){return self::declared_core_tools($s);}private static function write_tools(){return [];}}
$c=MAD4B_SCP_MCP_Provider_Readiness_Matrix::class;$a='mad4b/mcp-provider-readiness-matrix';$b='mad4b/mcp-provider-readiness-preflight';
ck(count($GLOBALS['hooks']['wp_abilities_api_init'])===1,'independent source registration hook');
ck(!in_array($a,FixtureCatalog::names('mad4b-read'),true),'no mount before actual registration');
$GLOBALS['abilities'][$a]=(object)[];
$c::register_abilities();
ck($c::registered_read_abilities()===[$b],'foreign collision not adopted');
ck(!in_array($a,FixtureCatalog::names('mad4b-read'),true)&&in_array($b,FixtureCatalog::names('mad4b-read'),true),'only owned actual ability mounted');
unset($GLOBALS['abilities'][$a]);$c::register_abilities();
ck(count($c::registered_read_abilities())===2,'both original abilities registered');
ck(in_array($a,FixtureCatalog::names('mad4b-read'),true)&&in_array($b,FixtureCatalog::names('mad4b-read'),true),'private read catalog discovery');
ck(!in_array($a,FixtureCatalog::names('mad4b-chatgpt'),true)&&!in_array($a,FixtureCatalog::names('mad4b-write'),true),'no additional direct or write mount');
$old=wp_get_ability($a);$c::register_abilities();ck(wp_get_ability($a)===$old,'idempotent original registration');
ck($old->meta['annotations']['readonly']&&!$old->meta['public']&&$old->permission_callback===['MAD4B_SCP_Policy','can_read'],'original read permission retained');
$report=$c::matrix([]);
ck($report['mutation_performed']===false&&$report['write_authorized']===false&&$report['handshake_transport_probe_performed']===false,'provider matrix is observational');
$GLOBALS['abilities'][$a]=(object)[];
ck(!in_array($a,FixtureCatalog::names('mad4b-read'),true),'replaced registration withdrawn');
$main=file_get_contents(dirname(__DIR__).'/mad4b-site-control-plane.php');
ck(strpos($main,"require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-mcp-provider-readiness-matrix.php';")<strpos($main,"require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-content-jobs.php';"),'independent bootstrap precedes content jobs');
