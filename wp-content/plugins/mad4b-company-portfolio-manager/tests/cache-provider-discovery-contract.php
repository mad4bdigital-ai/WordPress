<?php
/** Hermetic registration and discovery contract; no cache mutations. */
define('ABSPATH',__DIR__.'/');
function check($ok,$name){if(!$ok)throw new RuntimeException($name);echo "PASS $name\n";}
class WP_Error {public function __construct(public $code,public $message,public $data){}}
class MAD4B_Company_Portfolio_Manager_V1 {public static $central=true;public static function staging(){return self::$central;}}
class MAD4B_SCP_Policy {public static $allowed=false;public static function can_read(){return self::$allowed;}public static function can_admin(){return self::$allowed;}}
function is_user_logged_in(){return true;}
function wp_using_ext_object_cache(){return false;}
function wp_has_ability($n){return isset($GLOBALS['abilities'][$n]);}
function wp_get_ability($n){return $GLOBALS['abilities'][$n]??null;}
function wp_register_ability($n,$d){return $GLOBALS['abilities'][$n]=(object)$d;}
function wp_cache_get(){}
class MAD4B_Cache_Lifecycle_V1 {public static function flush(){throw new RuntimeException('mutation called');}public static function dependencies(){}}
class MAD4B_SCP_Object_Cache_Diagnostics {public static function status(){return ['passive_evidence_only'=>true];}}
class Fixture_Object_Cache {public function get(){}public function delete(){throw new RuntimeException('mutation called');}}
$GLOBALS['wp_object_cache']=new Fixture_Object_Cache;
class MAD4B_SCP_Admin_Remote_Parity {const ABILITY='fixture/parity';}
class MAD4B_SCP_Capability_Descriptor_Registry {public static function binding($n,$c){return ['ability_name'=>$n,'execution_lane'=>'read','authorizing'=>false];}}
require dirname(__DIR__).'/includes/class-mad4b-company-cache-provider-discovery.php';
require dirname(__DIR__,2).'/mad4b-site-control-plane/includes/class-mad4b-scp-server-core-catalog.php';
class Fixture_Catalog {use MAD4B_SCP_Server_Core_Catalog;public static function names($id){return self::declared_core_tools($id);}private static function write_tools(){return [];}}
$c=MAD4B_Company_Cache_Provider_Discovery_V1::class;$n=$c::ABILITY;
check(!$c::permission(),'missing administrative read permission denied');
check($c::discover() instanceof WP_Error,'unauthorized discovery denied');
check(!in_array($n,Fixture_Catalog::names('mad4b-read'),true),'unregistered source not catalogued');
$GLOBALS['abilities'][$n]=(object)[];
$c::register_abilities();
check(!$c::registration_matches()&&!in_array($n,Fixture_Catalog::names('mad4b-read'),true),'same-name foreign registration not mounted');
unset($GLOBALS['abilities'][$n]);
$c::register_abilities();$a=wp_get_ability($n);
check($c::registration_matches()&&$a->execute_callback===[$c,'discover'],'actual source owns registration');
check($a->meta['annotations']['readonly']===true&&$a->meta['mcp']['public']===false,'private read descriptor');
check(in_array($n,Fixture_Catalog::names('mad4b-read'),true),'dynamic optional read catalog admission');
check(!in_array($n,Fixture_Catalog::names('mad4b-write'),true)&&!in_array($n,Fixture_Catalog::names('mad4b-chatgpt'),true),'no write or direct projection mount');
MAD4B_SCP_Policy::$allowed=true;
$r=$c::discover();
check($r['provider_count']===3+((int)class_exists('Redis',false))+((int)class_exists('RedisCluster',false))+((int)class_exists('Memcache',false))+((int)class_exists('Memcached',false)),'observed providers only');
check(!$r['execution_ready']&&!$r['mutation_performed']&&!$r['automatic_delivery_active'],'passive evidence not execution admission');
$one=$c::discover(['provider'=>'wordpress-object-cache']);
check($one['match_count']===1&&$one['providers'][0]['source_class']===Fixture_Object_Cache::class,'object class discovered dynamically');
check($one['providers'][0]['observed_interfaces']===['delete','get'],'actual public interface observed');
check($c::discover(['limit'=>1])['next_offset']===1,'pagination');
check($c::discover(['family'=>'missing'])['match_count']===0,'family filter');
check($c::discover(['provider'=>'missing'])['match_count']===0,'provider filter');
check($c::discover(['limit'=>0]) instanceof WP_Error&&$c::discover(['callback'=>'flush']) instanceof WP_Error,'unknown and invalid parameters denied');
MAD4B_Company_Portfolio_Manager_V1::$central=false;
check($c::discover() instanceof WP_Error,'central scope retained');
