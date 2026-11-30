<?php
define('ABSPATH',__DIR__);
require dirname(__DIR__).'/includes/class-mad4b-scp-server-core-catalog.php';
require dirname(__DIR__).'/includes/class-mad4b-scp-server-write-catalog.php';
class MAD4B_SCP_Admin_Remote_Parity { const ABILITY='fixture/parity'; }
class MAD4B_SCP_Control_Plane_Test_Router { const ABILITY='fixture/optional'; }
class MAD4B_MCP_Entity_Labels_V1 { const ABILITY='fixture/labels'; }
$GLOBALS['registered']=['fixture/optional'=>true,'fixture/labels'=>true];
$GLOBALS['readonly']=true;
function wp_has_ability($n){return isset($GLOBALS['registered'][$n]);}
function wp_get_ability($n){return wp_has_ability($n)?new class {function get_meta(){return ['annotations'=>['readonly'=>$GLOBALS['readonly']]];}}:null;}
function sanitize_key($v){return strtolower($v);}
class MAD4B_SCP_Capability_Descriptor_Registry {
 static $calls=0;
 static function binding($name,$consumer){
  ++self::$calls;
  $provider=Fixture::provider_for_capability_descriptor('mad4b-read',$name);
  return $provider==='core'?['ability_name'=>$name,'execution_lane'=>'read','authorizing'=>false]:null;
 }
}
class Fixture {
 use MAD4B_SCP_Server_Core_Catalog;
 use MAD4B_SCP_Server_Write_Catalog;
 public static function catalog($id){return self::declared_core_tools($id);}
 private static function write_tools(){return [];}
 public static function provider_for_ability($server,$name){throw new RuntimeException('unexpected recursive runtime lookup '.$name);}
}
function ck($v,$m){if(!$v)throw new RuntimeException($m);echo "PASS $m\n";}
$r=Fixture::catalog('mad4b-read');
ck(in_array('fixture/optional',$r,true)&&in_array('fixture/labels',$r,true),'original optional owners mounted from registered descriptor');
ck(MAD4B_SCP_Capability_Descriptor_Registry::$calls===2,'one binding per optional owner');
ck(Fixture::provider_for_capability_descriptor('mad4b-chatgpt','fixture/optional')==='core','shared optional owner structural identity');
$GLOBALS['readonly']=false;
$r=Fixture::catalog('mad4b-read');
ck(!in_array('fixture/optional',$r,true)&&!in_array('fixture/labels',$r,true),'misclassified mutation not mounted as read');
$GLOBALS['readonly']=true;unset($GLOBALS['registered']['fixture/labels']);
$r=Fixture::catalog('mad4b-read');
ck(!in_array('fixture/labels',$r,true)&&in_array('fixture/optional',$r,true),'unregistered owner excluded');
