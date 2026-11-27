<?php
define('ABSPATH',__DIR__);
require dirname(__DIR__).'/includes/class-mad4b-scp-server-write-catalog.php';
require dirname(__DIR__).'/includes/class-mad4b-scp-delegation-mode.php';
class MAD4B_Content_Hub {
 static $central=true;
 static function central_identity_ready(){return self::$central;}
}
class MAD4B_SCP_Authorization {
 static $denied=[];
 static function execution_boundary_verified($a){return !in_array($a->name,self::$denied,true);}
}
function wp_get_ability($name){return isset($GLOBALS['registered'][$name])?(object)['name'=>$name]:null;}
class NativeCentralCatalogFixture {
 use MAD4B_SCP_Server_Write_Catalog;
 public static function observed(){return self::native_central_write_candidates();}
 private static function registered_mutation_ability($name){return ($GLOBALS['registered'][$name]??false)===true;}
}
function ck($v,$m){if(!$v)throw new RuntimeException($m);echo "PASS $m\n";}
$all=MAD4B_SCP_Delegation_Mode::native_write_abilities();
$GLOBALS['registered']=array_fill_keys($all,true);
$GLOBALS['registered']['mad4b/unreviewed']=true;
$expected=array_values(array_filter($all,static fn($n)=>str_starts_with($n,'mad4b/')));
ck(NativeCentralCatalogFixture::observed()===$expected,'reuse original reviewed central abilities');
ck(!in_array('seo/update-meta',NativeCentralCatalogFixture::observed(),true)&&!in_array('media/set-featured',NativeCentralCatalogFixture::observed(),true),'vendor adapter identity remains separate');
ck(!in_array('mad4b/unreviewed',NativeCentralCatalogFixture::observed(),true),'unreviewed registry entry excluded');
MAD4B_Content_Hub::$central=false;
ck(NativeCentralCatalogFixture::observed()===[],'not exposed on noncentral site');
MAD4B_Content_Hub::$central=true;
$missing=$expected[0];$unwrapped=$expected[1];$readonly=$expected[2];
unset($GLOBALS['registered'][$missing]);
$GLOBALS['registered'][$readonly]=false;
MAD4B_SCP_Authorization::$denied=[$unwrapped];
ck(NativeCentralCatalogFixture::observed()===array_values(array_diff($expected,[$missing,$unwrapped,$readonly])),'registration mutation and original boundary remain required');
