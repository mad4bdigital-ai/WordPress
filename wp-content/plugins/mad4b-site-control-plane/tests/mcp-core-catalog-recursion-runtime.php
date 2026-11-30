<?php
define('ABSPATH',__DIR__);
require dirname(__DIR__) . '/includes/class-mad4b-scp-server-core-catalog.php';
class MAD4B_SCP_Admin_Remote_Parity { const ABILITY='fixture/parity'; }
class MAD4B_SCP_CSO01_Read_Foundation {
 public static $mode='normal'; public static $depth=0; public static $nested=null;
 public static function read_ability_names() {
  self::$depth++;
  try {
   if(self::$mode==='throw')throw new RuntimeException('fixture_exception');
   if(self::$mode==='reenter' && self::$depth===1)self::$nested=Fixture::catalog('mad4b-read');
   if(self::$mode==='reenter' && self::$depth>1)throw new RuntimeException('recursion_not_blocked');
   return ['fixture/read'];
  } finally {self::$depth--;}
 }
}
class Fixture {
 use MAD4B_SCP_Server_Core_Catalog;
 public static function catalog($id){return self::declared_core_tools($id);}
 private static function write_tools(){return ['fixture/write'];}
}
function check($v,$m){if(!$v)throw new RuntimeException($m);}
$normal=Fixture::catalog('mad4b-read');
check(in_array('fixture/read',$normal,true),'normal provider missing');
if (($argv[2]??'')==='normal') {
 $r=[];foreach(['mad4b-read','mad4b-chatgpt','mad4b-write','mad4b-admin','mad4b-developer','mad4b-developer-breakglass','mad4b-breakglass','unknown'] as $id)$r[$id]=Fixture::catalog($id);
 echo json_encode($r);exit(0);
}
MAD4B_SCP_CSO01_Read_Foundation::$mode='reenter';
check(Fixture::catalog('mad4b-read')===$normal,'outer catalog changed');
check(MAD4B_SCP_CSO01_Read_Foundation::$nested===[],'nested catalog not empty');
MAD4B_SCP_CSO01_Read_Foundation::$mode='throw';
try {Fixture::catalog('mad4b-read');throw new RuntimeException('missing exception');}
catch(RuntimeException $e){check($e->getMessage()==='fixture_exception','wrong exception');}
MAD4B_SCP_CSO01_Read_Foundation::$mode='normal';
check(Fixture::catalog('mad4b-read')===$normal,'guard not cleared');
echo "PASS same-server recursion blocked; exception cleanup; normal inventory unchanged
";
