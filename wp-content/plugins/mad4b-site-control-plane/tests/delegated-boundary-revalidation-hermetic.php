<?php
/** Actual Adapter and execution-boundary callbacks; synthetic external dependencies only. */
define('ABSPATH',__DIR__.'/');
class WP_Error { private $code; function __construct($code,$message='',$data=null){$this->code=$code;} function get_error_code(){return $this->code;} }
function is_wp_error($value){return $value instanceof WP_Error;}
function sanitize_key($s){return preg_replace('/[^a-z0-9_-]/','',strtolower($s));}
function apply_filters($hook,$value){return $value;}
function add_action(...$args){}
function add_filter(...$args){}
class MAD4B_SCP_Identity_Context { static function current(){return ['subject_type'=>'oauth'];} }
class MAD4B_SCP_Policy { static function can_mutate(){return true;} static function can_native_content_draft($input){return false;} }
class MAD4B_SCP_Delegation_Mode {
 const DELEGATED='delegated';
 static $strict_calls=0; static $legacy_calls=0; static $actor_calls=0; static $result=false;
 static function mode_for_identity($identity){return self::DELEGATED;}
 static function verified_wordpress_user($identity){return (object)['ID'=>7];}
 static function native_write_abilities(){return ['seo/update-meta'];}
 // The generic dispatcher may permit independent mode after identity drift.
 static function authorize_ability($identity,$ability,$input){self::$legacy_calls++;return true;}
 static function authorize_delegated_ability($identity,$ability,$input){self::$strict_calls++;return self::$result;}
 static function ensure_content_actor($identity){self::$actor_calls++;throw new RuntimeException('Denied request attempted actor enrollment');}
 static function native_principal_abilities_for_lane($lane){return $lane==='reversible_journal'?['seo/update-meta']:[];}
}
class MAD4B_SCP_Agent_Registry {static $calls=0;static function resolve_agent($identity){self::$calls++;throw new RuntimeException('Denied request attempted agent lookup');}}
class MAD4B_SCP_Provider_Compatibility_Certification {static function supports_provider($key){return true;} static function mutation_guard(...$args){return true;}}
class MAD4B_SCP_MCP_Peer_Governance {static $calls=0;static function mutation_guard(){self::$calls++;throw new RuntimeException('Denied request reached peer gate');}}
$root=dirname(__DIR__).'/includes/';
require $root.'class-mad4b-scp-authorization.php';
require $root.'adapters/class-mad4b-scp-adapter-base.php';
class FixtureAdapter extends MAD4B_SCP_Adapter_Base {
 public function id(){return 'fixture';} public function label(){return 'Fixture';}
 public function is_available(){return true;}
 public function ability_names(){return ['write'=>['seo/update-meta','mad4b/content-apply-bundle']];}
 public function register_abilities(){}
}
function ck($ok,$message){if(!$ok)throw new RuntimeException($message);}
$m=new ReflectionMethod(MAD4B_SCP_Adapter_Base::class,'mutation_permission_callback');
if(PHP_VERSION_ID<80100)$m->setAccessible(true);
$a=new FixtureAdapter();
$d=MAD4B_SCP_Delegation_Mode::class;
$effects=0;
$wrapped=MAD4B_SCP_Authorization::wrap_execution_boundary(['execute_callback'=>function($input)use(&$effects){$effects++;return true;},'meta'=>['annotations'=>['readonly'=>false],'mcp'=>['surface'=>'write','mad4b_governed_write_authority'=>true]]],'seo/update-meta');
foreach([new WP_Error('fixture_actor_drift'),false] as $denial){
 $d::$result=$denial;
 $before=$d::$strict_calls;
 foreach(['mad4b/content-apply-bundle','seo/update-meta'] as $name){
  $guard=$m->invoke($a,static function(){return true;},false,$name,'write');
  ck($guard(['post_id'=>7])===$denial,'Adapter must propagate selected delegated denial '.$name);
 }
 $result=$wrapped['execute_callback'](['post_id'=>7]);
 ck(is_wp_error($result)&&$result->get_error_code()===($denial instanceof WP_Error?'fixture_actor_drift':'mad4b_wordpress_principal_cap_denied'),'execution boundary must deny selected delegated drift');
 ck($d::$strict_calls===$before+3&&$d::$legacy_calls===0&&$d::$actor_calls===0&&MAD4B_SCP_Agent_Registry::$calls===0&&MAD4B_SCP_MCP_Peer_Governance::$calls===0&&$effects===0,'No legacy fallback, enrollment, or provider effects');
}
echo "PASS: 6 selected delegated boundary denial cases; no downstream effects\n";
