<?php
// Hermetic projection test: no WordPress execution or authority changes.
define('ABSPATH', __DIR__);
require dirname(__DIR__).'/includes/class-mad4b-scp-server-core-catalog.php';
class MAD4B_SCP_Admin_Remote_Parity { const ABILITY='fixture/parity'; }
class MAD4B_SCP_Control_Plane_Test_Router { const ABILITY='mad4b/control-plane-test-route'; }
class MAD4B_Release_Source_Admission { const ABILITY='mad4b/release-source-preflight-status'; }
class MAD4B_Unified_Execution_Plan { const ABILITY='mad4b/execution-unified-plan'; }
class MAD4B_SCP_Scoped_Build_Verification { const ABILITY='mad4b/scoped-build-verification'; }
function wp_has_ability($name) { return isset($GLOBALS['registered'][$name]); }
class MAD4B_SCP_Capability_Descriptor_Registry {
 public static function binding($name,$consumer) { return $GLOBALS['registered'][$name] ?? null; }
}
class Fixture { use MAD4B_SCP_Server_Core_Catalog; public static function catalog($id){return self::declared_core_tools($id);} private static function write_tools(){return ['fixture/write'];} }
function check($ok,$message){if(!$ok)throw new RuntimeException($message);echo 'PASS '.$message."\n";}
function bound($n,$lane='read',$auth=false){return ['ability_name'=>$n,'execution_lane'=>$lane,'authorizing'=>$auth];}
$t=MAD4B_SCP_Control_Plane_Test_Router::ABILITY;$p=MAD4B_Release_Source_Admission::ABILITY;$u=MAD4B_Unified_Execution_Plan::ABILITY;$s=MAD4B_SCP_Scoped_Build_Verification::ABILITY;$e='mad4b/entity-reference-resolve';
$GLOBALS['registered']=[];
check(!in_array($t,Fixture::catalog('mad4b-read'),true),'absent optional ability not advertised');
$GLOBALS['registered']=[$t=>bound($t),$p=>bound($p),$u=>bound($u),$s=>bound($s),$e=>bound($e)];
$r=Fixture::catalog('mad4b-read');$c=Fixture::catalog('mad4b-chatgpt');
foreach([$t,$p,$u,$s] as $n)check(in_array($n,$r,true),'registered read provider '.$n);
check(in_array($t,$c,true),'test route retains original ChatGPT surface');
foreach([$p,$u,$s] as $n)check(!in_array($n,$c,true),'read-only surface retained '.$n);
check(!in_array($e,$r,true),'missing source owner blocks same-name registration');
foreach([$t,$p,$u,$s] as $n)check(!in_array($n,Fixture::catalog('mad4b-write'),true),'not mounted on write '.$n);
$GLOBALS['registered'][$t]=bound($t,'write'); check(!in_array($t,Fixture::catalog('mad4b-read'),true),'non-read descriptor excluded');
$GLOBALS['registered'][$t]=bound($t,'read',true);check(!in_array($t,Fixture::catalog('mad4b-read'),true),'authorizing descriptor excluded');
$GLOBALS['registered'][$t]=bound($p);check(!in_array($t,Fixture::catalog('mad4b-read'),true),'mismatched descriptor excluded');
$GLOBALS['registered'][$t]=false;check(!in_array($t,Fixture::catalog('mad4b-read'),true),'failed descriptor excluded');
$GLOBALS['registered'][$t]=bound($t);check(in_array($t,Fixture::catalog('mad4b-read'),true),'recovered provider visible again');
